<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Identity\IdentityService;
use App\Http\Kernel;
use App\Support\Totp;
use Tests\TestAssert;

/*
 * TST-DOCS-001 - `<base>/docs/*` public allowlist and admin-only internal documents (THR-023).
 *
 * Only the formal system guide, the SOP and the operational video page (top level, exact names, optional version
 * suffix) and the versioned guide video `video-panduan-operasional-vX.Y.Z.mp4` (HTTP Range) are public. Everything else below the docs roots needs an authenticated admin; an unauthenticated
 * request gets the very same 404 as a file that does not exist (no existence oracle). Traversal confinement and
 * the production rejection of the X-Actor-Id test header must keep holding.
 */
echo "==> [16] Running Docs Route Access Suite (public allowlist vs admin-only documents, TST-DOCS-001)...\n";

putenv('APP_ENV=testing');
Migrator::resetAllData();

$root = dirname(__DIR__);
$docsDir = $root . '/docs';

$mp4 = '';
for ($i = 0; $i < 1000; $i++) {
    $mp4 .= chr($i % 251);
}

// Temporary fixtures (removed in the finally block below).
$fixtures = [
    $docsDir . '/panduan-sistem-lengkap-v1.pdf.md' => '# lookalike',
    $docsDir . '/sop-pengelolaan-tautan-v1.1.0.pdf.md' => '# lookalike',
    $docsDir . '/sop-pengelolaan-tautan-v1.1.0.html.txt' => 'lookalike',
    $docsDir . '/panduan-sistem-lengkap-v1.1.pdf' => '%PDF-lookalike',
    $docsDir . '/zz-internal-check.md' => '# internal',
    $docsDir . '/zz-internal-check.html' => '<p>internal</p>',
    $docsDir . '/zz-sub/sop-pengelolaan-tautan.pdf' => '%PDF-sub',
    $docsDir . '/zz-sub/video-operasional.html' => '<p>sub</p>',
    // Synthetic mp4-named files (1000 deterministic bytes, not a real video). Only the first one is public. (The unversioned name may exist as a tracked file in the repo; the test never touches it.)
    $docsDir . '/video-panduan-operasional-v1.5.3.mp4' => $mp4,
    $docsDir . '/video-panduan-operasional-v1.mp4' => $mp4,
    $docsDir . '/video-panduan-operasional-v1.5.3.mp4.txt' => $mp4,
    $docsDir . '/foo.mp4' => $mp4,
    $docsDir . '/zz-sub/video-panduan-operasional-v1.5.3.mp4' => $mp4,
    // Synthetic WebVTT captions: only the versioned guide-video caption name is public.
    $docsDir . '/video-panduan-operasional-v9.8.7.vtt' => "WEBVTT\n\n00:00.000 --> 00:01.000\nContoh takarir\n",
    $docsDir . '/video-panduan-operasional-v1.vtt' => "WEBVTT\n",
    $docsDir . '/foo.vtt' => "WEBVTT\n",
    $docsDir . '/zz-sub/video-panduan-operasional-v9.8.7.vtt' => "WEBVTT\n",
];
// Since v1.5.4 git tracks only the versioned guide/SOP outputs; the unversioned public names exist on the server
// (operator copy, docs/deployment-no-ssh.md). Create synthetic stand-ins for any that are missing so the allowlist
// is tested independently of which documents happen to be committed; only files created here are removed.
foreach ([
    'sop-pengelolaan-tautan.pdf' => '%PDF-1.4 synthetic sop',
    'sop-pengelolaan-tautan.html' => '<p>synthetic sop</p>',
    'sop-pengelolaan-tautan-v1.1.0.pdf' => '%PDF-1.4 synthetic sop v1.1.0',
    'panduan-sistem-lengkap.pdf' => '%PDF-1.4 synthetic guide',
    'panduan-sistem-lengkap.html' => '<p>synthetic guide</p>',
    'panduan-sistem-lengkap-v1.2.0.pdf' => '%PDF-1.4 synthetic guide v1.2.0',
    'video-operasional.html' => '<p>synthetic player</p>',
] as $name => $content) {
    if (!file_exists($docsDir . '/' . $name)) {
        $fixtures[$docsDir . '/' . $name] = $content;
    }
}

try {
    @mkdir($docsDir . '/zz-sub', 0755, true);
    foreach ($fixtures as $file => $content) {
        file_put_contents($file, $content);
    }

    $get = static fn (string $path, array $headers = []): array => Kernel::handle('GET', $path, $headers);
    $mime = static fn (array $r): string => (string) ($r['headers']['Content-Type'] ?? '');

    // -----------------------------------------------------------------------------------------------------
    // 1. Public allowlist: served without any credential
    // -----------------------------------------------------------------------------------------------------
    foreach ([
        [(Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf'), 'application/pdf'],
        [(Branding::basePath() . '/docs/sop-pengelolaan-tautan.html'), 'text/html'],
        [(Branding::basePath() . '/docs/sop-pengelolaan-tautan-v1.1.0.pdf'), 'application/pdf'],
        [(Branding::basePath() . '/docs/panduan-sistem-lengkap.pdf'), 'application/pdf'],
        [(Branding::basePath() . '/docs/panduan-sistem-lengkap.html'), 'text/html'],
        [(Branding::basePath() . '/docs/panduan-sistem-lengkap-v1.2.0.pdf'), 'application/pdf'],
        [(Branding::basePath() . '/docs/video-operasional.html'), 'text/html'],
        [(Branding::basePath() . '/docs/sop-pengelolaan-tautan-resmi.pdf'), 'application/pdf'],
        [(Branding::basePath() . '/docs/sop-terbaru.pdf'), 'application/pdf'],
    ] as [$path, $type]) {
        $r = $get($path);
        TestAssert::same(200, $r['status'], "Public document is served without credentials: {$path}");
        TestAssert::contains($type, $mime($r), "Public document content type: {$path}");
        TestAssert::contains('no-store', (string) $r['headers']['Cache-Control'], "Public document keeps no-store: {$path}");
        TestAssert::same('nosniff', (string) $r['headers']['X-Content-Type-Options'], "Public document keeps nosniff: {$path}");
        TestAssert::true(!isset($r['headers']['X-Robots-Tag']), "Public document carries no noindex: {$path}");
    }
    // Aliases serve the canonical SOP PDF bytes.
    TestAssert::same(
        $get((Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf'))['body'],
        $get((Branding::basePath() . '/docs/sop-terbaru.pdf'))['body'],
        'Alias sop-terbaru.pdf maps to sop-pengelolaan-tautan.pdf'
    );
    // A bogus or forged credential never matters for public documents.
    TestAssert::same(200, $get((Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf'), ['Cookie' => 'aw_session=' . str_repeat('a', 48)])['status'], 'Public document ignores a forged cookie');

    // -----------------------------------------------------------------------------------------------------
    // 1b. Versioned guide video: public, video/mp4, HTTP Range, streamed (THR-023)
    // -----------------------------------------------------------------------------------------------------
    $videoPath = (Branding::basePath() . '/docs/video-panduan-operasional-v1.5.3.mp4');
    $sent = static function (array $r): string {
        $tmp = tempnam(sys_get_temp_dir(), 'vid');
        Kernel::emitBody($r, $tmp);
        $data = (string) file_get_contents($tmp);
        unlink($tmp);

        return $data;
    };
    $full = $get($videoPath);
    TestAssert::same(200, $full['status'], 'Versioned mp4 is served anonymously');
    TestAssert::same('video/mp4', $mime($full), 'Versioned mp4 content type');
    TestAssert::same('bytes', (string) ($full['headers']['Accept-Ranges'] ?? ''), 'Versioned mp4 advertises Accept-Ranges');
    TestAssert::same('1000', (string) ($full['headers']['Content-Length'] ?? ''), 'Versioned mp4 Content-Length');
    TestAssert::same('nosniff', (string) ($full['headers']['X-Content-Type-Options'] ?? ''), 'Versioned mp4 nosniff');
    TestAssert::same('public, max-age=31536000, immutable', (string) ($full['headers']['Cache-Control'] ?? ''), 'Versioned mp4 long public cache');
    TestAssert::true(!isset($full['headers']['X-Robots-Tag']), 'Versioned mp4 carries no noindex');
    TestAssert::same('', $full['body'], 'Versioned mp4 is streamed, not held in the response body');
    TestAssert::same($mp4, $sent($full), 'Versioned mp4 full body is byte-exact');
    TestAssert::same(200, $get($videoPath, ['Cookie' => 'aw_session=' . str_repeat('a', 48)])['status'], 'Versioned mp4 ignores a forged cookie');

    // HEAD: same headers, no body and no stream.
    $head = Kernel::handle('HEAD', $videoPath);
    TestAssert::same(200, $head['status'], 'HEAD on the mp4 is 200');
    TestAssert::same('1000', (string) ($head['headers']['Content-Length'] ?? ''), 'HEAD on the mp4 reports Content-Length');
    TestAssert::same('bytes', (string) ($head['headers']['Accept-Ranges'] ?? ''), 'HEAD on the mp4 reports Accept-Ranges');
    TestAssert::same('', $sent($head), 'HEAD on the mp4 emits no body');
    TestAssert::same(405, Kernel::handle('POST', $videoPath)['status'], 'POST on the mp4 is rejected');

    // Range variants (headers looked up case-insensitively)
    $range = static fn (string $value, string $name = 'Range'): array => $get($videoPath, [$name => $value]);
    $r = $range('bytes=0-99');
    TestAssert::same(206, $r['status'], 'Range bytes=0-99 is 206');
    TestAssert::same('bytes 0-99/1000', (string) $r['headers']['Content-Range'], 'Range bytes=0-99 Content-Range');
    TestAssert::same('100', (string) $r['headers']['Content-Length'], 'Range bytes=0-99 Content-Length');
    TestAssert::same(substr($mp4, 0, 100), $sent($r), 'Range bytes=0-99 body is byte-exact');
    $r = $range('bytes=500-', 'range');
    TestAssert::same(206, $r['status'], 'Open-ended range is 206 (lower-case header name)');
    TestAssert::same('bytes 500-999/1000', (string) $r['headers']['Content-Range'], 'Open-ended Content-Range');
    TestAssert::same('500', (string) $r['headers']['Content-Length'], 'Open-ended Content-Length');
    TestAssert::same(substr($mp4, 500), $sent($r), 'Open-ended body is byte-exact');
    $r = $range('bytes=-100');
    TestAssert::same(206, $r['status'], 'Suffix range is 206');
    TestAssert::same('bytes 900-999/1000', (string) $r['headers']['Content-Range'], 'Suffix Content-Range');
    TestAssert::same(substr($mp4, -100), $sent($r), 'Suffix body is byte-exact');
    $r = $range('bytes=-5000');
    TestAssert::same(206, $r['status'], 'Oversized suffix is clamped to the whole file');
    TestAssert::same('bytes 0-999/1000', (string) $r['headers']['Content-Range'], 'Oversized suffix Content-Range');
    TestAssert::same($mp4, $sent($r), 'Oversized suffix body is the whole file');
    $r = $range('bytes=990-5000');
    TestAssert::same('bytes 990-999/1000', (string) $r['headers']['Content-Range'], 'End beyond EOF is clamped');
    TestAssert::same(substr($mp4, 990), $sent($r), 'Clamped range body is byte-exact');
    $r = $range('bytes=999-999');
    TestAssert::same(substr($mp4, 999, 1), $sent($r), 'Single last byte is byte-exact');
    TestAssert::same(206, $range('bytes=0-0')['status'], 'bytes=0-0 is 206');
    // Chunk boundary: a slice that spans several 256 KiB chunks must not lose or duplicate bytes.
    $big = $docsDir . '/video-panduan-operasional-v9.9.9.mp4';
    $bigBytes = '';
    for ($i = 0; $i < 700000; $i++) {
        $bigBytes .= chr(($i * 7) % 256);
    }
    $fixtures[$big] = $bigBytes;
    file_put_contents($big, $bigBytes);
    $rb = $get((Branding::basePath() . '/docs/video-panduan-operasional-v9.9.9.mp4'), ['Range' => 'bytes=100-699990']);
    TestAssert::same(206, $rb['status'], 'Multi-chunk range is 206');
    TestAssert::same(substr($bigBytes, 100, 699891), $sent($rb), 'Multi-chunk range body is byte-exact');
    TestAssert::same($bigBytes, $sent($get((Branding::basePath() . '/docs/video-panduan-operasional-v9.9.9.mp4'))), 'Multi-chunk full body is byte-exact');

    // Unsatisfiable: 416 with Content-Range bytes */size and no body
    foreach (['bytes=1000-', 'bytes=1000-1010', 'bytes=5000-', 'bytes=-0', 'bytes=99999999999999999999999-'] as $bad) {
        $r = $range($bad);
        TestAssert::same(416, $r['status'], "Unsatisfiable range is 416: {$bad}");
        TestAssert::same('bytes */1000', (string) $r['headers']['Content-Range'], "416 Content-Range: {$bad}");
        TestAssert::same('', $sent($r), "416 has no body: {$bad}");
    }
    // Ignored (full 200): other unit, multi-range, inverted, malformed, empty, overflowing end is clamped (206)
    foreach (['items=0-9', 'bytes=0-9,20-29', 'bytes=10-5', 'bytes=abc', 'bytes=-', 'bytes=0-9x', 'bytes=0-9 -', ''] as $ign) {
        $r = $range($ign);
        TestAssert::same(200, $r['status'], "Range ignored, full file served: '{$ign}'");
        TestAssert::same($mp4, $sent($r), "Ignored range serves the whole file: '{$ign}'");
    }
    $r = $range('bytes=0-99999999999999999999999');
    TestAssert::same('bytes 0-999/1000', (string) $r['headers']['Content-Range'], 'Huge end number is clamped without overflow');
    // HEAD with Range: headers only
    $hr = Kernel::handle('HEAD', $videoPath, ['Range' => 'bytes=0-9']);
    TestAssert::same(206, $hr['status'], 'HEAD with Range is 206');
    TestAssert::same('10', (string) $hr['headers']['Content-Length'], 'HEAD with Range Content-Length');
    TestAssert::same('', $sent($hr), 'HEAD with Range emits no body');
    // Production keeps it public
    putenv('APP_ENV=production');
    try {
        TestAssert::same(200, $get($videoPath)['status'], 'Production: versioned mp4 stays public');
    } finally {
        putenv('APP_ENV=testing');
    }
    // No other mp4 is reachable, not even by an authenticated admin (extension list unchanged for them)
    foreach ([(Branding::basePath() . '/docs/foo.mp4'), (Branding::basePath() . '/docs/video-panduan-operasional.mp4'), (Branding::basePath() . '/docs/zz-sub/video-panduan-operasional-v1.5.3.mp4')] as $other) {
        TestAssert::same(404, $get($other, ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], "Admin does not get other mp4 files: {$other}");
        TestAssert::same(404, $get($other, ['Range' => 'bytes=0-9'])['status'], "Range does not bypass the allowlist: {$other}");
    }
    TestAssert::same(404, $get((Branding::basePath() . '/docs/video-panduan-operasional-v2.0.0.mp4'))['status'], 'A missing versioned mp4 is the same 404');

    // 1c. Versioned WebVTT caption sidecar of the guide video: public, text/vtt (accessibility)
    $vtt = $get((Branding::basePath() . '/docs/video-panduan-operasional-v9.8.7.vtt'));
    TestAssert::same(200, $vtt['status'], 'Versioned guide-video caption is served anonymously');
    TestAssert::same('text/vtt; charset=utf-8', $mime($vtt), 'Caption is served as text/vtt');
    TestAssert::true(str_starts_with((string) $vtt['body'], 'WEBVTT'), 'Caption body is the WebVTT file');
    TestAssert::same('nosniff', (string) ($vtt['headers']['X-Content-Type-Options'] ?? ''), 'Caption carries nosniff');
    $vttMissing = $get((Branding::basePath() . '/docs/zz-does-not-exist.md'));
    foreach ([(Branding::basePath() . '/docs/foo.vtt'), (Branding::basePath() . '/docs/video-panduan-operasional-v1.vtt'), (Branding::basePath() . '/docs/zz-sub/video-panduan-operasional-v9.8.7.vtt'), (Branding::basePath() . '/docs/video-panduan-operasional-v9.8.7.VTT'), (Branding::basePath() . '/docs/video-panduan-operasional-v2.0.0.vtt')] as $other) {
        $r = $get($other);
        TestAssert::same(404, $r['status'], "Other vtt names stay hidden: {$other}");
        TestAssert::same($vttMissing['body'], $r['body'], "Other vtt names give the identical 404 body: {$other}");
        TestAssert::same(404, $get($other, ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], "Admin does not get other vtt files: {$other}");
    }

    // -----------------------------------------------------------------------------------------------------
    // 2. Everything else is hidden from anonymous callers, with an identical 404
    // -----------------------------------------------------------------------------------------------------
    $missing = $get((Branding::basePath() . '/docs/zz-does-not-exist.md'));
    TestAssert::same(404, $missing['status'], 'Baseline: a missing document is 404');

    foreach ([
        (Branding::basePath() . '/docs/threat-model-privacy.md'),
        (Branding::basePath() . '/docs/postgresql-rls-design.md'),
        (Branding::basePath() . '/docs/operations-runbook.md'),
        (Branding::basePath() . '/docs/panduan-sistem-lengkap.md'),
        (Branding::basePath() . '/docs/sop-pengelolaan-tautan.md'),
        (Branding::basePath() . '/docs/zz-internal-check.md'),
        (Branding::basePath() . '/docs/zz-internal-check.html'),
        (Branding::basePath() . '/docs/sop-preview-page-1.png'),
        (Branding::basePath() . '/docs/screenshots/UI-001-login.png'),
        (Branding::basePath() . '/docs/adr/0009-link-creator-ownership-scope.md'),
        (Branding::basePath() . '/docs/adr/README.md'),
        (Branding::basePath() . '/docs/api/openapi.yaml'),
        (Branding::basePath() . '/docs/zz-sub/sop-pengelolaan-tautan.pdf'),
        (Branding::basePath() . '/docs/zz-sub/video-operasional.html'),
        // lookalike names are not on the allowlist
        (Branding::basePath() . '/docs/panduan-sistem-lengkap-v1.pdf.md'),
        (Branding::basePath() . '/docs/sop-pengelolaan-tautan-v1.1.0.pdf.md'),
        (Branding::basePath() . '/docs/sop-pengelolaan-tautan-v1.1.0.html.txt'),
        (Branding::basePath() . '/docs/panduan-sistem-lengkap-v1.1.pdf'),
        (Branding::basePath() . '/docs/SOP-PENGELOLAAN-TAUTAN.PDF'),
        (Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf%0A'),
        (Branding::basePath() . '/docs/video-operasional.mp4'),
        (Branding::basePath() . '/docs/video-panduan-operasional.mp4'),
        (Branding::basePath() . '/docs/foo.mp4'),
        (Branding::basePath() . '/docs/video-panduan-operasional-v1.mp4'),
        (Branding::basePath() . '/docs/video-panduan-operasional-v1.5.3.mp4.txt'),
        (Branding::basePath() . '/docs/zz-sub/video-panduan-operasional-v1.5.3.mp4'),
        (Branding::basePath() . '/docs/sub/video-panduan-operasional-v1.5.3.mp4'),
        (Branding::basePath() . '/docs/VIDEO-PANDUAN-OPERASIONAL-V1.5.3.MP4'),
        (Branding::basePath() . '/docs/video-panduan-operasional-v1.5.3.mp4%0A'),
        (Branding::basePath() . '/docs/..%2fvideo-panduan-operasional-v1.5.3.mp4'),
        (Branding::basePath() . '/docs/zz-sub/../foo.mp4'),
        (Branding::basePath() . '/docs/zz-sub/..\\video-panduan-operasional-v1.5.3.mp4'),
    ] as $path) {
        $r = $get($path);
        TestAssert::same(404, $r['status'], "Anonymous caller gets 404 for non-public document: {$path}");
        TestAssert::same($missing['body'], $r['body'], "Anonymous 404 body is identical to a missing file: {$path}");
        TestAssert::same($missing['headers'], $r['headers'], "Anonymous 404 headers are identical to a missing file: {$path}");
    }

    // Other docs paths that exist or not give an indistinguishable answer, and nothing leaks into the body.
    $internal = $get((Branding::basePath() . '/docs/zz-internal-check.md'));
    TestAssert::true(!str_contains($internal['body'], '# internal'), 'Anonymous 404 does not carry the document body');

    // Traversal and encoded variants stay unreachable (confinement is unchanged), with and without credentials.
    foreach ([
        (Branding::basePath() . '/docs/../composer.json'),
        (Branding::basePath() . '/docs/../.env'),
        (Branding::basePath() . '/docs/%2e%2e/composer.json'),
        (Branding::basePath() . '/docs/..%2fcomposer.json'),
        (Branding::basePath() . '/docs/..\\composer.json'),
        (Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf/../../composer.json'),
        (Branding::basePath() . '/docs/zz-sub/../zz-internal-check.md'),
        (Branding::basePath() . '/docs/not-a-doc.php'),
    ] as $evil) {
        $r = $get($evil);
        TestAssert::true(!in_array($r['status'], [200, 206], true), "Traversal not served anonymously: {$evil} (got {$r['status']})");
        $r2 = $get($evil, ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
        TestAssert::true(
            !in_array($r2['status'], [200, 206], true) && !str_contains($r2['body'], 'DB_PASSWORD') && !str_contains($r2['body'], '<?php'),
            "Traversal not served to an authenticated caller either: {$evil} (got {$r2['status']})"
        );
    }

    // -----------------------------------------------------------------------------------------------------
    // 3. Production: the X-Actor-Id test header unlocks nothing; only a real MFA-verified session does
    // -----------------------------------------------------------------------------------------------------
    putenv('APP_ENV=production');
    try {
        $spoof = $get((Branding::basePath() . '/docs/zz-internal-check.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
        TestAssert::same(404, $spoof['status'], 'Production: X-Actor-Id without a session does not unlock an internal document');
        TestAssert::same($missing['body'], $spoof['body'], 'Production: spoofed header gets the generic 404 body');
        TestAssert::same(404, $get((Branding::basePath() . '/docs/adr/README.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Production: X-Actor-Id does not unlock adr/*');
        TestAssert::same(404, $get((Branding::basePath() . '/docs/zz-internal-check.md'), ['Cookie' => 'aw_session=' . str_repeat('a', 48)])['status'], 'Production: forged session cookie does not unlock');
        TestAssert::same(404, $get((Branding::basePath() . '/docs/zz-internal-check.md'), ['Cookie' => 'aw_session=' . str_repeat('a', 48), 'X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Production: forged cookie plus header does not unlock');
        TestAssert::same(200, $get((Branding::basePath() . '/docs/sop-pengelolaan-tautan.pdf'))['status'], 'Production: public SOP stays public');
        TestAssert::same(200, $get((Branding::basePath() . '/docs/video-operasional.html'))['status'], 'Production: public video page stays public');
    } finally {
        putenv('APP_ENV=testing');
    }

    // -----------------------------------------------------------------------------------------------------
    // 4. Authenticated admin keeps access to internal documents (and gets noindex)
    // -----------------------------------------------------------------------------------------------------
    $viaHeader = $get((Branding::basePath() . '/docs/zz-internal-check.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
    TestAssert::same(200, $viaHeader['status'], 'Non-production: actor header reaches an internal .md');
    TestAssert::same('# internal', $viaHeader['body'], 'Authenticated body is the document');
    TestAssert::contains('text/markdown', $mime($viaHeader), 'Internal .md content type');
    TestAssert::same('noindex', (string) ($viaHeader['headers']['X-Robots-Tag'] ?? ''), 'Non-public response carries X-Robots-Tag: noindex');
    TestAssert::contains('no-store', (string) $viaHeader['headers']['Cache-Control'], 'Non-public response keeps no-store');
    TestAssert::same('nosniff', (string) $viaHeader['headers']['X-Content-Type-Options'], 'Non-public response keeps nosniff');
    TestAssert::same(200, $get((Branding::basePath() . '/docs/zz-internal-check.html'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Authenticated: internal .html');
    TestAssert::same(200, $get((Branding::basePath() . '/docs/screenshots/UI-001-login.png'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Authenticated: screenshot png');
    TestAssert::same(200, $get((Branding::basePath() . '/docs/adr/0009-link-creator-ownership-scope.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Authenticated: adr/* document');
    TestAssert::same(200, $get((Branding::basePath() . '/docs/zz-sub/sop-pengelolaan-tautan.pdf'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER])['status'], 'Authenticated: sub-directory file with a public-looking name');
    $authMissing = $get((Branding::basePath() . '/docs/zz-does-not-exist.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
    TestAssert::same(404, $authMissing['status'], 'Authenticated: a missing document is still 404');

    // Real MFA-verified session cookie, also in production mode.
    $auth = IdentityService::authenticate(
        'owner@ahliweb.com',
        'OwnerAhliweb#2026!',
        Totp::codeAt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', time())
    );
    $cookieHdr = ['Cookie' => 'aw_session=' . $auth['session_id']];
    TestAssert::same(200, $get((Branding::basePath() . '/docs/zz-internal-check.md'), $cookieHdr)['status'], 'Session cookie reaches an internal .md');
    putenv('APP_ENV=production');
    try {
        TestAssert::same(200, $get((Branding::basePath() . '/docs/zz-internal-check.md'), $cookieHdr)['status'], 'Production: MFA-verified session cookie reaches an internal .md');
        TestAssert::same(200, $get((Branding::basePath() . '/docs/operations-runbook.md'), $cookieHdr)['status'], 'Production: session reaches the runbook');
    } finally {
        putenv('APP_ENV=testing');
    }

    // After logout the revoked session is just another anonymous caller.
    $out = Kernel::handle('POST', (Branding::basePath() . '/admin/logout'), $cookieHdr);
    TestAssert::same(303, $out['status'], 'Logout redirects');
    $after = $get((Branding::basePath() . '/docs/zz-internal-check.md'), $cookieHdr);
    TestAssert::same(404, $after['status'], 'Revoked session no longer reaches internal documents');
    TestAssert::same($missing['body'], $after['body'], 'Revoked session gets the generic 404 body');
} finally {
    foreach (array_keys($fixtures) as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($docsDir . '/zz-sub')) {
        rmdir($docsDir . '/zz-sub');
    }
    putenv('APP_ENV=testing');
}

echo "    [PASS] 16_docs_route_access_smoke.php (" . TestAssert::$assertions . " assertions)\n";
