<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use Tests\TestAssert;

/*
 * TST-OPS-WEBROOT-001 - the <base>/ webroot guard written by scripts/build-release-zip.sh denies everything except the
 * front controller, public assets and application routes; scripts/upgrade-ssh.sh reports leftover uploads and checks
 * the guard over HTTP after every upgrade.
 *
 * Found on production 2026-12-05: a stale VERSION file (1.4.0) was publicly readable and four hand-uploaded
 * maintenance scripts (scripts/*.php, no CLI guard, system-global RLS context) sat in a directory the old .htaccess
 * did not cover, so the PHP handler would have run them for anyone who requested the URL. They were moved out of the
 * webroot; this suite keeps the package from allowing that class of file again.
 *
 * The root .htaccess is extracted from the build script and its RewriteRule/RewriteCond/FilesMatch patterns are
 * evaluated with PCRE (the engine Apache uses) against request paths, emulating per-directory matching relative to
 * RewriteBase <base>/. A one-off run against a real Apache + mod_rewrite + PHP is recorded in the PR.
 */
echo "==> [21] Running Webroot Guard Suite (.htaccess allowlist, leftover report, TST-OPS-WEBROOT-001)...\n";

$root = dirname(__DIR__);
$build = (string) file_get_contents($root . '/scripts/build-release-zip.sh');

$start = strpos($build, "cat << 'EOF' > \"\${STAGING_DIR}/.htaccess\"");
TestAssert::true($start !== false, 'Build: root .htaccess heredoc found');
$body = substr($build, (int) $start);
$body = substr($body, strpos($body, "\n") + 1);
$htaccess = substr($body, 0, (int) strpos($body, "\nEOF\n"));
TestAssert::contains('RewriteBase @@REWRITE_BASE@@', $htaccess, 'htaccess: RewriteBase is a placeholder resolved from the base path at build time');
TestAssert::contains('REWRITE_BASE="${BASE_PATH}/"', $build, 'Build: RewriteBase derives from the base path of BASE_URL ("/" at the domain root)');
TestAssert::contains('sed -i "s#@@REWRITE_BASE@@#${REWRITE_BASE}#" "${STAGING_DIR}/.htaccess"', $build, 'Build: placeholder replaced in the staged .htaccess');
TestAssert::true(!str_contains($build, 'staging_buka') && !str_contains($build, 's.ahliweb.com/buka'), 'Build: no hardcoded /buka install path');

// Every top-level directory denied by the guard must be a reserved slug, so at the domain root no slug can point at a
// path the web server refuses to serve.
preg_match('/RewriteRule \^\(([^)]+)\)\(\/\.\*\)\?\$ - \[F/', $htaccess, $dirRule);
$deniedDirs = array_values(array_filter(explode('|', (string) ($dirRule[1] ?? '')), static fn (string $d): bool => $d !== '\\.git'));
$reserved = (require $root . '/config/shortlink.php')['reserved_slugs'];
TestAssert::true(count($deniedDirs) >= 8, 'htaccess: directory deny rule parsed');
foreach ($deniedDirs as $dir) {
    TestAssert::true(in_array($dir, $reserved, true), "Directory denied by the guard is a reserved slug: {$dir}");
}


// --- Parse the deny rules (RewriteRule <pattern> - [F,...]) with their RewriteCond lines, in order.
$rules = [];
$conds = [];
foreach (preg_split('/\R/', $htaccess) ?: [] as $line) {
    $line = trim($line);
    if (preg_match('/^RewriteCond\s+(\S+)\s+(\S+)/', $line, $m) === 1) {
        $conds[] = [$m[1], $m[2]];
        continue;
    }
    if (preg_match('/^RewriteRule\s+(\S+)\s+(\S+)\s+\[([^\]]+)\]/', $line, $m) === 1) {
        if ($m[2] === '-' && str_contains($m[3], 'F')) {
            $rules[] = ['pattern' => $m[1], 'nc' => str_contains($m[3], 'NC'), 'conds' => $conds];
        }
    }
    if (str_starts_with($line, 'RewriteRule')) {
        $conds = [];
    }
}
TestAssert::true(count($rules) >= 3, 'htaccess: at least three deny rules (files, directories, non-front-controller PHP)');

preg_match_all('/<FilesMatch "([^"]+)">/', $htaccess, $fm);
$filesMatch = $fm[1];
TestAssert::true(count($filesMatch) >= 2, 'htaccess: FilesMatch fallbacks for sensitive files and PHP');

$pcre = static fn (string $pattern, bool $nc): string => '~' . str_replace('~', '\~', $pattern) . '~' . ($nc ? 'i' : '');

// The guard is evaluated for a root install (RewriteBase /) and for a subdirectory install (RewriteBase /buka/).
foreach (['/', '/buka/'] as $rewriteBase) {
/** Emulates the deny decision for a request path relative to the install directory (no leading slash). */
$denied = static function (string $path) use ($rules, $filesMatch, $pcre, $rewriteBase): bool {
    $requestFilename = '/home/u/web/d/public_html' . rtrim($rewriteBase, '/') . '/' . $path;
    foreach ($rules as $rule) {
        $condsOk = true;
        foreach ($rule['conds'] as [$var, $pattern]) {
            $value = $var === '%{REQUEST_FILENAME}' ? $requestFilename : '';
            $negate = str_starts_with($pattern, '!');
            $hit = preg_match($pcre(ltrim($pattern, '!'), false), $value) === 1;
            $condsOk = $condsOk && ($negate ? !$hit : $hit);
        }
        if ($condsOk && preg_match($pcre($rule['pattern'], $rule['nc']), $path) === 1) {
            return true;
        }
    }
    $base = basename($path);
    foreach ($filesMatch as $pattern) {
        if ($base !== '' && preg_match($pcre($pattern, false), $base) === 1) {
            return true;
        }
    }
    return false;
};

$mustDeny = [
    'VERSION', '.env', '.env.example', '.git/config', '.git', 'artisan', 'composer.json', 'composer.lock',
    'configure-env.sh', 'database_import.sql', 'CHANGELOG.md', 'decision-log.md', 'README.md',
    'scripts/delete-test-links.php', 'scripts/seed-example-units.php', 'scripts/', 'scripts',
    'vendor/autoload.php', 'vendor/composer/installed.json', 'public/index.php', 'app/Http/Kernel.php',
    'bootstrap/autoload.php', 'config/shortlink.php', 'database/sql/patches/x.sql', 'storage/logs/app.log',
    'tests/01_rls_and_roles_smoke.php', 'phpinfo.php', 'shell.PHP', 'assets/images/x.php',
    'buka-backup.tar.gz', 'release.zip', 'notes.txt', 'php.ini', 'index.php.bak', 'dump.dump',
];
foreach ($mustDeny as $path) {
    TestAssert::true($denied($path), "[RewriteBase {$rewriteBase}] Denied over HTTP: {$path}");
}
$mustAllow = [
    '', 'index.php', 'assets/images/brand-logo.png', 'kampanye', 'admin', 'admin/links', 'laporan',
    'api/v1/health', 'docs',
];
foreach ($mustAllow as $path) {
    TestAssert::true(!$denied($path), "[RewriteBase {$rewriteBase}] Allowed (front controller, asset or route): {$path}");
}
}
TestAssert::contains('RewriteRule ^ index.php [L]', $htaccess, 'htaccess: unknown paths still routed to index.php');
TestAssert::contains('Options -Indexes', $htaccess, 'htaccess: directory listing off');

// --- Package ships the public assets at <base>/assets/ (no hand-uploaded copy needed).
TestAssert::contains('cp -r "${ROOT_DIR}/public/assets" "${STAGING_DIR}/assets"', $build, 'Build: public assets shipped at <base>/assets/');

// --- upgrade-ssh.sh reports leftovers (never deletes) and checks the guard over HTTP.
$upgrade = (string) file_get_contents($root . '/scripts/upgrade-ssh.sh');
TestAssert::contains('EXPECTED_TOP="$(unzip -Z1 "${ZIP}" | cut -d/ -f1 | LC_ALL=C sort -u)"', $upgrade, 'Upgrade: expected entries taken from the zip');
TestAssert::contains('sisa unggahan lama', $upgrade, 'Upgrade: leftover entries reported');
TestAssert::true(preg_match('/STALE=.*\brm\b/', $upgrade) === 0, 'Upgrade: leftover report never deletes');
TestAssert::contains('check "VERSION" 403', $upgrade, 'Upgrade: VERSION must be 403 after upgrade');
TestAssert::contains('check "zz-penjaga-php.php" 403', $upgrade, 'Upgrade: non-front-controller PHP must be 403 after upgrade');

// --- Leftover detection logic, run for real on sample listings.
$tmp = sys_get_temp_dir() . '/aw-webroot-' . bin2hex(random_bytes(6));
mkdir($tmp, 0700);
try {
    file_put_contents($tmp . '/expected', "app\nassets\nindex.php\n.htaccess\nvendor\n");
    file_put_contents($tmp . '/remote', ".env\n.htaccess\nVERSION\napp\nassets\nindex.php\nscripts\nvendor\n");
    $cmd = 'bash -c ' . escapeshellarg(
        'EXPECTED_TOP="$(cat ' . escapeshellarg($tmp . '/expected') . ')"; REMOTE_TOP="$(cat ' . escapeshellarg($tmp . '/remote') . ')"; '
        . (string) preg_replace('/^.*?(STALE="\$\(.*?\)")\n.*$/s', '$1', $upgrade) . '; printf "%s" "$STALE"'
    );
    $stale = (string) shell_exec($cmd);
    TestAssert::same("VERSION\nscripts", $stale, 'Leftover detection: VERSION and scripts reported, .env and shipped entries not');
} finally {
    array_map('unlink', glob($tmp . '/*') ?: []);
    rmdir($tmp);
}

echo sprintf("    [PASS] 21_webroot_guard_smoke.php (%d assertions)\n", TestAssert::$assertions);
