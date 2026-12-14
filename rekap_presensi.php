<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

require_login();
$pdo = get_pdo();

$totalSesi = max(1, (int)$pdo->query("SELECT COUNT(*) FROM sesi_latihan WHERE status_sesi IN ('Selesai','Aktif')")->fetchColumn());

// Ambil seluruh atlet beserta agregasi presensi + presensi terakhir
$sql = "SELECT a.*,
        SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS jml_hadir,
        SUM(CASE WHEN p.status = 'Terlambat' THEN 1 ELSE 0 END) AS jml_telat,
        SUM(CASE WHEN p.status = 'Izin' AND p.status_verifikasi_izin = 'Disetujui' THEN 1 ELSE 0 END) AS jml_izin,
        SUM(CASE WHEN p.status = 'Tanpa_Keterangan' THEN 1 ELSE 0 END) AS jml_alpha,
        ROUND(AVG(CASE WHEN p.jarak_gps_meter IS NOT NULL AND p.jarak_gps_meter <= 100 THEN p.jarak_gps_meter END), 1) AS avg_gps,
        (SELECT p2.id_presensi FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_id_presensi,
        (SELECT p2.status FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_status,
        (SELECT p2.waktu_checkin FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_checkin,
        (SELECT p2.jarak_gps_meter FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_jarak,
        (SELECT p2.latitude_checkin FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_lat,
        (SELECT p2.longitude_checkin FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_lng,
        (SELECT COALESCE(p2.catatan_admin, p2.alasan_izin) FROM presensi p2 WHERE p2.telegram_user_id = a.telegram_user_id ORDER BY p2.updated_at DESC LIMIT 1) AS last_note
        FROM anggota a
        LEFT JOIN presensi p ON p.telegram_user_id = a.telegram_user_id
        WHERE a.role != 'Pelatih'
        GROUP BY a.telegram_user_id
        ORDER BY a.nama_lengkap ASC";

$rawAthletes = $pdo->query($sql)->fetchAll();

// Hitung KPI & siapkan dataset tampilan
$athletes = [];
$sumPct = 0.0;
$eligibleCount = 0;
$evalCount = 0;

foreach ($rawAthletes as $a) {
    $efektif = (float)$a['jml_hadir'] + (float)$a['jml_telat'] + ((float)$a['jml_izin'] * 0.75);
    $pct = min(100.0, round(($efektif / $totalSesi) * 100, 1));
    $eligible = ($pct >= 80.0 && (int)$a['jml_alpha'] <= 2);

    $sumPct += $pct;
    if ($eligible) {
        $eligibleCount++;
    } else {
        $evalCount++;
    }

    $a['pct'] = $pct;
    $a['eligible'] = $eligible;
    $a['hadir_plus_telat'] = (int)$a['jml_hadir'] + (int)$a['jml_telat'];
    $athletes[] = $a;
}

$totalAtlet = count($athletes);
$avgKehadiran = $totalAtlet > 0 ? round($sumPct / $totalAtlet, 1) : 0.0;

// Konfigurasi Berita Acara
$baConfig = $pdo->query('SELECT * FROM berita_acara_configs WHERE id_config = 1')->fetch() ?: [
    'nomor_surat'           => '042/BA-FUTSAL/STMM/XI/2024',
    'periode_label'         => 'Semester Ganjil 2024/2025',
    'penandatangan_1_nama'  => 'Coach Joko Susilo',
    'penandatangan_1_jabatan' => 'Lisensi AFC Futsal Level 1',
    'penandatangan_2_nama'  => 'Yusuf Anrula Iputra',
    'penandatangan_2_jabatan' => 'Ketua Pengurus Harian (NIM. 025241461210)',
    'kolom_aktif_json'      => '["nim","posisi","persentase","gps","izin","eligible"]',
];
$baCols = json_decode($baConfig['kolom_aktif_json'] ?? '[]', true) ?: ['nim', 'posisi', 'persentase', 'gps', 'izin', 'eligible'];

$pageTitle = 'Rekap & Ekspor Presensi GOR STMM';
$activeMenu = 'rekap-ekspor-presensi';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Action -->
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-space-md">
  <div class="flex flex-col">
    <div class="flex items-center gap-space-xs text-on-surface-variant font-label-caps text-label-caps uppercase tracking-wider">
      <span>Administrasi &amp; Operasional</span>
      <span>/</span>
      <span class="text-primary font-bold">Rekapitulasi Kehadiran Mahasiswa</span>
    </div>
    <h1 class="font-headline-lg text-headline-lg text-on-surface mt-space-xs font-extrabold tracking-tight">Rekap &amp; Ekspor Presensi GOR STMM</h1>
    <p class="font-body-md text-body-md text-on-surface-variant">Laporan akumulasi presensi berbasis GPS Haversine, kelayakan turnamen mahasiswa (≥80%, Alpha ≤2), dan berita acara pelatih.</p>
  </div>

  <div class="flex items-center flex-wrap gap-space-sm">
    <?php if (is_admin_or_coach()): ?>
    <button type="button" onclick="openModalById('export-modal')" class="h-10 px-space-md bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs transition-all shadow-sm">
      <span class="material-symbols-outlined text-[18px]">tune</span>
      <span>Konfigurasi Berita Acara</span>
    </button>
    <?php endif; ?>
    <a href="ai_hub.php?tab=analysis" class="h-10 px-space-md bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs transition-all shadow-sm">
      <span class="material-symbols-outlined text-[18px]">auto_awesome</span>
      <span>Analisis AI Skuad</span>
    </a>
    <a href="export_csv.php" class="h-10 px-space-md bg-secondary text-on-secondary hover:bg-on-secondary-fixed-variant rounded-lg font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs transition-all shadow-sm">
      <span class="material-symbols-outlined text-[18px]">sync_alt</span>
      <span>Ekspor CSV / Google Sheets</span>
    </a>
    <a href="berita_acara_print.php" target="_blank" class="h-10 px-space-md bg-primary hover:bg-on-primary-container text-on-primary rounded-lg font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs transition-all shadow-sm">
      <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
      <span>Unduh Berita Acara (PDF)</span>
    </a>
  </div>
</div>

<!-- Overview Metric Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">
  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Mahasiswa Terdaftar</span>
      <span class="p-1.5 rounded-lg bg-surface-container text-primary"><span class="material-symbols-outlined text-[20px]">groups</span></span>
    </div>
    <div class="mt-space-md flex items-baseline gap-space-xs">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold leading-none"><?= $totalAtlet ?></span>
      <span class="font-body-md text-on-surface-variant font-medium">Atlet UKM</span>
    </div>
    <div class="mt-space-sm pt-space-xs flex items-center gap-space-xs text-on-surface-variant">
      <span class="w-2 h-2 rounded-full bg-primary-container"></span>
      <span class="font-metric-mono text-[12px]">Terdata Aktif STMM</span>
    </div>
  </div>

  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Rata-rata Kehadiran</span>
      <span class="p-1.5 rounded-lg bg-surface-container text-primary-container"><span class="material-symbols-outlined text-[20px]">trending_up</span></span>
    </div>
    <div class="mt-space-md flex items-baseline gap-space-xs">
      <span class="font-display-hero text-display-hero text-primary font-extrabold leading-none"><?= number_format($avgKehadiran, 1) ?>%</span>
    </div>
    <div class="mt-space-sm pt-space-xs font-metric-mono text-[12px] text-on-surface-variant">
      Target Semester: 80.0% (Dispensasi bobot 75%)
    </div>
  </div>

  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Total Sesi Selesai</span>
      <span class="p-1.5 rounded-lg bg-surface-container text-secondary"><span class="material-symbols-outlined text-[20px]">event_available</span></span>
    </div>
    <div class="mt-space-md flex items-baseline gap-space-xs">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold leading-none"><?= $totalSesi ?></span>
      <span class="font-body-md text-on-surface-variant font-medium">Pertemuan Terdata</span>
    </div>
    <div class="mt-space-sm pt-space-xs w-full">
      <div class="w-full bg-surface-container-highest rounded-full h-1.5 overflow-hidden">
        <div class="bg-primary h-full w-4/5 rounded-full"></div>
      </div>
    </div>
  </div>

  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Turnamen DIY Siap</span>
      <span class="p-1.5 rounded-lg bg-surface-container text-tertiary"><span class="material-symbols-outlined text-[20px]">emoji_events</span></span>
    </div>
    <div class="mt-space-md flex items-baseline gap-space-xs">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold leading-none"><?= $eligibleCount ?></span>
      <span class="font-body-md text-on-surface-variant font-medium">Eligible (≥80%)</span>
    </div>
    <div class="mt-space-sm pt-space-xs flex items-center justify-between">
      <span class="font-metric-mono text-[12px] text-error font-semibold"><?= $evalCount ?> Atlet Butuh Evaluasi</span>
      <button type="button" onclick="applyQuickTag('EVALUASI')" class="font-label-caps text-primary hover:underline text-[11px]">Filter</button>
    </div>
  </div>
</div>

<!-- Filter Control Bar -->
<div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col gap-space-md">
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-space-md items-end">
    <div class="lg:col-span-4 flex flex-col gap-1.5">
      <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Cari Mahasiswa</label>
      <div class="relative flex items-center">
        <span class="material-symbols-outlined absolute left-3 text-outline text-[20px] pointer-events-none">search</span>
        <input id="table-search" type="text" placeholder="Ketik NIM atau Nama Pemain..."
               class="w-full h-11 pl-10 pr-space-md bg-surface-container-low rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary/40" />
      </div>
    </div>
    <div class="lg:col-span-3 flex flex-col gap-1.5">
      <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Program Studi</label>
      <select id="filter-prodi" class="w-full h-11 px-space-md bg-surface-container-low rounded-lg text-sm cursor-pointer">
        <option value="ALL">Semua Program Studi (STMM)</option>
        <option value="Manajemen Informasi Komunikasi">Manajemen Informasi Komunikasi (MIK)</option>
        <option value="Animasi">Animasi</option>
        <option value="Manajemen Teknik Studio Produksi">Manajemen Teknik Studio (Matekstosi)</option>
        <option value="Manajemen Produksi Siaran">Manajemen Produksi Siaran (Manaprodsi)</option>
        <option value="Desain Teknologi Permainan">Desain Teknologi Permainan (DTP)</option>
        <option value="Manajemen Produksi Berita">Manajemen Produksi Berita (Manarita)</option>
        <option value="Alumni STMM / MMTC">Alumni STMM / MMTC (Sudah Lulus)</option>
        <option value="Eksternal / Umum">Eksternal / Umum (Non-STMM)</option>
      </select>
    </div>
    <div class="lg:col-span-3 flex flex-col gap-1.5">
      <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Status Presensi Terakhir</label>
      <select id="filter-status" class="w-full h-11 px-space-md bg-surface-container-low rounded-lg text-sm cursor-pointer">
        <option value="ALL">Semua Status</option>
        <option value="Hadir">Hadir</option>
        <option value="Terlambat">Terlambat</option>
        <option value="Izin">Izin</option>
        <option value="Tanpa_Keterangan">Tanpa Keterangan (Alpha)</option>
      </select>
    </div>
    <div class="lg:col-span-2">
      <button type="button" id="reset-filter-btn" class="w-full h-11 px-space-md bg-surface-container-high hover:bg-surface-dim text-on-surface rounded-lg font-body-md-medium text-sm flex items-center justify-center gap-1">
        <span class="material-symbols-outlined text-[18px]">filter_alt_off</span>
        <span>Reset</span>
      </button>
    </div>
  </div>

  <div class="flex items-center justify-between flex-wrap gap-space-sm text-sm">
    <div class="flex items-center gap-space-xs flex-wrap">
      <span class="font-label-caps text-[10px] text-on-surface-variant uppercase mr-space-xs">Kategori Cepat:</span>
      <button type="button" data-pill="ALL" onclick="applyQuickTag('ALL')" class="filter-pill px-3 py-1 rounded-full text-[12px] font-metric-mono font-semibold bg-primary text-on-primary">Semua Skuad</button>
      <button type="button" data-pill="ELIGIBLE" onclick="applyQuickTag('ELIGIBLE')" class="filter-pill px-3 py-1 rounded-full text-[12px] font-metric-mono font-semibold bg-surface-container-low text-on-surface hover:bg-surface-container">Turnamen Siap (≥80%)</button>
      <button type="button" data-pill="EVALUASI" onclick="applyQuickTag('EVALUASI')" class="filter-pill px-3 py-1 rounded-full text-[12px] font-metric-mono font-semibold bg-surface-container-low text-on-surface hover:bg-surface-container">Butuh Evaluasi (&lt;80%)</button>
      <button type="button" data-pill="KIPER" onclick="applyQuickTag('KIPER')" class="filter-pill px-3 py-1 rounded-full text-[12px] font-metric-mono font-semibold bg-surface-container-low text-on-surface hover:bg-surface-container">Kiper Khusus</button>
    </div>
    <div class="text-on-surface-variant font-metric-mono text-[12px]">
      Menampilkan <span class="font-bold text-on-surface" id="record-count"><?= $totalAtlet ?></span> dari <?= $totalAtlet ?> Mahasiswa
    </div>
  </div>
</div>

<!-- Data Table Container -->
<form method="post" action="actions/rekap_action.php" id="batch-rekap-form" class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden flex flex-col">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="batch_action" />
  <input type="hidden" name="batch_type" id="batch-type-input" value="kirim-notif" />

  <?php if (is_admin_or_coach()): ?>
  <div id="batch-banner" class="hidden bg-secondary-fixed text-on-secondary-fixed-variant px-space-lg py-space-sm items-center justify-between">
    <div class="flex items-center gap-space-md">
      <span class="material-symbols-outlined text-[20px]">check_circle</span>
      <span class="font-body-md-medium text-sm"><span id="selected-count">0</span> Mahasiswa Terpilih untuk Tindakan Massal</span>
    </div>
    <div class="flex items-center gap-space-sm">
      <button type="button" onclick="submitRekapBatch('verifikasi')" class="px-space-md py-1 bg-surface-container-lowest text-on-surface hover:bg-surface-container rounded-lg font-metric-mono text-[12px] font-semibold">Verifikasi Izin Bersama</button>
      <button type="button" onclick="submitRekapBatch('kirim-notif')" class="px-space-md py-1 bg-primary text-on-primary hover:bg-on-primary-container rounded-lg font-metric-mono text-[12px] font-semibold">Kirim Notif Telegram</button>
    </div>
  </div>
  <?php endif; ?>

  <div class="overflow-x-auto w-full">
    <table class="w-full text-left border-collapse">
      <thead>
        <tr class="bg-surface-container-low text-on-surface-variant font-label-caps text-label-caps uppercase tracking-wider">
          <th class="py-space-md px-space-lg w-10"><input id="check-all" type="checkbox" class="w-4 h-4 rounded text-primary cursor-pointer" /></th>
          <th class="py-space-md px-space-md">Mahasiswa &amp; Posisi</th>
          <th class="py-space-md px-space-md">Program Studi</th>
          <th class="py-space-md px-space-md">Kehadiran (<?= $totalSesi ?> Sesi)</th>
          <th class="py-space-md px-space-md">Presensi Terakhir</th>
          <th class="py-space-md px-space-md">Validasi GPS</th>
          <th class="py-space-md px-space-md">Catatan</th>
          <th class="py-space-md px-space-md">Status Turnamen</th>
          <th class="py-space-md px-space-lg text-right">Aksi</th>
        </tr>
      </thead>
      <tbody id="attendance-table-body" class="divide-y divide-surface-container-low text-on-surface font-body-md text-sm">
        <?php foreach ($athletes as $a):
            $lastStatus = $a['last_status'] ?? 'Belum Ada';
            $pct = $a['pct'];
            $barColor = $pct >= 80 ? 'bg-primary-container' : ($pct >= 65 ? 'bg-tertiary-container' : 'bg-error');
            $pctColor = $pct >= 80 ? 'text-primary' : ($pct >= 65 ? 'text-tertiary' : 'text-error');
        ?>
        <tr class="hover:bg-surface-container-low/60 transition-colors"
            data-prodi="<?= e($a['prodi']) ?>"
            data-status="<?= e($lastStatus) ?>"
            data-eligible="<?= $a['eligible'] ? '1' : '0' ?>"
            data-posisi="<?= e($a['posisi']) ?>">
          <td class="py-space-md px-space-lg">
            <input name="selected_uids[]" value="<?= (int)$a['telegram_user_id'] ?>" type="checkbox" class="row-checkbox w-4 h-4 rounded text-primary cursor-pointer" />
          </td>
          <td class="py-space-md px-space-md">
            <div class="flex items-center gap-space-sm">
              <div class="w-9 h-9 rounded-full bg-primary text-on-primary font-bold flex items-center justify-center text-xs shrink-0">
                <?= e(initials($a['nama_lengkap'])) ?>
              </div>
              <div class="flex flex-col min-w-0">
                <div class="flex items-center gap-1">
                  <span class="font-headline-sm font-semibold text-on-surface truncate text-sm"><?= e($a['nama_lengkap']) ?></span>
                  <?php if ($a['is_kapten']): ?>
                    <span class="bg-tertiary-fixed text-on-tertiary-fixed font-bold text-[9px] px-1 rounded">KAPTEN</span>
                  <?php endif; ?>
                </div>
                <div class="flex items-center gap-1 mt-0.5">
                  <span class="font-metric-mono text-[11px] text-on-surface-variant"><?= e($a['nim']) ?></span>
                  <span class="bg-surface-container px-1.5 py-0.5 rounded text-[10px] font-metric-mono font-bold"><?= e($a['posisi']) ?></span>
                </div>
              </div>
            </div>
          </td>
          <td class="py-space-md px-space-md">
            <div class="flex flex-col">
              <span class="text-xs font-medium text-on-surface"><?= e($a['prodi']) ?></span>
              <span class="font-metric-mono text-[11px] text-on-surface-variant">Semester <?= (int)$a['semester'] ?></span>
            </div>
          </td>
          <td class="py-space-md px-space-md">
            <div class="flex flex-col gap-1 w-36">
              <div class="flex items-center justify-between text-xs font-metric-mono">
                <span class="font-bold <?= $pctColor ?>"><?= number_format($pct, 1) ?>%</span>
                <span class="text-on-surface-variant"><?= $a['hadir_plus_telat'] ?>H/<?= (int)$a['jml_izin'] ?>I/<?= (int)$a['jml_alpha'] ?>A</span>
              </div>
              <div class="w-full bg-surface-container-highest rounded-full h-1.5 overflow-hidden">
                <div class="<?= $barColor ?> h-full rounded-full" style="width: <?= $pct ?>%;"></div>
              </div>
            </div>
          </td>
          <td class="py-space-md px-space-md">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-surface-container-high text-xs font-metric-mono font-semibold">
              <?= e($lastStatus) ?>
              <?= $a['last_checkin'] ? '(' . date('H:i', strtotime($a['last_checkin'])) . ')' : '' ?>
            </span>
          </td>
          <td class="py-space-md px-space-md">
            <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-surface-container-low font-metric-mono text-[11px]">
              <span class="material-symbols-outlined text-[14px] text-primary">radar</span>
              <span><?= $a['avg_gps'] !== null ? 'Avg ' . e($a['avg_gps']) . 'm' : 'Belum Ada Log' ?></span>
            </div>
          </td>
          <td class="py-space-md px-space-md max-w-xs">
            <span class="text-on-surface-variant text-xs truncate block" title="<?= e($a['last_note'] ?? '-') ?>">
              <?= e($a['last_note'] ?? '-') ?>
            </span>
          </td>
          <td class="py-space-md px-space-md">
            <?php if ($a['eligible']): ?>
              <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-primary-fixed text-on-primary-fixed-variant font-label-caps text-[10px] font-bold uppercase">
                <span class="material-symbols-outlined text-[13px]">verified</span> Eligible Turnamen
              </span>
            <?php else: ?>
              <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-error-container text-on-error-container font-label-caps text-[10px] font-bold uppercase">
                <span class="material-symbols-outlined text-[13px]">warning</span> Perlu Evaluasi
              </span>
            <?php endif; ?>
          </td>
          <td class="py-space-md px-space-lg text-right">
            <div class="flex items-center justify-end gap-1">
              <button type="button"
                      onclick="showToast('Log GPS: <?= e($a['nama_lengkap']) ?>', 'Jarak terakhir: <?= $a['last_jarak'] !== null ? e($a['last_jarak']) . 'm' : 'N/A' ?> | Koordinat: <?= e($a['last_lat'] ? $a['last_lat'] . ', ' . $a['last_lng'] : 'N/A') ?>', 'radar')"
                      class="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container" title="Detail Log GPS">
                <span class="material-symbols-outlined text-[18px]">location_on</span>
              </button>
              <?php if (is_admin_or_coach() && !empty($a['last_id_presensi'])): ?>
              <button type="button"
                      onclick="openEditPresensiModal('<?= e($a['last_id_presensi']) ?>', '<?= e($a['nama_lengkap']) ?>', '<?= e($lastStatus) ?>', '<?= e($a['last_note'] ?? '') ?>')"
                      class="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container" title="Edit Presensi Terakhir">
                <span class="material-symbols-outlined text-[18px]">edit_note</span>
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>

<!-- Preview Berita Acara & Sync Hub -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
  <div class="lg:col-span-7 bg-surface-container-lowest p-space-xl rounded-xl shadow-sm flex flex-col justify-between">
    <div class="flex items-center justify-between pb-space-md">
      <div class="flex items-center gap-space-sm">
        <span class="p-2 rounded-lg bg-primary-fixed/50 text-on-primary-fixed-variant"><span class="material-symbols-outlined text-[22px]">assignment</span></span>
        <div>
          <span class="font-headline-sm font-bold text-on-surface block">Format Dokumen Berita Acara STMM</span>
          <span class="font-metric-mono text-[11px] text-on-surface-variant">Standar Pengesahan Biro Kemahasiswaan &amp; <?= e($baConfig['penandatangan_1_nama']) ?></span>
        </div>
      </div>
      <span class="font-label-caps bg-surface-container text-primary font-bold px-2 py-1 rounded text-[10px]">A4 PORTRAIT</span>
    </div>

    <div class="bg-surface-container-low p-space-lg rounded-lg shadow-inner flex flex-col gap-space-sm text-xs font-mono">
      <div class="flex justify-between items-center text-on-surface font-bold pb-2 flex-wrap gap-2">
        <span>BERITA ACARA KEHADIRAN UKM FUTSAL STMM</span>
        <span class="text-primary">NO: <?= e($baConfig['nomor_surat']) ?></span>
      </div>
      <div class="grid grid-cols-2 gap-2 text-on-surface-variant text-[11px]">
        <div>Periode: <strong><?= e($baConfig['periode_label']) ?></strong></div>
        <div>Tempat: <strong>GOR Futsal MMTC Yogyakarta</strong></div>
        <div>Total Pertemuan: <strong><?= $totalSesi ?> Sesi Resmi</strong></div>
        <div>GPS Engine: <strong>Haversine ≤ <?= GOR_RADIUS_DEFAULT ?>m</strong></div>
      </div>
      <div class="mt-2 bg-surface-container-lowest rounded p-2 text-[10px] divide-y divide-surface-container-low">
        <?php foreach (array_slice($athletes, 0, 4) as $sample): ?>
        <div class="flex justify-between py-1 text-on-surface">
          <span><?= e($sample['nama_lengkap']) ?> (<?= e($sample['nim']) ?>)</span>
          <span class="font-bold <?= $sample['eligible'] ? 'text-primary' : 'text-error' ?>"><?= number_format($sample['pct'], 1) ?>% • <?= $sample['eligible'] ? 'ELIGIBLE' : 'EVALUASI' ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="grid grid-cols-2 gap-4 mt-space-md pt-space-xs text-center text-[10px]">
        <div class="flex flex-col items-center">
          <span class="text-on-surface-variant">Pelatih Kepala UKM Futsal</span>
          <span class="font-bold text-on-surface mt-4"><?= e($baConfig['penandatangan_1_nama']) ?></span>
          <span class="text-on-surface-variant text-[9px]"><?= e($baConfig['penandatangan_1_jabatan']) ?></span>
        </div>
        <div class="flex flex-col items-center">
          <span class="text-on-surface-variant">Ketua Pengurus Harian</span>
          <span class="font-bold text-on-surface mt-4"><?= e($baConfig['penandatangan_2_nama']) ?></span>
          <span class="text-on-surface-variant text-[9px]"><?= e($baConfig['penandatangan_2_jabatan']) ?></span>
        </div>
      </div>
    </div>

    <div class="mt-space-md flex items-center justify-between text-xs text-on-surface-variant">
      <span>Siap cetak langsung ke PDF melalui Print Dialog browser</span>
      <a href="berita_acara_print.php" target="_blank" class="font-metric-mono font-bold text-primary hover:underline flex items-center gap-1">
        <span>Cetak PDF Sekarang</span>
        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
      </a>
    </div>
  </div>

  <div class="lg:col-span-5 flex flex-col gap-space-md">
    <div class="bg-primary text-on-primary p-space-lg rounded-xl shadow-sm flex flex-col justify-between gap-space-md">
      <div>
        <div class="flex items-center justify-between">
          <span class="font-label-caps text-primary-fixed uppercase tracking-wider text-[10px]">Instruksi <?= e($baConfig['penandatangan_1_nama']) ?></span>
          <span class="font-metric-mono text-[11px] text-primary-fixed">SOP Pasal 4 Ayat 2</span>
        </div>
        <p class="font-body-md text-sm text-on-primary mt-space-sm italic">
          "Pemain dengan presensi di bawah 80% atau Alpha melebihi 2 kali tidak dimasukkan ke dalam susunan starting roster turnamen antar-kampus DIY."
        </p>
      </div>
      <div class="flex items-center justify-between">
        <span class="font-metric-mono text-xs text-primary-fixed font-semibold"><?= $eligibleCount ?> / <?= $totalAtlet ?> Atlet Memenuhi Syarat</span>
        <button type="button" onclick="applyQuickTag('ELIGIBLE')" class="px-space-md py-1.5 bg-surface-container-lowest text-primary hover:bg-surface-container font-metric-mono text-xs font-bold rounded-lg">
          Filter Eligible
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Edit Presensi Manual -->
<div id="edit-presensi-modal" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-md w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Edit Presensi Terakhir: <span id="edit-prs-name"></span></h4>
      <button type="button" onclick="closeModalById('edit-presensi-modal')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/presensi_action.php" class="flex flex-col gap-space-md">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_presensi" />
      <input type="hidden" name="id_presensi" id="edit-prs-id" />
      <input type="hidden" name="redirect_to" value="../rekap_presensi.php" />
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Status Presensi</label>
        <select name="status" id="edit-prs-status" class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm">
          <option value="Hadir">Hadir</option>
          <option value="Terlambat">Terlambat</option>
          <option value="Izin">Izin</option>
          <option value="Tanpa_Keterangan">Tanpa Keterangan (Alpha)</option>
        </select>
      </div>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Catatan Pengurus</label>
        <input name="catatan_admin" id="edit-prs-note" type="text" class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm" />
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" onclick="closeModalById('edit-presensi-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Konfigurasi Berita Acara -->
<div id="export-modal" class="fixed inset-0 z-50 bg-on-surface/40 backdrop-blur-sm hidden items-center justify-center p-space-lg">
  <div class="bg-surface-container-lowest w-full max-w-xl rounded-2xl shadow-xl overflow-hidden flex flex-col">
    <div class="p-space-lg bg-surface-container-low flex items-center justify-between">
      <h3 class="font-headline-sm font-bold text-on-surface">Konfigurasi Ekspor &amp; Berita Acara</h3>
      <button type="button" onclick="closeModalById('export-modal')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/rekap_action.php" class="p-space-xl flex flex-col gap-space-md max-h-[75vh] overflow-y-auto">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_ba_config" />
      <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Nomor Surat</label>
          <input name="nomor_surat" type="text" value="<?= e($baConfig['nomor_surat']) ?>" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-xs" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Periode Akademik</label>
          <input name="periode_label" type="text" value="<?= e($baConfig['periode_label']) ?>" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-xs" />
        </div>
      </div>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-2">Kolom Aktif di Berita Acara PDF</label>
        <div class="grid grid-cols-2 gap-2 text-xs">
          <?php
          $colOpts = ['nim' => 'NIM Mahasiswa', 'posisi' => 'Posisi Skuad', 'persentase' => 'Persentase Kehadiran', 'gps' => 'Validasi GPS', 'izin' => 'Rincian H/T/I/A', 'eligible' => 'Status Turnamen'];
          foreach ($colOpts as $ck => $cl):
          ?>
            <label class="flex items-center gap-2"><input type="checkbox" name="kolom_aktif[]" value="<?= e($ck) ?>" <?= in_array($ck, $baCols, true) ? 'checked' : '' ?> class="rounded text-primary" /><span><?= e($cl) ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
        <div class="bg-surface-container-low p-space-md rounded-lg flex flex-col gap-2">
          <span class="font-bold text-xs">Penandatangan 1: Pelatih</span>
          <input name="penandatangan_1_nama" type="text" value="<?= e($baConfig['penandatangan_1_nama']) ?>" class="h-9 px-2 bg-white rounded text-xs" />
          <input name="penandatangan_1_jabatan" type="text" value="<?= e($baConfig['penandatangan_1_jabatan']) ?>" class="h-9 px-2 bg-white rounded text-xs" />
        </div>
        <div class="bg-surface-container-low p-space-md rounded-lg flex flex-col gap-2">
          <span class="font-bold text-xs">Penandatangan 2: Ketua UKM</span>
          <input name="penandatangan_2_nama" type="text" value="<?= e($baConfig['penandatangan_2_nama']) ?>" class="h-9 px-2 bg-white rounded text-xs" />
          <input name="penandatangan_2_jabatan" type="text" value="<?= e($baConfig['penandatangan_2_jabatan']) ?>" class="h-9 px-2 bg-white rounded text-xs" />
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('export-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Konfigurasi</button>
      </div>
    </form>
  </div>
</div>

<script>
const checkAll = document.getElementById('check-all');
const rowCheckboxes = document.querySelectorAll('.row-checkbox');
const batchBanner = document.getElementById('batch-banner');
const selectedCountSpan = document.getElementById('selected-count');

function updateBatchState() {
  const checked = document.querySelectorAll('.row-checkbox:checked').length;
  if (batchBanner && selectedCountSpan) {
    if (checked > 0) {
      batchBanner.classList.remove('hidden');
      batchBanner.classList.add('flex');
      selectedCountSpan.textContent = checked;
    } else {
      batchBanner.classList.add('hidden');
      batchBanner.classList.remove('flex');
    }
  }
}

if (checkAll) {
  checkAll.addEventListener('change', (e) => {
    rowCheckboxes.forEach(cb => {
      if (cb.closest('tr').style.display !== 'none') cb.checked = e.target.checked;
    });
    updateBatchState();
  });
}
rowCheckboxes.forEach(cb => cb.addEventListener('change', updateBatchState));

function submitRekapBatch(type) {
  document.getElementById('batch-type-input').value = type;
  document.getElementById('batch-rekap-form').submit();
}

let activeQuickTag = 'ALL';
function filterTable() {
  const q = (document.getElementById('table-search')?.value || '').toLowerCase();
  const prodi = document.getElementById('filter-prodi')?.value || 'ALL';
  const status = document.getElementById('filter-status')?.value || 'ALL';
  const rows = document.querySelectorAll('#attendance-table-body tr');
  let vis = 0;

  rows.forEach(row => {
    const text = row.innerText.toLowerCase();
    const rProdi = row.dataset.prodi || '';
    const rStatus = row.dataset.status || '';
    const rElig = row.dataset.eligible === '1';
    const rPos = row.dataset.posisi || '';

    const matchSearch = text.includes(q);
    const matchProdi = (prodi === 'ALL' || rProdi === prodi);
    const matchStatus = (status === 'ALL' || rStatus === status);
    let matchTag = true;
    if (activeQuickTag === 'ELIGIBLE') matchTag = rElig;
    else if (activeQuickTag === 'EVALUASI') matchTag = !rElig;
    else if (activeQuickTag === 'KIPER') matchTag = rPos.toLowerCase().includes('kiper');

    if (matchSearch && matchProdi && matchStatus && matchTag) {
      row.style.display = '';
      vis++;
    } else {
      row.style.display = 'none';
    }
  });
  document.getElementById('record-count').textContent = vis;
}

function applyQuickTag(tag) {
  activeQuickTag = tag;
  document.querySelectorAll('.filter-pill').forEach(p => {
    const isThis = p.dataset.pill === tag;
    p.classList.toggle('bg-primary', isThis);
    p.classList.toggle('text-on-primary', isThis);
    p.classList.toggle('bg-surface-container-low', !isThis);
    p.classList.toggle('text-on-surface', !isThis);
  });
  filterTable();
}

document.getElementById('table-search')?.addEventListener('input', filterTable);
document.getElementById('filter-prodi')?.addEventListener('change', filterTable);
document.getElementById('filter-status')?.addEventListener('change', filterTable);
document.getElementById('reset-filter-btn')?.addEventListener('click', () => {
  document.getElementById('table-search').value = '';
  document.getElementById('filter-prodi').value = 'ALL';
  document.getElementById('filter-status').value = 'ALL';
  applyQuickTag('ALL');
});

function openEditPresensiModal(id, nama, status, note) {
  document.getElementById('edit-prs-id').value = id;
  document.getElementById('edit-prs-name').textContent = nama;
  document.getElementById('edit-prs-status').value = ['Hadir','Terlambat','Izin','Tanpa_Keterangan'].includes(status) ? status : 'Hadir';
  document.getElementById('edit-prs-note').value = note;
  openModalById('edit-presensi-modal');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
