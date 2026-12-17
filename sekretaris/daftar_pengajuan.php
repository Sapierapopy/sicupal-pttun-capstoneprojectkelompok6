<?php
/**
 * SICUPAL - sekretaris/daftar_pengajuan.php
 * Revisi v2: filter dropdown Unit Kerja (poin 17) + kolom lampiran (poin 5).
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('sekretaris');

$pageTitle = 'Persetujuan PPPK';
$db = get_db();

$filterUnit = isset($_GET['unit']) ? trim($_GET['unit']) : '';
$sql = "SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja, p.is_satker_luar
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.status_persetujuan = 'Menunggu Sekretaris'";
$param = array();
if ($filterUnit !== '') {
    $sql .= ' AND TRIM(p.unit_kerja) = :unit';
    $param[':unit'] = $filterUnit;
}
$sql .= ' ORDER BY a.tanggal_diajukan DESC';
$stmt = $db->prepare($sql);
$stmt->execute($param);
$daftar = $stmt->fetchAll();

// Unit kerja yang punya pengajuan menunggu (untuk dropdown) + master
$daftarUnit = daftar_master_unit_kerja();

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Pengajuan Cuti PPPK Menunggu Persetujuan Sekretaris</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">Hanya pengajuan yang sudah lolos verifikasi kepegawaian (dan disetujui atasan bila berlaku).</p>

    <form method="get" action="<?php echo e(BASE_URL); ?>/sekretaris/daftar_pengajuan.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-bottom:14px;">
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
        <?php if ($filterUnit !== ''): ?><a href="<?php echo e(BASE_URL); ?>/sekretaris/daftar_pengajuan.php" class="btn btn-outline" style="padding:8px 14px;">Reset</a><?php endif; ?>
    </form>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Tidak ada pengajuan yang menunggu persetujuan Anda<?php echo $filterUnit !== '' ? ' untuk unit kerja ini' : ''; ?>.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Unit Kerja</th><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Lampiran</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?><?php if ((int) $row['is_satker_luar'] === 1): ?> <span class="badge badge-warning" style="font-size:11px;">Satker Luar</span><?php endif; ?><br><span style="color:var(--abu-teks); font-size:12.5px;"><?php echo e($row['jabatan']); ?></span></td>
                <td><?php echo e($row['unit_kerja'] ? $row['unit_kerja'] : '-'); ?></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo (int) $row['lama_cuti_hari']; ?> hari</td>
                <td><?php echo lampiran_cuti_html($row, true); ?></td>
                <td style="white-space:nowrap; width:1%;"><div style="display:flex; gap:6px;"><a href="<?php echo e(BASE_URL); ?>/sekretaris/proses_approval.php?id=<?php echo (int) $row['id_cuti']; ?>" class="btn btn-primary" style="padding:6px 14px; font-size:13px;">Proses</a><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 14px; font-size:13px;">Lihat PDF</a></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
