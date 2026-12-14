-- ============================================================================
-- Database: futsalmate_stmm
-- Sistem Informasi Manajemen Presensi GPS, Jadwal Siakad, Izin & SOP RAG
-- Mitra: UKM Futsal MMTC Yogyakarta (Sekolah Tinggi Multi Media "MMTC")
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `futsalmate_stmm`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `futsalmate_stmm`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `ai_usage_logs`;
DROP TABLE IF EXISTS `ai_messages`;
DROP TABLE IF EXISTS `ai_conversations`;
DROP TABLE IF EXISTS `bot_logs`;
DROP TABLE IF EXISTS `presensi`;
DROP TABLE IF EXISTS `jadwal_kuliah`;
DROP TABLE IF EXISTS `siakad_datasets`;
DROP TABLE IF EXISTS `sesi_latihan`;
DROP TABLE IF EXISTS `knowledge_sop`;
DROP TABLE IF EXISTS `berita_acara_configs`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `anggota`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Tabel anggota
-- ----------------------------------------------------------------------------
CREATE TABLE `anggota` (
  `telegram_user_id` BIGINT NOT NULL,
  `username_telegram` VARCHAR(100) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nim` VARCHAR(30) NOT NULL,
  `prodi` VARCHAR(100) NOT NULL,
  `semester` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `posisi` VARCHAR(50) NOT NULL DEFAULT 'Flank',
  `is_kapten` TINYINT(1) NOT NULL DEFAULT 0,
  `role` ENUM('Admin_Pengurus','Pelatih','Anggota_Inti','Anggota_Umum') NOT NULL DEFAULT 'Anggota_Umum',
  `foto_profil` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`telegram_user_id`),
  UNIQUE KEY `uq_anggota_username` (`username_telegram`),
  UNIQUE KEY `uq_anggota_nim` (`nim`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel users (Autentikasi Web Dashboard)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id_user` INT NOT NULL AUTO_INCREMENT,
  `telegram_user_id` BIGINT NULL,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `nama_tampilan` VARCHAR(120) NOT NULL,
  `role` ENUM('Admin_Pengurus','Pelatih','Anggota_Inti','Anggota_Umum') NOT NULL DEFAULT 'Anggota_Umum',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_anggota` (`telegram_user_id`),
  CONSTRAINT `fk_users_anggota` FOREIGN KEY (`telegram_user_id`)
    REFERENCES `anggota` (`telegram_user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel siakad_datasets
-- ----------------------------------------------------------------------------
CREATE TABLE `siakad_datasets` (
  `id_dataset` INT NOT NULL AUTO_INCREMENT,
  `nama_file` VARCHAR(150) NOT NULL,
  `semester_label` VARCHAR(80) NOT NULL DEFAULT 'Semester Ganjil 2024/2025',
  `total_baris` INT NOT NULL DEFAULT 0,
  `file_hash` VARCHAR(64) NOT NULL,
  `uploaded_by` INT NULL,
  `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_dataset`),
  KEY `idx_siakad_user` (`uploaded_by`),
  CONSTRAINT `fk_siakad_user` FOREIGN KEY (`uploaded_by`)
    REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel jadwal_kuliah
-- ----------------------------------------------------------------------------
CREATE TABLE `jadwal_kuliah` (
  `id_jadwal` VARCHAR(36) NOT NULL,
  `telegram_user_id` BIGINT NOT NULL,
  `hari` ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
  `jam_mulai` TIME NOT NULL,
  `jam_selesai` TIME NOT NULL,
  `mata_kuliah` VARCHAR(120) NOT NULL DEFAULT 'Perkuliahan Reguler',
  `ruang` VARCHAR(80) NOT NULL DEFAULT 'Gedung Kuliah STMM',
  PRIMARY KEY (`id_jadwal`),
  KEY `idx_jadwal_anggota` (`telegram_user_id`),
  KEY `idx_jadwal_hari` (`hari`, `jam_mulai`, `jam_selesai`),
  CONSTRAINT `fk_jadwal_anggota` FOREIGN KEY (`telegram_user_id`)
    REFERENCES `anggota` (`telegram_user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel sesi_latihan
-- ----------------------------------------------------------------------------
CREATE TABLE `sesi_latihan` (
  `id_sesi` VARCHAR(36) NOT NULL,
  `kode_sesi` VARCHAR(40) NOT NULL,
  `judul_sesi` VARCHAR(150) NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_mulai` TIME NOT NULL,
  `jam_selesai` TIME NOT NULL,
  `tenggat_absen` TIME NOT NULL,
  `nama_lapangan` VARCHAR(120) NOT NULL DEFAULT 'AYWS Futsal & Sports Center',
  `pelatih_nama` VARCHAR(100) NOT NULL DEFAULT 'Coach Joko Susilo',
  `latitude` DECIMAL(10,7) NOT NULL DEFAULT -7.795397,
  `longitude` DECIMAL(10,7) NOT NULL DEFAULT 110.329550,
  `radius_toleransi_meter` INT NOT NULL DEFAULT 100,
  `status_sesi` ENUM('Terjadwal','Aktif','Selesai') NOT NULL DEFAULT 'Terjadwal',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_sesi`),
  KEY `idx_sesi_status` (`status_sesi`, `tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel presensi
-- ----------------------------------------------------------------------------
CREATE TABLE `presensi` (
  `id_presensi` VARCHAR(36) NOT NULL,
  `id_sesi` VARCHAR(36) NOT NULL,
  `telegram_user_id` BIGINT NOT NULL,
  `status` ENUM('Terdaftar','Hadir','Terlambat','Izin','Tanpa_Keterangan') NOT NULL DEFAULT 'Terdaftar',
  `waktu_checkin` DATETIME NULL,
  `latitude_checkin` DECIMAL(10,7) NULL,
  `longitude_checkin` DECIMAL(10,7) NULL,
  `jarak_gps_meter` DECIMAL(8,2) NULL,
  `waktu_checkout` DATETIME NULL,
  `alasan_izin` TEXT NULL,
  `kategori_izin` ENUM('Kuliah_Siakad','Sakit','Tugas_Kampus','Lainnya') NULL,
  `lampiran_bukti` VARCHAR(255) NULL,
  `status_verifikasi_izin` ENUM('Menunggu','Disetujui','Ditolak','Butuh_Bukti') NULL,
  `catatan_admin` TEXT NULL,
  `is_manual_override` TINYINT(1) NOT NULL DEFAULT 0,
  `verified_by` INT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_presensi`),
  UNIQUE KEY `uq_presensi_sesi_anggota` (`id_sesi`, `telegram_user_id`),
  KEY `idx_presensi_status` (`status`, `status_verifikasi_izin`),
  KEY `idx_presensi_anggota` (`telegram_user_id`),
  CONSTRAINT `fk_presensi_sesi` FOREIGN KEY (`id_sesi`)
    REFERENCES `sesi_latihan` (`id_sesi`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_presensi_anggota` FOREIGN KEY (`telegram_user_id`)
    REFERENCES `anggota` (`telegram_user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_presensi_verifier` FOREIGN KEY (`verified_by`)
    REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel knowledge_sop
-- ----------------------------------------------------------------------------
CREATE TABLE `knowledge_sop` (
  `id_dokumen` VARCHAR(36) NOT NULL,
  `topik` VARCHAR(150) NOT NULL,
  `pasal` VARCHAR(80) NULL,
  `kata_kunci` VARCHAR(255) NULL,
  `isi_sop` TEXT NOT NULL,
  `file_sumber` VARCHAR(150) NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_dokumen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Tabel bot_logs
-- ----------------------------------------------------------------------------
CREATE TABLE `bot_logs` (
  `id_log` INT NOT NULL AUTO_INCREMENT,
  `command_name` VARCHAR(80) NOT NULL,
  `target_sesi_id` VARCHAR(36) NULL,
  `pesan_output` TEXT NOT NULL,
  `executed_by` INT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_log`),
  KEY `idx_botlogs_sesi` (`target_sesi_id`),
  CONSTRAINT `fk_botlogs_sesi` FOREIGN KEY (`target_sesi_id`)
    REFERENCES `sesi_latihan` (`id_sesi`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_botlogs_user` FOREIGN KEY (`executed_by`)
    REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Tabel berita_acara_configs
-- ----------------------------------------------------------------------------
CREATE TABLE `berita_acara_configs` (
  `id_config` INT NOT NULL DEFAULT 1,
  `nomor_surat` VARCHAR(100) NOT NULL,
  `periode_label` VARCHAR(100) NOT NULL,
  `penandatangan_1_nama` VARCHAR(100) NOT NULL,
  `penandatangan_1_jabatan` VARCHAR(120) NOT NULL,
  `penandatangan_2_nama` VARCHAR(100) NOT NULL,
  `penandatangan_2_jabatan` VARCHAR(120) NOT NULL,
  `kolom_aktif_json` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_config`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Tabel ai_conversations
-- ----------------------------------------------------------------------------
CREATE TABLE `ai_conversations` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Tabel ai_messages
-- ----------------------------------------------------------------------------
CREATE TABLE `ai_messages` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. Tabel ai_usage_logs (Monitoring & Rate Limiting)
-- ----------------------------------------------------------------------------
CREATE TABLE `ai_usage_logs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEEDER DATA AWAL
-- ============================================================================

-- 1. Anggota UKM Futsal MMTC Yogyakarta (16 Atlet & Pengurus/Pelatih)
INSERT INTO `anggota`
(`telegram_user_id`, `username_telegram`, `nama_lengkap`, `nim`, `prodi`, `semester`, `posisi`, `is_kapten`, `role`) VALUES
(1001001, '@yusuf_anrula', 'Yusuf Anrula Iputra', '025241461210', 'Manajemen Informasi Komunikasi', 5, 'Flank', 0, 'Admin_Pengurus'),
(1001002, '@nafsya_amelia', 'Nafsya Amelia Sari Mutia', '025241461139', 'Manajemen Produksi Siaran', 5, 'Anchor', 0, 'Admin_Pengurus'),
(1001003, '@azhra_zukhruf', 'Azhra Zukhruf Kessuma', '025141461200', 'Animasi', 5, 'Flank', 0, 'Admin_Pengurus'),
(1001004, '@coach_joko', 'Coach Joko Susilo', 'PELATIH-001', 'Manajemen Produksi Siaran', 7, 'Pelatih', 0, 'Pelatih'),
(1001005, '@rafi_pratama', 'Rafi Pratama', '025241461145', 'Manajemen Produksi Siaran', 7, 'Pivot', 1, 'Anggota_Inti'),
(1001006, '@bagus_santoso', 'Bagus Santoso', '025141461208', 'Animasi', 3, 'Kiper', 0, 'Anggota_Inti'),
(1001007, '@dimas_nugroho', 'Dimas Nugroho', '025241461188', 'Manajemen Teknik Studio Produksi', 5, 'Flank', 0, 'Anggota_Inti'),
(1001008, '@alif_fatur', 'Alif Faturrohman', '025241461304', 'Animasi', 3, 'Flank', 0, 'Anggota_Inti'),
(1001009, '@fadhil_rizqi', 'Fadhil Rizqi Hidayat', '230217019', 'Manajemen Informasi Komunikasi', 3, 'Anchor', 0, 'Anggota_Inti'),
(1001010, '@rian_pratama', 'Rian Pratama', '230217088', 'Animasi', 3, 'Pivot', 0, 'Anggota_Umum'),
(1001011, '@moch_farel', 'Mochamad Farel', '025241461118', 'Animasi', 3, 'Kiper', 0, 'Anggota_Inti'),
(1001012, '@ilham_ramadhan', 'Ilham Ramadhan', '025241461151', 'Manajemen Produksi Siaran', 5, 'Kiper', 0, 'Anggota_Inti'),
(1001013, '@fajar_budi', 'Fajar Budiman', '025241461162', 'Manajemen Teknik Studio Produksi', 5, 'Anchor', 0, 'Anggota_Inti'),
(1001014, '@dimas_anggoro', 'Dimas Anggoro Prasetyo', '220215102', 'Animasi', 5, 'Flank', 0, 'Anggota_Inti'),
(1001015, '@bagas_wicak', 'Bagas Wicaksono', '22013098', 'Animasi', 3, 'Flank', 0, 'Anggota_Umum'),
(1001016, '@reza_maulana', 'Reza Maulana Syah', '22013054', 'Animasi', 3, 'Pivot', 0, 'Anggota_Umum'),
(1001017, '@tegar_alamsyah', 'Tegar Alamsyah', '22013112', 'Animasi', 3, 'Flank', 0, 'Anggota_Umum'),
(1001018, '@bayu_wicaksono', 'Bayu Wicaksono', '220215133', 'Manajemen Informasi Komunikasi', 5, 'Anchor', 0, 'Anggota_Inti');

-- 2. Users Login Web Dashboard
-- Password default:
-- admin    -> admin123
-- pelatih  -> pelatih123
-- anggota  -> anggota123
INSERT INTO `users` (`id_user`, `telegram_user_id`, `username`, `password_hash`, `nama_tampilan`, `role`, `is_active`) VALUES
(1, 1001001, 'admin', '$2y$10$65AoaB64wHy3FiiS27usHOzc66cE6jmlQ/HdkSkJNHV6KchfwRqxC', 'Yusuf Anrula Iputra', 'Admin_Pengurus', 1),
(2, 1001004, 'pelatih', '$2y$10$ddNNtJrK/8jT4BH//KwuauCdNryd85OUQHebWOquX.wACREmX4Yjm', 'Coach Joko Susilo', 'Pelatih', 1),
(3, 1001005, 'rafi', '$2y$10$PHBiBNONOHH8oPovWjXbzeeLg4tbbfN/yME8HCCLglCBSJy3dib7K', 'Rafi Pratama', 'Anggota_Inti', 1),
(4, 1001008, 'alif', '$2y$10$PHBiBNONOHH8oPovWjXbzeeLg4tbbfN/yME8HCCLglCBSJy3dib7K', 'Alif Faturrohman', 'Anggota_Inti', 1);

-- 3. Dataset CSV Siakad Aktif
INSERT INTO `siakad_datasets` (`id_dataset`, `nama_file`, `semester_label`, `total_baris`, `file_hash`, `uploaded_by`) VALUES
(1, 'Jadwal_Kuliah_Ganjil_2024_2025.csv', 'Semester Ganjil 2024/2025', 22, '84a7e94f92ab11d3c01e4a928f1b77c0', 1);

-- 4. Jadwal Kuliah Anggota (untuk Analisis Irisan Siakad & Heatmap Senin-Sabtu 16:00-22:00)
INSERT INTO `jadwal_kuliah` (`id_jadwal`, `telegram_user_id`, `hari`, `jam_mulai`, `jam_selesai`, `mata_kuliah`, `ruang`) VALUES
('JDW-001', 1001001, 'Senin', '16:00:00', '18:00:00', 'Manajemen Media Baru', 'R.204 STMM'),
('JDW-002', 1001002, 'Senin', '16:00:00', '18:30:00', 'Produksi Berita TV', 'Studio 1 MMTC'),
('JDW-003', 1001005, 'Senin', '19:00:00', '20:00:00', 'Penyutradaraan Multi-Kamera', 'Studio 2 MMTC'),
('JDW-004', 1001012, 'Senin', '18:30:00', '20:30:00', 'Siaran Studio Live Mandiri', 'Studio TV STMM'),
('JDW-005', 1001014, 'Selasa', '16:00:00', '18:00:00', 'Rigging Karakter 3D', 'Lab Animasi 1'),
('JDW-006', 1001009, 'Selasa', '16:00:00', '17:45:00', 'Sistem Informasi Manajemen', 'R.301 STMM'),
('JDW-007', 1001007, 'Selasa', '17:00:00', '19:00:00', 'Tata Cahaya Studio', 'Lab MTSP'),
('JDW-008', 1001013, 'Selasa', '18:00:00', '19:30:00', 'Audio Engineering', 'Lab Audio STMM'),
('JDW-009', 1001015, 'Rabu', '18:00:00', '20:30:00', 'Praktikum Modelling 3D Lanjutan', 'Lab Komputer 2'),
('JDW-010', 1001016, 'Rabu', '18:00:00', '20:30:00', 'Praktikum Modelling 3D Lanjutan', 'Lab Komputer 2'),
('JDW-011', 1001017, 'Rabu', '18:00:00', '20:30:00', 'Praktikum Modelling 3D Lanjutan', 'Lab Komputer 2'),
('JDW-012', 1001006, 'Rabu', '16:00:00', '17:30:00', 'Storyboarding & Konsep', 'Lab Animasi 2'),
('JDW-013', 1001008, 'Rabu', '16:00:00', '17:45:00', 'Motion Graphic Dasar', 'Lab Animasi 1'),
('JDW-014', 1001001, 'Kamis', '16:00:00', '18:00:00', 'Etika Komunikasi Massa', 'R.105 STMM'),
('JDW-015', 1001005, 'Kamis', '16:00:00', '18:30:00', 'Manajemen Program Siaran', 'R.202 STMM'),
('JDW-016', 1001007, 'Kamis', '16:00:00', '18:30:00', 'Transmisi Broadcast', 'Lab MTSP'),
('JDW-017', 1001010, 'Kamis', '17:00:00', '19:30:00', 'Game Asset Texturing', 'Lab Game Art'),
('JDW-018', 1001018, 'Kamis', '18:00:00', '20:00:00', 'Analisis Media Digital', 'R.206 STMM'),
('JDW-019', 1001001, 'Jumat', '16:00:00', '17:15:00', 'Praktikum Rekayasa Perangkat Lunak', 'Lab MI 1'),
('JDW-020', 1001009, 'Jumat', '16:00:00', '17:15:00', 'Praktikum Rekayasa Perangkat Lunak', 'Lab MI 1'),
('JDW-021', 1001018, 'Jumat', '16:00:00', '17:15:00', 'Praktikum Rekayasa Perangkat Lunak', 'Lab MI 1'),
('JDW-022', 1001011, 'Sabtu', '16:00:00', '16:45:00', 'Asistensi Studio Animasi', 'Lab Animasi 1');

-- 5. Sesi Latihan (Historis Selesai, Aktif Berjalan, dan Terjadwal)
INSERT INTO `sesi_latihan`
(`id_sesi`, `kode_sesi`, `judul_sesi`, `tanggal`, `jam_mulai`, `jam_selesai`, `tenggat_absen`, `nama_lapangan`, `pelatih_nama`, `latitude`, `longitude`, `radius_toleransi_meter`, `status_sesi`) VALUES
('SESI-020', '#20 Fundamental', 'Latihan Rutin #20 - Transisi Bertahan & Pressing', DATE_SUB(CURDATE(), INTERVAL 14 DAY), '18:30:00', '21:00:00', '18:45:00', GOR Sasana Krida Mahasiswa MMTC' , 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Selesai'),
('SESI-021', '#21 Taktikal', 'Latihan Rutin #21 - Set Piece & Power Play', DATE_SUB(CURDATE(), INTERVAL 10 DAY), '18:30:00', '21:00:00', '18:45:00', 'GOR Sasana Krida Mahasiswa MMTC', 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Selesai'),
('SESI-022', '#22 Fisik', 'Latihan Rutin #22 - Daya Tahan & Finishing', DATE_SUB(CURDATE(), INTERVAL 7 DAY), '18:30:00', '21:00:00', '18:45:00', 'GOR Sasana Krida Mahasiswa MMTC', 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Selesai'),
('SESI-023', '#23 Sparing', 'Latihan Rutin #23 - Simulasi Match Internal', DATE_SUB(CURDATE(), INTERVAL 3 DAY), '18:30:00', '21:00:00', '18:45:00', 'GOR Sasana Krida Mahasiswa MMTC', 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Selesai'),
('SESI-024', '#24 Antar-Kampus', 'Latihan Rutin #24 - Persiapan Antar-Kampus DIY', CURDATE(), '18:30:00', '21:00:00', '18:45:00', 'GOR Sasana Krida Mahasiswa MMTC', 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Aktif'),
('SESI-025', '#25 Uji Taktik', 'Latihan Rutin #25 - Uji Formasi 1-2-1 Piala Rektor', DATE_ADD(CURDATE(), INTERVAL 4 DAY), '18:30:00', '21:00:00', '18:45:00', 'GOR Sasana Krida Mahasiswa MMTC', 'Coach Joko Susilo', -7.7712490, 110.3680210, 100, 'Terjadwal');

-- 6. Presensi Sesi Aktif (#24) & Sesi Historis (#20 - #23)
-- Sesi #24 (Aktif) - mencakup Hadir, Terlambat, Izin (Menunggu/Disetujui/Butuh_Bukti), Out-of-bounds/Tanpa_Keterangan
INSERT INTO `presensi`
(`id_presensi`, `id_sesi`, `telegram_user_id`, `status`, `waktu_checkin`, `latitude_checkin`, `longitude_checkin`, `jarak_gps_meter`, `waktu_checkout`, `alasan_izin`, `kategori_izin`, `lampiran_bukti`, `status_verifikasi_izin`, `catatan_admin`, `is_manual_override`, `verified_by`) VALUES
('PRS-24-01', 'SESI-024', 1001001, 'Hadir', CONCAT(CURDATE(), ' 18:18:04'), -7.7711800, 110.3681300, 14.20, NULL, NULL, NULL, NULL, NULL, 'Hadir sebelum briefing pelatih', 0, 1),
('PRS-24-02', 'SESI-024', 1001005, 'Hadir', CONCAT(CURDATE(), ' 18:05:22'), -7.7712000, 110.3681100, 12.00, NULL, NULL, NULL, NULL, NULL, 'Memimpin pemanasan tim inti', 0, 1),
('PRS-24-03', 'SESI-024', 1001014, 'Hadir', CONCAT(CURDATE(), ' 18:22:19'), -7.7710500, 110.3682300, 32.10, NULL, NULL, NULL, NULL, NULL, 'Dalam radius aman GOR STMM', 0, 1),
('PRS-24-04', 'SESI-024', 1001018, 'Hadir', CONCAT(CURDATE(), ' 18:24:45'), -7.7715000, 110.3682800, 41.00, NULL, NULL, NULL, NULL, NULL, 'Check-in via Telegram Location', 0, 1),
('PRS-24-05', 'SESI-024', 1001012, 'Hadir', CONCAT(CURDATE(), ' 18:26:10'), -7.7711200, 110.3678900, 20.40, NULL, NULL, NULL, NULL, NULL, 'Kiper siap pemanasan', 0, 1),
('PRS-24-06', 'SESI-024', 1001013, 'Hadir', CONCAT(CURDATE(), ' 18:27:55'), -7.7713100, 110.3679100, 14.00, NULL, NULL, NULL, NULL, NULL, 'On-time di tengah lapangan', 0, 1),
('PRS-24-07', 'SESI-024', 1001002, 'Hadir', CONCAT(CURDATE(), ' 18:19:30'), -7.7713900, 110.3681500, 21.15, NULL, NULL, NULL, NULL, NULL, 'Pengurus piket sesi #24', 0, 1),
('PRS-24-08', 'SESI-024', 1001003, 'Hadir', CONCAT(CURDATE(), ' 18:21:08'), -7.7711900, 110.3678500, 19.90, NULL, NULL, NULL, NULL, NULL, 'On-time', 0, 1),
('PRS-24-09', 'SESI-024', 1001009, 'Terlambat', CONCAT(CURDATE(), ' 18:38:52'), -7.7706800, 110.3676000, 78.50, NULL, NULL, NULL, NULL, NULL, 'Terlambat (+8m) karena kepadatan Jl. Magelang', 0, 1),
('PRS-24-10', 'SESI-024', 1001006, 'Izin', NULL, NULL, NULL, NULL, NULL, 'Render Final Project Studio Animasi STMM di Lab Animasi', 'Kuliah_Siakad', 'siakad_sample_bukti.svg', 'Disetujui', 'Izin sinkron Siakad disetujui pelatih', 0, 2),
('PRS-24-11', 'SESI-024', 1001007, 'Izin', NULL, NULL, NULL, NULL, NULL, 'Sakit flu berat & demam tinggi mencapai 38.6C. Diberi anjuran istirahat 3 hari oleh tim dokter Poliklinik Kampus MMTC.', 'Sakit', 'siakad_sample_bukti.svg', 'Disetujui', 'Disetujui 15:30 WIB oleh Sekretaris UKM', 0, 1),
('PRS-24-12', 'SESI-024', 1001008, 'Izin', NULL, NULL, NULL, NULL, NULL, 'Kuliah Pengganti Manajemen Produksi Siaran STMM sampai 20.30 WIB di Lab Multimedia 3, Gedung Utama MMTC. Dosen meminta kehadiran fisik wajib untuk evaluasi pra-UTS.', 'Kuliah_Siakad', 'siakad_sample_bukti.svg', 'Menunggu', 'RAG Match: SOP Bentrok Kuliah (Pasal 6)', 0, NULL),
('PRS-24-13', 'SESI-024', 1001011, 'Izin', NULL, NULL, NULL, NULL, NULL, 'Kendala dinas liputan shooting Festival Film Kampus di Gito Gati sampai larut malam. Surat rekomendasi Kaprodi sedang dalam proses tanda tangan.', 'Tugas_Kampus', NULL, 'Menunggu', 'Menunggu surat pengantar Kaprodi', 0, NULL),
('PRS-24-14', 'SESI-024', 1001015, 'Izin', NULL, NULL, NULL, NULL, NULL, 'Praktikum Modelling 3D Lanjutan di Lab Komputer 2 (18.00-20.30 WIB)', 'Kuliah_Siakad', NULL, 'Menunggu', 'Bentrok jadwal Siakad Semester 3', 0, NULL),
('PRS-24-15', 'SESI-024', 1001010, 'Tanpa_Keterangan', CONCAT(CURDATE(), ' 18:41:10'), -7.7723800, 110.3686200, 142.80, NULL, NULL, NULL, NULL, NULL, 'Diluar Geofence (>100m, Parkiran TV) - Perlu Tinjau /absenmanual', 0, NULL),
('PRS-24-16', 'SESI-024', 1001016, 'Terdaftar', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Sudah klik Ikut Latihan, menunggu check-in', 0, NULL);

-- Sesi #23 (Selesai)
INSERT INTO `presensi`
(`id_presensi`, `id_sesi`, `telegram_user_id`, `status`, `waktu_checkin`, `latitude_checkin`, `longitude_checkin`, `jarak_gps_meter`, `waktu_checkout`, `alasan_izin`, `kategori_izin`, `status_verifikasi_izin`, `catatan_admin`, `is_manual_override`, `verified_by`) VALUES
('PRS-23-01', 'SESI-023', 1001001, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:20:10'), -7.7712200, 110.3680400, 3.80, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:02:11'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-02', 'SESI-023', 1001002, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:21:00'), -7.7712100, 110.3680800, 7.80, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:01:05'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-03', 'SESI-023', 1001003, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:25:44'), -7.7713000, 110.3681000, 10.40, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:03:00'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-04', 'SESI-023', 1001005, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:15:12'), -7.7712400, 110.3680100, 1.50, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:05:30'), NULL, NULL, NULL, 'Kapten hadir awal', 0, 1),
('PRS-23-05', 'SESI-023', 1001006, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:28:19'), -7.7713500, 110.3679500, 13.70, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:00:45'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-06', 'SESI-023', 1001007, 'Terlambat', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:49:10'), -7.7710000, 110.3684000, 48.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:01:10'), NULL, NULL, NULL, 'Macet Jl. Magelang', 0, 1),
('PRS-23-07', 'SESI-023', 1001008, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:29:00'), -7.7712800, 110.3680900, 8.30, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:00:22'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-08', 'SESI-023', 1001009, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:24:15'), -7.7712000, 110.3680500, 6.30, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:02:19'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-10', 'SESI-023', 1001010, 'Tanpa_Keterangan', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Tidak ada kabar', 0, 1),
('PRS-23-11', 'SESI-023', 1001011, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:27:05'), -7.7712700, 110.3680600, 4.90, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:01:44'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-12', 'SESI-023', 1001012, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:19:00'), -7.7712500, 110.3680300, 1.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:03:11'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-13', 'SESI-023', 1001013, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:26:50'), -7.7712900, 110.3680000, 5.10, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:01:30'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-14', 'SESI-023', 1001014, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:23:40'), -7.7712300, 110.3680400, 3.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:04:00'), NULL, NULL, NULL, 'Tepat waktu', 0, 1),
('PRS-23-18', 'SESI-023', 1001018, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 18:25:10'), -7.7712600, 110.3680500, 3.40, CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 21:02:00'), NULL, NULL, NULL, 'Tepat waktu', 0, 1);

-- Sesi #20, #21, #22 (Data historis untuk perhitungan persentase kehadiran realistis)
INSERT INTO `presensi`
(`id_presensi`, `id_sesi`, `telegram_user_id`, `status`, `waktu_checkin`, `jarak_gps_meter`, `waktu_checkout`, `alasan_izin`, `kategori_izin`, `status_verifikasi_izin`, `catatan_admin`, `verified_by`) VALUES
('PRS-22-01', 'SESI-022', 1001001, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:20:00'), 18.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-02', 'SESI-022', 1001002, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:22:00'), 15.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-03', 'SESI-022', 1001003, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:25:00'), 22.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-05', 'SESI-022', 1001005, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:10:00'), 9.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Kapten memimpin fisik', 1),
('PRS-22-06', 'SESI-022', 1001006, 'Izin', NULL, NULL, NULL, 'Praktikum Studio Animasi', 'Kuliah_Siakad', 'Disetujui', 'Dispensasi kuliah', 1),
('PRS-22-07', 'SESI-022', 1001007, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:28:00'), 30.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-08', 'SESI-022', 1001008, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:29:00'), 25.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-09', 'SESI-022', 1001009, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:27:00'), 28.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-10', 'SESI-022', 1001010, 'Tanpa_Keterangan', NULL, NULL, NULL, NULL, NULL, NULL, 'Alpha sesi #22', 1),
('PRS-22-11', 'SESI-022', 1001011, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:25:00'), 19.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-12', 'SESI-022', 1001012, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:20:00'), 11.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-13', 'SESI-022', 1001013, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:24:00'), 14.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-14', 'SESI-022', 1001014, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:21:00'), 17.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-22-18', 'SESI-022', 1001018, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 18:26:00'), 21.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 7 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),

('PRS-21-01', 'SESI-021', 1001001, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:19:00'), 16.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-02', 'SESI-021', 1001002, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:21:00'), 12.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-03', 'SESI-021', 1001003, 'Terlambat', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:48:00'), 35.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Terlambat ringan', 1),
('PRS-21-05', 'SESI-021', 1001005, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:12:00'), 8.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-06', 'SESI-021', 1001006, 'Tanpa_Keterangan', NULL, NULL, NULL, NULL, NULL, NULL, 'Belum konfirmasi izin', 1),
('PRS-21-07', 'SESI-021', 1001007, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:25:00'), 26.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-08', 'SESI-021', 1001008, 'Izin', NULL, NULL, NULL, 'Asistensi tugas audio visual', 'Kuliah_Siakad', 'Ditolak', 'Bukti tidak dilampirkan', 1),
('PRS-21-09', 'SESI-021', 1001009, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:22:00'), 18.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-10', 'SESI-021', 1001010, 'Tanpa_Keterangan', NULL, NULL, NULL, NULL, NULL, NULL, 'Alpha sesi #21', 1),
('PRS-21-11', 'SESI-021', 1001011, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:23:00'), 20.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-12', 'SESI-021', 1001012, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:18:00'), 10.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-13', 'SESI-021', 1001013, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:20:00'), 14.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-14', 'SESI-021', 1001014, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:21:00'), 16.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-21-18', 'SESI-021', 1001018, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 18:24:00'), 19.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 10 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),

('PRS-20-01', 'SESI-020', 1001001, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:17:00'), 14.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-02', 'SESI-020', 1001002, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:20:00'), 13.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-03', 'SESI-020', 1001003, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:22:00'), 19.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-05', 'SESI-020', 1001005, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:11:00'), 7.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-06', 'SESI-020', 1001006, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:24:00'), 21.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-07', 'SESI-020', 1001007, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:25:00'), 24.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-08', 'SESI-020', 1001008, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:26:00'), 27.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-09', 'SESI-020', 1001009, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:21:00'), 18.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-10', 'SESI-020', 1001010, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:28:00'), 31.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-11', 'SESI-020', 1001011, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:23:00'), 22.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-12', 'SESI-020', 1001012, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:19:00'), 11.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-13', 'SESI-020', 1001013, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:22:00'), 15.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-14', 'SESI-020', 1001014, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:20:00'), 17.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1),
('PRS-20-18', 'SESI-020', 1001018, 'Hadir', CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 18:25:00'), 20.00, CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 21:00:00'), NULL, NULL, NULL, 'Hadir rutin', 1);

-- 7. Knowledge Base SOP (Disinkronkan dengan folder knowledge_base/)
INSERT INTO `knowledge_sop` (`id_dokumen`, `topik`, `pasal`, `kata_kunci`, `isi_sop`, `file_sumber`) VALUES
('SOP-001', 'SOP Latihan Rutin & Toleransi Haversine 100m', 'Pasal 1 - 3', 'gps, haversine, radius, 100m, checkin, checkout, terlambat, absenmanual, telat, lokasi', 'Setiap atlet yang hadir di GOR Sasana Krida Mahasiswa MMTC wajib melakukan Check-in (/checkin) dengan mengirimkan lokasi aktual (Send My Current Location). Sistem menghitung jarak menggunakan formula Haversine dengan radius toleransi <= 100 meter dari pusat GOR (-7.771249, 110.368021). Toleransi keterlambatan adalah 15 menit setelah jam mulai latihan. Jika sinyal blank spot di tribun/GOR, pengurus dapat melakukan override via /absenmanual.', '01_sop_latihan_rutin_gps.md'),
('SOP-002', 'Kriteria Seleksi Tim Inti Turnamen DIY & Piala Rektor', 'Pasal 4 Ayat 2', 'turnamen, seleksi, tim inti, piala rektor, liga mahasiswa, diy, persen, minimal, kehadiran, 80%, alpha, dispensasi', 'Setiap atlet wajib mencatatkan kehadiran minimal 80% (delapan puluh persen) dari total sesi latihan terjadwal dalam satu semester berjalan, tanpa ada catatan Alpha (tanpa keterangan) melebihi 2 kali. Dispensasi kuliah resmi dengan upload bukti Siakad dihitung sebagai hadir dispensasi dengan bobot 75%. Pemain di bawah 80% berstatus Perlu Evaluasi dan tidak masuk starting roster.', '02_sop_seleksi_turnamen.md'),
('SOP-003', 'Prosedur Izin Kuliah Bentrok & Surat Tugas Lab', 'Pasal 6 - 7', 'izin, kuliah, bentrok, siakad, sakit, surat dokter, surat tugas, lab, h-2, private chat', 'Anggota yang berhalangan hadir wajib mengajukan izin via private chat (/izin) maksimal H-2 jam sebelum latihan dimulai. Izin kuliah bentrok wajib melampirkan screenshot Siakad STMM; tugas lab/studio wajib melampirkan surat tugas atau rekomendasi Kaprodi; sakit melampirkan surat keterangan dokter/poliklinik MMTC.', '03_sop_izin_bentrok_kuliah.md'),
('SOP-004', 'Penyusunan Jadwal Siakad & Tata Tertib GOR STMM', 'Pasal 8 - 9', 'jadwal, siakad, csv, susunjadwal, gor, sepatu, non-marking, perlengkapan, etika, minggu', 'Penyusunan jadwal latihan menganalisis irisan waktu kosong kuliah hari Senin s/d Sabtu pukul 16.00-22.00 WIB dengan jeda istirahat pasca praktikum minimal 30 menit dan target minimal 80% anggota bebas kuliah. Di dalam GOR Sasana Krida MMTC, seluruh peserta wajib memakai sepatu futsal sol non-marking, shin guard, dan menjaga kebersihan arena vinyl 40x20m.', '04_sop_penjadwalan_etika_lapangan.md');

-- 8. Bot Logs Awal
INSERT INTO `bot_logs` (`command_name`, `target_sesi_id`, `pesan_output`, `executed_by`) VALUES
('/broadcast_announcement', 'SESI-024', 'Sesi #24 Antar-Kampus diumumkan ke grup @futsal_stmm_official dengan Inline Keyboard [Ikut Latihan].', 1),
('/checkin_reminder', 'SESI-024', 'Pengingat H-3 jam terkirim ke 18 anggota terdaftar via @FutsalMate_STMM_Bot.', 1),
('/susunjadwal', NULL, 'Analisis irisan Siakad Ganjil 2024/2025 selesai: Rekomendasi utama Rabu 18.30-21.00 WIB.', 1);

-- 9. Konfigurasi Berita Acara Default
INSERT INTO `berita_acara_configs`
(`id_config`, `nomor_surat`, `periode_label`, `penandatangan_1_nama`, `penandatangan_1_jabatan`, `penandatangan_2_nama`, `penandatangan_2_jabatan`, `kolom_aktif_json`) VALUES
(1, '042/BA-FUTSAL/STMM/XI/2024', 'Semester Ganjil 2024/2025', 'Coach Joko Susilo', 'Lisensi AFC Futsal Level 1', 'Yusuf Anrula Iputra', 'Ketua Pengurus Harian (NIM. 025241461210)', '["nim","posisi","persentase","gps","izin","eligible"]');
