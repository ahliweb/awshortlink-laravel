<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap/autoload.php';

use App\Domain\AccessControl\Database\RlsContext;
use App\Support\PostgreSql;
use App\Support\UuidV7;

echo "==> [1/3] Menyiapkan koneksi database & konteks RLS...\n";

$db = PostgreSql::connection();
$rls = RlsContext::systemGlobal();

$rls->run(static function (PDO $tx): void {
    // 1. Ambil data tautan aktif
    $stLinks = $tx->query("SELECT id, slug_normalized, title FROM shortlink.links WHERE status = 'active' ORDER BY slug_normalized");
    $links = $stLinks->fetchAll(PDO::FETCH_ASSOC);

    echo "    Ditemukan " . count($links) . " tautan aktif.\n";

    $seedProfiles = [
        [
            'ip' => '203.0.113.21',
            'city' => 'Jakarta Selatan',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.261500,
            'lon' => 106.810600,
            'os' => 'Android 14',
            'browser' => 'Google Chrome 130.0',
            'device_type' => 'Mobile',
            'device_model' => 'Samsung Galaxy A55 5G',
            'referer' => 'https://wa.me/',
            'ua' => 'Mozilla/5.0 (Linux; Android 14; SM-A556B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.6723.102 Mobile Safari/537.36',
            'is_bot' => false,
            'time_offset' => 180, // 3 minutes ago
        ],
        [
            'ip' => '203.0.113.22',
            'city' => 'Jakarta Selatan',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.261500,
            'lon' => 106.810600,
            'os' => 'iOS 17.5',
            'browser' => 'Mobile Safari 17.5',
            'device_type' => 'Mobile',
            'device_model' => 'Apple iPhone 15 Pro',
            'referer' => 'https://ahliweb.com/',
            'ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
            'is_bot' => false,
            'time_offset' => 1250, // 20 minutes ago
        ],
        [
            'ip' => '203.0.113.23',
            'city' => 'Jakarta Barat',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.168300,
            'lon' => 106.758900,
            'os' => 'Windows 11',
            'browser' => 'Google Chrome 130.0',
            'device_type' => 'Desktop',
            'device_model' => 'PC / Laptop Windows',
            'referer' => 'Langsung / Direct',
            'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36',
            'is_bot' => false,
            'time_offset' => 3600, // 1 hour ago
        ],
        [
            'ip' => '198.51.100.24',
            'city' => 'Bandung',
            'country' => 'Indonesia',
            'region' => 'Jawa Barat',
            'lat' => -6.917500,
            'lon' => 107.619100,
            'os' => 'Android 13',
            'browser' => 'WhatsApp WebView',
            'device_type' => 'Mobile',
            'device_model' => 'Xiaomi Redmi Note 13',
            'referer' => 'https://wa.me/',
            'ua' => 'Mozilla/5.0 (Linux; Android 13; 2312DRA50G Build/TP1A.220624.014; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/128.0.6613.14 Mobile Safari/537.36 WhatsApp/2.24.21.79',
            'is_bot' => false,
            'time_offset' => 7200, // 2 hours ago
        ],
        [
            'ip' => '66.249.66.1',
            'city' => 'Jakarta',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.208800,
            'lon' => 106.845600,
            'os' => 'Android 10',
            'browser' => 'Googlebot Smartphone',
            'device_type' => 'Bot',
            'device_model' => 'Googlebot Crawler',
            'referer' => 'https://www.google.com/',
            'ua' => 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.6723.116 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'is_bot' => true,
            'time_offset' => 14400, // 4 hours ago
        ],
        [
            'ip' => '198.51.100.25',
            'city' => 'Jakarta Selatan',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.261500,
            'lon' => 106.810600,
            'os' => 'macOS Sonoma',
            'browser' => 'Safari 18.0',
            'device_type' => 'Desktop',
            'device_model' => 'Apple MacBook Pro',
            'referer' => 'Langsung / Direct',
            'ua' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
            'is_bot' => false,
            'time_offset' => 28800, // 8 hours ago
        ],
        [
            'ip' => '198.51.100.26',
            'city' => 'Jakarta Selatan',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.261500,
            'lon' => 106.810600,
            'os' => 'iPadOS 17.5',
            'browser' => 'Mobile Safari 17.5',
            'device_type' => 'Tablet',
            'device_model' => 'Apple iPad Air',
            'referer' => 'https://ahliweb.com/',
            'ua' => 'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
            'is_bot' => false,
            'time_offset' => 43200, // 12 hours ago
        ],
        [
            'ip' => '192.0.2.27',
            'city' => 'Jakarta Barat',
            'country' => 'Indonesia',
            'region' => 'DKI Jakarta',
            'lat' => -6.168300,
            'lon' => 106.758900,
            'os' => 'Android 14',
            'browser' => 'Google Chrome 130.0',
            'device_type' => 'Mobile',
            'device_model' => 'Samsung Galaxy S24 Ultra',
            'referer' => 'https://wa.me/',
            'ua' => 'Mozilla/5.0 (Linux; Android 14; SM-S928B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.6723.102 Mobile Safari/537.36',
            'is_bot' => false,
            'time_offset' => 86400, // 1 day ago
        ],
    ];

    echo "==> [2/3] Menyisipkan log akses telemetri awal per tautan...\n";

    $stInsert = $tx->prepare("
        INSERT INTO shortlink.link_access_logs (
            id, link_id, occurred_at, ip_address, country, city, region,
            latitude, longitude, os, browser, device_type, device_model,
            user_agent, referer, is_bot
        ) VALUES (
            :id, :link_id, :occurred_at, :ip, :country, :city, :region,
            :lat, :lon, :os, :browser, :device_type, :device_model,
            :ua, :referer, :is_bot
        )
    ");

    $totalInserted = 0;
    $baseTime = time();

    foreach ($links as $link) {
        $linkId = (string) $link['id'];
        $slug = (string) $link['slug_normalized'];

        // Cek apakah sudah ada log untuk tautan ini
        $stChk = $tx->prepare("SELECT count(*) FROM shortlink.link_access_logs WHERE link_id = :id");
        $stChk->execute([':id' => $linkId]);
        $currentCount = (int) $stChk->fetchColumn();

        if ($currentCount > 0) {
            echo "    Tautan /buka/{$slug} sudah memiliki {$currentCount} log. Lewati seeding.\n";
            continue;
        }

        echo "    Menyisipkan log akses untuk /buka/{$slug}...\n";
        foreach ($seedProfiles as $p) {
            $occurredAt = gmdate('Y-m-d H:i:sP', $baseTime - $p['time_offset']);
            $logId = UuidV7::generate();

            $stInsert->execute([
                ':id' => $logId,
                ':link_id' => $linkId,
                ':occurred_at' => $occurredAt,
                ':ip' => $p['ip'],
                ':country' => $p['country'],
                ':city' => $p['city'],
                ':region' => $p['region'],
                ':lat' => $p['lat'],
                ':lon' => $p['lon'],
                ':os' => $p['os'],
                ':browser' => $p['browser'],
                ':device_type' => $p['device_type'],
                ':device_model' => $p['device_model'],
                ':ua' => $p['ua'],
                ':referer' => $p['referer'],
                ':is_bot' => $p['is_bot'] ? 'true' : 'false',
            ]);
            $totalInserted++;
        }
    }

    echo "==> [3/3] Selesai. Total {$totalInserted} baris telemetri akses berhasil disisipkan.\n";
}, $db);
