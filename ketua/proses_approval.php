<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('ketua');

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $id = isset($_POST['id_cuti']) ? (int) $_POST['id_cuti'] : 0;
    $keputusan = isset($_POST['keputusan']) ? $_POST['keputusan'] : '';
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
    $user = current_user();

    // Logika keputusan ada di includes/aksi_cuti.php (dipakai juga oleh link WA tanpa login)
    // v2.16: keputusan 'tangguhkan' wajib disertai surat penangguhan
    $berkas = isset($_FILES['dokumen_penangguhan']) ? $_FILES['dokumen_penangguhan'] : null;
    $hasil = aksi_pejabat($id, $user['nip'], $keputusan, $catatan, 'ketua', $berkas);
    flash_set($hasil['ok'] ? 'success' : 'error', $hasil['pesan']);
    if (!$hasil['ok'] && ($keputusan === 'tangguhkan' || ($catatan === '' && in_array($keputusan, array('perubahan', 'tolak'), true)))) {
        redirect('/ketua/proses_approval.php?id=' . $id);
    }
    redirect('/ketua/daftar_pengajuan.php');
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja, p.is_satker_luar, v.nama AS nama_verifikator
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    LEFT JOIN pegawai v ON v.nip = a.nip_verifikator WHERE a.id_cuti = :id LIMIT 1");
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti || !ketua_boleh_proses($cuti)) {
    flash_set('error', 'Pengajuan tidak ditemukan atau belum bisa diproses.');
    redirect('/ketua/daftar_pengajuan.php');
}

$pageTitle = 'Proses Persetujuan Akhir';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);"><?php echo e($cuti['nama_pegawai']); ?></h2>
    <p style="color:var(--abu-teks); margin-top:-10px;"><?php echo e($cuti['jabatan']); ?> &middot; <?php echo e($cuti['unit_kerja']); ?></p>
    <table class="sicupal-table">
        <tr><td style="width:200px; color:var(--abu-teks);">Jenis Cuti</td><td><?php echo e($cuti['jenis_cuti']); ?><?php echo catatan_sakit_html($cuti); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Tanggal</td><td><?php echo format_tanggal_indo($cuti['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($cuti['tanggal_selesai']); ?> (<?php echo (int) $cuti['lama_cuti_hari']; ?> hari)</td></tr>
        <tr><td style="color:var(--abu-teks);">Alasan</td><td><?php echo nl2br(e($cuti['alasan_cuti'])); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Diverifikasi Oleh</td><td><?php echo $cuti['nama_verifikator'] ? e($cuti['nama_verifikator']) : '-'; ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Catatan Atasan</td><td><?php echo e($cuti['catatan_atasan'] ? $cuti['catatan_atasan'] : '-'); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Lampiran</td><td><?php echo lampiran_cuti_html($cuti); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Nomor Surat</td><td><?php echo !empty($cuti['nomor_surat_manual']) ? e($cuti['nomor_surat_manual']) : ((int) $cuti['is_satker_luar'] === 1 ? '<span style="color:var(--abu-teks);">- (Satker Luar, dikosongkan)</span>' : '<span style="color:var(--peringatan);">Belum diisi Kepegawaian</span>'); ?></td></tr>
    </table>
</div>

<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $cuti['id_cuti']; ?>" target="_blank" class="btn btn-outline">Lihat Draft Formulir PDF (sejauh ini)</a>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Keputusan Akhir</h3>
    <form method="post" enctype="multipart/form-data" action="<?php echo e(BASE_URL); ?>/ketua/proses_approval.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="id_cuti" value="<?php echo (int) $cuti['id_cuti']; ?>">
        <div class="form-group">
            <label>Catatan (wajib diisi kecuali memilih Setujui; untuk Tangguhkan isi alasan penangguhan)</label>
            <textarea name="catatan" rows="3"></textarea>
        </div>
        <div class="form-group">
            <?php echo info_ttd_tersimpan_html(); ?>
        </div>
        <?php echo tombol_setujui_html($user['nip']); ?>
        <button type="submit" name="keputusan" value="perubahan" class="btn btn-outline" style="border-color:var(--peringatan); color:var(--peringatan);">Permohonan Dikembalikan</button>
        <button type="submit" name="keputusan" value="tolak" class="btn btn-danger">Tolak</button>
        <a href="<?php echo e(BASE_URL); ?>/ketua/daftar_pengajuan.php" class="btn btn-outline">Batal</a>
        <?php echo tombol_tangguhkan_html(); ?>
        <?php echo panel_penangguhan_html(); ?>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>