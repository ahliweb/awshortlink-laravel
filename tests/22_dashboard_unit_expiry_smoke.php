<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Links\LinkCreationUnit;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-FIX-154-001 (v1.5.4) - four confirmed admin bugs found while capturing the user guide:
 *   A. The dashboard (UI-002) read FORCE-RLS tables without an actor-bound context: approval queue, 14-day trend and
 *      top links showed 0 / nothing, and non-admin staff saw global counts. It now runs in the same scoping as the
 *      list and approvals screens (full-link-scope accounts see all, everyone else only their own links).
 *   B. Settings > Kesehatan printed the literal "100%% Parameter Aman".
 *   C. Creating a link as an account whose role assignment sits in a unit other than the root unit failed with
 *      ABAC_DENY_OUTSIDE_UNIT_SCOPE: the handler always used the root unit. The link now belongs to the creator's unit.
 *   D. An active link whose expires_at has passed (DEC-024) was still shown as "Aktif" in the admin screens.
 */
echo "==> [22] Running Dashboard scope, unit creation, health text and expired status suite (TST-FIX-154-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$root = Migrator::UNIT_ROOT;
$owner = Migrator::USER_PLATFORM_OWNER;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;
$unitMad = Migrator::UNIT_BRANCH_NORTH;
$unitKum = Migrator::UNIT_BRANCH_EAST;

$rootA = UuidV7::generate();      // unit_admin, unit_descendants on root: dashboard fixtures
$rootB = UuidV7::generate();
$madStaff = UuidV7::generate();   // unit_admin, scope unit = Cabang Utara
$kumStaff = UuidV7::generate();   // unit_admin, scope unit = Cabang Timur
$multiStaff = UuidV7::generate(); // unit_admin in Cabang Utara AND Cabang Timur
$admin = UuidV7::generate();      // org_admin (root, unit_descendants)

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$rootA, 'Staf Root A', 'fix.roota@example.org'],
    [$rootB, 'Staf Root B', 'fix.rootb@example.org'],
    [$madStaff, 'Staf Cabang Utara', 'fix.mad@example.org'],
    [$kumStaff, 'Staf Cabang Timur', 'fix.kum@example.org'],
    [$multiStaff, 'Staf Dua Unit', 'fix.multi@example.org'],
    [$admin, 'Admin Utama Fix', 'fix.admin@example.org'],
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
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-FIX-154-001 fixture')"
);
foreach ([
    [$rootA, 'unit_admin', 'unit_descendants', $root],
    [$rootB, 'unit_admin', 'unit_descendants', $root],
    [$admin, 'org_admin', 'unit_descendants', $root],
    [$madStaff, 'unit_admin', 'unit', $unitMad],
    [$kumStaff, 'unit_admin', 'unit', $unitKum],
    [$multiStaff, 'unit_admin', 'unit', $unitMad],
    [$multiStaff, 'unit_admin', 'unit', $unitKum],
] as [$u, $role, $scope, $unit]) {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $u,
        ':role' => $roleId($role),
        ':scope' => $scope,
        ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$get = static fn (string $actor, string $path, array $q = []): array => Kernel::handle('GET', $path, $html($actor), $q);
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$linkRow = static function (string $slug) use ($mig): array {
    $st = $mig->prepare('SELECT id, unit_id, creator_id, status, title FROM shortlink.links WHERE slug_normalized = :s');
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$rowFor = static function (string $page, string $slug): string {
    $pos = strpos($page, (Branding::basePath() . '/') . $slug . '<');
    if ($pos === false) {
        return '';
    }
    $end = strpos($page, '</tr>', $pos);
    return substr($page, $pos, ($end === false ? 1500 : $end - $pos));
};

const FIX_LOW = 'https://ahliweb.com/';
const FIX_MEDIUM = 'https://portal.example.go.id/';

$create = static function (string $actor, string $slug, string $hostPrefix, array $extra = []) use ($post): array {
    return $post($actor, (Branding::basePath() . '/admin/links/create'), $extra + [
        'title' => 'Judul ' . $slug,
        'destination_url' => $hostPrefix . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => '1',
        'visibility' => 'public',
        'expires_on' => '',
    ]);
};
$createOk = static function (string $actor, string $slug, string $hostPrefix, array $extra = []) use ($create, $loc): void {
    $r = $create($actor, $slug, $hostPrefix, $extra);
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Create {$slug} succeeded: " . $loc($r));
};

// ---------------------------------------------------------------------------------------------------------
// B. Settings > Kesehatan: no literal "%%"
// ---------------------------------------------------------------------------------------------------------
$health = (string) $get($owner, (Branding::basePath() . '/admin/settings'), ['tab' => 'health'])['body'];
// TST-DASH-001 (issue #87): the tab no longer prints a fixed "100% Parameter Aman"; values come from the live posture.
TestAssert::contains('Status Postur Sistem', $health, 'Kesehatan tab renders');
TestAssert::true(!str_contains($health, '%%'), 'Kesehatan tab never prints a doubled percent sign');

// ---------------------------------------------------------------------------------------------------------
// A. Dashboard numbers run in the actor's RLS scope
// ---------------------------------------------------------------------------------------------------------
$createOk($owner, 'fix-own-ok', FIX_LOW);
$createOk($owner, 'fix-own-pend', FIX_MEDIUM);
$createOk($rootA, 'fix-a-ok', FIX_LOW);
$createOk($rootA, 'fix-a-pend1', FIX_MEDIUM);
$createOk($rootA, 'fix-a-pend2', FIX_MEDIUM);
$createOk($rootB, 'fix-b-ok', FIX_LOW);
$createOk($rootB, 'fix-b-pend', FIX_MEDIUM);

$insStat = $mig->prepare(
    "INSERT INTO shortlink.link_daily_stats (link_id, unit_id, date_utc, channel_code, valid_clicks, suspected_bot, rejected)
     VALUES (:lid, :unit, CURRENT_DATE, '', :v, 0, 0)"
);
$insStat->execute([':lid' => $linkRow('fix-own-ok')['id'], ':unit' => $root, ':v' => 11]);
$insStat->execute([':lid' => $linkRow('fix-a-ok')['id'], ':unit' => $root, ':v' => 7]);
$insStat->execute([':lid' => $linkRow('fix-b-ok')['id'], ':unit' => $root, ':v' => 5]);

$card = static function (string $page, string $label): ?int {
    return preg_match('/' . preg_quote($label, '/') . '<\/div>\s*<div class="stat-num"[^>]*>(\d+)<\/div>/', $page, $m) === 1 ? (int) $m[1] : null;
};
$todayClicks = static function (string $page): int {
    preg_match_all('/Klik Sah: (\d+)/', $page, $m);
    return $m[1] === [] ? -1 : (int) end($m[1]);
};
$topSection = static function (string $page): string {
    $pos = strpos($page, '5 Tautan Resmi Terpopuler');
    return $pos === false ? '' : substr($page, $pos, 6000);
};

$dOwner = (string) $get($owner, (Branding::basePath() . '/admin'))['body'];
TestAssert::same(4, $card($dOwner, 'Antrean Persetujuan (SoD)'), 'Owner dashboard: approval queue shows all 4 pending proposals');
TestAssert::same(3, $card($dOwner, 'Tautan Publik Aktif'), 'Owner dashboard: 3 active public links');
TestAssert::same(23, $todayClicks($dOwner), 'Owner dashboard: today trend point is the sum of all links (11+7+5)');
$top = $topSection($dOwner);
TestAssert::true(str_contains($top, 'fix-own-ok') && str_contains($top, 'fix-a-ok') && str_contains($top, 'fix-b-ok'), 'Owner dashboard: top links lists every link');
// The queue card agrees with the approvals screen it links to
$queueOwner = (string) $get($owner, (Branding::basePath() . '/admin/approvals'), ['tab' => 'pending'])['body'];
foreach (['fix-own-pend', 'fix-a-pend1', 'fix-a-pend2', 'fix-b-pend'] as $slug) {
    TestAssert::true(str_contains($queueOwner, $slug), "Approvals screen lists {$slug} (same 4 items the dashboard counts)");
}

$dAdmin = (string) $get($admin, (Branding::basePath() . '/admin'))['body'];
TestAssert::same(4, $card($dAdmin, 'Antrean Persetujuan (SoD)'), 'org_admin dashboard: approval queue shows all 4');
TestAssert::same(23, $todayClicks($dAdmin), 'org_admin dashboard: trend covers every link');

$dA = (string) $get($rootA, (Branding::basePath() . '/admin'))['body'];
TestAssert::same(2, $card($dA, 'Antrean Persetujuan (SoD)'), 'Staff A dashboard: approval queue counts only own 2 pending items');
TestAssert::same(1, $card($dA, 'Tautan Publik Aktif'), 'Staff A dashboard: 1 own active link');
TestAssert::same(7, $todayClicks($dA), 'Staff A dashboard: trend counts only own clicks');
$topA = $topSection($dA);
TestAssert::true(str_contains($topA, 'fix-a-ok') && !str_contains($topA, 'fix-own-ok') && !str_contains($topA, 'fix-b-ok'), 'Staff A dashboard: top links only own');
TestAssert::true(!str_contains($dA, (Branding::basePath() . '/fix-b-ok')) && !str_contains($dA, (Branding::basePath() . '/fix-own-ok')), 'Staff A dashboard: no foreign slug anywhere on the page');

$dB = (string) $get($rootB, (Branding::basePath() . '/admin'))['body'];
TestAssert::same(1, $card($dB, 'Antrean Persetujuan (SoD)'), 'Staff B dashboard: approval queue counts only own pending item');
TestAssert::same(5, $todayClicks($dB), 'Staff B dashboard: trend counts only own clicks');

// ---------------------------------------------------------------------------------------------------------
// C. A unit account creates in its own unit
// ---------------------------------------------------------------------------------------------------------
$el = LinkCreationUnit::eligibleUnits($madStaff);
TestAssert::same([$unitMad], $el['units'], 'Cabang Utara staff: the only creating unit is Cabang Utara');
TestAssert::same(false, $el['global'], 'Cabang Utara staff: not global');
TestAssert::same($unitMad, LinkCreationUnit::choose($el, ''), 'choose(): single unit is implied');
TestAssert::same(null, LinkCreationUnit::choose($el, $unitKum), 'choose(): a foreign unit is refused');
$elMulti = LinkCreationUnit::eligibleUnits($multiStaff);
TestAssert::same([$unitMad, $unitKum], $elMulti['units'], 'Two-unit staff: both units, sorted');
TestAssert::same($unitMad, LinkCreationUnit::choose($elMulti, ''), 'choose(): no selection picks the smallest unit id (deterministic)');
TestAssert::same($unitKum, LinkCreationUnit::choose($elMulti, $unitKum), 'choose(): a listed unit can be selected');
TestAssert::same(null, LinkCreationUnit::choose($elMulti, Migrator::UNIT_BRANCH_SOUTH), 'choose(): an unlisted unit is refused');
TestAssert::same($root, LinkCreationUnit::choose(LinkCreationUnit::eligibleUnits($owner), $unitKum), 'Owner (global): always the root unit, a submitted unit is ignored');
TestAssert::same($root, LinkCreationUnit::choose(LinkCreationUnit::eligibleUnits($rootA), ''), 'Root-assigned staff keep creating in the root unit');

$r = $create($madStaff, 'fix-mad-low', FIX_LOW);
TestAssert::true(!str_contains($loc($r), 'msg=err'), 'Cabang Utara staff creates a low-risk link: ' . $loc($r));
$mad = $linkRow('fix-mad-low');
TestAssert::same($unitMad, (string) $mad['unit_id'], 'The link belongs to the creator unit (Cabang Utara)');
TestAssert::same($madStaff, (string) $mad['creator_id'], 'Creator recorded');
TestAssert::same('active', (string) $mad['status'], 'Low-risk publish-now link is active');

$r = $create($madStaff, 'fix-mad-pend', FIX_MEDIUM);
TestAssert::contains('msg=created_pending', $loc($r), 'Medium-risk link of unit staff goes to the approval queue');
$madPend = $linkRow('fix-mad-pend');
TestAssert::same($unitMad, (string) $madPend['unit_id'], 'Pending link belongs to Cabang Utara too');

$r = $create($madStaff, 'fix-mad-evil', FIX_LOW, ['unit_id' => $unitKum]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Cabang Utara staff cannot pick a unit outside their scope');
$st = $mig->prepare("SELECT count(*) FROM shortlink.links WHERE slug_normalized = 'fix-mad-evil'");
$st->execute();
TestAssert::same(0, (int) $st->fetchColumn(), 'A refused foreign-unit create writes nothing');

$r = $create($owner, 'fix-own-unitparam', FIX_LOW, ['unit_id' => $unitKum]);
TestAssert::true(!str_contains($loc($r), 'msg=err'), 'Owner create with a stray unit_id still works');
TestAssert::same($root, (string) $linkRow('fix-own-unitparam')['unit_id'], 'Owner links stay in the root unit');
$createOk($rootA, 'fix-root-unit', FIX_LOW);
TestAssert::same($root, (string) $linkRow('fix-root-unit')['unit_id'], 'Root-assigned unit_admin links stay in the root unit');

// Two-unit staff: selector offered, deterministic default, explicit choice
$formMulti = (string) $get($multiStaff, (Branding::basePath() . '/admin/links/create'))['body'];
TestAssert::contains('name="unit_id"', $formMulti, 'Two-unit staff see the unit selector');
TestAssert::contains('value="' . $unitKum . '"', $formMulti, 'Selector offers Cabang Timur');
TestAssert::true(!str_contains($formMulti, 'value="' . Migrator::UNIT_BRANCH_SOUTH . '"'), 'Selector offers only units in scope');
TestAssert::true(!str_contains((string) $get($madStaff, (Branding::basePath() . '/admin/links/create'))['body'], 'name="unit_id"'), 'Single-unit staff see no selector');
TestAssert::true(!str_contains((string) $get($owner, (Branding::basePath() . '/admin/links/create'))['body'], 'name="unit_id"'), 'Owner sees no selector');
$createOk($multiStaff, 'fix-multi-default', FIX_LOW);
TestAssert::same($unitMad, (string) $linkRow('fix-multi-default')['unit_id'], 'Two-unit staff default: smallest unit id');
$createOk($multiStaff, 'fix-multi-kum', FIX_LOW, ['unit_id' => $unitKum]);
TestAssert::same($unitKum, (string) $linkRow('fix-multi-kum')['unit_id'], 'Two-unit staff explicit choice honoured');

// The link works end to end for its creator and stays invisible to other units
$list = static fn (string $actor): string => (string) $get($actor, (Branding::basePath() . '/admin/links'))['body'];
TestAssert::contains('fix-mad-low', $list($madStaff), 'Creator lists the Cabang Utara link');
TestAssert::true(!str_contains($list($kumStaff), 'fix-mad-low'), 'Cabang Timur staff do not list the Cabang Utara link');
TestAssert::contains('fix-mad-low', $list($owner), 'Owner lists the Cabang Utara link');
TestAssert::contains('fix-mad-low', $list($admin), 'org_admin lists the Cabang Utara link');
$qrPath = (Branding::basePath() . '/admin/links/') . $mad['id'] . '/qr';
$anPath = (Branding::basePath() . '/admin/links/') . $mad['id'] . '/analytics';
TestAssert::same(200, $get($madStaff, $qrPath)['status'], 'Creator opens the QR of the Cabang Utara link');
TestAssert::same(200, $get($madStaff, $anPath)['status'], 'Creator opens the analytics of the Cabang Utara link');
TestAssert::same(404, $get($kumStaff, $qrPath)['status'], 'Cabang Timur staff get 404 for the Cabang Utara QR');
TestAssert::same(404, $get($kumStaff, $anPath)['status'], 'Cabang Timur staff get 404 for the Cabang Utara analytics');
TestAssert::same(200, $get($owner, $qrPath)['status'], 'Owner opens the QR of the Cabang Utara link');
$r = $post($madStaff, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $mad['id'], 'title' => 'Diubah Cabang Utara', 'destination_url' => '', 'slug' => '']);
TestAssert::contains('msg=updated', $loc($r), 'Creator edits the Cabang Utara link: ' . $loc($r));
TestAssert::same('Diubah Cabang Utara', (string) $linkRow('fix-mad-low')['title'], 'Edit saved');
$r = $post($kumStaff, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $mad['id'], 'title' => 'Bobol', 'destination_url' => '', 'slug' => '']);
TestAssert::contains('msg=err', $loc($r), 'Cabang Timur staff cannot edit the Cabang Utara link');
TestAssert::same('Diubah Cabang Utara', (string) $linkRow('fix-mad-low')['title'], 'Refused foreign edit changed nothing');

// Approval queue: the owner sees and approves the unit's pending proposal
$queue = (string) $get($owner, (Branding::basePath() . '/admin/approvals'), ['tab' => 'pending'])['body'];
TestAssert::contains('fix-mad-pend', $queue, 'Owner sees the Cabang Utara proposal in the queue');
$r = $post($owner, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $madPend['id']]);
TestAssert::true(!str_contains($loc($r), 'err'), 'Owner approves the Cabang Utara proposal: ' . $loc($r));
TestAssert::same('active', (string) $linkRow('fix-mad-pend')['status'], 'Approved Cabang Utara link is active');

// The public resolver serves it
$resolved = Kernel::handle('GET', (Branding::basePath() . '/fix-mad-low'), ['Accept' => 'text/html']);
TestAssert::same(302, $resolved['status'], 'Public resolver redirects the Cabang Utara link');

// Database layer: runtime role confined to its own unit (no BYPASSRLS, no context widening)
$visible = static function (string $actor, array $units) use ($app): array {
    return RlsContext::forActor($actor, $units)->run(static function (PDO $tx): array {
        return $tx->query("SELECT slug_normalized FROM shortlink.links WHERE slug_normalized LIKE 'fix-mad-%' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    }, $app);
};
TestAssert::same(['fix-mad-low', 'fix-mad-pend'], $visible($madStaff, [$unitMad]), 'RLS: Cabang Utara context sees the Cabang Utara links');
TestAssert::same([], $visible($kumStaff, [$unitKum]), 'RLS: Cabang Timur context sees none of them');

// Dashboard of unit staff in a non-root unit works and is scoped (A + C together)
$dMad = (string) $get($madStaff, (Branding::basePath() . '/admin'))['body'];
TestAssert::same(2, $card($dMad, 'Tautan Publik Aktif'), 'Cabang Utara staff dashboard: own 2 active links (one was approved above)');
TestAssert::true(!str_contains($dMad, (Branding::basePath() . '/fix-a-ok')) && !str_contains($dMad, (Branding::basePath() . '/fix-own-ok')), 'Cabang Utara staff dashboard: no foreign slug');

// ---------------------------------------------------------------------------------------------------------
// D. Expired links are not shown as "Aktif"
// ---------------------------------------------------------------------------------------------------------
$createOk($owner, 'fix-exp-live', FIX_LOW);
$createOk($owner, 'fix-exp-gone', FIX_LOW);
$createOk($owner, 'fix-exp-future', FIX_LOW, ['expires_on' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+10 days')->format('Y-m-d')]);
$goneId = (string) $linkRow('fix-exp-gone')['id'];
$mig->prepare("UPDATE shortlink.links SET published_at = now() - interval '10 days', expires_at = now() - interval '2 hours' WHERE id = :id")->execute([':id' => $goneId]);

$adminList = (string) $get($owner, (Branding::basePath() . '/admin/links'), ['q' => 'fix-exp'])['body'];
$goneRow = $rowFor($adminList, 'fix-exp-gone');
TestAssert::true($goneRow !== '', 'Expired link row found in the admin list');
TestAssert::contains('Kedaluwarsa', $goneRow, 'Expired link is labelled Kedaluwarsa in the list');
TestAssert::true(!str_contains($goneRow, 'badge-success">Aktif<'), 'Expired link row has no "Aktif" status badge');
TestAssert::contains('badge-success">Aktif<', $rowFor($adminList, 'fix-exp-live'), 'A link without expiry stays Aktif');
TestAssert::contains('badge-success">Aktif<', $rowFor($adminList, 'fix-exp-future'), 'A link expiring in the future stays Aktif');
$stored = $mig->prepare('SELECT status FROM shortlink.links WHERE id = :id');
$stored->execute([':id' => $goneId]);
TestAssert::same('active', (string) $stored->fetchColumn(), 'Stored status is untouched (display only)');
TestAssert::same(410, Kernel::handle('GET', (Branding::basePath() . '/fix-exp-gone'), ['Accept' => 'text/html'])['status'], 'The public resolver already answers 410 Gone');

$fExp = (string) $get($owner, (Branding::basePath() . '/admin/links'), ['status' => 'expired'])['body'];
TestAssert::true(str_contains($fExp, (Branding::basePath() . '/fix-exp-gone<')) && !str_contains($fExp, (Branding::basePath() . '/fix-exp-live<')) && !str_contains($fExp, (Branding::basePath() . '/fix-exp-future<')), 'Status filter "Kedaluwarsa" lists only the expired link');
$fAct = (string) $get($owner, (Branding::basePath() . '/admin/links'), ['status' => 'active', 'q' => 'fix-exp'])['body'];
TestAssert::true(!str_contains($fAct, (Branding::basePath() . '/fix-exp-gone<')) && str_contains($fAct, (Branding::basePath() . '/fix-exp-live<')), 'Status filter "Aktif" excludes the expired link');

$qrPage = (string) $get($owner, (Branding::basePath() . '/admin/links/') . $goneId . '/qr')['body'];
TestAssert::contains('Kedaluwarsa', $qrPage, 'QR screen shows Kedaluwarsa');
TestAssert::true(!str_contains($qrPage, 'Aktif &amp; Terbit'), 'QR screen no longer claims Aktif & Terbit');
$anPage = (string) $get($owner, (Branding::basePath() . '/admin/links/') . $goneId . '/analytics')['body'];
TestAssert::contains('Kedaluwarsa', $anPage, 'Analytics screen shows Kedaluwarsa');
$apprActive = (string) $get($owner, (Branding::basePath() . '/admin/approvals'), ['tab' => 'active', 'q' => 'fix-exp'])['body'];
TestAssert::contains('Kedaluwarsa', $rowFor($apprActive, 'fix-exp-gone'), 'Approvals "Tautan Aktif" tab labels the expired link');
TestAssert::contains('badge-success">Aktif<', $rowFor($apprActive, 'fix-exp-live'), 'Approvals tab keeps Aktif for a live link');

echo sprintf("    [PASS] 22_dashboard_unit_expiry_smoke.php (%d assertions)\n", TestAssert::$assertions);
