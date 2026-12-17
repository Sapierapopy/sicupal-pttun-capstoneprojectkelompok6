<?php
/**
 * SICUPAL - cetak_formulir.php
 *
 * Mencetak Formulir Permintaan dan Pemberian Cuti:
 * - PNS  : Lampiran II SE Sekretaris MA RI Nomor 13 Tahun 2019
 * - PPPK : Lampiran II Keputusan Sekretaris MA RI Nomor 212/SEK/SK.KP5.3/II/2024
 *          (poin revisi 21 -- form khusus PPPK, 3 jenis cuti, diputuskan Sekretaris)
 * Dibuat pakai FPDF (murni PHP, kompatibel PHP 5.4.16, tanpa dependency).
 *
 * Bisa dicetak oleh: pegawai pemilik pengajuan (setelah final), Petugas
 * Verifikasi, atasan langsungnya / PLH, Ketua, Sekretaris, Superadmin.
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
require_once dirname(__FILE__) . '/includes/fpdf/fpdf.php';

$user = $tokenLink ? array('nip' => $tokenLink['nip_penerima']) : current_user();
$db = get_db();

$stmt = $db->prepare('SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja,
        p.gol_ruang, p.tanda_tangan AS ttd_pegawai, p.status_kepegawaian, p.no_telepon,
        p.gelar_depan, p.gelar_belakang, p.tmt_pengangkatan, p.tanggal_mulai_kerja, p.is_satker_luar, p.satker_nama, p.satker_kota
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.id_cuti = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti) {
    flash_set('error', 'Data pengajuan tidak ditemukan.');
    redirect('/pegawai/daftar_cuti.php');
}

// ---- Otorisasi ----
// Pemverifikasi (Kepegawaian, Atasan, Ketua, Sekretaris, Superadmin) boleh
// melihat PDF di TAHAP MANA PUN -- formulir terisi bertahap sesuai proses
// yang sudah berjalan. Pegawai pemohon hanya boleh setelah proses final.
$isPemilik = pegawai_pemilik_pengajuan($cuti, $user['nip']);
if ($tokenLink) {
    // Link WA pribadi: pemroses & pemohon boleh melihat formulir sejauh prosesnya (draf bertanda)
    $isPemverifikasi = true;
} else {
    $isPemverifikasi = !$isPemilik && boleh_lihat_pengajuan($cuti, $user);
    if ($isPemilik && (has_role('superadmin') || has_role('verifikator'))) {
        $isPemverifikasi = true;
    }
}

if (!$isPemverifikasi && !$isPemilik) {
    flash_set('error', 'Anda tidak berhak melihat formulir pengajuan ini.');
    redirect('/pegawai/dashboard.php');
}

$statusFinal = array('Disetujui', 'Tidak Disetujui', 'Ditolak Atasan', 'Ditolak Verifikasi', 'Ditangguhkan',
    'Perubahan', 'Dikembalikan', 'Dibatalkan', 'Diteruskan ke Sekretaris MA', 'Selesai');
$isDraft = !in_array($cuti['status_persetujuan'], $statusFinal);

if ($isDraft && !$isPemverifikasi) {
    flash_set('error', 'Formulir resmi baru bisa dicetak setelah pengajuan selesai diproses seluruh pihak (saat ini masih: ' . $cuti['status_persetujuan'] . ').');
    redirect('/pegawai/dashboard.php');
}

// ---- v2.19: PDF TERKUNCI ----
// Pengajuan yang sudah selesai diproses & bernomor surat dibuat PDF-nya SEKALI,
// disimpan sebagai berkas tetap, lalu selalu dibuka dari berkas itu (isinya
// tidak ikut berubah walau data pegawai/nomor/sisa cuti diubah belakangan).
$namaFileKunci = 'Formulir_Cuti_' . ((isset($cuti['status_kepegawaian']) && $cuti['status_kepegawaian'] === 'PPPK') ? 'PPPK_' : '')
    . preg_replace('/[^A-Za-z0-9]/', '', $cuti['nip_pegawai']) . '_' . $cuti['id_cuti'] . '.pdf';
if (!empty($cuti['pdf_terkunci_path'])) {
    kirim_pdf_terkunci($cuti['id_cuti'], $namaFileKunci); // selesai (exit) kalau berkas ada
}
$modeSimpanPdf = (!$isDraft && dokumen_cuti_siap_dikunci($cuti));

// ---- v2.14: data Catat Cuti Manual yang punya scan surat fisik -> tampilkan scan aslinya ----
// (surat ditandatangani di luar sistem, mis. cuti Ketua oleh Dirjen Badilmiltun, jadi
// formulir buatan sistem tidak memuat tanda tangan yang sebenarnya). ?formulir=1 untuk
// tetap melihat formulir buatan sistem.
if ((int) $cuti['is_manual'] === 1 && empty($_GET['formulir'])) {
    $pathScan = path_dokumen_manual($cuti);
    if ($pathScan) {
        $extScan = strtolower(pathinfo($pathScan, PATHINFO_EXTENSION));
        kirim_berkas_inline($pathScan, 'Surat_Cuti_' . preg_replace('/[^A-Za-z0-9]/', '', $cuti['nip_pegawai']) . '_' . $cuti['id_cuti'] . '.' . $extScan);
    }
}

// ---- Ambil data pendukung ----
$stmtAtasan = $db->prepare('SELECT nama, gelar_depan, gelar_belakang, jabatan, tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtAtasan->execute(array(':nip' => $cuti['nip_atasan_langsung']));
$atasan = $stmtAtasan->fetch();

$stmtKetua = $db->prepare('SELECT nama, gelar_depan, gelar_belakang, jabatan, tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtKetua->execute(array(':nip' => $cuti['nip_ketua']));
$ketua = $stmtKetua->fetch();

// ---- v2.23: selama tahap itu BELUM diputuskan, draf PDF menampilkan penanda tangan yang SEDANG berwenang
// (PLH aktif). Hanya untuk tampilan; setelah diputuskan, nama yang tercatat di database (pelaku sebenarnya) yang dipakai.
$labelAtasanPlh = '';
$peranPejabatPlh = (isset($cuti['status_kepegawaian']) && $cuti['status_kepegawaian'] === 'PPPK') ? 'sekretaris' : 'ketua';
$ketuaBelumDiputus = !in_array($cuti['status_approval_ketua'], array('Disetujui', 'Ditolak', 'Ditangguhkan', 'Dikembalikan', 'Perubahan'), true);
$atasanSamaDenganPejabat = ($cuti['nip_atasan_langsung'] === $cuti['nip_ketua']);
$atasanBelumDiputus = ($cuti['status_approval_atasan'] === 'Menunggu Atasan')
    || ($atasanSamaDenganPejabat && $ketuaBelumDiputus && empty($cuti['tanggal_approval_atasan']));
$ambilPenandatangan = $db->prepare('SELECT nama, gelar_depan, gelar_belakang, jabatan, tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
if ($atasanBelumDiputus) {
    $nipAtasanEfektif = penandatangan_efektif($cuti['nip_atasan_langsung'], $atasanSamaDenganPejabat ? $peranPejabatPlh : 'atasan', $cuti['nip_pegawai']);
    if ($nipAtasanEfektif !== $cuti['nip_atasan_langsung']) {
        if ($atasan) {
            $labelAtasanPlh = 'Plh. ' . jabatan_untuk_ttd($atasan['jabatan']);
        }
        $ambilPenandatangan->execute(array(':nip' => $nipAtasanEfektif));
        $baru = $ambilPenandatangan->fetch();
        if ($baru) {
            $atasan = $baru;
            $cuti['nip_atasan_langsung'] = $nipAtasanEfektif;
        } else {
            $labelAtasanPlh = '';
        }
    }
}
if ($ketuaBelumDiputus) {
    $nipKetuaEfektif = penandatangan_efektif($cuti['nip_ketua'], $peranPejabatPlh, $cuti['nip_pegawai']);
    if ($nipKetuaEfektif !== $cuti['nip_ketua']) {
        $ambilPenandatangan->execute(array(':nip' => $nipKetuaEfektif));
        $baru = $ambilPenandatangan->fetch();
        if ($baru) {
            $ketua = $baru;
            $cuti['nip_ketua'] = $nipKetuaEfektif;
        }
    }
}

$sisaCuti = get_sisa_cuti($cuti['nip_pegawai']);

$namaVerifikator = null;
if (!empty($cuti['nip_verifikator'])) {
    $stmtVerif = $db->prepare('SELECT nama FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmtVerif->execute(array(':nip' => $cuti['nip_verifikator']));
    $rowVerif = $stmtVerif->fetch();
    $namaVerifikator = $rowVerif ? $rowVerif['nama'] : null;
}

// Masa kerja dihitung per TANGGAL PENGAJUAN (supaya cetak ulang tetap sama)
$masaKerjaPdf = masa_kerja_info(array(
    'nip' => $cuti['nip_pegawai'],
    'status_kepegawaian' => $cuti['status_kepegawaian'],
    'tmt_pengangkatan' => $cuti['tmt_pengangkatan'],
    'tanggal_mulai_kerja' => $cuti['tanggal_mulai_kerja'],
), date('Y-m-d', strtotime($cuti['jenis_cuti'] === 'Sakit' && !empty($cuti['tanggal_mulai']) && $cuti['tanggal_mulai'] < substr($cuti['tanggal_diajukan'], 0, 10) ? $cuti['tanggal_mulai'] : $cuti['tanggal_diajukan'])));

require dirname(__FILE__) . '/cetak_formulir_core.php';

// Mode kunci: simpan hasil PDF lalu tampilkan berkas yang tersimpan
if ($modeSimpanPdf && !empty($isiPdfHasil)) {
    simpan_pdf_terkunci($cuti['id_cuti'], $isiPdfHasil);
    if (!kirim_pdf_terkunci($cuti['id_cuti'], $namaFileKunci)) {
        // Gagal menyimpan berkas (mis. folder uploads tidak bisa ditulis): tetap tampilkan PDF-nya
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($isiPdfHasil));
        header('Content-Disposition: inline; filename="' . $namaFileKunci . '"');
        echo $isiPdfHasil;
    }
}
