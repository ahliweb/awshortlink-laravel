<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\RbacAbacService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-IAM-DUAL-001 (Unreleased, issue #96, ADR-0006, ADR-0010, approval queue on the Peran screen): a sensitive or protected role (roles.sensitivity) is never
 * granted directly from the Pengguna screen, for any actor including global accounts (org_admin, owner). The screen
 * creates a pending access_change_request through the same rule as RbacAbacService::assignRoleOrRequest (the role does not
 * become active), the requester cannot approve it, an independent authorized second party can, and normal roles are still
 * granted at once. The SoD exemption of ADR-0010 (own link approval) does not apply to access change requests.
 */
echo "==> [31] Running IAM sensitive role dual-control suite (TST-IAM-DUAL-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$unitA = Migrator::UNIT_BRANCH_NORTH;
$owner = Migrator::USER_PLATFORM_OWNER;
$secondOwner = Migrator::USER_SECURITY_APPROVER;

$adminG = UuidV7::generate();   // org_admin, global assignment
$adminG2 = UuidV7::generate();  // org_admin, global assignment (independent second party)
$adminR = UuidV7::generate();   // org_admin, unit scope on the root unit (how the UI invitation stores it)
$uaA = UuidV7::generate();      // unit_admin @ A
$staff = UuidV7::generate();    // editor @ A (target)
$staff2 = UuidV7::generate();   // editor @ A (target)
$staff3 = UuidV7::generate();   // editor @ A (target)

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, 'seed-hash-unchanged', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
$emails = [];
foreach ([
    [$adminG, 'Admin Global', 'admin.g'], [$adminG2, 'Admin Global Dua', 'admin.g2'], [$adminR, 'Admin Root Unit', 'admin.r'],
    [$uaA, 'Admin Unit A', 'ua.a'], [$staff, 'Staf A', 'staff'], [$staff2, 'Staf A2', 'staff2'], [$staff3, 'Staf A3', 'staff3'],
] as [$id, $name, $local]) {
    $emails[$id] = 'iam31.' . $local . '@example.org';
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $emails[$id]]);
}
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-IAM-DUAL-001 fixture')"
);
foreach ([
    [$adminG, 'org_admin', 'global', null], [$adminG2, 'org_admin', 'global', null], [$adminR, 'org_admin', 'unit', $root],
    [$uaA, 'unit_admin', 'unit_descendants', $unitA], [$staff, 'editor', 'unit', $unitA], [$staff2, 'editor', 'unit', $unitA], [$staff3, 'editor', 'unit', $unitA],
] as [$u, $role, $scope, $unit]) {
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $u, ':role' => $roleId($role), ':scope' => $scope, ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $secondOwner,
    ]);
}
$insMem = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
     VALUES (:id, :user, :unit, 'active', :by, 'TST-IAM-DUAL-001 fixture')"
);
foreach ([[$uaA, $unitA], [$staff, $unitA], [$staff2, $unitA], [$staff3, $unitA], [$adminR, $root]] as [$u, $unit]) {
    $insMem->execute([':id' => UuidV7::generate(), ':user' => $u, ':unit' => $unit, ':by' => $owner]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$get = static fn (string $actor, string $path, array $q = []): array => Kernel::handle('GET', $path, $html($actor), $q);
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$refused = static fn (array $r): bool => str_contains((string) ($r['headers']['Location'] ?? ''), 'err_forbidden');
$one = static function (string $sql, array $p = []) use ($mig): mixed {
    $st = $mig->prepare($sql);
    $st->execute($p);
    return $st->fetchColumn();
};
$activeRoles = static fn (string $u): string => (string) $one(
    'SELECT coalesce(string_agg(r.key, \',\' ORDER BY r.key), \'\') FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND a.revoked_at IS NULL',
    [':u' => $u]
);
$pending = static fn (string $target, string $role): int => (int) $one(
    "SELECT count(*) FROM shortlink.access_change_requests c JOIN shortlink.roles r ON r.id = c.role_id WHERE c.target_user_id = :t AND r.key = :r AND c.status = 'pending'",
    [':t' => $target, ':r' => $role]
);
$requestId = static fn (string $target, string $role): string => (string) $one(
    "SELECT c.id::text FROM shortlink.access_change_requests c JOIN shortlink.roles r ON r.id = c.role_id WHERE c.target_user_id = :t AND r.key = :r AND c.status = 'pending' ORDER BY c.created_at DESC LIMIT 1",
    [':t' => $target, ':r' => $role]
);
$edit = static fn (string $actor, string $target, string $role): array => $post($actor, (Branding::basePath() . '/admin/users/edit'), [
    'user_id' => $target, 'name' => 'Staf Diubah', 'status' => 'active', 'unit_id' => '', 'role_key' => $role,
]);

TestAssert::same('editor', $activeRoles($staff), 'fixture: staff holds editor only');
$sensitive = (int) $one("SELECT count(*) FROM shortlink.roles WHERE sensitivity IN ('sensitive','protected') AND key IN ('approver','org_admin','auditor')");
TestAssert::same(3, $sensitive, 'fixture: approver, org_admin and auditor are sensitive roles');

// ---------------------------------------------------------------------------------------------------------
// 1. users/edit: sensitive role -> pending request, nothing active, current roles untouched (every global actor)
// ---------------------------------------------------------------------------------------------------------
foreach ([[$adminG, $staff, 'org_admin global'], [$adminR, $staff2, 'org_admin unit@root'], [$owner, $staff3, 'platform owner']] as [$actor, $target, $label]) {
    foreach (['approver', 'org_admin'] as $role) {
        $before = $pending($target, $role);
        $r = $edit($actor, $target, $role);
        TestAssert::true(str_contains($loc($r), 'msg=role_pending'), "{$label} grants {$role} via users/edit: the screen reports a pending request: " . $loc($r));
        TestAssert::true(!in_array($role, explode(',', $activeRoles($target)), true), "{$label}: {$role} is NOT active after users/edit");
        TestAssert::same($before + 1, $pending($target, $role), "{$label}: exactly one pending request for {$role}");
        TestAssert::true(str_contains($activeRoles($target), 'editor'), "{$label}: the current editor role is not revoked by a pending request");
    }
}
$req = (string) $one("SELECT requested_by::text FROM shortlink.access_change_requests WHERE id = :i", [':i' => $requestId($staff, 'approver')]);
TestAssert::same($adminG, $req, 'the request records the requester');
TestAssert::true((int) $one("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'user_roles.request_created' AND actor_id = :a", [':a' => $adminG]) >= 2, 'request creation is audited (user_roles.request_created)');

// resubmitting while pending does not stack requests; the screen still says pending
$r = $edit($adminG, $staff, 'approver');
TestAssert::true(str_contains($loc($r), 'msg=role_pending'), 'resubmitting a pending role still reports pending');
TestAssert::same(1, $pending($staff, 'approver'), 'no duplicate pending request for the same target and role');

// honest feedback on the screen
$page = (string) $get($adminG, (Branding::basePath() . '/admin/users'), ['msg' => 'role_pending', 'role_pending' => 'approver'])['body'];
TestAssert::contains('menunggu persetujuan', $page, 'screen says the role is waiting for approval');
TestAssert::true(!str_contains($page, 'berhasil diperbarui') && !str_contains($page, 'berhasil diberikan'), 'screen does not claim the role was granted');
TestAssert::true(!str_contains((string) $get($adminG, (Branding::basePath() . '/admin/users'), ['msg' => 'role_pending', 'role_pending' => '<script>x</script>'])['body'], '<script>x</script>'), 'the role name in the notice is not injectable');

// ---------------------------------------------------------------------------------------------------------
// 2. SoD: the requester cannot approve; an independent authorized second party can
// ---------------------------------------------------------------------------------------------------------
$rid = $requestId($staff, 'approver');
try {
    RbacAbacService::decideAccessChangeRequest(approverId: $adminG, requestId: $rid, decision: 'approved', decisionReason: 'persetujuan sendiri');
    TestAssert::true(false, 'the requester approved their own request');
} catch (RuntimeException $e) {
    TestAssert::true(str_contains($e->getMessage(), 'SOD_SELF_APPROVAL_FORBIDDEN'), 'the requester (org_admin, SoD-exempt for links, ADR-0010) cannot approve the own request: ' . $e->getMessage());
}
TestAssert::same('editor', $activeRoles($staff), 'still not active after the refused self-approval');
$dec = RbacAbacService::decideAccessChangeRequest(approverId: $adminG2, requestId: $rid, decision: 'approved', decisionReason: 'disetujui pihak kedua independen');
TestAssert::same('approved', $dec['status'], 'the independent second party approves');
TestAssert::same('approver,editor', $activeRoles($staff), 'the role is active only after the second approval');
TestAssert::same($adminG2, (string) $one('SELECT approved_by::text FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND r.key = \'approver\'', [':u' => $staff]), 'the assignment records the approver');
TestAssert::same($adminG, (string) $one('SELECT granted_by::text FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND r.key = \'approver\'', [':u' => $staff]), 'the assignment records the requester as grantor');
// a role the target already holds is not requested again
$r = $edit($adminG, $staff, 'approver');
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'saving a user that already holds the sensitive role is a normal update: ' . $loc($r));
TestAssert::same(0, $pending($staff, 'approver'), 'no new request for an already held role');
TestAssert::same('approver,editor', $activeRoles($staff), 'roles unchanged by the plain save');

// ---------------------------------------------------------------------------------------------------------
// 3. Non-sensitive roles and refusals keep working as before
// ---------------------------------------------------------------------------------------------------------
$r = $edit($adminG, $staff2, 'analyst');
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'a normal role is still granted at once: ' . $loc($r));
TestAssert::same('analyst', $activeRoles($staff2), 'analyst is active immediately (replaces the previous roles as before)');
$reqBefore = (int) $one('SELECT count(*) FROM shortlink.access_change_requests');
$r = $edit($uaA, $staff, 'approver');
TestAssert::true($refused($r), 'unit_admin cannot grant a sensitive role (ceiling): refused');
TestAssert::same($reqBefore, (int) $one('SELECT count(*) FROM shortlink.access_change_requests'), 'no request created by the refused grant');
$r = $edit($adminG, $adminG, 'auditor');
TestAssert::true($refused($r), 'an account cannot request a sensitive role for itself');
TestAssert::same($reqBefore, (int) $one('SELECT count(*) FROM shortlink.access_change_requests'), 'no self request written');
$r = $edit($adminG, $staff2, 'platform_owner');
TestAssert::true($refused($r), 'org_admin cannot even request platform_owner');

// ---------------------------------------------------------------------------------------------------------
// 4. users/create
// ---------------------------------------------------------------------------------------------------------
$r = $post($adminG, (Branding::basePath() . '/admin/users/create'), ['name' => 'Penyetuju Baru', 'email' => 'iam31.new.approver@example.org', 'unit_id' => $unitA, 'role_key' => 'approver', 'password' => bin2hex(random_bytes(12)), 'mfa_status' => 'disabled']);
TestAssert::true(str_contains($loc($r), 'msg=user_created') && str_contains($loc($r), 'role_pending=approver'), 'users/create with a sensitive role reports the pending request: ' . $loc($r));
$newA = (string) $one("SELECT id::text FROM shortlink.users WHERE email = 'iam31.new.approver@example.org'");
TestAssert::true($newA !== '', 'the account is created');
TestAssert::same('', $activeRoles($newA), 'the new account holds no active sensitive role');
TestAssert::same(1, $pending($newA, 'approver'), 'a pending request exists for the new account');
$pageNew = (string) $get($adminG, (Branding::basePath() . '/admin/users'), ['msg' => 'user_created_no_mfa', 'role_pending' => 'approver', 'new_name' => 'Penyetuju Baru', 'new_email' => 'iam31.new.approver@example.org', 'new_pw' => 'x'])['body'];
TestAssert::contains('menunggu persetujuan', $pageNew, 'the created-account box states the role waits for approval');
$ridNew = $requestId($newA, 'approver');
$decNew = RbacAbacService::decideAccessChangeRequest(approverId: $adminG2, requestId: $ridNew, decision: 'approved', decisionReason: 'disetujui pihak kedua');
TestAssert::same('approver', $activeRoles($newA), 'the second approval activates the role of the created account');

$r = $post($adminG, (Branding::basePath() . '/admin/users/create'), ['name' => 'Org Admin Baru', 'email' => 'iam31.new.admin@example.org', 'unit_id' => $unitA, 'role_key' => 'org_admin', 'password' => bin2hex(random_bytes(12)), 'mfa_status' => 'disabled']);
$newAdm = (string) $one("SELECT id::text FROM shortlink.users WHERE email = 'iam31.new.admin@example.org'");
TestAssert::true(str_contains($loc($r), 'role_pending=org_admin') && $activeRoles($newAdm) === '' && $pending($newAdm, 'org_admin') === 1, 'creating a org_admin account leaves it without the role until approved');
$r = $post($adminG, (Branding::basePath() . '/admin/users/create'), ['name' => 'Editor Baru', 'email' => 'iam31.new.editor@example.org', 'unit_id' => $unitA, 'role_key' => 'editor', 'password' => bin2hex(random_bytes(12)), 'mfa_status' => 'disabled']);
$newEd = (string) $one("SELECT id::text FROM shortlink.users WHERE email = 'iam31.new.editor@example.org'");
TestAssert::true(str_contains($loc($r), 'msg=user_created') && !str_contains($loc($r), 'role_pending') && $activeRoles($newEd) === 'editor', 'creating an editor account still grants editor at once');
TestAssert::same(0, $pending($newEd, 'editor'), 'no request for a normal role');
$r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Oleh UA', 'email' => 'iam31.ua.approver@example.org', 'unit_id' => $unitA, 'role_key' => 'approver', 'password' => bin2hex(random_bytes(12))]);
TestAssert::true($refused($r), 'unit_admin cannot create an account with a sensitive role');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam31.ua.approver@example.org'"), 'nothing written for the refused create');

// ---------------------------------------------------------------------------------------------------------
// 5. Approval queue on the Peran screen (HTTP end to end): list, decide, SoD, double decision, no PERM-045
// ---------------------------------------------------------------------------------------------------------
$staff4 = $one("SELECT id::text FROM shortlink.users WHERE email = 'iam31.new.editor@example.org'"); // editor account created above
$staff5 = $newAdm; // org_admin account created above (no active role yet, pending request)
$decide = static fn (string $actor, string $rid, string $decision, string $reason = ''): array => $post($actor, (Branding::basePath() . '/admin/roles/requests/decide'), ['request_id' => $rid, 'decision' => $decision, 'reason' => $reason]);
$cnt = static fn (string $sql, array $p = []): int => (int) $one($sql, $p);

$r = $edit($adminG, $staff4, 'approver');
TestAssert::true(str_contains($loc($r), 'msg=role_pending'), 'A (org_admin) requests approver for a staff member: ' . $loc($r));
$ridA = $requestId($staff4, 'approver');
$q = (string) $get($adminG2, (Branding::basePath() . '/admin/roles'))['body'];
TestAssert::contains('Permintaan Peran Menunggu Persetujuan', $q, 'an authorized second party sees the queue');
TestAssert::true(str_contains($q, $ridA) && str_contains($q, $emails[$adminG] === '' ? '' : 'Admin Global') && str_contains($q, 'iam31.new.editor@example.org'), 'the queue lists requester, target and the request');
TestAssert::contains('name="decision" value="approve"', $q, 'the second party gets approve and deny buttons');
$qA = (string) $get($adminG, (Branding::basePath() . '/admin/roles'))['body'];
TestAssert::contains('Anda pemohon: tidak dapat memutuskan', $qA, 'the requester sees the row without decision buttons');
TestAssert::true(!str_contains($qA, 'value="' . $ridA . '"'), 'no decision form for the requester on its own request');

// requester cannot decide (forced POST)
$r = $decide($adminG, $ridA, 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_self'), 'the requester cannot decide its own request: ' . $loc($r));
TestAssert::same(1, $pending($staff4, 'approver'), 'still pending after the refused self decision');
TestAssert::same('editor', $activeRoles($staff4), 'nothing granted');
$banner = (string) $get($adminG, (Branding::basePath() . '/admin/roles'), ['msg' => 'err_req_self'])['body'];
TestAssert::contains('pemohon tidak dapat memutuskan permintaannya sendiri', $banner, 'friendly Indonesian refusal banner');

// target cannot decide: a org_admin target (adminG2) for a request made by adminG
$r = $edit($adminG, $adminG2, 'auditor');
$ridT = $requestId($adminG2, 'auditor');
TestAssert::true($ridT !== '', 'a request exists whose target is the second org_admin');
$r = $decide($adminG2, $ridT, 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_target'), 'the target cannot approve its own role grant: ' . $loc($r));
TestAssert::true(!str_contains((string) $get($adminG2, (Branding::basePath() . '/admin/roles'))['body'], 'value="' . $ridT . '"'), 'no decision form for the target either');
TestAssert::same(1, $pending($adminG2, 'auditor'), 'still pending');

// independent approval (platform owner) activates the role
$r = $decide($owner, $ridA, 'approve', 'Disetujui pemilik platform');
TestAssert::true(str_contains($loc($r), 'msg=req_approved'), 'the platform owner approves: ' . $loc($r));
TestAssert::same('approver,editor', $activeRoles($staff4), 'the role is active after approval');
TestAssert::same(0, $pending($staff4, 'approver'), 'no longer pending');
TestAssert::same($owner, (string) $one("SELECT decided_by::text FROM shortlink.access_change_requests WHERE id = :i", [':i' => $ridA]), 'the decision is recorded');
TestAssert::true($cnt("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'user_roles.request_approved' AND actor_id = :a", [':a' => $owner]) >= 1, 'the approval is audited');
// the new role applies to later authorization: staff4 now holds approver (links.approve)
TestAssert::same(1, $cnt("SELECT count(*) FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND r.key = 'approver' AND a.revoked_at IS NULL AND a.approved_by = :o", [':u' => $staff4, ':o' => $owner]), 'assignment carries approved_by');
$perm = \App\Domain\AccessControl\Gate\AuthorizationPipeline::evaluate(actorId: $staff4, permissionKey: 'links.approve', resourceType: 'links', resourceAttributes: ['unit_id' => $unitA], pdo: PostgreSql::connection('pgsql', true), recordAudit: false);
TestAssert::true(in_array('approver', $perm['matched_roles'], true) && $perm['reason_code'] !== 'RBAC_PERMISSION_DENIED', 'after approval the pipeline sees the approver role and holds links.approve by RBAC (reason: ' . $perm['reason_code'] . ')');

// double decision refused
$r = $decide($owner, $ridA, 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_decided'), 'a second decision on the same request is refused: ' . $loc($r));
TestAssert::same(1, $cnt("SELECT count(*) FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND r.key = 'approver' AND a.revoked_at IS NULL", [':u' => $staff4]), 'no second assignment');
$r = $decide($adminG2, $ridA, 'deny', 'terlambat');
TestAssert::true(str_contains($loc($r), 'err_req_decided'), 'denying an approved request is refused too');

// another request: denial needs a reason, then no assignment
$r = $edit($adminG, $staff3, 'auditor');
$ridD = $requestId($staff3, 'auditor');
TestAssert::true($ridD !== '', 'a request for auditor exists');
$r = $decide($owner, $ridD, 'deny', '');
TestAssert::true(str_contains($loc($r), 'err_req_reason'), 'denial without a reason is refused: ' . $loc($r));
TestAssert::same(1, $pending($staff3, 'auditor'), 'still pending after the refused denial');
$r = $decide($adminG2, $ridD, 'deny', 'Tidak sesuai kebutuhan unit');
TestAssert::true(str_contains($loc($r), 'msg=req_denied'), 'the second party denies with a reason: ' . $loc($r));
TestAssert::true(!str_contains($activeRoles($staff3), 'auditor'), 'no assignment after the denial');
TestAssert::same('denied', (string) $one('SELECT status FROM shortlink.access_change_requests WHERE id = :i', [':i' => $ridD]), 'the request is marked denied');
TestAssert::true($cnt("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'user_roles.request_denied' AND actor_id = :a", [':a' => $adminG2]) >= 1, 'the denial is audited');
$r = $decide($owner, $ridD, 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_decided') && !str_contains($activeRoles($staff3), 'auditor'), 'a denied request cannot be approved afterwards');

// accounts without PERM-045: no queue, forced POST refused
$r = $edit($adminG, $staff, 'auditor');
$ridF = $requestId($staff, 'auditor');
foreach ([[$uaA, 'unit_admin'], [$staff2, 'analyst']] as [$who, $label]) {
    $page = $get($who, (Branding::basePath() . '/admin/roles'));
    TestAssert::true(!str_contains((string) $page['body'], 'Permintaan Peran Menunggu Persetujuan') && !str_contains((string) $page['body'], $ridF), "{$label} does not see the approval queue");
    $r = $decide($who, $ridF, 'approve', 'paksa');
    TestAssert::true(str_contains($loc($r), 'err_req_forbidden'), "{$label}: forced POST refused: " . $loc($r));
}
TestAssert::same(1, $pending($staff, 'auditor'), 'still pending after the forced POSTs');
TestAssert::true(!str_contains($activeRoles($staff), 'auditor'), 'nothing granted by the forced POSTs');
$r = $decide($adminG2, 'bukan-uuid', 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_input'), 'invalid request id is refused');
$r = $decide($adminG2, UuidV7::generate(), 'approve');
TestAssert::true(str_contains($loc($r), 'err_req_notfound'), 'unknown request id is refused');
$qEmpty = (string) $get($owner, (Branding::basePath() . '/admin/roles'))['body'];
TestAssert::true(!str_contains($qEmpty, 'value="' . $ridA . '"'), 'decided requests are not offered again');
// org_admin with a unit scope on the root unit (UI invitation shape) can decide too
$r = $decide($adminR, $ridF, 'approve', 'Disetujui admin root');
TestAssert::true(str_contains($loc($r), 'msg=req_approved') && str_contains($activeRoles($staff), 'auditor'), 'org_admin with a unit scope on the root unit decides (global IAM mandate): ' . $loc($r));

echo sprintf("    [PASS] 31_iam_sensitive_role_dual_control_smoke.php (%d assertions)\n", TestAssert::$assertions);
