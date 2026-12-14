<?php
declare(strict_types=1);

$pdoHeader = function_exists('get_pdo') ? get_pdo() : null;
$activeSesiHeader = null;
$semesterHeader = 'Semester Ganjil 2024/2025';
if ($pdoHeader instanceof PDO) {
    $stmtH = $pdoHeader->query("SELECT kode_sesi, status_sesi, nama_lapangan FROM sesi_latihan ORDER BY FIELD(status_sesi, 'Aktif', 'Terjadwal', 'Selesai'), tanggal DESC LIMIT 1");
    $activeSesiHeader = $stmtH->fetch() ?: null;

    $stmtSem = $pdoHeader->query("SELECT semester_label FROM siakad_datasets ORDER BY id_dataset DESC LIMIT 1");
    $semRow = $stmtSem->fetch();
    if ($semRow && !empty($semRow['semester_label'])) {
        $semesterHeader = $semRow['semester_label'];
    }
}
?>
<header class="fixed top-0 left-0 lg:left-72 right-0 h-16 bg-white/90 backdrop-blur-xl border-b border-slate-200/80 z-30 flex items-center justify-between px-space-md lg:px-space-xl">
  <div class="flex items-center gap-space-md min-w-0">
    <button type="button" class="lg:hidden p-2 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200" onclick="toggleSidebar(true)" aria-label="Buka Menu">
      <span class="material-symbols-outlined text-[20px]">menu</span>
    </button>
    <div class="flex items-center gap-space-sm bg-[#0b192c] text-white px-3.5 py-1.5 rounded-full shadow-xs truncate">
      <span class="w-2 h-2 rounded-full <?= ($activeSesiHeader && $activeSesiHeader['status_sesi'] === 'Aktif') ? 'bg-sky-400 animate-ping' : 'bg-slate-400' ?>"></span>
      <span class="font-label-caps text-[11px] text-sky-100 uppercase tracking-wider truncate">
        <?= $activeSesiHeader ? 'SESI ' . e($activeSesiHeader['kode_sesi']) . ' • ' . e($activeSesiHeader['nama_lapangan']) : 'BELUM ADA SESI AKTIF' ?>
      </span>
    </div>
    <div class="hidden xl:flex items-center gap-space-xs bg-surface-container-high px-space-sm py-0.5 rounded text-on-surface-variant">
      <span class="material-symbols-outlined text-[16px]">school</span>
      <span class="font-metric-mono text-metric-mono text-[12px]"><?= e($semesterHeader) ?></span>
    </div>
  </div>

  <div class="flex items-center gap-space-sm sm:gap-space-md">
    <div class="hidden sm:flex items-center gap-space-sm">
      <form method="post" action="actions/bot_action.php" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="command" value="/sync_status" />
        <input type="hidden" name="redirect_to" value="<?= e(basename($_SERVER['PHP_SELF'])) ?>" />
        <button type="submit" class="h-9 px-space-md bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg font-body-md-medium text-body-md flex items-center gap-space-xs transition-colors shadow-sm">
          <span class="material-symbols-outlined text-[18px]">sync</span>
          <span>Sinkronisasi Bot</span>
        </button>
      </form>
      <a href="export_pdf.php" class="h-9 px-space-md bg-primary hover:bg-primary/90 text-on-primary rounded-lg font-body-md-medium text-body-md flex items-center gap-space-xs transition-colors shadow-sm">
        <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
        <span>Ekspor Cepat (PDF)</span>
      </a>
    </div>
    <div class="hidden sm:block h-6 w-px bg-surface-variant mx-space-xs"></div>
    <a href="logout.php" title="Keluar" class="w-8 h-8 rounded-full bg-primary flex items-center justify-center text-on-primary font-bold text-xs hover:bg-on-primary-container transition-colors">
      <?= e(initials(current_user()['nama_tampilan'] ?? 'FM')) ?>
    </a>
  </div>
</header>

<main class="relative pt-16 bg-surface min-h-screen px-space-md lg:px-space-xl py-space-xl">
  <div class="flex flex-col w-full gap-space-lg">
    <?php include __DIR__ . '/flash.php'; ?>
