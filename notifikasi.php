<?php
/**
 * SICUPAL - notifikasi.php
 * Halaman notifikasi bersama untuk SEMUA role (pegawai/verifikator/atasan/ketua/superadmin),
 * karena setiap orang bisa punya lebih dari satu kapabilitas sekaligus.
 */
require_once dirname(__FILE__) . '/includes/bootstrap.php';
require_login();

$pageTitle = 'Notifikasi';
$user = current_user();
$db = get_db();

// Tandai semua sudah dibaca saat halaman ini dibuka
$stmtUpdate = $db->prepare('UPDATE notifikasi SET is_read = 1 WHERE user_nip = :nip AND is_read = 0');
$stmtUpdate->execute(array(':nip' => $user['nip']));

$stmt = $db->prepare('SELECT * FROM notifikasi WHERE user_nip = :nip ORDER BY created_at DESC LIMIT 50');
$stmt->execute(array(':nip' => $user['nip']));
$daftar = $stmt->fetchAll();

require dirname(__FILE__) . '/layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Notifikasi Saya</h2>
    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Belum ada notifikasi.</p>
    <?php else: ?>
        <?php foreach ($daftar as $n): ?>
        <div style="padding:14px 0; border-bottom:1px solid var(--abu-border);">
            <div><?php echo e($n['pesan']); ?></div>
            <div style="font-size:12px; color:var(--abu-teks-terang); margin-top:4px;"><?php echo e(date('d/m/Y H:i', strtotime($n['created_at']))); ?></div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/layouts/footer.php'; ?>
