<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/gemini_service.php';

$user = require_login();
$pdo = get_pdo();
$userId = (int)($user['id_user'] ?? 0);
$isStaff = is_admin_or_coach();

$tab = $_GET['tab'] ?? 'assistant';
$allowedTabs = ['assistant', 'analysis', 'match_training', 'recommend_content', 'monitoring'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'assistant';
}
if ($tab === 'monitoring' && !$isStaff) {
    $tab = 'assistant';
}

// Data untuk dropdown analisis & sesi
$facts = build_futsal_db_context($pdo, $user, 'team_analysis');
$athletes = $facts['athletes'] ?? [];
$sessions = $facts['sessions'] ?? [];

// Daftar percakapan user
$stmtConv = $pdo->prepare('SELECT id_conv, title, updated_at FROM ai_conversations WHERE id_user = :uid ORDER BY updated_at DESC LIMIT 20');
$stmtConv->execute(['uid' => $userId]);
$conversations = $stmtConv->fetchAll();

$monStats = $isStaff ? get_ai_monitoring_stats($pdo) : null;
$geminiReady = gemini_is_configured();

$pageTitle = 'AI Command Center (Gemini AI)';
$activeMenu = 'ai-command-center';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<style>
  #ai-hub-root select option {
    background-color: #0b192c !important;
    color: #ffffff !important;
  }
  .ai-output-box {
    white-space: pre-wrap;
    line-height: 1.6;
  }
</style>

<div id="ai-hub-root" class="flex flex-col gap-space-lg">

  <!-- Hero Banner -->
  <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#0b192c] via-[#112a4a] to-[#1d4ed8] p-6 lg:p-7 text-white shadow-xl flex flex-col xl:flex-row xl:items-center justify-between gap-4">
    <div>
      <div class="flex flex-wrap items-center gap-2">
        <span class="font-label-caps text-[10px] uppercase px-3 py-1 rounded-full bg-sky-500/25 border border-sky-300/40 text-white font-bold">
          Google Gemini AI Hub • Database-Grounded
        </span>
        <span class="font-metric-mono text-[11px] px-2.5 py-0.5 rounded-full <?= $geminiReady ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white' ?> font-semibold">
          <?= $geminiReady ? 'API Terkonfigurasi (' . e(GEMINI_MODEL) . ')' : 'Mode Fallback Database (.env belum diisi)' ?>
        </span>
      </div>
      <h1 class="font-headline-lg text-2xl md:text-[28px] !text-white font-extrabold tracking-tight mt-2">
        FutsalMate AI Command Center
      </h1>
      <p class="text-xs md:text-sm text-sky-100/90 mt-1 max-w-3xl">
        Pusat kecerdasan buatan berbasis data MySQL UKM Futsal STMM: Asisten Taktik, Analisis Pemain &amp; Tim, Prediksi Sesi, Program Latihan, Rekomendasi Siakad, dan Generator Konten.
      </p>
    </div>

    <div class="flex flex-wrap gap-1.5 shrink-0">
      <?php
      $tabs = [
          'assistant'         => ['label' => 'AI Assistant', 'icon' => 'forum'],
          'analysis'          => ['label' => 'Player & Team', 'icon' => 'analytics'],
          'match_training'    => ['label' => 'Match & Training', 'icon' => 'sports_soccer'],
          'recommend_content' => ['label' => 'Recommend & Content', 'icon' => 'campaign'],
      ];
      if ($isStaff) {
          $tabs['monitoring'] = ['label' => 'Monitoring AI', 'icon' => 'monitoring'];
      }
      foreach ($tabs as $tKey => $tMeta):
          $active = ($tab === $tKey);
      ?>
      <button type="button" onclick="switchAiTab('<?= $tKey ?>')" id="tab-btn-<?= $tKey ?>"
              class="ai-tab-btn h-9 px-3 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-all <?= $active ? 'bg-blue-600 text-white shadow-md' : 'bg-[#0b192c]/80 text-sky-100 hover:bg-[#132c52] border border-sky-400/25' ?>">
        <span class="material-symbols-outlined text-[16px]"><?= e($tMeta['icon']) ?></span>
        <span><?= e($tMeta['label']) ?></span>
      </button>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$geminiReady): ?>
  <div class="rounded-xl bg-amber-950/60 border border-amber-400/40 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-amber-100">
    <div class="flex items-start gap-2.5">
      <span class="material-symbols-outlined text-amber-300 text-[20px] shrink-0">key</span>
      <div>
        <strong class="text-white block">GEMINI_API_KEY Belum Diisi di File <code>.env</code></strong>
        <span>Saat ini seluruh fitur AI tetap berjalan aman menggunakan <strong>Mode Fallback Faktual Database</strong>. Untuk mengaktifkan jawaban generatif Gemini penuh, isi <code>GEMINI_API_KEY</code> pada file <code>.env</code> di root proyek.</span>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ========================================================================
       TAB 1: AI FOOTBALL ASSISTANT (CHATBOT MODERN + STREAMING + HISTORY)
       ======================================================================== -->
  <section id="tab-panel-assistant" class="ai-tab-panel <?= $tab === 'assistant' ? '' : 'hidden' ?> grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
    <!-- Sidebar Riwayat Percakapan -->
    <div class="lg:col-span-4 xl:col-span-3 bg-[#0d2240] border border-sky-400/30 rounded-2xl p-4 flex flex-col gap-3 max-h-[620px]">
      <div class="flex items-center justify-between gap-2">
        <span class="font-label-caps text-[11px] text-white uppercase font-bold">Riwayat Obrolan</span>
        <button type="button" onclick="startNewConversation()"
                class="h-8 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center gap-1">
          <span class="material-symbols-outlined text-[15px]">add</span>
          <span>Chat Baru</span>
        </button>
      </div>
      <div id="conv-list" class="flex flex-col gap-1.5 overflow-y-auto pr-1">
        <?php if (count($conversations) === 0): ?>
          <p class="text-xs text-sky-200/75 py-4 text-center">Belum ada riwayat percakapan. Mulai obrolan baru di sebelah.</p>
        <?php else: ?>
          <?php foreach ($conversations as $cv): ?>
          <div class="conv-item group flex items-center justify-between gap-1 rounded-xl bg-[#09182e] hover:bg-[#132c52] border border-sky-400/20 px-3 py-2 cursor-pointer"
               data-conv-id="<?= e($cv['id_conv']) ?>"
               onclick="loadConversation('<?= e($cv['id_conv']) ?>')">
            <div class="min-w-0">
              <div class="text-xs font-semibold text-white truncate"><?= e($cv['title']) ?></div>
              <div class="text-[10px] text-sky-200/70 font-metric-mono"><?= e(date('d/m H:i', strtotime($cv['updated_at']))) ?></div>
            </div>
            <button type="button" onclick="event.stopPropagation(); deleteConversation('<?= e($cv['id_conv']) ?>')"
                    class="p-1 rounded text-rose-300 hover:bg-rose-600/30 opacity-70 hover:opacity-100" title="Hapus">
              <span class="material-symbols-outlined text-[15px]">delete</span>
            </button>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Main Chat Window -->
    <div class="lg:col-span-8 xl:col-span-9 bg-[#0d2240] border border-sky-400/30 rounded-2xl flex flex-col h-[620px] overflow-hidden shadow-xl">
      <div class="p-4 bg-[#0b192c] border-b border-sky-400/25 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-blue-600 text-white flex items-center justify-center">
            <span class="material-symbols-outlined text-[20px]">smart_toy</span>
          </div>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Football Assistant (FutsalMate)</h2>
            <p class="text-[11px] text-sky-200/80">Kontekstual Bahasa Indonesia • Terhubung ke data roster, sesi &amp; SOP STMM</p>
          </div>
        </div>
        <button type="button" id="btn-regenerate-chat" onclick="regenerateLastChat()"
                class="hidden h-8 px-3 rounded-lg bg-[#132c52] hover:bg-blue-600 text-white border border-sky-400/30 text-xs font-semibold items-center gap-1">
          <span class="material-symbols-outlined text-[15px]">refresh</span>
          <span>Regenerasi</span>
        </button>
      </div>

      <!-- Chat Messages -->
      <div id="ai-chat-messages" class="flex-1 overflow-y-auto p-4 flex flex-col gap-3 bg-[#07101f]/60">
        <!-- Empty State -->
        <div id="ai-chat-empty" class="my-auto mx-auto max-w-xl text-center flex flex-col items-center gap-3 p-4">
          <div class="w-14 h-14 rounded-2xl bg-blue-600/30 border border-sky-400/40 text-sky-300 flex items-center justify-center">
            <span class="material-symbols-outlined text-[30px]">sports_soccer</span>
          </div>
          <h3 class="font-headline-sm font-bold text-white text-base">Tanyakan Apa Saja seputar Futsal &amp; UKM STMM</h3>
          <p class="text-xs text-sky-200/85">
            AI membaca fakta nyata dari database (kehadiran, posisi pemain, jadwal Siakad, sesi latihan, &amp; SOP) sesuai hak akses Anda.
          </p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 w-full mt-2">
            <button type="button" onclick="sendQuickChat('Bagaimana kesiapan tim UKM Futsal STMM berdasarkan data kehadiran saat ini?')" class="p-2.5 rounded-xl bg-[#0d2240] hover:bg-[#132c52] border border-sky-400/30 text-left text-xs text-white">
              📊 Cek kesiapan tim saat ini
            </button>
            <button type="button" onclick="sendQuickChat('Rekomendasikan formasi futsal 1-2-1 atau 2-2 yang cocok untuk komposisi pemain kita.')" class="p-2.5 rounded-xl bg-[#0d2240] hover:bg-[#132c52] border border-sky-400/30 text-left text-xs text-white">
              ⚽ Rekomendasi formasi skuad
            </button>
            <button type="button" onclick="sendQuickChat('Apa syarat minimal ikut seleksi turnamen dan bagaimana aturan GPS 100m?')" class="p-2.5 rounded-xl bg-[#0d2240] hover:bg-[#132c52] border border-sky-400/30 text-left text-xs text-white">
              📋 Syarat turnamen &amp; GPS SOP
            </button>
            <button type="button" onclick="sendQuickChat('Buatkan tips latihan fisik & transisi untuk posisi Flank dan Anchor.')" class="p-2.5 rounded-xl bg-[#0d2240] hover:bg-[#132c52] border border-sky-400/30 text-left text-xs text-white">
              🏃 Program latihan Flank &amp; Anchor
            </button>
          </div>
        </div>
      </div>

      <!-- Thinking Indicator -->
      <div id="ai-thinking-bar" class="hidden px-4 py-2 bg-[#0b192c] border-t border-sky-400/20 text-xs text-sky-300 flex items-center gap-2">
        <span class="inline-block w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
        <span>AI sedang berpikir &amp; menganalisis database FutsalMate...</span>
      </div>

      <!-- Input Form -->
      <form id="ai-chat-form" class="p-3 bg-[#0b192c] border-t border-sky-400/25 flex items-center gap-2">
        <input id="ai-chat-input" type="text" required placeholder="Ketik pertanyaan taktik, pemain, jadwal, atau SOP futsal..."
               class="flex-1 h-11 px-4 rounded-xl bg-[#132c52] border border-sky-400/35 text-sm text-white placeholder-sky-200/60 focus:outline-none focus:ring-2 focus:ring-sky-400" />
        <button type="submit" id="ai-chat-send"
                class="h-11 px-5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold flex items-center gap-1.5 shrink-0">
          <span class="material-symbols-outlined text-[18px]">send</span>
          <span class="hidden sm:inline">Kirim</span>
        </button>
      </form>
    </div>
  </section>

  <!-- ========================================================================
       TAB 2: AI PLAYER & TEAM ANALYSIS
       ======================================================================== -->
  <section id="tab-panel-analysis" class="ai-tab-panel <?= $tab === 'analysis' ? '' : 'hidden' ?> grid grid-cols-1 lg:grid-cols-2 gap-space-lg">
    <!-- B. AI Player Analysis -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-sky-300 text-[24px]">person_search</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Player Analysis</h2>
            <p class="text-[11px] text-sky-200/80">Evaluasi kekuatan, disiplin, GPS, &amp; perkembangan pemain</p>
          </div>
        </div>
        <span class="px-2.5 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold uppercase">Database Facts</span>
      </div>

      <div class="flex flex-col sm:flex-row gap-2">
        <select id="pa-select-player" class="flex-1 h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white">
          <?php foreach ($athletes as $ath): ?>
            <option value="<?= (int)$ath['telegram_user_id'] ?>">
              <?= e($ath['nama_lengkap']) ?> — <?= e($ath['posisi']) ?> (Kelayakan <?= number_format((float)$ath['pct'], 1) ?>%)
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" onclick="runStructuredFeature('player_analysis', { telegram_user_id: document.getElementById('pa-select-player').value }, 'out-player-analysis', this)"
                class="h-10 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center justify-center gap-1.5 shrink-0">
          <span class="material-symbols-outlined text-[17px]">auto_awesome</span>
          <span>Analisis Pemain</span>
        </button>
      </div>

      <div id="out-player-analysis" class="ai-output-box min-h-[260px] max-h-[420px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
        Pilih anggota di atas lalu klik <strong>Analisis Pemain</strong> untuk melihat evaluasi kekuatan, kelemahan, dan rencana peningkatan berbasis riwayat presensi &amp; jadwal Siakad.
      </div>
    </div>

    <!-- C. AI Team Analysis -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-emerald-300 text-[24px]">groups</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Team Analysis</h2>
            <p class="text-[11px] text-sky-200/80">Keseimbangan posisi, koordinasi, &amp; komposisi skuad</p>
          </div>
        </div>
        <button type="button" onclick="runStructuredFeature('team_analysis', {}, 'out-team-analysis', this)"
                class="h-9 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold flex items-center gap-1.5">
          <span class="material-symbols-outlined text-[16px]">psychology</span>
          <span>Analisis Tim</span>
        </button>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
        <?php foreach (['Flank', 'Anchor', 'Pivot', 'Kiper'] as $pos): ?>
          <div class="p-2.5 rounded-xl bg-[#09182e] border border-sky-400/20">
            <div class="text-[10px] font-label-caps text-sky-300 uppercase"><?= e($pos) ?></div>
            <div class="text-lg font-extrabold text-white"><?= (int)($facts['team_positions'][$pos] ?? 0) ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div id="out-team-analysis" class="ai-output-box min-h-[220px] max-h-[380px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
        Klik <strong>Analisis Tim</strong> untuk mengevaluasi kekuatan skuad, keseimbangan antar-lini, dan rekomendasi komposisi pemain UKM Futsal STMM.
      </div>
    </div>
  </section>

  <!-- ========================================================================
       TAB 3: AI MATCH & TRAINING ASSISTANT
       ======================================================================== -->
  <section id="tab-panel-match_training" class="ai-tab-panel <?= $tab === 'match_training' ? '' : 'hidden' ?> grid grid-cols-1 lg:grid-cols-2 gap-space-lg">
    <!-- D. AI Match Assistant -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-amber-300 text-[24px]">scoreboard</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Match Assistant</h2>
            <p class="text-[11px] text-sky-200/80">Strategi pra-laga, evaluasi sesi, &amp; estimasi kesiapan AI</p>
          </div>
        </div>
        <span class="px-2 py-0.5 rounded bg-amber-600 text-white text-[10px] font-bold">Estimasi AI</span>
      </div>

      <div class="flex flex-col sm:flex-row gap-2">
        <select id="ma-select-sesi" class="flex-1 h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white">
          <?php foreach ($sessions as $s): ?>
            <option value="<?= e($s['id_sesi']) ?>">
              <?= e($s['kode_sesi']) ?> — <?= e($s['judul_sesi']) ?> (<?= e($s['status_sesi']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" onclick="runStructuredFeature('match_assistant', { id_sesi: document.getElementById('ma-select-sesi').value }, 'out-match-assistant', this)"
                class="h-10 px-4 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold flex items-center justify-center gap-1.5 shrink-0">
          <span class="material-symbols-outlined text-[17px]">tactic</span>
          <span>Analisis Match / Sesi</span>
        </button>
      </div>

      <div class="p-2.5 rounded-lg bg-amber-950/60 border border-amber-400/35 text-[11px] text-amber-100">
        <strong>Disclaimer:</strong> Prediksi &amp; estimasi pertandingan dihasilkan oleh AI berdasarkan data historis kehadiran dan kesiapan skuad, bukan kepastian hasil.
      </div>

      <div id="out-match-assistant" class="ai-output-box min-h-[240px] max-h-[390px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
        Pilih sesi sparring / latihan lalu klik <strong>Analisis Match / Sesi</strong> untuk mendapatkan strategi pra-pertandingan dan evaluasi pasca-sesi.
      </div>
    </div>

    <!-- E. AI Training Assistant -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-emerald-300 text-[24px]">fitness_center</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Training Assistant</h2>
            <p class="text-[11px] text-sky-200/80">Program latihan stamina, teknik, individu &amp; tim per posisi</p>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <select id="ta-posisi" class="h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white">
          <option value="Semua Posisi">Semua Posisi (Tim)</option>
          <option value="Flank">Posisi Flank</option>
          <option value="Anchor">Posisi Anchor</option>
          <option value="Pivot">Posisi Pivot</option>
          <option value="Kiper">Posisi Kiper</option>
        </select>
        <input id="ta-goal" type="text" placeholder="Fokus: Stamina, Power Play, Finishing..." value="Stamina, Transisi Bertahan & Finishing"
               class="h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white" />
      </div>

      <button type="button" onclick="runStructuredFeature('training_assistant', { target_posisi: document.getElementById('ta-posisi').value, goal: document.getElementById('ta-goal').value }, 'out-training-assistant', this)"
              class="h-10 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center justify-center gap-1.5">
        <span class="material-symbols-outlined text-[17px]">directions_run</span>
        <span>Susun Program Latihan AI</span>
      </button>

      <div id="out-training-assistant" class="ai-output-box min-h-[240px] max-h-[390px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
        Tentukan posisi &amp; target latihan lalu klik <strong>Susun Program Latihan AI</strong> untuk membuat menu latihan futsal terstruktur.
      </div>
    </div>
  </section>

  <!-- ========================================================================
       TAB 4: AI RECOMMENDATION ENGINE & CONTENT GENERATOR
       ======================================================================== -->
  <section id="tab-panel-recommend_content" class="ai-tab-panel <?= $tab === 'recommend_content' ? '' : 'hidden' ?> grid grid-cols-1 lg:grid-cols-2 gap-space-lg">
    <!-- F. AI Recommendation Engine -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-sky-300 text-[24px]">recommend</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Recommendation Engine</h2>
            <p class="text-[11px] text-sky-200/80">Rekomendasi pemain, jadwal Siakad optimal &amp; strategi</p>
          </div>
        </div>
        <button type="button" onclick="runStructuredFeature('recommendation_engine', {}, 'out-recommend', this)"
                class="h-9 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold flex items-center gap-1.5">
          <span class="material-symbols-outlined text-[16px]">auto_fix_high</span>
          <span>Generate Rekomendasi</span>
        </button>
      </div>

      <div id="out-recommend" class="ai-output-box min-h-[290px] max-h-[430px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
        Klik <strong>Generate Rekomendasi</strong> untuk memadukan data irisan jadwal kuliah Siakad, kelayakan turnamen (SOP >=80%), dan kebutuhan taktis tim.
      </div>
    </div>

    <!-- G. AI Content Generator -->
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col gap-4 shadow-xl">
      <div class="flex items-center justify-between gap-2 border-b border-sky-400/20 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="material-symbols-outlined text-emerald-300 text-[24px]">campaign</span>
          <div>
            <h2 class="font-headline-sm font-bold text-white">AI Content Generator</h2>
            <p class="text-[11px] text-sky-200/80">Buat pengumuman Telegram, laporan laga &amp; konten komunitas</p>
          </div>
        </div>
        <button type="button" onclick="copyTextFrom('out-content-gen')"
                class="h-8 px-3 rounded-lg bg-[#132c52] hover:bg-blue-600 text-white border border-sky-400/30 text-xs font-semibold flex items-center gap-1">
          <span class="material-symbols-outlined text-[15px]">content_copy</span>
          <span>Salin</span>
        </button>
      </div>

      <?php if (!$isStaff): ?>
        <div class="p-4 rounded-xl bg-[#09182e] border border-sky-400/25 text-xs text-sky-200">
          Generator publikasi resmi UKM Futsal STMM hanya tersedia untuk akun <strong>Pengurus Harian</strong> dan <strong>Pelatih</strong>.
        </div>
      <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <select id="cg-type" class="h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white">
            <option value="Pengumuman Latihan Grup Telegram">Pengumuman Latihan Telegram</option>
            <option value="Laporan Sesi / Pertandingan">Laporan Sesi / Pertandingan</option>
            <option value="Ringkasan Performa Tim">Ringkasan Performa Tim</option>
            <option value="Konten Promosi & Berita UKM Futsal STMM">Konten Promosi &amp; Berita UKM</option>
          </select>
          <select id="cg-sesi" class="h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white">
            <?php foreach ($sessions as $s): ?>
              <option value="<?= e($s['id_sesi']) ?>"><?= e($s['kode_sesi']) ?> (<?= e($s['tanggal']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <input id="cg-brief" type="text" placeholder="Catatan tambahan (misal: ajak mahasiswa baru STMM, tekankan bawa sepatu non-marking)..."
               class="h-10 px-3 rounded-xl bg-[#132c52] border border-sky-400/35 text-xs text-white" />
        <button type="button" onclick="runStructuredFeature('content_generator', { content_type: document.getElementById('cg-type').value, id_sesi: document.getElementById('cg-sesi').value, brief: document.getElementById('cg-brief').value }, 'out-content-gen', this)"
                class="h-10 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center justify-center gap-1.5">
          <span class="material-symbols-outlined text-[17px]">edit_note</span>
          <span>Generate Konten Publikasi</span>
        </button>
        <div id="out-content-gen" class="ai-output-box min-h-[200px] max-h-[340px] overflow-y-auto p-4 rounded-xl bg-[#07101f]/80 border border-sky-400/20 text-xs text-white">
          Pilih jenis konten lalu klik <strong>Generate Konten Publikasi</strong>.
        </div>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($isStaff && $monStats): ?>
  <!-- ========================================================================
       TAB 5: SISTEM MONITORING AI (ADMIN / PELATIH ONLY — API KEY TIDAK PERNAH DITAMPILKAN)
       ======================================================================== -->
  <section id="tab-panel-monitoring" class="ai-tab-panel <?= $tab === 'monitoring' ? '' : 'hidden' ?> flex flex-col gap-space-lg">
    <div class="bg-[#0d2240] border border-sky-400/30 rounded-2xl p-space-lg flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="font-headline-sm font-bold text-white flex items-center gap-2">
          <span class="material-symbols-outlined text-sky-300">verified_user</span>
          <span>Status Koneksi &amp; Keamanan Google Gemini API</span>
        </h2>
        <p class="text-xs text-sky-200/80 mt-1">
          API Key disimpan aman pada file <code>.env</code> di sisi server dan <strong>tidak pernah</strong> dikirim ke browser atau ditampilkan di dashboard.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <span id="mon-conn-badge" class="px-3 py-1.5 rounded-full text-xs font-bold <?= $monStats['configured'] ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white' ?>">
          <?= $monStats['configured'] ? 'Key Terpasang di .env' : 'Key Belum Diisi di .env' ?>
        </span>
        <button type="button" onclick="testGeminiConnection(this)"
                class="h-9 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold flex items-center gap-1.5">
          <span class="material-symbols-outlined text-[16px]">network_check</span>
          <span>Uji Koneksi API</span>
        </button>
      </div>
    </div>

    <!-- KPI Grid -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-space-md">
      <div class="bg-[#0d2240] border border-sky-400/30 rounded-xl p-4">
        <div class="text-[10px] font-label-caps text-sky-300 uppercase">Total Request AI</div>
        <div id="mon-total-req" class="text-2xl font-extrabold text-white mt-1"><?= (int)$monStats['total_req'] ?></div>
        <div class="text-[11px] text-emerald-300 mt-1">Sukses Live: <strong id="mon-ok-req"><?= (int)$monStats['success_req'] ?></strong></div>
      </div>
      <div class="bg-[#0d2240] border border-sky-400/30 rounded-xl p-4">
        <div class="text-[10px] font-label-caps text-sky-300 uppercase">Error / Rate Limit</div>
        <div id="mon-err-req" class="text-2xl font-extrabold text-rose-400 mt-1"><?= (int)$monStats['error_req'] ?></div>
        <div class="text-[11px] text-sky-200 mt-1">Fallback DB: <strong id="mon-fb-req"><?= (int)$monStats['fallback_req'] ?></strong></div>
      </div>
      <div class="bg-[#0d2240] border border-sky-400/30 rounded-xl p-4">
        <div class="text-[10px] font-label-caps text-sky-300 uppercase">Rata-rata Latency</div>
        <div id="mon-avg-ms" class="text-2xl font-extrabold text-white mt-1"><?= (int)$monStats['avg_ms'] ?> ms</div>
        <div class="text-[11px] text-sky-200 mt-1">Model: <?= e($monStats['model']) ?></div>
      </div>
      <div class="bg-[#0d2240] border border-sky-400/30 rounded-xl p-4">
        <div class="text-[10px] font-label-caps text-sky-300 uppercase">Token Hari Ini</div>
        <div id="mon-tok-today" class="text-2xl font-extrabold text-white mt-1"><?= number_format((int)$monStats['tokens_today']) ?></div>
        <div class="text-[11px] text-sky-200 mt-1">Budget: <?= number_format((int)$monStats['daily_budget']) ?>/hari</div>
      </div>
      <div class="bg-[#0d2240] border border-sky-400/30 rounded-xl p-4">
        <div class="text-[10px] font-label-caps text-sky-300 uppercase">Batas Rate Limit</div>
        <div class="text-2xl font-extrabold text-white mt-1"><?= (int)$monStats['rate_limit'] ?> / mnt</div>
        <div class="text-[11px] text-emerald-300 mt-1">Proteksi per pengguna aktif</div>
      </div>
    </div>

    <!-- Status Fitur & Log Aktivitas -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
      <div class="lg:col-span-5 bg-[#0d2240] border border-sky-400/30 rounded-2xl overflow-hidden">
        <div class="p-4 bg-[#0b192c] border-b border-sky-400/25 font-headline-sm font-bold text-white">Status 8 Modul AI</div>
        <div class="divide-y divide-sky-400/15 text-xs">
          <?php
          $featureCatalog = [
              'assistant'             => 'A. AI Football Assistant',
              'player_analysis'       => 'B. AI Player Analysis',
              'team_analysis'         => 'C. AI Team Analysis',
              'match_assistant'       => 'D. AI Match Assistant',
              'training_assistant'    => 'E. AI Training Assistant',
              'recommendation_engine' => 'F. AI Recommendation Engine',
              'content_generator'     => 'G. AI Content Generator',
              'sop_rag'               => 'H. SOP Knowledge RAG',
          ];
          foreach ($featureCatalog as $fKey => $fName):
              $row = $monStats['per_feature'][$fKey] ?? null;
          ?>
          <div class="px-4 py-2.5 flex items-center justify-between">
            <div>
              <div class="font-semibold text-white"><?= e($fName) ?></div>
              <div class="text-[10px] text-sky-200/80 font-metric-mono">
                Req: <?= (int)($row['total'] ?? 0) ?> • Avg: <?= (int)($row['avg_ms'] ?? 0) ?>ms • Token: <?= (int)($row['tokens'] ?? 0) ?>
              </div>
            </div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $monStats['configured'] ? 'bg-emerald-600 text-white' : 'bg-blue-600 text-white' ?>">
              <?= $monStats['configured'] ? 'Gemini Ready' : 'Fallback Ready' ?>
            </span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="lg:col-span-7 bg-[#0d2240] border border-sky-400/30 rounded-2xl overflow-hidden">
        <div class="p-4 bg-[#0b192c] border-b border-sky-400/25 flex items-center justify-between">
          <span class="font-headline-sm font-bold text-white">Riwayat Aktivitas AI Terbaru</span>
          <button type="button" onclick="refreshMonitoringStats()" class="px-2.5 py-1 rounded bg-blue-600 text-white text-[11px] font-semibold">Refresh</button>
        </div>
        <div class="overflow-x-auto max-h-96">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-[#09182e] text-white uppercase text-[10px]">
                <th class="py-2.5 px-3">Waktu</th>
                <th class="py-2.5 px-3">Fitur</th>
                <th class="py-2.5 px-3">Status</th>
                <th class="py-2.5 px-3">Latency</th>
                <th class="py-2.5 px-3">Token</th>
              </tr>
            </thead>
            <tbody id="mon-logs-tbody" class="divide-y divide-sky-400/15">
              <?php if (count($monStats['recent_logs']) === 0): ?>
                <tr><td colspan="5" class="py-6 text-center text-sky-200/75">Belum ada aktivitas AI tercatat.</td></tr>
              <?php else: ?>
                <?php foreach ($monStats['recent_logs'] as $lg): ?>
                <tr>
                  <td class="py-2 px-3 font-metric-mono text-[11px] text-white"><?= e(date('d/m H:i:s', strtotime($lg['created_at']))) ?></td>
                  <td class="py-2 px-3 text-white"><?= e($lg['feature']) ?></td>
                  <td class="py-2 px-3">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $lg['status'] === 'success' ? 'bg-emerald-600 text-white' : ($lg['status'] === 'error' ? 'bg-rose-600 text-white' : 'bg-amber-600 text-white') ?>">
                      <?= e($lg['status']) ?>
                    </span>
                  </td>
                  <td class="py-2 px-3 font-metric-mono text-white"><?= (int)$lg['response_time_ms'] ?>ms</td>
                  <td class="py-2 px-3 font-metric-mono text-white"><?= (int)$lg['total_tokens'] ?></td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

</div>

<script>
const AI_CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let currentConvId = '';
let isChatStreaming = false;

function switchAiTab(tabName) {
  document.querySelectorAll('.ai-tab-panel').forEach(p => p.classList.add('hidden'));
  document.querySelectorAll('.ai-tab-btn').forEach(b => {
    b.classList.remove('bg-blue-600', 'text-white', 'shadow-md');
    b.classList.add('bg-[#0b192c]/80', 'text-sky-100');
  });
  const panel = document.getElementById('tab-panel-' + tabName);
  const btn = document.getElementById('tab-btn-' + tabName);
  if (panel) panel.classList.remove('hidden');
  if (btn) {
    btn.classList.remove('bg-[#0b192c]/80', 'text-sky-100');
    btn.classList.add('bg-blue-600', 'text-white', 'shadow-md');
  }
}

function escapeHtmlSafe(str) {
  return (str || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function appendAiChatBubble(role, text, meta = null) {
  const box = document.getElementById('ai-chat-messages');
  const empty = document.getElementById('ai-chat-empty');
  if (empty) empty.classList.add('hidden');

  const wrap = document.createElement('div');
  wrap.className = role === 'user' ? 'flex justify-end' : 'flex justify-start';

  const bubble = document.createElement('div');
  if (role === 'user') {
    bubble.className = 'max-w-[85%] rounded-2xl rounded-tr-none bg-blue-600 text-white px-4 py-2.5 text-xs md:text-sm shadow-md';
    bubble.textContent = text;
  } else {
    bubble.className = 'max-w-[90%] rounded-2xl rounded-tl-none bg-[#0d2240] border border-sky-400/30 text-white px-4 py-3 text-xs md:text-sm shadow-md flex flex-col gap-2';
    const body = document.createElement('div');
    body.className = 'ai-output-box text-white';
    body.textContent = text;
    bubble.appendChild(body);

    const footer = document.createElement('div');
    footer.className = 'text-[10px] font-metric-mono text-sky-200/80 border-t border-sky-400/20 pt-1.5 flex items-center justify-between gap-2';
    footer.textContent = meta ? meta : 'FutsalMate AI';
    bubble.appendChild(footer);
  }

  wrap.appendChild(bubble);
  box.appendChild(wrap);
  box.scrollTop = box.scrollHeight;
  return bubble;
}

function startNewConversation() {
  currentConvId = '';
  const box = document.getElementById('ai-chat-messages');
  const empty = document.getElementById('ai-chat-empty');
  Array.from(box.children).forEach(ch => {
    if (ch.id !== 'ai-chat-empty') ch.remove();
  });
  if (empty) empty.classList.remove('hidden');
  document.getElementById('btn-regenerate-chat').classList.add('hidden');
}

async function loadConversation(convId) {
  try {
    const res = await fetch('actions/ai_action.php?action=get_conversation&conv_id=' + encodeURIComponent(convId));
    const data = await res.json();
    if (!data.ok) {
      showToast('Gagal Memuat Chat', data.error || 'Tidak dapat membuka riwayat.', 'error');
      return;
    }
    currentConvId = convId;
    const box = document.getElementById('ai-chat-messages');
    const empty = document.getElementById('ai-chat-empty');
    Array.from(box.children).forEach(ch => {
      if (ch.id !== 'ai-chat-empty') ch.remove();
    });
    if (empty) empty.classList.add('hidden');

    (data.messages || []).forEach(m => {
      const meta = m.role === 'model' ? `${m.model || 'FutsalMate AI'} • ${m.tokens_used || 0} tokens` : null;
      appendAiChatBubble(m.role, m.content, meta);
    });
    const regen = document.getElementById('btn-regenerate-chat');
    if (regen && (data.messages || []).length > 0) {
      regen.classList.remove('hidden');
      regen.classList.add('inline-flex');
    }
  } catch (e) {
    showToast('Error Koneksi', 'Gagal mengambil percakapan.', 'error');
  }
}

async function deleteConversation(convId) {
  const fd = new FormData();
  fd.append('csrf_token', AI_CSRF_TOKEN);
  fd.append('action', 'delete_conversation');
  fd.append('conv_id', convId);
  await fetch('actions/ai_action.php', { method: 'POST', body: fd });
  document.querySelector(`.conv-item[data-conv-id="${convId}"]`)?.remove();
  if (currentConvId === convId) startNewConversation();
}

async function sendChatMessage(promptText, regenerate = false) {
  if (isChatStreaming) return;
  if (!regenerate && !promptText.trim()) return;

  isChatStreaming = true;
  const thinking = document.getElementById('ai-thinking-bar');
  const sendBtn = document.getElementById('ai-chat-send');
  thinking.classList.remove('hidden');
  sendBtn.disabled = true;

  if (!regenerate) {
    appendAiChatBubble('user', promptText);
    document.getElementById('ai-chat-input').value = '';
  }

  const aiBubble = appendAiChatBubble('model', '...', 'Menghubungkan...');
  const bodyEl = aiBubble.querySelector('.ai-output-box');
  const footEl = aiBubble.lastElementChild;
  bodyEl.textContent = '';

  const streamUrl = `actions/ai_action.php?action=stream_chat&conv_id=${encodeURIComponent(currentConvId)}&prompt=${encodeURIComponent(promptText)}&regenerate=${regenerate ? 1 : 0}`;
  let gotMeta = {};

  if (typeof EventSource !== 'undefined') {
    const es = new EventSource(streamUrl);
    es.onmessage = (evt) => {
      try {
        const pkt = JSON.parse(evt.data);
        if (pkt.error) {
          bodyEl.textContent = pkt.error;
          es.close();
          finishStream();
          return;
        }
        if (pkt.meta) {
          gotMeta = pkt.meta;
          if (pkt.meta.conv_id) currentConvId = pkt.meta.conv_id;
          footEl.textContent = pkt.meta.mode === 'gemini_live'
            ? `Gemini AI (${pkt.meta.model})`
            : `Mode Fallback Database • ${pkt.meta.warn || 'GEMINI_API_KEY belum aktif'}`;
        }
        if (pkt.delta) {
          bodyEl.textContent += pkt.delta;
          const box = document.getElementById('ai-chat-messages');
          box.scrollTop = box.scrollHeight;
        }
        if (pkt.done) {
          footEl.textContent += ` • ${pkt.ms}ms • ${pkt.tokens || 0} tokens`;
          es.close();
          finishStream();
        }
      } catch (_) {}
    };
    es.onerror = () => {
      es.close();
      if (bodyEl.textContent === '') {
        bodyEl.textContent = 'Koneksi streaming terputus. Coba kirim ulang.';
      }
      finishStream();
    };
  } else {
    finishStream();
  }

  function finishStream() {
    isChatStreaming = false;
    thinking.classList.add('hidden');
    sendBtn.disabled = false;
    const regen = document.getElementById('btn-regenerate-chat');
    if (regen) {
      regen.classList.remove('hidden');
      regen.classList.add('inline-flex');
    }
  }
}

function sendQuickChat(q) {
  sendChatMessage(q, false);
}

function regenerateLastChat() {
  if (!currentConvId) return;
  sendChatMessage('', true);
}

document.getElementById('ai-chat-form')?.addEventListener('submit', (e) => {
  e.preventDefault();
  sendChatMessage(document.getElementById('ai-chat-input').value, false);
});

async function runStructuredFeature(feature, payloadObj, targetId, btnEl) {
  const outEl = document.getElementById(targetId);
  if (!outEl) return;

  const origHtml = btnEl ? btnEl.innerHTML : '';
  if (btnEl) {
    btnEl.disabled = true;
    btnEl.innerHTML = '<span>⏳ Memproses AI...</span>';
  }
  outEl.textContent = 'Sedang mengumpulkan data faktual database & menyusun analisis AI...';

  try {
    const fd = new FormData();
    fd.append('csrf_token', AI_CSRF_TOKEN);
    fd.append('action', 'run_feature');
    fd.append('feature', feature);
    Object.entries(payloadObj || {}).forEach(([k, v]) => fd.append(k, String(v ?? '')));

    const res = await fetch('actions/ai_action.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.ok) {
      outEl.textContent = 'Error: ' + (data.error || 'Permintaan gagal.');
      return;
    }

    const headerNote = data.mode === 'gemini_live'
      ? `[Gemini AI • ${data.model} • ${data.ms}ms • ${data.tokens} tokens]\n\n`
      : `[Mode Fallback Database • ${data.warn || 'GEMINI_API_KEY belum aktif'}]\n\n`;
    outEl.textContent = headerNote + (data.text || '');
  } catch (e) {
    outEl.textContent = 'Gagal menghubungi endpoint AI server lokal.';
  } finally {
    if (btnEl) {
      btnEl.disabled = false;
      btnEl.innerHTML = origHtml;
    }
  }
}

function copyTextFrom(elId) {
  const txt = document.getElementById(elId)?.textContent || '';
  if (!txt.trim()) return;
  navigator.clipboard?.writeText(txt);
  showToast('Teks Disalin', 'Hasil konten AI berhasil disalin ke clipboard.');
}

async function testGeminiConnection(btnEl) {
  const orig = btnEl.innerHTML;
  btnEl.disabled = true;
  btnEl.innerHTML = '<span>Menguji...</span>';
  try {
    const fd = new FormData();
    fd.append('csrf_token', AI_CSRF_TOKEN);
    fd.append('action', 'test_connection');
    const res = await fetch('actions/ai_action.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.connected) {
      showToast('Gemini API Terhubung!', `Model ${data.model} merespons dalam ${data.ms}ms.`);
    } else {
      showToast('Koneksi Gemini Belum Aktif', data.error || 'Periksa GEMINI_API_KEY di .env', 'warning');
    }
    refreshMonitoringStats();
  } catch (e) {
    showToast('Gagal Uji Koneksi', 'Tidak dapat menjangkau actions/ai_action.php.', 'error');
  } finally {
    btnEl.disabled = false;
    btnEl.innerHTML = orig;
  }
}

async function refreshMonitoringStats() {
  try {
    const res = await fetch('actions/ai_action.php?action=monitoring_stats');
    const data = await res.json();
    if (!data.ok || !data.stats) return;
    const s = data.stats;
    document.getElementById('mon-total-req').textContent = s.total_req;
    document.getElementById('mon-ok-req').textContent = s.success_req;
    document.getElementById('mon-err-req').textContent = s.error_req;
    document.getElementById('mon-fb-req').textContent = s.fallback_req;
    document.getElementById('mon-avg-ms').textContent = s.avg_ms + ' ms';
    document.getElementById('mon-tok-today').textContent = Number(s.tokens_today).toLocaleString();
  } catch (_) {}
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
