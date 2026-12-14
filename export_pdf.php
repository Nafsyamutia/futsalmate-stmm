<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

require_login();
$pdo = get_pdo();

$totalSesiSelesai = max(1, (int)$pdo->query("SELECT COUNT(*) FROM sesi_latihan WHERE status_sesi IN ('Selesai','Aktif')")->fetchColumn());

$rows = $pdo->query(
    "SELECT a.nim, a.nama_lengkap, a.prodi, a.semester, a.posisi, a.username_telegram,
            SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS jml_hadir,
            SUM(CASE WHEN p.status = 'Terlambat' THEN 1 ELSE 0 END) AS jml_telat,
            SUM(CASE WHEN p.status = 'Izin' AND p.status_verifikasi_izin = 'Disetujui' THEN 1 ELSE 0 END) AS jml_izin,
            SUM(CASE WHEN p.status = 'Tanpa_Keterangan' THEN 1 ELSE 0 END) AS jml_alpha,
            ROUND(AVG(CASE WHEN p.jarak_gps_meter IS NOT NULL AND p.jarak_gps_meter <= 100 THEN p.jarak_gps_meter END), 1) AS avg_gps
     FROM anggota a
     LEFT JOIN presensi p ON p.telegram_user_id = a.telegram_user_id
     WHERE a.role != 'Pelatih'
     GROUP BY a.telegram_user_id
     ORDER BY a.nama_lengkap ASC"
)->fetchAll();

/**
 * Sanitasi teks untuk font PDF standar Type1 (Helvetica / WinAnsi).
 */
function pdf_escape(string $text): string
{
    $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($converted === false) {
        $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
}

/**
 * Potong teks agar pas dengan lebar kolom.
 */
function pdf_clip(string $text, int $maxChars): string
{
    $text = trim($text);
    if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $maxChars) {
        return mb_substr($text, 0, max(1, $maxChars - 3), 'UTF-8') . '...';
    }
    if (strlen($text) > $maxChars) {
        return substr($text, 0, max(1, $maxChars - 3)) . '...';
    }
    return $text;
}

/**
 * Bangun dokumen PDF 1.4 A4 Landscape murni tanpa library eksternal.
 */
function build_rekap_pdf(array $rows, int $totalSesiSelesai): string
{
    $pageW = 841.89;
    $pageH = 595.28;
    $marginX = 28.0;
    $usableW = $pageW - ($marginX * 2); // 785.89 pt

    // Definisi kolom [label, width, maxChars]
    $cols = [
        ['No', 26.0, 4],
        ['NIM', 80.0, 14],
        ['Nama Lengkap', 142.0, 26],
        ['Program Studi', 158.0, 29],
        ['Posisi', 56.0, 10],
        ['H / T / I / A', 74.0, 15],
        ['Avg GPS', 56.0, 10],
        ['Hadir %', 58.0, 8],
        ['Status Turnamen', 135.89, 22],
    ];

    $rowsPerPage = 19;
    $chunks = array_chunk($rows, $rowsPerPage);
    if (empty($chunks)) {
        $chunks = [[]];
    }
    $totalPages = count($chunks);
    $printedAt = date('d/m/Y H:i') . ' WIB';

    $pageStreams = [];

    foreach ($chunks as $pIdx => $pageRows) {
        $stream = '';

        // Header Banner Navy
        $stream .= "0.043 0.098 0.173 rg\n";
        $stream .= sprintf("%.2F %.2F %.2F %.2F re f\n", $marginX, $pageH - 78.0, $usableW, 52.0);

        // Aksen Emerald di bagian kiri banner
        $stream .= "0.063 0.725 0.506 rg\n";
        $stream .= sprintf("%.2F %.2F %.2F %.2F re f\n", $marginX, $pageH - 78.0, 6.0, 52.0);

        // Judul & Subjudul
        $stream .= "BT /F2 14 Tf 1 1 1 rg " . sprintf("%.2F %.2F Td", $marginX + 16.0, $pageH - 46.0) . " (" . pdf_escape('FUTSALMATE STMM - REKAPITULASI PRESENSI UKM FUTSAL MMTC') . ") Tj ET\n";
        $stream .= "BT /F1 8.5 Tf 0.78 0.87 0.98 rg " . sprintf("%.2F %.2F Td", $marginX + 16.0, $pageH - 63.0)
            . " (" . pdf_escape('Sekolah Tinggi Multi Media "MMTC" Yogyakarta  |  Total Sesi: ' . $totalSesiSelesai . '  |  Dicetak: ' . $printedAt) . ") Tj ET\n";

        // Table Header Row
        $y = $pageH - 108.0;
        $headerH = 22.0;
        $stream .= "0.114 0.306 0.847 rg\n";
        $stream .= sprintf("%.2F %.2F %.2F %.2F re f\n", $marginX, $y, $usableW, $headerH);

        $x = $marginX;
        foreach ($cols as [$label, $w, $maxChars]) {
            $stream .= "BT /F2 8.5 Tf 1 1 1 rg " . sprintf("%.2F %.2F Td", $x + 5.0, $y + 7.5) . " (" . pdf_escape($label) . ") Tj ET\n";
            $x += $w;
        }

        // Data Rows
        $rowH = 21.0;
        foreach ($pageRows as $rIdx => $r) {
            $y -= $rowH;
            $no = ($pIdx * $rowsPerPage) + $rIdx + 1;

            $efektif = (float)$r['jml_hadir'] + (float)$r['jml_telat'] + ((float)$r['jml_izin'] * 0.75);
            $pct = min(100.0, round(($efektif / $totalSesiSelesai) * 100, 1));
            $eligible = ($pct >= 80.0 && (int)$r['jml_alpha'] <= 2);

            // Alternating Row Background
            if ($rIdx % 2 === 1) {
                $stream .= "0.945 0.965 0.988 rg\n";
            } else {
                $stream .= "1 1 1 rg\n";
            }
            $stream .= sprintf("%.2F %.2F %.2F %.2F re f\n", $marginX, $y, $usableW, $rowH);

            // Row Bottom Border
            $stream .= "0.85 0.89 0.94 RG 0.5 w\n";
            $stream .= sprintf("%.2F %.2F m %.2F %.2F l S\n", $marginX, $y, $marginX + $usableW, $y);

            $htia = (int)$r['jml_hadir'] . ' / ' . (int)$r['jml_telat'] . ' / ' . (int)$r['jml_izin'] . ' / ' . (int)$r['jml_alpha'];
            $avgGps = $r['avg_gps'] !== null ? number_format((float)$r['avg_gps'], 1) . ' m' : '-';
            $pctStr = number_format($pct, 1) . '%';
            $statusStr = $eligible ? 'ELIGIBLE TURNAMEN' : 'PERLU EVALUASI';

            $cells = [
                (string)$no,
                (string)$r['nim'],
                (string)$r['nama_lengkap'],
                (string)$r['prodi'],
                (string)$r['posisi'],
                $htia,
                $avgGps,
                $pctStr,
                $statusStr,
            ];

            $cx = $marginX;
            foreach ($cells as $cIdx => $val) {
                $maxC = $cols[$cIdx][2];
                $w = $cols[$cIdx][1];
                $clipped = pdf_clip($val, $maxC);

                if ($cIdx === 8) {
                    $color = $eligible ? '0.020 0.588 0.412' : '0.863 0.149 0.149';
                    $font = '/F2';
                } elseif ($cIdx === 7 || $cIdx === 2) {
                    $color = '0.059 0.090 0.165';
                    $font = '/F2';
                } else {
                    $color = '0.150 0.200 0.280';
                    $font = '/F1';
                }

                $stream .= "BT {$font} 8 Tf {$color} rg " . sprintf("%.2F %.2F Td", $cx + 5.0, $y + 7.0) . " (" . pdf_escape($clipped) . ") Tj ET\n";
                $cx += $w;
            }
        }

        // Footer
        $footerY = 22.0;
        $stream .= "BT /F1 7.5 Tf 0.40 0.46 0.54 rg " . sprintf("%.2F %.2F Td", $marginX, $footerY)
            . " (" . pdf_escape('SOP Kelayakan Turnamen: Kehadiran >= 80% & Alpha <= 2  |  Izin Disetujui = Bobot 75%  |  Geo-Fencing Haversine <= 100m') . ") Tj ET\n";
        $stream .= "BT /F2 8 Tf 0.20 0.26 0.35 rg " . sprintf("%.2F %.2F Td", $pageW - $marginX - 85.0, $footerY)
            . " (" . pdf_escape('Halaman ' . ($pIdx + 1) . ' dari ' . $totalPages) . ") Tj ET\n";

        $pageStreams[] = $stream;
    }

    // Rakit objek PDF
    $objects = [];
    // 1: Catalog, 2: Pages, 3: Font Helvetica, 4: Font Helvetica-Bold
    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
    $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

    $pageObjIds = [];
    $nextId = 5;
    foreach ($pageStreams as $streamContent) {
        $contentId = $nextId++;
        $pageId = $nextId++;
        $objects[$contentId] = "<< /Length " . strlen($streamContent) . " >>\nstream\n" . $streamContent . "endstream";
        $objects[$pageId] = sprintf(
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
            $pageW,
            $pageH,
            $contentId
        );
        $pageObjIds[] = $pageId;
    }

    $kidsStr = implode(' ', array_map(fn(int $id): string => $id . ' 0 R', $pageObjIds));
    $objects[2] = "<< /Type /Pages /Kids [ " . $kidsStr . " ] /Count " . count($pageObjIds) . " >>";
    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [0 => 0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $maxObj = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= $maxObj; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    }

    $pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}

$pdfBinary = build_rekap_pdf($rows, $totalSesiSelesai);
$filename = 'Rekap_Presensi_FutsalMate_STMM_' . date('Ymd') . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdfBinary));
header('Cache-Control: private, max-age=0, must-revalidate');

echo $pdfBinary;
exit;
