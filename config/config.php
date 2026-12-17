<?php
/**
 * SICUPAL - Sistem Informasi Cuti PTTUN Palembang
 * config/config.php
 *
 * Konfigurasi umum aplikasi. Aman untuk PHP 5.4.16 (tanpa type-hint,
 * tanpa return type, tanpa null coalescing, tanpa fitur PHP 7/8 lainnya).
 */

// Cegah akses langsung file ini dari browser
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

date_default_timezone_set('Asia/Jakarta');

// -----------------------------------------------------------------
// INFORMASI APLIKASI
// -----------------------------------------------------------------
define('APP_NAME', 'SICUPAL');
define('APP_FULLNAME', 'Sistem Informasi Cuti PTTUN Palembang');
define('APP_VERSION', '1.0.0');
// Watermark pengembang (ditampilkan di landing page, sidebar, footer, dan Pengaturan)
define('APP_PENGEMBANG_BARIS1', 'Dikembangkan oleh Tim Capstone Project – Program Studi Sistem Informasi, UIN Raden Fatah Palembang, bersama PTTUN Palembang');
define('APP_PENGEMBANG_BARIS2', 'Aning Retno Prameswari, Popy Sapira, dan M. Romadhon Arif Billa 2026');

// Ubah sesuai lokasi deploy sebenarnya (tanpa trailing slash)
// Contoh produksi: 'https://cuti.pttun-palembang.go.id'
if (!defined('BASE_URL')) {
    $protokol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';

    // -------------------------------------------------------------
    // APP_BASE_PATH: isi kalau aplikasi diletakkan di SUBFOLDER,
    // misalnya untuk testing lokal di http://localhost/sicupal/
    // maka APP_BASE_PATH harus diisi '/sicupal' (TANPA trailing slash).
    //
    // Kalau nanti di server produksi PTTUN aplikasi ini jadi root
    // domain (misal https://cuti.pttun-palembang.go.id/ langsung),
    // kosongkan saja jadi ''.
    // -------------------------------------------------------------
    define('APP_BASE_PATH', '/sicupal');

    define('BASE_URL', $protokol . $host . APP_BASE_PATH);
}

// -----------------------------------------------------------------
// PATH DASAR APLIKASI
// -----------------------------------------------------------------
define('ROOT_PATH', dirname(dirname(__FILE__)));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('UPLOAD_TTD_PATH', UPLOAD_PATH . '/tanda_tangan');
define('UPLOAD_TTD_LIVE_PATH', UPLOAD_PATH . '/tanda_tangan_live');
define('UPLOAD_SURAT_SAKIT_PATH', UPLOAD_PATH . '/surat_sakit');
define('UPLOAD_FOTO_PATH', UPLOAD_PATH . '/foto_profile');

define('UPLOAD_TTD_URL', BASE_URL . '/uploads/tanda_tangan');
define('UPLOAD_TTD_LIVE_URL', BASE_URL . '/uploads/tanda_tangan_live');
define('UPLOAD_SURAT_SAKIT_URL', BASE_URL . '/uploads/surat_sakit');
define('UPLOAD_FOTO_URL', BASE_URL . '/uploads/foto_profile');

// -----------------------------------------------------------------
// BATAS UPLOAD
// -----------------------------------------------------------------
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2 MB
define('ALLOWED_UPLOAD_EXT', 'pdf,jpg,jpeg,png');

// -----------------------------------------------------------------
// SESSION
// -----------------------------------------------------------------
define('SESSION_NAME', 'SICUPAL_SESSID');
define('SESSION_LIFETIME', 60 * 60 * 4); // 4 jam tidak aktif -> logout otomatis

// -----------------------------------------------------------------
// MODE APLIKASI: 'development' menampilkan error detail, 'production' tidak.
// WAJIB diubah ke 'production' saat deploy ke server PTTUN.
// -----------------------------------------------------------------
define('APP_ENV', 'production');

/**
 * Kunci enkripsi untuk data sensitif yang perlu bisa dibaca-ulang (BUKAN
 * password login yang di-hash satu arah) -- saat ini dipakai untuk
 * passphrase akun BSrE tiap pejabat (lihat includes/functions.php:
 * bsre_enkripsi/bsre_dekripsi). GANTI nilai ini dengan string acak
 * panjang milik PTTUN sendiri sebelum dipakai di produksi, dan JANGAN
 * pernah dibagikan/di-commit ke tempat publik. Kalau nilai ini berubah
 * setelah ada data tersimpan, data lama tidak akan bisa didekripsi lagi.
 */
define('BSRE_ENCRYPTION_KEY', 'GANTI_DENGAN_STRING_ACAK_PANJANG_MILIK_PTTUN_SENDIRI');

// Config gateway WA (poin 14) -- OPSIONAL. Kalau file belum dibuat
// (masih .example), notify_wa() otomatis diam-diam tidak melakukan apa
// pun, jadi aman meski file ini belum ada.
if (is_readable(dirname(__FILE__) . '/wa_config.php')) {
    require_once dirname(__FILE__) . '/wa_config.php';
}

if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1'); // v2.22: error tidak tampil di layar, tetap dicatat di log server
}
