<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\AccessControl\EffectiveAccessInspector;
use App\Domain\Identity\IamScope;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-IAM-SELF-001 (Unreleased, issue #95, DEC-032): the base role `authenticated_user` keeps its permissions
 * (users.read, users.update, users.revoke_sessions, roles.read, permissions.read, access.inspect: matrix "US = S") but its
 * assignment only ever grants IAM actions over the holder's OWN account. It never contributes a unit to the actor's IAM
 * scope, to the RLS context units, or to the Pengguna / Peran / Unit / Log Audit lists. Roles that really manage a unit
 * (unit_admin) and the global mandate (org_admin) are unchanged.
 */
echo "==> [30] Running IAM self-only role suite (TST-IAM-SELF-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$unitA = Migrator::UNIT_BRANCH_NORTH;
$unitB = Migrator::UNIT_BRANCH_EAST;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

$selfA = UuidV7::generate();      // authenticated_user @ A only
$selfA2 = UuidV7::generate();     // authenticated_user @ A only (colleague with the same base role)
$selfGlob = UuidV7::generate();   // authenticated_user with a GLOBAL scope_type assignment (edge case)
$editorA = UuidV7::generate();    // editor @ A
$suspA = UuidV7::generate();      // editor @ A, suspended
$mixedA = UuidV7::generate();     // authenticated_user + unit_admin @ A
$adminU = UuidV7::generate();     // global org_admin
$staffB = UuidV7::generate();     // editor @ B
$comboEdA = UuidV7::generate();   // authenticated_user @ A + editor @ A (member of A)
$comboEdB = UuidV7::generate();   // authenticated_user @ A + editor @ B

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, 'seed-hash-unchanged', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), :status, false)"
);
$emails = [];
foreach ([
    [$selfA, 'Staf Diri A', 'self.a', 'active'],
    [$selfA2, 'Staf Diri A2', 'self.a2', 'active'],
    [$selfGlob, 'Staf Diri Global', 'self.glob', 'active'],
    [$editorA, 'Editor A', 'editor.a', 'active'],
    [$suspA, 'Ditangguhkan A', 'susp.a', 'suspended'],
    [$mixedA, 'Gabungan A', 'mixed.a', 'active'],
    [$adminU, 'Admin Utama', 'org.admin', 'active'],
    [$staffB, 'Staf B', 'staff.b', 'active'],
    [$comboEdA, 'Kombinasi Editor A', 'combo.eda', 'active'],
    [$comboEdB, 'Kombinasi Editor B', 'combo.edb', 'active'],
] as [$id, $name, $local, $status]) {
    $emails[$id] = 'iam30.' . $local . '@example.org';
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $emails[$id], ':status' => $status]);
}
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-IAM-SELF-001 fixture')"
);
foreach ([
    [$selfA, 'authenticated_user', 'unit', $unitA],
    [$selfA2, 'authenticated_user', 'unit', $unitA],
    [$selfGlob, 'authenticated_user', 'global', null],
    [$editorA, 'editor', 'unit', $unitA],
    [$suspA, 'editor', 'unit', $unitA],
    [$mixedA, 'authenticated_user', 'unit', $unitA],
    [$mixedA, 'unit_admin', 'unit_descendants', $unitA],
    [$adminU, 'org_admin', 'global', null],
    [$staffB, 'editor', 'unit', $unitB],
    [$comboEdA, 'authenticated_user', 'unit', $unitA],
    [$comboEdA, 'editor', 'unit', $unitA],
    [$comboEdB, 'authenticated_user', 'unit', $unitA],
    [$comboEdB, 'editor', 'unit', $unitB],
] as [$u, $role, $scope, $unit]) {
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $u, ':role' => $roleId($role), ':scope' => $scope, ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
}
$insMem = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, status, created_by, reason)
     VALUES (:id, :user, :unit, 'active', :by, 'TST-IAM-SELF-001 fixture')"
);
foreach ([
    [$selfA, $unitA], [$selfA2, $unitA], [$selfGlob, $unitA], [$editorA, $unitA], [$suspA, $unitA],
    [$mixedA, $unitA], [$staffB, $unitB], [$comboEdA, $unitA], [$comboEdB, $unitA],
] as [$u, $unit]) {
    $insMem->execute([':id' => UuidV7::generate(), ':user' => $u, ':unit' => $unit, ':by' => $owner]);
}
$insSess = $mig->prepare(
    "INSERT INTO shortlink.sessions (id, user_id, mfa_verified, expires_at) VALUES (:id, :u, true, now() + interval '1 hour')"
);
foreach ([$selfA, $selfA2, $editorA, $mixedA, $selfGlob] as $u) {
    $insSess->execute([':id' => 'sess-iam30-' . substr(str_replace('-', '', $u), 0, 20), ':u' => $u]);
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
$denials = static fn (string $actor, string $reason): int => (int) $one(
    'SELECT count(*) FROM shortlink.access_decision_audit WHERE actor_id = :a AND verdict = \'deny\' AND reason_code = :r',
    [':a' => $actor, ':r' => $reason]
);

// ---------------------------------------------------------------------------------------------------------
// 1. Scope computed by IamScope::actor()
// ---------------------------------------------------------------------------------------------------------
TestAssert::same(['authenticated_user'], IamScope::SELF_ONLY_ROLES, 'IamScope lists authenticated_user as the self-only role');
TestAssert::same(IamScope::SELF_ONLY_ROLES, EffectiveAccessInspector::SELF_ONLY_ROLES, 'IamScope and the Inspector share ONE self-only role list');

$perms = ['users.read', 'users.update', 'users.revoke_sessions'];
$sc = IamScope::actor($selfA, $perms, 'users', $app, false);
TestAssert::true($sc['permitted'], 'authenticated_user still holds users.read/update/revoke_sessions (matrix unchanged)');
TestAssert::same(false, $sc['global'], 'authenticated_user @ A is not global');
TestAssert::same([], $sc['unit_ids'], 'authenticated_user @ A contributes NO unit to the IAM scope (not even its own unit or membership)');
TestAssert::same([], $sc['rls']->unitIds, 'the RLS context of authenticated_user @ A carries no unit');
TestAssert::same('unit', $sc['rls']->scope, 'RLS scope is not global');

$scG = IamScope::actor($selfGlob, $perms, 'users', $app, false);
TestAssert::true($scG['permitted'] && $scG['global'] === false && $scG['unit_ids'] === [] && $scG['rls']->scope !== 'global', 'authenticated_user with a global scope_type assignment is NOT global and holds no unit');

$scM = IamScope::actor($mixedA, $perms, 'users', $app, false);
TestAssert::true($scM['permitted'] && $scM['global'] === false, 'authenticated_user + unit_admin is permitted and not global');
TestAssert::true(in_array($unitA, $scM['unit_ids'], true) && !in_array($unitB, $scM['unit_ids'], true), 'authenticated_user + unit_admin @ A keeps unit A (from unit_admin) and nothing else');
TestAssert::true(in_array($unitA, $scM['rls']->unitIds, true), 'the combined actor RLS context holds unit A');

$scU = IamScope::actor($adminU, $perms, 'users', $app, false);
TestAssert::true($scU['permitted'] && $scU['global'] === true && in_array($unitB, $scU['unit_ids'], true), 'org_admin stays global with every unit');

$scE = IamScope::actor($editorA, ['links.list_internal'], 'users', $app, false);
TestAssert::true($scE['permitted'] && in_array($unitA, $scE['unit_ids'], true), 'a non-self-only role (editor) still contributes its unit');

// ---------------------------------------------------------------------------------------------------------
// 2. Pengguna list (UI-012): only the holder
// ---------------------------------------------------------------------------------------------------------
$listSelf = (string) $get($selfA, (Branding::basePath() . '/admin/users'))['body'];
TestAssert::contains($emails[$selfA], $listSelf, 'authenticated_user sees its own account');
foreach ([$selfA2, $editorA, $suspA, $mixedA, $staffB, $adminU] as $u) {
    TestAssert::true(!str_contains($listSelf, $emails[$u]), 'authenticated_user does not list ' . $emails[$u]);
}
foreach ([$selfA, $selfA2, $editorA] as $u) {
    TestAssert::contains($emails[$u], (string) $get($mixedA, (Branding::basePath() . '/admin/users'), ['q' => $emails[$u]])['body'], 'authenticated_user + unit_admin lists unit A user ' . $emails[$u]);
}
TestAssert::contains('Tidak ada akun petugas yang cocok', (string) $get($mixedA, (Branding::basePath() . '/admin/users'), ['q' => $emails[$staffB]])['body'], 'authenticated_user + unit_admin does not list unit B');
foreach ([$staffB, $selfA, $selfA2, $editorA] as $u) {
    TestAssert::contains($emails[$u], (string) $get($adminU, (Branding::basePath() . '/admin/users'), ['q' => $emails[$u]])['body'], 'org_admin still lists ' . $emails[$u]);
}
$listGlob = (string) $get($selfGlob, (Branding::basePath() . '/admin/users'))['body'];
TestAssert::true(!str_contains($listGlob, $emails[$staffB]) && !str_contains($listGlob, $emails[$editorA]), 'authenticated_user with a global assignment still lists only itself');

// Unit Organisasi (UI-013) and Peran (UI-014): no unit contributed
$unitsSelf = (string) $get($selfA, (Branding::basePath() . '/admin/units'))['body'];
TestAssert::true(!str_contains($unitsSelf, 'Cabang Timur'), 'Unit Organisasi of authenticated_user does not list another unit');
TestAssert::true(!str_contains($unitsSelf, (Branding::basePath() . '/admin/units/create')), 'no create-unit form for authenticated_user');

// ---------------------------------------------------------------------------------------------------------
// 3. POST handlers: refused on a colleague of the same unit, nothing written, denial audited
// ---------------------------------------------------------------------------------------------------------
$before = $denials($selfA, IamScope::DENY_OUTSIDE_SCOPE);
$snap = [];
foreach ([$selfA2, $editorA, $suspA] as $t) {
    $snap[$t] = $userRow($t);
}
foreach ([$selfA2, $editorA] as $t) {
    $n = $emails[$t];
    $r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $t, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '', 'new_password' => bin2hex(random_bytes(12))]);
    TestAssert::true($refused($r), "users/edit on colleague {$n} is refused: " . $loc($r));
    $r = $post($selfA, (Branding::basePath() . '/admin/users/toggle-mfa'), ['user_id' => $t, 'mfa_action' => 'disable']);
    TestAssert::true($refused($r), "users/toggle-mfa on colleague {$n} is refused");
    $r = $post($selfA, (Branding::basePath() . '/admin/users/reset-credentials'), ['user_id' => $t, 'new_password' => bin2hex(random_bytes(12))]);
    TestAssert::true($refused($r), "users/reset-credentials on colleague {$n} is refused");
    $r = $post($selfA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $t]);
    TestAssert::true($refused($r), "users/toggle-status on colleague {$n} is refused");
    TestAssert::same($snap[$t], $userRow($t), "colleague {$n} untouched (name, status, password hash, MFA, version)");
}
$r = $post($selfA, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $suspA]);
TestAssert::true($refused($r), 'reactivating a suspended colleague (users.update only) is refused');
TestAssert::same('suspended', $userRow($suspA)['status'], 'the suspended colleague stays suspended');
TestAssert::same($snap[$suspA], $userRow($suspA), 'suspended colleague untouched');
$r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $suspA, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true($refused($r), 'editing/reactivating the suspended colleague through users/edit is refused');
TestAssert::same('suspended', $userRow($suspA)['status'], 'still suspended after users/edit');
TestAssert::same(1, $activeSessions($editorA), 'colleague session untouched');
TestAssert::same(1, $activeSessions($selfA2), 'colleague session of the same base role untouched');
$r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true($refused($r), 'another unit is refused as well');
TestAssert::true($denials($selfA, IamScope::DENY_OUTSIDE_SCOPE) >= $before + 6, 'scope denials are audited (access_decision_audit)');

// role / unit changes and creation are refused too (also no permission), with nothing written
$r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $selfA2, 'name' => 'Staf Diri A2', 'status' => 'active', 'unit_id' => '', 'role_key' => 'editor']);
TestAssert::true($refused($r), 'granting a role to a colleague is refused');
TestAssert::same('authenticated_user@' . $unitA, $activeRole($selfA2), 'colleague role unchanged');
$r = $post($selfA, (Branding::basePath() . '/admin/users/create'), ['name' => 'Baru', 'email' => 'iam30.new@example.org', 'unit_id' => $unitA, 'role_key' => 'editor']);
TestAssert::true($refused($r), 'users/create is refused');
TestAssert::same(0, (int) $one("SELECT count(*) FROM shortlink.users WHERE email = 'iam30.new@example.org'"), 'no user written');

// ---------------------------------------------------------------------------------------------------------
// 4. Combined roles and the global mandate are unchanged
// ---------------------------------------------------------------------------------------------------------
$r = $post($mixedA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $editorA, 'name' => 'Editor A Diubah', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'authenticated_user + unit_admin edits a unit A colleague: ' . $loc($r));
$r = $post($mixedA, (Branding::basePath() . '/admin/users/toggle-mfa'), ['user_id' => $selfA2, 'mfa_action' => 'disable']);
TestAssert::true(str_contains($loc($r), 'msg=mfa_disabled'), 'authenticated_user + unit_admin manages MFA in unit A: ' . $loc($r));
$r = $post($mixedA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true($refused($r), 'authenticated_user + unit_admin @ A still cannot touch unit B');
$r = $post($adminU, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Staf B Oleh Admin', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'org_admin edits any unit: ' . $loc($r));

// ---------------------------------------------------------------------------------------------------------
// 5. Actions over the holder's own account keep working
// ---------------------------------------------------------------------------------------------------------
$r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $selfA, 'name' => 'Staf Diri A Baru', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'authenticated_user edits its own profile: ' . $loc($r));
TestAssert::same('Staf Diri A Baru', $userRow($selfA)['name'], 'own name changed');
$r = $post($selfA, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $selfA, 'name' => 'Staf Diri A Baru', 'status' => 'active', 'unit_id' => '', 'role_key' => 'unit_admin']);
TestAssert::true($refused($r), 'authenticated_user cannot raise its own role');
TestAssert::same('authenticated_user@' . $unitA, $activeRole($selfA), 'own role unchanged after the refused self-promotion');
$r = $post($selfA, (Branding::basePath() . '/admin/users/reset-credentials'), ['user_id' => $selfA, 'new_password' => bin2hex(random_bytes(12))]);
TestAssert::true(str_contains($loc($r), 'msg=cred_reset'), 'authenticated_user resets its own credentials: ' . $loc($r));
TestAssert::same(200, $get($selfA, (Branding::basePath() . '/admin/roles'))['status'], 'roles.read still open for authenticated_user');
TestAssert::same($unitA, (string) $one("SELECT unit_id::text FROM shortlink.link_audit_events WHERE subject_id = :s AND action = 'users.updated' ORDER BY id DESC LIMIT 1", [':s' => $selfA]), 'the audit event of an own-account edit still carries the holder\'s unit');
$r = $post($selfGlob, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $selfGlob, 'name' => 'Staf Diri Global Baru', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true(str_contains($loc($r), 'msg=user_updated'), 'authenticated_user with a global scope_type assignment edits its own profile: ' . $loc($r));
$r = $post($selfGlob, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $staffB, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '']);
TestAssert::true($refused($r), 'authenticated_user with a global scope_type assignment cannot edit another unit');

// ---------------------------------------------------------------------------------------------------------
// 6. Database layer: the actor's RLS context cannot touch a colleague's row
// ---------------------------------------------------------------------------------------------------------
$scDb = IamScope::actor($selfA, $perms, 'users', $app, false);
$seen = $scDb['rls']->run(static fn (PDO $db): array => array_map('strval', $db->query('SELECT id::text FROM shortlink.users')->fetchAll(PDO::FETCH_COLUMN)), $app);
TestAssert::true(in_array($selfA, $seen, true), 'RLS: the actor context sees its own row');
TestAssert::true(!in_array($selfA2, $seen, true) && !in_array($editorA, $seen, true), 'RLS: the actor context does not see a colleague of the same unit');
foreach ([$selfA2, $editorA, $suspA] as $t) {
    $rows = $scDb['rls']->run(static function (PDO $db) use ($t): int {
        $st = $db->prepare("UPDATE shortlink.users SET name = 'rls-hack' WHERE id = :id");
        $st->execute([':id' => $t]);
        return $st->rowCount();
    }, $app);
    TestAssert::same(0, $rows, 'RLS: UPDATE of a colleague row in the actor context touches 0 rows');
}
$own = $scDb['rls']->run(static function (PDO $db) use ($selfA): int {
    $st = $db->prepare("UPDATE shortlink.users SET name = 'Staf Diri A Final' WHERE id = :id");
    $st->execute([':id' => $selfA]);
    return $st->rowCount();
}, $app);
TestAssert::same(1, $own, 'RLS: the actor context may still update its own row');
$ctxMixed = $scM['rls'];
$mixedSeen = $ctxMixed->run(static fn (PDO $db): array => array_map('strval', $db->query('SELECT id::text FROM shortlink.users')->fetchAll(PDO::FETCH_COLUMN)), $app);
TestAssert::true(in_array($selfA2, $mixedSeen, true) && !in_array($staffB, $mixedSeen, true), 'RLS: the combined actor context sees unit A and not unit B');
$ctxRaw = RlsContext::forActor($selfA, [$unitA]);
$rawSeen = $ctxRaw->run(static fn (PDO $db): array => array_map('strval', $db->query('SELECT id::text FROM shortlink.users')->fetchAll(PDO::FETCH_COLUMN)), $app);
TestAssert::true(in_array($selfA2, $rawSeen, true), 'control: a context built with unit A would have seen the colleague (so the empty context is what protects)');

// ---------------------------------------------------------------------------------------------------------
// 7. authenticated_user combined with a role that does NOT hold the evaluated permissions (editor) manages nobody
// ---------------------------------------------------------------------------------------------------------
foreach ([[$comboEdA, 'authenticated_user + editor @ A'], [$comboEdB, 'authenticated_user @ A + editor @ B']] as [$combo, $label]) {
    $scC = IamScope::actor($combo, $perms, 'users', $app, false);
    TestAssert::true($scC['permitted'] && $scC['global'] === false && $scC['unit_ids'] === [] && $scC['rls']->unitIds === [], "{$label}: no unit in the IAM scope (editor does not hold users.update)");
    $listC = (string) $get($combo, (Branding::basePath() . '/admin/users'))['body'];
    TestAssert::true(str_contains($listC, $emails[$combo]) && !str_contains($listC, $emails[$editorA]) && !str_contains($listC, $emails[$staffB]) && !str_contains($listC, $emails[$selfA2]), "{$label}: lists only itself");
    foreach ([$selfA2, $editorA, $staffB] as $t) {
        $snapT = $userRow($t);
        $r = $post($combo, (Branding::basePath() . '/admin/users/edit'), ['user_id' => $t, 'name' => 'Diretas', 'status' => 'active', 'unit_id' => '', 'role_key' => '', 'new_password' => bin2hex(random_bytes(12))]);
        TestAssert::true($refused($r), "{$label}: users/edit on {$emails[$t]} refused");
        $r = $post($combo, (Branding::basePath() . '/admin/users/reset-credentials'), ['user_id' => $t, 'new_password' => bin2hex(random_bytes(12))]);
        TestAssert::true($refused($r), "{$label}: reset-credentials on {$emails[$t]} refused");
        $r = $post($combo, (Branding::basePath() . '/admin/users/toggle-mfa'), ['user_id' => $t, 'mfa_action' => 'disable']);
        TestAssert::true($refused($r), "{$label}: toggle-mfa on {$emails[$t]} refused");
        $r = $post($combo, (Branding::basePath() . '/admin/users/toggle-status'), ['user_id' => $suspA]);
        TestAssert::true($refused($r), "{$label}: reactivating the suspended colleague refused");
        TestAssert::same($snapT, $userRow($t), "{$label}: {$emails[$t]} untouched");
        $rows = $scC['rls']->run(static function (PDO $db) use ($t): int {
            $st = $db->prepare("UPDATE shortlink.users SET name = 'rls-hack' WHERE id = :id");
            $st->execute([':id' => $t]);
            return $st->rowCount();
        }, $app);
        TestAssert::same(0, $rows, "{$label}: RLS UPDATE of {$emails[$t]} touches 0 rows");
    }
    TestAssert::same('suspended', $userRow($suspA)['status'], "{$label}: suspended colleague stays suspended");
}
$scUnitAdminMix = IamScope::actor($mixedA, $perms, 'users', $app, false);
TestAssert::true(in_array($unitA, $scUnitAdminMix['unit_ids'], true), 'authenticated_user + unit_admin @ A still manages unit A');
TestAssert::true(IamScope::actor($adminU, $perms, 'users', $app, false)['global'] === true, 'org_admin stays global');

echo sprintf("    [PASS] 30_iam_self_only_role_smoke.php (%d assertions)\n", TestAssert::$assertions);
