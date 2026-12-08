<?php
declare(strict_types=1);

/**
 * Helper autentikasi & kontrol hak akses berbasis role.
 */

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id_user']);
}

function is_admin_or_coach(): bool
{
    $role = $_SESSION['user']['role'] ?? '';
    return in_array($role, ['Admin_Pengurus', 'Pelatih'], true);
}

function require_login(string $prefix = ''): array
{
    if (!is_logged_in()) {
        set_flash('warning', 'Autentikasi Diperlukan', 'Silakan login terlebih dahulu untuk mengakses dashboard FutsalMate STMM.');
        redirect($prefix . 'login.php');
    }
    return $_SESSION['user'];
}

function require_admin_or_coach(string $redirectTo = 'index.php'): void
{
    require_login();
    if (!is_admin_or_coach()) {
        set_flash('error', 'Akses Dibatasi', 'Fitur ini hanya dapat diakses oleh Pengurus Harian atau Pelatih.');
        redirect($redirectTo);
    }
}

function attempt_login(PDO $pdo, string $username, string $password): bool
{
    $stmt = $pdo->prepare(
        'SELECT u.*, a.nim, a.prodi, a.posisi, a.username_telegram
         FROM users u
         LEFT JOIN anggota a ON a.telegram_user_id = u.telegram_user_id
         WHERE u.username = :username AND u.is_active = 1
         LIMIT 1'
    );
    $stmt->execute(['username' => trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    $upd = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id_user = :id');
    $upd->execute(['id' => $user['id_user']]);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id_user'           => (int)$user['id_user'],
        'telegram_user_id'  => $user['telegram_user_id'] ? (int)$user['telegram_user_id'] : null,
        'username'          => $user['username'],
        'nama_tampilan'     => $user['nama_tampilan'],
        'role'              => $user['role'],
        'nim'               => $user['nim'] ?? '-',
        'prodi'             => $user['prodi'] ?? 'UKM Futsal STMM',
        'posisi'            => $user['posisi'] ?? '-',
        'username_telegram' => $user['username_telegram'] ?? '-',
    ];
    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
