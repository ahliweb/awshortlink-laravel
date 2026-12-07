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
 * TST-RBAC-ADM-001 — Admin link mutation handlers enforce role permissions (RBAC + ABAC), not only login
 * and creator-ownership (ADR-0009).
 *
 *   POST <base>/admin/links/create            links.create_draft
 *   POST <base>/admin/links/edit              links.update_draft (+ destinations.propose on a destination change)
 *   POST <base>/admin/links/toggle-visibility links.update_draft
 *   POST <base>/admin/links/delete            links.archive
 *   POST <base>/admin/links/restore|reinstate links.reinstate
 *
 * Order: unknown/foreign link => "not found" (no existence disclosure) BEFORE the permission verdict.
 */
echo "==> [11] Running Admin link handler RBAC suite (TST-RBAC-ADM-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;
$owner = Migrator::USER_PLATFORM_OWNER;

$editor = UuidV7::generate();
$unitAdmin = UuidV7::generate();
$approver = UuidV7::generate();
$plainUser = UuidV7::generate(); // authenticated_user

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
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, NULL, :granted, :approved, 'TST-RBAC-ADM-001 fixture')"
);
foreach ([
    [$editor, 'Editor RBAC', 'rbac.editor@example.org', 'editor'],
    [$unitAdmin, 'Admin Unit RBAC', 'rbac.unitadmin@example.org', 'unit_admin'],
    [$approver, 'Approver RBAC', 'rbac.approver@example.org', 'approver'],
    [$plainUser, 'Pengguna RBAC', 'rbac.plain@example.org', 'authenticated_user'],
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

$linkRow = static function (string $slug) use ($mig): array {
    $st = $mig->prepare('SELECT id, creator_id, title, status, visibility, version, current_destination_id FROM shortlink.links WHERE slug_normalized = :s');
    $st->execute([':s' => $slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('fixture link missing: ' . $slug);
    }
    return $row;
};
$linkCount = static fn (): int => (int) $mig->query('SELECT count(*) FROM shortlink.links')->fetchColumn();
$mutationAudits = static function (string $linkId) use ($mig): int {
    $st = $mig->prepare('SELECT count(*) FROM shortlink.link_audit_events WHERE link_id = :l');
    $st->execute([':l' => $linkId]);
    return (int) $st->fetchColumn();
};
$create = static function (string $actor, string $slug) use ($post): array {
    return $post($actor, (Branding::basePath() . '/admin/links/create'), [
        'title' => 'Judul ' . $slug,
        'destination_url' => 'https://ahliweb.com/' . $slug,
        'slug_mode' => 'manual',
        'manual_slug' => $slug,
        'publish_now' => '1',
        'visibility' => 'public',
    ]);
};
$setState = static function (string $slug, string $status, ?string $creator = null) use ($mig): void {
    $st = $mig->prepare('UPDATE shortlink.links SET status = :st, creator_id = COALESCE(:cr, creator_id) WHERE slug_normalized = :s');
    $st->execute([':st' => $status, ':cr' => $creator, ':s' => $slug]);
};

// ---------------------------------------------------------------------------------------------------------
// 1. Create: links.create_draft
// ---------------------------------------------------------------------------------------------------------
$before = $linkCount();
foreach ([$plainUser => 'authenticated_user', $approver => 'approver'] as $actor => $label) {
    $r = $create($actor, 'tolak-' . $label);
    TestAssert::true(str_starts_with((string) ($r['headers']['Location'] ?? ''), (Branding::basePath() . '/admin/links?msg=err_forbidden')), "{$label} cannot create (redirect to the link list, a screen they can open)");
    TestAssert::contains('Akses ditolak: akun Anda tidak memiliki izin links.create_draft (RBAC_PERMISSION_DENIED).', $loc($r), "{$label} refusal names permission and reason");
}
TestAssert::same($before, $linkCount(), 'Refused creates insert no link');
$st = $mig->prepare("SELECT count(*) FROM shortlink.reserved_slugs WHERE slug_normalized LIKE 'tolak-%'");
$st->execute();
TestAssert::same(0, (int) $st->fetchColumn(), 'Refused creates reserve no slug');

// The refusal target must be a screen the refused actor can open; the create screen (UI-004) needs the very permission they lack
foreach ([$plainUser => 'authenticated_user', $approver => 'approver'] as $actor => $label) {
    $createScreen = Kernel::handle('GET', (Branding::basePath() . '/admin/links/create'), $html($actor));
    TestAssert::true($createScreen['status'] === 403, "{$label} cannot open the create screen (status {$createScreen['status']})");
    $r = $create($actor, 'tolak-banner-' . $label);
    $target = (string) ($r['headers']['Location'] ?? '');
    $parts = parse_url($target);
    parse_str((string) ($parts['query'] ?? ''), $q);
    $listScreen = Kernel::handle('GET', (string) $parts['path'], $html($actor), $q);
    TestAssert::same(200, $listScreen['status'], "{$label} can open the refusal target");
    TestAssert::contains('Akses ditolak: akun Anda tidak memiliki izin links.create_draft', html_entity_decode((string) $listScreen['body'], ENT_QUOTES), "{$label}: the link list renders the err_forbidden banner");
}
TestAssert::same($before, $linkCount(), 'Banner round trips created no link');

$r = $create($editor, 'milik-editor');
TestAssert::contains('msg=created', (string) ($r['headers']['Location'] ?? ''), 'Editor creates a link');
$r = $create($unitAdmin, 'milik-unitadmin');
TestAssert::contains('msg=created', (string) ($r['headers']['Location'] ?? ''), 'unit_admin creates a link');
$r = $create($owner, 'milik-owner');
TestAssert::contains('msg=created', (string) ($r['headers']['Location'] ?? ''), 'Owner creates a link');
// The REST-style alias route is guarded too
$r = $post($plainUser, (Branding::basePath() . '/admin/links'), ['title' => 'x', 'destination_url' => 'https://ahliweb.com/x']);
TestAssert::contains('msg=err_forbidden', (string) ($r['headers']['Location'] ?? ''), ('POST ' . Branding::basePath() . '/admin/links is guarded as well'));

$e = $linkRow('milik-editor');
$u = $linkRow('milik-unitadmin');
$o = $linkRow('milik-owner');
TestAssert::same($editor, $e['creator_id'], 'Editor link creator recorded');
TestAssert::same('active', $e['status'], 'Editor link published (low-risk destination)');

// ---------------------------------------------------------------------------------------------------------
// 2. Editor: edit own allowed, archive/restore denied (no links.archive / links.reinstate)
// ---------------------------------------------------------------------------------------------------------
$r = $post($editor, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $e['id'], 'title' => 'Judul Editor Baru', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Editor edits own link');
TestAssert::same('Judul Editor Baru', $linkRow('milik-editor')['title'], 'Editor edit persisted');

$r = $post($editor, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $e['id'], 'visibility' => 'unlisted']);
TestAssert::contains('msg=hidden', (string) ($r['headers']['Location'] ?? ''), 'Editor hides own link (links.update_draft)');
TestAssert::same('unlisted', $linkRow('milik-editor')['visibility'], 'Visibility persisted');

$snap = $linkRow('milik-editor');
$audits = $mutationAudits($e['id']);
$r = $post($editor, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $e['id']]);
TestAssert::contains('msg=err_delete', (string) ($r['headers']['Location'] ?? ''), 'Editor cannot archive own link');
TestAssert::contains('izin links.archive (RBAC_PERMISSION_DENIED)', $loc($r), 'Archive refusal names links.archive');
TestAssert::same($snap, $linkRow('milik-editor'), 'Editor link row unchanged after refused archive');
TestAssert::same($audits, $mutationAudits($e['id']), 'No mutation audit after refused archive');

$setState('milik-editor', 'archived');
$snap = $linkRow('milik-editor');
$audits = $mutationAudits($e['id']);
foreach ([(Branding::basePath() . '/admin/links/restore'), (Branding::basePath() . '/admin/links/reinstate')] as $path) {
    $r = $post($editor, $path, ['link_id' => $e['id']]);
    TestAssert::contains('msg=err_restore', (string) ($r['headers']['Location'] ?? ''), "Editor cannot restore own link via {$path}");
    TestAssert::contains('Tautan yang diarsipkan bersifat permanen dan tidak dapat dipulihkan.', $loc($r), 'Archived restore refusal says archived is permanent');
}
TestAssert::same($snap, $linkRow('milik-editor'), 'Archived editor link unchanged after refused restore');
TestAssert::same($audits, $mutationAudits($e['id']), 'No mutation audit after refused restore');
// A suspended link is restorable in principle, but the editor role lacks links.reinstate
$setState('milik-editor', 'suspended');
$snap = $linkRow('milik-editor');
foreach ([(Branding::basePath() . '/admin/links/restore'), (Branding::basePath() . '/admin/links/reinstate')] as $path) {
    $r = $post($editor, $path, ['link_id' => $e['id']]);
    TestAssert::contains('izin links.reinstate (RBAC_PERMISSION_DENIED)', $loc($r), "Editor cannot restore a suspended own link via {$path}");
}
TestAssert::same($snap, $linkRow('milik-editor'), 'Suspended link unchanged after refused restore');
$setState('milik-editor', 'active');

// ---------------------------------------------------------------------------------------------------------
// 3. unit_admin: archives own, cannot restore own (no links.reinstate)
// ---------------------------------------------------------------------------------------------------------
$r = $post($unitAdmin, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $u['id']]);
TestAssert::contains('msg=deleted', (string) ($r['headers']['Location'] ?? ''), 'unit_admin archives own link');
TestAssert::same('archived', $linkRow('milik-unitadmin')['status'], 'Archive persisted');
$snap = $linkRow('milik-unitadmin');
$audits = $mutationAudits($u['id']);
$r = $post($unitAdmin, (Branding::basePath() . '/admin/links/restore'), ['link_id' => $u['id']]);
TestAssert::contains('msg=err_restore', (string) ($r['headers']['Location'] ?? ''), 'unit_admin cannot restore own link');
TestAssert::contains('Tautan yang diarsipkan bersifat permanen dan tidak dapat dipulihkan.', $loc($r), 'Archived refusal says archived is permanent');
TestAssert::same($snap, $linkRow('milik-unitadmin'), 'Archived link unchanged after refused restore');
TestAssert::same($audits, $mutationAudits($u['id']), 'No mutation audit after refused restore');

// ---------------------------------------------------------------------------------------------------------
// 4. Approver owns a link (re-attributed via migrator): since DEC-025 (ADR-0010) approvers hold links.update_draft
//    and destinations.propose (edit + visibility), still no links.archive, plus links.reinstate
// ---------------------------------------------------------------------------------------------------------
$r = $create($owner, 'milik-approver');
$setState('milik-approver', 'active', $approver);
$p = $linkRow('milik-approver');
TestAssert::same($approver, $p['creator_id'], 'Fixture: approver is creator');
$audits = $mutationAudits($p['id']);
$r = $post($approver, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $p['id'], 'title' => 'DIUBAH', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Approver edits own link (DEC-025 grants links.update_draft)');
$r = $post($approver, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $p['id'], 'visibility' => 'unlisted']);
TestAssert::true(!str_contains($loc($r), 'izin links.update_draft'), 'Approver may change visibility (links.update_draft)');
$snap = $linkRow('milik-approver');
$auditsAfterEdits = $mutationAudits($p['id']);
TestAssert::true($auditsAfterEdits > $audits, 'Approver edits are audited');
$r = $post($approver, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $p['id']]);
TestAssert::contains('izin links.archive', $loc($r), 'Approver cannot archive own link (no links.archive)');
TestAssert::same($snap, $linkRow('milik-approver'), 'Approver link unchanged after the refused archive');
TestAssert::same($auditsAfterEdits, $mutationAudits($p['id']), 'No mutation audit after the refused archive');
$setState('milik-approver', 'suspended');
$r = $post($approver, (Branding::basePath() . '/admin/links/restore'), ['link_id' => $p['id']]);
TestAssert::contains('msg=restored', (string) ($r['headers']['Location'] ?? ''), 'Approver restores own link (holds links.reinstate)');
TestAssert::same('active', $linkRow('milik-approver')['status'], 'Restore persisted');

// ---------------------------------------------------------------------------------------------------------
// 5. authenticated_user owning a link has no mutation permission at all
// ---------------------------------------------------------------------------------------------------------
$create($owner, 'milik-plain');
$setState('milik-plain', 'active', $plainUser);
$pl = $linkRow('milik-plain');
foreach ([
    [(Branding::basePath() . '/admin/links/edit'), ['link_id' => $pl['id'], 'title' => 'X', 'destination_url' => '', 'status' => 'active', 'slug' => ''], 'links.update_draft'],
    [(Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $pl['id'], 'visibility' => 'unlisted'], 'links.update_draft'],
    [(Branding::basePath() . '/admin/links/delete'), ['link_id' => $pl['id']], 'links.archive'],
    [(Branding::basePath() . '/admin/links/restore'), ['link_id' => $pl['id']], 'links.reinstate'],
] as [$path, $body, $perm]) {
    $r = $post($plainUser, $path, $body);
    TestAssert::contains("izin {$perm} (RBAC_PERMISSION_DENIED)", $loc($r), "authenticated_user denied {$perm} on {$path}");
}
TestAssert::same($pl, $linkRow('milik-plain'), 'authenticated_user link unchanged');

// ---------------------------------------------------------------------------------------------------------
// 5b. Two roles on the same root unit (unit_admin + approver) must evaluate, not fail with a bind error
// ---------------------------------------------------------------------------------------------------------
$dual = UuidV7::generate();
$insUser->execute([':id' => $dual, ':name' => 'Dua Peran RBAC', ':email' => 'rbac.dual@example.org']);
foreach (['unit_admin', 'approver'] as $roleKey) {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $dual,
        ':role' => $roleId($roleKey),
        ':unit' => $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600),
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
}
$r = $create($dual, 'milik-dual');
TestAssert::contains('msg=created', (string) ($r['headers']['Location'] ?? ''), 'User with two roles on the same unit can create (no AUTHZ_ERROR)');
$dl = $linkRow('milik-dual');
$r = $post($dual, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $dl['id']]);
TestAssert::contains('msg=deleted', (string) ($r['headers']['Location'] ?? ''), 'User with two roles archives own link');
$r = $post($dual, (Branding::basePath() . '/admin/links/restore'), ['link_id' => $dl['id']]);
TestAssert::contains('Tautan yang diarsipkan bersifat permanen', $loc($r), 'Archived link stays terminal for a dual-role user');
$setState('milik-dual', 'suspended');
$r = $post($dual, (Branding::basePath() . '/admin/links/restore'), ['link_id' => $dl['id']]);
TestAssert::contains('msg=restored', (string) ($r['headers']['Location'] ?? ''), 'Dual-role user (links.reinstate via approver) restores a suspended own link');

// ---------------------------------------------------------------------------------------------------------
// 6. Ordering: foreign/unknown link => not found, never a permission verdict (no existence disclosure)
// ---------------------------------------------------------------------------------------------------------
$foreignPaths = [
    [(Branding::basePath() . '/admin/links/edit'), 'err_update', ['title' => 'X', 'destination_url' => '', 'status' => 'active', 'slug' => '']],
    [(Branding::basePath() . '/admin/links/toggle-visibility'), 'err_update', ['visibility' => 'unlisted']],
    [(Branding::basePath() . '/admin/links/delete'), 'err_delete', []],
    [(Branding::basePath() . '/admin/links/restore'), 'err_restore', []],
];
$ownerLinkBefore = $linkRow('milik-owner');
foreach ([$plainUser => 'authenticated_user (no permission)', $editor => 'editor'] as $actor => $label) {
    foreach ($foreignPaths as [$path, $key, $extra]) {
        $r = $post($actor, $path, array_merge(['link_id' => $o['id']], $extra));
        TestAssert::contains("msg={$key}", (string) ($r['headers']['Location'] ?? ''), "{$label}: foreign link refused on {$path}");
        TestAssert::contains(LinkOwnership::DENY_CODE, $loc($r), "{$label}: foreign link reported as not found on {$path}");
        TestAssert::true(!str_contains($loc($r), 'Akses ditolak'), "{$label}: no permission verdict leaked for a foreign link on {$path}");
    }
}
$unknown = UuidV7::generate();
foreach ($foreignPaths as [$path, $key, $extra]) {
    $r = $post($editor, $path, array_merge(['link_id' => $unknown], $extra));
    TestAssert::contains(LinkOwnership::DENY_CODE, $loc($r), "Unknown link id reported as not found on {$path}");
}
$r = $post($editor, (Branding::basePath() . '/admin/links/edit'), ['link_id' => "x' OR '1'='1", 'title' => 'X']);
TestAssert::contains(LinkOwnership::DENY_CODE, $loc($r), 'Malformed link id reported as not found (fail closed)');
TestAssert::same($ownerLinkBefore, $linkRow('milik-owner'), 'Owner link unchanged by all foreign attempts');

// ---------------------------------------------------------------------------------------------------------
// 7. Edit with destination change needs destinations.propose in addition to links.update_draft
// ---------------------------------------------------------------------------------------------------------
$st = $mig->prepare(
    "DELETE FROM shortlink.role_permissions WHERE role_id = :r AND permission_id = (SELECT id FROM shortlink.permissions WHERE key = 'destinations.propose')"
);
$st->execute([':r' => $roleId('editor')]);
TestAssert::same(1, $st->rowCount(), 'Fixture: destinations.propose removed from editor role');
$snap = $linkRow('milik-editor');
$r = $post($editor, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $e['id'], 'title' => 'Judul Editor Baru', 'destination_url' => 'https://ahliweb.com/tujuan-lain', 'status' => 'active', 'slug' => '']);
TestAssert::contains('izin destinations.propose (RBAC_PERMISSION_DENIED)', $loc($r), 'Destination change refused without destinations.propose');
TestAssert::same($snap, $linkRow('milik-editor'), 'Link unchanged after refused destination change');
$r = $post($editor, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $e['id'], 'title' => 'Hanya Judul', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Title-only edit still allowed without destinations.propose');
$st = $mig->prepare(
    "INSERT INTO shortlink.role_permissions (role_id, permission_id, grantable, granted_by, reason)
     SELECT :r, id, false, :g, 'TST-RBAC-ADM-001 restore' FROM shortlink.permissions WHERE key = 'destinations.propose'"
);
$st->execute([':r' => $roleId('editor'), ':g' => $grantor]);
$r = $post($editor, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $e['id'], 'title' => 'Hanya Judul', 'destination_url' => 'https://ahliweb.com/tujuan-lain', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Destination change allowed once destinations.propose is held');

// ---------------------------------------------------------------------------------------------------------
// 8. Owner (platform_owner, all permissions) can do everything, on own and on foreign links
// ---------------------------------------------------------------------------------------------------------
$r = $post($owner, (Branding::basePath() . '/admin/links/edit'), ['link_id' => $o['id'], 'title' => 'Owner Edit', 'destination_url' => '', 'status' => 'active', 'slug' => '']);
TestAssert::contains('msg=updated', (string) ($r['headers']['Location'] ?? ''), 'Owner edits own link');
$r = $post($owner, (Branding::basePath() . '/admin/links/toggle-visibility'), ['link_id' => $e['id'], 'visibility' => 'public']);
TestAssert::contains('msg=unhidden', (string) ($r['headers']['Location'] ?? ''), 'Owner changes visibility of a foreign link');
$r = $post($owner, (Branding::basePath() . '/admin/links/delete'), ['link_id' => $e['id']]);
TestAssert::contains('msg=deleted', (string) ($r['headers']['Location'] ?? ''), 'Owner archives a foreign link');
TestAssert::same('archived', $linkRow('milik-editor')['status'], 'Owner archive persisted');
// POL-ARCHIVED-RO (ABAC) still makes archived links immutable, even for the owner role holding links.reinstate
$r = $post($owner, (Branding::basePath() . '/admin/links/reinstate'), ['link_id' => $e['id']]);
TestAssert::contains('msg=err_restore', (string) ($r['headers']['Location'] ?? ''), 'Owner cannot restore an archived link (ABAC archived-immutable)');
TestAssert::contains('Tautan yang diarsipkan bersifat permanen dan tidak dapat dipulihkan.', $loc($r), 'Archived restore refusal says archived is permanent (owner too)');
TestAssert::same('archived', $linkRow('milik-editor')['status'], 'Archived link unchanged after refused restore');
$setState('milik-editor', 'suspended');
$r = $post($owner, (Branding::basePath() . '/admin/links/reinstate'), ['link_id' => $e['id']]);
TestAssert::contains('msg=restored', (string) ($r['headers']['Location'] ?? ''), 'Owner reinstates a foreign suspended link');
TestAssert::same('active', $linkRow('milik-editor')['status'], 'Owner reinstate persisted');

// ---------------------------------------------------------------------------------------------------------
// 9. Unauthenticated requests still go to login
// ---------------------------------------------------------------------------------------------------------
$r = Kernel::handle('POST', (Branding::basePath() . '/admin/links/delete'), ['Accept' => 'text/html'], [], ['link_id' => $o['id']]);
TestAssert::true(!str_contains((string) ($r['headers']['Location'] ?? ''), 'msg=deleted'), 'Anonymous archive does not succeed');
TestAssert::same('active', $linkRow('milik-owner')['status'], 'Owner link not archived by anonymous request');

echo sprintf("    [PASS] 11_admin_link_handlers_rbac_smoke.php (%d assertions)\n", TestAssert::$assertions);
