<?php
/**
 * SICUPAL - includes/password_compat.php
 *
 * password_hash() dan password_verify() baru tersedia native di PHP 5.5+.
 * Server PTTUN memakai PHP 5.4.16, sehingga kita sediakan implementasi
 * kompatibel sendiri berbasis crypt() + Blowfish (bcrypt), mengikuti
 * pendekatan yang sama dengan library resmi "password_compat".
 *
 * PENTING: fungsi di sini diberi akhiran _compat agar tidak bentrok jika
 * suatu saat aplikasi dipindah ke PHP >= 5.5 yang sudah punya fungsi asli.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

if (!function_exists('sicupal_password_hash')) {
    function sicupal_password_hash($password, $cost)
    {
        if (!defined('CRYPT_BLOWFISH') || CRYPT_BLOWFISH != 1) {
            // Server tidak mendukung bcrypt sama sekali (sangat jarang di hosting modern)
            error_log('SICUPAL: CRYPT_BLOWFISH tidak tersedia di server ini.');
            return false;
        }

        if (empty($cost)) {
            $cost = 10;
        }

        if (function_exists('openssl_random_pseudo_bytes')) {
            $rawSalt = openssl_random_pseudo_bytes(16);
        } else {
            $rawSalt = '';
            for ($i = 0; $i < 16; $i++) {
                $rawSalt .= chr(mt_rand(0, 255));
            }
        }

        $salt = base64_encode($rawSalt);
        $salt = str_replace('+', '.', $salt);
        $salt = substr($salt, 0, 22);

        $hashFormat = sprintf('$2y$%02d$', $cost);
        $hash = crypt($password, $hashFormat . $salt);

        if (!is_string($hash) || strlen($hash) < 60) {
            return false;
        }

        return $hash;
    }
}

if (!function_exists('sicupal_password_verify')) {
    function sicupal_password_verify($password, $hash)
    {
        if (!is_string($password) || !is_string($hash) || $hash === '') {
            return false;
        }

        $result = crypt($password, $hash);

        if (!is_string($result) || strlen($result) !== strlen($hash) || strlen($result) <= 13) {
            return false;
        }

        return csrf_hash_equals($hash, $result);
    }
}

/**
 * Deteksi apakah suatu string sudah berupa hash bcrypt (dimulai $2y$/$2a$/$2b$)
 * atau masih password plaintext lama (data existing sebelum migrasi).
 */
if (!function_exists('sicupal_is_bcrypt_hash')) {
    function sicupal_is_bcrypt_hash($value)
    {
        return (bool) preg_match('/^\$2[aby]\$\d{2}\$/', (string) $value);
    }
}
