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
 * TST-AUD-001 — API-032 `POST <base>/api/v1/audit/verify-chain` requires authentication and `audit.verify_chain`
 * (issue #93, PERM-024: SA and AU global). Before the fix the handler ran a full-chain verification for anyone,
 * including anonymous callers. The Log Audit screen (UI-011) also showed "VALID", a green box and a "Terverifikasi"
 * badge on every row whatever the verdict, and "VALID" when the verification failed to run.
 */
echo "==> [26] Running Audit Verify-Chain Authorization suite (API-032, TST-AUD-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$auditor = UuidV7::generate();    // auditor => audit.verify_chain
$dAdmin = UuidV7::generate();     // org_admin => audit.view but not audit.verify_chain
$unitAdmin = UuidV7::generate();  // unit_admin => audit.view but not audit.verify_chain
$editor = UuidV7::generate();     // editor => neither

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$auditor, 'Auditor Rantai', 'aud.auditor@example.org'],
    [$dAdmin, 'Admin Utama Rantai', 'aud.dadmin@example.org'],
    [$unitAdmin, 'Admin Unit Rantai', 'aud.uadmin@example.org'],
    [$editor, 'Editor Rantai', 'aud.editor@example.org'],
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
        (id, user_id, role_id, scope_type, unit_id, valid_from, valid_until, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, NULL, :granted, :approved, 'TST-AUD-001 fixture')"
);
$doAssign = static function (string $user, string $roleKey, bool $global) use ($assign, $roleId, $root, $grantor, $approverOfGrant): void {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $user,
        ':role' => $roleId($roleKey),
        ':scope' => $global ? 'global' : 'unit_descendants',
        ':unit' => $global ? null : $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
};
$doAssign($auditor, 'auditor', true);
$doAssign($dAdmin, 'org_admin', false);
$doAssign($unitAdmin, 'unit_admin', false);
$doAssign($editor, 'editor', false);

$verify = static function (?string $actor): array {
    $headers = ['Accept' => 'application/json'];
    if ($actor !== null) {
        $headers['X-Actor-Id'] = $actor;
    }
    $r = Kernel::handle('POST', (Branding::basePath() . '/api/v1/audit/verify-chain'), $headers);
    $decoded = json_decode((string) $r['body'], true);

    return ['status' => (int) $r['status'], 'body' => is_array($decoded) ? $decoded : []];
};

// 1. Anonymous: 401, no verification report in the body
$anon = $verify(null);
TestAssert::same(401, $anon['status'], 'Anonymous POST /audit/verify-chain is refused with 401');
TestAssert::true(!array_key_exists('valid', $anon['body']) && !array_key_exists('checked_rows', $anon['body']), 'Anonymous caller gets no integrity state or row count');

// 2. Authenticated without audit.verify_chain: 403, no report
foreach ([[$dAdmin, 'org_admin'], [$unitAdmin, 'unit_admin'], [$editor, 'editor']] as [$actor, $label]) {
    $r = $verify($actor);
    TestAssert::same(403, $r['status'], "{$label} without audit.verify_chain is refused with 403");
    TestAssert::true(!array_key_exists('valid', $r['body']) && !array_key_exists('checked_rows', $r['body']), "{$label} gets no integrity state or row count");
}

// 3. Holders of audit.verify_chain: 200 with the verification report
foreach ([[$auditor, 'auditor (global)'], [Migrator::USER_PLATFORM_OWNER, 'platform owner']] as [$actor, $label]) {
    $r = $verify($actor);
    TestAssert::same(200, $r['status'], "{$label} may verify the audit chain");
    TestAssert::true(array_key_exists('valid', $r['body']) && array_key_exists('checked_rows', $r['body']), "{$label} receives the verification report");
    TestAssert::true($r['body']['valid'] === true, "{$label}: freshly seeded chain verifies");
}

// 4. Log Audit screen (UI-011): the integrity box and the row badges follow the verdict computed on the request
$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
foreach (['audit-rantai-satu', 'audit-rantai-dua'] as $slug) {
    $r = Kernel::handle('POST', (Branding::basePath() . '/admin/links/create'), $html(Migrator::USER_PLATFORM_OWNER), [], [
        'title' => 'Judul ' . $slug,
        'destination_url' => 'https://ahliweb.com/' . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'visibility' => 'public',
    ]);
    TestAssert::same(302, $r['status'], "Fixture link {$slug} created");
}
$auditPage = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/audit'), $html($actor))['body'];

$intact = $auditPage(Migrator::USER_PLATFORM_OWNER);
TestAssert::contains('data-chain-status="VALID"', $intact, 'UI-011: intact chain is shown as VALID');
TestAssert::true(!str_contains($intact, 'Tidak terverifikasi'), 'UI-011: intact chain has no unverified row badge');

$ids = array_map('intval', $mig->query('SELECT id FROM shortlink.link_audit_events ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
TestAssert::true(count($ids) >= 2, 'Fixture produced at least two audit events');
$mig->exec("UPDATE shortlink.link_audit_events SET reason = 'TAMPERED_OUT_OF_BAND' WHERE id = " . $ids[1]);

$tampered = $auditPage(Migrator::USER_PLATFORM_OWNER);
TestAssert::contains('data-chain-status="TAMPER_DETECTED"', $tampered, 'UI-011: tampered chain is reported');
TestAssert::contains('RANTAI RUSAK', $tampered, 'UI-011: tampered chain headline');
TestAssert::contains('#' . $ids[1] . ' tidak cocok', $tampered, 'UI-011: tampered chain names the first broken event');
TestAssert::true(!str_contains($tampered, '✓ VALID') && !str_contains($tampered, 'berhasil diverifikasi konsisten'), 'UI-011: no VALID claim on a tampered chain');
TestAssert::contains('Tidak terverifikasi', $tampered, 'UI-011: rows from the broken event onward lose the verified badge');

$tamperedApi = $verify($auditor);
TestAssert::same(200, $tamperedApi['status'], 'Auditor can still run the API verification on a tampered chain');
TestAssert::true(($tamperedApi['body']['valid'] ?? null) === false, 'API verification reports the tampered chain');

echo sprintf("    [PASS] 26_audit_verify_chain_authz_smoke.php (%d assertions)\n", TestAssert::$assertions);
