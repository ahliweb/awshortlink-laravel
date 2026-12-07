<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Links\LinkLifecycleService;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-IAM-UNIT-001 (v1.5.5, issue #85 "Pertahankan matriks", issue #87 item 3, DEC-029): the IAM screens and their POST
 * handlers work inside the unit scope of the actor. Before, every IAM handler opened RlsContext::systemGlobal() and labelled
 * the audit attribute with the root unit, so any signed-in account could list and change every user, and an Admin Unit
 * could neither be scoped nor refused correctly.
 *
 * Fixture: two child units of the root (Cabang Utara = A, Cabang Timur = B); unit_admin A and B (unit_descendants), editor staff A and B,
 * an assignment-only user in A, an account with a GLOBAL assignment that also has a membership in A, an A-scoped approver,
 * and a global org_admin. unit_admin's permission matrix (config/permissions.php) is NOT changed by this suite.
 */
echo "==> [24] Running IAM unit scope suite (TST-IAM-UNIT-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$root = Migrator::UNIT_ROOT;
$unitA = Migrator::UNIT_BRANCH_NORTH;
$unitB = Migrator::UNIT_BRANCH_EAST;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$uaA = UuidV7::generate();
$uaB = UuidV7::generate();
$staffA = UuidV7::generate();
$staffA2 = UuidV7::generate();
$staffB = UuidV7::generate();
$asgOnlyA = UuidV7::generate();
$globalInA = UuidV7::generate();
$apprA = UuidV7::generate();
$admin = UuidV7::generate();

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, 'seed-hash-unchanged', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), 'active', false)"
);
$emails = [];
foreach ([
    [$uaA, 'Admin Unit A', 'ua.a'],
    [$uaB, 'Admin Unit B', 'ua.b'],
    [$staffA, 'Staf A', 'staff.a'],
    [$staffA2, 'Staf A2', 'staff.a2'],
    [$staffB, 'Staf B', 'staff.b'],
    [$asgOnlyA, 'Penugasan Saja A', 'asg.a'],
    [$globalInA, 'Akun Organisasi di A', 'global.in.a'],
    [$apprA, 'Penyetuju A', 'appr.a'],
    [$admin, 'Admin Utama', 'org.admin'],
] as [$id, $name, $local]) {
    $emails[$id] = 'iam24.' . $local . '@example.org';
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
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-IAM-UNIT-001 fixture')"
);
foreach ([
    [$uaA, 'unit_admin', 'unit_descendants', $unitA],
    [$uaB, 'unit_admin', 'unit_descendants', $unitB],
    [$staffA, 'editor', 'unit', $unitA],
    [$staffA2, 'editor', 'unit', $unitA],
    [$staffB, 'editor', 'unit', $unitB],
    [$asgOnlyA, 'editor', 'unit', $unitA],
    [$globalInA, 'org_admin', 'global', null],
    [$apprA, 'approver', 'unit', $unitA],
    [$admin, 'org_admin', 'global', null],
] as [$u, $role, $scope, $unit]) {
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $u, ':role' => $roleId($role), ':scope' => $scope, ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
}
$insMem = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
     VALUES (:id, :user, :unit, 'active', :by, 'TST-IAM-UNIT-001 fixture')"
);
foreach ([
    [$uaA, $unitA], [$uaB, $unitB], [$staffA, $unitA], [$staffA2, $unitA], [$staffB, $unitB],
    [$globalInA, $unitA], [$apprA, $unitA],
] as [$u, $unit]) {
    $insMem->execute([':id' => UuidV7::generate(), ':user' => $u, ':unit' => $unit, ':by' => $owner]);
}
$insSess = $mig->prepare(
    "INSERT INTO shortlink.sessions (id, user_id, mfa_verified, expires_at) VALUES (:id, :u, true, now() + interval '1 hour')"
);
$sess = [];
foreach ([$staffA, $staffA2, $staffB, $asgOnlyA] as $u) {
    $sess[$u] = 'sess-iam24-' . substr(str_replace('-', '', $u), 0, 20);
    $insSess->execute([':id' => $sess[$u], ':u' => $u]);
}

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$get = static fn (string $actor, string $path, array $q = []): array => Kernel::handle('GET', $path, $html($actor), $q);
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $html($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$refused = static fn (array $r): bool => str_contains((string) ($r['headers']['Location'] ?? ''), 'err_forbidden');
$one = static function (string $sql, array $p = []) use ($mig): mixed {
    $st = $mig->prepare($sql);
    $st->execute(array_map(static fn (mixed $v): mixed => $v === '' ? null : $v, $p));
    return $st->fetchColumn();
};
$userRow = static function (string $id) use ($mig): array {
    $st = $mig->prepare('SELECT name, status, password_hash, mfa_enrolled_at, version FROM shortlink.users WHERE id = :id');
    $st->execute([':id' => $id]);
    return (array) $st->fetch(PDO::FETCH_ASSOC);
};
$activeSessions = static fn (string $u): int => (int) $one('SELECT count(*) FROM shortlink.sessions WHERE user_id = :u AND revoked_at IS NULL', [':u' => $u]);
$activeRole = static fn (string $u): string => (string) $one(
    'SELECT string_agg(r.key || \'@\' || coalesce(a.unit_id::text, \'global\'), \',\' ORDER BY r.key) FROM shortlink.user_role_assignments a JOIN shortlink.roles r ON r.id = a.role_id WHERE a.user_id = :u AND a.revoked_at IS NULL',
    [':u' => $u]
);
$auditUnit = static fn (string $subject, string $action): ?string => ($v = $one(
    'SELECT unit_id::text FROM shortlink.link_audit_events WHERE subject_id = :s AND action = :a ORDER BY id DESC LIMIT 1',
    [':s' => $subject, ':a' => $action]
)) === false ? '__none__' : ($v === null ? null : (string) $v);

// ---------------------------------------------------------------------------------------------------------
// 1. Pengguna: the list is scoped (UI-012)
// ---------------------------------------------------------------------------------------------------------
$listUaA = (string) $get($uaA, (Branding::basePath() . '/admin/users'))['body'];
TestAssert::contains($emails[$staffA], $listUaA, 'Admin Unit A sees staff A');
TestAssert::contains($emails[$staffA2], $listUaA, 'Admin Unit A sees staff A2');
TestAssert::contains($emails[$asgOnlyA], $listUaA, 'Admin Unit A sees the user that is in the unit through an assignment only');
TestAssert::contains($emails[$uaA], $listUaA, 'Admin Unit A sees itself');
TestAssert::true(!str_contains($listUaA, $emails[$staffB]), 'Admin Unit A does NOT see staff B');
TestAssert::true(!str_contains($listUaA, $emails[$uaB]), 'Admin Unit A does NOT see Admin Unit B');
TestAssert::true(!str_contains($listUaA, $emails[$admin]), 'Admin Unit A does not see the global org_admin (no unit of its own)');
TestAssert::true(!str_contains($listUaA, 'platform.owner') && !str_contains($listUaA, 'Superadmin Owner'), 'Admin Unit A does not see owner accounts');
TestAssert::contains($emails[$globalInA], $listUaA, 'A global-scope account that is a member of unit A is listed (it is in the unit) ...');
TestAssert::contains('di luar kewenangan Admin Unit', $listUaA, '... but marked as outside Admin Unit authority, without action buttons');
$formUaA = (string) substr($listUaA, (int) strpos($listUaA, 'id="nu-role"'), 1500);
TestAssert::true(!str_contains($formUaA, 'value="unit_admin"') && !str_contains($formUaA, 'value="org_admin"') && !str_contains($formUaA, 'value="approver"'), 'Role pickers offer only roles inside the grantable ceiling');
TestAssert::contains('value="editor"', $formUaA, 'Role picker still offers editor');
$unitPick = (string) substr($listUaA, (int) strpos($listUaA, 'id="nu-unit"'), 600);
TestAssert::true(!str_contains($unitPick, 'Cabang Timur') && str_contains($unitPick, 'Cabang Utara'), 'Unit picker holds only the Admin Unit subtree');

$listUaB = (string) $get($uaB, (Branding::basePath() . '/admin/users'))['body'];
TestAssert::true(str_contains($listUaB, $emails[$staffB]) && !str_contains($listUaB, $emails[$staffA]), 'Admin Unit B sees staff B and not staff A');

$listAdmin = (string) $get($admin, (Branding::basePath() . '/admin/users'))['body'];
$formAdmin = (string) substr($listAdmin, (int) strpos($listAdmin, 'id="nu-role"'), 1500);
foreach ([$staffA, $staffB, $uaA, $uaB, $globalInA, $admin] as $u) {
    TestAssert::contains($emails[$u], (string) $get($admin, (Branding::basePath() . '/admin/users'), ['q' => $emails[$u]])['body'], 'org_admin (global) lists ' . $emails[$u]);
}
TestAssert::contains('value="unit_admin"', $formAdmin, 'org_admin keeps the full role picker');
TestAssert::true(!str_contains($listAdmin, 'di luar kewenangan Admin Unit'), 'org_admin sees no Admin Unit lock');

$listStaffA = $get($staffA, (Branding::basePath() . '/admin/users'));
TestAssert::same(403, $listStaffA['status'], 'Editor has no users.read: 403');

// ---------------------------------------------------------------------------------------------------------
// 2. Pengguna: mutations on staff of the own unit work, on other units are refused with nothing written
// ---------------------------------------------------------------------------------------------------------
// create
$r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Staf Baru A', 'email' => 'iam24.new.a@example.org', 'unit_id' => $unitA, 'role_key' => 'editor', 'password' => bin2hex(random_bytes(12)), 'mfa_status' => 'disabled']);
TestAssert::true(str_contains($loc($r), 'msg=user_created'), 'Admin Unit A creates a user in unit A: ' . $loc($r));
$newA = (string) $one("SELECT id FROM shortlink.users WHERE email = 'iam24.new.a@example.org'");
TestAssert::true($newA !== '', 'New user exists');
TestAssert::same($unitA, (string) $one('SELECT unit_id::text FROM shortlink.user_unit_memberships WHERE user_id = :u', [':u' => $newA !== '' ? $newA : UuidV7::generate()]), 'Membership is in unit A');
TestAssert::same('editor@' . $unitA, $activeRole($newA), 'Role is editor in unit A');
TestAssert::same($unitA, $auditUnit($newA !== '' ? $newA : UuidV7::generate(), 'users.created'), 'users.created audit carries unit A (not the root unit)');

$r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Tanpa Unit', 'email' => 'iam24.nounit@example.org', 'unit_id' => '', 'role_key' => 'editor']);
$noUnit = (string) $one("SELECT id FROM shortlink.users WHERE email = 'iam24.nounit@example.org'");
TestAssert::same($unitA, (string) $one('SELECT unit_id::text FROM shortlink.user_unit_memberships WHERE user_id = :u', [':u' => $noUnit !== '' ? $noUnit : UuidV7::generate()]), 'No unit chosen: an Admin Unit user lands in its own unit, never the root unit');

$r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Luar Unit', 'email' => 'iam24.b.new@example.org', 'unit_id' => $unitB, 'role_key' => 'editor']);
TestAssert::true($refused($r), 'Create in unit B is refused');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam24.b.new@example.org'"), 'Nothing written for the unit B create');
$r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Di Root', 'email' => 'iam24.root.new@example.org', 'unit_id' => $root, 'role_key' => 'editor']);
TestAssert::true($refused($r), 'Create in the root unit (outside the subtree) is refused');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam24.root.new@example.org'"), 'Nothing written for the root unit create');
foreach (['unit_admin', 'org_admin', 'approver', 'platform_owner', 'analyst', 'no_such_role'] as $badRole) {
    $mail = 'iam24.ceil.' . $badRole . '@example.org';
    $r = $post($uaA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Plafon ' . $badRole, 'email' => $mail, 'unit_id' => $unitA, 'role_key' => $badRole]);
    TestAssert::true($refused($r), "Role {$badRole} is above the grantable ceiling: refused");
    TestAssert::same(0, (int) $one('SELECT count(*) FROM shortlink.users WHERE email = :e', [':e' => $mail]), "Rolled back completely for {$badRole}");
}
$r = $post($staffA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Oleh Editor', 'email' => 'iam24.by.editor@example.org', 'unit_id' => $unitA, 'role_key' => 'editor']);
TestAssert::true($refused($r), 'An editor (no users.invite) cannot create users');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam24.by.editor@example.org'"), 'Nothing written for the editor create');

// edit
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffA, 'name' => 'Staf A Diubah', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'Admin Unit A edits staff A: ' . $loc($r));
TestAssert::same('Staf A Diubah', $userRow($staffA)['name'], 'Staff A renamed');
TestAssert::same($unitA, $auditUnit($staffA, 'users.updated'), 'users.updated audit carries the TARGET unit A');
$verB = $userRow($staffB);
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Diretas', 'status' => 'suspended', 'unit_id' => '', 'role_key' => '', 'new_password' => bin2hex(random_bytes(12))]);
TestAssert::true($refused($r), 'Edit of staff B is refused');
TestAssert::same($verB, $userRow($staffB), 'Staff B untouched (name, status, password hash, version)');
TestAssert::same(1, $activeSessions($staffB), 'Staff B session untouched');
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffA, 'name' => 'Staf A', 'status' => 'active', 'unit_id' => $unitB, 'role_key' => '']);
TestAssert::true($refused($r), 'Moving staff A to unit B is refused');
TestAssert::same($unitA, (string) $one("SELECT unit_id::text FROM shortlink.user_unit_memberships WHERE user_id = :u AND status = 'active'", [':u' => $staffA]), 'Staff A membership unchanged');
foreach (['unit_admin', 'approver', 'analyst', 'platform_owner', 'org_admin'] as $badRole) {
    $r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffA, 'name' => 'Staf A', 'status' => 'active', 'unit_id' => '', 'role_key' => $badRole]);
    TestAssert::true($refused($r), "Granting {$badRole} to staff A exceeds the ceiling: refused");
}
TestAssert::same('editor@' . $unitA, $activeRole($staffA), 'Staff A role unchanged after refused grants');
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffA, 'name' => 'Staf A', 'status' => 'active', 'unit_id' => '', 'role_key' => 'editor']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'Re-granting the editor role inside the ceiling works');
TestAssert::same('editor@' . $unitA, $activeRole($staffA), 'Role stays editor in unit A (not the root unit)');
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $asgOnlyA, 'name' => 'Penugasan Saja A2', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'The assignment-only user is editable by the unit admin');

// privileged / protected / cross targets
$verG = $userRow($globalInA);
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $globalInA, 'name' => 'Diretas', 'status' => 'suspended', 'unit_id' => '', 'role_key' => '']);
TestAssert::true($refused($r), 'An account with a global assignment is outside Admin Unit authority even when it is a member of unit A');
TestAssert::same($verG, $userRow($globalInA), 'Global-assignment account untouched');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $owner]);
TestAssert::true($refused($r), 'Owner account is refused for an Admin Unit');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $uaA]);
TestAssert::true($refused($r), 'An account cannot suspend itself');
$r = $post($uaA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => '00000000-0000-7000-8000-00000000ffff', 'name' => 'X', 'status' => 'active']);
TestAssert::true($refused($r), 'Unknown user id is refused');

// toggle-status (suspend revokes sessions)
TestAssert::same(1, $activeSessions($staffA2), 'Staff A2 has an active session');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA2]);
TestAssert::true(str_contains($loc($r), 'msg=status_toggled'), 'Admin Unit A suspends staff A2: ' . $loc($r));
TestAssert::same('suspended', $userRow($staffA2)['status'], 'Staff A2 suspended');
TestAssert::same(0, $activeSessions($staffA2), 'Staff A2 sessions revoked by the unit admin (cabut sesi works inside the unit)');
TestAssert::same($unitA, $auditUnit($staffA2, 'users.status_toggled'), 'status_toggled audit carries unit A');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA2]);
TestAssert::same('active', $userRow($staffA2)['status'], 'Second toggle reactivates staff A2');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffB]);
TestAssert::true($refused($r), 'Suspending staff B is refused');
TestAssert::same('active', $userRow($staffB)['status'], 'Staff B still active');
TestAssert::same(1, $activeSessions($staffB), 'Staff B session NOT revoked');

// toggle-mfa and reset-credentials
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-mfa'), ['user_id' => $staffA, 'mfa_action' => 'disable']);
TestAssert::true(str_contains($loc($r), 'msg=mfa_disabled'), 'MFA toggle on staff A works: ' . $loc($r));
TestAssert::same($unitA, $auditUnit($staffA, 'users.mfa_disabled'), 'mfa audit carries unit A');
$r = $post($uaA, (Branding::basePath() . '/admin/users/toggle-mfa'), ['user_id' => $staffB, 'mfa_action' => 'disable']);
TestAssert::true($refused($r), 'MFA toggle on staff B refused');
TestAssert::true($userRow($staffB)['mfa_enrolled_at'] !== null, 'Staff B MFA still enrolled');
$hashA = $userRow($staffA)['password_hash'];
$r = $post($uaA, (Branding::basePath() . '/admin/users/reset-credentials'), ['user_id' => $staffA, 'new_password' => bin2hex(random_bytes(12))]);
TestAssert::true(str_contains($loc($r), 'msg=cred_reset'), 'Credential reset on staff A works: ' . $loc($r));
TestAssert::true($userRow($staffA)['password_hash'] !== $hashA, 'Staff A password hash changed');
TestAssert::same($unitA, $auditUnit($staffA, 'users.credentials_reset'), 'credential reset audit carries unit A');
$r = $post($uaA, (Branding::basePath() . '/admin/users/reset-credentials'), ['user_id' => $staffB, 'new_password' => bin2hex(random_bytes(12))]);
TestAssert::true($refused($r), 'Credential reset on staff B refused');
TestAssert::same('seed-hash-unchanged', $userRow($staffB)['password_hash'], 'Staff B password hash unchanged');
TestAssert::same(1, $activeSessions($staffB), 'Staff B session still active after refused reset');

// the other direction
$r = $post($uaB, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA]);
TestAssert::true($refused($r), 'Admin Unit B cannot suspend staff A');
$r = $post($staffA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA2]);
TestAssert::true($refused($r), 'An editor cannot suspend a colleague');
TestAssert::same('active', $userRow($staffA2)['status'], 'Colleague untouched');

// ---------------------------------------------------------------------------------------------------------
// 3. org_admin (global) keeps working everywhere
// ---------------------------------------------------------------------------------------------------------
$r = $post($admin, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Staf B Oleh Admin', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'org_admin edits staff B: ' . $loc($r));
TestAssert::same($unitB, $auditUnit($staffB, 'users.updated'), 'org_admin edit audit carries the target unit B');
$r = $post($admin, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA]);
TestAssert::true(str_contains($loc($r), 'msg=status_toggled'), 'org_admin suspends staff A');
$post($admin, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA]);
$r = $post($admin, (Branding::basePath() . '/admin/users/create'), ['name' => 'Baru di B', 'email' => 'iam24.b.by.admin@example.org', 'unit_id' => $unitB, 'role_key' => 'unit_admin']);
TestAssert::true(str_contains($loc($r), 'msg=user_created'), 'org_admin creates a unit_admin in unit B');
$bNew = (string) $one("SELECT id FROM shortlink.users WHERE email = 'iam24.b.by.admin@example.org'");
TestAssert::same('unit_admin@' . $unitB, $activeRole($bNew), 'Role lands in unit B');
$r = $post($admin, (Branding::basePath() . '/admin/users/create'), ['name' => 'Tanpa Unit Admin', 'email' => 'iam24.admin.nounit@example.org', 'unit_id' => '', 'role_key' => 'editor']);
$admNoUnit = (string) $one("SELECT id FROM shortlink.users WHERE email = 'iam24.admin.nounit@example.org'");
TestAssert::same($root, (string) $one('SELECT unit_id::text FROM shortlink.user_unit_memberships WHERE user_id = :u', [':u' => $admNoUnit !== '' ? $admNoUnit : UuidV7::generate()]), 'Global account without a chosen unit works in the root unit (correct ROOT use)');
$r = $post($admin, (Branding::basePath() . '/admin/users/create'), ['name' => 'Pemilik Palsu', 'email' => 'iam24.fake.owner@example.org', 'unit_id' => $unitA, 'role_key' => 'platform_owner']);
TestAssert::true($refused($r), 'org_admin cannot mint a platform_owner');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam24.fake.owner@example.org'"), 'No fake owner written');

// ---------------------------------------------------------------------------------------------------------
// 4. Unit Organisasi, Peran & Izin, Pengaturan, Kebijakan Akses (UI-013, UI-014, UI-017, UI-015)
// ---------------------------------------------------------------------------------------------------------
$unitsUa = (string) $get($uaA, (Branding::basePath() . '/admin/units'))['body'];
TestAssert::true(str_contains($unitsUa, 'Cabang Utara') && !str_contains($unitsUa, 'Cabang Timur') && !str_contains($unitsUa, 'Teknologi'), 'Admin Unit sees only its own subtree in Unit Organisasi');
TestAssert::true(!str_contains($unitsUa, 'Tambah Unit Organisasi Baru') && !str_contains($unitsUa, (Branding::basePath() . '/admin/units/create')), 'No units.create form for an Admin Unit');
$unitsAdm = (string) $get($admin, (Branding::basePath() . '/admin/units'))['body'];
TestAssert::contains('Tambah Unit Organisasi Baru', $unitsAdm, 'org_admin keeps the create-unit form');
$unitsAdm2 = (string) $get($admin, (Branding::basePath() . '/admin/units'), ['q' => 'Cabang Timur'])['body'];
TestAssert::contains('Cabang Timur', $unitsAdm2, 'org_admin sees every unit');
$unitCountBefore = (int) $one('SELECT count(*) FROM shortlink.units');
$post($uaA, (Branding::basePath() . '/admin/units/create'), ['name' => 'Unit Liar', 'code' => 'LIAR24']);
TestAssert::same($unitCountBefore, (int) $one('SELECT count(*) FROM shortlink.units'), 'units.create by an Admin Unit writes nothing (no units.create)');
$r = $post($admin, (Branding::basePath() . '/admin/units/create'), ['name' => 'Unit Baru Organisasi', 'code' => 'BARU24']);
TestAssert::true(str_contains($loc($r), 'msg=unit_created'), 'org_admin creates a unit: ' . $loc($r));
TestAssert::same(1, (int) $one("SELECT count(*) FROM shortlink.units WHERE code = 'BARU24'"), 'Unit row exists');
$unitsUa2 = (string) $get($uaA, (Branding::basePath() . '/admin/units'))['body'];
TestAssert::true(!str_contains($unitsUa2, 'BARU24'), 'The new organisation-level unit is not in the Admin Unit subtree');

$rolesUa = $get($uaA, (Branding::basePath() . '/admin/roles'));
TestAssert::same(200, $rolesUa['status'], 'Admin Unit may read the role catalogue');
TestAssert::contains('Admin Unit', (string) $rolesUa['body'], 'Role catalogue is listed');
preg_match_all('/<form[^>]*method="POST"[^>]*action="([^"]+)"/i', (string) $rolesUa['body'], $roleForms);
TestAssert::same([(Branding::basePath() . '/admin/logout')], array_values(array_unique($roleForms[1])), 'Role catalogue has no mutating form (only the logout button of the layout)');
TestAssert::same(403, $get($uaA, (Branding::basePath() . '/admin/settings'))['status'], 'Pengaturan stays 403 for an Admin Unit');
TestAssert::same(403, $get($uaA, (Branding::basePath() . '/admin/policies'))['status'], 'Kebijakan Akses stays 403 for an Admin Unit');
TestAssert::same(200, $get($admin, (Branding::basePath() . '/admin/settings'))['status'], 'Pengaturan stays open for org_admin');
$ruleBefore = (int) $one('SELECT count(*) FROM shortlink.destination_domain_rules');
$r = $post($uaA, (Branding::basePath() . '/admin/settings/rules/create'), ['host_pattern' => 'evil24.example.org', 'rule_type' => 'allowlist_low', 'reason' => 'x']);
TestAssert::same($ruleBefore, (int) $one('SELECT count(*) FROM shortlink.destination_domain_rules'), 'POST settings/rules/create by an Admin Unit writes nothing');
$r = $post($staffA, (Branding::basePath() . '/admin/settings/rules/create'), ['host_pattern' => 'evil24b.example.org', 'rule_type' => 'allowlist_low', 'reason' => 'x']);
TestAssert::same($ruleBefore, (int) $one('SELECT count(*) FROM shortlink.destination_domain_rules'), 'POST settings/rules/create by an editor writes nothing');
$r = $post($admin, (Branding::basePath() . '/admin/settings/rules/create'), ['host_pattern' => 'ok24.example.org', 'rule_type' => 'allowlist_low', 'reason' => 'x']);
TestAssert::same($ruleBefore + 1, (int) $one('SELECT count(*) FROM shortlink.destination_domain_rules'), 'org_admin can still add a domain rule');

// ---------------------------------------------------------------------------------------------------------
// 5. Log Audit: no events of other units (UI-011, RLS-019)
// ---------------------------------------------------------------------------------------------------------
$evA = array_map('intval', $mig->query("SELECT id FROM shortlink.link_audit_events WHERE unit_id = '$unitA' ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN));
$evB = array_map('intval', $mig->query("SELECT id FROM shortlink.link_audit_events WHERE unit_id = '$unitB' ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN));
$evNull = array_map('intval', $mig->query('SELECT id FROM shortlink.link_audit_events WHERE unit_id IS NULL OR unit_id NOT IN (\'' . $unitA . '\') ORDER BY id DESC LIMIT 5')->fetchAll(PDO::FETCH_COLUMN));
TestAssert::true($evA !== [] && $evB !== [], 'Fixture: audit events exist for unit A and unit B');
$auditUa = (string) $get($uaA, (Branding::basePath() . '/admin/audit'))['body'];
$auditHas = static fn (string $page, int $id): bool => str_contains($page, '#' . $id . '</td>');
TestAssert::true($auditHas($auditUa, $evA[0]), 'Audit screen of Admin Unit A lists a unit A event');
foreach ($evB as $id) {
    TestAssert::true(!$auditHas($auditUa, $id), "Audit screen of Admin Unit A hides unit B event #{$id}");
}
foreach ($evNull as $id) {
    if (!in_array($id, $evA, true)) {
        TestAssert::true(!$auditHas($auditUa, $id), "Audit screen of Admin Unit A hides event #{$id} of another unit/none");
    }
}
TestAssert::contains('VALID', $auditUa, 'Chain verdict is shown (computed over the whole chain)');
TestAssert::true(!str_contains($auditUa, 'TAMPER_DETECTED'), 'A partial view never reports a false tamper alarm');
$auditAdm = (string) $get($admin, (Branding::basePath() . '/admin/audit'))['body'];
TestAssert::true($auditHas($auditAdm, $evB[0]), 'org_admin sees unit B events');

// ---------------------------------------------------------------------------------------------------------
// 6. RLS as the runtime role (second line of defence, no HTTP involved)
// ---------------------------------------------------------------------------------------------------------
$ctxA = RlsContext::forActor($uaA, [$unitA]);
$seen = $ctxA->run(static fn (PDO $db): array => array_map('strval', $db->query('SELECT id::text FROM shortlink.users')->fetchAll(PDO::FETCH_COLUMN)), $app);
TestAssert::true(in_array($staffA, $seen, true) && in_array($asgOnlyA, $seen, true), 'RLS: unit A context sees staff A and the assignment-only user');
TestAssert::true(!in_array($staffB, $seen, true) && !in_array($uaB, $seen, true) && !in_array($owner, $seen, true), 'RLS: unit A context does not see unit B users or the owner');
$upd = $ctxA->run(static function (PDO $db) use ($staffB): int {
    $st = $db->prepare("UPDATE shortlink.users SET name = 'rls-hack' WHERE id = :id");
    $st->execute([':id' => $staffB]);
    return $st->rowCount();
}, $app);
TestAssert::same(0, $upd, 'RLS: UPDATE of a unit B user touches 0 rows');
$rev = $ctxA->run(static function (PDO $db) use ($staffB, $staffA): array {
    $a = $db->prepare('SELECT shortlink.revoke_user_sessions(:u)');
    $a->execute([':u' => $staffB]);
    $b = $db->prepare('SELECT shortlink.revoke_user_sessions(:u)');
    $b->execute([':u' => $staffA]);
    return [(int) $a->fetchColumn(), (int) $b->fetchColumn()];
}, $app);
TestAssert::same(0, $rev[0], 'RLS: revoke_user_sessions on a unit B user revokes nothing');
TestAssert::same(1, $activeSessions($staffB), 'RLS: unit B session still active');
$sessSeen = $ctxA->run(static fn (PDO $db): int => (int) $db->query('SELECT count(*) FROM shortlink.sessions')->fetchColumn(), $app);
TestAssert::same(0, $sessSeen, 'RLS: a unit-scoped context cannot read session ids (bearer tokens) of other accounts');
$noCtx = (int) $app->query('SELECT shortlink.revoke_user_sessions(\'' . $staffB . '\')')->fetchColumn();
TestAssert::same(0, $noCtx, 'revoke_user_sessions without an actor context revokes nothing');
$asgInsert = $ctxA->run(static function (PDO $db) use ($uaA, $staffB, $unitB, $roleId): string {
    try {
        $db->exec('SAVEPOINT s');
        $st = $db->prepare("INSERT INTO shortlink.user_role_assignments (id, user_id, role_id, scope_type, unit_id, granted_by, reason) VALUES (:id, :u, :r, 'unit', :unit, :by, 'x')");
        $st->execute([':id' => UuidV7::generate(), ':u' => $staffB, ':r' => $roleId('editor'), ':unit' => $unitB, ':by' => $uaA]);
        return 'inserted';
    } catch (Throwable) {
        $db->exec('ROLLBACK TO SAVEPOINT s');
        return 'refused';
    }
}, $app);
TestAssert::same('refused', $asgInsert, 'RLS: an assignment in unit B cannot be written from a unit A context');
$ctxAdmin = RlsContext::forActor($admin, [$root], true);
$seenAdm = $ctxAdmin->run(static fn (PDO $db): int => (int) $db->query('SELECT count(*) FROM shortlink.users')->fetchColumn(), $app);
TestAssert::true($seenAdm >= 9, 'RLS: global context still sees every user');
$role = $app->query("SELECT rolsuper OR rolbypassrls FROM pg_roles WHERE rolname = current_user")->fetchColumn();
TestAssert::true($role === false || $role === 0 || $role === '0' || $role === 'f', 'Runtime role is neither superuser nor BYPASSRLS');

// ---------------------------------------------------------------------------------------------------------
// 7. Pulihkan button: a unit-scoped approver is judged in its own unit, not the root unit (Kernel ~3447)
// ---------------------------------------------------------------------------------------------------------
$r = $post($uaA, (Branding::basePath() . '/admin/links/create'), [
    'title' => 'Judul iam24', 'destination_url' => 'https://ahliweb.com/iam24', 'slug_mode' => 'manual',
    'manual_slug' => 'iam24-link', 'publish_now' => '1', 'visibility' => 'public', 'expires_on' => '',
]);
$linkId = (string) $one("SELECT id FROM shortlink.links WHERE slug_normalized = 'iam24-link'");
TestAssert::true($linkId !== '', 'Fixture link created in unit A: ' . $loc($r));
TestAssert::same($unitA, (string) $one('SELECT unit_id::text FROM shortlink.links WHERE id = :i', [':i' => $linkId]), 'Fixture link belongs to unit A');
LinkLifecycleService::suspendLink($owner, $linkId, 'iam24 suspend');
$listAppr = (string) $get($apprA, (Branding::basePath() . '/admin/links'), ['status' => 'suspended'])['body'];
TestAssert::contains('iam24-link', $listAppr, 'A-scoped approver lists the suspended unit A link');
TestAssert::contains('Pulihkan', $listAppr, 'A-scoped approver is offered "Pulihkan" (links.reinstate judged in unit A)');
$listUaSusp = (string) $get($uaA, (Branding::basePath() . '/admin/links'), ['status' => 'suspended'])['body'];
TestAssert::true(!str_contains($listUaSusp, 'Pulihkan'), 'unit_admin (no links.reinstate) is not offered "Pulihkan"');

// ---------------------------------------------------------------------------------------------------------
// 8. org_admin has a GLOBAL IAM mandate whatever the scope_type of its assignment (matrix AD = G, ADR-0010 precedent):
//    the UI invitation flow stores it as scope_type = 'unit' on the root unit, fixtures elsewhere use unit_descendants
// ---------------------------------------------------------------------------------------------------------
$ownerEmail = (string) $one('SELECT email FROM shortlink.users WHERE id = :u', [':u' => $owner]);
foreach (['unit' => 'adm.unit.root', 'unit_descendants' => 'adm.desc.root'] as $scopeType => $local) {
    $aid = UuidV7::generate();
    $insUser->execute([':id' => $aid, ':name' => 'Admin ' . $scopeType, ':email' => 'iam24.' . $local . '@example.org']);
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $aid, ':role' => $roleId('org_admin'), ':scope' => $scopeType, ':unit' => $root,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
    $insMem->execute([':id' => UuidV7::generate(), ':user' => $aid, ':unit' => $root, ':by' => $owner]);
    foreach ([$staffA, $staffB, $uaB] as $t) {
        TestAssert::true(!str_contains((string) $get($aid, (Branding::basePath() . '/admin/users'), ['q' => $emails[$t]])['body'], 'Tidak ada akun petugas yang cocok'), "org_admin {$scopeType}@root lists " . $emails[$t]);
    }
    TestAssert::true(!str_contains((string) $get($aid, (Branding::basePath() . '/admin/users'), ['q' => $ownerEmail])['body'], 'Tidak ada akun petugas yang cocok'), "org_admin {$scopeType}@root sees the owner account (no membership)");
    $pick = (string) $get($aid, (Branding::basePath() . '/admin/users'))['body'];
    TestAssert::true(str_contains($pick, 'Cabang Timur') && str_contains($pick, 'Cabang Utara') && str_contains($pick, 'value="unit_admin"'), "org_admin {$scopeType}@root: unit and role pickers are complete");
    TestAssert::contains('Cabang Timur', (string) $get($aid, (Branding::basePath() . '/admin/units'), ['q' => 'Cabang Timur'])['body'], "org_admin {$scopeType}@root sees every unit");
    $r = $post($aid, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Staf B oleh ' . $scopeType, 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
    TestAssert::true(str_contains($loc($r), 'msg=user_updated'), "org_admin {$scopeType}@root edits staff B: " . $loc($r));
    TestAssert::same($unitB, $auditUnit($staffB, 'users.updated'), "audit carries unit B ({$scopeType}@root)");
    $r = $post($aid, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA2]);
    TestAssert::same('suspended', $userRow($staffA2)['status'], "org_admin {$scopeType}@root suspends staff A2");
    $post($aid, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $staffA2]);
    TestAssert::same('active', $userRow($staffA2)['status'], 'reactivated');
    $mail = 'iam24.by.' . $local . '@example.org';
    $r = $post($aid, (Branding::basePath() . '/admin/users/create'), ['name' => 'Baru ' . $scopeType, 'email' => $mail, 'unit_id' => $unitA, 'role_key' => 'unit_admin']);
    TestAssert::true(str_contains($loc($r), 'msg=user_created'), "org_admin {$scopeType}@root creates a unit_admin in unit A: " . $loc($r));
    $r = $post($aid, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $globalInA]);
    TestAssert::true(str_contains($loc($r), 'msg=status_toggled'), "org_admin {$scopeType}@root manages an account with a global assignment");
    $post($aid, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $globalInA]);
    $r = $post($aid, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $owner]);
    TestAssert::true(str_contains($loc($r), 'err_protected'), "protected owner stays protected ({$scopeType}@root)");
    TestAssert::same(200, $get($aid, (Branding::basePath() . '/admin/settings'))['status'], "Pengaturan still open for org_admin {$scopeType}@root");
}
// unit_admin A is still bounded after all that
TestAssert::contains('Tidak ada akun petugas yang cocok', (string) $get($uaA, (Branding::basePath() . '/admin/users'), ['q' => $emails[$staffB]])['body'], 'unit_admin A still does not find staff B by e-mail search');

echo sprintf("    [PASS] 24_iam_unit_scope_smoke.php (%d assertions)\n", TestAssert::$assertions);
