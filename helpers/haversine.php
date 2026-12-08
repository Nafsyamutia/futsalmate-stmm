<?php
declare(strict_types=1);

/**
 * Menghitung jarak antara dua koordinat GPS dalam meter menggunakan Formula Haversine.
 */
function calculate_haversine_meters(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371000.0; // meter
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);

    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($dLng / 2) * sin($dLng / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return round($earthRadius * $c, 2);
}

/**
 * Memetakan offset koordinat terhadap pusat GOR ke posisi persentase radar (10% - 90%).
 */
function radar_offset_percent(
    ?float $lat,
    ?float $lng,
    float $centerLat,
    float $centerLng,
    float $maxRadiusMeters = 150.0
): array {
    if ($lat === null || $lng === null) {
        return ['left' => 50.0, 'top' => 50.0];
    }

    $metersPerDegLat = 111320.0;
    $metersPerDegLng = 111320.0 * cos(deg2rad($centerLat));

    $dyMeters = ($lat - $centerLat) * $metersPerDegLat; // utara positif -> top lebih kecil
    $dxMeters = ($lng - $centerLng) * $metersPerDegLng; // timur positif -> left lebih besar

    $scale = 38.0 / max($maxRadiusMeters, 50.0);
    $left = 50.0 + ($dxMeters * $scale);
    $top  = 50.0 - ($dyMeters * $scale);

    return [
        'left' => round(max(10.0, min(90.0, $left)), 1),
        'top'  => round(max(12.0, min(88.0, $top)), 1),
    ];
}
