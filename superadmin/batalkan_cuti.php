<?php
/**
 * SICUPAL - superadmin/batalkan_cuti.php
 *
 * Batalkan pengajuan cuti (poin 2 revisi) -- dipakai kalau pegawai batal
 * cuti SETELAH disetujui (mis. rencana berubah). Kalau saldonya sudah
 * dipotong, otomatis DIKEMBALIKAN (refund) persis ke tahun asal
 * potongannya (pakai kolom potongan_tahun_n2/n1/n/sakit yang dicatat
 * otomatis saat disetujui), sehingga saldo cuti pegawai utuh kembali.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
csrf_require_valid();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/superadmin/semua_pengajuan.php');
}

$db = get_db();
$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$alasanBatal = isset($_POST['alasan_batal']) ? trim($_POST['alasan_batal']) : '';

$stmt = $db->prepare('SELECT * FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti) {
    flash_set('error', 'Pengajuan tidak ditemukan.');
    redirect('/superadmin/semua_pengajuan.php');
}
if ($cuti['status_persetujuan'] === 'Dibatalkan') {
    flash_set('error', 'Pengajuan ini sudah dibatalkan sebelumnya.');
    redirect('/superadmin/semua_pengajuan.php');
}
if ($alasanBatal === '') {
    flash_set('error', 'Alasan pembatalan wajib diisi.');
    redirect('/superadmin/semua_pengajuan.php');
}

// ---- Refund saldo kalau memang sudah pernah dipotong ----
if ((int) $cuti['sudah_dipotong'] === 1) {
    $tahunIni = (int) date('Y');
    $tahunLalu = $tahunIni - 1;
    $tahunLaluLagi = $tahunIni - 2;

    if ((int) $cuti['potongan_tahun_n2'] > 0) {
        $sisaSekarang = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunLaluLagi, true);
        set_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunLaluLagi, $sisaSekarang + (int) $cuti['potongan_tahun_n2']);
    }
    if ((int) $cuti['potongan_tahun_n1'] > 0) {
        $sisaSekarang = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunLalu, true);
        set_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunLalu, $sisaSekarang + (int) $cuti['potongan_tahun_n1']);
    }
    if ((int) $cuti['potongan_tahun_n'] > 0) {
        $sisaSekarang = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunIni, true);
        set_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunIni, $sisaSekarang + (int) $cuti['potongan_tahun_n']);
    }
    if ((int) $cuti['potongan_sakit'] > 0) {
        $stmtSakit = $db->prepare('SELECT sisa_cuti_sakit FROM sisa_cuti WHERE nip = :nip LIMIT 1');
        $stmtSakit->execute(array(':nip' => $cuti['nip_pegawai']));
        $rowSakit = $stmtSakit->fetch();
        if ($rowSakit) {
            $stmtUpdateSakit = $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = :sisa WHERE nip = :nip');
            $stmtUpdateSakit->execute(array(':sisa' => (int) $rowSakit['sisa_cuti_sakit'] + (int) $cuti['potongan_sakit'], ':nip' => $cuti['nip_pegawai']));
        }
    }
}

$user = current_user();
$catatanBatal = 'Dibatalkan oleh ' . $user['nama'] . '. Alasan: ' . $alasanBatal;
$stmtBatal = $db->prepare("UPDATE ajukan_cuti SET status_persetujuan = 'Dibatalkan', catatan_verifikasi = CONCAT(IFNULL(catatan_verifikasi, ''), ' | ', :catatan) WHERE id_cuti = :id");
$stmtBatal->execute(array(':catatan' => $catatanBatal, ':id' => $id));

notify($cuti['nip_pegawai'], 'pegawai', 'Pengajuan cuti ' . $cuti['jenis_cuti'] . ' Anda telah dibatalkan. Alasan: ' . $alasanBatal . (((int) $cuti['sudah_dipotong'] === 1) ? ' Sisa cuti Anda sudah dikembalikan.' : ''));

flash_set('success', 'Pengajuan berhasil dibatalkan' . (((int) $cuti['sudah_dipotong'] === 1) ? ', dan sisa cuti sudah dikembalikan ke pegawai.' : '.'));
redirect('/superadmin/semua_pengajuan.php');
