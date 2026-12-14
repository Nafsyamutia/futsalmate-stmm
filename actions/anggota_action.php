<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';

require_admin_or_coach('../anggota.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../anggota.php');
}
verify_csrf();

$pdo = get_pdo();
$action = $_POST['action'] ?? '';

/**
 * Helper upload foto profil anggota (jpg/png/webp <= 2MB).
 */
function handle_profile_photo_upload(int $tgId): ?string
{
    if (empty($_FILES['foto_profil']['tmp_name']) || ($_FILES['foto_profil']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $maxBytes = 2 * 1024 * 1024;
    if ((int)($_FILES['foto_profil']['size'] ?? 0) > $maxBytes) {
        return null;
    }
    $ext = strtolower(pathinfo((string)($_FILES['foto_profil']['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        return null;
    }
    if (!is_dir(UPLOAD_PROFIL_DIR)) {
        mkdir(UPLOAD_PROFIL_DIR, 0775, true);
    }
    $filename = 'avatar_' . $tgId . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
    $dest = UPLOAD_PROFIL_DIR . DIRECTORY_SEPARATOR . $filename;
    if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $dest)) {
        return $filename;
    }
    return null;
}

switch ($action) {
    case 'create_anggota':
        $tgId = (int)($_POST['telegram_user_id'] ?? 0);
        $tgUser = trim($_POST['username_telegram'] ?? '');
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $nim = trim($_POST['nim'] ?? '');
        $prodi = trim($_POST['prodi'] ?? '');
        $semester = max(1, min(14, (int)($_POST['semester'] ?? 3)));
        $posisi = trim($_POST['posisi'] ?? 'Flank');
        $isKapten = !empty($_POST['is_kapten']) ? 1 : 0;
        $role = $_POST['role'] ?? 'Anggota_Umum';
        $createLogin = !empty($_POST['create_login']);
        $loginUsername = trim($_POST['login_username'] ?? '');
        $loginPassword = (string)($_POST['login_password'] ?? 'anggota123');

        if ($tgId <= 0 || $tgUser === '' || $nama === '' || $nim === '' || $prodi === '') {
            set_flash('error', 'Data Belum Lengkap', 'Telegram User ID, Username Telegram, Nama Lengkap, NIM, dan Prodi wajib diisi.');
            redirect('../anggota.php');
        }
        if (!str_starts_with($tgUser, '@')) {
            $tgUser = '@' . $tgUser;
        }
        $allowedRoles = ['Admin_Pengurus', 'Pelatih', 'Anggota_Inti', 'Anggota_Umum'];
        if (!in_array($role, $allowedRoles, true)) {
            $role = 'Anggota_Umum';
        }

        try {
            $pdo->beginTransaction();
            $uploadedPhoto = handle_profile_photo_upload($tgId);
            $stmt = $pdo->prepare(
                'INSERT INTO anggota (telegram_user_id, username_telegram, nama_lengkap, nim, prodi, semester, posisi, is_kapten, role, foto_profil)
                 VALUES (:tgid, :tguser, :nama, :nim, :prodi, :sem, :pos, :kap, :role, :foto)'
            );
            $stmt->execute([
                'tgid'   => $tgId,
                'tguser' => $tgUser,
                'nama'   => $nama,
                'nim'    => $nim,
                'prodi'  => $prodi,
                'sem'    => $semester,
                'pos'    => $posisi,
                'kap'    => $isKapten,
                'role'   => $role,
                'foto'   => $uploadedPhoto,
            ]);

            if ($createLogin && $loginUsername !== '') {
                $uStmt = $pdo->prepare(
                    'INSERT INTO users (telegram_user_id, username, password_hash, nama_tampilan, role, is_active)
                     VALUES (:tgid, :uname, :hash, :nama, :role, 1)'
                );
                $uStmt->execute([
                    'tgid'  => $tgId,
                    'uname' => $loginUsername,
                    'hash'  => password_hash($loginPassword !== '' ? $loginPassword : 'anggota123', PASSWORD_DEFAULT),
                    'nama'  => $nama,
                    'role'  => $role,
                ]);
            }

            $pdo->commit();
            set_flash('success', 'Anggota Ditambahkan', $nama . ' (NIM ' . $nim . ') berhasil didaftarkan.');
        } catch (PDOException $e) {
            $pdo->rollBack();
            set_flash('error', 'Gagal Menyimpan Anggota', 'Telegram ID, Username, atau NIM mungkin sudah terdaftar.');
        }
        redirect('../anggota.php');

    case 'update_anggota':
        $tgId = (int)($_POST['telegram_user_id'] ?? 0);
        $tgUser = trim($_POST['username_telegram'] ?? '');
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $nim = trim($_POST['nim'] ?? '');
        $prodi = trim($_POST['prodi'] ?? '');
        $semester = max(1, min(14, (int)($_POST['semester'] ?? 3)));
        $posisi = trim($_POST['posisi'] ?? 'Flank');
        $isKapten = !empty($_POST['is_kapten']) ? 1 : 0;
        $role = $_POST['role'] ?? 'Anggota_Umum';

        if ($tgId <= 0 || $nama === '' || $nim === '') {
            set_flash('error', 'Data Tidak Valid', 'ID anggota, nama, dan NIM wajib diisi.');
            redirect('../anggota.php');
        }
        if (!str_starts_with($tgUser, '@')) {
            $tgUser = '@' . $tgUser;
        }

        try {
            $uploadedPhoto = handle_profile_photo_upload($tgId);
            if ($uploadedPhoto !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE anggota
                     SET username_telegram = :tguser, nama_lengkap = :nama, nim = :nim,
                         prodi = :prodi, semester = :sem, posisi = :pos, is_kapten = :kap, role = :role, foto_profil = :foto
                     WHERE telegram_user_id = :tgid'
                );
                $params = [
                    'tguser' => $tgUser,
                    'nama'   => $nama,
                    'nim'    => $nim,
                    'prodi'  => $prodi,
                    'sem'    => $semester,
                    'pos'    => $posisi,
                    'kap'    => $isKapten,
                    'role'   => $role,
                    'foto'   => $uploadedPhoto,
                    'tgid'   => $tgId,
                ];
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE anggota
                     SET username_telegram = :tguser, nama_lengkap = :nama, nim = :nim,
                         prodi = :prodi, semester = :sem, posisi = :pos, is_kapten = :kap, role = :role
                     WHERE telegram_user_id = :tgid'
                );
                $params = [
                    'tguser' => $tgUser,
                    'nama'   => $nama,
                    'nim'    => $nim,
                    'prodi'  => $prodi,
                    'sem'    => $semester,
                    'pos'    => $posisi,
                    'kap'    => $isKapten,
                    'role'   => $role,
                    'tgid'   => $tgId,
                ];
            }
            $stmt->execute($params);

            // Sinkronkan nama & role ke users jika terhubung
            $uUpd = $pdo->prepare('UPDATE users SET nama_tampilan = :nama, role = :role WHERE telegram_user_id = :tgid');
            $uUpd->execute(['nama' => $nama, 'role' => $role, 'tgid' => $tgId]);

            set_flash('success', 'Data Anggota Diperbarui', 'Perubahan profil ' . $nama . ' telah disimpan.');
        } catch (PDOException $e) {
            set_flash('error', 'Gagal Memperbarui Anggota', 'NIM atau username Telegram bentrok dengan anggota lain.');
        }
        redirect('../anggota.php');

    case 'delete':
        $tgId = (int)($_POST['id'] ?? 0);
        if ($tgId > 0) {
            if ((int)(current_user()['telegram_user_id'] ?? 0) === $tgId) {
                set_flash('error', 'Tidak Dapat Menghapus Diri Sendiri', 'Anda sedang login menggunakan akun anggota ini.');
                redirect('../anggota.php');
            }
            $del = $pdo->prepare('DELETE FROM anggota WHERE telegram_user_id = :id');
            $del->execute(['id' => $tgId]);
            set_flash('success', 'Anggota Dihapus', 'Data anggota beserta histori jadwal & presensinya telah dihapus.');
        }
        redirect('../anggota.php');

    default:
        set_flash('error', 'Aksi Tidak Dikenal', 'Perintah manajemen anggota tidak valid.');
        redirect('../anggota.php');
}
