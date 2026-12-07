<?php

declare(strict_types=1);

/*
 * Menyiapkan skema + katalog dasar pada database uji PostgreSQL TERISOLASI (DB_DATABASE) lalu mengosongkan data.
 * Hanya untuk alur tangkap layar; menolak jalan bila APP_ENV=production atau nama database bukan *_capture.
 */
require dirname(__DIR__, 2) . '/bootstrap/autoload.php';

use App\Database\Migrator;

$db = (string) (getenv('DB_DATABASE') ?: '');
if ((getenv('APP_ENV') ?: '') === 'production' || !str_ends_with($db, '_capture')) {
    fwrite(STDERR, "Ditolak: DB_DATABASE harus berakhiran _capture dan APP_ENV bukan production.\n");
    exit(2);
}
Migrator::migrateAndSeed();
Migrator::resetAllData();
echo "    skema dan katalog siap pada database {$db}\n";
