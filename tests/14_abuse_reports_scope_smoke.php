<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Links\LinkOwnership;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-RPT-001 — Abuse-report visibility and triage scope (ADR-0009 approval-queue exception, THR-022).
 *
 * Owner accounts and holders of `abuse_reports.triage` (org_admin, approver, auditor) see and triage every
 * report. Every other staff account sees only reports on links it created (read-only; no triage controls; the
 * triage POST is refused). Reports without a link are visible to the full-view group only. The dashboard
 * open-report count/banner uses the same scope.
 */
echo "==> [14] Running Abuse-Report Scope suite (ADR-0009 exception, TST-RPT-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$userA = UuidV7::generate();      // unit_admin, creator of link A
$userB = UuidV7::generate();      // editor, creator of link B
$userC = UuidV7::generate();      // editor, creates nothing
$approver = UuidV7::generate();   // approver => abuse_reports.triage
$auditor = UuidV7::generate();    // auditor => abuse_reports.triage
$roleOwner = UuidV7::generate();  // owner via active platform_owner assignment

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$userA, 'Staf A Laporan', 'rpt.a@example.org'],
    [$userB, 'Staf B Laporan', 'rpt.b@example.org'],
    [$userC, 'Staf C Laporan', 'rpt.c@example.org'],
    [$approver, 'Approver Laporan', 'rpt.approver@example.org'],
    [$auditor, 'Auditor Laporan', 'rpt.auditor@example.org'],
    [$roleOwner, 'Owner Laporan', 'rpt.owner@example.org'],
] as [$id, $name, $email]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
}
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, valid_until, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, NULL, :granted, :approved, 'TST-RPT-001 fixture')"
);
$doAssign = static function (string $user, string $roleKey, bool $global) use ($assign, $roleId, $root, $grantor, $approverOfGrant): void {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $user,
        ':role' => $roleId($roleKey),
        ':scope' => $global ? 'global' : 'unit_descendants',
        ':unit' => $global ? null : $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
};
$doAssign($userA, 'unit_admin', false);
$doAssign($userB, 'editor', false);
$doAssign($userC, 'editor', false);
$doAssign($approver, 'approver', false);
$doAssign($auditor, 'auditor', false);
$doAssign($roleOwner, 'platform_owner', true);

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];

// ---------------------------------------------------------------------------------------------------------
// 1. Fixtures: two published links by two staff users; reports via the public <base>/laporan flow
// ---------------------------------------------------------------------------------------------------------
$create = static function (string $actor, string $slug) use ($html): void {
    $r = Kernel::handle('POST', (Branding::basePath() . '/admin/links/create'), $html($actor), [], [
        'title' => 'Judul ' . $slug,
        'destination_url' => 'https://ahliweb.com/' . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => '1',
        'visibility' => 'public',
    ]);
    TestAssert::same(302, $r['status'], "Create {$slug} redirects");
    TestAssert::true(!str_contains($r['headers']['Location'] ?? '', 'msg=err'), "Create {$slug} succeeded");
};
$create($userA, 'tautan-laporan-a');
$create($userB, 'tautan-laporan-b');

$report = static function (string $slug, string $category, string $desc, ?string $contact = null): void {
    $r = Kernel::handle('POST', (Branding::basePath() . '/laporan'), ['Accept' => 'application/json'], [], [
        'slug_reported' => $slug,
        'category' => $category,
        'description' => $desc,
        'reporter_contact' => $contact ?? '',
    ], null, PostgreSql::resolver());
    TestAssert::same(201, $r['status'], "Public report for {$slug} accepted");
};
$contactA = 'pelapor.rahasia.alpha@example.org';
$contactN = 'pelapor.rahasia.nullink@example.org';
$report('tautan-laporan-a', 'deadlink', 'ISI-LAPORAN-ALPHA tautan A rusak', $contactA);
$report('tautan-laporan-b', 'deadlink', 'ISI-LAPORAN-BRAVO tautan B rusak');
$report('tautan-laporan-b', 'phishing', 'ISI-LAPORAN-CHARLIE tautan B mencurigakan');
$report('slug-tidak-ada', 'other', 'ISI-LAPORAN-NULLINK slug tidak ada', $contactN);

$repRow = static function (string $marker) use ($mig): array {
    $st = $mig->prepare('SELECT id, link_id, status, resolved_by, resolution_notes FROM shortlink.abuse_reports WHERE description LIKE :d');
    $st->execute([':d' => '%' . $marker . '%']);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture report missing: ' . $marker);
    }
    return $row;
};
$repA = $repRow('ISI-LAPORAN-ALPHA');
$repB = $repRow('ISI-LAPORAN-BRAVO');
$repC = $repRow('ISI-LAPORAN-CHARLIE');
$repN = $repRow('ISI-LAPORAN-NULLINK');
TestAssert::true($repA['link_id'] !== null && $repB['link_id'] !== null, 'Reports on real links carry link_id');
TestAssert::same(null, $repN['link_id'], 'Report on unknown slug has NULL link_id');

$list = static fn (string $actor, array $q = []): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/reports'), $html($actor), $q)['body'];
$kpiOpen = static function (string $body): int {
    return preg_match('/color:var\(--danger-700\)">(\d+)<\/div>/', $body, $m) === 1 ? (int) $m[1] : -1;
};
$triageFormOf = static fn (string $body): bool => str_contains($body, ('action="' . Branding::basePath() . '/admin/reports/triage"'));
$markers = ['ISI-LAPORAN-ALPHA', 'ISI-LAPORAN-BRAVO', 'ISI-LAPORAN-CHARLIE', 'ISI-LAPORAN-NULLINK'];
$seen = static function (string $body) use ($markers): array {
    return array_values(array_filter($markers, static fn (string $m): bool => str_contains($body, $m)));
};

// ---------------------------------------------------------------------------------------------------------
// 2. Non-reviewer staff: only reports on their own links, read-only
// ---------------------------------------------------------------------------------------------------------
$listA = $list($userA);
TestAssert::same(['ISI-LAPORAN-ALPHA'], $seen($listA), 'Creator A sees only the report on link A');
TestAssert::same(1, $kpiOpen($listA), 'KPI open counter for A counts only own-link reports');
TestAssert::true(!$triageFormOf($listA), 'A gets no triage form');
TestAssert::true(!str_contains($listA, 'toggleTriageForm(\'' . $repA['id'] . '\')'), 'A gets no triage button');
TestAssert::contains('data-reports-scope="own"', $listA, 'A sees the read-only scope notice');
TestAssert::true(!str_contains($listA, $contactA) && !str_contains($listA, 'pelapor.rahasia'), 'A does not see the reporter contact of a report on own link');
TestAssert::contains('— (disembunyikan)', $listA, 'A sees the hidden-contact placeholder');
TestAssert::same([], $seen($list($userA, ['q' => 'pelapor.rahasia'])), 'A cannot search by reporter contact (no oracle)');
TestAssert::true(!str_contains($list($userA, ['q' => 'pelapor.rahasia']), $contactA), 'Contact search as A does not echo the contact');

$listB = $list($userB);
TestAssert::same(['ISI-LAPORAN-BRAVO', 'ISI-LAPORAN-CHARLIE'], $seen($listB), 'Creator B sees only the two reports on link B');
TestAssert::same(2, $kpiOpen($listB), 'KPI open counter for B counts only own-link reports');
TestAssert::true(!$triageFormOf($listB), 'B gets no triage form');

$listC = $list($userC);
TestAssert::same([], $seen($listC), 'Staff without links sees no reports (including the NULL-link report)');
TestAssert::same(0, $kpiOpen($listC), 'KPI open counter for C is zero');

// Filters and pagination stay inside the scope
TestAssert::same([], $seen($list($userA, ['q' => 'BRAVO'])), 'Searching for B report text as A returns nothing');
TestAssert::same([], $seen($list($userA, ['q' => 'NULLINK'])), 'Searching for the NULL-link report as A returns nothing');
TestAssert::same(['ISI-LAPORAN-ALPHA'], $seen($list($userA, ['q' => 'ALPHA'])), 'Searching own report works');
TestAssert::same(['ISI-LAPORAN-ALPHA'], $seen($list($approver, ['q' => 'pelapor.rahasia.alpha'])), 'Reviewer can search by reporter contact');
TestAssert::same([], $seen($list($userA, ['status' => 'dismissed'])), 'Status filter keeps working (A has none dismissed)');
TestAssert::same(['ISI-LAPORAN-CHARLIE'], $seen($list($userB, ['category' => 'phishing'])), 'Category filter keeps working for B');
TestAssert::same([], $seen($list($userA, ['category' => 'phishing'])), 'Category filter as A does not reach B reports');
TestAssert::same([], $seen($list($userB, ['page' => '2'])), 'Page 2 for B is empty (count query is scoped)');
TestAssert::true(!str_contains($list($userA, ['q' => "' OR 1=1 --"]), 'ISI-LAPORAN-BRAVO'), 'Injection-style search stays bound and scoped');

// ---------------------------------------------------------------------------------------------------------
// 3. Full-view group: owner accounts and abuse_reports.triage holders
// ---------------------------------------------------------------------------------------------------------
foreach ([
    $approver => 'approver',
    $auditor => 'auditor',
    $roleOwner => 'platform_owner role',
    Migrator::USER_PLATFORM_OWNER => 'protected owner',
] as $viewer => $label) {
    $body = $list($viewer);
    TestAssert::same($markers, $seen($body), "{$label} sees every report, including the NULL-link report");
    TestAssert::same(4, $kpiOpen($body), "{$label} KPI open counter is global");
    TestAssert::true($triageFormOf($body), "{$label} gets the triage form");
    TestAssert::contains($contactA, $body, "{$label} sees the reporter contact of report A");
    TestAssert::contains($contactN, $body, "{$label} sees the reporter contact of the NULL-link report");
    TestAssert::true(!str_contains($body, '— (disembunyikan)'), "{$label} gets no hidden-contact placeholder");
    TestAssert::true(!str_contains($body, 'data-reports-scope="own"'), "{$label} gets no scope notice");
}
TestAssert::true(!LinkOwnership::resolveOwnerAccount($approver), 'Approver is a reviewer, not an owner account');

// ---------------------------------------------------------------------------------------------------------
// 4. Dashboard open-report count and banner use the same scope
// ---------------------------------------------------------------------------------------------------------
$dash = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin'), $html($actor))['body'];
$banner = 'Laporan Tautan Masuk (Deadlink / Penyalahgunaan)';
TestAssert::contains('Terdapat 1 ' . $banner, $dash($userA), 'Dashboard banner for A counts own-link reports only');
TestAssert::contains('Terdapat 2 ' . $banner, $dash($userB), 'Dashboard banner for B counts own-link reports only');
TestAssert::true(!str_contains($dash($userC), 'Triase Laporan Sekarang'), 'Dashboard banner hidden for staff with no reports on own links');
TestAssert::contains('Terdapat 4 ' . $banner, $dash($approver), 'Dashboard banner for approver counts every open report');
TestAssert::contains('Terdapat 4 ' . $banner, $dash($roleOwner), 'Dashboard banner for owner counts every open report');
TestAssert::contains('Triase Laporan Sekarang', $dash($userA), 'Banner text is unchanged');

// ---------------------------------------------------------------------------------------------------------
// 5. Triage POST: refused for non-reviewers (own report included), nothing changes, no audit
// ---------------------------------------------------------------------------------------------------------
$post = static fn (string $actor, array $body): array => Kernel::handle('POST', (Branding::basePath() . '/admin/reports/triage'), $html($actor), [], $body);
$triageAudit = static function (string $actor) use ($mig): int {
    $st = $mig->prepare("SELECT count(*) FROM shortlink.link_audit_events WHERE actor_id = :a AND action LIKE 'abuse_reports.triage%'");
    $st->execute([':a' => $actor]);
    return (int) $st->fetchColumn();
};
$linkState = static function (string $slug) use ($mig): array {
    $st = $mig->prepare('SELECT status, visibility, version FROM shortlink.links WHERE slug_normalized = :s');
    $st->execute([':s' => $slug]);
    return (array) $st->fetch(PDO::FETCH_ASSOC);
};
$linkA0 = $linkState('tautan-laporan-a');
$linkB0 = $linkState('tautan-laporan-b');

foreach ([[$userA, $repA['id'], 'suspend', 'own report'], [$userA, $repB['id'], 'suspend', 'foreign report'], [$userB, $repB['id'], 'dismiss', 'own report (B)'], [$userA, $repN['id'], 'archive', 'NULL-link report']] as [$actor, $rid, $act, $label]) {
    $r = $post($actor, ['report_id' => $rid, 'action' => $act, 'resolution_notes' => 'coba']);
    $loc = urldecode((string) ($r['headers']['Location'] ?? ''));
    TestAssert::same(302, $r['status'], "Non-reviewer triage of {$label} redirects");
    TestAssert::contains((Branding::basePath() . '/admin/reports?err='), $loc, "Non-reviewer triage of {$label} is refused with an error banner");
    TestAssert::true(!str_contains($loc, 'msg=triaged'), "Non-reviewer triage of {$label} does not report success");
}
TestAssert::same('open', $repRow('ISI-LAPORAN-ALPHA')['status'], 'Report A unchanged after refused triage by creator A');
TestAssert::same('open', $repRow('ISI-LAPORAN-BRAVO')['status'], 'Report B unchanged after refused triage');
TestAssert::same('open', $repRow('ISI-LAPORAN-NULLINK')['status'], 'NULL-link report unchanged after refused triage');
TestAssert::same(null, $repRow('ISI-LAPORAN-ALPHA')['resolved_by'], 'No resolver recorded after refused triage');
TestAssert::same($linkA0, $linkState('tautan-laporan-a'), 'Link A untouched by refused triage');
TestAssert::same($linkB0, $linkState('tautan-laporan-b'), 'Link B untouched by refused triage');
TestAssert::same(0, $triageAudit($userA) + $triageAudit($userB), 'No mutation audit for refused triage');
$bannerPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/reports'), $html($userA), ['err' => 'Anda tidak berwenang melakukan triase laporan.'])['body'];
TestAssert::contains('Kendala triase laporan', $bannerPage, 'Refusal is rendered as an error banner');

// ---------------------------------------------------------------------------------------------------------
// 6. Triage POST: reviewers and owners succeed; unknown/malformed ids are not found
// ---------------------------------------------------------------------------------------------------------
$r = $post($approver, ['report_id' => $repB['id'], 'action' => 'investigate', 'resolution_notes' => '']);
TestAssert::contains('msg=triaged', (string) ($r['headers']['Location'] ?? ''), 'Approver triages a report on a link of another creator');
TestAssert::same('investigating', $repRow('ISI-LAPORAN-BRAVO')['status'], 'Report B is now investigating');
TestAssert::same(1, $triageAudit($approver), 'Approver triage wrote one mutation audit event');

$r = $post($auditor, ['report_id' => $repN['id'], 'action' => 'dismiss', 'resolution_notes' => 'tidak terbukti']);
TestAssert::contains('msg=triaged', (string) ($r['headers']['Location'] ?? ''), 'Auditor triages the NULL-link report');
$n = $repRow('ISI-LAPORAN-NULLINK');
TestAssert::same('dismissed', $n['status'], 'NULL-link report dismissed');
TestAssert::same($auditor, $n['resolved_by'], 'Resolver recorded');
TestAssert::same('tidak terbukti', $n['resolution_notes'], 'Resolution notes stored');

$r = $post($roleOwner, ['report_id' => $repA['id'], 'action' => 'hide', 'resolution_notes' => '']);
TestAssert::contains('msg=triaged', (string) ($r['headers']['Location'] ?? ''), 'Owner triages report A (hide link)');
TestAssert::same('unlisted', $linkState('tautan-laporan-a')['visibility'], 'Link A hidden by owner triage');
TestAssert::same('resolved_suspended', $repRow('ISI-LAPORAN-ALPHA')['status'], 'Report A resolved');

$r = $post($approver, ['report_id' => UuidV7::generate(), 'action' => 'dismiss']);
TestAssert::contains('err=not_found', (string) ($r['headers']['Location'] ?? ''), 'Unknown report id is not found');
$r = $post($approver, ['report_id' => "x' OR '1'='1", 'action' => 'dismiss']);
TestAssert::contains('err=not_found', (string) ($r['headers']['Location'] ?? ''), 'Malformed report id is not found');
$r = $post($approver, ['report_id' => $repC['id'], 'action' => 'bogus']);
TestAssert::contains('err=invalid_action', (string) ($r['headers']['Location'] ?? ''), 'Invalid action is rejected');
TestAssert::same('open', $repRow('ISI-LAPORAN-CHARLIE')['status'], 'Report C untouched by invalid requests');

// Creator keeps read access to the outcome on their own link, still without controls
$listA2 = $list($userA);
TestAssert::same(['ISI-LAPORAN-ALPHA'], $seen($listA2), 'A still sees only own report after triage');
TestAssert::true(!$triageFormOf($listA2), 'A still gets no triage form after triage');
TestAssert::same(0, $kpiOpen($listA2), 'A open counter drops after the owner resolved report A');

echo sprintf("    [PASS] 14_abuse_reports_scope_smoke.php (%d assertions)\n", TestAssert::$assertions);
