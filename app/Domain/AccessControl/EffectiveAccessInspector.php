<?php

declare(strict_types=1);

namespace App\Domain\AccessControl;

use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\AccessControl\Gate\AuthorizationPipeline;
use App\Domain\Audit\AuditWriter;
use App\Support\UuidV7;
use PDO;
use RuntimeException;

/**
 * Redacted Effective Access Inspector (SPEC-06, API-050, UI-016, #42, TST-019).
 *
 * Inspects why a target user is permitted or denied a specific permission on a resource
 * without ever exposing password hashes, MFA secrets, or session tokens.
 *
 * Scope rule (issue #84): a non-global inspector may inspect only themselves or a subject holding an active unit
 * membership or unit-scoped role assignment inside the inspector's peer scope (assignments of roles holding `access.inspect`, never self-only roles such as `authenticated_user`, PERM-052 US = S); a `unit_id` resource
 * attribute must lie inside that scope as well. A violation raises `ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE` before any
 * subject data is read, and the subject's existence is not revealed.
 */
final class EffectiveAccessInspector
{
    /**
     * Roles that hold `access.inspect` for the holder only (PERM-052: US = S, "diri sendiri saja"). Their assignments
     * never widen the peer scope, whatever the assignment scope type (an `authenticated_user` assigned `global` or
     * to a unit still inspects only themselves). The list lives in {@see SelfOnlyRoles}, shared with IamScope.
     *
     * @var list<string>
     */
    public const SELF_ONLY_ROLES = SelfOnlyRoles::KEYS;

    /**
     * Roles whose active assignment, with any scope type, gives global peer reach (PERM-052: AD = G; role-key based
     * precedent of ADR-0010, where `org_admin` is a global mandate even when invited with a unit scope).
     * `auditor` (AU = G/U) is deliberately not listed: it follows the scope of its assignment.
     *
     * @var list<string>
     */
    public const GLOBAL_MANDATE_ROLES = ['org_admin'];

    /**
     * @param array<string, mixed> $resourceAttributes
     * @return array{
     *   inspected_by: string,
     *   subject_user_id: string,
     *   permission_key: string,
     *   resource_type: string,
     *   verdict: 'allow'|'deny',
     *   reason_code: string,
     *   identity_state: array{status: string, mfa_verified: bool},
     *   matched_roles: list<string>,
     *   expanded_unit_ids: list<string>,
     *   is_global_scope: bool,
     *   abac_trace: list<array<string, mixed>>,
     *   rls_posture_summary: array{enforced: bool, scope: string, unit_count: int},
     *   redacted_fields: list<string>
     * }
     */
    public static function inspect(
        string $inspectorActorId,
        string $subjectUserId,
        string $permissionKey,
        string $resourceType,
        array $resourceAttributes = [],
        ?bool $simulatedMfaVerified = null,
        ?PDO $pdo = null,
    ): array {
        // First authorize that the inspector holds `access.inspect` (PERM-052). The target unit is deliberately not
        // part of this check: the explicit scope rule below must decide it, with its own error code.
        $inspectorAuth = AuthorizationPipeline::evaluate(
            actorId: $inspectorActorId,
            permissionKey: 'access.inspect',
            resourceType: 'access_inspector',
            resourceAttributes: [],
            pdo: $pdo,
            recordAudit: true
        );

        if (!$inspectorAuth['permitted']) {
            throw new RuntimeException(sprintf(
                'ACCESS_INSPECT_FORBIDDEN: %s',
                (string) $inspectorAuth['reason_code']
            ));
        }

        $targetUnit = isset($resourceAttributes['unit_id']) && $resourceAttributes['unit_id'] !== ''
            ? (string) $resourceAttributes['unit_id']
            : null;
        // Scope comes only from assignments of roles that hold access.inspect (not from every assignment the pipeline
        // folds into expanded_unit_ids), and self-only roles never give peer reach.
        $scope = self::peerScope($inspectorActorId, $pdo);
        $isGlobalInspector = $scope['peer_global'];
        $peerUnits = $scope['peer_units'];
        /** @var list<string> $inspectorUnits units usable as resource unit when inspecting oneself */
        $inspectorUnits = $scope['inspect_units'];
        $isSelf = $inspectorActorId === $subjectUserId;
        $allowedUnits = $isSelf ? $inspectorUnits : $peerUnits;

        if (!$isGlobalInspector) {
            $inScope = true;
            if ($targetUnit !== null && !in_array($targetUnit, $allowedUnits, true)) {
                $inScope = false;
            }
            if ($inScope && !$isSelf) {
                $inScope = UuidV7::isValid($subjectUserId)
                    && array_intersect(self::subjectUnitIds($inspectorActorId, $subjectUserId, $pdo), $peerUnits) !== [];
            }
            if (!$inScope) {
                RlsContext::systemGlobal($inspectorActorId)->run(
                    static function (PDO $db) use ($inspectorActorId, $targetUnit, $allowedUnits): void {
                        AuditWriter::recordAccessDecision(
                            db: $db,
                            actorId: $inspectorActorId,
                            unitId: $targetUnit !== null && in_array($targetUnit, $allowedUnits, true) ? $targetUnit : null,
                            permission: 'access.inspect',
                            resourceType: 'access_inspector',
                            verdict: 'deny',
                            reasonCode: 'ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE',
                        );
                    },
                    $pdo
                );
                throw new RuntimeException('ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE: Cannot inspect user/resource outside unit scope.');
            }
        }

        $eval = AuthorizationPipeline::evaluate(
            actorId: $subjectUserId,
            permissionKey: $permissionKey,
            resourceType: $resourceType,
            resourceAttributes: $resourceAttributes,
            sessionMfaVerified: $simulatedMfaVerified,
            pdo: $pdo,
            recordAudit: true
        );

        // Every inspection leaves a hash-chained audit event attributed to the inspector (the permit path of a
        // medium-risk permission is otherwise not written to access_decision_audit).
        RlsContext::systemGlobal($inspectorActorId)->run(
            static function (PDO $db) use ($inspectorActorId, $subjectUserId, $permissionKey, $resourceType, $targetUnit, $eval): void {
                AuditWriter::recordMutation(
                    db: $db,
                    actorId: $inspectorActorId,
                    action: 'access.inspect',
                    subjectType: 'user',
                    subjectId: UuidV7::isValid($subjectUserId) ? $subjectUserId : null,
                    unitId: $targetUnit,
                    reason: sprintf(
                        'permission=%s resource_type=%s verdict=%s reason_code=%s',
                        $permissionKey,
                        $resourceType,
                        (string) $eval['verdict'],
                        (string) $eval['reason_code']
                    ),
                );
            },
            $pdo
        );

        // A non-global inspector only sees the part of the subject's unit scope that lies inside their own scope.
        /** @var list<string> $subjectUnits */
        $subjectUnits = $eval['expanded_unit_ids'];
        if (!$isGlobalInspector) {
            $subjectUnits = array_values(array_intersect($subjectUnits, $allowedUnits));
        }

        return [
            'inspected_by' => $inspectorActorId,
            'subject_user_id' => $subjectUserId,
            'permission_key' => $permissionKey,
            'resource_type' => $resourceType,
            'verdict' => $eval['verdict'],
            'reason_code' => $eval['reason_code'],
            'identity_state' => [
                'status' => (string) ($eval['actor']['status'] ?? 'unknown'),
                'mfa_verified' => (bool) ($eval['actor']['mfa_verified'] ?? false),
            ],
            'matched_roles' => $eval['matched_roles'],
            'expanded_unit_ids' => $subjectUnits,
            'is_global_scope' => $eval['is_global_scope'],
            'abac_trace' => $eval['abac_trace'],
            'rls_posture_summary' => [
                'enforced' => true,
                'scope' => $eval['is_global_scope'] ? 'global' : 'unit',
                'unit_count' => count($subjectUnits),
            ],
            'redacted_fields' => [
                'password_hash',
                'mfa_secret_encrypted',
                'session_token',
                'api_credential_secret_hash',
            ],
        ];
    }

    /**
     * What the inspector may pick in the form: the permitted subjects (active users) and the units usable as the
     * resource unit. Global inspectors see every active user and unit; unit-scoped inspectors see themselves and the
     * active users with a membership or unit assignment inside their scope; nobody else is listed.
     *
     * @return array{
     *   permitted: bool,
     *   is_global: bool,
     *   unit_ids: list<string>,
     *   peer_unit_ids: list<string>,
     *   subjects: list<array{id: string, name: string, email: string}>,
     *   units: list<array{id: string, code: string, name: string}>
     * }
     */
    public static function inspectionScope(string $inspectorActorId, ?PDO $pdo = null): array
    {
        $auth = AuthorizationPipeline::evaluate(
            actorId: $inspectorActorId,
            permissionKey: 'access.inspect',
            resourceType: 'access_inspector',
            resourceAttributes: [],
            pdo: $pdo,
            recordAudit: false
        );
        if (!$auth['permitted']) {
            return ['permitted' => false, 'is_global' => false, 'unit_ids' => [], 'peer_unit_ids' => [], 'subjects' => [], 'units' => []];
        }

        $scope = self::peerScope($inspectorActorId, $pdo);
        $isGlobal = $scope['peer_global'];
        $unitIds = $scope['peer_units'];
        $selfUnitIds = $scope['inspect_units'];

        return RlsContext::systemGlobal($inspectorActorId)->run(
            static function (PDO $db) use ($inspectorActorId, $isGlobal, $unitIds, $selfUnitIds): array {
                $subjects = [];
                if ($isGlobal) {
                    $st = $db->query("SELECT id::text AS id, name, email FROM shortlink.users WHERE status = 'active' ORDER BY name, email");
                } elseif ($unitIds === []) {
                    $st = $db->prepare("SELECT id::text AS id, name, email FROM shortlink.users WHERE id = :self AND status = 'active'");
                    $st->execute([':self' => $inspectorActorId]);
                } else {
                    $ph = implode(',', array_fill(0, count($unitIds), '?'));
                    $st = $db->prepare(
                        "SELECT u.id::text AS id, u.name, u.email
                         FROM shortlink.users u
                         WHERE u.status = 'active'
                           AND (u.id = ?
                                OR u.id IN (SELECT m.user_id FROM shortlink.user_unit_memberships m
                                            WHERE m.status = 'active' AND m.valid_from <= now()
                                              AND (m.valid_until IS NULL OR m.valid_until > now())
                                              AND m.unit_id::text IN ($ph))
                                OR u.id IN (SELECT a.user_id FROM shortlink.user_role_assignments a
                                            JOIN shortlink.roles r ON r.id = a.role_id
                                            WHERE a.revoked_at IS NULL AND r.status = 'active'
                                              AND a.valid_from <= now() AND (a.valid_until IS NULL OR a.valid_until > now())
                                              AND a.scope_type IN ('unit', 'unit_descendants')
                                              AND a.unit_id::text IN ($ph)))
                         ORDER BY u.name, u.email"
                    );
                    $st->execute(array_merge([$inspectorActorId], $unitIds, $unitIds));
                }
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $subjects[] = ['id' => (string) $row['id'], 'name' => (string) $row['name'], 'email' => (string) $row['email']];
                }

                $units = [];
                $unitChoices = $selfUnitIds;
                if ($isGlobal || $unitChoices !== []) {
                    if ($isGlobal) {
                        $ust = $db->query("SELECT id::text AS id, code, name FROM shortlink.units WHERE status = 'active' ORDER BY name");
                    } else {
                        $ph = implode(',', array_fill(0, count($unitChoices), '?'));
                        $ust = $db->prepare("SELECT id::text AS id, code, name FROM shortlink.units WHERE id::text IN ($ph) ORDER BY name");
                        $ust->execute($unitChoices);
                    }
                    foreach ($ust->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $units[] = ['id' => (string) $row['id'], 'code' => (string) $row['code'], 'name' => (string) $row['name']];
                    }
                }

                return ['permitted' => true, 'is_global' => $isGlobal, 'unit_ids' => $selfUnitIds, 'peer_unit_ids' => $unitIds, 'subjects' => $subjects, 'units' => $units];
            },
            $pdo
        );
    }

    /**
     * Inspection scope of an inspector, derived ONLY from their active assignments of roles that hold `access.inspect`
     * (the pipeline's expanded_unit_ids also folds in every other assignment, e.g. an editor role elsewhere).
     * - `peer_global` / `peer_units`: reach over other users; self-only roles (`SELF_ONLY_ROLES`) contribute nothing.
     * - `inspect_units`: units the inspector may name as resource unit when inspecting themselves (all such roles,
     *   self-only included). Without any peer scope a `unit_id` for another subject is refused.
     *
     * @return array{peer_global: bool, peer_units: list<string>, inspect_units: list<string>}
     */
    private static function peerScope(string $inspectorActorId, ?PDO $pdo): array
    {
        return RlsContext::systemGlobal($inspectorActorId)->run(
            static function (PDO $db) use ($inspectorActorId): array {
                $st = $db->prepare(
                    "SELECT r.key AS role_key, a.scope_type, a.unit_id::text AS unit_id
                     FROM shortlink.user_role_assignments a
                     JOIN shortlink.roles r ON r.id = a.role_id
                     WHERE a.user_id = ? AND a.revoked_at IS NULL AND r.status = 'active'
                       AND a.valid_from <= now() AND (a.valid_until IS NULL OR a.valid_until > now())
                       AND EXISTS (SELECT 1 FROM shortlink.role_permissions rp
                                   JOIN shortlink.permissions p ON p.id = rp.permission_id
                                   WHERE rp.role_id = r.id AND p.key = 'access.inspect')"
                );
                $st->execute([$inspectorActorId]);
                $peerGlobal = false;
                $peerDirect = [];
                $peerRoots = [];
                $inspectDirect = [];
                $inspectRoots = [];
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $selfOnly = in_array((string) $a['role_key'], self::SELF_ONLY_ROLES, true);
                    $scopeType = (string) $a['scope_type'];
                    $unit = $a['unit_id'] !== null ? (string) $a['unit_id'] : null;
                    if (in_array((string) $a['role_key'], self::GLOBAL_MANDATE_ROLES, true)) {
                        $peerGlobal = true;
                    }
                    if ($scopeType === 'global') {
                        $peerGlobal = $peerGlobal || !$selfOnly;
                    } elseif ($unit !== null && ($scopeType === 'unit' || $scopeType === 'unit_descendants')) {
                        $inspectDirect[] = $unit;
                        if (!$selfOnly) {
                            $peerDirect[] = $unit;
                        }
                        if ($scopeType === 'unit_descendants') {
                            $inspectRoots[] = $unit;
                            if (!$selfOnly) {
                                $peerRoots[] = $unit;
                            }
                        }
                    }
                }
                $expand = static function (array $direct, array $roots) use ($db): array {
                    $ids = array_values(array_unique($direct));
                    $roots = array_values(array_unique($roots));
                    if ($roots !== []) {
                        $ph = implode(',', array_fill(0, count($roots), '?'));
                        $cl = $db->prepare("SELECT DISTINCT descendant_id::text FROM shortlink.unit_closure WHERE ancestor_id IN ($ph)");
                        $cl->execute($roots);
                        $ids = array_values(array_unique(array_merge($ids, $cl->fetchAll(PDO::FETCH_COLUMN))));
                    }
                    return $ids;
                };
                $peerUnits = $expand($peerDirect, $peerRoots);
                $inspectUnits = $expand($inspectDirect, $inspectRoots);
                if ($peerGlobal) {
                    $all = $db->query("SELECT id::text FROM shortlink.units WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
                    $peerUnits = array_values(array_unique(array_merge($peerUnits, $all)));
                    $inspectUnits = array_values(array_unique(array_merge($inspectUnits, $all)));
                }
                /** @var list<string> $peerUnits */
                /** @var list<string> $inspectUnits */
                return ['peer_global' => $peerGlobal, 'peer_units' => $peerUnits, 'inspect_units' => $inspectUnits];
            },
            $pdo
        );
    }

    /**
     * Units where the subject holds an active membership or a unit-scoped role assignment (global assignments carry no
     * unit and are intentionally not counted: they never put a subject inside a unit-scoped inspector's reach).
     *
     * @return list<string>
     */
    private static function subjectUnitIds(string $inspectorActorId, string $subjectUserId, ?PDO $pdo): array
    {
        return RlsContext::systemGlobal($inspectorActorId)->run(
            static function (PDO $db) use ($subjectUserId): array {
                $st = $db->prepare(
                    "SELECT m.unit_id::text
                     FROM shortlink.user_unit_memberships m
                     WHERE m.user_id = ? AND m.status = 'active' AND m.valid_from <= now()
                       AND (m.valid_until IS NULL OR m.valid_until > now())
                     UNION
                     SELECT a.unit_id::text
                     FROM shortlink.user_role_assignments a
                     JOIN shortlink.roles r ON r.id = a.role_id
                     WHERE a.user_id = ? AND a.revoked_at IS NULL AND r.status = 'active'
                       AND a.valid_from <= now() AND (a.valid_until IS NULL OR a.valid_until > now())
                       AND a.scope_type IN ('unit', 'unit_descendants') AND a.unit_id IS NOT NULL"
                );
                $st->execute([$subjectUserId, $subjectUserId]);
                /** @var list<string> $ids */
                $ids = $st->fetchAll(PDO::FETCH_COLUMN);
                return $ids;
            },
            $pdo
        );
    }
}
