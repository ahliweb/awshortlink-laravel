<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Abac\RuleSchemaValidator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\AccessControl\Gate\AuthorizationPipeline;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Links\LinkExpiry;
use App\Domain\Links\LinkOwnership;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-ACL-ADM-001 — Admin-level link access (ADR-0010 amends ADR-0009; DEC-025, DEC-026).
 *
 * - Full link scope: owner accounts, org_admin ("Admin Utama") and approver ("Penyetuju") see and edit every
 *   link; unit_admin ("Admin Unit") and below (editor, analyst, auditor, staff) only their own. Enforced in
 *   the application (LinkOwnership) and in PostgreSQL (RLS-030 with ctx_actor_has_full_link_scope()).
 * - SoD exemption: owner accounts and org_admin may approve their own medium/high-risk destination; approvers and
 *   everyone else may not. Enforced by ABAC POL-LINK-SOD (actor.sod_exempt), the domain service and the database
 *   trigger trg_link_destinations_sod. The high-risk expiry rule still applies to everyone.
 */
echo "==> [19] Running Admin Full Link Scope & SoD Exemption suite (TST-ACL-ADM-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$admin = UuidV7::generate();         // org_admin: full scope, SoD-exempt
$approver = UuidV7::generate();      // approver: full scope (sees + edits), NOT SoD-exempt
$apProposer = UuidV7::generate();    // approver + unit_admin: proposes, not SoD-exempt
$unitA = UuidV7::generate();         // unit_admin
$unitB = UuidV7::generate();         // unit_admin
$editor = UuidV7::generate();        // editor
$auditor = UuidV7::generate();       // auditor (read-only role)

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$admin, 'Admin Utama ADM', 'adm.admin@example.org'],
    [$approver, 'Penyetuju ADM', 'adm.approver@example.org'],
    [$apProposer, 'Penyetuju Pengaju ADM', 'adm.apprprop@example.org'],
    [$unitA, 'Admin Unit A ADM', 'adm.unita@example.org'],
    [$unitB, 'Admin Unit B ADM', 'adm.unitb@example.org'],
    [$editor, 'Editor ADM', 'adm.editor@example.org'],
    [$auditor, 'Auditor ADM', 'adm.auditor@example.org'],
] as [$id, $name, $email]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
}
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, :granted, :approved, 'TST-ACL-ADM-001 fixture')"
);
$adminAssignmentId = UuidV7::generate();
foreach ([
    [$admin, 'org_admin', $adminAssignmentId],
    [$approver, 'approver', null],
    [$apProposer, 'approver', null],
    [$apProposer, 'unit_admin', null],
    [$unitA, 'unit_admin', null],
    [$unitB, 'unit_admin', null],
    [$editor, 'editor', null],
    [$auditor, 'auditor', null],
] as [$u, $role, $fixedId]) {
    $assign->execute([
        ':id' => $fixedId ?? UuidV7::generate(),
        ':user' => $u,
        ':role' => $roleId($role),
        ':unit' => $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$list = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($actor))['body'];
$queue = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($actor), ['tab' => 'pending'])['body'];

const ADM_HOST_LOW = 'https://ahliweb.com/';
const ADM_HOST_MEDIUM = 'https://portal.example.go.id/';
const ADM_HOST_HIGH = 'https://www.example.com/';
$future = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+30 days')->format('Y-m-d');

$create = static function (string $actor, string $slug, string $hostPrefix, string $expiresOn = '') use ($post, $loc): void {
    $r = $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => $hostPrefix . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => '1',
        'visibility' => 'public',
        'expires_on' => $expiresOn,
    ]);
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Create {$slug} succeeded: " . $loc($r));
};
$link = static function (string $slug) use ($mig): array {
    $st = $mig->prepare(
        'SELECT l.id, l.title, l.status, l.creator_id, d.status AS dest_status, d.risk_class, d.proposed_by, d.approved_by
         FROM shortlink.links l JOIN shortlink.link_destinations d ON d.link_id = l.id
         WHERE l.slug_normalized = :s ORDER BY d.version DESC LIMIT 1'
    );
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$edit = static fn (string $actor, array $l, string $title): array => $post($actor, (Branding::basePath() . '/admin/links/edit'), [
    'link_id' => $l['id'], 'title' => $title, 'destination_url' => '', 'slug' => '',
]);
$formFor = static fn (string $html, string $linkId): bool => str_contains($html, 'name="link_id" value="' . $linkId . '"')
    && str_contains($html, ('action="' . Branding::basePath() . '/admin/approvals/approve"'));
$rowFor = static function (string $html, string $slug): string {
    $pos = strpos($html, (Branding::basePath() . '/') . $slug . '<');
    if ($pos === false) {
        return '';
    }
    $end = strpos($html, '</tr>', $pos);
    return substr($html, $pos, ($end === false ? 1200 : $end - $pos));
};

// ---------------------------------------------------------------------------------------------------------
// 1. Who has full link scope / SoD exemption (application predicates)
// ---------------------------------------------------------------------------------------------------------
TestAssert::true(LinkOwnership::resolveFullLinkScope(Migrator::USER_PLATFORM_OWNER), 'Owner account has full link scope');
TestAssert::true(LinkOwnership::resolveFullLinkScope($admin), 'org_admin has full link scope');
TestAssert::true(LinkOwnership::resolveFullLinkScope($approver), 'approver has full link scope');
foreach (['unit_admin' => $unitA, 'editor' => $editor, 'auditor' => $auditor] as $role => $u) {
    TestAssert::true(!LinkOwnership::resolveFullLinkScope($u), "{$role} has NO full link scope (own links only)");
}
TestAssert::true(LinkOwnership::resolveSodExempt(Migrator::USER_PLATFORM_OWNER), 'Owner account is SoD-exempt');
TestAssert::true(LinkOwnership::resolveSodExempt($admin), 'org_admin is SoD-exempt');
TestAssert::true(!LinkOwnership::resolveSodExempt($approver), 'approver is NOT SoD-exempt');
TestAssert::true(!LinkOwnership::resolveSodExempt($unitA), 'unit_admin is NOT SoD-exempt');
TestAssert::true(LinkOwnership::isSodExemptFromRoles(false, ['org_admin']), 'Pure check: org_admin role => exempt');
TestAssert::true(!LinkOwnership::isSodExemptFromRoles(false, ['approver', 'unit_admin']), 'Pure check: approver + unit_admin => not exempt');
TestAssert::true(LinkOwnership::isSodExemptFromRoles(true, []), 'Pure check: protected owner flag => exempt');

// ---------------------------------------------------------------------------------------------------------
// 2. Link list, edit and QR: admins see/edit all, Admin Unit and below only their own
// ---------------------------------------------------------------------------------------------------------
$create($unitA, 'adm-a-low', ADM_HOST_LOW);
$create($unitB, 'adm-b-low', ADM_HOST_LOW);
$a = $link('adm-a-low');
$b = $link('adm-b-low');

foreach (['org_admin' => $admin, 'approver' => $approver, 'owner' => Migrator::USER_PLATFORM_OWNER] as $who => $u) {
    $l = $list($u);
    TestAssert::true(str_contains($l, 'adm-a-low') && str_contains($l, 'adm-b-low'), "{$who} sees links of every creator in Daftar Tautan");
}
$la = $list($unitA);
TestAssert::true(str_contains($la, 'adm-a-low') && !str_contains($la, 'adm-b-low'), 'unit_admin A sees only own link');
foreach (['editor' => $editor, 'auditor' => $auditor] as $who => $u) {
    $l = $list($u);
    TestAssert::true(!str_contains($l, 'adm-a-low') && !str_contains($l, 'adm-b-low'), "{$who} sees no foreign links");
}

$r = $edit($admin, $a, 'Diubah Admin Utama');
TestAssert::true(!str_contains($loc($r), 'err'), 'org_admin edits a link created by unit_admin A: ' . $loc($r));
TestAssert::same('Diubah Admin Utama', $link('adm-a-low')['title'], 'Edit by org_admin saved');
$r = $edit($approver, $b, 'Diubah Penyetuju');
TestAssert::true(!str_contains($loc($r), 'err'), 'approver edits a link created by unit_admin B: ' . $loc($r));
TestAssert::same('Diubah Penyetuju', $link('adm-b-low')['title'], 'Edit by approver saved (DEC-025 grants links.update_draft)');
$r = $edit($unitB, $a, 'Tidak boleh');
TestAssert::true(str_contains($loc($r), 'err'), 'unit_admin B cannot edit link of A');
TestAssert::same('Diubah Admin Utama', $link('adm-a-low')['title'], 'Refused edit changed nothing');
$r = $edit($editor, $b, 'Tidak boleh');
TestAssert::same('Diubah Penyetuju', $link('adm-b-low')['title'], 'editor cannot edit a foreign link');

$qr = static fn (string $actor, array $l): int => (int) Kernel::handle('GET', (Branding::basePath() . '/admin/links/') . $l['id'] . '/qr', $html($actor))['status'];
TestAssert::same(200, $qr($admin, $a), 'org_admin opens QR of a foreign link');
TestAssert::same(200, $qr($approver, $a), 'approver opens QR of a foreign link');
TestAssert::same(404, $qr($unitB, $a), 'unit_admin B gets 404 for QR of A (no existence oracle)');

// ---------------------------------------------------------------------------------------------------------
// 3. PostgreSQL RLS-030 as the runtime role (own-scoped contexts, no opt-out)
// ---------------------------------------------------------------------------------------------------------
$fixture = "'" . $a['id'] . "','" . $b['id'] . "'";
$visible = static fn (string $actor): int => (int) RlsContext::forActor($actor, [$root], true)->run(
    static fn (PDO $db): int => (int) $db->query("SELECT count(*) FROM shortlink.links WHERE id IN ($fixture)")->fetchColumn(),
    $app
);
TestAssert::same('own', RlsContext::forActor($admin, [$root], true)->linkScope, 'Admin context is own-scoped (the database decides)');
TestAssert::same(2, $visible($admin), 'RLS: org_admin sees both links');
TestAssert::same(2, $visible($approver), 'RLS: approver sees both links');
TestAssert::same(1, $visible($unitA), 'RLS: unit_admin A sees only own link');
TestAssert::same(0, $visible($editor), 'RLS: editor sees no foreign link');
TestAssert::same(0, $visible($auditor), 'RLS: auditor sees no foreign link in links (audit log is separate)');
$fn = static fn (string $actor): bool => (bool) RlsContext::forActor($actor, [$root], true)->run(
    static fn (PDO $db): bool => (bool) $db->query('SELECT shortlink.ctx_actor_has_full_link_scope()')->fetchColumn(),
    $app
);
TestAssert::true($fn($admin) && $fn($approver) && !$fn($unitA), 'SQL predicate matches the application predicate');

// Revoked assignment loses full scope immediately (fail closed)
$mig->prepare('UPDATE shortlink.user_role_assignments SET revoked_at = now() WHERE id = :id')->execute([':id' => $adminAssignmentId]);
TestAssert::true(!LinkOwnership::resolveFullLinkScope($admin), 'Revoked org_admin assignment => no full scope (app)');
TestAssert::same(0, $visible($admin), 'Revoked org_admin assignment => no foreign rows (RLS)');
$mig->prepare('UPDATE shortlink.user_role_assignments SET revoked_at = NULL WHERE id = :id')->execute([':id' => $adminAssignmentId]);

// ---------------------------------------------------------------------------------------------------------
// 4. ABAC POL-LINK-SOD with actor.sod_exempt
// ---------------------------------------------------------------------------------------------------------
$sodEval = static fn (string $actor): array => AuthorizationPipeline::evaluate(
    actorId: $actor,
    permissionKey: 'links.approve',
    resourceType: 'links',
    resourceAttributes: ['risk_class' => 'high', 'proposed_by' => $actor, 'unit_id' => $root],
    recordAudit: false
);
$ev = $sodEval($admin);
TestAssert::true($ev['permitted'] && $ev['actor']['sod_exempt'] === true, 'ABAC permits org_admin to approve own high-risk destination');
$ev = $sodEval($approver);
TestAssert::true(!$ev['permitted'] && $ev['reason_code'] === 'ABAC_DENY_SOD_SELF_APPROVAL', 'ABAC still denies an approver approving own high-risk destination');
$valid = RuleSchemaValidator::validate([
    'schema_version' => 1, 'effect' => 'deny', 'reason_code' => 'ABAC_DENY_TEST_FIELD',
    'all' => [['field' => 'actor.sod_exempt', 'op' => 'eq', 'value' => false]],
]);
TestAssert::true($valid['valid'], 'actor.sod_exempt is an allowed ABAC field');

// ---------------------------------------------------------------------------------------------------------
// 5. Approval flow through the admin queue
// ---------------------------------------------------------------------------------------------------------
$create($admin, 'adm-own-medium', ADM_HOST_MEDIUM);
$create($admin, 'adm-own-high', ADM_HOST_HIGH, $future);
$create($admin, 'adm-own-high-open', ADM_HOST_HIGH);
$create($apProposer, 'adm-ap-medium', ADM_HOST_MEDIUM);
$m = $link('adm-own-medium');
$h = $link('adm-own-high');
$ho = $link('adm-own-high-open');
$apm = $link('adm-ap-medium');
TestAssert::same(['draft', 'pending_review'], [$m['status'], $m['dest_status']], 'Admin medium-risk link waits in the queue (no direct publish at creation)');

$adminQ = $queue($admin);
TestAssert::true($formFor($rowFor($adminQ, 'adm-own-medium'), (string) $m['id']), 'org_admin gets the approve button for own medium-risk item');
$apQ = $queue($apProposer);
$apRow = $rowFor($apQ, 'adm-ap-medium');
TestAssert::true($apRow !== '' && !$formFor($apRow, (string) $apm['id']), 'approver-proposer gets no approve button for own medium-risk item');
TestAssert::contains('Tidak dapat menyetujui sendiri (SoD)', $apRow, 'approver-proposer sees the SoD label');

$r = $post($admin, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $m['id']]);
TestAssert::contains('msg=approved', $loc($r), 'org_admin approves own medium-risk link');
$mAfter = $link('adm-own-medium');
TestAssert::same(['active', 'current', $admin, $admin], [$mAfter['status'], $mAfter['dest_status'], $mAfter['proposed_by'], $mAfter['approved_by']], 'Self-approved by the SoD-exempt admin');

$r = $post($admin, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $h['id']]);
TestAssert::contains('msg=approved', $loc($r), 'org_admin approves own high-risk link that has an expiry');
$r = $post($admin, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $ho['id']]);
TestAssert::contains('msg=err_expiry_required', $loc($r), 'Expiry rule still applies to an SoD-exempt admin');
$r = $post($admin, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $ho['id'], 'expires_on' => $future]);
TestAssert::contains('msg=approved', $loc($r), 'org_admin approves own high-risk link while setting its expiry');

// Edit-form expiry (DEC-027) for the SoD-exempt proposer: may extend the expiry of own ACTIVE high-risk link
$future2 = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+60 days')->format('Y-m-d');
$r = $post($admin, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $h['id'], 'title' => 'Judul adm-own-high', 'destination_url' => '', 'slug' => '', 'expires_on' => $future2]);
TestAssert::true(!str_contains($loc($r), 'err'), 'SoD-exempt admin extends expiry of own active high-risk link: ' . $loc($r));
$expWib = (string) $mig->query("SELECT to_char(expires_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') FROM shortlink.links WHERE slug_normalized = 'adm-own-high'")->fetchColumn();
TestAssert::same($future2, $expWib, 'Extended expiry saved');

$r = $post($apProposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $apm['id']]);
TestAssert::contains('msg=err_sod', $loc($r), 'approver (not exempt) cannot approve own medium-risk link');
TestAssert::same('draft', $link('adm-ap-medium')['status'], 'Refused self-approval left the link a draft');
$r = $post($approver, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $apm['id']]);
TestAssert::contains('msg=approved', $loc($r), 'An independent approver approves it');

// ---------------------------------------------------------------------------------------------------------
// 6. Database trigger trg_link_destinations_sod (raw SQL as the schema owner, rolled back)
// ---------------------------------------------------------------------------------------------------------
$insDest = static function (string $proposer, string $approverId, string $risk, int $version) use ($mig, $a, $root): void {
    $mig->prepare(
        "INSERT INTO shortlink.link_destinations
            (id, link_id, unit_id, url_canonical, host_canonical, risk_class, policy_verdict, status, version, proposed_by, approved_by, approved_at)
         VALUES (:id, :lid, :uid, 'https://www.example.com/sod-trigger', 'www.example.com', :risk, '{}'::jsonb, 'approved', :v, :p, :ap, now())"
    )->execute([':id' => UuidV7::generate(), ':lid' => $a['id'], ':uid' => $root, ':risk' => $risk, ':v' => $version, ':p' => $proposer, ':ap' => $approverId]);
};
$mig->beginTransaction();
try {
    TestAssert::throws(static fn () => $insDest($unitA, $unitA, 'high', 901), 'SOD_SELF_APPROVAL_FORBIDDEN', 'Trigger refuses self-approval by a non-exempt user (high)');
} finally {
    $mig->rollBack();
}
$mig->beginTransaction();
try {
    TestAssert::throws(static fn () => $insDest($approver, $approver, 'medium', 902), 'SOD_SELF_APPROVAL_FORBIDDEN', 'Trigger refuses self-approval by an approver (medium)');
} finally {
    $mig->rollBack();
}
$mig->beginTransaction();
try {
    $insDest($unitA, $unitA, 'low', 903);
    TestAssert::true(true, 'Trigger allows low-risk self-approval (unchanged rule)');
    $insDest($admin, $admin, 'high', 904);
    TestAssert::true(true, 'Trigger allows self-approval by an SoD-exempt admin');
    // Exemption revoked later: lifecycle updates that do not touch approver/proposer/risk still succeed
    $mig->prepare('UPDATE shortlink.user_role_assignments SET revoked_at = now() WHERE id = :id')->execute([':id' => $adminAssignmentId]);
    $n = $mig->prepare("UPDATE shortlink.link_destinations SET status = 'superseded' WHERE link_id = :l AND version = 904");
    $n->execute([':l' => $a['id']]);
    TestAssert::same(1, $n->rowCount(), 'Superseding a historical self-approved row works after the exemption is revoked');
    TestAssert::throws(
        static function () use ($mig, $a, $unitB): void {
            $mig->prepare('UPDATE shortlink.link_destinations SET proposed_by = :p, approved_by = :p WHERE link_id = :l AND version = 904')
                ->execute([':p' => $unitB, ':l' => $a['id']]);
        },
        'SOD_SELF_APPROVAL_FORBIDDEN',
        'Changing approver/proposer re-checks SoD'
    );
} finally {
    $mig->rollBack();
}
TestAssert::same(0, (int) $mig->query("SELECT count(*) FROM pg_constraint WHERE conrelid = 'shortlink.link_destinations'::regclass AND pg_get_constraintdef(oid) LIKE '%approved_by <> proposed_by%'")->fetchColumn(), 'Former SoD CHECK constraint is gone (replaced by the trigger)');

// ---------------------------------------------------------------------------------------------------------
// 6b. Upgrade patch works on single-user hosting too (production installed by deploy-ssh.sh has no awshortlink_*
//     roles): no unconditional SET ROLE / TO awshortlink_* outside the role-detecting DO blocks (v1.5.1 fix).
// ---------------------------------------------------------------------------------------------------------
$patchSql = (string) file_get_contents(dirname(__DIR__) . '/database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql');
$patchCode = implode("\n", array_filter(explode("\n", $patchSql), static fn (string $l): bool => !str_starts_with(ltrim($l), '--')));
TestAssert::true(preg_match('/^\s*SET\s+(LOCAL\s+)?ROLE\s+awshortlink_/mi', $patchCode) !== 1, 'Patch has no unconditional SET ROLE awshortlink_* (single-user hosting)');
TestAssert::true(preg_match('/^\s*(GRANT|CREATE POLICY)[^\n]*\bTO\s+awshortlink_/mi', $patchCode) !== 1, 'Patch has no unconditional GRANT/CREATE POLICY TO awshortlink_* (single-user hosting)');
TestAssert::contains("pg_has_role(current_user, 'awshortlink_owner', 'MEMBER')", $patchCode, 'Patch assumes the owner role only when the running user may');
TestAssert::contains("THEN 'awshortlink_app' ELSE 'PUBLIC' END", $patchCode, 'Patch targets PUBLIC when awshortlink_app does not exist');

// ---------------------------------------------------------------------------------------------------------
// 7. Posture and audit chain
// ---------------------------------------------------------------------------------------------------------
$posture = PostgreSql::introspectSecurityPosture($app);
TestAssert::same(6, $posture['link_scope_policies'], 'Posture: six creator-scope policies use the full-link-scope predicate');
TestAssert::same(true, $posture['link_scope_enforced'], 'Posture: link scope enforced');
TestAssert::same(true, $posture['sod_trigger_present'], 'Posture: SoD trigger present');
$report = RlsContext::systemGlobal(Migrator::USER_PLATFORM_OWNER)->run(static fn (PDO $db): array => AuditChainVerifier::verify($db));
TestAssert::true($report['valid'], 'Audit hash chain valid');
TestAssert::true(LinkExpiry::todayWib() !== '', 'Helper available');

echo sprintf("    [PASS] 19_admin_full_scope_sod_smoke.php (%d assertions)\n", TestAssert::$assertions);
