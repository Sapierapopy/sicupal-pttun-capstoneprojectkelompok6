<?php
/**
 * SICUPAL - superadmin/hari_libur.php
 *
 * Kelola Hari Libur Nasional / Cuti Bersama. Tanggal di sini dikecualikan dari
 * perhitungan lama cuti (selain Sabtu & Minggu yang otomatis dikecualikan).
 * Bisa diisi otomatis per tahun (SKB 3 Menteri 2026-2027, tanggal tetap untuk
 * tahun lain) atau manual satu per satu.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();
$tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
if ($tahun < 2000 || $tahun > 2100) {
    $tahun = (int) date('Y');
}
$jenisValid = array('Libur Nasional', 'Cuti Bersama', 'Lainnya');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $tahunKembali = isset($_POST['tahun']) ? (int) $_POST['tahun'] : $tahun;

    if ($aksi === 'isi_otomatis') {
        $thn = isset($_POST['tahun_isi']) ? (int) $_POST['tahun_isi'] : $tahunKembali;
        $info = libur_bawaan_tahun($thn);
        $baru = isi_libur_bawaan($thn);
        if ($info['lengkap']) {
            flash_set('success', 'Hari libur tahun ' . $thn . ' (SKB 3 Menteri) diisi otomatis: ' . $baru . ' tanggal baru ditambahkan (yang sudah ada tidak diubah).');
        } else {
            flash_set('warning', 'Daftar resmi SKB 3 Menteri tahun ' . $thn . ' belum tersedia di sistem. Hanya ' . $baru . ' libur bertanggal tetap yang ditambahkan (1 Jan, 1 Mei, 1 Jun, 17 Agu, 25 Des). Tambahkan libur keagamaan & cuti bersama secara manual setelah SKB terbit.');
        }
        redirect('/superadmin/hari_libur.php?tahun=' . $thn);
    }

    if ($aksi === 'simpan') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $tgl = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
        $ket = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
        $jenis = (isset($_POST['jenis']) && in_array($_POST['jenis'], $jenisValid, true)) ? $_POST['jenis'] : 'Libur Nasional';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || strtotime($tgl) === false || $ket === '') {
            flash_set('error', 'Tanggal dan keterangan wajib diisi.');
            redirect('/superadmin/hari_libur.php?tahun=' . $tahunKembali);
        }
        $cek = $db->prepare('SELECT id FROM hari_libur WHERE tanggal = :t AND id <> :id LIMIT 1');
        $cek->execute(array(':t' => $tgl, ':id' => $id));
        if ($cek->fetch()) {
            flash_set('error', 'Tanggal ' . format_tanggal_indo($tgl) . ' sudah ada di daftar hari libur.');
            redirect('/superadmin/hari_libur.php?tahun=' . (int) date('Y', strtotime($tgl)));
        }
        if ($id > 0) {
            $db->prepare('UPDATE hari_libur SET tanggal = :t, keterangan = :k, jenis = :j WHERE id = :id')
                ->execute(array(':t' => $tgl, ':k' => $ket, ':j' => $jenis, ':id' => $id));
            flash_set('success', 'Hari libur berhasil diperbarui.');
        } else {
            $db->prepare('INSERT INTO hari_libur (tanggal, keterangan, jenis, dibuat_pada) VALUES (:t, :k, :j, NOW())')
                ->execute(array(':t' => $tgl, ':k' => $ket, ':j' => $jenis));
            flash_set('success', 'Hari libur berhasil ditambahkan.');
        }
        redirect('/superadmin/hari_libur.php?tahun=' . (int) date('Y', strtotime($tgl)));
    }

    if ($aksi === 'hapus') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $db->prepare('DELETE FROM hari_libur WHERE id = :id')->execute(array(':id' => $id));
        flash_set('success', 'Hari libur dihapus.');
        redirect('/superadmin/hari_libur.php?tahun=' . $tahunKembali);
    }
    redirect('/superadmin/hari_libur.php?tahun=' . $tahunKembali);
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmtE = $db->prepare('SELECT * FROM hari_libur WHERE id = :id LIMIT 1');
    $stmtE->execute(array(':id' => (int) $_GET['edit']));
    $edit = $stmtE->fetch();
}

$stmt = $db->prepare('SELECT * FROM hari_libur WHERE tanggal BETWEEN :a AND :b ORDER BY tanggal ASC');
$stmt->execute(array(':a' => $tahun . '-01-01', ':b' => $tahun . '-12-31'));
$daftar = $stmt->fetchAll();
$infoBawaan = libur_bawaan_tahun($tahun);
$hariNama = array(1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');

$pageTitle = 'Kelola Hari Libur';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
        <div style="flex:1; min-width:260px;">
            <h2 style="margin:0; color:var(--navy);">Kelola Hari Libur Nasional</h2>
            <p style="color:var(--abu-teks); margin:6px 0 0 0; font-size:13.5px;">
                Tanggal di sini dikecualikan dari perhitungan lama cuti, selain Sabtu dan Minggu yang otomatis dikecualikan.
                Cuti Tahunan, Sakit, dan Alasan Penting dihitung dalam hari kerja; Cuti Melahirkan dan Besar dihitung hari kalender.
                Perubahan hanya berlaku untuk pengajuan baru, pengajuan lama tidak dihitung ulang.
            </p>
        </div>
        <a href="#formLibur" class="btn btn-primary" onclick="document.getElementById('formLibur').style.display='block';">+ Tambah Hari Libur</a>
    </div>
</div>

<div class="sicupal-card" id="formLibur" style="display:<?php echo $edit ? 'block' : 'none'; ?>;">
    <h3 style="margin-top:0; color:var(--navy);"><?php echo $edit ? 'Edit Hari Libur' : 'Tambah Hari Libur'; ?></h3>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php" autocomplete="off">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?php echo $edit ? (int) $edit['id'] : 0; ?>">
        <input type="hidden" name="tahun" value="<?php echo (int) $tahun; ?>">
        <div class="sicupal-card-grid" style="margin-bottom:14px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal</label>
                <input type="date" name="tanggal" required value="<?php echo $edit ? e($edit['tanggal']) : ''; ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Keterangan</label>
                <input type="text" name="keterangan" required maxlength="150" placeholder="mis. Hari Raya Natal" value="<?php echo $edit ? e($edit['keterangan']) : ''; ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Jenis</label>
                <select name="jenis">
                    <?php foreach ($jenisValid as $j): ?>
                        <option value="<?php echo e($j); ?>" <?php echo ($edit && $edit['jenis'] === $j) ? 'selected' : ''; ?>><?php echo e($j); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php?tahun=<?php echo (int) $tahun; ?>" class="btn btn-outline">Batal</a>
    </form>
</div>

<div class="sicupal-card">
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; margin-bottom:14px;">
        <form method="get" action="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php" style="display:flex; gap:8px; align-items:flex-end; margin:0;">
            <div class="form-group" style="margin:0;">
                <label>Tahun</label>
                <input type="number" name="tahun" min="2000" max="2100" value="<?php echo (int) $tahun; ?>" style="width:110px;">
            </div>
            <button type="submit" class="btn btn-outline">Tampilkan</button>
        </form>
        <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php" style="margin:0;" onsubmit="return confirm('Isi otomatis hari libur tahun <?php echo (int) $tahun; ?>? Tanggal yang sudah ada tidak diubah.');">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="isi_otomatis">
            <input type="hidden" name="tahun" value="<?php echo (int) $tahun; ?>">
            <input type="hidden" name="tahun_isi" value="<?php echo (int) $tahun; ?>">
            <button type="submit" class="btn btn-outline">Isi Otomatis Tahun <?php echo (int) $tahun; ?></button>
        </form>
    </div>
    <?php if (!$infoBawaan['lengkap']): ?>
        <div class="sicupal-alert alert-warning" style="margin-bottom:14px;">Daftar resmi SKB 3 Menteri tahun <?php echo (int) $tahun; ?> belum tersedia di sistem. "Isi Otomatis" hanya menambahkan libur bertanggal tetap; libur keagamaan dan cuti bersama diinput manual setelah SKB terbit.</div>
    <?php endif; ?>

    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Belum ada hari libur untuk tahun <?php echo (int) $tahun; ?>.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>Tanggal</th><th>Hari</th><th>Keterangan</th><th>Jenis</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $r): ?>
            <tr>
                <td><strong><?php echo e(format_tanggal_indo($r['tanggal'])); ?></strong></td>
                <td><?php echo e($hariNama[(int) date('N', strtotime($r['tanggal']))]); ?></td>
                <td><?php echo e($r['keterangan']); ?></td>
                <td><span class="badge <?php echo $r['jenis'] === 'Libur Nasional' ? 'badge-danger' : 'badge-warning'; ?>"><?php echo e($r['jenis']); ?></span></td>
                <td style="white-space:nowrap;">
                    <a class="btn btn-outline" style="padding:4px 10px; font-size:12px;" href="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php?tahun=<?php echo (int) $tahun; ?>&amp;edit=<?php echo (int) $r['id']; ?>">Edit</a>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/hari_libur.php" style="display:inline;" onsubmit="return confirm('Hapus hari libur ini?');">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="aksi" value="hapus">
                        <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                        <input type="hidden" name="tahun" value="<?php echo (int) $tahun; ?>">
                        <button type="submit" class="btn btn-danger" style="padding:4px 10px; font-size:12px;">Hapus</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
