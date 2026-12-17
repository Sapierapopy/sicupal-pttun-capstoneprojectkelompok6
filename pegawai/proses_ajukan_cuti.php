<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');
csrf_require_valid();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pegawai/ajukan_cuti.php');
}

$user = current_user();
$db = get_db();
$statusKepegawaian = isset($user['status_kepegawaian']) ? $user['status_kepegawaian'] : 'PNS';
$isPppk = ($statusKepegawaian === 'PPPK');

// v2.11: tanpa tanda tangan, formulir cuti tidak bisa ditandatangani pemohon
if (!punya_tanda_tangan($user['nip'])) {
    flash_set('error', pesan_wajib_ttd('mengajukan'));
    redirect('/pegawai/ajukan_cuti.php');
}

// ---- Ambil & validasi input ----
$jenisCuti = isset($_POST['jenis_cuti']) ? trim($_POST['jenis_cuti']) : '';
$alasanCuti = isset($_POST['alasan_cuti']) ? trim($_POST['alasan_cuti']) : '';
$alamatCuti = isset($_POST['alamat_cuti']) ? trim($_POST['alamat_cuti']) : '';
$tanggalMulai = isset($_POST['tanggal_mulai']) ? trim($_POST['tanggal_mulai']) : '';
$tanggalSelesai = isset($_POST['tanggal_selesai']) ? trim($_POST['tanggal_selesai']) : '';
$lokasiLuarNegeri = (!$isPppk && isset($_POST['lokasi_luar_negeri']) && $_POST['lokasi_luar_negeri'] === '1') ? 1 : 0;

// PPPK cuma boleh 3 jenis sesuai SK Sekma No. 212/2024 (tanpa Besar/Alasan Penting).
// v2.18: Cuti di Luar Tanggungan Negara (CLTN) tidak lagi bisa diajukan lewat SICUPAL.
$jenisValid = $isPppk
    ? array('Tahunan', 'Sakit', 'Melahirkan')
    : array('Tahunan', 'Sakit', 'Melahirkan', 'Alasan Penting', 'Besar');

if (!in_array($jenisCuti, $jenisValid)) {
    flash_set('error', 'Jenis cuti tidak valid' . ($isPppk ? ' untuk status kepegawaian PPPK.' : '.'));
    redirect('/pegawai/ajukan_cuti.php');
}
if ($alasanCuti === '' || $alamatCuti === '' || strlen($alamatCuti) < 5) {
    flash_set('error', 'Alasan dan alamat cuti wajib diisi (alamat minimal 5 karakter).');
    redirect('/pegawai/ajukan_cuti.php');
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalMulai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalSelesai)) {
    flash_set('error', 'Format tanggal tidak valid.');
    redirect('/pegawai/ajukan_cuti.php');
}
if ($tanggalSelesai < $tanggalMulai) {
    flash_set('error', 'Tanggal mulai harus sebelum atau sama dengan tanggal selesai.');
    redirect('/pegawai/ajukan_cuti.php');
}
// Lama cuti = hari kerja (tanpa Sabtu, Minggu, dan hari libur) kecuali Melahirkan/Besar
$durasi = hitung_durasi_cuti($tanggalMulai, $tanggalSelesai, $jenisCuti);
if ($durasi <= 0) {
    flash_set('error', 'Rentang tanggal yang dipilih hanya berisi Sabtu, Minggu, atau hari libur, sehingga tidak ada hari kerja yang diambil. Pilih tanggal lain.');
    redirect('/pegawai/ajukan_cuti.php');
}

// Cuti Sakit boleh tanggal mundur (diajukan setelah sembuh + surat dokter).
// Jenis lain tidak boleh tanggal mundur dari hari ini.
if ($jenisCuti !== 'Sakit' && $tanggalMulai < date('Y-m-d')) {
    flash_set('error', 'Tanggal mulai tidak boleh mundur dari hari ini, kecuali untuk Cuti Sakit.');
    redirect('/pegawai/ajukan_cuti.php');
}

// v2.10: batas per jenis cuti sesuai regulasi (lihat cek_aturan_cuti() di
// includes/fitur.php). 'error' = ditolak; 'peringatan' = tetap diteruskan.
$aturanCuti = cek_aturan_cuti($user['nip'], $jenisCuti, $tanggalMulai, $tanggalSelesai, $durasi, $isPppk);
if ($aturanCuti['error'] !== '') {
    flash_set('error', $aturanCuti['error']);
    redirect('/pegawai/ajukan_cuti.php');
}
$peringatanCuti = $aturanCuti['peringatan'];

// Cuti Besar: masa kerja minimal 5 tahun (SE 13/2019 huruf F.2.a) DAN hanya
// 5 tahun sekali -- setiap Cuti Besar yang disetujui me-reset hitungan
// 5 tahun berikutnya (poin revisi 11). Lihat info_cuti_besar().
if ($jenisCuti === 'Besar') {
    $infoBesar = info_cuti_besar($user['nip'], $tanggalMulai);
    if (!$infoBesar['boleh']) {
        flash_set('error', $infoBesar['pesan']);
        redirect('/pegawai/ajukan_cuti.php');
    }
}

// Cuti Melahirkan hanya untuk pegawai perempuan (poin revisi 20), paling
// lama 3 bulan (SE 13/2019 & SK Sekma 212/2024).
if ($jenisCuti === 'Melahirkan') {
    $jkPemohon = jenis_kelamin_pegawai(ambil_pegawai_by_nip($user['nip']));
    if ($jkPemohon !== 'P') {
        flash_set('error', $jkPemohon === null
            ? 'Jenis kelamin Anda belum tercatat di Data Pegawai. Hubungi Superadmin sebelum mengajukan Cuti Melahirkan.'
            : 'Cuti Melahirkan hanya dapat diajukan oleh pegawai perempuan.');
        redirect('/pegawai/ajukan_cuti.php');
    }
    $batasMelahirkan = date('Y-m-d', strtotime($tanggalMulai . ' +3 months -1 day'));
    if ($tanggalSelesai > $batasMelahirkan) {
        flash_set('error', 'Cuti Melahirkan paling lama 3 bulan (tanggal selesai paling lambat ' . format_tanggal_indo($batasMelahirkan) . ').');
        redirect('/pegawai/ajukan_cuti.php');
    }
}

// ---- Validasi dokumen WAJIB per jenis cuti (poin 3 revisi: sesuai regulasi) ----
if ($jenisCuti === 'Sakit' && (!isset($_FILES['surat_sakit']) || $_FILES['surat_sakit']['error'] === UPLOAD_ERR_NO_FILE)) {
    flash_set('error', 'Surat Keterangan Sakit wajib dilampirkan untuk pengajuan Cuti Sakit.');
    redirect('/pegawai/ajukan_cuti.php');
}
if (in_array($jenisCuti, array('Alasan Penting', 'Besar')) && (!isset($_FILES['dokumen_pendukung']) || $_FILES['dokumen_pendukung']['error'] === UPLOAD_ERR_NO_FILE)) {
    flash_set('error', 'Dokumen pendukung wajib dilampirkan untuk pengajuan Cuti ' . $jenisCuti . '.');
    redirect('/pegawai/ajukan_cuti.php');
}

// ---- Validasi saldo cuti (tidak dipotong dulu, hanya dicek) ----
$cekSaldo = apply_cuti_deduction($user['nip'], $jenisCuti, $durasi, false);
if (!$cekSaldo['success']) {
    flash_set('error', $cekSaldo['message']);
    redirect('/pegawai/ajukan_cuti.php');
}

// ---- Tentukan atasan langsung & pejabat berwenang final ----
// (Ketua untuk PNS sesuai SE 13/2019; Sekretaris untuk PPPK sesuai SK 212/2024)
$stmtPegawai = $db->prepare('SELECT * FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtPegawai->execute(array(':nip' => $user['nip']));
$dataPegawai = $stmtPegawai->fetch();

$isSatkerLuar = (int) $dataPegawai['is_satker_luar'] === 1;
$nipPejabatFinal = $isPppk ? get_sekretaris_nip() : get_ketua_nip();

if (empty($dataPegawai['atasan_id']) && $isSatkerLuar) {
    // Satker Luar (mis. Ketua PTUN) mengajukan langsung ke Ketua PTTUN:
    // atasan = Ketua, sehingga tahap Atasan otomatis dilewati.
    $nipAtasan = $nipPejabatFinal;
} else {
    if (empty($dataPegawai['atasan_id'])) {
        flash_set('error', 'Data atasan langsung Anda belum tercatat. Hubungi Petugas Verifikasi Kepegawaian.');
        redirect('/pegawai/ajukan_cuti.php');
    }
    $stmtAtasan = $db->prepare('SELECT nip FROM pegawai WHERE id = :id LIMIT 1');
    $stmtAtasan->execute(array(':id' => $dataPegawai['atasan_id']));
    $atasanRow = $stmtAtasan->fetch();
    $nipAtasan = $atasanRow ? $atasanRow['nip'] : null;
}

if (empty($nipAtasan)) {
    flash_set('error', 'Data atasan langsung Anda tidak ditemukan di database.');
    redirect('/pegawai/ajukan_cuti.php');
}
if (empty($nipPejabatFinal)) {
    $labelPejabat = $isPppk ? 'Sekretaris' : 'Ketua';
    flash_set('error', "Data pejabat {$labelPejabat} belum tercatat di sistem. Minta Superadmin membuka Data Pegawai > Edit pada akun {$labelPejabat}, lalu pastikan kolom Jabatan diawali kata \"{$labelPejabat}\" dan centang Pejabat aktif.");
    redirect('/pegawai/ajukan_cuti.php');
}

// ---- Upload surat sakit ----
$namaFileSuratSakit = null;
if ($jenisCuti === 'Sakit' && isset($_FILES['surat_sakit']) && $_FILES['surat_sakit']['error'] !== UPLOAD_ERR_NO_FILE) {
    $hasilValidasi = validasi_upload($_FILES['surat_sakit']);
    if (!$hasilValidasi['valid']) {
        flash_set('error', $hasilValidasi['message']);
        redirect('/pegawai/ajukan_cuti.php');
    }
    $ekstensi = strtolower(pathinfo($_FILES['surat_sakit']['name'], PATHINFO_EXTENSION));
    $namaFileSuratSakit = nama_file_aman($user['nip'], 'surat_sakit', $ekstensi);
    $tujuan = UPLOAD_SURAT_SAKIT_PATH . '/' . $namaFileSuratSakit;
    if (!move_uploaded_file($_FILES['surat_sakit']['tmp_name'], $tujuan)) {
        flash_set('error', 'Gagal mengupload surat sakit. Silakan coba lagi.');
        redirect('/pegawai/ajukan_cuti.php');
    }
}

// ---- Upload dokumen pendukung (Alasan Penting/Besar wajib, Tahunan opsional) ----
$namaFileDokumenPendukung = null;
if (isset($_FILES['dokumen_pendukung']) && $_FILES['dokumen_pendukung']['error'] !== UPLOAD_ERR_NO_FILE) {
    $hasilValidasi = validasi_upload($_FILES['dokumen_pendukung']);
    if (!$hasilValidasi['valid']) {
        flash_set('error', $hasilValidasi['message']);
        redirect('/pegawai/ajukan_cuti.php');
    }
    $ekstensi = strtolower(pathinfo($_FILES['dokumen_pendukung']['name'], PATHINFO_EXTENSION));
    $namaFileDokumenPendukung = nama_file_aman($user['nip'], 'dokumen_pendukung', $ekstensi);
    $tujuan = UPLOAD_SURAT_SAKIT_PATH . '/' . $namaFileDokumenPendukung;
    if (!move_uploaded_file($_FILES['dokumen_pendukung']['tmp_name'], $tujuan)) {
        flash_set('error', 'Gagal mengupload dokumen pendukung. Silakan coba lagi.');
        redirect('/pegawai/ajukan_cuti.php');
    }
}

// Tanda tangan di PDF diambil dari tanda tangan tersimpan di data pegawai.
$namaFileTtdLive = null;

// ---- Simpan pengajuan ----
// Pegawai PTTUN: mulai dari "Menunggu Verifikasi" (Kepegawaian -> Atasan -> Ketua/Sekretaris).
// v2.20: Satker Luar (mis. Ketua PTUN) JUGA mulai dari "Menunggu Verifikasi", tetapi diverifikasi
// oleh SUPERADMIN (bukan Kepegawaian PTTUN). Baru setelah diverifikasi diteruskan ke Ketua.
$statusAwal = 'Menunggu Verifikasi';
$statusAtasanAwal = 'Menunggu Atasan';
$sql = "INSERT INTO ajukan_cuti
    (nip_pegawai, status_verifikasi, jenis_cuti, alasan_cuti, alamat_cuti, lokasi_luar_negeri,
     tanggal_mulai, tanggal_selesai, lama_cuti_hari, nip_atasan_langsung, nip_ketua,
     status_approval_atasan, status_approval_ketua, status_persetujuan, surat_sakit, dokumen_pendukung,
     ttd_pegawai_live, tanggal_diajukan)
    VALUES
    (:nip_pegawai, 'Menunggu', :jenis_cuti, :alasan_cuti, :alamat_cuti, :lokasi_luar_negeri,
     :tanggal_mulai, :tanggal_selesai, :lama_cuti_hari, :nip_atasan, :nip_pejabat_final,
     :status_atasan_awal, 'Menunggu Ketua', :status_awal, :surat_sakit, :dokumen_pendukung,
     :ttd_live, :tgl_ajuan)";

$stmt = $db->prepare($sql);
$berhasil = $stmt->execute(array(
    ':nip_pegawai'   => $user['nip'],
    ':jenis_cuti'    => $jenisCuti,
    ':alasan_cuti'   => $alasanCuti,
    ':alamat_cuti'   => $alamatCuti,
    ':lokasi_luar_negeri' => $lokasiLuarNegeri,
    ':tanggal_mulai' => $tanggalMulai,
    ':tanggal_selesai' => $tanggalSelesai,
    ':lama_cuti_hari' => $durasi,
    ':nip_atasan'    => $nipAtasan,
    ':nip_pejabat_final' => $nipPejabatFinal,
    ':surat_sakit'   => $namaFileSuratSakit,
    ':dokumen_pendukung' => $namaFileDokumenPendukung,
    ':ttd_live'      => $namaFileTtdLive,
    ':status_atasan_awal' => $statusAtasanAwal,
    ':status_awal'   => $statusAwal,
    ':tgl_ajuan'     => date('Y-m-d H:i:s'), // jam WIB dari PHP, bukan jam server database
));

if (!$berhasil) {
    flash_set('error', 'Gagal menyimpan pengajuan cuti. Silakan coba lagi.');
    redirect('/pegawai/ajukan_cuti.php');
}

$idBaru = (int) $db->lastInsertId();

// ---- Notifikasi aplikasi + WhatsApp berformat baku dengan link pribadi ----
// (penerima bisa langsung membuka halaman persetujuan TANPA login)
if ($isSatkerLuar) {
    // Satker Luar: diverifikasi Superadmin dulu, baru diteruskan ke Ketua PTTUN
    kabari_pemroses($idBaru, get_superadmin_nips(), 'verifikasi', 'Menunggu Verifikasi Superadmin (Satker Luar)');
    kabari_pemohon($idBaru, 'Diajukan, menunggu verifikasi Superadmin',
        'Pengajuan cuti ' . $jenisCuti . ' Anda berhasil dibuat dan menunggu verifikasi Superadmin sebelum diteruskan ke Ketua PTTUN Palembang.', null, 'diajukan');
    flash_set('success', 'Pengajuan berhasil dibuat dan menunggu verifikasi Superadmin sebelum diteruskan ke Ketua PTTUN Palembang.');
    if ($peringatanCuti) {
        flash_set('warning', 'Catatan: ' . implode(' ', $peringatanCuti));
    }
    redirect('/pegawai/daftar_cuti.php');
}

kabari_pemroses($idBaru, get_verifikator_nips(), 'verifikasi', 'Menunggu Verifikasi Kepegawaian');
kabari_pemohon($idBaru, 'Diajukan, menunggu verifikasi Kepegawaian',
    'Pengajuan cuti ' . $jenisCuti . ' Anda berhasil dibuat dan sedang menunggu verifikasi kepegawaian.', null, 'diajukan');

flash_set('success', 'Pengajuan cuti berhasil dibuat dan sedang menunggu verifikasi kepegawaian.');
if ($peringatanCuti) {
    flash_set('warning', 'Catatan: ' . implode(' ', $peringatanCuti));
}
redirect('/pegawai/daftar_cuti.php');
