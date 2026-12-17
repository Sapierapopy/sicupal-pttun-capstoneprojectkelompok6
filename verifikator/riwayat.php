<?php
/**
 * SICUPAL - verifikator/riwayat.php
 *
 * Riwayat keputusan verifikasi yang PERNAH diambil oleh petugas ini
 * (Diterima/Perubahan/Ditolak) -- berbeda dari "Pengajuan Masuk" yang
 * cuma menampilkan yang masih menunggu, dan dari "Arsip Formulir" yang
 * menampilkan SEMUA pengajuan final tanpa peduli siapa yang memverifikasi.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('verifikator');

$user = current_user();
$db = get_db();

$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.nip_verifikator = :nip AND a.status_verifikasi != 'Menunggu'
    ORDER BY a.tanggal_verifikasi DESC");
$stmt->execute(array(':nip' => $user['nip']));
$daftar = $stmt->fetchAll();

$pageTitle = 'Riwayat Verifikasi Saya';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Riwayat Verifikasi Saya</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">Semua pengajuan yang pernah Anda verifikasi (diterima maupun ditolak), terlepas dari status akhirnya di tahap Atasan/Ketua sekarang.</p>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Anda belum pernah memverifikasi pengajuan apa pun.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Jenis</th><th>Tanggal Cuti</th><th>Keputusan Anda</th><th>Tanggal Diverifikasi</th><th>Status Sekarang</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <?php
                $badgeVerifikasi = array(
                    'Diterima' => 'badge-success', 'Ditolak' => 'badge-danger',
                    'Dikembalikan' => 'badge-warning', 'Perubahan' => 'badge-warning',
                    'Ditangguhkan' => 'badge-secondary',
                );
                $badgeAkhir = status_badge_info($row['status_persetujuan']);
            ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?><br><span style="font-size:12px; color:var(--abu-teks);"><?php echo e($row['jabatan']); ?></span></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><span class="badge <?php echo isset($badgeVerifikasi[$row['status_verifikasi']]) ? $badgeVerifikasi[$row['status_verifikasi']] : 'badge-secondary'; ?>"><?php echo e($row['status_verifikasi']); ?></span></td>
                <td><?php echo $row['tanggal_verifikasi'] ? date('d/m/Y H:i', strtotime($row['tanggal_verifikasi'])) : '-'; ?></td>
                <td><span class="badge <?php echo e($badgeAkhir['class']); ?>"><?php echo e($badgeAkhir['label']); ?></span></td>
                <td><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank">PDF</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
