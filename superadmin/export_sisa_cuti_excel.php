<?php
/**
 * SICUPAL - superadmin/export_sisa_cuti_excel.php
 * Export rekap sisa cuti ke Excel (.xlsx asli, berformat rapi, urut per jabatan).
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
require_once dirname(__FILE__) . '/../includes/xlsx.php';

$db = get_db();
$daftarPegawai = daftar_pegawai_sisa_cuti(); // sama dengan Kelola Sisa Cuti

$tahunIni = (int) date('Y');
$tahunLalu = $tahunIni - 1;
$tahunLaluLagi = $tahunIni - 2;

$x = new XlsxSederhana('Sisa Cuti ' . $tahunIni);
$kolom = array('No', 'Nama Pegawai', 'NIP', 'Jabatan', 'Kepeg.', 'Sisa ' . $tahunLaluLagi, 'Sisa ' . $tahunLalu, 'Sisa ' . $tahunIni, 'Total Tersedia', 'Sisa Cuti Sakit');
$n = count($kolom);
$x->setLebar(array(5, 32, 21, 38, 8, 11, 11, 11, 13, 13));

$r = $x->tambahBaris(array(array('REKAPITULASI SISA CUTI PEGAWAI', XlsxSederhana::JUDUL)), XlsxSederhana::JUDUL, 22);
$x->gabung($r, 1, $n);
$r = $x->tambahBaris(array(array('Pengadilan Tinggi Tata Usaha Negara Palembang - Tahun ' . $tahunIni, XlsxSederhana::TEBAL_TENGAH)), XlsxSederhana::TEBAL_TENGAH, 18);
$x->gabung($r, 1, $n);
$r = $x->tambahBaris(array(array('Dicetak dari SICUPAL: ' . date('d/m/Y H:i') . '   |   Total Tersedia = sisa tahun berjalan + bawaan yang masih berlaku', XlsxSederhana::SUBJUDUL)));
$x->gabung($r, 1, $n);
$x->barisKosong();

$h = array();
foreach ($kolom as $k) { $h[] = array($k, XlsxSederhana::HEADER); }
$rHeader = $x->tambahBaris($h, XlsxSederhana::HEADER, 30);
$x->bekukanSampaiBaris($rHeader);

$stmtSakit = $db->prepare('SELECT sisa_cuti_sakit FROM sisa_cuti WHERE nip = :nip LIMIT 1');
$no = 1;
foreach ($daftarPegawai as $p) {
    $nip = $p['nip'];
    $isPppk = $p['status_kepegawaian'] === 'PPPK';
    $info = $isPppk ? hitung_sisa_cuti_tahunan_pppk($nip) : hitung_sisa_cuti_tahunan_tersedia($nip);
    $stmtSakit->execute(array(':nip' => $nip));
    $rowSakit = $stmtSakit->fetch();
    $stmtSakit->closeCursor(); // wajib di server hosting (lihat includes/bootstrap.php)
    $x->tambahBaris(array(
        array($no++, XlsxSederhana::ANGKA),
        array(nama_dengan_gelar($p), XlsxSederhana::TEKS),
        array((string) $nip, XlsxSederhana::TENGAH),
        array($p['jabatan'], XlsxSederhana::TEKS),
        array($isPppk ? 'PPPK' : 'PNS', XlsxSederhana::TENGAH),
        array((int) get_sisa_cuti_tahun($nip, $tahunLaluLagi, true), XlsxSederhana::ANGKA),
        array((int) get_sisa_cuti_tahun($nip, $tahunLalu, true), XlsxSederhana::ANGKA),
        array((int) get_sisa_cuti_tahun($nip, $tahunIni, true), XlsxSederhana::ANGKA),
        array((int) $info['total'], XlsxSederhana::TOTAL_ANGKA),
        array($rowSakit ? (int) $rowSakit['sisa_cuti_sakit'] : 0, XlsxSederhana::ANGKA),
    ));
}

$x->unduh('Sisa_Cuti_SICUPAL_' . date('Y-m-d') . '.xlsx');
