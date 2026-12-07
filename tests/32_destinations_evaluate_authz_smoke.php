<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-DEST-AUTHZ-001 (issue #106, PERM-012 destinations.propose): POST <base>/api/v1/destinations/evaluate used to evaluate a
 * URL against the domain rules in RlsContext::systemGlobal() for anyone, anonymous included, and the verdict carried the
 * `reason` text of domain rules. It now needs an admin session and destinations.propose (same as API-004). The URL is only
 * classified, never fetched.
 */
echo "==> [32] Running destinations/evaluate authorization suite (TST-DEST-AUTHZ-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$editor = UuidV7::generate();    // editor => destinations.propose
$dAdmin = UuidV7::generate();    // org_admin => destinations.propose
$auditor = UuidV7::generate();   // auditor (global) => no destinations.propose
$noRole = UuidV7::generate();    // active account without any role

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$editor, 'Editor Tujuan', 'dest32.editor@example.org'],
    [$dAdmin, 'Admin Tujuan', 'dest32.dadmin@example.org'],
    [$auditor, 'Auditor Tujuan', 'dest32.auditor@example.org'],
    [$noRole, 'Tanpa Peran', 'dest32.norole@example.org'],
] as [$id, $name, $email]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
}
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-DEST-AUTHZ-001 fixture')"
);
foreach ([[$editor, 'editor', false], [$dAdmin, 'org_admin', false], [$auditor, 'auditor', true]] as [$u, $role, $global]) {
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $u, ':role' => $roleId($role),
        ':scope' => $global ? 'global' : 'unit_descendants', ':unit' => $global ? null : $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $grantor, ':approved' => $approverOfGrant,
    ]);
}
$insRule = $mig->prepare('INSERT INTO shortlink.destination_domain_rules (id, host_pattern, rule_type, reason, created_by) VALUES (:id, :h, :t, :r, :by)');
$insRule->execute([':id' => UuidV7::generate(), ':h' => 'blocked32.example.org', ':t' => 'denylist_forbidden', ':r' => 'Alasan internal uji 32', ':by' => $grantor]);
$insRule->execute([':id' => UuidV7::generate(), ':h' => 'ramah32.example.org', ':t' => 'allowlist_low', ':r' => 'Uji: domain ramah 32', ':by' => $grantor]);

$evaluate = static function (?string $actor, string $url): array {
    $headers = ['Accept' => 'application/json'];
    if ($actor !== null) {
        $headers['X-Actor-Id'] = $actor;
    }
    $r = Kernel::handle('POST', (Branding::basePath() . '/api/v1/destinations/evaluate'), $headers, [], ['url' => $url]);
    $decoded = json_decode((string) $r['body'], true);

    return ['status' => (int) $r['status'], 'raw' => (string) $r['body'], 'body' => is_array($decoded) ? $decoded : []];
};
$noVerdict = static fn (array $r): bool => !array_key_exists('reasons', $r['body']) && !array_key_exists('allowed', $r['body']) && !str_contains($r['raw'], 'Alasan internal');

// 1. Anonymous: 401, no verdict, no rule reasons
foreach (['https://blocked32.example.org/x', 'https://ramah32.example.org/x'] as $url) {
    $r = $evaluate(null, $url);
    TestAssert::same(401, $r['status'], 'Anonymous evaluate is refused with 401: ' . $url);
    TestAssert::true($noVerdict($r), 'Anonymous caller gets no verdict and no rule reason');
}
$r = $evaluate('', 'https://blocked32.example.org/x');
TestAssert::same(401, $r['status'], 'Empty actor id is treated as anonymous');

// 2. Authenticated without destinations.propose: 403, no verdict
foreach ([[$auditor, 'auditor'], [$noRole, 'account without role']] as [$actor, $label]) {
    $r = $evaluate($actor, 'https://blocked32.example.org/x');
    TestAssert::same(403, $r['status'], "{$label} without destinations.propose is refused with 403");
    TestAssert::true($noVerdict($r), "{$label} gets no verdict and no rule reason");
}

// 3. Holders of destinations.propose keep the verdict: 200 allowlist, 422 denylist
foreach ([[$editor, 'editor'], [$dAdmin, 'org_admin'], [Migrator::USER_PLATFORM_OWNER, 'platform owner']] as [$actor, $label]) {
    $ok = $evaluate($actor, 'https://ramah32.example.org/halaman');
    TestAssert::same(200, $ok['status'], "{$label}: allowlisted domain gives 200");
    TestAssert::true(($ok['body']['allowed'] ?? null) === true, "{$label}: verdict allowed");
    $bad = $evaluate($actor, 'https://blocked32.example.org/halaman');
    TestAssert::same(422, $bad['status'], "{$label}: denylisted domain gives 422");
    TestAssert::same('DOMAIN_DENYLISTED', $bad['body']['error_code'] ?? null, "{$label}: denylist error code");
    TestAssert::true(in_array('Alasan internal uji 32', $bad['body']['reasons'] ?? [], true), "{$label}: the authorized caller sees the rule reason");
}

// 4. Classification only: a loopback / metadata URL is judged from its text and never fetched (the call returns at once)
$t0 = microtime(true);
$r = $evaluate($editor, 'http://169.254.169.254/latest/meta-data/');
TestAssert::same(422, $r['status'], 'A link-local URL is rejected by classification');
TestAssert::true((microtime(true) - $t0) < 5.0, 'No network fetch happens for the evaluated URL');

echo sprintf("    [PASS] 32_destinations_evaluate_authz_smoke.php (%d assertions)\n", TestAssert::$assertions);
