<?php

declare(strict_types=1);

namespace App\Domain\AccessControl\Database;

use App\Support\PostgreSql;
use App\Support\UuidV7;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Transaction-local PostgreSQL RLS Context Manager (SPEC-05, ADR-0005, #12, #19, #38).
 *
 * Guarantees that every scoped query or mutation executes inside an explicit database
 * transaction (`BEGIN ... COMMIT/ROLLBACK`) with `SET LOCAL` (`set_config(..., true)`)
 * so pooled connections never leak `app.actor_id`, `app.unit_ids`, `app.scope` or `app.link_scope`.
 */
final class RlsContext
{
    public const SYSTEM_ACTOR_ID = '00000000-0000-7000-8000-000000000001';
    public const ROOT_UNIT_ID = '00000000-0000-7000-8000-000000000010';

    /** Creator-ownership scope (ADR-0009, RLS-030): the actor sees/changes only links they created (owner accounts excepted in SQL). */
    public const LINK_SCOPE_OWN = 'own';
    /** Explicit, greppable opt-out of the creator-ownership scope. Use {@see withAllLinks()} and justify it in a comment. */
    public const LINK_SCOPE_ALL = 'all';

    /** Resolved link scope: `own` for every real-user actor unless opted out, `all` for the system actor only. */
    public readonly string $linkScope;

    public function __construct(
        public readonly string $actorId,
        /** @var list<string> */
        public readonly array $unitIds = [],
        public readonly string $scope = 'unit',
        public readonly ?string $requestId = null,
        ?string $linkScope = null,
    ) {
        if (!UuidV7::isValid($this->actorId)) {
            throw new RuntimeException('RLS_CONTEXT_INVALID_ACTOR: actorId must be a valid UUID.');
        }
        foreach ($this->unitIds as $unitId) {
            if (!UuidV7::isValid($unitId)) {
                throw new RuntimeException(sprintf('RLS_CONTEXT_INVALID_UNIT: "%s" is not a valid UUID.', $unitId));
            }
        }
        if (!in_array($this->scope, ['unit', 'global', 'self'], true)) {
            throw new RuntimeException(sprintf('RLS_CONTEXT_INVALID_SCOPE: "%s" is not valid.', $this->scope));
        }
        // Fail closed: only the system actor defaults to 'all'; every real user defaults to 'own'.
        $linkScope ??= $this->actorId === self::SYSTEM_ACTOR_ID ? self::LINK_SCOPE_ALL : self::LINK_SCOPE_OWN;
        if (!in_array($linkScope, [self::LINK_SCOPE_OWN, self::LINK_SCOPE_ALL], true)) {
            throw new RuntimeException(sprintf('RLS_CONTEXT_INVALID_LINK_SCOPE: "%s" is not valid.', $linkScope));
        }
        $this->linkScope = $linkScope;
    }

    /**
     * Immutable copy of this context that does NOT restrict `shortlink.links` and its child tables to the
     * actor's own links (`app.link_scope = 'all'`). Greppable on purpose: every call site must carry a
     * `// RLS link scope: all because <reason>` comment (review queue, abuse triage, audit, system checks).
     * Owner accounts never need it (the SQL owner predicate lets them through). Never use it to serve a
     * plain "my links" screen.
     */
    public function withAllLinks(): self
    {
        return new self($this->actorId, $this->unitIds, $this->scope, $this->requestId, self::LINK_SCOPE_ALL);
    }

    public function restrictsToOwnLinks(): bool
    {
        return $this->linkScope === self::LINK_SCOPE_OWN;
    }

    public static function systemGlobal(?string $actorId = null): self
    {
        return new self(
            actorId: $actorId ?? self::SYSTEM_ACTOR_ID,
            unitIds: [self::ROOT_UNIT_ID],
            scope: 'global',
            requestId: UuidV7::generate()
        );
    }

    public static function forActor(
        string $actorId,
        array $unitIds,
        bool $isGlobal = false,
        ?string $requestId = null
    ): self {
        return new self(
            actorId: $actorId,
            unitIds: array_values(array_unique($unitIds)),
            scope: $isGlobal ? 'global' : 'unit',
            requestId: $requestId ?? UuidV7::generate()
        );
    }

    /**
     * Executes `$callback(PDO $pdo)` inside an explicit PostgreSQL transaction with
     * transaction-local `app.actor_id`, `app.unit_ids` (optionally expanded via `unit_closure`),
     * and `app.scope`. Automatically commits on success and rolls back on exception.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public function run(callable $callback, ?PDO $pdo = null, bool $expandDescendants = false): mixed
    {
        $db = $pdo ?? PostgreSql::app();
        $ownsTx = !$db->inTransaction();

        if ($ownsTx) {
            $db->beginTransaction();
        }

        // A nested run() (the caller already holds a transaction, e.g. AuthorizationPipeline::evaluate inside a
        // service) must not leave its link scope behind: an inner 'own' would silently narrow an outer
        // reviewer ('all') context for the rest of the transaction, and an inner 'all' would widen an outer
        // 'own' one. Only app.link_scope is restored; the pre-existing actor/scope/unit settings keep their behaviour.
        $outerLinkScope = null;
        if (!$ownsTx) {
            $outerLinkScope = (string) $db->query("SELECT coalesce(current_setting('app.link_scope', true), '')")->fetchColumn();
        }

        try {
            $this->applyLocalSettings($db, $expandDescendants);
            $result = $callback($db);
            if ($ownsTx && $db->inTransaction()) {
                $db->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownsTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        } finally {
            if ($outerLinkScope !== null) {
                try {
                    $db->prepare("SELECT set_config('app.link_scope', :v, true)")->execute([':v' => $outerLinkScope]);
                } catch (Throwable) {
                    // transaction already aborted: the outer caller is rolling back anyway
                }
            }
        }
    }

    public function applyLocalSettings(PDO $db, bool $expandDescendants = false): void
    {
        if (!$db->inTransaction()) {
            throw new RuntimeException('RLS_CONTEXT_REQUIRES_TRANSACTION: set_config(..., true) requires an active transaction.');
        }

        $stmt = $db->prepare(
            "SELECT set_config('app.actor_id', :actor_id, true),
                    set_config('app.scope', :scope, true),
                    set_config('app.unit_ids', :unit_ids, true),
                    set_config('app.link_scope', :link_scope, true)"
        );

        $unitCsv = implode(',', $this->unitIds);
        $stmt->execute([
            ':actor_id' => $this->actorId,
            ':scope' => $this->scope,
            ':unit_ids' => $unitCsv,
            ':link_scope' => $this->linkScope,
        ]);

        if ($expandDescendants && $this->unitIds !== []) {
            $placeholders = implode(',', array_fill(0, count($this->unitIds), '?'));
            $closureStmt = $db->prepare(
                "SELECT DISTINCT descendant_id::text
                 FROM shortlink.unit_closure
                 WHERE ancestor_id IN ($placeholders)"
            );
            $closureStmt->execute(array_values($this->unitIds));
            /** @var list<string> $expanded */
            $expanded = $closureStmt->fetchAll(PDO::FETCH_COLUMN);
            $merged = array_values(array_unique(array_merge($this->unitIds, $expanded)));
            $updateUnits = $db->prepare("SELECT set_config('app.unit_ids', :unit_ids, true)");
            $updateUnits->execute([':unit_ids' => implode(',', $merged)]);
        }
    }
}

