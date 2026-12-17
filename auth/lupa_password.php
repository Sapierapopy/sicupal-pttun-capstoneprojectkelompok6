<?php
/**
 * SICUPAL - auth/lupa_password.php
 *
 * Poin revisi 14: pegawai yang lupa password mengirim permintaan reset dari
 * halaman login. Permintaan masuk ke Superadmin (notifikasi aplikasi + WA),
 * lalu Superadmin mereset password lewat menu Kelola Akun & Password.
 * Password TIDAK pernah dikirim otomatis tanpa diproses Superadmin.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';

if (is_logged_in()) {
    redirect(auth_landing_path());
}

$terkirim = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $nip = isset($_POST['nip']) ? trim($_POST['nip']) : '';
    $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';

    // Batasi spam: maksimal 3 permintaan per sesi browser per 30 menit
    if (empty($_SESSION['lupa_pw_ts']) || (time() - $_SESSION['lupa_pw_ts']) > 1800) {
        $_SESSION['lupa_pw_ts'] = time();
        $_SESSION['lupa_pw_jml'] = 0;
    }
    $_SESSION['lupa_pw_jml']++;

    if (!preg_match('/^([0-9]{5,25}|[A-Za-z][A-Za-z0-9._-]{2,29})$/', $nip)) {
        flash_set('error', 'Format NIP tidak valid.');
        redirect('/auth/lupa_password.php');
    }
    if ($_SESSION['lupa_pw_jml'] > 3) {
        flash_set('error', 'Terlalu banyak permintaan. Coba lagi nanti atau hubungi Kepegawaian langsung.');
        redirect('/auth/lupa_password.php');
    }

    $db = get_db();
    $stmt = $db->prepare('SELECT nip, nama FROM pegawai WHERE nip = :nip AND status_aktif = 1 LIMIT 1');
    $stmt->execute(array(':nip' => $nip));
    $pegawai = $stmt->fetch();

    if ($pegawai) {
        $stmtCek = $db->prepare("SELECT COUNT(*) AS jml FROM permintaan_reset_password WHERE nip = :nip AND status = 'Menunggu'");
        $stmtCek->execute(array(':nip' => $nip));
        if ((int) $stmtCek->fetch()['jml'] === 0) {
            $db->prepare('INSERT INTO permintaan_reset_password (nip, keterangan, status, dibuat_pada) VALUES (:nip, :ket, \'Menunggu\', NOW())')
                ->execute(array(':nip' => $nip, ':ket' => ($keterangan !== '' ? substr($keterangan, 0, 250) : null)));

            $nipAdmin = array();
            foreach ($db->query('SELECT nip FROM pegawai WHERE is_admin = 1 AND status_aktif = 1')->fetchAll() as $r) {
                $nipAdmin[] = $r['nip'];
            }
            notify($nipAdmin, 'superadmin', $pegawai['nama'] . ' (' . $nip . ') meminta reset password. Proses di menu Kelola Akun & Password.');
            // Isi pesan diatur di Pengaturan > Nomor WhatsApp > Isi Pesan WhatsApp
            notify_wa_nips($nipAdmin, wa_render('lupa_password', array(
                'nama' => $pegawai['nama'], 'nip' => $nip, 'keterangan' => $keterangan,
            )));
        }
    }
    // Pesan sama untuk NIP terdaftar maupun tidak (tidak membocorkan data akun)
    $terkirim = true;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lupa Password - <?php echo e(APP_NAME); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo e(BASE_URL); ?>/assets/css/style.css">
</head>
<body style="background:var(--bg-app); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px;">
<div class="sicupal-card" style="max-width:440px; width:100%;">
    <h2 style="margin-top:0; color:var(--navy);">Lupa Password</h2>
    <?php flash_render(); ?>
    <?php if ($terkirim): ?>
        <div class="sicupal-alert alert-success"><?php echo icon('check-circle'); ?><div>Permintaan reset password sudah dikirim ke Superadmin/Kepegawaian. Password baru akan disampaikan kepada Anda (lewat WhatsApp terdaftar atau langsung). Jika NIP tidak terdaftar, hubungi bagian Kepegawaian.</div></div>
        <a href="<?php echo e(BASE_URL); ?>/index.php" class="btn btn-primary">Kembali ke Halaman Login</a>
    <?php else: ?>
        <p style="color:var(--abu-teks); font-size:14px; margin-top:-6px;">Masukkan NIP Anda. Permintaan akan diteruskan ke Superadmin untuk direset.</p>
        <form method="post" action="<?php echo e(BASE_URL); ?>/auth/lupa_password.php">
            <?php csrf_field(); ?>
            <div class="form-group">
                <label>NIP</label>
                <input type="text" name="nip" required maxlength="50" placeholder="NIP Anda" autofocus>
            </div>
            <div class="form-group">
                <label>Keterangan (opsional)</label>
                <input type="text" name="keterangan" maxlength="250" placeholder="mis. nomor WA aktif saat ini">
            </div>
            <button type="submit" class="btn btn-primary">Kirim Permintaan</button>
            <a href="<?php echo e(BASE_URL); ?>/index.php" class="btn btn-outline">Batal</a>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
