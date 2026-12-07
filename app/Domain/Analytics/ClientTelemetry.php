<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Support\PostgreSql;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Client-side visit telemetry (screen resolution + consented device location) delivered by the interstitial page.
 *
 * Privacy / security model:
 *  - Opt-in: needs ANALYTICS_RAW_EVENTS_ENABLED plus ANALYTICS_CLIENT_SCREEN_ENABLED and/or ANALYTICS_CLIENT_LOCATION_ENABLED.
 *  - The beacon is authorised by an HMAC capability token bound to ONE access-log row id (15 min TTL); it cannot touch
 *    any other row. The database function additionally limits writes to young rows and to set-once fields.
 *  - Device coordinates are rounded to 2 decimals (~1 km) before storage and override IP/proxy-derived coordinates.
 *  - Screen resolution is stored as 'WxH' (+ ' @Nx' device pixel ratio): one non-identifying string per visit.
 */
final class ClientTelemetry
{
    /** @return array<string, mixed> */
    private static function cfg(): array
    {
        /** @var array<string, mixed> $cfg */
        $cfg = require dirname(__DIR__, 3) . '/config/shortlink.php';

        return $cfg;
    }

    public static function screenEnabled(): bool
    {
        $c = self::cfg();

        return !empty($c['raw_click_events_enabled']) && !empty($c['client_telemetry_screen']);
    }

    public static function locationEnabled(): bool
    {
        $c = self::cfg();

        return !empty($c['raw_click_events_enabled']) && !empty($c['client_telemetry_location']);
    }

    public static function enabled(): bool
    {
        return self::screenEnabled() || self::locationEnabled();
    }

    /**
     * Only real, human, top-level HTML navigations get the interstitial. Bots, link-preview crawlers, API/CLI clients
     * and browser prefetches keep the plain 302 so previews and automation are never delayed.
     *
     * @param array<string, string> $headers
     */
    public static function wantsInterstitial(array $headers, int $botClass): bool
    {
        if (!self::enabled() || $botClass !== 0) {
            return false;
        }
        $h = array_change_key_case($headers, CASE_LOWER);
        if (!str_contains(strtolower((string) ($h['accept'] ?? '')), 'text/html')) {
            return false;
        }
        $purpose = strtolower((string) ($h['sec-purpose'] ?? ($h['purpose'] ?? '')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }
        $dest = strtolower((string) ($h['sec-fetch-dest'] ?? 'document'));

        return $dest === 'document';
    }

    public static function issueToken(string $logId, ?int $now = null): string
    {
        $exp = ($now ?? time()) + (int) (self::cfg()['client_telemetry_token_ttl_seconds'] ?? 900);
        $payload = self::b64($logId . '|' . $exp);

        return $payload . '.' . hash_hmac('sha256', $payload, self::secret());
    }

    /** @return string|null the access-log row id, or null when the token is malformed, forged or expired */
    public static function verifyToken(string $token, ?int $now = null): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || strlen($token) > 256) {
            return null;
        }
        if (!hash_equals(hash_hmac('sha256', $parts[0], self::secret()), $parts[1])) {
            return null;
        }
        $raw = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($raw === false || substr_count($raw, '|') !== 1) {
            return null;
        }
        [$id, $exp] = explode('|', $raw);
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) || (int) $exp < ($now ?? time())) {
            return null;
        }

        return $id;
    }

    /**
     * 'WxH' or 'WxH @Nx' from raw client values; null when implausible (never trusted blindly).
     */
    public static function normalizeScreen(mixed $w, mixed $h, mixed $dpr = null): ?string
    {
        if (!is_numeric($w) || !is_numeric($h)) {
            return null;
        }
        $wi = (int) round((float) $w);
        $hi = (int) round((float) $h);
        if ($wi < 200 || $wi > 20000 || $hi < 200 || $hi > 20000) {
            return null;
        }
        $out = $wi . 'x' . $hi;
        if (is_numeric($dpr)) {
            $d = round((float) $dpr, 1);
            if ($d > 1.0 && $d <= 9.0) {
                $out .= ' @' . rtrim(rtrim(number_format($d, 1, '.', ''), '0'), '.') . 'x';
            }
        }

        return $out;
    }

    /**
     * Valid WGS84 pair rounded to 2 decimals (~1 km); null when missing/out of range.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function normalizeCoords(mixed $lat, mixed $lon): ?array
    {
        if (!is_numeric($lat) || !is_numeric($lon)) {
            return null;
        }
        $la = (float) $lat;
        $lo = (float) $lon;
        if (!is_finite($la) || !is_finite($lo) || $la < -90 || $la > 90 || $lo < -180 || $lo > 180) {
            return null;
        }

        return [round($la, 2), round($lo, 2)];
    }

    /**
     * Validates the beacon JSON and applies it through the narrow DB function.
     *
     * @param array<string, mixed> $body
     * @return array{status: int, applied: bool}
     */
    public static function applyBeacon(array $body, ?PDO $pdo = null): array
    {
        $logId = self::verifyToken((string) ($body['t'] ?? ''));
        if ($logId === null) {
            return ['status' => 403, 'applied' => false];
        }
        $screen = self::screenEnabled() ? self::normalizeScreen($body['sw'] ?? null, $body['sh'] ?? null, $body['dpr'] ?? null) : null;
        $coords = self::locationEnabled() ? self::normalizeCoords($body['lat'] ?? null, $body['lon'] ?? null) : null;
        if ($screen === null && $coords === null) {
            return ['status' => 400, 'applied' => false];
        }

        try {
            $db = $pdo ?? PostgreSql::resolver();
            $st = $db->prepare('SELECT shortlink.set_access_log_client_data(:id, :screen, :lat, :lon)');
            $st->bindValue(':id', $logId);
            $st->bindValue(':screen', $screen, $screen === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $st->bindValue(':lat', $coords === null ? null : (string) $coords[0], $coords === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $st->bindValue(':lon', $coords === null ? null : (string) $coords[1], $coords === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $st->execute();

            return ['status' => 204, 'applied' => (bool) $st->fetchColumn()];
        } catch (Throwable $e) {
            error_log('CLIENT_TELEMETRY_BEACON_ERROR: ' . $e->getMessage());

            return ['status' => 503, 'applied' => false];
        }
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function secret(): string
    {
        $key = (string) (getenv('APP_KEY') ?: '');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            $key = $decoded === false ? '' : $decoded;
        }
        if (strlen($key) < 32) {
            throw new RuntimeException('APP_KEY is missing or too short (need >= 32 bytes); refusing to sign telemetry tokens.');
        }

        return hash_hmac('sha256', 'awshortlink.clienttelemetry.v1', $key, true);
    }
}
