<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use Tests\TestAssert;

/*
 * TST-OPS-BUILD-001 - release build scripts fail early and clearly, and the production upgrade package does not
 * depend on the local CI test database (found during the v1.5.1 production deploy on 2026-12-05: the build stopped
 * with "invalid container name or ID: value is empty" because postgres-test was down).
 *
 * scripts/generate-shared-hosting-sql.sh is exercised for real against a stub `docker` on PATH (no Docker in the test
 * container): it must stop with an actionable message when the container is missing, when the schema/backup role is
 * not loaded and when the dump is incomplete, and must produce a sanitised import file from a complete dump. The
 * script is copied into a temporary root, so the real build/ directory is never touched. The WITH_IMPORT_SQL switch
 * of build-release-zip.sh and its use by upgrade-ssh.sh are checked statically (building the zip needs `zip` and a
 * full vendor copy, which belong to scripts/ci.sh step 5).
 */
echo "==> [20] Running Release Build Scripts Suite (import-SQL guard, upgrade package without import SQL, TST-OPS-BUILD-001)...\n";

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/aw-build-' . bin2hex(random_bytes(6));

/** @return array{0:int,1:string,2:string} exit code, stdout, stderr */
$run = static function (string $cmd, array $env): array {
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('proc_open failed');
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out, $err];
};

$rmTree = static function (string $dir) use (&$rmTree): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) && !is_link($path) ? $rmTree($path) : unlink($path);
    }
    rmdir($dir);
};

try {
    mkdir($tmp . '/scripts', 0700, true);
    mkdir($tmp . '/bin', 0700, true);
    copy($root . '/scripts/generate-shared-hosting-sql.sh', $tmp . '/scripts/generate-shared-hosting-sql.sh');

    // Stub docker: `compose ... ps -q` prints STUB_CID; `exec ... psql` prints STUB_SCHEMA; `exec ... pg_dump`
    // prints the file STUB_DUMP (or fails when STUB_DUMP_FAIL=1).
    file_put_contents($tmp . '/bin/docker', <<<'SH'
#!/usr/bin/env bash
case "$1" in
  compose) printf '%s' "${STUB_CID:-}"; [[ -n "${STUB_CID:-}" ]] && echo; exit 0 ;;
  exec)
    for a in "$@"; do
      case "$a" in
        psql) echo "${STUB_SCHEMA:-}"; exit 0 ;;
        pg_dump) [[ "${STUB_DUMP_FAIL:-0}" == "1" ]] && { echo "pg_dump: error" >&2; exit 1; }; cat "${STUB_DUMP}"; exit 0 ;;
      esac
    done ;;
esac
echo "stub docker: unexpected call: $*" >&2; exit 99
SH);
    chmod($tmp . '/bin/docker', 0700);

    $script = 'bash ' . escapeshellarg($tmp . '/scripts/generate-shared-hosting-sql.sh');
    $baseEnv = ['PATH' => $tmp . '/bin:/usr/local/bin:/usr/bin:/bin', 'HOME' => $tmp];
    $outFile = $tmp . '/build/database_import.sql';

    // 1. Container not running.
    [$rc, , $err] = $run($script, $baseEnv + ['STUB_CID' => '']);
    TestAssert::true($rc !== 0, 'Missing container: non-zero exit');
    TestAssert::contains('postgres-test container is not running', $err, 'Missing container: clear message');
    TestAssert::contains("bash scripts/ci.sh", $err, 'Missing container: tells how to fix');
    TestAssert::contains('WITH_IMPORT_SQL=0', $err, 'Missing container: points upgrades to the package without import SQL');
    TestAssert::true(!str_contains($err, 'invalid container name'), 'Missing container: no cryptic docker error');
    TestAssert::true(!file_exists($outFile), 'Missing container: no import file written');

    // 2. Container running, schema or backup role not loaded.
    [$rc, , $err] = $run($script, $baseEnv + ['STUB_CID' => 'abc123', 'STUB_SCHEMA' => 'f']);
    TestAssert::true($rc !== 0, 'Schema missing: non-zero exit');
    TestAssert::contains('schema or the awshortlink_backup role is not loaded', $err, 'Schema missing: clear message');
    TestAssert::true(!file_exists($outFile), 'Schema missing: no import file written');

    // 3. pg_dump fails.
    file_put_contents($tmp . '/dump.sql', "SET x = 1;\n");
    [$rc, , $err] = $run($script, $baseEnv + ['STUB_CID' => 'abc123', 'STUB_SCHEMA' => 't', 'STUB_DUMP' => $tmp . '/dump.sql', 'STUB_DUMP_FAIL' => '1']);
    TestAssert::true($rc !== 0, 'pg_dump failure: non-zero exit');
    TestAssert::contains('pg_dump from postgres-test failed', $err, 'pg_dump failure: clear message');
    TestAssert::true(!file_exists($outFile), 'pg_dump failure: no import file written');
    TestAssert::true(!file_exists($tmp . '/build/tmp_inserts.sql'), 'pg_dump failure: temporary dump removed');

    // 4. Incomplete dump (no shortlink.links table).
    file_put_contents($tmp . '/dump.sql', "CREATE SCHEMA shortlink;\nCREATE TABLE shortlink.users (id uuid);\n");
    [$rc, , $err] = $run($script, $baseEnv + ['STUB_CID' => 'abc123', 'STUB_SCHEMA' => 't', 'STUB_DUMP' => $tmp . '/dump.sql']);
    TestAssert::true($rc !== 0, 'Incomplete dump: non-zero exit');
    TestAssert::contains('does not contain shortlink.links', $err, 'Incomplete dump: clear message');
    TestAssert::true(!file_exists($outFile), 'Incomplete dump: no import file written');

    // 5. Complete dump: import file produced, demo credentials of the protected accounts stripped.
    $dump = "CREATE SCHEMA shortlink;\n\\restrict abc\nCREATE TABLE shortlink.links (\n    id uuid\n);\n"
        . "INSERT INTO shortlink.users VALUES ('00000000-0000-7000-8000-000000000001', 'a@example.invalid', "
        . "'\$2y\$12\$abcdefghijklmnopqrstuv', 'JBSWY3DPEHPK3PXP', '2026-01-01', 'active');\n\\unrestrict abc\n";
    file_put_contents($tmp . '/dump.sql', $dump);
    [$rc, $out, $err] = $run($script, $baseEnv + ['STUB_CID' => 'abc123', 'STUB_SCHEMA' => 't', 'STUB_DUMP' => $tmp . '/dump.sql']);
    TestAssert::same(0, $rc, 'Complete dump: exit 0 (stderr: ' . trim($err) . ')');
    TestAssert::contains('[OK] Generated standalone SQL import file', $out, 'Complete dump: success line');
    $sql = (string) @file_get_contents($outFile);
    TestAssert::contains('CREATE SCHEMA IF NOT EXISTS shortlink;', $sql, 'Import file: idempotent schema creation');
    TestAssert::contains('CREATE TABLE shortlink.links (', $sql, 'Import file: contains the dumped schema');
    TestAssert::contains("NULL, NULL, NULL, 'invited'", $sql, 'Import file: protected accounts shipped as invited without credentials');
    TestAssert::true(preg_match('/JBSWY3DPEHPK3PXP|\$2y\$/', $sql) === 0, 'Import file: no demo password hash or TOTP secret');
    TestAssert::true(preg_match('/^\\\\(un)?restrict/m', $sql) === 0, 'Import file: psql \\restrict meta-commands removed');
    TestAssert::true(!file_exists($tmp . '/build/tmp_inserts.sql'), 'Complete dump: temporary dump removed');

    // 6. Static: build-release-zip.sh switch and its use by upgrade-ssh.sh.
    $build = (string) file_get_contents($root . '/scripts/build-release-zip.sh');
    TestAssert::contains('WITH_IMPORT_SQL="${WITH_IMPORT_SQL:-1}"', $build, 'Build: import SQL included by default (first install)');
    TestAssert::true(
        preg_match('/if \[\[ "\$\{WITH_IMPORT_SQL\}" == "1" \]\]; then\s+echo "==> 1\. Generating[^\n]*\n\s+"\$\{ROOT_DIR\}\/scripts\/generate-shared-hosting-sql\.sh"/', $build) === 1,
        'Build: generate-shared-hosting-sql.sh runs only when WITH_IMPORT_SQL=1'
    );
    TestAssert::true(
        preg_match('/if \[\[ "\$\{WITH_IMPORT_SQL\}" == "1" \]\]; then\s+cp "\$\{BUILD_DIR\}\/database_import\.sql"/', $build) === 1,
        'Build: import SQL copied into the zip only when WITH_IMPORT_SQL=1'
    );
    TestAssert::contains('rm -f "${BUILD_DIR}/database_import.sql"', $build, 'Build: stale import file removed for upgrade packages');
    $upgrade = (string) file_get_contents($root . '/scripts/upgrade-ssh.sh');
    TestAssert::contains('WITH_IMPORT_SQL=0 bash "${ROOT_DIR}/scripts/build-release-zip.sh"', $upgrade, 'Upgrade: builds the package without import SQL');
    TestAssert::contains("grep -qx 'database_import.sql'", $upgrade, 'Upgrade: refuses a zip that contains the import SQL');
    // Fail-closed X-Actor-Id check after the upgrade (#97, THR-028): random UUID, no cookie, no mutation.
    TestAssert::contains('X-Actor-Id: ${rand_uuid}', $upgrade, 'Upgrade: verification sends a random X-Actor-Id without a cookie');
    TestAssert::contains('/api/v1/audit/verify-chain', $upgrade, 'Upgrade: verification posts verify-chain with the header and expects 401');
    TestAssert::contains('(cek APP_ENV=production di .env)', $upgrade, 'Upgrade: a header that is not ignored is reported as a warning (exit non-zero)');
    $postDeploy = (string) file_get_contents($root . '/scripts/post-deploy-verify.sh');
    TestAssert::contains('-e APP_ENV=testing', $postDeploy, 'Post-deploy verify: runs the in-process checks under APP_ENV=testing');
    TestAssert::contains('X-Actor-Id', $postDeploy, 'Post-deploy verify: checks that X-Actor-Id is ignored outside APP_ENV=testing');
    $smokeSh = (string) file_get_contents($root . '/scripts/smoke.sh');
    TestAssert::contains('-e APP_ENV=testing', $smokeSh, 'Smoke harness: suites run with APP_ENV=testing');
    TestAssert::contains('tests/28_actor_header_fail_closed_smoke.php', $smokeSh, 'Smoke harness: registers the fail-closed actor-header suite');
    $deploy = (string) file_get_contents($root . '/scripts/deploy-ssh.sh');
    TestAssert::contains('[[ -f "${ZIP}" && -f "${SQL}" ]] || bash "${ROOT_DIR}/scripts/build-release-zip.sh"', $deploy, 'First install: rebuilds with import SQL when the file is missing');
} finally {
    $rmTree($tmp);
}

echo sprintf("    [PASS] 20_release_build_scripts_smoke.php (%d assertions)\n", TestAssert::$assertions);
