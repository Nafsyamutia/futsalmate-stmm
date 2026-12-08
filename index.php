<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/haversine.php';

$user = require_login();
$pdo = get_pdo();

// Ambil seluruh sesi untuk selector
$allSessions = $pdo->query(
    "SELECT * FROM sesi_latihan ORDER BY FIELD(status_sesi, 'Aktif', 'Terjadwal', 'Selesai'), tanggal DESC"
)->fetchAll();

$selectedSesiId = $_GET['sesi'] ?? '';
$activeSesi = null;
foreach ($allSessions as $s) {
    if ($selectedSesiId !== '' && $s['id_sesi'] === $selectedSesiId) {
        $activeSesi = $s;
        break;
    }
}
if (!$activeSesi && count($allSessions) > 0) {
    $activeSesi = $allSessions[0];
}

// Filter Prodi
$filterProdi = $_GET['prodi'] ?? 'ALL';

// Ambil data presensi sesi terpilih
$presensiRows = [];
$izinRecent = [];
$kpi = [
    'hadir'        => 0,
    'telat'        => 0,
    'izin_ok'      => 0,
    'menunggu'     => 0,
    'total_target' => 0,
    'avg_gps'      => 0.0,
    'ontime_pct'   => 0.0,
    'valid_zone'   => 0,
    'out_zone'     => 0,
];

$totalAthletes = (int)$pdo->query("SELECT COUNT(*) FROM anggota WHERE role != 'Pelatih'")->fetchColumn();
$kpi['total_target'] = max(1, $totalAthletes);

if ($activeSesi) {
    $stmt = $pdo->prepare(
        "SELECT p.*, a.nama_lengkap, a.nim, a.prodi, a.posisi, a.username_telegram, a.role AS role_anggota
         FROM presensi p
         INNER JOIN anggota a ON a.telegram_user_id = p.telegram_user_id
         WHERE p.id_sesi = :sid
         ORDER BY COALESCE(p.waktu_checkin, p.updated_at) DESC"
    );
    $stmt->execute(['sid' => $activeSesi['id_sesi']]);
    $presensiRows = $stmt->fetchAll();

    $gpsSum = 0.0;
    $gpsCnt = 0;
    foreach ($presensiRows as $r) {
        if ($r['status'] === 'Hadir') {
            $kpi['hadir']++;
        } elseif ($r['status'] === 'Terlambat') {
            $kpi['telat']++;
        } elseif ($r['status'] === 'Izin') {
            if ($r['status_verifikasi_izin'] === 'Disetujui') {
                $kpi['izin_ok']++;
            } else {
                $kpi['menunggu']++;
            }
        } elseif ($r['status'] === 'Terdaftar') {
            $kpi['menunggu']++;
        }

        if ($r['jarak_gps_meter'] !== null) {
            $d = (float)$r['jarak_gps_meter'];
            if ($d <= (float)$activeSesi['radius_toleransi_meter']) {
                $gpsSum += $d;
                $gpsCnt++;
                $kpi['valid_zone']++;
            } else {
                $kpi['out_zone']++;
            }
        }
    }

    $checkedCount = $kpi['hadir'] + $kpi['telat'];
    $kpi['avg_gps'] = $gpsCnt > 0 ? round($gpsSum / $gpsCnt, 1) : 0.0;
    $kpi['ontime_pct'] = $checkedCount > 0 ? round(($kpi['hadir'] / $checkedCount) * 100, 1) : 0.0;

    $izinRecent = $pdo->query(
        "SELECT p.*, a.nama_lengkap, a.nim, a.prodi
         FROM presensi p
         INNER JOIN anggota a ON a.telegram_user_id = p.telegram_user_id
         WHERE p.status = 'Izin'
         ORDER BY p.updated_at DESC
         LIMIT 3"
    )->fetchAll();
}

$filteredRows = array_values(array_filter($presensiRows, function ($r) use ($filterProdi) {
    if ($filterProdi === 'ALL') {
        return true;
    }
    return stripos($r['prodi'], $filterProdi) !== false;
}));

// Anggota untuk modal Check-in & Override Manual
$allMembers = $pdo->query("SELECT telegram_user_id, nama_lengkap, nim, prodi FROM anggota WHERE role != 'Pelatih' ORDER BY nama_lengkap ASC")->fetchAll();
$lastBotLog = $pdo->query("SELECT * FROM bot_logs ORDER BY id_log DESC LIMIT 1")->fetch();

// Hitung sisa waktu sesi
$secondsLeft = 0;
if ($activeSesi) {
    $endTs = strtotime($activeSesi['tanggal'] . ' ' . $activeSesi['jam_selesai']);
    $secondsLeft = max(0, $endTs - time());
}

$venueLabel = $activeSesi['nama_lapangan'] ?? (defined('GOR_NAME') ? GOR_NAME : 'AYWS Futsal & Sports Center');
$pageTitle = 'Presensi Geofencing & Monitoring Lapangan';
$activeMenu = 'ringkasan-presensi-gps';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Banner & Selector -->
<div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#0b192c] via-[#112a4a] to-[#1d4ed8] p-6 lg:p-7 text-white shadow-xl shadow-blue-950/15 flex flex-col xl:flex-row xl:items-center justify-between gap-4">
  <div class="flex flex-col">
    <h1 class="font-headline-lg md:font-display-hero text-2xl md:text-[32px] !text-white font-extrabold tracking-tight">
      Presensi Geofencing &amp; Monitoring Lapangan
    </h1>
    <p class="text-xs text-sky-100/80 mt-1">
      <strong>Check-in GPS</strong>: validasi koordinat &amp; jarak radius (Haversine) • <strong>Validasi Darurat</strong>: input/override manual oleh pengurus/pelatih saat kendala GPS/sinyal.
    </p>
  </div>
  <div class="flex flex-wrap items-center gap-space-sm">
    <!-- Selector Sesi -->
    <form method="get" action="index.php" class="bg-surface-container-lowest px-space-md py-1.5 rounded-xl shadow-sm flex items-center gap-space-sm">
      <div class="flex flex-col">
        <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Pilih Sesi</span>
        <select name="sesi" onchange="this.form.submit()" class="bg-transparent font-metric-mono text-xs font-bold text-on-surface focus:outline-none cursor-pointer">
          <?php foreach ($allSessions as $s): ?>
            <option value="<?= e($s['id_sesi']) ?>" <?= ($activeSesi && $activeSesi['id_sesi'] === $s['id_sesi']) ? 'selected' : '' ?>>
              <?= e($s['kode_sesi']) ?> (<?= e($s['status_sesi']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="h-7 w-px bg-surface-container-high"></div>
      <div class="flex flex-col">
        <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Tenggat</span>
        <span class="font-metric-mono text-xs text-primary font-bold">
          <?= $activeSesi ? e(substr($activeSesi['tenggat_absen'], 0, 5)) . ' WIB' : '-' ?>
        </span>
      </div>
    </form>

    <button type="button" onclick="openModalById('checkin-modal')" title="Presensi berbasis koordinat GPS & radius"
            class="h-11 px-space-md bg-primary hover:bg-primary-container text-on-primary rounded-xl font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs shadow-sm transition-all">
      <span class="material-symbols-outlined text-[18px]">my_location</span>
      <span>Check-in GPS</span>
    </button>

    <?php if (is_admin_or_coach()): ?>
    <button type="button" onclick="openModalById('manual-modal')" title="Input kehadiran manual oleh pengurus saat kendala GPS"
            class="h-11 px-space-md bg-[#132c52] hover:bg-[#1c3d70] text-sky-100 border border-sky-400/30 rounded-xl font-body-md-medium text-xs md:text-sm flex items-center gap-space-xs shadow-sm transition-all">
      <span class="material-symbols-outlined text-[18px]">verified_user</span>
      <span>Validasi Darurat</span>
    </button>
    <?php endif; ?>
  </div>
</div>

<!-- 1. Executive Metric KPI Cards -->
<?php
$hadirTotal = $kpi['hadir'] + $kpi['telat'];
$hadirPct = round(($hadirTotal / $kpi['total_target']) * 100, 1);
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-md">
  <!-- Card 1: Kehadiran -->
  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between relative overflow-hidden">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase tracking-wider">Kehadiran Sesi</span>
      <span class="material-symbols-outlined text-primary text-[22px]">groups</span>
    </div>
    <div class="mt-space-md mb-space-sm flex items-baseline gap-2">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold">
        <?= $hadirTotal ?><span class="text-on-surface-variant font-normal text-headline-lg">/<?= $totalAthletes ?></span>
      </span>
      <span class="font-metric-mono text-metric-mono text-primary font-bold bg-primary-fixed/40 px-1.5 py-0.5 rounded text-xs"><?= $hadirPct ?>%</span>
    </div>
    <div class="flex items-center justify-between text-xs text-on-surface-variant">
      <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-secondary"></span><?= $kpi['izin_ok'] ?> Izin Disetujui</span>
      <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-tertiary-container"></span><?= $kpi['menunggu'] ?> Menunggu</span>
    </div>
    <div class="w-full bg-surface-container h-1.5 rounded-full mt-3 overflow-hidden">
      <div class="bg-primary-container h-full rounded-full" style="width: <?= min(100, $hadirPct) ?>%"></div>
    </div>
  </div>

  <!-- Card 2: GPS Haversine -->
  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between relative overflow-hidden">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase tracking-wider">Akurasi Haversine</span>
      <span class="material-symbols-outlined text-secondary text-[22px]">radar</span>
    </div>
    <div class="mt-space-md mb-space-sm flex items-baseline gap-2">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold">
        <?= number_format($kpi['avg_gps'], 1) ?><span class="text-on-surface-variant font-headline-sm"> m</span>
      </span>
      <span class="font-label-caps text-label-caps text-on-primary-fixed-variant bg-primary-fixed px-1.5 py-0.5 rounded">PRESISI</span>
    </div>
    <div class="w-full bg-surface-container h-1.5 rounded-full mt-3 overflow-hidden">
      <div class="bg-primary h-full rounded-full" style="width: <?= min(100, $kpi['avg_gps']) ?>%"></div>
    </div>
  </div>

  <!-- Card 3: Ketepatan Waktu -->
  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between relative overflow-hidden">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase tracking-wider">Ketepatan Waktu</span>
      <span class="material-symbols-outlined text-tertiary text-[22px]">pace</span>
    </div>
    <div class="mt-space-md mb-space-sm flex items-baseline gap-2">
      <span class="font-display-hero text-display-hero text-on-surface font-extrabold">
        <?= number_format($kpi['ontime_pct'], 1) ?><span class="text-headline-lg font-bold text-on-surface">%</span>
      </span>
      <span class="font-metric-mono text-metric-mono text-tertiary font-bold bg-tertiary-fixed px-1.5 py-0.5 rounded text-xs">ON-TIME</span>
    </div>
    <p class="font-body-md text-on-surface-variant text-xs truncate">
      <?= $kpi['hadir'] ?> tepat waktu, <?= $kpi['telat'] ?> terlambat (&gt;15m)
    </p>
    <div class="w-full bg-surface-container h-1.5 rounded-full mt-3 overflow-hidden">
      <div class="bg-tertiary-container h-full rounded-full" style="width: <?= min(100, $kpi['ontime_pct']) ?>%"></div>
    </div>
  </div>

  <!-- Card 4: Bot Sync -->
  <div class="bg-surface-container-lowest p-space-lg rounded-xl shadow-sm flex flex-col justify-between relative overflow-hidden">
    <div class="flex items-center justify-between">
      <span class="font-label-caps text-label-caps text-on-surface-variant uppercase tracking-wider">Telegram Bot Sync</span>
      <div class="w-2.5 h-2.5 rounded-full bg-primary-container animate-ping"></div>
    </div>
    <div class="mt-space-md mb-space-sm">
      <span class="font-headline-md text-headline-md text-on-surface font-bold block">@FutsalMate_STMM_Bot</span>
      <span class="font-metric-mono text-metric-mono text-primary font-bold text-xs">
        <?= $lastBotLog ? 'Terakhir: ' . e($lastBotLog['command_name']) : 'Siap Menerima Perintah' ?>
      </span>
    </div>
    <div class="flex items-center justify-between pt-2">
      <span class="font-metric-mono text-metric-mono text-on-surface-variant text-[11px]">
        <?= $lastBotLog ? date('H:i', strtotime($lastBotLog['created_at'])) . ' WIB' : 'Webhook Ready' ?>
      </span>
      <span class="font-label-caps text-label-caps bg-surface-container-high px-1.5 py-0.5 rounded text-on-surface">v2.4 ACTIVE</span>
    </div>
  </div>
</div>

<!-- 2. Main Grid Layout (8 cols / 4 cols) -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
  <!-- LEFT COLUMN -->
  <div class="lg:col-span-8 flex flex-col gap-space-lg">
    <!-- Interactive Live Field Radar Map Card -->
    <div class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden flex flex-col">
      <div class="p-space-lg bg-[#09182e] border-b border-sky-400/25 flex flex-wrap items-center justify-between gap-space-md">
        <div class="flex items-center gap-space-md">
          <div class="w-9 h-9 rounded-lg bg-sky-500/15 border border-sky-400/30 text-sky-400 flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]">my_location</span>
          </div>
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h2 class="font-headline-sm text-headline-sm text-white font-bold">
                <?= e($venueLabel) ?>
              </h2>
              <span class="font-label-caps text-label-caps bg-primary text-on-primary px-2 py-0.5 rounded">
                RADIUS &le; <?= (int)($activeSesi['radius_toleransi_meter'] ?? GOR_RADIUS_DEFAULT) ?>M
              </span>
            </div>
            <p class="font-metric-mono text-metric-mono text-sky-200/80 text-xs">
              Titik Tengah: <?= e($activeSesi['latitude'] ?? GOR_LAT) ?>, <?= e($activeSesi['longitude'] ?? GOR_LNG) ?>
            </p>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button type="button" onclick="document.getElementById('geofence-rings').classList.toggle('opacity-0')"
            class="h-8 px-space-md bg-[#132c52] hover:bg-[#1c3d70] text-sky-200 border border-sky-400/30 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition">
            <span class="material-symbols-outlined text-[16px]">layers</span>
            <span>Layer Geofence</span>
          </button>
          <?php if (is_admin_or_coach()): ?>
          <button type="button" onclick="openModalById('manual-modal')"
            class="h-8 px-space-md bg-[#132c52] hover:bg-[#1c3d70] text-sky-200 border border-sky-400/30 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition">
            <span class="material-symbols-outlined text-[16px]">touch_app</span>
            <span>/absenmanual</span>
          </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Radar & Google Maps Canvas (Dinamis Per Sesi) -->
      <?php
      $centerLat = (float)($activeSesi['latitude'] ?? GOR_LAT);
      $centerLng = (float)($activeSesi['longitude'] ?? GOR_LNG);
      $tolRadius = (float)($activeSesi['radius_toleransi_meter'] ?? GOR_RADIUS_DEFAULT);
      ?>
      <div class="relative w-full h-80 bg-surface-container-highest overflow-hidden flex items-center justify-center">
        <iframe
          id="gmaps-live-frame"
          class="absolute inset-0 w-full h-full border-0 opacity-95"
          loading="lazy"
          referrerpolicy="no-referrer-when-downgrade"
          src="https://maps.google.com/maps?q=<?= $centerLat ?>,<?= $centerLng ?>&z=17&output=embed">
        </iframe>

        <svg id="geofence-rings" class="absolute inset-0 w-full h-full pointer-events-none transition-opacity" xmlns="http://www.w3.org/2000/svg">
          <circle cx="50%" cy="50%" fill="rgba(16, 185, 129, 0.12)" r="110" stroke="#006c49" stroke-dasharray="6 4" stroke-width="2"></circle>
        </svg>

        <!-- Dynamic Member GPS Avatar Pins from MySQL -->
        <?php
        $avatarPalettes = [
            'bg-emerald-600 text-white',
            'bg-teal-600 text-white',
            'bg-cyan-700 text-white',
            'bg-sky-700 text-white',
            'bg-indigo-600 text-white',
            'bg-violet-600 text-white',
            'bg-amber-600 text-white',
        ];

        $validIndex = 0;
        foreach ($presensiRows as $idx => $r):
            if ($r['latitude_checkin'] === null || $r['longitude_checkin'] === null) {
                continue;
            }
            $isCheckedOut = !empty($r['waktu_checkout']);

            $dist = (float)$r['jarak_gps_meter'];
            $isOut = $dist > $tolRadius;

            if (!$isOut) {
                $angle = ($validIndex * 137.5) * (M_PI / 180);
                $ratio = min(1.0, max(0.25, $dist / max(1.0, $tolRadius)));
                $leftPct = 50 + (cos($angle) * 16 * $ratio);
                $topPct  = 50 + (sin($angle) * 26 * $ratio);
                $validIndex++;
            } else {
                $pos = radar_offset_percent((float)$r['latitude_checkin'], (float)$r['longitude_checkin'], $centerLat, $centerLng, 150.0);
                $leftPct = max(8, min(92, (float)$pos['left']));
                $topPct  = max(12, min(82, (float)$pos['top']));
            }

            $ringColor = $isCheckedOut
                ? 'ring-slate-400 opacity-75'
                : ($isOut ? 'ring-error' : 'ring-primary');

            $bgAvatar = $isOut
                ? 'bg-error text-on-error'
                : $avatarPalettes[$idx % count($avatarPalettes)];

            $badgeStatus = $isCheckedOut
                ? 'Auto Check-Out'
                : ($isOut ? 'Luar Radius • Terlambat' : (empty($r['verified_by']) ? 'Menunggu Konfirmasi' : 'Hadir'));

            $fotoUrl = '';
            if (!empty($r['foto_profil']) && is_file(__DIR__ . '/uploads/profil/' . basename($r['foto_profil']))) {
                $fotoUrl = 'uploads/profil/' . basename($r['foto_profil']);
            }
        ?>
        <div class="absolute z-20 -translate-x-1/2 -translate-y-1/2 group cursor-pointer"
             style="top: <?= round($topPct, 2) ?>%; left: <?= round($leftPct, 2) ?>%;"
             onclick="showGpsDetailModal('<?= e($r['nama_lengkap']) ?>', '<?= e($r['nim']) ?>', '<?= number_format($dist, 1) ?> m', '<?= format_jam_wib($r['waktu_checkin']) ?>', '<?= e($r['latitude_checkin'] . ', ' . $r['longitude_checkin']) ?>', '<?= e($r['catatan_admin'] ?? '') ?>')">

          <div class="relative flex flex-col items-center">
            <?php if (!$isOut && !$isCheckedOut && $validIndex === 1): ?>
              <span class="animate-ping absolute inset-0 rounded-full bg-primary opacity-40"></span>
            <?php endif; ?>

            <div class="relative w-9 h-9 rounded-full ring-[3px] <?= $ringColor ?> <?= $bgAvatar ?> shadow-md overflow-hidden flex items-center justify-center font-headline-sm font-bold text-xs">
              <?php if ($fotoUrl !== ''): ?>
                <img src="<?= e($fotoUrl) ?>" alt="<?= e($r['nama_lengkap']) ?>" class="w-full h-full object-cover" />
              <?php else: ?>
                <span><?= e(initials($r['nama_lengkap'])) ?></span>
              <?php endif; ?>
            </div>

            <div class="w-2 h-2 rotate-45 -mt-1 <?= $isCheckedOut ? 'bg-slate-400' : ($isOut ? 'bg-error' : 'bg-primary') ?>"></div>
          </div>

          <div class="hidden group-hover:flex flex-col items-center absolute -top-12 left-1/2 -translate-x-1/2 <?= $isOut ? 'bg-error text-on-error' : 'bg-inverse-surface text-inverse-on-surface' ?> px-2.5 py-1 rounded-lg text-[11px] whitespace-nowrap shadow-lg z-30">
            <span class="font-bold"><?= e($r['nama_lengkap']) ?></span>
            <span class="font-metric-mono text-[10px] opacity-90"><?= number_format($dist, 1) ?>m • <?= e($badgeStatus) ?></span>
          </div>
        </div>
        <?php endforeach; ?>

        <!-- HUD Badge Bottom Left + Tombol Cek GPS Perangkat -->
        <div class="absolute bottom-3 left-3 right-3 z-20 flex flex-wrap items-center justify-between gap-2 pointer-events-none">
          <div class="bg-surface/95 backdrop-blur-md px-3 py-1.5 rounded-lg shadow-sm flex items-center gap-3 pointer-events-auto">
            <div class="flex items-center gap-1.5">
              <span class="w-2.5 h-2.5 rounded-full bg-primary"></span>
              <span class="font-metric-mono text-on-surface text-[11px]">Radius Valid (≤<?= (int)$tolRadius ?>m): <strong><?= $kpi['valid_zone'] ?> Atlet</strong></span>
            </div>
            <span class="text-surface-variant font-bold">|</span>
            <div class="flex items-center gap-1.5">
              <span class="w-2.5 h-2.5 rounded-full bg-error"></span>
              <span class="font-metric-mono text-on-surface text-[11px]">Diluar Geofence: <strong><?= $kpi['out_zone'] ?> Atlet</strong></span>
            </div>
          </div>

          <button type="button" onclick="fokusKeLokasiSaya()"
                  class="pointer-events-auto h-8 px-3 bg-primary hover:bg-primary-container text-on-primary rounded-lg font-metric-mono text-[11px] font-bold shadow-md flex items-center gap-1.5 transition-all">
            <span class="material-symbols-outlined text-[15px]">my_location</span>
            <span>Posisi GPS Saya</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Live Presence Stream Table -->
    <div class="bg-[#09182e] border border-sky-400/35 rounded-xl shadow-xl shadow-slate-950/70 overflow-hidden">
      <div class="p-space-lg bg-[#0d2240] border-b border-sky-400/20 flex flex-col sm:flex-row sm:items-center justify-between gap-space-md">
        <div>
          <h2 class="font-headline-sm text-headline-sm text-white font-bold">Aliran Presensi Masuk (Live Check-ins)</h2>
          <p class="font-body-md text-sky-200/80 text-xs mt-0.5">Data real-time tabel <code>presensi</code> pada sesi terpilih</p>
        </div>
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0">
          <?php
          $prodiTabs = [
              'ALL' => 'SEMUA (' . count($presensiRows) . ')',
              'Animasi' => 'Animasi',
              'Manajemen Informasi Komunikasi' => 'MIK',
              'Penyiaran' => 'Manaprodsi',
              'Teknik Studio' => 'Matekstosi',
              'Desain Teknologi Permainan' => 'DTP',
              'Manajemen Produksi Berita' => 'Manarita',
          ];
          $sesiParam = $activeSesi ? '&sesi=' . urlencode($activeSesi['id_sesi']) : '';
          foreach ($prodiTabs as $pKey => $pLabel):
              $qKey = $pKey === 'Penyiaran' ? 'Siaran' : $pKey;
              $isSel = ($filterProdi === $qKey);
          ?>
            <a href="index.php?prodi=<?= urlencode($qKey) . $sesiParam ?>"
               class="px-3 py-1 rounded-full font-label-caps text-[11px] whitespace-nowrap transition-all <?= $isSel ? 'bg-sky-500 text-slate-950 font-bold shadow-sm shadow-sky-400/40' : 'bg-[#132c52] text-sky-100/85 border border-sky-400/25 hover:bg-[#1b3c6e] hover:text-white' ?>">
              <?= e($pLabel) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-surface-container font-label-caps text-label-caps text-on-surface-variant uppercase tracking-wider">
              <th class="py-space-sm px-space-lg">Mahasiswa &amp; NIM</th>
              <th class="py-space-sm px-space-md">Prodi</th>
              <th class="py-space-sm px-space-md">Status Presensi</th>
              <th class="py-space-sm px-space-md">Jarak GPS</th>
              <th class="py-space-sm px-space-md">Waktu Masuk</th>
              <th class="py-space-sm px-space-lg text-right">Tindakan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-surface-container-low text-sm font-body-md">
            <?php if (count($filteredRows) === 0): ?>
              <tr>
                <td colspan="6" class="py-8 text-center text-on-surface-variant text-xs">
                  Belum ada data presensi pada filter atau sesi ini. Klik <strong>Check-in GPS</strong> untuk mencatat kehadiran.
                </td>
              </tr>
            <?php endif; ?>

            <?php foreach ($filteredRows as $r):
                $dist = $r['jarak_gps_meter'] !== null ? (float)$r['jarak_gps_meter'] : null;
                $isOut = ($dist !== null && $dist > $tolRadius);
                $rowBg = $isOut ? 'bg-error-container/20' : '';

                if ($isOut) {
                    $badgeHtml = '<span class="status-bahaya inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Diluar Radius (&gt;' . (int)$tolRadius . 'm) • Terlambat</span>';
                } elseif (in_array($r['status'], ['Hadir', 'Terlambat'], true) && empty($r['verified_by'])) {
                    $badgeHtml = '<span class="status-menunggu inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Menunggu Konfirmasi</span>';
                } elseif ($r['status'] === 'Hadir') {
                    $badgeHtml = '<span class="status-hadir inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Hadir Terkonfirmasi</span>';
                } elseif ($r['status'] === 'Terlambat') {
                    $badgeHtml = '<span class="status-telat inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Terlambat</span>';
                } elseif ($r['status'] === 'Izin') {
                    $subIzin = $r['status_verifikasi_izin'] === 'Disetujui' ? 'Izin Disetujui' : 'Izin (' . ($r['status_verifikasi_izin'] ?? 'Menunggu') . ')';
                    $badgeHtml = '<span class="status-izin inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">' . e($subIzin) . '</span>';
                } elseif ($r['status'] === 'Terdaftar') {
                    $badgeHtml = '<span class="status-terdaftar inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Terdaftar</span>';
                } else {
                    $badgeHtml = '<span class="status-bahaya inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold">Tanpa Keterangan</span>';
                }
            ?>
            <tr class="hover:bg-surface-container-low/60 transition-colors <?= $rowBg ?>">
              <td class="py-space-md px-space-lg">
                <div class="flex items-center gap-space-md">
                  <div class="w-9 h-9 rounded-full <?= $isOut ? 'bg-error text-on-error' : 'bg-primary text-on-primary' ?> font-headline-sm font-bold flex items-center justify-center text-xs shadow-sm shrink-0">
                    <?= e(initials($r['nama_lengkap'])) ?>
                  </div>
                  <div class="flex flex-col min-w-0">
                    <span class="font-body-md-medium text-on-surface font-semibold truncate"><?= e($r['nama_lengkap']) ?></span>
                    <span class="font-metric-mono text-on-surface-variant text-[11px]">NIM. <?= e($r['nim']) ?></span>
                  </div>
                </div>
              </td>
              <td class="py-space-md px-space-md">
                <span class="font-label-caps text-[10px] bg-surface-container-high text-on-surface-variant px-2 py-0.5 rounded"><?= e($r['prodi']) ?></span>
              </td>
              <td class="py-space-md px-space-md"><?= $badgeHtml ?></td>
              <td class="py-space-md px-space-md font-metric-mono font-semibold <?= $isOut ? 'text-error font-bold' : ($dist !== null ? 'text-primary' : 'text-on-surface-variant') ?>">
                <?= $dist !== null ? number_format($dist, 1) . ' m' : '-' ?>
              </td>
              <td class="py-space-md px-space-md font-metric-mono text-xs text-on-surface">
                <?= $r['waktu_checkin'] ? e(format_jam_wib($r['waktu_checkin'])) : '-' ?>
                <?php if ($r['waktu_checkout']): ?>
                  <span class="block text-[10px] text-primary">Out: <?= e(date('H:i', strtotime($r['waktu_checkout']))) ?> WIB</span>
                <?php endif; ?>
              </td>
              <td class="py-space-md px-space-lg text-right">
                <div class="inline-flex items-center gap-1.5">
                  <?php if (!$isOut && in_array($r['status'], ['Hadir', 'Terlambat'], true) && empty($r['verified_by']) && is_admin_or_coach()): ?>
                    <form method="post" action="actions/presensi_action.php" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="confirm_checkin" />
                      <input type="hidden" name="id_presensi" value="<?= e($r['id_presensi']) ?>" />
                      <input type="hidden" name="redirect_to" value="../index.php<?= $activeSesi ? '?sesi=' . urlencode($activeSesi['id_sesi']) : '' ?>" />
                      <button type="submit" class="h-8 px-2.5 bg-primary text-on-primary hover:bg-primary-container rounded-lg font-metric-mono text-xs inline-flex items-center gap-1 shadow-sm transition-colors">
                        <span class="material-symbols-outlined text-[15px]">check_circle</span>
                        <span>Konfirmasi</span>
                      </button>
                    </form>
                  <?php endif; ?>
                  <?php if (in_array($r['status'], ['Hadir', 'Terlambat'], true) && empty($r['waktu_checkout']) && (is_admin_or_coach() || (int)$r['telegram_user_id'] === (int)($user['telegram_user_id'] ?? 0))): ?>
                    <form method="post" action="actions/presensi_action.php" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="checkout_gps" />
                      <input type="hidden" name="id_presensi" value="<?= e($r['id_presensi']) ?>" />
                      <input type="hidden" name="redirect_to" value="../index.php<?= $activeSesi ? '?sesi=' . urlencode($activeSesi['id_sesi']) : '' ?>" />
                      <button type="submit" class="h-8 px-2.5 bg-primary-fixed text-on-primary-fixed-variant hover:bg-primary hover:text-on-primary rounded-lg font-metric-mono text-xs inline-flex items-center gap-1 transition-colors" title="Catat Check-out">
                        <span class="material-symbols-outlined text-[15px]">logout</span>
                        <span>Check-out</span>
                      </button>
                    </form>
                  <?php endif; ?>

                  <?php if ($isOut && is_admin_or_coach()): ?>
                    <button type="button"
                            onclick="openManualOverrideFor(<?= (int)$r['telegram_user_id'] ?>)"
                            class="h-8 px-2.5 bg-error text-on-error hover:bg-on-error-container rounded-lg font-metric-mono text-xs inline-flex items-center gap-1 shadow-sm">
                      <span class="material-symbols-outlined text-[16px]">warning</span>
                      <span>Tinjau</span>
                    </button>
                  <?php else: ?>
                    <button type="button"
                            onclick="showGpsDetailModal('<?= e($r['nama_lengkap']) ?>', '<?= e($r['nim']) ?>', '<?= $dist !== null ? number_format($dist, 1) . ' m' : 'N/A' ?>', '<?= e($r['waktu_checkin'] ? format_jam_wib($r['waktu_checkin']) : '-') ?>', '<?= e($r['latitude_checkin'] ? $r['latitude_checkin'] . ', ' . $r['longitude_checkin'] : '-') ?>', '<?= e($r['catatan_admin'] ?? ($r['alasan_izin'] ?? '-')) ?>')"
                            class="h-8 px-2.5 bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg font-metric-mono text-xs inline-flex items-center gap-1">
                      <span class="material-symbols-outlined text-[16px]">pin_drop</span>
                      <span>Detail</span>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="p-space-md bg-surface-container-low flex items-center justify-between text-xs font-metric-mono text-on-surface-variant">
        <span>Menampilkan <?= count($filteredRows) ?> dari <?= count($presensiRows) ?> catatan presensi sesi ini</span>
        <a href="rekap_presensi.php" class="text-primary font-bold hover:underline">Lihat Rekap Semester &rarr;</a>
      </div>
    </div>
  </div>

  <!-- RIGHT COLUMN -->
  <div class="lg:col-span-4 flex flex-col gap-space-lg">
    <!-- Active Training Session Card -->
    <div class="bg-surface-container-lowest rounded-xl shadow-sm p-space-lg flex flex-col">
      <div class="flex items-center justify-between mb-space-md">
        <span class="font-label-caps text-label-caps bg-primary text-on-primary px-2.5 py-1 rounded-full uppercase tracking-wider">
          <?= e($activeSesi['status_sesi'] ?? 'Sesi') ?>
        </span>
        <div class="flex items-center gap-1 font-metric-mono text-emerald-300 font-bold text-xs bg-emerald-500/20 border border-emerald-400/40 px-2.5 py-0.5 rounded-full">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
          <span><?= $activeSesi && $activeSesi['status_sesi'] === 'Aktif' ? 'IN PROGRESS' : e(strtoupper($activeSesi['status_sesi'] ?? 'READY')) ?></span>
        </div>
      </div>

      <h3 class="font-headline-md text-headline-md text-on-surface font-extrabold leading-snug">
        <?= e($activeSesi['judul_sesi'] ?? 'Belum Ada Sesi Latihan') ?>
      </h3>
      <p class="font-metric-mono text-xs text-on-surface-variant mt-1">
        <?= $activeSesi ? e(format_tanggal_id($activeSesi['tanggal'])) . ' • ' . e(substr($activeSesi['jam_mulai'], 0, 5)) . '–' . e(substr($activeSesi['jam_selesai'], 0, 5)) . ' WIB' : '-' ?>
      </p>

      <div class="my-space-md p-space-md bg-surface-container-low rounded-xl flex items-center gap-space-md">
        <div class="w-11 h-11 rounded-full bg-secondary-container text-on-secondary-container flex items-center justify-center font-bold">
          <span class="material-symbols-outlined text-[24px]">sports</span>
        </div>
        <div>
          <span class="font-label-caps text-[10px] text-on-surface-variant uppercase block">Pelatih Kepala</span>
          <span class="font-body-md-medium text-on-surface font-bold"><?= e($activeSesi['pelatih_nama'] ?? 'Coach Joko Susilo') ?></span>
          <span class="font-metric-mono text-on-surface-variant text-[11px] block">Lisensi Level 1 Nasional Futsal</span>
        </div>
      </div>

      <div class="bg-surface-container p-space-md rounded-xl flex items-center justify-between">
        <div>
          <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Sisa Waktu Sesi</span>
          <div class="font-display-hero text-display-hero text-on-surface font-black tracking-tight" id="session-countdown" data-seconds="<?= $secondsLeft ?>">
            <?= sprintf('%02d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60) ?>
          </div>
        </div>
        <div class="text-right">
          <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Jadwal Selesai</span>
          <span class="font-metric-mono font-bold text-on-surface block text-sm">
            <?= $activeSesi ? e(substr($activeSesi['jam_selesai'], 0, 5)) . ' WIB' : '-' ?>
          </span>
          <span class="font-metric-mono text-primary font-medium text-xs">Auto-Close +1 Jam</span>
        </div>
      </div>
    </div>

    <!-- Bot Command Dispatch -->
    <div class="bg-surface-container-lowest rounded-xl shadow-sm p-space-lg flex flex-col">
      <div class="flex items-center justify-between mb-space-md">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-primary text-[20px]">terminal</span>
          <h3 class="font-headline-sm text-headline-sm text-on-surface font-bold">Bot Command Dispatch</h3>
        </div>
        <span class="font-label-caps text-[10px] text-on-primary-fixed-variant bg-primary-fixed px-2 py-0.5 rounded">TELEGRAM API</span>
      </div>
      <p class="font-body-md text-on-surface-variant text-xs mb-space-md">
        Eksekusi perintah operasional ke grup @futsal_stmm_official dan catat audit log.
      </p>

      <div class="flex flex-col gap-2">
        <?php
        $botBtns = [
            ['/checkin_reminder', 'notifications_active', 'text-primary', 'Kirim Pengingat', 'bg-surface-container hover:bg-surface-container-high text-on-surface'],
            ['/request_gps', 'share_location', 'text-secondary', 'Minta Live Loc', 'bg-surface-container hover:bg-surface-container-high text-on-surface'],
            ['/broadcast_announcement', 'campaign', 'text-tertiary', 'Pengumuman', 'bg-surface-container hover:bg-surface-container-high text-on-surface'],
            ['/close_session', 'lock_clock', 'text-rose-300', 'Kunci Presensi', 'bg-rose-950/80 hover:bg-rose-900 text-rose-100 border border-rose-400/40'],
        ];
        foreach ($botBtns as [$cmd, $icon, $iconCls, $desc, $btnCls]):
        ?>
        <form method="post" action="actions/bot_action.php">
          <?= csrf_field() ?>
          <input type="hidden" name="command" value="<?= e($cmd) ?>" />
          <input type="hidden" name="id_sesi" value="<?= e($activeSesi['id_sesi'] ?? '') ?>" />
          <input type="hidden" name="redirect_to" value="../index.php<?= $activeSesi ? '?sesi=' . urlencode($activeSesi['id_sesi']) : '' ?>" />
          <button type="submit" class="w-full h-11 px-space-md <?= $btnCls ?> rounded-lg font-metric-mono text-xs flex items-center justify-between transition-all">
            <span class="flex items-center gap-2">
              <span class="material-symbols-outlined text-[18px] <?= $iconCls ?>"><?= $icon ?></span>
              <span class="font-bold"><?= e($cmd) ?></span>
            </span>
            <span class="font-label-caps text-[10px] uppercase"><?= e($desc) ?></span>
          </button>
        </form>
        <?php endforeach; ?>
      </div>

      <div class="mt-space-md p-space-sm bg-inverse-surface text-inverse-on-surface rounded-lg font-metric-mono text-[11px] flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-primary-container shrink-0"></span>
        <span class="truncate"><?= $lastBotLog ? e($lastBotLog['pesan_output']) : 'Terminal siap menerima eksekusi.' ?></span>
      </div>
    </div>

    <!-- Recent Permission Verification Card -->
    <div class="bg-surface-container-lowest rounded-xl shadow-sm p-space-lg flex flex-col">
      <div class="flex items-center justify-between mb-space-md">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-sky-400 text-[20px]">assignment_turned_in</span>
          <h3 class="font-headline-sm text-headline-sm text-on-surface font-bold">Verifikasi Dispensasi / Izin</h3>
        </div>
        <span class="font-metric-mono text-sky-300 font-bold text-xs"><?= count($izinRecent) ?> Terbaru</span>
      </div>
      <div class="flex flex-col gap-space-sm">
        <?php foreach ($izinRecent as $iz):
            $stIzin = $iz['status_verifikasi_izin'] ?? 'Menunggu';
            $pillCls = $stIzin === 'Disetujui' ? 'bg-emerald-100 text-emerald-800' : ($stIzin === 'Ditolak' ? 'bg-error-container text-on-error-container' : 'bg-tertiary-fixed text-on-tertiary-fixed-variant');
        ?>
        <div class="p-space-md bg-surface-container-low rounded-xl flex flex-col gap-1">
          <div class="flex items-center justify-between">
            <span class="font-body-md-medium text-on-surface font-semibold text-sm"><?= e($iz['nama_lengkap']) ?></span>
            <span class="font-label-caps text-[10px] px-2 py-0.5 rounded <?= $pillCls ?>"><?= e(strtoupper($stIzin)) ?></span>
          </div>
          <p class="font-body-md text-on-surface-variant text-xs line-clamp-2"><?= e($iz['alasan_izin']) ?></p>
        </div>
        <?php endforeach; ?>
      </div>
      <a href="verifikasi_izin.php" class="mt-space-md w-full h-9 bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg font-body-md-medium text-xs flex items-center justify-center gap-1 transition-colors">
        <span>Lihat Semua Permohonan Izin</span>
        <span class="material-symbols-outlined text-[16px]">chevron_right</span>
      </a>
    </div>
  </div>
</div>

<!-- Modal Check-in GPS (Formula Haversine Real-time) -->
<div id="checkin-modal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-sm items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl shadow-xl w-full max-w-md p-space-lg flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-primary text-[24px]">my_location</span>
        <h3 class="font-headline-sm font-bold text-on-surface">Check-in Lokasi GPS (Haversine)</h3>
      </div>
      <button type="button" onclick="closeModalById('checkin-modal')" class="text-on-surface-variant hover:text-on-surface">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>

    <form method="post" action="actions/presensi_action.php" class="flex flex-col gap-space-md">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="checkin_gps" />
      <input type="hidden" name="id_sesi" value="<?= e($activeSesi['id_sesi'] ?? '') ?>" />
      <input type="hidden" name="redirect_to" value="../index.php<?= $activeSesi ? '?sesi=' . urlencode($activeSesi['id_sesi']) : '' ?>" />

      <?php if (is_admin_or_coach()): ?>
      <div>
        <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Pilih Mahasiswa</label>
        <select name="telegram_user_id" required class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary">
          <?php foreach ($allMembers as $m): ?>
            <option value="<?= (int)$m['telegram_user_id'] ?>">
              <?= e($m['nama_lengkap']) ?> — NIM <?= e($m['nim']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-2 gap-space-sm">
        <div>
          <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Latitude</label>
          <input id="gps-lat" name="latitude" type="text" required value="<?= e($activeSesi['latitude'] ?? GOR_LAT) ?>"
                 class="w-full h-11 px-3 bg-surface-container-low rounded-lg font-metric-mono text-xs text-on-surface" />
        </div>
        <div>
          <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Longitude</label>
          <input id="gps-lng" name="longitude" type="text" required value="<?= e($activeSesi['longitude'] ?? GOR_LNG) ?>"
                 class="w-full h-11 px-3 bg-surface-container-low rounded-lg font-metric-mono text-xs text-on-surface" />
        </div>
      </div>

      <div class="flex flex-wrap gap-2">
        <button type="button" onclick="getBrowserLocation()" class="px-3 py-1.5 rounded-lg bg-primary-fixed text-on-primary-fixed-variant font-metric-mono text-[11px] font-bold">
          Ambil GPS Perangkat
        </button>
        <button type="button" onclick="setSampleCoord(-7.771150, 110.368120)" class="px-3 py-1.5 rounded-lg bg-surface-container text-on-surface font-metric-mono text-[11px]">
          Simulasi Dalam Radius (~15m)
        </button>
        <button type="button" onclick="setSampleCoord(-7.772450, 110.368750)" class="px-3 py-1.5 rounded-lg bg-error-container/60 text-on-error-container font-metric-mono text-[11px]">
          Simulasi Luar Zona (~155m)
        </button>
      </div>

      <div class="flex items-center justify-end gap-2 pt-space-xs">
        <button type="button" onclick="closeModalById('checkin-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs font-medium">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary hover:bg-primary-container text-on-primary rounded-lg text-xs font-semibold shadow-sm">
          Validasi &amp; Check-in
        </button>
      </div>
    </form>
  </div>
</div>

<?php if (is_admin_or_coach()): ?>
<!-- Modal Manual Override (/absenmanual) -->
<div id="manual-modal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-sm items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl shadow-xl w-full max-w-md p-space-lg flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-primary text-[24px]">verified</span>
        <h3 class="font-headline-sm font-bold text-on-surface">Input Absen Manual Darurat</h3>
      </div>
      <button type="button" onclick="closeModalById('manual-modal')" class="text-on-surface-variant hover:text-on-surface">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>
    <p class="font-body-md text-on-surface-variant text-xs">
      Gunakan fitur <code>/absenmanual</code> jika mahasiswa mengalami kendala sinyal GPS di sekitar <?= e($venueLabel) ?>.
    </p>
    <form method="post" action="actions/presensi_action.php" class="flex flex-col gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="manual_override" />
      <input type="hidden" name="id_sesi" value="<?= e($activeSesi['id_sesi'] ?? '') ?>" />
      <input type="hidden" name="redirect_to" value="../index.php<?= $activeSesi ? '?sesi=' . urlencode($activeSesi['id_sesi']) : '' ?>" />
      <div>
        <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Pilih Mahasiswa</label>
        <select id="manual-member-select" name="telegram_user_id" required class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm text-on-surface">
          <?php foreach ($allMembers as $m): ?>
            <option value="<?= (int)$m['telegram_user_id'] ?>">
              <?= e($m['nama_lengkap']) ?> — NIM <?= e($m['nim']) ?> (<?= e($m['prodi']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Status Kehadiran</label>
        <select name="status" class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm text-on-surface">
          <option value="Hadir">Hadir Terverifikasi di Lapangan</option>
          <option value="Terlambat">Terlambat Masuk Lapangan</option>
          <option value="Izin">Izin Resmi</option>
        </select>
      </div>
      <div>
        <label class="font-label-caps text-[11px] text-on-surface-variant uppercase block mb-1">Catatan Saksi / Alasan GPS Hilang</label>
        <input name="catatan_admin" type="text" required placeholder="Contoh: Terlihat di bench oleh Coach Joko"
               class="w-full h-11 px-3 bg-surface-container-low rounded-lg text-sm text-on-surface" />
      </div>
      <div class="flex items-center justify-end gap-2 pt-space-sm">
        <button type="button" onclick="closeModalById('manual-modal')" class="h-10 px-4 bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg text-xs font-medium">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary hover:bg-primary-container text-on-primary rounded-lg text-xs font-semibold shadow-sm">Simpan &amp; Verifikasi</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Detail GPS -->
<div id="gps-detail-modal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-sm items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl shadow-xl w-full max-w-md p-space-lg flex flex-col gap-space-md">
    <div class="flex items-center justify-between border-b border-surface-container pb-2">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-primary">radar</span>
        <h3 class="font-headline-sm font-bold text-on-surface" id="gps-det-name">Detail Telemetri GPS</h3>
      </div>
      <button type="button" onclick="closeModalById('gps-detail-modal')" class="text-on-surface-variant"><span class="material-symbols-outlined">close</span></button>
    </div>
    <div class="grid grid-cols-2 gap-3 text-xs font-metric-mono bg-surface-container-low p-space-md rounded-lg">
      <div><span class="text-on-surface-variant block">NIM</span><strong id="gps-det-nim">-</strong></div>
      <div><span class="text-on-surface-variant block">Jarak Haversine</span><strong class="text-primary" id="gps-det-dist">-</strong></div>
      <div><span class="text-on-surface-variant block">Waktu Check-in</span><strong id="gps-det-time">-</strong></div>
      <div><span class="text-on-surface-variant block">Koordinat</span><strong id="gps-det-coord">-</strong></div>
    </div>
    <div class="text-xs text-on-surface-variant">
      <strong>Catatan:</strong> <span id="gps-det-note">-</span>
    </div>
    <div class="flex justify-end">
      <button type="button" onclick="closeModalById('gps-detail-modal')" class="h-9 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Tutup</button>
    </div>
  </div>
</div>

<script>
function fokusKeLokasiSaya() {
  if (!navigator.geolocation) {
    showToast('GPS Tidak Didukung', 'Browser tidak mendukung Geolocation API.', 'error');
    return;
  }
  showToast('Mendeteksi GPS...', 'Mengambil titik koordinat perangkat Anda.');
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      const lat = pos.coords.latitude.toFixed(6);
      const lng = pos.coords.longitude.toFixed(6);
      const frame = document.getElementById('gmaps-live-frame');
      if (frame) {
        frame.src = `https://maps.google.com/maps?q=${lat},${lng}&z=18&output=embed`;
      }
      setSampleCoord(lat, lng);
      showToast('Lokasi Ditemukan', `Koordinat Anda: ${lat}, ${lng}`);
    },
    () => showToast('Gagal Akses GPS', 'Pastikan izin lokasi browser diaktifkan.', 'warning'),
    { enableHighAccuracy: true }
  );
}

function setSampleCoord(lat, lng) {
  document.getElementById('gps-lat').value = lat;
  document.getElementById('gps-lng').value = lng;
}

function getBrowserLocation() {
  if (!navigator.geolocation) {
    showToast('GPS Tidak Didukung', 'Browser tidak mendukung Geolocation API.', 'error');
    return;
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      setSampleCoord(pos.coords.latitude.toFixed(7), pos.coords.longitude.toFixed(7));
      showToast('Koordinat Diperoleh', 'Lokasi perangkat berhasil dimuat ke formulir.');
    },
    () => showToast('Izin Lokasi Ditolak', 'Gunakan tombol simulasi atau aktifkan GPS browser.', 'warning')
  );
}

function openManualOverrideFor(uid) {
  const sel = document.getElementById('manual-member-select');
  if (sel) sel.value = String(uid);
  openModalById('manual-modal');
}

function showGpsDetailModal(nama, nim, dist, time, coord, note) {
  document.getElementById('gps-det-name').textContent = nama;
  document.getElementById('gps-det-nim').textContent = nim;
  document.getElementById('gps-det-dist').textContent = dist;
  document.getElementById('gps-det-time').textContent = time;
  document.getElementById('gps-det-coord').textContent = coord;
  document.getElementById('gps-det-note').textContent = note;
  openModalById('gps-detail-modal');
}

// Live countdown
const cdEl = document.getElementById('session-countdown');
if (cdEl) {
  let sec = parseInt(cdEl.dataset.seconds || '0', 10);
  setInterval(() => {
    if (sec > 0) {
      sec--;
      const hrs = Math.floor(sec / 3600);
      const mins = Math.floor((sec % 3600) / 60);
      const s = sec % 60;
      cdEl.textContent = hrs > 0
        ? String(hrs).padStart(2, '0') + ':' + String(mins).padStart(2, '0')
        : String(mins).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }
  }, 1000);
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>