<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/schedule_optimizer.php';

require_login();
$pdo = get_pdo();

$startHour = max(14, min(20, (int)($_GET['start_hour'] ?? 16)));
$endHour = max($startHour + 2, min(23, (int)($_GET['end_hour'] ?? 22)));
$duration = max(1.0, min(4.0, (float)($_GET['duration'] ?? 2.5)));
$minPct = max(50, min(100, (int)($_GET['min_pct'] ?? 80)));
$breakMin = max(0, min(60, (int)($_GET['break_min'] ?? 30)));

$matrix = compute_schedule_matrix($pdo, $startHour, $endHour, $duration, $minPct, $breakMin);
$recs = $matrix['recommendations'];
$heatmap = $matrix['heatmap'];
$totalAthletes = $matrix['total_athletes'];

$dataset = $pdo->query('SELECT * FROM siakad_datasets ORDER BY id_dataset DESC LIMIT 1')->fetch();
$allJadwal = $pdo->query(
    'SELECT j.*, a.nama_lengkap, a.nim, a.prodi, a.semester
     FROM jadwal_kuliah j
     INNER JOIN anggota a ON a.telegram_user_id = j.telegram_user_id
     ORDER BY FIELD(j.hari, "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"), j.jam_mulai ASC'
)->fetchAll();
$allMembers = $pdo->query("SELECT telegram_user_id, nama_lengkap, nim, prodi FROM anggota WHERE role != 'Pelatih' ORDER BY nama_lengkap ASC")->fetchAll();

$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$topDay = $recs[0]['hari'] ?? 'Rabu';

$pageTitle = 'Penyusun Jadwal & Analisis Jadwal Kuliah';
$activeMenu = 'penyusun-jadwal-siakad';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Banner & Action -->
<section class="flex flex-col gap-space-lg">
  <div class="flex flex-col md:flex-row md:items-end justify-between gap-space-md">
    <div class="flex flex-col gap-space-xs">
      <div class="flex items-center gap-space-sm flex-wrap">
        <span class="font-label-caps text-label-caps uppercase px-space-sm py-0.5 rounded-full bg-primary-fixed text-on-primary-fixed-variant tracking-wider">
          Optimasi Irisan Matriks Siakad
        </span>
        <span class="text-outline-variant">•</span>
        <span class="font-metric-mono text-metric-mono text-on-surface-variant">SIAKAD-STMM Engine</span>
      </div>
      <h1 class="font-headline-lg text-headline-lg text-on-surface tracking-tight">
        Penyusun Jadwal &amp; Analisis Jadwal Kuliah
      </h1>
      <p class="font-body-md text-body-md text-on-surface-variant max-w-3xl">
        Komputasi irisan kesibukan <?= $totalAthletes ?> atlet UKM Futsal MMTC terhadap <?= count($allJadwal) ?> entri jadwal kuliah untuk menentukan slot latihan dengan bentrok terendah.
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-space-sm">
      <a href="ai_hub.php?tab=recommend_content" class="h-10 px-space-md bg-blue-600 hover:bg-blue-500 text-white font-body-md-medium text-xs md:text-sm rounded-lg flex items-center gap-space-xs transition-all shadow-sm">
        <span class="material-symbols-outlined text-[18px]">auto_awesome</span>
        <span>Rekomendasi AI</span>
      </a>
      <a href="export_csv.php?type=siakad_template" class="h-10 px-space-md bg-surface-container hover:bg-surface-container-high text-on-surface font-body-md-medium text-xs md:text-sm rounded-lg flex items-center gap-space-xs transition-all">
        <span class="material-symbols-outlined text-[18px]">download</span>
        <span>Template CSV</span>
      </a>
      <?php if (is_admin_or_coach()): ?>
      <button type="button" onclick="openModalById('modal-add-jadwal')" class="h-10 px-space-md bg-surface-container-high hover:bg-surface-container-highest text-on-surface font-body-md-medium text-xs md:text-sm rounded-lg flex items-center gap-space-xs shadow-sm transition-all">
        <span class="material-symbols-outlined text-[18px]">add_circle</span>
        <span>Tambah Jadwal</span>
      </button>
      <button type="button" onclick="openModalById('modal-upload')" class="h-10 px-space-lg bg-primary hover:bg-primary-container text-on-primary font-body-md-medium text-xs md:text-sm rounded-lg flex items-center gap-space-xs shadow-sm transition-all">
        <span class="material-symbols-outlined text-[18px]">upload_file</span>
        <span>Upload CSV Siakad Baru</span>
      </button>
      <?php endif; ?>
    </div>
  </div>

  <!-- Data Ingestion Status Card & Parameter Filter Config -->
  <div class="grid grid-cols-1 xl:grid-cols-12 gap-space-lg">
    <!-- File Ingest Card -->
    <div class="xl:col-span-5 bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col justify-between relative overflow-hidden">
      <div>
        <div class="flex items-start justify-between gap-space-md mb-space-md">
          <div class="flex items-center gap-space-md min-w-0">
            <div class="w-12 h-12 rounded-xl bg-surface-container-low flex items-center justify-center text-primary shadow-sm shrink-0">
              <span class="material-symbols-outlined text-[26px]">dataset</span>
            </div>
            <div class="flex flex-col min-w-0">
              <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Dataset Aktif Terpasang</span>
              <span class="font-headline-sm text-headline-sm text-on-surface truncate">
                <?= e($dataset['nama_file'] ?? 'Jadwal_Kuliah_Default.csv') ?>
              </span>
            </div>
          </div>
          <span class="font-label-caps text-[10px] bg-primary-fixed text-on-primary-fixed-variant px-space-sm py-1 rounded-full uppercase shrink-0">
            Tervalidasi
          </span>
        </div>

        <div class="grid grid-cols-3 gap-space-sm p-space-sm bg-surface-container-low rounded-lg mb-space-md">
          <div class="flex flex-col">
            <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Roster Terdata</span>
            <span class="font-headline-md text-on-surface font-bold"><?= $totalAthletes ?> <span class="font-metric-mono text-xs text-on-surface-variant">Mhs</span></span>
          </div>
          <div class="flex flex-col">
            <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Program Studi</span>
            <span class="font-headline-md text-on-surface font-bold"><?= count($matrix['prodi_counts']) ?> <span class="font-metric-mono text-xs text-on-surface-variant">Prodi</span></span>
          </div>
          <div class="flex flex-col">
            <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Sinkron</span>
            <span class="font-metric-mono text-xs text-primary font-bold">
              <?= $dataset ? date('H:i', strtotime($dataset['uploaded_at'])) . ' WIB' : 'Aktif' ?>
            </span>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-space-xs">
          <?php foreach ($matrix['prodi_counts'] as $pName => $pCount): ?>
            <span class="font-label-caps text-[10px] px-space-sm py-1 rounded bg-surface-container text-on-surface flex items-center gap-space-xs">
              <span class="w-1.5 h-1.5 rounded-full bg-primary-container"></span>
              <?= e($pName) ?> (<?= $pCount ?>)
            </span>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="mt-space-md pt-space-sm flex items-center justify-between text-on-surface-variant border-t border-surface-container">
        <div class="flex items-center gap-space-xs">
          <span class="material-symbols-outlined text-[16px] text-primary">check_circle</span>
          <span class="font-metric-mono text-[11px]">Hash: <?= e(substr($dataset['file_hash'] ?? '84a7e94', 0, 10)) ?>... • <?= count($allJadwal) ?> Matkul</span>
        </div>
        <a href="#daftar-jadwal-kuliah" class="font-label-caps text-[11px] text-primary hover:underline uppercase">Lihat Daftar</a>
      </div>
    </div>

    <!-- Parameter Filter Form -->
    <form method="get" action="jadwal_siakad.php" class="xl:col-span-7 bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col justify-between">
      <div>
        <div class="flex items-center justify-between mb-space-md">
          <div class="flex items-center gap-space-xs">
            <span class="material-symbols-outlined text-primary text-[20px]">tune</span>
            <span class="font-headline-sm text-headline-sm text-on-surface">Parameter Pencarian Slot Sesi</span>
          </div>
          <span class="font-metric-mono text-xs text-on-surface-variant">Algoritma Irisan Real-Time</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-md">
          <div class="flex flex-col gap-1">
            <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Jam Mulai Scan</label>
            <select name="start_hour" class="h-10 px-space-sm bg-surface-container-low rounded-lg font-metric-mono text-xs font-semibold text-on-surface">
              <?php foreach ([15, 16, 17, 18] as $h): ?>
                <option value="<?= $h ?>" <?= $startHour === $h ? 'selected' : '' ?>><?= sprintf('%02d.00 WIB', $h) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="flex flex-col gap-1">
            <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Jam Selesai Scan</label>
            <select name="end_hour" class="h-10 px-space-sm bg-surface-container-low rounded-lg font-metric-mono text-xs font-semibold text-on-surface">
              <?php foreach ([20, 21, 22, 23] as $h): ?>
                <option value="<?= $h ?>" <?= $endHour === $h ? 'selected' : '' ?>><?= sprintf('%02d.00 WIB', $h) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="flex flex-col gap-1">
            <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Durasi Latihan</label>
            <select name="duration" class="h-10 px-space-sm bg-surface-container-low rounded-lg font-metric-mono text-xs font-semibold text-on-surface">
              <option value="2.0" <?= $duration == 2.0 ? 'selected' : '' ?>>2.0 Jam (120m)</option>
              <option value="2.5" <?= $duration == 2.5 ? 'selected' : '' ?>>2.5 Jam (150m)</option>
              <option value="3.0" <?= $duration == 3.0 ? 'selected' : '' ?>>3.0 Jam (180m)</option>
            </select>
          </div>
          <div class="flex flex-col gap-1">
            <label class="font-label-caps text-[10px] text-on-surface-variant uppercase">Min. Kehadiran</label>
            <select name="min_pct" class="h-10 px-space-sm bg-surface-container-low rounded-lg font-metric-mono text-xs font-bold text-primary">
              <option value="75" <?= $minPct === 75 ? 'selected' : '' ?>>≥ 75% Skuad</option>
              <option value="80" <?= $minPct === 80 ? 'selected' : '' ?>>≥ 80% Skuad</option>
              <option value="85" <?= $minPct === 85 ? 'selected' : '' ?>>≥ 85% Skuad</option>
            </select>
          </div>
        </div>
      </div>

      <div class="mt-space-md pt-space-sm flex flex-col sm:flex-row items-center justify-between gap-space-md bg-surface-container-low p-space-sm rounded-lg">
        <div class="flex items-center gap-space-sm text-xs">
          <span class="w-2.5 h-2.5 rounded-full bg-primary-container shrink-0"></span>
          <span>Jeda istirahat pasca praktikum:</span>
          <select name="break_min" class="bg-surface-container-lowest px-2 py-1 rounded font-metric-mono font-bold text-xs">
            <option value="0" <?= $breakMin === 0 ? 'selected' : '' ?>>0 Menit</option>
            <option value="15" <?= $breakMin === 15 ? 'selected' : '' ?>>15 Menit</option>
            <option value="30" <?= $breakMin === 30 ? 'selected' : '' ?>>30 Menit</option>
          </select>
        </div>
        <button type="submit" class="h-9 px-space-md bg-primary hover:bg-primary-container text-on-primary rounded-lg font-body-md-medium text-xs flex items-center gap-1 shadow-sm transition-colors">
          <span class="material-symbols-outlined text-[16px]">calculate</span>
          <span>Hitung Ulang Irisan</span>
        </button>
      </div>
    </form>
  </div>
</section>

<!-- Center Stage - 3 Rekomendasi Algoritma Irisan Otomatis -->
<section class="flex flex-col gap-space-md">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-xs">
    <div>
      <h2 class="font-headline-lg text-headline-lg text-on-surface">Rekomendasi Algoritma Irisan Otomatis</h2>
      <p class="font-body-md text-body-md text-on-surface-variant">Hasil evaluasi matriks bentrok waktu perkuliahan seluruh skuat UKM Futsal MMTC.</p>
    </div>
    <span class="font-label-caps text-label-caps bg-surface-container text-on-surface px-space-md py-1 rounded-full uppercase tracking-wider">
      <?= count($recs) ?> Opsi Terbaik Ditemukan
    </span>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
    <?php foreach ($recs as $idx => $rec):
        $isRank1 = ($idx === 0);
        $colSpan = $isRank1 ? 'lg:col-span-5' : ($idx === 1 ? 'lg:col-span-4' : 'lg:col-span-3');
        $conflictsJson = htmlspecialchars(json_encode($rec['conflicts']), ENT_QUOTES, 'UTF-8');
    ?>
    <div class="<?= $colSpan ?> bg-surface-container-lowest rounded-xl p-space-lg <?= $isRank1 ? 'shadow-md' : 'shadow-sm' ?> flex flex-col justify-between relative overflow-hidden">
      <?php if ($isRank1): ?>
        <div class="absolute top-0 left-0 right-0 h-1.5 bg-primary-container"></div>
      <?php endif; ?>

      <div class="flex flex-col gap-space-md">
        <div class="flex items-center justify-between flex-wrap gap-1">
          <div class="flex items-center gap-space-xs">
            <span class="<?= $isRank1 ? 'bg-primary text-on-primary' : 'bg-surface-container-high text-on-surface' ?> font-label-caps text-[10px] px-space-sm py-1 rounded-full uppercase font-bold tracking-wider flex items-center gap-1">
              <?php if ($isRank1): ?><span class="material-symbols-outlined text-[14px]">star</span><?php endif; ?>
              RANK #<?= $idx + 1 ?> <?= $isRank1 ? 'UTAMA' : ($idx === 1 ? 'OPSIONAL' : 'CADANGAN') ?>
            </span>
          </div>
          <span class="font-metric-mono text-xs font-bold <?= $isRank1 ? 'text-primary' : 'text-on-surface-variant' ?>">Score: <?= number_format($rec['score'], 1) ?>/10</span>
        </div>

        <div class="flex flex-col">
          <span class="font-label-caps text-[10px] uppercase text-on-surface-variant">
            <?= $isRank1 ? 'Jadwal Sesi Optimal' : 'Slot Alternatif' ?>
          </span>
          <div class="flex items-baseline gap-space-sm flex-wrap">
            <h3 class="<?= $isRank1 ? 'font-display-hero text-display-hero' : 'font-headline-lg text-headline-lg' ?> text-on-surface font-extrabold tracking-tight">
              <?= e($rec['hari']) ?>
            </h3>
            <span class="font-headline-md text-primary font-bold">
              <?= e($rec['jam_mulai_disp']) ?> – <?= e($rec['jam_selesai_disp']) ?> WIB
            </span>
          </div>
          <span class="font-body-md text-xs text-on-surface-variant flex items-center gap-space-xs mt-1">
            <span class="material-symbols-outlined text-[16px] text-primary">stadium</span>
            <?= e(GOR_NAME) ?> • <?= $rec['durasi_jam'] ?> Jam
          </span>
        </div>

        <div class="p-space-md bg-surface-container-low rounded-xl flex flex-col gap-space-sm">
          <div class="flex items-center justify-between">
            <span class="font-body-md-medium text-xs text-on-surface font-semibold">Tingkat Bebas Kuliah</span>
            <span class="font-headline-lg text-primary font-extrabold"><?= $rec['free_pct'] ?>%</span>
          </div>
          <div class="w-full h-2.5 bg-surface-container rounded-full overflow-hidden">
            <div class="<?= $rec['meets_min'] ? 'bg-primary-container' : 'bg-tertiary-container' ?> h-full rounded-full" style="width: <?= $rec['free_pct'] ?>%;"></div>
          </div>
          <div class="flex items-center justify-between font-metric-mono text-xs">
            <span class="text-on-surface font-bold"><?= $rec['free_count'] ?> / <?= $rec['total_atlet'] ?> Bebas</span>
            <span class="text-error font-semibold"><?= $rec['busy_count'] ?> Bentrok</span>
          </div>
        </div>

        <?php if ($isRank1 && count($rec['ready_pillars']) > 0): ?>
        <div class="flex flex-col gap-space-xs">
          <span class="font-label-caps text-[10px] uppercase text-on-surface-variant">Pilar Tim Siap Sedia:</span>
          <div class="flex flex-wrap items-center gap-space-xs">
            <?php foreach ($rec['ready_pillars'] as $pillar): ?>
              <span class="h-7 px-space-sm bg-surface-container rounded-full font-label-caps text-[10px] text-on-surface flex items-center gap-1">
                <span class="w-2 h-2 rounded-full bg-primary-container"></span> <?= e($pillar) ?>
              </span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="flex flex-col gap-space-xs mt-space-lg">
        <?php if (is_admin_or_coach()): ?>
        <form method="post" action="actions/jadwal_action.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="broadcast_schedule" />
          <input type="hidden" name="hari" value="<?= e($rec['hari']) ?>" />
          <input type="hidden" name="jam_mulai" value="<?= e($rec['jam_mulai']) ?>" />
          <input type="hidden" name="jam_selesai" value="<?= e($rec['jam_selesai']) ?>" />
          <input type="hidden" name="rank_label" value="Rank #<?= $idx + 1 ?>" />
          <button type="submit" class="<?= $isRank1 ? 'h-12 bg-primary-container hover:bg-primary text-on-primary font-headline-sm' : 'h-10 bg-surface-container hover:bg-surface-container-high text-on-surface font-body-md-medium text-xs' ?> w-full rounded-lg flex items-center justify-center gap-space-xs shadow-sm transition-all">
            <span class="material-symbols-outlined text-[18px]"><?= $isRank1 ? 'send' : 'event_repeat' ?></span>
            <span><?= $isRank1 ? 'Jadwalkan & Umumkan ke Bot' : 'Pilih Jadwal Alternatif' ?></span>
          </button>
        </form>
        <?php endif; ?>

        <button type="button"
                onclick='showSlotConflictModal("<?= e($rec['hari'] . ", " . $rec["jam_mulai_disp"] . " – " . $rec["jam_selesai_disp"] . " WIB") ?>", <?= $conflictsJson ?>)'
                class="h-10 w-full bg-surface-container hover:bg-surface-container-high text-on-surface font-body-md-medium text-xs rounded-lg flex items-center justify-center gap-space-xs transition-all">
          <span class="material-symbols-outlined text-[16px]">group_off</span>
          <span>Lihat Detail <?= $rec['busy_count'] ?> NIM Bentrok</span>
        </button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Heatmap Matrix & Basecamp -->
<section class="grid grid-cols-1 xl:grid-cols-12 gap-space-lg">
  <div class="xl:col-span-9 bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col gap-space-md">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-sm border-b border-surface-container">
      <div>
        <div class="flex items-center gap-space-xs">
          <span class="material-symbols-outlined text-primary text-[22px]">grid_on</span>
          <h3 class="font-headline-md text-headline-md text-on-surface">Matriks Heatmap Kepadatan Jadwal Kuliah</h3>
        </div>
        <p class="font-body-md text-xs text-on-surface-variant">Distribusi ketersediaan <?= $totalAthletes ?> anggota per slot jam. Klik sel mana saja untuk melihat daftar mahasiswa yang kuliah.</p>
      </div>
      <div class="flex flex-wrap items-center gap-space-md text-xs font-metric-mono">
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded bg-primary-fixed inline-block"></span> ≥80% Bebas</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded bg-tertiary-fixed inline-block"></span> 60–79% Moderat</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded bg-error-container inline-block"></span> &lt;60% Padat</span>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full border-collapse text-left min-w-[640px]">
        <thead>
          <tr class="text-on-surface-variant font-label-caps text-label-caps uppercase">
            <th class="py-space-sm px-space-sm w-28">Slot Waktu</th>
            <?php foreach ($days as $day): ?>
              <th class="py-space-sm px-space-sm text-center <?= $day === $topDay ? 'bg-primary/5 rounded-t text-primary' : '' ?>">
                <?= e($day) ?><?= $day === $topDay ? ' ⭐' : '' ?>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody class="font-metric-mono text-[13px] divide-y divide-surface-container-low">
          <?php foreach ($heatmap as $row): ?>
          <tr>
            <td class="py-space-sm px-space-sm font-semibold text-on-surface text-xs"><?= e($row['slot_label']) ?></td>
            <?php foreach ($days as $day):
                $cell = $row['cells'][$day];
                $pct = $cell['pct'];
                $cls = $pct >= 80
                    ? 'bg-primary-fixed text-on-primary-fixed-variant'
                    : ($pct >= 60 ? 'bg-tertiary-fixed text-on-tertiary-fixed-variant' : 'bg-error-container/70 text-on-error-container');
                $cellConflicts = htmlspecialchars(json_encode($cell['conflicts']), ENT_QUOTES, 'UTF-8');
            ?>
            <td class="p-1 <?= $day === $topDay ? 'bg-primary/5' : '' ?>">
              <button type="button"
                      onclick='showSlotConflictModal("<?= e($day . ", " . $row["slot_label"] . " WIB") ?>", <?= $cellConflicts ?>)'
                      class="w-full py-2.5 rounded <?= $cls ?> text-center font-bold hover:opacity-85 transition-opacity"
                      title="<?= $cell['free_count'] ?> Bebas, <?= $cell['busy_count'] ?> Kuliah">
                <?= $cell['free_count'] ?> <span class="text-[10px] font-normal">Bebas</span>
              </button>
            </td>
            <?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Basecamp GOR Status -->
  <div class="xl:col-span-3 flex flex-col gap-space-md">
    <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col justify-between gap-space-md">
      <div class="flex items-center justify-between">
        <span class="font-label-caps text-[10px] uppercase text-on-surface-variant">Basecamp &amp; Home Ground</span>
        <span class="font-label-caps text-[10px] bg-primary-fixed text-on-primary-fixed-variant px-2 py-0.5 rounded-full uppercase">Terkonfirmasi</span>
      </div>
      <div class="relative w-full h-36 rounded-lg overflow-hidden shadow-inner">
        <img src="assets/images/gor_stmm_court.svg" alt="GOR Sasana Krida STMM" class="w-full h-full object-cover" />
      </div>
      <div class="flex flex-col gap-1.5 text-xs">
        <div class="flex justify-between"><span class="text-on-surface-variant">Lapangan:</span><strong class="text-primary">Vinyl 40x20m</strong></div>
        <div class="flex justify-between"><span class="text-on-surface-variant">Penanggung Jawab:</span><strong>Biro Sarpras MMTC</strong></div>
        <div class="flex justify-between"><span class="text-on-surface-variant">Lampu Arena:</span><strong class="text-primary">Aktif (1200 Lux)</strong></div>
      </div>
    </div>

    <div class="bg-primary rounded-xl p-space-lg shadow-sm text-on-primary flex flex-col gap-space-sm">
      <div class="flex items-center justify-between">
        <span class="font-label-caps text-[10px] uppercase text-primary-fixed">Bot Dispatch Channel</span>
        <span class="w-2 h-2 rounded-full bg-primary-fixed-dim animate-ping"></span>
      </div>
      <h4 class="font-headline-sm font-bold">@FutsalMate_STMM_Bot</h4>
      <p class="font-body-md text-xs text-on-primary/85">
        Jadwal terpilih otomatis tersimpan ke tabel <code>sesi_latihan</code> dan dicatat di log siaran Telegram UKM Futsal.
      </p>
    </div>
  </div>
</section>

<!-- Tabel Daftar Jadwal Kuliah Terdaftar (CRUD) -->
<section id="daftar-jadwal-kuliah" class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden">
  <div class="p-space-lg flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm bg-surface-container-low/50">
    <div>
      <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">Daftar Jadwal Kuliah Anggota (Basis Matriks)</h3>
      <p class="font-body-md text-xs text-on-surface-variant">Total <?= count($allJadwal) ?> entri perkuliahan tersimpan di MySQL.</p>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse text-xs">
      <thead>
        <tr class="bg-surface-container font-label-caps text-[11px] text-on-surface-variant uppercase">
          <th class="py-2.5 px-space-lg">Mahasiswa (NIM)</th>
          <th class="py-2.5 px-space-md">Prodi</th>
          <th class="py-2.5 px-space-md">Hari</th>
          <th class="py-2.5 px-space-md">Jam Kuliah</th>
          <th class="py-2.5 px-space-md">Mata Kuliah &amp; Ruang</th>
          <?php if (is_admin_or_coach()): ?><th class="py-2.5 px-space-lg text-right">Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody class="divide-y divide-surface-container-low">
        <?php foreach ($allJadwal as $j): ?>
        <tr class="hover:bg-surface-container-low/50">
          <td class="py-2.5 px-space-lg font-semibold"><?= e($j['nama_lengkap']) ?> <span class="font-metric-mono text-on-surface-variant font-normal">(<?= e($j['nim']) ?>)</span></td>
          <td class="py-2.5 px-space-md"><?= e($j['prodi']) ?></td>
          <td class="py-2.5 px-space-md font-bold text-primary"><?= e($j['hari']) ?></td>
          <td class="py-2.5 px-space-md font-metric-mono"><?= e(substr($j['jam_mulai'], 0, 5)) ?> – <?= e(substr($j['jam_selesai'], 0, 5)) ?> WIB</td>
          <td class="py-2.5 px-space-md"><?= e($j['mata_kuliah']) ?> <span class="text-on-surface-variant">• <?= e($j['ruang']) ?></span></td>
          <?php if (is_admin_or_coach()): ?>
          <td class="py-2.5 px-space-lg text-right">
            <button type="button"
                    onclick="openDeleteModal({ actionUrl: 'actions/jadwal_action.php', id: '<?= e($j['id_jadwal']) ?>', title: 'Hapus Jadwal Kuliah', desc: 'Hapus jadwal <?= e($j['mata_kuliah']) ?> milik <?= e($j['nama_lengkap']) ?>?' })"
                    class="p-1.5 rounded-lg text-error hover:bg-error-container/40 transition-colors" title="Hapus Jadwal">
              <span class="material-symbols-outlined text-[18px]">delete</span>
            </button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Detail Bentrok Slot -->
<div id="modal-conflict" class="fixed inset-0 z-50 bg-inverse-surface/60 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md max-h-[85vh] overflow-y-auto">
    <div class="flex items-start justify-between">
      <div class="flex items-center gap-space-sm">
        <div class="w-10 h-10 rounded-lg bg-error-container text-on-error-container flex items-center justify-center">
          <span class="material-symbols-outlined text-[22px]">group_off</span>
        </div>
        <div>
          <h4 class="font-headline-sm font-bold text-on-surface" id="conflict-modal-title">Daftar Anggota Bentrok</h4>
          <span class="font-metric-mono text-xs text-on-surface-variant" id="conflict-modal-slot">-</span>
        </div>
      </div>
      <button type="button" onclick="closeModalById('modal-conflict')" class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <div id="conflict-modal-list" class="flex flex-col gap-space-sm divide-y divide-surface-container"></div>
    <div class="flex justify-end pt-space-xs">
      <button type="button" onclick="closeModalById('modal-conflict')" class="h-10 px-space-md bg-primary text-on-primary rounded-lg text-xs font-semibold">Tutup</button>
    </div>
  </div>
</div>

<!-- Modal Upload CSV Siakad -->
<div id="modal-upload" class="fixed inset-0 z-50 bg-inverse-surface/60 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-start justify-between">
      <div>
        <h4 class="font-headline-sm font-bold text-on-surface">Unggah CSV Jadwal Kuliah Siakad</h4>
        <p class="font-body-md text-xs text-on-surface-variant">Kolom wajib: NIM, HARI, JAM_MULAI, JAM_SELESAI (opsional: MATA_KULIAH, RUANG)</p>
      </div>
      <button type="button" onclick="closeModalById('modal-upload')" class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/jadwal_action.php" enctype="multipart/form-data" class="flex flex-col gap-space-md">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_csv" />
      <div>
        <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1">Label Semester</label>
        <input name="semester_label" type="text" required value="<?= e($dataset['semester_label'] ?? 'Semester Ganjil 2024/2025') ?>"
               class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
      </div>
      <div>
        <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1">Pilih File CSV (.csv)</label>
        <input name="csv_file" type="file" accept=".csv" required class="w-full p-3 bg-surface-container-low rounded-lg text-xs" />
      </div>
      <label class="flex items-center gap-2 text-xs text-on-surface cursor-pointer">
        <input type="checkbox" name="replace_existing" value="1" class="w-4 h-4 rounded text-primary" />
        <span>Ganti seluruh jadwal kuliah lama dengan isi CSV baru ini</span>
      </label>
      <div class="flex justify-end gap-2">
        <button type="button" onclick="closeModalById('modal-upload')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold flex items-center gap-1">
          <span class="material-symbols-outlined text-[16px]">sync</span>
          <span>Impor &amp; Hitung Irisan</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tambah Jadwal Individual -->
<div id="modal-add-jadwal" class="fixed inset-0 z-50 bg-inverse-surface/60 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-start justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Tambah Jadwal Kuliah Anggota</h4>
      <button type="button" onclick="closeModalById('modal-add-jadwal')" class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/jadwal_action.php" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_jadwal" />
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Mahasiswa</label>
        <select name="telegram_user_id" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm">
          <?php foreach ($allMembers as $m): ?>
            <option value="<?= (int)$m['telegram_user_id'] ?>"><?= e($m['nama_lengkap']) ?> (<?= e($m['nim']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-3 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Hari</label>
          <select name="hari" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-sm">
            <?php foreach ($days as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Jam Mulai</label>
          <input name="jam_mulai" type="time" required value="18:00" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Jam Selesai</label>
          <input name="jam_selesai" type="time" required value="20:30" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Mata Kuliah</label>
          <input name="mata_kuliah" type="text" required placeholder="Contoh: Praktikum 3D" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Ruang</label>
          <input name="ruang" type="text" placeholder="Contoh: Lab Komputer 2" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('modal-add-jadwal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Jadwal</button>
      </div>
    </form>
  </div>
</div>

<script>
function showSlotConflictModal(slotText, conflicts) {
  document.getElementById('conflict-modal-slot').textContent = 'Slot: ' + slotText;
  document.getElementById('conflict-modal-title').textContent = conflicts.length + ' NIM Anggota Bentrok';
  const list = document.getElementById('conflict-modal-list');
  list.innerHTML = '';

  if (!conflicts || conflicts.length === 0) {
    list.innerHTML = '<div class="p-4 rounded-lg bg-primary-fixed/40 text-on-primary-fixed-variant text-xs font-semibold">Tidak ada anggota yang bentrok kuliah pada slot waktu ini (100% bebas kuliah).</div>';
  } else {
    conflicts.forEach(c => {
      const item = document.createElement('div');
      item.className = 'pt-space-sm flex items-center justify-between gap-2';
      item.innerHTML = `
        <div class="flex flex-col">
          <span class="font-body-md-medium text-xs font-semibold text-on-surface"></span>
          <span class="font-metric-mono text-[11px] text-on-surface-variant"></span>
        </div>
        <span class="font-label-caps text-[10px] px-2 py-1 bg-surface-container text-error rounded font-bold uppercase text-right"></span>
      `;
      item.querySelector('span.font-semibold').textContent = c.nama_lengkap;
      item.querySelector('span.font-metric-mono').textContent = `NIM ${c.nim} • ${c.prodi} (Sem ${c.semester})`;
      item.querySelector('span.text-error').textContent = `${c.mata_kuliah} (${c.jam})`;
      list.appendChild(item);
    });
  }
  openModalById('modal-conflict');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
