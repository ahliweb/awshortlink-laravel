<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap/autoload.php';

use App\Database\Migrator;
use App\Support\Branding;
use App\Support\PostgreSql;
use App\Support\UuidV7;

$pdo = PostgreSql::migrator();
echo "==> [1/2] Menyinkronkan unit organisasi contoh ke PostgreSQL...\n";

$units = [
    // Root organisation (code and name come from BRAND_ROOT_UNIT_CODE / BRAND_ORG_NAME)
    [
        'id' => Migrator::UNIT_ROOT,
        'parent_id' => null,
        'code' => Branding::rootUnitCode(),
        'name' => Branding::orgName(),
    ],
];
foreach ([
    [Migrator::UNIT_HQ, 'KANTOR_PUSAT', 'Kantor Pusat'],
    [Migrator::UNIT_DIV_MARKETING, 'DIV_PEMASARAN', 'Divisi Pemasaran'],
    [Migrator::UNIT_DIV_TECHNOLOGY, 'DIV_TEKNOLOGI', 'Divisi Teknologi'],
    [Migrator::UNIT_DIV_CUSTOMER_SERVICE, 'DIV_LAYANAN', 'Divisi Layanan Pelanggan'],
    [Migrator::UNIT_BRANCH_NORTH, 'CABANG_UTARA', 'Cabang Utara'],
    [Migrator::UNIT_BRANCH_SOUTH, 'CABANG_SELATAN', 'Cabang Selatan'],
    [Migrator::UNIT_BRANCH_EAST, 'CABANG_TIMUR', 'Cabang Timur'],
] as [$unitId, $unitCode, $unitName]) {
    $units[] = ['id' => $unitId, 'parent_id' => Migrator::UNIT_ROOT, 'code' => $unitCode, 'name' => $unitName];
}
// Extra example units beyond the baseline seed (deterministic ids so reruns are idempotent). Edit freely.
foreach ([
    ['EXAMPLE_BRANCH_WEST', 'Cabang Barat'],
    ['EXAMPLE_BRANCH_CENTRAL', 'Cabang Tengah'],
    ['EXAMPLE_PARTNER_PROGRAM', 'Program Mitra'],
] as [$unitCode, $unitName]) {
    $units[] = [
        'id' => UuidV7::deterministic('example_unit:' . $unitCode),
        'parent_id' => Migrator::UNIT_ROOT,
        'code' => $unitCode,
        'name' => $unitName,
    ];
}

$pdo->beginTransaction();
try {
    $hasOwnerRole = (bool) $pdo->query("SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner' AND pg_has_role(current_user, rolname, 'MEMBER')")->fetchColumn();
    if ($hasOwnerRole) {
        $pdo->exec('SET LOCAL ROLE awshortlink_owner');
    }
    // Single-user hosting: the connection user owns the tables and FORCE RLS applies to it; this operator script
    // enables the explicit maintenance path for this transaction only (ADR-0011, #99).
    $pdo->query("SELECT set_config('app.rls_maintenance', 'on', true)")->fetchAll();

    $stUnit = $pdo->prepare("
        INSERT INTO shortlink.units (id, parent_id, code, name, status)
        VALUES (:id, :parent_id, :code, :name, 'active')
        ON CONFLICT (id) DO UPDATE
        SET code = EXCLUDED.code, name = EXCLUDED.name, parent_id = EXCLUDED.parent_id
    ");

    $stClosure = $pdo->prepare("
        INSERT INTO shortlink.unit_closure (ancestor_id, descendant_id, depth)
        VALUES (:a, :d, :depth)
        ON CONFLICT (ancestor_id, descendant_id) DO UPDATE SET depth = EXCLUDED.depth
    ");

    foreach ($units as $u) {
        $stUnit->execute([
            ':id' => $u['id'],
            ':parent_id' => $u['parent_id'],
            ':code' => $u['code'],
            ':name' => $u['name'],
        ]);

        // Self closure
        $stClosure->execute([':a' => $u['id'], ':d' => $u['id'], ':depth' => 0]);

        // Parent closure
        if ($u['parent_id'] !== null) {
            $stClosure->execute([':a' => $u['parent_id'], ':d' => $u['id'], ':depth' => 1]);
        }
        echo "  [+] Terdaftar: {$u['code']} — {$u['name']}\n";
    }

    $pdo->commit();
    echo "==> [2/2] Sukses! Seluruh " . count($units) . " unit organisasi berhasil didaftarkan ke pohon closure table.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "==> Gagal: " . $e->getMessage() . "\n";
    exit(1);
}
