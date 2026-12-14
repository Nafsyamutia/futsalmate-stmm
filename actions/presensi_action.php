<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/haversine.php';

$user = require_login('../');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../index.php');
}
verify_csrf();

$pdo = get_pdo();
$action = $_POST['action'] ?? '';
$redirectTo = $_POST['redirect_to'] ?? '../index.php';
// Pastikan redirect internal aman
if (str_contains($redirectTo, '://')) {
    $redirectTo = '../index.php';
}

switch ($action) {
    case 'checkin_gps':
        $idSesi = trim($_POST['id_sesi'] ?? '');
        $targetUid = is_admin_or_coach()
            ? (int)($_POST['telegram_user_id'] ?? 0)
            : (int)($user['telegram_user_id'] ?? 0);
        $lat = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);

        if ($idSesi === '' || $targetUid <= 0 || $lat === false || $lng === false) {
            set_flash('error', 'Input Tidak Valid', 'Pastikan sesi latihan, anggota, serta koordinat GPS latitude dan longitude valid.');
            redirect($redirectTo);
        }

        $stmtSesi = $pdo->prepare('SELECT * FROM sesi_latihan WHERE id_sesi = :id LIMIT 1');
        $stmtSesi->execute(['id' => $idSesi]);
        $sesi = $stmtSesi->fetch();
        if (!$sesi) {
            set_flash('error', 'Sesi Tidak Ditemukan', 'Sesi latihan yang dipilih tidak tersedia.');
            redirect($redirectTo);
        }

        $distance = calculate_haversine_meters(
            (float)$lat,
            (float)$lng,
            (float)$sesi['latitude'],
            (float)$sesi['longitude']
        );
        $maxRadius = (float)$sesi['radius_toleransi_meter'];

        $stmtExist = $pdo->prepare('SELECT * FROM presensi WHERE id_sesi = :s AND telegram_user_id = :u');
        $stmtExist->execute(['s' => $idSesi, 'u' => $targetUid]);
        $exist = $stmtExist->fetch();

        // KASUS A: TERDETEKSI DI LUAR RADIUS (> maxRadius)
        if ($distance > $maxRadius) {
            // 1. Jika sebelumnya SUDAH terkonfirmasi hadir di dalam radius lalu keluar -> AUTO CHECK-OUT
            if ($exist && in_array($exist['status'], ['Hadir', 'Terlambat'], true) && !empty($exist['verified_by']) && empty($exist['waktu_checkout'])) {
                $updOut = $pdo->prepare(
                    'UPDATE presensi SET waktu_checkout = NOW(), jarak_gps_meter = :jarak,
                     catatan_admin = CONCAT(COALESCE(catatan_admin, ""), " | Auto Check-Out keluar radius (", :jarak2, "m)")
                     WHERE id_presensi = :id'
                );
                $updOut->execute([
                    'jarak'  => $distance,
                    'jarak2' => number_format($distance, 1),
                    'id'     => $exist['id_presensi'],
                ]);
                set_flash('info', 'Auto Check-Out Tercatat', 'Anggota terdeteksi keluar dari jangkauan radius GOR (' . number_format($distance, 1) . ' m) dan otomatis berstatus Check-Out.');
                redirect($redirectTo);
            }

            // 2. Jika punya izin yang sudah disetujui admin/pelatih -> Pertahankan status Izin
            if ($exist && $exist['status'] === 'Izin' && ($exist['status_verifikasi_izin'] ?? '') === 'Disetujui') {
                set_flash('info', 'Status Izin Terverifikasi', 'Anggota terdeteksi di luar radius, namun telah memiliki verifikasi izin yang disetujui.');
                redirect($redirectTo);
            }

            // 3. Jika di luar radius dan TIDAK ADA verifikasi izin -> Otomatis berstatus TERLAMBAT
            $idPresensi = $exist ? $exist['id_presensi'] : generate_id('PRS');
            $noteOut = 'Di luar radius GOR (' . number_format($distance, 1) . 'm) tanpa verifikasi izin — otomatis Terlambat';

            if ($exist) {
                $upd = $pdo->prepare(
                    'UPDATE presensi SET status = "Terlambat", waktu_checkin = COALESCE(waktu_checkin, NOW()),
                     latitude_checkin = :lat, longitude_checkin = :lng, jarak_gps_meter = :jarak,
                     catatan_admin = :note WHERE id_presensi = :id'
                );
                $upd->execute([
                    'lat'   => $lat,
                    'lng'   => $lng,
                    'jarak' => $distance,
                    'note'  => $noteOut,
                    'id'    => $idPresensi,
                ]);
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO presensi (id_presensi, id_sesi, telegram_user_id, status, waktu_checkin, latitude_checkin, longitude_checkin, jarak_gps_meter, catatan_admin)
                     VALUES (:id, :s, :u, "Terlambat", NOW(), :lat, :lng, :jarak, :note)'
                );
                $ins->execute([
                    'id'    => $idPresensi,
                    's'     => $idSesi,
                    'u'     => $targetUid,
                    'lat'   => $lat,
                    'lng'   => $lng,
                    'jarak' => $distance,
                    'note'  => $noteOut,
                ]);
            }

            set_flash(
                'warning',
                'Di Luar Radius — Status Terlambat (' . number_format($distance, 1) . ' m)',
                'Lokasi berada di luar radius GOR (' . number_format($distance, 1) . ' m) tanpa verifikasi izin sehingga tercatat Terlambat.'
            );
            redirect($redirectTo);
        }

        // KASUS B: TERDETEKSI DI DALAM RADIUS (<= maxRadius) -> CHECK-IN MENUNGGU KONFIRMASI PELATIH/ADMIN
        $limitTs = strtotime($sesi['tanggal'] . ' ' . $sesi['jam_mulai']) + (LATE_THRESHOLD_MINUTES * 60);
        $isLate = time() > $limitTs && date('Y-m-d') === $sesi['tanggal'];
        $status = $isLate ? 'Terlambat' : 'Hadir';
        $note = 'Check-in GPS dalam radius (' . number_format($distance, 1) . 'm) — Menunggu konfirmasi Pelatih/Admin';

        // Jika yang melakukan input langsung Admin/Pelatih dari web, langsung terkonfirmasi otomatis
        $verifiedBy = is_admin_or_coach() ? $user['id_user'] : null;
        if ($verifiedBy !== null) {
            $note = 'Check-in GPS valid dalam radius (' . number_format($distance, 1) . 'm) — Dikonfirmasi oleh ' . $user['nama_tampilan'];
        }

        if ($exist) {
            $upd = $pdo->prepare(
                'UPDATE presensi SET status = :st, waktu_checkin = COALESCE(waktu_checkin, NOW()), waktu_checkout = NULL,
                 latitude_checkin = :lat, longitude_checkin = :lng, jarak_gps_meter = :jarak,
                 catatan_admin = :note, is_manual_override = 0, verified_by = :vby
                 WHERE id_presensi = :id'
            );
            $upd->execute([
                'st'    => $status,
                'lat'   => $lat,
                'lng'   => $lng,
                'jarak' => $distance,
                'note'  => $note,
                'vby'   => $verifiedBy,
                'id'    => $exist['id_presensi'],
            ]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO presensi (id_presensi, id_sesi, telegram_user_id, status, waktu_checkin, latitude_checkin, longitude_checkin, jarak_gps_meter, catatan_admin, verified_by)
                 VALUES (:id, :s, :u, :st, NOW(), :lat, :lng, :jarak, :note, :vby)'
            );
            $ins->execute([
                'id'    => generate_id('PRS'),
                's'     => $idSesi,
                'u'     => $targetUid,
                'st'    => $status,
                'lat'   => $lat,
                'lng'   => $lng,
                'jarak' => $distance,
                'note'  => $note,
                'vby'   => $verifiedBy,
            ]);
        }

        $msgTitle = $verifiedBy !== null
            ? 'Check-in Dikonfirmasi (' . $status . ')'
            : 'Check-in Tercatat (Menunggu Konfirmasi)';
        set_flash('success', $msgTitle, 'Jarak Haversine: ' . number_format($distance, 1) . ' m dari pusat lapangan.');
        redirect($redirectTo);

    case 'confirm_checkin':
        require_admin_or_coach('../index.php');
        $idPresensi = trim($_POST['id_presensi'] ?? '');
        if ($idPresensi === '') {
            set_flash('error', 'Data Tidak Valid', 'ID presensi tidak ditemukan.');
            redirect($redirectTo);
        }

        $stmt = $pdo->prepare(
            'UPDATE presensi SET verified_by = :vby,
             catatan_admin = CONCAT("Check-in dikonfirmasi oleh ", :nama, " pada ", DATE_FORMAT(NOW(), "%H:%i WIB"))
             WHERE id_presensi = :id'
        );
        $stmt->execute([
            'vby'  => $user['id_user'],
            'nama' => $user['nama_tampilan'],
            'id'   => $idPresensi,
        ]);

        set_flash('success', 'Kehadiran Dikonfirmasi', 'Check-in anggota telah resmi diverifikasi oleh pelatih/admin.');
        redirect($redirectTo);

    case 'checkout_gps':
        $idPresensi = trim($_POST['id_presensi'] ?? '');
        if ($idPresensi === '') {
            set_flash('error', 'Data Tidak Valid', 'ID presensi tidak ditemukan.');
            redirect($redirectTo);
        }

        if (is_admin_or_coach()) {
            $stmt = $pdo->prepare('UPDATE presensi SET waktu_checkout = NOW() WHERE id_presensi = :id');
            $stmt->execute(['id' => $idPresensi]);
        } else {
            $stmt = $pdo->prepare('UPDATE presensi SET waktu_checkout = NOW() WHERE id_presensi = :id AND telegram_user_id = :uid');
            $stmt->execute(['id' => $idPresensi, 'uid' => (int)($user['telegram_user_id'] ?? 0)]);
        }

        set_flash('success', 'Check-out Tercatat', 'Waktu kepulangan latihan berhasil disimpan ke sistem.');
        redirect($redirectTo);

    case 'manual_override':
        require_admin_or_coach('../index.php');
        $idSesi = trim($_POST['id_sesi'] ?? '');
        $targetUid = (int)($_POST['telegram_user_id'] ?? 0);
        $status = $_POST['status'] ?? 'Hadir';
        $catatan = trim($_POST['catatan_admin'] ?? '');

        $allowedStatuses = ['Hadir', 'Terlambat', 'Izin', 'Tanpa_Keterangan'];
        if ($idSesi === '' || $targetUid <= 0 || !in_array($status, $allowedStatuses, true)) {
            set_flash('error', 'Input Tidak Valid', 'Mohon lengkapi pilihan mahasiswa dan status kehadiran.');
            redirect($redirectTo);
        }

        if ($catatan === '') {
            $catatan = 'Override manual (/absenmanual) oleh ' . $user['nama_tampilan'];
        }

        $stmtExist = $pdo->prepare('SELECT id_presensi FROM presensi WHERE id_sesi = :s AND telegram_user_id = :u');
        $stmtExist->execute(['s' => $idSesi, 'u' => $targetUid]);
        $exist = $stmtExist->fetch();

        if ($exist) {
            $upd = $pdo->prepare(
                'UPDATE presensi
                 SET status = :st,
                     waktu_checkin = COALESCE(waktu_checkin, NOW()),
                     jarak_gps_meter = COALESCE(jarak_gps_meter, 0.00),
                     catatan_admin = :note,
                     is_manual_override = 1,
                     verified_by = :vby
                 WHERE id_presensi = :id'
            );
            $upd->execute([
                'st'   => $status,
                'note' => $catatan,
                'vby'  => $user['id_user'],
                'id'   => $exist['id_presensi'],
            ]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO presensi (id_presensi, id_sesi, telegram_user_id, status, waktu_checkin, jarak_gps_meter, catatan_admin, is_manual_override, verified_by)
                 VALUES (:id, :s, :u, :st, NOW(), 0.00, :note, 1, :vby)'
            );
            $ins->execute([
                'id'   => generate_id('PRS'),
                's'    => $idSesi,
                'u'    => $targetUid,
                'st'   => $status,
                'note' => $catatan,
                'vby'  => $user['id_user'],
            ]);
        }

        $logStmt = $pdo->prepare(
            'INSERT INTO bot_logs (command_name, target_sesi_id, pesan_output, executed_by)
             VALUES ("/absenmanual", :sesi, :msg, :by)'
        );
        $logStmt->execute([
            'sesi' => $idSesi,
            'msg'  => 'Override manual untuk Telegram ID ' . $targetUid . ' -> ' . $status . ' (' . $catatan . ')',
            'by'   => $user['id_user'],
        ]);

        set_flash('success', 'Validasi Darurat Tersimpan', 'Status presensi berhasil diperbarui melalui mekanisme /absenmanual.');
        redirect($redirectTo);

    case 'confirm_checkin':
        require_admin_or_coach('../index.php');
        $idPresensi = trim($_POST['id_presensi'] ?? '');
        if ($idPresensi === '') {
            set_flash('error', 'Data Tidak Valid', 'ID presensi tidak ditemukan.');
            redirect($redirectTo);
        }
        $stmt = $pdo->prepare(
            'UPDATE presensi
             SET verified_by = :vby,
                 catatan_admin = COALESCE(NULLIF(catatan_admin, ""), "Dikonfirmasi hadir via Google Maps Geofence")
             WHERE id_presensi = :id'
        );
        $stmt->execute(['vby' => $user['id_user'], 'id' => $idPresensi]);
        set_flash('success', 'Check-in Dikonfirmasi', 'Kehadiran anggota pada sesi latihan telah terverifikasi.');
        redirect($redirectTo);

    case 'edit_presensi':
        require_admin_or_coach('../rekap_presensi.php');
        $idPresensi = trim($_POST['id_presensi'] ?? '');
        $status = $_POST['status'] ?? 'Hadir';
        $catatan = trim($_POST['catatan_admin'] ?? '');
        $allowedStatuses = ['Hadir', 'Terlambat', 'Izin', 'Tanpa_Keterangan', 'Terdaftar'];

        if ($idPresensi === '' || !in_array($status, $allowedStatuses, true)) {
            set_flash('error', 'Gagal Memperbarui', 'Data presensi tidak valid.');
            redirect($redirectTo);
        }

        $stmt = $pdo->prepare(
            'UPDATE presensi SET status = :st, catatan_admin = :note, is_manual_override = 1, verified_by = :vby WHERE id_presensi = :id'
        );
        $stmt->execute([
            'st'   => $status,
            'note' => $catatan !== '' ? $catatan : 'Diperbarui manual dari Rekap Presensi',
            'vby'  => $user['id_user'],
            'id'   => $idPresensi,
        ]);

        set_flash('success', 'Presensi Diperbarui', 'Status kehadiran mahasiswa berhasil diubah menjadi ' . $status . '.');
        redirect($redirectTo);

    case 'create_sesi':
        require_admin_or_coach('../anggota.php');
        $kode = trim($_POST['kode_sesi'] ?? '');
        $judul = trim($_POST['judul_sesi'] ?? '');
        $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
        $jamMulai = trim($_POST['jam_mulai'] ?? '18:30');
        $jamSelesai = trim($_POST['jam_selesai'] ?? '21:00');
        $tenggat = trim($_POST['tenggat_absen'] ?? '18:45');
        $lapangan = trim($_POST['nama_lapangan'] ?? GOR_NAME);
        if ($lapangan === '') {
            $lapangan = GOR_NAME;
        }
        $pelatih = trim($_POST['pelatih_nama'] ?? 'Coach Joko Susilo');
        $latRaw = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $lngRaw = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $lat = ($latRaw !== false && $latRaw >= -90 && $latRaw <= 90) ? (float)$latRaw : (float)GOR_LAT;
        $lng = ($lngRaw !== false && $lngRaw >= -180 && $lngRaw <= 180) ? (float)$lngRaw : (float)GOR_LNG;
        $radius = max(20, (int)($_POST['radius_toleransi_meter'] ?? GOR_RADIUS_DEFAULT));
        $statusSesi = $_POST['status_sesi'] ?? 'Terjadwal';

        if ($kode === '' || $judul === '') {
            set_flash('error', 'Form Belum Lengkap', 'Kode sesi dan judul sesi latihan wajib diisi.');
            redirect($redirectTo);
        }

        if ($statusSesi === 'Aktif') {
            $pdo->exec("UPDATE sesi_latihan SET status_sesi = 'Selesai' WHERE status_sesi = 'Aktif'");
        }

        $newId = generate_id('SESI');
        $stmt = $pdo->prepare(
            'INSERT INTO sesi_latihan (id_sesi, kode_sesi, judul_sesi, tanggal, jam_mulai, jam_selesai, tenggat_absen, nama_lapangan, pelatih_nama, latitude, longitude, radius_toleransi_meter, status_sesi)
             VALUES (:id, :kode, :judul, :tgl, :jm, :js, :tg, :lap, :pel, :lat, :lng, :rad, :st)'
        );
        $stmt->execute([
            'id'    => $newId,
            'kode'  => $kode,
            'judul' => $judul,
            'tgl'   => $tanggal,
            'jm'    => strlen($jamMulai) === 5 ? $jamMulai . ':00' : $jamMulai,
            'js'    => strlen($jamSelesai) === 5 ? $jamSelesai . ':00' : $jamSelesai,
            'tg'    => strlen($tenggat) === 5 ? $tenggat . ':00' : $tenggat,
            'lap'   => $lapangan,
            'pel'   => $pelatih,
            'lat'   => $lat,
            'lng'   => $lng,
            'rad'   => $radius,
            'st'    => in_array($statusSesi, ['Terjadwal', 'Aktif', 'Selesai'], true) ? $statusSesi : 'Terjadwal',
        ]);

        set_flash('success', 'Sesi Latihan Dibuat', 'Sesi "' . $judul . '" berhasil ditambahkan.');
        redirect($redirectTo);

    case 'set_sesi_status':
        require_admin_or_coach('../anggota.php');
        $idSesi = trim($_POST['id_sesi'] ?? '');
        $statusSesi = $_POST['status_sesi'] ?? '';
        if ($idSesi === '' || !in_array($statusSesi, ['Terjadwal', 'Aktif', 'Selesai'], true)) {
            set_flash('error', 'Input Tidak Valid', 'Status sesi tidak valid.');
            redirect($redirectTo);
        }

        if ($statusSesi === 'Aktif') {
            $pdo->exec("UPDATE sesi_latihan SET status_sesi = 'Selesai' WHERE status_sesi = 'Aktif'");
        } elseif ($statusSesi === 'Selesai') {
            $closePres = $pdo->prepare(
                "UPDATE presensi SET status = 'Tanpa_Keterangan', catatan_admin = 'Tidak hadir hingga sesi selesai (Alfa)'
                 WHERE id_sesi = :id
                   AND (status = 'Terdaftar' OR (status = 'Izin' AND COALESCE(status_verifikasi_izin, '') != 'Disetujui'))"
            );
            $closePres->execute(['id' => $idSesi]);
        }

        $upd = $pdo->prepare('UPDATE sesi_latihan SET status_sesi = :st WHERE id_sesi = :id');
        $upd->execute(['st' => $statusSesi, 'id' => $idSesi]);

        set_flash('success', 'Status Sesi Diperbarui', 'Sesi latihan diubah ke status ' . $statusSesi . '.');
        redirect($redirectTo);

    case 'delete_sesi':
        require_admin_or_coach('../anggota.php');
        $idSesi = trim($_POST['id'] ?? '');
        if ($idSesi !== '') {
            $del = $pdo->prepare('DELETE FROM sesi_latihan WHERE id_sesi = :id');
            $del->execute(['id' => $idSesi]);
            set_flash('success', 'Sesi Dihapus', 'Data sesi latihan beserta presensinya telah dihapus.');
        }
        redirect('../anggota.php');

    default:
        set_flash('error', 'Aksi Tidak Dikenal', 'Perintah tidak dikenali oleh sistem.');
        redirect($redirectTo);
}
