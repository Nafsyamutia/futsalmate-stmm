<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

require_login('../');
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'source' => 'none', 'results' => []]);
    exit;
}

$results = [];
$source = 'nominatim';

// 1. Coba Google Maps Places / Geocoding API dengan GOOGLE_MAPS_API_KEY
if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY !== '' && function_exists('curl_init')) {
    $queryFull = $q . ' Yogyakarta';
    $gUrl = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode($queryFull)
        . '&region=id&language=id&key=' . urlencode(GOOGLE_MAPS_API_KEY);

    $ch = curl_init($gUrl);
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp !== false && $httpCode >= 200 && $httpCode < 300) {
            $data = json_decode($resp, true);
            if (($data['status'] ?? '') === 'OK' && !empty($data['results'])) {
                $source = 'google_maps_api';
                foreach (array_slice($data['results'], 0, 5) as $item) {
                    $loc = $item['geometry']['location'] ?? null;
                    if (!$loc) {
                        continue;
                    }
                    $formatted = (string)($item['formatted_address'] ?? $q);
                    $parts = explode(',', $formatted);
                    $results[] = [
                        'name'         => trim($parts[0]) ?: $q,
                        'display_name' => $formatted,
                        'lat'          => (float)$loc['lat'],
                        'lng'          => (float)$loc['lng'],
                    ];
                }
            }
        }
    }
}

// 2. Fallback otomatis ke OpenStreetMap Nominatim jika Google Geocoding tidak tersedia/offline
if (empty($results) && function_exists('curl_init')) {
    $nUrl = 'https://nominatim.openstreetmap.org/search?format=json&q=' . urlencode($q . ' Yogyakarta') . '&limit=5';
    $ch = curl_init($nUrl);
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'FutsalMateSTMM/1.0',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        if ($resp !== false) {
            $data = json_decode($resp, true);
            if (is_array($data)) {
                foreach ($data as $item) {
                    $display = (string)($item['display_name'] ?? '');
                    $parts = explode(',', $display);
                    $results[] = [
                        'name'         => trim($parts[0]) ?: $q,
                        'display_name' => $display,
                        'lat'          => (float)($item['lat'] ?? 0),
                        'lng'          => (float)($item['lon'] ?? 0),
                    ];
                }
            }
        }
    }
}

echo json_encode([
    'ok'      => true,
    'source'  => $source,
    'results' => $results,
], JSON_UNESCAPED_UNICODE);
