**PRD FUTSALMATE STMM**

| Komponen Identitas | Isian Kelompok |
| :---- | :---- |
| Nama Kelompok | Kelompok Meta |
| Nomor Kelompok | 6 |
| Anggota Kelompok dan NIM | Nafsya Amelia Sari Mutia (025241461139) Azhra Zukhruf Kessuma Interazhra (025141461200) Yusuf Anrula Iputra (025241461210) |
| Nama Mitra Objek Kasus | UKM Futsal MMTC Yogyakarta |
| Unit / Divisi yang Diamati | Pengurus Harian UKM Futsal STMM |
| Nama Calon AI Agent | FutsalMate STMM |
| Bentuk AI  Agent yang Dipilih | Telegram Bot |

1. Problem Statement  
   Pengurus Harian dan Pelatih UKM Sepakbola & Futsal STMM (Futsal MMTC) mengalami hambatan dalam pengelolaan presensi, tata tertib, dan penjadwalan latihan karena pencatatan masih mengandalkan metode manual (copy-paste teks di grup WhatsApp), tidak memiliki rekaman waktu kedatangan/kepulangan yang valid, serta belum memiliki arsip historis maupun dokumen SOP tertulis yang jelas. Kondisi ini menyebabkan data kehadiran tertimpa percakapan grup, sulitnya mengukur kedisiplinan secara objektif untuk seleksi tim inti turnamen, serta tingginya risiko bentrok antara jadwal latihan dan jadwal kuliah anggota.  
2. Target User & Persona  
   Target pengguna utama mencakup Pengurus Harian UKM Futsal STMM, Pelatih, Anggota Aktif UKM, dan Mahasiswa Umum STMM peserta latihan rutin (fun futsal).   
1. Persona 1 — Ketua / Pengurus Harian UKM (Admin Bot): Mahasiswa aktif STMM yang mengatur operasional latihan harian, membuka daftar hadir H-2/H-3, dan berkoordinasi dengan pelatih. Kesulitan menyinkronkan jadwal latihan dengan jadwal kuliah anggota, kerepotan merekap daftar hadir manual, dan sering menerima izin mendadak secara terpisah. Membutuhkan Telegram Bot yang otomatis menyusun opsi jadwal latihan dari data jadwal kuliah, merekap presensi GPS ke Google Sheets, serta merangkum laporan izin.  
2. Persona 2 — Anggota Aktif UKM (Peserta Latihan): Mahasiswa STMM lintas program studi dengan jadwal kuliah padat dan terbiasa berkomunikasi dengan gaya bahasa santai. Kerap bingung karena tidak ada rujukan SOP tertulis mengenai aturan latihan/seleksi turnamen, sungkan menyampaikan izin di grup besar, dan tidak mengetahui rekap kehadiran pribadinya. Membutuhkan Telegram Bot dengan menu tombol praktis untuk tanya SOP, cek absen pribadi, izin lewat private chat, serta check-in/check-out dengan fitur Send Location Telegram.  
3. Goals dan Non-Goals  
1. Goals (Tujuan Produk)  
1) Menyediakan pusat tanya jawab otomatis berbasis dokumen SOP UKM dengan gaya bahasa kasual di Telegram.   
2) Mengotomatisasi pendaftaran sesi latihan, check-in, dan check-out menggunakan fitur Send Location (GPS) bawaan Telegram.   
3) Memfasilitasi pengajuan izin melalui private chat bot dan pengecekan rekap kehadiran individu secara mandiri.   
4) Menghasilkan rekomendasi jadwal latihan paling optimal berdasarkan irisan jam kosong jadwal kuliah anggota.  
2. Non-Goals (Bukan Tujuan Produk)  
1) Tidak menggantikan fungsi grup komunikasi komunitas (seluruh interaksi presensi berjalan di dalam ekosistem Telegram).   
2) Tidak mengelola pembayaran iuran kas UKM maupun pemesanan dan pembayaran sewa lapangan secara otomatis ke pihak ketiga.   
3) Tidak melacak lokasi secara terus-menerus (Live Location) di luar momen pengiriman titik lokasi saat check-in dan check-out.  
4. User Stories  
1. Sebagai anggota UKM, saya ingin bertanya tentang SOP latihan, aturan seleksi turnamen, dan jadwal kepada bot Telegram, supaya saya mendapat jawaban akurat kapan saja.  
2. Sebagai anggota UKM, saya ingin mengecek total kehadiran, keterlambatan, dan izin saya melalui private chat bot, supaya saya dapat memantau keaktifan saya sendiri.  
3. Sebagai anggota UKM, saya ingin melakukan check-in dan check-out dengan menekan tombol menu lalu mengirim lokasi GPS di Telegram, supaya kehadiran dan ketepatan waktu saya tercatat otomatis.  
4. Sebagai anggota UKM, saya ingin mengajukan izin tidak hadir lewat private chat ke bot, supaya privasi terjaga dan status saya langsung terbarui di daftar latihan.  
5. Sebagai pengurus harian, saya ingin mengunggah data jadwal kuliah anggota dan meminta bot menyusun rekomendasi hari/jam latihan terbaik, supaya tingkat kehadiran latihan maksimal.

   

   

5. Daftar Fitur (MVP / v2 / Nanti)

| Tahap Rilis | Nama Fitur | Deskripsi Singkat |
| :---: | ----- | ----- |
| MVP | Tanya Jawab Otomatis & SOP | Asisten tanya jawab berbasis dokumen SOP UKM (aturan latihan, tata tertib, syarat seleksi tim inti) dengan bahasa kasual. |
| MVP | Pendaftaran Sesi Latihan | Pengumuman jadwal H-2/H-3 di grup Telegram dilengkapi tombol Inline Keyboard \[Ikut Latihan\] yang memperbarui daftar peserta secara real-time. |
| MVP | Check-in & Check-out GPS Telegram | Validasi kehadiran fisik menggunakan fitur Attachment → Location Telegram terhadap koordinat lapangan beserta pencatatan jam datang/pulang. |
| MVP | Pengajuan Izin via Private Chat | Perintah /izin di chat pribadi bot untuk mencatat ketidakhadiran beserta alasannya tanpa mengekspos alasan detail di grup publik. |
| MVP | Tanya Kehadiran Individu | Perintah /absenku atau pertanyaan natural via private chat untuk melihat statistik presensi pribadi. |
| MVP | Penyusun Jadwal Latihan | Perintah /susunjadwal bagi admin untuk menganalisis irisan waktu luang dari data jadwal kuliah anggota. |
| v2 | Automated Reminder & AutoClose | Pengingat otomatis H-3 jam sebelum latihan di grup dan penutupan sesi absensi otomatis setelah latihan berakhir. |
| v2 | Ekspor Laporan Bulanan | Perintah /rekapbulanan untuk mengunduh laporan presensi terformat bagi pengurus dan pelatih. |
| Nanti | Rekomendasi Komposisi Tim | Pembagian tim acak yang seimbang saat fun futsal dan saran pemain inti turnamen berdasarkan rasio kedisiplinan. |

6.  Functional Requirement Detail (Fitur MVP)  
1. Tanya Jawab Otomatis & SOP: Pengguna dapat bertanya langsung di private chat bot atau melakukan mention @FutsalMate\_bot di grup Telegram. Sistem menggunakan pendekatan Retrieval-Augmented Generation (RAG) dari dokumen SOP terverifikasi dan menjawab dengan bahasa mahasiswa yang santai namun informatif.   
2. Check-in & Check-out dengan GPS Absen: Anggota memilih menu Check-in ( /checkin ), lalu bot meminta pengguna mengirim titik lokasi saat ini (Send My Current Location) melalui fitur Telegram. Sistem menghitung jarak koordinat pengguna ke koordinat lapangan menggunakan formula Haversine. Jika jarak berada dalam radius toleransi (misal ≤ 100 meter), presensi dicatat beserta stempel waktu aktual. Proses yang sama berlaku untuk /checkout.   
3. Pengajuan Izin (Private Chat): Anggota mengirim /izin di private chat bot, memilih tanggal sesi latihan, lalu mengetikkan alasan izin. Bot memperbarui status anggota pada daftar sesi menjadi Izin (di grup hanya tampil status Izin, sedangkan alasan lengkap tersimpan di Google Sheets pengurus).   
4. Tanya Kehadiran Individu: Anggota mengetik /absenku atau bertanya dengan bahasa natural di private chat. Sistem memvalidasi telegram\_user\_id pengirim dan menampilkan rincian jumlah Hadir, Terlambat, Izin, serta Persentase Kehadiran.   
5. Penyusun Jadwal Latihan Berdasarkan Jadwal Kuliah: Pengurus mengunggah file CSV/Google Sheets jadwal kuliah anggota (berisi ID Anggota, Hari, Jam Mulai Kuliah, Jam Selesai Kuliah) lalu menjalankan perintah /susunjadwal . Bot memetakan slot waktu sore/malam (misal 16.00–22.00) dan menampilkan 3 rekomendasi hari & jam dengan jumlah anggota bebas kuliah terbanyak.  
7. Sketsa Data Model

| Entitas | Field Kunci & Tipe Data |
| :---: | ----- |
| Anggota | telegram\_user\_id (PK, BigInt), username\_telegram (String), nama\_lengkap (String), nim (String), role (Enum: Admin\_Pengurus, Pelatih, Anggota\_Inti, Anggota\_Umum) |
| Jadwal\_Kuliah | id\_jadwal (PK, String), telegram\_user\_id (FK → Anggota), hari (Enum: Senin–Sabtu), jam\_mulai (Time), jam\_selesai (Time) |
| Sesi\_Latihan | id\_sesi (PK, String), tanggal (Date), jam\_mulai (Time), jam\_selesai (Time), nama\_lapangan (String), latitude (Float), longitude (Float), radius\_toleransi\_meter (Integer) |
| Presensi | id\_presensi (PK, String), id\_sesi (FK → Sesi\_Latihan), telegram\_user\_id (FK → Anggota), status (Enum: Terdaftar, Hadir, Terlambat, Izin, Tanpa\_Keterangan), waktu\_checkin (Timestamp), jarak\_gps\_meter (Float), waktu\_checkout (Timestamp), alasan\_izin (Text) |
| Knowledge\_SOP | id\_dokumen (PK, String), topik (String), isi\_sop (Text), updated\_at (Timestamp) |

8. Edge Case dan Failure State  
1. Pengguna Mengirim Live Location atau Pin Lokasi Palsu/Manual: Sistem memeriksa atribut lokasi dari Telegram Bot API dan menolak forwarded location atau pin lokasi yang dipilih manual dari peta dengan meminta pengguna menekan opsi "Send My Current Location". Jika GPS meleset akibat sinyal di dalam GOR/lapangan tertutup, admin lapangan dapat melakukan override manual via perintah /absenmanual @username.   
2. Anggota Belum Pernah Start Bot (Private Chat): Dalam aturan Telegram Bot API, bot tidak dapat mengirim pesan pribadi lebih dulu sebelum pengguna menekan tombol Start (/start). Oleh karena itu, pesan pengumuman di grup menyertakan deep link (t.me/FutsalMate\_bot? start=daftar) agar anggota otomatis terhubung saat pertama kali klik.   
3. Lupa Melakukan Check-out: Jika anggota sudah melakukan check-in namun tidak mengirim lokasi check-out hingga 1 jam setelah latihan berakhir, sistem otomatis menutup sesi dengan status Hadir (Tanpa Check-out).   
4. Bentrok Jadwal Kuliah Insidental (Kelas Pengganti): Anggota yang memiliki kelas pengganti di luar jadwal rutin tetap dapat menggunakan fitur /izin tanpa mengubah data master jadwal kuliah semester.  
9. Success Metrics  
1. Adopsi Telegram Bot: Minimal 80% anggota aktif UKM mendaftarkan akun Telegram mereka dan menggunakan bot untuk presensi dalam 3 minggu pertama.   
2. Kecepatan Rekapitulasi: Waktu rekap kehadiran dan izin per sesi latihan berkurang dari sekitar 30 menit (manual) menjadi instan (\< 1 menit otomatis masuk ke Google Sheets).   
3. Optimalisasi Jadwal: Jadwal latihan yang disusun berdasarkan analisis jadwal kuliah meningkatkan rata-rata tingkat kehadiran anggota minimal sebesar 20%.   
4. Akurasi Layanan Mandiri: Minimal 85% pertanyaan seputar SOP dan pengecekan absensi individu diselesaikan langsung oleh bot tanpa perlu dijawab manual oleh pengurus.  
10. Open Questions  
1. Pengesahan Dokumen SOP: Karena saat observasi awal UKM Futsal MMTC belum memiliki SOP tertulis untuk latihan rutin, pihak mana di jajaran pengurus atau pelatih yang akan memvalidasi draf SOP sebelum diunggah ke basis pengetahuan bot?   
2. Parameter Teknis Presensi GPS: Berapa menit batas toleransi keterlambatan setelah jam mulai latihan untuk mengubah status menjadi Terlambat , serta berapa meter radius toleransi koordinat lapangan yang disepakati?   
3. Metode Input Jadwal Kuliah: Apakah pengumpulan data jadwal kuliah anggota di awal semester akan dilakukan melalui formulir terpusat (lalu diimpor ke database bot) atau diinput langsung oleh masing-masing anggota melalui percakapan dengan bot?