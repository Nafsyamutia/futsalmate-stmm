<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

require_login();
$pdo = get_pdo();

$anggotaList = $pdo->query(
    "SELECT a.*, u.username AS web_username
     FROM anggota a
     LEFT JOIN users u ON u.telegram_user_id = a.telegram_user_id
     ORDER BY FIELD(a.role, 'Admin_Pengurus', 'Pelatih', 'Anggota_Inti', 'Anggota_Umum'), a.nama_lengkap ASC"
)->fetchAll();

$sesiList = $pdo->query(
    "SELECT s.*,
            (SELECT COUNT(*) FROM presensi p WHERE p.id_sesi = s.id_sesi AND p.status IN ('Hadir','Terlambat')) AS jml_hadir
     FROM sesi_latihan s
     ORDER BY FIELD(s.status_sesi, 'Aktif', 'Terjadwal', 'Selesai'), s.tanggal DESC"
)->fetchAll();

$coachList = $pdo->query(
    "SELECT nama_lengkap, posisi FROM anggota
     WHERE role = 'Pelatih' OR posisi LIKE '%Pelatih%'
     ORDER BY nama_lengkap ASC"
)->fetchAll();

$pageTitle = 'Manajemen Anggota & Sesi Latihan';
$activeMenu = 'anggota-sesi';
$useInteractiveMap = true;
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<style>
  #anggota-page-wrap,
  #anggota-page-wrap h1,
  #anggota-page-wrap h2,
  #anggota-page-wrap h4,
  #anggota-page-wrap th,
  #anggota-page-wrap td,
  #anggota-page-wrap label,
  #anggota-page-wrap p,
  #anggota-page-wrap span,
  #anggota-page-wrap a,
  #anggota-page-wrap button,
  #anggota-page-wrap input,
  #anggota-page-wrap select {
    color: #ffffff !important;
  }
  #anggota-page-wrap input::placeholder {
    color: rgba(255, 255, 255, 0.65) !important;
  }
  #anggota-page-wrap select option {
    background-color: #0b192c !important;
    color: #ffffff !important;
  }
  #anggota-page-wrap table thead th {
    background-color: #0e2444 !important;
    color: #ffffff !important;
    border-bottom: 1px solid rgba(56, 189, 248, 0.35) !important;
  }
  #anggota-page-wrap table tbody td {
    color: #ffffff !important;
  }
  #anggota-page-wrap .leaflet-container,
  #anggota-page-wrap .leaflet-container * {
    color: #ffffff !important;
  }
</style>

<div id="anggota-page-wrap" class="flex flex-col gap-space-lg text-white">

  <!-- Hero Header Banner -->
  <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#0b192c] via-[#112a4a] to-[#1d4ed8] p-6 lg:p-7 text-white shadow-xl shadow-blue-950/15 flex flex-col md:flex-row md:items-center justify-between gap-space-md">
    <div>
      <span class="font-label-caps text-label-caps uppercase px-3 py-1 rounded-full bg-sky-500/30 !text-white border border-sky-300/40 inline-block">
        Master Data Operasional • Google Maps Ready
      </span>
      <h1 class="font-headline-lg text-2xl md:text-[28px] !text-white font-extrabold tracking-tight mt-2">
        Manajemen Anggota &amp; Sesi Latihan
      </h1>
      <p class="font-body-md text-xs md:text-sm !text-white mt-1">
        Kelola roster UKM Futsal STMM, akun akses dashboard, serta jadwal sesi latihan langsung dengan pin lokasi Google Maps
      </p>
    </div>

    <?php if (is_admin_or_coach()): ?>
    <div class="flex flex-wrap items-center gap-space-sm shrink-0">
      <button type="button" onclick="openCreateSesiModal()" class="h-10 px-space-md bg-emerald-600 hover:bg-emerald-500 !text-white rounded-xl text-xs md:text-sm font-bold flex items-center gap-1.5 shadow-md transition-all">
        <span class="material-symbols-outlined text-[18px] !text-white">add_location_alt</span>
        <span>Buat Sesi (Pick Google Maps)</span>
      </button>
      <button type="button" onclick="openModalById('modal-create-anggota')" class="h-10 px-space-lg bg-blue-600 hover:bg-blue-500 !text-white rounded-xl text-xs md:text-sm font-bold flex items-center gap-1.5 shadow-md transition-all">
        <span class="material-symbols-outlined text-[18px] !text-white">person_add</span>
        <span>Tambah Anggota Baru</span>
      </button>
    </div>
    <?php endif; ?>
  </div>

  <!-- Section 1: Manajemen Sesi Latihan -->
  <section class="bg-[#0d2240] border border-sky-400/30 rounded-2xl shadow-xl overflow-hidden">
    <div class="p-space-lg bg-[#0b192c] !text-white border-b border-sky-400/25 flex flex-wrap items-center justify-between gap-space-sm">
      <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-xl bg-blue-600/40 border border-sky-400/40 !text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">stadium</span>
        </div>
        <div>
          <h2 class="font-headline-sm font-bold !text-white">Daftar Sesi Latihan &amp; Titik Google Maps</h2>
          <p class="text-xs !text-white/90">Total <?= count($sesiList) ?> sesi latihan terjadwal, aktif, dan selesai.</p>
        </div>
      </div>
      <span class="font-metric-mono text-xs px-3 py-1 rounded-full bg-blue-600/50 !text-white border border-sky-400/40 font-semibold">
        <?= count($sesiList) ?> Sesi Tercatat
      </span>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="bg-[#0e2444] border-b border-sky-400/30 font-label-caps text-[11px] !text-white uppercase">
            <th class="py-3 px-space-lg !text-white">Kode &amp; Judul Sesi</th>
            <th class="py-3 px-space-md !text-white">Tanggal &amp; Jam</th>
            <th class="py-3 px-space-md !text-white">Lapangan &amp; Google Maps</th>
            <th class="py-3 px-space-md !text-white">Kehadiran</th>
            <th class="py-3 px-space-md !text-white">Status</th>
            <th class="py-3 px-space-lg text-right !text-white">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-sky-400/15 bg-[#0a1930]">
          <?php foreach ($sesiList as $s):
              $stBadge = $s['status_sesi'] === 'Aktif'
                  ? 'bg-emerald-600 !text-white border border-emerald-400'
                  : ($s['status_sesi'] === 'Terjadwal'
                      ? 'bg-sky-600 !text-white border border-sky-400'
                      : 'bg-indigo-600 !text-white border border-indigo-400');
              $sesiLat = number_format((float)($s['latitude'] ?? GOR_LAT), 6, '.', '');
              $sesiLng = number_format((float)($s['longitude'] ?? GOR_LNG), 6, '.', '');
              $gmapsUrl = 'https://www.google.com/maps?q=' . $sesiLat . ',' . $sesiLng;
          ?>
          <tr class="hover:bg-[#11294d] transition-colors">
            <td class="py-3 px-space-lg">
              <div class="font-bold !text-white"><?= e($s['kode_sesi']) ?></div>
              <div class="!text-white/90 font-medium"><?= e($s['judul_sesi']) ?></div>
            </td>
            <td class="py-3 px-space-md font-metric-mono">
              <div class="!text-white font-semibold"><?= e(format_tanggal_id($s['tanggal'])) ?></div>
              <div class="!text-white/90"><?= e(substr($s['jam_mulai'], 0, 5)) ?>–<?= e(substr($s['jam_selesai'], 0, 5)) ?> WIB</div>
            </td>
            <td class="py-3 px-space-md">
              <div class="font-semibold !text-white"><?= e($s['nama_lapangan']) ?></div>
              <div class="flex flex-wrap items-center gap-1.5 mt-1">
                <span class="font-metric-mono text-[11px] px-2 py-0.5 rounded bg-emerald-600/80 !text-white border border-emerald-400/50 font-semibold">
                  Radius ≤ <?= (int)$s['radius_toleransi_meter'] ?>m
                </span>
                <a href="<?= e($gmapsUrl) ?>" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center gap-1 font-metric-mono text-[11px] px-2 py-0.5 rounded bg-blue-600 hover:bg-blue-500 !text-white border border-sky-400/40 font-semibold transition-colors">
                  <span class="material-symbols-outlined text-[13px] !text-white">map</span>
                  <span>Google Maps ↗</span>
                </a>
              </div>
            </td>
            <td class="py-3 px-space-md">
              <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600/60 border border-sky-400/35 !text-white font-metric-mono font-bold">
                <?= (int)$s['jml_hadir'] ?> Hadir
              </span>
            </td>
            <td class="py-3 px-space-md">
              <span class="px-2.5 py-1 rounded-full font-label-caps text-[10px] font-bold uppercase <?= $stBadge ?>">
                <?= e($s['status_sesi']) ?>
              </span>
            </td>
            <td class="py-3 px-space-lg text-right">
              <div class="inline-flex items-center gap-1.5">
                <a href="index.php?sesi=<?= urlencode($s['id_sesi']) ?>"
                   class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 !text-white border border-sky-400/40 font-metric-mono text-[11px] font-semibold transition-colors">
                  Buka Monitor
                </a>
                <?php if (is_admin_or_coach()): ?>
                  <?php if ($s['status_sesi'] !== 'Aktif'): ?>
                  <form method="post" action="actions/presensi_action.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_sesi_status" />
                    <input type="hidden" name="id_sesi" value="<?= e($s['id_sesi']) ?>" />
                    <input type="hidden" name="status_sesi" value="Aktif" />
                    <input type="hidden" name="redirect_to" value="../anggota.php" />
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 !text-white font-metric-mono text-[11px] font-semibold transition-colors">Aktifkan</button>
                  </form>
                  <?php else: ?>
                  <form method="post" action="actions/presensi_action.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_sesi_status" />
                    <input type="hidden" name="id_sesi" value="<?= e($s['id_sesi']) ?>" />
                    <input type="hidden" name="status_sesi" value="Selesai" />
                    <input type="hidden" name="redirect_to" value="../anggota.php" />
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 !text-white font-metric-mono text-[11px] font-semibold transition-colors">Selesaikan</button>
                  </form>
                  <?php endif; ?>
                  <button type="button"
                          onclick="openDeleteModal({ actionUrl: 'actions/presensi_action.php', actionName: 'delete_sesi', id: '<?= e($s['id_sesi']) ?>', title: 'Hapus Sesi Latihan', desc: 'Hapus sesi <?= e($s['judul_sesi']) ?> beserta seluruh catatan presensinya?' })"
                          class="p-1.5 rounded-lg bg-rose-600/80 hover:bg-rose-500 !text-white transition-colors" title="Hapus Sesi">
                    <span class="material-symbols-outlined text-[16px]">delete</span>
                  </button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Section 2: Roster Anggota UKM -->
  <section class="bg-[#0d2240] border border-sky-400/30 rounded-2xl shadow-xl overflow-hidden">
    <div class="p-space-lg bg-[#0b192c] !text-white border-b border-sky-400/25 flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
      <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-xl bg-emerald-600/40 border border-emerald-400/40 !text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">groups</span>
        </div>
        <div>
          <h2 class="font-headline-sm font-bold !text-white">Daftar Anggota &amp; Pengurus UKM Futsal MMTC</h2>
          <p class="text-xs !text-white/90">Total <?= count($anggotaList) ?> personel terdaftar pada database.</p>
        </div>
      </div>
      <input id="search-anggota" type="text" placeholder="Cari nama, NIM, Telegram..."
             class="h-9 px-3 bg-[#132c52] !text-white rounded-lg text-xs w-full sm:w-64 border border-sky-400/40 focus:outline-none focus:ring-2 focus:ring-sky-400" />
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="bg-[#0e2444] border-b border-sky-400/30 font-label-caps text-[11px] !text-white uppercase">
            <th class="py-3 px-space-lg !text-white">Nama &amp; NIM</th>
            <th class="py-3 px-space-md !text-white">Telegram ID / Username</th>
            <th class="py-3 px-space-md !text-white">Prodi &amp; Sem</th>
            <th class="py-3 px-space-md !text-white">Posisi</th>
            <th class="py-3 px-space-md !text-white">Role Sistem</th>
            <?php if (is_admin_or_coach()): ?><th class="py-3 px-space-lg text-right !text-white">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody id="anggota-tbody" class="divide-y divide-sky-400/15 bg-[#0a1930]">
          <?php foreach ($anggotaList as $ag):
              $roleStyles = [
                  'Admin_Pengurus' => ['avatar' => 'bg-blue-600', 'badge' => 'bg-blue-600 border border-blue-400'],
                  'Pelatih'        => ['avatar' => 'bg-amber-600', 'badge' => 'bg-amber-600 border border-amber-400'],
                  'Anggota_Inti'   => ['avatar' => 'bg-emerald-600', 'badge' => 'bg-emerald-600 border border-emerald-400'],
                  'Anggota_Umum'   => ['avatar' => 'bg-indigo-600', 'badge' => 'bg-indigo-600 border border-indigo-400'],
              ];
              $rs = $roleStyles[$ag['role']] ?? $roleStyles['Anggota_Umum'];
              $fotoUrl = '';
              if (!empty($ag['foto_profil']) && is_file(__DIR__ . '/uploads/profil/' . basename((string)$ag['foto_profil']))) {
                  $fotoUrl = 'uploads/profil/' . basename((string)$ag['foto_profil']);
              }
          ?>
          <tr class="hover:bg-[#11294d] transition-colors">
            <td class="py-3 px-space-lg">
              <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-full <?= $rs['avatar'] ?> ring-2 ring-sky-400/50 !text-white font-bold flex items-center justify-center text-[11px] shrink-0 shadow-sm overflow-hidden">
                  <?php if ($fotoUrl !== ''): ?>
                    <img src="<?= e($fotoUrl) ?>" alt="<?= e($ag['nama_lengkap']) ?>" class="w-full h-full object-cover" />
                  <?php else: ?>
                    <?= e(initials($ag['nama_lengkap'])) ?>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="font-bold !text-white">
                    <?= e($ag['nama_lengkap']) ?>
                    <?php if ($ag['is_kapten']): ?><span class="ml-1 px-1.5 py-0.5 bg-amber-500 !text-white rounded text-[9px] font-extrabold">KAPTEN</span><?php endif; ?>
                  </div>
                  <div class="font-metric-mono !text-white/90 font-medium">NIM <?= e($ag['nim']) ?></div>
                </div>
              </div>
            </td>
            <td class="py-3 px-space-md font-metric-mono">
              <div class="!text-white font-semibold"><?= e($ag['username_telegram']) ?></div>
              <div class="text-[10px] !text-white/85">ID: <?= (int)$ag['telegram_user_id'] ?><?= $ag['web_username'] ? ' • Login: ' . e($ag['web_username']) : '' ?></div>
            </td>
            <td class="py-3 px-space-md">
              <div class="font-medium !text-white"><?= e($ag['prodi']) ?></div>
              <div class="!text-white/85 font-medium">Semester <?= (int)$ag['semester'] ?></div>
            </td>
            <td class="py-3 px-space-md">
              <span class="px-2 py-0.5 rounded bg-sky-600/60 !text-white border border-sky-400/40 font-semibold"><?= e($ag['posisi']) ?></span>
            </td>
            <td class="py-3 px-space-md">
              <span class="px-2.5 py-0.5 rounded-full font-label-caps text-[10px] uppercase font-bold !text-white <?= $rs['badge'] ?>"><?= e($ag['role']) ?></span>
            </td>
            <?php if (is_admin_or_coach()): ?>
            <td class="py-3 px-space-lg text-right">
              <div class="inline-flex items-center gap-1">
                <button type="button"
                        onclick='openEditAnggotaModal(<?= htmlspecialchars(json_encode($ag), ENT_QUOTES, "UTF-8") ?>)'
                        class="p-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 !text-white transition-colors" title="Edit Anggota">
                  <span class="material-symbols-outlined text-[17px]">edit</span>
                </button>
                <button type="button"
                        onclick="openDeleteModal({ actionUrl: 'actions/anggota_action.php', id: '<?= (int)$ag['telegram_user_id'] ?>', title: 'Hapus Anggota', desc: 'Hapus <?= e($ag['nama_lengkap']) ?> beserta histori jadwal kuliah & presensinya?' })"
                        class="p-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 !text-white transition-colors" title="Hapus Anggota">
                  <span class="material-symbols-outlined text-[17px]">delete</span>
                </button>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Tambah Anggota -->
  <div id="modal-create-anggota" class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-sm hidden items-center justify-center p-space-md">
    <div class="bg-[#0d2240] border border-sky-400/35 rounded-2xl max-w-lg w-full p-space-lg shadow-2xl flex flex-col gap-space-md max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-sky-400/25 pb-2">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined !text-white">person_add</span>
          <h4 class="font-headline-sm font-bold !text-white">Tambah Anggota UKM Futsal STMM</h4>
        </div>
        <button type="button" onclick="closeModalById('modal-create-anggota')" class="!text-white hover:opacity-80"><span class="material-symbols-outlined">close</span></button>
      </div>
      <form method="post" action="actions/anggota_action.php" enctype="multipart/form-data" class="flex flex-col gap-space-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_anggota" />
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Telegram User ID</label>
            <input name="telegram_user_id" type="number" required placeholder="1001099" class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Username Telegram</label>
            <input name="username_telegram" type="text" required placeholder="@nama_user" class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Nama Lengkap</label>
            <input name="nama_lengkap" type="text" required class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">NIM</label>
            <input name="nim" type="text" required class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
          </div>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <div class="col-span-2">
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Program Studi</label>
            <select name="prodi" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white focus:outline-none focus:ring-2 focus:ring-sky-400">
              <option value="Animasi">Animasi</option>
              <option value="Manajemen Informasi Komunikasi">Manajemen Informasi Komunikasi</option>
              <option value="Manajemen Produksi Siaran">Manajemen Produksi Siaran</option>
              <option value="Manajemen Teknik Studio Produksi">Manajemen Teknik Studio Produksi</option>
              <option value="Desain Teknologi Permainan">Desain Teknologi Permainan</option>
              <option value="Manajemen Produksi Berita">Manajemen Produksi Berita</option>
              <option value="Alumni STMM / MMTC">Alumni STMM / MMTC (Sudah Lulus)</option>
              <option value="Eksternal / Umum">Eksternal / Umum (Non-STMM)</option>
            </select>
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Semester</label>
            <input name="semester" type="number" min="1" max="14" value="3" class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Posisi</label>
            <select name="posisi" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400">
              <option value="Flank">Flank</option>
              <option value="Anchor">Anchor</option>
              <option value="Pivot">Pivot</option>
              <option value="Kiper">Kiper</option>
              <option value="Pelatih">Pelatih</option>
            </select>
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Role</label>
            <select name="role" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white focus:outline-none focus:ring-2 focus:ring-sky-400">
              <option value="Anggota_Umum">Anggota_Umum</option>
              <option value="Anggota_Inti">Anggota_Inti</option>
              <option value="Admin_Pengurus">Admin_Pengurus</option>
              <option value="Pelatih">Pelatih</option>
            </select>
          </div>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Foto Profil (JPG/PNG/WEBP, Tampil di Maps GPS)</label>
          <input name="foto_profil" type="file" accept=".jpg,.jpeg,.png,.webp" class="w-full p-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white" />
        </div>
        <label class="flex items-center gap-2 text-xs !text-white">
          <input type="checkbox" name="is_kapten" value="1" class="rounded text-blue-500" />
          <span>Tandai sebagai Kapten Tim</span>
        </label>

        <div class="bg-[#132c52] border border-sky-400/30 p-3 rounded-xl flex flex-col gap-2">
          <label class="flex items-center gap-2 text-xs font-semibold !text-white">
            <input type="checkbox" name="create_login" value="1" class="rounded text-blue-500" />
            <span>Sekaligus buat akun login Web Dashboard</span>
          </label>
          <div class="grid grid-cols-2 gap-2">
            <input name="login_username" type="text" placeholder="Username login web" class="h-9 px-2.5 bg-[#0b192c] border border-sky-400/35 rounded-lg text-xs !text-white" />
            <input name="login_password" type="text" value="anggota123" placeholder="Password default" class="h-9 px-2.5 bg-[#0b192c] border border-sky-400/35 rounded-lg text-xs !text-white" />
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="closeModalById('modal-create-anggota')" class="h-10 px-4 bg-[#132c52] hover:bg-[#1a3a6b] border border-sky-400/35 !text-white rounded-lg text-xs font-semibold">Batal</button>
          <button type="submit" class="h-10 px-4 bg-blue-600 hover:bg-blue-500 !text-white rounded-lg text-xs font-semibold shadow-sm">Simpan Anggota</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Edit Anggota -->
  <div id="modal-edit-anggota" class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-sm hidden items-center justify-center p-space-md">
    <div class="bg-[#0d2240] border border-sky-400/35 rounded-2xl max-w-lg w-full p-space-lg shadow-2xl flex flex-col gap-space-md max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-sky-400/25 pb-2">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined !text-white">edit_square</span>
          <h4 class="font-headline-sm font-bold !text-white">Edit Data Anggota</h4>
        </div>
        <button type="button" onclick="closeModalById('modal-edit-anggota')" class="!text-white hover:opacity-80"><span class="material-symbols-outlined">close</span></button>
      </div>
      <form method="post" action="actions/anggota_action.php" enctype="multipart/form-data" class="flex flex-col gap-space-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_anggota" />
        <input type="hidden" name="telegram_user_id" id="ea-tgid" />
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Nama Lengkap</label>
            <input name="nama_lengkap" id="ea-nama" type="text" required class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white" />
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">NIM</label>
            <input name="nim" id="ea-nim" type="text" required class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Username Telegram</label>
            <input name="username_telegram" id="ea-tguser" type="text" required class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white" />
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Semester</label>
            <input name="semester" id="ea-sem" type="number" min="1" max="14" class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-sm !text-white" />
          </div>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Program Studi</label>
            <select name="prodi" id="ea-prodi" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white">
              <option value="Animasi">Animasi</option>
              <option value="Manajemen Informasi Komunikasi">Manajemen Informasi Komunikasi</option>
              <option value="Manajemen Produksi Siaran">Manajemen Produksi Siaran</option>
              <option value="Manajemen Teknik Studio Produksi">Manajemen Teknik Studio Produksi</option>
              <option value="Desain Teknologi Permainan">Desain Teknologi Permainan</option>
              <option value="Manajemen Produksi Berita">Manajemen Produksi Berita</option>
              <option value="Alumni STMM">Alumni STMM (Sudah Lulus)</option>
              <option value="Eksternal/Umum">Eksternal/Umum (Non-STMM)</option>
            </select>
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Posisi</label>
            <select name="posisi" id="ea-pos" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white">
              <option value="Flank">Flank</option>
              <option value="Anchor">Anchor</option>
              <option value="Pivot">Pivot</option>
              <option value="Kiper">Kiper</option>
              <option value="Pelatih">Pelatih</option>
            </select>
          </div>
          <div>
            <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Role</label>
            <select name="role" id="ea-role" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white">
              <option value="Anggota_Umum">Anggota_Umum</option>
              <option value="Anggota_Inti">Anggota_Inti</option>
              <option value="Admin_Pengurus">Admin_Pengurus</option>
              <option value="Pelatih">Pelatih</option>
            </select>
          </div>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase !text-white block mb-1">Ganti Foto Profil (Opsional, Tampil di Maps GPS)</label>
          <input name="foto_profil" type="file" accept=".jpg,.jpeg,.png,.webp" class="w-full p-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white" />
        </div>
        <label class="flex items-center gap-2 text-xs !text-white">
          <input type="checkbox" name="is_kapten" id="ea-kapten" value="1" class="rounded text-blue-500" />
          <span>Kapten Tim</span>
        </label>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="closeModalById('modal-edit-anggota')" class="h-10 px-4 bg-[#132c52] hover:bg-[#1a3a6b] border border-sky-400/35 !text-white rounded-lg text-xs font-semibold">Batal</button>
          <button type="submit" class="h-10 px-4 bg-blue-600 hover:bg-blue-500 !text-white rounded-lg text-xs font-semibold shadow-sm">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Buat Sesi Latihan Baru (Dengan Picker Google Maps Langsung) -->
  <div id="modal-create-sesi" class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-sm hidden items-center justify-center p-space-md">
    <div class="bg-[#0d2240] border border-sky-400/35 rounded-2xl max-w-2xl w-full p-space-lg shadow-2xl flex flex-col gap-space-md max-h-[92vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-sky-400/25 pb-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-emerald-600/40 border border-emerald-400/40 !text-white flex items-center justify-center">
            <span class="material-symbols-outlined text-[20px]">add_location_alt</span>
          </div>
          <div>
            <h4 class="font-headline-sm font-bold !text-white">Buat Sesi Latihan &amp; Pick Lokasi di Google Maps</h4>
            <p class="text-[11px] !text-white/90">Klik langsung di peta Google Maps, geser pin, atau tempel URL Google Maps</p>
          </div>
        </div>
        <button type="button" onclick="closeModalById('modal-create-sesi')" class="!text-white hover:opacity-80"><span class="material-symbols-outlined">close</span></button>
      </div>

      <form method="post" action="actions/presensi_action.php" class="flex flex-col gap-space-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_sesi" />
        <input type="hidden" name="redirect_to" value="../anggota.php" />

        <div class="grid grid-cols-3 gap-2">
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Kode Sesi</label>
            <input name="kode_sesi" type="text" required placeholder="#26 Taktikal" class="w-full h-10 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white" />
          </div>
          <div class="col-span-2">
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Judul Sesi</label>
            <input name="judul_sesi" type="text" required placeholder="Latihan Rutin #26 - Persiapan Turnamen" class="w-full h-10 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white" />
          </div>
        </div>

        <div class="grid grid-cols-3 gap-2">
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Tanggal</label>
            <input name="tanggal" type="date" required value="<?= date('Y-m-d') ?>" class="w-full h-10 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white" />
          </div>
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Mulai</label>
            <input type="hidden" name="jam_mulai" id="val-jam-mulai" value="18:30" />
            <div class="flex items-center justify-center gap-1 bg-[#132c52] border border-sky-400/35 rounded-lg px-2 h-10">
              <select id="sel-jam-mulai" onchange="syncWaktu()" aria-label="Jam Mulai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold !text-white text-center cursor-pointer focus:outline-none">
                <?php for ($h = 0; $h < 24; $h++): $hh = sprintf('%02d', $h); ?>
                  <option value="<?= $hh ?>" <?= $hh === '18' ? 'selected' : '' ?>><?= $hh ?></option>
                <?php endfor; ?>
              </select>
              <span class="font-metric-mono font-bold text-xs !text-white">:</span>
              <select id="sel-menit-mulai" onchange="syncWaktu()" aria-label="Menit Mulai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold !text-white text-center cursor-pointer focus:outline-none">
                <?php for ($m = 0; $m < 60; $m++): $mm = sprintf('%02d', $m); ?>
                  <option value="<?= $mm ?>" <?= $mm === '30' ? 'selected' : '' ?>><?= $mm ?></option>
                <?php endfor; ?>
              </select>
              <span class="text-[10px] font-metric-mono font-bold !text-white ml-0.5">WIB</span>
            </div>
          </div>
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Selesai</label>
            <input type="hidden" name="jam_selesai" id="val-jam-selesai" value="21:00" />
            <div class="flex items-center justify-center gap-1 bg-[#132c52] border border-sky-400/35 rounded-lg px-2 h-10">
              <select id="sel-jam-selesai" onchange="syncWaktu()" aria-label="Jam Selesai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold !text-white text-center cursor-pointer focus:outline-none">
                <?php for ($h = 0; $h < 24; $h++): $hh = sprintf('%02d', $h); ?>
                  <option value="<?= $hh ?>" <?= $hh === '21' ? 'selected' : '' ?>><?= $hh ?></option>
                <?php endfor; ?>
              </select>
              <span class="font-metric-mono font-bold text-xs !text-white">:</span>
              <select id="sel-menit-selesai" onchange="syncWaktu()" aria-label="Menit Selesai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold !text-white text-center cursor-pointer focus:outline-none">
                <?php for ($m = 0; $m < 60; $m++): $mm = sprintf('%02d', $m); ?>
                  <option value="<?= $mm ?>" <?= $mm === '00' ? 'selected' : '' ?>><?= $mm ?></option>
                <?php endfor; ?>
              </select>
              <span class="text-[10px] font-metric-mono font-bold !text-white ml-0.5">WIB</span>
            </div>
          </div>
        </div>

        <!-- Lokasi Lapangan + Google Maps Picker -->
        <div class="bg-[#0b192c] border border-sky-400/30 rounded-xl p-3 flex flex-col gap-2.5">
          <div class="grid grid-cols-3 gap-2">
            <div class="col-span-2 relative">
              <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Nama Lapangan / Cari Lokasi</label>
              <input id="input-nama-lapangan" name="nama_lapangan" type="text" required autocomplete="off"
                     value="<?= e(GOR_NAME) ?>"
                     placeholder="Ketik nama lapangan (misal: AYWS Futsal, GOR MMTC)..."
                     oninput="cariLokasiOtomatis(this.value)"
                     class="w-full h-10 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white focus:outline-none focus:ring-2 focus:ring-sky-400" />
              <div id="daftar-saran-lokasi" class="hidden absolute left-0 right-0 top-full mt-1 bg-[#0b192c] border border-sky-400/40 rounded-lg shadow-xl z-[1100] max-h-44 overflow-y-auto text-xs"></div>
            </div>
            <div>
              <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Radius (meter)</label>
              <input id="input-radius-sesi" name="radius_toleransi_meter" type="number" min="20" max="2000" value="<?= GOR_RADIUS_DEFAULT ?>"
                     oninput="updateRadiusCircle()"
                     class="w-full h-10 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs font-metric-mono font-bold !text-white" />
            </div>
          </div>

          <!-- Bar Paste Link Google Maps & Preset Cepat -->
          <div class="flex flex-wrap items-center gap-1.5">
            <input id="input-gmaps-link" type="text"
                   placeholder="Tempel link Google Maps / koordinat (misal: -7.771249, 110.368021)..."
                   oninput="parseGoogleMapsInput(this.value)"
                   class="flex-1 min-w-[200px] h-9 px-3 bg-[#132c52] border border-sky-400/35 rounded-lg text-[11px] font-metric-mono !text-white" />
            <button type="button" onclick="ambilLokasiSayaSesi()"
                    class="h-9 px-2.5 bg-emerald-600 hover:bg-emerald-500 !text-white rounded-lg text-[11px] font-semibold flex items-center gap-1">
              <span class="material-symbols-outlined text-[15px]">my_location</span>
              <span>Lokasi Saya</span>
            </button>
            <a id="btn-buka-gmaps-sesi" href="https://www.google.com/maps?q=<?= e(GOR_LAT) ?>,<?= e(GOR_LNG) ?>" target="_blank" rel="noopener noreferrer"
               class="h-9 px-2.5 bg-blue-600 hover:bg-blue-500 !text-white rounded-lg text-[11px] font-semibold flex items-center gap-1">
              <span class="material-symbols-outlined text-[15px]">open_in_new</span>
              <span>Buka Google Maps</span>
            </a>
          </div>

          <!-- Preset Venue Cepat -->
          <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
            <span class="font-label-caps !text-white uppercase">Preset Cepat:</span>
            <button type="button" onclick="pilihSaranLokasi('AYWS Futsal & Sports Center', -7.795397, 110.329550)" class="px-2 py-1 rounded bg-[#132c52] hover:bg-blue-600 !text-white border border-sky-400/35 font-semibold">AYWS Futsal</button>
            <button type="button" onclick="pilihSaranLokasi('GOR Sasana Krida MMTC', -7.771249, 110.368021)" class="px-2 py-1 rounded bg-[#132c52] hover:bg-blue-600 !text-white border border-sky-400/35 font-semibold">GOR MMTC</button>
            <button type="button" onclick="pilihSaranLokasi('Planet Futsal Yogyakarta', -7.763850, 110.379450)" class="px-2 py-1 rounded bg-[#132c52] hover:bg-blue-600 !text-white border border-sky-400/35 font-semibold">Planet Futsal</button>
            <button type="button" onclick="toggleSesiMapLayer()" id="btn-toggle-sesi-layer" class="ml-auto px-2 py-1 rounded bg-indigo-600 hover:bg-indigo-500 !text-white font-semibold">Mode Satelit</button>
          </div>

          <!-- Peta Picker Interaktif Google Maps -->
          <div class="relative w-full h-56 rounded-xl overflow-hidden border border-sky-400/40 bg-[#07101f]">
            <div id="sesi-gmap-picker" class="w-full h-full z-10"></div>
            <iframe id="sesi-gmap-fallback" class="hidden w-full h-full border-0" loading="lazy"
                    src="https://maps.google.com/maps?q=<?= e(GOR_LAT) ?>,<?= e(GOR_LNG) ?>&z=17&output=embed"></iframe>
          </div>

          <!-- Koordinat Terpilih -->
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="font-label-caps text-[10px] !text-white uppercase block mb-0.5">Latitude (Google Maps)</label>
              <input id="input-lat-lapangan" name="latitude" type="text" required value="<?= e(GOR_LAT) ?>"
                     onchange="syncMarkerFromInputs()"
                     class="w-full h-9 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg font-metric-mono text-xs !text-white" />
            </div>
            <div>
              <label class="font-label-caps text-[10px] !text-white uppercase block mb-0.5">Longitude (Google Maps)</label>
              <input id="input-lng-lapangan" name="longitude" type="text" required value="<?= e(GOR_LNG) ?>"
                     onchange="syncMarkerFromInputs()"
                     class="w-full h-9 px-2.5 bg-[#132c52] border border-sky-400/35 rounded-lg font-metric-mono text-xs !text-white" />
            </div>
          </div>
          <p id="status-koordinat-terpilih" class="text-[11px] font-metric-mono font-semibold !text-white">
            ✓ Pin aktif: <?= e(GOR_LAT) ?>, <?= e(GOR_LNG) ?> (Klik peta atau geser marker untuk memindahkan titik)
          </p>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Status Awal</label>
            <select name="status_sesi" class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white">
              <option value="Terjadwal">Terjadwal</option>
              <option value="Aktif">Aktif (Langsung Buka Presensi)</option>
            </select>
          </div>
          <div>
            <label class="font-label-caps text-[10px] !text-white uppercase block mb-1">Pelatih</label>
            <select name="pelatih_nama" required class="w-full h-10 px-2 bg-[#132c52] border border-sky-400/35 rounded-lg text-xs !text-white">
              <option value="Tidak Ada Pelatih">Tidak Ada Pelatih</option>
              <option value="Semua Pelatih">Semua Pelatih</option>
              <?php foreach ($coachList as $c): ?>
                <option value="<?= e($c['nama_lengkap']) ?>">
                  <?= e($c['nama_lengkap']) ?><?= !empty($c['posisi']) ? ' (' . e($c['posisi']) . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="closeModalById('modal-create-sesi')" class="h-10 px-4 bg-[#132c52] hover:bg-[#1a3a6b] border border-sky-400/35 !text-white rounded-lg text-xs font-semibold">Batal</button>
          <button type="submit" class="h-10 px-5 bg-emerald-600 hover:bg-emerald-500 !text-white rounded-lg text-xs font-bold shadow-sm">Buat Sesi</button>
        </div>
      </form>
    </div>
  </div>

</div>

<script>
document.getElementById('search-anggota')?.addEventListener('input', (e) => {
  const q = e.target.value.toLowerCase();
  document.querySelectorAll('#anggota-tbody tr').forEach(tr => {
    tr.style.display = tr.innerText.toLowerCase().includes(q) ? '' : 'none';
  });
});

function openEditAnggotaModal(ag) {
  document.getElementById('ea-tgid').value = ag.telegram_user_id;
  document.getElementById('ea-nama').value = ag.nama_lengkap;
  document.getElementById('ea-nim').value = ag.nim;
  document.getElementById('ea-tguser').value = ag.username_telegram;
  document.getElementById('ea-sem').value = ag.semester;
  document.getElementById('ea-prodi').value = ag.prodi;
  document.getElementById('ea-pos').value = ag.posisi;
  document.getElementById('ea-role').value = ag.role;
  document.getElementById('ea-kapten').checked = parseInt(ag.is_kapten, 10) === 1;
  openModalById('modal-edit-anggota');
}

// ============================================================================
// GOOGLE MAPS PICKER UNTUK MODAL BUAT SESI LATIHAN
// ============================================================================
let sesiMap = null;
let sesiMarker = null;
let sesiRadiusCircle = null;
let sesiRoadLayer = null;
let sesiSatLayer = null;
let sesiIsSatellite = false;
let sesiUsingNativeGmaps = false;
let timerCariLokasi = null;

function initSesiMapPicker() {
  const mapEl = document.getElementById('sesi-gmap-picker');
  const fallbackEl = document.getElementById('sesi-gmap-fallback');
  const lat = parseFloat(document.getElementById('input-lat-lapangan').value) || <?= (float)GOR_LAT ?>;
  const lng = parseFloat(document.getElementById('input-lng-lapangan').value) || <?= (float)GOR_LNG ?>;
  const rad = parseInt(document.getElementById('input-radius-sesi').value, 10) || <?= (int)GOR_RADIUS_DEFAULT ?>;

  // Gunakan Native Google Maps JS API jika key valid & siap
  if (window.__gmapsApiReady && !window.__gmapsAuthFailed && window.google && window.google.maps) {
    if (!sesiUsingNativeGmaps || !sesiMap) {
      if (sesiMap && typeof sesiMap.remove === 'function') {
        sesiMap.remove();
      }
      mapEl.innerHTML = '';
      sesiUsingNativeGmaps = true;
      sesiMap = new google.maps.Map(mapEl, {
        center: { lat, lng },
        zoom: 17,
        mapTypeId: sesiIsSatellite ? 'hybrid' : 'roadmap',
        streetViewControl: false,
        mapTypeControl: false,
      });
      sesiMarker = new google.maps.Marker({
        position: { lat, lng },
        map: sesiMap,
        draggable: true,
      });
      sesiRadiusCircle = new google.maps.Circle({
        map: sesiMap,
        center: { lat, lng },
        radius: rad,
        strokeColor: '#10b981',
        strokeWeight: 2,
        fillColor: '#10b981',
        fillOpacity: 0.2,
      });
      sesiMap.addListener('click', (e) => updateSesiCoords(e.latLng.lat(), e.latLng.lng(), false));
      sesiMarker.addListener('dragend', () => {
        const p = sesiMarker.getPosition();
        updateSesiCoords(p.lat(), p.lng(), false);
      });
    } else {
      google.maps.event.trigger(sesiMap, 'resize');
      sesiMap.setCenter({ lat, lng });
    }
    return;
  }

  if (typeof L === 'undefined') {
    mapEl.classList.add('hidden');
    fallbackEl.classList.remove('hidden');
    fallbackEl.src = `https://maps.google.com/maps?q=${lat},${lng}&z=17&output=embed`;
    return;
  }

  if (!sesiMap || sesiUsingNativeGmaps) {
    mapEl.innerHTML = '';
    sesiUsingNativeGmaps = false;
    sesiMap = L.map('sesi-gmap-picker').setView([lat, lng], 17);
    sesiRoadLayer = L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
      maxZoom: 20,
      subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
      attribution: '&copy; Google Maps'
    }).addTo(sesiMap);

    sesiSatLayer = L.tileLayer('https://{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
      maxZoom: 20,
      subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
      attribution: '&copy; Google Satellite'
    });

    sesiMarker = L.marker([lat, lng], { draggable: true }).addTo(sesiMap);
    sesiRadiusCircle = L.circle([lat, lng], {
      radius: rad,
      color: '#10b981',
      fillColor: '#10b981',
      fillOpacity: 0.2,
      weight: 2
    }).addTo(sesiMap);

    sesiMap.on('click', (e) => {
      updateSesiCoords(e.latlng.lat, e.latlng.lng, false);
    });

    sesiMarker.on('dragend', () => {
      const pos = sesiMarker.getLatLng();
      updateSesiCoords(pos.lat, pos.lng, false);
    });
  }

  setTimeout(() => {
    if (sesiMap && typeof sesiMap.invalidateSize === 'function') {
      sesiMap.invalidateSize();
      sesiMap.setView([lat, lng], 17);
    }
  }, 150);
}

window.onGoogleMapsAuthFallback = function () {
  if (sesiUsingNativeGmaps) {
    sesiMap = null;
    sesiMarker = null;
    sesiRadiusCircle = null;
    sesiUsingNativeGmaps = false;
    const modal = document.getElementById('modal-create-sesi');
    if (modal && !modal.classList.contains('hidden')) {
      initSesiMapPicker();
    }
  }
};

function openCreateSesiModal() {
  openModalById('modal-create-sesi');
  initSesiMapPicker();
}

function toggleSesiMapLayer() {
  const btn = document.getElementById('btn-toggle-sesi-layer');
  if (sesiUsingNativeGmaps && sesiMap) {
    sesiIsSatellite = !sesiIsSatellite;
    sesiMap.setMapTypeId(sesiIsSatellite ? 'hybrid' : 'roadmap');
    btn.textContent = sesiIsSatellite ? 'Mode Peta Jalan' : 'Mode Satelit';
    return;
  }
  if (!sesiMap || !sesiRoadLayer || !sesiSatLayer) return;
  if (sesiIsSatellite) {
    sesiMap.removeLayer(sesiSatLayer);
    sesiRoadLayer.addTo(sesiMap);
    btn.textContent = 'Mode Satelit';
  } else {
    sesiMap.removeLayer(sesiRoadLayer);
    sesiSatLayer.addTo(sesiMap);
    btn.textContent = 'Mode Peta Jalan';
  }
  sesiIsSatellite = !sesiIsSatellite;
}

function updateSesiCoords(lat, lng, centerMap = true) {
  const latFixed = parseFloat(lat).toFixed(6);
  const lngFixed = parseFloat(lng).toFixed(6);

  document.getElementById('input-lat-lapangan').value = latFixed;
  document.getElementById('input-lng-lapangan').value = lngFixed;

  const gLink = document.getElementById('btn-buka-gmaps-sesi');
  if (gLink) gLink.href = `https://www.google.com/maps?q=${latFixed},${lngFixed}`;

  const statusEl = document.getElementById('status-koordinat-terpilih');
  if (statusEl) {
    statusEl.textContent = `✓ Pin Google Maps terpilih (${latFixed}, ${lngFixed})`;
    statusEl.classList.remove('hidden');
  }

  if (sesiUsingNativeGmaps && sesiMap && sesiMarker && sesiRadiusCircle) {
    const pos = { lat: parseFloat(latFixed), lng: parseFloat(lngFixed) };
    sesiMarker.setPosition(pos);
    sesiRadiusCircle.setCenter(pos);
    if (centerMap) sesiMap.setCenter(pos);
  } else if (sesiMap && sesiMarker && sesiRadiusCircle) {
    const ll = [parseFloat(latFixed), parseFloat(lngFixed)];
    sesiMarker.setLatLng(ll);
    sesiRadiusCircle.setLatLng(ll);
    if (centerMap) sesiMap.setView(ll, 17);
  } else {
    const fallbackEl = document.getElementById('sesi-gmap-fallback');
    if (fallbackEl && !fallbackEl.classList.contains('hidden')) {
      fallbackEl.src = `https://maps.google.com/maps?q=${latFixed},${lngFixed}&z=17&output=embed`;
    }
  }
}

function updateRadiusCircle() {
  const rad = Math.max(20, parseInt(document.getElementById('input-radius-sesi').value, 10) || 100);
  if (sesiRadiusCircle) {
    sesiRadiusCircle.setRadius(rad);
  }
}

function syncMarkerFromInputs() {
  const lat = parseFloat(document.getElementById('input-lat-lapangan').value);
  const lng = parseFloat(document.getElementById('input-lng-lapangan').value);
  if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
    updateSesiCoords(lat, lng, true);
  }
}

function parseGoogleMapsInput(raw) {
  const text = (raw || '').trim();
  if (!text) return;

  const patterns = [
    /@(-?\d+\.\d+),(-?\d+\.\d+)/,
    /[?&](?:q|ll|query)=(-?\d+\.\d+)(?:,|%2C|\s)+(-?\d+\.\d+)/i,
    /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
    /(-?\d+\.\d+)\s*,\s*(-?\d+\.\d+)/
  ];
  for (const re of patterns) {
    const m = text.match(re);
    if (m) {
      updateSesiCoords(m[1], m[2], true);
      showToast('Koordinat Google Maps Terdeteksi', `${parseFloat(m[1]).toFixed(6)}, ${parseFloat(m[2]).toFixed(6)}`);
      return;
    }
  }
}

function ambilLokasiSayaSesi() {
  if (!navigator.geolocation) {
    showToast('GPS Tidak Didukung', 'Browser tidak mendukung Geolocation API.', 'error');
    return;
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      updateSesiCoords(pos.coords.latitude, pos.coords.longitude, true);
      showToast('Lokasi Ditemukan', 'Pin dipindahkan ke posisi GPS Anda saat ini.');
    },
    () => showToast('Gagal Akses GPS', 'Izinkan akses lokasi pada browser Anda.', 'warning'),
    { enableHighAccuracy: true }
  );
}

function cariLokasiOtomatis(kataKunci) {
  const kotakSaran = document.getElementById('daftar-saran-lokasi');
  clearTimeout(timerCariLokasi);

  if (kataKunci.trim().length < 3) {
    kotakSaran.classList.add('hidden');
    return;
  }

  timerCariLokasi = setTimeout(async () => {
    kotakSaran.innerHTML = '<div class="p-2.5 text-xs !text-white">⏳ Mencari lokasi Google Maps...</div>';
    kotakSaran.classList.remove('hidden');

    try {
      const url = `actions/maps_proxy.php?q=${encodeURIComponent(kataKunci)}`;
      const res = await fetch(url);
      const json = await res.json();
      const items = json.results || [];

      if (items.length === 0) {
        kotakSaran.innerHTML = '<div class="p-2.5 text-xs !text-white">Lokasi tidak ditemukan. Klik langsung di peta atau tempel URL Google Maps.</div>';
        return;
      }

      kotakSaran.innerHTML = items.map(item => {
        const namaUtama = item.name || item.display_name.split(',')[0];
        return `
          <button type="button"
                  onclick="pilihSaranLokasi('${namaUtama.replace(/'/g, "\\'")}', '${item.lat}', '${item.lng}')"
                  class="w-full text-left p-2.5 hover:bg-blue-600/40 transition flex items-start gap-2 border-b border-sky-400/20 last:border-0 !text-white">
            <span class="material-symbols-outlined text-emerald-400 text-[18px] mt-0.5">location_on</span>
            <div class="min-w-0">
              <div class="text-xs font-bold !text-white truncate">${namaUtama}</div>
              <div class="text-[11px] !text-white/80 truncate">${item.display_name}</div>
            </div>
          </button>
        `;
      }).join('');
    } catch (e) {
      kotakSaran.innerHTML = '<div class="p-2.5 text-xs !text-white">Gagal memuat saran. Gunakan klik langsung pada peta.</div>';
    }
  }, 400);
}

function pilihSaranLokasi(nama, lat, lng) {
  document.getElementById('input-nama-lapangan').value = nama;
  document.getElementById('daftar-saran-lokasi').classList.add('hidden');
  updateSesiCoords(lat, lng, true);
}

function syncWaktu() {
  document.getElementById('val-jam-mulai').value =
    document.getElementById('sel-jam-mulai').value + ':' + document.getElementById('sel-menit-mulai').value;
  document.getElementById('val-jam-selesai').value =
    document.getElementById('sel-jam-selesai').value + ':' + document.getElementById('sel-menit-selesai').value;
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
