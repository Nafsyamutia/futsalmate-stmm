<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

require_admin_or_coach('../jadwal_siakad.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../jadwal_siakad.php');
}
verify_csrf();

$pdo = get_pdo();
$user = current_user();
$action = $_POST['action'] ?? '';

switch ($action) {
    case 'upload_csv':
        $semesterLabel = trim($_POST['semester_label'] ?? 'Semester Ganjil 2024/2025');
        $replaceExisting = !empty($_POST['replace_existing']);

        if (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            set_flash('error', 'Unggah CSV Gagal', 'Pilih file CSV jadwal kuliah Siakad terlebih dahulu.');
            redirect('../jadwal_siakad.php');
        }

        $origName = basename($_FILES['csv_file']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            set_flash('error', 'Format File Tidak Didukung', 'Hanya file berekstensi .csv yang diizinkan.');
            redirect('../jadwal_siakad.php');
        }

        if (!is_dir(UPLOAD_CSV_DIR)) {
            mkdir(UPLOAD_CSV_DIR, 0775, true);
        }

        $tmpPath = $_FILES['csv_file']['tmp_name'];
        $rawContent = file_get_contents($tmpPath);
        if ($rawContent === false || trim($rawContent) === '') {
            set_flash('error', 'File CSV Kosong', 'File yang diunggah tidak memiliki isi data.');
            redirect('../jadwal_siakad.php');
        }

        // Deteksi delimiter (, atau ;)
        $firstLine = strtok($rawContent, "\r\n") ?: '';
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

        $handle = fopen($tmpPath, 'r');
        if (!$handle) {
            set_flash('error', 'Gagal Membaca File', 'Sistem tidak dapat membuka stream file CSV.');
            redirect('../jadwal_siakad.php');
        }

        $header = fgetcsv($handle, 0, $delimiter);
        if (!$header) {
            fclose($handle);
            set_flash('error', 'Header CSV Tidak Valid', 'Baris pertama CSV harus berisi nama kolom.');
            redirect('../jadwal_siakad.php');
        }

        // Normalisasi nama kolom (hapus BOM jika ada)
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $colMap = [];
        foreach ($header as $idx => $col) {
            $colMap[strtoupper(trim((string)$col))] = $idx;
        }

        $required = ['NIM', 'HARI', 'JAM_MULAI', 'JAM_SELESAI'];
        foreach ($required as $reqCol) {
            if (!isset($colMap[$reqCol])) {
                fclose($handle);
                set_flash('error', 'Kolom Wajib Tidak Lengkap', 'File CSV wajib memiliki kolom: NIM, HARI, JAM_MULAI, JAM_SELESAI.');
                redirect('../jadwal_siakad.php');
            }
        }

        // Ambil mapping NIM -> telegram_user_id
        $nimMap = [];
        foreach ($pdo->query('SELECT nim, telegram_user_id FROM anggota')->fetchAll() as $a) {
            $nimMap[trim($a['nim'])] = (int)$a['telegram_user_id'];
        }

        $validDays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $rowsToInsert = [];
        $skipped = 0;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $nim = trim((string)($row[$colMap['NIM']] ?? ''));
            $hariRaw = ucfirst(strtolower(trim((string)($row[$colMap['HARI']] ?? ''))));
            $jm = str_replace('.', ':', trim((string)($row[$colMap['JAM_MULAI']] ?? '')));
            $js = str_replace('.', ':', trim((string)($row[$colMap['JAM_SELESAI']] ?? '')));
            $mk = isset($colMap['MATA_KULIAH']) ? trim((string)($row[$colMap['MATA_KULIAH']] ?? 'Perkuliahan Reguler')) : 'Perkuliahan Reguler';
            $ruang = isset($colMap['RUANG']) ? trim((string)($row[$colMap['RUANG']] ?? 'Kampus STMM')) : 'Kampus STMM';

            if (!isset($nimMap[$nim]) || !in_array($hariRaw, $validDays, true) || $jm === '' || $js === '') {
                $skipped++;
                continue;
            }

            if (strlen($jm) === 5) $jm .= ':00';
            if (strlen($js) === 5) $js .= ':00';

            $rowsToInsert[] = [
                'id'    => generate_id('JDW'),
                'uid'   => $nimMap[$nim],
                'hari'  => $hariRaw,
                'jm'    => $jm,
                'js'    => $js,
                'mk'    => $mk !== '' ? $mk : 'Perkuliahan Reguler',
                'ruang' => $ruang !== '' ? $ruang : 'Kampus STMM',
            ];
        }
        fclose($handle);

        if (count($rowsToInsert) === 0) {
            set_flash('warning', 'Tidak Ada Baris Valid', 'Tidak ada baris yang cocok dengan NIM anggota UKM di database (' . $skipped . ' baris dilewati).');
            redirect('../jadwal_siakad.php');
        }

        $pdo->beginTransaction();
        try {
            if ($replaceExisting) {
                $pdo->exec('DELETE FROM jadwal_kuliah');
            }
            $ins = $pdo->prepare(
                'INSERT INTO jadwal_kuliah (id_jadwal, telegram_user_id, hari, jam_mulai, jam_selesai, mata_kuliah, ruang)
                 VALUES (:id, :uid, :hari, :jm, :js, :mk, :ruang)'
            );
            foreach ($rowsToInsert as $item) {
                $ins->execute($item);
            }

            $fileHash = hash('sha256', $rawContent);
            $destName = date('Ymd_His_') . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            move_uploaded_file($tmpPath, UPLOAD_CSV_DIR . DIRECTORY_SEPARATOR . $destName);

            $dsStmt = $pdo->prepare(
                'INSERT INTO siakad_datasets (nama_file, semester_label, total_baris, file_hash, uploaded_by)
                 VALUES (:nama, :sem, :tot, :hash, :by)'
            );
            $dsStmt->execute([
                'nama' => $origName,
                'sem'  => $semesterLabel,
                'tot'  => count($rowsToInsert),
                'hash' => $fileHash,
                'by'   => $user['id_user'],
            ]);

            $pdo->commit();
            set_flash('success', 'Impor CSV Siakad Berhasil', count($rowsToInsert) . ' jadwal kuliah diimpor dan matriks irisan diperbarui (' . $skipped . ' baris dilewati).');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Gagal Memproses CSV', 'Terjadi kesalahan saat menyimpan jadwal ke database.');
        }
        redirect('../jadwal_siakad.php');

    case 'add_jadwal':
        $uid = (int)($_POST['telegram_user_id'] ?? 0);
        $hari = $_POST['hari'] ?? 'Rabu';
        $jm = trim($_POST['jam_mulai'] ?? '');
        $js = trim($_POST['jam_selesai'] ?? '');
        $mk = trim($_POST['mata_kuliah'] ?? 'Perkuliahan Reguler');
        $ruang = trim($_POST['ruang'] ?? 'Kampus STMM');

        if ($uid <= 0 || $jm === '' || $js === '' || !in_array($hari, ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'], true)) {
            set_flash('error', 'Input Jadwal Tidak Valid', 'Lengkapi anggota, hari, jam mulai, dan jam selesai.');
            redirect('../jadwal_siakad.php');
        }

        if (strlen($jm) === 5) $jm .= ':00';
        if (strlen($js) === 5) $js .= ':00';

        $stmt = $pdo->prepare(
            'INSERT INTO jadwal_kuliah (id_jadwal, telegram_user_id, hari, jam_mulai, jam_selesai, mata_kuliah, ruang)
             VALUES (:id, :uid, :hari, :jm, :js, :mk, :ruang)'
        );
        $stmt->execute([
            'id'    => generate_id('JDW'),
            'uid'   => $uid,
            'hari'  => $hari,
            'jm'    => $jm,
            'js'    => $js,
            'mk'    => $mk !== '' ? $mk : 'Perkuliahan Reguler',
            'ruang' => $ruang !== '' ? $ruang : 'Kampus STMM',
        ]);

        set_flash('success', 'Jadwal Kuliah Ditambahkan', 'Jadwal kuliah baru berhasil masuk ke kalkulasi matriks irisan.');
        redirect('../jadwal_siakad.php');

    case 'delete':
        $idJadwal = trim($_POST['id'] ?? '');
        if ($idJadwal !== '') {
            $del = $pdo->prepare('DELETE FROM jadwal_kuliah WHERE id_jadwal = :id');
            $del->execute(['id' => $idJadwal]);
            set_flash('success', 'Jadwal Kuliah Dihapus', 'Entri jadwal kuliah dihapus dari analisis irisan.');
        }
        redirect('../jadwal_siakad.php');

    case 'broadcast_schedule':
        $hari = trim($_POST['hari'] ?? 'Rabu');
        $jamMulai = trim($_POST['jam_mulai'] ?? '18:30:00');
        $jamSelesai = trim($_POST['jam_selesai'] ?? '21:00:00');
        $rankLabel = trim($_POST['rank_label'] ?? 'Rekomendasi Optimal');

        // Hitung tanggal berikutnya untuk hari yang dipilih
        $dayMap = [
            'Senin'  => 'next Monday',
            'Selasa' => 'next Tuesday',
            'Rabu'   => 'next Wednesday',
            'Kamis'  => 'next Thursday',
            'Jumat'  => 'next Friday',
            'Sabtu'  => 'next Saturday',
        ];
        $targetDate = date('Y-m-d', strtotime($dayMap[$hari] ?? 'next Wednesday'));
        $tenggat = date('H:i:s', strtotime($targetDate . ' ' . $jamMulai) + (LATE_THRESHOLD_MINUTES * 60));

        $countRes = (int)$pdo->query('SELECT COUNT(*) FROM sesi_latihan')->fetchColumn() + 1;
        $newId = generate_id('SESI');
        $kode = '#' . $countRes . ' Terjadwal';
        $judul = 'Latihan Rutin #' . $countRes . ' (' . $hari . ' - ' . $rankLabel . ')';

        $ins = $pdo->prepare(
            'INSERT INTO sesi_latihan (id_sesi, kode_sesi, judul_sesi, tanggal, jam_mulai, jam_selesai, tenggat_absen, nama_lapangan, pelatih_nama, latitude, longitude, radius_toleransi_meter, status_sesi)
             VALUES (:id, :kode, :judul, :tgl, :jm, :js, :tg, :lap, :pel, :lat, :lng, :rad, "Terjadwal")'
        );
        $ins->execute([
            'id'    => $newId,
            'kode'  => $kode,
            'judul' => $judul,
            'tgl'   => $targetDate,
            'jm'    => $jamMulai,
            'js'    => $jamSelesai,
            'tg'    => $tenggat,
            'lap'   => GOR_NAME,
            'pel'   => 'Coach Joko Susilo',
            'lat'   => GOR_LAT,
            'lng'   => GOR_LNG,
            'rad'   => GOR_RADIUS_DEFAULT,
        ]);

        $log = $pdo->prepare(
            'INSERT INTO bot_logs (command_name, target_sesi_id, pesan_output, executed_by)
             VALUES ("/susunjadwal", :sesi, :msg, :by)'
        );
        $log->execute([
            'sesi' => $newId,
            'msg'  => 'Sesi latihan ' . $hari . ' (' . format_tanggal_id($targetDate) . ' ' . substr($jamMulai, 0, 5) . '–' . substr($jamSelesai, 0, 5) . ' WIB) dijadwalkan & disiarkan ke @FutsalMate_STMM_Bot.',
            'by'   => $user['id_user'],
        ]);

        set_flash('success', 'Jadwal Ditetapkan & Disiarkan', 'Sesi latihan ' . $hari . ' (' . format_tanggal_id($targetDate) . ') berhasil dibuat dan tercatat di log broadcast Telegram.');
        redirect('../jadwal_siakad.php');

    default:
        set_flash('error', 'Aksi Tidak Dikenal', 'Permintaan aksi jadwal tidak valid.');
        redirect('../jadwal_siakad.php');
}
