<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

require_login();
$pdo = get_pdo();

$type = $_GET['type'] ?? 'rekap';

if ($type === 'siakad_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Template_Jadwal_Siakad_STMM.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['NIM', 'NAMA', 'PRODI', 'HARI', 'JAM_MULAI', 'JAM_SELESAI', 'MATA_KULIAH', 'RUANG']);
    fputcsv($out, ['025241461210', 'Yusuf Anrula Iputra', 'Manajemen Informasi Komunikasi', 'Senin', '16:00', '18:00', 'Manajemen Media Baru', 'R.204 STMM']);
    fputcsv($out, ['22013098', 'Bagas Wicaksono', 'Animasi', 'Rabu', '18:00', '20:30', 'Praktikum Modelling 3D Lanjutan', 'Lab Komputer 2']);
    fclose($out);
    exit;
}

// Default: Ekspor Rekapitulasi Presensi (Kompatibel Google Sheets / Excel)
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

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="Rekap_Presensi_FutsalMate_STMM_' . date('Ymd') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM untuk Excel / Google Sheets
fputcsv($out, [
    'NIM',
    'Nama Lengkap',
    'Username Telegram',
    'Program Studi',
    'Semester',
    'Posisi',
    'Hadir On-Time',
    'Terlambat',
    'Izin Disetujui (Bobot 75%)',
    'Alpha',
    'Total Sesi',
    'Persentase Kelayakan (%)',
    'Rata-rata Jarak GPS (m)',
    'Status Turnamen (SOP >=80%, Alpha <=2)'
]);

foreach ($rows as $r) {
    $efektif = (float)$r['jml_hadir'] + (float)$r['jml_telat'] + ((float)$r['jml_izin'] * 0.75);
    $pct = min(100.0, round(($efektif / $totalSesiSelesai) * 100, 1));
    $eligible = ($pct >= 80.0 && (int)$r['jml_alpha'] <= 2) ? 'ELIGIBLE TURNAMEN' : 'PERLU EVALUASI';

    fputcsv($out, [
        $r['nim'],
        $r['nama_lengkap'],
        $r['username_telegram'],
        $r['prodi'],
        $r['semester'],
        $r['posisi'],
        (int)$r['jml_hadir'],
        (int)$r['jml_telat'],
        (int)$r['jml_izin'],
        (int)$r['jml_alpha'],
        $totalSesiSelesai,
        $pct,
        $r['avg_gps'] ?? '-',
        $eligible,
    ]);
}

fclose($out);
exit;
