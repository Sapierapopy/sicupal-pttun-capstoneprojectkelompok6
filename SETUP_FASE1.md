# SICUPAL — Setup Fase 1 (Foundation PHP Native)

## Yang sudah ada di paket ini
- Struktur folder PHP native (tanpa framework), aman untuk PHP 5.4.16.
- Koneksi database PDO + prepared statement (`config/database.php`).
- Session aman (httponly cookie, auto-logout idle, regenerate ID saat login).
- CSRF protection di semua form POST.
- Login/logout dengan upgrade password plaintext → bcrypt otomatis saat
  user berhasil login pertama kali (tidak mengubah password siapa pun secara
  paksa/massal — hanya saat mereka login dengan password lama yang benar).
- Role berbasis flag (bisa gabungan: seseorang bisa jadi Atasan **dan**
  Verifikator sekaligus, sesuai struktur organisasi nyata).
- Layout dasar bertema navy-putih-biru muda (`assets/css/style.css`).
- Dashboard placeholder untuk 5 kapabilitas: pegawai, verifikator, atasan,
  ketua, superadmin — supaya alur login → dashboard bisa langsung dites.
- File upload lama (tanda tangan, surat sakit, foto profil) sudah disalin
  ke `uploads/` — **tidak ada data lama yang hilang**.
- Proteksi `.htaccess`: folder `config/` dan `includes/` tidak bisa diakses
  langsung dari browser; folder `uploads/` tidak bisa mengeksekusi file PHP.

## Langkah setup

1. **Jalankan migrasi database** — file `migrasi_sicupal_fase1.sql` (di luar
   folder `sicupal/`) terhadap database `pttunpalembang_cuti` yang **sudah
   ada**. Ini HANYA menambah kolom/enum dan memperbaiki beberapa flag role
   sesuai struktur organisasi yang sudah kita sepakati — tidak menghapus
   apa pun.
   ```
   mysql -u root -p pttunpalembang_cuti < migrasi_sicupal_fase1.sql
   ```
   atau import lewat phpMyAdmin.

2. **Isi kredensial database** di `config/database.php`:
   ```php
   define('DB_USER', 'root');   // ganti sesuai server
   define('DB_PASS', '');       // ganti sesuai server
   ```

3. **Upload folder `sicupal/`** ke webroot server PHP 5.4.16 (isi folder ini
   yang jadi root domain, bukan folder `public/` seperti aplikasi lama).

4. **Set `APP_ENV`** di `config/config.php` menjadi `'production'` sebelum
   benar-benar live (supaya detail error tidak ditampilkan ke pengguna).

5. Buka `index.php` di browser → otomatis redirect ke halaman login.

## Cara tes

Gunakan NIP & password yang SAMA seperti aplikasi lama (data pegawai tidak
diubah, hanya ditambah kolom baru). Password lama (plaintext) akan tetap
bisa dipakai untuk login — begitu berhasil, sistem otomatis meng-upgrade
password akun tersebut ke bcrypt di belakang layar.

Coba login dengan beberapa akun berbeda untuk melihat menu sidebar berubah
sesuai kapabilitas:
- **Pegawai biasa** → hanya menu "Menu Saya"
- **Muhammad Abdullah** (Kasubbag Kepegawaian & TI) → menu "Menu Saya" +
  "Verifikasi Kepegawaian" + "Atasan" (dia py kedua kapabilitas sekaligus)
- **Hary Yuliansyah** → menu "Menu Saya" + "Verifikasi Kepegawaian" +
  "Superadmin"
- **A. Syaifullah (Ketua)** → menu "Menu Saya" + "Ketua"

## Yang BELUM ada (menyusul Fase 2–10)
Form pengajuan cuti, daftar/riwayat cuti, sisa cuti, modul verifikasi,
approval atasan/ketua, CRUD pegawai superadmin, notifikasi, PDF form cuti,
dan finalisasi dashboard dengan data & statistik asli — semua ini adalah
dashboard **placeholder** di fase ini, sesuai rencana bertahap agar tidak
boros context/waktu.

## Catatan keamanan yang WAJIB dibaca sebelum lanjut ke server produksi
- Jangan lupa ganti `DB_USER`/`DB_PASS` dan set `APP_ENV` ke `production`.
- Folder `config/` dan `includes/` sudah diblok `.htaccess`, tapi pastikan
  module `mod_rewrite`/`mod_authz_core` Apache di server PTTUN aktif agar
  `.htaccess` benar-benar berfungsi — tes langsung akses
  `https://domain/config/database.php` dari browser, harus muncul
  "Forbidden", bukan isi file.
