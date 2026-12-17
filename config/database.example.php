<?php
/**
 * SICUPAL - config/database.php
 *
 * Koneksi database menggunakan PDO + prepared statement.
 * PDO tersedia sejak PHP 5.1, aman untuk PHP 5.4.16.
 *
 * PENTING: Ganti nilai di bawah ini sesuai kredensial server PTTUN
 * sebelum deploy. JANGAN commit file ini dengan password produksi
 * ke repository publik.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

define('DB_HOST', 'localhost');
define('DB_NAME', 'sistemcuti'); // database lokal untuk testing (hasil import SICUPAL_lengkap_siap_import.sql)
define('DB_USER', 'isi_user');                // default XAMPP; ganti sesuai server produksi PTTUN nanti
define('DB_PASS', 'isi_password');                    // default XAMPP; ganti sesuai server produksi PTTUN nanti
define('DB_CHARSET', 'utf8mb4');

/**
 * Mengembalikan koneksi PDO singleton.
 * Return value TANPA type declaration (PHP 5.4 tidak mendukungnya).
 */
function get_db()
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        );

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            // Samakan zona waktu sesi MySQL dengan PHP (WIB, UTC+7). Tanpa ini NOW() dan
            // kolom TIMESTAMP (mis. notifikasi.created_at) mengikuti zona waktu server MySQL
            // yang di hosting biasanya UTC, sehingga tampil selisih 7 jam.
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (PDOException $e) {
            // Jangan pernah menampilkan detail error DB ke user di production
            if (defined('APP_ENV') && APP_ENV === 'development') {
                exit('Koneksi database gagal: ' . $e->getMessage());
            }
            error_log('SICUPAL DB ERROR: ' . $e->getMessage());
            exit('Terjadi kesalahan sistem. Silakan hubungi administrator.');
        }
    }

    return $pdo;
}
