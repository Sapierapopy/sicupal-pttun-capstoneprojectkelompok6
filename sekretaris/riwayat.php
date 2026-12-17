<?php
/**
 * SICUPAL - sekretaris/riwayat.php
 *
 * Riwayat keputusan final yang PERNAH diambil pejabat ini.
 * Revisi v2: filter dropdown Unit Kerja (poin 17), nomor surat & lampiran.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('sekretaris');

$user = current_user();
$db = get_db();

$filterUnit = isset($_GET['unit']) ? trim($_GET['unit']) : '';
$sql = "SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.nip_ketua = :nip AND a.status_approval_ketua != 'Menunggu Ketua' AND a.is_manual = 0";
$param = array(':nip' => $user['nip']);
if ($filterUnit !== '') {
    $sql .= ' AND TRIM(p.unit_kerja) = :unit';
    $param[':unit'] = $filterUnit;
}
$sql .= ' ORDER BY a.id_cuti DESC';
$stmt = $db->prepare($sql);
$stmt->execute($param);
$daftar = $stmt->fetchAll();
$daftarUnit = daftar_master_unit_kerja();

$pageTitle = 'Riwayat Persetujuan Saya';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Riwayat Persetujuan Saya</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">Semua pengajuan yang pernah Anda putuskan sebagai keputusan final.</p>

    <form method="get" action="<?php echo e(BASE_URL); ?>/sekretaris/riwayat.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-bottom:14px;">
        <div class="form-group" style="margin:0; min-width:260px;">
            <label>Unit Kerja</label>
            <select name="unit" onchange="this.form.submit()">
                <option value="">Semua Unit Kerja</option>
                <?php foreach ($daftarUnit as $u): ?>
                    <option value="<?php echo e($u['nama']); ?>" <?php echo strcasecmp($filterUnit, $u['nama']) === 0 ? 'selected' : ''; ?>><?php echo e($u['nama']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <noscript><button type="submit" class="btn btn-primary">Tampilkan</button></noscript>
        <?php if ($filterUnit !== ''): ?><a href="<?php echo e(BASE_URL); ?>/sekretaris/riwayat.php" class="btn btn-outline" style="padding:8px 14px;">Reset</a><?php endif; ?>
    </form>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Belum ada pengajuan yang Anda proses<?php echo $filterUnit !== '' ? ' untuk unit kerja ini' : ''; ?>.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Unit Kerja</th><th>Jenis</th><th>Tanggal Cuti</th><th>No. Surat</th><th>Keputusan Anda</th><th>Catatan Anda</th><th>Status Sekarang</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <?php
                $badgeKeputusan = array(
                    'Disetujui' => 'badge-success', 'Ditolak' => 'badge-danger',
                    'Dikembalikan' => 'badge-warning', 'Perubahan' => 'badge-warning',
                    'Ditangguhkan' => 'badge-secondary',
                );
                $badgeAkhir = status_badge_info($row['status_persetujuan']);
            ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?><br><span style="font-size:12px; color:var(--abu-teks);"><?php echo e($row['jabatan']); ?></span></td>
                <td><?php echo e($row['unit_kerja'] ? $row['unit_kerja'] : '-'); ?></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo $row['nomor_surat_manual'] ? e($row['nomor_surat_manual']) : '-'; ?></td>
                <td><span class="badge <?php echo isset($badgeKeputusan[$row['status_approval_ketua']]) ? $badgeKeputusan[$row['status_approval_ketua']] : 'badge-secondary'; ?>"><?php echo e($row['status_approval_ketua']); ?></span></td>
                <td style="max-width:220px;"><?php echo e($row['catatan_ketua'] ? $row['catatan_ketua'] : '-'); ?></td>
                <td><span class="badge <?php echo e($badgeAkhir['class']); ?>"><?php echo e($badgeAkhir['label']); ?></span></td>
                <td style="white-space:nowrap;"><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank">PDF</a><?php $lmp = daftar_lampiran_cuti($row); if ($lmp): ?> &middot; <?php echo lampiran_cuti_html($row, true); ?><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
