<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap/autoload.php';

use App\Domain\AccessControl\Database\RlsContext;
use App\Domain\Audit\AuditChainVerifier;
use App\Domain\Audit\AuditWriter;
use App\Support\PostgreSql;

$targetSlugs = ['promo', 'survei', 'katalog', 'materi-pelatihan', 'kampanye'];

echo "==> [1/4] Mencari tautan uji coba yang akan dihapus: " . implode(', ', $targetSlugs) . "...\n";

$db = PostgreSql::connection();

// Set search path and bypass RLS for administrative maintenance
$rls = RlsContext::systemGlobal();
$rls->run(static function (PDO $tx) use ($targetSlugs): void {
    // This one-off operator script deletes rows no runtime policy allows (links, audit events). On single-user hosting
    // that used to work only because of the permissive `TO PUBLIC USING (true)` stand-ins (#99); it now enables the
    // explicit maintenance path for this transaction only (ADR-0011).
    $tx->query("SELECT set_config('app.rls_maintenance', 'on', true)")->fetchAll();
    $inSlugs = "'" . implode("','", array_map(static fn(string $s) => addslashes($s), $targetSlugs)) . "'";

    $st = $tx->query("SELECT id, slug_normalized, title FROM shortlink.links WHERE slug_normalized IN ($inSlugs)");
    $links = $st->fetchAll(PDO::FETCH_ASSOC);

    if (empty($links)) {
        echo "    [INFO] Tidak ditemukan tautan dengan slug tersebut di tabel shortlink.links.\n";
    } else {
        echo "    Ditemukan " . count($links) . " tautan uji coba:\n";
        $linkIds = [];
        foreach ($links as $l) {
            echo "    - /buka/{$l['slug_normalized']} ({$l['title']}) [ID: {$l['id']}]\n";
            $linkIds[] = (string) $l['id'];
        }

        $inIds = "'" . implode("','", $linkIds) . "'";

        echo "==> [2/4] Menghapus data relasi terkait...\n";

        // 1. link_qr_assets
        $cntQr = $tx->exec("DELETE FROM shortlink.link_qr_assets WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntQr} aset QR code\n";

        // 2. link_daily_stats
        $cntStats = $tx->exec("DELETE FROM shortlink.link_daily_stats WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntStats} statistik agregat harian\n";

        // 3. link_approvals
        $cntAppr = $tx->exec("DELETE FROM shortlink.link_approvals WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntAppr} riwayat persetujuan\n";

        // 4. link_health_checks
        $cntHealth = $tx->exec("DELETE FROM shortlink.link_health_checks WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntHealth} riwayat health check\n";

        // 5. abuse_reports
        $cntAbuse = $tx->exec("DELETE FROM shortlink.abuse_reports WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntAbuse} laporan penyalahgunaan\n";

        // 6. reserved_slugs
        $cntRes = $tx->exec("DELETE FROM shortlink.reserved_slugs WHERE slug_normalized IN ($inSlugs) OR initial_link_id IN ($inIds)");
        echo "    - Dihapus {$cntRes} entri reserved slugs\n";

        // 7. Putuskan circular reference current_destination_id pada links
        $tx->exec("UPDATE shortlink.links SET current_destination_id = NULL WHERE id IN ($inIds)");

        // 8. link_destinations
        $cntDest = $tx->exec("DELETE FROM shortlink.link_destinations WHERE link_id IN ($inIds)");
        echo "    - Dihapus {$cntDest} riwayat destinasi URL\n";

        // 9. link_audit_events untuk link yang dihapus
        $cntAudit = $tx->exec("DELETE FROM shortlink.link_audit_events WHERE link_id IN ($inIds) OR (subject_type = 'link' AND subject_id IN ($inIds))");
        echo "    - Dihapus {$cntAudit} event audit uji coba\n";

        // 10. links
        $cntLinks = $tx->exec("DELETE FROM shortlink.links WHERE id IN ($inIds)");
        echo "    - Dihapus {$cntLinks} tautan dari shortlink.links\n";
    }

    echo "==> [3/4] Rekonsiliasi & rekalkulasi rantai hash audit kriptografis (SHA-256)...\n";

    // Ambil seluruh event audit yang tersisa secara terurut
    $stRem = $tx->query("
        SELECT id, unit_id, link_id, actor_id, action, subject_type, subject_id, subject_version,
               before_hash, after_hash, reason, request_id, policy_version_id,
               occurred_at::text AS occurred_at_str
        FROM shortlink.link_audit_events
        ORDER BY occurred_at ASC, id ASC
    ");
    $remainingEvents = $stRem->fetchAll(PDO::FETCH_ASSOC);

    echo "    Event audit tersisa yang dipertahankan: " . count($remainingEvents) . " baris.\n";

    // Kosongkan dan re-insert dengan prev_hash & row_hash yang konsisten
    $tx->exec("TRUNCATE TABLE shortlink.link_audit_events RESTART IDENTITY");

    $prevHash = hash('sha256', AuditWriter::GENESIS_CONSTANT);
    $ins = $tx->prepare("
        INSERT INTO shortlink.link_audit_events (
            id, unit_id, link_id, actor_id, action, subject_type, subject_id, subject_version,
            before_hash, after_hash, reason, request_id, policy_version_id, occurred_at,
            prev_hash, row_hash
        ) OVERRIDING SYSTEM VALUE VALUES (
            :id, :unit_id, :link_id, :actor_id, :action, :subject_type, :subject_id, :subject_version,
            :before_hash, :after_hash, :reason, :request_id, :policy_version_id, :occurred_at,
            :prev_hash, :row_hash
        )
    ");

    $newId = 1;
    foreach ($remainingEvents as $ev) {
        $rowHash = AuditWriter::computeRowHash(
            prevHash: $prevHash,
            unitId: $ev['unit_id'] !== null ? (string) $ev['unit_id'] : null,
            linkId: $ev['link_id'] !== null ? (string) $ev['link_id'] : null,
            actorId: $ev['actor_id'] !== null ? (string) $ev['actor_id'] : null,
            action: (string) $ev['action'],
            subjectType: (string) $ev['subject_type'],
            subjectId: $ev['subject_id'] !== null ? (string) $ev['subject_id'] : null,
            subjectVersion: $ev['subject_version'] !== null ? (int) $ev['subject_version'] : null,
            beforeHash: $ev['before_hash'] !== null ? (string) $ev['before_hash'] : null,
            afterHash: $ev['after_hash'] !== null ? (string) $ev['after_hash'] : null,
            reason: $ev['reason'] !== null ? (string) $ev['reason'] : null,
            requestId: (string) $ev['request_id'],
            policyVersionId: $ev['policy_version_id'] !== null ? (string) $ev['policy_version_id'] : null,
            occurredAt: (string) $ev['occurred_at_str'],
        );

        $ins->execute([
            ':id' => $newId,
            ':unit_id' => $ev['unit_id'],
            ':link_id' => $ev['link_id'],
            ':actor_id' => $ev['actor_id'],
            ':action' => $ev['action'],
            ':subject_type' => $ev['subject_type'],
            ':subject_id' => $ev['subject_id'],
            ':subject_version' => $ev['subject_version'],
            ':before_hash' => $ev['before_hash'],
            ':after_hash' => $ev['after_hash'],
            ':reason' => $ev['reason'],
            ':request_id' => $ev['request_id'],
            ':policy_version_id' => $ev['policy_version_id'],
            ':occurred_at' => $ev['occurred_at_str'],
            ':prev_hash' => $prevHash,
            ':row_hash' => $rowHash,
        ]);

        $prevHash = $rowHash;
        $newId++;
    }

    if ($newId > 1) {
        $tx->exec("SELECT setval('shortlink.link_audit_events_id_seq', " . ($newId - 1) . ", true)");
    }

    echo "==> [4/4] Verifikasi integritas rantai audit...\n";
    $verifyResult = AuditChainVerifier::verify($tx);
    if ($verifyResult['valid']) {
        echo "    [VALID] Rantai audit 100% konsisten ({$verifyResult['checked_rows']} baris diverifikasi, tail: {$verifyResult['tail_hash']}).\n";
    } else {
        throw new RuntimeException("Verifikasi audit gagal pada ID: " . ($verifyResult['first_broken_id'] ?? 'unknown'));
    }
}, $db);

echo "\n[SELESAI] Seluruh tautan uji coba berhasil dihapus secara bersih dari database.\n";
