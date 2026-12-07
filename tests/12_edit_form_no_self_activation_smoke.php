<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\Links\LinkLifecycleService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-EDIT-001 — The admin edit form can no longer self-activate a link or self-approve a destination.
 *
 * Status: unchanged (also when missing/unknown, never defaulting to `active`) | active -> suspended (links.suspend)
 *         | -> archived (links.archive). Any move INTO `active` from a non-active status is refused.
 * Destination: low risk AND link currently active => goes live directly; anything else => `pending_review` proposal
 *              (proposed_by = actor, approved_by NULL, current_destination_id unchanged, link_approvals `submit`).
 */
echo "==> [12] Running Edit form no-self-activation suite (TST-EDIT-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;
$owner = Migrator::USER_PLATFORM_OWNER;

$editor = UuidV7::generate();
$unitAdmin = UuidV7::generate();
$reviewer = UuidV7::generate(); // approver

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
        (id, user_id, role_id, scope_type, unit_id, valid_from, valid_until, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, NULL, :granted, :approved, 'TST-EDIT-001 fixture')"
);
foreach ([
    [$editor, 'Editor Edit', 'edit.editor@example.org', 'editor'],
    [$unitAdmin, 'Admin Unit Edit', 'edit.unitadmin@example.org', 'unit_admin'],
    [$reviewer, 'Reviewer Edit', 'edit.reviewer@example.org', 'approver'],
] as [$id, $name, $email, $role]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email]);
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $id,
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
$one = static function (string $sql, array $params = []) use ($mig): array {
    $st = $mig->prepare($sql);
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture row missing: ' . $sql);
    }
    return $row;
};
$linkRow = static fn (string $slug): array => $one(
    'SELECT id, creator_id, title, status, visibility, version, published_at, current_destination_id, retired_public_message FROM shortlink.links WHERE slug_normalized = :s',
    [':s' => $slug]
);
$destRows = static function (string $linkId) use ($mig): array {
    $st = $mig->prepare('SELECT id, url_canonical, risk_class, status, version, proposed_by, approved_by FROM shortlink.link_destinations WHERE link_id = :l ORDER BY version');
    $st->execute([':l' => $linkId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
};
$scalar = static function (string $sql, array $params = []) use ($mig): int {
    $st = $mig->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
};
$create = static function (string $actor, string $slug, bool $publish, string $dest = 'https://ahliweb.com/') use ($post): void {
    $r = $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => $dest . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => $publish ? '1' : '',
        'visibility' => 'public',
    ]);
    TestAssert::true(!str_contains((string) ($r['headers']['Location'] ?? ''), 'msg=err'), "Fixture create {$slug} succeeded");
};
$setStatus = static function (string $slug, string $status) use ($mig): void {
    $st = $mig->prepare('UPDATE shortlink.links SET status = :st WHERE slug_normalized = :s');
    $st->execute([':st' => $status, ':s' => $slug]);
};
$edit = static fn (string $actor, array $link, array $over = []): array => $post($actor, (Branding::basePath() . '/admin/links/edit'), array_merge([
    'link_id' => $link['id'],
    'title' => $link['title'],
    'destination_url' => '',
    'slug' => '',
], $over));

// ---------------------------------------------------------------------------------------------------------
// 1. Draft cannot be activated through the edit form; a missing/unknown status keeps the current one
// ---------------------------------------------------------------------------------------------------------
$create($editor, 'draf-edit', false);
$d = $linkRow('draf-edit');
TestAssert::same('draft', $d['status'], 'Fixture: draft link');
TestAssert::same(null, $d['published_at'], 'Fixture: draft has no published_at');
$destsBefore = $destRows($d['id']);

$r = $edit($editor, $d, ['status' => 'active']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'Draft cannot be activated via edit');
TestAssert::contains('antrean persetujuan', $loc($r), 'Refusal points to the approval queue');
$after = $linkRow('draf-edit');
TestAssert::same($d, $after, 'Draft row unchanged (status, published_at, version) after refused activation');
TestAssert::same($destsBefore, $destRows($d['id']), 'Draft destinations unchanged after refused activation');

foreach (['(status missing)' => [], '(status unknown)' => ['status' => 'bogus'], '(status draft)' => ['status' => 'draft']] as $label => $over) {
    $r = $edit($editor, $d, array_merge(['title' => 'Judul Draf Baru'], $over));
    TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), "Draft title edit {$label} succeeds");
    $after = $linkRow('draf-edit');
    TestAssert::same('draft', $after['status'], "Draft stays draft {$label}");
    TestAssert::same(null, $after['published_at'], "published_at stays NULL {$label}");
}
TestAssert::same('Judul Draf Baru', $linkRow('draf-edit')['title'], 'Title change persisted on draft');

// Owner (holds every permission) cannot self-activate a draft either
$d = $linkRow('draf-edit');
$r = $edit($owner, $d, ['status' => 'active']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'Even the owner cannot activate a draft via edit');
TestAssert::same('draft', $linkRow('draf-edit')['status'], 'Draft still draft after owner attempt');

// ---------------------------------------------------------------------------------------------------------
// 2. Active link: missing/unknown status keeps it active
// ---------------------------------------------------------------------------------------------------------
$create($editor, 'aktif-edit', true);
$a = $linkRow('aktif-edit');
TestAssert::same('active', $a['status'], 'Fixture: active link');
foreach (['(status missing)' => [], '(status unknown)' => ['status' => 'whatever']] as $label => $over) {
    $r = $edit($editor, $a, array_merge(['title' => 'Aktif ' . strlen($label)], $over));
    TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), "Active link edit {$label} succeeds");
    TestAssert::same('active', $linkRow('aktif-edit')['status'], "Active link stays active {$label}");
}

// ---------------------------------------------------------------------------------------------------------
// 3. Suspended / archived links cannot be re-activated through the edit form
// ---------------------------------------------------------------------------------------------------------
$create($editor, 'susp-edit', true);
$setStatus('susp-edit', 'suspended');
$s = $linkRow('susp-edit');
foreach ([$owner => 'owner', $editor => 'editor'] as $actor => $label) {
    $r = $edit($actor, $s, ['status' => 'active']);
    TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), "{$label} cannot re-activate a suspended link via edit");
}
TestAssert::same($s, $linkRow('susp-edit'), 'Suspended link unchanged after refused re-activation');
$r = $edit($editor, $s, ['title' => 'Titel Ditangguhkan', 'status' => 'suspended']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Suspended link can still be edited while it stays suspended');
TestAssert::same('suspended', $linkRow('susp-edit')['status'], 'Still suspended');

$create($editor, 'arsip-edit', true);
$setStatus('arsip-edit', 'archived');
$ar = $linkRow('arsip-edit');
foreach ([$owner, $editor] as $actor) {
    $r = $edit($actor, $ar, ['status' => 'active']);
    TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'Archived link cannot be re-activated via edit');
}
TestAssert::same($ar, $linkRow('arsip-edit'), 'Archived link unchanged after refused re-activation');

// ---------------------------------------------------------------------------------------------------------
// 4. Suspend needs links.suspend; archive needs links.archive; suspend only from active
// ---------------------------------------------------------------------------------------------------------
$a = $linkRow('aktif-edit');
$r = $edit($editor, $a, ['status' => 'suspended']);
TestAssert::contains('izin links.suspend (RBAC_PERMISSION_DENIED)', $loc($r), 'Editor cannot suspend via edit (no links.suspend)');
TestAssert::same($a['status'], $linkRow('aktif-edit')['status'], 'Link not suspended by editor');
$r = $edit($editor, $a, ['status' => 'archived']);
TestAssert::contains('izin links.archive (RBAC_PERMISSION_DENIED)', $loc($r), 'Editor cannot archive via edit (no links.archive)');
TestAssert::same('active', $linkRow('aktif-edit')['status'], 'Link not archived by editor');
$r = $edit($unitAdmin, $a, ['status' => 'suspended']);
TestAssert::contains('LINK_NOT_FOUND', $loc($r), 'A foreign link is still reported as not found (ownership before permission)');

$create($owner, 'owner-susp', true);
$os = $linkRow('owner-susp');
$r = $edit($owner, $os, ['status' => 'suspended']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Owner (links.suspend) suspends an active link via edit');
$after = $linkRow('owner-susp');
TestAssert::same('suspended', $after['status'], 'Suspend persisted');
TestAssert::same($os['published_at'], $after['published_at'], 'Suspend does not touch published_at');

$create($owner, 'owner-draf', false);
$od = $linkRow('owner-draf');
$r = $edit($owner, $od, ['status' => 'suspended']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'A draft cannot be suspended via edit');
TestAssert::same('draft', $linkRow('owner-draf')['status'], 'Draft unchanged after refused suspend');
$odBefore = $linkRow('owner-draf');
$r = $post($owner, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $od['id']]);
TestAssert::contains('msg=err_delete', (string) ($r['headers']['Location'] ?? ''), 'Archiving a never-published draft via delete is refused');
TestAssert::contains('Draf yang belum pernah terbit tidak dapat diarsipkan.', $loc($r), 'Friendly refusal instead of a raw check-constraint error');
TestAssert::true(!str_contains($loc($r), 'check constraint') && !str_contains($loc($r), 'SQLSTATE'), 'No raw database error in the banner');
TestAssert::same($odBefore, $linkRow('owner-draf'), 'Draft unchanged after refused archive');
$r = $edit($owner, $od, ['status' => 'archived']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'A never-published draft cannot be archived via edit');
TestAssert::same(null, $linkRow('owner-draf')['published_at'], 'Draft published_at still NULL');

$create($unitAdmin, 'ua-edit', true);
$ua = $linkRow('ua-edit');
$r = $edit($unitAdmin, $ua, ['status' => 'suspended']);
TestAssert::contains('izin links.suspend', $loc($r), 'unit_admin has no links.suspend either');
$r = $edit($unitAdmin, $ua, ['status' => 'archived']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'unit_admin (links.archive) archives own active link via edit');
$after = $linkRow('ua-edit');
TestAssert::same('archived', $after['status'], 'Archive persisted');
TestAssert::same($ua['published_at'], $after['published_at'], 'Archive does not touch published_at');
TestAssert::same(true, (bool) $after['retired_public_message'], 'Archive sets the retired public message');

// ---------------------------------------------------------------------------------------------------------
// 5. Destination change: low risk on an active link applies directly
// ---------------------------------------------------------------------------------------------------------
$a = $linkRow('aktif-edit');
$before = $destRows($a['id']);
TestAssert::same(1, count($before), 'Fixture: one destination');
$low = 'https://ahliweb.com/tujuan-baru';
$r = $edit($editor, $a, ['destination_url' => $low]);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Low-risk destination change on an active link succeeds');
TestAssert::true(!str_contains((string) ($r['headers']['Location'] ?? ''), 'updated_pending'), 'Low-risk change is not pending');
$dests = $destRows($a['id']);
TestAssert::same(2, count($dests), 'A second destination row exists');
TestAssert::same('superseded', $dests[0]['status'], 'Old destination superseded');
TestAssert::same('current', $dests[1]['status'], 'New low-risk destination is current');
TestAssert::same($low, $dests[1]['url_canonical'], 'New destination URL stored');
TestAssert::same('low', $dests[1]['risk_class'], 'Risk class low');
TestAssert::same($dests[1]['id'], $linkRow('aktif-edit')['current_destination_id'], 'Link points to the new destination');
TestAssert::same(2, (int) $dests[1]['version'], 'Destination version = max + 1');

// ---------------------------------------------------------------------------------------------------------
// 6. Destination change: medium / high risk => pending_review proposal, live destination untouched
// ---------------------------------------------------------------------------------------------------------
foreach (['medium' => 'https://layanan.contoh.go.id/halaman-uji', 'high' => 'https://contoh-eksternal.example.com/halaman'] as $risk => $url) {
    $slug = "risiko-{$risk}";
    $create($editor, $slug, true);
    $l = $linkRow($slug);
    $live = $destRows($l['id']);
    $r = $edit($editor, $l, ['destination_url' => $url, 'status' => 'active', 'title' => $l['title'] . ' v2']);
    TestAssert::contains('msg=updated_pending', (string) ($r['headers']['Location'] ?? ''), "{$risk}-risk destination change becomes a proposal");
    $after = $linkRow($slug);
    TestAssert::same($l['current_destination_id'], $after['current_destination_id'], "{$risk}: current_destination_id unchanged");
    TestAssert::same('active', $after['status'], "{$risk}: link stays active");
    TestAssert::same($l['title'] . ' v2', $after['title'], "{$risk}: other fields of the edit still saved");
    $dests = $destRows($l['id']);
    TestAssert::same(2, count($dests), "{$risk}: proposal row inserted");
    TestAssert::same('current', $dests[0]['status'], "{$risk}: live destination still current");
    TestAssert::same($live[0]['url_canonical'], $dests[0]['url_canonical'], "{$risk}: live URL unchanged");
    TestAssert::same('pending_review', $dests[1]['status'], "{$risk}: proposal is pending_review");
    TestAssert::same($risk, $dests[1]['risk_class'], "{$risk}: risk class recorded");
    TestAssert::same($editor, $dests[1]['proposed_by'], "{$risk}: proposed_by = actor");
    TestAssert::same(null, $dests[1]['approved_by'], "{$risk}: approved_by NULL (no self-approval)");
    TestAssert::same(2, (int) $dests[1]['version'], "{$risk}: proposal version = max + 1");
    TestAssert::same(1, $scalar("SELECT count(*) FROM shortlink.link_approvals WHERE link_id = :l AND destination_id = :d AND action = 'submit' AND actor_id = :a", [':l' => $l['id'], ':d' => $dests[1]['id'], ':a' => $editor]), "{$risk}: link_approvals submit row");
    TestAssert::same(1, $scalar("SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l AND action = 'destinations.proposed'", [':l' => $l['id']]), "{$risk}: destinations.proposed audited");
    $pub = Kernel::handle('GET', (Branding::basePath() . '/') . $slug, ['Accept' => 'text/html']);
    TestAssert::contains('ahliweb.com', (string) ($pub['headers']['Location'] ?? ''), "{$risk}: public redirect still goes to the old destination");
    $banner = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($editor), ['msg' => 'updated_pending'])['body'];
    TestAssert::contains('menunggu peninjauan independen', $banner, "{$risk}: list shows the awaiting-review banner");
    $queue = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/approvals'), $html($reviewer), ['tab' => 'pending'])['body'];
    TestAssert::contains((Branding::basePath() . '/') . $slug, $queue, "{$risk}: proposal appears in the approval queue (pending tab)");
}

// Medium-risk proposal can be approved by an independent reviewer and then goes live
$l = $linkRow('risiko-medium');
$res = LinkLifecycleService::approveAndPublish($reviewer, $l['id'], null, 'TST-EDIT-001');
$dests = $destRows($l['id']);
TestAssert::same('superseded', $dests[0]['status'], 'After approval the old destination is superseded');
TestAssert::same('current', $dests[1]['status'], 'After approval the proposal is current');
TestAssert::same($reviewer, $dests[1]['approved_by'], 'Approved by the independent reviewer');
TestAssert::same($dests[1]['id'], $linkRow('risiko-medium')['current_destination_id'], 'Link points to the approved destination');

// Low-risk destination on a DRAFT link is a proposal as well (link not active)
$d = $linkRow('draf-edit');
$r = $edit($editor, $d, ['destination_url' => 'https://ahliweb.com/draf-tujuan-baru']);
TestAssert::contains('msg=updated_pending', (string) ($r['headers']['Location'] ?? ''), 'Low-risk destination on a draft link becomes a proposal');
$dests = $destRows($d['id']);
TestAssert::same($d['current_destination_id'], $linkRow('draf-edit')['current_destination_id'], 'Draft current_destination_id unchanged');
TestAssert::same('pending_review', end($dests)['status'], 'Draft proposal is pending_review');
TestAssert::same(null, end($dests)['approved_by'], 'Draft proposal has no approver');
TestAssert::same('draft', $linkRow('draf-edit')['status'], 'Draft still draft');

// Suspending and changing to a low-risk destination in one request does not publish the destination
$create($owner, 'owner-both', true);
$ob = $linkRow('owner-both');
$r = $edit($owner, $ob, ['status' => 'suspended', 'destination_url' => 'https://ahliweb.com/both-baru']);
TestAssert::contains('msg=updated_pending', (string) ($r['headers']['Location'] ?? ''), 'Suspend + low-risk destination: destination goes to review');
TestAssert::same($ob['current_destination_id'], $linkRow('owner-both')['current_destination_id'], 'Live destination unchanged when the link is being suspended');

// A forbidden destination (plain http) is still refused and changes nothing
$a = $linkRow('aktif-edit');
$snap = [$a, $destRows($a['id'])];
$r = $edit($editor, $a, ['destination_url' => 'http://ahliweb.com/tidak-aman']);
TestAssert::contains('msg=err_update', (string) ($r['headers']['Location'] ?? ''), 'Non-HTTPS destination refused');
TestAssert::same($snap, [$linkRow('aktif-edit'), $destRows($a['id'])], 'Nothing changed after refused destination');

// ---------------------------------------------------------------------------------------------------------
// 7. UI: the per-row status select never offers `active` to a non-active link
// ---------------------------------------------------------------------------------------------------------
$editSelect = static function (string $body, string $linkId): string {
    $start = strpos($body, 'id="edit-row-' . $linkId . '"');
    if ($start === false) {
        return '';
    }
    $seg = substr($body, $start, 6000);
    if (preg_match('#<select name="status">(.*?)</select>#s', $seg, $m) !== 1) {
        return '';
    }
    return $m[1];
};
$all = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($owner), ['status' => 'all'])['body'];
$pages = [$all];
for ($pg = 2; $pg <= 6; $pg++) {
    $pages[] = (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($owner), ['status' => 'all', 'page' => $pg])['body'];
}
$allHtml = implode("\n", $pages);
$draftSel = $editSelect($allHtml, $linkRow('draf-edit')['id']);
TestAssert::contains('value="draft" selected', $draftSel, 'Draft row: current status is the selected option');
TestAssert::true(!str_contains($draftSel, 'value="active"'), 'Draft row: no active option');
$suspSel = $editSelect($allHtml, $linkRow('susp-edit')['id']);
TestAssert::contains('value="suspended" selected', $suspSel, 'Suspended row: current status selected');
TestAssert::true(!str_contains($suspSel, 'value="active"'), 'Suspended row: no active option');
$arSel = $editSelect($allHtml, $linkRow('arsip-edit')['id']);
TestAssert::true(!str_contains($arSel, 'value="active"'), 'Archived row: no active option');
$actSel = $editSelect($allHtml, $linkRow('aktif-edit')['id']);
TestAssert::contains('value="active" selected', $actSel, 'Active row: active is selected');
TestAssert::contains('value="suspended"', $actSel, 'Active row offers suspend');

// Archived is terminal: no "Pulihkan" button, a permanent badge instead; "Pulihkan" only for suspended rows and only
// for actors holding links.reinstate (owner yes, editor no)
$rowOf = static function (string $body, string $linkId): string {
    $start = strpos($body, 'id="edit-row-' . $linkId . '"');
    // the table row that precedes the edit row holds the badges and action buttons
    $rowStart = $start === false ? false : strrpos(substr($body, 0, $start), '<tr>');
    return ($start === false || $rowStart === false) ? '' : substr($body, $rowStart, $start - $rowStart);
};
$arRow = $rowOf($allHtml, $linkRow('arsip-edit')['id']);
TestAssert::true($arRow !== '', 'Archived row located');
TestAssert::contains('Diarsipkan permanen', $arRow, 'Archived row shows the permanent badge');
TestAssert::true(!str_contains($arRow, (Branding::basePath() . '/admin/links/restore')), 'Archived row has no restore form');
TestAssert::true(!str_contains($arRow, (Branding::basePath() . '/admin/links/delete')), 'Archived row has no archive form either');
TestAssert::true(!str_contains($arRow, 'toggleEditRow('), 'Archived row offers no Edit button');
TestAssert::true(!str_contains($arRow, (Branding::basePath() . '/admin/links/toggle-visibility')), 'Archived row offers no visibility toggle');
TestAssert::contains('toggleEditRow(', $suRow ?? $rowOf($allHtml, $linkRow('susp-edit')['id']), 'Non-archived row keeps the Edit button');
$suRow = $rowOf($allHtml, $linkRow('susp-edit')['id']);
TestAssert::contains((Branding::basePath() . '/admin/links/restore'), $suRow, 'Suspended row offers Pulihkan to an actor with links.reinstate (owner)');
$editorList = '';
for ($pg = 1; $pg <= 6; $pg++) {
    $editorList .= (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($editor), ['status' => 'all', 'page' => $pg])['body'];
}
$suRowEditor = $rowOf($editorList, $linkRow('susp-edit')['id']);
TestAssert::true($suRowEditor !== '', 'Suspended row visible to its creator');
TestAssert::true(!str_contains($suRowEditor, (Branding::basePath() . '/admin/links/restore')), 'Suspended row hides Pulihkan from an actor without links.reinstate');
$acRow = $rowOf($allHtml, $linkRow('aktif-edit')['id']);
TestAssert::true(!str_contains($acRow, (Branding::basePath() . '/admin/links/restore')), 'Active row has no restore form');
TestAssert::contains((Branding::basePath() . '/admin/links/delete'), $acRow, 'Active row keeps the archive button');

// submitted is not labelled "Aktif"
$create($editor, 'diajukan-edit', false);
$setStatus('diajukan-edit', 'submitted');
$subHtml = '';
for ($pg = 1; $pg <= 6; $pg++) {
    $subHtml .= (string) Kernel::handle('GET', (Branding::basePath() . '/admin/links'), $html($owner), ['status' => 'all', 'page' => $pg])['body'];
}
$subRow = $rowOf($subHtml, $linkRow('diajukan-edit')['id']);
TestAssert::contains('Menunggu Persetujuan', $subRow, 'Submitted row labelled "Menunggu Persetujuan"');
TestAssert::true(!str_contains($subRow, '>Aktif<'), 'Submitted row is not labelled "Aktif"');

echo sprintf("    [PASS] 12_edit_form_no_self_activation_smoke.php (%d assertions)\n", TestAssert::$assertions);
