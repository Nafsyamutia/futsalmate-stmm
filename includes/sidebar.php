<?php
declare(strict_types=1);

$activeMenu = $activeMenu ?? 'ringkasan-presensi-gps';
$user = current_user();

$navItems = [
    [
        'key'   => 'ringkasan-presensi-gps',
        'href'  => 'index.php',
        'icon'  => 'radar',
        'label' => 'Presensi GPS & Sesi',
    ],
    [
        'key'   => 'penyusun-jadwal-siakad',
        'href'  => 'jadwal_siakad.php',
        'icon'  => 'calendar_month',
        'label' => 'Penyusun Jadwal Siakad',
    ],
    [
        'key'   => 'rekap-ekspor-presensi',
        'href'  => 'rekap_presensi.php',
        'icon'  => 'table_chart',
        'label' => 'Rekap & Ekspor Presensi',
    ],
    [
        'key'   => 'verifikasi-izin-sop-rag',
        'href'  => 'verifikasi_izin.php',
        'icon'  => 'verified_user',
        'label' => 'Verifikasi Izin & SOP',
    ],
    [
        'key'   => 'anggota-sesi',
        'href'  => 'anggota.php',
        'icon'  => 'groups',
        'label' => 'Anggota & Sesi Latihan',
    ],
    [
        'key'   => 'ai-command-center',
        'href'  => 'ai_hub.php',
        'icon'  => 'auto_awesome',
        'label' => 'AI Command Center',
    ],
];

$roleLabelMap = [
    'Admin_Pengurus' => 'Pengurus Harian',
    'Pelatih'        => 'Pelatih Kepala',
    'Anggota_Inti'   => 'Anggota Inti',
    'Anggota_Umum'   => 'Anggota UKM',
];
$roleLabel = $roleLabelMap[$user['role'] ?? ''] ?? 'Pengguna';
?>
<!-- Backdrop Mobile Sidebar -->
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-40 hidden lg:hidden" onclick="toggleSidebar(false)"></div>

<aside id="app-sidebar" class="fixed left-0 top-0 h-full w-72 bg-[#0b192c] text-slate-200 border-r border-slate-800/80 shadow-xl z-50 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
  <div class="flex flex-col">
    <!-- Brand -->
    <div class="p-space-lg flex items-center justify-between gap-space-md border-b border-slate-800/80">
      <a href="index.php" class="flex items-center gap-space-md min-w-0">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white shadow-md shadow-blue-950/60 shrink-0">
          <span class="material-symbols-outlined text-[24px]">sports_soccer</span>
        </div>
        <div class="flex flex-col min-w-0">
          <div class="flex items-center gap-space-xs">
            <span class="font-headline-sm text-headline-sm text-white font-bold tracking-tight truncate">FutsalMate</span>
            <span class="font-label-caps text-label-caps bg-blue-500/20 text-sky-300 border border-blue-400/30 px-space-xs py-0.5 rounded uppercase">STMM</span>
          </div>
          <span class="font-label-caps text-label-caps text-slate-400 uppercase tracking-wider">
            <?= is_admin_or_coach() ? 'Admin Console' : 'Portal Anggota' ?>
          </span>
        </div>
      </a>
      <button type="button" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:bg-slate-800 hover:text-white" onclick="toggleSidebar(false)" aria-label="Tutup Menu">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>

    <!-- Bot Sync Pill -->
    <div class="px-space-lg pt-space-md pb-space-xs">
      <div class="bg-[#112240] border border-slate-700/60 rounded-lg p-space-sm flex items-center justify-between">
        <div class="flex items-center gap-space-sm">
          <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
          <span class="font-label-caps text-label-caps text-slate-300 uppercase">Telegram Bot Sync</span>
        </div>
        <span class="font-metric-mono text-metric-mono text-sky-400 font-semibold">LIVE</span>
      </div>
    </div>

    <!-- Navigation -->
    <nav class="flex flex-col gap-1.5 p-space-md mt-space-xs">
      <?php foreach ($navItems as $item):
          $isActive = ($activeMenu === $item['key']);
          $linkClass = $isActive
              ? 'flex items-center gap-space-md px-space-md py-2.5 rounded-xl transition-all bg-gradient-to-r from-blue-600 to-blue-500 text-white font-headline-sm shadow-lg shadow-blue-950/50'
              : 'flex items-center gap-space-md px-space-md py-2.5 rounded-xl text-slate-400 hover:bg-[#112240] hover:text-white transition-all';
      ?>
        <a href="<?= e($item['href']) ?>"
           <?= $isActive ? 'aria-current="page"' : '' ?>
           class="<?= $linkClass ?>">
          <span class="material-symbols-outlined text-[20px] <?= $isActive ? 'text-white' : 'text-slate-400' ?>"><?= e($item['icon']) ?></span>
          <span class="font-body-md-medium text-body-md-medium"><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <!-- Footer Info & User Card -->
  <div class="p-space-lg flex flex-col gap-space-md border-t border-slate-800/80">
    <div class="bg-[#112240] border border-slate-700/60 rounded-xl p-space-md flex flex-col gap-space-xs">
      <div class="flex items-center justify-between">
        <span class="font-label-caps text-label-caps text-slate-400 uppercase">Radius Lokasi Latihan</span>
        <span class="font-metric-mono text-metric-mono text-sky-400 font-bold">≤ 100 M</span>
      </div>
      <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
        <div class="bg-gradient-to-r from-blue-500 to-sky-400 h-full w-4/5 rounded-full"></div>
      </div>
      <span class="font-metric-mono text-metric-mono text-slate-400 text-[11px]">Haversine Metric Engine Ready</span>
    </div>

    <div class="flex items-center justify-between gap-space-sm pt-space-xs">
      <div class="flex items-center gap-space-md min-w-0">
        <div class="w-9 h-9 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 ring-2 ring-blue-400/30 flex items-center justify-center text-white font-bold text-xs shrink-0">
          <?= e(initials($user['nama_tampilan'] ?? 'FM')) ?>
        </div>
        <div class="flex flex-col min-w-0">
          <span class="font-body-md-medium text-body-md-medium text-white truncate font-semibold">
            <?= e($user['nama_tampilan'] ?? 'Pengguna') ?>
          </span>
          <span class="font-label-caps text-label-caps text-sky-300/80 uppercase truncate">
            <?= e($roleLabel) ?>
          </span>
        </div>
      </div>
      <a href="logout.php" title="Keluar (Logout)"
         class="p-2 rounded-lg text-slate-400 hover:bg-rose-500/20 hover:text-rose-400 transition-colors shrink-0">
        <span class="material-symbols-outlined text-[20px]">logout</span>
      </a>
    </div>
  </div>
</aside>

<div class="lg:pl-72">