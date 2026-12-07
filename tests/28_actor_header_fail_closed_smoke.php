<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Identity\IdentityService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\Totp;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-SEC-ACTOR-001 (issue #97, THR-028): the `X-Actor-Id` header (identity without a session, test-only) is honoured
 * ONLY when APP_ENV is exactly 'testing'. Unset, empty, production, staging, local, 'Testing' or any other value
 * ignores it (fail-closed), while a valid MFA-verified session cookie keeps working under every value. Before the
 * fix any value other than 'production' (including an absent APP_ENV) accepted the header.
 */
echo "==> [28] Running Actor-Header Fail-Closed suite (APP_ENV must be exactly 'testing', TST-SEC-ACTOR-001)...\n";

$setEnv = static function (?string $v): void {
    putenv($v === null ? 'APP_ENV' : 'APP_ENV=' . $v);
};

try {
    $setEnv('testing');
    Migrator::resetAllData();
    $actor = Migrator::USER_PLATFORM_OWNER; // a real user in the test database

    // A real session for the cookie checks (needs the demo account, seeded only under APP_ENV=testing).
    $auth = IdentityService::authenticate(
        'owner@ahliweb.com',
        'OwnerAhliweb#2026!',
        Totp::codeAt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', time())
    );
    $cookie = ['Cookie' => 'aw_session=' . $auth['session_id']];

    $page = static fn (array $h): array => Kernel::handle('GET', (Branding::basePath() . '/admin'), array_merge(['Accept' => 'text/html'], $h));
    $verify = static fn (array $h): array => Kernel::handle('POST', (Branding::basePath() . '/api/v1/audit/verify-chain'), array_merge(['Accept' => 'application/json'], $h));

    $ignored = [
        'unset' => null,
        'empty' => '',
        'production' => 'production',
        'staging' => 'staging',
        'local' => 'local',
        'Testing (wrong case)' => 'Testing',
        'testing with a trailing space' => 'testing ',
    ];
    foreach ($ignored as $label => $value) {
        $setEnv($value);
        $p = $page(['X-Actor-Id' => $actor]);
        TestAssert::same(302, $p['status'], "APP_ENV {$label}: header ignored, " . Branding::basePath() . "/admin redirects to login");
        TestAssert::contains((Branding::basePath() . '/admin/login'), (string) ($p['headers']['Location'] ?? ''), "APP_ENV {$label}: redirect points at the login page");
        $v = $verify(['X-Actor-Id' => $actor]);
        TestAssert::same(401, $v['status'], "APP_ENV {$label}: header ignored, verify-chain answers 401");
        $api = Kernel::handle('GET', (Branding::basePath() . '/admin'), ['Accept' => 'application/json', 'X-Actor-Id' => $actor]);
        TestAssert::same(401, $api['status'], "APP_ENV {$label}: header ignored for a JSON client (401)");

        // A valid session still works, with or without the header.
        TestAssert::same(200, $page($cookie)['status'], "APP_ENV {$label}: valid session cookie reaches " . Branding::basePath() . "/admin");
        TestAssert::same(200, $verify($cookie)['status'], "APP_ENV {$label}: valid session cookie may verify the chain");
        TestAssert::same(200, $page($cookie + ['X-Actor-Id' => UuidV7::generate()])['status'], "APP_ENV {$label}: session wins over a bogus header");
    }

    // Exactly 'testing': the header is accepted.
    $setEnv('testing');
    TestAssert::same(200, $page(['X-Actor-Id' => $actor])['status'], ('APP_ENV testing: header reaches ' . Branding::basePath() . '/admin'));
    TestAssert::same(200, $verify(['X-Actor-Id' => $actor])['status'], 'APP_ENV testing: header may verify the chain');
    TestAssert::same(200, $page($cookie)['status'], 'APP_ENV testing: session cookie still works');

    // Demo accounts are seeded only when APP_ENV is exactly 'testing' (same fail-closed rule in the migrator).
    $setEnv('production');
    Migrator::resetAllData();
    $st = PostgreSql::migrator()->query("SELECT status, password_hash IS NULL AS no_pw, mfa_secret_encrypted IS NULL AS no_mfa FROM shortlink.users WHERE id = '" . Migrator::USER_PLATFORM_OWNER . "'")->fetch(\PDO::FETCH_ASSOC);
    TestAssert::same('invited', (string) $st['status'], 'APP_ENV production: protected owner is seeded invited');
    TestAssert::true((bool) $st['no_pw'] && (bool) $st['no_mfa'], 'APP_ENV production: no demo password or TOTP secret is seeded');
    $setEnv(null);
    Migrator::resetAllData();
    $st = PostgreSql::migrator()->query("SELECT status, password_hash IS NULL AS no_pw FROM shortlink.users WHERE id = '" . Migrator::USER_PLATFORM_OWNER . "'")->fetch(\PDO::FETCH_ASSOC);
    TestAssert::same('invited', (string) $st['status'], 'APP_ENV unset: protected owner is seeded invited (no demo credentials)');
    TestAssert::true((bool) $st['no_pw'], 'APP_ENV unset: no demo password is seeded');
} finally {
    $setEnv('testing');
    Migrator::resetAllData();
}

echo sprintf("    [PASS] 28_actor_header_fail_closed_smoke.php (%d assertions)\n", TestAssert::$assertions);
