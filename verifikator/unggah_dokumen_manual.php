<?php
/**
 * SICUPAL v2.14 - verifikator/unggah_dokumen_manual.php
 *
 * Mengunggah / mengganti SCAN SURAT CUTI FISIK untuk data yang dicatat lewat
 * Catat Cuti Manual (surat ditandatangani di luar sistem, mis. cuti Ketua
 * yang ditandatangani Dirjen Badilmiltun). Setelah ada scan, tombol PDF di
 * Arsip/Riwayat membuka scan tersebut, bukan formulir buatan sistem.
 *
 * Dipanggil dari tombol "Unggah Scan" / "Ganti Scan" di Arsip Formulir dan
 * di riwayat Catat Cuti Manual. Hanya Petugas Verifikasi Kepegawaian.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('verifikator');

$kembali = isset($_POST['kembali']) ? (string) $_POST['kembali'] : '';
// Hanya boleh kembali ke halaman verifikator di aplikasi ini
if (!preg_match('#^/verifikator/(arsip_formulir|catat_manual)\.php(\?[^\r\n]*)?$#', $kembali)) {
    $kembali = '/verifikator/arsip_formulir.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($kembali);
}
csrf_require_valid();

$db = get_db();
$user = current_user();
$id = isset($_POST['id_cuti']) ? (int) $_POST['id_cuti'] : 0;

$stmt = $db->prepare('SELECT id_cuti, nip_pegawai, is_manual, dokumen_manual FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();
$stmt->closeCursor();

if (!$cuti) {
    flash_set('error', 'Data cuti tidak ditemukan.');
    redirect($kembali);
}
if ((int) $cuti['is_manual'] !== 1) {
    flash_set('error', 'Scan surat cuti hanya untuk data Catat Cuti Manual. Pengajuan lewat sistem memakai formulir yang dibuat otomatis.');
    redirect($kembali);
}

$hasil = simpan_dokumen_manual(isset($_FILES['dokumen_manual']) ? $_FILES['dokumen_manual'] : null, $cuti['nip_pegawai']);
if (!$hasil['ok']) {
    flash_set('error', $hasil['pesan']);
    redirect($kembali);
}

$db->prepare('UPDATE ajukan_cuti SET dokumen_manual = :f WHERE id_cuti = :id')
    ->execute(array(':f' => $hasil['file'], ':id' => $id));

// Scan lama dihapus (kalau tidak dipakai data lain)
if (!empty($cuti['dokumen_manual']) && $cuti['dokumen_manual'] !== $hasil['file']) {
    $lama = basename((string) $cuti['dokumen_manual']);
    $cek = $db->prepare('SELECT COUNT(*) FROM ajukan_cuti WHERE dokumen_manual = :f');
    $cek->execute(array(':f' => $cuti['dokumen_manual']));
    $dipakai = (int) $cek->fetchColumn();
    $cek->closeCursor();
    if ($lama !== '' && $lama[0] !== '.' && $dipakai === 0 && is_file(UPLOAD_SURAT_SAKIT_PATH . '/' . $lama)) {
        @unlink(UPLOAD_SURAT_SAKIT_PATH . '/' . $lama);
    }
}

flash_set('success', 'Scan surat cuti #' . $id . ' berhasil ' . (empty($cuti['dokumen_manual']) ? 'diunggah' : 'diganti')
    . '. Tombol PDF sekarang membuka scan surat tersebut.');
redirect($kembali);
