<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Analytics\AccessLogRecorder;
use App\Domain\Analytics\UserAgentParser;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Ops\OpsAndSecurityService;
use App\Domain\Resolver\ResolveSlug;
use App\Http\Kernel;
use App\Support\GovCaptcha;
use App\Support\PostgreSql;
use App\Support\TemporaryPassword;
use App\Support\UuidV7;
use Tests\TestAssert;

echo "==> [08] Running Security Hardening Regression Tests v1.1.1 (path traversal, IP trust, privacy gate, CAPTCHA, owner flag)...\n";

$restore = static function (string $key, string|false $value): void {
    $value === false ? putenv($key) : putenv("{$key}={$value}");
};

// ---------------------------------------------------------------------------------------------------------
// 1. Static assets & docs must never serve files outside their roots
// ---------------------------------------------------------------------------------------------------------
$ok = Kernel::handle('GET', (Branding::basePath() . '/assets/images/brand-logo.png'));
TestAssert::same(200, $ok['status'], 'Legit asset is served');
TestAssert::contains('image/png', (string) $ok['headers']['Content-Type'], 'Legit asset has image/png');

// File names that contain 'x' and '0' (and sub-directories) must still be servable: guards against an over-broad filter.
$root = dirname(__DIR__);
$tmpDir = $root . '/public/assets/zz-test';
@mkdir($tmpDir, 0755, true);
file_put_contents($tmpDir . '/index-x0.css', 'body{}');
$legit = Kernel::handle('GET', (Branding::basePath() . '/assets/zz-test/index-x0.css'));
TestAssert::same(200, $legit['status'], 'Asset whose name contains x/0 inside a sub-directory is served');
unlink($tmpDir . '/index-x0.css');
rmdir($tmpDir);

foreach ([
    (Branding::basePath() . '/assets/../.env'),
    (Branding::basePath() . '/assets/../composer.json'),
    (Branding::basePath() . '/assets/../config/database.php'),
    (Branding::basePath() . '/assets/../../etc/passwd'),
    (Branding::basePath() . '/assets/images/../../../artisan'),
    (Branding::basePath() . '/assets/%2e%2e/.env'),
    (Branding::basePath() . '/assets/..%2f.env'),
    (Branding::basePath() . '/assets/images\\..\\..\\.env'),
    (Branding::basePath() . '/assets/images/brand-logo.png%00.php'),
    (Branding::basePath() . '/assets/not-allowed.php'),
    (Branding::basePath() . '/assets/'),
    (Branding::basePath() . '/docs/../composer.json'),
    (Branding::basePath() . '/docs/../.env'),
    (Branding::basePath() . '/docs/../config/database.php'),
    (Branding::basePath() . '/docs/../../etc/passwd'),
    (Branding::basePath() . '/docs/%2e%2e/composer.json'),
    (Branding::basePath() . '/docs/..\\composer.json'),
    (Branding::basePath() . '/docs/not-a-doc.php'),
] as $evil) {
    $r = Kernel::handle('GET', $evil);
    TestAssert::true(!in_array($r['status'], [200, 206], true), "Traversal/disallowed path not served: {$evil} (got {$r['status']})");
    TestAssert::true(
        !str_contains($r['body'], 'DB_PASSWORD') && !str_contains($r['body'], '"name": "ahliweb') && !str_contains($r['body'], '<?php'),
        "No source/secret leaked: {$evil}"
    );
}

// The documented SOP download route keeps working for real documents under docs roots. Non-allowlisted documents
// are admin-only since THR-023 (public allowlist and anonymous 404 are covered by suite 16).
@mkdir($root . '/docs', 0755, true);
file_put_contents($root . '/docs/zz-route-check.md', '# route check');
$doc = Kernel::handle('GET', (Branding::basePath() . '/docs/zz-route-check.md'), ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $doc['status'], 'Legit document below the docs root is served to an authenticated admin');
TestAssert::contains('no-store', (string) $doc['headers']['Cache-Control'], 'Documents keep no-store caching');
unlink($root . '/docs/zz-route-check.md');

// ---------------------------------------------------------------------------------------------------------
// 2. Client IP: forwarding headers are ignored unless the immediate peer is a trusted proxy
// ---------------------------------------------------------------------------------------------------------
$prevProxies = getenv('TRUSTED_PROXIES');
$prevRemote = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';

putenv('TRUSTED_PROXIES');
$spoof = ['CF-Connecting-IP' => '203.0.113.9', 'X-Forwarded-For' => '203.0.113.10', 'X-Real-IP' => '203.0.113.11'];
TestAssert::same('198.51.100.7', UserAgentParser::clientIp($spoof), 'No trusted proxies: spoofed headers ignored');

putenv('TRUSTED_PROXIES=192.0.2.0/24');
TestAssert::same('198.51.100.7', UserAgentParser::clientIp($spoof), 'Peer outside trusted CIDR: spoofed headers ignored');

putenv('TRUSTED_PROXIES=198.51.100.0/24');
TestAssert::same('203.0.113.9', UserAgentParser::clientIp($spoof), 'Trusted peer: CF-Connecting-IP honoured');
TestAssert::same('203.0.113.10', UserAgentParser::clientIp(['X-Forwarded-For' => '6.6.6.6, 203.0.113.10, 198.51.100.200']), 'XFF walked right-to-left skipping our proxies');
TestAssert::same('198.51.100.7', UserAgentParser::clientIp(['X-Forwarded-For' => 'not-an-ip']), 'Garbage XFF falls back to peer');
TestAssert::true(UserAgentParser::ipInCidrs('192.168.1.130', ['192.168.1.128/25']), 'CIDR /25 match');
TestAssert::true(!UserAgentParser::ipInCidrs('192.168.1.127', ['192.168.1.128/25']), 'CIDR /25 non-match');
TestAssert::true(UserAgentParser::ipInCidrs('2001:db8::1', ['2001:db8::/32']), 'IPv6 CIDR match');
TestAssert::true(!UserAgentParser::ipInCidrs('10.0.0.1', ['2001:db8::/32']), 'Family mismatch never matches');

// The login throttle must key on the real peer: rotating a forged header must NOT evade the per-IP lockout.
putenv('TRUSTED_PROXIES');
$_SERVER['REMOTE_ADDR'] = '198.51.100.99';
putenv('THROTTLE_STORAGE_DIR=' . sys_get_temp_dir() . '/aw-throttle-' . bin2hex(random_bytes(4)));
Migrator::resetAllData();
$locked = false;
for ($i = 1; $i <= 7; $i++) {
    $res = Kernel::handle('POST', (Branding::basePath() . '/admin/login'), ['CF-Connecting-IP' => "203.0.113.{$i}"], [], ['email' => "victim{$i}@example.org", 'password' => 'x', 'totp' => '000000']);
    if ($res['status'] === 429) {
        $locked = true;
        break;
    }
}
TestAssert::true($locked, 'Per-IP lockout engages even when each attempt forges a different CF-Connecting-IP and uses a different e-mail');

$restore('TRUSTED_PROXIES', $prevProxies);
putenv('THROTTLE_STORAGE_DIR');
if ($prevRemote === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $prevRemote;
}

// ---------------------------------------------------------------------------------------------------------
// 3. CAPTCHA: no fallback key, answer never exposed
// ---------------------------------------------------------------------------------------------------------
$prevKey = getenv('APP_KEY');
putenv('APP_KEY');
TestAssert::throws(static fn () => GovCaptcha::generate(), 'APP_KEY', 'CAPTCHA refuses to sign without APP_KEY');
putenv('APP_KEY=short');
TestAssert::throws(static fn () => GovCaptcha::generate(), 'APP_KEY', 'CAPTCHA refuses a weak APP_KEY');
$restore('APP_KEY', $prevKey);
$c = GovCaptcha::generate();
$payload = (string) base64_decode(strtr(explode('.', $c['token'])[0], '-_', '+/'));
TestAssert::true(!str_contains($payload, '"ans"'), 'Token payload carries no plaintext answer');

// ---------------------------------------------------------------------------------------------------------
// 4. Temporary passwords
// ---------------------------------------------------------------------------------------------------------
$pw1 = TemporaryPassword::generate();
TestAssert::true(strlen($pw1) >= 24 && $pw1 !== TemporaryPassword::generate(), 'Temporary passwords are long and unique');

// ---------------------------------------------------------------------------------------------------------
// 5. Privacy: telemetry is opt-in, truncated, origin-only referer, unit-scoped RLS, retention purge
// ---------------------------------------------------------------------------------------------------------
TestAssert::same('203.0.113.0', AccessLogRecorder::truncateIp('203.0.113.77'), 'IPv4 truncated to /24');
TestAssert::same('2001:db8:1::', AccessLogRecorder::truncateIp('2001:db8:1:2:3:4:5:6'), 'IPv6 truncated to /48');
TestAssert::same('https://ref.example.net', AccessLogRecorder::refererOrigin('https://ref.example.net/path?token=SECRET#frag'), 'Referer path/query stripped');
TestAssert::same('', AccessLogRecorder::refererOrigin('javascript:alert(1)'), 'Non-http referer dropped');

Migrator::resetAllData();
$prevRaw = getenv('ANALYTICS_RAW_EVENTS_ENABLED');
putenv('ANALYTICS_RAW_EVENTS_ENABLED=false');
$draftT = LinkLifecycleService::createDraft(
    actorId: Migrator::USER_PLATFORM_OWNER,
    unitId: Migrator::UNIT_DIV_MARKETING,
    rawSlug: 'telemetry-check',
    title: 'Telemetry check',
    destinationUrl: 'https://ahliweb.com/telemetry'
);
LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $draftT['id']);
$hdrs = [
    'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
    'Referer' => 'https://ref.example.net/private/path?token=SECRET',
    'CF-Connecting-IP' => '203.0.113.9',
    'CF-IPCity' => 'Spoofville',
];
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
putenv('TRUSTED_PROXIES=127.0.0.1');
$sys = RlsContext::systemGlobal();
$count = static fn (): int => (int) $sys->run(static fn (\PDO $db): mixed => $db->query('SELECT count(*) FROM shortlink.link_access_logs')->fetchColumn());

ResolveSlug::resolve('GET', 'telemetry-check', $hdrs, PostgreSql::resolver());
TestAssert::same(0, $count(), 'Telemetry disabled (default): no per-visitor row stored');

putenv('ANALYTICS_RAW_EVENTS_ENABLED=true');
$resT = ResolveSlug::resolve('GET', 'telemetry-check', $hdrs, PostgreSql::resolver());
TestAssert::same(302, $resT['http_status'], 'Telemetry link resolves');
$row = $sys->run(static fn (\PDO $db): array => $db->query('SELECT ip_address, referer, city, latitude FROM shortlink.link_access_logs')->fetch(\PDO::FETCH_ASSOC));
TestAssert::same('198.51.100.0', $row['ip_address'], 'Stored IP is the truncated REAL peer, not the spoofed header');
TestAssert::same('https://ref.example.net', $row['referer'], 'Referer stored as origin only');
TestAssert::same('Unknown', $row['city'], 'Untrusted geo header ignored; no fabricated location');
TestAssert::same(null, $row['latitude'], 'No fabricated coordinates');

$other = RlsContext::forActor(Migrator::USER_PLATFORM_OWNER, [Migrator::UNIT_DIV_TECHNOLOGY], false);
TestAssert::same(0, (int) $other->run(static fn (\PDO $db): mixed => $db->query('SELECT count(*) FROM shortlink.link_access_logs')->fetchColumn()), 'Out-of-scope unit sees no telemetry (unit-scoped RLS)');
$own = RlsContext::forActor(Migrator::USER_PLATFORM_OWNER, [Migrator::UNIT_DIV_MARKETING], false);
TestAssert::same(1, (int) $own->run(static fn (\PDO $db): mixed => $db->query('SELECT count(*) FROM shortlink.link_access_logs')->fetchColumn()), 'In-scope unit sees its telemetry');
TestAssert::same(0, $own->run(static fn (\PDO $db): int => $db->exec('DELETE FROM shortlink.link_access_logs')), 'Scoped (non-global) actor cannot delete telemetry rows');

$sys->run(static function (\PDO $db) use ($draftT): void {
    $db->prepare("INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, ip_address) VALUES (:id, :l, now() - interval '400 days', '192.0.2.0')")
       ->execute([':id' => UuidV7::generate(), ':l' => $draftT['id']]);
});
$sched = OpsAndSecurityService::runBoundedSchedule();
TestAssert::same(1, $sched['access_logs_purged'], 'Scheduler purged exactly the row older than retention');
TestAssert::same(1, $count(), 'Recent telemetry survives the purge');
$restore('ANALYTICS_RAW_EVENTS_ENABLED', $prevRaw);
putenv('TRUSTED_PROXIES');
unset($_SERVER['REMOTE_ADDR']);

// ---------------------------------------------------------------------------------------------------------
// 6. Protected-owner behaviour is driven by the DB flag, not by an e-mail address; no personal data in source
// ---------------------------------------------------------------------------------------------------------
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
        $src = (string) file_get_contents($f->getPathname());
        TestAssert::true(preg_match('/[A-Za-z0-9._%+-]+@(gmail|yahoo|outlook|hotmail)\.com/i', $src) !== 1, 'No personal e-mail hard-coded in ' . $f->getFilename());
        TestAssert::true(!str_contains($src, '/home/'), 'No developer absolute path in ' . $f->getFilename());
        TestAssert::true(!str_contains($src, 'SECRET_FALLBACK'), 'No fallback secret in ' . $f->getFilename());
    }
}

echo '    [PASS] Security hardening regression suite v1.1.1 (' . TestAssert::$assertions . " assertions)\n";
