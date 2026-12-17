<?php
/**
 * FORMULIR PERMINTAAN DAN PEMBERIAN CUTI (Lampiran II SE Sekma No. 13 Tahun 2019)
 *
 * Layout meniru PDF contoh "form cuti 2026" (Google Sheets, ukuran F4/Folio
 * 215.9 x 330.2 mm). Semua koordinat di bawah diambil langsung dari PDF contoh
 * (dalam mm), jadi posisi garis/kolom/baris sama persis.
 *
 * Variabel yang diharapkan sudah tersedia (sama seperti file lama):
 *   $cuti, $atasan, $ketua, $namaVerifikator
 * Fungsi/konstanta yang diharapkan sudah tersedia:
 *   format_tanggal_indo(), get_sisa_cuti_tahun(), UPLOAD_TTD_PATH, UPLOAD_TTD_LIVE_PATH
 */

// Pengaman: pastikan library FPDF termuat walaupun file ini dipanggil
// tanpa lewat cetak_formulir.php.
if (!class_exists('FPDF')) {
    require_once dirname(__FILE__) . '/includes/fpdf/fpdf.php';
}
// v2.12/v2.13: pembuat QR Code mandiri (tanpa layanan luar) untuk QR tanda tangan
require_once dirname(__FILE__) . '/includes/qrcode.php';

function angka_romawi_bulan($bulan)
{
    $romawi = array('', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII');
    return $romawi[(int) $bulan];
}

// ---------------------------------------------------------------------------
// Tanggal acuan = tanggal_diajukan (tetap/historis), BUKAN date() hari ini,
// supaya nomor & tanggal surat tidak berubah saat PDF dicetak ulang.
// ---------------------------------------------------------------------------
$tanggalAcuan  = !empty($cuti['tanggal_diajukan']) ? $cuti['tanggal_diajukan'] : date('Y-m-d');
// Cuti Sakit sering diajukan SETELAH sembuh: tanggal surat dibuat sesuai
// tanggal mulai sakit (saat pengajuan sakitnya), bukan tanggal input di sistem.
if ($cuti['jenis_cuti'] === 'Sakit' && !empty($cuti['tanggal_mulai']) && $cuti['tanggal_mulai'] < substr($tanggalAcuan, 0, 10)) {
    $tanggalAcuan = $cuti['tanggal_mulai'];
}

// Satker Luar: formulir dibuat di kota satker-nya (mis. Bandar Lampung), bukan Palembang
$isSatkerLuarForm = !empty($cuti['is_satker_luar']) && (int) $cuti['is_satker_luar'] === 1;
$kotaSurat = 'Palembang';
$namaSatkerForm = '';
if ($isSatkerLuarForm) {
    $tebakSatker = function_exists('tebak_satker_dari_jabatan') ? tebak_satker_dari_jabatan($cuti['jabatan']) : null;
    $kotaSurat = !empty($cuti['satker_kota']) ? $cuti['satker_kota'] : ($tebakSatker ? $tebakSatker['kota'] : 'Palembang');
    $namaSatkerForm = !empty($cuti['satker_nama']) ? $cuti['satker_nama'] : ($tebakSatker ? $tebakSatker['nama'] : '');
}
$bulanRomawi   = angka_romawi_bulan(date('n', strtotime($tanggalAcuan)));
$tahunAcuan    = (int) date('Y', strtotime($tanggalAcuan));

// PPPK memakai formulir Lampiran II Keputusan Sekma No. 212/2024 (poin revisi 21)
$isPppkForm = (isset($cuti['status_kepegawaian']) && $cuti['status_kepegawaian'] === 'PPPK');

// Nomor: diisi MANUAL oleh Kepegawaian (verifikasi / Arsip), khusus pegawai
// internal PTTUN. Kalau belum diisi -> format dengan nomor urut dikosongkan.
if (!empty($cuti['is_satker_luar']) && (int) $cuti['is_satker_luar'] === 1) {
    $teksNomor = ''; // Satker Luar: nomor dikosongkan
} elseif (!empty($cuti['nomor_surat_manual'])) {
    $teksNomor = $cuti['nomor_surat_manual'];
} else {
    $formatKosong = function_exists('pengaturan_get')
        ? pengaturan_get($isPppkForm ? 'nomor_surat_format_pppk' : 'nomor_surat_format', '{NO}/KPTTUN.W5-TUN/KP5.3/{BLN}/{THN}')
        : '{NO}/KPTTUN.W5-TUN/KP5.3/{BLN}/{THN}';
    $teksNomor = str_replace(array('{NO}', '{BLN}', '{BULAN}', '{THN}'),
        array('                ', ' ' . $bulanRomawi . ' ', date('m', strtotime($tanggalAcuan)), $tahunAcuan), $formatKosong);
}

if ($isPppkForm) {
    $jenisCutiUrut = array(
        1 => array('Tahunan', 'CUTI TAHUNAN'),
        2 => array('Sakit', 'CUTI SAKIT'),
        3 => array('Melahirkan', 'CUTI MELAHIRKAN'),
        4 => array('', ''),
    );
} else {
    $jenisCutiUrut = array(
        1 => array('Tahunan', 'CUTI TAHUNAN'),
        2 => array('Besar', 'CUTI BESAR'),
        3 => array('Sakit', 'CUTI SAKIT'),
        4 => array('Melahirkan', 'CUTI MELAHIRKAN'),
        5 => array('Alasan Penting', 'CUTI KARENA ALASAN PENTING'),
        6 => array('CLTN', 'CUTI DI LUAR TANGGUNGAN NEGARA'),
    );
}

class FormulirCutiPDF extends FPDF
{
    function Header() {}
    function Footer() {}

    /** cMargin di FPDF bersifat protected -> sediakan setter/getter. */
    function SetCMargin($m) { $this->cMargin = $m; }
    function GetCMargin() { return $this->cMargin; }

    /** Elips/lingkaran (4 kurva Bezier) -- tidak ada di FPDF inti. */
    function Ellipse($x, $y, $rx, $ry, $style = 'F')
    {
        if ($style === 'F') { $op = 'f'; } elseif ($style === 'FD' || $style === 'DF') { $op = 'B'; } else { $op = 'S'; }
        $lx = 4 / 3 * (sqrt(2) - 1) * $rx;
        $ly = 4 / 3 * (sqrt(2) - 1) * $ry;
        $k = $this->k;
        $h = $this->h;
        $this->_out(sprintf('%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c', ($x + $rx) * $k, ($h - $y) * $k, ($x + $rx) * $k, ($h - ($y - $ly)) * $k, ($x + $lx) * $k, ($h - ($y - $ry)) * $k, $x * $k, ($h - ($y - $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $lx) * $k, ($h - ($y - $ry)) * $k, ($x - $rx) * $k, ($h - ($y - $ly)) * $k, ($x - $rx) * $k, ($h - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $rx) * $k, ($h - ($y + $ly)) * $k, ($x - $lx) * $k, ($h - ($y + $ry)) * $k, $x * $k, ($h - ($y + $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c %s', ($x + $lx) * $k, ($h - ($y + $ry)) * $k, ($x + $rx) * $k, ($h - ($y + $ly)) * $k, ($x + $rx) * $k, ($h - $y) * $k, $op));
    }
}

// ---------------------------------------------------------------------------
// Helper gambar & teks
// ---------------------------------------------------------------------------

/** Centang vector (bukan karakter font). */
function gambar_centang($pdf, $xTengah, $yTengah, $ukuran = 3.2)
{
    $pdf->SetDrawColor(0, 110, 60);
    $pdf->SetLineWidth(0.55);
    $pdf->Line($xTengah - $ukuran * 0.5,  $yTengah,                    $xTengah - $ukuran * 0.12, $yTengah + $ukuran * 0.42);
    $pdf->Line($xTengah - $ukuran * 0.12, $yTengah + $ukuran * 0.42,   $xTengah + $ukuran * 0.55, $yTengah - $ukuran * 0.45);
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.22);
}

/** Badge paraf bulat biru dengan centang putih. */
function gambar_badge_paraf($pdf, $xTengah, $yTengah, $diameter = 5)
{
    $pdf->SetFillColor(79, 157, 245);
    $pdf->Ellipse($xTengah, $yTengah, $diameter / 2, $diameter / 2, 'F');
    $pdf->SetDrawColor(255, 255, 255);
    $pdf->SetLineWidth(0.5);
    $u = $diameter * 0.55;
    $pdf->Line($xTengah - $u * 0.5, $yTengah,            $xTengah - $u * 0.1,  $yTengah + $u * 0.4);
    $pdf->Line($xTengah - $u * 0.1, $yTengah + $u * 0.4, $xTengah + $u * 0.55, $yTengah - $u * 0.45);
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.22);
}

/** Kotak (border) di posisi absolut, opsional berisi centang. */
function kotak($pdf, $x, $y, $w, $h, $centang = false)
{
    $pdf->Rect($x, $y, $w, $h);
    if ($centang) {
        gambar_centang($pdf, $x + $w / 2, $y + $h / 2, min($w, $h) * 0.55);
    }
}

/**
 * Teks satu baris di posisi absolut, rata vertikal tengah di dalam tinggi $h.
 * Ukuran font otomatis diperkecil kalau teks lebih lebar dari kolomnya
 * (Arial standar FPDF lebih lebar dari Calibri/Arial Narrow di contoh).
 */
function teks($pdf, $x, $y, $w, $h, $isi, $align = 'L', $style = '', $ukuran = 8)
{
    $isi = (string) $isi;
    $pdf->SetFont('Arial', $style, $ukuran);
    $batas = $w - 2 * $pdf->GetCMargin();
    while ($ukuran > 4.5 && $pdf->GetStringWidth($isi) > $batas) {
        $ukuran -= 0.2;
        $pdf->SetFont('Arial', $style, $ukuran);
    }
    $pdf->SetXY($x, $y);
    $pdf->Cell($w, $h, $isi, 0, 0, $align);
}

/** Teks (boleh beberapa baris) rata tengah horizontal & vertikal di dalam kotak. */
function teks_kotak_tengah($pdf, $x, $y, $w, $h, $isi, $ukuran = 8, $tinggiBaris = 4.4)
{
    $pdf->SetFont('Arial', '', $ukuran);
    $lebar = $w - 2;
    $jumlahBaris = max(1, (int) ceil($pdf->GetStringWidth($isi) / $lebar));
    $offset = max(0.4, ($h - $jumlahBaris * $tinggiBaris) / 2);
    $pdf->SetXY($x + 1, $y + $offset);
    $pdf->MultiCell($lebar, $tinggiBaris, $isi, 0, 'C');
}

/**
 * Teks yang boleh turun jadi 2 baris di dalam kotak (untuk jabatan/unit kerja
 * yang panjang -- poin revisi 4: jabatan lengkap dari Data Pegawai ikut
 * tercetak, tidak dipotong lagi).
 */
function teks_dua_baris($pdf, $x, $y, $w, $h, $isi, $ukuran = 8)
{
    $isi = trim((string) $isi);
    $pdf->SetFont('Arial', '', $ukuran);
    $batas = $w - 2 * $pdf->GetCMargin();
    if ($pdf->GetStringWidth($isi) <= $batas || $h < 6) {
        // Kotak pendek (1 baris): cukup perkecil huruf supaya muat
        teks($pdf, $x, $y, $w, $h, $isi, 'L', '', $ukuran);
        return;
    }
    // Cari ukuran font terbesar yang muat dalam 2 baris
    for ($u = $ukuran; $u >= 4.6; $u -= 0.2) {
        $pdf->SetFont('Arial', '', $u);
        $kata = explode(' ', $isi);
        $baris = array('');
        foreach ($kata as $k) {
            $coba = $baris[count($baris) - 1] === '' ? $k : $baris[count($baris) - 1] . ' ' . $k;
            if ($pdf->GetStringWidth($coba) <= $batas) {
                $baris[count($baris) - 1] = $coba;
            } else {
                $baris[] = $k;
            }
        }
        $muat = count($baris) <= 2;
        foreach ($baris as $b) {
            if ($pdf->GetStringWidth($b) > $batas) { $muat = false; }
        }
        if ($muat) {
            $tinggiBaris = min($h / 2, $u * 0.45);
            $yAwal = $y + ($h - $tinggiBaris * count($baris)) / 2;
            foreach ($baris as $i => $b) {
                $pdf->SetXY($x, $yAwal + $i * $tinggiBaris);
                $pdf->Cell($w, $tinggiBaris, $b, 0, 0, 'L');
            }
            return;
        }
    }
    teks($pdf, $x, $y, $w, $h, $isi, 'L', '', 4.6);
}

function tipe_gambar($path)
{
    $info = @getimagesize($path);
    if ($info && $info[2] == IMAGETYPE_JPEG) { return 'JPEG'; }
    if ($info && $info[2] == IMAGETYPE_PNG)  { return 'PNG'; }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'jpg' || $ext === 'jpeg') { return 'JPEG'; }
    return 'PNG';
}

function path_tanda_tangan($namaFile)
{
    if (empty($namaFile)) { return false; }
    $path = UPLOAD_TTD_PATH . '/' . $namaFile;
    return is_readable($path) ? $path : false;
}

/** Tanda tangan LIVE (digambar saat aksi) -- diprioritaskan di atas TTD profil. */
function path_tanda_tangan_live($namaFile)
{
    if (empty($namaFile)) { return false; }
    $path = UPLOAD_TTD_LIVE_PATH . '/' . $namaFile;
    return is_readable($path) ? $path : false;
}

/**
 * Tempel tanda tangan di kotak $lebar x $tinggi mm (tengah horizontal di
 * $xTengah, mulai $y). v2.10: proporsi gambar DIJAGA -- gambar diperkecil
 * agar muat di kotak lalu ditaruh di tengah, tidak lagi ditarik/digepengkan.
 */
function gambar_ttd($pdf, $path, $xTengah, $y, $lebar, $tinggi)
{
    if (!$path) {
        return;
    }
    $w = $lebar;
    $h = $tinggi;
    $ukuran = @getimagesize($path);
    if ($ukuran && $ukuran[0] > 0 && $ukuran[1] > 0) {
        $skala = min($lebar / $ukuran[0], $tinggi / $ukuran[1]);
        $w = $ukuran[0] * $skala;
        $h = $ukuran[1] * $skala;
    }
    $pdf->Image($path, $xTengah - $w / 2, $y + ($tinggi - $h) / 2, $w, $h, tipe_gambar($path));
}

// v2.17: nama_jenis_surat_cuti() & status_bagian_vii() dipindah ke includes/fitur.php (dipakai juga oleh ttd.php)

/**
 * v2.13: isi QR di kotak tanda tangan. Sesuai permintaan: keterangan surat
 * telah ditandatangani, jenis surat, dan tanggal tanda tangan. Dibuat
 * sependek mungkin karena QR-nya kecil (+/- 10 mm) agar tetap mudah dipindai.
 */
function teks_qr_ttd($cuti, $jenisSurat, $waktu, $statusBlok = 'Disetujui', $blok = 'p')
{
    // v2.17: QR berisi ALAMAT halaman verifikasi di SICUPAL (bukan teks lepas),
    // sehingga hasil pindai langsung dibuka & ditampilkan di dalam sistem.
    return url_verifikasi_ttd($cuti['id_cuti'], $blok);
}

/**
 * Blok VII / VIII: judul, 4 pilihan (header + kotak centang), lalu kotak
 * tanda tangan di kolom paling kanan (TIDAK DISETUJUI) setinggi 24.5 mm.
 */
function blok_keputusan($pdf, $L, $W, $y, $judul, $status, $jabatan, $nama, $nip, $pathTtd, $offsetJabatan, $teksQr = '')
{
    $lebar = array(28.1, 28.1, 56.5, 56.5);
    $label = array('DISETUJUI', 'PERUBAHAN', 'DITANGGUHKAN', 'TIDAK DISETUJUI');
    $tanda = array(
        ($status === 'Disetujui'),
        ($status === 'Perubahan' || $status === 'Dikembalikan'),
        ($status === 'Ditangguhkan'),
        ($status === 'Ditolak'),
    );

    // Judul
    kotak($pdf, $L, $y, $W, 4.6);
    teks($pdf, $L, $y, $W, 4.6, $judul);

    // Header 4 pilihan + kotak centang
    $x = $L;
    for ($i = 0; $i < 4; $i++) {
        kotak($pdf, $x, $y + 4.6, $lebar[$i], 4.6);
        teks($pdf, $x, $y + 4.6, $lebar[$i], 4.6, $label[$i], 'C');
        kotak($pdf, $x, $y + 9.2, $lebar[$i], 7.0, $tanda[$i]);
        $x += $lebar[$i];
    }

    // Kotak tanda tangan (kolom kanan)
    $xTtd = $L + $lebar[0] + $lebar[1] + $lebar[2];
    $yTtd = $y + 16.2;
    $wTtd = $lebar[3];
    // v2.14: kotak tanda tangan dipertinggi 4 mm (24,5 -> 28,5) supaya QR cukup besar untuk dipindai HP
    $tinggiKotak = 28.5;
    kotak($pdf, $xTtd, $yTtd, $wTtd, $tinggiKotak);
    // v2.16: QR tanda tangan untuk setiap keputusan final (Disetujui / Tidak Disetujui / Ditangguhkan)
    // v2.21: SEMUA tanda tangan berbentuk QR (tidak ada lagi gambar tanda tangan) untuk setiap keputusan
    $adaQr = (in_array($status, array('Disetujui', 'Ditolak', 'Ditangguhkan', 'Perubahan', 'Dikembalikan'), true) && $teksQr !== '');
    if ($adaQr) {
        $offsetJabatan = 1.2; // jabatan dirapatkan ke atas, ruang di bawahnya untuk QR
    }
    $bawahJabatan = $yTtd + $offsetJabatan + 2.6;
    $xTengah = $xTtd + $wTtd / 2;

    // Jabatan panjang (mis. Kepala Subbagian Tata Usaha dan Rumah Tangga) dibagi 2 baris
    $pdf->SetFont('Arial', '', 7.3);
    if ($pdf->GetStringWidth($jabatan) > $wTtd - 2 * $pdf->GetCMargin()) {
        $kata = explode(' ', $jabatan);
        $bagi = (int) ceil(count($kata) / 2);
        // Usahakan pemisah di antara "Kepala Subbagian" dan nama subbagiannya
        if (count($kata) > 3 && stripos($jabatan, 'Kepala Subbagian ') === 0) { $bagi = 2; }
        $baris1 = implode(' ', array_slice($kata, 0, $bagi));
        $baris2 = implode(' ', array_slice($kata, $bagi));
        teks($pdf, $xTtd, $yTtd + 0.4, $wTtd, 2.6, $baris1, 'C', '', 6.8);
        teks($pdf, $xTtd, $yTtd + 2.8, $wTtd, 2.6, $baris2, 'C', '', 6.8);
        $bawahJabatan = $yTtd + 5.2;
    } else {
        teks($pdf, $xTtd, $yTtd + $offsetJabatan, $wTtd, 3.0, $jabatan, 'C', '', 7.3);
    }

    if ($adaQr) {
        // v2.14: QR sebesar mungkin di antara jabatan dan nama (+/- 15-16 mm)
        $atasQr = $bawahJabatan + 0.4;
        $sisiQr = ($yTtd + 20.1) - $atasQr;
        try {
            qr_gambar_pdf($pdf, $teksQr, $xTengah - $sisiQr / 2, $atasQr, $sisiQr, 'auto', 3, 3); // v2.17: alamat pendek -> QR versi 3
        } catch (Exception $e) {
            error_log('SICUPAL QR tanda tangan gagal: ' . $e->getMessage());
        }
    }

    teks($pdf, $xTtd, $yTtd + 19.4, $wTtd, 4.4, $nama, 'C');
    teks($pdf, $xTtd, $yTtd + 24.0, $wTtd, 4.4, 'NIP. ' . $nip, 'C');
}

// ---------------------------------------------------------------------------
// Dokumen: F4/Folio 215.9 x 330.2 mm, margin kiri-kanan 23.4 mm
// ---------------------------------------------------------------------------
$L = 23.4;          // x awal tabel
$W = 169.2;         // lebar tabel  (x akhir = 192.6)
$R = $L + $W;

$pdf = new FormulirCutiPDF('P', 'mm', array(215.9, 330.2));
$pdf->SetMargins($L, 10, $L);
$pdf->SetAutoPageBreak(false);
$pdf->AddPage();
$pdf->SetCMargin(0.8);
$pdf->SetLineWidth(0.22);
$pdf->SetFont('Arial', '', 8);

// ---- Kop lampiran (kanan atas) ----
$xKop = 119.8;
if ($isPppkForm) {
    teks($pdf, $xKop, 12.2, 73, 4.0, 'LAMPIRAN II', 'L', '', 7.3);
    teks($pdf, $xKop, 16.2, 73, 4.0, 'KEPUTUSAN SEKRETARIS MAHKAMAH AGUNG', 'L', '', 7.3);
    teks($pdf, $xKop, 20.2, 73, 4.0, 'REPUBLIK INDONESIA', 'L', '', 7.3);
    teks($pdf, $xKop, 24.2, 73, 4.0, 'NOMOR 212/SEK/SK.KP5.3/II/2024', 'L', '', 7.3);
    teks($pdf, $xKop, 28.2, 73, 4.0, 'TANGGAL 23 FEBRUARI 2024', 'L', '', 7.3);
    $tujuanSurat = 'Yth, Sekretaris Pengadilan Tinggi Tata Usaha Negara Palembang';
} else {
    teks($pdf, $xKop, 19.1, 73, 4.4, 'LAMPIRAN II', 'L', '', 7.3);
    teks($pdf, $xKop, 23.5, 73, 4.4, 'SURAT EDARAN SEKRETARIS MAHKAMAH AGUNG', 'L', '', 7.3);
    teks($pdf, $xKop, 27.9, 73, 4.4, 'REPUBLIK INDONESIA NOMOR 13 TAHUN 2019', 'L', '', 7.3);
    $tujuanSurat = 'Yth, Ketua Pengadilan Tinggi Tata Usaha Negara Palembang';
}

teks($pdf, $xKop, 36.8, 73, 4.3, $kotaSurat . ',  ' . format_tanggal_panjang($tanggalAcuan), 'L', '', 8);
teks($pdf, $xKop, 41.1, 73, 4.3, $tujuanSurat, 'L', '', 7.4);
teks($pdf, $xKop, 45.4, 73, 4.3, 'di', 'L', '', 8);
teks($pdf, $xKop + 4.9, 49.7, 68, 4.3, 'Palembang', 'L', '', 8);

// ---- Judul ----
teks($pdf, $L, 62.9, $W, 4.4, 'FORMULIR PERMINTAAN DAN PEMBERIAN CUTI', 'C', 'B', 7.6);
teks($pdf, $L, 67.3, $W, 4.4, 'NOMOR : ' . $teksNomor, 'C', '', 7.6);

// ---- I. DATA PEGAWAI (y 71.4 - 96.7) ----
$c1 = 28.1; $c2 = 48.8; $c3 = 19.5; $c4 = 72.8;
kotak($pdf, $L, 71.4, $W, 4.4);
teks($pdf, $L, 71.4, $W, 4.4, 'I. DATA PEGAWAI');

// Jabatan LENGKAP dari Data Pegawai (dulu dipotong sebelum koma)
$jabatanLengkap = trim($cuti['jabatan']);
$unitKerja = $isSatkerLuarForm && $namaSatkerForm !== ''
    ? $namaSatkerForm
    : ($cuti['unit_kerja'] ? $cuti['unit_kerja'] : 'Pengadilan Tinggi TUN Palembang');
$namaPegawaiPdf = nama_dengan_gelar(array('nama' => $cuti['nama_pegawai'],
    'gelar_depan' => isset($cuti['gelar_depan']) ? $cuti['gelar_depan'] : '',
    'gelar_belakang' => isset($cuti['gelar_belakang']) ? $cuti['gelar_belakang'] : ''));
$teksMasaKerja = (isset($masaKerjaPdf) && $masaKerjaPdf['tanggal_acuan'] !== null)
    ? $masaKerjaPdf['tahun'] . ' Tahun ' . $masaKerjaPdf['bulan'] . ' Bulan' : '-';

if ($isPppkForm) {
    // SK 212/2024: nama, NIP, jabatan, masa kerja, unit kerja
    $dataPegawai = array(
        array(75.8, 4.4, 'NAMA',       $namaPegawaiPdf, 'NIP.',       $cuti['nip_pegawai']),
        array(80.2, 7.7, 'JABATAN',    $jabatanLengkap, 'MASA KERJA', $teksMasaKerja),
        array(87.9, 4.4, 'UNIT KERJA', $unitKerja,      null,         null),
    );
} else {
    $dataPegawai = array(
        array(75.8, 4.4, 'NAMA',       $namaPegawaiPdf, 'NIP.',       $cuti['nip_pegawai']),
        array(80.2, 7.7, 'JABATAN',    $jabatanLengkap, 'GOL. RUANG', $cuti['gol_ruang']),
        array(87.9, 4.4, 'UNIT KERJA', $unitKerja,      'MASA KERJA', $teksMasaKerja),
    );
}
foreach ($dataPegawai as $b) {
    list($yb, $hb, $la, $va, $lb, $vb) = $b;
    kotak($pdf, $L, $yb, $c1, $hb);
    teks($pdf, $L, $yb, $c1, $hb, $la);
    if ($lb === null) {
        kotak($pdf, $L + $c1, $yb, $c2 + $c3 + $c4, $hb);
        teks_dua_baris($pdf, $L + $c1, $yb, $c2 + $c3 + $c4, $hb, $va);
        continue;
    }
    kotak($pdf, $L + $c1, $yb, $c2, $hb);
    kotak($pdf, $L + $c1 + $c2, $yb, $c3, $hb);
    kotak($pdf, $L + $c1 + $c2 + $c3, $yb, $c4, $hb);
    teks_dua_baris($pdf, $L + $c1, $yb, $c2, $hb, $va);
    teks($pdf, $L + $c1 + $c2, $yb, $c3, $hb, $lb);
    teks($pdf, $L + $c1 + $c2 + $c3, $yb, $c4, $hb, $vb);
}
kotak($pdf, $L, 92.3, $W, 4.4);      // baris kosong penutup

// ---- II. JENIS CUTI (y 101.1 - 119.1) ----
kotak($pdf, $L, 101.1, $W, 4.4);
teks($pdf, $L, 101.1, $W, 4.4, 'II. JENIS CUTI YANG DIAMBIL');

$yJenis = array(105.5, 109.9, 114.5);
$hJenis = array(4.4, 4.6, 4.6);
$jumlahBarisJenis = $isPppkForm ? 2 : 3;
for ($baris = 1; $baris <= $jumlahBarisJenis; $baris++) {
    $yb = $yJenis[$baris - 1];
    $hb = $hJenis[$baris - 1];
    $kiri  = $jenisCutiUrut[$baris * 2 - 1];
    $kanan = $jenisCutiUrut[$baris * 2];

    kotak($pdf, 23.4, $yb, 14.1, $hb);                                   // nomor
    teks($pdf, 23.4, $yb, 14.1, $hb, ($baris * 2 - 1) . '.', 'C');
    kotak($pdf, 37.5, $yb, 42.1, $hb);                                   // label kiri
    teks($pdf, 37.5, $yb, 42.1, $hb, $kiri[1]);
    kotak($pdf, 79.6, $yb, 20.7, $hb, ($cuti['jenis_cuti'] === $kiri[0]));   // centang kiri

    kotak($pdf, 100.3, $yb, 78.4, $hb);                                  // label kanan (dengan nomor)
    teks($pdf, 100.3, $yb, 78.4, $hb, $kanan[1] !== '' ? ($baris * 2) . '. ' . $kanan[1] : '');
    kotak($pdf, 178.7, $yb, 13.9, $hb, ($kanan[0] !== '' && $cuti['jenis_cuti'] === $kanan[0])); // centang kanan
}

// ---- III. ALASAN CUTI (y 123.7 - 137.5) ----
kotak($pdf, $L, 123.7, $W, 4.6);
teks($pdf, $L, 123.7, $W, 4.6, 'III. ALASAN CUTI');
kotak($pdf, $L, 128.3, $W, 9.2);
$pdf->SetFont('Arial', '', 8);
if ($pdf->GetStringWidth($cuti['alasan_cuti']) <= $W - 2) {
    teks($pdf, $L, 128.3, $W, 9.2, $cuti['alasan_cuti']);
} else {
    $pdf->SetXY($L + 0.8, 128.8);
    $pdf->MultiCell($W - 1.6, 4.0, $cuti['alasan_cuti'], 0, 'L');
}

// ---- IV. LAMANYA CUTI (y 142.1 - 151.4) ----
kotak($pdf, $L, 142.1, $W, 4.7);
teks($pdf, $L, 142.1, $W, 4.7, 'IV. LAMANYA CUTI');
$lam = array(28.1, 48.8, 19.5, 28.1, 12.8, 31.9);
$isiLam = array(
    'Selama',
    (int) $cuti['lama_cuti_hari'] . ' Hari',
    'Mulai Tanggal',
    format_tanggal_indo($cuti['tanggal_mulai']),
    's/d',
    format_tanggal_indo($cuti['tanggal_selesai']),
);
$x = $L;
for ($i = 0; $i < 6; $i++) {
    kotak($pdf, $x, 146.8, $lam[$i], 4.6);
    teks($pdf, $x, 146.8, $lam[$i], 4.6, $isiLam[$i], 'C');
    $x += $lam[$i];
}

// ---- V. CATATAN CUTI (y 156.0 - 183.6) ----
kotak($pdf, $L, 156.0, $W, 4.6);
teks($pdf, $L, 156.0, $W, 4.6, 'V. CATATAN CUTI');

// Data tahunan: 3 tahun terakhir mengikuti tahun tanggal pengajuan.
$tahunN2 = $tahunAcuan - 2;
$tahunN1 = $tahunAcuan - 1;
$tahunN  = $tahunAcuan;
$sisaN2 = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunN2, !$isSatkerLuarForm);
$sisaN1 = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunN1, !$isSatkerLuarForm);
$sisaN  = get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahunN, !$isSatkerLuarForm);

// Sisa sebelum/sesudah dihitung dari saldo NYATA di database (tabel
// sisa_cuti_tahun, sudah memperhitungkan aturan N-2/N-1/N). Kalau cuti ini
// sudah disetujui (saldo sudah terpotong), sisa "sebelum" = saldo sekarang
// + hari yang diambil; kalau belum disetujui, saldo sekarang = sisa sebelum.
if ($isSatkerLuarForm) {
    // Satker Luar mengelola sisa cutinya sendiri (tidak dipotong sistem):
    // sisa sebelum = jumlah isian mereka, tanpa penyesuaian apa pun.
    $manualSatker = sisa_cuti_manual_satker($cuti['nip_pegawai']);
    $saldoKini = 0;
    foreach ($manualSatker['tahun'] as $v) { $saldoKini += (int) $v; }
    $sudahPotong = false;
    $sisaN2 = isset($manualSatker['tahun'][$tahunN2]) ? $manualSatker['tahun'][$tahunN2] : null;
    $sisaN1 = isset($manualSatker['tahun'][$tahunN1]) ? $manualSatker['tahun'][$tahunN1] : null;
    $sisaN  = isset($manualSatker['tahun'][$tahunN])  ? $manualSatker['tahun'][$tahunN]  : null;
} else {
    $infoSaldo   = $isPppkForm ? hitung_sisa_cuti_tahunan_pppk($cuti['nip_pegawai']) : hitung_sisa_cuti_tahunan_tersedia($cuti['nip_pegawai']);
    $saldoKini   = isset($infoSaldo['total']) ? (int) $infoSaldo['total'] : 0;
    $sudahPotong = (!empty($cuti['sudah_dipotong']) || $cuti['status_persetujuan'] === 'Disetujui');
}
$diambil     = ($cuti['jenis_cuti'] === 'Tahunan') ? (int) $cuti['lama_cuti_hari'] : 0;
$sisaSebelum = $sudahPotong ? $saldoKini + $diambil : $saldoKini;
$sisaSesudah = $sisaSebelum - $diambil;

// Kolom kiri: 1. CUTI TAHUNAN
kotak($pdf, 23.4, 160.6, 76.9, 4.6);
teks($pdf, 23.4, 160.6, 76.9, 4.6, '1. CUTI TAHUNAN');

// Kolom tengah: PARAF PETUGAS CUTI (header 2 baris + kotak paraf)
kotak($pdf, 100.3, 160.6, 19.5, 9.2);
teks($pdf, 100.3, 160.6, 19.5, 4.6, 'PARAF PETUGAS', 'C', '', 6);
teks($pdf, 100.3, 165.2, 19.5, 4.6, 'CUTI', 'C', '', 6);
kotak($pdf, 100.3, 169.8, 19.5, 13.8);

// Header tabel tahunan
kotak($pdf, 23.4, 165.2, 28.1, 4.6);
kotak($pdf, 51.5, 165.2, 14.1, 4.6);
kotak($pdf, 65.6, 165.2, 34.7, 4.6);
teks($pdf, 23.4, 165.2, 28.1, 4.6, 'TAHUN', 'C');
teks($pdf, 51.5, 165.2, 14.1, 4.6, 'SISA', 'C');
teks($pdf, 65.6, 165.2, 34.7, 4.6, 'KETERANGAN', 'C');

// Baris data tahunan
$isTahunan = ($cuti['jenis_cuti'] === 'Tahunan');
$dataTahun = array(
    array($tahunN2, $sisaN2, 'sisa sebelum diambil = ' . $sisaSebelum, ''),
    array($tahunN1, $sisaN1, 'diambil ' . $diambil . ' hari',         ''),
    array($tahunN,  $sisaN,  'sisa cuti setelah diambil = ' . $sisaSesudah, 'B'),
);
foreach ($dataTahun as $i => $d) {
    $yb = 169.8 + $i * 4.62;
    kotak($pdf, 23.4, $yb, 28.1, 4.62);
    kotak($pdf, 51.5, $yb, 14.1, 4.62);
    kotak($pdf, 65.6, $yb, 34.7, 4.62);
    teks($pdf, 23.4, $yb, 28.1, 4.62, $d[0], 'L', '', 8.5);
    teks($pdf, 51.5, $yb, 14.1, 4.62, ($d[1] === null ? '' : $d[1]), 'C', '', 8);
    teks($pdf, 65.6, $yb, 34.7, 4.62, $d[2], 'C', $d[3], 6.3);
}

// Kolom kanan: 2. s/d 6. jenis cuti + kotak kosong
$jenisKanan = $isPppkForm
    ? array('2. CUTI SAKIT', '3. CUTI MELAHIRKAN', '', '', '')
    : array(
        '2. CUTI BESAR',
        '3. CUTI SAKIT',
        '4. CUTI MELAHIRKAN',
        '5. CUTI KARENA ALASAN PENTING',
        '6. CUTI DI LUAR TANGGUNGAN NEGARA',
    );
foreach ($jenisKanan as $i => $lbl) {
    $yb = 160.6 + $i * 4.6;
    kotak($pdf, 119.8, $yb, 58.9, 4.6);
    teks($pdf, 119.8, $yb, 58.9, 4.6, $lbl);
    kotak($pdf, 178.7, $yb, 13.9, 4.6);
}

// Paraf petugas: cukup tanda centang (tanpa nama), hanya kalau sudah diverifikasi Kepegawaian
$sudahDiverifikasi = (!empty($cuti['status_verifikasi']) && $cuti['status_verifikasi'] === 'Diterima');
if ($sudahDiverifikasi) {
    gambar_badge_paraf($pdf, 100.3 + 19.5 / 2, 169.8 + 13.8 / 2, 6);
}

// ---- VI. ALAMAT SELAMA MENJALANKAN CUTI (y 188.3 - 220.6) ----
kotak($pdf, $L, 188.3, $W, 4.6);
teks($pdf, $L, 188.3, $W, 4.6, 'VI. ALAMAT SELAMA MENJALANKAN CUTI');

kotak($pdf, 23.4, 192.9, 76.9, 4.6);
kotak($pdf, 100.3, 192.9, 19.5, 4.6);
kotak($pdf, 119.8, 192.9, 72.8, 4.6);
teks($pdf, 100.3, 192.9, 19.5, 4.6, 'Telp.');
teks($pdf, 119.8, 192.9, 72.8, 4.6, (isset($cuti['no_telepon']) && $cuti['no_telepon'] !== '') ? $cuti['no_telepon'] : '-');

kotak($pdf, 23.4, 197.5, 76.9, 23.1);
kotak($pdf, 100.3, 197.5, 92.3, 23.1);
teks_kotak_tengah($pdf, 23.4, 197.5, 76.9, 23.1, $cuti['alamat_cuti'], 8, 4.4);

$xTengahKanan = 100.3 + 92.3 / 2;
teks($pdf, 100.3, 197.7, 92.3, 4.0, 'Hormat Saya,', 'C');

// v2.21: tanda tangan pemohon berbentuk QR (verifikasi di halaman ttd.php, blok "m"); tidak untuk Catat Cuti Manual
if (empty($cuti['is_manual']) || (int) $cuti['is_manual'] !== 1) {
    try {
        qr_gambar_pdf($pdf, url_verifikasi_ttd($cuti['id_cuti'], 'm'), $xTengahKanan - 5.9, 201.6, 11.8, 'auto', 3, 3);
    } catch (Exception $e) {
        error_log('SICUPAL QR pemohon gagal: ' . $e->getMessage());
    }
}

teks($pdf, 100.3, 213.1, 92.3, 3.8, $namaPegawaiPdf, 'C');
teks($pdf, 100.3, 216.7, 92.3, 3.8, 'NIP. ' . $cuti['nip_pegawai'], 'C');

// ---- v2.16: bagian VII mengikuti keputusan Ketua bila atasan langsung pegawai = Ketua ----
$statusVii = status_bagian_vii($cuti);

// ---- v2.13: teks QR tanda tangan (Atasan & Pejabat) -- tidak untuk Catat Cuti Manual ----
$isCutiManual = !empty($cuti['is_manual']) && (int) $cuti['is_manual'] === 1;
$teksQrAtasan = '';
$teksQrPejabat = '';
if (!$isCutiManual) {
    $jenisSuratQr = nama_jenis_surat_cuti($cuti['jenis_cuti'], $isPppkForm);
    $waktuTtdAtasan = !empty($cuti['tanggal_approval_atasan']) ? $cuti['tanggal_approval_atasan'] : null;
    // Atasan langsungnya Ketua (tahap Atasan dilewati): ditandatangani bersamaan dengan keputusan Ketua
    if (!$waktuTtdAtasan && trim($cuti['nip_atasan_langsung']) === trim($cuti['nip_ketua']) && !empty($cuti['tanggal_disetujui'])) {
        $waktuTtdAtasan = $cuti['tanggal_disetujui'];
    }
    $teksQrAtasan = teks_qr_ttd($cuti, $jenisSuratQr, $waktuTtdAtasan, $statusVii, 'a');
    $teksQrPejabat = teks_qr_ttd($cuti, $jenisSuratQr, !empty($cuti['tanggal_disetujui']) ? $cuti['tanggal_disetujui'] : null, $cuti['status_approval_ketua'], 'p');
}

// ---- VII. PERTIMBANGAN ATASAN LANGSUNG (y 225.2) ----
$jabatanAtasanRingkas = $atasan ? jabatan_untuk_ttd($atasan['jabatan']) : '-';
if (!empty($labelAtasanPlh)) { // v2.23: atasan/Ketua sedang digantikan PLH
    $jabatanAtasanRingkas = $labelAtasanPlh;
}
$ttdAtasanPath = path_tanda_tangan_live(isset($cuti['ttd_atasan_live']) ? $cuti['ttd_atasan_live'] : null);
if (!$ttdAtasanPath) {
    $ttdAtasanPath = $atasan ? path_tanda_tangan($atasan['tanda_tangan']) : false;
}
blok_keputusan($pdf, $L, $W, 225.2, 'VII. PERTIMBANGAN ATASAN LANGSUNG',
    $statusVii, $jabatanAtasanRingkas,
    $atasan ? nama_dengan_gelar($atasan) : '-', $cuti['nip_atasan_langsung'], $ttdAtasanPath, 1.6, $teksQrAtasan);

// ---- VIII. KEPUTUSAN PEJABAT YANG BERWENANG (y 274.6; v2.14 turun 4 mm karena kotak TTD VII dipertinggi) ----
$labelJabatanViii = $isPppkForm ? 'Sekretaris' : 'Ketua';
// v2.20: bila yang memutuskan bukan pemegang jabatan aslinya (mis. Wakil Ketua saat Ketua berhalangan), tulis "Plh. Ketua"
if ($ketua && !empty($cuti['nip_ketua']) && stripos(trim((string) $ketua['jabatan']), $labelJabatanViii) !== 0) {
    $labelJabatanViii = 'Plh. ' . $labelJabatanViii;
}
$ttdKetuaPath = path_tanda_tangan_live(isset($cuti['ttd_ketua_live']) ? $cuti['ttd_ketua_live'] : null);
if (!$ttdKetuaPath) {
    $ttdKetuaPath = $ketua ? path_tanda_tangan($ketua['tanda_tangan']) : false;
}
blok_keputusan($pdf, $L, $W, 274.6, 'VIII. KEPUTUSAN PEJABAT YANG BERWENANG MEMBERIKAN CUTI',
    $cuti['status_approval_ketua'], $labelJabatanViii,
    $ketua ? nama_dengan_gelar($ketua) : '-', $cuti['nip_ketua'], $ttdKetuaPath, 2.8, $teksQrPejabat);

// Catatan kaki N / N-1 / N-2 (ada di formulir Lampiran II SK 212/2024)
if ($isPppkForm) {
    // v2.14: dipindah ke ruang kosong kiri bawah blok VIII (halaman jadi lebih panjang 4 mm)
    teks($pdf, $L, 306.0, 110, 3.2, 'Catatan:', 'L', 'B', 6.5);
    teks($pdf, $L, 309.2, 110, 3.2, 'N = Cuti tahun berjalan;', 'L', '', 6.5);
    teks($pdf, $L, 312.4, 110, 3.2, 'N-1 = Sisa cuti 1 tahun sebelumnya;', 'L', '', 6.5);
    teks($pdf, $L, 315.6, 110, 3.2, 'N-2 = Sisa cuti 2 tahun sebelumnya.', 'L', '', 6.5);
}

// Penanda DRAF kalau proses belum final (dilihat pemverifikasi di tengah proses)
if (!empty($isDraft)) {
    $pdf->SetTextColor(190, 30, 30);
    teks($pdf, $L, 10, $W, 5, 'DRAF - proses belum selesai (status: ' . $cuti['status_persetujuan'] . ')', 'L', 'B', 8);
    $pdf->SetTextColor(0, 0, 0);
}

$namaFile = 'Formulir_Cuti_' . ($isPppkForm ? 'PPPK_' : '') . preg_replace('/[^A-Za-z0-9]/', '', $cuti['nip_pegawai']) . '_' . $cuti['id_cuti'] . '.pdf';
if (!empty($modeSimpanPdf)) {
    // Mode kunci dokumen: kembalikan isi PDF ke cetak_formulir.php (disimpan sebagai berkas tetap)
    $isiPdfHasil = $pdf->Output('S', $namaFile);
} else {
    $pdf->Output('I', $namaFile);
}