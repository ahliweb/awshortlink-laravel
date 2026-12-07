<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Ops\OpsAndSecurityService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-APIKEY-UI-001 (issue #94, PERM-053 api_keys.manage_own, PERM-054 api_keys.manage_scoped, UI-017 Pengaturan > Kunci API):
 * POST <base>/admin/settings/api-keys/create used to call createApiCredential() with a `validDays` argument that does not
 * exist, so every call failed and the screen showed an error: a platform API key could not be created from the UI.
 * This suite drives the real handler through the Kernel. Passwords/keys are never literals; the secret returned by the
 * handler is only compared in memory, never printed.
 */
echo "==> [29] Running API key create UI suite (TST-APIKEY-UI-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$unitA = Migrator::UNIT_BRANCH_NORTH;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$admin = UuidV7::generate();
$unitAdmin = UuidV7::generate();
$editor = UuidV7::generate();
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
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-APIKEY-UI-001 fixture')"
);
$insMem = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
     VALUES (:id, :user, :unit, 'active', :by, 'TST-APIKEY-UI-001 fixture')"
);
foreach ([
    [$admin, 'Admin Utama', 'org_admin', 'global', null],
    [$unitAdmin, 'Admin Unit A', 'unit_admin', 'unit_descendants', $unitA],
    [$editor, 'Editor A', 'editor', 'unit', $unitA],
] as [$id, $name, $role, $scope, $unit]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => 'apikey29.' . substr(str_replace('-', '', $id), -12) . '@example.org']);
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $id, ':role' => $roleId($role), ':scope' => $scope, ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
    if ($unit !== null) {
        $insMem->execute([':id' => UuidV7::generate(), ':user' => $id, ':unit' => $unit, ':by' => $owner]);
    }
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$post = static fn (string $actor, array $body): array => Kernel::handle('POST', (Branding::basePath() . '/admin/settings/api-keys/create'), $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$one = static function (string $sql, array $p = []) use ($mig): mixed {
    $st = $mig->prepare($sql);
    $st->execute($p);
    return $st->fetchColumn();
};
$countKeys = static fn (): int => (int) $one('SELECT count(*) FROM shortlink.api_credentials');

// 1. A holder of the permission creates a key
TestAssert::same(0, $countKeys(), 'No API key before the test');
$r = $post($admin, ['name' => 'Integrasi Uji 29', 'valid_days' => '30']);
TestAssert::same(200, $r['status'], 'Create answers 200 with the secret in the body (no redirect): ' . $loc($r));
TestAssert::same('', $loc($r), 'No Location header: the secret never travels in a redirect URL');
TestAssert::contains('no-store', (string) ($r['headers']['Cache-Control'] ?? ''), 'Response is not cacheable');
$body = (string) $r['body'];
TestAssert::same(1, $countKeys(), 'One credential row exists');
TestAssert::true(preg_match('/id="api-key-secret"[^>]*>(awsl_[0-9a-f]{8}_[0-9a-f]{40})</', $body, $m) === 1, 'The body shows the one-time secret');
$secret = $m[1] ?? '';
$row = (array) $mig->query('SELECT * FROM shortlink.api_credentials')->fetch(PDO::FETCH_ASSOC);
TestAssert::same(hash('sha256', $secret), (string) $row['secret_hash'], 'Only the SHA-256 hash is stored');
$stored = json_encode($row, JSON_THROW_ON_ERROR);
TestAssert::true(!str_contains($stored, $secret), 'The plaintext secret is nowhere in the stored row');
TestAssert::same($admin, (string) $row['owner_id'], 'Owner is the creating actor');
TestAssert::same($root, (string) $row['unit_id'], 'Platform-level key is bound to the root unit');
$days = (int) round((strtotime((string) $row['expires_at']) - time()) / 86400);
TestAssert::same(30, $days, 'valid_days 30 translates to an expiry about 30 days ahead');
TestAssert::same(1, (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.created' AND subject_id = :s AND actor_id = :a", [':s' => $row['id'], ':a' => $admin]), 'api_keys.created audit event is recorded for the actor');
$auditDump = (string) $one("SELECT coalesce(string_agg(reason, ' '), '') FROM shortlink.link_audit_events WHERE action = 'api_keys.created'");
TestAssert::true(!str_contains($auditDump, $secret), 'The secret is not in the audit trail');

$list = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/settings'), $html($admin), ['tab' => 'api'])['body'];
TestAssert::contains('Integrasi Uji 29', $list, 'The key list shows the new key');
TestAssert::true(!str_contains($list, $secret), 'A later view of the settings page does not show the secret again');
TestAssert::contains('name="valid_days"', $list, 'The form has the validity (days) field');

// default validity when the field is absent
$r = $post($admin, ['name' => 'Integrasi Default 29']);
TestAssert::same(200, $r['status'], 'Absent valid_days uses the default');
$expDefault = (string) $one("SELECT expires_at FROM shortlink.api_credentials WHERE name = 'Integrasi Default 29'");
TestAssert::same(90, (int) round((strtotime($expDefault) - time()) / 86400), 'Default validity is 90 days');

// 2. The created key works on the API key authentication path
$auth = OpsAndSecurityService::authenticateApiToken($secret, 'links.list_internal', 1800000000);
TestAssert::true($auth['authenticated'], 'The created key authenticates with its scope');
TestAssert::same($admin, (string) $auth['owner_id'], 'Authentication resolves the owner');
$authBad = OpsAndSecurityService::authenticateApiToken($secret, 'users.disable', 1800000001);
TestAssert::same(403, $authBad['http_status'], 'A permission outside the key scope gets 403');

// 3. Validity outside the range is refused, nothing written
$before = $countKeys();
foreach (['0', '-5', '366', '99999', 'abc', '1.5', '30 hari', '1e2'] as $bad) {
    $r = $post($admin, ['name' => 'Rentang ' . $bad, 'valid_days' => $bad]);
    TestAssert::true(str_contains($loc($r), 'msg=err_key_days'), "valid_days '{$bad}' is refused: " . $loc($r));
}
TestAssert::same($before, $countKeys(), 'No row for any refused validity');
foreach (['365', '1'] as $edge) {
    $r = $post($admin, ['name' => 'Tepi ' . $edge, 'valid_days' => $edge]);
    TestAssert::same(200, $r['status'], "Boundary valid_days {$edge} is accepted");
}
$before = $countKeys();
foreach (['', ' ', 'x', str_repeat('n', 101)] as $badName) {
    $r = $post($admin, ['name' => $badName, 'valid_days' => '30']);
    TestAssert::true(str_contains($loc($r), 'msg=err_key_name'), 'Invalid name is refused');
}
TestAssert::same($before, $countKeys(), 'No row for any refused name');
$errPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/settings'), $html($admin), ['tab' => 'api', 'msg' => 'err_key_days'])['body'];
TestAssert::contains('1 sampai 365', $errPage, 'The refusal is explained on the screen');

// 4. Actors without the permission are refused, nothing written
$before = $countKeys();
$auditBefore = (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.created'");
foreach ([['editor', $editor], ['unit_admin', $unitAdmin]] as [$label, $actor]) {
    $r = $post($actor, ['name' => 'Tanpa Izin ' . $label, 'valid_days' => '30']);
    TestAssert::true(str_contains($loc($r), 'err_key_forbidden'), "{$label} is refused: " . $loc($r));
    TestAssert::true(!str_contains((string) $r['body'], 'awsl_'), "{$label}: no secret in the refusal");
}
TestAssert::same($before, $countKeys(), 'No row for refused actors');
TestAssert::same($auditBefore, (int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'api_keys.created'"), 'No api_keys.created audit for refused actors');
$r = Kernel::handle('POST', (Branding::basePath() . '/admin/settings/api-keys/create'), ['Accept' => 'text/html'], [], ['name' => 'Anonim', 'valid_days' => '30']);
TestAssert::same($before, $countKeys(), 'Anonymous request writes nothing');
TestAssert::true($r['status'] === 302 || $r['status'] === 401 || $r['status'] === 403, 'Anonymous request is refused (status ' . $r['status'] . ')');

echo sprintf("    [PASS] 29_api_key_create_ui_smoke.php (%d assertions)\n", TestAssert::$assertions);
