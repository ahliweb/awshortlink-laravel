<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Database\Migrator;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Qr\RenderQr;
use App\Domain\Resolver\SlugCanonicalizer;
use App\Http\Kernel;
use App\Support\Branding;
use App\Support\GovCaptcha;
use App\Support\Totp;
use Tests\TestAssert;

/*
 * TST-BASEPATH-001 - the application runs at the domain ROOT by default and under a subdirectory when APP_URL carries a
 * path. The base path is derived from the path of APP_URL (Branding::basePath()), the one source of truth for the router
 * boundary, every generated URL, redirect Location, cookie path, API problem type and QR target.
 *
 * Every check runs under BOTH bases ("" and "/buka"). The expected values here are deliberately written as literals
 * (not through Branding::basePath()) so the suite cannot agree with a wrong implementation by construction.
 */
echo "==> [34] Running Base Path Smoke Suite (domain root and /buka subdirectory, TST-BASEPATH-001)...\n";

putenv('APP_ENV=testing');
Migrator::resetAllData();

$host = 'https://s.ahliweb.com';
$owner = ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER, 'Accept' => 'text/html'];

// --- A. Derivation and fail-closed validation of the base path from APP_URL.
$derive = static function (string $appUrl): string {
    putenv('APP_URL=' . $appUrl);

    return Branding::basePath();
};
TestAssert::same('', $derive('https://s.ahliweb.com'), 'APP_URL without a path is the domain root');
TestAssert::same('', $derive('https://s.ahliweb.com/'), 'APP_URL with only a trailing slash is the domain root');
TestAssert::same('/buka', $derive('https://example.org/buka'), 'APP_URL path /buka gives base path /buka');
TestAssert::same('/buka', $derive('https://example.org/buka/'), 'Trailing slash of the APP_URL path is dropped');
TestAssert::same('/a/b-c_d.e', $derive('http://127.0.0.1:8080/a/b-c_d.e'), 'Nested safe segments are accepted');
TestAssert::same('https://example.org/buka', (function (): string {
    putenv('APP_URL=https://example.org/buka/');

    return Branding::publicBaseUrl();
})(), 'publicBaseUrl keeps the path and drops the trailing slash');
foreach (['https://s.ahliweb.com/a b', 'https://s.ahliweb.com/a?x=1', 'https://s.ahliweb.com/a#f', 'https://s.ahliweb.com/../x', 'https://s.ahliweb.com/a/./b', 'https://s.ahliweb.com/%2e%2e', 'https://s.ahliweb.com/-x', 'https://u:p@s.ahliweb.com/x', 'ftp://s.ahliweb.com', 'not-a-url'] as $bad) {
    putenv('APP_URL=' . $bad);
    TestAssert::throws(static fn () => Branding::basePath(), '', "Invalid APP_URL fails closed: {$bad}");
}
putenv('APP_URL');
TestAssert::same('', Branding::basePath(), 'Unset APP_URL defaults to the domain root');
TestAssert::same($host, Branding::publicBaseUrl(), 'Unset APP_URL defaults to https://s.ahliweb.com');

// --- B. Fixture: one published public link (shared by both bases).
$draft = LinkLifecycleService::createDraft(
    actorId: Migrator::USER_PLATFORM_OWNER,
    unitId: Migrator::UNIT_ROOT,
    rawSlug: 'bp-smoke',
    title: 'Tautan uji base path',
    destinationUrl: 'https://ahliweb.com/uji-base-path',
    visibility: 'public'
);
LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $draft['id']);

/** Every root-relative href/action/src in $html must live under $base (and must not be a bare slash at a subdirectory). */
$assertLinksUnderBase = static function (string $html, string $base, string $label): void {
    preg_match_all('~\b(?:href|action|src)="(/[^"]*)"~', $html, $m);
    $checked = 0;
    foreach ($m[1] as $url) {
        if (str_starts_with($url, '//')) {
            continue;
        }
        $checked++;
        $ok = $base === ''
            ? !str_starts_with($url, '/buka')
            : ($url === $base || str_starts_with($url, $base . '/') || str_starts_with($url, $base . '?'));
        TestAssert::true($ok, "{$label}: root-relative URL stays inside base '{$base}': {$url}");
    }
    TestAssert::true($checked > 0, "{$label}: page carries root-relative URLs to check");
    TestAssert::true(!str_contains($html, '@@BASE_PATH@@') && !str_contains($html, '@@PUBLIC'), "{$label}: no unresolved template token");
};

// Top-level route segments of the router, read from the source so a new route cannot silently become shadowable.
$kernelSrc = (string) file_get_contents(dirname(__DIR__) . '/app/Http/Kernel.php');
preg_match_all("~\\\$subPath === '/([a-z0-9.-]+)['/]|str_starts_with\\(\\\$subPath, '/([a-z0-9.-]+)/~", $kernelSrc, $segs);
$routeSegments = array_values(array_unique(array_filter(array_merge($segs[1], $segs[2]), static fn (string $s): bool => $s !== '' && $s !== 'favicon.ico')));
foreach (['admin', 'api', 'livewire', 'assets', 'docs', 'laporan'] as $expected) {
    TestAssert::true(in_array($expected, $routeSegments, true), "Router source scan finds top-level segment: {$expected}");
}

$cfg = require dirname(__DIR__) . '/config/shortlink.php';

foreach (['' => 'domain root', '/buka' => 'subdirectory /buka'] as $base => $label) {
    $base = (string) $base;
    putenv('APP_URL=' . $host . $base);
    TestAssert::same($base, Branding::basePath(), "[{$label}] base path derived from APP_URL");

    // 1. Public landing at <base>/.
    $landing = Kernel::handle('GET', $base . '/', ['Accept' => 'text/html']);
    TestAssert::same(200, $landing['status'], "[{$label}] public landing {$base}/ returns 200");
    TestAssert::contains('href="' . $base . '/bp-smoke"', $landing['body'], "[{$label}] landing links the slug under the base path");
    TestAssert::contains('action="' . $base . '/" role="search"', $landing['body'], "[{$label}] landing search form action");
    TestAssert::contains('href="' . $base . '/laporan"', $landing['body'], "[{$label}] landing links the report page");
    $assertLinksUnderBase($landing['body'], $base, "[{$label}] landing");

    // 2. Slug redirect Location (not touched by the HTML token pass).
    $redir = Kernel::handle('GET', $base . '/bp-smoke');
    TestAssert::same(302, $redir['status'], "[{$label}] slug redirect returns 302");
    TestAssert::same('https://ahliweb.com/uji-base-path', $redir['headers']['Location'], "[{$label}] slug redirect Location is the destination");
    $unknown = Kernel::handle('GET', $base . '/slug-tidak-ada', ['Accept' => 'text/html']);
    TestAssert::same(404, $unknown['status'], "[{$label}] unknown slug is a safe 404");
    $assertLinksUnderBase($unknown['body'], $base, "[{$label}] 404 page");

    // 3. Admin: unauthenticated redirect Location, login page, form action.
    $toLogin = Kernel::handle('GET', $base . '/admin', ['Accept' => 'text/html']);
    TestAssert::same(302, $toLogin['status'], "[{$label}] unauthenticated admin redirects");
    TestAssert::same($base . '/admin/login', $toLogin['headers']['Location'], "[{$label}] admin redirect Location uses the base path");
    $login = Kernel::handle('GET', $base . '/admin/login', ['Accept' => 'text/html']);
    TestAssert::same(200, $login['status'], "[{$label}] login page renders");
    TestAssert::contains('method="POST" action="' . $base . '/admin/login"', $login['body'], "[{$label}] login form action");
    $assertLinksUnderBase($login['body'], $base, "[{$label}] login page");

    // 3b. Authenticated pages: Livewire script URL, logout form, navigation.
    foreach (['/admin', '/admin/links', '/admin/links/create', '/admin/settings', '/laporan'] as $page) {
        $r = Kernel::handle('GET', $base . $page, $owner);
        TestAssert::same(200, $r['status'], "[{$label}] {$page} renders");
        $assertLinksUnderBase($r['body'], $base, "[{$label}] {$page}");
        if ($base === '') {
            TestAssert::true(!str_contains($r['body'], '/buka'), "[{$label}] {$page}: no leftover /buka in root-mode HTML");
        }
    }
    // Every registered screen without a path parameter, plus the admin tabs, keeps its links inside the base path.
    foreach (\App\Filament\PanelRegistry::screens() as $screen) {
        if (str_contains($screen['route'], '{')) {
            continue;
        }
        TestAssert::true(str_starts_with($screen['route'], $base . '/') || $screen['route'] === $base, "[{$label}] screen {$screen['id']} route is under the base path: {$screen['route']}");
        $r = Kernel::handle('GET', $screen['route'], $owner);
        TestAssert::same(200, $r['status'], "[{$label}] screen {$screen['id']} renders");
        $assertLinksUnderBase($r['body'], $base, "[{$label}] screen {$screen['id']}");
        if ($base === '') {
            TestAssert::true(!str_contains($r['body'], '/buka'), "[{$label}] screen {$screen['id']}: no leftover /buka in root-mode HTML");
        }
    }
    foreach (['links', 'approvals', 'settings'] as $tabbed) {
        foreach (['pending', 'active', 'suspended', 'domains', 'api', 'health', 'csv'] as $tab) {
            $r = Kernel::handle('GET', $base . '/admin/' . $tabbed, $owner, ['tab' => $tab]);
            if ($r['status'] === 200) {
                $assertLinksUnderBase($r['body'], $base, "[{$label}] /admin/{$tabbed}?tab={$tab}");
            }
        }
    }
    $dash = Kernel::handle('GET', $base . '/admin', $owner);
    TestAssert::contains('src="' . $base . '/livewire/livewire.js"', $dash['body'], "[{$label}] Livewire script URL");
    TestAssert::contains('action="' . $base . '/admin/logout"', $dash['body'], "[{$label}] logout form action");

    // 4. Livewire asset and update endpoints.
    $lw = Kernel::handle('GET', $base . '/livewire/livewire.js');
    TestAssert::same(200, $lw['status'], "[{$label}] Livewire asset endpoint");
    TestAssert::contains("prefix:'" . $base . "/livewire'", $lw['body'], "[{$label}] Livewire prefix carries the base path");
    $lwUp = Kernel::handle('POST', $base . '/livewire/update', ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
    TestAssert::same($base . '/livewire', json_decode($lwUp['body'], true)['prefix'] ?? null, "[{$label}] Livewire update JSON prefix");

    // 5. API problem+json type URL and API base path.
    $apiUnauth = Kernel::handle('GET', $base . '/api/v1/ops/health');
    TestAssert::same(401, $apiUnauth['status'], "[{$label}] API under {$base}/api/v1 answers");
    TestAssert::contains('application/problem+json', (string) $apiUnauth['headers']['Content-Type'], "[{$label}] API error is problem+json");
    $problem = json_decode($apiUnauth['body'], true);
    TestAssert::true(is_string($problem['code'] ?? null) && $problem['code'] !== '', "[{$label}] problem carries a code");
TestAssert::same($host . $base . '/problems/' . strtolower((string) $problem['code']), $problem['type'] ?? null, "[{$label}] problem type URL carries the base path");
    TestAssert::same(200, Kernel::handle('GET', $base . '/api/v1/ops/health', ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], "[{$label}] authorised API call");

    // 6. QR target URL (canonical short link under the base path) and its title.
    $qr = RenderQr::generate(Migrator::USER_PLATFORM_OWNER, (string) $draft['id'], 'svg');
    TestAssert::same($host . $base . '/bp-smoke', $qr['encoded_url'], "[{$label}] QR encodes the canonical URL with the base path");
    TestAssert::contains('QR Shortlink ' . $base . '/bp-smoke', (string) $qr['content'], "[{$label}] QR title");

    // 7. Admin form POST redirects (Location) and slug checks.
    $created = Kernel::handle('POST', $base . '/admin/links/create', $owner, [], [
        'title' => 'Judul base path', 'destination_url' => 'https://ahliweb.com/halaman-' . strlen($base),
        'slug_mode' => 'manual', 'manual_slug' => 'bp-form' . strlen($base), 'publish_now' => '1', 'visibility' => 'public',
    ]);
    TestAssert::same(302, $created['status'], "[{$label}] create form redirects");
    TestAssert::true(str_starts_with((string) $created['headers']['Location'], $base . '/admin/links?msg='), "[{$label}] create redirect Location under the base path");
    $chk = Kernel::handle('GET', $base . '/admin/links/check-slug', $owner, ['slug' => 'bp-smoke']);
    TestAssert::contains("Slug '" . $base . "/bp-smoke'", (string) json_decode($chk['body'], true)['message'], "[{$label}] check-slug JSON message carries the base path");

    // 8. Reserved slugs: every top-level route segment (and the config list) is rejected, also through the HTTP form.
    foreach (array_unique(array_merge($routeSegments, ['admin', 'api', 'livewire', 'assets', 'docs', 'laporan'])) as $seg) {
        TestAssert::true(in_array($seg, $cfg['reserved_slugs'], true), "[{$label}] route segment '{$seg}' is in reserved_slugs");
        $canon = SlugCanonicalizer::canonicalize($seg);
        TestAssert::same('SLUG_RESERVED_SYSTEM', $canon['error_code'], "[{$label}] slug '{$seg}' is rejected as reserved");
    }
    $shadow = Kernel::handle('POST', $base . '/admin/links/create', $owner, [], [
        'title' => 'Bayangan rute', 'destination_url' => 'https://ahliweb.com/bayangan',
        'slug_mode' => 'manual', 'manual_slug' => 'docs', 'publish_now' => '1', 'visibility' => 'public',
    ]);
    TestAssert::same($base . '/admin/links/create?msg=err_slug', $shadow['headers']['Location'] ?? '', "[{$label}] creating a link with slug 'docs' is refused through the form");

    // 9. Routing boundary: outside the base path only when a base path exists.
    $outside = Kernel::handle('GET', '/profil-organisasi');
    TestAssert::same(404, $outside['status'], "[{$label}] path outside the slug space is 404");
    if ($base === '/buka') {
        TestAssert::contains('OUTSIDE_BUKA_PREFIX', $outside['body'], "[{$label}] outside the base path is the coexistence 404");
        TestAssert::contains('OUTSIDE_BUKA_PREFIX', Kernel::handle('GET', '/')['body'], "[{$label}] host root is outside the base path");
        TestAssert::contains('OUTSIDE_BUKA_PREFIX', Kernel::handle('GET', '/bukaxyz')['body'], "[{$label}] /bukaxyz is not inside /buka");
        TestAssert::contains('OUTSIDE_BUKA_PREFIX', Kernel::handle('GET', '/admin/login')['body'], "[{$label}] /admin/login is outside the base path");
    } else {
        TestAssert::true(!str_contains($outside['body'], 'OUTSIDE_BUKA_PREFIX'), "[{$label}] root install has no outside boundary");
        TestAssert::same(302, Kernel::handle('GET', '/admin', ['Accept' => 'text/html'])['status'], "[{$label}] /admin is the admin panel at the root");
        TestAssert::same(200, Kernel::handle('GET', '/', ['Accept' => 'text/html'])['status'], "[{$label}] host root is the public landing");
        TestAssert::same(404, Kernel::handle('GET', '/buka/bp-smoke')['status'], "[{$label}] /buka/<slug> is not a route at the root");
    }

    // 10. Session cookie path follows the base path (root install: Path=/).
    putenv('APP_URL=' . $host . $base);
    $c = GovCaptcha::generate();
    preg_match('/(\d+)\s*([+-])\s*(\d+)/', $c['question'], $q);
    $answer = $q[2] === '+' ? (int) $q[1] + (int) $q[3] : (int) $q[1] - (int) $q[3];
    sleep(2); // anti-bot time-lock
    $ok = Kernel::handle('POST', $base . '/admin/login', [], [], [
        'captcha_token' => $c['token'], 'captcha_answer' => (string) $answer,
        'email' => 'owner@ahliweb.com', 'password' => 'OwnerAhliweb#2026!', 'totp' => Totp::codeAt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', time()),
    ]);
    TestAssert::same(303, $ok['status'], "[{$label}] valid login redirects");
    TestAssert::same($base . '/admin', $ok['headers']['Location'], "[{$label}] login redirect Location");
    TestAssert::contains('Path=' . ($base === '' ? '/' : $base) . ';', (string) $ok['headers']['Set-Cookie'], "[{$label}] session cookie Path");
}

putenv('APP_URL');

echo sprintf("    [PASS] 34_base_path_smoke.php (%d assertions)\n", TestAssert::$assertions);
