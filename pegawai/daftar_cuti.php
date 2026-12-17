<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');

$pageTitle = 'Riwayat Cuti Saya';
$user = current_user();
$db = get_db();

// ---- Filter status dari tab (default: semua) ----
$filterValid = array(
    'semua'        => null,
    'diproses'     => array('Menunggu Verifikasi', 'Menunggu Atasan', 'Menunggu Ketua', 'Menunggu Sekretaris'),
    'disetujui'    => array('Disetujui'),
    'ditolak'      => array('Ditolak Verifikasi', 'Ditolak Atasan', 'Tidak Disetujui'),
    'ditangguhkan' => array('Ditangguhkan', 'Perubahan', 'Dikembalikan'),
    'diteruskan'   => array('Diteruskan ke Sekretaris MA'),
);
$filterAktif = isset($_GET['status']) && array_key_exists($_GET['status'], $filterValid) ? $_GET['status'] : 'semua';

if ($filterValid[$filterAktif] === null) {
    $stmt = $db->prepare('SELECT * FROM ajukan_cuti WHERE nip_pegawai = :nip ORDER BY id_cuti DESC');
    $stmt->execute(array(':nip' => $user['nip']));
} else {
    $daftarStatus = $filterValid[$filterAktif];
    $placeholders = implode(',', array_fill(0, count($daftarStatus), '?'));
    $params = array_merge(array($user['nip']), $daftarStatus);
    $stmt = $db->prepare("SELECT * FROM ajukan_cuti WHERE nip_pegawai = ? AND status_persetujuan IN ($placeholders) ORDER BY id_cuti DESC");
    $stmt->execute($params);
}
$daftarCuti = $stmt->fetchAll();

// Hitung jumlah tiap kategori untuk badge angka di tab (dari data lengkap, bukan hasil filter)
$stmtSemua = $db->prepare('SELECT status_persetujuan FROM ajukan_cuti WHERE nip_pegawai = :nip');
$stmtSemua->execute(array(':nip' => $user['nip']));
$semuaStatus = $stmtSemua->fetchAll();
$jumlah = array('semua' => count($semuaStatus), 'diproses' => 0, 'disetujui' => 0, 'ditolak' => 0, 'ditangguhkan' => 0, 'diteruskan' => 0);
foreach ($semuaStatus as $s) {
    foreach ($filterValid as $key => $list) {
        if ($list !== null && in_array($s['status_persetujuan'], $list)) {
            $jumlah[$key]++;
        }
    }
}

// Ringkasan jenis cuti yang sudah diambil (disetujui), tahun ini & seluruhnya
$stmtRingkas = $db->prepare("SELECT jenis_cuti, COUNT(*) AS kali, SUM(lama_cuti_hari) AS hari,
        SUM(CASE WHEN YEAR(tanggal_mulai) = :th THEN lama_cuti_hari ELSE 0 END) AS hari_tahun_ini
    FROM ajukan_cuti WHERE nip_pegawai = :nip AND status_persetujuan IN ('Disetujui', 'Selesai')
    GROUP BY jenis_cuti ORDER BY jenis_cuti");
$stmtRingkas->execute(array(':th' => (int) date('Y'), ':nip' => $user['nip']));
$ringkasJenis = $stmtRingkas->fetchAll();

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Jenis Cuti yang Sudah Diambil</h3>
    <?php if (empty($ringkasJenis)): ?>
        <p style="color:var(--abu-teks); margin:0;">Nihil &mdash; belum ada cuti yang disetujui.</p>
    <?php else: ?>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <?php foreach ($ringkasJenis as $rj): ?>
        <div style="border:1px solid var(--abu-border); border-radius:10px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Cuti <?php echo e($rj['jenis_cuti']); ?></div>
            <strong style="color:var(--navy);"><?php echo (int) $rj['kali']; ?>&times; &middot; <?php echo (int) $rj['hari']; ?> hari</strong>
            <div style="font-size:11.5px; color:var(--abu-teks);">tahun <?php echo date('Y'); ?>: <?php echo (int) $rj['hari_tahun_ini']; ?> hari</div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
        <h2 style="margin:0; color: var(--navy);">Riwayat Pengajuan Cuti</h2>
        <a href="<?php echo e(BASE_URL); ?>/pegawai/ajukan_cuti.php" class="btn btn-primary">+ Ajukan Cuti Baru</a>
    </div>

    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:20px; border-bottom:1px solid var(--abu-border); padding-bottom:14px;">
        <?php
        $tabLabel = array('semua' => 'Semua', 'diproses' => 'Sedang Diproses', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'ditangguhkan' => 'Dikembalikan / Ditangguhkan', 'diteruskan' => 'Ke Sekretaris MA');
        foreach ($tabLabel as $key => $label):
            $aktif = ($filterAktif === $key);
        ?>
            <a href="<?php echo e(BASE_URL); ?>/pegawai/daftar_cuti.php?status=<?php echo e($key); ?>"
               style="padding:7px 14px; border-radius:999px; font-size:13px; font-weight:600; text-decoration:none;
                      background:<?php echo $aktif ? 'var(--navy)' : 'var(--bg-app)'; ?>;
                      color:<?php echo $aktif ? '#fff' : 'var(--abu-teks)'; ?>;">
                <?php echo e($label); ?> (<?php echo (int) $jumlah[$key]; ?>)
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($daftarCuti)): ?>
        <p style="color: var(--abu-teks);">Tidak ada pengajuan cuti pada kategori ini.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead>
            <tr><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Diajukan</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($daftarCuti as $row): ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo (int) $row['lama_cuti_hari']; ?> hari</td>
                <td><?php echo e(date('d/m/Y', strtotime($row['tanggal_diajukan']))); ?></td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td><a href="<?php echo e(BASE_URL); ?>/pegawai/detail_cuti.php?id=<?php echo (int) $row['id_cuti']; ?>">Detail</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>