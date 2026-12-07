<?php

declare(strict_types=1);

namespace App\Domain\Links;

use App\Domain\AccessControl\Database\RlsContext;
use App\Support\PostgreSql;
use PDO;
use RuntimeException;

/**
 * Creator-ownership scope for short links (ADR-0009, ACL-OWN-001..006; amended by ADR-0010).
 *
 * A link can be listed, viewed (detail, QR, analytics, export) and edited only by:
 *   - the account that created it (`shortlink.links.creator_id`), or
 *   - a full-link-scope account (ADR-0010, DEC-025): an `active` user that is `is_protected_owner` OR holds an
 *     active, unrevoked, in-window assignment of `platform_owner`, `org_admin` or `approver`.
 *
 * Everyone else ("Admin Unit" and below: unit_admin, editor, analyst, authenticated_user) sees only
 * their own links. A link that exists but belongs to someone else is reported as "not found" so its existence is
 * not disclosed (no enumeration oracle).
 *
 * This rule is applied ON TOP of the RBAC/ABAC pipeline, never instead of it: an account still needs the
 * action's permission. Separation of duties for approvals is separate: SoD-exempt accounts (owner accounts and
 * `org_admin`, ADR-0010, DEC-026) may approve their own medium/high-risk destination; everyone else may not.
 * The same predicates exist in PostgreSQL (`shortlink.ctx_actor_has_full_link_scope()`,
 * `shortlink.user_is_sod_exempt()`), so the database enforces what this class decides.
 */
final class LinkOwnership
{
    public const OWNER_ROLE_KEY = 'platform_owner';

    /** Roles whose holders see and manage every link (ADR-0010, DEC-025). Keep in sync with the SQL function. */
    public const FULL_SCOPE_ROLE_KEYS = ['platform_owner', 'org_admin', 'approver'];

    /** Roles whose holders may approve their own medium/high-risk destination (ADR-0010, DEC-026). */
    public const SOD_EXEMPT_ROLE_KEYS = ['platform_owner', 'org_admin'];

    public const DENY_CODE = 'LINK_NOT_FOUND';

    private const UUID_RE = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Whether `$actorId` is an owner account (`is_protected_owner` or active `platform_owner`). Must run inside an
     * RLS transaction that can read `users`, `user_role_assignments` and `roles` (`RlsContext::systemGlobal`).
     */
    public static function isOwnerAccount(PDO $tx, ?string $actorId): bool
    {
        return self::hasOwnerFlagOrRole($tx, $actorId, [self::OWNER_ROLE_KEY]);
    }

    /**
     * Whether `$actorId` sees and manages every link (owner account, `org_admin` or `approver`; ADR-0010).
     * Same transaction requirements as {@see isOwnerAccount()}.
     */
    public static function hasFullLinkScope(PDO $tx, ?string $actorId): bool
    {
        return self::hasOwnerFlagOrRole($tx, $actorId, self::FULL_SCOPE_ROLE_KEYS);
    }

    /**
     * Same as {@see hasFullLinkScope()} but opens its own diagnostic transaction.
     */
    public static function resolveFullLinkScope(?string $actorId, ?PDO $pdo = null): bool
    {
        if ($actorId === null || preg_match(self::UUID_RE, $actorId) !== 1) {
            return false;
        }

        return RlsContext::systemGlobal($actorId)->run(
            static fn (PDO $tx): bool => self::hasFullLinkScope($tx, $actorId),
            $pdo ?? PostgreSql::connection()
        );
    }

    /**
     * Whether `$actorId` may approve a medium/high-risk destination they proposed (owner account or `org_admin`;
     * ADR-0010, DEC-026). Opens its own diagnostic transaction; used for UI hints only, the decision is taken by
     * ABAC (`actor.sod_exempt`), the domain service and the database trigger.
     */
    public static function resolveSodExempt(?string $actorId, ?PDO $pdo = null): bool
    {
        if ($actorId === null || preg_match(self::UUID_RE, $actorId) !== 1) {
            return false;
        }

        return RlsContext::systemGlobal($actorId)->run(
            static fn (PDO $tx): bool => self::hasOwnerFlagOrRole($tx, $actorId, self::SOD_EXEMPT_ROLE_KEYS),
            $pdo ?? PostgreSql::connection()
        );
    }

    /**
     * Pure SoD-exemption check on already-resolved identity data (used by the authorization pipeline).
     *
     * @param list<string> $activeRoleKeys
     */
    public static function isSodExemptFromRoles(bool $isProtectedOwner, array $activeRoleKeys): bool
    {
        return $isProtectedOwner || array_intersect(self::SOD_EXEMPT_ROLE_KEYS, $activeRoleKeys) !== [];
    }

    /**
     * @param list<string> $roleKeys
     */
    private static function hasOwnerFlagOrRole(PDO $tx, ?string $actorId, array $roleKeys): bool
    {
        if ($actorId === null || preg_match(self::UUID_RE, $actorId) !== 1 || $roleKeys === []) {
            return false;
        }

        $placeholders = [];
        $binds = [':actor' => $actorId];
        foreach (array_values($roleKeys) as $i => $key) {
            $placeholders[] = ':role_' . $i;
            $binds[':role_' . $i] = $key;
        }
        $st = $tx->prepare(
            "SELECT EXISTS (
                        SELECT 1 FROM shortlink.users u
                        WHERE u.id = :actor AND u.status = 'active' AND u.is_protected_owner = true
                    )
                 OR EXISTS (
                        SELECT 1
                        FROM shortlink.user_role_assignments ura
                        JOIN shortlink.roles r ON r.id = ura.role_id
                        JOIN shortlink.users u ON u.id = ura.user_id
                        WHERE ura.user_id = :actor
                          AND u.status = 'active'
                          AND r.key IN (" . implode(', ', $placeholders) . ")
                          AND r.status = 'active'
                          AND ura.revoked_at IS NULL
                          AND ura.valid_from <= now()
                          AND (ura.valid_until IS NULL OR ura.valid_until > now())
                    )"
        );
        $st->execute($binds);

        return self::truthy($st->fetchColumn());
    }

    /**
     * Same as {@see isOwnerAccount()} but opens its own diagnostic transaction.
     */
    public static function resolveOwnerAccount(?string $actorId, ?PDO $pdo = null): bool
    {
        if ($actorId === null || preg_match(self::UUID_RE, $actorId) !== 1) {
            return false;
        }

        return RlsContext::systemGlobal($actorId)->run(
            static fn (PDO $tx): bool => self::isOwnerAccount($tx, $actorId),
            $pdo ?? PostgreSql::connection()
        );
    }

    /**
     * Whether the actor created the link (pure check on an already-loaded row).
     *
     * @param array<string, mixed> $link row containing `creator_id`
     */
    public static function isCreator(array $link, ?string $actorId): bool
    {
        $creator = (string) ($link['creator_id'] ?? '');

        return $actorId !== null && $creator !== '' && strtolower($creator) === strtolower($actorId);
    }

    /**
     * Whether the actor may view/edit the link: creator, or full-link-scope account (ADR-0010).
     *
     * @param array<string, mixed> $link row containing `creator_id`
     */
    public static function canAccess(PDO $tx, ?string $actorId, array $link): bool
    {
        return self::isCreator($link, $actorId) || self::hasFullLinkScope($tx, $actorId);
    }

    /**
     * Loads `creator_id` for a link and checks access. Unknown and foreign links are indistinguishable.
     */
    public static function canAccessLinkId(PDO $tx, ?string $actorId, string $linkId): bool
    {
        if (preg_match(self::UUID_RE, $linkId) !== 1) {
            return false;
        }
        $st = $tx->prepare('SELECT creator_id FROM shortlink.links WHERE id = :id');
        $st->execute([':id' => $linkId]);
        $creator = $st->fetchColumn();
        if ($creator === false) {
            return false;
        }

        return self::canAccess($tx, $actorId, ['creator_id' => (string) $creator]);
    }

    /**
     * Throws `LINK_NOT_FOUND` when the actor may not access the loaded link.
     *
     * @param array<string, mixed> $link row containing `creator_id`
     */
    public static function assertCanAccess(PDO $tx, ?string $actorId, array $link): void
    {
        if (!self::canAccess($tx, $actorId, $link)) {
            throw new RuntimeException(self::DENY_CODE . ': Tautan tidak ditemukan atau bukan milik akun Anda.');
        }
    }

    /**
     * SQL predicate restricting a query on `shortlink.links` to the actor's own links.
     * Returns an always-true predicate for full-link-scope accounts (pass `hasFullLinkScope()`). The caller binds `$param` via {@see scopeBinds()}.
     */
    public static function scopePredicate(bool $isOwner, string $creatorColumn = 'l.creator_id', string $param = ':own_actor'): string
    {
        if ($isOwner) {
            return 'TRUE';
        }
        if (preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $creatorColumn) !== 1
            || preg_match('/^:[a-z_][a-z0-9_]*$/i', $param) !== 1) {
            throw new RuntimeException('LINK_OWNERSHIP_INVALID_SQL_IDENTIFIER');
        }

        return $creatorColumn . ' = ' . $param;
    }

    /**
     * @return array<string, string>
     */
    public static function scopeBinds(bool $isOwner, ?string $actorId, string $param = ':own_actor'): array
    {
        if ($isOwner) {
            return [];
        }

        // A missing actor binds the nil UUID, which never matches a creator: fail closed.
        return [$param => $actorId ?? '00000000-0000-0000-0000-000000000000'];
    }

    private static function truthy(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1' || $v === 'true';
    }
}
