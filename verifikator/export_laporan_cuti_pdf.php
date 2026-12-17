<?php
/**
 * SICUPAL - verifikator/export_laporan_cuti_pdf.php
 * Unduh Laporan Cuti ke PDF (A4 landscape) sesuai filter yang dipilih.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
require_once dirname(__FILE__) . '/laporan_cuti_filter.php';
if (!class_exists('FPDF')) {
    require_once dirname(__FILE__) . '/../includes/fpdf/fpdf.php';
}

$filter = laporan_ambil_filter();
$data = laporan_ambil_data($filter);
$rekap = laporan_rekap($data);
$userCetak = current_user();

/** Ubah UTF-8 ke Latin-1 (FPDF bawaan tidak mendukung UTF-8). */
function lap_txt($s)
{
    $s = (string) $s;
    if (function_exists('iconv')) {
        $hasil = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        if ($hasil !== false) {
            return $hasil;
        }
    }
    return utf8_decode($s);
}

/** Potong teks supaya muat di lebar kolom. */
function lap_potong($pdf, $s, $lebar)
{
    $s = lap_txt($s);
    if ($pdf->GetStringWidth($s) <= $lebar - 2) {
        return $s;
    }
    while (strlen($s) > 1 && $pdf->GetStringWidth($s . '..') > $lebar - 2) {
        $s = substr($s, 0, -1);
    }
    return $s . '..';
}

// Lebar kolom total 277 mm (A4 landscape, margin 10 mm)
$kolom = array(
    array('No', 8, 'C'),
    array('Nama', 44, 'L'),
    array('NIP', 34, 'L'),
    array('Jabatan', 42, 'L'),
    array('Kepeg.', 13, 'C'),
    array('Jenis Cuti', 22, 'L'),
    array('Tanggal Cuti', 36, 'C'),
    array('Lama', 12, 'C'),
    array('No. Surat', 38, 'L'),
    array('Status', 28, 'L'),
);

function lap_header_tabel($pdf, $kolom)
{
    $pdf->SetFont('Arial', 'B', 8.5);
    $pdf->SetFillColor(13, 39, 87);
    $pdf->SetTextColor(255, 255, 255);
    foreach ($kolom as $k) {
        $pdf->Cell($k[1], 7, $k[0], 1, 0, 'C', true);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('Arial', '', 8);
}

$pdf = new FPDF('L', 'mm', 'A4');
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(false);
$pdf->AliasNbPages();
$pdf->AddPage();

// Kop
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 6, 'PENGADILAN TINGGI TATA USAHA NEGARA PALEMBANG', 0, 1, 'C');
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(0, 6, lap_txt(laporan_judul($filter)), 0, 1, 'C');
$pdf->SetFont('Arial', '', 8.5);
$pdf->Cell(0, 5, lap_txt(laporan_keterangan_filter($filter, $data)), 0, 1, 'C');
$pdf->SetDrawColor(13, 39, 87);
$pdf->SetLineWidth(0.5);
$pdf->Line(10, $pdf->GetY() + 1.5, 287, $pdf->GetY() + 1.5);
$pdf->SetLineWidth(0.2);
$pdf->SetDrawColor(0, 0, 0);
$pdf->Ln(5);

lap_header_tabel($pdf, $kolom);

if (!$data) {
    $pdf->Cell(277, 8, 'Tidak ada data untuk filter ini.', 1, 1, 'C');
}

$no = 1;
foreach ($data as $r) {
    if ($pdf->GetY() > 185) {
        $pdf->SetFont('Arial', 'I', 7.5);
        $pdf->SetXY(10, 200);
        $pdf->Cell(0, 4, 'Halaman ' . $pdf->PageNo() . ' dari {nb}', 0, 0, 'R');
        $pdf->AddPage();
        lap_header_tabel($pdf, $kolom);
    }
    $isi = ($no % 2 === 0);
    $pdf->SetFillColor(240, 244, 250);

    if (!empty($r['nihil'])) {
        // Pegawai tanpa cuti: nama tetap tercantum, keterangan NIHIL (poin revisi 13)
        $lebarAwal = 0;
        $nilaiNihil = array($no, nama_dengan_gelar($r), $r['nip_pegawai'], $r['jabatan'], $r['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS');
        foreach ($kolom as $i => $k) {
            if ($i < 5) {
                $pdf->Cell($k[1], 6, lap_potong($pdf, $nilaiNihil[$i], $k[1]), 1, 0, $k[2], $isi);
            } else {
                $lebarAwal += $k[1];
            }
        }
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell($lebarAwal, 6, 'NIHIL', 1, 0, 'C', $isi);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Ln();
        $no++;
        continue;
    }

    $nilai = array(
        $no,
        nama_dengan_gelar($r),
        $r['nip_pegawai'],
        $r['jabatan'],
        $r['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS',
        $r['jenis_cuti'],
        laporan_tanggal_pendek($r['tanggal_mulai']) . ' - ' . laporan_tanggal_pendek($r['tanggal_selesai']),
        (int) $r['lama_cuti_hari'] . ' hr',
        $r['nomor_surat_manual'] ? $r['nomor_surat_manual'] : '-',
        $r['status_persetujuan'],
    );
    foreach ($kolom as $i => $k) {
        $pdf->Cell($k[1], 6, lap_potong($pdf, $nilai[$i], $k[1]), 1, 0, $k[2], $isi);
    }
    $pdf->Ln();
    $no++;
}

// Rekap per jenis cuti + tanda tangan
$tinggiRekap = 7 + 6 * (count($rekap['per_jenis']) + 2) + 40;
if ($pdf->GetY() + $tinggiRekap > 195) {
    $pdf->SetFont('Arial', 'I', 7.5);
    $pdf->SetXY(10, 200);
    $pdf->Cell(0, 4, 'Halaman ' . $pdf->PageNo() . ' dari {nb}', 0, 0, 'R');
    $pdf->AddPage();
}
$pdf->Ln(5);
$yRekap = $pdf->GetY();

$pdf->SetFont('Arial', 'B', 8.5);
$pdf->SetFillColor(13, 39, 87);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(50, 7, 'Jenis Cuti', 1, 0, 'C', true);
$pdf->Cell(30, 7, 'Jumlah Pengajuan', 1, 0, 'C', true);
$pdf->Cell(25, 7, 'Total Hari', 1, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('Arial', '', 8);
foreach ($rekap['per_jenis'] as $jenis => $x) {
    $pdf->Cell(50, 6, lap_txt($jenis), 1, 0, 'L');
    $pdf->Cell(30, 6, $x['jumlah'], 1, 0, 'C');
    $pdf->Cell(25, 6, $x['hari'], 1, 1, 'C');
}
$pdf->SetFont('Arial', 'B', 8);
$pdf->Cell(50, 6, 'TOTAL', 1, 0, 'L');
$pdf->Cell(30, 6, $rekap['total_pengajuan'], 1, 0, 'C');
$pdf->Cell(25, 6, $rekap['total_hari'], 1, 1, 'C');
if (!empty($filter['nihil'])) {
    $pdf->SetFont('Arial', '', 8);
    $pdf->Cell(50, 6, 'Pegawai NIHIL (tidak cuti)', 1, 0, 'L');
    $pdf->Cell(55, 6, $rekap['jumlah_nihil'] . ' orang', 1, 1, 'C');
}

// Kolom tanda tangan (kanan)
$bulanIndo = laporan_daftar_bulan();
$tglCetak = date('j') . ' ' . $bulanIndo[(int) date('n')] . ' ' . date('Y');
$xTtd = 200;
$pdf->SetFont('Arial', '', 9);
$pdf->SetXY($xTtd, $yRekap);
$pdf->Cell(80, 5, 'Palembang, ' . $tglCetak, 0, 2, 'C');
$pdf->Cell(80, 5, 'Petugas Kepegawaian,', 0, 2, 'C');
$pdf->Ln(18);
$pdf->SetX($xTtd);
$pdf->SetFont('Arial', 'BU', 9);
$pdf->Cell(80, 5, lap_txt($userCetak['nama']), 0, 2, 'C');
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(80, 5, 'NIP. ' . lap_txt($userCetak['nip']), 0, 2, 'C');

// Nomor halaman terakhir
$pdf->SetFont('Arial', 'I', 7.5);
$pdf->SetXY(10, 200);
$pdf->Cell(0, 4, 'Dicetak dari SICUPAL pada ' . date('d/m/Y H:i') . '   |   Halaman ' . $pdf->PageNo() . ' dari {nb}', 0, 0, 'R');

$pdf->Output('I', laporan_nama_file($filter, 'pdf'));