# SICUPAL – Catatan Revisi v2

## Cara pasang
1. Timpa folder `sicupal/` di server dengan isi paket ini (folder `uploads/` lama boleh dipertahankan).
2. Buka SICUPAL di browser. Database diperbarui **otomatis** (kolom/tabel baru dibuat oleh `includes/skema.php`).
   Kalau gagal (user DB tidak punya hak ALTER/CREATE), jalankan `migrasi_revisi_v2.sql` lewat phpMyAdmin.
3. Login Superadmin → Pengaturan → periksa tab **Token WAHA** dan **Nomor Surat**.

## Daftar perubahan per poin
1. Nonaktifkan/aktifkan pegawai error → kolom `status_aktif` dibuat otomatis; akun nonaktif langsung tidak bisa login.
2. Edit pegawai: Jabatan berupa dropdown (Master Jabatan, ada opsi "Lainnya").
3. Nomor surat dibuat otomatis saat Ketua (PNS) / Sekretaris (PPPK) menekan Setujui; format & nomor urut di Pengaturan › Nomor Surat. Kolom nomor di tahap verifikasi dihapus.
4. Jabatan lengkap dari Data Pegawai otomatis tampil di form pengajuan & tercetak utuh di formulir PDF.
5. Lampiran (surat sakit/dokumen pendukung) bisa dibuka Verifikator, Atasan/PLH, Ketua, Sekretaris, Superadmin, dan pemohon (lewat `lihat_lampiran.php` dengan cek hak akses).
6. Data Pegawai diurutkan & dikelompokkan per jabatan (urutan diatur di Master Jabatan), plus filter jabatan/unit/cari.
7 & 10. Masa kerja (tahun + bulan) tampil di form pengajuan, formulir PDF, Data Pegawai, dashboard, edit pegawai, profil.
8. Peran pengguna tampil sebagai badge di info user pojok kanan atas.
9. Arsip: tab "Riwayat Cuti per Pegawai" (rekap jenis cuti yang diambil + riwayat lengkap per pegawai); Riwayat Cuti pegawai juga menampilkan ringkasan jenis cuti.
11. Cuti Besar: masa kerja ≥ 5 tahun dan 5 tahun sekali; siklus otomatis direset setiap Cuti Besar disetujui (bisa direset manual di Edit Pegawai).
12. Layar "Periksa Kembali Pengajuan" sebelum mengajukan.
13. Laporan: tombol Cetak PDF; pegawai tanpa cuti tetap tercantum dengan keterangan NIHIL (PDF, Excel, layar).
14. "Lupa password?" di halaman login → permintaan masuk ke Superadmin; menu baru Kelola Akun & Password (reset acak/manual, opsi kirim WA).
15. Catat Cuti Manual: tanggal mulai/selesai/tanggal surat diketik manual (dd/mm/yyyy) + nomor surat & alamat.
16. Role Satker Luar (Ketua PTUN dll): tidak dianggap Ketua PTTUN, tidak melihat data internal, pengajuan langsung ke Ketua, tidak masuk laporan internal. 5 Ketua PTUN yang ada otomatis ditandai Satker Luar.
17. Dropdown Unit Kerja di halaman Ketua (Persetujuan Akhir & Riwayat), juga di Sekretaris.
18. Edit/Tambah pegawai: nama, gelar depan/belakang, alamat, jenis kelamin; jabatan & unit kerja dropdown.
19. Pengaturan: tab Token WAHA (URL, token/API key, sesi, aktif) dan Nomor WhatsApp (status sesi, ganti nomor: lepas nomor lama → scan QR / kode pairing, kirim tes).
20. Cuti Melahirkan hanya untuk perempuan (jenis kelamin dari data atau NIP), maks. 3 bulan.
21. PPPK memakai formulir Lampiran II Keputusan Sekma No. 212/SEK/SK.KP5.3/II/2024 (3 jenis cuti, ditujukan & diputuskan Sekretaris, masa kerja, catatan N/N-1/N-2).

## Perbaikan bug tambahan
- `includes/functions.php`: blok kode liar yang menjalankan query di setiap halaman dihapus; fungsi refund yang memakai kolom tidak ada dihapus.
- PLH untuk Sekretaris sebelumnya gagal tersimpan (enum `plh.peran` belum memuat 'sekretaris').
- Dashboard "Sedang Diproses" kini ikut menghitung status Menunggu Sekretaris.

## Catatan
- Pegawai yang belum punya baris di tabel `sisa_cuti` (mis. Basuki/PPPK) tetap tidak bisa mengajukan Cuti Sakit sampai saldonya diisi di Kelola Sisa Cuti (perilaku lama, tidak diubah).
- Gelar lama masih menyatu di kolom Nama; gunakan tautan "Pisahkan gelar" di Edit Pegawai bila ingin dirapikan.

## Revisi lanjutan (v2.1)
- **PDF PPPK vs PNS**: PPPK memakai formulir Lampiran II Keputusan Sekma 212/2024 (3 jenis cuti, ditujukan ke Sekretaris), PNS tetap Lampiran II SE Sekma 13/2019.
- **PDF Satker Luar dibuat di kota satker-nya**: mis. Ketua PTUN Bandar Lampung → "Bandar Lampung, 11 November 2026", unit kerja "Pengadilan Tata Usaha Negara Bandar Lampung". Nama & kota satker otomatis ditebak dari jabatan dan bisa diubah di Edit Pegawai (centang Satker Luar).
- **Cuti Sakit**: tanggal surat di PDF = tanggal mulai sakit (bukan tanggal input di sistem).
- **Masa kerja** selalu tampil di PDF (tanda "-" kalau belum bisa dihitung).
- **Form pengajuan**: kartu ringkas Masa Kerja, Sisa Cuti Tahunan, Sisa Cuti Sakit, Hak Cuti Besar.

## Revisi lanjutan (v2.2)
- **Satker Luar langsung ke Ketua PTTUN**: tanpa verifikasi Kepegawaian PTTUN dan tanpa tahap Atasan. Pengajuan langsung berstatus "Menunggu Ketua", Ketua mendapat notifikasi (aplikasi + WA), dan tidak muncul di antrian verifikasi.
- **Paraf petugas cuti di PDF**: cukup tanda centang, tanpa nama petugas (hanya muncul kalau sudah diverifikasi Kepegawaian).
- Teks ganda pada keterangan hak Cuti Besar di form pengajuan dirapikan.

## Revisi lanjutan (v2.3) – Nomor surat manual
- Nomor surat **tidak lagi dibuat otomatis**. Kepegawaian mengisi manual sesuai buku agenda di halaman Proses Verifikasi (tombol "Simpan Nomor Surat" atau ikut saat "Terima & Teruskan"), dan masih bisa dikoreksi di Arsip Formulir.
- Hanya untuk pegawai **internal PTTUN**. Pengajuan **Satker Luar** nomornya dikosongkan (PDF: "NOMOR :" kosong, Arsip tidak menampilkan isian).
- Ketua/Sekretaris melihat nomor yang sudah diisi Kepegawaian (atau keterangan "Belum diisi Kepegawaian").
- Tab Pengaturan › Nomor Surat dihapus karena tidak dipakai lagi.

## Revisi lanjutan (v2.4) – Excel rapi, format pesan WA, link persetujuan tanpa login
- **Excel**: Laporan Cuti dan Rekap Sisa Cuti sekarang file **.xlsx asli** (bukan CSV/HTML): judul, header biru tua, garis tabel, lebar kolom pas, teks terbungkus, NIP tidak berubah jadi angka E+17, baris NIHIL diberi warna, judul tabel tetap terlihat saat digulir, rekap & kolom tanda tangan. Butuh ekstensi PHP `zip` (ZipArchive) aktif di server.
- **Pesan WhatsApp** berformat baku seperti contoh (*SURAT PERMOHONAN CUTI*, Nama, Status Pegawai, Jenis/Tanggal/Lama Cuti, Keperluan, Alamat, Nomor WhatsApp, Waktu Pengajuan, Nomor Surat, Status, Waktu Disetujui, link, Terima kasih). Dikirim ke pemroses tiap tahap dan ke pemohon setiap ada perubahan status.
- **Link langsung ke halaman persetujuan tanpa login** (`persetujuan.php?k=...`): Verifikator / Atasan / Ketua / Sekretaris bisa melihat detail, lampiran, formulir PDF, lalu langsung Terima/Setujui, Kembalikan, atau Tolak dari HP. Pemohon mendapat link untuk melihat status & formulirnya.
  - Link unik per orang & per pengajuan, hanya bisa memutuskan selama pengajuan masih di tahap orang tsb, kedaluwarsa 14 hari (link pemohon 90 hari), keputusan tercatat atas nama pemilik link. Jangan teruskan link ke orang lain.
- Logika keputusan dipindah ke `includes/aksi_cuti.php` sehingga halaman login dan link WA memakai aturan yang sama.
- Database: tabel baru `token_akses`, kolom `ajukan_cuti.tanggal_approval_atasan` (dibuat otomatis, atau pakai file `sistemcuti_sicupal_v2.sql` terbaru).

## Revisi lanjutan (v2.5) – Atasan perbantuan, Satker Luar tanpa saldo, tambah pegawai
- **Atasan Perbantuan**: di Tambah/Edit Pegawai ada pilihan baru "Atasan Perbantuan" (opsional) untuk pegawai yang diperbantukan di unit/ruangan lain. Atasan tsb **tidak ikut menyetujui**; ia baru mendapat notifikasi aplikasi + WhatsApp (berjudul "INFORMASI CUTI PEGAWAI PERBANTUAN", dengan link lihat surat) **setelah surat cuti disetujui final** oleh Ketua/Sekretaris, dan boleh membuka formulir/lampirannya. Kosongkan pilihan kalau perbantuan sudah selesai. Kolom baru: `pegawai.atasan_perbantuan_id` (dibuat otomatis, skema versi 5).
- **Satker Luar mengelola sisa cuti sendiri**: SICUPAL hanya menghubungkan pengajuan mereka ke Ketua PTTUN. Tidak ada cek saldo saat mengajukan dan tidak ada pemotongan saat disetujui. Di akun Satker Luar ada menu baru **Sisa Cuti Saya** untuk mengisi sendiri sisa cuti tahunan (3 tahun) dan sisa cuti sakit; angkanya tampil di dashboard, form pengajuan, dan tercetak di Catatan Cuti formulir. Mereka tidak muncul di Kelola Sisa Cuti Kepegawaian.
- **PDF jabatan atasan langsung**: tidak lagi terpotong sebelum koma. "Kepala Subbagian, Subbagian Tata Usaha dan Rumah Tangga" kini tercetak "Kepala Subbagian Tata Usaha dan Rumah Tangga" (dibagi 2 baris bila panjang).
- **Tambah Pegawai**: Email dan Password sekarang kosong (autofill browser dimatikan, sebelumnya terisi data Superadmin yang tersimpan di browser) dan keduanya opsional. Akun tanpa password belum bisa login (pesan: hubungi Superadmin); atur password lewat Kelola Akun & Password, yang kini menandai akun "Belum ada password".

## Revisi lanjutan (v2.6) – Watermark, format tanggal, hari libur
- **Watermark pengembang** ("Dikembangkan oleh Tim Capstone Project – Program Studi Sistem Informasi, UIN Raden Fatah Palembang / Aning Retno Prameswari, Popy Sapira, dan M. Romadhon Arif Billa 2026") tampil di: landing page sebelum login, Pengaturan › Umum (Informasi Aplikasi, baris Pengembang), sidebar semua pengguna, dan footer semua halaman beranda. Teksnya ada di `config/config.php` (`APP_PENGEMBANG_BARIS1/2`).
- **Format tanggal DD/MM/YYYY** di seluruh tampilan, pesan WhatsApp, laporan, dan tabel formulir PDF. Pengecualian: baris tempat & tanggal surat di PDF ("Palembang, 16 November 2026") tetap berbentuk surat dinas.
- **Hari libur**: lama cuti kini dihitung **hari kerja** (Sabtu, Minggu, dan hari libur nasional/cuti bersama tidak dihitung) untuk Cuti Tahunan, Sakit, dan Alasan Penting; Cuti Melahirkan, Besar, dan CLTN tetap hari kalender. Berlaku di form pengajuan (hitung langsung di layar + layar periksa kembali), server, dan Catat Cuti Manual. Pengajuan lama tidak dihitung ulang.
- **Menu baru Superadmin › Kelola Hari Libur**: tambah/edit/hapus manual (tanggal, keterangan, jenis) dan tombol **Isi Otomatis Tahun …**. Data SKB 3 Menteri 2026 dan 2027 sudah tersimpan bawaan (diisi otomatis saat pertama kali dibuka). Tahun lain: otomatis hanya libur bertanggal tetap (1 Jan, 1 Mei, 1 Jun, 17 Agu, 25 Des); libur keagamaan/cuti bersama ditambah manual setelah SKB terbit. Tabel baru `hari_libur` (skema versi 6, dibuat otomatis; ada juga di `migrasi_revisi_v2.sql`).
- Perbaikan: peringatan "melebihi sisa cuti" di form pengajuan tidak lagi salah muncul untuk akun Satker Luar.

## Revisi lanjutan (v2.7) – Input tanggal DD/MM/YYYY & kalender hari libur
- Semua kotak input tanggal (Ajukan Cuti, Catat Cuti Manual, Data Pegawai, PLH, Kelola Hari Libur) kini memakai kalender `flatpickr` yang **selalu tampil DD/MM/YYYY**, tidak lagi mengikuti bahasa browser (sebelumnya Chrome berbahasa Inggris menampilkan MM/DD/YYYY). Bisa diketik langsung, mis. `23/12/2026`. Nilai yang dikirim ke server tetap YYYY-MM-DD.
- Di kalender, Sabtu/Minggu bertanda merah dan hari libur/cuti bersama berlatar merah (arahkan kursor untuk melihat keterangannya).
- File baru: `assets/js/tanggal.js`, `assets/vendor/flatpickr/` (disimpan lokal, tidak butuh internet/CDN).
- Diuji: cuti Tahunan 23–28/12/2026 → 2 hari kerja (24 cuti bersama Natal, 25 Natal, 26–27 Sabtu–Minggu tidak dihitung); tersimpan 2 hari, saldo terpotong 2 hari, PDF "Selama 2 Hari".

## Revisi lanjutan (v2.8) – Isi pesan WA bisa diatur, istilah PNS, WA ke PLH
- **Isi Pesan WhatsApp diatur dari Superadmin**: Pengaturan › Nomor WhatsApp › kartu *Isi Pesan WhatsApp*. Pesan dibuat terpisah per penerima/role (15 pesan): Petugas Verifikasi, Atasan Langsung, Ketua, Sekretaris; pemohon (terkirim, diteruskan, disetujui, dikembalikan, ditolak); Atasan Perbantuan; PLH (ditunjuk & saat pejabat cuti); reset password; pesan tes. Format bawaan: judul "SICUPAL - ...", sapaan "Yth. ...", kalimat pembuka sesuai role, rincian cuti, link, "Terima kasih." Semua bisa diubah kata-katanya tanpa membongkar kode.
  - Sisipkan data otomatis dengan `{nama_variabel}` (tombol variabel di bawah kotak teks), pratinjau ala WhatsApp langsung berubah saat mengetik.
  - Baris yang variabelnya kosong otomatis dihilangkan (mis. *Nomor Surat* sebelum diisi).
  - Variabel wajib dicek saat simpan (`{link}` untuk pesan ke pemroses, `{password_baru}` untuk pesan password baru); variabel salah ketik diberi peringatan.
  - Tombol *Kembalikan ke Bawaan* per pesan.
  - *Kirim Tes* bisa memilih "Contoh: ..." untuk mengirim contoh pesan (data fiktif) ke nomor tes.
  - Disimpan di tabel `pengaturan` (kunci `wa_tpl_...`), tidak perlu tabel baru.
- **Istilah ASN diganti PNS** di seluruh tampilan, laporan (layar, PDF, Excel), filter, dan Data Pegawai, karena PPPK juga termasuk ASN. Nilai database `pegawai.status_kepegawaian` 'ASN' otomatis diubah ke 'PNS' (skema versi 7). Tautan lama (`?status=asn`, `kepegawaian=ASN`) tetap berfungsi.
- **WhatsApp ke PLH**: pegawai yang ditunjuk sebagai PLH di Kelola PLH langsung menerima WA "PEMBERITAHUAN PENUNJUKAN PLH" (+ notifikasi aplikasi). Setelah cuti pejabat yang digantikan disetujui final, PLH aktif yang periodenya beririsan dengan tanggal cuti menerima WA "PEMBERITAHUAN PLH - PEJABAT CUTI".

## Revisi lanjutan (v2.9) – Hapus pengajuan di Arsip & Riwayat Cuti, perbaikan Export Excel
- **Tombol Hapus** di menu *Arsip & Riwayat Cuti*, baik di tab *Daftar Formulir* maupun *Riwayat Cuti per Pegawai* (untuk Petugas Verifikasi & Superadmin).
  - Muncul jendela konfirmasi berisi rincian pengajuan; **alasan wajib diisi**.
  - Menghapus permanen pengajuan beserta riwayat persetujuan, link WA, dan file lampiran/tanda tangan live-nya.
  - Kalau cuti sudah memotong saldo, ada pilihan (bawaan: dicentang) untuk **mengembalikan sisa cuti** ke tahun asal potongannya. Cuti berstatus Dibatalkan tidak dikembalikan lagi.
  - Jejak penghapusan dicatat di tabel baru `log_hapus_cuti` (skema versi 8): siapa, kapan, alasan, saldo yang dikembalikan.
- **Export Excel Sisa Cuti error di server hosting** ("General error: 2014 Cannot execute queries while other unbuffered queries are active"): hasil query sekarang dipaksa di-buffer (includes/bootstrap.php) dan kursor ditutup setelah mengambil 1 baris di jalur export. `config/database.php` di server tidak perlu diubah.

## Revisi lanjutan (v2.10) – Aturan cuti, Kelola Sisa Cuti, PLH, tanda tangan, hapus pegawai
- **Cuti sakit tidak lagi ditolak karena sisa cuti.** "Sisa Cuti Sakit" (14 hari) kini hanya hitungan: hari di atasnya tetap boleh diambil dan ditandai *berpengaruh pada tunjangan kinerja* (di form, halaman verifikasi/persetujuan, link WA, dan Arsip). Saldo sakit dipotong maksimal sebanyak sisanya (tidak minus).
- **Aturan cuti sesuai regulasi** (`cek_aturan_cuti()` di includes/fitur.php):
  - Ditolak: Alasan Penting > 1 bulan; Besar > 3 bulan; CLTN > 3 tahun atau masa kerja < 5 tahun; Sakit PNS > 1 tahun + 6 bulan.
  - Peringatan (tetap diteruskan): cuti sakit > 14 hari wajib surat dokter pemerintah; PPPK sakit kumulatif > 30 hari kerja/tahun; cuti tahunan dengan masa kerja < 1 tahun; cuti besar meniadakan cuti tahunan tahun yang sama.
  - Form Ajukan Cuti menampilkan ringkasan aturan tiap jenis + peringatan di layar konfirmasi. Tabel aturan di Pengaturan › Jenis Cuti diperbarui.
- **Kelola Sisa Cuti**: daftar pegawai kini sama persis dengan Export Excel/PDF (hanya pegawai **aktif**, bukan Satker Luar, urut jabatan) → akun nonaktif seperti Aning/Devi/Tara tidak muncul lagi. Ada kolom No.
- **Import Sisa Cuti** mengenali baris judul sendiri dan membaca kolom berdasarkan namanya (NIP, Sisa <tahun>, Sisa Cuti Sakit) → file hasil **Export Excel** bisa langsung diedit lalu diimpor kembali. Format CSV lama tetap didukung.
- **PLH** dapat dipilih dari seluruh pegawai aktif (pejabat maupun staf).
- **Tanda tangan**: keterangan ukuran (disarankan 600 × 200 px, minimal 330 × 110 px; dicetak di kotak 28 × 9,5 mm), ukuran file tampil saat dipilih, dan gambar di PDF kini dijaga proporsinya (tidak gepeng).
- **Hapus pegawai** di Data Pegawai (Superadmin): hapus permanen akun beserta cuti, sisa cuti, PLH, notifikasi, foto, tanda tangan. Ditolak bila pegawai masih menjadi atasan pegawai lain, pernah memproses cuti pegawai lain, akun sendiri, atau Superadmin terakhir. Jejak di tabel baru `log_hapus_pegawai` (skema versi 9).

## Revisi lanjutan (v2.11) – Wajib unggah tanda tangan sebelum mengajukan/menyetujui cuti
- **Ajukan Cuti**: bila scan tanda tangan belum diunggah, muncul peringatan merah di atas form dengan tombol *Unggah Tanda Tangan Sekarang*, dan tombol *Periksa & Ajukan* dinonaktifkan. Pengajuan yang dipaksa terkirim tetap ditolak di server (pegawai/proses_ajukan_cuti.php) dan tidak tersimpan.
- **Menyetujui cuti** (Atasan Langsung, Ketua, Sekretaris, juga lewat link WA persetujuan.php): tombol *Setujui* dinonaktifkan dengan keterangan bila penyetuju belum punya tanda tangan; dicek juga di server (`aksi_atasan`, `aksi_pejabat`). Tombol Kembalikan/Tolak tetap bisa dipakai. Petugas Verifikasi tidak dicek karena tidak menandatangani formulir.
- **Pengingat global**: setiap pengguna yang belum mengunggah tanda tangan melihat pengingat kuning di atas halaman dengan tautan langsung ke Profil › Tanda Tangan.
- Fungsi baru di includes/fitur.php: `punya_tanda_tangan()`, `pesan_wajib_ttd()`, `tombol_setujui_html()`.

## Revisi lanjutan (v2.12–v2.13) – QR tanda tangan di formulir cuti
- **QR dibuat sendiri oleh aplikasi** (file baru `includes/qrcode.php`, PHP murni, tanpa layanan/API luar dan tanpa ekstensi GD). QR digambar langsung di PDF oleh FPDF.
- **Letak (v2.13)**: di dalam kotak tanda tangan bagian **VII (Atasan Langsung)** dan **VIII (Ketua/Sekretaris)**, di antara jabatan dan nama, menggantikan gambar scan tanda tangan pejabat. Tanda tangan pemohon (bagian VI) tetap memakai scan tanda tangan.
- **Isi QR saat dipindai**: `Surat telah ditandatangani.` / `Jenis Surat: Formulir Cuti ...` / `Tanggal TTD: ...`. Bila cuti kemudian dibatalkan, ditambah `Status: cuti DIBATALKAN`.
- **Kapan muncul**: hanya bila pejabat itu sudah menekan **Setujui** di sistem. Tidak muncul untuk data **Catat Cuti Manual**; di sana tetap gambar tanda tangan.
- Tanggal TTD Atasan dari `tanggal_approval_atasan`, Pejabat dari `tanggal_disetujui` (kolom sudah ada).

## Revisi lanjutan (v2.13) – Edit masa kerja di Data Pegawai
- Form **Tambah/Edit Pegawai** punya bagian baru **Masa Kerja (dari Kenaikan Pangkat terakhir)**: *Masa kerja KP (tahun, bulan)* dan *TMT masa kerja tersebut*, lengkap dengan pratinjau "Masa kerja hari ini" dan tombol Kosongkan.
- Bila diisi, masa kerja = **masa kerja KP + lama sejak TMT**, bertambah otomatis setiap hari. Hasilnya dipakai di semua tempat: Data Pegawai, dashboard, profil, form Ajukan Cuti, formulir PDF, serta pengecekan masa kerja (cuti tahunan 1 tahun, cuti besar 5 tahun).
- Bila dikosongkan, masa kerja kembali dihitung seperti sebelumnya (TMT pengangkatan → NIP → tanggal mulai kerja).
- Database: 3 kolom baru di tabel `pegawai` (`mk_kp_tahun`, `mk_kp_bulan`, `tmt_mk_kp`), dibuat **otomatis** (versi skema 10). Cadangan manual: `migrasi_v10_masa_kerja.sql`.

## Revisi lanjutan (v2.14) – QR lebih mudah dipindai & scan surat untuk Catat Cuti Manual
- **QR tanda tangan diperbesar** dari ±10 mm menjadi ±16 mm. Kotak tanda tangan bagian VII dan VIII dipertinggi 4 mm (blok VIII ikut turun 4 mm; catatan N/N-1/N-2 formulir PPPK dipindah ke ruang kosong kiri bawah blok VIII). Isi QR diringkas supaya kotak-kotaknya lebih besar (±0,4 mm):
  `Surat telah ditandatangani` / `Jenis Surat: Cuti Tahunan` / `Tanggal TTD: 05-03-2026`.
- **Catat Cuti Manual**: kolom baru **Scan Surat Cuti yang Sudah Ditandatangani** (wajib, PDF/JPG/PNG, maks 5 MB).
- **Tombol PDF** (Arsip, Riwayat Cuti per Pegawai, riwayat Catat Cuti Manual, dan halaman pegawai) untuk data manual sekarang **membuka scan surat aslinya**, bukan formulir buatan sistem. Formulir buatan sistem masih bisa dibuka dengan menambahkan `&formulir=1` di alamat.
- Data manual lama yang belum punya scan: tombol **Unggah Scan** di Arsip / riwayat Catat Cuti Manual (berubah menjadi **Ganti Scan** setelah diunggah). Scan juga muncul di kolom Lampiran.
- File baru `verifikator/unggah_dokumen_manual.php`. Kolom baru `ajukan_cuti.dokumen_manual` dibuat **otomatis** (versi skema 11); cadangan manual `migrasi_v11_dokumen_manual.sql`. Scan ikut terhapus saat data cutinya dihapus.

## Revisi lanjutan (v2.15) – Kelola PLH: Hakim Tinggi & pegawai lain bisa dipilih
- Kolom **"Pejabat yang berhalangan"** sekarang memuat **seluruh pegawai aktif** (dikelompokkan: *Pejabat / Atasan* dulu, lalu *Pegawai lain (mis. Hakim Tinggi)*), bukan hanya Atasan/Ketua/Sekretaris.
- Kedua dropdown (yang berhalangan & PLH) punya **kolom pencarian**: ketik nama/jabatan (mis. "Hakim Tinggi"), pilihan langsung tersaring.
- Petunjuk di halaman: untuk **Plh. Ketua** (Ketua berhalangan digantikan Hakim Tinggi) pilih *Ketua* di kolom "Pejabat yang berhalangan" dan *Hakim Tinggi* di kolom "Ditunjuk sebagai PLH".
- Bila yang berhalangan bukan Atasan/Ketua/Sekretaris, PLH berlaku untuk bawahan langsung orang tersebut; kalau ia tidak punya bawahan, muncul catatan bahwa PLH tidak akan menerima pengajuan untuk diproses.

## Revisi lanjutan (v2.16) – Penangguhan oleh Ketua, sinkron bagian VII, rekap pegawai cuti
- **Tombol Tangguhkan** di halaman Persetujuan Akhir Ketua (di samping Batal) dan di link WhatsApp Ketua. Klik → muncul panel unggah **Surat Penangguhan Cuti (wajib, PDF/JPG/PNG maks 5 MB)**; alasan penangguhan wajib diisi di kolom Catatan.
  Status menjadi **Ditangguhkan**, sisa cuti **tidak dipotong**, pemohon menerima notifikasi + WhatsApp (template baru "Cuti ditangguhkan" di Pengaturan › Nomor WhatsApp › Isi pesan).
  Surat penangguhan bisa dibuka dari detail pengajuan, link WA, dan tombol **Surat Penangguhan** di Arsip. Pegawai bisa **Ajukan Ulang** dari pengajuan yang ditangguhkan.
- **Bagian VII disamakan dengan bagian VIII** bila atasan langsung pegawai = Ketua (mis. Hakim Tinggi): kalau Ketua tidak menyetujui / menangguhkan / mengembalikan, bagian VII ikut tercentang sama. Data lama juga ikut benar saat formulir dicetak ulang. Sebelum Ketua memutuskan, bagian VII dibiarkan kosong.
- **QR tanda tangan** dicetak untuk setiap keputusan final (Disetujui, Tidak Disetujui, Ditangguhkan). Untuk Tidak Disetujui/Ditangguhkan, isi QR ditambah baris "Keputusan: ...".
- **Dashboard Ketua & Petugas Verifikasi**: kartu **Rekap Pegawai Cuti** — jumlah pegawai cuti hari ini (+ persentase dari pegawai aktif), jumlah pegawai cuti bulan ini, yang mulai cuti 7 hari ke depan, serta **kalender bulanan** (persentase & jumlah per hari kerja, abu-abu = akhir pekan/libur, bisa pindah bulan, klik tanggal untuk melihat nama pegawai).
- Skema database versi 12: kolom `ajukan_cuti.dokumen_penangguhan` dibuat otomatis (cadangan manual: `migrasi_v12_penangguhan.sql`).

## Revisi lanjutan (v2.17) – Hasil pindai QR tanda tangan tampil di dalam SICUPAL
- QR di kotak tanda tangan (bagian VII & VIII) sekarang berisi **alamat halaman verifikasi SICUPAL** (`/q/?<kode>`), bukan teks lepas. Saat dipindai HP, langsung terbuka halaman **Verifikasi Tanda Tangan** (tanpa login) yang menampilkan: status (Tanda Tangan Sah / Cuti Dibatalkan / Belum Ditandatangani / Tidak Terverifikasi), jenis surat, nomor surat, keputusan, penandatangan & jabatannya, tanggal-jam tanda tangan, pemohon (NIP disamarkan), dan tanggal cuti.
- Data dibaca langsung dari database, jadi kalau cuti kemudian dibatalkan/dihapus, hasil pindai ikut menunjukkannya.
- Kode di QR dibuat dari kunci rahasia aplikasi (HMAC, disimpan otomatis di tabel `pengaturan` dengan kunci `qr_ttd_rahasia`) sehingga tidak bisa ditebak atau dipalsukan. **Jangan menghapus baris `qr_ttd_rahasia`**, karena QR pada formulir yang sudah dicetak tidak akan terverifikasi lagi.
- Alamat dibuat pendek supaya QR cukup versi 3 (modul lebih besar, lebih mudah dipindai).
- File baru: `ttd.php` dan `q/index.php`.

## Revisi lanjutan (v2.18) – Cuti di Luar Tanggungan Negara (CLTN) dihapus
- CLTN dihapus dari dropdown **Ajukan Cuti** dan **Catat Cuti Manual**, dari filter jenis cuti di **Arsip & Riwayat Cuti** dan **Laporan Cuti**, dari tabel **Jenis Cuti yang Berlaku** (Pengaturan), serta dari keterangan di **Kelola Hari Libur**.
- Server ikut menolak: pengajuan/pencatatan dengan jenis CLTN dibalas "Jenis cuti tidak valid", aturan & peringatan CLTN di formulir pengajuan dihapus, dan isian "cuti di luar negeri" (yang hanya muncul untuk CLTN) tidak ditampilkan lagi.
- **Formulir cetak PNS (Lampiran II SE Sekma 13/2019) tidak diubah**: baris "6. CUTI DI LUAR TANGGUNGAN NEGARA" adalah bagian baku formulir resmi, jadi tetap tercetak (kosong, tidak pernah tercentang).
- Data CLTN lama (bila ada) tetap bisa dibuka, dicetak, dan dihitung dengan benar.
