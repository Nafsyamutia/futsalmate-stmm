<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

$user = require_login('../');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../verifikasi_izin.php');
}
verify_csrf();

$pdo = get_pdo();
$action = $_POST['action'] ?? '';
$redirectTo = $_POST['redirect_to'] ?? '../verifikasi_izin.php';
if (str_contains($redirectTo, '://')) {
    $redirectTo = '../verifikasi_izin.php';
}

switch ($action) {
    case 'submit_izin':
        $idSesi = trim($_POST['id_sesi'] ?? '');
        $targetUid = is_admin_or_coach()
            ? (int)($_POST['telegram_user_id'] ?? ($user['telegram_user_id'] ?? 0))
            : (int)($user['telegram_user_id'] ?? 0);
        $kategori = $_POST['kategori_izin'] ?? 'Kuliah_Siakad';
        $alasan = trim($_POST['alasan_izin'] ?? '');

        $allowedKategori = ['Kuliah_Siakad', 'Sakit', 'Tugas_Kampus', 'Lainnya'];
        if ($idSesi === '' || $targetUid <= 0 || $alasan === '' || !in_array($kategori, $allowedKategori, true)) {
            set_flash('error', 'Pengajuan Izin Gagal', 'Pastikan sesi latihan, kategori, dan alasan izin diisi lengkap.');
            redirect($redirectTo);
        }

        $lampiranName = null;
        if (!empty($_FILES['lampiran_bukti']['name']) && $_FILES['lampiran_bukti']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['lampiran_bukti']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf', 'svg'], true)) {
                set_flash('error', 'Format Bukti Ditolak', 'Lampiran harus berupa JPG, PNG, atau PDF.');
                redirect($redirectTo);
            }
            if ($_FILES['lampiran_bukti']['size'] > 3 * 1024 * 1024) {
                set_flash('error', 'Ukuran File Terlalu Besar', 'Maksimal ukuran lampiran bukti adalah 3 MB.');
                redirect($redirectTo);
            }
            if (!is_dir(UPLOAD_IZIN_DIR)) {
                mkdir(UPLOAD_IZIN_DIR, 0775, true);
            }
            $lampiranName = 'izin_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            move_uploaded_file($_FILES['lampiran_bukti']['tmp_name'], UPLOAD_IZIN_DIR . DIRECTORY_SEPARATOR . $lampiranName);
        }

        $stmtExist = $pdo->prepare('SELECT id_presensi FROM presensi WHERE id_sesi = :s AND telegram_user_id = :u');
        $stmtExist->execute(['s' => $idSesi, 'u' => $targetUid]);
        $exist = $stmtExist->fetch();

        if ($exist) {
            $sql = 'UPDATE presensi
                    SET status = "Izin",
                        kategori_izin = :kat,
                        alasan_izin = :alasan,
                        status_verifikasi_izin = "Menunggu",
                        catatan_admin = "Pengajuan izin via Web/Telegram (/izin)"';
            $params = [
                'kat'    => $kategori,
                'alasan' => $alasan,
                'id'     => $exist['id_presensi'],
            ];
            if ($lampiranName !== null) {
                $sql .= ', lampiran_bukti = :lamp';
                $params['lamp'] = $lampiranName;
            }
            $sql .= ' WHERE id_presensi = :id';
            $upd = $pdo->prepare($sql);
            $upd->execute($params);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO presensi (id_presensi, id_sesi, telegram_user_id, status, kategori_izin, alasan_izin, lampiran_bukti, status_verifikasi_izin, catatan_admin)
                 VALUES (:id, :s, :u, "Izin", :kat, :alasan, :lamp, "Menunggu", "Pengajuan izin via Web/Telegram (/izin)")'
            );
            $ins->execute([
                'id'     => generate_id('PRS'),
                's'      => $idSesi,
                'u'      => $targetUid,
                'kat'    => $kategori,
                'alasan' => $alasan,
                'lamp'   => $lampiranName,
            ]);
        }

        set_flash('success', 'Pengajuan Izin Terkirim', 'Permohonan izin Anda telah masuk ke antrean verifikasi Pengurus & Pelatih.');
        redirect($redirectTo);

    case 'verify_izin':
        require_admin_or_coach('../verifikasi_izin.php');
        $idPresensi = trim($_POST['id_presensi'] ?? '');
        $decision = $_POST['decision'] ?? '';
        $catatan = trim($_POST['catatan_admin'] ?? '');

        if ($idPresensi === '' || !in_array($decision, ['approve', 'reject', 'request_evidence'], true)) {
            set_flash('error', 'Keputusan Tidak Valid', 'Parameter verifikasi izin tidak lengkap.');
            redirect($redirectTo);
        }

        if ($decision === 'approve') {
            $stmt = $pdo->prepare(
                'UPDATE presensi
                 SET status = "Izin", status_verifikasi_izin = "Disetujui",
                     catatan_admin = :note, verified_by = :vby
                 WHERE id_presensi = :id'
            );
            $stmt->execute([
                'note' => $catatan !== '' ? $catatan : 'Disetujui oleh ' . $user['nama_tampilan'],
                'vby'  => $user['id_user'],
                'id'   => $idPresensi,
            ]);
            set_flash('success', 'Izin Resmi Disetujui', 'Status anggota diperbarui menjadi Izin Disetujui.');
        } elseif ($decision === 'request_evidence') {
            $stmt = $pdo->prepare(
                'UPDATE presensi
                 SET status = "Izin", status_verifikasi_izin = "Butuh_Bukti",
                     catatan_admin = :note, verified_by = :vby
                 WHERE id_presensi = :id'
            );
            $stmt->execute([
                'note' => $catatan !== '' ? $catatan : 'Pengurus meminta lampiran bukti tambahan (SOP Pasal 6).',
                'vby'  => $user['id_user'],
                'id'   => $idPresensi,
            ]);
            set_flash('warning', 'Permintaan Bukti Dikirim', 'Status izin diubah menjadi Butuh Bukti Tambahan.');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE presensi
                 SET status = "Tanpa_Keterangan", status_verifikasi_izin = "Ditolak",
                     catatan_admin = :note, verified_by = :vby
                 WHERE id_presensi = :id'
            );
            $stmt->execute([
                'note' => $catatan !== '' ? $catatan : 'Izin ditolak karena tidak memenuhi syarat SOP.',
                'vby'  => $user['id_user'],
                'id'   => $idPresensi,
            ]);
            set_flash('info', 'Izin Ditolak', 'Permohonan ditolak dan status kehadiran dialihkan ke Tanpa Keterangan.');
        }

        redirect($redirectTo);

    case 'batch_verify':
        require_admin_or_coach('../verifikasi_izin.php');
        $ids = $_POST['selected_ids'] ?? [];
        if (!is_array($ids) || count($ids) === 0) {
            set_flash('warning', 'Tidak Ada Item Terpilih', 'Centang minimal satu pengajuan izin untuk otorisasi kolektif.');
            redirect($redirectTo);
        }

        $cleanIds = array_values(array_filter(array_map('trim', $ids), fn($v) => $v !== ''));
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $sql = "UPDATE presensi
                SET status = 'Izin', status_verifikasi_izin = 'Disetujui',
                    catatan_admin = ?, verified_by = ?
                WHERE id_presensi IN ($placeholders)";
        $params = array_merge(['Otorisasi kolektif oleh ' . $user['nama_tampilan'], $user['id_user']], $cleanIds);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        set_flash('success', 'Otorisasi Kolektif Berhasil', count($cleanIds) . ' pengajuan izin telah disetujui sekaligus.');
        redirect($redirectTo);

    default:
        set_flash('error', 'Aksi Tidak Dikenal', 'Perintah verifikasi izin tidak valid.');
        redirect($redirectTo);
}
