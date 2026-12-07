<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Database\Migrator;
use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Resolver\ResolveSlug;
use App\Support\PostgreSql;
use App\Support\UuidV7;
use Tests\TestAssert;

/*
 * TST-RLS-OWN-001 - Creator-ownership scope enforced by PostgreSQL RLS (ADR-0009 defense in depth, RLS-030).
 *
 * Every assertion below goes straight to the database with raw SQL through the runtime role
 * (awshortlink_app) inside RlsContext transactions, so application-level filters cannot help: a non-owner in an
 * 'own' context must not see or change another account's links and their destinations, approvals, daily stats,
 * QR assets and abuse reports; owner accounts (protected flag or active platform_owner assignment) and explicit
 * 'all' contexts must; the public resolver, the system context and contexts without app.link_scope must be
 * unaffected.
 */
echo "==> [15] Running RLS Link Creator-Scope suite (ADR-0009 defense in depth, TST-RLS-OWN-001)...\n";

Migrator::resetAllData();

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
$app = PostgreSql::connection('pgsql', true);

$root = Migrator::UNIT_ROOT;
$grantor = Migrator::USER_PLATFORM_OWNER;
$approverOfGrant = Migrator::USER_SECURITY_APPROVER;

// ---------------------------------------------------------------------------------------------------------
// Fixtures (written as the schema owner; the assertions run as the runtime role)
// ---------------------------------------------------------------------------------------------------------
$userA = UuidV7::generate();         // creator of link A
$userB = UuidV7::generate();         // creator of link B
$flagOwner = UuidV7::generate();     // is_protected_owner = true
$roleOwner = UuidV7::generate();     // active platform_owner assignment
$revokedOwner = UuidV7::generate();  // platform_owner assignment revoked
$expiredOwner = UuidV7::generate();  // platform_owner assignment expired
$futureOwner = UuidV7::generate();   // platform_owner assignment not yet valid
$suspendedOwner = UuidV7::generate(); // protected flag but suspended
$reviewer = UuidV7::generate();      // plain user used for the explicit 'all' context

$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, NULL, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', now(), :status, :flag)"
);
foreach ([
    [$userA, 'Staf A Scope', 'scope.a@example.org', 'active', false],
    [$userB, 'Staf B Scope', 'scope.b@example.org', 'active', false],
    [$flagOwner, 'Owner Flag Scope', 'scope.flag@example.org', 'active', true],
    [$roleOwner, 'Owner Role Scope', 'scope.role@example.org', 'active', false],
    [$revokedOwner, 'Owner Revoked Scope', 'scope.revoked@example.org', 'active', false],
    [$expiredOwner, 'Owner Expired Scope', 'scope.expired@example.org', 'active', false],
    [$futureOwner, 'Owner Future Scope', 'scope.future@example.org', 'active', false],
    [$suspendedOwner, 'Owner Suspended Scope', 'scope.suspended@example.org', 'suspended', true],
    [$reviewer, 'Reviewer Scope', 'scope.reviewer@example.org', 'active', false],
] as [$id, $name, $email, $status, $flag]) {
    $insUser->bindValue(':id', $id);
    $insUser->bindValue(':name', $name);
    $insUser->bindValue(':email', $email);
    $insUser->bindValue(':status', $status);
    $insUser->bindValue(':flag', $flag, PDO::PARAM_BOOL);
    $insUser->execute();
}

$ownerRoleId = (string) $mig->query("SELECT id FROM shortlink.roles WHERE key = 'platform_owner'")->fetchColumn();
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, valid_until, revoked_at, revoked_by, revoke_reason, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'global', NULL, :from, :until, :revoked, :revoked_by, :revoke_reason, :granted, :approved, 'TST-RLS-OWN-001 fixture')"
);
$doAssign = static function (string $user, string $from, ?string $until, bool $revoked) use ($assign, $ownerRoleId, $grantor, $approverOfGrant): void {
    $assign->execute([
        ':id' => UuidV7::generate(),
        ':user' => $user,
        ':role' => $ownerRoleId,
        ':from' => $from,
        ':until' => $until,
        ':revoked' => $revoked ? gmdate('Y-m-d H:i:sP', time() - 60) : null,
        ':revoked_by' => $revoked ? $grantor : null,
        ':revoke_reason' => $revoked ? 'fixture revoke' : null,
        ':granted' => $grantor,
        ':approved' => $approverOfGrant,
    ]);
};
$past = gmdate('Y-m-d H:i:sP', time() - 7200);
$doAssign($roleOwner, $past, null, false);
$doAssign($revokedOwner, $past, null, true);
$doAssign($expiredOwner, $past, gmdate('Y-m-d H:i:sP', time() - 3600), false);
$doAssign($futureOwner, gmdate('Y-m-d H:i:sP', time() + 3600), null, false);
$doAssign($suspendedOwner, $past, null, false);

$ids = [];
$mkLink = static function (string $tag, string $creator) use ($mig, $root, &$ids): void {
    $linkId = UuidV7::generate();
    $destId = UuidV7::generate();
    $slug = 'scope-' . $tag . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $mig->prepare(
        "INSERT INTO shortlink.links (id, namespace, unit_id, creator_id, slug_normalized, display_slug, title, status, visibility, published_at, version)
         VALUES (:id, 'buka', :unit, :creator, :slug, :slug, :title, 'active', 'public', now() - interval '1 hour', 1)"
    )->execute([':id' => $linkId, ':unit' => $root, ':creator' => $creator, ':slug' => $slug, ':title' => 'Judul ' . $tag]);
    $mig->prepare(
        "INSERT INTO shortlink.link_destinations (id, link_id, unit_id, url_canonical, host_canonical, risk_class, policy_verdict, status, version, proposed_by)
         VALUES (:id, :lid, :unit, :url, 'ahliweb.com', 'low', '{}'::jsonb, 'current', 1, :creator)"
    )->execute([':id' => $destId, ':lid' => $linkId, ':unit' => $root, ':url' => 'https://ahliweb.com/' . $slug, ':creator' => $creator]);
    $mig->prepare('UPDATE shortlink.links SET current_destination_id = :did WHERE id = :id')->execute([':did' => $destId, ':id' => $linkId]);
    $mig->prepare(
        "INSERT INTO shortlink.link_approvals (id, link_id, unit_id, destination_id, actor_id, action, risk, reason)
         VALUES (:id, :lid, :unit, :did, :actor, 'submit', 'low', 'fixture submit')"
    )->execute([':id' => UuidV7::generate(), ':lid' => $linkId, ':unit' => $root, ':did' => $destId, ':actor' => $creator]);
    $mig->prepare(
        "INSERT INTO shortlink.link_daily_stats (link_id, unit_id, date_utc, channel_code, valid_clicks) VALUES (:lid, :unit, CURRENT_DATE, '', 5)"
    )->execute([':lid' => $linkId, ':unit' => $root]);
    $mig->prepare(
        "INSERT INTO shortlink.link_qr_assets (id, link_id, unit_id, output_format, encoded_url, checksum, generated_by)
         VALUES (:id, :lid, :unit, 'svg', :url, :sum, :actor)"
    )->execute([':id' => UuidV7::generate(), ':lid' => $linkId, ':unit' => $root, ':url' => 'https://example.org/halaman/' . $slug, ':sum' => hash('sha256', $slug), ':actor' => $creator]);
    $mig->prepare(
        "INSERT INTO shortlink.abuse_reports (id, slug_reported, link_id, unit_id, category, description)
         VALUES (:id, :slug, :lid, :unit, 'deadlink', :d)"
    )->execute([':id' => UuidV7::generate(), ':slug' => $slug, ':lid' => $linkId, ':unit' => $root, ':d' => 'LAPORAN-' . $tag]);
    $mig->prepare(
        "INSERT INTO shortlink.link_access_logs (id, link_id, ip_address, country) VALUES (:id, :lid, '203.0.113.9', 'ID')"
    )->execute([':id' => UuidV7::generate(), ':lid' => $linkId]);
    $ids[$tag] = ['link' => $linkId, 'dest' => $destId, 'slug' => $slug];
};
$mkLink('a', $userA);
$mkLink('b', $userB);
// A report whose slug resolves to no link (link_id NULL)
$mig->prepare(
    "INSERT INTO shortlink.abuse_reports (id, slug_reported, link_id, unit_id, category, description)
     VALUES (:id, 'slug-tidak-ada', NULL, NULL, 'other', 'LAPORAN-NULL')"
)->execute([':id' => UuidV7::generate()]);

$la = $ids['a']['link'];
$lb = $ids['b']['link'];
$fixtureLinks = "'" . $la . "','" . $lb . "'";

$ctx = static fn (string $actor): RlsContext => RlsContext::forActor($actor, [$root], true);
$count = static function (RlsContext $c, string $sql, array $p = []) use ($app): int {
    return (int) $c->run(static function (PDO $db) use ($sql, $p): int {
        $st = $db->prepare($sql);
        $st->execute($p);
        return (int) $st->fetchColumn();
    }, $app);
};
$affected = static function (RlsContext $c, string $sql, array $p = []) use ($app): int {
    return (int) $c->run(static function (PDO $db) use ($sql, $p): int {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }, $app);
};

// Count of fixture rows visible per table. links/destinations/approvals/stats/qr are keyed by link id; reports by marker.
$visible = static function (RlsContext $c) use ($count, $fixtureLinks): array {
    return [
        'links' => $count($c, "SELECT count(*) FROM shortlink.links WHERE id IN ($fixtureLinks)"),
        'destinations' => $count($c, "SELECT count(*) FROM shortlink.link_destinations WHERE link_id IN ($fixtureLinks)"),
        'approvals' => $count($c, "SELECT count(*) FROM shortlink.link_approvals WHERE link_id IN ($fixtureLinks)"),
        'stats' => $count($c, "SELECT count(*) FROM shortlink.link_daily_stats WHERE link_id IN ($fixtureLinks)"),
        'qr' => $count($c, "SELECT count(*) FROM shortlink.link_qr_assets WHERE link_id IN ($fixtureLinks)"),
        'reports' => $count($c, "SELECT count(*) FROM shortlink.abuse_reports WHERE description LIKE 'LAPORAN-%'"),
        'null_reports' => $count($c, "SELECT count(*) FROM shortlink.abuse_reports WHERE description = 'LAPORAN-NULL'"),
        'access_logs' => $count($c, "SELECT count(*) FROM shortlink.link_access_logs WHERE link_id IN ($fixtureLinks)"),
    ];
};
$everything = ['links' => 2, 'destinations' => 2, 'approvals' => 2, 'stats' => 2, 'qr' => 2, 'reports' => 3, 'null_reports' => 1, 'access_logs' => 2];
$onlyOwn = ['links' => 1, 'destinations' => 1, 'approvals' => 1, 'stats' => 1, 'qr' => 1, 'reports' => 1, 'null_reports' => 0, 'access_logs' => 1];

// ---------------------------------------------------------------------------------------------------------
// 0. Context model
// ---------------------------------------------------------------------------------------------------------
TestAssert::same('own', $ctx($userA)->linkScope, 'A real user context defaults to the own link scope (fail closed)');
TestAssert::same('own', RlsContext::systemGlobal($userA)->linkScope, 'systemGlobal with a real actor is own-scoped too');
TestAssert::same('own', RlsContext::forActor($userA, [], false)->linkScope, 'unit-scoped real user context is own-scoped');
TestAssert::same('all', RlsContext::systemGlobal()->linkScope, 'The system actor defaults to the all link scope');
TestAssert::same('all', $ctx($userA)->withAllLinks()->linkScope, 'withAllLinks() is the explicit opt-out');
TestAssert::same('own', $ctx($userA)->linkScope, 'withAllLinks() does not mutate the original context (immutable)');
TestAssert::same($userA, $ctx($userA)->withAllLinks()->actorId, 'withAllLinks() keeps the actor');
TestAssert::throws(static fn () => new RlsContext($userA, [], 'unit', null, 'bogus'), 'RLS_CONTEXT_INVALID_LINK_SCOPE', 'An unknown link scope is rejected');
$gucs = $ctx($userA)->run(static fn (PDO $db): array => $db->query("SELECT current_setting('app.link_scope', true) AS s")->fetch(PDO::FETCH_ASSOC), $app);
TestAssert::same('own', $gucs['s'], 'RlsContext writes app.link_scope transaction-locally');
$after = $app->query("SELECT coalesce(current_setting('app.link_scope', true), '') AS s")->fetch(PDO::FETCH_ASSOC);
TestAssert::same('', $after['s'], 'app.link_scope does not leak past the transaction');

// ---------------------------------------------------------------------------------------------------------
// 1. Non-owner in an 'own' context: sees only own rows, in every protected table (raw SQL, no app filter)
// ---------------------------------------------------------------------------------------------------------
TestAssert::same($onlyOwn, $visible($ctx($userA)), 'A sees only its own link and children (links, destinations, approvals, stats, qr, reports, access logs)');
TestAssert::same($onlyOwn, $visible($ctx($userB)), 'B sees only its own link and children');
// A third non-owner in the same unit (and the same global-scope context shape) owns nothing: zero rows on all six
// protected tables (plus the access-log cascade), including the abuse report that has no link.
$nothing = ['links' => 0, 'destinations' => 0, 'approvals' => 0, 'stats' => 0, 'qr' => 0, 'reports' => 0, 'null_reports' => 0, 'access_logs' => 0];
TestAssert::same($nothing, $visible($ctx($reviewer)), 'A non-owner without links sees 0 rows in links, link_destinations, link_approvals, link_daily_stats, link_qr_assets and abuse_reports');
TestAssert::same($nothing, $visible(RlsContext::forActor($reviewer, [$root], false)), 'Same result for a unit-scoped (non-global) own context in the same unit');
TestAssert::same($onlyOwn, $visible(RlsContext::forActor($userA, [$root], false)), 'Non-vacuous: a unit-scoped own context of the creator still sees exactly its own rows');
TestAssert::same(1, $count($ctx($userA), 'SELECT count(*) FROM shortlink.links WHERE id = :id AND creator_id = :c', [':id' => $la, ':c' => $userA]), 'A can read link A');
TestAssert::same(0, $count($ctx($userA), 'SELECT count(*) FROM shortlink.links WHERE id = :id', [':id' => $lb]), 'A cannot read link B by id');
TestAssert::same(0, $count($ctx($userA), 'SELECT count(*) FROM shortlink.links WHERE slug_normalized = :s', [':s' => $ids['b']['slug']]), 'A cannot read link B by slug');
TestAssert::same(0, $count($ctx($userA), 'SELECT count(*) FROM shortlink.link_destinations WHERE id = :id', [':id' => $ids['b']['dest']]), 'A cannot read destination of link B');

// Writes: UPDATE on foreign rows affects 0 rows, on own rows 1
TestAssert::same(0, $affected($ctx($userA), "UPDATE shortlink.links SET title = 'HIJACK-TITLE' WHERE id = :id", [':id' => $lb]), 'A UPDATE on link B affects 0 rows');
TestAssert::same(0, $affected($ctx($userA), "UPDATE shortlink.links SET status = 'suspended' WHERE id = :id", [':id' => $lb]), 'A cannot suspend link B at the database');
TestAssert::same(0, $affected($ctx($userA), "UPDATE shortlink.link_destinations SET status = 'rejected' WHERE link_id = :id", [':id' => $lb]), 'A UPDATE on destinations of B affects 0 rows');
TestAssert::same(0, $affected($ctx($userA), "UPDATE shortlink.abuse_reports SET status = 'dismissed' WHERE description = 'LAPORAN-b'"), 'A cannot triage the report on link B');
TestAssert::same(0, $affected($ctx($userA), "UPDATE shortlink.abuse_reports SET status = 'dismissed' WHERE description = 'LAPORAN-NULL'"), 'A cannot triage the report without a link');
TestAssert::same(1, $affected($ctx($userA), "UPDATE shortlink.links SET title = 'Judul a diubah' WHERE id = :id", [':id' => $la]), 'A UPDATE on its own link affects 1 row');
TestAssert::same(1, $affected($ctx($userA), "UPDATE shortlink.abuse_reports SET status = 'investigating' WHERE description = 'LAPORAN-a'"), 'A may update the report on its own link');
TestAssert::same('Judul b', (string) $mig->query("SELECT title FROM shortlink.links WHERE id = '$lb'")->fetchColumn(), 'Link B is untouched after the hostile statements');
TestAssert::same('active', (string) $mig->query("SELECT status FROM shortlink.links WHERE id = '$lb'")->fetchColumn(), 'Link B status is untouched');
// Reassigning creator_id to someone else is refused by WITH CHECK
TestAssert::throws(
    static fn () => $affected($ctx($userA), 'UPDATE shortlink.links SET creator_id = :b WHERE id = :id', [':b' => $userB, ':id' => $la]),
    'row-level security',
    'A cannot hand its link to another creator (WITH CHECK)'
);
// DELETE: the runtime role holds no DELETE grant on links; the policy is FOR ALL on top of that
TestAssert::throws(static fn () => $affected($ctx($userA), 'DELETE FROM shortlink.links WHERE id = :id', [':id' => $lb]), 'permission denied', 'DELETE on links is not granted to the runtime role');

// INSERT: someone else's creator_id / foreign link ids are rejected
$insertLink = static function (RlsContext $c, string $creator) use ($app, $root): int {
    return (int) $c->run(static function (PDO $db) use ($creator, $root): int {
        $st = $db->prepare(
            "INSERT INTO shortlink.links (id, namespace, unit_id, creator_id, slug_normalized, display_slug, title, status, visibility, version)
             VALUES (:id, 'buka', :unit, :creator, :slug, :slug, 'Judul insert', 'draft', 'public', 1)"
        );
        $st->execute([':id' => UuidV7::generate(), ':unit' => $root, ':creator' => $creator, ':slug' => 'scope-ins-' . substr(bin2hex(random_bytes(4)), 0, 8)]);
        return $st->rowCount();
    }, $app);
};
TestAssert::throws(static fn () => $insertLink($ctx($userA), $userB), 'row-level security', 'A cannot INSERT a link with B as creator');
TestAssert::same(1, $insertLink($ctx($userA), $userA), 'A can INSERT a link it creates itself');
TestAssert::throws(
    static fn () => $ctx($userA)->run(static function (PDO $db) use ($lb, $root, $userA): void {
        $db->prepare(
            "INSERT INTO shortlink.link_destinations (id, link_id, unit_id, url_canonical, host_canonical, risk_class, policy_verdict, status, version, proposed_by)
             VALUES (:id, :lid, :unit, 'https://ahliweb.com/x', 'ahliweb.com', 'low', '{}'::jsonb, 'proposed', 99, :a)"
        )->execute([':id' => UuidV7::generate(), ':lid' => $lb, ':unit' => $root, ':a' => $userA]);
    }, $app),
    'row-level security',
    'A cannot INSERT a destination on link B'
);
TestAssert::throws(
    static fn () => $ctx($userA)->run(static function (PDO $db) use ($lb, $root, $userA, $ids): void {
        $db->prepare(
            "INSERT INTO shortlink.link_approvals (id, link_id, unit_id, destination_id, actor_id, action, risk, reason)
             VALUES (:id, :lid, :unit, :did, :a, 'submit', 'low', 'hostile')"
        )->execute([':id' => UuidV7::generate(), ':lid' => $lb, ':unit' => $root, ':did' => $ids['b']['dest'], ':a' => $userA]);
    }, $app),
    'row-level security',
    'A cannot INSERT an approval record on link B'
);
TestAssert::throws(
    static fn () => $ctx($userA)->run(static function (PDO $db) use ($lb, $root, $userA): void {
        $db->prepare(
            "INSERT INTO shortlink.link_qr_assets (id, link_id, unit_id, output_format, encoded_url, checksum, generated_by)
             VALUES (:id, :lid, :unit, 'svg', 'https://example.org/x', :sum, :a)"
        )->execute([':id' => UuidV7::generate(), ':lid' => $lb, ':unit' => $root, ':sum' => str_repeat('a', 64), ':a' => $userA]);
    }, $app),
    'row-level security',
    'A cannot INSERT a QR asset on link B'
);
$insertReport = static function (RlsContext $c, ?string $linkId) use ($app): void {
    $c->run(static function (PDO $db) use ($linkId): void {
        $db->prepare(
            "INSERT INTO shortlink.abuse_reports (id, slug_reported, link_id, unit_id, category, description)
             VALUES (:id, 'scope-x', :lid, NULL, 'other', 'LAPORAN-INSERT-X')"
        )->execute([':id' => UuidV7::generate(), ':lid' => $linkId]);
    }, $app);
};
TestAssert::throws(static fn () => $insertReport($ctx($userA), $lb), 'row-level security', 'A cannot file an app-side abuse report on link B');
TestAssert::throws(static fn () => $insertReport($ctx($userA), null), 'row-level security', 'A cannot file an app-side abuse report without a link');
$insertReport($ctx($userA), $la);
TestAssert::same(1, (int) $mig->query("SELECT count(*) FROM shortlink.abuse_reports WHERE description = 'LAPORAN-INSERT-X'")->fetchColumn(), 'A can file an app-side report on its own link');
$mig->exec("DELETE FROM shortlink.abuse_reports WHERE description = 'LAPORAN-INSERT-X'");

// ---------------------------------------------------------------------------------------------------------
// 2. Owner accounts see and change everything under 'own'; non-owner look-alikes do not
// ---------------------------------------------------------------------------------------------------------
TestAssert::same($everything, $visible($ctx($flagOwner)), 'Protected-flag owner sees every link and child row');
TestAssert::same($everything, $visible($ctx($roleOwner)), 'platform_owner role holder sees every link and child row');
TestAssert::same(1, $affected($ctx($flagOwner), "UPDATE shortlink.links SET title = 'Judul b oleh owner' WHERE id = :id", [':id' => $lb]), 'Owner may update a foreign link');
TestAssert::same(1, $affected($ctx($roleOwner), "UPDATE shortlink.links SET title = 'Judul b' WHERE id = :id", [':id' => $lb]), 'Role owner may update a foreign link');
foreach ([
    'revoked platform_owner assignment' => $revokedOwner,
    'expired platform_owner assignment' => $expiredOwner,
    'not-yet-valid platform_owner assignment' => $futureOwner,
    'suspended protected owner' => $suspendedOwner,
    'plain reviewer-type user without an all-links opt-out' => $reviewer,
] as $label => $actor) {
    TestAssert::same(0, $count($ctx($actor), "SELECT count(*) FROM shortlink.links WHERE id IN ($fixtureLinks)"), "No owner privilege for: {$label}");
    TestAssert::same(0, $count($ctx($actor), "SELECT count(*) FROM shortlink.link_destinations WHERE link_id IN ($fixtureLinks)"), "No child-row access for: {$label}");
}
$asOwnerFn = static fn (string $actor): bool => (bool) $ctx($actor)->run(static fn (PDO $db): mixed => $db->query('SELECT shortlink.ctx_actor_is_owner_account()')->fetchColumn(), $app);
TestAssert::same(true, $asOwnerFn($flagOwner), 'ctx_actor_is_owner_account(): protected flag');
TestAssert::same(true, $asOwnerFn($roleOwner), 'ctx_actor_is_owner_account(): active platform_owner assignment');
TestAssert::same(false, $asOwnerFn($userA), 'ctx_actor_is_owner_account(): ordinary creator');
TestAssert::same(false, $asOwnerFn($revokedOwner), 'ctx_actor_is_owner_account(): revoked assignment');
TestAssert::same(false, $asOwnerFn($expiredOwner), 'ctx_actor_is_owner_account(): expired assignment');
TestAssert::same(false, $asOwnerFn($suspendedOwner), 'ctx_actor_is_owner_account(): suspended user');
TestAssert::same(false, (bool) $app->query('SELECT shortlink.ctx_actor_is_owner_account()')->fetchColumn(), 'ctx_actor_is_owner_account(): no actor in context');

// ---------------------------------------------------------------------------------------------------------
// 3. Explicit 'all' contexts (review queue / triage), system context, and connections without app.link_scope
// ---------------------------------------------------------------------------------------------------------
TestAssert::same($everything, $visible($ctx($reviewer)->withAllLinks()), 'Explicit all-links reviewer context sees every link and child row');
TestAssert::same(1, $affected($ctx($reviewer)->withAllLinks(), "UPDATE shortlink.abuse_reports SET status = 'investigating' WHERE description = 'LAPORAN-b'"), 'All-links reviewer may triage a report on a foreign link');
TestAssert::same(1, $affected($ctx($reviewer)->withAllLinks(), "UPDATE shortlink.abuse_reports SET status = 'investigating' WHERE description = 'LAPORAN-NULL'"), 'All-links reviewer may triage a report without a link');
TestAssert::same($everything, $visible(RlsContext::systemGlobal()), 'The system context (all) is unaffected');
// Unit scoping still applies under 'all': an actor with a different unit and no global scope sees nothing
$otherUnit = UuidV7::generate();
TestAssert::same(0, $count(RlsContext::forActor($reviewer, [$otherUnit], false)->withAllLinks(), "SELECT count(*) FROM shortlink.links WHERE id IN ($fixtureLinks)"), 'Unit scope (RLS-014) still applies on top of all-links');
// A connection that never sets app.link_scope (legacy caller, raw context): not restricted by the new policy
$legacy = static function (string $linkScopeSetting) use ($app, $reviewer, $root, $fixtureLinks): int {
    $app->beginTransaction();
    try {
        $app->prepare("SELECT set_config('app.actor_id', :a, true), set_config('app.scope', 'global', true), set_config('app.unit_ids', :u, true)")
            ->execute([':a' => $reviewer, ':u' => $root]);
        if ($linkScopeSetting !== '<unset>') {
            $app->prepare("SELECT set_config('app.link_scope', :s, true)")->execute([':s' => $linkScopeSetting]);
        }
        return (int) $app->query("SELECT count(*) FROM shortlink.links WHERE id IN ($fixtureLinks)")->fetchColumn();
    } finally {
        $app->rollBack();
    }
};
TestAssert::same(2, $legacy('<unset>'), 'Context without app.link_scope is not restricted by the creator policy (it is still unit-scoped)');
TestAssert::same(2, $legacy(''), 'Empty app.link_scope is not restricted');
TestAssert::same(2, $legacy('all'), 'app.link_scope = all is not restricted');
TestAssert::same(0, $legacy('own'), 'app.link_scope = own restricts a plain user to zero foreign links');
TestAssert::same(0, $count(RlsContext::forActor($userA, [], false), "SELECT count(*) FROM shortlink.links WHERE id IN ($fixtureLinks)"), 'Unit-less own context still sees nothing (deny by default is preserved)');
TestAssert::same(0, (int) $app->query('SELECT count(*) FROM shortlink.links')->fetchColumn(), 'No context at all: still default deny');
// Hostile attempt inside the application connection: switching to all requires the GUC; documented trust boundary
// (the GUC is set by the server-side RlsContext only, like app.actor_id/app.scope).

// ---------------------------------------------------------------------------------------------------------
// 4. Public resolver, record_click and the public directory view keep working for other users' links
// ---------------------------------------------------------------------------------------------------------
$resolver = PostgreSql::resolver();
$res = ResolveSlug::resolve('GET', $ids['b']['slug'], ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64)'], $resolver);
TestAssert::same(302, $res['http_status'], "The public resolver redirects another user's published link");
TestAssert::same('https://ahliweb.com/' . $ids['b']['slug'], $res['location'], 'The resolver returns the approved destination');
TestAssert::same(2, (int) $resolver->query("SELECT count(*) FROM shortlink.public_resolvable_links WHERE link_id IN ($fixtureLinks) AND status = 'active'")->fetchColumn(), 'The resolver view lists both published links');
$before = (int) $mig->query("SELECT coalesce(sum(valid_clicks), 0) FROM shortlink.link_daily_stats WHERE link_id = '$lb'")->fetchColumn();
$resolver->prepare('SELECT shortlink.record_click(:id, 0::smallint, :ch)')->execute([':id' => $lb, ':ch' => 'qr']);
$afterClicks = (int) $mig->query("SELECT coalesce(sum(valid_clicks), 0) FROM shortlink.link_daily_stats WHERE link_id = '$lb'")->fetchColumn();
TestAssert::same($before + 1, $afterClicks, 'record_click() still counts a click on another user link');
// The public directory view (owner-definer, public data) stays readable to an own-scoped admin session
TestAssert::same(2, $count($ctx($userA), "SELECT count(*) FROM shortlink.public_resolvable_links WHERE link_id IN ($fixtureLinks)"), 'Public directory view still lists both published links to a non-owner admin session');
// The resolver role cannot execute the owner predicate (executable by the runtime role only)
TestAssert::throws(static fn () => $resolver->query('SELECT shortlink.ctx_actor_is_owner_account()'), 'permission denied', 'The resolver role cannot execute ctx_actor_is_owner_account()');
// The resolver role is not subject to the creator policies (they target awshortlink_app only)
$pol = $mig->query("SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink' AND policyname LIKE 'rls\\_030\\_%' AND roles = '{awshortlink_app}' AND permissive = 'RESTRICTIVE'")->fetchColumn();
TestAssert::same(6, (int) $pol, 'Six restrictive creator-scope policies exist and target awshortlink_app only');

// ---------------------------------------------------------------------------------------------------------
// 5. Nested RlsContext::run keeps the outer link scope (AuthorizationPipeline::evaluate inside a service)
// ---------------------------------------------------------------------------------------------------------
$seen = $ctx($reviewer)->withAllLinks()->run(static function (PDO $db) use ($ctx, $userA): array {
    $before = (string) $db->query("SELECT current_setting('app.link_scope', true)")->fetchColumn();
    $inner = $ctx($userA)->run(static fn (PDO $d): string => (string) $d->query("SELECT current_setting('app.link_scope', true)")->fetchColumn(), $db);
    $after = (string) $db->query("SELECT current_setting('app.link_scope', true)")->fetchColumn();
    return [$before, $inner, $after];
}, $app);
TestAssert::same(['all', 'own', 'all'], $seen, 'A nested own context does not narrow an outer all-links context afterwards');
$seen = $ctx($userA)->run(static function (PDO $db) use ($ctx, $reviewer): array {
    $inner = $ctx($reviewer)->withAllLinks()->run(static fn (PDO $d): string => (string) $d->query("SELECT current_setting('app.link_scope', true)")->fetchColumn(), $db);
    $after = (string) $db->query("SELECT current_setting('app.link_scope', true)")->fetchColumn();
    return [$inner, $after];
}, $app);
TestAssert::same(['all', 'own'], $seen, 'A nested all-links context does not widen an outer own context afterwards');

// ---------------------------------------------------------------------------------------------------------
// 6. Posture introspection knows about the policies
// ---------------------------------------------------------------------------------------------------------
$posture = PostgreSql::introspectSecurityPosture();
TestAssert::same(6, $posture['link_scope_policies'], 'Posture counts the six creator-scope policies');
TestAssert::same(true, $posture['link_scope_enforced'], 'Posture reports the creator scope as enforced');
TestAssert::true($posture['healthy'], 'Posture stays healthy with the creator-scope policies');

echo sprintf("    [PASS] 15_rls_link_creator_scope_smoke.php (%d assertions)\n", TestAssert::$assertions);
