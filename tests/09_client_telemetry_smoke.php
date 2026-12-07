<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Analytics\ClientTelemetry;
use App\Domain\Analytics\UserAgentParser;
use App\Domain\Links\LinkLifecycleService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

echo "==> [09] Running Client Telemetry (edge geo precedence, interstitial, screen resolution, device location, map)...\n";

$envKeys = ['ANALYTICS_RAW_EVENTS_ENABLED', 'ANALYTICS_CLIENT_SCREEN_ENABLED', 'ANALYTICS_CLIENT_LOCATION_ENABLED', 'TRUST_EDGE_GEO_HEADERS', 'TRUSTED_PROXIES'];
$saved = [];
foreach ($envKeys as $k) {
    $saved[$k] = getenv($k);
}
$restoreAll = static function () use ($saved): void {
    foreach ($saved as $k => $v) {
        $v === false ? putenv($k) : putenv("{$k}={$v}");
    }
};
$_SERVER['REMOTE_ADDR'] = '198.51.100.77'; // already the visitor (nginx real_ip), NOT a trusted proxy

// ---------------------------------------------------------------------------------------------------------
// 1. Normalisation helpers
// ---------------------------------------------------------------------------------------------------------
TestAssert::same('1920x1080', ClientTelemetry::normalizeScreen(1920, 1080), 'Screen WxH');
TestAssert::same('1366x768 @2x', ClientTelemetry::normalizeScreen('1366', '768', 2), 'Screen with DPR');
TestAssert::same('1080x2400 @2.6x', ClientTelemetry::normalizeScreen(1080, 2400, 2.625), 'DPR rounded to one decimal');
TestAssert::same(null, ClientTelemetry::normalizeScreen(10, 10), 'Implausibly small screen rejected');
TestAssert::same(null, ClientTelemetry::normalizeScreen('abc', 1080), 'Non-numeric screen rejected');
TestAssert::same(null, ClientTelemetry::normalizeScreen(99999, 1080), 'Implausibly large screen rejected');
TestAssert::same([-2.68, 111.63], ClientTelemetry::normalizeCoords(-2.68331, 111.62514), 'Coordinates rounded to 2 decimals (~1 km)');
TestAssert::same(null, ClientTelemetry::normalizeCoords(123, 10), 'Latitude out of range rejected');
TestAssert::same(null, ClientTelemetry::normalizeCoords(10, 200), 'Longitude out of range rejected');
TestAssert::same(null, ClientTelemetry::normalizeCoords('x', 'y'), 'Non-numeric coordinates rejected');

// ---------------------------------------------------------------------------------------------------------
// 2. Capability token
// ---------------------------------------------------------------------------------------------------------
putenv('APP_KEY=base64:' . base64_encode(random_bytes(32)));
$rowId = UuidV7::generate();
$tok = ClientTelemetry::issueToken($rowId);
TestAssert::same($rowId, ClientTelemetry::verifyToken($tok), 'Valid token resolves to its row id');
TestAssert::same(null, ClientTelemetry::verifyToken($tok . 'x'), 'Tampered signature rejected');
TestAssert::same(null, ClientTelemetry::verifyToken('garbage'), 'Malformed token rejected');
TestAssert::same(null, ClientTelemetry::verifyToken($tok, time() + 100000), 'Expired token rejected');
[$p, $sig] = explode('.', $tok);
$forgedPayload = rtrim(strtr(base64_encode(UuidV7::generate() . '|' . (time() + 600)), '+/', '-_'), '=');
TestAssert::same(null, ClientTelemetry::verifyToken($forgedPayload . '.' . $sig), 'Token cannot be re-pointed to another row');

// ---------------------------------------------------------------------------------------------------------
// 3. Edge geo headers: ignored by default, believed with TRUST_EDGE_GEO_HEADERS, always validated
// ---------------------------------------------------------------------------------------------------------
$geoHdr = [
    'User-Agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36',
    'CF-IPCountry' => 'ID',
    'CF-IPCity' => 'Jakarta%20Selatan',
    'CF-Region' => 'Jakarta',
    'CF-IPLatitude' => '-2.68330',
    'CF-IPLongitude' => '111.62500',
];
putenv('TRUSTED_PROXIES');
putenv('TRUST_EDGE_GEO_HEADERS');
$off = UserAgentParser::parse($geoHdr);
TestAssert::same('Unknown', $off['country'], 'Edge geo ignored when neither a trusted peer nor TRUST_EDGE_GEO_HEADERS');
TestAssert::same('none', $off['location_source'], 'Source is none without edge geo');

putenv('TRUST_EDGE_GEO_HEADERS=true');
$on = UserAgentParser::parse($geoHdr);
TestAssert::same('Indonesia', $on['country'], 'Country resolved from CF-IPCountry');
TestAssert::same('Jakarta Selatan', $on['city'], 'City URL-decoded');
TestAssert::same(-2.6833, $on['latitude'], 'Edge latitude accepted');
TestAssert::same('edge', $on['location_source'], 'Edge geo marked as edge');

$bad = UserAgentParser::parse(array_merge($geoHdr, ['CF-IPCountry' => 'XX', 'CF-IPLatitude' => '999', 'CF-IPCity' => "Evil\x00\x1FTown"]));
TestAssert::same('Unknown', $bad['country'], 'Unknown country code XX discarded');
TestAssert::same(null, $bad['latitude'], 'Out-of-range edge latitude discarded');
TestAssert::same('EvilTown', $bad['city'], 'Control characters stripped from city');
$tor = UserAgentParser::parse(array_merge($geoHdr, ['CF-IPCountry' => 'T1']));
TestAssert::same('Unknown', $tor['country'], 'Tor pseudo-country T1 discarded');

// ---------------------------------------------------------------------------------------------------------
// 4. Interstitial + beacon, end to end
// ---------------------------------------------------------------------------------------------------------
Migrator::resetAllData();
putenv('ANALYTICS_RAW_EVENTS_ENABLED=true');
putenv('ANALYTICS_CLIENT_SCREEN_ENABLED=true');
putenv('ANALYTICS_CLIENT_LOCATION_ENABLED=true');
putenv('TRUST_EDGE_GEO_HEADERS=true');

$draft = LinkLifecycleService::createDraft(
    actorId: Migrator::USER_PLATFORM_OWNER,
    unitId: Migrator::UNIT_DIV_MARKETING,
    rawSlug: 'uji-telemetri',
    title: 'Uji telemetri klien',
    destinationUrl: 'https://ahliweb.com/uji'
);
LinkLifecycleService::approveAndPublish(Migrator::USER_SECURITY_APPROVER, (string) $draft['id']);
$linkId = (string) $draft['id'];
$sys = RlsContext::systemGlobal();
$rows = static fn (): array => $sys->run(static fn (PDO $db): array => $db->query('SELECT id, screen_resolution, latitude, longitude, location_source, city FROM shortlink.link_access_logs ORDER BY occurred_at')->fetchAll(PDO::FETCH_ASSOC));

$browser = array_merge($geoHdr, ['Accept' => 'text/html,application/xhtml+xml', 'Sec-Fetch-Dest' => 'document']);
$page = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), $browser);
TestAssert::same(200, $page['status'], 'Human browser gets the interstitial (200), not a 302');
TestAssert::true(!isset($page['headers']['Location']), 'Interstitial has no Location header');
TestAssert::contains((Branding::basePath() . '/api/v1/telemetry/beacon'), $page['body'], 'Interstitial wires the beacon endpoint');
TestAssert::contains('https:\/\/ahliweb.com\/uji', str_replace('/', '\/', $page['body']), 'Interstitial carries the validated destination');
TestAssert::contains('<noscript><meta http-equiv="refresh"', $page['body'], 'No-JS fallback redirects immediately');
TestAssert::contains('hanya jika Anda mengizinkan', $page['body'], 'Visitor is told about the optional location prompt');
preg_match('/tok = "([^"]+)"/', $page['body'], $m);
TestAssert::true(isset($m[1]), 'Page embeds a capability token');
$token = $m[1] ?? '';
$stored = $rows();
TestAssert::same(1, count($stored), 'One access-log row recorded for the visit');
TestAssert::same('edge', $stored[0]['location_source'], 'Row starts with edge location');
TestAssert::same(null, $stored[0]['screen_resolution'], 'Screen resolution empty until the beacon arrives');

// Non-browser clients keep the plain, instant 302
$curl = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), array_merge($geoHdr, ['User-Agent' => 'curl/8.5.0', 'Accept' => '*/*']));
TestAssert::same(302, $curl['status'], 'curl (Accept */*) keeps the instant 302');
$bot = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Accept' => 'text/html']);
TestAssert::same(302, $bot['status'], 'Crawler keeps the 302 so link previews still work');
$prefetch = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), array_merge($browser, ['Sec-Purpose' => 'prefetch']));
TestAssert::same(302, $prefetch['status'], 'Browser prefetch keeps the 302');

// Beacon: screen first
$b1 = Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token, 'sw' => 1920, 'sh' => 1080, 'dpr' => 2]);
TestAssert::same(204, $b1['status'], 'Beacon with screen accepted (204)');
$r = $rows()[0];
TestAssert::same('1920x1080 @2x', $r['screen_resolution'], 'Screen resolution stored');
TestAssert::same('edge', $r['location_source'], 'Screen-only beacon does not change location source');

// Beacon: consented device location overrides the edge/IP coordinates, rounded to ~1 km
$b2 = Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token, 'lat' => -2.683311, 'lon' => 111.625149]);
TestAssert::same(204, $b2['status'], 'Beacon with device location accepted');
$r = $rows()[0];
TestAssert::same('device', $r['location_source'], 'Device location takes precedence over IP/edge location');
TestAssert::same(-2.68, (float) $r['latitude'], 'Stored latitude rounded to 2 decimals');
TestAssert::same(111.63, (float) $r['longitude'], 'Stored longitude rounded to 2 decimals');

// Set-once: replays cannot rewrite the row
Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token, 'sw' => 800, 'sh' => 600, 'lat' => 10.5, 'lon' => 20.5]);
$r = $rows()[0];
TestAssert::same('1920x1080 @2x', $r['screen_resolution'], 'Screen resolution is set once');
TestAssert::same(-2.68, (float) $r['latitude'], 'Device location is set once');

// Rejections
TestAssert::same(403, Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token . 'x', 'sw' => 1280, 'sh' => 720])['status'], 'Forged token -> 403');
TestAssert::same(403, Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['sw' => 1280, 'sh' => 720])['status'], 'Missing token -> 403');
TestAssert::same(400, Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token, 'lat' => 999, 'lon' => 5])['status'], 'Out-of-range coordinates -> 400');
TestAssert::same(400, Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $token])['status'], 'Empty beacon -> 400');
$other = ClientTelemetry::issueToken(UuidV7::generate());
$beaconOther = Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => $other, 'sw' => 1280, 'sh' => 720]);
TestAssert::same(204, $beaconOther['status'], 'Well-formed token for a non-existent row is a harmless no-op');
TestAssert::same(0, count(array_filter($rows(), static fn (array $x): bool => $x['screen_resolution'] === '1280x720')), 'No existing row was touched by an unrelated token');

// Database function: rows older than 15 minutes cannot be enriched, even with a valid token
$oldId = UuidV7::generate();
$sys->run(static function (PDO $db) use ($oldId, $linkId): void {
    $db->prepare("INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, ip_address) VALUES (:id, :l, now() - interval '30 minutes', '192.0.2.0')")
       ->execute([':id' => $oldId, ':l' => $linkId]);
});
$bOld = Kernel::handle('POST', (Branding::basePath() . '/api/v1/telemetry/beacon'), [], [], ['t' => ClientTelemetry::issueToken($oldId), 'sw' => 1280, 'sh' => 720]);
TestAssert::same(204, $bOld['status'], 'Beacon for an old row is accepted but ignored');
$oldRow = $sys->run(static fn (PDO $db): array => $db->query("SELECT screen_resolution FROM shortlink.link_access_logs WHERE id = '{$oldId}'")->fetch(PDO::FETCH_ASSOC));
TestAssert::same(null, $oldRow['screen_resolution'], 'Rows older than 15 minutes are immutable');

// Flags: location prompt only when its own flag is on; everything off -> plain 302
putenv('ANALYTICS_CLIENT_LOCATION_ENABLED=false');
$screenOnly = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), $browser);
TestAssert::same(200, $screenOnly['status'], 'Screen-only mode still uses the interstitial');
TestAssert::true(!str_contains($screenOnly['body'], 'hanya jika Anda mengizinkan'), 'No location wording when location is disabled');
TestAssert::contains('wantLoc = false', $screenOnly['body'], 'Location prompt disabled in page script');
putenv('ANALYTICS_CLIENT_SCREEN_ENABLED=false');
$allOff = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), $browser);
TestAssert::same(302, $allOff['status'], 'All client telemetry flags off -> instant 302 (default behaviour)');
putenv('ANALYTICS_CLIENT_SCREEN_ENABLED=true');
putenv('ANALYTICS_CLIENT_LOCATION_ENABLED=true');
putenv('ANALYTICS_RAW_EVENTS_ENABLED=false');
$rawOff = Kernel::handle('GET', (Branding::basePath() . '/uji-telemetri'), $browser);
TestAssert::same(302, $rawOff['status'], 'Raw telemetry disabled -> no interstitial regardless of client flags');
putenv('ANALYTICS_RAW_EVENTS_ENABLED=true');

// ---------------------------------------------------------------------------------------------------------
// 5. Admin detail page: Resolusi Layar column, device-location marker and map links with fallbacks
// ---------------------------------------------------------------------------------------------------------
$sys->run(static function (PDO $db) use ($linkId): void {
    $ins = $db->prepare("INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, ip_address, country, city, region, os, browser, device_type, device_model, location_source)
        VALUES (:id, :l, now(), '203.0.113.0', :country, :city, :region, 'Linux', 'Chrome', 'Desktop', 'PC', :src)");
    $ins->execute([':id' => UuidV7::generate(), ':l' => $linkId, ':country' => 'Indonesia', ':city' => 'Bandung', ':region' => 'Jawa Barat', ':src' => 'edge']);
    $ins->execute([':id' => UuidV7::generate(), ':l' => $linkId, ':country' => 'Singapura', ':city' => 'Unknown', ':region' => 'Unknown', ':src' => 'edge']);
    $ins->execute([':id' => UuidV7::generate(), ':l' => $linkId, ':country' => 'Unknown', ':city' => 'Unknown', ':region' => 'Unknown', ':src' => 'none']);
});
$detail = Kernel::handle('GET', Branding::basePath() . "/admin/links/{$linkId}/analytics", ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $detail['status'], 'Analytics detail page renders');
TestAssert::contains('Resolusi Layar', $detail['body'], 'Resolusi Layar column header present');
TestAssert::contains('1920x1080 @2x', $detail['body'], 'Stored screen resolution rendered');
TestAssert::contains('Lokasi perangkat (±1 km)', $detail['body'], 'Device-location marker rendered');
TestAssert::contains('maps?q=-2.680000,111.630000', $detail['body'], 'Map link uses the device coordinates');
TestAssert::contains('maps/search/?api=1&amp;query=Bandung%2C%20Jawa%20Barat%2C%20Indonesia', $detail['body'], 'City-only row gets a map search link (no fabricated coordinates)');
TestAssert::contains('Lihat peta negara', $detail['body'], 'Country-only row gets a country map link');

// Field with a double quote: RFC 4180 doubles it inside an enclosed field (PHP 8.4+ fputcsv deprecation guard)
$sys->run(static function (PDO $db) use ($linkId): void {
    $ins = $db->prepare("INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, ip_address, country, city, region, os, browser, device_type, device_model, location_source)
        VALUES (:id, :l, now(), '203.0.113.1', 'Indonesia', :city, 'Jawa Barat', 'Linux', 'Chrome', 'Desktop', 'PC', 'none')");
    $ins->execute([':id' => UuidV7::generate(), ':l' => $linkId, ':city' => 'Kota "Uji"']);
});

// Any fputcsv deprecation raised while exporting is recorded (and swallowed) so it cannot leak into the suite output
$fputcsvDeprecations = 0;
set_error_handler(static function (int $errno, string $errstr) use (&$fputcsvDeprecations): bool {
    if (($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) && str_contains($errstr, 'fputcsv')) {
        $fputcsvDeprecations++;
        return true;
    }
    return false;
});
$csv = Kernel::handle('GET', Branding::basePath() . "/admin/links/{$linkId}/analytics", ['X-Actor-Id' => Migrator::USER_PLATFORM_OWNER], ['export' => 'csv']);
restore_error_handler();
TestAssert::same(0, $fputcsvDeprecations, 'CSV export raises no fputcsv deprecation (PHP 8.4+)');
TestAssert::contains('"Kota ""Uji"""', $csv['body'], 'CSV field with a double quote is enclosed and the quote doubled (RFC 4180)');
TestAssert::same(200, $csv['status'], 'CSV export renders');
TestAssert::contains('Resolusi Layar', $csv['body'], 'CSV export includes the Resolusi Layar column');
TestAssert::contains('1920x1080 @2x', $csv['body'], 'CSV export includes the stored resolution');
TestAssert::contains('device', $csv['body'], 'CSV export includes the location source');
TestAssert::contains('maps/search/?api=1&query=', $csv['body'], 'CSV map link falls back to a place search');

$restoreAll();
echo '    [PASS] Client telemetry suite (' . TestAssert::$assertions . " assertions)\n";
