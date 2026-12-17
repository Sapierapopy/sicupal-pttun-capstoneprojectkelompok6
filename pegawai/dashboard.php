<?php
/**
 * SICUPAL - pegawai/dashboard.php
 *
 * Dashboard GABUNGAN untuk semua orang. Sebelumnya tiap kapabilitas
 * (Verifikator/Atasan/Ketua/Superadmin) punya halaman Dashboard sendiri,
 * sehingga orang yang punya lebih dari satu kapabilitas (mis. Atasan
 * sekaligus Verifikator) melihat "Dashboard" berulang di sidebar. Sekarang
 * cukup satu halaman ini, seksinya menyesuaikan otomatis sesuai kapabilitas.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');

$pageTitle = 'Dashboard';
$user = current_user();
$db = get_db();

// ---- Statistik milik sendiri (selalu tampil untuk siapa pun) ----
$stmt = $db->prepare('SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE nip_pegawai = :nip');
$stmt->execute(array(':nip' => $user['nip']));
$totalPengajuan = (int) $stmt->fetch()['jml'];

$stmt = $db->prepare("SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE nip_pegawai = :nip
    AND status_persetujuan IN ('Menunggu Verifikasi', 'Menunggu Atasan', 'Menunggu Ketua', 'Menunggu Sekretaris')");
$stmt->execute(array(':nip' => $user['nip']));
$totalMenunggu = (int) $stmt->fetch()['jml'];

$isSatkerLuar = !empty($user['is_satker_luar']);
$sisaCuti = $isSatkerLuar ? null : get_sisa_cuti($user['nip']);
$sisaManual = $isSatkerLuar ? sisa_cuti_manual_satker($user['nip']) : null;
$dataSaya = ambil_pegawai_by_nip($user['nip']);
$isSatkerLuar = !empty($user['is_satker_luar']);

$stmt = $db->prepare('SELECT * FROM ajukan_cuti WHERE nip_pegawai = :nip ORDER BY id_cuti DESC LIMIT 5');
$stmt->execute(array(':nip' => $user['nip']));
$terbaru = $stmt->fetchAll();

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color: var(--navy);">Selamat datang, <?php echo e(nama_dengan_gelar($dataSaya)); ?></h2>
    <p style="color: var(--abu-teks); margin-bottom:12px;">
        NIP: <?php echo e($user['nip']); ?> &middot; Jabatan: <?php echo e($user['jabatan']); ?> &middot; Unit: <?php echo e($user['unit_kerja']); ?>
    </p>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <div style="border:1px solid var(--abu-border); border-radius:10px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Status Kepegawaian</div>
            <strong style="color:var(--navy);"><?php echo $isSatkerLuar ? 'Satker Luar' : e($user['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS'); ?></strong>
        </div>
        <div style="border:1px solid var(--abu-border); border-radius:10px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Peran Anda</div>
            <strong style="color:var(--navy);"><?php echo e(implode(', ', daftar_peran_user())); ?></strong>
        </div>
    </div>
</div>

<?php if (has_role('ketua') || has_role('verifikator') || !$isSatkerLuar): ?>
<?php // v2.22: kalender Rekap Pegawai Cuti (jumlah per hari + nama per tanggal) tampil untuk SEMUA pegawai internal, bukan hanya Ketua & Verifikator ?>
<?php echo kartu_rekap_cuti_html(); ?>
<?php endif; ?>

<!-- ================= MENU SAYA ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Ringkasan Saya</h3>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge blue"><?php echo icon('file-plus'); ?></div>
        <div><div class="stat-value"><?php echo $totalPengajuan; ?></div><div class="stat-label">Total Pengajuan</div></div>
    </div>
    <div class="sicupal-card stat-card">
        <div class="icon-badge yellow"><?php echo icon('bell'); ?></div>
        <div><div class="stat-value"><?php echo $totalMenunggu; ?></div><div class="stat-label">Sedang Diproses</div></div>
    </div>
    <?php if ($isSatkerLuar): ?>
    <a class="sicupal-card stat-card" href="<?php echo e(BASE_URL); ?>/pegawai/sisa_cuti_saya.php" style="text-decoration:none; color:inherit;">
        <div class="icon-badge green"><?php echo icon('check-circle'); ?></div>
        <div><div class="stat-value"><?php $tIni = isset($sisaManual['tahun'][(int) date('Y')]) ? $sisaManual['tahun'][(int) date('Y')] : null; echo $tIni === null ? '-' : (int) $tIni; ?></div><div class="stat-label">Sisa Cuti Tahunan <?php echo date('Y'); ?> (diisi sendiri)</div></div>
    </a>
    <a class="sicupal-card stat-card" href="<?php echo e(BASE_URL); ?>/pegawai/sisa_cuti_saya.php" style="text-decoration:none; color:inherit;">
        <div class="icon-badge purple"><?php echo icon('calendar'); ?></div>
        <div><div class="stat-value"><?php echo $sisaManual['sakit'] === null ? '-' : (int) $sisaManual['sakit']; ?></div><div class="stat-label">Sisa Cuti Sakit (diisi sendiri)</div></div>
    </a>
    <?php else: ?>
    <div class="sicupal-card stat-card">
        <div class="icon-badge green"><?php echo icon('check-circle'); ?></div>
        <div><div class="stat-value"><?php echo $sisaCuti ? (int) $sisaCuti['sisa_2025'] : '-'; ?></div><div class="stat-label">Sisa Cuti Tahunan</div></div>
    </div>
    <div class="sicupal-card stat-card">
        <div class="icon-badge purple"><?php echo icon('calendar'); ?></div>
        <div><div class="stat-value"><?php echo $sisaCuti ? (int) $sisaCuti['sisa_cuti_sakit'] : '-'; ?></div><div class="stat-label">Sisa Cuti Sakit</div></div>
    </div>
    <?php endif; ?>
</div>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <h3 style="margin:0; color:var(--navy);">Pengajuan Terbaru Saya</h3>
        <a href="<?php echo e(BASE_URL); ?>/pegawai/ajukan_cuti.php" class="btn btn-primary">+ Ajukan Cuti</a>
    </div>
    <?php if (empty($terbaru)): ?>
        <p style="color:var(--abu-teks);">Belum ada pengajuan cuti.</p>
    <?php else: ?>
    <table class="sicupal-table">
        <thead><tr><th>Jenis</th><th>Tanggal</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($terbaru as $row): ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?></td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td><a href="<?php echo e(BASE_URL); ?>/pegawai/detail_cuti.php?id=<?php echo (int) $row['id_cuti']; ?>">Detail</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if (has_role('verifikator')): ?>
<!-- ================= VERIFIKASI KEPEGAWAIAN ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Verifikasi Kepegawaian</h3>
<?php
$menungguVerifikasi = (int) $db->query("SELECT COUNT(*) AS jml FROM ajukan_cuti a JOIN pegawai pv ON pv.nip = a.nip_pegawai
    WHERE a.status_persetujuan = 'Menunggu Verifikasi' AND " . (has_role('superadmin') ? '1 = 1' : 'pv.is_satker_luar = 0'))->fetch()['jml'];
?>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge yellow"><?php echo icon('inbox'); ?></div>
        <div><div class="stat-value"><?php echo $menungguVerifikasi; ?></div><div class="stat-label">Menunggu Verifikasi Anda</div></div>
    </div>
</div>
<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/verifikator/daftar_pengajuan.php" class="btn btn-primary">Lihat Pengajuan Masuk &rarr;</a>
    <a href="<?php echo e(BASE_URL); ?>/verifikator/catat_manual.php" class="btn btn-outline">Catat Cuti Manual</a>
    <a href="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php" class="btn btn-outline">Arsip Formulir</a>
</div>
<?php endif; ?>

<?php if (has_role('atasan')): ?>
<!-- ================= ATASAN ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Atasan</h3>
<?php
$nipYangDiwakiliAtasan = get_pejabat_asli_yang_diwakili($user['nip'], 'atasan');
$semuaNipAtasanSaya = array_merge(array($user['nip']), $nipYangDiwakiliAtasan);
$phAtasan = implode(',', array_fill(0, count($semuaNipAtasanSaya), '?'));
$stmt = $db->prepare("SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE status_persetujuan = 'Menunggu Atasan' AND nip_atasan_langsung IN ($phAtasan)");
$stmt->execute($semuaNipAtasanSaya);
$menungguAtasan = (int) $stmt->fetch()['jml'];
?>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge yellow"><?php echo icon('users-check'); ?></div>
        <div><div class="stat-value"><?php echo $menungguAtasan; ?></div><div class="stat-label">Menunggu Persetujuan Anda</div></div>
    </div>
</div>
<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/atasan/daftar_pengajuan.php" class="btn btn-primary">Lihat Pengajuan Bawahan &rarr;</a>
</div>
<?php endif; ?>

<?php if (has_role('ketua')): ?>
<!-- ================= KETUA ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Ketua</h3>
<?php
$menungguKetua = (int) $db->query("SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE status_persetujuan = 'Menunggu Ketua'")->fetch()['jml'];
?>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge yellow"><?php echo icon('shield-check'); ?></div>
        <div><div class="stat-value"><?php echo $menungguKetua; ?></div><div class="stat-label">Menunggu Keputusan Anda</div></div>
    </div>
</div>
<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/ketua/daftar_pengajuan.php" class="btn btn-primary">Lihat Pengajuan &rarr;</a>
</div>
<?php endif; ?>

<?php if (has_role('sekretaris')): ?>
<!-- ================= SEKRETARIS (PPPK) ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Sekretaris</h3>
<?php
$menungguSekretaris = (int) $db->query("SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE status_persetujuan = 'Menunggu Sekretaris'")->fetch()['jml'];
?>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge yellow"><?php echo icon('shield-check'); ?></div>
        <div><div class="stat-value"><?php echo $menungguSekretaris; ?></div><div class="stat-label">Pengajuan PPPK Menunggu Anda</div></div>
    </div>
</div>
<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/sekretaris/daftar_pengajuan.php" class="btn btn-primary">Lihat Pengajuan PPPK &rarr;</a>
</div>
<?php endif; ?>

<?php if (has_role('superadmin')): ?>
<!-- ================= SUPERADMIN ================= -->
<h3 style="color:var(--navy); margin:22px 0 10px 2px;">Superadmin</h3>
<?php
$totalPegawai = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0')->fetch()['jml'];
$totalSemuaPengajuan = (int) $db->query('SELECT COUNT(*) AS jml FROM ajukan_cuti')->fetch()['jml'];
?>
<div class="sicupal-card-grid">
    <div class="sicupal-card stat-card">
        <div class="icon-badge blue"><?php echo icon('users'); ?></div>
        <div><div class="stat-value"><?php echo $totalPegawai; ?></div><div class="stat-label">Pegawai Aktif</div></div>
    </div>
    <div class="sicupal-card stat-card">
        <div class="icon-badge purple"><?php echo icon('file-plus'); ?></div>
        <div><div class="stat-value"><?php echo $totalSemuaPengajuan; ?></div><div class="stat-label">Total Pengajuan Cuti</div></div>
    </div>
</div>
<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php" class="btn btn-primary">Kelola Data Pegawai &rarr;</a>
    <a href="<?php echo e(BASE_URL); ?>/superadmin/semua_pengajuan.php" class="btn btn-outline">Monitoring Pengajuan</a>
</div>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
