<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('atasan');

$pageTitle = 'Persetujuan Bawahan';
$user = current_user();
$db = get_db();

// Termasuk pengajuan dari atasan lain yang sedang diwakilkan ke saya (PLH)
$nipYangDiwakili = get_pejabat_asli_yang_diwakili($user['nip'], 'atasan');
$semuaNipAtasan = array_merge(array($user['nip']), $nipYangDiwakili);
$placeholders = implode(',', array_fill(0, count($semuaNipAtasan), '?'));

$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.status_persetujuan = 'Menunggu Atasan' AND a.nip_atasan_langsung IN ($placeholders)
    ORDER BY a.tanggal_diajukan DESC");
$stmt->execute($semuaNipAtasan);
$daftar = $stmt->fetchAll();

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Pengajuan Cuti Bawahan Anda</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">Menampilkan bawahan langsung Anda yang sudah lolos verifikasi kepegawaian<?php echo !empty($nipYangDiwakili) ? ', termasuk pengajuan yang sedang Anda wakili sebagai PLH' : ''; ?>.</p>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Tidak ada pengajuan yang menunggu persetujuan Anda saat ini.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Lampiran</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?><br><span style="color:var(--abu-teks); font-size:12.5px;"><?php echo e($row['jabatan']); ?></span>
                    <?php if ($row['nip_atasan_langsung'] !== $user['nip']): ?><span class="badge badge-warning" style="margin-left:6px;">PLH</span><?php endif; ?>
                </td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo (int) $row['lama_cuti_hari']; ?> hari</td>
                <td><?php echo lampiran_cuti_html($row, true); ?></td>
                <td style="white-space:nowrap; width:1%;"><div style="display:flex; gap:6px;"><a href="<?php echo e(BASE_URL); ?>/atasan/proses_approval.php?id=<?php echo (int) $row['id_cuti']; ?>" class="btn btn-primary" style="padding:6px 14px; font-size:13px;">Proses</a><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 14px; font-size:13px;">Lihat PDF</a></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>