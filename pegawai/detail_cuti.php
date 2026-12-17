<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');

$user = current_user();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$db = get_db();
$stmt = $db->prepare('SELECT * FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

if (!$cuti || !pegawai_pemilik_pengajuan($cuti, $user['nip'])) {
    flash_set('error', 'Detail cuti tidak ditemukan atau Anda tidak berhak melihatnya.');
    redirect('/pegawai/daftar_cuti.php');
}

$pageTitle = 'Detail Pengajuan Cuti';
$pemohon = ambil_pegawai_by_nip($cuti['nip_pegawai']);
$isPppkCuti = $pemohon && $pemohon['status_kepegawaian'] === 'PPPK';
$badge = status_badge_info($cuti['status_persetujuan']);

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start;">
        <h2 style="margin-top:0; color: var(--navy);">Cuti <?php echo e($cuti['jenis_cuti']); ?></h2>
        <span class="badge <?php echo e($badge['class']); ?>" style="font-size:13px;"><?php echo e($badge['label']); ?></span>
    </div>

    <table class="sicupal-table">
        <tr><td style="width:220px; color:var(--abu-teks);">Tanggal Mulai</td><td><?php echo format_tanggal_indo($cuti['tanggal_mulai']); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Tanggal Selesai</td><td><?php echo format_tanggal_indo($cuti['tanggal_selesai']); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Lama Cuti</td><td><?php echo (int) $cuti['lama_cuti_hari']; ?> hari</td></tr>
        <tr><td style="color:var(--abu-teks);">Alasan</td><td><?php echo nl2br(e($cuti['alasan_cuti'])); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Alamat Selama Cuti</td><td><?php echo e($cuti['alamat_cuti']); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Tanggal Diajukan</td><td><?php echo e(date('d/m/Y H:i', strtotime($cuti['tanggal_diajukan']))); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Nomor Surat</td><td><?php echo !empty($cuti['nomor_surat_manual']) ? e($cuti['nomor_surat_manual']) : '<span style="color:var(--abu-teks);">' . ($pemohon && (int) $pemohon['is_satker_luar'] === 1 ? '-' : 'Belum diisi Kepegawaian') . '</span>'; ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Lampiran</td><td><?php echo lampiran_cuti_html($cuti); ?></td></tr>
    </table>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color: var(--navy);">Riwayat Proses</h3>
    <table class="sicupal-table">
        <tr>
            <td style="width:220px; color:var(--abu-teks);">Verifikasi Kepegawaian</td>
            <td>
                <?php echo e($cuti['status_verifikasi']); ?>
                <?php if (!empty($cuti['catatan_verifikasi'])): ?><br><em style="color:var(--abu-teks); font-size:13px;">Catatan: <?php echo e($cuti['catatan_verifikasi']); ?></em><?php endif; ?>
            </td>
        </tr>
        <tr>
            <td style="color:var(--abu-teks);">Atasan</td>
            <td>
                <?php echo e($cuti['status_approval_atasan']); ?>
                <?php if (!empty($cuti['catatan_atasan'])): ?><br><em style="color:var(--abu-teks); font-size:13px;">Catatan: <?php echo e($cuti['catatan_atasan']); ?></em><?php endif; ?>
            </td>
        </tr>
        <tr>
            <td style="color:var(--abu-teks);"><?php echo $isPppkCuti ? 'Sekretaris' : 'Ketua'; ?></td>
            <td>
                <?php echo e($cuti['status_approval_ketua']); ?>
                <?php if (!empty($cuti['catatan_ketua'])): ?><br><em style="color:var(--abu-teks); font-size:13px;">Catatan: <?php echo e($cuti['catatan_ketua']); ?></em><?php endif; ?>
            </td>
        </tr>
    </table>
    <a href="<?php echo e(BASE_URL); ?>/pegawai/daftar_cuti.php" class="btn btn-outline" style="margin-top:16px;">&larr; Kembali</a>
    <?php if (in_array($cuti['status_persetujuan'], array('Perubahan', 'Dikembalikan', 'Ditangguhkan'))): ?>
        <a href="<?php echo e(BASE_URL); ?>/pegawai/ajukan_cuti.php?ulang_dari=<?php echo (int) $cuti['id_cuti']; ?>" class="btn btn-primary" style="margin-top:16px;">Ajukan Ulang dengan Data Ini</a>
    <?php endif; ?>
    <?php $statusFinalList = array('Disetujui', 'Tidak Disetujui', 'Ditolak Atasan', 'Ditolak Verifikasi', 'Dikembalikan', 'Dibatalkan', 'Ditangguhkan'); ?>
    <?php if (in_array($cuti['status_persetujuan'], $statusFinalList)): ?>
        <a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $cuti['id_cuti']; ?>" target="_blank" class="btn btn-primary" style="margin-top:16px;">Cetak Formulir PDF</a>
    <?php else: ?>
        <span style="display:inline-block; margin-top:16px; color:var(--abu-teks-terang); font-size:13px;">Formulir PDF tersedia setelah proses selesai (saat ini: <?php echo e($cuti['status_persetujuan']); ?>)</span>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>