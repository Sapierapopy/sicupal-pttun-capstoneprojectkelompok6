<?php
/**
 * SICUPAL - includes/session.php
 *
 * Inisialisasi session yang aman untuk PHP 5.4.16.
 * - session cookie httponly (mencegah akses via JS / XSS)
 * - session cookie secure otomatis jika HTTPS terdeteksi
 * - regenerate ID setelah login (mencegah session fixation) dilakukan
 *   terpisah di includes/auth.php pada saat login berhasil
 * - auto logout jika tidak aktif melebihi SESSION_LIFETIME
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

function sicupal_session_start()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');

    session_name(SESSION_NAME);

    session_set_cookie_params(
        0,          // expire saat browser ditutup
        '/',        // path
        '',         // domain (biarkan default)
        $isHttps,   // secure: hanya true jika HTTPS
        true        // httponly: WAJIB true
    );

    session_start();

    // ---- Auto logout jika idle terlalu lama ----
    $now = time();
    if (isset($_SESSION['last_activity'])) {
        if (($now - $_SESSION['last_activity']) > SESSION_LIFETIME) {
            $_SESSION = array();
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }
            session_destroy();
            session_start();
        }
    }
    $_SESSION['last_activity'] = $now;
}

/**
 * Regenerate session ID (dipanggil setelah login sukses untuk
 * mencegah session fixation attack).
 */
function sicupal_session_regenerate()
{
    session_regenerate_id(true);
}
