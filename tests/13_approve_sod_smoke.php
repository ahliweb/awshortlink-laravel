<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Links\LinkLifecycleService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-APR-001 — Admin approval queue without a direct-write fallback (ADR-0009, ACL-OWN-006, POL-LINK-SOD).
 *
 * POST <base>/admin/approvals/approve must go through LinkLifecycleService::approveAndPublish only
 * (RBAC + ABAC POL-LINK-SOD + application SoD check + DB CHECK + link_approvals + hash-chained audit).
 * A refused approval changes nothing and is mapped to a clear banner key on UI-006.
 */
echo "==> [13] Running Approval Queue SoD / no-fallback suite (TST-APR-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$proposer = UuidV7::generate();      // unit_admin: creates the links, no links.approve
$reviewer = UuidV7::generate();      // approver: independent reviewer
$approverProposer = UuidV7::generate(); // approver who also creates a link (proposer and reviewer in one)
$outsider = UuidV7::generate();      // unit_admin: not a reviewer, not the creator

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
foreach ([
    [$proposer, 'Pengaju APR', 'apr.proposer@example.org'],
    [$reviewer, 'Peninjau APR', 'apr.reviewer@example.org'],
    [$approverProposer, 'Peninjau Pengaju APR', 'apr.both@example.org'],
    [$outsider, 'Staf Lain APR', 'apr.outsider@example.org'],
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
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, :granted, :approved, 'TST-APR-001 fixture')"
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
$queue = static fn (string $actor, array $q = []): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($actor), array_merge(['tab' => 'pending'], $q))['body'];

const HOST_LOW = 'https://ahliweb.com/';
const HOST_MEDIUM = 'https://portal.example.go.id/';
const HOST_HIGH = 'https://www.example.com/';

$create = static function (string $actor, string $slug, string $hostPrefix, bool $publishNow) use ($post, $loc): void {
    $r = $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => $hostPrefix . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => $publishNow ? '1' : '',
        'visibility' => 'public',
    ]);
    TestAssert::same(302, $r['status'], "Create {$slug} redirects");
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Create {$slug} succeeded: " . $loc($r));
};
$link = static function (string $slug) use ($mig): array {
    $st = $mig->prepare(
        'SELECT l.id, l.status, l.version, l.published_at, l.current_destination_id, d.status AS dest_status,
                d.risk_class, d.proposed_by, d.approved_by
         FROM shortlink.links l JOIN shortlink.link_destinations d ON d.link_id = l.id
         WHERE l.slug_normalized = :s ORDER BY d.version DESC LIMIT 1'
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
/** Snapshot of everything an approval could touch, to prove a refusal changes nothing. */
$snapshot = static function (string $slug) use ($link, $approvals, $audits): array {
    $l = $link($slug);
    return [
        'status' => $l['status'], 'version' => $l['version'], 'published_at' => $l['published_at'],
        'dest_status' => $l['dest_status'], 'approved_by' => $l['approved_by'],
        'approve_rows' => $approvals((string) $l['id'], 'approve'),
        'approved_audit' => $audits((string) $l['id'], 'links.approved_and_published'),
    ];
};

// ---------------------------------------------------------------------------------------------------------
// 1. Reproduction of the admin-created queue items (why did the fallback exist?)
// ---------------------------------------------------------------------------------------------------------
$create($proposer, 'apr-a-draft-low', HOST_LOW, false);      // (a) draft, no publish_now -> destination 'proposed'
$create($proposer, 'apr-b-medium', HOST_MEDIUM, true);       // (b) publish_now but medium risk -> 'pending_review'
$create($proposer, 'apr-c-active-low', HOST_LOW, true);      // (c) low-risk publish_now -> already active
$create($proposer, 'apr-d-high', HOST_HIGH, true);           // (d) high risk, no expiry
$create($approverProposer, 'apr-e-own-medium', HOST_MEDIUM, true);
$create($approverProposer, 'apr-f-own-low', HOST_LOW, false);
$create(Migrator::USER_PLATFORM_OWNER, 'apr-g-owner-medium', HOST_MEDIUM, true);

$a = $link('apr-a-draft-low');
$b = $link('apr-b-medium');
$c = $link('apr-c-active-low');
$d = $link('apr-d-high');
$e = $link('apr-e-own-medium');
$g = $link('apr-g-owner-medium');
TestAssert::same(['draft', 'proposed', 'low'], [$a['status'], $a['dest_status'], $a['risk_class']], '(a) draft/proposed/low');
TestAssert::same(['draft', 'pending_review', 'medium'], [$b['status'], $b['dest_status'], $b['risk_class']], '(b) draft/pending_review/medium');
TestAssert::same(['active', 'current', 'low'], [$c['status'], $c['dest_status'], $c['risk_class']], '(c) active/current/low');
TestAssert::same(['draft', 'pending_review', 'high'], [$d['status'], $d['dest_status'], $d['risk_class']], '(d) draft/pending_review/high');

// ---------------------------------------------------------------------------------------------------------
// 2. Queue contents and button visibility (server-rendered convenience only)
// ---------------------------------------------------------------------------------------------------------
$formFor = static fn (string $html, string $linkId): bool => str_contains($html, 'name="link_id" value="' . $linkId . '"')
    && str_contains($html, ('action="' . Branding::basePath() . '/admin/approvals/approve"'));
$rowFor = static function (string $html, string $slug): string {
    $pos = strpos($html, (Branding::basePath() . '/') . $slug . '<');
    if ($pos === false) {
        return '';
    }
    $end = strpos($html, '</tr>', $pos);
    return substr($html, $pos, ($end === false ? 600 : $end - $pos));
};

$revQ = $queue($reviewer);
foreach (['apr-a-draft-low' => $a, 'apr-b-medium' => $b, 'apr-d-high' => $d, 'apr-e-own-medium' => $e] as $slug => $row) {
    TestAssert::true(str_contains($revQ, (Branding::basePath() . '/') . $slug), "Reviewer sees {$slug} in the pending queue");
    TestAssert::true($formFor($rowFor($revQ, $slug), (string) $row['id']), "Independent reviewer gets the approve button for {$slug}");
}
TestAssert::contains('Setujui &amp; Terbitkan', $rowFor($revQ, 'apr-a-draft-low'), 'Approve button label rendered');

// Proposer who is also a reviewer: button for own low-risk, no button for own medium risk
$bothQ = $queue($approverProposer);
TestAssert::true($formFor($rowFor($bothQ, 'apr-f-own-low'), (string) $link('apr-f-own-low')['id']), 'Proposer-reviewer keeps the button for own LOW-risk item');
$ownMedRow = $rowFor($bothQ, 'apr-e-own-medium');
TestAssert::true($ownMedRow !== '' && !str_contains($ownMedRow, (Branding::basePath() . '/admin/approvals/approve')), 'Proposer-reviewer gets NO approve form for own medium-risk item');
TestAssert::contains('Tidak dapat menyetujui sendiri (SoD)', $ownMedRow, 'Own medium-risk item shows the SoD label');
TestAssert::true($formFor($rowFor($bothQ, 'apr-b-medium'), (string) $b['id']), 'Proposer-reviewer gets the button for someone else medium-risk item');

// Non-reviewer sees only own items, without a button
$propQ = $queue($proposer);
$ownRow = $rowFor($propQ, 'apr-b-medium');
TestAssert::true($ownRow !== '' && !str_contains($ownRow, (Branding::basePath() . '/admin/approvals/approve')), 'Non-reviewer proposer gets no approve form on own item');
TestAssert::contains('Menunggu peninjau independen', $ownRow, 'Non-reviewer sees the explanatory label');
TestAssert::true(!str_contains($propQ, (Branding::basePath() . '/admin/approvals/approve')), 'Non-reviewer queue has no approve form at all');
$outQ = $queue($outsider);
TestAssert::true(!str_contains($outQ, 'apr-b-medium') && !str_contains($outQ, (Branding::basePath() . '/admin/approvals/approve')), 'Outsider sees no foreign items and no approve form');
// Owner account who proposed nothing gets buttons; the platform owner as proposer of a medium item would not
TestAssert::true($formFor($rowFor($queue(Migrator::USER_PLATFORM_OWNER), 'apr-b-medium'), (string) $b['id']), 'Owner account gets the approve button for others items');

// ---------------------------------------------------------------------------------------------------------
// 3. Refusals change nothing (non-reviewer, self-approval, high risk without expiry)
// ---------------------------------------------------------------------------------------------------------
$before = [];
foreach (['apr-a-draft-low', 'apr-b-medium', 'apr-d-high', 'apr-e-own-medium'] as $s) {
    $before[$s] = $snapshot($s);
}

$r = $post($outsider, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $a['id']]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Non-reviewer (outsider) approve is refused as forbidden');
$r = $post($proposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $a['id']]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Creator without links.approve cannot approve own draft (no fallback)');
$r = $post($proposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $b['id']]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Creator without links.approve cannot approve own medium-risk link');
$r = $post($outsider, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => UuidV7::generate()]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Non-reviewer gets the same refusal for an unknown id (no existence oracle)');
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => UuidV7::generate()]);
TestAssert::contains('msg=err_approve', $loc($r), 'Reviewer approving an unknown id gets the generic error');

$r = $post($approverProposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $e['id']]);
TestAssert::contains('msg=err_sod', $loc($r), 'Proposer-reviewer approving own medium-risk link is refused as SoD');
// ADR-0010 (DEC-026): owner accounts and org_admin are SoD-exempt and may approve their own medium/high-risk item.
TestAssert::true($formFor($rowFor($queue(Migrator::USER_PLATFORM_OWNER), 'apr-g-owner-medium'), (string) $g['id']), 'Owner (SoD-exempt) gets the approve button for own medium-risk item');
$r = $post(Migrator::USER_PLATFORM_OWNER, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $g['id']]);
TestAssert::contains('msg=approved', $loc($r), 'Owner account (SoD-exempt) approves own medium-risk link (ADR-0010)');

$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $d['id']]);
TestAssert::contains('msg=err_expiry_required', $loc($r), 'High-risk link without expiry is refused even for an independent reviewer');
TestAssert::contains('Risiko tinggi: wajib ada tanggal kedaluwarsa', $rowFor($revQ, 'apr-d-high'), 'Queue hints that the high-risk item needs an expiry');

foreach (['apr-a-draft-low', 'apr-b-medium', 'apr-d-high', 'apr-e-own-medium'] as $s2) {
    TestAssert::same($before[$s2], $snapshot($s2), "Refused approvals changed nothing for {$s2}");
}
TestAssert::same(0, $approvals((string) $a['id'], 'approve'), 'No approve row written by refused attempts (a)');
TestAssert::same(0, $audits((string) $d['id'], 'links.approved_and_published'), 'No approval audit written by refused attempts (d)');
$gAfter = $link('apr-g-owner-medium');
TestAssert::same(['active', 'current'], [$gAfter['status'], $gAfter['dest_status']], 'Owner self-approval published the link (SoD-exempt)');
TestAssert::same(Migrator::USER_PLATFORM_OWNER, $gAfter['approved_by'], 'Owner self-approval: approved_by is the proposer');
TestAssert::same(1, $approvals((string) $g['id'], 'approve'), 'Owner self-approval recorded in link_approvals');
TestAssert::same(1, $audits((string) $g['id'], 'links.approved_and_published'), 'Owner self-approval audited');

// Banners on UI-006
$banner = static fn (string $key): string => (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($reviewer), ['tab' => 'pending', 'msg' => $key])['body'];
TestAssert::contains('Pemisahan Tugas (SoD)', $banner('err_sod'), 'err_sod banner');
TestAssert::contains('Tanggal Kedaluwarsa Diperlukan', $banner('err_expiry_required'), 'err_expiry_required banner');
TestAssert::contains('Akses Ditolak', $banner('err_forbidden'), 'err_forbidden banner');
TestAssert::contains('Verifikasi Ganda (MFA) Diperlukan', $banner('err_mfa_required'), 'err_mfa_required banner (existing)');
TestAssert::contains('Gagal memproses persetujuan tautan', $banner('err_approve'), 'err_approve banner');

// ---------------------------------------------------------------------------------------------------------
// 4. Independent reviewer approves (a) and (b) through approveAndPublish
// ---------------------------------------------------------------------------------------------------------
foreach (['apr-a-draft-low' => $a, 'apr-b-medium' => $b] as $slug => $row) {
    $r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $row['id']]);
    TestAssert::contains('msg=approved', $loc($r), "Independent reviewer approves {$slug}");
    $after = $link($slug);
    TestAssert::same('active', $after['status'], "{$slug} is active");
    TestAssert::same('current', $after['dest_status'], "{$slug} destination is current");
    TestAssert::same($reviewer, $after['approved_by'], "{$slug} approved_by is the reviewer");
    TestAssert::true($after['approved_by'] !== $after['proposed_by'], "{$slug} approver differs from proposer");
    TestAssert::true($after['published_at'] !== null, "{$slug} has published_at");
    TestAssert::same(1, $approvals((string) $row['id'], 'approve'), "{$slug}: one link_approvals 'approve' row");
    TestAssert::same(1, $audits((string) $row['id'], 'links.approved_and_published'), "{$slug}: one hash-chained approval audit row");
    TestAssert::same(1, $count(
        "SELECT count(*) FROM shortlink.link_approvals WHERE link_id = :l AND action = 'approve' AND actor_id = :a",
        [':l' => $row['id'], ':a' => $reviewer]
    ), "{$slug}: approval row attributes the reviewer");
    TestAssert::same(1, $count(
        "SELECT count(*) FROM shortlink.reserved_slugs WHERE initial_link_id = :l AND reason = 'published'",
        [':l' => $row['id']]
    ), "{$slug}: slug tombstone upgraded to published");
}
$afterQ = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($reviewer), ['tab' => 'pending', 'msg' => 'approved'])['body'];
TestAssert::contains('berhasil disetujui', $afterQ, 'Success banner');
TestAssert::true(!str_contains($rowFor($afterQ, 'apr-a-draft-low'), 'apr-a-draft-low'), 'Approved item left the pending queue');

// Proposer-reviewer may approve own LOW-risk item (SoD applies to medium/high only)
$f = $link('apr-f-own-low');
$r = $post($approverProposer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $f['id']]);
TestAssert::contains('msg=approved', $loc($r), 'Proposer-reviewer approves own low-risk item (policy allows)');
TestAssert::same('active', $link('apr-f-own-low')['status'], 'Own low-risk item active');
TestAssert::same(1, $approvals((string) $f['id'], 'approve'), 'Own low-risk approval recorded in link_approvals');

// Independent reviewer approves the other proposer's medium item
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $e['id']]);
TestAssert::contains('msg=approved', $loc($r), 'Independent reviewer approves proposer-reviewer medium-risk item');

// High risk with an expiry set (out of band, as the admin UI has no expiry field) is approvable
$mig->prepare("UPDATE shortlink.links SET expires_at = now() + interval '30 days' WHERE id = :id")->execute([':id' => $d['id']]);
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $d['id']]);
TestAssert::contains('msg=approved', $loc($r), 'High-risk link with expiry is approved by independent reviewer');
TestAssert::same(1, $approvals((string) $d['id'], 'approve'), 'High-risk approval recorded');

// (c) already-active low-risk link: not in the pending queue, outsider approve refused, nothing changes
TestAssert::true(!str_contains($queue($reviewer), (Branding::basePath() . '/apr-c-active-low')), '(c) active link is not offered in the pending tab');
$beforeC = $snapshot('apr-c-active-low');
$r = $post($outsider, (Branding::basePath() . '/admin/approvals/approve'), ['link_id' => $c['id']]);
TestAssert::contains('msg=err_forbidden', $loc($r), '(c) outsider approve of an active link is refused');
TestAssert::same($beforeC, $snapshot('apr-c-active-low'), '(c) unchanged after refusal');

// ---------------------------------------------------------------------------------------------------------
// 5. suspend / reinstate handlers: service-only, no silent failure, no direct write
// ---------------------------------------------------------------------------------------------------------
$r = $post($outsider, (Branding::basePath() . '/admin/approvals/suspend'), ['link_id' => $c['id'], 'reason' => 'x']);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Outsider suspend is refused');
TestAssert::same('active', $link('apr-c-active-low')['status'], 'Refused suspend changed nothing');
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/suspend'), ['link_id' => $c['id'], 'reason' => 'Uji penangguhan APR']);
TestAssert::contains('msg=suspended', $loc($r), 'Reviewer suspends an active link through the service');
TestAssert::same('suspended', $link('apr-c-active-low')['status'], 'Link suspended');
TestAssert::same(1, $approvals((string) $c['id'], 'emergency_suspend'), 'Suspend recorded in link_approvals');
TestAssert::same(1, $audits((string) $c['id'], 'links.emergency_suspended'), 'Suspend audited');
$r = $post($outsider, (Branding::basePath() . '/admin/approvals/reinstate'), ['link_id' => $c['id']]);
TestAssert::contains('msg=err_forbidden', $loc($r), 'Outsider reinstate is refused');
TestAssert::same('suspended', $link('apr-c-active-low')['status'], 'Refused reinstate changed nothing');
$r = $post($reviewer, (Branding::basePath() . '/admin/approvals/reinstate'), ['link_id' => $c['id']]);
TestAssert::contains('msg=reinstated', $loc($r), 'Reviewer reinstates through the service');
TestAssert::same('active', $link('apr-c-active-low')['status'], 'Link active again');
TestAssert::same(1, $audits((string) $c['id'], 'links.reinstated'), 'Reinstate audited');
TestAssert::contains('Gagal menangguhkan tautan', $banner('err_suspend'), 'err_suspend banner');
TestAssert::contains('Gagal memulihkan tautan', $banner('err_reinstate'), 'err_reinstate banner');

// ---------------------------------------------------------------------------------------------------------
// 6. Hash chain intact and no direct-write code left in the review handlers
// ---------------------------------------------------------------------------------------------------------
$report = RlsContext::systemGlobal(Migrator::USER_PLATFORM_OWNER)->run(static fn (PDO $db): array => AuditChainVerifier::verify($db));
TestAssert::true($report['valid'], 'Audit hash chain valid after the approval flows');

$src = (string) file_get_contents(dirname(__DIR__) . '/app/Http/Kernel.php');
$from = strpos($src, "// Action POST <base>/admin/approvals/approve");
$to = strpos($src, "// Action POST <base>/admin/units/create");
TestAssert::true($from !== false && $to !== false && $to > $from, 'Review handler block located');
$block = substr($src, (int) $from, (int) $to - (int) $from);
TestAssert::true(preg_match('/\b(UPDATE|INSERT|DELETE)\b/i', $block) !== 1, 'Review handlers contain no direct SQL writes');
TestAssert::true(!str_contains($block, 'RlsContext::systemGlobal'), 'Review handlers do not open their own write transaction');

echo sprintf("    [PASS] 13_approve_sod_smoke.php (%d assertions)\n", TestAssert::$assertions);
