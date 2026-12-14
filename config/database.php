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

function ensure_ai_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `ai_conversations` (
          `id_conv` VARCHAR(36) NOT NULL,
          `id_user` INT NOT NULL,
          `feature` VARCHAR(40) NOT NULL DEFAULT 'assistant',
          `title` VARCHAR(160) NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_conv`),
          KEY `idx_aiconv_user` (`id_user`),
          CONSTRAINT `fk_aiconv_user` FOREIGN KEY (`id_user`)
            REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `ai_messages` (
          `id_msg` BIGINT NOT NULL AUTO_INCREMENT,
          `id_conv` VARCHAR(36) NOT NULL,
          `role` ENUM('user','model') NOT NULL,
          `content` MEDIUMTEXT NOT NULL,
          `model` VARCHAR(80) NULL,
          `tokens_used` INT NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_msg`),
          KEY `idx_aimsg_conv` (`id_conv`),
          CONSTRAINT `fk_aimsg_conv` FOREIGN KEY (`id_conv`)
            REFERENCES `ai_conversations` (`id_conv`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `ai_usage_logs` (
          `id_log` BIGINT NOT NULL AUTO_INCREMENT,
          `id_user` INT NULL,
          `feature` VARCHAR(50) NOT NULL,
          `model` VARCHAR(80) NOT NULL,
          `status` ENUM('success','fallback','rate_limited','error','unconfigured') NOT NULL,
          `http_code` SMALLINT NOT NULL DEFAULT 0,
          `response_time_ms` INT NOT NULL DEFAULT 0,
          `prompt_tokens` INT NOT NULL DEFAULT 0,
          `candidates_tokens` INT NOT NULL DEFAULT 0,
          `total_tokens` INT NOT NULL DEFAULT 0,
          `error_message` VARCHAR(255) NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_log`),
          KEY `idx_ailog_created` (`created_at`),
          KEY `idx_ailog_feature` (`feature`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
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

        // Pastikan kolom foto_profil tersedia di tabel anggota pada DB lama
        $colCheck = $pdo->query("SHOW COLUMNS FROM `anggota` LIKE 'foto_profil'")->fetchColumn();
        if (!$colCheck) {
            $pdo->exec("ALTER TABLE `anggota` ADD COLUMN `foto_profil` VARCHAR(255) NULL DEFAULT NULL AFTER `role`");
        }

        // Pastikan tabel AI (conversations, messages, usage_logs) tersedia pada DB lama
        ensure_ai_schema($pdo);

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
