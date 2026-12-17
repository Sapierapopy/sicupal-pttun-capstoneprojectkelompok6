<?php
/**
 * SICUPAL - superadmin/kelola_akun.php
 *
 * Poin revisi 14: Superadmin mengelola akun pengguna dari satu halaman:
 * - memproses permintaan "Lupa Password" dari halaman login
 * - reset password akun mana pun (acak otomatis atau diketik sendiri),
 *   opsional langsung dikirim ke WhatsApp pegawai ybs
 * - aktif/nonaktifkan akun
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();
$userAdmin = current_user();

function buat_password_acak($panjang = 8)
{
    $huruf = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $hasil = '';
    for ($i = 0; $i < $panjang; $i++) {
        $hasil .= $huruf[mt_rand(0, strlen($huruf) - 1)];
    }
    return $hasil;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'reset') {
        $nip = isset($_POST['nip']) ? trim($_POST['nip']) : '';
        $mode = isset($_POST['mode']) && $_POST['mode'] === 'manual' ? 'manual' : 'acak';
        $passwordBaru = $mode === 'manual' ? (isset($_POST['password_baru']) ? $_POST['password_baru'] : '') : buat_password_acak(8);
        $kirimWa = isset($_POST['kirim_wa']);
        $idPermintaan = isset($_POST['id_permintaan']) ? (int) $_POST['id_permintaan'] : 0;

        $target = ambil_pegawai_by_nip($nip);
        if (!$target) {
            flash_set('error', 'Akun tidak ditemukan.');
            redirect('/superadmin/kelola_akun.php');
        }
        if (strlen($passwordBaru) < 6) {
            flash_set('error', 'Password baru minimal 6 karakter.');
            redirect('/superadmin/kelola_akun.php');
        }
        $hash = sicupal_password_hash($passwordBaru, 10);
        if ($hash === false) {
            flash_set('error', 'Gagal memproses password baru.');
            redirect('/superadmin/kelola_akun.php');
        }
        $db->prepare('UPDATE pegawai SET password = :p WHERE nip = :nip')->execute(array(':p' => $hash, ':nip' => $nip));

        // Tandai permintaan lupa password milik NIP ini sebagai selesai
        $db->prepare("UPDATE permintaan_reset_password SET status = 'Selesai', diproses_oleh = :admin, diproses_pada = NOW()
            WHERE nip = :nip AND status = 'Menunggu'")->execute(array(':admin' => $userAdmin['nip'], ':nip' => $nip));

        $infoWa = '';
        if ($kirimWa) {
            if (!empty($target['no_telepon']) && wa_cfg('aktif')) {
                // Isi pesan diatur di Pengaturan > Nomor WhatsApp > Isi Pesan WhatsApp
                $ok = notify_wa($target['no_telepon'], wa_render('reset_password', array(
                    'nama' => $target['nama'], 'nip' => $nip, 'password_baru' => $passwordBaru,
                )));
                $infoWa = $ok ? ' Password juga dikirim ke WhatsApp ' . $target['no_telepon'] . '.' : ' (Gagal mengirim WhatsApp, sampaikan manual.)';
            } else {
                $infoWa = ' (Tidak dikirim via WhatsApp: nomor pegawai kosong atau notifikasi WA nonaktif.)';
            }
        }
        notify($nip, 'pegawai', 'Password akun Anda telah direset oleh Superadmin. Segera ganti password di menu Profil.');

        $_SESSION['password_baru_tampil'] = array('nama' => $target['nama'], 'nip' => $nip, 'password' => $passwordBaru);
        flash_set('success', 'Password ' . $target['nama'] . ' berhasil direset.' . $infoWa);
        redirect('/superadmin/kelola_akun.php');
    }

    if ($aksi === 'tolak') {
        $id = isset($_POST['id_permintaan']) ? (int) $_POST['id_permintaan'] : 0;
        $db->prepare("UPDATE permintaan_reset_password SET status = 'Ditolak', diproses_oleh = :admin, diproses_pada = NOW() WHERE id = :id")
            ->execute(array(':admin' => $userAdmin['nip'], ':id' => $id));
        flash_set('success', 'Permintaan ditandai ditolak.');
        redirect('/superadmin/kelola_akun.php');
    }
    redirect('/superadmin/kelola_akun.php');
}

$passwordTampil = isset($_SESSION['password_baru_tampil']) ? $_SESSION['password_baru_tampil'] : null;
unset($_SESSION['password_baru_tampil']);

$permintaan = $db->query("SELECT r.*, p.nama, p.jabatan, p.no_telepon FROM permintaan_reset_password r
    LEFT JOIN pegawai p ON p.nip = r.nip WHERE r.status = 'Menunggu' ORDER BY r.dibuat_pada ASC")->fetchAll();
$riwayatPermintaan = $db->query("SELECT r.*, p.nama, a.nama AS nama_admin FROM permintaan_reset_password r
    LEFT JOIN pegawai p ON p.nip = r.nip LEFT JOIN pegawai a ON a.nip = r.diproses_oleh
    WHERE r.status <> 'Menunggu' ORDER BY r.diproses_pada DESC LIMIT 10")->fetchAll();

$cari = isset($_GET['q']) ? trim($_GET['q']) : '';
$sqlAkun = 'SELECT id, nip, nama, jabatan, no_telepon, status_aktif, is_admin, is_verifikator, is_atasan, is_satker_luar,
    (password LIKE \'$2y$%\' OR password LIKE \'$2a$%\') AS sudah_hash, (password = \'\' OR password IS NULL) AS password_kosong FROM pegawai';
$paramAkun = array();
if ($cari !== '') {
    $sqlAkun .= ' WHERE nama LIKE :q OR nip LIKE :q2';
    $paramAkun = array(':q' => '%' . $cari . '%', ':q2' => '%' . $cari . '%');
}
$sqlAkun .= ' ORDER BY status_aktif DESC, nama ASC';
$stmtAkun = $db->prepare($sqlAkun);
$stmtAkun->execute($paramAkun);
$daftarAkun = $stmtAkun->fetchAll();

$pageTitle = 'Kelola Akun & Password';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<?php if ($passwordTampil): ?>
<div class="sicupal-card" style="border:2px solid var(--sukses);">
    <h3 style="margin-top:0; color:var(--sukses);">Password Baru (hanya ditampilkan sekali)</h3>
    <p style="margin:0;"><?php echo e($passwordTampil['nama']); ?> &middot; NIP <?php echo e($passwordTampil['nip']); ?></p>
    <div style="font-size:26px; font-weight:800; letter-spacing:.08em; color:var(--navy); margin:8px 0; font-family:monospace;"><?php echo e($passwordTampil['password']); ?></div>
    <p style="font-size:12.5px; color:var(--abu-teks); margin:0;">Sampaikan secara aman kepada pegawai ybs dan minta segera menggantinya setelah login.</p>
</div>
<?php endif; ?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Permintaan Lupa Password <span class="badge <?php echo $permintaan ? 'badge-warning' : 'badge-secondary'; ?>"><?php echo count($permintaan); ?></span></h2>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;">Dikirim pegawai lewat tautan "Lupa password?" di halaman login.</p>
    <?php if (empty($permintaan)): ?>
        <p style="color:var(--abu-teks);">Tidak ada permintaan yang menunggu.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Waktu</th><th>Pegawai</th><th>No. WA</th><th>Keterangan</th><th>Tindakan</th></tr></thead>
        <tbody>
        <?php foreach ($permintaan as $r): ?>
            <tr>
                <td style="white-space:nowrap;"><?php echo e(date('d/m/Y H:i', strtotime($r['dibuat_pada']))); ?></td>
                <td><?php echo e($r['nama'] ? $r['nama'] : '(tidak terdaftar)'); ?><br><small style="color:var(--abu-teks);"><?php echo e($r['nip']); ?></small></td>
                <td><?php echo e($r['no_telepon'] ? $r['no_telepon'] : '-'); ?></td>
                <td><?php echo e($r['keterangan'] ? $r['keterangan'] : '-'); ?></td>
                <td style="white-space:nowrap;">
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php" style="display:inline-flex; gap:6px; align-items:center;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="aksi" value="reset"><input type="hidden" name="mode" value="acak">
                        <input type="hidden" name="nip" value="<?php echo e($r['nip']); ?>"><input type="hidden" name="id_permintaan" value="<?php echo (int) $r['id']; ?>">
                        <label style="font-weight:400; font-size:12.5px; display:flex; gap:4px; align-items:center; margin:0;"><input type="checkbox" name="kirim_wa" value="1" checked style="width:auto;"> kirim WA</label>
                        <button type="submit" class="btn btn-primary" style="padding:5px 12px; font-size:12.5px;">Reset Password</button>
                    </form>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php" style="display:inline;" onsubmit="return confirm('Tandai permintaan ini ditolak?');">
                        <?php csrf_field(); ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="id_permintaan" value="<?php echo (int) $r['id']; ?>">
                        <button type="submit" class="btn btn-outline" style="padding:5px 12px; font-size:12.5px;">Tolak</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <?php if ($riwayatPermintaan): ?>
        <details style="margin-top:12px;"><summary style="cursor:pointer; color:var(--abu-teks); font-size:13px;">10 permintaan terakhir yang sudah diproses</summary>
        <table class="sicupal-table" style="margin-top:8px;">
            <?php foreach ($riwayatPermintaan as $r): ?>
            <tr><td><?php echo e($r['nama'] ? $r['nama'] : $r['nip']); ?></td><td><?php echo e($r['status']); ?></td><td><?php echo e($r['nama_admin'] ? $r['nama_admin'] : '-'); ?></td><td><?php echo $r['diproses_pada'] ? e(date('d/m/Y H:i', strtotime($r['diproses_pada']))) : '-'; ?></td></tr>
            <?php endforeach; ?>
        </table>
        </details>
    <?php endif; ?>
</div>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
        <h2 style="margin:0; color:var(--navy);">Semua Akun</h2>
        <form method="get" action="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php" style="display:flex; gap:6px;">
            <input type="text" name="q" value="<?php echo e($cari); ?>" placeholder="Cari nama / NIP" style="min-width:220px;">
            <button type="submit" class="btn btn-outline">Cari</button>
        </form>
    </div>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Nama / NIP</th><th>Peran</th><th>Status</th><th>Keamanan</th><th>Reset Password</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftarAkun as $a): $aktif = (int) $a['status_aktif'] === 1; ?>
            <tr<?php echo $aktif ? '' : ' style="opacity:.6;"'; ?>>
                <td><?php echo e($a['nama']); ?><br><small style="color:var(--abu-teks);"><?php echo e($a['nip']); ?></small></td>
                <td style="font-size:12px;">
                    <?php if ((int) $a['is_admin'] === 1): ?><span class="badge badge-danger">Superadmin</span><?php endif; ?>
                    <?php if ((int) $a['is_verifikator'] === 1): ?><span class="badge badge-warning">Verifikator</span><?php endif; ?>
                    <?php if ((int) $a['is_atasan'] === 1): ?><span class="badge badge-info">Atasan</span><?php endif; ?>
                    <?php if ((int) $a['is_satker_luar'] === 1): ?><span class="badge badge-secondary">Satker Luar</span><?php endif; ?>
                </td>
                <td><span class="badge <?php echo $aktif ? 'badge-success' : 'badge-secondary'; ?>"><?php echo $aktif ? 'Aktif' : 'Nonaktif'; ?></span></td>
                <td style="font-size:12px;"><?php echo (int) $a['password_kosong'] === 1 ? '<span class="badge badge-warning">Belum ada password</span>' : ((int) $a['sudah_hash'] === 1 ? '<span style="color:var(--sukses);">Terenkripsi</span>' : '<span style="color:var(--peringatan);">Password lama (belum pernah login)</span>'); ?></td>
                <td>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php" style="display:flex; gap:4px; align-items:center; flex-wrap:wrap;" onsubmit="return confirm('Reset password <?php echo e(str_replace(array("'", '"'), '', $a['nama'])); ?>?');">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="aksi" value="reset"><input type="hidden" name="nip" value="<?php echo e($a['nip']); ?>">
                        <input type="hidden" name="mode" value="manual">
                        <input type="text" name="password_baru" placeholder="kosong = acak" style="width:120px; padding:4px 6px; font-size:12px;" oninput="this.form.mode.value = this.value === '' ? 'acak' : 'manual';">
                        <label style="font-weight:400; font-size:12px; display:flex; gap:3px; align-items:center; margin:0;"><input type="checkbox" name="kirim_wa" value="1" style="width:auto;"> WA</label>
                        <button type="submit" class="btn btn-outline" style="padding:4px 10px; font-size:12px;" onclick="if (this.form.password_baru.value === '') { this.form.mode.value = 'acak'; }">Reset</button>
                    </form>
                </td>
                <td style="white-space:nowrap;">
                    <a href="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php?id=<?php echo (int) $a['id']; ?>">Edit</a>
                    <?php if ($a['nip'] !== $userAdmin['nip']): ?>
                    &middot;
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/toggle_status_pegawai.php" style="display:inline;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                        <input type="hidden" name="aksi_status" value="<?php echo $aktif ? 'nonaktifkan' : 'aktifkan'; ?>">
                        <button type="submit" style="background:none; border:none; padding:0; color:<?php echo $aktif ? 'var(--bahaya)' : 'var(--sukses)'; ?>; cursor:pointer; text-decoration:underline;"><?php echo $aktif ? 'Nonaktifkan' : 'Aktifkan'; ?></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
