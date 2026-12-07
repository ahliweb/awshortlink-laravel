<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Analytics\AnalyticsService;
use App\Domain\Links\BulkCsvProcessor;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Links\LinkOwnership;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-OWN-001 — Creator-ownership scope for short links (ADR-0009, ACL-OWN-001..006).
 *
 * A link is listed, viewed (QR, analytics, export) and edited only by its creator or an owner account
 * (`is_protected_owner` OR active `platform_owner` assignment) or, since ADR-0010 (DEC-025), a org_admin or
 * approver (full link scope). Everyone else is refused as if the link did not exist.
 */
echo "==> [10] Running Link Creator-Ownership Scope suite (ADR-0009, TST-OWN-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$userA = UuidV7::generate();         // unit_admin, creator of link A
$userB = UuidV7::generate();         // unit_admin, creator of link B
$reviewer = UuidV7::generate();      // approver (links.approve), creates nothing
$roleOwner = UuidV7::generate();     // owner through an active platform_owner assignment (not protected flag)
$revokedOwner = UuidV7::generate();  // platform_owner assignment revoked -> NOT an owner
$expiredOwner = UuidV7::generate();  // platform_owner assignment expired -> NOT an owner
$suspendedOwner = UuidV7::generate(); // protected flag but suspended -> NOT an owner

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), :status, :prot)"
);
foreach ([
    [$userA, 'Staf A Ownership', 'own.a@example.org', 'active', 'false'],
    [$userB, 'Staf B Ownership', 'own.b@example.org', 'active', 'false'],
    [$reviewer, 'Reviewer Ownership', 'own.reviewer@example.org', 'active', 'false'],
    [$roleOwner, 'Owner Lewat Peran', 'own.roleowner@example.org', 'active', 'false'],
    [$revokedOwner, 'Owner Dicabut', 'own.revoked@example.org', 'active', 'false'],
    [$expiredOwner, 'Owner Kedaluwarsa', 'own.expired@example.org', 'active', 'false'],
    [$suspendedOwner, 'Owner Ditangguhkan', 'own.suspended@example.org', 'suspended', 'true'],
] as [$id, $name, $email, $status, $prot]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email, ':status' => $status, ':prot' => $prot]);
}

$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, valid_until, granted_by, approved_by, reason, revoked_at, revoked_by, revoke_reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :until, :granted, :approved, 'TST-OWN-001 fixture', :rev_at, :rev_by, :rev_reason)"
);
$doAssign = static function (string $user, string $roleKey, bool $global, array $extra = []) use ($assign, $roleId, $root, $grantor, $approverOfGrant): void {
    $assign->execute(array_merge([
        ':id' => UuidV7::generate(),
        ':user' => $user,
        ':role' => $roleId($roleKey),
        ':scope' => $global ? 'global' : 'unit_descendants',
        ':unit' => $global ? null : $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':until' => null,
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
        ':rev_at' => null,
        ':rev_by' => null,
        ':rev_reason' => null,
    ], $extra));
};
$doAssign($userA, 'unit_admin', false);
$doAssign($userB, 'unit_admin', false);
$doAssign($reviewer, 'approver', false);
$doAssign($roleOwner, 'platform_owner', true);
$doAssign($revokedOwner, 'unit_admin', false);
$doAssign($revokedOwner, 'platform_owner', true, [':rev_at' => gmdate('Y-m-d H:i:sP'), ':rev_by' => $grantor, ':rev_reason' => 'dicabut']);
$doAssign($expiredOwner, 'unit_admin', false);
$doAssign($expiredOwner, 'platform_owner', true, [
    ':from' => gmdate('Y-m-d H:i:sP', time() - 7200),
    ':until' => gmdate('Y-m-d H:i:sP', time() - 3600),
]);

// ---------------------------------------------------------------------------------------------------------
// 1. Owner-account resolution (ACL-OWN definition)
// ---------------------------------------------------------------------------------------------------------
TestAssert::true(LinkOwnership::resolveOwnerAccount(Migrator::USER_PLATFORM_OWNER), 'Protected owner flag => owner account');
TestAssert::true(LinkOwnership::resolveOwnerAccount($roleOwner), 'Active platform_owner assignment => owner account');
TestAssert::true(!LinkOwnership::resolveOwnerAccount($userA), 'unit_admin is not an owner account');
TestAssert::true(!LinkOwnership::resolveOwnerAccount($reviewer), 'approver is not an owner account');
TestAssert::true(LinkOwnership::resolveFullLinkScope($reviewer), 'approver has full link scope (ADR-0010, DEC-025)');
TestAssert::true(!LinkOwnership::resolveFullLinkScope($userA), 'unit_admin has no full link scope');
TestAssert::true(!LinkOwnership::resolveOwnerAccount($revokedOwner), 'Revoked platform_owner assignment is not owner');
TestAssert::true(!LinkOwnership::resolveOwnerAccount($expiredOwner), 'Expired platform_owner assignment is not owner');
TestAssert::true(!LinkOwnership::resolveOwnerAccount($suspendedOwner), 'Suspended protected owner is not owner (fail closed)');
TestAssert::true(!LinkOwnership::resolveOwnerAccount(null), 'Null actor is not owner');
TestAssert::true(!LinkOwnership::resolveOwnerAccount("x' OR '1'='1"), 'Malformed actor id is not owner');
TestAssert::same('TRUE', LinkOwnership::scopePredicate(true), 'Owner predicate is unrestricted');
TestAssert::same('l.creator_id = :own_actor', LinkOwnership::scopePredicate(false), 'Non-owner predicate filters by creator');
TestAssert::throws(static fn () => LinkOwnership::scopePredicate(false, 'l.creator_id; DROP TABLE x'), 'LINK_OWNERSHIP_INVALID_SQL_IDENTIFIER', 'Predicate rejects unsafe column identifiers');

// ---------------------------------------------------------------------------------------------------------
// 2. Fixtures: each staff member creates one published link + A creates one unpublished draft
// ---------------------------------------------------------------------------------------------------------
$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$create = static function (string $actor, string $slug, bool $publish) use ($html): void {
    $r = Kernel::handle('POST', (Branding::basePath() . '/admin/links/create'), $html($actor), [], [
        'title' => 'Judul ' . $slug,
        'destination_url' => 'https://ahliweb.com/' . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => $publish ? '1' : '',
        'visibility' => 'public',
    ]);
    TestAssert::same(302, $r['status'], "Create {$slug} redirects");
    TestAssert::true(!str_contains($r['headers']['Location'] ?? '', 'msg=err'), "Create {$slug} succeeded");
};
$create($userA, 'milik-staf-a', true);
$create($userB, 'milik-staf-b', true);
$create($userA, 'draf-staf-a', false);

$linkRow = static function (string $slug) use ($mig): array {
    $st = $mig->prepare('SELECT id, creator_id, title, status, visibility, version FROM shortlink.links WHERE slug_normalized = :s');
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$a = $linkRow('milik-staf-a');
$b = $linkRow('milik-staf-b');
$draftA = $linkRow('draf-staf-a');
TestAssert::same($userA, $a['creator_id'], 'Link A creator recorded');
TestAssert::same($userB, $b['creator_id'], 'Link B creator recorded');
TestAssert::same('active', $a['status'], 'Link A published');
TestAssert::same('draft', $draftA['status'], 'Draft A stays draft');

// ---------------------------------------------------------------------------------------------------------
// 3. ACL-OWN-001 link list
// ---------------------------------------------------------------------------------------------------------
$list = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($actor), ['status' => 'all'])['body'];
$listA = $list($userA);
TestAssert::contains('milik-staf-a', $listA, 'Creator A sees own link');
TestAssert::true(!str_contains($listA, 'milik-staf-b'), 'Creator A does NOT see link B');
$listB = $list($userB);
TestAssert::contains('milik-staf-b', $listB, 'Creator B sees own link');
TestAssert::true(!str_contains($listB, 'milik-staf-a'), 'Creator B does NOT see link A');
TestAssert::true(!str_contains($listB, 'draf-staf-a'), 'Creator B does NOT see draft A');
$searchB = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($userB), ['q' => 'staf-a'])['body'];
TestAssert::true(!str_contains($searchB, 'milik-staf-a'), 'Searching for A as B returns nothing');
foreach ([Migrator::USER_PLATFORM_OWNER => 'protected owner', $roleOwner => 'platform_owner role'] as $owner => $label) {
    $listO = $list($owner);
    TestAssert::contains('milik-staf-a', $listO, "Owner ({$label}) sees link A");
    TestAssert::contains('milik-staf-b', $listO, "Owner ({$label}) sees link B");
}
$listRevoked = $list($revokedOwner);
TestAssert::true(!str_contains($listRevoked, 'milik-staf-a') && !str_contains($listRevoked, 'milik-staf-b'), 'Revoked owner sees neither link');

// ---------------------------------------------------------------------------------------------------------
// 4. ACL-OWN-002 admin mutations refuse foreign links and change nothing
// ---------------------------------------------------------------------------------------------------------
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);

$r = $post($userB, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $a['id'], 'title' => 'DIBAJAK', 'destination_url' => '', 'status' => 'archived', 'slug' => '']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'B editing A is refused');
TestAssert::contains(LinkOwnership::DENY_CODE, urldecode((string) ($r['headers']['Location'] ?? '')), 'Refusal reports not found');
$after = $linkRow('milik-staf-a');
TestAssert::same($a['title'], $after['title'], 'Title of A unchanged after foreign edit');
TestAssert::same('active', $after['status'], 'Status of A unchanged after foreign edit');
TestAssert::same($a['version'], $after['version'], 'Version of A unchanged after foreign edit');

$r = $post($userB, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $a['id'], 'visibility' => 'unlisted']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'B hiding A is refused');
TestAssert::same('public', $linkRow('milik-staf-a')['visibility'], 'Visibility of A unchanged');

$r = $post($userB, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $a['id']]);
TestAssert::contains('msg=err_delete', (string) ($r['headers']['Location'] ?? ''), 'B archiving A is refused');
TestAssert::same('active', $linkRow('milik-staf-a')['status'], 'A not archived by B');

$r = $post($userB, (Branding::basePath() . '/admin/links/restore'), ['link_id' => $a['id']]);
TestAssert::contains('msg=err_restore', (string) ($r['headers']['Location'] ?? ''), 'B restoring A is refused');

$st =$mig->prepare('SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :lid AND actor_id = :actor');
$st->execute([':lid' => $a['id'], ':actor' => $userB]);
TestAssert::same(0, (int) $st->fetchColumn(), 'No audit mutation recorded for refused foreign actions');

$r = $post($userA, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $a['id'], 'title' => 'Judul Baru A', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Creator A edits own link');
TestAssert::same('Judul Baru A', $linkRow('milik-staf-a')['title'], 'A title updated by creator');

$r = $post($roleOwner, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $b['id'], 'title' => 'Diubah Owner', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Owner (role) edits link B');
TestAssert::same('Diubah Owner', $linkRow('milik-staf-b')['title'], 'B title updated by owner');

$r = $post(Migrator::USER_PLATFORM_OWNER, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $a['id'], 'visibility' => 'unlisted']);
TestAssert::contains('msg=hidden', (string) ($r['headers']['Location'] ?? ''), 'Protected owner hides link A');
$post(Migrator::USER_PLATFORM_OWNER, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $a['id'], 'visibility' => 'public']);

// ---------------------------------------------------------------------------------------------------------
// 5. ACL-OWN-003 QR (admin screen + download + REST API)
// ---------------------------------------------------------------------------------------------------------
$qrPath = (Branding::basePath() . '/admin/links/') . $a['id'] . '/qr';
TestAssert::same(404, Kernel::handle('GET', $qrPath, $html($userB))['status'], 'B cannot open QR of A');
TestAssert::same(404, Kernel::handle('GET', $qrPath, $html($userB), ['download' => 'svg'])['status'], 'B cannot download QR of A');
TestAssert::same(200, Kernel::handle('GET', $qrPath, $html($userA))['status'], 'A opens own QR');
TestAssert::same(200, Kernel::handle('GET', $qrPath, $html($roleOwner))['status'], 'Owner opens QR of A');
$apiQr = Kernel::handle('GET', (Branding::basePath() . '/api/v1/links/') . $a['id'] . '/qr.svg', ['X-Actor-Id' => $userB]);
TestAssert::same(404, $apiQr['status'], 'API QR of A refused for B as not found');
$apiQrOwn = Kernel::handle('GET', (Branding::basePath() . '/api/v1/links/') . $a['id'] . '/qr.svg', ['X-Actor-Id' => $userA]);
TestAssert::same(200, $apiQrOwn['status'], 'API QR of A allowed for A');

// ---------------------------------------------------------------------------------------------------------
// 6. ACL-OWN-004 analytics (per link, aggregate screen, REST API)
// ---------------------------------------------------------------------------------------------------------
$insStat = $mig->prepare(
    "INSERT INTO shortlink.link_daily_stats (link_id, unit_id, date_utc, channel_code, valid_clicks, suspected_bot, rejected)
     VALUES (:lid, :unit, CURRENT_DATE, '', :v, 0, 0)"
);
$insStat->execute([':lid' => $a['id'], ':unit' => $root, ':v' => 40]);
$insStat->execute([':lid' => $b['id'], ':unit' => $root, ':v' => 70]);

$anPath = (Branding::basePath() . '/admin/links/') . $a['id'] . '/analytics';
TestAssert::same(404, Kernel::handle('GET', $anPath, $html($userB))['status'], 'B cannot open analytics of A');
TestAssert::same(404, Kernel::handle('GET', $anPath, $html($userB), ['export' => 'csv'])['status'], 'B cannot export analytics CSV of A');
TestAssert::same(200, Kernel::handle('GET', $anPath, $html($userA))['status'], 'A opens own analytics');
TestAssert::same(200, Kernel::handle('GET', $anPath, $html(Migrator::USER_PLATFORM_OWNER))['status'], 'Owner opens analytics of A');

$aggA = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/analytics'), $html($userA))['body'];
TestAssert::contains('milik-staf-a', $aggA, 'Aggregate analytics lists own link for A');
TestAssert::true(!str_contains($aggA, 'milik-staf-b'), 'Aggregate analytics hides link B from A');
$aggO = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/analytics'), $html($roleOwner))['body'];
TestAssert::contains('milik-staf-b', $aggO, 'Aggregate analytics lists link B for owner');

$apiB = AnalyticsService::queryDailyStats(actorId: $userA, linkId: (string) $b['id']);
TestAssert::same(0, (int) ($apiB['totals']['valid_clicks'] ?? 0), 'API analytics of B is empty for A');
$apiOwn = AnalyticsService::queryDailyStats(actorId: $userA);
TestAssert::same(40, (int) ($apiOwn['totals']['valid_clicks'] ?? 0), 'API analytics for A totals own link only');
$apiOwner = AnalyticsService::queryDailyStats(actorId: Migrator::USER_PLATFORM_OWNER);
TestAssert::same(110, (int) ($apiOwner['totals']['valid_clicks'] ?? 0), 'API analytics for owner totals every link');

// ---------------------------------------------------------------------------------------------------------
// 7. ACL-OWN-005 domain services and CSV export
// ---------------------------------------------------------------------------------------------------------
$cur = $linkRow('milik-staf-a');
TestAssert::throws(
    static fn () => LinkLifecycleService::updateLinkMetadata($userB, (string) $a['id'], (int) $cur['version'], ['title' => 'X'], 'tst'),
    LinkOwnership::DENY_CODE,
    'Service: B cannot update metadata of A'
);
TestAssert::throws(
    static fn () => LinkLifecycleService::proposeDestination($userB, (string) $a['id'], 'https://ahliweb.com/x', 'tst'),
    LinkOwnership::DENY_CODE,
    'Service: B cannot propose destination of A'
);
TestAssert::throws(
    static fn () => LinkLifecycleService::archiveLink($userB, (string) $a['id'], 'tst'),
    LinkOwnership::DENY_CODE,
    'Service: B cannot archive A'
);
$patch = Kernel::handle('PATCH', (Branding::basePath() . '/api/v1/links/') . $a['id'], ['X-Actor-Id' => $userB, 'If-Match' => '"v' . $cur['version'] . '"'], [], ['title' => 'X']);
TestAssert::same(404, $patch['status'], 'API PATCH of A by B answers 404');
$ok = LinkLifecycleService::updateLinkMetadata($userA, (string) $a['id'], (int) $cur['version'], ['title' => 'Via Layanan'], 'tst');
TestAssert::same('Via Layanan', $ok['title'], 'Service: creator updates own metadata');

$csvA = BulkCsvProcessor::exportScopedCsv($userA);
TestAssert::contains('milik-staf-a', $csvA, 'CSV export of A contains own link');
TestAssert::true(!str_contains($csvA, 'milik-staf-b'), 'CSV export of A excludes link B');
$csvO = BulkCsvProcessor::exportScopedCsv($roleOwner);
TestAssert::true(str_contains($csvO, 'milik-staf-a') && str_contains($csvO, 'milik-staf-b'), 'CSV export of owner contains every link');

// ---------------------------------------------------------------------------------------------------------
// 8. ACL-OWN-006 approval queue: reviewers keep it, others see only their own items
// ---------------------------------------------------------------------------------------------------------
$queue = static fn (string $actor, string $tab): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($actor), ['tab' => $tab])['body'];
$revActive = $queue($reviewer, 'active');
TestAssert::true(str_contains($revActive, 'milik-staf-a') && str_contains($revActive, 'milik-staf-b'), 'Reviewer sees every active link in the queue');
TestAssert::contains('draf-staf-a', $queue($reviewer, 'pending'), 'Reviewer sees draft A pending');
$bActive = $queue($userB, 'active');
TestAssert::contains('milik-staf-b', $bActive, 'B sees own link in the queue');
TestAssert::true(!str_contains($bActive, 'milik-staf-a'), 'B does not see link A in the queue');
TestAssert::true(!str_contains($queue($userB, 'pending'), 'draf-staf-a'), 'B does not see draft A pending');
$revList = $list($reviewer);
// ADR-0010 (DEC-025): approvers have full link scope and get every link in the list and its QR.
TestAssert::true(str_contains($revList, 'milik-staf-a') && str_contains($revList, 'milik-staf-b'), 'Reviewer (approver) gets the link list of others (ADR-0010)');
TestAssert::same(200, Kernel::handle('GET', $qrPath, $html($reviewer))['status'], 'Reviewer (approver) can open QR of A (ADR-0010)');

// Approval goes through approveAndPublish only (no direct-write fallback); a non-reviewer cannot publish someone else's draft.
$r = $post($userB, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $draftA['id']]);
TestAssert::contains('msg=err_forbidden', (string) ($r['headers']['Location'] ?? ''), 'Non-reviewer approve is refused');
TestAssert::same('draft', $linkRow('draf-staf-a')['status'], 'Draft A not published by non-reviewer');

echo sprintf("    [PASS] 10_link_ownership_scope_smoke.php (%d assertions)\n", TestAssert::$assertions);
