<?php

declare(strict_types=1);

/*
 * Router untuk `php -S` pada alur tangkap layar lokal: semua permintaan masuk ke public/index.php,
 * sama seperti aturan rewrite web server produksi (instalasi di akar domain, base path kosong). Aset statis tetap disajikan oleh Kernel.
 */
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__, 2) . '/public/index.php';
