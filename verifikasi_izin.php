<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/sop_rag.php';

$user = require_login();
$pdo = get_pdo();

$tab = $_GET['tab'] ?? 'pending';
if (!in_array($tab, ['pending', 'approved', 'rejected'], true)) {
    $tab = 'pending';
}

// Hitung statistik antrean izin
$cntPending = (int)$pdo->query("SELECT COUNT(*) FROM presensi WHERE status = 'Izin' AND status_verifikasi_izin = 'Menunggu'")->fetchColumn();
$cntApproved = (int)$pdo->query("SELECT COUNT(*) FROM presensi WHERE status = 'Izin' AND status_verifikasi_izin = 'Disetujui'")->fetchColumn();
$cntRejected = (int)$pdo->query("SELECT COUNT(*) FROM presensi WHERE status_verifikasi_izin IN ('Ditolak', 'Butuh_Bukti')")->fetchColumn();
$totalVerified = $cntApproved + $cntRejected;
$validRatio = $totalVerified > 0 ? round(($cntApproved / $totalVerified) * 100, 1) : 100.0;

// Query daftar izin sesuai tab
if ($tab === 'approved') {
    $whereIzin = "p.status = 'Izin' AND p.status_verifikasi_izin = 'Disetujui'";
} elseif ($tab === 'rejected') {
    $whereIzin = "p.status_verifikasi_izin IN ('Ditolak', 'Butuh_Bukti')";
} else {
    $whereIzin = "p.status = 'Izin' AND (p.status_verifikasi_izin = 'Menunggu' OR p.status_verifikasi_izin IS NULL)";
}

$izinList = $pdo->query(
    "SELECT p.*, a.nama_lengkap, a.nim, a.prodi, a.posisi, s.kode_sesi, s.tanggal, s.jam_mulai, s.jam_selesai
     FROM presensi p
     INNER JOIN anggota a ON a.telegram_user_id = p.telegram_user_id
     INNER JOIN sesi_latihan s ON s.id_sesi = p.id_sesi
     WHERE $whereIzin
     ORDER BY p.updated_at DESC"
)->fetchAll();

$sopDocs = $pdo->query('SELECT * FROM knowledge_sop ORDER BY updated_at DESC')->fetchAll();
$sessions = $pdo->query("SELECT id_sesi, kode_sesi, judul_sesi, tanggal FROM sesi_latihan ORDER BY tanggal DESC")->fetchAll();
$members = $pdo->query("SELECT telegram_user_id, nama_lengkap, nim FROM anggota WHERE role != 'Pelatih' ORDER BY nama_lengkap ASC")->fetchAll();

// Contoh jawaban awal dari engine RAG nyata (tanpa panggilan HTTP lambat saat load awal)
$initialRag = query_sop_rag($pdo, 'Berapa persen minimal kehadiran buat ikut turnamen?', false);

$pageTitle = 'Verifikasi Izin & SOP Knowledge RAG';
$activeMenu = 'verifikasi-izin-sop-rag';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Context Header & KPI -->
<div class="flex flex-col xl:flex-row xl:items-end justify-between gap-space-lg bg-surface-container-lowest rounded-xl p-space-xl shadow-sm">
  <div class="flex flex-col gap-space-xs max-w-2xl">
    <div class="flex items-center gap-space-sm flex-wrap">
      <span class="px-space-sm py-0.5 rounded-full bg-primary-fixed text-on-primary-fixed-variant font-label-caps text-label-caps uppercase tracking-wider font-semibold">Modul Tata Tertib &amp; Audit</span>
      <span class="text-outline font-metric-mono">•</span>
      <span class="text-on-surface-variant font-metric-mono text-xs">Knowledge Base Folder: <code>knowledge_base/</code></span>
    </div>
    <h1 class="font-headline-lg text-headline-lg text-on-surface tracking-tight">Verifikasi Izin &amp; SOP Knowledge RAG</h1>
    <p class="font-body-md text-body-md text-on-surface-variant">Validasi dispensasi latihan yang diajukan via <code>/izin</code> dan uji tanya-jawab otomatis terhadap dokumen SOP UKM Futsal STMM.</p>
  </div>

  <div class="grid grid-cols-3 gap-space-sm sm:gap-space-md w-full xl:w-auto">
    <div class="flex flex-col bg-surface-container-low p-space-md rounded-lg min-w-[110px]">
      <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Antrean Izin</span>
      <div class="flex items-baseline gap-1 mt-1">
        <span class="font-headline-lg text-primary font-bold"><?= $cntPending ?></span>
        <span class="font-metric-mono text-[11px] text-tertiary font-semibold">Menunggu</span>
      </div>
    </div>
    <div class="flex flex-col bg-surface-container-low p-space-md rounded-lg min-w-[110px]">
      <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Rasio Valid</span>
      <div class="flex items-baseline gap-1 mt-1">
        <span class="font-headline-lg text-on-surface font-bold"><?= number_format($validRatio, 1) ?>%</span>
      </div>
    </div>
    <div class="flex flex-col bg-surface-container-low p-space-md rounded-lg min-w-[110px]">
      <span class="font-label-caps text-[10px] text-on-surface-variant uppercase">Dokumen SOP</span>
      <div class="flex items-baseline gap-1 mt-1">
        <span class="font-headline-lg text-on-surface font-bold"><?= count($sopDocs) ?></span>
        <span class="font-metric-mono text-[11px] text-on-surface-variant">Terindeks</span>
      </div>
    </div>
  </div>
</div>

<!-- Split-View Workspace -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-start">
  <!-- LEFT COLUMN (7 Cols) - Antrean Pengajuan Izin -->
  <div class="lg:col-span-7 flex flex-col gap-space-lg">
    <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col gap-space-md">
      <div class="flex flex-wrap items-center justify-between gap-space-sm">
        <div class="flex flex-wrap items-center gap-space-xs bg-surface-container-low p-1 rounded-lg">
          <a href="verifikasi_izin.php?tab=pending" class="px-space-md py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1 <?= $tab === 'pending' ? 'bg-surface-container-lowest text-on-surface shadow-xs' : 'text-on-surface-variant hover:text-on-surface' ?>">
            <span>Menunggu Verifikasi</span>
            <span class="bg-tertiary-container text-on-tertiary-container px-1.5 rounded-full text-[10px]"><?= $cntPending ?></span>
          </a>
          <a href="verifikasi_izin.php?tab=approved" class="px-space-md py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1 <?= $tab === 'approved' ? 'bg-surface-container-lowest text-on-surface shadow-xs' : 'text-on-surface-variant hover:text-on-surface' ?>">
            <span>Disetujui Pelatih</span>
            <span class="bg-surface-container-high text-on-surface-variant px-1.5 rounded-full text-[10px]"><?= $cntApproved ?></span>
          </a>
          <a href="verifikasi_izin.php?tab=rejected" class="px-space-md py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1 <?= $tab === 'rejected' ? 'bg-surface-container-lowest text-on-surface shadow-xs' : 'text-on-surface-variant hover:text-on-surface' ?>">
            <span>Ditolak / Butuh Bukti</span>
            <span class="bg-surface-container-high text-on-surface-variant px-1.5 rounded-full text-[10px]"><?= $cntRejected ?></span>
          </a>
        </div>

        <button type="button" onclick="openModalById('submit-izin-modal')" class="h-9 px-space-md bg-primary hover:bg-primary-container text-on-primary rounded-lg text-xs font-semibold flex items-center gap-1">
          <span class="material-symbols-outlined text-[16px]">add_comment</span>
          <span>Ajukan Izin (/izin)</span>
        </button>
      </div>

      <?php if ($tab === 'pending' && is_admin_or_coach() && count($izinList) > 0): ?>
      <form method="post" action="actions/izin_action.php" id="batch-izin-form" class="flex items-center justify-between bg-surface-container-low/60 px-space-md py-space-sm rounded-lg">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="batch_verify" />
        <input type="hidden" name="redirect_to" value="../verifikasi_izin.php?tab=pending" />
        <div class="flex items-center gap-space-sm">
          <input id="select-all-izin" type="checkbox" class="w-4 h-4 rounded text-primary cursor-pointer" />
          <label for="select-all-izin" class="text-xs font-medium text-on-surface-variant cursor-pointer">Pilih Semua untuk Otorisasi Kolektif</label>
        </div>
        <button type="submit" class="px-space-md py-1.5 bg-surface-container-high hover:bg-surface-container-highest text-on-surface text-xs font-semibold rounded-lg flex items-center gap-1">
          <span class="material-symbols-outlined text-[16px]">done_all</span>
          <span>Setujui Cepat Terpilih</span>
        </button>
      </form>
      <?php endif; ?>
    </div>

    <?php if (count($izinList) === 0): ?>
      <div class="bg-surface-container-lowest rounded-xl p-space-xl text-center text-on-surface-variant text-sm shadow-sm">
        Tidak ada pengajuan izin pada kategori ini.
      </div>
    <?php endif; ?>

    <?php foreach ($izinList as $iz):
        $st = $iz['status_verifikasi_izin'] ?? 'Menunggu';
        $stripeColor = $st === 'Disetujui' ? 'bg-primary-container' : ($st === 'Ditolak' ? 'bg-error' : 'bg-tertiary-container');

        // Resolusi path bukti lampiran lokal
        $buktiUrl = '';
        if (!empty($iz['lampiran_bukti'])) {
            $upFile = UPLOAD_IZIN_DIR . DIRECTORY_SEPARATOR . basename($iz['lampiran_bukti']);
            if (is_file($upFile)) {
                $buktiUrl = 'uploads/bukti_izin/' . basename($iz['lampiran_bukti']);
            } else {
                $buktiUrl = 'assets/images/siakad_sample_bukti.svg';
            }
        }
    ?>
    <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col gap-space-md relative overflow-hidden">
      <div class="absolute top-0 left-0 w-1.5 h-full <?= $stripeColor ?>"></div>

      <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-space-md pl-space-xs">
        <div class="flex items-start gap-space-md">
          <?php if ($tab === 'pending' && is_admin_or_coach()): ?>
            <input form="batch-izin-form" name="selected_ids[]" value="<?= e($iz['id_presensi']) ?>" type="checkbox" class="izin-checkbox mt-2 w-4 h-4 rounded text-primary cursor-pointer" />
          <?php endif; ?>
          <div class="w-11 h-11 rounded-full bg-inverse-surface text-on-primary flex items-center justify-center font-headline-sm font-bold shrink-0">
            <?= e(initials($iz['nama_lengkap'])) ?>
          </div>
          <div class="flex flex-col">
            <div class="flex items-center gap-space-sm flex-wrap">
              <span class="font-headline-sm font-bold text-on-surface"><?= e($iz['nama_lengkap']) ?></span>
              <span class="px-2 py-0.5 rounded bg-surface-container-high text-on-surface-variant font-label-caps text-[10px] uppercase"><?= e($iz['posisi']) ?></span>
              <span class="px-2 py-0.5 rounded bg-tertiary-fixed text-on-tertiary-fixed-variant font-label-caps text-[10px] uppercase"><?= e($iz['kategori_izin'] ?? 'Izin') ?></span>
            </div>
            <div class="flex items-center gap-space-sm text-on-surface-variant text-xs mt-0.5">
              <span class="font-metric-mono">NIM <?= e($iz['nim']) ?></span>
              <span>•</span>
              <span><?= e($iz['prodi']) ?></span>
            </div>
          </div>
        </div>

        <div class="flex flex-col items-start sm:items-end">
          <span class="font-metric-mono text-xs font-bold text-on-surface"><?= e(format_tanggal_id($iz['tanggal'])) ?></span>
          <span class="font-label-caps text-[10px] text-outline uppercase"><?= e($iz['kode_sesi']) ?> (<?= e(substr($iz['jam_mulai'], 0, 5)) ?>–<?= e(substr($iz['jam_selesai'], 0, 5)) ?>)</span>
        </div>
      </div>

      <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col gap-space-xs ml-space-xs">
        <div class="flex items-center justify-between flex-wrap gap-1">
          <span class="font-label-caps text-[10px] text-on-surface-variant uppercase font-bold">Keterangan Izin (/izin)</span>
          <span class="font-metric-mono text-[11px] text-primary flex items-center gap-1">
            <span class="material-symbols-outlined text-[14px]">bolt</span>
            Status: <?= e($st) ?>
          </span>
        </div>
        <p class="font-body-md text-sm text-on-surface">"<?= e($iz['alasan_izin']) ?>"</p>
        <?php if (!empty($iz['catatan_admin'])): ?>
          <span class="font-metric-mono text-[11px] text-on-surface-variant">Catatan: <?= e($iz['catatan_admin']) ?></span>
        <?php endif; ?>
      </div>

      <?php if ($buktiUrl !== ''): ?>
      <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-space-md ml-space-xs bg-surface-container p-space-sm rounded-lg">
        <div class="flex items-center gap-space-md">
          <span class="material-symbols-outlined text-primary text-[22px]">attachment</span>
          <div class="flex flex-col">
            <span class="font-body-md-medium text-xs font-semibold text-on-surface"><?= e($iz['lampiran_bukti']) ?></span>
            <span class="font-metric-mono text-[11px] text-on-surface-variant">Lampiran Bukti Terunggah</span>
          </div>
        </div>
        <button type="button" onclick="openEvidenceModal('<?= e($iz['nama_lengkap']) ?>', '<?= e($iz['lampiran_bukti']) ?>', '<?= e($buktiUrl) ?>', '<?= e($iz['alasan_izin']) ?>', '<?= e($iz['id_presensi']) ?>')"
                class="px-space-sm py-1.5 rounded bg-surface-container-high hover:bg-surface-container-highest text-on-surface text-xs font-semibold flex items-center gap-1">
          <span class="material-symbols-outlined text-[16px]">visibility</span>
          <span>Buka Bukti</span>
        </button>
      </div>
      <?php endif; ?>

      <?php if (is_admin_or_coach()): ?>
      <div class="flex flex-wrap items-center justify-end gap-space-sm pt-space-xs ml-space-xs">
        <form method="post" action="actions/izin_action.php" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify_izin" />
          <input type="hidden" name="id_presensi" value="<?= e($iz['id_presensi']) ?>" />
          <input type="hidden" name="decision" value="reject" />
          <input type="hidden" name="redirect_to" value="../verifikasi_izin.php?tab=<?= e($tab) ?>" />
          <button type="submit" class="px-space-md h-9 rounded-lg text-error hover:bg-error-container/30 text-xs font-semibold flex items-center gap-1">
            <span class="material-symbols-outlined text-[16px]">block</span>
            <span>Tolak Izin</span>
          </button>
        </form>

        <form method="post" action="actions/izin_action.php" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify_izin" />
          <input type="hidden" name="id_presensi" value="<?= e($iz['id_presensi']) ?>" />
          <input type="hidden" name="decision" value="request_evidence" />
          <input type="hidden" name="redirect_to" value="../verifikasi_izin.php?tab=<?= e($tab) ?>" />
          <button type="submit" class="px-space-md h-9 rounded-lg bg-surface-container-high hover:bg-surface-container-highest text-on-surface text-xs font-semibold flex items-center gap-1">
            <span class="material-symbols-outlined text-[16px]">mark_chat_unread</span>
            <span>Minta Bukti</span>
          </button>
        </form>

        <form method="post" action="actions/izin_action.php" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify_izin" />
          <input type="hidden" name="id_presensi" value="<?= e($iz['id_presensi']) ?>" />
          <input type="hidden" name="decision" value="approve" />
          <input type="hidden" name="redirect_to" value="../verifikasi_izin.php?tab=<?= e($tab) ?>" />
          <button type="submit" class="px-space-lg h-9 rounded-lg bg-primary hover:bg-primary-container text-on-primary text-xs font-semibold flex items-center gap-1 shadow-sm">
            <span class="material-symbols-outlined text-[16px]">check_circle</span>
            <span>Setujui Izin Resmi</span>
          </button>
        </form>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- RIGHT COLUMN (5 Cols) - SOP Knowledge Engine (RAG) -->
  <div class="lg:col-span-5 flex flex-col gap-space-lg">
    <!-- Interactive Telegram Bot QA Simulator -->
    <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col gap-space-md">
      <div class="flex items-center justify-between pb-space-xs border-b border-surface-container">
        <div class="flex items-center gap-space-sm">
          <div class="w-8 h-8 rounded-full bg-secondary-container flex items-center justify-center text-on-secondary-container">
            <span class="material-symbols-outlined text-[18px]">smart_toy</span>
          </div>
          <div class="flex flex-col">
            <span class="font-body-md-medium text-sm text-on-surface font-bold">Simulator Agen Telegram AI</span>
            <span class="font-metric-mono text-[10px] text-primary">@FutsalMate_STMM_Bot • knowledge_base/</span>
          </div>
        </div>
        <div class="flex items-center gap-1.5">
          <span class="font-label-caps text-[10px] bg-primary-fixed text-on-primary-fixed-variant px-2 py-0.5 rounded font-bold">
            <?= (function_exists('gemini_is_configured') && gemini_is_configured()) ? 'RAG + GEMINI AI' : 'RAG LIVE' ?>
          </span>
          <a href="ai_hub.php?tab=assistant" class="font-label-caps text-[10px] bg-blue-600 text-white px-2 py-0.5 rounded font-bold hover:bg-blue-500">AI Hub ↗</a>
        </div>
      </div>

      <!-- Chat History Stream -->
      <div id="rag-chat-stream" class="flex flex-col gap-space-md bg-surface-container-low rounded-xl p-space-md max-h-[380px] overflow-y-auto">
        <div class="flex items-start gap-space-sm justify-end">
          <div class="bg-primary text-on-primary rounded-xl rounded-tr-none p-space-sm max-w-[85%] shadow-sm">
            <p class="text-[13px] leading-relaxed">"Berapa persen minimal kehadiran buat ikut turnamen?"</p>
            <span class="font-metric-mono text-[10px] text-on-primary/70 float-right mt-1">Atlet</span>
          </div>
        </div>

        <div class="flex items-start gap-space-sm">
          <div class="w-6 h-6 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[14px]">smart_toy</span>
          </div>
          <div class="bg-surface-container-lowest text-on-surface rounded-xl rounded-tl-none p-space-md max-w-[92%] shadow-xs flex flex-col gap-space-xs">
            <div class="flex items-center justify-between text-[10px]">
              <span class="font-label-caps text-primary font-bold uppercase"><?= e($initialRag['pasal']) ?></span>
              <span class="font-metric-mono text-on-surface-variant">Skor: <?= e($initialRag['score']) ?></span>
            </div>
            <p class="text-[12px] text-on-surface leading-relaxed"><?= e($initialRag['quote']) ?></p>
            <div class="flex items-center justify-between pt-1 border-t border-surface-container text-[10px] text-outline">
              <span>Sumber: <?= e($initialRag['file_sumber']) ?></span>
              <span><?= (int)$initialRag['elapsed_ms'] ?>ms</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Quick Sample Prompts -->
      <div class="flex flex-wrap gap-1.5">
        <button type="button" onclick="askRagQuick('Berapa batas radius GPS GOR STMM dan telat?')" class="px-2.5 py-1 rounded-full bg-surface-container hover:bg-surface-container-high text-[11px] font-metric-mono text-on-surface-variant">Batas GPS &amp; Telat</button>
        <button type="button" onclick="askRagQuick('Bagaimana cara ajukan izin kuliah bentrok?')" class="px-2.5 py-1 rounded-full bg-surface-container hover:bg-surface-container-high text-[11px] font-metric-mono text-on-surface-variant">Cara Izin Kuliah</button>
        <button type="button" onclick="askRagQuick('Apa aturan sepatu dan perlengkapan di GOR?')" class="px-2.5 py-1 rounded-full bg-surface-container hover:bg-surface-container-high text-[11px] font-metric-mono text-on-surface-variant">Aturan Sepatu GOR</button>
      </div>

      <form id="rag-form" class="flex items-center gap-space-xs">
        <input id="rag-question-input" type="text" required placeholder="Tanyakan aturan SOP UKM Futsal..."
               class="grow h-10 px-space-md bg-surface-container-low rounded-lg text-sm text-on-surface focus:outline-none focus:ring-1 focus:ring-primary" />
        <button type="submit" class="w-10 h-10 rounded-lg bg-primary hover:bg-primary-container text-on-primary flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[18px]">send</span>
        </button>
      </form>
    </div>

    <!-- SOP Document Repository List (CRUD) -->
    <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm flex flex-col gap-space-md">
      <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-space-xs">
          <span class="material-symbols-outlined text-outline text-[20px]">folder_open</span>
          <span class="font-headline-sm font-bold text-on-surface">Repositori Dokumen SOP</span>
        </div>
        <?php if (is_admin_or_coach()): ?>
        <form method="post" action="actions/sop_action.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="sync_kb" />
          <button type="submit" class="px-2.5 py-1 rounded bg-surface-container hover:bg-surface-container-high font-metric-mono text-[11px] text-primary font-bold" title="Scan folder knowledge_base/">
            Sync Folder KB
          </button>
        </form>
        <?php endif; ?>
      </div>

      <div class="relative">
        <span class="material-symbols-outlined text-outline absolute left-3 top-2.5 text-[18px]">search</span>
        <input id="sop-filter-input" type="text" placeholder="Filter dokumen SOP..." class="w-full h-9 pl-9 pr-3 bg-surface-container-low rounded-lg text-xs" />
      </div>

      <div id="sop-repo-list" class="flex flex-col gap-space-sm max-h-80 overflow-y-auto">
        <?php foreach ($sopDocs as $doc): ?>
        <div class="sop-doc-card p-space-md rounded-lg bg-surface-container-low hover:bg-surface-container transition-colors flex items-center justify-between gap-space-sm">
          <div class="flex items-center gap-space-sm min-w-0">
            <div class="w-9 h-9 rounded bg-primary-fixed/40 text-on-primary-fixed-variant flex items-center justify-center shrink-0">
              <span class="material-symbols-outlined text-[18px]">description</span>
            </div>
            <div class="flex flex-col min-w-0">
              <span class="font-body-md-medium text-xs text-on-surface font-semibold truncate"><?= e($doc['topik']) ?></span>
              <span class="font-metric-mono text-[10px] text-on-surface-variant truncate"><?= e($doc['pasal']) ?> • <?= e($doc['file_sumber']) ?></span>
            </div>
          </div>

          <div class="flex items-center gap-1 shrink-0">
            <button type="button"
                    onclick="openSopViewModal('<?= e($doc['id_dokumen']) ?>', '<?= e($doc['topik']) ?>', '<?= e($doc['pasal']) ?>', '<?= e($doc['kata_kunci']) ?>', <?= htmlspecialchars(json_encode($doc['isi_sop']), ENT_QUOTES, 'UTF-8') ?>)"
                    class="p-1.5 rounded hover:bg-surface-container-highest text-primary" title="Lihat / Edit SOP">
              <span class="material-symbols-outlined text-[17px]">edit_document</span>
            </button>
            <?php if (is_admin_or_coach()): ?>
            <button type="button"
                    onclick="openDeleteModal({ actionUrl: 'actions/sop_action.php', id: '<?= e($doc['id_dokumen']) ?>', title: 'Hapus Dokumen SOP', desc: 'Hapus aturan <?= e($doc['topik']) ?> dari basis pengetahuan?' })"
                    class="p-1.5 rounded hover:bg-error-container/40 text-error" title="Hapus SOP">
              <span class="material-symbols-outlined text-[17px]">delete</span>
            </button>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php if (is_admin_or_coach()): ?>
      <button type="button" onclick="openModalById('add-sop-modal')" class="w-full h-11 rounded-lg bg-surface-container-high hover:bg-surface-container-highest text-on-surface font-body-md-medium text-xs flex items-center justify-center gap-space-xs transition-colors">
        <span class="material-symbols-outlined text-[18px]">upload_file</span>
        <span>+ Tambah / Unggah Dokumen SOP Baru (.md / .txt)</span>
      </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Modal Preview Bukti Izin -->
<div id="evidence-modal" class="fixed inset-0 z-50 bg-inverse-surface/60 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-2xl w-full p-space-lg shadow-xl flex flex-col gap-space-md max-h-[90vh] overflow-y-auto">
    <div class="flex items-center justify-between pb-space-xs border-b border-surface-container">
      <div class="flex items-center gap-space-sm">
        <span class="material-symbols-outlined text-primary text-[22px]">image</span>
        <div>
          <span class="font-headline-sm font-bold text-on-surface block" id="ev-title">Bukti Lampiran</span>
          <span class="font-metric-mono text-[11px] text-on-surface-variant" id="ev-filename">-</span>
        </div>
      </div>
      <button type="button" onclick="closeModalById('evidence-modal')" class="w-8 h-8 rounded-lg bg-surface-container flex items-center justify-center"><span class="material-symbols-outlined">close</span></button>
    </div>
    <div class="w-full h-80 rounded-lg overflow-hidden bg-surface-container flex items-center justify-center">
      <img id="ev-img" src="assets/images/siakad_sample_bukti.svg" alt="Bukti Lampiran Izin" class="w-full h-full object-contain" />
    </div>
    <div class="bg-surface-container-low rounded-lg p-space-md text-xs text-on-surface" id="ev-reason">-</div>
    <div class="flex justify-end gap-2">
      <button type="button" onclick="closeModalById('evidence-modal')" class="px-space-md h-10 rounded-lg bg-surface-container text-xs font-medium">Tutup</button>
    </div>
  </div>
</div>

<!-- Modal Ajukan Izin Baru (/izin) -->
<div id="submit-izin-modal" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Ajukan Izin Tidak Hadir (/izin)</h4>
      <button type="button" onclick="closeModalById('submit-izin-modal')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/izin_action.php" enctype="multipart/form-data" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="submit_izin" />
      <input type="hidden" name="redirect_to" value="../verifikasi_izin.php?tab=pending" />

      <?php if (is_admin_or_coach()): ?>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Anggota</label>
        <select name="telegram_user_id" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm">
          <?php foreach ($members as $m): ?>
            <option value="<?= (int)$m['telegram_user_id'] ?>"><?= e($m['nama_lengkap']) ?> (<?= e($m['nim']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Sesi Latihan</label>
          <select name="id_sesi" required class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
            <?php foreach ($sessions as $s): ?>
              <option value="<?= e($s['id_sesi']) ?>"><?= e($s['kode_sesi']) ?> (<?= e($s['tanggal']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Kategori Izin</label>
          <select name="kategori_izin" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
            <option value="Kuliah_Siakad">Bentrok Kuliah Siakad</option>
            <option value="Tugas_Kampus">Tugas Lab / Studio</option>
            <option value="Sakit">Sakit / Medis</option>
            <option value="Lainnya">Lainnya</option>
          </select>
        </div>
      </div>

      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Alasan Lengkap</label>
        <textarea name="alasan_izin" rows="3" required placeholder="Tuliskan alasan izin sesuai SOP Pasal 6..." class="w-full p-3 bg-surface-container-low rounded-lg text-sm"></textarea>
      </div>

      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Lampiran Bukti (JPG/PNG/PDF, Opsional)</label>
        <input name="lampiran_bukti" type="file" accept=".jpg,.jpeg,.png,.pdf" class="w-full p-2 bg-surface-container-low rounded-lg text-xs" />
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('submit-izin-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Kirim Pengajuan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tambah SOP -->
<div id="add-sop-modal" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Tambah / Unggah Dokumen SOP</h4>
      <button type="button" onclick="closeModalById('add-sop-modal')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/sop_action.php" enctype="multipart/form-data" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_sop" />
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Topik Aturan SOP</label>
        <input name="topik" type="text" placeholder="Contoh: SOP Peminjaman Bola & Rompi" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Pasal / Referensi</label>
          <input name="pasal" type="text" placeholder="Contoh: Pasal 10" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Kata Kunci (dipisah koma)</label>
          <input name="kata_kunci" type="text" placeholder="bola, rompi, alat, gor" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Isi Aturan SOP</label>
        <textarea name="isi_sop" rows="4" placeholder="Tuliskan isi aturan lengkap atau unggah file .md/.txt di bawah..." class="w-full p-3 bg-surface-container-low rounded-lg text-sm"></textarea>
      </div>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Unggah File Markdown/Teks (.md / .txt, Opsional)</label>
        <input name="sop_file" type="file" accept=".md,.txt" class="w-full p-2 bg-surface-container-low rounded-lg text-xs" />
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('add-sop-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan ke Knowledge Base</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Lihat / Edit SOP -->
<div id="edit-sop-modal" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Detail &amp; Edit Dokumen SOP</h4>
      <button type="button" onclick="closeModalById('edit-sop-modal')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/sop_action.php" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_sop" />
      <input type="hidden" name="id_dokumen" id="edit-sop-id" />
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Topik</label>
        <input name="topik" id="edit-sop-topik" type="text" required <?= is_admin_or_coach() ? '' : 'readonly' ?> class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Pasal</label>
          <input name="pasal" id="edit-sop-pasal" type="text" <?= is_admin_or_coach() ? '' : 'readonly' ?> class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Kata Kunci</label>
          <input name="kata_kunci" id="edit-sop-kk" type="text" <?= is_admin_or_coach() ? '' : 'readonly' ?> class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div>
        <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Isi Aturan</label>
        <textarea name="isi_sop" id="edit-sop-isi" rows="5" required <?= is_admin_or_coach() ? '' : 'readonly' ?> class="w-full p-3 bg-surface-container-low rounded-lg text-sm"></textarea>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('edit-sop-modal')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Tutup</button>
        <?php if (is_admin_or_coach()): ?>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Perubahan</button>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('select-all-izin')?.addEventListener('change', (e) => {
  document.querySelectorAll('.izin-checkbox').forEach(cb => cb.checked = e.target.checked);
});

document.getElementById('sop-filter-input')?.addEventListener('input', (e) => {
  const q = e.target.value.toLowerCase();
  document.querySelectorAll('.sop-doc-card').forEach(card => {
    card.style.display = card.innerText.toLowerCase().includes(q) ? '' : 'none';
  });
});

function openEvidenceModal(nama, filename, url, reason) {
  document.getElementById('ev-title').textContent = 'Bukti Izin: ' + nama;
  document.getElementById('ev-filename').textContent = filename;
  document.getElementById('ev-img').src = url;
  document.getElementById('ev-reason').textContent = 'Keterangan: ' + reason;
  openModalById('evidence-modal');
}

function openSopViewModal(id, topik, pasal, kk, isi) {
  document.getElementById('edit-sop-id').value = id;
  document.getElementById('edit-sop-topik').value = topik;
  document.getElementById('edit-sop-pasal').value = pasal;
  document.getElementById('edit-sop-kk').value = kk;
  document.getElementById('edit-sop-isi').value = isi;
  openModalById('edit-sop-modal');
}

// Simulator RAG Live Query
const ragForm = document.getElementById('rag-form');
const ragInput = document.getElementById('rag-question-input');
const ragStream = document.getElementById('rag-chat-stream');

function appendChatBubble(isUser, payload) {
  const wrap = document.createElement('div');
  if (isUser) {
    wrap.className = 'flex items-start gap-space-sm justify-end';
    const bubble = document.createElement('div');
    bubble.className = 'bg-primary text-on-primary rounded-xl rounded-tr-none p-space-sm max-w-[85%] shadow-sm';
    const p = document.createElement('p');
    p.className = 'text-[13px] leading-relaxed';
    p.textContent = payload;
    bubble.appendChild(p);
    wrap.appendChild(bubble);
  } else {
    wrap.className = 'flex items-start gap-space-sm';
    wrap.innerHTML = `
      <div class="w-6 h-6 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[14px]">smart_toy</span>
      </div>
      <div class="bg-surface-container-lowest text-on-surface rounded-xl rounded-tl-none p-space-md max-w-[92%] shadow-xs flex flex-col gap-space-xs">
        <div class="flex items-center justify-between text-[10px]">
          <span class="font-label-caps text-primary font-bold uppercase rag-pasal"></span>
          <span class="font-metric-mono text-on-surface-variant rag-score"></span>
        </div>
        <p class="text-[12px] text-on-surface leading-relaxed rag-quote"></p>
        <div class="flex items-center justify-between pt-1 border-t border-surface-container text-[10px] text-outline">
          <span class="rag-src"></span>
          <span class="rag-ms"></span>
        </div>
      </div>`;
    wrap.querySelector('.rag-pasal').textContent = payload.pasal + ' • ' + payload.topik;
    wrap.querySelector('.rag-score').textContent = 'Skor: ' + payload.score;
    wrap.querySelector('.rag-quote').textContent = payload.quote;
    wrap.querySelector('.rag-src').textContent = 'Sumber: ' + payload.file_sumber;
    wrap.querySelector('.rag-ms').textContent = payload.elapsed_ms + 'ms';
  }
  ragStream.appendChild(wrap);
  ragStream.scrollTop = ragStream.scrollHeight;
}

async function sendRagQuestion(q) {
  if (!q.trim()) return;
  appendChatBubble(true, q);
  ragInput.value = '';
  try {
    const res = await fetch('actions/sop_action.php?action=ask_rag&question=' + encodeURIComponent(q));
    const data = await res.json();
    if (data.ok && data.result) {
      appendChatBubble(false, data.result);
    }
  } catch (err) {
    showToast('Gagal Menghubungi RAG Engine', 'Periksa koneksi server lokal XAMPP.', 'error');
  }
}

function askRagQuick(q) {
  sendRagQuestion(q);
}

ragForm?.addEventListener('submit', (e) => {
  e.preventDefault();
  sendRagQuestion(ragInput.value);
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
