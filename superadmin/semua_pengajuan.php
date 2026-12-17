<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();
$daftar = $db->query("SELECT a.*, p.nama AS nama_pegawai, v.nama AS nama_verifikator
    FROM ajukan_cuti a
    JOIN pegawai p ON p.nip = a.nip_pegawai
    LEFT JOIN pegawai v ON v.nip = a.nip_verifikator
    ORDER BY a.id_cuti DESC")->fetchAll();

$pageTitle = 'Semua Pengajuan Cuti (Monitoring)';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Semua Pengajuan Cuti</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">
        
    </p>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>ID</th><th>Pegawai</th><th>Jenis</th><th>Lampiran</th><th>Diajukan</th><th>Diverifikasi Oleh</th><th>Atasan</th><th>Ketua/Sekretaris</th><th>Status Akhir</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td>#<?php echo (int) $row['id_cuti']; ?></td>
                <td><?php echo e($row['nama_pegawai']); ?></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo lampiran_cuti_html($row, true); ?></td>
                <td><?php echo e(date('d/m/Y', strtotime($row['tanggal_diajukan']))); ?></td>
                <td><?php echo $row['nama_verifikator'] ? e($row['nama_verifikator']) : '-'; ?></td>
                <td><?php echo e($row['status_approval_atasan']); ?></td>
                <td><?php echo e($row['status_approval_ketua']); ?></td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td style="white-space:nowrap;">
                    <a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank">PDF</a>
                    <?php if ($row['status_persetujuan'] !== 'Dibatalkan'): ?>
                        &middot;
                        <a href="#" onclick="bukaModalBatal(<?php echo (int) $row['id_cuti']; ?>, <?php echo e(json_encode($row['nama_pegawai'])); ?>); return false;" style="color:var(--bahaya);">Batalkan</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div id="modalBatal" style="display:none; position:fixed; inset:0; background:rgba(13,39,87,.5); z-index:999; align-items:center; justify-content:center;">
    <div class="sicupal-card" style="max-width:420px; width:90%;">
        <h3 style="margin-top:0; color:var(--navy);">Batalkan Pengajuan</h3>
        <p style="color:var(--abu-teks); font-size:13.5px;">Batalkan cuti <strong id="namaPegawaiBatal"></strong>? Kalau sudah pernah memotong sisa cuti, saldo akan otomatis dikembalikan.</p>
        <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/batalkan_cuti.php">
            <?php csrf_field(); ?>
            <input type="hidden" name="id" id="idPengajuanBatal">
            <div class="form-group">
                <label>Alasan Pembatalan (wajib)</label>
                <textarea name="alasan_batal" rows="2" required placeholder="Contoh: Pegawai batal cuti karena ada tugas mendadak"></textarea>
            </div>
            <button type="submit" class="btn btn-danger">Ya, Batalkan</button>
            <button type="button" class="btn btn-outline" onclick="tutupModalBatal()">Batal</button>
        </form>
    </div>
</div>
<script>
function bukaModalBatal(id, nama) {
    document.getElementById('idPengajuanBatal').value = id;
    document.getElementById('namaPegawaiBatal').textContent = nama;
    document.getElementById('modalBatal').style.display = 'flex';
}
function tutupModalBatal() {
    document.getElementById('modalBatal').style.display = 'none';
}
</script>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>