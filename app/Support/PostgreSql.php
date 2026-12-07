<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use RuntimeException;

/**
 * Enforces the PostgreSQL-Only Database Contract (ADR-0005, #10, #12, #38, #43).
 *
 * Refuses SQLite, MySQL, and MariaDB in all environments and manages role-separated
 * PDO connections (`awshortlink_app`, `awshortlink_resolver`, `awshortlink_migrator`).
 */
final class PostgreSql
{
    /** Restrictive creator-scope policies (links + 4 child tables + abuse_reports), ADR-0009 / RLS-030. */
    public const LINK_SCOPE_POLICIES_EXPECTED = 6;

    /** Minimum number of tables in the `shortlink` schema and RLS policies for a healthy posture (see introspectSecurityPosture). */
    public const POSTURE_MIN_TABLES = 27;
    public const POSTURE_MIN_POLICIES = 60;

    /**
     * Permissive policies whose predicate is a literal `true` and that are accepted by design (#99, ADR-0011): the
     * append-only visit-log INSERT policies (no read or change access follows from them). Any other permissive
     * `true` policy that applies to PUBLIC or to the runtime role makes the posture unhealthy.
     */
    public const POSTURE_ALLOWED_TRUE_INSERT_TABLE = 'link_access_logs';

    /** @var array<string, PDO> */
    private static array $connections = [];

    public static function assertDriverAllowed(string $driver): void
    {
        if (strtolower($driver) !== 'pgsql') {
            throw new RuntimeException(sprintf(
                'SECURITY_VIOLATION: Database driver "%s" is forbidden. AW Shortlink requires PostgreSQL (pgsql) with compulsory RLS in all environments.',
                $driver
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        /** @var array<string, mixed> $cfg */
        $cfg = require dirname(__DIR__, 2) . '/config/database.php';
        $default = (string) ($cfg['default'] ?? 'pgsql');
        self::assertDriverAllowed($default);
        return $cfg;
    }

    public static function connection(string $name = 'pgsql', bool $fresh = false): PDO
    {
        if (!$fresh && isset(self::$connections[$name])) {
            return self::$connections[$name];
        }

        $cfg = self::config();
        /** @var array<string, array<string, mixed>> $conns */
        $conns = $cfg['connections'] ?? [];
        if (!isset($conns[$name])) {
            throw new RuntimeException(sprintf('Unknown PostgreSQL connection profile "%s".', $name));
        }

        $profile = $conns[$name];
        self::assertDriverAllowed((string) ($profile['driver'] ?? ''));

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            (string) $profile['host'],
            (int) $profile['port'],
            (string) $profile['database']
        );

        $pdo = new PDO(
            $dsn,
            (string) $profile['username'],
            (string) $profile['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $pdo->exec('SET search_path = shortlink, pg_catalog');
        self::$connections[$name] = $pdo;

        return $pdo;
    }

    public static function app(): PDO
    {
        return self::connection('pgsql');
    }

    public static function resolver(): PDO
    {
        return self::connection('pgsql_resolver');
    }

    public static function migrator(): PDO
    {
        return self::connection('pgsql_migrator');
    }

    public static function resetConnections(): void
    {
        self::$connections = [];
    }

    /**
     * Introspects PostgreSQL role posture and compulsory RLS enforcement (#38, #43, TST-018).
     *
     * @return array{
     *   healthy: bool,
     *   server_version: string,
     *   current_user: string,
     *   app_role_posture: array<string, mixed>,
     *   resolver_role_posture: array<string, mixed>,
     *   tables_total: int,
     *   tables_with_rls_and_force: int,
     *   unprotected_tables: list<string>,
     *   tables_owned_by_app_role: int,
     *   policies_count: int,
     *   link_scope_policies: int,
     *   link_scope_enforced: bool,
     *   sod_trigger_present: bool,
     *   permissive_true_policies: list<string>,
     *   rls_maintenance_on: bool,
     *   role_separation: bool,
     *   warnings: list<string>
     * }
     *
     * `healthy` means the service is operational and enforcement holds for the roles actually in use:
     * runtime and resolver roles are not superuser/CREATEROLE/CREATEDB/BYPASSRLS, and every table has
     * ENABLE + FORCE RLS with its policies. Role names come from the live connections (current_user and
     * the configured resolver profile), so shared hosting with a single database role is judged on what
     * it really runs as. The hardening gap of that mode (runtime role owns the tables and/or doubles as
     * resolver) is reported via `role_separation` and `warnings` instead of failing health.
     */
    public static function introspectSecurityPosture(?PDO $pdo = null): array
    {
        $db = $pdo ?? self::app();

        $version = (string) $db->query('SHOW server_version')->fetchColumn();
        $currentUser = (string) $db->query('SELECT current_user')->fetchColumn();

        $roleStmt = $db->prepare(
            'SELECT rolname, rolsuper, rolcreaterole, rolcreatedb, rolbypassrls
             FROM pg_catalog.pg_roles
             WHERE rolname = :rolname'
        );
        $roleStmt->execute([':rolname' => $currentUser]);
        /** @var array<string, mixed>|false $appRole */
        $appRole = $roleStmt->fetch();

        $resolverRoleName = (string) (self::config()['connections']['pgsql_resolver']['username'] ?? 'awshortlink_resolver');
        $roleStmt->execute([':rolname' => $resolverRoleName]);
        /** @var array<string, mixed>|false $resolverRole */
        $resolverRole = $roleStmt->fetch();

        $tablesStmt = $db->query(
            "SELECT c.relname AS table_name,
                    c.relrowsecurity AS rls_enabled,
                    c.relforcerowsecurity AS rls_forced,
                    pg_catalog.pg_get_userbyid(c.relowner) AS owner_name
             FROM pg_catalog.pg_class c
             JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = 'shortlink'
               AND c.relkind = 'r'
             ORDER BY c.relname"
        );
        /** @var list<array<string, mixed>> $tables */
        $tables = $tablesStmt->fetchAll();

        $unprotected = [];
        $ownedByApp = 0;
        $protectedCount = 0;
        foreach ($tables as $t) {
            $rlsEnabled = (bool) $t['rls_enabled'];
            $rlsForced = (bool) $t['rls_forced'];
            if ($rlsEnabled && $rlsForced) {
                $protectedCount++;
            } else {
                $unprotected[] = (string) $t['table_name'];
            }
            if (($t['owner_name'] ?? '') === $currentUser) {
                $ownedByApp++;
            }
        }

        $policiesCount = (int) $db->query(
            "SELECT count(*) FROM pg_catalog.pg_policies WHERE schemaname = 'shortlink'"
        )->fetchColumn();

        // RLS-030 (ADR-0009, amended by ADR-0010): the six restrictive creator-scope policies must exist and use
        // the full-link-scope predicate; the scope helper functions must exist.
        $linkScopePolicies = (int) $db->query(
            "SELECT count(*) FROM pg_catalog.pg_policies
             WHERE schemaname = 'shortlink'
               AND policyname LIKE 'rls\\_030\\_%\\_creator\\_scope'
               AND permissive = 'RESTRICTIVE'
               AND (qual LIKE '%ctx_actor_has_full_link_scope%' OR with_check LIKE '%ctx_actor_has_full_link_scope%')"
        )->fetchColumn();
        $linkScopeFunctions = (int) $db->query(
            "SELECT count(*) FROM pg_catalog.pg_proc p
             JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
             WHERE n.nspname = 'shortlink'
               AND p.proname IN ('ctx_link_scope_is_own', 'ctx_actor_has_full_link_scope')"
        )->fetchColumn();
        $linkScopeEnforced = $linkScopePolicies >= self::LINK_SCOPE_POLICIES_EXPECTED && $linkScopeFunctions === 2;

        // Destination SoD (ADR-0010): enforced by trigger trg_link_destinations_sod with the SoD-exemption function.
        $sodTriggerPresent = (bool) $db->query(
            "SELECT EXISTS (
                        SELECT 1 FROM pg_catalog.pg_trigger t
                        JOIN pg_catalog.pg_class c ON c.oid = t.tgrelid
                        JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                        WHERE n.nspname = 'shortlink' AND c.relname = 'link_destinations'
                          AND t.tgname = 'trg_link_destinations_sod' AND t.tgenabled <> 'D'
                    )
                AND EXISTS (
                        SELECT 1 FROM pg_catalog.pg_proc p
                        JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
                        WHERE n.nspname = 'shortlink' AND p.proname = 'user_is_sod_exempt'
                    )"
        )->fetchColumn();

        // #99 (ADR-0011): a permissive `USING (true)` / `WITH CHECK (true)` policy that applies to PUBLIC or to a role the
        // runtime connection is a member of disables row filtering (permissive policies are ORed). On single-user
        // hosting this is what the rewrite of `TO awshortlink_owner USING (true)` into `TO PUBLIC` used to cause.
        // The append-only INSERT policies on link_access_logs are the only accepted exception.
        $permissiveTrueStmt = $db->prepare(
            "SELECT p.tablename || '.' || p.policyname
             FROM pg_catalog.pg_policies p
             WHERE p.schemaname = 'shortlink'
               AND p.permissive = 'PERMISSIVE'
               AND (btrim(coalesce(p.qual, '')) = 'true' OR btrim(coalesce(p.with_check, '')) = 'true')
               AND NOT (p.cmd = 'INSERT' AND p.tablename = :allowed_table)
               AND ('public' = ANY (p.roles)
                    OR EXISTS (SELECT 1 FROM unnest(p.roles) AS r(rolname)
                               WHERE r.rolname <> 'public' AND pg_catalog.pg_has_role(current_user, r.rolname::name, 'MEMBER')))
             ORDER BY 1"
        );
        $permissiveTrueStmt->execute([':allowed_table' => self::POSTURE_ALLOWED_TRUE_INSERT_TABLE]);
        /** @var list<string> $permissiveTrue */
        $permissiveTrue = array_map('strval', $permissiveTrueStmt->fetchAll(PDO::FETCH_COLUMN));

        // The maintenance switch must never be on in a runtime session (ADR-0011): it is the explicit operator/definer
        // path that satisfies the single-user owner stand-in policies.
        $rlsMaintenanceOn = (string) $db->query("SELECT coalesce(current_setting('app.rls_maintenance', true), '')")->fetchColumn() === 'on';

        $appSafe = is_array($appRole)
            && !$appRole['rolsuper']
            && !$appRole['rolcreaterole']
            && !$appRole['rolcreatedb']
            && !$appRole['rolbypassrls'];

        $resolverSafe = is_array($resolverRole)
            && !$resolverRole['rolsuper']
            && !$resolverRole['rolcreaterole']
            && !$resolverRole['rolcreatedb']
            && !$resolverRole['rolbypassrls'];

        $healthy = $appSafe
            && $resolverSafe
            && count($tables) >= self::POSTURE_MIN_TABLES
            && $unprotected === []
            && $policiesCount >= self::POSTURE_MIN_POLICIES
            && $linkScopeEnforced
            && $sodTriggerPresent
            && $permissiveTrue === []
            && !$rlsMaintenanceOn;

        $warnings = [];
        if ($ownedByApp > 0) {
            $warnings[] = 'RUNTIME_ROLE_OWNS_TABLES';
        }
        if ($resolverRoleName === $currentUser) {
            $warnings[] = 'RESOLVER_SHARES_RUNTIME_ROLE';
        }

        return [
            'healthy' => $healthy,
            'server_version' => $version,
            'current_user' => $currentUser,
            'app_role_posture' => is_array($appRole) ? $appRole : [],
            'resolver_role_posture' => is_array($resolverRole) ? $resolverRole : [],
            'tables_total' => count($tables),
            'tables_with_rls_and_force' => $protectedCount,
            'unprotected_tables' => $unprotected,
            'tables_owned_by_app_role' => $ownedByApp,
            'policies_count' => $policiesCount,
            'link_scope_policies' => $linkScopePolicies,
            'link_scope_enforced' => $linkScopeEnforced,
            'sod_trigger_present' => $sodTriggerPresent,
            'permissive_true_policies' => $permissiveTrue,
            'rls_maintenance_on' => $rlsMaintenanceOn,
            'role_separation' => $warnings === [],
            'warnings' => $warnings,
        ];
    }

    /**
     * Itemises the checks behind `healthy` so a screen can say exactly what failed (UI-017, issue #87).
     * Pure function of an {@see introspectSecurityPosture()} result; `all_ok` equals `healthy`.
     *
     * @param array<string, mixed> $posture
     * @return array{all_ok: bool, checks: list<array{key: string, label: string, ok: bool}>}
     */
    public static function postureChecks(array $posture): array
    {
        $roleSafe = static fn (mixed $r): bool => is_array($r) && $r !== []
            && empty($r['rolsuper']) && empty($r['rolcreaterole']) && empty($r['rolcreatedb']) && empty($r['rolbypassrls']);
        $unprotected = (array) ($posture['unprotected_tables'] ?? []);
        $checks = [
            ['key' => 'app_role', 'label' => 'Role runtime aplikasi bukan superuser dan tanpa BYPASSRLS', 'ok' => $roleSafe($posture['app_role_posture'] ?? null)],
            ['key' => 'resolver_role', 'label' => 'Role resolver publik bukan superuser dan tanpa BYPASSRLS', 'ok' => $roleSafe($posture['resolver_role_posture'] ?? null)],
            ['key' => 'tables_count', 'label' => 'Jumlah tabel skema memadai (minimal ' . self::POSTURE_MIN_TABLES . ')', 'ok' => (int) ($posture['tables_total'] ?? 0) >= self::POSTURE_MIN_TABLES],
            ['key' => 'rls_force', 'label' => 'Semua tabel memakai ENABLE dan FORCE ROW LEVEL SECURITY', 'ok' => $unprotected === []],
            ['key' => 'policies', 'label' => 'Jumlah kebijakan RLS memadai (minimal ' . self::POSTURE_MIN_POLICIES . ')', 'ok' => (int) ($posture['policies_count'] ?? 0) >= self::POSTURE_MIN_POLICIES],
            ['key' => 'link_scope', 'label' => 'Kebijakan cakupan pembuat tautan (RLS-030) terpasang', 'ok' => !empty($posture['link_scope_enforced'])],
            ['key' => 'sod_trigger', 'label' => 'Pemisahan tugas tujuan tautan (trigger SoD) aktif', 'ok' => !empty($posture['sod_trigger_present'])],
            ['key' => 'no_permissive_true', 'label' => 'Tidak ada kebijakan RLS permisif "true" untuk PUBLIC atau role runtime (#99)', 'ok' => (array) ($posture['permissive_true_policies'] ?? []) === []],
            ['key' => 'maintenance_off', 'label' => 'Mode pemeliharaan RLS (app.rls_maintenance) tidak menyala di sesi runtime', 'ok' => empty($posture['rls_maintenance_on'])],
        ];
        $allOk = true;
        foreach ($checks as $c) {
            $allOk = $allOk && $c['ok'];
        }

        return ['all_ok' => $allOk, 'checks' => $checks];
    }
}
