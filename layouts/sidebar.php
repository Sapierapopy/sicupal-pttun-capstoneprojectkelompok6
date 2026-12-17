<?php
/**
 * SICUPAL - layouts/sidebar.php
 * Menu ditampilkan berdasarkan kapabilitas (bukan satu role eksklusif).
 * Menyembunyikan menu di sini HANYA untuk kenyamanan UI — akses
 * sesungguhnya tetap dijaga oleh require_role() di server-side.
 */
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

$currentPath = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
$sicupalUser = current_user();

function nav_active_class($needle, $currentPath)
{
    return (strpos($currentPath, $needle) !== false) ? ' active' : '';
}
?>
<div class="sicupal-sidebar">
    <div class="brand">
        <div class="brand-text">
            <strong><?php echo e(APP_NAME); ?></strong>
            <span><?php echo e(APP_FULLNAME); ?></span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a class="nav-link<?php echo nav_active_class('/notifikasi', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/notifikasi.php">
            <?php echo icon('bell'); ?> <span class="nav-label">Notifikasi</span>
            <?php $jmlNotif = count_notifikasi_belum_dibaca($sicupalUser['nip']); ?>
            <?php if ($jmlNotif > 0): ?><span class="nav-badge"><?php echo (int) $jmlNotif; ?></span><?php endif; ?>
        </a>

        <div class="nav-section-title"><?php echo !empty($sicupalUser['is_satker_luar']) ? 'Menu Satker Luar' : 'Menu Saya'; ?></div>
        <a class="nav-link<?php echo nav_active_class('/pegawai/dashboard', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/pegawai/dashboard.php"><?php echo icon('grid'); ?> <span class="nav-label">Dashboard</span></a>
        <a class="nav-link<?php echo nav_active_class('/pegawai/ajukan_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/pegawai/ajukan_cuti.php"><?php echo icon('file-plus'); ?> <span class="nav-label"><?php echo !empty($sicupalUser['is_satker_luar']) ? 'Ajukan Izin/Cuti' : 'Ajukan Cuti'; ?></span></a>
        <a class="nav-link<?php echo nav_active_class('/pegawai/daftar_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/pegawai/daftar_cuti.php"><?php echo icon('calendar'); ?> <span class="nav-label">Riwayat Cuti</span></a>
        <?php if (!empty($sicupalUser['is_satker_luar'])): ?>
        <a class="nav-link<?php echo nav_active_class('/pegawai/sisa_cuti_saya', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/pegawai/sisa_cuti_saya.php"><?php echo icon('check-circle'); ?> <span class="nav-label">Sisa Cuti Saya</span></a>
        <?php endif; ?>
        <a class="nav-link<?php echo nav_active_class('/pegawai/profil', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/pegawai/profil.php"><?php echo icon('user'); ?> <span class="nav-label">Profil</span></a>

        <?php if (has_role('verifikator')): ?>
        <div class="nav-section-title">Verifikasi Kepegawaian</div>
        <a class="nav-link<?php echo nav_active_class('/verifikator/daftar_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/daftar_pengajuan.php"><?php echo icon('inbox'); ?> <span class="nav-label">Pengajuan Masuk</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/riwayat', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/riwayat.php"><?php echo icon('calendar'); ?> <span class="nav-label">Riwayat Verifikasi</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/catat_manual', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/catat_manual.php"><?php echo icon('file-plus'); ?> <span class="nav-label">Catat Cuti Manual</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/arsip_formulir', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php"><?php echo icon('calendar'); ?> <span class="nav-label">Arsip &amp; Riwayat Cuti</span></a>
        <a class="nav-link<?php echo nav_active_class('/superadmin/sisa_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/sisa_cuti.php"><?php echo icon('file-plus'); ?> <span class="nav-label">Kelola Sisa Cuti</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/laporan_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/laporan_cuti.php"><?php echo icon('search'); ?> <span class="nav-label">Laporan Cuti</span></a>
        <?php endif; ?>

        <?php if (has_role('atasan')): ?>
        <div class="nav-section-title">Atasan</div>
        <a class="nav-link<?php echo nav_active_class('/atasan/daftar_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/atasan/daftar_pengajuan.php"><?php echo icon('users-check'); ?> <span class="nav-label">Persetujuan Bawahan</span></a>
        <a class="nav-link<?php echo nav_active_class('/atasan/riwayat', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/atasan/riwayat.php"><?php echo icon('calendar'); ?> <span class="nav-label">Riwayat Persetujuan</span></a>
        <?php endif; ?>

        <?php if (has_role('ketua')): ?>
        <div class="nav-section-title">Ketua</div>
        <a class="nav-link<?php echo nav_active_class('/ketua/daftar_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/ketua/daftar_pengajuan.php"><?php echo icon('shield-check'); ?> <span class="nav-label">Persetujuan Akhir</span></a>
        <a class="nav-link<?php echo nav_active_class('/ketua/riwayat', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/ketua/riwayat.php"><?php echo icon('calendar'); ?> <span class="nav-label">Riwayat Persetujuan</span></a>
        <?php endif; ?>

        <?php if (has_role('sekretaris')): ?>
        <div class="nav-section-title">Sekretaris</div>
        <a class="nav-link<?php echo nav_active_class('/sekretaris/daftar_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/sekretaris/daftar_pengajuan.php"><?php echo icon('shield-check'); ?> <span class="nav-label">Persetujuan PPPK</span></a>
        <a class="nav-link<?php echo nav_active_class('/sekretaris/riwayat', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/sekretaris/riwayat.php"><?php echo icon('calendar'); ?> <span class="nav-label">Riwayat Persetujuan</span></a>
        <?php endif; ?>

        <?php if (has_role('superadmin')): ?>
        <div class="nav-section-title">Superadmin</div>
        <a class="nav-link<?php echo nav_active_class('/superadmin/semua_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/semua_pengajuan.php"><?php echo icon('search'); ?> <span class="nav-label">Monitoring Pengajuan</span></a>
        <a class="nav-link<?php echo nav_active_class('/superadmin/pegawai', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php"><?php echo icon('users'); ?> <span class="nav-label">Data Pegawai</span></a>
        <?php $jmlResetPw = (int) get_db()->query("SELECT COUNT(*) AS jml FROM permintaan_reset_password WHERE status = 'Menunggu'")->fetch()['jml']; ?>
        <a class="nav-link<?php echo nav_active_class('/superadmin/kelola_akun', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php"><?php echo icon('lock'); ?> <span class="nav-label">Kelola Akun &amp; Password</span><?php if ($jmlResetPw > 0): ?><span class="nav-badge"><?php echo $jmlResetPw; ?></span><?php endif; ?></a>
        <a class="nav-link<?php echo nav_active_class('/superadmin/plh', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/plh.php"><?php echo icon('users-check'); ?> <span class="nav-label">Kelola PLH</span></a>
        <a class="nav-link<?php echo nav_active_class('/superadmin/sisa_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/sisa_cuti.php"><?php echo icon('calendar'); ?> <span class="nav-label">Kelola Sisa Cuti</span></a>
        <?php if (!has_role('verifikator')): ?>
        <a class="nav-link<?php echo nav_active_class('/verifikator/daftar_pengajuan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/daftar_pengajuan.php"><?php echo icon('inbox'); ?> <span class="nav-label">Verifikasi Satker Luar</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/arsip_formulir', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php"><?php echo icon('calendar'); ?> <span class="nav-label">Arsip &amp; Riwayat Cuti</span></a>
        <a class="nav-link<?php echo nav_active_class('/verifikator/laporan_cuti', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/verifikator/laporan_cuti.php"><?php echo icon('search'); ?> <span class="nav-label">Laporan Cuti</span></a>
        <?php endif; ?>
        <a class="nav-link<?php echo nav_active_class('/superadmin/hari_libur', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php"><?php echo icon('calendar'); ?> <span class="nav-label">Kelola Hari Libur</span></a>
        <a class="nav-link<?php echo nav_active_class('/superadmin/pengaturan', $currentPath); ?>" href="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php"><?php echo icon('settings'); ?> <span class="nav-label">Pengaturan</span></a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer-nav">
        <a class="nav-link" href="<?php echo e(BASE_URL); ?>/auth/logout.php"><?php echo icon('log-out'); ?> <span class="nav-label">Keluar</span></a>
        <?php echo watermark_html('sidebar-watermark'); ?>
    </div>
</div>