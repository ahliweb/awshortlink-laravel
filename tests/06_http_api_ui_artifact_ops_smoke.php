<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Links\LinkLifecycleService;
use App\Filament\PanelRegistry;
use App\Http\Kernel;
use Tests\TestAssert;

echo ("==> [06] Running HTTP " . Branding::basePath() . "/* Coexistence, Livewire Prefix, Filament UI-001..018 WCAG 2.2 AA & API Contract Tests (TST-008..009, #20..#24, #36, #43)...\n");

Migrator::resetAllData();

// 1. Coexistence Routing (#22): with a base path (subdirectory install) routes outside it are never hijacked; at the
// domain root (empty base path) there is no outside, an unknown first segment is just an unknown slug (safe 404).
$outside = Kernel::handle('GET', '/profil-organisasi');
TestAssert::same(404, $outside['status'], 'Unknown path outside the slug space returns 404');
if (Branding::basePath() !== '') {
    TestAssert::contains('OUTSIDE_BUKA_PREFIX', $outside['body'], 'RFC 9457 code OUTSIDE_BUKA_PREFIX outside the base path');
} else {
    TestAssert::true(!str_contains($outside['body'], 'OUTSIDE_BUKA_PREFIX'), 'Domain root: no outside-prefix boundary, the path is a plain unknown slug');
}

// 2. Livewire Asset & Update Coexistence Prefix (<base>/livewire/*, #22)
$lwAsset = Kernel::handle('GET', (Branding::basePath() . '/livewire/livewire.js'));
TestAssert::same(200, $lwAsset['status'], (Branding::basePath() . '/livewire/livewire.js returns 200'));
TestAssert::contains((Branding::basePath() . '/livewire'), $lwAsset['body'], ('Livewire asset bound to ' . Branding::basePath() . '/livewire'));

$lwUpdateUnauth = Kernel::handle('POST', (Branding::basePath() . '/livewire/update'));
TestAssert::same(401, $lwUpdateUnauth['status'], ('Unauthenticated POST ' . Branding::basePath() . '/livewire/update returns 401'));

$lwUpdateAuth = Kernel::handle('POST', (Branding::basePath() . '/livewire/update'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $lwUpdateAuth['status'], ('Authenticated POST ' . Branding::basePath() . '/livewire/update returns 200'));

// 3. Public Landing & Directory (<base>/, UI-008, #20, #36) + WCAG 2.2 AA checks (#11, #23)
$draftPub = LinkLifecycleService::createDraft(
    actorId: Migrator::USER_PLATFORM_OWNER,
    unitId: Migrator::UNIT_ROOT,
    rawSlug: 'info-katalog',
    title: 'Katalog Layanan Unggulan',
    destinationUrl: 'https://ahliweb.com/katalog',
    visibility: 'public'
);
LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $draftPub['id']);

$landing = Kernel::handle('GET', (Branding::basePath() . '/'), [], ['q' => 'katalog']);
TestAssert::same(200, $landing['status'], ('GET ' . Branding::basePath() . '/ returns 200'));
TestAssert::contains('lang="id"', $landing['body'], 'WCAG 3.1.1: HTML has lang="id"');
TestAssert::contains('href="#main-content"', $landing['body'], 'WCAG 2.4.1: Skip link to #main-content present');
TestAssert::contains('role="main"', $landing['body'], 'WCAG 1.3.1: Main landmark present');
TestAssert::contains('<label for="search-slug">', $landing['body'], 'WCAG 3.3.2: Explicit form label present');
TestAssert::contains((Branding::basePath() . '/info-katalog'), $landing['body'], 'Public directory lists active public link');

// 4. Public Redirect & Safe Error Pages 302 / 404 / 410 (#14, #20, UI-009)
$redir = Kernel::handle('GET', (Branding::basePath() . '/info-katalog'));
TestAssert::same(302, $redir['status'], ('GET ' . Branding::basePath() . '/info-katalog returns 302'));
TestAssert::same('https://ahliweb.com/katalog', $redir['headers']['Location'], 'Location header');

$missing404 = Kernel::handle('GET', (Branding::basePath() . '/tautan-tidak-ada'));
TestAssert::same(404, $missing404['status'], 'Unknown slug returns 404');
TestAssert::contains('data-screen-id="UI-009"', $missing404['body'], 'Renders UI-009 safe 404 page');

LinkLifecycleService::archiveLink(Migrator::USER_PLATFORM_OWNER, (string) $draftPub['id'], 'Archive katalog', true);
$gone410 = Kernel::handle('GET', (Branding::basePath() . '/info-katalog'));
TestAssert::same(410, $gone410['status'], 'Archived link returns 410 Gone');
TestAssert::contains('410 Gone', $gone410['body'], 'Renders 410 Gone message');

// 5. Public Abuse Reporting (<base>/laporan, UI-018, #34)
$abusePage = Kernel::handle('GET', (Branding::basePath() . '/laporan'));
TestAssert::same(200, $abusePage['status'], ('GET ' . Branding::basePath() . '/laporan returns 200'));
$abusePost = Kernel::handle('POST', (Branding::basePath() . '/laporan'), [], [], [
    'slug_reported' => 'info-katalog',
    'category' => 'expired_content',
    'description' => 'Halaman tujuan kampanye katalog sudah selesai.',
]);
TestAssert::same(201, $abusePost['status'], ('POST ' . Branding::basePath() . '/laporan returns 201 Created'));

// 6. Filament Admin Panel UI-001..018 Fail-Closed Authorization (#11, #19)
$allScreens = PanelRegistry::screens();
TestAssert::same(18, count($allScreens), 'All 18 canonical screens UI-001..018 registered');

$unauthAdmin = Kernel::handle('GET', (Branding::basePath() . '/admin'));
TestAssert::same(401, $unauthAdmin['status'], ('Unauthenticated GET ' . Branding::basePath() . '/admin returns 401'));

// Regression: the dashboard "top links" ranking renders a different badge for rank >= 4, so it must be exercised
// with more than three active public links (an unescaped % in that sprintf() format fataled the dashboard).
foreach (['rank-dua', 'rank-tiga', 'rank-empat', 'rank-lima'] as $rankSlug) {
    $rankDraft = LinkLifecycleService::createDraft(
        actorId: Migrator::USER_PLATFORM_OWNER,
        unitId: Migrator::UNIT_ROOT,
        rawSlug: $rankSlug,
        title: 'Peringkat ' . $rankSlug,
        destinationUrl: 'https://ahliweb.com/' . $rankSlug,
        visibility: 'public'
    );
    LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $rankDraft['id']);
}

$authAdmin = Kernel::handle('GET', (Branding::basePath() . '/admin'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $authAdmin['status'], ('Authorized GET ' . Branding::basePath() . '/admin returns 200'));
TestAssert::contains((Branding::basePath() . '/rank-lima'), $authAdmin['body'], 'Dashboard top-links ranking renders rank >= 4 rows');
TestAssert::contains('data-screen-id="UI-002"', $authAdmin['body'], 'Renders UI-002 dashboard');

$navItems = PanelRegistry::authorizedNavigation(Migrator::USER_PLATFORM_OWNER);
TestAssert::true(count($navItems) >= 10, 'Platform owner sees all authorized navigation items');

// 7. REST API v1 Endpoints & Optimistic Concurrency ETag / If-Match (TST-008)
$healthAnon = Kernel::handle('GET', (Branding::basePath() . '/api/v1/ops/health'));
TestAssert::same(401, $healthAnon['status'], ('Unauthenticated GET ' . Branding::basePath() . '/api/v1/ops/health returns 401'));
TestAssert::true(!str_contains($healthAnon['body'], 'server_version') && !str_contains($healthAnon['body'], 'current_user'), 'Unauthenticated health response discloses no DB version or role names');

$healthNoPerm = Kernel::handle('GET', (Branding::basePath() . '/api/v1/ops/health'), ['X-Actor-Id' => '00000000-0000-7000-8000-0000000000ff']);
TestAssert::true(in_array($healthNoPerm['status'], [401, 403], true), ('Actor without ops.health.view is denied (401/403) on ' . Branding::basePath() . '/api/v1/ops/health'));
TestAssert::true(!str_contains($healthNoPerm['body'], 'server_version'), 'Forbidden health response discloses no DB version');

$healthApi = Kernel::handle('GET', (Branding::basePath() . '/api/v1/ops/health'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $healthApi['status'], ('Authorized GET ' . Branding::basePath() . '/api/v1/ops/health returns 200'));
$healthJson = json_decode($healthApi['body'], true, 512, JSON_THROW_ON_ERROR);
TestAssert::same(true, $healthJson['healthy'], 'Authorized health report is healthy');
TestAssert::same(true, $healthJson['role_separation'], 'Test environment runs with full role separation');

$createApi = Kernel::handle(
    method: 'POST',
    path: (Branding::basePath() . '/api/v1/links'),
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER],
    body: [
        'unit_id' => Migrator::UNIT_ROOT,
        'slug' => 'api-created-slug',
        'title' => 'Tautan Dibuat Lewat API',
        'destination_url' => 'https://ahliweb.com/api-target',
    ]
);
TestAssert::same(201, $createApi['status'], ('POST ' . Branding::basePath() . '/api/v1/links returns 201'));
TestAssert::same('"v1"', $createApi['headers']['ETag'], 'Response includes ETag "v1"');
/** @var array<string, mixed> $createdData */
$createdData = json_decode($createApi['body'], true, 512, JSON_THROW_ON_ERROR);
$apiLinkId = (string) $createdData['id'];

// PATCH without If-Match returns 428 Precondition Required
$patchNoIfMatch = Kernel::handle(
    method: 'PATCH',
    path: (Branding::basePath() . '/api/v1/links/') . $apiLinkId,
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER],
    body: ['title' => 'Judul Baru']
);
TestAssert::same(428, $patchNoIfMatch['status'], 'PATCH without If-Match returns 428');

// PATCH with matching If-Match: "v1" returns 200 + ETag: "v2"
$patchOk = Kernel::handle(
    method: 'PATCH',
    path: (Branding::basePath() . '/api/v1/links/') . $apiLinkId,
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER, 'If-Match' => '"v1"'],
    body: ['title' => 'Judul Baru Terverifikasi']
);
TestAssert::same(200, $patchOk['status'], 'PATCH with If-Match: "v1" returns 200');
TestAssert::same('"v2"', $patchOk['headers']['ETag'], 'Updated ETag is "v2"');

// PATCH with stale If-Match: "v1" returns 409 Conflict
$patchStale = Kernel::handle(
    method: 'PATCH',
    path: (Branding::basePath() . '/api/v1/links/') . $apiLinkId,
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER, 'If-Match' => '"v1"'],
    body: ['title' => 'Judul Basi']
);
TestAssert::same(409, $patchStale['status'], 'PATCH with stale If-Match returns 409 Conflict');

// Verify QR SVG endpoint & Audit Chain Verification endpoint via HTTP Kernel
$qrApi = Kernel::handle(
    method: 'GET',
    path: (Branding::basePath() . '/api/v1/links/') . $apiLinkId . '/qr.svg',
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]
);
TestAssert::same(200, $qrApi['status'], ('GET ' . Branding::basePath() . '/api/v1/links/{id}/qr.svg returns 200'));
TestAssert::same('true', $qrApi['headers']['X-QR-Watermarked'], 'Draft QR via API has X-QR-Watermarked: true');

$verifyApi = Kernel::handle(
    method: 'POST',
    path: (Branding::basePath() . '/api/v1/audit/verify-chain'),
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]
);
TestAssert::same(200, $verifyApi['status'], ('POST ' . Branding::basePath() . '/api/v1/audit/verify-chain returns 200'));

// Verify POST <base>/admin/links/edit works and saves changes. The API-created link is still a draft: the edit form
// must NOT activate it (status is kept, never defaulted to active) and a changed destination on a non-active link is a
// proposal awaiting independent review (TST-EDIT-001), so the redirect carries msg=updated_pending.
$adminEdit = Kernel::handle(
    method: 'POST',
    path: (Branding::basePath() . '/admin/links/edit'),
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER],
    query: [],
    body: [
        'link_id' => $apiLinkId,
        'title' => 'Judul Tautan Telah Diedit Staf',
        'destination_url' => 'https://ahliweb.com/publik/diedit',
    ]
);
TestAssert::same(302, $adminEdit['status'], ('POST ' . Branding::basePath() . '/admin/links/edit returns 302 redirect'));
TestAssert::same((Branding::basePath() . '/admin/links?msg=updated_pending'), $adminEdit['headers']['Location'], ('Redirects to ' . Branding::basePath() . '/admin/links?msg=updated_pending (draft link, destination change is a proposal)'));

// Verify AJAX GET <base>/admin/links/check-slug and duplicate check on creation
$checkApi = Kernel::handle(
    method: 'GET',
    path: (Branding::basePath() . '/admin/links/check-slug'),
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER],
    query: ['slug' => 'api-created-slug']
);
TestAssert::same(200, $checkApi['status'], ('GET ' . Branding::basePath() . '/admin/links/check-slug returns 200'));
TestAssert::contains('"available":false', $checkApi['body'], 'Existing slug reports available: false');

$createDup = Kernel::handle(
    method: 'POST',
    path: (Branding::basePath() . '/admin/links/create'),
    headers: ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER],
    query: [],
    body: [
        'title' => 'Cegah Duplikat',
        'slug_mode' => 'manual',
        'manual_slug' => 'api-created-slug',
        'destination_url' => 'https://ahliweb.com/pemasaran/test',
        'publish_now' => '1'
    ]
);
TestAssert::same(302, $createDup['status'], 'Duplicate slug creation returns 302');
TestAssert::contains('msg=err_duplicate_slug', $createDup['headers']['Location'], 'Redirects to msg=err_duplicate_slug');

echo "    [PASS] 06_http_api_ui_artifact_ops_smoke.php (" . TestAssert::$assertions . " assertions)\n";

