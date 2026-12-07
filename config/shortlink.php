<?php

declare(strict_types=1);

/**
 * Comma-separated environment list -> normalised list of non-empty lowercase strings.
 *
 * @return list<string>
 */
$envList = static function (string $key, string $default = ''): array {
    $raw = getenv($key);
    $raw = ($raw === false) ? $default : $raw;

    return array_values(array_filter(
        array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', $raw)),
        static fn (string $v): bool => $v !== ''
    ));
};

return [
    'app_version' => '1.5.9',
    // Internal database namespace id of the slug space (not a URL); do not change on an existing install.
    'namespace' => 'buka',
    // Base path of the install, derived from the path of APP_URL by Branding::basePath() ('' at the domain root,
    // e.g. '/buka' for https://example.org/buka). One source of truth: there is no separate environment variable.
    'base_path' => \App\Support\Branding::basePath(),
    'admin_path' => \App\Support\Branding::basePath() . '/admin',
    'api_base_path' => \App\Support\Branding::basePath() . '/api/v1',
    'livewire_update_path' => \App\Support\Branding::basePath() . '/livewire/update',
    'livewire_asset_url' => \App\Support\Branding::basePath() . '/livewire/livewire.js',

    // Slug policy (ALG-001, DES-013)
    'slug_min_length' => 3,
    'slug_max_length' => 64,
    // At the domain root slugs share the namespace with the application routes, so EVERY top-level route segment
    // must be listed here (admin, api, livewire, assets, docs, laporan; tests/34 checks the router against this
    // list) together with the top-level directories of the release package, which the web server denies.
    'reserved_slugs' => [
        'admin', 'api', 'login', 'logout', 'livewire', 'qr', 'preview',
        'build', 'storage', 'assets', 'health', '.env', 'artisan', 'laporan',
        'docs', 'problems', 'favicon', 'index',
        'app', 'bootstrap', 'config', 'database', 'vendor', 'public', 'tests', 'tools', 'scripts', 'design',
    ],

    // Destination policy defaults (ALG-002, DES-008, DES-014)
    'institutional_allowlist_hosts' => [
        'ahliweb.com',
        'drive.google.com',
        'docs.google.com',
        'forms.gle',
    ],
    'medium_risk_suffixes' => [
        '.go.id',
        '.ac.id',
    ],
    'known_shortener_hosts' => [
        'bit.ly', 'tinyurl.com', 't.co', 's.id', 'rebrand.ly', 'cutt.ly', 'is.gd', 'ow.ly',
    ],
    'sensitive_query_keys' => [
        'token', 'access_token', 'id_token', 'refresh_token', 'sig', 'signature',
        'password', 'passwd', 'secret', 'session', 'session_id', 'nik', 'no_rm', 'rm', 'rekam_medis',
    ],

    // Analytics & privacy policy (ADR-0003, DES-005, DES-007)
    'cohort_suppression_threshold' => 10,
    // Per-visitor telemetry (link_access_logs) is OFF unless ANALYTICS_RAW_EVENTS_ENABLED=true. When on, IPs are
    // truncated (IPv4 /24, IPv6 /48) unless ANALYTICS_STORE_FULL_IP=true, Referer is reduced to its origin, and rows
    // older than ANALYTICS_ACCESS_LOG_RETENTION_DAYS are purged by `schedule:run`.
    'raw_click_events_enabled' => filter_var(getenv('ANALYTICS_RAW_EVENTS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'store_full_ip' => filter_var(getenv('ANALYTICS_STORE_FULL_IP') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'access_log_retention_days' => max(1, (int) (getenv('ANALYTICS_ACCESS_LOG_RETENTION_DAYS') ?: 90)),

    // Reverse proxies (IPs/CIDRs, comma-separated) whose forwarding headers may be trusted. Empty = trust none and
    // use REMOTE_ADDR. Behind Cloudflare list Cloudflare's published ranges (https://www.cloudflare.com/ips/).
    // Without this anyone can forge their IP and defeat the login rate limiter.
    'trusted_proxies' => $envList('TRUSTED_PROXIES'),

    // Proxy/CDN geo headers (CF-IPCountry, CF-IPCity, CF-IPLatitude/Longitude) are normally believed only when the PHP
    // peer is in TRUSTED_PROXIES. Behind nginx `real_ip` (Cloudflare -> nginx -> Apache -> PHP) REMOTE_ADDR is already
    // the visitor, so that test never passes and every location is "Unknown". Set TRUST_EDGE_GEO_HEADERS=true ONLY when
    // the origin accepts traffic exclusively from the CDN (otherwise a direct request can forge a location; the
    // impact is limited to analytics accuracy). Values are validated either way.
    'trust_edge_geo_headers' => filter_var(getenv('TRUST_EDGE_GEO_HEADERS') ?: 'false', FILTER_VALIDATE_BOOLEAN),

    // Client-side visit telemetry via a short interstitial page (requires ANALYTICS_RAW_EVENTS_ENABLED=true).
    // Screen: reads screen size once. Location: asks the visitor for browser location permission; the position is
    // stored rounded to 2 decimals (~1 km) and takes precedence over proxy/IP-derived location.
    'client_telemetry_screen' => filter_var(getenv('ANALYTICS_CLIENT_SCREEN_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'client_telemetry_location' => filter_var(getenv('ANALYTICS_CLIENT_LOCATION_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'client_telemetry_token_ttl_seconds' => 900,
    'retention_daily_months' => 13,

    // Session & MFA policy (DES-006, DES-012)
    'session_idle_minutes' => 30,
    'session_absolute_minutes' => 480,
    'mfa_totp_required' => true,

    // Audit chain genesis constant (11.4)
    'audit_genesis_constant' => 'AWSHORTLINK-GENESIS-V1',
];

