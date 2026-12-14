<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/env.php';

define('APP_NAME', 'FutsalMate STMM');
define('APP_ENV', env_get('APP_ENV', 'production'));
define('GEMINI_API_KEY', env_get('GEMINI_API_KEY', ''));
define('GEMINI_MODEL', env_get('GEMINI_MODEL', 'gemini-2.5-flash'));
define('GEMINI_ENDPOINT', env_get('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models'));
define('GEMINI_TIMEOUT_SECONDS', max(4, (int)env_get('GEMINI_TIMEOUT_SECONDS', '12')));
define('GEMINI_RATE_LIMIT_PER_MIN', max(5, (int)env_get('GEMINI_RATE_LIMIT_PER_MIN', '20')));
define('GEMINI_DAILY_TOKEN_BUDGET', max(5000, (int)env_get('GEMINI_DAILY_TOKEN_BUDGET', '100000')));
define('GOOGLE_MAPS_API_KEY', env_get('GOOGLE_MAPS_API_KEY', ''));
define('GOOGLE_MAPS_JS_ENABLED', filter_var(env_get('GOOGLE_MAPS_JS_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN));
define('TELEGRAM_BOT_TOKEN', env_get('TELEGRAM_BOT_TOKEN', ''));
define('TELEGRAM_BOT_USERNAME', env_get('TELEGRAM_BOT_USERNAME', '@FutsalMate_STMM_Bot'));
define('GOR_NAME', 'AYWS Futsal & Sports Center');
define('GOR_LAT', -7.795397);
define('GOR_LNG', 110.329550);
define('GOR_RADIUS_DEFAULT', 100);
define('LATE_THRESHOLD_MINUTES', 15);
define('ROOT_DIR', dirname(__DIR__));
define('KB_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'knowledge_base');
define('UPLOAD_IZIN_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti_izin');
define('UPLOAD_CSV_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'csv_siakad');
define('UPLOAD_PROFIL_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profil');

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
 * Mengembalikan URL foto profil anggota (file upload atau avatar SVG berinisial).
 */
function member_avatar_url(string $name, ?string $fotoProfil = null, int|string $seed = 0): string
{
    if (!empty($fotoProfil)) {
        $safe = basename($fotoProfil);
        if (is_file(UPLOAD_PROFIL_DIR . DIRECTORY_SEPARATOR . $safe)) {
            return 'uploads/profil/' . $safe;
        }
    }
    $palette = [
        ['#059669', '#34d399'],
        ['#0284c7', '#38bdf8'],
        ['#2563eb', '#60a5fa'],
        ['#4f46e5', '#818cf8'],
        ['#7c3aed', '#a78bfa'],
        ['#0d9488', '#2dd4bf'],
        ['#d97706', '#fbbf24'],
    ];
    $idx = abs((int)crc32((string)$seed . $name)) % count($palette);
    [$c1, $c2] = $palette[$idx];
    $ini = htmlspecialchars(initials($name), ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0%" stop-color="' . $c1 . '"/><stop offset="100%" stop-color="' . $c2 . '"/>'
        . '</linearGradient></defs>'
        . '<rect width="80" height="80" rx="40" fill="url(#g)"/>'
        . '<circle cx="40" cy="27" r="12" fill="rgba(255,255,255,0.28)"/>'
        . '<path d="M18 68c2-13 11-20 22-20s20 7 22 20" fill="rgba(255,255,255,0.28)"/>'
        . '<text x="40" y="48" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="24" fill="#ffffff">' . $ini . '</text>'
        . '</svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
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
