<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Links\LinkExpiry;
use App\Domain\Links\LinkLifecycleService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-EXP-002 — Expiry on the admin link EDIT form (REQ-007, UI-003, DEC-024 follow-up).
 *
 * Owner decision: for an ACTIVE high-risk link the expiry may only be moved EARLIER; extending or removing it
 * must go through a reviewer. Drafts/pending links may choose any future date.
 *   - field absent from the POST: expiry unchanged;
 *   - invalid/past date: err_expiry, nothing saved;
 *   - draft / submitted / active low-medium risk: set, change or clear;
 *   - active or suspended high-risk: earlier or equal allowed; later only for a reviewer (links.approve) who is not
 *     the proposer of the current destination (err_expiry_extend otherwise); removal never (err_expiry_clear);
 *   - every refusal changes nothing (title/visibility/destination/expiry/version/audit), every success is audited.
 */
echo "==> [18] Running Edit form expiry suite (TST-EXP-002)...\n";

// ---------------------------------------------------------------------------------------------------------
// 0. Pure decision table
// ---------------------------------------------------------------------------------------------------------
$tz = new DateTimeZone('Asia/Jakarta');
$T = static fn (string $d): string => $d . 'T23:59:59+07:00';
TestAssert::same('2026-12-31', LinkExpiry::toWibDate('2026-12-31 16:59:59+00'), 'toWibDate converts UTC to the WIB day');
TestAssert::same('', LinkExpiry::toWibDate(null), 'toWibDate: no expiry is empty');
TestAssert::true(LinkExpiry::isSameWibDate('2026-12-31 16:59:59+00', '2026-12-31'), 'isSameWibDate matches the WIB day');
TestAssert::true(!LinkExpiry::isSameWibDate(null, '2026-12-31'), 'isSameWibDate: nothing stored never matches');
$cur = $T('2027-06-30');
foreach ([
    ['active', 'high', $cur, $T('2027-06-01'), false, 'ok', 'high+active: earlier is allowed'],
    ['active', 'high', $cur, $cur, false, 'ok', 'high+active: equal is allowed'],
    ['active', 'high', $cur, $T('2027-07-01'), false, 'extend', 'high+active: later refused without reviewer'],
    ['active', 'high', $cur, $T('2027-07-01'), true, 'ok', 'high+active: later allowed for a reviewer'],
    ['active', 'high', $cur, null, true, 'clear', 'high+active: clear refused even for a reviewer'],
    ['suspended', 'high', $cur, null, false, 'clear', 'high+suspended: clear refused'],
    ['suspended', 'high', $cur, $T('2027-07-01'), false, 'extend', 'high+suspended: later refused without reviewer'],
    ['active', 'high', null, $T('2027-07-01'), false, 'ok', 'high+active without expiry: adding one only restricts'],
    ['draft', 'high', $cur, null, false, 'ok', 'draft: clear allowed'],
    ['submitted', 'high', $cur, $T('2028-01-01'), false, 'ok', 'submitted: any date allowed'],
    ['active', 'low', $cur, null, false, 'ok', 'active low: clear allowed'],
    ['active', 'medium', $cur, $T('2028-01-01'), false, 'ok', 'active medium: any date allowed'],
    ['active', null, $cur, null, false, 'ok', 'no current destination: unrestricted'],
] as [$st, $risk, $c, $n, $may, $want, $msg]) {
    TestAssert::same($want, LinkExpiry::editDecision($st, $risk, $c, $n, $may), $msg);
}

// ---------------------------------------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------------------------------------
Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;
$owner = Migrator::USER_PLATFORM_OWNER;

$creator = UuidV7::generate();  // unit_admin
$reviewer = UuidV7::generate(); // approver
$both = UuidV7::generate();     // unit_admin + approver
$stranger = UuidV7::generate(); // unit_admin, neither creator nor full link scope (ADR-0010)
$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, :granted, :approved, 'TST-EXP-002 fixture')"
);
foreach ([
    [$creator, 'Pembuat EXP2', 'exp2.creator@example.org'],
    [$reviewer, 'Peninjau EXP2', 'exp2.reviewer@example.org'],
    [$both, 'Pembuat Peninjau EXP2', 'exp2.both@example.org'],
    [$stranger, 'Staf Lain EXP2', 'exp2.stranger@example.org'],
] as [$id, $name, $email]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
}
foreach ([[$creator, 'unit_admin'], [$reviewer, 'approver'], [$both, 'unit_admin'], [$both, 'approver'], [$stranger, 'unit_admin']] as [$u, $role]) {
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
$loc = static fn (array $r): string => urldecode((string) ($r['headers']['Location'] ?? ''));

const E2_LOW = 'https://ahliweb.com/';
const E2_HIGH = 'https://www.example.com/';

$now = new DateTimeImmutable('now', $tz);
$d = static fn (int $days): string => $now->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
$yesterday = $d(-1);

$count = static function (string $sql, array $p = []) use ($mig): int {
    $st = $mig->prepare($sql);
    $st->execute($p);
    return (int) $st->fetchColumn();
};
$link = static function (string $slug) use ($mig): array {
    $st = $mig->prepare(
        "SELECT l.id, l.title, l.visibility, l.status, l.version, l.slug_normalized, l.current_destination_id, l.published_at,
                to_char(l.expires_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI:SS') AS expires_wib
         FROM shortlink.links l WHERE l.slug_normalized = :s"
    );
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$snapshot = static function (string $slug) use ($link, $count): array {
    $l = $link($slug);
    return $l + [
        'dest_rows' => $count('SELECT count(*) FROM shortlink.link_destinations WHERE link_id = :l', [':l' => $l['id']]),
        'updated_audits' => $count("SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = 'links.updated'", [':l' => $l['id']]),
    ];
};
$create = static function (string $actor, string $slug, string $host, bool $publish, string $expiresOn = '') use ($post, $loc): void {
    $r = $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => $host . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => $publish ? '1' : '',
        'visibility' => 'public',
        'expires_on' => $expiresOn,
    ]);
    TestAssert::true(!str_contains($loc($r), 'msg=err'), "Fixture create {$slug}: " . $loc($r));
};
/** Creates a high-risk link by $maker and approves it as $reviewer with a reviewer-set expiry (the real flow). */
$highActive = static function (string $maker, string $slug, string $expiresOn) use ($create, $link, $reviewer): void {
    $create($maker, $slug, E2_HIGH, false);
    $l = $link($slug);
    LinkLifecycleService::approveAndPublish($reviewer, (string) $l['id'], expiresAt: $expiresOn . 'T23:59:59+07:00');
    TestAssert::same('active', $link($slug)['status'], "Fixture {$slug} is an active high-risk link");
};
$edit = static function (string $actor, string $slug, ?string $expiresOn, array $over = []) use ($post, $link): array {
    $l = $link($slug);
    $body = array_merge(['link_id' => $l['id'], 'title' => $l['title'], 'destination_url' => '', 'slug' => ''], $over);
    if ($expiresOn !== null) {
        $body['expires_on'] = $expiresOn;
    }
    return $post($actor, (Branding::basePath() . '/admin/links/edit'), $body);
};
$listRow = static function (string $actor, string $slug) use ($html, $link): string {
    $page = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($actor), ['q' => $slug])['body'];
    $pos = strpos($page, '<tr id="edit-row-' . $link($slug)['id'] . '"');
    return $pos === false ? '' : substr($page, $pos, (int) strpos($page, '</tr>', $pos) - $pos);
};
$refused = static function (string $key, array $r, string $slug, array $before, string $msg) use ($loc, $snapshot): void {
    TestAssert::same((Branding::basePath() . '/admin/links?msg=') . $key, $loc($r), $msg . ' -> ' . $key);
    TestAssert::same($before, $snapshot($slug), $msg . ': nothing changed');
};

$F5 = $d(5);
$F10 = $d(10);
$F30 = $d(30);
$F60 = $d(60);

$create($creator, 'x-draft', E2_LOW, false);
$create($creator, 'x-low', E2_LOW, true, $F30);
$create($creator, 'x-medium', 'https://portal.example.go.id/', false);
$highActive($creator, 'x-high', $F30);
$highActive($both, 'x-high-own', $F30);
$highActive($creator, 'x-high-susp', $F30);
$highActive($creator, 'x-high-clear', $F30);

// ---------------------------------------------------------------------------------------------------------
// 1. Edit form renders the field, prefilled with the current WIB date
// ---------------------------------------------------------------------------------------------------------
$row = $listRow($creator, 'x-high');
$xhId = (string) $link('x-high')['id'];
TestAssert::contains('<label for="edit-expires-on-' . $xhId . '"', $row, 'Edit form: expiry input has a visible label');
TestAssert::contains('Tanggal Kedaluwarsa', $row, 'Edit form: label text');
TestAssert::contains('type="date" id="edit-expires-on-' . $xhId . '" name="expires_on" value="' . $F30 . '" min="' . LinkExpiry::todayWib() . '"', $row, 'Edit form: prefilled with the current WIB date, min = today');
TestAssert::contains('aria-describedby="edit-expires-on-help-' . $xhId . '"', $row, 'Edit form: input tied to its help text');
TestAssert::contains('id="edit-expires-on-help-' . $xhId . '"', $row, 'Edit form: help text exists');
TestAssert::contains('23.59 WIB', $row, 'Help text: valid until 23.59 WIB');
TestAssert::contains('Kosongkan untuk tanpa kedaluwarsa', $row, 'Help text: empty means no expiry');
TestAssert::contains('hanya dapat dimajukan', $row, 'Help text: active high-risk may only be moved earlier');
TestAssert::contains('melalui peninjau', $row, 'Help text: extension goes through a reviewer');
$draftRow = $listRow($creator, 'x-draft');
TestAssert::contains('name="expires_on" value="" min="' . LinkExpiry::todayWib() . '"', $draftRow, 'Edit form: empty when the link has no expiry');

// ---------------------------------------------------------------------------------------------------------
// 2. Field absent: expiry unchanged (old forms); echoed current date is a no-op
// ---------------------------------------------------------------------------------------------------------
$r = $edit($creator, 'x-high', null, ['title' => 'Judul Baru Tanpa Field']);
TestAssert::contains('msg=updated', $loc($r), 'Edit without the expiry field succeeds');
TestAssert::same($F30 . ' 23:59:59', $link('x-high')['expires_wib'], 'Absent field leaves the expiry unchanged');
TestAssert::same('Judul Baru Tanpa Field', $link('x-high')['title'], 'Absent field: other edits still saved');
$r = $edit($creator, 'x-high', $F30, ['title' => 'Judul Field Sama']);
TestAssert::contains('msg=updated', $loc($r), 'Saving the form with the echoed current date succeeds');
TestAssert::same($F30 . ' 23:59:59', $link('x-high')['expires_wib'], 'Echoed date leaves the expiry unchanged');
$r = $edit($creator, 'x-low', null);
TestAssert::same($F30 . ' 23:59:59', $link('x-low')['expires_wib'], 'Absent field leaves a low-risk expiry unchanged');

// ---------------------------------------------------------------------------------------------------------
// 3. Invalid / past dates: err_expiry, nothing changes (also nothing else in the same edit)
// ---------------------------------------------------------------------------------------------------------
foreach (['x-draft', 'x-high', 'x-low'] as $slug) {
    $before = $snapshot($slug);
    foreach ([$yesterday, '2027-02-30', '31/12/2027', 'bukan-tanggal', "2027-12-31'--"] as $bad) {
        $r = $edit($creator, $slug, $bad, ['title' => 'Tidak Boleh Tersimpan', 'visibility' => 'unlisted']);
        $refused('err_expiry', $r, $slug, $before, "{$slug}: invalid date '{$bad}'");
    }
}
$errPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($creator), ['msg' => 'err_expiry'])['body'];
TestAssert::contains('Tanggal kedaluwarsa tidak valid', $errPage, 'err_expiry banner');
$errPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($creator), ['msg' => 'err_expiry_extend'])['body'];
TestAssert::contains('Perpanjangan kedaluwarsa tautan risiko tinggi yang aktif harus dilakukan peninjau', $errPage, 'err_expiry_extend banner');
$errPage = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($creator), ['msg' => 'err_expiry_clear'])['body'];
TestAssert::contains('tidak dapat dihapus', $errPage, 'err_expiry_clear banner');

// ---------------------------------------------------------------------------------------------------------
// 4. Draft: set, change, clear
// ---------------------------------------------------------------------------------------------------------
$r = $edit($creator, 'x-draft', $F60);
TestAssert::contains('msg=updated', $loc($r), 'Draft: set an expiry');
TestAssert::same($F60 . ' 23:59:59', $link('x-draft')['expires_wib'], 'Draft: expiry stored as 23:59:59 WIB');
TestAssert::same('draft', $link('x-draft')['status'], 'Draft stays a draft');
$r = $edit($creator, 'x-draft', $F10);
TestAssert::contains('msg=updated', $loc($r), 'Draft: change (earlier)');
$r = $edit($creator, 'x-draft', $F60);
TestAssert::contains('msg=updated', $loc($r), 'Draft: change (later)');
TestAssert::same($F60 . ' 23:59:59', $link('x-draft')['expires_wib'], 'Draft: later date accepted');
$r = $edit($creator, 'x-draft', '');
TestAssert::contains('msg=updated', $loc($r), 'Draft: clear');
TestAssert::same(null, $link('x-draft')['expires_wib'], 'Draft: expiry cleared');

// A pending (submitted) high-risk draft may take any future date or none
$create($creator, 'x-pending', E2_HIGH, false);
$r = $edit($creator, 'x-pending', $F60);
TestAssert::contains('msg=updated', $loc($r), 'Pending high-risk draft: set');
$r = $edit($creator, 'x-pending', $F10);
TestAssert::contains('msg=updated', $loc($r), 'Pending high-risk draft: change');
$r = $edit($creator, 'x-pending', '');
TestAssert::contains('msg=updated', $loc($r), 'Pending high-risk draft: clear');
TestAssert::same(null, $link('x-pending')['expires_wib'], 'Pending high-risk draft: expiry cleared');

// ---------------------------------------------------------------------------------------------------------
// 5. Active low / medium risk: set, change, clear
// ---------------------------------------------------------------------------------------------------------
$r = $edit($creator, 'x-low', $F60);
TestAssert::contains('msg=updated', $loc($r), 'Active low-risk: extend');
TestAssert::same($F60 . ' 23:59:59', $link('x-low')['expires_wib'], 'Active low-risk: extended');
$r = $edit($creator, 'x-low', '');
TestAssert::contains('msg=updated', $loc($r), 'Active low-risk: clear');
TestAssert::same(null, $link('x-low')['expires_wib'], 'Active low-risk: cleared');
$r = $edit($creator, 'x-low', $F10);
TestAssert::contains('msg=updated', $loc($r), 'Active low-risk: set');
TestAssert::same($F10 . ' 23:59:59', $link('x-low')['expires_wib'], 'Active low-risk: set to a date');

// ---------------------------------------------------------------------------------------------------------
// 6. Active high-risk: shorten by the creator; extend and clear refused
// ---------------------------------------------------------------------------------------------------------
$vBefore = (int) $link('x-high')['version'];
$r = $edit($creator, 'x-high', $F10, ['title' => 'Dimajukan']);
TestAssert::contains('msg=updated', $loc($r), 'Active high-risk: the creator moves the expiry earlier');
TestAssert::same($F10 . ' 23:59:59', $link('x-high')['expires_wib'], 'Active high-risk: expiry moved earlier');
TestAssert::same($vBefore + 1, (int) $link('x-high')['version'], 'Link version incremented by the successful edit');
$xh = $link('x-high');
TestAssert::same(1, $count(
    "SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = 'links.updated' AND actor_id = :a AND reason LIKE '%kedaluwarsa diubah%' AND reason LIKE :new",
    [':l' => $xh['id'], ':a' => $creator, ':new' => '%-> ' . $F10 . '%']
), 'Hash-chained audit event records the expiry change (old -> new)');

$before = $snapshot('x-high');
$r = $edit($creator, 'x-high', $F30, ['title' => 'Tidak Boleh', 'visibility' => 'unlisted']);
$refused('err_expiry_extend', $r, 'x-high', $before, 'Creator extends an active high-risk expiry');
$r = $edit($creator, 'x-high', $F60);
$refused('err_expiry_extend', $r, 'x-high', $before, 'Creator extends far into the future');
$r = $edit($creator, 'x-high', '', ['title' => 'Tidak Boleh', 'visibility' => 'unlisted']);
$refused('err_expiry_clear', $r, 'x-high', $before, 'Creator clears an active high-risk expiry');
// A refused expiry also blocks a destination change submitted in the same edit
$r = $edit($creator, 'x-high', $F60, ['destination_url' => 'https://www.example.org/lain']);
$refused('err_expiry_extend', $r, 'x-high', $before, 'Extend + destination change in one edit');

// Suspended high-risk: same restriction
$mig->prepare("UPDATE shortlink.links SET status = 'suspended' WHERE slug_normalized = 'x-high-susp'")->execute();
$before = $snapshot('x-high-susp');
$r = $edit($creator, 'x-high-susp', '');
$refused('err_expiry_clear', $r, 'x-high-susp', $before, 'Suspended high-risk: clear');
$r = $edit($creator, 'x-high-susp', $F60);
$refused('err_expiry_extend', $r, 'x-high-susp', $before, 'Suspended high-risk: extend');
$r = $edit($creator, 'x-high-susp', $F5);
TestAssert::contains('msg=updated', $loc($r), 'Suspended high-risk: earlier allowed');
TestAssert::same($F5 . ' 23:59:59', $link('x-high-susp')['expires_wib'], 'Suspended high-risk: moved earlier');

// Clear is refused for everyone, including a user who can also approve
$before = $snapshot('x-high-own');
$r = $edit($both, 'x-high-own', '');
$refused('err_expiry_clear', $r, 'x-high-own', $before, 'Creator+approver clears an active high-risk expiry');
$r = $edit($owner, 'x-high-clear', '');
TestAssert::same((Branding::basePath() . '/admin/links?msg=err_expiry_clear'), $loc($r), 'Owner account cannot clear an active high-risk expiry either');
TestAssert::same($F30 . ' 23:59:59', $link('x-high-clear')['expires_wib'], 'Owner clear refused: expiry intact');

// ---------------------------------------------------------------------------------------------------------
// 7. Reviewer extension: allowed only for links.approve and never for the proposer
// ---------------------------------------------------------------------------------------------------------
// 7a. creator+approver, but the current destination was proposed by that same user -> refused (SoD)
$before = $snapshot('x-high-own');
$dest = $mig->prepare('SELECT proposed_by FROM shortlink.link_destinations WHERE id = :d');
$dest->execute([':d' => $link('x-high-own')['current_destination_id']]);
TestAssert::same($both, $dest->fetchColumn(), 'Fixture: x-high-own destination was proposed by the creator+approver');
$r = $edit($both, 'x-high-own', $F60);
$refused('err_expiry_extend', $r, 'x-high-own', $before, 'Proposer with links.approve extends own high-risk link');
$r = $edit($both, 'x-high-own', $F10);
TestAssert::contains('msg=updated', $loc($r), 'Proposer with links.approve may still move the expiry earlier');

// 7b. creator+approver, destination proposed by someone else -> allowed.
// Not constructible through the UI: a link's destination is proposed by whoever edits/creates it, i.e. its creator
// (or an owner). The fixture re-points the current destination's proposer (approved_by stays the independent reviewer).
$highActive($both, 'x-high-ext', $F30);
$ext = $link('x-high-ext');
$fix = $mig->prepare('UPDATE shortlink.link_destinations SET proposed_by = :p WHERE id = :d');
$fix->execute([':p' => $creator, ':d' => $ext['current_destination_id']]);
TestAssert::same(1, $count('SELECT count(*) FROM shortlink.link_destinations WHERE id = :d AND proposed_by = :p', [':d' => $ext['current_destination_id'], ':p' => $creator]), 'Fixture: destination proposer is someone else');
$r = $edit($both, 'x-high-ext', $F60, ['title' => 'Diperpanjang Peninjau']);
TestAssert::contains('msg=updated', $loc($r), 'Independent reviewer (links.approve, not the proposer) extends the expiry');
TestAssert::same($F60 . ' 23:59:59', $link('x-high-ext')['expires_wib'], 'Reviewer extension stored as 23:59:59 WIB');
TestAssert::same(1, $count(
    "SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = 'links.updated' AND actor_id = :a AND reason LIKE :new",
    [':l' => $ext['id'], ':a' => $both, ':new' => '%-> ' . $F60 . '%']
), 'Reviewer extension audited');
$before = $snapshot('x-high-ext');
$r = $edit($both, 'x-high-ext', '');
$refused('err_expiry_clear', $r, 'x-high-ext', $before, 'Reviewer still cannot clear');
// ... while the plain creator of a link whose destination somebody else proposed is still not a reviewer
$highActive($creator, 'x-high-ext2', $F30);
$ext2 = $link('x-high-ext2');
$fix->execute([':p' => $both, ':d' => $ext2['current_destination_id']]);
$before = $snapshot('x-high-ext2');
$r = $edit($creator, 'x-high-ext2', $F60);
$refused('err_expiry_extend', $r, 'x-high-ext2', $before, 'Creator without links.approve extends even when someone else proposed the destination');

// 7c. a different proposer than the one authorized: the owner account (links.approve) edits a link it did not propose
$highActive($creator, 'x-high-owner', $F30);
$r = $edit($owner, 'x-high-owner', $F60);
TestAssert::contains('msg=updated', $loc($r), 'Owner account (links.approve, not the proposer) extends the expiry');
TestAssert::same($F60 . ' 23:59:59', $link('x-high-owner')['expires_wib'], 'Owner extension stored as 23:59:59 WIB');

// ---------------------------------------------------------------------------------------------------------
// 8. Lapsed expiry: the echoed date does not block editing; extending a lapsed expiry still needs a reviewer
// ---------------------------------------------------------------------------------------------------------
$highActive($creator, 'x-high-lapsed', $F30);
$lap = $link('x-high-lapsed');
$lapse = $mig->prepare("UPDATE shortlink.links SET published_at = now() - interval '10 days', expires_at = now() - interval '2 days' WHERE id = :id");
$lapse->execute([':id' => $lap['id']]);
$lapsedDate = $d(-2);
$row = $listRow($creator, 'x-high-lapsed');
TestAssert::contains('name="expires_on" value="' . $lapsedDate . '" min="' . $lapsedDate . '"', $row, 'Lapsed expiry: prefilled, and its own minimum so the browser does not block saving');
$r = $edit($creator, 'x-high-lapsed', $lapsedDate, ['title' => 'Judul Kedaluwarsa']);
TestAssert::contains('msg=updated', $loc($r), 'Lapsed expiry: saving other fields with the echoed date works');
$before = $snapshot('x-high-lapsed');
$r = $edit($creator, 'x-high-lapsed', $F30);
$refused('err_expiry_extend', $r, 'x-high-lapsed', $before, 'Creator re-extends a lapsed high-risk expiry');
$r = $edit($creator, 'x-high-lapsed', '');
$refused('err_expiry_clear', $r, 'x-high-lapsed', $before, 'Clearing a lapsed high-risk expiry');

// ---------------------------------------------------------------------------------------------------------
// 9. Access control (creator scope, ADR-0009 as amended by ADR-0010)
// ---------------------------------------------------------------------------------------------------------
$before = $snapshot('x-medium');
// Since ADR-0010 (DEC-025) an approver has full link scope; a unit_admin who did not create the link has not.
$r = $edit($stranger, 'x-medium', $F30);
TestAssert::contains('msg=err_update', $loc($r), 'A unit_admin who is neither creator nor full-scope cannot set an expiry via the edit form');
TestAssert::same($before, $snapshot('x-medium'), 'Foreign edit changed nothing');
$r = $post('', (Branding::basePath() . '/admin/links/edit'), ['link_id' => $before['id'], 'expires_on' => $F30]);
TestAssert::true($r['status'] === 302 || $r['status'] === 401 || $r['status'] === 403, 'Unauthenticated edit is not processed');
TestAssert::same($before, $snapshot('x-medium'), 'Unauthenticated edit changed nothing');

// ---------------------------------------------------------------------------------------------------------
// 10. Hash chain intact
// ---------------------------------------------------------------------------------------------------------
$report = RlsContext::systemGlobal(Migrator::USER_PLATFORM_OWNER)->run(static fn (PDO $db): array => AuditChainVerifier::verify($db));
TestAssert::true($report['valid'], 'Audit hash chain valid after the edit-form expiry flows');

echo sprintf("    [PASS] 18_edit_form_expiry_smoke.php (%d assertions)\n", TestAssert::$assertions);
