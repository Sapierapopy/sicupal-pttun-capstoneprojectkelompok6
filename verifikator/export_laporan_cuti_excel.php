<?php
/**
 * SICUPAL - verifikator/export_laporan_cuti_excel.php
 * Unduh Laporan Cuti ke Excel (.xlsx asli, sudah berformat rapi) sesuai filter.
 * Pegawai yang tidak cuti pada periode tsb tetap tercantum dengan NIHIL.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
require_once dirname(__FILE__) . '/laporan_cuti_filter.php';
require_once dirname(__FILE__) . '/../includes/xlsx.php';

$filter = laporan_ambil_filter();
$data = laporan_ambil_data($filter);
$rekap = laporan_rekap($data);
$userCetak = current_user();

$x = new XlsxSederhana('Laporan Cuti');
$kolom = array('No', 'Nama Pegawai', 'NIP', 'Jabatan', 'Kepeg.', 'Jenis Cuti', 'Tanggal Mulai', 'Tanggal Selesai',
    'Lama (hari)', 'Alasan', 'Nomor Surat', 'Status', 'Tgl. Diajukan');
$n = count($kolom);
$x->setLebar(array(5, 30, 21, 34, 8, 16, 13, 13, 9, 32, 30, 16, 12));

$r = $x->tambahBaris(array(array('PENGADILAN TINGGI TATA USAHA NEGARA PALEMBANG', XlsxSederhana::JUDUL)), XlsxSederhana::JUDUL, 22);
$x->gabung($r, 1, $n);
$r = $x->tambahBaris(array(array(laporan_judul($filter), XlsxSederhana::TEBAL_TENGAH)), XlsxSederhana::TEBAL_TENGAH, 18);
$x->gabung($r, 1, $n);
$r = $x->tambahBaris(array(array(laporan_keterangan_filter($filter, $data) . '   |   Dicetak: ' . date('d/m/Y H:i'), XlsxSederhana::SUBJUDUL)), XlsxSederhana::SUBJUDUL);
$x->gabung($r, 1, $n);
$x->barisKosong();

$baris = array();
foreach ($kolom as $k) {
    $baris[] = array($k, XlsxSederhana::HEADER);
}
$rHeader = $x->tambahBaris($baris, XlsxSederhana::HEADER, 30);
$x->bekukanSampaiBaris($rHeader);

$no = 1;
foreach ($data as $d) {
    $kepeg = $d['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS';
    if (!empty($d['nihil'])) {
        $r = $x->tambahBaris(array(
            array($no++, XlsxSederhana::ANGKA),
            array(nama_dengan_gelar($d), XlsxSederhana::TEKS),
            array((string) $d['nip_pegawai'], XlsxSederhana::TENGAH),
            array($d['jabatan'], XlsxSederhana::TEKS),
            array($kepeg, XlsxSederhana::TENGAH),
            array('NIHIL', XlsxSederhana::NIHIL),
        ));
        $x->isiGaya($r, 7, $n, XlsxSederhana::NIHIL);
        $x->gabung($r, 6, $n);
        continue;
    }
    $x->tambahBaris(array(
        array($no++, XlsxSederhana::ANGKA),
        array(nama_dengan_gelar($d), XlsxSederhana::TEKS),
        array((string) $d['nip_pegawai'], XlsxSederhana::TENGAH),
        array($d['jabatan'], XlsxSederhana::TEKS),
        array($kepeg, XlsxSederhana::TENGAH),
        array('Cuti ' . $d['jenis_cuti'], XlsxSederhana::TEKS),
        array(laporan_tanggal_pendek($d['tanggal_mulai']), XlsxSederhana::TENGAH),
        array(laporan_tanggal_pendek($d['tanggal_selesai']), XlsxSederhana::TENGAH),
        array((int) $d['lama_cuti_hari'], XlsxSederhana::ANGKA),
        array($d['alasan_cuti'], XlsxSederhana::TEKS),
        array($d['nomor_surat_manual'] ? $d['nomor_surat_manual'] : '-', XlsxSederhana::TEKS),
        array($d['status_persetujuan'], XlsxSederhana::TENGAH),
        array($d['tanggal_diajukan'] ? date('d/m/Y', strtotime($d['tanggal_diajukan'])) : '-', XlsxSederhana::TENGAH),
    ));
}
if (!$data) {
    $r = $x->tambahBaris(array(array('Tidak ada data untuk filter ini.', XlsxSederhana::NIHIL)));
    $x->isiGaya($r, 2, $n, XlsxSederhana::NIHIL);
    $x->gabung($r, 1, $n);
}

// ---- Rekap per jenis cuti ----
$x->barisKosong();
$r = $x->tambahBaris(array(array('REKAPITULASI', XlsxSederhana::TEBAL)));
$r = $x->tambahBaris(array(array('Jenis Cuti', XlsxSederhana::HEADER), array('', XlsxSederhana::HEADER), array('Jumlah Pengajuan', XlsxSederhana::HEADER), array('Total Hari', XlsxSederhana::HEADER)), XlsxSederhana::HEADER, 20);
$x->gabung($r, 1, 2);
foreach ($rekap['per_jenis'] as $jenis => $v) {
    $r = $x->tambahBaris(array(array('Cuti ' . $jenis, XlsxSederhana::TEKS), array('', XlsxSederhana::TEKS), array((int) $v['jumlah'], XlsxSederhana::ANGKA), array((int) $v['hari'], XlsxSederhana::ANGKA)));
    $x->gabung($r, 1, 2);
}
$r = $x->tambahBaris(array(array('TOTAL', XlsxSederhana::TOTAL_LABEL), array('', XlsxSederhana::TOTAL_LABEL), array((int) $rekap['total_pengajuan'], XlsxSederhana::TOTAL_ANGKA), array((int) $rekap['total_hari'], XlsxSederhana::TOTAL_ANGKA)));
$x->gabung($r, 1, 2);
if (!empty($filter['nihil'])) {
    $r = $x->tambahBaris(array(array('Pegawai NIHIL (tidak cuti)', XlsxSederhana::TEKS), array('', XlsxSederhana::TEKS), array((int) $rekap['jumlah_nihil'] . ' orang', XlsxSederhana::TENGAH), array('', XlsxSederhana::TENGAH)));
    $x->gabung($r, 1, 2);
    $x->gabung($r, 3, 4);
}

// ---- Tanda tangan ----
$bulan = laporan_daftar_bulan();
$x->barisKosong();
$kolTtd = $n - 2; // 3 kolom terakhir
foreach (array('Palembang, ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y'), 'Petugas Kepegawaian,', '', '', '', $userCetak['nama'], 'NIP. ' . $userCetak['nip']) as $i => $teks) {
    $sel = array_fill(0, $kolTtd - 1, '');
    $sel[] = array($teks, $i === 5 ? XlsxSederhana::TEBAL_TENGAH : XlsxSederhana::TEKS_TENGAH_POLOS);
    $r = $x->tambahBaris($sel, XlsxSederhana::BIASA);
    $x->gabung($r, $kolTtd, $n);
}

$x->unduh(laporan_nama_file($filter, 'xlsx'));
