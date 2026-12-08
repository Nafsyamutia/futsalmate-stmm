<?php
declare(strict_types=1);

/**
 * Konfigurasi koneksi database MySQL menggunakan PDO (default XAMPP).
 * Dilengkapi auto-inisialisasi skema dari database.sql jika database/tabel belum ada.
 */
define('DB_HOST', 'localhost');
define('DB_NAME', 'futsalmate_stmm');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function initialize_database_from_sql(PDO $pdo): void
{
    $sqlFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('File database.sql tidak ditemukan di direktori proyek.');
    }

    $rawSql = file_get_contents($sqlFile);
    if ($rawSql === false) {
        throw new RuntimeException('Gagal membaca file database.sql.');
    }

    // Hapus baris komentar SQL (-- ...)
    $lines = preg_split('/\r\n|\r|\n/', $rawSql) ?: [];
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '--')) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);

    // Pisahkan per statement pada titik koma di akhir baris
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $cleanSql) ?: [];
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        $pdo->exec($stmt);
    }
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        // Koneksi ke server MySQL terlebih dahulu agar bisa cek/buat database jika belum ada
        $serverDsn = sprintf('mysql:host=%s;charset=%s', DB_HOST, DB_CHARSET);
        $pdo = new PDO($serverDsn, DB_USER, DB_PASS, $options);

        // Pastikan database ada
        $stmtDb = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :db');
        $stmtDb->execute(['db' => DB_NAME]);
        $dbExists = (bool)$stmtDb->fetchColumn();

        if (!$dbExists) {
            initialize_database_from_sql($pdo);
        } else {
            $pdo->exec('USE `' . DB_NAME . '`');
            // Cek apakah tabel inti (users) sudah ada; jika belum, jalankan database.sql
            $tblCheck = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
            if (!$tblCheck) {
                initialize_database_from_sql($pdo);
            }
        }

        return $pdo;
    } catch (Throwable $e) {
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi / Inisialisasi Database Gagal</title>';
        echo '<style>body{font-family:Inter,sans-serif;background:#f7f9fb;color:#191c1e;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}';
        echo '.card{background:#fff;border:1px solid #e0e3e5;border-radius:12px;max-width:580px;padding:24px;box-shadow:0 4px 12px rgba(0,0,0,.05);}h2{margin-top:0;color:#ba1a1a;}code{background:#eceef0;padding:2px 6px;border-radius:4px;}</style></head><body>';
        echo '<div class="card"><h2>Koneksi / Inisialisasi Database Gagal</h2>';
        echo '<p>Pastikan service <strong>MySQL</strong> di XAMPP Control Panel sudah berjalan dan file <code>database.sql</code> tersedia untuk database <code>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code>.</p>';
        echo '<p style="font-size:13px;color:#3c4a42;">Detail teknis: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        echo '</div></body></html>';
        exit;
    }
}
