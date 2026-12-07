<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Links\LinkExpiry;
use App\Domain\Links\LinkLifecycleService;
use App\Domain\Resolver\ResolveSlug;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-EXP-001 — Link expiry on the create form and at approval (REQ-007, UI-003, UI-007, DEC-024).
 *
 * A high-risk destination is approved only with `links.expires_at` set (HIGH_RISK_REQUIRES_EXPIRY). Before
 * this fix neither the create form nor the approval queue could set it, so such links could never be
 * approved from the admin panel. Now:
 *   - the create form accepts an optional WIB date (`expires_on`, end of day 23:59:59 Asia/Jakarta);
 *   - the independent reviewer can set the missing expiry when approving, inside approveAndPublish,
 *     after RBAC + ABAC + SoD, only when the link has none and only in the future;
 *   - every refusal changes nothing.
 */
echo "==> [17] Running Link Expiry create/approve suite (TST-EXP-001)...\n";

// ---------------------------------------------------------------------------------------------------------
// 0. LinkExpiry input normalisation (pure, fixed clock)
// ---------------------------------------------------------------------------------------------------------
$tz = new DateTimeZone('Asia/Jakarta');
$clock = new DateTimeImmutable('2026-12-05 10:00:00', $tz);
TestAssert::same('2026-12-31T23:59:59+07:00', LinkExpiry::fromWibDate('2026-12-31', $clock), 'A WIB date becomes 23:59:59 +07:00 that day');
TestAssert::same('2026-12-05T23:59:59+07:00', LinkExpiry::fromWibDate('2026-12-05', $clock), 'Today is valid until the end of the day');
TestAssert::same('2026-12-05T23:59:59+07:00', LinkExpiry::fromWibDate(' 2026-12-05 ', $clock), 'Surrounding whitespace is ignored');
TestAssert::same(null, LinkExpiry::fromWibDate('2026-12-04', $clock), 'Yesterday is refused');
TestAssert::same(null, LinkExpiry::fromWibDate('2026-12-05', new DateTimeImmutable('2026-12-05 23:59:59', $tz)), 'Today is refused once the day has ended');
foreach (['', '2027-02-30', '2027-13-01', '2027-00-10', '31/12/2027', '2027-12-31T10:00', '2027-1-5', '20271231', "2027-12-31'--"] as $bad) {
    TestAssert::same(null, LinkExpiry::fromWibDate($bad, $clock), "Malformed date refused: '{$bad}'");
}
TestAssert::true(LinkExpiry::isFutureTimestamp('2026-12-06T00:00:00+07:00', $clock), 'Future timestamp accepted by the service check');
TestAssert::true(!LinkExpiry::isFutureTimestamp('2026-12-05T09:59:59+07:00', $clock), 'Past timestamp refused by the service check');
TestAssert::true(!LinkExpiry::isFutureTimestamp('bukan tanggal', $clock), 'Garbage refused by the service check');
TestAssert::true(!LinkExpiry::isFutureTimestamp('', $clock), 'Empty string refused by the service check');
TestAssert::same('31/12/2026 23.59 WIB', LinkExpiry::formatWib('2026-12-31 16:59:59+00'), 'Stored UTC value is displayed in WIB');
TestAssert::same('', LinkExpiry::formatWib(null), 'No expiry displays nothing');

// ---------------------------------------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------------------------------------
Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$proposer = UuidV7::generate();         // unit_admin: creates links, no links.approve
$reviewer = UuidV7::generate();         // approver: independent reviewer
$approverProposer = UuidV7::generate(); // approver who also proposes a high-risk link
$outsider = UuidV7::generate();         // unit_admin: neither reviewer nor creator

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$proposer, 'Pengaju EXP', 'exp.proposer@example.org'],
    [$reviewer, 'Peninjau EXP', 'exp.reviewer@example.org'],
    [$approverProposer, 'Peninjau Pengaju EXP', 'exp.both@example.org'],
    [$outsider, 'Staf Lain EXP', 'exp.outsider@example.org'],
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
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, :granted, :approved, 'TST-EXP-001 fixture')"
);
foreach ([[$proposer, 'unit_admin'], [$reviewer, 'approver'], [$approverProposer, 'approver'], [$approverProposer, 'unit_admin'], [$outsider, 'unit_admin']] as [$u, $role]) {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $u,
        ':role' => $roleId($role),
        ':unit' => $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$queue = static fn (string $actor): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($actor), ['tab' => 'pending'])['body'];

const EXP_HOST_LOW = 'https://ahliweb.com/';
const EXP_HOST_MEDIUM = 'https://portal.example.go.id/';
const EXP_HOST_HIGH = 'https://www.example.com/';

$todayWib = new DateTimeImmutable('now', $tz);
$future = $todayWib->modify('+30 days')->format('Y-m-d');
$future2 = $todayWib->modify('+60 days')->format('Y-m-d');
$yesterday = $todayWib->modify('-1 day')->format('Y-m-d');

$createRaw = static function (string $actor, string $slug, string $hostPrefix, string $expiresOn) use ($post): array {
    return $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => $hostPrefix . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => '1',
        'visibility' => 'public',
        'expires_on' => $expiresOn,
    ]);
};
$create = static function (string $actor, string $slug, string $hostPrefix, string $expiresOn = '') use ($createRaw, $loc): void {
    $r = $createRaw($actor, $slug, $hostPrefix, $expiresOn);
    TestAssert::same(302, $r['status'], "Create {$slug} redirects");
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Create {$slug} succeeded: " . $loc($r));
};
$link = static function (string $slug) use ($mig): array {
    $st = $mig->prepare(
        "SELECT l.id, l.status, l.version, l.published_at,
                to_char(l.expires_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI:SS') AS expires_wib,
                d.status AS dest_status, d.risk_class, d.proposed_by, d.approved_by
         FROM shortlink.links l JOIN shortlink.link_destinations d ON d.link_id = l.id
         WHERE l.slug_normalized = :s ORDER BY d.version DESC LIMIT 1"
    );
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$count = static function (string $sql, array $p) use ($mig): int {
    $st = $mig->prepare($sql);
    $st->execute($p);
    return (int) $st->fetchColumn();
};
$approvals = static fn (string $linkId, string $action): int => $count(
    'SELECT count(*) FROM shortlink.link_approvals WHERE link_id = :l AND action = :a',
    [':l' => $linkId, ':a' => $action]
);
$audits = static fn (string $linkId, string $action): int => $count(
    'SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = :a',
    [':l' => $linkId, ':a' => $action]
);
/** Everything an approval could touch, to prove a refusal changes nothing. */
$snapshot = static function (string $slug) use ($link, $approvals, $audits): array {
    $l = $link($slug);
    return [
        'status' => $l['status'], 'version' => $l['version'], 'published_at' => $l['published_at'],
        'expires_wib' => $l['expires_wib'], 'dest_status' => $l['dest_status'], 'approved_by' => $l['approved_by'],
        'approve_rows' => $approvals((string) $l['id'], 'approve'),
        'approved_audit' => $audits((string) $l['id'], 'links.approved_and_published'),
    ];
};
$rowFor = static function (string $html, string $slug): string {
    $pos = strpos($html, (Branding::basePath() . '/') . $slug . '<');
    if ($pos === false) {
        return '';
    }
    $end = strpos($html, '</tr>', $pos);
    return substr($html, $pos, ($end === false ? 1200 : $end - $pos));
};

// ---------------------------------------------------------------------------------------------------------
// 1. Create form (UI-003): optional WIB expiry date
// ---------------------------------------------------------------------------------------------------------
$form = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links/create'), $html($proposer))['body'];
TestAssert::contains('type="date" id="create-expires-on" name="expires_on"', $form, 'Create form renders the expiry date input');
TestAssert::contains('<label for="create-expires-on">Tanggal Kedaluwarsa', $form, 'Expiry input has a visible label');
TestAssert::contains('min="' . LinkExpiry::todayWib() . '"', $form, 'Expiry input cannot pick a past date in the browser');
TestAssert::contains('aria-describedby="create-expires-on-help"', $form, 'Expiry input is tied to its help text');
TestAssert::contains('wajib untuk tujuan berisiko tinggi', $form, 'Form says expiry is mandatory for high-risk destinations');
TestAssert::true(!str_contains($form, 'name="expires_on" required'), 'Expiry is optional on the create form');

$create($proposer, 'exp-low-dated', EXP_HOST_LOW, $future);
$create($proposer, 'exp-high-dated', EXP_HOST_HIGH, $future);
$create($proposer, 'exp-high-open', EXP_HOST_HIGH);
$create($proposer, 'exp-medium-open', EXP_HOST_MEDIUM);
$create($approverProposer, 'exp-high-own', EXP_HOST_HIGH);

$lowDated = $link('exp-low-dated');
TestAssert::same(['active', 'current', 'low'], [$lowDated['status'], $lowDated['dest_status'], $lowDated['risk_class']], 'Low-risk publish-now link with expiry is active');
TestAssert::same($future . ' 23:59:59', $lowDated['expires_wib'], 'Create stores the date as 23:59:59 WIB');
$highDated = $link('exp-high-dated');
TestAssert::same(['draft', 'pending_review', 'high'], [$highDated['status'], $highDated['dest_status'], $highDated['risk_class']], 'High-risk link with expiry waits for review');
TestAssert::same($future . ' 23:59:59', $highDated['expires_wib'], 'High-risk link keeps the creator-chosen expiry');
$highOpen = $link('exp-high-open');
TestAssert::same(['draft', 'pending_review', 'high'], [$highOpen['status'], $highOpen['dest_status'], $highOpen['risk_class']], 'High-risk link without expiry waits for review');
TestAssert::same(null, $highOpen['expires_wib'], 'Empty expiry stays NULL');
$mediumOpen = $link('exp-medium-open');
TestAssert::same(['draft', 'pending_review', 'medium'], [$mediumOpen['status'], $mediumOpen['dest_status'], $mediumOpen['risk_class']], 'Medium-risk link waits for review');
$highOwn = $link('exp-high-own');

// The creation audit is written in the same transaction (one draft_created / published_direct event each).
TestAssert::same(1, $audits((string) $lowDated['id'], 'links.published_direct'), 'Dated low-risk creation audited');
TestAssert::same(1, $audits((string) $highOpen['id'], 'links.draft_created'), 'High-risk creation audited');

// Invalid dates are refused before anything is written
$linksBefore = $count('SELECT count(*) FROM shortlink.links', []);
foreach (['exp-bad-past' => $yesterday, 'exp-bad-overflow' => '2027-02-30', 'exp-bad-format' => '31/12/2027'] as $slug => $bad) {
    $r = $createRaw($proposer, $slug, EXP_HOST_HIGH, $bad);
    TestAssert::contains((Branding::basePath() . '/admin/links/create?msg=err_expiry'), $loc($r), "Create with invalid expiry '{$bad}' is refused");
    TestAssert::same(0, $count('SELECT count(*) FROM shortlink.links WHERE slug_normalized = :s', [':s' => $slug]), "{$slug}: no link row");
    TestAssert::same(0, $count('SELECT count(*) FROM shortlink.reserved_slugs WHERE slug_normalized = :s', [':s' => $slug]), "{$slug}: slug not reserved");
}
TestAssert::same($linksBefore, $count('SELECT count(*) FROM shortlink.links', []), 'Refused creates wrote no links');
$errPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links/create'), $html($proposer), ['msg' => 'err_expiry'])['body'];
TestAssert::contains('Tanggal kedaluwarsa tidak valid', $errPage, 'err_expiry banner on the create form');

// The dated active link resolves (expiry in the future)
$resolverDb = PostgreSql::resolver();
$res = ResolveSlug::resolve('GET', 'exp-low-dated', ['User-Agent' => 'Mozilla/5.0 Chrome/130.0'], $resolverDb);
TestAssert::same(302, $res['http_status'], 'Active link with a future expiry resolves (302)');

// ---------------------------------------------------------------------------------------------------------
// 2. Review queue (UI-007): date field only where the reviewer must supply it
// ---------------------------------------------------------------------------------------------------------
$revQ = $queue($reviewer);
$openRow = $rowFor($revQ, 'exp-high-open');
$hid = (string) $highOpen['id'];
TestAssert::contains(('action="' . Branding::basePath() . '/admin/approvals/approve"'), $openRow, 'Reviewer gets an approve form for the open high-risk item');
TestAssert::contains('<label for="expires-on-' . $hid . '"', $openRow, 'Date field has a per-row label');
TestAssert::contains('Risiko tinggi: wajib ada tanggal kedaluwarsa', $openRow, 'Label explains why the date is needed');
TestAssert::contains('type="date" id="expires-on-' . $hid . '" name="expires_on" required min="' . LinkExpiry::todayWib() . '"', $openRow, 'Required date field with a min date');
$datedRow = $rowFor($revQ, 'exp-high-dated');
TestAssert::contains('Kedaluwarsa: ' . date('d/m/Y', strtotime($future)) . ' 23.59 WIB', $datedRow, 'Existing expiry is shown in WIB');
TestAssert::true(!str_contains($datedRow, 'name="expires_on"'), 'No date field when the link already has an expiry');
TestAssert::true(!str_contains($rowFor($revQ, 'exp-medium-open'), 'name="expires_on"'), 'No date field for a medium-risk item');
$propQ = $queue($proposer);
$propRow = $rowFor($propQ, 'exp-high-open');
TestAssert::true($propRow !== '' && !str_contains($propRow, 'name="expires_on"') && !str_contains($propRow, (Branding::basePath() . '/admin/approvals/approve')), 'Non-reviewer proposer gets neither form nor date field');
$bothRow = $rowFor($queue($approverProposer), 'exp-high-own');
TestAssert::true($bothRow !== '' && !str_contains($bothRow, 'name="expires_on"'), 'Proposer-reviewer gets no date field on own high-risk item (SoD)');

// ---------------------------------------------------------------------------------------------------------
// 3. Refusals change nothing
// ---------------------------------------------------------------------------------------------------------
$watched = ['exp-high-open', 'exp-high-dated', 'exp-medium-open', 'exp-high-own'];
$before = [];
foreach ($watched as $s) {
    $before[$s] = $snapshot($s);
}

$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid]);
TestAssert::contains('msg=err_expiry_required', $loc($r), 'High-risk without expiry and without a date is still refused');
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid, 'expires_on' => '']);
TestAssert::contains('msg=err_expiry_required', $loc($r), 'An empty date counts as no date');
foreach ([$yesterday, '2027-02-30', 'bukan-tanggal'] as $bad) {
    $r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid, 'expires_on' => $bad]);
    TestAssert::contains('msg=err_expiry_invalid', $loc($r), "Reviewer date '{$bad}' is refused as invalid");
}
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => (string) $highDated['id'], 'expires_on' => $future2]);
TestAssert::contains('msg=err_expiry_invalid', $loc($r), 'Reviewer cannot overwrite an expiry the link already has');
$r = $post($proposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid, 'expires_on' => $future]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Creator without links.approve cannot approve by supplying a date');
$r = $post($outsider, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid, 'expires_on' => $future]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Outsider cannot approve by supplying a date');
$r = $post($approverProposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => (string) $highOwn['id'], 'expires_on' => $future]);
TestAssert::contains('msg=err_sod', $loc($r), 'Proposer-reviewer cannot approve own high-risk link by supplying a date (SoD)');

// Service-level checks, independent of the form helper
TestAssert::throws(
    static fn () => LinkLifecycleService::approveAndPublish($reviewer, $hid, expiresAt: 'bukan tanggal'),
    'INVALID_EXPIRY',
    'Service refuses an unparseable expiry'
);
TestAssert::throws(
    static fn () => LinkLifecycleService::approveAndPublish($reviewer, $hid, expiresAt: gmdate('Y-m-d\TH:i:s\Z', time() - 60)),
    'INVALID_EXPIRY',
    'Service refuses a past expiry'
);
TestAssert::throws(
    static fn () => LinkLifecycleService::approveAndPublish($reviewer, (string) $highDated['id'], expiresAt: $future2 . 'T23:59:59+07:00'),
    'EXPIRY_ALREADY_SET',
    'Service refuses to overwrite an existing expiry'
);
TestAssert::throws(
    static fn () => LinkLifecycleService::approveAndPublish($approverProposer, (string) $highOwn['id'], expiresAt: $future . 'T23:59:59+07:00'),
    'SOD_SELF_APPROVAL',
    'Service SoD check runs before the expiry is applied'
);

foreach ($watched as $s) {
    TestAssert::same($before[$s], $snapshot($s), "Refused approvals changed nothing for {$s}");
}

// Banners
$banner = static fn (string $key): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($reviewer), ['tab' => 'pending', 'msg' => $key])['body'];
TestAssert::contains('Tanggal Kedaluwarsa Tidak Valid', $banner('err_expiry_invalid'), 'err_expiry_invalid banner');
TestAssert::contains('Tanggal Kedaluwarsa Diperlukan', $banner('err_expiry_required'), 'err_expiry_required banner still shown');

// ---------------------------------------------------------------------------------------------------------
// 4. Successful approvals
// ---------------------------------------------------------------------------------------------------------
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $hid, 'expires_on' => $future]);
TestAssert::contains('msg=approved', $loc($r), 'Reviewer approves the high-risk link while setting its expiry');
$after = $link('exp-high-open');
TestAssert::same(['active', 'current'], [$after['status'], $after['dest_status']], 'High-risk link active, destination current');
TestAssert::same($reviewer, $after['approved_by'], 'approved_by is the reviewer');
TestAssert::same($future . ' 23:59:59', $after['expires_wib'], 'Reviewer-set expiry stored as 23:59:59 WIB');
TestAssert::same(1, $approvals($hid, 'approve'), "One link_approvals 'approve' row");
TestAssert::same(1, $count(
    "SELECT count(*) FROM shortlink.link_approvals WHERE link_id = :l AND action = 'approve' AND actor_id = :a AND reason LIKE '%kedaluwarsa ditetapkan peninjau%'",
    [':l' => $hid, ':a' => $reviewer]
), 'Approval row records that the reviewer set the expiry');
TestAssert::same(1, $count(
    "SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = 'links.approved_and_published' AND actor_id = :a AND reason LIKE '%kedaluwarsa ditetapkan peninjau%'",
    [':l' => $hid, ':a' => $reviewer]
), 'Hash-chained approval audit records the reviewer-set expiry');
$res = ResolveSlug::resolve('GET', 'exp-high-open', ['User-Agent' => 'Mozilla/5.0 Chrome/130.0'], $resolverDb);
TestAssert::same(302, $res['http_status'], 'Approved high-risk link resolves while unexpired');
TestAssert::same(EXP_HOST_HIGH . 'exp-high-open', $res['location'], 'Resolves to the approved destination');

$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => (string) $highDated['id']]);
TestAssert::contains('msg=approved', $loc($r), 'High-risk link with a creator-set expiry approves without a date field');
$after = $link('exp-high-dated');
TestAssert::same('active', $after['status'], 'Creator-dated high-risk link is active');
TestAssert::same($future . ' 23:59:59', $after['expires_wib'], 'Creator-set expiry unchanged by approval');
TestAssert::same(0, $count(
    "SELECT count(*) FROM shortlink.link_approvals WHERE link_id = :l AND reason LIKE '%kedaluwarsa ditetapkan peninjau%'",
    [':l' => (string) $highDated['id']]
), 'No reviewer-expiry note when the reviewer set nothing');

$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => (string) $mediumOpen['id']]);
TestAssert::contains('msg=approved', $loc($r), 'Medium-risk link approves without expiry (unchanged behaviour)');
TestAssert::same(null, $link('exp-medium-open')['expires_wib'], 'Medium-risk link keeps no expiry');

// ---------------------------------------------------------------------------------------------------------
// 5. Hash chain intact
// ---------------------------------------------------------------------------------------------------------
$report = RlsContext::systemGlobal(Migrator::USER_PLATFORM_OWNER)->run(static fn (PDO $db): array => AuditChainVerifier::verify($db));
TestAssert::true($report['valid'], 'Audit hash chain valid after the expiry flows');

echo sprintf("    [PASS] 17_link_expiry_create_approve_smoke.php (%d assertions)\n", TestAssert::$assertions);
