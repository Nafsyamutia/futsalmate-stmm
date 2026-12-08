# SOP Latihan Rutin & Presensi GPS Haversine (Pasal 1 - Pasal 3)

**Dokumen:** `SOP_Latihan_Rutin_GPS_2024.md`  
**Unit:** Pengurus Harian UKM Futsal MMTC Yogyakarta (STMM)  
**Lokasi Home Ground:** GOR Sasana Krida Mahasiswa MMTC (`-7.771249, 110.368021`)

## Pasal 1 — Jadwal & Pendaftaran Sesi Latihan
1. Pengurus Harian membuka pengumuman sesi latihan rutin paling lambat **H-2 / H-3** sebelum hari latihan melalui Telegram Bot `@FutsalMate_STMM_Bot`.
2. Anggota aktif wajib melakukan konfirmasi keikutsertaan menggunakan tombol **Ikut Latihan** sebelum tenggat H-3 jam.
3. Durasi standar latihan taktikal adalah **2,5 jam (150 menit)** pada rentang pukul **16.00 – 22.00 WIB**.

## Pasal 2 — Validasi Kehadiran GPS (Formula Haversine)
1. Setiap peserta yang hadir di GOR Sasana Krida Mahasiswa MMTC wajib melakukan **Check-in** (`/checkin`) dengan mengirimkan lokasi aktual (*Send My Current Location*) melalui Telegram atau WebApp.
2. Sistem menghitung jarak posisi peserta terhadap titik tengah GOR STMM menggunakan **Formula Haversine**:
   - **Radius Valid:** `<= 100 meter` dari titik tengah lapangan (`GOR Tolerance Cap: 100.0m`).
   - **Di Luar Radius (> 100 meter):** Check-in ditolak oleh sistem otomatis dan ditandai sebagai *Diluar Geofence* untuk ditinjau pengurus.
3. **Batas Toleransi Keterlambatan:**
   - Hadir sebelum atau maksimal **15 menit** setelah jam mulai latihan dicatat sebagai **Hadir (On-Time)**.
   - Hadir lebih dari **15 menit** setelah jam mulai dicatat sebagai **Terlambat**.
4. Lokasi palsu (*mock/forwarded location*) atau pin manual peta dilarang keras dan ditolak sistem.

## Pasal 3 — Check-out & Override Absen Manual (/absenmanual)
1. Peserta wajib melakukan **Check-out** (`/checkout`) saat sesi latihan berakhir agar durasi kehadiran tercatat lengkap.
2. Apabila peserta sudah melakukan check-in namun lupa melakukan check-out hingga **1 jam setelah sesi selesai**, sistem menutup sesi otomatis dengan catatan *Hadir (Tanpa Check-out)*.
3. Apabila terjadi *blank spot* sinyal GPS di area tribun atau dalam GOR tertutup, pengurus harian atau pelatih dapat melakukan validasi darurat menggunakan perintah **`/absenmanual`** atau menu **Validasi Darurat** pada Dashboard Admin dengan mencantumkan catatan saksi.
