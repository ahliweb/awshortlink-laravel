#!/usr/bin/env bash
set -euo pipefail

# Post-Deployment Synthetic Verification, Initial Slugs, Rollback & Monitoring Probe (#26, Steps 16-18)
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT_DIR}"

docker run --rm --network host -e APP_ENV=testing -e "APP_KEY=base64:$(openssl rand -base64 32)" -v "${ROOT_DIR}:/app" -w /app -u "$(id -u):$(id -g)" ${PHP_IMAGE:-awshortlink-php:local} php -r '
require "bootstrap/autoload.php";

use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Ops\OpsAndSecurityService;
use App\Domain\Qr\RenderQr;
use App\Http\Kernel;
use App\Support\Branding;
use App\Support\PostgreSql;
use Tests\TestAssert;

echo "==> [POST-DEPLOY] Verifying PostgreSQL 18 RLS Posture, Initial Slugs, Rollback, QR & Audit Chain (#26)...\n";

// Every URL is built from the base path of APP_URL (empty at the domain root, e.g. "/buka" for a subdirectory install).
$bp = Branding::basePath();

Migrator::resetAllData();

// 1. Verify PostgreSQL RLS & Runtime Role Posture
$posture = PostgreSql::introspectSecurityPosture();
TestAssert::true($posture["healthy"], "Post-deploy PostgreSQL RLS posture must be healthy");
TestAssert::same(0, count($posture["unprotected_tables"]), "0 unprotected tables");

// 2. Provision & Approve the 5 Initial Use-Case Slugs (README.md & #26)
$initialSlugs = [
    ["promo", "Promo Layanan Terbaru", "https://ahliweb.com/program/promo"],
    ["survei", "Formulir Survei Pelanggan", "https://ahliweb.com/layanan/survei"],
    ["katalog", "Katalog Produk dan Layanan", "https://ahliweb.com/profil/katalog"],
    ["materi-pelatihan", "Materi Pelatihan Pelanggan", "https://ahliweb.com/publikasi/materi-pelatihan"],
    ["kampanye", "Kampanye Layanan Pelanggan", "https://ahliweb.com/program/kampanye"],
];

foreach ($initialSlugs as [$slug, $title, $url]) {
    $draft = LinkLifecycleService::createDraft(
        actorId: Migrator::USER_PLATFORM_OWNER,
        unitId: Migrator::UNIT_ROOT,
        rawSlug: $slug,
        title: $title,
        destinationUrl: $url
    );
    LinkLifecycleService::approveAndPublish(
        approverId: Migrator::USER_SECURITY_APPROVER,
        linkId: (string) $draft["id"],
        reason: "Initial v1.0.0 release publication"
    );

    // Synthetic probe with X-Synthetic-Probe: 1 (bot_class = 3 so monitoring does not pollute campaign click counts)
    $res = Kernel::handle("GET", $bp . "/" . $slug, ["X-Synthetic-Probe" => "1"]);
    TestAssert::same(302, $res["status"], "Synthetic GET " . $bp . "/" . $slug . " returns 302");
    TestAssert::same($url, $res["headers"]["Location"], "Synthetic Location matches " . $url);

    $qr = RenderQr::generate(Migrator::USER_PLATFORM_OWNER, (string) $draft["id"], "svg");
    TestAssert::same(false, $qr["is_draft_watermarked"], "Published QR SVG for " . $slug . " is unwatermarked");
}

// 3. Verify 404, 410, Parent Site Coexistence, Admin Login & Health Endpoint
$parentCheck = Kernel::handle("GET", "/berita-contoh");
TestAssert::same(404, $parentCheck["status"], "Path with no registered slug (outside the base path for a subdirectory install) returns a safe 404");

$missingCheck = Kernel::handle("GET", $bp . "/slug-tidak-terdaftar");
TestAssert::same(404, $missingCheck["status"], "Unknown slug returns safe 404");

$healthAnon = Kernel::handle("GET", $bp . "/api/v1/ops/health");
TestAssert::same(401, $healthAnon["status"], "Health endpoint rejects unauthenticated callers");
$healthCheck = Kernel::handle("GET", $bp . "/api/v1/ops/health", ["X-Actor-Id" => Migrator::USER_PLATFORM_OWNER]);
TestAssert::same(200, $healthCheck["status"], "Health endpoint returns 200 OK for an authorized admin");

// 3b. X-Actor-Id is a test-only identity (#97, THR-028): honoured only when APP_ENV is exactly "testing". A random UUID
// (no real user) without a cookie must behave like no header at all under every other APP_ENV value. No mutation.
$randActor = bin2hex(random_bytes(16));
$randActor = substr($randActor, 0, 8) . "-" . substr($randActor, 8, 4) . "-7" . substr($randActor, 13, 3) . "-8" . substr($randActor, 17, 3) . "-" . substr($randActor, 20, 12);
foreach ([null, "", "production", "staging", "Testing"] as $envValue) {
    putenv($envValue === null ? "APP_ENV" : "APP_ENV=" . $envValue);
    $label = $envValue === null ? "unset" : ($envValue === "" ? "empty" : $envValue);
    $plain = Kernel::handle("GET", $bp . "/admin", ["Accept" => "text/html"]);
    $spoof = Kernel::handle("GET", $bp . "/admin", ["Accept" => "text/html", "X-Actor-Id" => Migrator::USER_PLATFORM_OWNER]);
    $rand = Kernel::handle("GET", $bp . "/admin", ["Accept" => "text/html", "X-Actor-Id" => $randActor]);
    TestAssert::same(302, $plain["status"], "APP_ENV " . $label . ": " . $bp . "/admin without header redirects to login");
    TestAssert::same($plain["status"], $spoof["status"], "APP_ENV " . $label . ": X-Actor-Id of a real user is ignored on " . $bp . "/admin");
    TestAssert::same($plain["status"], $rand["status"], "APP_ENV " . $label . ": random X-Actor-Id behaves like no header");
    $vc = Kernel::handle("POST", $bp . "/api/v1/audit/verify-chain", ["Accept" => "application/json", "X-Actor-Id" => $randActor]);
    TestAssert::same(401, $vc["status"], "APP_ENV " . $label . ": verify-chain with X-Actor-Id and no session is 401");
}
putenv("APP_ENV=testing");

// 4. Verify Bounded Scheduler & Audit Hash Chain Integrity
$sched = OpsAndSecurityService::runBoundedSchedule();
TestAssert::same("ok", $sched["status"], "Scheduler heartbeat ok");

$ctx = RlsContext::systemGlobal();
$chain = $ctx->run(static fn (\PDO $db): array => AuditChainVerifier::verify($db));
TestAssert::true($chain["valid"], "Post-deploy audit hash chain 100% valid");

echo "    [PASS] Post-deploy synthetic verification (" . TestAssert::$assertions . " assertions)\n";
'
