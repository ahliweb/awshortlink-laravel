<?php

declare(strict_types=1);

namespace App\Domain\Links;

use App\Domain\AccessControl\Database\RlsContext;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use PDO;

/**
 * Which unit a newly created short link belongs to (ABAC POL-UNIT-SCOPE, REQ-007 / UI-004).
 *
 * The create handler used to hard-code the root unit, so an account whose role assignment sits in another unit was
 * refused with `ABAC_DENY_OUTSIDE_UNIT_SCOPE`. The rule now is:
 *
 *   1. An account holding an active assignment with `scope_type = global` that grants `links.create_draft` creates in the
 *      root unit, exactly as before (owner accounts, `org_admin`, `approver`, ...). A submitted `unit_id` is ignored.
 *   2. Every other account may create only in the units of its own active assignments (`unit` or `unit_descendants`)
 *      whose role grants `links.create_draft`. With one such unit that unit is used; with several, the form offers a
 *      selector and a submitted `unit_id` must be one of them (anything else is refused, never widened). When no unit
 *      is submitted the lexicographically smallest unit id is used, so the result is deterministic.
 *   3. An account without any such assignment resolves to the root unit; the authorization pipeline then refuses it
 *      as before (fail closed).
 */
final class LinkCreationUnit
{
    public const PERMISSION = 'links.create_draft';

    /**
     * @return array{global: bool, units: list<string>} sorted, de-duplicated unit ids of the actor's creating assignments
     */
    public static function eligibleUnits(string $actorId, ?PDO $pdo = null): array
    {
        if (!UuidV7::isValid($actorId)) {
            return ['global' => false, 'units' => []];
        }

        return RlsContext::systemGlobal($actorId)->run(
            static function (PDO $tx) use ($actorId): array {
                $st = $tx->prepare(
                    "SELECT ura.scope_type, ura.unit_id::text AS unit_id
                     FROM shortlink.user_role_assignments ura
                     JOIN shortlink.roles r ON r.id = ura.role_id
                     JOIN shortlink.role_permissions rp ON rp.role_id = r.id
                     JOIN shortlink.permissions p ON p.id = rp.permission_id
                     JOIN shortlink.users u ON u.id = ura.user_id
                     WHERE ura.user_id = :actor
                       AND u.status = 'active'
                       AND p.key = :perm
                       AND r.status = 'active'
                       AND ura.revoked_at IS NULL
                       AND ura.valid_from <= now()
                       AND (ura.valid_until IS NULL OR ura.valid_until > now())"
                );
                $st->execute([':actor' => $actorId, ':perm' => self::PERMISSION]);
                $global = false;
                $units = [];
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if ((string) $row['scope_type'] === 'global') {
                        $global = true;
                    } elseif (!empty($row['unit_id'])) {
                        $units[] = (string) $row['unit_id'];
                    }
                }
                $units = array_values(array_unique($units));
                sort($units, SORT_STRING);

                return ['global' => $global, 'units' => $units];
            },
            $pdo ?? PostgreSql::connection()
        );
    }

    /**
     * Pure choice of the unit for a new link; null when the requested unit is outside the actor's creating units.
     *
     * @param array{global: bool, units: list<string>} $eligible
     */
    public static function choose(array $eligible, string $requestedUnitId = ''): ?string
    {
        if ($eligible['global'] || $eligible['units'] === []) {
            return RlsContext::ROOT_UNIT_ID;
        }
        $requestedUnitId = strtolower(trim($requestedUnitId));
        if ($requestedUnitId === '') {
            return $eligible['units'][0];
        }

        return in_array($requestedUnitId, $eligible['units'], true) ? $requestedUnitId : null;
    }
}
