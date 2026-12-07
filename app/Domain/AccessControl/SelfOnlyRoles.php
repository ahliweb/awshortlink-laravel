<?php

declare(strict_types=1);

namespace App\Domain\AccessControl;

/**
 * Single list of the roles whose IAM permissions apply to the holder's own account only (issue #95, DEC-032).
 *
 * `authenticated_user` keeps users.read / users.update / users.revoke_sessions / roles.read / permissions.read /
 * access.inspect in config/permissions.php (docs/access-control.md marks them "US = S": the holder only). The code
 * enforces the "S": an assignment of such a role never widens a scope over other users, whatever its scope_type and unit.
 * {@see \App\Domain\Identity\IamScope} (IAM screens and POST handlers, RLS context units) and
 * {@see EffectiveAccessInspector} (peer scope of the inspector) both read this list, so they cannot drift apart.
 */
final class SelfOnlyRoles
{
    /** @var list<string> */
    public const KEYS = ['authenticated_user'];

    public static function isSelfOnly(string $roleKey): bool
    {
        return in_array($roleKey, self::KEYS, true);
    }
}
