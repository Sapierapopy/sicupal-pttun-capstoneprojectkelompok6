<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/index.php');
}

csrf_require_valid();

$nip = isset($_POST['nip']) ? trim($_POST['nip']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';

if ($nip === '' || $password === '') {
    flash_set('error', 'NIP dan password wajib diisi.');
    redirect('/index.php');
}

// Validasi format dasar NIP (hanya angka, panjang wajar) sebelum ke query
if (!preg_match('/^([0-9]{5,25}|[A-Za-z][A-Za-z0-9._-]{2,29})$/', $nip)) {
    flash_set('error', 'Format NIP atau username tidak valid.');
    redirect('/index.php');
}

// --- Rate limiting sederhana berbasis session (mitigasi brute force) ---
if (empty($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_attempts_ts'] = time();
}
if ((time() - $_SESSION['login_attempts_ts']) > 300) {
    // reset window setiap 5 menit
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_attempts_ts'] = time();
}
if ($_SESSION['login_attempts'] >= 8) {
    flash_set('error', 'Terlalu banyak percobaan login gagal. Coba lagi beberapa menit lagi.');
    redirect('/index.php');
}

$hasil = auth_login($nip, $password);

if (!$hasil['success']) {
    $_SESSION['login_attempts']++;
    flash_set('error', $hasil['message']);
    redirect('/index.php');
}

unset($_SESSION['login_attempts']);
unset($_SESSION['login_attempts_ts']);

flash_set('success', 'Selamat datang, ' . current_user_nama_aman() . '!');
redirect(auth_landing_path());

/**
 * Helper kecil khusus file ini: nama user untuk pesan sambutan, sudah di-escape.
 */
function current_user_nama_aman()
{
    $user = current_user();
    return e($user['nama']);
}