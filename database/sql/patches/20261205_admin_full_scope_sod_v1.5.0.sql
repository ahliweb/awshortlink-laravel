-- AW Shortlink v1.5.0 database patch: admin full link scope + SoD exemption (ADR-0010, DEC-025, DEC-026).
--
-- Apply BEFORE deploying the v1.5.0 code, as the table owner/migrator (operator identity, never the runtime role) or,
-- on single-user shared hosting (installed by scripts/deploy-ssh.sh), as that single connection user; over a direct
-- (non-pooled) connection, in ONE transaction (-1). Works in both modes like the v1.4.0 patch: dedicated roles
-- (objects created as awshortlink_owner when the running user may assume it; policies/grants TO awshortlink_app) and
-- single-user hosting (objects owned by the running user; policies TO PUBLIC; no grants needed). Name two DISTINCT, ACTIVE admin users: the author
-- and the independent approver of the new POL-LINK-SOD version (dual control, ADR-0006). Both must hold an active
-- platform_owner or org_admin assignment (or be is_protected_owner). Look them up with:
--   SELECT u.id, u.email, r.key FROM shortlink.users u
--     JOIN shortlink.user_role_assignments a ON a.user_id = u.id JOIN shortlink.roles r ON r.id = a.role_id
--    WHERE u.status = 'active' AND a.revoked_at IS NULL AND r.key IN ('platform_owner', 'org_admin');
-- Then:
--   psql -v ON_ERROR_STOP=1 -1 -v author_id=<uuid> -v approver_id=<uuid> -h HOST -U USER -d DB \
--        -f database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql
-- Missing variables make psql stop at the first reference; any check failure raises and rolls everything back.
--
-- What it does (re-runnable: a second run changes nothing once applied):
--   1. shortlink.ctx_actor_has_full_link_scope() and shortlink.user_is_sod_exempt(uuid) (SECURITY DEFINER), and the
--      trigger function shortlink.enforce_destination_sod().
--   2. The six RLS-030 creator-scope policies let owner accounts, org_admin and approver through.
--   3. The link_destinations CHECK (approved_by <> proposed_by for medium/high) is replaced by trigger
--      trg_link_destinations_sod with the same rule, except SoD-exempt approvers (owner accounts, org_admin).
--   4. POL-LINK-SOD gets a new active version that adds `actor.sod_exempt = false` (previous version superseded),
--      authored by :author_id, approved by :approver_id, and recorded in abac_policy_approvals.
--   5. Role `approver` gets links.update_draft and destinations.propose (granted_by :approver_id, DEC-025), so
--      approvers can edit every link they now see. SoD still applies to approvers.
-- No link data is changed. Rollback: docs/deployment-no-ssh.md, "Upgrade v1.4.x to v1.5.0".

DO $role$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner')
       AND pg_has_role(current_user, 'awshortlink_owner', 'MEMBER') THEN
        EXECUTE 'SET LOCAL ROLE awshortlink_owner';
    END IF;
END
$role$;

SELECT set_config('awshortlink.patch_author', :'author_id', true),
       set_config('awshortlink.patch_approver', :'approver_id', true);

-- 1. Functions and trigger function
-- Full-link-scope predicate for the creator-scope policies (ADR-0010 amends ADR-0009, DEC-025, RLS-030). Same
-- semantics as App\Domain\Links\LinkOwnership::hasFullLinkScope(): the context actor is an ACTIVE user that is
-- `is_protected_owner` or holds an active, unrevoked, in-window assignment of platform_owner, org_admin or
-- approver. SECURITY DEFINER with fixed search_path; executable by the runtime role only (granted in 0020).
CREATE OR REPLACE FUNCTION shortlink.ctx_actor_has_full_link_scope() RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $$
    SELECT EXISTS (
               SELECT 1 FROM shortlink.users u
               WHERE u.id = shortlink.ctx_actor()
                 AND u.status = 'active'
                 AND u.is_protected_owner = true
           )
        OR EXISTS (
               SELECT 1
               FROM shortlink.user_role_assignments ura
               JOIN shortlink.roles r ON r.id = ura.role_id
               JOIN shortlink.users u ON u.id = ura.user_id
               WHERE ura.user_id = shortlink.ctx_actor()
                 AND u.status = 'active'
                 AND r.key IN ('platform_owner', 'org_admin', 'approver')
                 AND r.status = 'active'
                 AND ura.revoked_at IS NULL
                 AND ura.valid_from <= now()
                 AND (ura.valid_until IS NULL OR ura.valid_until > now())
           )
$$;

-- SoD exemption (ADR-0010, DEC-026): an ACTIVE user that is `is_protected_owner` or holds an active, unrevoked,
-- in-window platform_owner or org_admin assignment. Same semantics as LinkOwnership::resolveSodExempt().
CREATE OR REPLACE FUNCTION shortlink.user_is_sod_exempt(p_user uuid) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $$
    SELECT p_user IS NOT NULL AND (
           EXISTS (
               SELECT 1 FROM shortlink.users u
               WHERE u.id = p_user AND u.status = 'active' AND u.is_protected_owner = true
           )
        OR EXISTS (
               SELECT 1
               FROM shortlink.user_role_assignments ura
               JOIN shortlink.roles r ON r.id = ura.role_id
               JOIN shortlink.users u ON u.id = ura.user_id
               WHERE ura.user_id = p_user
                 AND u.status = 'active'
                 AND r.key IN ('platform_owner', 'org_admin')
                 AND r.status = 'active'
                 AND ura.revoked_at IS NULL
                 AND ura.valid_from <= now()
                 AND (ura.valid_until IS NULL OR ura.valid_until > now())
           ))
$$;

-- Database-level SoD for link destinations (replaces the former CHECK approved_by <> proposed_by): a
-- medium/high-risk destination may not be approved by its proposer unless the approver is SoD-exempt at the
-- moment of approval. Re-checked only when approver, proposer or risk changes, so later lifecycle updates of
-- historical rows (e.g. superseding) never fail because an exemption has since been revoked.
CREATE OR REPLACE FUNCTION shortlink.enforce_destination_sod() RETURNS trigger
LANGUAGE plpgsql
SET search_path = pg_catalog
AS $$
BEGIN
    IF TG_OP = 'UPDATE'
       AND NEW.approved_by IS NOT DISTINCT FROM OLD.approved_by
       AND NEW.proposed_by IS NOT DISTINCT FROM OLD.proposed_by
       AND NEW.risk_class IS NOT DISTINCT FROM OLD.risk_class THEN
        RETURN NEW;
    END IF;
    IF NEW.approved_by IS NOT NULL
       AND NEW.risk_class <> 'low'
       AND NEW.approved_by = NEW.proposed_by
       AND NOT shortlink.user_is_sod_exempt(NEW.approved_by) THEN
        RAISE EXCEPTION 'SOD_SELF_APPROVAL_FORBIDDEN: medium/high-risk destination cannot be approved by its proposer'
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END
$$;

DROP TRIGGER IF EXISTS trg_link_destinations_sod ON shortlink.link_destinations;
CREATE TRIGGER trg_link_destinations_sod
    BEFORE INSERT OR UPDATE ON shortlink.link_destinations
    FOR EACH ROW EXECUTE FUNCTION shortlink.enforce_destination_sod();

DO $grants$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
        EXECUTE 'REVOKE ALL ON FUNCTION shortlink.ctx_actor_has_full_link_scope() FROM PUBLIC';
        EXECUTE 'GRANT EXECUTE ON FUNCTION shortlink.ctx_actor_has_full_link_scope() TO awshortlink_app';
        EXECUTE 'REVOKE ALL ON FUNCTION shortlink.user_is_sod_exempt(uuid) FROM PUBLIC';
        EXECUTE 'GRANT EXECUTE ON FUNCTION shortlink.user_is_sod_exempt(uuid) TO awshortlink_app';
    END IF;
END
$grants$;

-- 2. RLS-030 policies on the full-link-scope predicate (TO awshortlink_app, or TO PUBLIC on single-user hosting)
DO $pol$
DECLARE
    grantee text := CASE WHEN EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app')
                         THEN 'awshortlink_app' ELSE 'PUBLIC' END;
    own_cond text := 'NOT (SELECT shortlink.ctx_link_scope_is_own())
        OR creator_id = (SELECT shortlink.ctx_actor())
        OR (SELECT shortlink.ctx_actor_has_full_link_scope())';
    child_cond text;
    pol text;
    t text;
BEGIN
    EXECUTE 'DROP POLICY IF EXISTS rls_030_links_creator_scope ON shortlink.links';
    EXECUTE format(
        'CREATE POLICY rls_030_links_creator_scope ON shortlink.links AS RESTRICTIVE FOR ALL TO %s
         USING (%s) WITH CHECK (%s)', grantee, own_cond, own_cond);

    FOREACH t IN ARRAY ARRAY['link_destinations', 'link_approvals', 'link_daily_stats', 'link_qr_assets', 'abuse_reports'] LOOP
        pol := 'rls_030_' || t || '_creator_scope';
        child_cond := format(
            'NOT (SELECT shortlink.ctx_link_scope_is_own())
        OR (SELECT shortlink.ctx_actor_has_full_link_scope())
        OR EXISTS (SELECT 1 FROM shortlink.links l WHERE l.id = %I.link_id)', t);
        EXECUTE format('DROP POLICY IF EXISTS %I ON shortlink.%I', pol, t);
        EXECUTE format(
            'CREATE POLICY %I ON shortlink.%I AS RESTRICTIVE FOR ALL TO %s USING (%s) WITH CHECK (%s)',
            pol, t, grantee, child_cond, child_cond);
    END LOOP;

END
$pol$;

-- 3. Drop the former destination SoD CHECK (PostgreSQL-generated name, found by its definition)
DO $drop$
DECLARE c record;
BEGIN
    FOR c IN
        SELECT conname FROM pg_catalog.pg_constraint
        WHERE conrelid = 'shortlink.link_destinations'::regclass AND contype = 'c'
          AND pg_catalog.pg_get_constraintdef(oid) LIKE '%approved_by <> proposed_by%'
    LOOP
        EXECUTE format('ALTER TABLE shortlink.link_destinations DROP CONSTRAINT %I', c.conname);
    END LOOP;
END
$drop$;

-- 4. POL-LINK-SOD: new version with the SoD exemption, dual-controlled by the two named admins
DO $abac$
DECLARE
    v_author   uuid := current_setting('awshortlink.patch_author')::uuid;
    v_approver uuid := current_setting('awshortlink.patch_approver')::uuid;
    v_def      record;
    v_cur      record;
    v_rule     jsonb;
    v_new_id   uuid := gen_random_uuid();
    v_next     integer;
BEGIN
    IF v_author = v_approver THEN
        RAISE EXCEPTION 'PATCH_DUAL_CONTROL: author_id and approver_id must be different users';
    END IF;
    IF NOT shortlink.user_is_sod_exempt(v_author) OR NOT shortlink.user_is_sod_exempt(v_approver) THEN
        RAISE EXCEPTION 'PATCH_DUAL_CONTROL: author_id and approver_id must be active owner accounts or org_admin';
    END IF;

    SELECT id, current_version_id, version INTO v_def
    FROM shortlink.abac_policy_definitions WHERE key = 'POL-LINK-SOD' FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'PATCH_ABAC: policy definition POL-LINK-SOD not found';
    END IF;
    SELECT id, version, rule INTO v_cur FROM shortlink.abac_policy_versions WHERE id = v_def.current_version_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'PATCH_ABAC: current version of POL-LINK-SOD not found';
    END IF;

    IF v_cur.rule -> 'all' @> '[{"field": "actor.sod_exempt"}]'::jsonb THEN
        RAISE NOTICE 'POL-LINK-SOD already contains the actor.sod_exempt condition; version unchanged';
        RETURN;
    END IF;

    v_rule := jsonb_set(v_cur.rule, '{all}',
        (v_cur.rule -> 'all') || '[{"field": "actor.sod_exempt", "op": "eq", "value": false}]'::jsonb);
    SELECT COALESCE(max(version), 0) + 1 INTO v_next FROM shortlink.abac_policy_versions WHERE definition_id = v_def.id;

    UPDATE shortlink.abac_policy_versions SET status = 'superseded' WHERE id = v_cur.id;
    INSERT INTO shortlink.abac_policy_versions
        (id, definition_id, version, rule, checksum, status, simulation_report, authored_by, approved_by, activated_at)
    VALUES
        (v_new_id, v_def.id, v_next, v_rule, encode(sha256(convert_to(v_rule::text, 'UTF8')), 'hex'), 'active',
         jsonb_build_object('source', 'database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql',
                            'decision', 'DEC-026', 'adr', 'ADR-0010'),
         v_author, v_approver, now());
    UPDATE shortlink.abac_policy_definitions
       SET current_version_id = v_new_id, version = version + 1, updated_at = now()
     WHERE id = v_def.id;
    INSERT INTO shortlink.abac_policy_approvals (id, version_id, actor_id, decision, reason)
    VALUES (gen_random_uuid(), v_new_id, v_approver, 'approve',
            'DEC-026 / ADR-0010: SoD exemption for owner accounts and org_admin (patch v1.5.0)');
END
$abac$;

-- 5. Approver role: edit permissions for full link scope (DEC-025)
INSERT INTO shortlink.role_permissions (role_id, permission_id, grantable, granted_by, reason)
SELECT r.id, p.id, false, current_setting('awshortlink.patch_approver')::uuid,
       'DEC-025 / ADR-0010: approvers see and edit every link (patch v1.5.0)'
FROM shortlink.roles r
JOIN shortlink.permissions p ON p.key IN ('links.update_draft', 'destinations.propose')
WHERE r.key = 'approver'
ON CONFLICT (role_id, permission_id) DO NOTHING;

RESET ROLE;
