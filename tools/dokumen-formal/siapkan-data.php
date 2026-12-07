<?php

declare(strict_types=1);

/*
 * Mengisi database uji terisolasi dengan data SINTETIS untuk tangkap layar panduan, SOP, dan video.
 *
 * - Pengguna fiktif ("... (contoh)", surel example.org); kata sandi acak per-jalan dari CAPTURE_PW (tidak disimpan).
 * - Tautan berslug promosi layanan generik, dibuat lewat Kernel (jalur aplikasi sungguhan), bukan SQL langsung,
 *   supaya audit, versi, dan antrean persetujuan terbentuk seperti di aplikasi.
 * - Kunjungan: baris statistik harian dan log akses dengan alamat IP rentang dokumentasi (TEST-NET, RFC 5737).
 * - Laporan penyalahgunaan: dikirim lewat rute publik /buka/laporan.
 * Menolak jalan bila APP_ENV=production atau database bukan *_capture. Tidak mencetak kata sandi atau rahasia.
 */
require dirname(__DIR__, 2) . '/bootstrap/autoload.php';

use App\Database\Migrator;
use App\Http\Kernel;
use App\Support\PostgreSql;
use App\Support\UuidV7;

$dbName = (string) (getenv('DB_DATABASE') ?: '');
if ((getenv('APP_ENV') ?: '') === 'production' || !str_ends_with($dbName, '_capture')) {
    fwrite(STDERR, "Ditolak: DB_DATABASE harus berakhiran _capture dan APP_ENV bukan production.\n");
    exit(2);
}
$pw = (string) (getenv('CAPTURE_PW') ?: '');
if (strlen($pw) < 16) {
    fwrite(STDERR, "CAPTURE_PW (kata sandi acak untuk pengguna sintetis) wajib diisi, minimal 16 karakter.\n");
    exit(2);
}

$mig = PostgreSql::migrator();
$mig->exec('SET ROLE awshortlink_owner');
// Rahasia TOTP demo non-produksi disalin dari akun demo pemilik platform (sumbernya Migrator), tidak diketik ulang di sini.
$demoSecret = (string) $mig->query(
    "SELECT mfa_secret_encrypted FROM shortlink.users WHERE id = '" . Migrator::USER_PLATFORM_OWNER . "'"
)->fetchColumn();
if ($demoSecret === '') {
    fwrite(STDERR, "Akun demo pemilik platform tidak punya rahasia MFA (APP_ENV=production?).\n");
    exit(2);
}

// ---------------------------------------------------------------------------------------------------------
// 1. Pengguna sintetis dan penetapan peran
// ---------------------------------------------------------------------------------------------------------
$users = [
    'petugas' => ['Petugas Pemasaran (contoh)', 'petugas.pemasaran@example.org', 'unit_admin', Migrator::UNIT_ROOT],
    'petugas2' => ['Petugas Cabang (contoh)', 'petugas.cabang@example.org', 'unit_admin', Migrator::UNIT_ROOT],
    'admin' => ['Admin Utama (contoh)', 'admin.utama@example.org', 'org_admin', Migrator::UNIT_ROOT],
    'auditor' => ['Auditor Internal (contoh)', 'auditor.internal@example.org', 'auditor', Migrator::UNIT_ROOT],
    'analis' => ['Analis Statistik (contoh)', 'analis.statistik@example.org', 'analyst', Migrator::UNIT_ROOT],
];
$ids = [];
$insUser = $mig->prepare(
    "INSERT INTO shortlink.users (id, name, email, password_hash, mfa_secret_encrypted, mfa_enrolled_at, status, is_protected_owner)
     VALUES (:id, :name, :email, :pw, :mfa, now(), 'active', false)"
);
$roleId = static function (string $key) use ($mig): string {
    $st = $mig->prepare('SELECT id FROM shortlink.roles WHERE key = :k');
    $st->execute([':k' => $key]);
    return (string) $st->fetchColumn();
};
$assign = $mig->prepare(
    "INSERT INTO shortlink.user_role_assignments
        (id, user_id, role_id, scope_type, unit_id, valid_from, granted_by, approved_by, reason)
     VALUES (:id, :user, :role, 'unit_descendants', :unit, :from, :granted, :approved, 'Data sintetis tangkap layar')"
);
$member = $mig->prepare(
    "INSERT INTO shortlink.user_unit_memberships (id, user_id, unit_id, valid_from)
     VALUES (:id, :user, :unit, :from) ON CONFLICT DO NOTHING"
);
$hash = password_hash($pw, PASSWORD_BCRYPT);
foreach ($users as $k => [$name, $email, $role, $unit]) {
    $ids[$k] = UuidV7::generate();
    $insUser->execute([':id' => $ids[$k], ':name' => $name, ':email' => $email, ':pw' => $hash, ':mfa' => $demoSecret]);
    $assign->execute([
        ':id' => UuidV7::generate(), ':user' => $ids[$k], ':role' => $roleId($role), ':unit' => $unit,
        ':from' => gmdate('Y-m-d H:i:sP', time() - 86400 * 30),
        ':granted' => Migrator::USER_PLATFORM_OWNER, ':approved' => Migrator::USER_SECURITY_APPROVER,
    ]);
    try {
        $member->execute([':id' => UuidV7::generate(), ':user' => $ids[$k], ':unit' => $unit, ':from' => gmdate('Y-m-d H:i:sP', time() - 86400 * 30)]);
    } catch (Throwable) {
        // tabel keanggotaan opsional untuk tampilan; abaikan bila skemanya berbeda
    }
}
// Akun demo bawaan mendapat peran penyetuju independen agar antrean persetujuan dapat diperagakan.
echo "    pengguna sintetis: " . count($users) . "\n";

// ---------------------------------------------------------------------------------------------------------
// 2. Tautan lewat jalur aplikasi (Kernel)
// ---------------------------------------------------------------------------------------------------------
$h = static fn (string $actor): array => ['X-Actor-Id' => $actor, 'Accept' => 'text/html'];
$post = static fn (string $actor, string $path, array $body): array => Kernel::handle('POST', $path, $h($actor), [], $body);
$loc = static fn (array $r): string => (string) ($r['headers']['Location'] ?? '');
$wib = static fn (int $days): string => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify("+{$days} days")->format('Y-m-d');
$create = static function (string $actor, string $slug, string $title, string $url, bool $publish = true, string $expires = '') use ($post, $loc): void {
    $r = $post($actor, '/buka/admin/links/create', [
        'title' => $title, 'destination_url' => $url, 'slug_mode' => 'manual', 'manual_slug' => $slug,
        'publish_now' => $publish ? '1' : '', 'visibility' => 'public', 'expires_on' => $expires,
    ]);
    if (str_contains($loc($r), 'err')) {
        fwrite(STDERR, "Gagal membuat {$slug}: " . $loc($r) . "\n");
        exit(1);
    }
};
$base = 'https://ahliweb.com/';
$domainRendah = [
    ['promo-layanan', 'Promo Layanan Terbaru', $base . 'promo/layanan-terbaru'],
    ['katalog-produk', 'Katalog Produk dan Layanan', $base . 'katalog/produk'],
    ['panduan-pelanggan', 'Panduan Pelanggan Baru', $base . 'panduan/pelanggan-baru'],
    ['tips-keamanan', 'Tips Keamanan Akun Pelanggan', $base . 'panduan/keamanan-akun'],
    ['kampanye-musim-ini', 'Kampanye Layanan Musim Ini', $base . 'promo/kampanye'],
    ['jadwal-webinar', 'Jadwal Webinar Bulan Ini', $base . 'acara/jadwal-webinar'],
];
foreach ($domainRendah as [$slug, $title, $url]) {
    $create($ids['petugas'], $slug, $title, $url);
}
$create($ids['petugas2'], 'cabang-utara-info', 'Informasi Layanan Cabang Utara', $base . 'cabang/utara');
$create($ids['petugas'], 'draf-lomba-foto', 'Draf Lomba Foto Pelanggan', $base . 'promo/lomba-foto', false);

// Antrean persetujuan: risiko sedang dan tinggi menunggu peninjau independen.
$create($ids['petugas'], 'survei-pelanggan', 'Survei Kepuasan Pelanggan', 'https://portal.example.go.id/survei-pelanggan');
$create($ids['petugas'], 'kuis-layanan', 'Kuis Edukasi Layanan Pelanggan', 'https://www.example.com/kuis-layanan');
$create($ids['petugas2'], 'formulir-kegiatan', 'Formulir Pendaftaran Kegiatan Cabang', 'https://portal.example.go.id/formulir-kegiatan', true, $wib(30));
$create($ids['admin'], 'unduh-materi-promo', 'Unduh Materi Promosi', 'https://portal.example.go.id/materi-promo');

// Satu tautan berisiko sedang yang sudah disetujui peninjau independen (muncul sebagai aktif dengan masa berlaku).
$create($ids['petugas'], 'registrasi-webinar', 'Registrasi Webinar Layanan Pelanggan', 'https://portal.example.go.id/webinar-layanan', true, $wib(21));
$st = $mig->prepare("SELECT id FROM shortlink.links WHERE slug_normalized = 'registrasi-webinar'");
$st->execute();
$webinarId = (string) $st->fetchColumn();
$r = $post(Migrator::USER_SECURITY_APPROVER, '/buka/admin/approvals/approve', ['link_id' => $webinarId]);
if (!str_contains($loc($r), 'msg=approved')) {
    fwrite(STDERR, 'Persetujuan contoh gagal: ' . $loc($r) . "\n");
    exit(1);
}
echo "    tautan dibuat lewat aplikasi\n";

// ---------------------------------------------------------------------------------------------------------
// 3. Kunjungan sintetis (statistik harian 14 hari + log akses). Deterministik: tanpa acak.
// ---------------------------------------------------------------------------------------------------------
$links = $mig->query("SELECT id, unit_id, slug_normalized FROM shortlink.links WHERE status = 'active' ORDER BY slug_normalized")->fetchAll(PDO::FETCH_ASSOC);
$bobot = ['promo-layanan' => 9, 'katalog-produk' => 8, 'panduan-pelanggan' => 6, 'tips-keamanan' => 5, 'kampanye-musim-ini' => 4, 'jadwal-webinar' => 7, 'cabang-utara-info' => 3, 'registrasi-webinar' => 2];
$insStat = $mig->prepare(
    "INSERT INTO shortlink.link_daily_stats (link_id, unit_id, date_utc, channel_code, valid_clicks, suspected_bot, rejected)
     VALUES (:l, :u, :d, :c, :v, :b, 0) ON CONFLICT (link_id, date_utc, channel_code) DO NOTHING"
);
$insLog = $mig->prepare(
    "INSERT INTO shortlink.link_access_logs (id, link_id, occurred_at, ip_address, country, city, region, latitude, longitude,
        os, browser, device_type, device_model, user_agent, referer, is_bot, screen_resolution, location_source)
     VALUES (:id, :l, :t, :ip, 'Indonesia', :city, 'DKI Jakarta', :lat, :lon, :os, :br, :dt, :dm, :ua, :ref, :bot, :scr, 'edge')"
);
$profil = [
    ['Android 14', 'Google Chrome 130.0', 'Mobile', 'Ponsel Android (contoh)', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36', 'https://wa.me/', false, '412x915', 'Jakarta Selatan', -6.2615, 106.8106],
    ['iOS 17.5', 'Mobile Safari 17.5', 'Mobile', 'iPhone (contoh)', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Version/17.5 Mobile Safari/604.1', 'https://ahliweb.com/', false, '390x844', 'Jakarta Selatan', -6.2615, 106.8106],
    ['Windows 10 / 11', 'Google Chrome 130.0', 'Desktop', 'Komputer Windows (contoh)', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36', 'Langsung / Direct', false, '1920x1080', 'Jakarta Barat', -6.1683, 106.7589],
    ['Android 13', 'WhatsApp WebView', 'Mobile', 'Ponsel Android (contoh)', 'Mozilla/5.0 (Linux; Android 13; wv) AppleWebKit/537.36 Version/4.0 Chrome/128.0 Mobile Safari/537.36 WhatsApp/2.24', 'https://wa.me/', false, '393x851', 'Jakarta Utara', -6.1384, 106.8639],
    ['Android 10', 'Googlebot Smartphone', 'Bot', 'Perayap mesin pencari (contoh)', 'Mozilla/5.0 (Linux; Android 6.0.1) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36 (compatible; Googlebot/2.1)', 'https://www.google.com/', true, null, 'Jakarta', -6.2088, 106.8456],
];
$total = 0;
foreach ($links as $li => $l) {
    $w = $bobot[$l['slug_normalized']] ?? 2;
    for ($d = 0; $d < 14; $d++) {
        $v = max(0, ($w * 3) + (($d * 7 + $li * 5) % 9) - 4 + ($d < 7 ? 3 : 0));
        $b = (int) floor($v / 12);
        $day = gmdate('Y-m-d', time() - 86400 * $d);
        $insStat->execute([':l' => $l['id'], ':u' => $l['unit_id'], ':d' => $day, ':c' => '', ':v' => $v, ':b' => $b]);
        if ($d < 3 && $w >= 5) {
            $insStat->execute([':l' => $l['id'], ':u' => $l['unit_id'], ':d' => $day, ':c' => 'whatsapp', ':v' => intdiv($v, 3), ':b' => 0]);
        }
    }
    $n = $w >= 5 ? 12 : 4;
    for ($i = 0; $i < $n; $i++) {
        $p = $profil[($i + $li) % count($profil)];
        $insLog->execute([
            ':id' => UuidV7::generate(), ':l' => $l['id'],
            ':t' => gmdate('Y-m-d H:i:sP', time() - 600 - $i * 5400 - $li * 700),
            ':ip' => '203.0.113.' . (10 + (($i * 13 + $li * 7) % 200)), ':city' => $p[8], ':lat' => $p[9], ':lon' => $p[10],
            ':os' => $p[0], ':br' => $p[1], ':dt' => $p[2], ':dm' => $p[3], ':ua' => $p[4], ':ref' => $p[5],
            ':bot' => $p[6] ? 'true' : 'false', ':scr' => $p[7],
        ]);
        $total++;
    }
}
echo "    statistik harian dan {$total} log akses sintetis\n";

// ---------------------------------------------------------------------------------------------------------
// 4. Laporan penyalahgunaan lewat rute publik
// ---------------------------------------------------------------------------------------------------------
$laporan = [
    ['promo-layanan', 'deadlink', 'Tautan membuka halaman yang tidak ditemukan (contoh laporan sintetis).', 'warga.contoh@example.org'],
    ['survei-layanan', 'inaccurate_target', 'Judul tautan tidak sesuai dengan isi halaman tujuan (contoh laporan sintetis).', null],
    ['tautan-tidak-dikenal', 'phishing', 'Pesan berantai membawa tautan mencurigakan dengan nama organisasi (contoh laporan sintetis).', 'pelapor.contoh@example.org'],
];
foreach ($laporan as [$slug, $cat, $desc, $contact]) {
    $r = Kernel::handle('POST', '/buka/laporan', [], [], [
        'slug_reported' => $slug, 'category' => $cat, 'description' => $desc, 'reporter_contact' => $contact ?? '',
    ]);
    if ($r['status'] !== 201) {
        fwrite(STDERR, "Laporan contoh gagal ({$r['status']}): " . substr($r['body'], 0, 200) . "\n");
        exit(1);
    }
}
echo "    laporan penyalahgunaan: " . count($laporan) . "\n";

// ---------------------------------------------------------------------------------------------------------
// 5. Permintaan peran sensitif tertunda dan kunci API (v1.5.7), lewat jalur aplikasi
// ---------------------------------------------------------------------------------------------------------
// Pemilik platform meminta peran sensitif (org_admin) untuk analis; peran sensitif tidak langsung berlaku, jadi
// terbentuk satu permintaan "menunggu" yang diputuskan pihak kedua (antrean di layar Peran).
$r = $post(Migrator::USER_PLATFORM_OWNER, '/buka/admin/users/edit', [
    'user_id' => $ids['analis'], 'name' => 'Analis Statistik (contoh)', 'status' => 'active', 'role_key' => 'org_admin',
]);
echo "    permintaan peran sensitif tertunda: " . $r['status'] . ' ' . $loc($r) . "\n";
// Satu kunci API milik admin utama agar kolom Pemilik pada daftar tampak berbeda dari kunci milik pemilik platform.
$r = $post($ids['admin'], '/buka/admin/settings/api-keys/create', ['name' => 'Integrasi Sistem CRM (contoh)', 'valid_days' => '90']);
echo "    kunci API milik admin: " . $r['status'] . ' ' . ($loc($r) !== '' ? $loc($r) : 'tampil sekali') . "\n";
echo "==> Data sintetis siap.\n";
