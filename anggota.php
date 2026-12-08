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
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/includes/header.php';
?>

<div class="flex flex-col md:flex-row md:items-end justify-between gap-space-md">
  <div>
    <span class="font-label-caps text-label-caps uppercase px-space-sm py-0.5 rounded-full bg-primary-fixed text-on-primary-fixed-variant">
      Master Data Operasional
    </span>
    <h1 class="font-headline-lg text-headline-lg text-on-surface mt-1">Manajemen Anggota &amp; Sesi Latihan</h1>
    <p class="font-body-md text-body-md text-on-surface-variant">Kelola roster UKM Futsal STMM, akun akses dashboard, serta jadwal sesi latihan</p>
  </div>

  <?php if (is_admin_or_coach()): ?>
  <div class="flex flex-wrap items-center gap-space-sm">
    <button type="button" onclick="openModalById('modal-create-sesi')" class="h-10 px-space-md bg-surface-container-high hover:bg-surface-container-highest text-on-surface rounded-lg text-xs md:text-sm font-semibold flex items-center gap-1">
      <span class="material-symbols-outlined text-[18px]">event_available</span>
      <span>Buat Sesi Latihan</span>
    </button>
    <button type="button" onclick="openModalById('modal-create-anggota')" class="h-10 px-space-lg bg-primary hover:bg-primary-container text-on-primary rounded-lg text-xs md:text-sm font-semibold flex items-center gap-1 shadow-sm">
      <span class="material-symbols-outlined text-[18px]">person_add</span>
      <span>Tambah Anggota Baru</span>
    </button>
  </div>
  <?php endif; ?>
</div>

<!-- Section 1: Manajemen Sesi Latihan -->
<section class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden">
  <div class="p-space-lg bg-surface-container-low/50 flex items-center justify-between">
    <div>
      <h2 class="font-headline-sm font-bold text-on-surface">Daftar Sesi Latihan GOR STMM</h2>
      <p class="text-xs text-on-surface-variant">Total <?= count($sesiList) ?> sesi latihan terjadwal, aktif, dan selesai.</p>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse text-xs">
      <thead>
        <tr class="bg-surface-container font-label-caps text-[11px] text-on-surface-variant uppercase">
          <th class="py-3 px-space-lg">Kode &amp; Judul Sesi</th>
          <th class="py-3 px-space-md">Tanggal &amp; Jam</th>
          <th class="py-3 px-space-md">Lapangan &amp; Radius</th>
          <th class="py-3 px-space-md">Kehadiran</th>
          <th class="py-3 px-space-md">Status</th>
          <th class="py-3 px-space-lg text-right">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-surface-container-low">
        <?php foreach ($sesiList as $s):
            $stBadge = $s['status_sesi'] === 'Aktif'
                ? 'bg-primary-fixed text-on-primary-fixed-variant'
                : ($s['status_sesi'] === 'Terjadwal' ? 'bg-secondary-fixed text-on-secondary-fixed-variant' : 'bg-surface-container-high text-on-surface-variant');
        ?>
        <tr class="hover:bg-surface-container-low/50">
          <td class="py-3 px-space-lg">
            <div class="font-bold text-on-surface"><?= e($s['kode_sesi']) ?></div>
            <div class="text-on-surface-variant"><?= e($s['judul_sesi']) ?></div>
          </td>
          <td class="py-3 px-space-md font-metric-mono">
            <div><?= e(format_tanggal_id($s['tanggal'])) ?></div>
            <div class="text-on-surface-variant"><?= e(substr($s['jam_mulai'], 0, 5)) ?>–<?= e(substr($s['jam_selesai'], 0, 5)) ?> WIB</div>
          </td>
          <td class="py-3 px-space-md">
            <div><?= e($s['nama_lapangan']) ?></div>
            <div class="font-metric-mono text-primary">Radius ≤ <?= (int)$s['radius_toleransi_meter'] ?>m</div>
          </td>
          <td class="py-3 px-space-md font-metric-mono font-bold"><?= (int)$s['jml_hadir'] ?> Hadir</td>
          <td class="py-3 px-space-md">
            <span class="px-2.5 py-1 rounded-full font-label-caps text-[10px] font-bold uppercase <?= $stBadge ?>">
              <?= e($s['status_sesi']) ?>
            </span>
          </td>
          <td class="py-3 px-space-lg text-right">
            <div class="inline-flex items-center gap-1">
              <a href="index.php?sesi=<?= urlencode($s['id_sesi']) ?>" class="px-2.5 py-1 rounded bg-surface-container hover:bg-surface-container-high font-metric-mono text-[11px]">Buka Monitor</a>
              <?php if (is_admin_or_coach()): ?>
                <?php if ($s['status_sesi'] !== 'Aktif'): ?>
                <form method="post" action="actions/presensi_action.php" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="set_sesi_status" />
                  <input type="hidden" name="id_sesi" value="<?= e($s['id_sesi']) ?>" />
                  <input type="hidden" name="status_sesi" value="Aktif" />
                  <input type="hidden" name="redirect_to" value="../anggota.php" />
                  <button type="submit" class="px-2.5 py-1 rounded bg-primary text-on-primary font-metric-mono text-[11px]">Aktifkan</button>
                </form>
                <?php else: ?>
                <form method="post" action="actions/presensi_action.php" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="set_sesi_status" />
                  <input type="hidden" name="id_sesi" value="<?= e($s['id_sesi']) ?>" />
                  <input type="hidden" name="status_sesi" value="Selesai" />
                  <input type="hidden" name="redirect_to" value="../anggota.php" />
                  <button type="submit" class="px-2.5 py-1 rounded bg-tertiary-fixed text-on-tertiary-fixed font-metric-mono text-[11px]">Selesaikan</button>
                </form>
                <?php endif; ?>
                <button type="button"
                        onclick="openDeleteModal({ actionUrl: 'actions/presensi_action.php', actionName: 'delete_sesi', id: '<?= e($s['id_sesi']) ?>', title: 'Hapus Sesi Latihan', desc: 'Hapus sesi <?= e($s['judul_sesi']) ?> beserta seluruh catatan presensinya?' })"
                        class="p-1.5 rounded text-error hover:bg-error-container/40" title="Hapus Sesi">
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
<section class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden">
  <div class="p-space-lg bg-surface-container-low/50 flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
    <div>
      <h2 class="font-headline-sm font-bold text-on-surface">Daftar Anggota &amp; Pengurus UKM Futsal MMTC</h2>
      <p class="text-xs text-on-surface-variant">Total <?= count($anggotaList) ?> personel terdaftar pada database.</p>
    </div>
    <input id="search-anggota" type="text" placeholder="Cari nama, NIM, Telegram..." class="h-9 px-3 bg-surface-container-lowest rounded-lg text-xs w-full sm:w-64 border border-outline-variant/40" />
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse text-xs">
      <thead>
        <tr class="bg-surface-container font-label-caps text-[11px] text-on-surface-variant uppercase">
          <th class="py-3 px-space-lg">Nama &amp; NIM</th>
          <th class="py-3 px-space-md">Telegram ID / Username</th>
          <th class="py-3 px-space-md">Prodi &amp; Sem</th>
          <th class="py-3 px-space-md">Posisi</th>
          <th class="py-3 px-space-md">Role Sistem</th>
          <?php if (is_admin_or_coach()): ?><th class="py-3 px-space-lg text-right">Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody id="anggota-tbody" class="divide-y divide-surface-container-low">
        <?php foreach ($anggotaList as $ag): ?>
        <tr class="hover:bg-surface-container-low/50">
          <td class="py-3 px-space-lg">
            <div class="flex items-center gap-2">
              <div class="w-8 h-8 rounded-full bg-primary text-on-primary font-bold flex items-center justify-center text-[11px] shrink-0">
                <?= e(initials($ag['nama_lengkap'])) ?>
              </div>
              <div>
                <div class="font-bold text-on-surface">
                  <?= e($ag['nama_lengkap']) ?>
                  <?php if ($ag['is_kapten']): ?><span class="ml-1 px-1 bg-tertiary-fixed text-on-tertiary-fixed rounded text-[9px]">KAPTEN</span><?php endif; ?>
                </div>
                <div class="font-metric-mono text-on-surface-variant">NIM <?= e($ag['nim']) ?></div>
              </div>
            </div>
          </td>
          <td class="py-3 px-space-md font-metric-mono">
            <div><?= e($ag['username_telegram']) ?></div>
            <div class="text-[10px] text-on-surface-variant">ID: <?= (int)$ag['telegram_user_id'] ?><?= $ag['web_username'] ? ' • Login: ' . e($ag['web_username']) : '' ?></div>
          </td>
          <td class="py-3 px-space-md">
            <div><?= e($ag['prodi']) ?></div>
            <div class="text-on-surface-variant">Semester <?= (int)$ag['semester'] ?></div>
          </td>
          <td class="py-3 px-space-md font-semibold"><?= e($ag['posisi']) ?></td>
          <td class="py-3 px-space-md">
            <span class="px-2 py-0.5 rounded bg-surface-container-high font-label-caps text-[10px] uppercase"><?= e($ag['role']) ?></span>
          </td>
          <?php if (is_admin_or_coach()): ?>
          <td class="py-3 px-space-lg text-right">
            <div class="inline-flex items-center gap-1">
              <button type="button"
                      onclick='openEditAnggotaModal(<?= htmlspecialchars(json_encode($ag), ENT_QUOTES, "UTF-8") ?>)'
                      class="p-1.5 rounded hover:bg-surface-container text-primary" title="Edit Anggota">
                <span class="material-symbols-outlined text-[17px]">edit</span>
              </button>
              <button type="button"
                      onclick="openDeleteModal({ actionUrl: 'actions/anggota_action.php', id: '<?= (int)$ag['telegram_user_id'] ?>', title: 'Hapus Anggota', desc: 'Hapus <?= e($ag['nama_lengkap']) ?> beserta histori jadwal kuliah & presensinya?' })"
                      class="p-1.5 rounded hover:bg-error-container/40 text-error" title="Hapus Anggota">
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
<div id="modal-create-anggota" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md max-h-[90vh] overflow-y-auto">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Tambah Anggota UKM Futsal STMM</h4>
      <button type="button" onclick="closeModalById('modal-create-anggota')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/anggota_action.php" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_anggota" />
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Telegram User ID</label>
          <input name="telegram_user_id" type="number" required placeholder="1001099" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Username Telegram</label>
          <input name="username_telegram" type="text" required placeholder="@nama_user" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Nama Lengkap</label>
          <input name="nama_lengkap" type="text" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">NIM</label>
          <input name="nim" type="text" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-3 gap-2">
        <div class="col-span-2">
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Program Studi</label>
          <select name="prodi" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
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
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Semester</label>
          <input name="semester" type="number" min="1" max="14" value="3" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Posisi</label>
          <select name="posisi" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-sm">
            <option value="Flank">Flank</option>
            <option value="Anchor">Anchor</option>
            <option value="Pivot">Pivot</option>
            <option value="Kiper">Kiper</option>
            <option value="Pelatih">Pelatih</option>
          </select>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Role</label>
          <select name="role" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-sm">
            <option value="Anggota_Umum">Anggota_Umum</option>
            <option value="Anggota_Inti">Anggota_Inti</option>
            <option value="Admin_Pengurus">Admin_Pengurus</option>
            <option value="Pelatih">Pelatih</option>
          </select>
        </div>
      </div>
      <label class="flex items-center gap-2 text-xs">
        <input type="checkbox" name="is_kapten" value="1" class="rounded text-primary" />
        <span>Tandai sebagai Kapten Tim</span>
      </label>

      <div class="bg-surface-container-low p-3 rounded-lg flex flex-col gap-2">
        <label class="flex items-center gap-2 text-xs font-semibold">
          <input type="checkbox" name="create_login" value="1" class="rounded text-primary" />
          <span>Sekaligus buat akun login Web Dashboard</span>
        </label>
        <div class="grid grid-cols-2 gap-2">
          <input name="login_username" type="text" placeholder="Username login web" class="h-9 px-2 bg-white rounded text-xs" />
          <input name="login_password" type="text" value="anggota123" placeholder="Password default" class="h-9 px-2 bg-white rounded text-xs" />
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('modal-create-anggota')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Anggota</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Anggota -->
<div id="modal-edit-anggota" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Edit Data Anggota</h4>
      <button type="button" onclick="closeModalById('modal-edit-anggota')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/anggota_action.php" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_anggota" />
      <input type="hidden" name="telegram_user_id" id="ea-tgid" />
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Nama Lengkap</label>
          <input name="nama_lengkap" id="ea-nama" type="text" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">NIM</label>
          <input name="nim" id="ea-nim" type="text" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Username Telegram</label>
          <input name="username_telegram" id="ea-tguser" type="text" required class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Semester</label>
          <input name="semester" id="ea-sem" type="number" min="1" max="14" class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
        </div>
      </div>
      <div class="grid grid-cols-3 gap-2">
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Program Studi</label>
          <select name="prodi" id="ea-prodi" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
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
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Posisi</label>
          <select name="posisi" id="ea-pos" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
            <option value="Flank">Flank</option>
            <option value="Anchor">Anchor</option>
            <option value="Pivot">Pivot</option>
            <option value="Kiper">Kiper</option>
            <option value="Pelatih">Pelatih</option>
          </select>
        </div>
        <div>
          <label class="font-label-caps text-[10px] uppercase text-on-surface-variant block mb-1">Role</label>
          <select name="role" id="ea-role" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
            <option value="Anggota_Umum">Anggota_Umum</option>
            <option value="Anggota_Inti">Anggota_Inti</option>
            <option value="Admin_Pengurus">Admin_Pengurus</option>
            <option value="Pelatih">Pelatih</option>
          </select>
        </div>
      </div>
      <label class="flex items-center gap-2 text-xs">
        <input type="checkbox" name="is_kapten" id="ea-kapten" value="1" class="rounded text-primary" />
        <span>Kapten Tim</span>
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModalById('modal-edit-anggota')" class="h-10 px-4 bg-surface-container rounded-lg text-xs">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Buat Sesi Latihan Baru -->
<div id="modal-create-sesi" class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-lg w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-center justify-between">
      <h4 class="font-headline-sm font-bold text-on-surface">Buat Sesi Latihan Baru</h4>
      <button type="button" onclick="closeModalById('modal-create-sesi')"><span class="material-symbols-outlined">close</span></button>
    </div>
    <form method="post" action="actions/presensi_action.php" class="flex flex-col gap-space-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_sesi" />
      <input type="hidden" name="redirect_to" value="../anggota.php" />
      <div class="grid grid-cols-3 gap-2">
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Kode Sesi</label>
          <input name="kode_sesi" type="text" required placeholder="#26 Taktikal" class="w-full h-10 px-2.5 bg-surface-container-low rounded-lg text-xs text-on-surface" />
        </div>
        <div class="col-span-2">
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Judul Sesi</label>
          <input name="judul_sesi" type="text" required placeholder="Latihan Rutin #26 - Persiapan Turnamen" class="w-full h-10 px-2.5 bg-surface-container-low rounded-lg text-xs text-on-surface" />
        </div>
      </div>

      <div class="grid grid-cols-2 gap-2">
        <div class="col-span-2">
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Tanggal</label>
          <input name="tanggal" type="date" required value="<?= date('Y-m-d') ?>" class="w-full h-10 px-2.5 bg-surface-container-low rounded-lg text-xs text-on-surface" />
        </div>
      </div>

      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Mulai</label>
          <input type="hidden" name="jam_mulai" id="val-jam-mulai" value="18:30" />
          <div class="flex items-center justify-center gap-1.5 bg-surface-container-low rounded-lg px-2 h-10">
            <select id="sel-jam-mulai" onchange="syncWaktu()" aria-label="Jam Mulai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold text-on-surface text-center cursor-pointer focus:outline-none">
              <?php for ($h = 0; $h < 24; $h++): $hh = sprintf('%02d', $h); ?>
                <option value="<?= $hh ?>" <?= $hh === '18' ? 'selected' : '' ?>><?= $hh ?></option>
              <?php endfor; ?>
            </select>
            <span class="font-metric-mono font-bold text-xs text-on-surface-variant">:</span>
            <select id="sel-menit-mulai" onchange="syncWaktu()" aria-label="Menit Mulai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold text-on-surface text-center cursor-pointer focus:outline-none">
              <?php for ($m = 0; $m < 60; $m++): $mm = sprintf('%02d', $m); ?>
                <option value="<?= $mm ?>" <?= $mm === '30' ? 'selected' : '' ?>><?= $mm ?></option>
              <?php endfor; ?>
            </select>
            <span class="text-[10px] font-metric-mono font-bold text-on-surface-variant ml-1">WIB</span>
          </div>
        </div>
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Selesai</label>
          <input type="hidden" name="jam_selesai" id="val-jam-selesai" value="21:00" />
          <div class="flex items-center justify-center gap-1.5 bg-surface-container-low rounded-lg px-2 h-10">
            <select id="sel-jam-selesai" onchange="syncWaktu()" aria-label="Jam Selesai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold text-on-surface text-center cursor-pointer focus:outline-none">
              <?php for ($h = 0; $h < 24; $h++): $hh = sprintf('%02d', $h); ?>
                <option value="<?= $hh ?>" <?= $hh === '21' ? 'selected' : '' ?>><?= $hh ?></option>
              <?php endfor; ?>
            </select>
            <span class="font-metric-mono font-bold text-xs text-on-surface-variant">:</span>
            <select id="sel-menit-selesai" onchange="syncWaktu()" aria-label="Menit Selesai" class="appearance-none bg-transparent font-metric-mono text-xs font-semibold text-on-surface text-center cursor-pointer focus:outline-none">
              <?php for ($m = 0; $m < 60; $m++): $mm = sprintf('%02d', $m); ?>
                <option value="<?= $mm ?>" <?= $mm === '00' ? 'selected' : '' ?>><?= $mm ?></option>
              <?php endfor; ?>
            </select>
            <span class="text-[10px] font-metric-mono font-bold text-on-surface-variant ml-1">WIB</span>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-3 gap-2">
        <div class="col-span-2 relative">
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Nama Lapangan</label>
          <input id="input-nama-lapangan" name="nama_lapangan" type="text" required autocomplete="off"
                 value="<?= e(GOR_NAME) ?>"
                 placeholder="Ketik nama lapangan (misal: AYWS Futsal)..."
                 oninput="cariLokasiOtomatis(this.value)"
                 class="w-full h-10 px-3 bg-surface-container-low rounded-lg text-sm" />
          <input id="input-lat-lapangan" name="latitude" type="hidden" value="<?= e(GOR_LAT) ?>" />
          <input id="input-lng-lapangan" name="longitude" type="hidden" value="<?= e(GOR_LNG) ?>" />
          <p id="status-koordinat-terpilih" class="text-[11px] text-primary mt-1 hidden"></p>
          <div id="daftar-saran-lokasi" class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg z-50 max-h-48 overflow-y-auto text-xs"></div>
        </div>
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Radius (m)</label>
          <input name="radius_toleransi_meter" type="number" value="<?= GOR_RADIUS_DEFAULT ?>" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs" />
        </div>
      </div>

      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Status Awal</label>
          <select name="status_sesi" class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs">
            <option value="Terjadwal">Terjadwal</option>
            <option value="Aktif">Aktif (Langsung Buka Presensi)</option>
          </select>
        </div>
        <div>
          <label class="font-label-caps text-[10px] text-on-surface-variant uppercase block mb-1 text-center">Pelatih</label>
          <select name="pelatih_nama" required class="w-full h-10 px-2 bg-surface-container-low rounded-lg text-xs text-on-surface">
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
        <button type="button" onclick="closeModalById('modal-create-sesi')" class="h-10 px-4 bg-surface-container rounded-lg text-xs font-semibold">Batal</button>
        <button type="submit" class="h-10 px-4 bg-primary text-on-primary rounded-lg text-xs font-semibold">Buat Sesi</button>
      </div>
    </form>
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
let timerCariLokasi = null;

function cariLokasiOtomatis(kataKunci) {
  const kotakSaran = document.getElementById('daftar-saran-lokasi');
  clearTimeout(timerCariLokasi);

  if (kataKunci.trim().length < 3) {
    kotakSaran.classList.add('hidden');
    return;
  }

  timerCariLokasi = setTimeout(async () => {
    kotakSaran.innerHTML = '<div class="p-2.5 text-xs text-slate-500">⏳ Mencari lokasi...</div>';
    kotakSaran.classList.remove('hidden');

    try {
      const url = `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(kataKunci + ' Yogyakarta')}&limit=5`;
      const res = await fetch(url);
      const data = await res.json();

      if (!data || data.length === 0) {
        kotakSaran.innerHTML = '<div class="p-2.5 text-xs text-slate-500">Lokasi tidak ditemukan.</div>';
        return;
      }

      kotakSaran.innerHTML = data.map(item => {
        const namaUtama = item.display_name.split(',')[0];
        return `
          <button type="button"
                  onclick="pilihSaranLokasi('${namaUtama.replace(/'/g, "\\'")}', '${item.lat}', '${item.lon}')"
                  class="w-full text-left p-2.5 hover:bg-emerald-50 transition flex items-start gap-2">
            <span class="material-symbols-outlined text-emerald-600 text-[18px] mt-0.5">location_on</span>
            <div class="min-w-0">
              <div class="text-xs font-bold text-slate-800 truncate">${namaUtama}</div>
              <div class="text-[11px] text-slate-500 truncate">${item.display_name}</div>
            </div>
          </button>
        `;
      }).join('');
    } catch (e) {
      kotakSaran.innerHTML = '<div class="p-2.5 text-xs text-rose-600">Gagal memuat saran lokasi.</div>';
    }
  }, 400);
}

function pilihSaranLokasi(nama, lat, lng) {
  const latFixed = parseFloat(lat).toFixed(6);
  const lngFixed = parseFloat(lng).toFixed(6);

  document.getElementById('input-nama-lapangan').value = nama;
  document.getElementById('input-lat-lapangan').value = latFixed;
  document.getElementById('input-lng-lapangan').value = lngFixed;
  document.getElementById('daftar-saran-lokasi').classList.add('hidden');

  const statusEl = document.getElementById('status-koordinat-terpilih');
  statusEl.textContent = `✓ Titik GPS otomatis (${latFixed}, ${lngFixed})`;
  statusEl.classList.remove('hidden');
}
function syncWaktu() {
  document.getElementById('val-jam-mulai').value =
    document.getElementById('sel-jam-mulai').value + ':' + document.getElementById('sel-menit-mulai').value;
  document.getElementById('val-jam-selesai').value =
    document.getElementById('sel-jam-selesai').value + ':' + document.getElementById('sel-menit-selesai').value;
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
