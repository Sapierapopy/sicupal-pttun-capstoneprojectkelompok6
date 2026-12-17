<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('verifikator', 'superadmin'));

$pageTitle = 'Pengajuan Menunggu Verifikasi';
$user = current_user();
$db = get_db();

// Aturan tampilan pengajuan menunggu verifikasi:
// 1. Pengajuan milik diri sendiri tidak pernah ditampilkan (tidak boleh verifikasi sendiri).
// 2. Kalau pemohonnya JUGA seorang verifikator (rekan sesama petugas kepegawaian),
//    yang boleh melihat/memproses HANYA atasan langsung pemohon tsb (biasanya
//    Muhammad Abdullah selaku Kasubbag Kepegawaian & TI) -- bukan verifikator lain,
//    supaya tetap ada kejelasan siapa yang berwenang tanpa perlu dicatat manual.
// v2.20: pengajuan Satker Luar hanya diverifikasi Superadmin; pengajuan internal oleh Petugas Verifikasi Kepegawaian.
$kondisiPemohon = has_role('verifikator') ? (has_role('superadmin') ? '1 = 1' : 'p.is_satker_luar = 0') : 'p.is_satker_luar = 1';
$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja, p.is_satker_luar
    FROM ajukan_cuti a
    JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.status_persetujuan = 'Menunggu Verifikasi' AND $kondisiPemohon
    ORDER BY a.tanggal_diajukan DESC");
$stmt->execute();
$daftar = $stmt->fetchAll();

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Pengajuan Menunggu Verifikasi Kepegawaian</h2>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Tidak ada pengajuan yang menunggu verifikasi saat ini.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Diajukan</th><th>Lampiran</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?><?php if ($row['nip_pegawai'] === $user['nip']): ?> <span class="badge badge-warning" style="font-size:11px;">Pengajuan Anda</span><?php endif; ?><br><span style="color:var(--abu-teks); font-size:12.5px;"><?php echo e($row['jabatan']); ?></span></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo (int) $row['lama_cuti_hari']; ?> hari</td>
                <td><?php echo e(date('d/m/Y', strtotime($row['tanggal_diajukan']))); ?></td>
                <td><?php echo lampiran_cuti_html($row, true); ?></td>
                <td style="white-space:nowrap; width:1%;"><div style="display:flex; gap:6px;"><a href="<?php echo e(BASE_URL); ?>/verifikator/proses_verifikasi.php?id=<?php echo (int) $row['id_cuti']; ?>" class="btn btn-primary" style="padding:6px 14px; font-size:13px;">Proses</a><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 14px; font-size:13px;">Lihat PDF</a></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>