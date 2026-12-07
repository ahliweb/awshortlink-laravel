<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Ops\OpsAndSecurityService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-APIKEY-002 (issue #109, PERM-053 api_keys.manage_own, PERM-054 api_keys.manage_scoped, UI-017 Pengaturan > Kunci API):
 *   1. The key list is read in the actor's own RLS context: a global account sees every key, any other holder of
 *      ops.health.view only their own (it used to be read as the system context, so everybody saw every key).
 *   2. POST <base>/admin/settings/api-keys/revoke revokes a key (reason required, audited, PRG, only owner or
 *      api_keys.manage_scoped); a revoked key no longer authenticates. revokeApiCredential() used to run in a global
 *      RLS context for every caller.
 *   3. The per-key rate limit is counted in the database, so it holds across PDO connections and PHP processes
 *      (it used to be a static array per process). Two real child processes hammer one key at the same time.
 * Passwords and tokens are never literals; tokens go to the child processes through an environment variable only.
 */
const T33_NOW = 1900000020;
const T33_LIMIT = 10;

if (($argv[1] ?? '') === 'worker') {
    // Child process: authenticate N times with the token handed over in the environment, print the accepted count.
    $token = (string) getenv('AWSL_T33_TOKEN');
    $accepted = 0;
    for ($i = 0; $i < 12; $i++) {
        $r = OpsAndSecurityService::authenticateApiToken($token, 'links.list_internal', T33_NOW + ($i % 3));
        if ($r['authenticated']) {
            $accepted++;
        }
    }
    echo 'ACCEPTED=' . $accepted . "\n";
    exit(0);
}

echo "==> [33] Running API key list, revoke and rate-limit suite (TST-APIKEY-002)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$unitA = Migrator::UNIT_BRANCH_NORTH;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$admin = UuidV7::generate();
$combo = UuidV7::generate();
$auditorGlobal = UuidV7::generate();
$unitAdmin = UuidV7::generate();
$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, 'seed-hash-unchanged', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-APIKEY-002 fixture')"
);
$insMem = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
     VALUES (:id, :user, :unit, 'active', :by, 'TST-APIKEY-002 fixture')"
);
foreach ([
    [$admin, 'Admin Utama', [['org_admin', 'global', null]]],
    // not global, holds ops.health.view (auditor) AND api_keys.manage_own (unit_admin): the actor of the original leak
    [$combo, 'Staf Gabungan A', [['unit_admin', 'unit_descendants', $unitA], ['auditor', 'unit', $unitA]]],
    // ops.health.view with global scope but no api_keys.manage_own
    [$auditorGlobal, 'Auditor Global', [['auditor', 'global', null]]],
    [$unitAdmin, 'Admin Unit A', [['unit_admin', 'unit_descendants', $unitA]]],
] as [$id, $name, $assignments]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => 'apikey33.' . substr(str_replace('-', '', $id), -12) . '@example.org']);
    foreach ($assignments as [$role, $scope, $unit]) {
        $assign->execute([
            ':id' => UuidV7::generate(), ':user' => $id, ':role' => $roleId($role), ':scope' => $scope, ':unit' => $unit,
            ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
        ]);
        if ($unit !== null) {
            $insMem->execute([':id' => UuidV7::generate(), ':user' => $id, ':unit' => $unit, ':by' => $owner]);
        }
    }
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$revoke = static fn (string $actor, array $body): array => Kernel::handle('POST', (Branding::basePath() . '/admin/settings/api-keys/revoke'), $html($actor), [], $body);
$page = static fn (string $actor, string $msg = ''): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/settings'), $html($actor), ['tab' => 'api'] + ($msg !== '' ? ['msg' => $msg] : []))['body'];
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$one = static function (string $sql, array $p = []) use ($mig): mixed {
    $st = $mig->prepare($sql);
    $st->execute($p);
    return $st->fetchColumn();
};
$revokedAt = static fn (string $id): mixed => $one('SELECT revoked_at FROM shortlink.api_credentials WHERE id = :i', [':i' => $id]);

// Keys: admin (platform-level), platform owner, combo (own, no unit)
$kAdmin = OpsAndSecurityService::createApiCredential($admin, 'Kunci Milik Admin 33', ['links.list_internal'], RlsContext::ROOT_UNIT_ID);
$kOwner = OpsAndSecurityService::createApiCredential($owner, 'Kunci Milik Pemilik 33', ['links.list_internal'], RlsContext::ROOT_UNIT_ID);
$kCombo = OpsAndSecurityService::createApiCredential($combo, 'Kunci Milik Gabungan 33', ['links.list_internal']);
TestAssert::same(null, $one("SELECT unit_id FROM shortlink.api_credentials WHERE id = :i", [':i' => $kCombo['credential_id']]), 'A non-global actor can create an own key without a unit (audit filed under their unit)');
TestAssert::same(3, (int) $one('SELECT count(*) FROM shortlink.api_credentials'), 'Three keys with three different owners exist');

// 1. List per actor
$asAdmin = $page($admin);
foreach (['Kunci Milik Admin 33', 'Kunci Milik Pemilik 33', 'Kunci Milik Gabungan 33'] as $n) {
    TestAssert::contains($n, $asAdmin, "Global account (org_admin) sees key '{$n}'");
}
TestAssert::contains('3 Kunci Terdaftar', $asAdmin, 'Global account: the counter shows all keys');
$asAuditorGlobal = $page($auditorGlobal);
TestAssert::contains('Kunci Milik Admin 33', $asAuditorGlobal, 'Global auditor sees all keys (read)');
$asCombo = $page($combo);
TestAssert::contains('Kunci Milik Gabungan 33', $asCombo, 'Non-global holder of ops.health.view sees their own key');
TestAssert::true(!str_contains($asCombo, 'Kunci Milik Admin 33') && !str_contains($asCombo, 'Kunci Milik Pemilik 33'), 'Non-global holder does NOT see other owners keys (name)');
TestAssert::true(!str_contains($asCombo, $kAdmin['prefix']) && !str_contains($asCombo, $kOwner['prefix']), 'Non-global holder does NOT see other owners key prefixes');
TestAssert::contains('1 Kunci Terdaftar', $asCombo, 'Non-global holder: the counter counts only their own keys');
TestAssert::true(!str_contains($asCombo, 'confirm(') && !str_contains($asCombo, 'alert('), 'The key list has no JS confirm/alert');
TestAssert::contains('name="reason"', $asCombo, 'Revoke form has a mandatory reason field');
TestAssert::true(preg_match('/<label for="(revoke-reason-[^"]+)"[^>]*>[^<]+<\/label><input[^>]*id="\1"/', $asCombo) === 1, 'The reason field has a label bound to it (WCAG 2.2 AA)');
TestAssert::contains((Branding::basePath() . '/admin/settings/api-keys/revoke'), $asCombo, 'Revoke form posts to the revoke route');
// Direct RLS (the same policies, outside the UI)
$rlsCount = static fn (RlsContext $c): int => $c->run(static fn (PDO $d): int => (int) $d->query('SELECT count(*) FROM shortlink.api_credentials')->fetchColumn());
TestAssert::same(1, $rlsCount(RlsContext::forActor($combo, [$unitA], false)), 'RLS: a non-global actor context selects only its own key');
TestAssert::same(3, $rlsCount(RlsContext::forActor($admin, [$root], true)), 'RLS: a global context selects all keys');
$upd = RlsContext::forActor($combo, [$unitA], false)->run(static function (PDO $d) use ($kAdmin): int {
    $st = $d->prepare('UPDATE shortlink.api_credentials SET revoked_at = now() WHERE id = :i');
    $st->execute([':i' => $kAdmin['credential_id']]);
    return $st->rowCount();
});
TestAssert::same(0, $upd, 'RLS: a non-global actor context cannot UPDATE (revoke) another owners key');
TestAssert::same(null, $revokedAt($kAdmin['credential_id']), 'The other owners key is still active after the direct UPDATE attempt');

// 2. Revoke
$auditBefore = (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.revoked'");
$noReason = $revoke($combo, ['credential_id' => $kCombo['credential_id'], 'reason' => '']);
TestAssert::true(str_contains($loc($noReason), 'msg=err_revoke_reason'), 'Revoke without a reason is refused: ' . $loc($noReason));
$shortReason = $revoke($combo, ['credential_id' => $kCombo['credential_id'], 'reason' => 'ya']);
TestAssert::true(str_contains($loc($shortReason), 'msg=err_revoke_reason'), 'A too short reason is refused');
TestAssert::same(null, $revokedAt($kCombo['credential_id']), 'No change after refused requests');
TestAssert::contains('alasan pencabutan wajib', $page($combo, 'err_revoke_reason'), 'The refusal is explained on the screen');

// not the owner, cannot see the key (RLS) -> not found, nothing changes
$r = $revoke($combo, ['credential_id' => $kAdmin['credential_id'], 'reason' => 'Percobaan mencabut kunci orang lain']);
TestAssert::true(str_contains($loc($r), 'msg=err_revoke_notfound'), 'A non-owner without scope gets not-found: ' . $loc($r));
TestAssert::same(null, $revokedAt($kAdmin['credential_id']), 'The other owners key is untouched');
// service level: same refusal
try {
    OpsAndSecurityService::revokeApiCredential($combo, $kAdmin['credential_id'], 'Percobaan lewat service');
    TestAssert::true(false, 'Service must refuse a non-owner without scope');
} catch (RuntimeException $e) {
    TestAssert::same('API_CREDENTIAL_NOT_FOUND', $e->getMessage(), 'Service: a key outside the actor RLS scope is not found');
}
// holder of ops.health.view without api_keys.manage_own, global scope: sees the key but may not revoke it
$r = $revoke($auditorGlobal, ['credential_id' => $kAdmin['credential_id'], 'reason' => 'Auditor tidak berhak mencabut']);
TestAssert::true(str_contains($loc($r), 'msg=err_revoke_forbidden'), 'Global auditor (no api_keys.manage_own/scoped) is refused: ' . $loc($r));
TestAssert::same(null, $revokedAt($kAdmin['credential_id']), 'Key untouched after the auditor attempt');
// no ops.health.view: the Pengaturan screen is closed
$r = $revoke($unitAdmin, ['credential_id' => $kAdmin['credential_id'], 'reason' => 'Admin unit tanpa akses Pengaturan']);
TestAssert::true(str_contains($loc($r), 'msg=err_revoke_forbidden'), 'unit_admin (no ops.health.view) is refused');
$r = Kernel::handle('POST', (Branding::basePath() . '/admin/settings/api-keys/revoke'), ['Accept' => 'text/html'], [], ['credential_id' => $kAdmin['credential_id'], 'reason' => 'Anonim mencoba']);
TestAssert::true($r['status'] === 302 || $r['status'] === 401 || $r['status'] === 403, 'Anonymous request is refused');
TestAssert::same(null, $revokedAt($kAdmin['credential_id']), 'Key untouched after anonymous/unauthorized attempts');
TestAssert::same($auditBefore, (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.revoked'"), 'No api_keys.revoked audit for refused requests');
foreach (['', 'bukan-uuid', "' OR 1=1 --"] as $badId) {
    $r = $revoke($admin, ['credential_id' => $badId, 'reason' => 'Id tidak sah']);
    TestAssert::true(str_contains($loc($r), 'msg=err_revoke_notfound'), 'Invalid credential id is refused');
}

// the owner revokes their own key
$tokenCombo = $kCombo['plaintext_token'];
TestAssert::true(OpsAndSecurityService::authenticateApiToken($tokenCombo, 'links.list_internal', T33_NOW)['authenticated'], 'Before revoking, the key authenticates');
$r = $revoke($combo, ['credential_id' => $kCombo['credential_id'], 'reason' => 'Kunci bocor pada uji 33']);
TestAssert::same(302, $r['status'], 'Revoke answers with a redirect (PRG)');
TestAssert::same((Branding::basePath() . '/admin/settings?tab=api&msg=key_revoked'), $loc($r), 'PRG goes back to the key tab with the success banner');
TestAssert::true($revokedAt($kCombo['credential_id']) !== null, 'The owner revoked their own key');
TestAssert::contains('berhasil dicabut', $page($combo, 'key_revoked'), 'The success banner is shown in Indonesian');
TestAssert::true(!str_contains($page($combo), 'Kunci Milik Gabungan 33'), 'A revoked key leaves the active list');
$audit = $mig->prepare("SELECT reason FROM shortlink.link_audit_events WHERE action = 'api_keys.revoked' AND subject_id = :s AND actor_id = :a");
$audit->execute([':s' => $kCombo['credential_id'], ':a' => $combo]);
$auditReasons = $audit->fetchAll(PDO::FETCH_COLUMN);
TestAssert::same(1, count($auditReasons), 'api_keys.revoked audit event is recorded for the actor');
TestAssert::contains('Kunci bocor pada uji 33', (string) $auditReasons[0], 'The audit event carries the reason');
TestAssert::true(!str_contains((string) $auditReasons[0], $tokenCombo), 'No secret in the audit trail');
$after = OpsAndSecurityService::authenticateApiToken($tokenCombo, 'links.list_internal', T33_NOW + 1);
TestAssert::same(401, $after['http_status'], 'A revoked key is refused (401)');
TestAssert::same('API_TOKEN_REVOKED_OR_EXPIRED', $after['error_code'], 'Revoked key error code');
$again = $revoke($combo, ['credential_id' => $kCombo['credential_id'], 'reason' => 'Dicabut dua kali']);
TestAssert::true(str_contains($loc($again), 'msg=err_revoke_done'), 'Revoking twice is reported, not an error page');
TestAssert::same(1, (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.revoked' AND subject_id = :s", [':s' => $kCombo['credential_id']]), 'No second audit event for the double revoke');

// a global account with api_keys.manage_scoped revokes someone elses key
$kCombo2 = OpsAndSecurityService::createApiCredential($combo, 'Kunci Gabungan Kedua 33', ['links.list_internal']);
$r = $revoke($admin, ['credential_id' => $kCombo2['credential_id'], 'reason' => 'Pencabutan oleh admin utama']);
TestAssert::same((Branding::basePath() . '/admin/settings?tab=api&msg=key_revoked'), $loc($r), 'A global account with api_keys.manage_scoped revokes another owners key');
TestAssert::true($revokedAt($kCombo2['credential_id']) !== null, 'The other owners key is revoked');
TestAssert::same(1, (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.revoked' AND subject_id = :s AND actor_id = :a", [':s' => $kCombo2['credential_id'], ':a' => $admin]), 'Audit names the revoking admin');
TestAssert::same(401, OpsAndSecurityService::authenticateApiToken($kCombo2['plaintext_token'], 'links.list_internal', T33_NOW + 2)['http_status'], 'The admin-revoked key is refused');

// 3. Rate limit across connections and processes
$kRate = OpsAndSecurityService::createApiCredential($admin, 'Kunci Batas Laju 33', ['links.list_internal'], RlsContext::ROOT_UNIT_ID, 3);
$tok = $kRate['plaintext_token'];
$pdoA = PostgreSql::connection('pgsql', true);
$pdoB = PostgreSql::connection('pgsql', true);
TestAssert::true($pdoA !== $pdoB, 'Two separate PDO connections');
$seq = [];
foreach ([$pdoA, $pdoB, $pdoA, $pdoB, $pdoA] as $i => $conn) {
    $seq[] = OpsAndSecurityService::authenticateApiToken($tok, 'links.list_internal', T33_NOW + $i, $conn)['http_status'];
}
TestAssert::same([200, 200, 200, 429, 429], $seq, 'Limit 3 per minute counts across two connections: 3 accepted, then 429');
$hits = (int) $one('SELECT rate_window_hits FROM shortlink.api_credentials WHERE id = :i', [':i' => $kRate['credential_id']]);
TestAssert::same(3, $hits, 'A refused request is not counted');
$next = OpsAndSecurityService::authenticateApiToken($tok, 'links.list_internal', T33_NOW + 60, $pdoB);
TestAssert::same(200, $next['http_status'], 'A new window reopens the key');
TestAssert::same(1, (int) $one('SELECT rate_window_hits FROM shortlink.api_credentials WHERE id = :i', [':i' => $kRate['credential_id']]), 'The new window starts its counter at 1');
$noMem = OpsAndSecurityService::authenticateApiToken($tok, 'users.disable', T33_NOW + 61, $pdoA);
TestAssert::same(403, $noMem['http_status'], 'A scope refusal does not consume the budget');
TestAssert::same(1, (int) $one('SELECT rate_window_hits FROM shortlink.api_credentials WHERE id = :i', [':i' => $kRate['credential_id']]), 'Counter unchanged after a scope refusal');

// real parallel processes: limit 10, two workers x 12 attempts in the same window -> exactly 10 accepted overall
$kPar = OpsAndSecurityService::createApiCredential($admin, 'Kunci Paralel 33', ['links.list_internal'], RlsContext::ROOT_UNIT_ID, T33_LIMIT);
$procs = [];
$pipes = [];
for ($w = 0; $w < 2; $w++) {
    $env = getenv();
    $env['AWSL_T33_TOKEN'] = $kPar['plaintext_token'];
    $procs[$w] = proc_open([PHP_BINARY, __FILE__, 'worker'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$w], null, $env);
    TestAssert::true(is_resource($procs[$w]), "Worker {$w} started");
}
$totalAccepted = 0;
foreach ($procs as $w => $proc) {
    $out = (string) stream_get_contents($pipes[$w][1]);
    $err = (string) stream_get_contents($pipes[$w][2]);
    fclose($pipes[$w][1]);
    fclose($pipes[$w][2]);
    $code = proc_close($proc);
    TestAssert::same(0, $code, "Worker {$w} exited cleanly" . ($code !== 0 ? ': ' . substr($err, 0, 200) : ''));
    TestAssert::true(preg_match('/ACCEPTED=(\d+)/', $out, $m) === 1, "Worker {$w} reported a count");
    $totalAccepted += (int) ($m[1] ?? 0);
}
TestAssert::same(T33_LIMIT, $totalAccepted, 'Two PHP processes together are held to the limit (no overshoot, no undershoot)');
TestAssert::same(T33_LIMIT, (int) $one('SELECT rate_window_hits FROM shortlink.api_credentials WHERE id = :i', [':i' => $kPar['credential_id']]), 'The shared counter equals the limit');

echo sprintf("    [PASS] 33_api_key_list_revoke_ratelimit_smoke.php (%d assertions)\n", TestAssert::$assertions);
