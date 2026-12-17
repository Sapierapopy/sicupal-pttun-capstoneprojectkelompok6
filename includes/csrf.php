<?php
/**
 * SICUPAL - includes/csrf.php
 *
 * Proteksi CSRF sederhana berbasis token di session.
 * random_bytes() tersedia sejak PHP 7 -> TIDAK dipakai.
 * Untuk PHP 5.4 kita pakai openssl_random_pseudo_bytes() (ext-openssl,
 * hampir selalu aktif di hosting cPanel) dengan fallback ke mt_rand().
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

function csrf_generate_token()
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes(32);
    } else {
        // Fallback jika ekstensi openssl tidak ada (kurang ideal tapi tetap acak)
        $bytes = '';
        for ($i = 0; $i < 32; $i++) {
            $bytes .= chr(mt_rand(0, 255));
        }
    }
    return bin2hex($bytes);
}

/**
 * Ambil token CSRF untuk form saat ini. Membuat token baru jika belum ada.
 */
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = csrf_generate_token();
    }
    return $_SESSION['csrf_token'];
}

/**
 * Cetak hidden input CSRF, dipakai di dalam <form>.
 */
function csrf_field()
{
    $token = csrf_token();
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verifikasi token CSRF dari POST. Panggil di awal setiap proses POST.
 * Mengembalikan true/false (bukan void/typed).
 */
function csrf_verify()
{
    $posted = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    $stored = isset($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';

    if (empty($posted) || empty($stored)) {
        return false;
    }

    // hash_equals() tersedia sejak PHP 5.6 -> TIDAK bisa dipakai di 5.4.
    // Gunakan perbandingan waktu-konstan manual sebagai gantinya.
    return csrf_hash_equals($stored, $posted);
}

/**
 * Implementasi hash_equals() manual (timing-safe string compare)
 * karena hash_equals() baru ada di PHP 5.6+.
 */
function csrf_hash_equals($known, $user)
{
    if (!is_string($known) || !is_string($user)) {
        return false;
    }

    $lenKnown = strlen($known);
    $lenUser = strlen($user);

    if ($lenKnown !== $lenUser) {
        // Tetap looping agar waktu eksekusi tidak membocorkan info panjang string
        $diff = 1;
    } else {
        $diff = 0;
    }

    $len = max($lenKnown, $lenUser);
    for ($i = 0; $i < $len; $i++) {
        $charKnown = ($i < $lenKnown) ? $known[$i] : "\0";
        $charUser = ($i < $lenUser) ? $user[$i] : "\0";
        $diff |= (ord($charKnown) ^ ord($charUser));
    }

    return ($diff === 0);
}

/**
 * Wajib dipanggil di baris pertama setiap file *proses* (POST handler).
 * Menghentikan eksekusi jika token tidak valid.
 */
function csrf_require_valid()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_verify()) {
            http_response_code(403);
            exit('Sesi form tidak valid atau kedaluwarsa (CSRF). Silakan muat ulang halaman dan coba lagi.');
        }
    }
}
