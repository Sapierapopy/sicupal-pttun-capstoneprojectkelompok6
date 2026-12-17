<?php
/**
 * SICUPAL - layouts/header.php
 * Dipanggil setelah bootstrap.php + require_login()/require_role().
 * Variabel opsional: $pageTitle, $pageSubtitle
 */
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

$user = current_user();
if (!isset($pageTitle)) {
    $pageTitle = APP_NAME;
}
if (!isset($pageSubtitle)) {
    $pageSubtitle = '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($pageTitle); ?> - <?php echo e(APP_NAME); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?php echo e(aset_url('assets/vendor/flatpickr/flatpickr.min.css')); ?>">
<link rel="stylesheet" href="<?php echo e(aset_url('assets/css/style.css')); ?>">
</head>
<body>
<div class="sicupal-wrapper">
    <?php require dirname(__FILE__) . '/sidebar.php'; ?>
    <div class="sicupal-overlay" id="sicupalOverlay" onclick="sicupalTutupSidebar()"></div>
    <div class="sicupal-main">
        <div class="sicupal-topbar">
            <div style="display:flex; align-items:center; gap:12px;">
                <button type="button" class="sicupal-hamburger" id="sicupalHamburger" onclick="sicupalBukaSidebar()" aria-label="Buka menu">
                    <span></span><span></span><span></span>
                </button>
                <div>
                    <div class="page-title"><?php echo e($pageTitle); ?></div>
                    <?php if ($pageSubtitle !== ''): ?>
                    <div class="page-subtitle"><?php echo e($pageSubtitle); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="user-chip">
                <div class="avatar">
                    <?php if (!empty($user['foto_profile'])): ?>
                        <img src="<?php echo e(UPLOAD_FOTO_URL . '/' . $user['foto_profile']); ?>" alt="Foto Profil">
                    <?php else: ?>
                        <?php echo e(strtoupper(substr($user['nama'], 0, 1))); ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div style="font-weight:700; font-size:14px; color: var(--navy);"><?php echo e($user['nama']); ?></div>
                    <div style="font-size:12px; color: var(--abu-teks);"><?php echo e($user['jabatan']); ?></div>
                    <div class="user-chip-peran" style="display:flex; gap:4px; flex-wrap:wrap; margin-top:3px;">
                        <?php foreach (daftar_peran_user() as $peranChip): ?>
                            <span class="badge <?php echo in_array($peranChip, array('Superadmin'), true) ? 'badge-danger' : (in_array($peranChip, array('Ketua', 'Sekretaris', 'PLH Ketua', 'PLH Sekretaris'), true) ? 'badge-navy' : (in_array($peranChip, array('Atasan', 'PLH Atasan'), true) ? 'badge-info' : ($peranChip === 'Verifikator' ? 'badge-warning' : ($peranChip === 'Pegawai PPPK' ? 'badge-purple' : 'badge-secondary')))); ?>" style="font-size:10.5px; padding:1px 7px;"><?php echo e($peranChip); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="sicupal-content">
            <?php flash_render(); ?>
            <?php
            // v2.11: pengingat tanda tangan (kecuali sedang di halaman Profil)
            $userHdr = current_user();
            if ($userHdr && !empty($userHdr['nip']) && basename($_SERVER['SCRIPT_NAME']) !== 'profil.php' && !punya_tanda_tangan($userHdr['nip'])): ?>
            <div class="sicupal-alert alert-warning"><?php echo icon('alert-circle'); ?><div>
                <strong>Tanda tangan belum diunggah.</strong> Anda belum bisa mengajukan maupun menyetujui cuti sebelum mengunggah scan tanda tangan di
                <a href="<?php echo e(BASE_URL); ?>/pegawai/profil.php#tanda-tangan" style="font-weight:700;">Profil &rsaquo; Tanda Tangan</a>.
            </div></div>
            <?php endif; ?>