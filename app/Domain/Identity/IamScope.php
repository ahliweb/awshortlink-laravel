<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\AccessControl\Gate\AuthorizationPipeline;
use App\Domain\AccessControl\SelfOnlyRoles;
use App\Domain\Audit\AuditWriter;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use PDO;
use Throwable;

/**
 * Unit scope of the IAM screens (Pengguna, Unit Organisasi, Peran, Log Audit) and their POST handlers (issue #87
 * item 3, issue #85, DEC-029).
 *
 * The admin handlers used to open `RlsContext::systemGlobal()` for every IAM action and to label the audit
 * attribute with the root unit, so any signed-in account could list and change every user, and an Admin Unit could
 * neither be refused nor scoped correctly. The rules now are:
 *
 *   1. The actor must hold every permission the action needs (AuthorizationPipeline, fail closed, audited).
 *   2. The unit that matters for authorization is the unit of the TARGET (the user's own active units), never a
 *      hard-coded root unit. An actor with a global assignment may act on any user; every other actor only on users
 *      that have an active membership or assignment inside the actor's expanded unit scope (`unit` or
 *      `unit_descendants`), and never on an account that holds a global assignment or is a protected owner.
 *   3. The write runs in the actor's REAL RLS context (`rls_context` of the pipeline), so PostgreSQL enforces the same
 *      scope a second time. Reads that only decide authorization (target facts) use the diagnostic global context
 *      exactly like AuthorizationPipeline does; they never return rows to the caller.
 *   4. Role grants by a non-global actor stay inside the `grantable` ceiling of their roles and inside their units.
 *   5. Self-only roles (`authenticated_user`, matrix "US = S") never add a unit or global reach to the scope: a holder
 *      of only such roles has an empty scope (the actor's own account stays reachable through PERMITTED_SELF and the
 *      own-row RLS policy), a holder of a managing role as well keeps exactly the scope of that managing role.
 *
 * Pure decision helpers ({@see decide()}, {@see roleWithinCeiling()}) take plain arrays so they are unit-testable.
 */
final class IamScope
{
    /**
     * Roles whose holders have a global IAM mandate whatever the scope_type of the assignment: the matrix in
     * docs/access-control.md gives Admin Utama (AD) "G" (global) for every IAM permission, and the UI invitation
     * flow stores org_admin as scope_type = 'unit' on the root unit. Same role-key based precedent as
     * LinkOwnership::hasFullLinkScope() (ADR-0010). platform_owner and protected owners are global through their
     * own global assignment and are unchanged.
     *
     * @var list<string>
     */
    public const GLOBAL_MANDATE_ROLES = ['org_admin'];

    /**
     * Roles whose IAM permissions are "US = S" (own account only, issue #95, DEC-032): the permissions stay in the
     * matrix, but an assignment of these roles never contributes a unit to the actor's scope (see
     * {@see withoutSelfOnlyUnits()}). One list shared with the access inspector ({@see SelfOnlyRoles}).
     *
     * @var list<string>
     */
    public const SELF_ONLY_ROLES = SelfOnlyRoles::KEYS;

    public const DENY_OUTSIDE_SCOPE = 'IAM_DENY_OUTSIDE_UNIT_SCOPE';
    public const DENY_PRIVILEGED_TARGET = 'IAM_DENY_PRIVILEGED_TARGET';
    public const DENY_TARGET_NOT_FOUND = 'IAM_TARGET_NOT_FOUND';
    public const DENY_ROLE_CEILING = 'IAM_DENY_ROLE_CEILING';
    public const DENY_UNIT_OUT_OF_SCOPE = 'IAM_DENY_UNIT_OUT_OF_SCOPE';

    /**
     * Evaluates every permission for the actor and returns the actor's scope.
     *
     * @param list<string> $permissions
     * @return array{
     *   permitted: bool,
     *   reason_code: string,
     *   global: bool,
     *   unit_ids: list<string>,
     *   grantable: list<string>,
     *   roles: list<string>,
     *   rls: ?RlsContext,
     *   self_only: bool,
     *   self_rls: ?RlsContext
     * }
     */
    public static function actor(
        string $actorId,
        array $permissions,
        string $resourceType = 'users',
        ?PDO $pdo = null,
        bool $recordAudit = true,
    ): array {
        $scope = [
            'permitted' => false,
            'reason_code' => 'RBAC_PERMISSION_DENIED',
            'global' => false,
            'unit_ids' => [],
            'grantable' => [],
            'roles' => [],
            'rls' => null,
            'self_only' => false,
            'self_rls' => null,
        ];
        foreach ($permissions as $permission) {
            $eval = AuthorizationPipeline::evaluate(
                actorId: $actorId,
                permissionKey: $permission,
                resourceType: $resourceType,
                pdo: $pdo,
                recordAudit: $recordAudit,
            );
            if (!$eval['permitted'] || $eval['rls_context'] === null) {
                $scope['reason_code'] = (string) $eval['reason_code'];

                return $scope;
            }
            $scope['global'] = (bool) $eval['is_global_scope'];
            $scope['unit_ids'] = array_values(array_unique(array_map('strval', $eval['expanded_unit_ids'])));
            sort($scope['unit_ids'], SORT_STRING);
            $scope['grantable'] = array_values(array_unique(array_map('strval', $eval['grantable_permissions'])));
            $scope['roles'] = array_values(array_unique(array_map('strval', $eval['matched_roles'])));
            $scope['rls'] = $eval['rls_context'];
        }
        $scope = self::withoutSelfOnlyUnits($actorId, $scope, $permissions, $pdo);
        if ($scope['rls'] !== null && !$scope['global'] && array_intersect(self::GLOBAL_MANDATE_ROLES, $scope['roles']) !== []) {
            // Global IAM mandate by role key (see GLOBAL_MANDATE_ROLES): read and write in a global RLS context, because
            // the policies only see the units of the assignment (e.g. the root unit alone). Active units are listed
            // in the diagnostic global context, like AuthorizationPipeline does for global scope.
            $allUnits = RlsContext::systemGlobal($actorId)->run(
                static fn (PDO $tx): array => array_map('strval', $tx->query("SELECT id::text FROM shortlink.units WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN)),
                $pdo ?? PostgreSql::connection()
            );
            $allUnits = array_values(array_unique(array_merge($scope['unit_ids'], $allUnits)));
            sort($allUnits, SORT_STRING);
            $scope['global'] = true;
            $scope['unit_ids'] = $allUnits;
            $scope['rls'] = RlsContext::forActor($actorId, $allUnits, true);
        }
        $scope['permitted'] = $scope['rls'] !== null;
        $scope['reason_code'] = $scope['permitted'] ? 'PERMITTED_RBAC_AND_ABAC' : 'RBAC_PERMISSION_DENIED';

        return $scope;
    }

    /**
     * Removes what self-only roles (SELF_ONLY_ROLES) contributed to an evaluated scope. The pipeline folds EVERY active
     * assignment and membership into `expanded_unit_ids`, so a staff member who holds only `authenticated_user` in unit A
     * would otherwise reach every colleague of unit A (edit, suspend, reset password, MFA, revoke sessions) and see them
     * in the lists. Rebuilt scope:
     *   - no managing (non self-only) role: no unit, not global, empty RLS units (only the own row stays reachable);
     *   - at least one managing role: units from the managing assignments (`unit`, `unit_descendants` with closure,
     *     `global`) plus the active memberships, exactly as the pipeline computes them minus the self-only assignments.
     * The RLS link scope of the evaluated context (review permissions) is preserved.
     *
     * A "managing" assignment is one of a non self-only role that itself holds EVERY permission being evaluated (same
     * role-permission source as the pipeline); an editor assignment does not manage users just because the actor also
     * holds `authenticated_user` (the Inspector's peerScope() applies the same rule to `access.inspect`).
     *
     * @param array<string, mixed> $scope
     * @param list<string> $permissions
     * @return array<string, mixed>
     */
    private static function withoutSelfOnlyUnits(string $actorId, array $scope, array $permissions, ?PDO $pdo): array
    {
        if ($scope['rls'] === null || array_intersect(self::SELF_ONLY_ROLES, $scope['roles']) === []) {
            return $scope;
        }
        $facts = RlsContext::systemGlobal($actorId)->run(
            static function (PDO $tx) use ($actorId, $permissions): array {
                $needed = array_values(array_unique($permissions));
                $st = $tx->prepare(
                    "SELECT r.key AS role_key, a.scope_type, a.unit_id::text AS unit_id
                     FROM shortlink.user_role_assignments a
                     JOIN shortlink.roles r ON r.id = a.role_id
                     WHERE a.user_id = :u AND a.revoked_at IS NULL AND r.status = 'active'
                       AND a.valid_from <= now() AND (a.valid_until IS NULL OR a.valid_until > now())
                       AND (SELECT count(DISTINCT p.key) FROM shortlink.role_permissions rp
                            JOIN shortlink.permissions p ON p.id = rp.permission_id
                            WHERE rp.role_id = r.id AND p.key = ANY (CAST(:perms AS text[]))) = :n"
                );
                $st->execute([':u' => $actorId, ':perms' => '{' . implode(',', $needed) . '}', ':n' => count($needed)]);
                $managing = array_values(array_filter(
                    $st->fetchAll(PDO::FETCH_ASSOC),
                    static fn (array $a): bool => !SelfOnlyRoles::isSelfOnly((string) $a['role_key'])
                ));
                if ($managing === []) {
                    // own units (membership or any assignment), used only for the self-account audit context
                    $own = $tx->prepare(
                        "SELECT unit_id::text FROM shortlink.user_unit_memberships
                         WHERE user_id = :u AND status = 'active' AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())
                         UNION
                         SELECT unit_id::text FROM shortlink.user_role_assignments
                         WHERE user_id = :u AND revoked_at IS NULL AND unit_id IS NOT NULL
                           AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())"
                    );
                    $own->execute([':u' => $actorId]);

                    return ['managing' => false, 'global' => false, 'units' => [], 'own' => array_values(array_unique(array_map('strval', $own->fetchAll(PDO::FETCH_COLUMN))))];
                }
                $global = false;
                $direct = [];
                $roots = [];
                foreach ($managing as $a) {
                    $unit = $a['unit_id'] !== null ? (string) $a['unit_id'] : null;
                    if ((string) $a['scope_type'] === 'global') {
                        $global = true;
                    } elseif ($unit !== null && (string) $a['scope_type'] === 'unit') {
                        $direct[] = $unit;
                    } elseif ($unit !== null && (string) $a['scope_type'] === 'unit_descendants') {
                        $direct[] = $unit;
                        $roots[] = $unit;
                    }
                }
                $mem = $tx->prepare(
                    "SELECT unit_id::text FROM shortlink.user_unit_memberships
                     WHERE user_id = :u AND status = 'active' AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())"
                );
                $mem->execute([':u' => $actorId]);
                $units = array_merge($direct, array_map('strval', $mem->fetchAll(PDO::FETCH_COLUMN)));
                $roots = array_values(array_unique($roots));
                if ($roots !== []) {
                    $ph = implode(',', array_fill(0, count($roots), '?'));
                    $cl = $tx->prepare("SELECT DISTINCT descendant_id::text FROM shortlink.unit_closure WHERE ancestor_id IN ($ph)");
                    $cl->execute($roots);
                    $units = array_merge($units, array_map('strval', $cl->fetchAll(PDO::FETCH_COLUMN)));
                }
                if ($global) {
                    $units = array_merge($units, array_map('strval', $tx->query("SELECT id::text FROM shortlink.units WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN)));
                }
                $units = array_values(array_unique($units));
                sort($units, SORT_STRING);

                return ['managing' => true, 'global' => $global, 'units' => $units, 'own' => []];
            },
            $pdo ?? PostgreSql::connection()
        );
        $rls = RlsContext::forActor($actorId, $facts['units'], $facts['global']);
        if (!$scope['rls']->restrictsToOwnLinks()) {
            $rls = $rls->withAllLinks();
        }
        if (!$facts['managing']) {
            // Only for writing the audit row of an action over the holder's OWN account (see authorizeUserMutation):
            // the audit insert (RETURNING) must see its own unit, which the empty list context cannot.
            $scope['self_only'] = true;
            $scope['self_rls'] = RlsContext::forActor($actorId, $facts['own'] ?? [], false);
        }
        $scope['global'] = $facts['global'];
        $scope['unit_ids'] = $facts['units'];
        $scope['rls'] = $rls;

        return $scope;
    }

    /**
     * Active units and privilege flags of one user, read in the diagnostic global context (authorization input only).
     *
     * @return array{id: string, status: string, protected_owner: bool, unit_ids: list<string>, has_global: bool}|null
     */
    public static function targetFacts(string $actorId, string $targetUserId, ?PDO $pdo = null): ?array
    {
        if (!UuidV7::isValid($targetUserId)) {
            return null;
        }

        return RlsContext::systemGlobal($actorId)->run(
            static function (PDO $tx) use ($targetUserId): ?array {
                $st = $tx->prepare('SELECT id::text AS id, status, is_protected_owner FROM shortlink.users WHERE id = :id');
                $st->execute([':id' => $targetUserId]);
                $user = $st->fetch(PDO::FETCH_ASSOC);
                if (!is_array($user)) {
                    return null;
                }
                $units = $tx->prepare(
                    "SELECT unit_id::text FROM shortlink.user_unit_memberships
                     WHERE user_id = :u AND status = 'active' AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())
                     UNION
                     SELECT unit_id::text FROM shortlink.user_role_assignments
                     WHERE user_id = :u AND revoked_at IS NULL AND unit_id IS NOT NULL
                       AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())"
                );
                $units->execute([':u' => $targetUserId]);
                $unitIds = array_values(array_unique(array_map('strval', $units->fetchAll(PDO::FETCH_COLUMN))));
                sort($unitIds, SORT_STRING);
                $glob = $tx->prepare(
                    "SELECT 1 FROM shortlink.user_role_assignments
                     WHERE user_id = :u AND scope_type = 'global' AND revoked_at IS NULL
                       AND valid_from <= now() AND (valid_until IS NULL OR valid_until > now())
                     LIMIT 1"
                );
                $glob->execute([':u' => $targetUserId]);
                $protected = $user['is_protected_owner'];

                return [
                    'id' => (string) $user['id'],
                    'status' => (string) $user['status'],
                    'protected_owner' => $protected === true || $protected === 't' || $protected === 1 || $protected === '1' || $protected === 'true',
                    'unit_ids' => $unitIds,
                    'has_global' => $glob->fetchColumn() !== false,
                ];
            },
            $pdo ?? PostgreSql::connection()
        );
    }

    /**
     * Pure scope decision for one target.
     *
     * @param array{global: bool, unit_ids: list<string>} $scope
     * @param array{id: string, protected_owner: bool, unit_ids: list<string>, has_global: bool}|null $facts
     * @return array{ok: bool, reason_code: string, unit_id: ?string}
     */
    public static function decide(array $scope, ?array $facts, string $actorId): array
    {
        if ($facts === null) {
            return ['ok' => false, 'reason_code' => self::DENY_TARGET_NOT_FOUND, 'unit_id' => null];
        }
        if ($scope['global']) {
            return ['ok' => true, 'reason_code' => 'PERMITTED', 'unit_id' => $facts['unit_ids'][0] ?? null];
        }
        $inScope = array_values(array_intersect($facts['unit_ids'], $scope['unit_ids']));
        if ($facts['id'] === $actorId) {
            return ['ok' => true, 'reason_code' => 'PERMITTED_SELF', 'unit_id' => $inScope[0] ?? ($facts['unit_ids'][0] ?? null)];
        }
        if ($inScope === []) {
            return ['ok' => false, 'reason_code' => self::DENY_OUTSIDE_SCOPE, 'unit_id' => null];
        }
        if ($facts['has_global'] || $facts['protected_owner']) {
            return ['ok' => false, 'reason_code' => self::DENY_PRIVILEGED_TARGET, 'unit_id' => null];
        }

        return ['ok' => true, 'reason_code' => 'PERMITTED', 'unit_id' => $inScope[0]];
    }

    /**
     * Authorizes a mutation of one user: permissions first, then the target's unit scope.
     *
     * @param list<string> $permissions
     * @param array{id: string, status: string, protected_owner: bool, unit_ids: list<string>, has_global: bool}|null $facts pre-fetched facts
     * @return array{ok: bool, reason_code: string, unit_id: ?string, scope: array<string, mixed>, facts: ?array<string, mixed>, rls: ?RlsContext}
     */
    public static function authorizeUserMutation(
        string $actorId,
        string $targetUserId,
        array $permissions,
        ?PDO $pdo = null,
        ?array $facts = null,
    ): array {
        $scope = self::actor($actorId, $permissions, 'users', $pdo);
        if (!$scope['permitted']) {
            return ['ok' => false, 'reason_code' => $scope['reason_code'], 'unit_id' => null, 'scope' => $scope, 'facts' => null, 'rls' => null];
        }
        $facts ??= self::targetFacts($actorId, $targetUserId, $pdo);
        $decision = self::decide($scope, $facts, $actorId);
        if (!$decision['ok']) {
            self::recordDenial($actorId, $permissions[0] ?? 'users.update', $facts['unit_ids'][0] ?? null, $decision['reason_code'], $pdo);
        }

        $rls = $decision['ok'] ? $scope['rls'] : null;
        if ($rls !== null && $decision['reason_code'] === 'PERMITTED_SELF' && $scope['self_only'] && $scope['self_rls'] !== null) {
            // A holder of only self-only roles acting on its own account: the transaction needs the actor's own unit
            // (audit row visibility, RLS-019). The decision above already restricted the target to the actor itself.
            $rls = $scope['self_rls'];
        }

        return [
            'ok' => $decision['ok'],
            'reason_code' => $decision['reason_code'],
            'unit_id' => $decision['unit_id'],
            'scope' => $scope,
            'facts' => $facts,
            'rls' => $rls,
        ];
    }

    /** Whether `$unitId` may be used as the unit of a new user or assignment by this actor. */
    public static function unitAllowed(array $scope, string $unitId): bool
    {
        return $scope['global'] || in_array($unitId, $scope['unit_ids'], true);
    }

    /**
     * Pure ceiling check for a role grant: every permission of the role must be in the actor's `grantable` list.
     * `platform_owner` is never grantable here (only an actor that is itself platform_owner may).
     *
     * @param list<string> $rolePermissions
     * @param array{global: bool, grantable: list<string>, roles: list<string>} $scope
     */
    public static function roleWithinCeiling(array $scope, string $roleKey, array $rolePermissions): bool
    {
        if ($roleKey === 'platform_owner') {
            return in_array('platform_owner', $scope['roles'], true);
        }
        if ($scope['global']) {
            return true; // unchanged for global accounts (org_admin, owner): the ceiling is enforced for unit-scoped actors
        }
        foreach ($rolePermissions as $permission) {
            if (!in_array($permission, $scope['grantable'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Roles the actor may offer in a form (and the handlers accept): active, not platform_owner unless the actor is
     * one, within the ceiling for unit-scoped actors.
     *
     * @param array{global: bool, grantable: list<string>, roles: list<string>} $scope
     * @return list<array<string, mixed>> id, key, label
     */
    public static function assignableRoles(PDO $tx, array $scope): array
    {
        $roles = $tx->query(
            "SELECT r.id, r.key, r.label,
                    coalesce((SELECT array_agg(p.key) FROM shortlink.role_permissions rp
                              JOIN shortlink.permissions p ON p.id = rp.permission_id
                              WHERE rp.role_id = r.id), '{}') AS perms
             FROM shortlink.roles r
             WHERE r.status = 'active'
             ORDER BY r.label ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($roles as $r) {
            $key = (string) $r['key'];
            if ($key === 'platform_owner') {
                continue;
            }
            $perms = array_values(array_filter(
                explode(',', trim((string) $r['perms'], '{}')),
                static fn (string $p): bool => $p !== ''
            ));
            if (self::roleWithinCeiling($scope, $key, $perms)) {
                $out[] = ['id' => $r['id'], 'key' => $key, 'label' => $r['label']];
            }
        }

        return $out;
    }

    /**
     * Role permission keys, read under the actor's own context (roles and permissions are readable by every actor).
     *
     * @return list<string>|null null when the role does not exist or is inactive
     */
    public static function rolePermissions(PDO $tx, string $roleKey): ?array
    {
        $st = $tx->prepare("SELECT id FROM shortlink.roles WHERE key = :k AND status = 'active'");
        $st->execute([':k' => $roleKey]);
        $roleId = $st->fetchColumn();
        if ($roleId === false) {
            return null;
        }
        $ps = $tx->prepare(
            'SELECT p.key FROM shortlink.role_permissions rp JOIN shortlink.permissions p ON p.id = rp.permission_id WHERE rp.role_id = :r'
        );
        $ps->execute([':r' => $roleId]);

        return array_values(array_map('strval', $ps->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Among `$userIds`, those a unit-scoped actor must not be offered management actions for (global assignment or
     * protected owner). Diagnostic read; returns ids only.
     *
     * @param list<string> $userIds
     * @return list<string>
     */
    public static function privilegedUserIds(string $actorId, array $userIds, ?PDO $pdo = null): array
    {
        $userIds = array_values(array_filter($userIds, static fn (string $id): bool => UuidV7::isValid($id)));
        if ($userIds === []) {
            return [];
        }

        return RlsContext::systemGlobal($actorId)->run(
            static function (PDO $tx) use ($userIds): array {
                $ph = implode(',', array_fill(0, count($userIds), '?'));
                $st = $tx->prepare(
                    "SELECT u.id::text FROM shortlink.users u
                     WHERE u.id IN ($ph)
                       AND (u.is_protected_owner = true
                            OR EXISTS (SELECT 1 FROM shortlink.user_role_assignments a
                                       WHERE a.user_id = u.id AND a.scope_type = 'global' AND a.revoked_at IS NULL
                                         AND a.valid_from <= now() AND (a.valid_until IS NULL OR a.valid_until > now())))"
                );
                $st->execute($userIds);

                return array_values(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)));
            },
            $pdo ?? PostgreSql::connection()
        );
    }

    /** Best-effort access-decision audit row for a scope refusal (never throws, never widens anything). */
    public static function recordDenial(string $actorId, string $permission, ?string $unitId, string $reasonCode, ?PDO $pdo = null): void
    {
        try {
            RlsContext::systemGlobal($actorId)->run(
                static function (PDO $tx) use ($actorId, $permission, $unitId, $reasonCode): void {
                    AuditWriter::recordAccessDecision(
                        db: $tx,
                        actorId: $actorId,
                        unitId: $unitId,
                        permission: $permission,
                        resourceType: 'users',
                        verdict: 'deny',
                        reasonCode: $reasonCode,
                    );
                },
                $pdo ?? PostgreSql::connection()
            );
        } catch (Throwable) {
            // an audit failure must not turn a refusal into an error page
        }
    }
}
