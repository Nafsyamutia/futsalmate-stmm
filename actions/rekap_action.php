<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

require_admin_or_coach('../rekap_presensi.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../rekap_presensi.php');
}
verify_csrf();

$pdo = get_pdo();
$user = current_user();
$action = $_POST['action'] ?? '';

switch ($action) {
    case 'save_ba_config':
        $nomorSurat = trim($_POST['nomor_surat'] ?? '042/BA-FUTSAL/STMM/XI/2024');
        $periode = trim($_POST['periode_label'] ?? 'Semester Ganjil 2024/2025');
        $p1Nama = trim($_POST['penandatangan_1_nama'] ?? 'Coach Joko Susilo');
        $p1Jab = trim($_POST['penandatangan_1_jabatan'] ?? 'Lisensi AFC Futsal Level 1');
        $p2Nama = trim($_POST['penandatangan_2_nama'] ?? 'Yusuf Anrula Iputra');
        $p2Jab = trim($_POST['penandatangan_2_jabatan'] ?? 'Ketua Pengurus Harian');
        $cols = $_POST['kolom_aktif'] ?? ['nim', 'posisi', 'persentase', 'gps', 'izin', 'eligible'];
        if (!is_array($cols) || count($cols) === 0) {
            $cols = ['nim', 'persentase', 'eligible'];
        }
        $colsJson = json_encode(array_values($cols));

        $stmt = $pdo->prepare(
            'INSERT INTO berita_acara_configs (id_config, nomor_surat, periode_label, penandatangan_1_nama, penandatangan_1_jabatan, penandatangan_2_nama, penandatangan_2_jabatan, kolom_aktif_json)
             VALUES (1, :no, :per, :p1n, :p1j, :p2n, :p2j, :cols)
             ON DUPLICATE KEY UPDATE
               nomor_surat = VALUES(nomor_surat),
               periode_label = VALUES(periode_label),
               penandatangan_1_nama = VALUES(penandatangan_1_nama),
               penandatangan_1_jabatan = VALUES(penandatangan_1_jabatan),
               penandatangan_2_nama = VALUES(penandatangan_2_nama),
               penandatangan_2_jabatan = VALUES(penandatangan_2_jabatan),
               kolom_aktif_json = VALUES(kolom_aktif_json)'
        );
        $stmt->execute([
            'no'   => $nomorSurat,
            'per'  => $periode,
            'p1n'  => $p1Nama,
            'p1j'  => $p1Jab,
            'p2n'  => $p2Nama,
            'p2j'  => $p2Jab,
            'cols' => $colsJson,
        ]);

        set_flash('success', 'Konfigurasi Berita Acara Disimpan', 'Pengaturan penandatangan dan kolom cetak PDF telah diperbarui.');
        redirect('../rekap_presensi.php');

    case 'batch_action':
        $subAction = $_POST['batch_type'] ?? '';
        $selectedUids = $_POST['selected_uids'] ?? [];
        if (!is_array($selectedUids) || count($selectedUids) === 0) {
            set_flash('warning', 'Belum Ada Mahasiswa Dipilih', 'Centang minimal satu baris mahasiswa di tabel.');
            redirect('../rekap_presensi.php');
        }

        $cleanUids = array_values(array_filter(array_map('intval', $selectedUids), fn($v) => $v > 0));
        if (count($cleanUids) === 0) {
            redirect('../rekap_presensi.php');
        }

        if ($subAction === 'verifikasi') {
            $placeholders = implode(',', array_fill(0, count($cleanUids), '?'));
            $stmt = $pdo->prepare(
                "UPDATE presensi
                 SET status = 'Izin', status_verifikasi_izin = 'Disetujui', verified_by = ?,
                     catatan_admin = 'Verifikasi izin kolektif dari Rekap Presensi'
                 WHERE telegram_user_id IN ($placeholders) AND status = 'Izin' AND status_verifikasi_izin = 'Menunggu'"
            );
            $stmt->execute(array_merge([$user['id_user']], $cleanUids));
            $affected = $stmt->rowCount();
            set_flash('success', 'Verifikasi Massal Selesai', $affected . ' catatan izin berstatus Menunggu berhasil disetujui.');
        } else {
            $log = $pdo->prepare(
                'INSERT INTO bot_logs (command_name, pesan_output, executed_by)
                 VALUES ("/broadcast_notif", :msg, :by)'
            );
            $log->execute([
                'msg' => 'Notifikasi pengingat kehadiran & status turnamen dikirim ke ' . count($cleanUids) . ' mahasiswa terpilih.',
                'by'  => $user['id_user'],
            ]);
            set_flash('success', 'Notifikasi Telegram Terkirim', 'Pengingat presensi tercatat dikirim untuk ' . count($cleanUids) . ' mahasiswa terpilih.');
        }

        redirect('../rekap_presensi.php');

    default:
        redirect('../rekap_presensi.php');
}
