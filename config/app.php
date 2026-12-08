<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'FutsalMate STMM');
define('GOR_NAME', 'AYWS Futsal & Sports Center');
define('GOR_LAT', -7.795397);
define('GOR_LNG', 110.329550);
define('GOR_RADIUS_DEFAULT', 100);
define('LATE_THRESHOLD_MINUTES', 15);
define('ROOT_DIR', dirname(__DIR__));
define('KB_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'knowledge_base');
define('UPLOAD_IZIN_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti_izin');
define('UPLOAD_CSV_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'csv_siakad');

/**
 * Escape output HTML untuk mencegah XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan token CSRF dan menyimpannya di session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        set_flash('error', 'Validasi Keamanan Gagal', 'Token sesi tidak valid atau kadaluarsa. Silakan muat ulang halaman.');
        $ref = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $ref);
        exit;
    }
}

/**
 * Flash notification helper.
 */
function set_flash(string $type, string $title, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // success | error | warning | info
        'title'   => $title,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

/**
 * Mengambil 2 huruf inisial nama.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (count($parts) === 0 || $parts[0] === '') {
        return 'FM';
    }
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }
    return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
}

/**
 * Format tanggal bahasa Indonesia ringkas.
 */
function format_tanggal_id(?string $date): string
{
    if (empty($date)) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $hari[(int)date('w', $ts)] . ', ' . date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function format_jam_wib(?string $datetime): string
{
    if (empty($datetime)) {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    return date('H:i:s', $ts) . ' WIB';
}

function generate_id(string $prefix = 'ID'): string
{
    return strtoupper($prefix) . '-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
}
