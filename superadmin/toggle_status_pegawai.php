<?php
/**
 * SICUPAL - superadmin/toggle_status_pegawai.php
 *
 * Menonaktifkan/mengaktifkan akun pegawai. SENGAJA tidak menghapus data
 * (DELETE) supaya riwayat cuti, relasi atasan, dan data historis lain
 * yang mengacu ke pegawai ini tetap utuh. Akun yang dinonaktifkan tidak
 * bisa login (dan sesi yang sedang berjalan langsung berakhir), tapi
 * datanya tetap ada dan bisa diaktifkan lagi kapan saja.
 *
 * Revisi v2 (poin 1): sebelumnya ERROR karena kolom `status_aktif` belum
 * ada di database. Kolom sekarang dibuat otomatis oleh includes/skema.php.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/superadmin/pegawai.php');
}
csrf_require_valid();

$db = get_db();
$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$aksi = isset($_POST['aksi_status']) ? $_POST['aksi_status'] : '';
$kembali = isset($_POST['kembali']) && in_array($_POST['kembali'], array('semua', 'pns', 'pppk', 'satker', 'nonaktif'), true) ? $_POST['kembali'] : 'semua';
$urlKembali = '/superadmin/pegawai.php?status=' . $kembali;

if (!in_array($aksi, array('aktifkan', 'nonaktifkan'), true)) {
    flash_set('error', 'Aksi tidak valid.');
    redirect($urlKembali);
}

$stmtCek = $db->prepare('SELECT id, nama, nip, is_admin FROM pegawai WHERE id = :id LIMIT 1');
$stmtCek->execute(array(':id' => $id));
$target = $stmtCek->fetch();

if (!$target) {
    flash_set('error', 'Pegawai tidak ditemukan.');
    redirect($urlKembali);
}

$user = current_user();
if ($target['nip'] === $user['nip'] && $aksi === 'nonaktifkan') {
    flash_set('error', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
    redirect($urlKembali);
}

// Jangan sampai sistem kehilangan seluruh Superadmin aktif.
if ($aksi === 'nonaktifkan' && (int) $target['is_admin'] === 1) {
    $jmlAdminAktif = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE is_admin = 1 AND status_aktif = 1')->fetch()['jml'];
    if ($jmlAdminAktif <= 1) {
        flash_set('error', 'Tidak bisa menonaktifkan Superadmin terakhir yang masih aktif.');
        redirect($urlKembali);
    }
}

$statusBaru = ($aksi === 'aktifkan') ? 1 : 0;
try {
    $stmt = $db->prepare('UPDATE pegawai SET status_aktif = :status WHERE id = :id');
    $stmt->execute(array(':status' => $statusBaru, ':id' => $id));
} catch (PDOException $e) {
    error_log('SICUPAL toggle_status_pegawai: ' . $e->getMessage());
    flash_set('error', 'Status pegawai gagal diubah. Detail teknis sudah dicatat di log server.');
    redirect($urlKembali);
}

flash_set('success', $target['nama'] . ' berhasil ' . ($statusBaru ? 'diaktifkan kembali' : 'dinonaktifkan') . '. Data dan riwayat cutinya tetap tersimpan.');
redirect($statusBaru ? '/superadmin/pegawai.php?status=semua' : $urlKembali);
