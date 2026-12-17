<?php
/**
 * SICUPAL - includes/auth.php
 *
 * Autentikasi & manajemen role di session.
 *
 * PERUBAHAN PENTING dari aplikasi lama:
 * Aplikasi lama memaksa SATU "peran" eksklusif per user (pegawai/admin/
 * ketua/superadmin) berdasarkan prioritas flag. Ini bermasalah karena
 * di struktur nyata, seorang Kepala Subbagian bisa sekaligus:
 *   - Atasan (untuk approval bawahannya)
 *   - Verifikator kepegawaian
 *   - DAN tetap seorang pegawai yang berhak mengajukan cuti untuk dirinya
 *     sendiri.
 * Karena itu SICUPAL menyimpan SEMUA flag kapabilitas di session,
 * bukan satu "peran" tunggal. Setiap pegawai SELALU punya akses ke
 * menu "Pegawai" (ajukan cuti untuk diri sendiri), ditambah menu lain
 * sesuai flag yang dimiliki.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

/**
 * Proses login. Mengembalikan array('success' => bool, 'message' => string).
 * Password diverifikasi terhadap kolom `password` di database:
 * - Jika sudah berupa hash bcrypt -> verifikasi langsung.
 * - Jika masih plaintext (data lama) -> bandingkan timing-safe, lalu
 *   otomatis di-upgrade ke bcrypt SETELAH login berhasil (hanya akun
 *   yang login dengan password benar yang ter-upgrade, bukan massal).
 */
function auth_login($nip, $password)
{
    $db = get_db();

    $stmt = $db->prepare('SELECT * FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmt->bindValue(':nip', $nip, PDO::PARAM_STR);
    $stmt->execute();
    $user = $stmt->fetch();

    if (!$user) {
        return array('success' => false, 'message' => 'NIP tidak ditemukan.');
    }

    $storedPassword = $user['password'];
    if ($storedPassword === null || $storedPassword === '') {
        return array('success' => false, 'message' => 'Akun ini belum memiliki password. Hubungi Superadmin untuk mengaturnya.');
    }
    $passwordValid = false;
    $perluRehash = false;

    if (sicupal_is_bcrypt_hash($storedPassword)) {
        $passwordValid = sicupal_password_verify($password, $storedPassword);
    } else {
        $passwordValid = csrf_hash_equals($storedPassword, $password);
        if ($passwordValid) {
            $perluRehash = true;
        }
    }

    if (!$passwordValid) {
        error_log('SICUPAL LOGIN GAGAL untuk NIP: ' . $nip);
        return array('success' => false, 'message' => 'NIP atau password salah.');
    }

    if (isset($user['status_aktif']) && (int) $user['status_aktif'] === 0) {
        return array('success' => false, 'message' => 'Akun ini sudah dinonaktifkan. Hubungi Superadmin.');
    }

    if ($perluRehash) {
        $hashBaru = sicupal_password_hash($password, 10);
        if ($hashBaru !== false) {
            $stmtUpdate = $db->prepare('UPDATE pegawai SET password = :password WHERE id = :id');
            $stmtUpdate->bindValue(':password', $hashBaru, PDO::PARAM_STR);
            $stmtUpdate->bindValue(':id', $user['id'], PDO::PARAM_INT);
            $stmtUpdate->execute();
        }
    }

    auth_set_session($user);
    sicupal_session_regenerate();

    return array('success' => true, 'message' => 'Login berhasil.');
}

/**
 * Simpan seluruh data & flag kapabilitas user ke session.
 */
function auth_set_session($user)
{
    $jabatan = strtolower(trim($user['jabatan']));

    // Exact-match sesuai logika existing: hanya Ketua PTTUN Palembang
    // sendiri (jabatan == "ketua" persis) yang dianggap Ketua, BUKAN
    // baris "Ketua Pengadilan ... lainnya" yang ada di tabel pegawai
    // (data eksternal, bukan pengguna aplikasi ini).
    // Satker Luar (mis. Ketua PTUN tingkat pertama yang mengajukan izin/cuti
    // ke Ketua PTTUN) TIDAK PERNAH dianggap Ketua/Sekretaris PTTUN walaupun
    // jabatannya diawali kata "Ketua" (poin revisi 16).
    $isSatkerLuar = isset($user['is_satker_luar']) && (int) $user['is_satker_luar'] === 1;
    $isKetua = !$isSatkerLuar && ((int) $user['is_pejabat'] === 1) && (strpos($jabatan, 'ketua') === 0);
    $isSekretaris = !$isSatkerLuar && ((int) $user['is_pejabat'] === 1) && (strpos($jabatan, 'sekretaris') === 0);

    $_SESSION['auth'] = array(
        'id'             => (int) $user['id'],
        'nip'            => $user['nip'],
        'nama'           => $user['nama'],
        'jabatan'        => $user['jabatan'],
        'unit_kerja'     => $user['unit_kerja'],
        'atasan_id'      => $user['atasan_id'],
        'foto_profile'   => $user['foto_profile'],
        'tanda_tangan'   => $user['tanda_tangan'],
        'is_ketua'       => $isKetua,
        'is_sekretaris'  => $isSekretaris,
        'is_atasan'      => ((int) $user['is_atasan'] === 1),
        'is_superadmin'  => ((int) $user['is_admin'] === 1),
        'is_verifikator' => isset($user['is_verifikator']) ? ((int) $user['is_verifikator'] === 1) : false,
        'status_kepegawaian' => isset($user['status_kepegawaian']) ? $user['status_kepegawaian'] : 'PNS',
        'is_satker_luar' => $isSatkerLuar,
        'logged_in'      => true,
    );
}

/**
 * Ambil data user yang sedang login (array), atau null jika belum login.
 */
function current_user()
{
    if (empty($_SESSION['auth']) || empty($_SESSION['auth']['logged_in'])) {
        return null;
    }
    segarkan_peran_dari_database();
    if (empty($_SESSION['auth']) || empty($_SESSION['auth']['logged_in'])) {
        return null; // akun dinonaktifkan di tengah sesi
    }
    return $_SESSION['auth'];
}

/**
 * Baca ulang peran (Atasan, Verifikator, Superadmin, Ketua, Sekretaris)
 * dari database SEKALI per permintaan halaman, supaya perubahan centang
 * peran di Data Pegawai langsung berlaku tanpa pengguna harus logout dan
 * login ulang. Kalau akun sudah dihapus/dinonaktifkan, sesi diakhiri.
 */
function segarkan_peran_dari_database()
{
    static $sudah = false;
    if ($sudah) {
        return;
    }
    $sudah = true;
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT * FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmt->execute(array(':nip' => $_SESSION['auth']['nip']));
        $row = $stmt->fetch();
    } catch (Exception $e) {
        return; // kalau database bermasalah, tetap pakai data sesi
    }
    if (!$row) {
        return;
    }
    if (isset($row['status_aktif']) && (int) $row['status_aktif'] === 0) {
        // Akun dinonaktifkan Superadmin -> sesi langsung berakhir.
        unset($_SESSION['auth']);
        flash_set('error', 'Akun Anda sudah dinonaktifkan. Hubungi Superadmin.');
        return;
    }
    $jabatan = strtolower(trim($row['jabatan']));
    $isSatkerLuar = isset($row['is_satker_luar']) && (int) $row['is_satker_luar'] === 1;
    $isPejabat = !$isSatkerLuar && isset($row['is_pejabat']) && (int) $row['is_pejabat'] === 1;
    $_SESSION['auth']['nama']           = $row['nama'];
    $_SESSION['auth']['foto_profile']   = $row['foto_profile'];
    $_SESSION['auth']['is_satker_luar'] = $isSatkerLuar;
    $_SESSION['auth']['jabatan']        = $row['jabatan'];
    $_SESSION['auth']['unit_kerja']     = $row['unit_kerja'];
    $_SESSION['auth']['atasan_id']      = $row['atasan_id'];
    $_SESSION['auth']['tanda_tangan']   = $row['tanda_tangan'];
    $_SESSION['auth']['is_ketua']       = $isPejabat && strpos($jabatan, 'ketua') === 0;
    $_SESSION['auth']['is_sekretaris']  = $isPejabat && strpos($jabatan, 'sekretaris') === 0;
    $_SESSION['auth']['is_atasan']      = ((int) $row['is_atasan'] === 1);
    $_SESSION['auth']['is_superadmin']  = ((int) $row['is_admin'] === 1);
    $_SESSION['auth']['is_verifikator'] = isset($row['is_verifikator']) ? ((int) $row['is_verifikator'] === 1) : false;
    if (isset($row['status_kepegawaian'])) {
        $_SESSION['auth']['status_kepegawaian'] = $row['status_kepegawaian'];
    }
}

function is_logged_in()
{
    return current_user() !== null;
}

/**
 * Cek apakah user yang login punya kapabilitas tertentu.
 * $role salah satu dari: 'pegawai', 'verifikator', 'atasan', 'ketua', 'superadmin'
 * 'pegawai' selalu true untuk siapa pun yang login (lihat catatan di atas berkas).
 */
function has_role($role)
{
    $user = current_user();
    if ($user === null) {
        return false;
    }

    switch ($role) {
        case 'pegawai':
            return true;
        case 'verifikator':
            return $user['is_verifikator'] === true;
        case 'atasan':
            return $user['is_atasan'] === true || punya_plh_aktif($user['nip'], 'atasan');
        case 'ketua':
            return $user['is_ketua'] === true || punya_plh_aktif($user['nip'], 'ketua');
        case 'sekretaris':
            return $user['is_sekretaris'] === true || punya_plh_aktif($user['nip'], 'sekretaris');
        case 'superadmin':
            return $user['is_superadmin'] === true;
        case 'satker_luar':
            return !empty($user['is_satker_luar']);
        default:
            return false;
    }
}

/**
 * Tentukan dashboard tujuan setelah login, berdasarkan prioritas
 * (ketua paling prioritas, lalu superadmin, atasan, verifikator, default pegawai).
 * Setiap orang tetap bisa berpindah ke menu lain sesuai flag yang dimiliki
 * (lihat layouts/sidebar.php) — ini hanya menentukan halaman pertama.
 */
function auth_landing_path()
{
    // Sekarang cuma ada SATU dashboard gabungan untuk semua orang, isinya
    // menyesuaikan otomatis sesuai kapabilitas yang dimiliki (lihat
    // pegawai/dashboard.php). Tidak ada lagi dashboard terpisah per role.
    return '/pegawai/dashboard.php';
}

/**
 * Guard: wajib login. Panggil di baris teratas setiap halaman terproteksi.
 */
function require_login()
{
    sicupal_session_start();
    if (!is_logged_in()) {
        flash_set('error', 'Silakan login terlebih dahulu.');
        redirect('/index.php');
    }
}

/**
 * Guard: wajib login DAN punya salah satu role yang diizinkan.
 * $allowedRoles bisa string tunggal atau array of string.
 */
function require_role($allowedRoles)
{
    require_login();

    if (!is_array($allowedRoles)) {
        $allowedRoles = array($allowedRoles);
    }

    foreach ($allowedRoles as $role) {
        if (has_role($role)) {
            return; // lolos
        }
    }

    // Tidak berhak -> tolak akses server-side (bukan cuma sembunyikan menu)
    http_response_code(403);
    flash_set('error', 'Anda tidak memiliki akses ke halaman tersebut.');
    redirect(auth_landing_path());
}

function auth_logout()
{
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
}