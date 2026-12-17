<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');
csrf_require_valid();

$user = current_user();
$db = get_db();
$aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

if ($aksi === 'update_telepon') {
    $noTelepon = isset($_POST['no_telepon']) ? trim($_POST['no_telepon']) : '';

    if ($noTelepon !== '' && !preg_match('/^[0-9+ -]{8,20}$/', $noTelepon)) {
        flash_set('error', 'Format nomor telepon tidak valid.');
        redirect('/pegawai/profil.php');
    }

    $stmt = $db->prepare('UPDATE pegawai SET no_telepon = :no_telepon WHERE nip = :nip');
    $stmt->execute(array(':no_telepon' => ($noTelepon !== '' ? $noTelepon : null), ':nip' => $user['nip']));

    flash_set('success', 'No. Telepon berhasil disimpan.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'hubungkan_bsre') {
    $nik = isset($_POST['bsre_nik']) ? trim($_POST['bsre_nik']) : '';
    $passphrase = isset($_POST['bsre_passphrase']) ? $_POST['bsre_passphrase'] : '';

    if (!preg_match('/^[0-9]{16}$/', $nik)) {
        flash_set('error', 'NIK harus 16 digit angka.');
        redirect('/pegawai/profil.php');
    }
    if ($passphrase === '') {
        flash_set('error', 'Passphrase wajib diisi.');
        redirect('/pegawai/profil.php');
    }

    $passphraseTerenkripsi = bsre_enkripsi($passphrase);
    $stmt = $db->prepare('UPDATE pegawai SET bsre_nik = :nik, bsre_passphrase_terenkripsi = :passphrase, bsre_terhubung_pada = NOW() WHERE nip = :nip');
    $stmt->execute(array(':nik' => $nik, ':passphrase' => $passphraseTerenkripsi, ':nip' => $user['nip']));

    flash_set('success', 'Akun BSrE berhasil dihubungkan. Fitur tanda tangan otomatis akan aktif begitu integrasi API BSrE selesai disiapkan.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'putus_bsre') {
    $stmt = $db->prepare('UPDATE pegawai SET bsre_nik = NULL, bsre_passphrase_terenkripsi = NULL, bsre_terhubung_pada = NULL WHERE nip = :nip');
    $stmt->execute(array(':nip' => $user['nip']));

    flash_set('success', 'Sambungan akun BSrE berhasil diputuskan.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'update_foto') {
    if (!isset($_FILES['foto_profile']) || $_FILES['foto_profile']['error'] !== UPLOAD_ERR_OK) {
        flash_set('error', 'Gagal mengupload foto.');
        redirect('/pegawai/profil.php');
    }

    $hasilValidasi = validasi_upload($_FILES['foto_profile']);
    if (!$hasilValidasi['valid']) {
        flash_set('error', $hasilValidasi['message']);
        redirect('/pegawai/profil.php');
    }

    $ekstensi = strtolower(pathinfo($_FILES['foto_profile']['name'], PATHINFO_EXTENSION));
    $namaFile = nama_file_aman($user['nip'], 'profile', $ekstensi);
    $tujuan = UPLOAD_FOTO_PATH . '/' . $namaFile;

    if (!move_uploaded_file($_FILES['foto_profile']['tmp_name'], $tujuan)) {
        flash_set('error', 'Gagal menyimpan foto ke server.');
        redirect('/pegawai/profil.php');
    }

    $stmt = $db->prepare('UPDATE pegawai SET foto_profile = :foto WHERE nip = :nip');
    $stmt->execute(array(':foto' => $namaFile, ':nip' => $user['nip']));

    $_SESSION['auth']['foto_profile'] = $namaFile;
    flash_set('success', 'Foto profil berhasil diperbarui.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'hapus_foto') {
    $stmtLama = $db->prepare('SELECT foto_profile FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmtLama->execute(array(':nip' => $user['nip']));
    $lama = $stmtLama->fetch();
    if ($lama && !empty($lama['foto_profile'])) {
        $pathLama = UPLOAD_FOTO_PATH . '/' . basename($lama['foto_profile']);
        if (is_file($pathLama)) {
            @unlink($pathLama);
        }
    }
    $stmt = $db->prepare('UPDATE pegawai SET foto_profile = NULL WHERE nip = :nip');
    $stmt->execute(array(':nip' => $user['nip']));
    $_SESSION['auth']['foto_profile'] = null;
    flash_set('success', 'Foto profil berhasil dihapus.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'update_ttd') {
    if (!isset($_FILES['tanda_tangan']) || $_FILES['tanda_tangan']['error'] !== UPLOAD_ERR_OK) {
        flash_set('error', 'Gagal mengupload tanda tangan.');
        redirect('/pegawai/profil.php');
    }

    $hasilValidasi = validasi_upload($_FILES['tanda_tangan']);
    if (!$hasilValidasi['valid']) {
        flash_set('error', $hasilValidasi['message']);
        redirect('/pegawai/profil.php');
    }

    $ekstensi = strtolower(pathinfo($_FILES['tanda_tangan']['name'], PATHINFO_EXTENSION));
    if ($ekstensi === 'pdf') {
        flash_set('error', 'Tanda tangan harus berupa gambar (JPG/PNG), bukan PDF.');
        redirect('/pegawai/profil.php');
    }
    $namaFile = nama_file_aman($user['nip'], 'ttd', $ekstensi);
    $tujuan = UPLOAD_TTD_PATH . '/' . $namaFile;

    if (!move_uploaded_file($_FILES['tanda_tangan']['tmp_name'], $tujuan)) {
        flash_set('error', 'Gagal menyimpan tanda tangan ke server.');
        redirect('/pegawai/profil.php');
    }

    $stmt = $db->prepare('UPDATE pegawai SET tanda_tangan = :ttd WHERE nip = :nip');
    $stmt->execute(array(':ttd' => $namaFile, ':nip' => $user['nip']));

    $_SESSION['auth']['tanda_tangan'] = $namaFile;

    flash_set('success', 'Tanda tangan berhasil disimpan. Formulir cuti Anda berikutnya akan otomatis memakainya.');
    redirect('/pegawai/profil.php');
}

if ($aksi === 'update_password') {
    $passwordLama = isset($_POST['password_lama']) ? $_POST['password_lama'] : '';
    $passwordBaru = isset($_POST['password_baru']) ? $_POST['password_baru'] : '';
    $passwordUlang = isset($_POST['password_baru_ulang']) ? $_POST['password_baru_ulang'] : '';

    if (strlen($passwordBaru) < 6) {
        flash_set('error', 'Password baru minimal 6 karakter.');
        redirect('/pegawai/profil.php');
    }
    if ($passwordBaru !== $passwordUlang) {
        flash_set('error', 'Konfirmasi password baru tidak cocok.');
        redirect('/pegawai/profil.php');
    }

    $stmt = $db->prepare('SELECT password FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmt->execute(array(':nip' => $user['nip']));
    $row = $stmt->fetch();

    $passwordLamaValid = false;
    if ($row) {
        if (sicupal_is_bcrypt_hash($row['password'])) {
            $passwordLamaValid = sicupal_password_verify($passwordLama, $row['password']);
        } else {
            $passwordLamaValid = csrf_hash_equals($row['password'], $passwordLama);
        }
    }

    if (!$passwordLamaValid) {
        flash_set('error', 'Password lama tidak sesuai.');
        redirect('/pegawai/profil.php');
    }

    $hashBaru = sicupal_password_hash($passwordBaru, 10);
    if ($hashBaru === false) {
        flash_set('error', 'Gagal memproses password baru. Hubungi administrator.');
        redirect('/pegawai/profil.php');
    }

    $stmtUpdate = $db->prepare('UPDATE pegawai SET password = :password WHERE nip = :nip');
    $stmtUpdate->execute(array(':password' => $hashBaru, ':nip' => $user['nip']));

    flash_set('success', 'Password berhasil diubah. Gunakan password baru saat login berikutnya.');
    redirect('/pegawai/profil.php');
}

redirect('/pegawai/profil.php');