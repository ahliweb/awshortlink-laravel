<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Support\Branding;
use App\Database\Migrator;
use App\Domain\AccessControl\EffectiveAccessInspector;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-INSP-001 (issue #84) - the Inspektur Akses (UI-016) and the policy simulator (UI-015) evaluate for real:
 *   1. UI-016 is a server-side form that shows the verdict of EffectiveAccessInspector for the chosen subject,
 *      permission and unit (no static "PERMITTED" boxes), read-only, audited, never printing secrets.
 *   2. Scope hole closed: a non-global inspector may inspect only themselves or a subject with an active membership or
 *      unit assignment inside their own expanded_unit_ids; unit_id must be in scope too
 *      (ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE, 403 on API-050 and UI, no subject data leaked).
 *   3. UI-015 simulator runs UrlCanonicalizer + DestinationRiskClassifier against the domain rules; it needs
 *      policies.simulate; no alert() on either screen.
 */
echo "==> [25] Running Inspektur Akses nyata, cakupan pemeriksa dan simulator kebijakan suite (TST-INSP-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');

$root = Migrator::UNIT_ROOT;
$owner = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;
$unitA = Migrator::UNIT_BRANCH_NORTH;
$unitB = Migrator::UNIT_BRANCH_EAST;

$MFA_MARK = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
$HASH_MARK = '$argon2id$v=19$m=65536,t=4,p=1$INSPSMOKEHASHMARKER$zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz';

$uAdminA = UuidV7::generate();
$staffA = UuidV7::generate();
$memberA = UuidV7::generate();   // active membership in A, no role
$staffB = UuidV7::generate();
$plain = UuidV7::generate();     // authenticated_user, scope = root unit only
$dAdmin = UuidV7::generate();    // org_admin (root, unit_descendants)
$reader = UuidV7::generate();    // custom role: policies.read only (no policies.simulate)
$colleagueA = UuidV7::generate(); // authenticated_user only, unit A (PERM-052 US = self only)
$globalPlain = UuidV7::generate(); // authenticated_user assigned scope global: still self only
$mixed = UuidV7::generate();     // editor in unit B + authenticated_user in unit A
$dAdminUnit = UuidV7::generate(); // org_admin invited with scope unit @ root (AD = G, ADR-0010)

$users = [
    [$uAdminA, 'Admin Unit Alfa', 'insp.admina@example.org'],
    [$staffA, 'Staf Alfa Satu', 'insp.staffa@example.org'],
    [$memberA, 'Anggota Alfa Dua', 'insp.membera@example.org'],
    [$staffB, 'Staf Beta Rahasia', 'insp.staffb@example.org'],
    [$plain, 'Pengguna Biasa', 'insp.plain@example.org'],
    [$dAdmin, 'Admin Utama Insp', 'insp.dadmin@example.org'],
    [$reader, 'Pembaca Kebijakan', 'insp.reader@example.org'],
    [$colleagueA, 'Rekan Alfa Biasa', 'insp.colleaguea@example.org'],
    [$globalPlain, 'Biasa Global', 'insp.globalplain@example.org'],
    [$mixed, 'Campuran Alfa Beta', 'insp.mixed@example.org'],
    [$dAdminUnit, 'Admin Utama Unit Induk', 'insp.dadminunit@example.org'],
];
$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, :hash, :mfa, now(), 'active', false)"
);
foreach ($users as [$id, $name, $email]) {
    $insUser->execute([':id' => $id, ':name' => $name, ':email' => $email, ':hash' => $HASH_MARK, ':mfa' => $MFA_MARK]);
}

$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};

// Custom role holding only policies.read (UI-015 reachable, simulator not)
$readerRole = UuidV7::generate();
$mig->prepare("INSERT INTO shortlink.roles (id, key, label, is_protected, sensitivity, status, created_by) VALUES (:id, 'insp_policy_reader', 'Pembaca Kebijakan Uji', false, 'normal', 'active', :by)")
    ->execute([':id' => $readerRole, ':by' => $owner]);
$mig->prepare("INSERT INTO shortlink.role_permissions (role_id, permission_id, grantable, granted_by, reason) SELECT :rid, id, false, :by, 'TST-INSP-001 fixture' FROM shortlink.permissions WHERE key = 'policies.read'")
    ->execute([':rid' => $readerRole, ':by' => $owner]);

$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, :scope, :unit, :from, :granted, :approved, 'TST-INSP-001 fixture')"
);
foreach ([
    [$uAdminA, $roleId('unit_admin'), 'unit', $unitA],
    [$staffA, $roleId('editor'), 'unit', $unitA],
    [$staffB, $roleId('editor'), 'unit', $unitB],
    [$plain, $roleId('authenticated_user'), 'unit', $root],
    [$dAdmin, $roleId('org_admin'), 'unit_descendants', $root],
    [$reader, $readerRole, 'unit', $unitA],
    [$colleagueA, $roleId('authenticated_user'), 'unit', $unitA],
    [$globalPlain, $roleId('authenticated_user'), 'global', null],
    [$mixed, $roleId('editor'), 'unit', $unitB],
    [$mixed, $roleId('authenticated_user'), 'unit', $unitA],
    [$dAdminUnit, $roleId('org_admin'), 'unit', $root],
] as [$u, $role, $scope, $unit]) {
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $u, ':role' => $role, ':scope' => $scope, ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':granted' => $owner, ':approved' => $approverOfGrant,
    ]);
}
$mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, valid_from, status, created_by, reason)
     VALUES (:id, :u, :unit, :from, 'active', :by, 'TST-INSP-001 fixture')"
)->execute([':id' => UuidV7::generate(), ':u' => $memberA, ':unit' => $unitA, ':from' => gmdate('Y-m-d H:i:sP', time() - 3600), ':by' => $owner]);

// Domain rules for the simulator
$insRule = $mig->prepare("INSERT INTO shortlink.destination_domain_rules (id, host_pattern, rule_type, reason, created_by) VALUES (:id, :h, :t, :r, :by)");
$insRule->execute([':id' => UuidV7::generate(), ':h' => 'blocked.example.org', ':t' => 'denylist_forbidden', ':r' => 'Uji: domain diblokir', ':by' => $owner]);
$insRule->execute([':id' => UuidV7::generate(), ':h' => 'ramah.example.org', ':t' => 'allowlist_low', ':r' => 'Uji: domain ramah', ':by' => $owner]);

$html = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$json = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'application/json', 'Content-Type' => 'application/json'];
$get = static fn (string $actor, string $path): array => Kernel::handle('GET', $path, $html($actor), []);
$inspect = static fn (string $actor, array $form): array => Kernel::handle('POST', (Branding::basePath() . '/admin/access-inspector'), $html($actor), [], $form);
$api = static fn (string $actor, array $body): array => Kernel::handle('POST', (Branding::basePath() . '/api/v1/access-inspector/evaluate'), $json($actor), [], $body);
$simulate = static fn (string $actor, string $url): array => Kernel::handle('POST', (Branding::basePath() . '/admin/policies'), $html($actor), [], ['sim_url' => $url]);
$auditCount = static function () use ($mig): int {
    return (int) $mig->query("SELECT count(*) FROM shortlink.link_audit_events WHERE action = 'access.inspect'")->fetchColumn();
};
$denyCount = static function () use ($mig): int {
    return (int) $mig->query("SELECT count(*) FROM shortlink.access_decision_audit WHERE reason_code = 'ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE'")->fetchColumn();
};
$subjectSelect = static function (string $page): string {
    $a = strpos($page, 'id="insp-subject"');
    $b = $a === false ? false : strpos($page, '</select>', $a);
    return ($a === false || $b === false) ? '' : substr($page, $a, $b - $a);
};
$unitSelect = static function (string $page): string {
    $a = strpos($page, 'id="insp-unit"');
    $b = $a === false ? false : strpos($page, '</select>', $a);
    return ($a === false || $b === false) ? '' : substr($page, $a, $b - $a);
};
$noSecrets = static function (string $text, string $label) use ($MFA_MARK, $HASH_MARK): void {
    TestAssert::true(!str_contains($text, $MFA_MARK), "{$label}: no MFA secret in output");
    TestAssert::true(!str_contains($text, 'INSPSMOKEHASHMARKER') && !str_contains($text, $HASH_MARK), "{$label}: no password hash in output");
    TestAssert::true(!str_contains($text, 'argon2id'), "{$label}: no hash algorithm prefix in output");
};

// ---------------------------------------------------------------------------------------------------------
// (a) UI-016 shows the real verdict for the chosen subject and permission
// ---------------------------------------------------------------------------------------------------------
$form = (string) $get($owner, (Branding::basePath() . '/admin/access-inspector'))['body'];
TestAssert::contains(('<form method="post" action="' . Branding::basePath() . '/admin/access-inspector"'), $form, 'UI-016 is a server-side POST form');
TestAssert::contains('for="insp-subject"', $form, 'UI-016 subject select has an explicit label');
TestAssert::contains('for="insp-perm"', $form, 'UI-016 permission select has an explicit label');
TestAssert::contains('links.approve — ', $form, 'UI-016 lists catalog permissions with their description');
TestAssert::true(!str_contains($form, 'PERMITTED (IZIN DIBERIKAN)'), 'UI-016 form page carries no static PERMITTED text');
TestAssert::true(!str_contains($form, 'insp-result'), 'UI-016 form page carries no hidden static result box');
TestAssert::true(!str_contains($form, 'alert('), 'UI-016 has no alert() call');
$subjOwner = $subjectSelect($form);
foreach ([$uAdminA, $staffA, $memberA, $staffB, $plain, $dAdmin, $reader, $owner] as $id) {
    TestAssert::contains($id, $subjOwner, 'Global inspector may pick every active user: ' . $id);
}

$before = $auditCount();
$allow = $inspect($owner, ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft', 'unit_id' => $unitA]);
TestAssert::same(200, $allow['status'], 'Inspection POST returns 200');
$allowBody = (string) $allow['body'];
TestAssert::contains('role="status"', $allowBody, 'Result is announced with role=status');
TestAssert::contains('IZINKAN: akses diberikan', $allowBody, 'Allow verdict has a text label (not colour only)');
TestAssert::contains('PERMITTED_RBAC_AND_ABAC', $allowBody, 'Allow verdict shows reason_code');
TestAssert::contains('Staf Alfa Satu', $allowBody, 'Result names the chosen subject');
TestAssert::contains('<span class="badge mono" style="background:var(--gray-100)">editor</span>', $allowBody, 'Result lists the matched role');
TestAssert::contains('Ringkasan postur RLS', $allowBody, 'Result shows the RLS posture summary');
TestAssert::contains('Bidang yang diredaksi', $allowBody, 'Result lists redacted fields');
TestAssert::contains('POL-UNIT-SCOPE', $allowBody, 'Result shows the ABAC trace');
TestAssert::same($before + 1, $auditCount(), 'UI-016 inspection (allow) appends one audit event');
$noSecrets($allowBody, 'UI-016 allow result');

$deny = (string) $inspect($owner, ['subject_user_id' => $staffA, 'permission_key' => 'users.update'])['body'];
TestAssert::contains('TOLAK: akses ditolak', $deny, 'Deny verdict has a text label');
TestAssert::contains('RBAC_PERMISSION_DENIED', $deny, 'Deny verdict shows reason_code');
TestAssert::true(!str_contains($deny, 'PERMITTED (IZIN DIBERIKAN)') && !str_contains($deny, 'IZINKAN: akses diberikan'), 'Deny verdict is never rendered as permitted');
TestAssert::same($before + 2, $auditCount(), 'UI-016 inspection (deny) appends one audit event');

$crossUnit = (string) $inspect($owner, ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft', 'unit_id' => $unitB])['body'];
TestAssert::contains('ABAC_DENY_OUTSIDE_UNIT_SCOPE', $crossUnit, 'Editor of A is denied links.create_draft in unit B (ABAC trace)');
TestAssert::contains('TOLAK: akses ditolak', $crossUnit, 'Cross-unit result is a deny');

$subjB = (string) $inspect($owner, ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'unit_id' => $unitB])['body'];
TestAssert::contains('Staf Beta Rahasia', $subjB, 'Subject really is the chosen user (B)');
TestAssert::true(!str_contains((string) substr($subjB, (int) strpos($subjB, 'id="insp-verdict"')), 'Staf Alfa Satu'), 'Result for B does not name A');
TestAssert::contains('IZINKAN: akses diberikan', $subjB, 'Editor of B is allowed links.create_draft in unit B');

$noRole = (string) $inspect($owner, ['subject_user_id' => $memberA, 'permission_key' => 'links.create_draft'])['body'];
TestAssert::contains('RBAC_NO_ACTIVE_ROLE', $noRole, 'Member without a role is denied with RBAC_NO_ACTIVE_ROLE');
TestAssert::contains('Tidak ada peran aktif', $noRole, 'Result states there is no active role');

$bad = $inspect($owner, ['subject_user_id' => $staffA, 'permission_key' => 'nope.nothing']);
TestAssert::same(422, $bad['status'], 'Unknown permission key is a 422');
TestAssert::contains('Izin tidak valid', (string) $bad['body'], 'Unknown permission key shows a friendly message');
TestAssert::same(422, $inspect($owner, ['subject_user_id' => $staffA, 'permission_key' => 'users.read', 'unit_id' => 'bukan-uuid'])['status'], 'Malformed unit id is a 422');

// Owner can inspect anyone, including the plain user
TestAssert::same(200, $inspect($owner, ['subject_user_id' => $plain, 'permission_key' => 'users.read'])['status'], 'Global inspector may inspect any user');

// ---------------------------------------------------------------------------------------------------------
// (b) Scope: unit admin of A
// ---------------------------------------------------------------------------------------------------------
$formA = (string) $get($uAdminA, (Branding::basePath() . '/admin/access-inspector'))['body'];
$subjA = $subjectSelect($formA);
TestAssert::contains($uAdminA, $subjA, 'Unit admin A may pick themselves');
TestAssert::contains($staffA, $subjA, 'Unit admin A may pick staff of A (assignment)');
TestAssert::contains($memberA, $subjA, 'Unit admin A may pick a member of A (membership)');
foreach ([[$staffB, 'staff B'], [$plain, 'plain user'], [$owner, 'owner'], [$dAdmin, 'org_admin']] as [$id, $label]) {
    TestAssert::true(!str_contains($subjA, $id), "Unit admin A cannot pick {$label}");
}
TestAssert::true(!str_contains($formA, 'insp.staffb@example.org') && !str_contains($formA, 'Staf Beta Rahasia'), 'Form for unit admin A leaks no data about B');
$unitsA = $unitSelect($formA);
TestAssert::contains($unitA, $unitsA, 'Unit choices include unit A');
TestAssert::true(!str_contains($unitsA, $unitB) && !str_contains($unitsA, $root), 'Unit choices exclude B and the root');

$beforeDeny = $denyCount();
$beforeAud = $auditCount();
foreach ([
    'UI forced staff B, no unit' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft'],
    'UI forced staff B + unit B' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'unit_id' => $unitB],
    'UI forced staff B + unit A' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'unit_id' => $unitA],
    'UI own subject + unit B' => ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft', 'unit_id' => $unitB],
    'UI malformed subject' => ['subject_user_id' => 'xyz', 'permission_key' => 'links.create_draft'],
    'UI owner as subject' => ['subject_user_id' => $owner, 'permission_key' => 'links.create_draft'],
] as $label => $f) {
    $r = $inspect($uAdminA, $f);
    $b = (string) $r['body'];
    TestAssert::same(403, $r['status'], "{$label}: 403");
    TestAssert::contains('ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE', $b, "{$label}: reason code shown");
    TestAssert::contains('di luar cakupan akun Anda', $b, "{$label}: friendly Indonesian message");
    TestAssert::true(!str_contains($b, 'Staf Beta Rahasia') && !str_contains($b, 'insp.staffb@example.org') && !str_contains($b, 'role="status"'), "{$label}: no subject data and no verdict");
}
TestAssert::same($beforeAud, $auditCount(), 'Refused inspections write no inspection event');
TestAssert::same($beforeDeny + 6, $denyCount(), 'Each refused inspection is recorded in access_decision_audit');

foreach ([
    'API forced staff B, no unit' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft'],
    'API forced staff B + unit B' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitB]],
    'API forced staff B + unit A' => ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitA]],
    'API own subject + unit B' => ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitB]],
    'API self + unit B' => ['subject_user_id' => $uAdminA, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitB]],
] as $label => $payload) {
    $r = $api($uAdminA, $payload);
    $b = (string) $r['body'];
    TestAssert::same(403, $r['status'], "{$label}: 403");
    TestAssert::contains('"title":"ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE"', $b, "{$label}: problem code");
    TestAssert::true(!str_contains($b, 'matched_roles') && !str_contains($b, $staffB), "{$label}: no subject data");
}

$okSelf = $api($uAdminA, ['subject_user_id' => $uAdminA, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitA]]);
TestAssert::same(200, $okSelf['status'], 'Unit admin A may inspect themselves');
$okStaff = $api($uAdminA, ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft']);
TestAssert::same(200, $okStaff['status'], 'Unit admin A may inspect staff of A (no unit)');
$okStaffBody = json_decode((string) $okStaff['body'], true);
TestAssert::same('allow', $okStaffBody['verdict'], 'API verdict for staff A is allow');
TestAssert::same([$unitA], $okStaffBody['expanded_unit_ids'], 'API result only carries the subject units inside the inspector scope');
$okMember = $api($uAdminA, ['subject_user_id' => $memberA, 'permission_key' => 'links.create_draft']);
TestAssert::same(200, $okMember['status'], 'Unit admin A may inspect a member of A');
TestAssert::same('deny', json_decode((string) $okMember['body'], true)['verdict'], 'Member without a role is denied');
$noSecrets((string) $okStaff['body'] . (string) $okMember['body'] . (string) $okSelf['body'], 'API-050 results');

$uiOk = $inspect($uAdminA, ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft', 'unit_id' => $unitA]);
TestAssert::same(200, $uiOk['status'], 'UI: unit admin A inspects staff A inside scope');
TestAssert::contains('Staf Alfa Satu', (string) $uiOk['body'], 'UI: in-scope inspection shows the subject');

// Plain authenticated_user: only themselves
$formP = (string) $get($plain, (Branding::basePath() . '/admin/access-inspector'))['body'];
$subjP = $subjectSelect($formP);
TestAssert::contains($plain, $subjP, 'Plain user may pick themselves');
foreach ([$staffA, $staffB, $uAdminA, $owner, $memberA] as $id) {
    TestAssert::true(!str_contains($subjP, $id), 'Plain user cannot pick another user: ' . $id);
}
TestAssert::same(200, $inspect($plain, ['subject_user_id' => $plain, 'permission_key' => 'users.read'])['status'], 'Plain user inspects themselves');
TestAssert::same(403, $inspect($plain, ['subject_user_id' => $staffA, 'permission_key' => 'users.read'])['status'], 'Plain user cannot inspect staff A (UI)');
TestAssert::same(403, $api($plain, ['subject_user_id' => $staffA, 'permission_key' => 'users.read'])['status'], 'Plain user cannot inspect staff A (API)');
TestAssert::same(403, $api($plain, ['subject_user_id' => $uAdminA, 'permission_key' => 'users.read'])['status'], 'Plain user cannot inspect a unit admin (API)');

// org_admin (root + descendants) reaches both child units; global owner reaches everyone
TestAssert::same(200, $api($dAdmin, ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft'])['status'], 'org_admin may inspect staff in any descendant unit');
TestAssert::same(200, $api($owner, ['subject_user_id' => $plain, 'permission_key' => 'users.read'])['status'], 'Owner (global) inspects anyone via API');
TestAssert::same(200, $api($owner, ['subject_user_id' => $staffB, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitB]])['status'], 'Owner (global) may name any unit');

// Self-only role (PERM-052 US = S): authenticated_user never reaches peers, whatever the assignment scope
$selfOnlyChecks = [
    'authenticated_user in unit A' => [$colleagueA, $staffA],
    'authenticated_user in unit A (vs unit admin)' => [$colleagueA, $uAdminA],
    'authenticated_user global' => [$globalPlain, $staffB],
    'authenticated_user global (vs owner)' => [$globalPlain, $owner],
    'editor B + authenticated_user A' => [$mixed, $staffB],
    'editor B + authenticated_user A (vs staff A)' => [$mixed, $staffA],
];
foreach ($selfOnlyChecks as $label => [$inspector, $subject]) {
    $r = $inspect($inspector, ['subject_user_id' => $subject, 'permission_key' => 'links.create_draft']);
    TestAssert::same(403, $r['status'], "{$label}: UI 403");
    TestAssert::contains('ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE', (string) $r['body'], "{$label}: UI reason code");
    $a = $api($inspector, ['subject_user_id' => $subject, 'permission_key' => 'links.create_draft']);
    TestAssert::same(403, $a['status'], "{$label}: API 403");
    TestAssert::contains('"title":"ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE"', (string) $a['body'], "{$label}: API problem code");
    TestAssert::true(!str_contains((string) $a['body'], 'matched_roles'), "{$label}: API leaks no subject data");
}
foreach ([[$colleagueA, 'authenticated_user in unit A'], [$globalPlain, 'authenticated_user global'], [$mixed, 'editor B + authenticated_user A']] as [$who, $label]) {
    $formS = (string) $get($who, (Branding::basePath() . '/admin/access-inspector'))['body'];
    $subjS = $subjectSelect($formS);
    TestAssert::same(1, substr_count($subjS, '<option '), "{$label}: subject list is only themselves");
    TestAssert::contains($who, $subjS, "{$label}: subject list contains themselves");
    TestAssert::same(200, $inspect($who, ['subject_user_id' => $who, 'permission_key' => 'users.read'])['status'], "{$label}: may inspect themselves");
    TestAssert::same(200, $api($who, ['subject_user_id' => $who, 'permission_key' => 'users.read'])['status'], "{$label}: may inspect themselves (API)");
}
// Resource unit for others must lie in the peer scope; for oneself in the units of access.inspect roles
$mixedForm = (string) $get($mixed, (Branding::basePath() . '/admin/access-inspector'))['body'];
TestAssert::true(!str_contains($unitSelect($mixedForm), $unitB), 'editor B + authenticated_user A: unit B (editor role) is not offered');
TestAssert::contains($unitA, $unitSelect($mixedForm), 'editor B + authenticated_user A: unit A is offered');
TestAssert::same(403, $api($mixed, ['subject_user_id' => $mixed, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitB]])['status'], 'Unit B (from the editor role) is not usable as resource unit');
TestAssert::same(200, $api($mixed, ['subject_user_id' => $mixed, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $unitA]])['status'], 'Own unit A is usable as resource unit');
TestAssert::same(false, EffectiveAccessInspector::inspectionScope($globalPlain)['is_global'], 'authenticated_user global is not a global inspector');
// Unit admin of A keeps reaching staff of A; global owner keeps reaching everyone
TestAssert::same(200, $api($uAdminA, ['subject_user_id' => $staffA, 'permission_key' => 'links.create_draft'])['status'], 'unit_admin A still inspects staff A');
TestAssert::same(200, $api($owner, ['subject_user_id' => $globalPlain, 'permission_key' => 'users.read'])['status'], 'Owner still inspects anyone (global plain user)');
TestAssert::same(200, $api($owner, ['subject_user_id' => $mixed, 'permission_key' => 'users.read'])['status'], 'Owner still inspects the mixed user');

// org_admin with scope 'unit' @ root is still a global mandate (PERM-052 AD = G, ADR-0010)
$formDA = (string) $get($dAdminUnit, (Branding::basePath() . '/admin/access-inspector'))['body'];
$subjDA = $subjectSelect($formDA);
foreach ([$staffA, $staffB, $uAdminA, $plain, $owner, $mixed] as $id) {
    TestAssert::contains($id, $subjDA, 'org_admin unit@root lists user ' . $id);
}
TestAssert::contains($unitB, $unitSelect($formDA), 'org_admin unit@root may pick any unit');
foreach ([[$staffA, $unitA], [$staffB, $unitB]] as [$sub, $un]) {
    TestAssert::same(200, $inspect($dAdminUnit, ['subject_user_id' => $sub, 'permission_key' => 'links.create_draft', 'unit_id' => $un])['status'], 'org_admin unit@root inspects staff via UI: ' . $un);
    TestAssert::same(200, $api($dAdminUnit, ['subject_user_id' => $sub, 'permission_key' => 'links.create_draft', 'resource_attributes' => ['unit_id' => $un]])['status'], 'org_admin unit@root inspects staff via API: ' . $un);
}
TestAssert::same(true, EffectiveAccessInspector::inspectionScope($dAdminUnit)['is_global'], 'org_admin unit@root is a global inspector');

// Direct class calls
TestAssert::throws(
    static fn () => EffectiveAccessInspector::inspect($uAdminA, $staffB, 'links.create_draft', 'links'),
    'ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE',
    'Class: forcing staff B without unit_id is refused'
);
TestAssert::throws(
    static fn () => EffectiveAccessInspector::inspect($staffB, $uAdminA, 'links.create_draft', 'links'),
    'ACCESS_INSPECT_FORBIDDEN',
    'Class: an inspector without access.inspect is refused (editor has no access.inspect)'
);
$scopeA = EffectiveAccessInspector::inspectionScope($uAdminA);
TestAssert::same([$unitA], $scopeA['unit_ids'], 'Class: unit admin A scope is exactly unit A');
TestAssert::same(false, $scopeA['is_global'], 'Class: unit admin A is not global');
TestAssert::same(6, count($scopeA['subjects']), 'Class: unit admin A picks themselves, staff A, member A, policy reader, plain colleague and mixed user (all have a unit A assignment or membership)');
TestAssert::same(true, EffectiveAccessInspector::inspectionScope($owner)['is_global'], 'Class: owner is global');

// (c) every inspection appended an audit event; (d) secrets never printed
TestAssert::true($auditCount() >= $before + 2, 'Audit events accumulated for inspections');
$auditRow = $mig->query("SELECT actor_id::text AS actor, subject_type, reason FROM shortlink.link_audit_events WHERE action = 'access.inspect' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
TestAssert::same($owner, $auditRow['actor'], 'Audit event is attributed to the inspector');
TestAssert::contains('permission=links.create_draft', (string) $auditRow['reason'], 'Audit event records the inspected permission');
$noSecrets(json_encode(EffectiveAccessInspector::inspect($owner, $staffA, 'links.create_draft', 'links'), JSON_THROW_ON_ERROR), 'Class result');

// ---------------------------------------------------------------------------------------------------------
// (e) UI-015 policy simulator
// ---------------------------------------------------------------------------------------------------------
$polPage = $get($owner, (Branding::basePath() . '/admin/policies'));
$polBody = (string) $polPage['body'];
TestAssert::same(200, $polPage['status'], 'UI-015 renders');
TestAssert::contains(('<form method="post" action="' . Branding::basePath() . '/admin/policies#sim-heading"'), $polBody, 'UI-015 simulator is a server-side POST form');
TestAssert::contains('for="sim-url"', $polBody, 'Simulator input has an explicit label');
TestAssert::true(!str_contains($polBody, 'alert('), 'UI-015 has no alert() call');
TestAssert::true(!str_contains($polBody, 'Status Izin: PERMITTED'), 'UI-015 no longer carries the static simulator text');

$low = (string) $simulate($owner, 'https://ahliweb.com/layanan')['body'];
TestAssert::contains('DIIZINKAN: tidak perlu persetujuan tambahan', $low, 'Official domain: allowed without approval');
TestAssert::contains('Rendah', $low, 'Official domain: low risk');
TestAssert::contains('https://ahliweb.com/layanan', $low, 'Official domain: canonical URL shown');
TestAssert::contains('Valid: https', $low, 'Official domain: scheme result');
TestAssert::contains('role="status"', $low, 'Simulator result is announced with role=status');

$unknown = (string) $simulate($owner, 'https://situs-tak-dikenal.example.com/halaman')['body'];
TestAssert::contains('DIIZINKAN DENGAN PERSETUJUAN', $unknown, 'Unknown domain: allowed with approval');
TestAssert::contains('Tinggi', $unknown, 'Unknown domain: high risk');
TestAssert::true(!str_contains($unknown, 'DIIZINKAN: tidak perlu'), 'Unknown domain differs from official domain');

$medium = (string) $simulate($owner, 'https://portal.example.go.id/')['body'];
TestAssert::contains('Sedang', $medium, '*.go.id domain: medium risk');

$http = (string) $simulate($owner, 'http://ahliweb.com/')['body'];
TestAssert::contains('DITOLAK: URL tidak dapat dipakai', $http, 'http scheme: rejected');
TestAssert::contains('SCHEME_NOT_HTTPS', $http, 'http scheme: error code');
TestAssert::contains('Tidak valid (skema: http)', $http, 'http scheme: scheme result is invalid');

$js = (string) $simulate($owner, 'javascript:foo')['body'];
TestAssert::contains('DITOLAK: URL tidak dapat dipakai', $js, 'javascript scheme: rejected');
TestAssert::contains('UNSAFE_SCHEME_OR_RELATIVE', $js, 'javascript scheme: error code');
TestAssert::contains('Terlarang', $js, 'javascript scheme: forbidden risk');

$denied = (string) $simulate($owner, 'https://blocked.example.org/x')['body'];
TestAssert::contains('DOMAIN_DENYLISTED', $denied, 'DB denylist rule matches');
TestAssert::contains('Uji: domain diblokir', $denied, 'Matched rule reason from the database is shown');
$friendly = (string) $simulate($owner, 'https://ramah.example.org/x')['body'];
TestAssert::contains('DIIZINKAN: tidak perlu persetujuan tambahan', $friendly, 'DB allowlist_low rule matches');
TestAssert::contains('Uji: domain ramah', $friendly, 'Allowlist rule reason is shown');

$xss = (string) $simulate($owner, 'https://x.example.com/"><script>q</script>')['body'];
TestAssert::true(!str_contains($xss, '<script>q</script>'), 'Simulator output is escaped');
TestAssert::same(422, $simulate($owner, '   ')['status'], 'Empty URL is a 422');

// policies.read without policies.simulate
$readerGet = $get($reader, (Branding::basePath() . '/admin/policies'));
TestAssert::same(200, $readerGet['status'], 'policies.read alone opens UI-015');
TestAssert::contains('Simulasi tidak tersedia', (string) $readerGet['body'], 'Without policies.simulate the simulator is replaced by a notice');
TestAssert::true(!str_contains((string) $readerGet['body'], 'id="sim-url"'), 'Without policies.simulate there is no simulator input');
$readerPost = $simulate($reader, 'https://ahliweb.com/');
TestAssert::same(403, $readerPost['status'], 'Without policies.simulate a forced POST is refused');
TestAssert::true(!str_contains((string) $readerPost['body'], 'Keputusan:'), 'Without policies.simulate a forced POST evaluates nothing');
TestAssert::true(!str_contains((string) $readerPost['body'], 'alert('), 'Refused simulator page has no alert()');

echo sprintf("    [PASS] 25_access_inspector_real_smoke.php (%d assertions)\n", TestAssert::$assertions);
