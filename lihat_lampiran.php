<?php
/**
 * SICUPAL - lihat_lampiran.php
 *
 * Menampilkan lampiran pengajuan cuti (surat sakit / dokumen pendukung /
 * v2.14: scan surat cuti fisik dari Catat Cuti Manual / v2.16: surat penangguhan)
 * untuk SEMUA role yang berwenang atas pengajuan tsb (poin revisi 5):
 * pemohon, Petugas Verifikasi, Atasan langsung / PLH, Ketua, Sekretaris,
 * Superadmin. Berkas dialirkan lewat PHP (bukan link langsung ke folder
 * uploads) supaya hak aksesnya tetap dicek di server.
 */
require_once dirname(__FILE__) . '/includes/bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
// Dibuka dari link WhatsApp (tanpa login): token harus milik pengajuan ini.
$tokenLink = isset($_GET['k']) ? token_cek($_GET['k']) : null;
if ($tokenLink && (int) $tokenLink['id_cuti'] !== $id) {
    $tokenLink = null;
}
if (!$tokenLink) {
    require_login();
}
$user = $tokenLink ? null : current_user();
$berkas = isset($_GET['berkas']) ? $_GET['berkas'] : '';

if (!in_array($berkas, array('surat_sakit', 'dokumen_pendukung', 'dokumen_manual', 'dokumen_penangguhan'), true)) {
    http_response_code(400);
    exit('Jenis berkas tidak valid.');
}

$stmt = get_db()->prepare('SELECT * FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti || (!$tokenLink && !boleh_lihat_pengajuan($cuti, $user))) {
    flash_set('error', 'Lampiran tidak ditemukan atau Anda tidak berhak melihatnya.');
    redirect('/pegawai/dashboard.php');
}

$namaFile = basename((string) $cuti[$berkas]);
$path = UPLOAD_SURAT_SAKIT_PATH . '/' . $namaFile;
if ($namaFile === '' || !is_file($path) || !is_readable($path)) {
    flash_set('error', 'Berkas lampiran tidak ditemukan di server.');
    redirect('/pegawai/dashboard.php');
}

$ext = strtolower(pathinfo($namaFile, PATHINFO_EXTENSION));
$mime = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');
header('Content-Type: ' . (isset($mime[$ext]) ? $mime[$ext] : 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $namaFile) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
