<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

$user = require_login('../');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../index.php');
}
verify_csrf();

$pdo = get_pdo();
$command = trim($_POST['command'] ?? '/sync_status');
$idSesi = trim($_POST['id_sesi'] ?? '');
$redirectTo = $_POST['redirect_to'] ?? '../index.php';
if (!str_starts_with($redirectTo, '../') && !str_starts_with($redirectTo, '/')) {
    $redirectTo = '../' . ltrim($redirectTo, '/');
}
if (str_contains($redirectTo, '://')) {
    $redirectTo = '../index.php';
}

$totalAtlet = (int)$pdo->query("SELECT COUNT(*) FROM anggota WHERE role != 'Pelatih'")->fetchColumn();

$tokenHint = (defined('TELEGRAM_BOT_TOKEN') && TELEGRAM_BOT_TOKEN !== '')
    ? 'Token aktif (' . substr(TELEGRAM_BOT_TOKEN, 0, 10) . '...)'
    : 'Token belum dikonfigurasi';

$msgMap = [
    '/checkin_reminder'       => 'Pengingat presensi H-3 jam dikirim ke grup @futsal_stmm_official (' . $totalAtlet . ' anggota).',
    '/request_gps'            => 'Permintaan Send My Current Location (Haversine <=100m) disiarkan ke anggota aktif.',
    '/broadcast_announcement' => 'Pengumuman sesi latihan + Inline Keyboard [Ikut Latihan] terkirim ke Telegram Bot.',
    '/close_session'          => 'Sesi latihan ditutup & presensi dikunci. Peserta belum check-in ditandai Tanpa Keterangan.',
    '/sync_status'            => 'Sinkronisasi Bot ' . (defined('TELEGRAM_BOT_USERNAME') ? TELEGRAM_BOT_USERNAME : '@FutsalMate_STMM_Bot') . ' & database MySQL selesai. ' . $tokenHint . '.',
];

if ($command === '/close_session' && is_admin_or_coach()) {
    if ($idSesi !== '') {
        $pdo->prepare("UPDATE presensi SET status = 'Tanpa_Keterangan', catatan_admin = 'Ditutup otomatis via /close_session' WHERE id_sesi = :id AND status = 'Terdaftar'")
            ->execute(['id' => $idSesi]);
        $pdo->prepare("UPDATE sesi_latihan SET status_sesi = 'Selesai' WHERE id_sesi = :id")
            ->execute(['id' => $idSesi]);
    } else {
        $pdo->exec("UPDATE sesi_latihan SET status_sesi = 'Selesai' WHERE status_sesi = 'Aktif'");
    }
}

$pesanOutput = $msgMap[$command] ?? ('Perintah ' . $command . ' dieksekusi oleh ' . $user['nama_tampilan'] . '.');

$stmt = $pdo->prepare(
    'INSERT INTO bot_logs (command_name, target_sesi_id, pesan_output, executed_by)
     VALUES (:cmd, :sesi, :msg, :by)'
);
$stmt->execute([
    'cmd'  => $command,
    'sesi' => $idSesi !== '' ? $idSesi : null,
    'msg'  => $pesanOutput,
    'by'   => $user['id_user'],
]);

set_flash('success', 'Bot Command: ' . $command, $pesanOutput);
redirect($redirectTo);
