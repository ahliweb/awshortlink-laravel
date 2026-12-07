<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Identity\IdentityService;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Resolver\ResolveSlug;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-RLS-SU-001 (v1.5.6, issue #99, ADR-0011, DEC-030, THR-027): RLS on single-user hosting (scripts/deploy-ssh.sh,
 * no awshortlink_* roles, the one connection user owns the tables; this is the PRODUCTION topology).
 *
 * Before the fix the import rewrote every `TO awshortlink_<role>` policy into `TO PUBLIC`, including the 29 policies
 * rls_owner_migrator_<table> (`USING (true) WITH CHECK (true)`, meant for the NOLOGIN owner role only). Permissive
 * policies are ORed, so RLS stopped filtering rows for the runtime role. The fix turns those 29 predicates into the
 * explicit maintenance condition `(SELECT shortlink.ctx_maintenance())` (setting app.rls_maintenance = 'on').
 *
 * The suite builds two single-user databases on the test cluster, connected as ONE role (LOGIN, NOSUPERUSER,
 * NOBYPASSRLS, owner of the schema) that is NOT any awshortlink_* role:
 *   NEW  = real scripts/generate-shared-hosting-sql.sh (stub `docker` that runs the real pg_dump/psql) + the REAL transform read out
 *          of scripts/deploy-ssh.sh (single_user_transform), imported with psql -1;
 *   OLD  = the same dump with the pre-#99 transform (the legacy sed, kept below only to reproduce the bug) and without
 *          the objects that did not exist before the patch (ctx_maintenance, the save/restore wrappers of the definer functions).
 * Then it proves isolation and the application flows on NEW, the operator-script paths, the posture checks on both, and
 * that database/sql/patches/20261206_rls_single_user_maintenance.sql turns OLD into the NEW state, idempotently.
 *
 * Assertions are collected (not fail-fast) so that running this suite against code WITHOUT the fix lists every failed
 * claim; the suite throws at the end when any failed. Cluster objects it creates carry the suffix of SU_TEST_SUFFIX
 * (default "ci") and are dropped at the end. Superuser access for that comes from PG_ADMIN_USER/PG_ADMIN_PASSWORD
 * (defaults: the postgres superuser of compose.test.yml with its default test password).
 */
echo "==> [27] Running single-user hosting RLS suite (TST-RLS-SU-001, #99)...\n";

$root = dirname(__DIR__);
$fails = [];
$check = static function (bool $ok, string $msg) use (&$fails): void {
    TestAssert::$assertions++;
    if (!$ok) {
        $fails[] = $msg;
        echo '    [FAIL] ' . $msg . "\n";
    }
};
$guard = static function (string $name, callable $fn) use (&$fails): void {
    try {
        $fn();
    } catch (Throwable $e) {
        $fails[] = $name . ' raised ' . $e::class . ': ' . $e->getMessage();
        echo '    [FAIL] ' . $name . ' raised ' . $e::class . ': ' . $e->getMessage() . "\n";
    }
};

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '54328';
$srcDb = getenv('DB_DATABASE') ?: 'awshortlink_test';
$suffix = preg_replace('/[^a-z0-9]/', '', strtolower((string) (getenv('SU_TEST_SUFFIX') ?: 'ci'))) ?: 'ci';
$suRole = 'awshortlink_su_' . $suffix;
$dbNew = 'awshortlink_test_su_' . $suffix;
$dbOld = $dbNew . '_old';
$adminUser = getenv('PG_ADMIN_USER') ?: 'postgres';
$adminPass = getenv('PG_ADMIN_PASSWORD') ?: 'awshortlink_ci_test_pw';
$suPass = bin2hex(random_bytes(12));
$tmp = sys_get_temp_dir() . '/awsl-su-' . bin2hex(random_bytes(6));
$keepEnv = [];
foreach (['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) {
    $keepEnv[$k] = getenv($k);
}

$scalar = static function (PDO $pdo, string $sql, array $params = []): mixed {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
};
$run = static function (array $cmd, array $env = [], ?string $stdinFile = null, ?string $stdoutFile = null) use ($tmp): array {
    $spec = [
        0 => $stdinFile !== null ? ['file', $stdinFile, 'r'] : ['pipe', 'r'],
        1 => $stdoutFile !== null ? ['file', $stdoutFile, 'w'] : ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $spec, $pipes, $tmp, array_merge(getenv(), $env));
    if (!is_resource($proc)) {
        return ['code' => 99, 'out' => '', 'err' => 'proc_open failed'];
    }
    if (isset($pipes[0])) {
        fclose($pipes[0]);
    }
    $out = isset($pipes[1]) ? (string) stream_get_contents($pipes[1]) : '';
    $err = (string) stream_get_contents($pipes[2]);
    foreach ($pipes as $p) {
        is_resource($p) && fclose($p);
    }
    return ['code' => proc_close($proc), 'out' => $out, 'err' => $err];
};
$psql = static function (string $db, string $user, string $pass, array $args, ?string $file = null) use ($run, $host, $port): array {
    return $run(
        array_merge(['psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-h', $host, '-p', (string) $port, '-U', $user, '-d', $db], $args),
        ['PGPASSWORD' => $pass],
        $file
    );
};
$rmTree = static function (string $dir) use (&$rmTree): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $e) {
        if ($e !== '.' && $e !== '..') {
            is_dir($dir . '/' . $e) && !is_link($dir . '/' . $e) ? $rmTree($dir . '/' . $e) : unlink($dir . '/' . $e);
        }
    }
    rmdir($dir);
};
$useDb = static function (string $db, string $user, string $pass): void {
    putenv('DB_DATABASE=' . $db);
    putenv('DB_USERNAME=' . $user);
    putenv('DB_PASSWORD=' . $pass);
    PostgreSql::resetConnections();
};

$admin = new PDO(sprintf('pgsql:host=%s;port=%d;dbname=postgres', $host, (int) $port), $adminUser, $adminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dropAll = static function () use ($admin, $dbNew, $dbOld, $suRole): void {
    foreach ([$dbNew, $dbOld] as $d) {
        $admin->exec('DROP DATABASE IF EXISTS ' . $d . ' WITH (FORCE)');
    }
    $admin->exec('DROP ROLE IF EXISTS ' . $suRole);
};

try {
    mkdir($tmp, 0700, true);
    mkdir($tmp . '/scripts', 0700, true);
    mkdir($tmp . '/bin', 0700, true);

    // ---------------------------------------------------------------------------------------------------------------
    // 1. Source dump through the REAL generate script (stub docker -> real pg_dump/psql on the test cluster)
    // ---------------------------------------------------------------------------------------------------------------
    Migrator::migrateAndSeed();
    Migrator::resetAllData();
    $srcPolicies = (int) $scalar(PostgreSql::app(), "SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink'");
    $srcPosture = PostgreSql::introspectSecurityPosture();
    $check($srcPosture['healthy'] === true, 'normal topology (role-separated): posture stays healthy with the new checks');
    $check(($srcPosture['permissive_true_policies'] ?? null) === [], 'normal topology: owner policies TO awshortlink_owner and the access-log INSERT policies are not flagged');
    $check(($srcPosture['rls_maintenance_on'] ?? null) === false, 'normal topology: maintenance switch is off in the runtime session');
    $normalChecks = PostgreSql::postureChecks($srcPosture);
    $check($normalChecks['all_ok'] === true && count($normalChecks['checks']) >= 9, 'normal topology: postureChecks all ok and lists the two new checks');

    copy($root . '/scripts/generate-shared-hosting-sql.sh', $tmp . '/scripts/generate-shared-hosting-sql.sh');
    file_put_contents($tmp . '/bin/docker', <<<'SH'
#!/usr/bin/env bash
case "$1" in
  compose) echo stubcid; exit 0 ;;
  exec)
    shift
    while [[ "$1" == "-e" ]]; do export "$2"; shift 2; done
    shift
    args=(); prev=""
    for a in "$@"; do
      if [[ "$prev" == "-d" && "$a" == "awshortlink_test" ]]; then a="${STUB_SRC_DB}"; fi
      args+=("$a"); prev="$a"
    done
    PGPORT="${STUB_PORT}" exec "${args[@]}" ;;
esac
exit 1
SH);
    chmod($tmp . '/bin/docker', 0700);
    $gen = $run(['bash', $tmp . '/scripts/generate-shared-hosting-sql.sh'], [
        'PATH' => $tmp . '/bin:' . (getenv('PATH') ?: '/usr/bin:/bin'),
        'STUB_SRC_DB' => $srcDb,
        'STUB_PORT' => (string) $port,
    ]);
    $check($gen['code'] === 0, 'generate-shared-hosting-sql.sh produces the import file (exit ' . $gen['code'] . ' ' . substr($gen['err'], 0, 200) . ')');
    $importSql = $tmp . '/build/database_import.sql';
    if ($gen['code'] !== 0 || !is_file($importSql)) {
        throw new RuntimeException('SETUP_FAILED: import file not generated');
    }
    $dumpText = (string) file_get_contents($importSql);
    $check(substr_count($dumpText, 'TO awshortlink_owner USING (true) WITH CHECK (true);') === 29, 'import file carries the 29 role-separated owner policies');
    $check(str_contains($dumpText, 'CREATE FUNCTION shortlink.ctx_maintenance()') && substr_count($dumpText, "set_config('app.rls_maintenance', v_maint_prev, true)") === 7, 'import file carries ctx_maintenance() and the save/restore wrapper of the 7 definer functions');

    // ---------------------------------------------------------------------------------------------------------------
    // 2. The REAL single-user transform from scripts/deploy-ssh.sh, and the legacy one (bug reproduction only)
    // ---------------------------------------------------------------------------------------------------------------
    $deploy = (string) file_get_contents($root . '/scripts/deploy-ssh.sh');
    $m = [];
    $found = preg_match('/^# >>> single-user-transform[^\n]*\n(.*?)^# <<< single-user-transform\n/ms', $deploy, $m) === 1;
    $check($found, 'scripts/deploy-ssh.sh exposes single_user_transform between its marker comments');
    $transformFile = $tmp . '/transform.sh';
    file_put_contents($transformFile, $found ? $m[1] : "single_user_transform() { sed -E 's/ TO awshortlink_(app|resolver|owner|migrator|backup)\\b/ TO PUBLIC/g'; }\n");
    $newSql = $tmp . '/import_new.sql';
    $r = $run(['bash', '-c', 'source "$1" && single_user_transform', '_', $transformFile], [], $importSql, $newSql);
    $check($r['code'] === 0, 'single_user_transform runs');
    $newText = (string) file_get_contents($newSql);
    $check(!str_contains($newText, 'TO awshortlink_'), 'transformed import leaves no TO awshortlink_<role> policy');
    $check(substr_count($newText, 'USING (true)') === 0 && substr_count($newText, 'WITH CHECK ((SELECT shortlink.ctx_maintenance()))') === 29,
        'transformed import has no USING (true); the 29 owner policies carry the maintenance predicate');
    $check(substr_count($newText, 'WITH CHECK (true)') === 2, 'only the two append-only access-log INSERT policies keep WITH CHECK (true)');

    // legacy transform + pre-patch schema objects removed (ctx_maintenance); the 7 definer functions are downgraded below,
    // after the import, to plain definer functions WITHOUT the wrapper pattern (what the older patches create)
    $oldText = (string) preg_replace('/ TO awshortlink_(app|resolver|owner|migrator|backup)\b/', ' TO PUBLIC', $dumpText);
    $oldText = (string) preg_replace('/^CREATE FUNCTION shortlink\.ctx_maintenance\(\).*?^\$\$;\n/ms', '', $oldText);
    $oldSql = $tmp . '/import_old.sql';
    file_put_contents($oldSql, $oldText);
    $check(substr_count($oldText, 'CREATE POLICY rls_owner_migrator_') === 29 && substr_count($oldText, 'TO PUBLIC USING (true) WITH CHECK (true);') === 29 && !str_contains($oldText, 'shortlink.ctx_maintenance'),
        'legacy-built import reproduces the bug: 29 policies TO PUBLIC USING (true) WITH CHECK (true)');

    // ---------------------------------------------------------------------------------------------------------------
    // 3. Two single-user databases, one LOGIN role (not awshortlink_*)
    // ---------------------------------------------------------------------------------------------------------------
    $dropAll();
    $admin->exec(sprintf("CREATE ROLE %s LOGIN PASSWORD %s NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE", $suRole, $admin->quote($suPass)));
    foreach ([$dbNew => $newSql, $dbOld => $oldSql] as $db => $file) {
        $admin->exec(sprintf('CREATE DATABASE %s OWNER %s', $db, $suRole));
        $imp = $psql($db, $suRole, $suPass, ['-1', '-o', '/dev/null'], $file);
        $check($imp['code'] === 0, 'single-user import into ' . $db . ' succeeds in one transaction (' . substr($imp['err'], 0, 300) . ')');
    }
    // OLD: return the 7 definer functions to their real pre-#99 (v1.5.x) form: the logic INLINE in the SECURITY DEFINER
    // function (body, language, volatility and search_path taken from the current <name>_impl) and NO <name>_impl at all.
    // The earlier version of this step kept the _impl functions, which hid that the patch did not create three of them
    // (failed on production: "function shortlink.ctx_actor_is_owner_account_impl() does not exist").
    $downgrade = $tmp . '/downgrade_old.sql';
    $dg = [<<<'SQL'
DO $dg$
DECLARE
    r record;
BEGIN
    FOR r IN
        SELECT p.proname, pg_get_function_arguments(p.oid) AS args, pg_get_function_identity_arguments(p.oid) AS idargs,
               pg_get_function_result(p.oid) AS res, l.lanname, p.provolatile, p.prosrc, p.proconfig
        FROM pg_proc p
        JOIN pg_namespace n ON n.oid = p.pronamespace
        JOIN pg_language l ON l.oid = p.prolang
        WHERE n.nspname = 'shortlink'
          AND p.proname IN ('ctx_actor_is_owner_account_impl', 'ctx_actor_has_full_link_scope_impl', 'user_is_sod_exempt_impl',
                            'record_click_impl', 'set_access_log_client_data_impl', 'audit_chain_tail_impl',
                            'revoke_user_sessions_impl')
    LOOP
        EXECUTE format('CREATE OR REPLACE FUNCTION shortlink.%I(%s) RETURNS %s LANGUAGE %I %s SECURITY DEFINER %s AS %L',
                       left(r.proname, -5), r.args, r.res, r.lanname,
                       CASE r.provolatile WHEN 's' THEN 'STABLE' WHEN 'i' THEN 'IMMUTABLE' ELSE 'VOLATILE' END,
                       coalesce((SELECT string_agg(format('SET %s = %s', split_part(c, '=', 1), substr(c, strpos(c, '=') + 1)), ' ')
                                 FROM unnest(r.proconfig) AS c), ''),
                       r.prosrc);
        EXECUTE format('DROP FUNCTION shortlink.%I(%s)', r.proname, r.idargs);
    END LOOP;
END
$dg$;
SQL];
    file_put_contents($downgrade, implode("\n", $dg) . "\n");
    $dgr = $psql($dbOld, $suRole, $suPass, ['-1', '-o', '/dev/null'], $downgrade);
    $check($dgr['code'] === 0, 'OLD: definer functions downgraded to the pre-#99 form (' . substr($dgr['err'], 0, 200) . ')');
    $implLeft = $psql($dbOld, $suRole, $suPass, ['-At', '-c', "SELECT count(*) FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'shortlink' AND p.proname LIKE '%\\_impl'"], null);
    $check(trim($implLeft['out']) === '0', 'OLD: no <name>_impl function exists, like a real v1.5.x database (' . trim($implLeft['out']) . ')');

    // Operator connection helper: the single user with the explicit maintenance setting (what a patch/maintenance session does).
    $operator = static function (string $db) use ($host, $port, $suRole, $suPass): PDO {
        $pdo = new PDO(sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, (int) $port, $db), $suRole, $suPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('SET search_path = shortlink, pg_catalog');
        $pdo->exec("SET app.rls_maintenance = 'on'");
        return $pdo;
    };
    $plain = static function (string $db) use ($host, $port, $suRole, $suPass): PDO {
        $pdo = new PDO(sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, (int) $port, $db), $suRole, $suPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('SET search_path = shortlink, pg_catalog');
        return $pdo;
    };

    // Fixture (users in two units, sessions) written by the operator session. Returns ids.
    $unitA = Migrator::UNIT_BRANCH_NORTH;
    $unitB = Migrator::UNIT_BRANCH_EAST;
    $loginPassword = bin2hex(random_bytes(10));
    $seedFixtures = static function (PDO $op) use ($unitA, $unitB, $loginPassword): array {
        $ids = [];
        foreach (['uaA', 'uaB', 'staffA', 'staffB', 'loginu'] as $k) {
            $ids[$k] = UuidV7::generate();
        }
        $b32 = static function (): string {
            $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
            $o = '';
            for ($i = 0; $i < 32; $i++) {
                $o .= $a[random_int(0, 31)];
            }
            return $o;
        };
        $roleId = static function (string $key) use ($op): string {
            $st = $op->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
            $st->execute([':k' => $key]);
            return (string) $st->fetchColumn();
        };
        $insUser = $op->prepare(
            "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
             VALUES (:id, :name, :email, :pw, :mfa, CASE WHEN :mfa2::text IS NULL THEN NULL ELSE now() END, 'active', false)"
        );
        $pwHash = password_hash($loginPassword, PASSWORD_BCRYPT);
        foreach ([['uaA', 'Admin Unit A'], ['uaB', 'Admin Unit B'], ['staffA', 'Staf A'], ['staffB', 'Staf B'], ['loginu', 'Pengguna Login']] as [$k, $name]) {
            $mfa = $k === 'loginu' ? null : $b32();
            $insUser->execute([':id' => $ids[$k], ':name' => $name, ':email' => 'su99.' . strtolower($k) . '@example.org', ':pw' => $pwHash, ':mfa' => $mfa, ':mfa2' => $mfa]);
        }
        $assign = $op->prepare(
            "INSERT INTO shortlink.user_role_assignments (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
             VALUES (:id, :u, :r, :s, :unit, now() - interval '1 hour', :g, :a, 'TST-RLS-SU-001 fixture')"
        );
        $mem = $op->prepare(
            "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
             VALUES (:id, :u, :unit, 'active', :by, 'TST-RLS-SU-001 fixture')"
        );
        foreach ([['uaA', 'unit_admin', 'unit_descendants', $unitA], ['uaB', 'unit_admin', 'unit_descendants', $unitB], ['staffA', 'editor', 'unit', $unitA], ['staffB', 'editor', 'unit', $unitB]] as [$k, $role, $scope, $unit]) {
            $assign->execute([':id' => UuidV7::generate(), ':u' => $ids[$k], ':r' => $roleId($role), ':s' => $scope, ':unit' => $unit, ':g' => Migrator::USER_PLATFORM_OWNER, ':a' => Migrator::USER_SECURITY_APPROVER]);
            $mem->execute([':id' => UuidV7::generate(), ':u' => $ids[$k], ':unit' => $unit, ':by' => Migrator::USER_PLATFORM_OWNER]);
        }
        $sess = $op->prepare("INSERT INTO shortlink.sessions (id, user_id, mfa_verified, expires_at) VALUES (:id, :u, true, now() + interval '1 hour')");
        foreach (['staffA', 'staffB'] as $k) {
            $ids['sess_' . $k] = 'sess-su99-' . bin2hex(random_bytes(8));
            $sess->execute([':id' => $ids['sess_' . $k], ':u' => $ids[$k]]);
        }
        // The seeded protected accounts ship as 'invited' without credentials; activate the two needed for the link flow.
        $op->prepare("UPDATE shortlink.users SET status = 'active', mfa_secret_encrypted = :mfa, mfa_enrolled_at = now() WHERE id IN ('" . Migrator::USER_PLATFORM_OWNER . "', '" . Migrator::USER_SECURITY_APPROVER . "')")->execute([':mfa' => $b32()]);
        return $ids;
    };
    $tableDigest = static function (PDO $op): string {
        $parts = [];
        foreach ($op->query("SELECT tablename FROM pg_tables WHERE schemaname = 'shortlink' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $parts[] = $t . ':' . $op->query('SELECT count(*) || \'/\' || coalesce(md5(string_agg(x::text, \'\' ORDER BY x::text)), \'-\') FROM shortlink.' . $t . ' x')->fetchColumn();
        }
        return md5(implode('|', $parts));
    };
    $permissiveTrue = static function (PDO $db): array {
        return $db->query(
            "SELECT policyname FROM pg_policies
             WHERE schemaname = 'shortlink' AND permissive = 'PERMISSIVE'
               AND (btrim(coalesce(qual, '')) = 'true' OR btrim(coalesce(with_check, '')) = 'true')
               AND 'public' = ANY (roles) AND NOT (cmd = 'INSERT' AND tablename = 'link_access_logs')
             ORDER BY 1"
        )->fetchAll(PDO::FETCH_COLUMN);
    };

    // ---------------------------------------------------------------------------------------------------------------
    // 4. OLD (pre-fix) single-user database: the bug is reproducible and the posture says so
    // ---------------------------------------------------------------------------------------------------------------
    $opOld = $operator($dbOld);
    $idsOld = $seedFixtures($opOld);
    $useDb($dbOld, $suRole, $suPass);
    $guard('old-state', static function () use ($check, $permissiveTrue, $plain, $dbOld, $suRole, $scalar, $idsOld): void {
        $pdo = $plain($dbOld);
        $check(count($permissiveTrue($pdo)) === 29, 'OLD: 29 permissive TO PUBLIC "true" policies exist (the bug)');
        $check((int) $scalar($pdo, 'SELECT count(*) FROM shortlink.users') > 0, 'OLD: a session with no RLS context reads users (RLS filtering is gone)');
        $check((int) $scalar($pdo, 'SELECT count(*) FROM shortlink.sessions') > 0, 'OLD: a session with no RLS context reads session bearer tokens');
        $check((int) $scalar($pdo, "SELECT count(*) FROM shortlink.users WHERE id = :id", [':id' => $idsOld['staffB']]) === 1, 'OLD: unit-less session sees another unit\'s staff');
    });
    $guard('old-posture', static function () use ($check, $permissiveTrue, $plain, $dbOld): void {
        $posture = PostgreSql::introspectSecurityPosture($plain($dbOld));
        $check($posture['healthy'] === false, 'OLD: posture is UNHEALTHY');
        $check(count((array) ($posture['permissive_true_policies'] ?? [])) === 29, 'OLD: posture lists the 29 permissive true policies');
        $pc = PostgreSql::postureChecks($posture);
        $byKey = array_column($pc['checks'], null, 'key');
        $check(isset($byKey['no_permissive_true']) && $byKey['no_permissive_true']['ok'] === false && $pc['all_ok'] === false, 'OLD: postureChecks flags no_permissive_true as failed');
        $check(isset($byKey['no_permissive_true']) && str_contains($byKey['no_permissive_true']['label'], 'kebijakan RLS permisif'), 'posture check has an Indonesian label');
    });

    // ---------------------------------------------------------------------------------------------------------------
    // 5. NEW single-user database
    // ---------------------------------------------------------------------------------------------------------------
    $opNew = $operator($dbNew);
    $ids = $seedFixtures($opNew);
    $useDb($dbNew, $suRole, $suPass);
    $newPlain = $plain($dbNew);

    $guard('new-policies', static function () use ($check, $permissiveTrue, $newPlain, $srcPolicies, $scalar): void {
        $check($permissiveTrue($newPlain) === [], 'NEW: no permissive "true" policy applies to PUBLIC (except the access-log INSERT policies)');
        $check((int) $scalar($newPlain, "SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink'") === $srcPolicies, 'NEW: same number of policies as the role-separated schema (' . $srcPolicies . ')');
        $check((int) $scalar($newPlain, "SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink' AND policyname LIKE 'rls\\_owner\\_migrator\\_%' AND qual LIKE '%ctx_maintenance%' AND with_check LIKE '%ctx_maintenance%' AND roles = '{public}'") === 29,
            'NEW: 29 rls_owner_migrator_* policies use the maintenance predicate for USING and WITH CHECK');
        $check((int) $scalar($newPlain, "SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink' AND 'awshortlink_app' = ANY (roles)") === 0, 'NEW: no policy names awshortlink_app (single-user topology)');
        // pattern guard: EVERY SECURITY DEFINER function of the schema must be a save/restore wrapper (ADR-0011)
        $definers = $newPlain->query("SELECT p.oid::regprocedure::text AS fn, p.prosrc FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'shortlink' AND p.prosecdef ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC);
        $unpatterned = array_values(array_map(static fn (array $r): string => $r['fn'], array_filter($definers, static fn (array $r): bool =>
            !str_contains((string) $r['prosrc'], "set_config('app.rls_maintenance', 'on', true)")
            || !str_contains((string) $r['prosrc'], "set_config('app.rls_maintenance', v_maint_prev, true)"))));
        $check(count($definers) === 7 && $unpatterned === [], 'NEW: all ' . count($definers) . ' SECURITY DEFINER functions follow the save/restore pattern (without it: ' . implode(', ', $unpatterned) . ')');
        $check((int) $scalar($newPlain, "SELECT count(*) FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'shortlink' AND p.proname LIKE '%\\_impl' AND NOT p.prosecdef") === 7, 'NEW: the 7 _impl functions are SECURITY INVOKER');
    });
    $guard('new-posture', static function () use ($check, $newPlain, $suRole, $plain, $dbNew): void {
        $plainFn = $plain;
        $posture = PostgreSql::introspectSecurityPosture($newPlain);
        $check($posture['healthy'] === true, 'NEW: posture is HEALTHY');
        $check($posture['current_user'] === $suRole && !str_starts_with($posture['current_user'], 'awshortlink_app'), 'NEW: connected as the single role');
        $check(($posture['permissive_true_policies'] ?? null) === [] && ($posture['rls_maintenance_on'] ?? null) === false, 'NEW: posture lists no permissive true policy and maintenance is off');
        $check(in_array('RUNTIME_ROLE_OWNS_TABLES', $posture['warnings'], true), 'NEW: the known single-user hardening gap is still reported as a warning (owner = runtime)');
        $pc = PostgreSql::postureChecks($posture);
        $check($pc['all_ok'] === true, 'NEW: every posture check passes');
        // maintenance on in the runtime session => unhealthy
        $pdo = $plainFn($dbNew);
        $pdo->exec("SET app.rls_maintenance = 'on'");
        $p2 = PostgreSql::introspectSecurityPosture($pdo);
        $byKey = array_column(PostgreSql::postureChecks($p2)['checks'], null, 'key');
        $check($p2['healthy'] === false && ($p2['rls_maintenance_on'] ?? null) === true && ($byKey['maintenance_off']['ok'] ?? true) === false, 'NEW: maintenance switch on in the runtime session makes the posture UNHEALTHY');
    });

    $guard('new-default-deny', static function () use ($check, $newPlain, $opNew, $scalar): void {
        foreach (['users', 'sessions', 'user_unit_memberships', 'user_role_assignments', 'roles', 'units'] as $t) {
            $all = (int) $scalar($opNew, 'SELECT count(*) FROM shortlink.' . $t);
            $none = (int) $scalar($newPlain, 'SELECT count(*) FROM shortlink.' . $t);
            $check($all > 0 && $none === 0, 'NEW: no context and no maintenance sees 0 rows of ' . $t . ', maintenance session sees all (' . $all . ')');
        }
        $check((int) $scalar($opNew, 'SELECT count(*) FROM shortlink.users') >= 6, 'NEW: maintenance session sees every user');
        $newPlain->beginTransaction();
        try {
            $newPlain->exec("INSERT INTO shortlink.units (id, code, name) VALUES ('00000000-0000-7000-8000-0000000000f9', 'ROGUE99', 'Rogue')");
            $check(false, 'NEW: no-context INSERT into units must be rejected');
        } catch (PDOException $e) {
            $check(str_contains($e->getMessage(), 'row-level security'), 'NEW: no-context INSERT into units is rejected by RLS');
        }
        $newPlain->rollBack();
    });

    // the wrapper restores app.rls_maintenance on every exit: normal return, error rolled back by a savepoint, error caught by plpgsql
    $guard('new-restore', static function () use ($check, $plain, $operator, $dbNew): void {
        $val = static fn (PDO $p): string => (string) $p->query("SELECT coalesce(current_setting('app.rls_maintenance', true), '')")->fetchColumn(); // unset and '' are equivalent
        $badArgs = "shortlink.record_click('00000000-0000-7000-8000-0000000000aa'::uuid, 9::smallint, '')"; // raises 22023 inside the wrapper
        $bad = 'SELECT ' . $badArgs;
        foreach (['runtime session' => $plain($dbNew), 'operator session (maintenance on)' => $operator($dbNew)] as $label => $pdo) {
            $before = $val($pdo);
            $pdo->query('SELECT shortlink.audit_chain_tail()')->fetchAll();
            $check($val($pdo) === $before, "NEW restore ($label): normal return restores the setting ($before)");
            $pdo->beginTransaction();
            $pdo->query("SELECT set_config('app.actor_id', '00000000-0000-7000-8000-000000000001', true)")->fetchAll();
            $pdo->exec('SAVEPOINT s1');
            try {
                $pdo->query($bad)->fetchAll();
                $check(false, "NEW restore ($label): the invalid call must raise");
            } catch (PDOException) {
                $pdo->exec('ROLLBACK TO SAVEPOINT s1');
            }
            $check($val($pdo) === $before, "NEW restore ($label): error rolled back by a savepoint restores the setting");
            $pdo->exec("DO \$\$ BEGIN BEGIN PERFORM {$badArgs}; EXCEPTION WHEN OTHERS THEN NULL; END; PERFORM set_config('test.after_catch', coalesce(current_setting('app.rls_maintenance', true), ''), true); END \$\$");
            $afterCatch = (string) $pdo->query("SELECT current_setting('test.after_catch')")->fetchColumn();
            $check($afterCatch === $before, "NEW restore ($label): error caught by a plpgsql EXCEPTION block restores the setting");
            $pdo->exec('ROLLBACK');
            $check($val($pdo) === $before, "NEW restore ($label): setting unchanged after the transaction");
        }
    });

    // application flows as the real runtime (RlsContext, services), on NEW
    $guard('new-flows', static function () use ($check, $ids, $unitA, $unitB, $opNew, $scalar, $loginPassword): void {
        // login + session validation
        $auth = IdentityService::authenticate('su99.loginu@example.org', $loginPassword);
        $check($auth['user_id'] === $ids['loginu'] && $auth['session_id'] !== '', 'NEW: login creates a session (user read by email under the system context)');
        $val = IdentityService::validateSession($auth['session_id']);
        $check($val['valid'] === true && $val['user_id'] === $ids['loginu'], 'NEW: session validation succeeds (system context reads the bearer token)');
        $val2 = IdentityService::validateSession($ids['sess_staffB']);
        $check($val2['valid'] === true && $val2['user_id'] === $ids['staffB'], 'NEW: validation of the other seeded session succeeds');

        // links in own unit; read back; isolation across units
        $a = LinkLifecycleService::createDraft($ids['staffA'], $unitA, 'su99-unit-a', 'Tautan Unit A', 'https://ahliweb.com/su99/a');
        $b = LinkLifecycleService::createDraft($ids['staffB'], $unitB, 'su99-unit-b', 'Tautan Unit B', 'https://ahliweb.com/su99/b');
        $check(($a['id'] ?? '') !== '' && ($b['id'] ?? '') !== '', 'NEW: staff create a draft link in their own unit');
        $ctxStaffA = RlsContext::forActor($ids['staffA'], [$unitA], false);
        $slugsA = $ctxStaffA->run(static fn (PDO $db): array => $db->query('SELECT slug_normalized FROM shortlink.links ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN));
        $check($slugsA === ['su99-unit-a'], 'NEW: unit A staff sees only the unit A link');
        // RLS link scope: all because this assertion isolates the UNIT filter from the creator-scope filter
        $ctxAdminA = RlsContext::forActor($ids['uaA'], [$unitA], false)->withAllLinks();
        $slugsAdminA = $ctxAdminA->run(static fn (PDO $db): array => $db->query('SELECT slug_normalized FROM shortlink.links ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN));
        $check($slugsAdminA === ['su99-unit-a'], 'NEW: unit A admin (all-links scope) still sees only unit A links: unit isolation holds');
        $upd = $ctxStaffA->run(static function (PDO $db) use ($b): int {
            $st = $db->prepare("UPDATE shortlink.links SET title = 'Tampered' WHERE id = :id");
            $st->execute([':id' => $b['id']]);
            return $st->rowCount();
        });
        $check($upd === 0, 'NEW: cross-unit UPDATE of a link affects 0 rows');
        $title = (string) $scalar($opNew, 'SELECT title FROM shortlink.links WHERE id = :id', [':id' => $b['id']]);
        $check($title === 'Tautan Unit B', 'NEW: the other unit\'s link is unchanged');

        // users / sessions / audit isolation
        $ctxAdminAUsers = RlsContext::forActor($ids['uaA'], [$unitA], false);
        $emails = $ctxAdminAUsers->run(static fn (PDO $db): array => $db->query("SELECT email FROM shortlink.users WHERE email LIKE 'su99.%' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN));
        $check($emails === ['su99.staffa@example.org', 'su99.uaa@example.org'], 'NEW: unit A admin sees only unit A users, not unit B staff or admin');
        $sessSeen = $ctxAdminAUsers->run(static fn (PDO $db): int => (int) $db->query('SELECT count(*) FROM shortlink.sessions')->fetchColumn());
        $check($sessSeen === 0, 'NEW: unit A admin cannot read anyone\'s session rows (bearer tokens)');
        $auditA = $ctxStaffA->run(static fn (PDO $db): array => $db->query('SELECT DISTINCT unit_id FROM shortlink.link_audit_events')->fetchAll(PDO::FETCH_COLUMN));
        $check($auditA === [$unitA], 'NEW: unit A staff reads audit events of unit A only');
        $crossUser = RlsContext::forActor($ids['uaA'], [$unitA], false)->run(static function (PDO $db) use ($ids): int {
            $st = $db->prepare("UPDATE shortlink.users SET name = 'Tampered' WHERE id = :id");
            $st->execute([':id' => $ids['staffB']]);
            return $st->rowCount();
        });
        $check($crossUser === 0, 'NEW: unit A admin cannot UPDATE a unit B user');

        // revoke_user_sessions by the unit admin (SECURITY DEFINER; owner = runtime user in this topology)
        $ctxUa = RlsContext::forActor($ids['uaA'], [$unitA], false);
        $own = $ctxUa->run(static fn (PDO $db): int => (int) $db->query("SELECT shortlink.revoke_user_sessions('" . $ids['staffA'] . "')")->fetchColumn());
        $other = $ctxUa->run(static fn (PDO $db): int => (int) $db->query("SELECT shortlink.revoke_user_sessions('" . $ids['staffB'] . "')")->fetchColumn());
        $check($own >= 1, 'NEW: unit admin revokes the sessions of unit staff via revoke_user_sessions (' . $own . ' rows)');
        $check($other === 0, 'NEW: unit admin cannot revoke the sessions of another unit\'s staff (0 rows)');
        $check((int) $scalar($opNew, 'SELECT count(*) FROM shortlink.sessions WHERE user_id = :u AND revoked_at IS NULL', [':u' => $ids['staffB']]) >= 1, 'NEW: the other unit\'s sessions stay active');
        $check(IdentityService::validateSession($ids['sess_staffA'])['valid'] === false, 'NEW: the revoked session no longer validates');

        // the maintenance setting does not leak out of the definer function
        $leak = $ctxUa->run(static function (PDO $db): array {
            $before = (int) $db->query('SELECT count(*) FROM shortlink.users')->fetchColumn();
            $db->query('SELECT shortlink.revoke_user_sessions(shortlink.ctx_actor())')->fetchAll();
            return [(string) $db->query("SELECT coalesce(current_setting('app.rls_maintenance', true), '')")->fetchColumn(),
                    $before, (int) $db->query('SELECT count(*) FROM shortlink.users')->fetchColumn()];
        });
        $check($leak[0] !== 'on' && $leak[1] === $leak[2] && $leak[1] < (int) $scalar($opNew, 'SELECT count(*) FROM shortlink.users'),
            'NEW: app.rls_maintenance does not leak from the definer function into the caller transaction (users visible before/after: ' . $leak[1] . '/' . $leak[2] . ')');

        // publish -> resolver lookup -> click; audit chain
        $c = LinkLifecycleService::createDraft(Migrator::USER_PLATFORM_OWNER, $unitA, 'su99-publik', 'Tautan Publik', 'https://portal.example.go.id/su99');
        LinkLifecycleService::submitForApproval(Migrator::USER_PLATFORM_OWNER, (string) $c['id'], null, 'ajukan');
        $pub = LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $c['id'], null, 'setujui');
        $check(($pub['status'] ?? '') === 'active', 'NEW: link approval and publication works');
        $res = ResolveSlug::resolve('GET', 'su99-publik', ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', 'Accept-Language' => 'id-ID,id;q=0.9']);
        $check($res['http_status'] === 302 && $res['location'] === 'https://portal.example.go.id/su99', 'NEW: public resolver lookup redirects (view + resolver policy under the single role)');
        $check(ResolveSlug::resolve('GET', 'su99-unit-a')['http_status'] === 404, 'NEW: resolver does not serve a draft link');
        $check($res['click_recorded'] === true && (int) $scalar($opNew, 'SELECT coalesce(sum(valid_clicks), 0) FROM shortlink.link_daily_stats') >= 1, 'NEW: record_click (definer wrapper) aggregated the click');
        $chain = RlsContext::systemGlobal()->run(static fn (PDO $db): array => AuditChainVerifier::verify($db));
        $check($chain['valid'] === true && $chain['checked_rows'] >= 5, 'NEW: audit events were written and the hash chain verifies (' . $chain['checked_rows'] . ' rows)');
        $touched = RlsContext::systemGlobal()->run(static function (PDO $db): array {
            return [$db->exec("UPDATE shortlink.link_audit_events SET reason = 'x'"), $db->exec('DELETE FROM shortlink.link_audit_events')];
        });
        $check($touched === [0, 0], 'NEW: audit events cannot be updated or deleted even by the system context (no policy); owner privileges alone are not enough');
        $check(RlsContext::systemGlobal()->run(static fn (PDO $db): int => (int) $db->query('SELECT count(*) FROM shortlink.link_audit_events')->fetchColumn()) >= 5, 'NEW: audit rows are all still there');
    });

    // operator scripts on NEW
    $guard('new-operator', static function () use ($check, $opNew, $newPlain, $scalar, $root, $dbNew, $suRole, $suPass, $run, $host, $port): void {
        $before = (int) $scalar($opNew, 'SELECT count(*) FROM shortlink.units');
        // without the maintenance setting the table owner is subject to FORCE RLS: seeding fails closed
        $newPlain->beginTransaction();
        try {
            $newPlain->exec("INSERT INTO shortlink.units (id, code, name) VALUES ('00000000-0000-7000-8000-0000000000f8', 'OPR99', 'Operator')");
            $check(false, 'NEW: owner without maintenance setting must not insert units');
        } catch (PDOException $e) {
            $check(str_contains($e->getMessage(), 'row-level security'), 'NEW: owner without the maintenance setting is subject to RLS (explicit path required)');
        }
        $newPlain->rollBack();
        Migrator::seedCatalog();
        $check((int) $scalar($opNew, 'SELECT count(*) FROM shortlink.units') === $before, 'NEW: Migrator::seedCatalog (maintenance path) is idempotent on the single-user database');
        $env = ['DB_HOST' => $host, 'DB_PORT' => (string) $port, 'DB_DATABASE' => $dbNew, 'DB_USERNAME' => $suRole, 'DB_PASSWORD' => $suPass, 'APP_ENV' => 'testing'];
        $r = $run([PHP_BINARY, $root . '/scripts/seed-example-units.php'], $env);
        $check($r['code'] === 0, 'NEW: scripts/seed-example-units.php runs (exit ' . $r['code'] . ' ' . substr($r['err'] . $r['out'], -200) . ')');
        $check((int) $scalar($opNew, 'SELECT count(*) FROM shortlink.units') >= $before, 'NEW: seed-example-units.php leaves the unit catalog intact');
        $logsBefore = (int) $scalar($opNew, 'SELECT count(*) FROM shortlink.link_access_logs');
        $r = $run([PHP_BINARY, $root . '/scripts/seed-access-logs.php'], $env);
        $check($r['code'] === 0, 'NEW: scripts/seed-access-logs.php runs under the system context (exit ' . $r['code'] . ' ' . substr($r['err'] . $r['out'], -200) . ')');
        $check((int) $scalar($opNew, 'SELECT count(*) FROM shortlink.link_access_logs') > $logsBefore, 'NEW: seed-access-logs.php inserted visit rows');
    });

    // ---------------------------------------------------------------------------------------------------------------
    // 6. The patch turns OLD into the safe state, changes no data, and is idempotent
    // ---------------------------------------------------------------------------------------------------------------
    $patch = $root . '/database/sql/patches/20261206_rls_single_user_maintenance.sql';
    $check(strcmp('20261206_iam_unit_scope.sql', basename($patch)) < 0, 'patch file name sorts AFTER 20261206_iam_unit_scope.sql') ;
    $guard('patch', static function () use ($check, $opOld, $dbOld, $suRole, $suPass, $psql, $patch, $tableDigest, $permissiveTrue, $plain, $scalar, $idsOld, $unitA, $useDb): void {
        $useDb($dbOld, $suRole, $suPass);
        $digestBefore = $tableDigest($opOld);
        // fail closed: an extra SECURITY DEFINER function without the pattern aborts the patch and changes nothing
        $opOld->exec("CREATE FUNCTION shortlink.zz_unpatterned() RETURNS int LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS 'SELECT 1'");
        $failed = $psql($dbOld, $suRole, $suPass, ['-1'], $patch);
        $check($failed['code'] !== 0 && str_contains($failed['err'], 'zz_unpatterned'), 'patch aborts and names a SECURITY DEFINER function without the pattern');
        $check(count($permissiveTrue($plain($dbOld))) === 29, 'aborted patch changed nothing (29 permissive true policies remain, one transaction)');
        $opOld->exec('DROP FUNCTION shortlink.zz_unpatterned()');
        $apply1 = $psql($dbOld, $suRole, $suPass, ['-1'], $patch);
        $check($apply1['code'] === 0, 'patch applies in one transaction on the OLD single-user database (' . substr($apply1['err'], 0, 300) . ')');
        $check(str_contains($apply1['err'], 'rewritten to the maintenance predicate: 29'), 'patch rewrote exactly the 29 owner policies');
        $snap = static fn (PDO $p): string => (string) $p->query(
            "SELECT md5(string_agg(tablename || policyname || roles::text || coalesce(qual, '') || coalesce(with_check, ''), '|' ORDER BY tablename, policyname))
             FROM pg_policies WHERE schemaname = 'shortlink'"
        )->fetchColumn() . '/' . (string) $p->query(
            "SELECT md5(string_agg(p.oid::regprocedure::text || coalesce(p.proconfig::text, '') || p.prosrc, '|' ORDER BY p.oid::regprocedure::text))
             FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'shortlink'"
        )->fetchColumn();
        $pdo = $plain($dbOld);
        $check($permissiveTrue($pdo) === [], 'OLD after patch: no permissive "true" policy applies to PUBLIC');
        $snapAfter1 = $snap($pdo);
        $apply2 = $psql($dbOld, $suRole, $suPass, ['-1'], $patch);
        $check($apply2['code'] === 0, 'patch is re-runnable (second run succeeds)');
        $check($snap($plain($dbOld)) === $snapAfter1, 'patch is idempotent: policies and function settings identical after the second run');
        $opAfter = (static function () use ($opOld): PDO { $opOld->exec("SET app.rls_maintenance = 'on'"); return $opOld; })();
        $check($tableDigest($opAfter) === $digestBefore, 'patch changes no data (row counts and content digest of every table unchanged)');
        $check((int) $scalar($pdo, 'SELECT count(*) FROM shortlink.users') === 0 && (int) $scalar($pdo, 'SELECT count(*) FROM shortlink.sessions') === 0,
            'OLD after patch: no context and no maintenance sees 0 users and 0 sessions (was a full leak)');
        $posture = PostgreSql::introspectSecurityPosture($pdo);
        $check($posture['healthy'] === true && PostgreSql::postureChecks($posture)['all_ok'] === true, 'OLD after patch: posture is HEALTHY');
        $ctxUa = RlsContext::forActor($idsOld['uaA'], [$unitA], false);
        $n = $ctxUa->run(static fn (PDO $db): int => (int) $db->query("SELECT shortlink.revoke_user_sessions('" . $idsOld['staffA'] . "')")->fetchColumn());
        $check($n >= 1, 'OLD after patch: revoke_user_sessions by the unit admin still works (' . $n . ' rows)');
        $n2 = $ctxUa->run(static fn (PDO $db): int => (int) $db->query("SELECT shortlink.revoke_user_sessions('" . $idsOld['staffB'] . "')")->fetchColumn());
        $check($n2 === 0, 'OLD after patch: the unit admin cannot revoke another unit\'s sessions');
    });

    // the patch is a no-op for policies on a role-separated database (the CI source database)
    $guard('patch-role-separated', static function () use ($check, $psql, $patch, $srcDb, $host, $port): void {
        $mig = new PDO(sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, (int) $port, $srcDb), 'awshortlink_migrator', 'awshortlink_migrator_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $snap = static fn (): string => (string) $mig->query(
            "SELECT md5(string_agg(tablename || policyname || roles::text || coalesce(qual, '') || coalesce(with_check, ''), '|' ORDER BY tablename, policyname)) FROM pg_policies WHERE schemaname = 'shortlink'"
        )->fetchColumn();
        $before = $snap();
        $r = $psql($srcDb, 'awshortlink_migrator', 'awshortlink_migrator_pw', ['-1'], $patch);
        $check($r['code'] === 0, 'patch applies on a role-separated database (' . substr($r['err'], 0, 300) . ')');
        $check($snap() === $before, 'patch leaves every policy of a role-separated database unchanged');
        $check(str_contains($r['err'], 'rewritten to the maintenance predicate: 0'), 'patch rewrote 0 policies on the role-separated database');
    });
} catch (Throwable $e) {
    $fails[] = 'suite aborted: ' . $e::class . ': ' . $e->getMessage();
    echo '    [FAIL] suite aborted: ' . $e->getMessage() . "\n";
} finally {
    foreach ($keepEnv as $k => $v) {
        putenv($v === false ? $k : $k . '=' . $v);
    }
    PostgreSql::resetConnections();
    try {
        $dropAll();
    } catch (Throwable $e) {
        echo '    [WARN] cleanup of ' . $dbNew . ' / ' . $dbOld . ' / ' . $suRole . ' failed: ' . $e->getMessage() . "\n";
    }
    $rmTree($tmp);
}

if ($fails !== []) {
    throw new RuntimeException('TST-RLS-SU-001 FAILED (' . count($fails) . ' of ' . TestAssert::$assertions . " assertions):\n - " . implode("\n - ", $fails));
}

echo '    [PASS] 27_single_user_hosting_rls_smoke.php (' . TestAssert::$assertions . " assertions)\n";
