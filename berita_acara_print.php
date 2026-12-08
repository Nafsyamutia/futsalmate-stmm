<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

require_login();
$pdo = get_pdo();

$config = $pdo->query('SELECT * FROM berita_acara_configs WHERE id_config = 1')->fetch();
if (!$config) {
    $config = [
        'nomor_surat'          => '042/BA-FUTSAL/STMM/XI/2024',
        'periode_label'        => 'Semester Ganjil 2024/2025',
        'penandatangan_1_nama' => 'Coach Joko Susilo',
        'penandatangan_1_jabatan' => 'Lisensi AFC Futsal Level 1',
        'penandatangan_2_nama' => 'Yusuf Anrula Iputra',
        'penandatangan_2_jabatan' => 'Ketua Pengurus Harian (NIM. 025241461210)',
        'kolom_aktif_json'     => '["nim","posisi","persentase","gps","izin","eligible"]',
    ];
}
$cols = json_decode($config['kolom_aktif_json'] ?? '[]', true) ?: ['nim', 'posisi', 'persentase', 'gps', 'eligible'];

$totalSesi = max(1, (int)$pdo->query("SELECT COUNT(*) FROM sesi_latihan WHERE status_sesi IN ('Selesai','Aktif')")->fetchColumn());

$athletes = $pdo->query(
    "SELECT a.nim, a.nama_lengkap, a.prodi, a.posisi,
            SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS jml_hadir,
            SUM(CASE WHEN p.status = 'Terlambat' THEN 1 ELSE 0 END) AS jml_telat,
            SUM(CASE WHEN p.status = 'Izin' AND p.status_verifikasi_izin = 'Disetujui' THEN 1 ELSE 0 END) AS jml_izin,
            SUM(CASE WHEN p.status = 'Tanpa_Keterangan' THEN 1 ELSE 0 END) AS jml_alpha,
            ROUND(AVG(CASE WHEN p.jarak_gps_meter IS NOT NULL AND p.jarak_gps_meter <= 100 THEN p.jarak_gps_meter END), 1) AS avg_gps
     FROM anggota a
     LEFT JOIN presensi p ON p.telegram_user_id = a.telegram_user_id
     WHERE a.role != 'Pelatih'
     GROUP BY a.telegram_user_id
     ORDER BY a.nama_lengkap ASC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Berita Acara Presensi - <?= e($config['nomor_surat']) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet" />
  <style>
    body { font-family: Inter, sans-serif; color: #191c1e; background: #f2f4f6; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .sheet { box-shadow: none !important; margin: 0 !important; width: 100% !important; max-width: none !important; }
    }
  </style>
</head>
<body class="py-8 px-4">
  <div class="no-print max-w-4xl mx-auto mb-4 flex items-center justify-between">
    <a href="rekap_presensi.php" class="px-4 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold hover:bg-slate-50">
      &larr; Kembali ke Rekap Presensi
    </a>
    <button onclick="window.print()" class="px-5 py-2 rounded-lg bg-[#006c49] text-white text-sm font-semibold hover:bg-[#005236] shadow-sm">
      Cetak / Simpan sebagai PDF
    </button>
  </div>

  <div class="sheet max-w-4xl mx-auto bg-white p-10 rounded-xl shadow-md border border-slate-200">
    <div class="flex items-start justify-between border-b-2 border-[#006c49] pb-4 mb-6">
      <div>
        <div class="text-xs font-bold uppercase tracking-widest text-[#006c49]">Unit Kegiatan Mahasiswa Sepakbola &amp; Futsal</div>
        <h1 class="text-2xl font-extrabold mt-1" style="font-family:'Plus Jakarta Sans',sans-serif;">BERITA ACARA KEHADIRAN UKM FUTSAL STMM</h1>
        <p class="text-sm text-slate-600">Sekolah Tinggi Multi Media "MMTC" Yogyakarta</p>
      </div>
      <div class="text-right text-xs font-mono">
        <div class="font-bold text-[#006c49]">NO: <?= e($config['nomor_surat']) ?></div>
        <div class="text-slate-500 mt-1">Dicetak: <?= date('d/m/Y H:i') ?> WIB</div>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-3 bg-slate-50 p-4 rounded-lg text-xs mb-6 border border-slate-200">
      <div>Periode Akademik: <strong><?= e($config['periode_label']) ?></strong></div>
      <div>Lokasi Home Ground: <strong><?= e(GOR_NAME) ?></strong></div>
      <div>Total Pertemuan Terdata: <strong><?= $totalSesi ?> Sesi Resmi</strong></div>
      <div>Validasi Lokasi: <strong>GPS Haversine Strict Radius ≤ <?= GOR_RADIUS_DEFAULT ?>m</strong></div>
    </div>

    <table class="w-full border-collapse text-xs mb-8">
      <thead>
        <tr class="bg-slate-100 text-left border-y border-slate-300">
          <th class="py-2 px-2">No</th>
          <th class="py-2 px-2">Nama Atlet</th>
          <?php if (in_array('nim', $cols, true)): ?><th class="py-2 px-2">NIM</th><?php endif; ?>
          <th class="py-2 px-2">Prodi</th>
          <?php if (in_array('posisi', $cols, true)): ?><th class="py-2 px-2">Posisi</th><?php endif; ?>
          <?php if (in_array('gps', $cols, true)): ?><th class="py-2 px-2">Avg GPS</th><?php endif; ?>
          <?php if (in_array('izin', $cols, true)): ?><th class="py-2 px-2">H / T / I / A</th><?php endif; ?>
          <?php if (in_array('persentase', $cols, true)): ?><th class="py-2 px-2">Kehadiran</th><?php endif; ?>
          <?php if (in_array('eligible', $cols, true)): ?><th class="py-2 px-2">Status Turnamen</th><?php endif; ?>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200">
        <?php foreach ($athletes as $i => $a):
            $efektif = (float)$a['jml_hadir'] + (float)$a['jml_telat'] + ((float)$a['jml_izin'] * 0.75);
            $pct = min(100.0, round(($efektif / $totalSesi) * 100, 1));
            $eligible = ($pct >= 80.0 && (int)$a['jml_alpha'] <= 2);
        ?>
        <tr>
          <td class="py-2 px-2"><?= $i + 1 ?></td>
          <td class="py-2 px-2 font-semibold"><?= e($a['nama_lengkap']) ?></td>
          <?php if (in_array('nim', $cols, true)): ?><td class="py-2 px-2 font-mono"><?= e($a['nim']) ?></td><?php endif; ?>
          <td class="py-2 px-2"><?= e($a['prodi']) ?></td>
          <?php if (in_array('posisi', $cols, true)): ?><td class="py-2 px-2"><?= e($a['posisi']) ?></td><?php endif; ?>
          <?php if (in_array('gps', $cols, true)): ?><td class="py-2 px-2 font-mono"><?= $a['avg_gps'] !== null ? e($a['avg_gps']) . 'm' : '-' ?></td><?php endif; ?>
          <?php if (in_array('izin', $cols, true)): ?>
            <td class="py-2 px-2 font-mono"><?= (int)$a['jml_hadir'] ?> / <?= (int)$a['jml_telat'] ?> / <?= (int)$a['jml_izin'] ?> / <?= (int)$a['jml_alpha'] ?></td>
          <?php endif; ?>
          <?php if (in_array('persentase', $cols, true)): ?><td class="py-2 px-2 font-bold font-mono"><?= number_format($pct, 1) ?>%</td><?php endif; ?>
          <?php if (in_array('eligible', $cols, true)): ?>
            <td class="py-2 px-2 font-bold <?= $eligible ? 'text-[#006c49]' : 'text-[#ba1a1a]' ?>">
              <?= $eligible ? 'ELIGIBLE' : 'EVALUASI' ?>
            </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="grid grid-cols-2 gap-8 text-center text-xs mt-10 pt-4">
      <div class="flex flex-col items-center">
        <span class="text-slate-500">Mengetahui &amp; Menyetujui,</span>
        <span class="font-bold mt-1">Pelatih Kepala UKM Futsal</span>
        <div class="h-16 flex items-center justify-center text-[#006c49] font-mono text-[11px] italic">[Terverifikasi Digital]</div>
        <span class="font-bold underline"><?= e($config['penandatangan_1_nama']) ?></span>
        <span class="text-slate-500 text-[11px] mt-0.5"><?= e($config['penandatangan_1_jabatan']) ?></span>
      </div>
      <div class="flex flex-col items-center">
        <span class="text-slate-500">Yogyakarta, <?= date('d F Y') ?></span>
        <span class="font-bold mt-1">Ketua Pengurus Harian</span>
        <div class="h-16 flex items-center justify-center text-[#006c49] font-mono text-[11px] italic">[Stempel UKM Futsal STMM]</div>
        <span class="font-bold underline"><?= e($config['penandatangan_2_nama']) ?></span>
        <span class="text-slate-500 text-[11px] mt-0.5"><?= e($config['penandatangan_2_jabatan']) ?></span>
      </div>
    </div>
  </div>
</body>
</html>
