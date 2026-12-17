<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('atasan');

$user = current_user();
$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $id = isset($_POST['id_cuti']) ? (int) $_POST['id_cuti'] : 0;
    $keputusan = isset($_POST['keputusan']) ? $_POST['keputusan'] : '';
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';

    $stmt = $db->prepare('SELECT * FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => $id));
    $cuti = $stmt->fetch();
    if (!$cuti || !atasan_boleh_proses($cuti, $user['nip'])) {
        flash_set('error', 'Anda tidak berhak memproses pengajuan ini (bukan bawahan langsung Anda, atau statusnya sudah berubah).');
        redirect('/atasan/daftar_pengajuan.php');
    }
    $hasil = aksi_atasan($id, $user['nip'], $keputusan, $catatan);
    flash_set($hasil['ok'] ? 'success' : 'error', $hasil['pesan']);
    redirect($hasil['ok'] ? '/atasan/daftar_pengajuan.php' : '/atasan/proses_approval.php?id=' . $id);
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja, p.status_kepegawaian, v.nama AS nama_verifikator
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    LEFT JOIN pegawai v ON v.nip = a.nip_verifikator WHERE a.id_cuti = :id LIMIT 1");
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti) {
    flash_set('error', 'Pengajuan tidak ditemukan.');
    redirect('/atasan/daftar_pengajuan.php');
}
if (!atasan_boleh_proses($cuti, $user['nip'])) {
    // Pesan spesifik supaya penyebabnya langsung terlihat
    if ($cuti['status_persetujuan'] !== 'Menunggu Atasan') {
        flash_set('error', 'Pengajuan ini tidak bisa diproses Atasan karena statusnya sekarang: ' . $cuti['status_persetujuan'] . '.');
    } else {
        flash_set('error', 'Pengajuan ini tercatat untuk Atasan dengan NIP ' . $cuti['nip_atasan_langsung'] . ', sedangkan Anda login dengan NIP ' . $user['nip'] . '. Periksa kolom Atasan Langsung pegawai pemohon di Data Pegawai.');
    }
    redirect('/atasan/daftar_pengajuan.php');
}

// Sisa cuti pemohon (poin 9) -- supaya Atasan langsung lihat konteks
// tanpa perlu buka halaman lain.
if (isset($cuti['status_kepegawaian']) && $cuti['status_kepegawaian'] === 'PPPK') {
    $sisaInfoPemohon = hitung_sisa_cuti_tahunan_pppk($cuti['nip_pegawai']);
} else {
    $sisaInfoPemohon = hitung_sisa_cuti_tahunan_tersedia($cuti['nip_pegawai']);
}
$sisaCutiPemohon = get_sisa_cuti($cuti['nip_pegawai']);

// Pengajuan lain yang masih menunggu Atasan ini (poin 9: navigasi berjenjang)
$stmtLain = $db->prepare("SELECT a.id_cuti, p.nama AS nama_pegawai FROM ajukan_cuti a
    JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.status_persetujuan = 'Menunggu Atasan' AND a.nip_atasan_langsung = :nip AND a.id_cuti != :id
    ORDER BY a.tanggal_diajukan ASC");
$stmtLain->execute(array(':nip' => $user['nip'], ':id' => $id));
$pengajuanLain = $stmtLain->fetchAll();

$pageTitle = 'Proses Persetujuan Atasan';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<?php if (!empty($pengajuanLain)): ?>
<div class="sicupal-card" style="background:var(--bg-app); box-shadow:none; padding:12px 18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
        <span style="font-size:13px; color:var(--abu-teks);"><strong><?php echo count($pengajuanLain); ?></strong> pengajuan lain juga sedang menunggu Anda:</span>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php foreach ($pengajuanLain as $pl): ?>
            <a href="<?php echo e(BASE_URL); ?>/atasan/proses_approval.php?id=<?php echo (int) $pl['id_cuti']; ?>" class="btn btn-outline" style="padding:4px 10px; font-size:12px;"><?php echo e($pl['nama_pegawai']); ?></a>
        <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);"><?php echo e($cuti['nama_pegawai']); ?></h2>
    <p style="color:var(--abu-teks); margin-top:-10px;"><?php echo e($cuti['jabatan']); ?> &middot; <?php echo e($cuti['unit_kerja']); ?></p>
    <table class="sicupal-table">
        <tr><td style="width:200px; color:var(--abu-teks);">Jenis Cuti</td><td><?php echo e($cuti['jenis_cuti']); ?><?php echo catatan_sakit_html($cuti); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Tanggal</td><td><?php echo format_tanggal_indo($cuti['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($cuti['tanggal_selesai']); ?> (<?php echo (int) $cuti['lama_cuti_hari']; ?> hari)</td></tr>
        <tr><td style="color:var(--abu-teks);">Sisa Cuti Tahunan</td><td><?php echo (int) $sisaInfoPemohon['total']; ?> hari &middot; Sisa Cuti Sakit: <?php echo $sisaCutiPemohon ? (int) $sisaCutiPemohon['sisa_cuti_sakit'] : 0; ?> hari</td></tr>
        <tr><td style="color:var(--abu-teks);">Alasan</td><td><?php echo nl2br(e($cuti['alasan_cuti'])); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Diverifikasi Oleh</td><td><?php echo $cuti['nama_verifikator'] ? e($cuti['nama_verifikator']) : '-'; ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Catatan Verifikasi Kepegawaian</td><td><?php echo e($cuti['catatan_verifikasi'] ? $cuti['catatan_verifikasi'] : '-'); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Lampiran</td><td><?php echo lampiran_cuti_html($cuti); ?></td></tr>
    </table>
</div>

<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $cuti['id_cuti']; ?>" target="_blank" class="btn btn-outline">Lihat Draft Formulir PDF (sejauh ini)</a>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Keputusan Anda</h3>
    <form method="post" action="<?php echo e(BASE_URL); ?>/atasan/proses_approval.php" id="formKeputusanAtasan">
        <?php csrf_field(); ?>
        <input type="hidden" name="id_cuti" value="<?php echo (int) $cuti['id_cuti']; ?>">
        <div class="form-group">
            <label>Catatan (wajib diisi kecuali memilih Setujui)</label>
            <textarea name="catatan" rows="3"></textarea>
        </div>
        <div class="form-group">
            <?php echo info_ttd_tersimpan_html(); ?>
        </div>
        <?php echo tombol_setujui_html($user['nip']); ?>
        <button type="submit" name="keputusan" value="perubahan" class="btn btn-outline" style="border-color:var(--peringatan); color:var(--peringatan);">Permohonan Dikembalikan</button>
        <button type="submit" name="keputusan" value="tolak" class="btn btn-danger">Tolak</button>
        <a href="<?php echo e(BASE_URL); ?>/atasan/daftar_pengajuan.php" class="btn btn-outline">Batal</a>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>