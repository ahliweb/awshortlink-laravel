<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Deployment identity (organisation name, public URL, logo) read from the environment so one codebase can
 * serve any organisation. Nothing about a specific deployment is embedded in the source.
 *
 * Templates carry @@PLACEHOLDER@@ tokens (@@BASE_PATH@@ is the install's base path, '' at the domain root) that {@see self::apply()} resolves, HTML-escaped, at the response
 * boundary (text/html and image/svg+xml only).
 */
final class Branding
{
    public static function orgName(): string
    {
        return self::env('BRAND_ORG_NAME', 'AhliWeb');
    }

    public static function orgShort(): string
    {
        return self::env('BRAND_ORG_SHORT', 'AhliWeb');
    }

    public static function rootUnitCode(): string
    {
        $code = strtoupper(self::env('BRAND_ROOT_UNIT_CODE', 'AHLIWEB'));

        return preg_match('/^[A-Z0-9_]{2,32}$/', $code) === 1 ? $code : 'AHLIWEB';
    }

    /**
     * Absolute public base URL including the base path, no trailing slash (e.g. https://s.ahliweb.com at the domain
     * root, https://example.org/buka for a subdirectory install). In production it must be an https URL; otherwise
     * QR codes and canonical links would be wrong, so fail closed.
     */
    public static function publicBaseUrl(): string
    {
        $url = rtrim(self::env('APP_URL', 'https://s.ahliweb.com'), '/');
        $parts = parse_url($url);
        $isProd = (getenv('APP_ENV') ?: '') === 'production';
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array($parts['scheme'], ['http', 'https'], true)
            || ($isProd && $parts['scheme'] !== 'https')) {
            throw new \RuntimeException('APP_URL must be an absolute https URL in production (e.g. https://s.ahliweb.com).');
        }
        self::basePathOf($parts);

        return $url;
    }

    /**
     * Base path of the install: the path component of APP_URL, the ONE source of truth for every generated URL,
     * link, form action, redirect, cookie path, API base path and the routing boundary. '' at the domain root
     * (APP_URL=https://s.ahliweb.com, with or without a trailing slash); '/segment(/segment)*' for a subdirectory
     * install (APP_URL=https://example.org/buka gives '/buka'); never a trailing slash. Anything else (query,
     * fragment, credentials, dot segments, percent-encoding, unsafe characters) throws, so a mistyped APP_URL fails
     * closed instead of producing wrong links.
     */
    public static function basePath(): string
    {
        $url = rtrim(self::env('APP_URL', 'https://s.ahliweb.com'), '/');
        if (self::$basePathCache !== null && self::$basePathCache[0] === $url) {
            return self::$basePathCache[1];
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
            throw new \RuntimeException('APP_URL must be an absolute http(s) URL (e.g. https://s.ahliweb.com).');
        }
        $path = self::basePathOf($parts);
        self::$basePathCache = [$url, $path];

        return $path;
    }

    /** @var array{0:string,1:string}|null */
    private static ?array $basePathCache = null;

    /**
     * @param array<string, mixed> $parts parse_url() result of APP_URL
     */
    private static function basePathOf(array $parts): string
    {
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('APP_URL must not contain credentials, a query string or a fragment.');
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if ($path === '') {
            return '';
        }
        if (preg_match('~^(?:/[A-Za-z0-9][A-Za-z0-9._-]*)+$~', $path) !== 1 || preg_match('~(?:^|/)\.\.?(?:/|$)~', $path) === 1) {
            throw new \RuntimeException('APP_URL path must be empty (domain root) or /segment(/segment)* with letters, digits, dot, hyphen or underscore.');
        }

        return $path;
    }

    /**
     * Non-throwing variant for error paths (problem+json): falls back to 'about:blank' on a bad APP_URL.
     */
    public static function safePublicBaseUrl(): string
    {
        try {
            return self::publicBaseUrl();
        } catch (\RuntimeException) {
            return 'about:blank';
        }
    }

    public static function publicHost(): string
    {
        return (string) parse_url(self::publicBaseUrl(), PHP_URL_HOST);
    }

    public static function logoUrl(): string
    {
        return self::env('BRAND_LOGO_URL', self::publicBaseUrl() . '/assets/images/brand-logo.png');
    }

    /**
     * Local file used for the favicon and the QR centre logo; never a remote URL.
     */
    public static function logoPath(): ?string
    {
        $candidates = [];
        $configured = self::env('BRAND_LOGO_PATH', '');
        if ($configured !== '') {
            $candidates[] = $configured;
        }
        $root = dirname(__DIR__, 2);
        $candidates[] = $root . '/public/assets/images/brand-logo.png';
        $candidates[] = $root . '/assets/images/brand-logo.png';
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Resolve @@TOKEN@@ placeholders in a rendered template.
     */
    public static function apply(string $body): string
    {
        if (!str_contains($body, '@@')) {
            return $body;
        }
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return strtr($body, [
            '@@ORG_NAME@@' => $esc(self::orgName()),
            '@@ORG_SHORT@@' => $esc(self::orgShort()),
            '@@PUBLIC_HOST@@' => $esc(self::publicHost()),
            '@@PUBLIC_BASE_URL@@' => $esc(self::publicBaseUrl()),
            '@@BASE_PATH@@' => $esc(self::basePath()),
            '@@LOGO_URL@@' => $esc(self::logoUrl()),
        ]);
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);

        return ($value === false || trim($value) === '') ? $default : trim($value);
    }
}
