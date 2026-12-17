<?php
/**
 * SICUPAL - superadmin/export_sisa_cuti_pdf.php
 *
 * Export sisa cuti semua pegawai ke PDF (tabel rekap), pakai FPDF yang
 * sama seperti Formulir Cuti -- tidak perlu library tambahan.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
require_once dirname(__FILE__) . '/../includes/fpdf/fpdf.php';

$db = get_db();
$daftarPegawai = daftar_pegawai_sisa_cuti(); // hanya pegawai aktif, bukan Satker Luar (sama dengan Kelola Sisa Cuti)

$tahunIni = (int) date('Y');
$tahunLalu = $tahunIni - 1;
$tahunLaluLagi = $tahunIni - 2;

$pdf = new FPDF('L', 'mm', 'A4'); // landscape supaya kolom muat
$pdf->AddPage();
$pdf->SetMargins(10, 10, 10);

$pdf->SetFont('Arial', 'B', 14);
$pdf->Cell(0, 7, 'Rekap Sisa Cuti Pegawai - SICUPAL', 0, 1, 'C');
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(0, 5, 'PTTUN Palembang - Dicetak ' . date('d/m/Y H:i'), 0, 1, 'C');
$pdf->Ln(3);

$colNama = 55; $colNip = 38; $colJabatan = 55; $colTahun = 20; $colTotal = 22; $colSakit = 20;
$pdf->SetFont('Arial', 'B', 8.5);
$pdf->SetFillColor(13, 39, 87);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell($colNama, 7, 'Nama', 1, 0, 'C', true);
$pdf->Cell($colNip, 7, 'NIP', 1, 0, 'C', true);
$pdf->Cell($colJabatan, 7, 'Jabatan', 1, 0, 'C', true);
$pdf->Cell($colTahun, 7, $tahunLaluLagi, 1, 0, 'C', true);
$pdf->Cell($colTahun, 7, $tahunLalu, 1, 0, 'C', true);
$pdf->Cell($colTahun, 7, $tahunIni, 1, 0, 'C', true);
$pdf->Cell($colTotal, 7, 'Total', 1, 0, 'C', true);
$pdf->Cell($colSakit, 7, 'Sakit', 1, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('Arial', '', 8);

$baris = 0;
foreach ($daftarPegawai as $p) {
    $nip = $p['nip'];
    $sLaluLagi = get_sisa_cuti_tahun($nip, $tahunLaluLagi, true);
    $sLalu = get_sisa_cuti_tahun($nip, $tahunLalu, true);
    $sIni = get_sisa_cuti_tahun($nip, $tahunIni, true);
    $info = hitung_sisa_cuti_tahunan_tersedia($nip);

    $stmtSakit = $db->prepare('SELECT sisa_cuti_sakit FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmtSakit->execute(array(':nip' => $nip));
    $rowSakit = $stmtSakit->fetch();
    $stmtSakit->closeCursor(); // wajib di server hosting (lihat includes/bootstrap.php)
    $sisaSakit = $rowSakit ? (int) $rowSakit['sisa_cuti_sakit'] : 0;

    if ($baris % 2 === 1) {
        $pdf->SetFillColor(245, 247, 250);
        $isi = true;
    } else {
        $isi = false;
    }

    $namaTampil = mb_strlen($p['nama']) > 32 ? mb_substr($p['nama'], 0, 30) . '..' : $p['nama'];
    $jabatanTampil = mb_strlen($p['jabatan']) > 32 ? mb_substr($p['jabatan'], 0, 30) . '..' : $p['jabatan'];

    $pdf->Cell($colNama, 6, $namaTampil, 1, 0, 'L', $isi);
    $pdf->Cell($colNip, 6, $nip, 1, 0, 'L', $isi);
    $pdf->Cell($colJabatan, 6, $jabatanTampil, 1, 0, 'L', $isi);
    $pdf->Cell($colTahun, 6, $sLaluLagi, 1, 0, 'C', $isi);
    $pdf->Cell($colTahun, 6, $sLalu, 1, 0, 'C', $isi);
    $pdf->Cell($colTahun, 6, $sIni, 1, 0, 'C', $isi);
    $pdf->Cell($colTotal, 6, $info['total'], 1, 0, 'C', $isi);
    $pdf->Cell($colSakit, 6, $sisaSakit, 1, 1, 'C', $isi);
    $baris++;

    if ($pdf->GetY() > 190) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 8.5);
        $pdf->SetFillColor(13, 39, 87);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell($colNama, 7, 'Nama', 1, 0, 'C', true);
        $pdf->Cell($colNip, 7, 'NIP', 1, 0, 'C', true);
        $pdf->Cell($colJabatan, 7, 'Jabatan', 1, 0, 'C', true);
        $pdf->Cell($colTahun, 7, $tahunLaluLagi, 1, 0, 'C', true);
        $pdf->Cell($colTahun, 7, $tahunLalu, 1, 0, 'C', true);
        $pdf->Cell($colTahun, 7, $tahunIni, 1, 0, 'C', true);
        $pdf->Cell($colTotal, 7, 'Total', 1, 0, 'C', true);
        $pdf->Cell($colSakit, 7, 'Sakit', 1, 1, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 8);
    }
}

$pdf->Output('I', 'Sisa_Cuti_SICUPAL_' . date('Y-m-d') . '.pdf');
