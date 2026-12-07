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
 * TST-DASH-001 (issue #87, items 1 and 2) - the dashboard and Settings > Kesehatan show computed values only:
 *   1. UI-002 charts never show sample numbers (Mobile 12 / Desktop 8 / Tablet 2, Android 10 / Windows 7 / iOS 3):
 *      no traffic renders a plain-text empty state; real access logs render real numbers.
 *   2. UI-002 "Integritas Log Audit" never prints VALID without verifying; "Tautan Publik Aktif" reports the real
 *      official-domain share (no fixed "100%"); UI-017 tab Kesehatan reads the live security posture.
 * All data is synthetic.
 */
echo "==> [23] Running Dashboard and Kesehatan real-data suite (TST-DASH-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$root = Migrator::UNIT_ROOT;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$staff = UuidV7::generate();   // unit_admin (root, descendants): creates links, lacks audit.verify_chain
$empty = UuidV7::generate();   // unit_admin with no links and no traffic
$auditor = UuidV7::generate(); // auditor: holds audit.verify_chain

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, (SELECT id FROM shortlink.roles WHERE key = :role), 'unit_descendants', :unit, :from, :granted, :approved, 'TST-DASH-001 fixture')"
);
foreach ([[$staff, 'Staf Dasbor', 'dash.staff@example.org', 'unit_admin'],
          [$empty, 'Staf Kosong', 'dash.empty@example.org', 'unit_admin'],
          [$auditor, 'Auditor Dasbor', 'dash.auditor@example.org', 'auditor']] as [$id, $name, $email, $role]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $id, ':role' => $role, ':unit' => $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$get = static fn (string $actor, string $path, array $q = []): array => Kernel::handle('GET', $path, $html($actor), $q);
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$linkId = static function (string $slug) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.links WHERE slug_normalized = :s');
    $st->execute([':s' => $slug]);
    return (string) $st->fetchColumn();
};
$create = static function (string $actor, string $slug, string $url) use ($post, $loc): void {
    $r = $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug, 'destination_url' => $url, 'slug_mode' => 'manual', 'manual_slug' => $slug,
        'publish_now' => '1', 'visibility' => 'public', 'expires_on' => '',
    ]);
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Create {$slug}: " . $loc($r));
};
$cardText = static function (string $page, string $label): string {
    $pos = strpos($page, '>' . $label . '<');
    if ($pos === false) {
        return '';
    }
    $end = strpos($page, '</div>', strpos($page, 'stat-hint', $pos));
    return substr($page, $pos, ($end === false ? 600 : $end - $pos));
};
$noSamples = static function (string $page, string $who): void {
    // The old fallback rendered rows such as "Mobile" with 12 and "Android" with 10 in the legend and bars.
    $body = (string) preg_replace('#<(style|script)\b.*?</\1>#s', '', $page); // CSS and JS mention "Mobile" and "Tablet"
    TestAssert::true(!str_contains($body, 'Mobile') && !str_contains($body, 'Android') && !str_contains($body, 'Windows')
        && !str_contains($body, 'iOS') && !str_contains($body, 'Tablet'), "{$who}: no invented device/OS names on the page");
};

// ---------------------------------------------------------------------------------------------------------
// 1. Empty state: no traffic, no links
// ---------------------------------------------------------------------------------------------------------
$dEmpty = (string) $get($empty, (Branding::basePath() . '/admin'))['body'];
$noSamples($dEmpty, 'Account without traffic');
TestAssert::contains('Belum ada kunjungan tercatat', $dEmpty, 'Empty trend explains itself in text');
TestAssert::contains('Belum ada data perangkat', $dEmpty, 'Empty device card explains itself in text');
TestAssert::contains('Belum ada data sistem operasi', $dEmpty, 'Empty OS card explains itself in text');
TestAssert::true(!str_contains($dEmpty, 'trendGradTeal'), 'Empty trend draws no flat chart');
TestAssert::contains('Belum ada tautan aktif untuk dinilai', $cardText($dEmpty, 'Tautan Publik Aktif'), 'No links: official-domain card is an honest empty state, not 100%');
TestAssert::true(!str_contains($cardText($dEmpty, 'Tautan Publik Aktif'), '100%'), 'No links: no percentage is printed');

$dOwner0 = (string) $get($owner, (Branding::basePath() . '/admin'))['body'];
$noSamples($dOwner0, 'Owner on a fresh database');

// ---------------------------------------------------------------------------------------------------------
// 2. Official-domain share: mixed case. staff creates 2 official + 1 allowlist_low rule + owner-approved external
// ---------------------------------------------------------------------------------------------------------
$create($staff, 'dash-off-1', 'https://ahliweb.com/a');
$create($staff, 'dash-off-2', 'https://drive.google.com/b');
$create($staff, 'dash-ext-1', 'https://portal.example.go.id/c'); // medium: pending until approved
$create($owner, 'dash-own-ext', 'https://portal.example.go.id/d');
$r = $post($owner, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $linkId('dash-ext-1')]);
TestAssert::true(!str_contains($loc($r), 'err'), 'Owner approves staff external link: ' . $loc($r));
$r = $post($owner, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $linkId('dash-own-ext')]);
TestAssert::true(!str_contains($loc($r), 'err'), 'Owner approves own external link: ' . $loc($r));

$dStaff = (string) $get($staff, (Branding::basePath() . '/admin'))['body'];
$c = $cardText($dStaff, 'Tautan Publik Aktif');
TestAssert::contains('Domain resmi: 2 dari 3 tautan (66,7%)', $c, 'Staff card: 2 of own 3 active links are official (66,7%)');
TestAssert::true(!str_contains($c, '100%'), 'Mixed case never prints 100%');
$dOwner = (string) $get($owner, (Branding::basePath() . '/admin'))['body'];
TestAssert::contains('Domain resmi: 2 dari 4 tautan (50%)', $cardText($dOwner, 'Tautan Publik Aktif'), 'Owner card: full scope, 2 of 4 active links are official (50%)');

// An allowlist_low rule makes the external host official
$mig->prepare("INSERT INTO shortlink.destination_domain_rules (id, host_pattern, rule_type, reason) VALUES (:id, 'portal.example.go.id', 'allowlist_low', 'TST-DASH-001')")
    ->execute([':id' => UuidV7::generate()]);
TestAssert::contains('Domain resmi: 4 dari 4 tautan (100%)', $cardText((string) $get($owner, (Branding::basePath() . '/admin'))['body'], 'Tautan Publik Aktif'), 'After the allowlist_low rule every active link is official: 100% is now a computed result');

// ---------------------------------------------------------------------------------------------------------
// 3. Audit integrity card
// ---------------------------------------------------------------------------------------------------------
foreach ([[$staff, $dStaff, 'staff without audit.verify_chain'], [$empty, $dEmpty, 'account without audit.verify_chain']] as [$a, $page, $who]) {
    $ac = $cardText($page, 'Integritas Log Audit');
    TestAssert::true(!preg_match('/>\s*VALID\s*</', $ac) && !str_contains($ac, 'Aman'), "{$who}: never shown VALID / Aman");
    TestAssert::contains('BELUM DIVERIFIKASI', $ac, "{$who}: honest not-verified state");
    TestAssert::contains('audit.verify_chain', $ac, "{$who}: says why");
}
$dAuditor = (string) $get($auditor, (Branding::basePath() . '/admin'))['body'];
$ac = $cardText($dAuditor, 'Integritas Log Audit');
TestAssert::contains('TERVERIFIKASI', $ac, 'Auditor: chain re-verified and intact');
TestAssert::contains('entri terbaru dihitung ulang', $ac, 'Auditor: card says what was verified');
TestAssert::true(!preg_match('/>\s*VALID\s*</', $ac), 'Auditor: no bare VALID badge');
TestAssert::contains('TERVERIFIKASI', $cardText((string) $get($owner, (Branding::basePath() . '/admin'))['body'], 'Integritas Log Audit'), 'Owner: chain re-verified');

// Tamper with a recent audit entry out of band: the card reports it with the entry id.
$maxId = (int) $mig->query('SELECT max(id) FROM shortlink.link_audit_events')->fetchColumn();
TestAssert::true($maxId > 2, 'Audit events exist');
$mig->exec("UPDATE shortlink.link_audit_events SET reason = 'TAMPERED_OUT_OF_BAND' WHERE id = {$maxId}");
$acT = $cardText((string) $get($auditor, (Branding::basePath() . '/admin'))['body'], 'Integritas Log Audit');
TestAssert::contains('RANTAI RUSAK', $acT, 'Tampered chain is reported on the dashboard');
TestAssert::contains('#' . $maxId, $acT, 'Tampered entry id is named');
TestAssert::true(!str_contains($acT, 'TERVERIFIKASI'), 'Tampered chain is not reported as verified');

// ---------------------------------------------------------------------------------------------------------
// 4. Real traffic: real numbers, no samples
// ---------------------------------------------------------------------------------------------------------
$insLog = $mig->prepare(
    "INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, os, browser, device_type, is_bot)
     VALUES (:id, :lid, now(), :os, 'Peramban Uji', :dev, false)"
);
foreach ([['Linux', 'Desktop', 5], ['Android', 'Mobile', 2]] as [$os, $dev, $n]) {
    for ($i = 0; $i < $n; $i++) {
        $insLog->execute([':id' => UuidV7::generate(), ':lid' => $linkId('dash-off-1'), ':os' => $os, ':dev' => $dev]);
    }
}
$dTraffic = (string) $get($staff, (Branding::basePath() . '/admin'))['body'];
TestAssert::true(!str_contains($dTraffic, 'Belum ada data perangkat'), 'With traffic the device card is not empty');
TestAssert::true(!str_contains($dTraffic, 'Belum ada kunjungan tercatat'), 'With traffic the trend card is not empty');
TestAssert::contains('Berdasarkan 7 interaksi pengakses', $dTraffic, 'Device total is the real 7');
TestAssert::contains('Desktop: 5 (71.4%)', $dTraffic, 'Desktop segment is the real 5 of 7');
$trafficBody = (string) preg_replace('#<(style|script)\b.*?</\1>#s', '', $dTraffic);
TestAssert::true(!str_contains($trafficBody, 'Tablet') && !str_contains($trafficBody, 'Windows') && !str_contains($trafficBody, 'iOS'), 'Device/OS names come only from the data');
TestAssert::contains('Klik Sah: 7', $dTraffic, 'Trend uses the real access-log count for today');
TestAssert::contains('role="img" aria-label="Grafik tren kunjungan 14 hari', $dTraffic, 'Trend chart has a text alternative');
// Another account's traffic is still invisible (RLS scope of v1.5.4 kept)
$dEmpty2 = (string) $get($empty, (Branding::basePath() . '/admin'))['body'];
TestAssert::contains('Belum ada data perangkat', $dEmpty2, 'Account without links still sees no one else\'s traffic');
$noSamples($dEmpty2, 'Account without traffic (after others have traffic)');

// ---------------------------------------------------------------------------------------------------------
// 5. Settings > Kesehatan reads the live posture
// ---------------------------------------------------------------------------------------------------------
$posture = PostgreSql::introspectSecurityPosture($app);
$checks = PostgreSql::postureChecks($posture);
TestAssert::same((bool) $posture['healthy'], $checks['all_ok'], 'postureChecks() agrees with introspectSecurityPosture()[healthy]');

$health = (string) $get($owner, (Branding::basePath() . '/admin/settings'), ['tab' => 'health'])['body'];
$expectRls = sprintf('%d / %d', $posture['tables_with_rls_and_force'], $posture['tables_total']);
TestAssert::contains('data-health="rls">' . $expectRls . '<', $health, "RLS card equals the live posture ({$expectRls})");
$ver = (string) preg_replace('/\s.*$/', '', (string) $posture['server_version']);
TestAssert::contains('data-health="version">v' . $ver . '<', $health, "Version card equals SHOW server_version (v{$ver})");
TestAssert::true(!str_contains($health, 'v18.4') || $ver === '18.4', 'No hard-coded v18.4');
TestAssert::true(!str_contains($health, '28 / 28') || $expectRls === '28 / 28', 'No hard-coded 28 / 28');
TestAssert::contains($posture['healthy'] ? 'SEHAT' : 'PERLU PERHATIAN', $health, 'Overall status follows the posture');
TestAssert::true(!str_contains($health, 'Parameter Aman'), 'No fixed "100% Parameter Aman" claim on the Kesehatan tab');
TestAssert::contains((string) $posture['current_user'], $health, 'Runtime role name comes from the live posture');
TestAssert::contains('Role runtime aplikasi bukan superuser dan tanpa BYPASSRLS', $health, 'Per-check table is listed');
TestAssert::same(count($checks['checks']), substr_count($health, '✓ Lulus') + substr_count($health, '✗ Gagal'), 'Every check has a result row');

// A failing posture is reported, not hidden: disable FORCE RLS on one table as owner, then restore it.
$mig->exec('ALTER TABLE shortlink.reserved_slugs NO FORCE ROW LEVEL SECURITY');
try {
    $bad = (string) $get($owner, (Branding::basePath() . '/admin/settings'), ['tab' => 'health'])['body'];
    TestAssert::contains('PERLU PERHATIAN', $bad, 'Posture with a table lacking FORCE RLS is not SEHAT');
    TestAssert::true(!str_contains($bad, '✓ SEHAT'), 'Unhealthy posture never shows the SEHAT badge');
    TestAssert::contains('reserved_slugs', $bad, 'The failing table is named');
    TestAssert::contains('Gagal', $bad, 'The failing check is marked');
    TestAssert::contains(sprintf('%d / %d', $posture['tables_total'] - 1, $posture['tables_total']), $bad, 'RLS card counts the unprotected table');
} finally {
    $mig->exec('ALTER TABLE shortlink.reserved_slugs FORCE ROW LEVEL SECURITY');
}

echo sprintf("    [PASS] 23_dashboard_health_real_data_smoke.php (%d assertions)\n", TestAssert::$assertions);
