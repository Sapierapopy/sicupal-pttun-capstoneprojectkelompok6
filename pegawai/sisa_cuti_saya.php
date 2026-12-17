<?php
/**
 * SICUPAL - pegawai/sisa_cuti_saya.php
 *
 * Khusus akun Satker Luar: sisa cuti dikelola SENDIRI oleh yang bersangkutan.
 * SICUPAL tidak menghitung atau memotong; isian ini hanya ditampilkan di
 * akun dan dicetak pada bagian "Catatan Cuti" formulir.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('satker_luar');

$user = current_user();
$db = get_db();
$nip = $user['nip'];
$tahunIni = (int) date('Y');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $nilai = array();
    $salah = false;
    foreach (array($tahunIni - 2, $tahunIni - 1, $tahunIni) as $t) {
        $v = isset($_POST['tahun_' . $t]) ? trim($_POST['tahun_' . $t]) : '';
        if ($v === '') {
            continue; // dikosongkan = tidak diubah
        }
        if (!preg_match('/^\d{1,3}$/', $v)) {
            $salah = true;
        }
        $nilai[$t] = (int) $v;
    }
    $sakit = isset($_POST['sakit']) ? trim($_POST['sakit']) : '';
    if ($sakit !== '' && !preg_match('/^\d{1,3}$/', $sakit)) {
        $salah = true;
    }
    if ($salah) {
        flash_set('error', 'Isi dengan angka bulat 0-999 (jumlah hari).');
        redirect('/pegawai/sisa_cuti_saya.php');
    }
    foreach ($nilai as $t => $v) {
        set_sisa_cuti_tahun($nip, $t, $v);
    }
    if ($sakit !== '') {
        $stmtCek = $db->prepare('SELECT id FROM sisa_cuti WHERE nip = :nip LIMIT 1');
        $stmtCek->execute(array(':nip' => $nip));
        if ($stmtCek->fetch()) {
            $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = :s WHERE nip = :nip')->execute(array(':s' => (int) $sakit, ':nip' => $nip));
        } else {
            $db->prepare('INSERT INTO sisa_cuti (nama, nip, sisa_2023, sisa_2024, sisa_2025, sisa_cuti_sakit) VALUES (:nama, :nip, 0, 0, 0, :s)')
                ->execute(array(':nama' => $user['nama'], ':nip' => $nip, ':s' => (int) $sakit));
        }
    }
    flash_set('success', 'Sisa cuti Anda berhasil disimpan.');
    redirect('/pegawai/sisa_cuti_saya.php');
}

$saldo = sisa_cuti_manual_satker($nip);
$pageTitle = 'Sisa Cuti Saya';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Sisa Cuti Saya</h2>
    <div class="sicupal-alert alert-info">
        Sisa cuti Satker Luar dikelola sendiri oleh Anda. SICUPAL tidak menghitung atau memotongnya otomatis, hanya menampilkannya di akun ini dan mencetaknya di bagian Catatan Cuti formulir. Perbarui angka ini setiap kali ada perubahan.
    </div>
    <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/sisa_cuti_saya.php" autocomplete="off">
        <?php csrf_field(); ?>
        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <?php foreach ($saldo['tahun'] as $t => $v): ?>
            <div class="form-group" style="margin-bottom:0;">
                <label>Sisa Cuti Tahunan <?php echo (int) $t; ?> (hari)</label>
                <input type="number" name="tahun_<?php echo (int) $t; ?>" min="0" max="999" value="<?php echo $v === null ? '' : (int) $v; ?>" placeholder="belum diisi">
            </div>
            <?php endforeach; ?>
            <div class="form-group" style="margin-bottom:0;">
                <label>Sisa Cuti Sakit (hari)</label>
                <input type="number" name="sakit" min="0" max="999" value="<?php echo $saldo['sakit'] === null ? '' : (int) $saldo['sakit']; ?>" placeholder="belum diisi">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="<?php echo e(BASE_URL); ?>/pegawai/dashboard.php" class="btn btn-outline">Kembali</a>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
