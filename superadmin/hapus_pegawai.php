<?php
/**
 * SICUPAL - superadmin/hapus_pegawai.php
 *
 * v2.10: HAPUS PERMANEN akun pegawai (mis. akun uji coba), beserta seluruh
 * data cuti miliknya, sisa cuti, PLH, notifikasi, link WA, foto & tanda
 * tangan. Pegawai yang masih menjadi atasan pegawai lain atau pernah
 * memproses cuti pegawai lain TIDAK bisa dihapus (riwayat orang lain bisa
 * rusak) -- untuk pegawai yang pensiun/mutasi gunakan "Nonaktifkan".
 * Jejaknya dicatat di tabel log_hapus_pegawai.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/superadmin/pegawai.php');
}
csrf_require_valid();

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$alasan = isset($_POST['alasan_hapus']) ? trim($_POST['alasan_hapus']) : '';
$kembali = isset($_POST['kembali']) && in_array($_POST['kembali'], array('semua', 'pns', 'pppk', 'satker', 'nonaktif'), true) ? $_POST['kembali'] : 'semua';
$urlKembali = '/superadmin/pegawai.php?status=' . $kembali;

if ($id <= 0) {
    flash_set('error', 'Pegawai yang akan dihapus tidak valid.');
    redirect($urlKembali);
}
if ($alasan === '') {
    flash_set('error', 'Alasan penghapusan wajib diisi.');
    redirect($urlKembali);
}
if (empty($_POST['paham'])) {
    flash_set('error', 'Centang pernyataan bahwa penghapusan bersifat permanen.');
    redirect($urlKembali);
}

$pelaku = current_user();
$hasil = hapus_pegawai_permanen($id, $pelaku['nip'], function_exists('mb_substr') ? mb_substr($alasan, 0, 500, 'UTF-8') : substr($alasan, 0, 500));
flash_set($hasil['ok'] ? 'success' : 'error', $hasil['pesan']);
redirect($urlKembali);
