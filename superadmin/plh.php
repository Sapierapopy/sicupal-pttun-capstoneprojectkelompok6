<?php
/**
 * SICUPAL - superadmin/plh.php
 *
 * Kelola Pelaksana Harian (PLH): saat Atasan/Kasubbag/Ketua/Sekretaris
 * berhalangan, Superadmin menunjuk pegawai lain untuk sementara mendapat
 * kewenangan yang sama.
 *
 * v2.10: PLH boleh dipilih dari SELURUH pegawai aktif (bukan hanya sesama
 * pejabat). Hak persetujuan PLH diberikan lewat tabel plh (lihat
 * punya_plh_aktif() di includes/auth.php), jadi staf yang ditunjuk otomatis
 * mendapat menu & kewenangan pejabat yang digantikan selama periode PLH.
 *
 * Perbedaan dari versi sebelumnya (revisi):
 * - Peran yang digantikan terdeteksi otomatis dari jabatan pejabat asli
 *   (Atasan/Ketua/Sekretaris).
 * - v2.15: dropdown "Pejabat yang berhalangan" juga memuat SELURUH pegawai
 *   aktif (mis. Hakim Tinggi), dikelompokkan: Pejabat/Atasan dulu, lalu
 *   pegawai lain. Kedua dropdown punya kolom pencarian.
 * - Bisa lebih dari 1 PLH aktif sekaligus untuk pejabat yang sama (mis.
 *   dalam 1 hari ada lebih dari 1 orang yang perlu menggantikan sesuai
 *   jadwal/pembagian tugas masing-masing).
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'tambah') {
        $nipAsli = isset($_POST['nip_pejabat_asli']) ? trim($_POST['nip_pejabat_asli']) : '';
        $nipPlh = isset($_POST['nip_plh']) ? trim($_POST['nip_plh']) : '';
        $tanggalMulai = isset($_POST['tanggal_mulai']) ? trim($_POST['tanggal_mulai']) : date('Y-m-d');
        $tanggalSelesai = isset($_POST['tanggal_selesai']) && $_POST['tanggal_selesai'] !== '' ? trim($_POST['tanggal_selesai']) : null;
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';

        if ($nipAsli === '' || $nipPlh === '') {
            flash_set('error', 'Pejabat asli dan PLH wajib dipilih.');
            redirect('/superadmin/plh.php');
        }
        if ($nipAsli === $nipPlh) {
            flash_set('error', 'Pejabat asli dan PLH tidak boleh orang yang sama.');
            redirect('/superadmin/plh.php');
        }

        // Peran otomatis terdeteksi dari data pejabat asli yang dipilih --
        // tidak lagi dipilih manual, supaya tidak mungkin salah pasang.
        $stmtAsli = $db->prepare('SELECT is_atasan, is_pejabat, jabatan FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtAsli->execute(array(':nip' => $nipAsli));
        $dataAsli = $stmtAsli->fetch();

        if (!$dataAsli) {
            flash_set('error', 'Pegawai yang berhalangan tidak ditemukan.');
            redirect('/superadmin/plh.php');
        }
        // v2.15: boleh pegawai mana pun (mis. Hakim Tinggi). Kalau bukan Atasan/Ketua/Sekretaris,
        // PLH berlaku untuk bawahan langsungnya (pegawai yang Atasan Langsung-nya orang ini).
        $bukanPejabat = ((int) $dataAsli['is_atasan'] !== 1 && (int) $dataAsli['is_pejabat'] !== 1);
        $jumlahBawahan = 0;
        if ($bukanPejabat) {
            $stmtBawahan = $db->prepare('SELECT COUNT(*) FROM pegawai b JOIN pegawai a ON a.id = b.atasan_id
                WHERE a.nip = :nip AND b.status_aktif = 1');
            $stmtBawahan->execute(array(':nip' => $nipAsli));
            $jumlahBawahan = (int) $stmtBawahan->fetchColumn();
            $stmtBawahan->closeCursor();
        }
        $stmtPlhCek = $db->prepare('SELECT status_aktif, is_satker_luar FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtPlhCek->execute(array(':nip' => $nipPlh));
        $dataPlhCek = $stmtPlhCek->fetch();
        $stmtPlhCek->closeCursor();
        if (!$dataPlhCek || (int) $dataPlhCek['status_aktif'] !== 1 || (int) $dataPlhCek['is_satker_luar'] === 1) {
            flash_set('error', 'PLH yang ditunjuk harus pegawai aktif PTTUN Palembang (bukan Satker Luar).');
            redirect('/superadmin/plh.php');
        }

        $jabatanLower = strtolower(trim($dataAsli['jabatan']));
        if ((int) $dataAsli['is_pejabat'] === 1 && $jabatanLower === 'ketua') {
            $peran = 'ketua';
        } elseif ((int) $dataAsli['is_pejabat'] === 1 && $jabatanLower === 'sekretaris') {
            $peran = 'sekretaris';
        } else {
            $peran = 'atasan';
        }

        $user = current_user();
        $stmt = $db->prepare('INSERT INTO plh (nip_pejabat_asli, nip_plh, peran, aktif, tanggal_mulai, tanggal_selesai, keterangan, dibuat_oleh)
            VALUES (:nip_asli, :nip_plh, :peran, 1, :mulai, :selesai, :ket, :dibuat_oleh)');
        $stmt->execute(array(
            ':nip_asli' => $nipAsli, ':nip_plh' => $nipPlh, ':peran' => $peran,
            ':mulai' => $tanggalMulai, ':selesai' => $tanggalSelesai,
            ':ket' => ($keterangan !== '' ? $keterangan : null), ':dibuat_oleh' => $user['nip'],
        ));

        // Beri tahu PLH yang ditunjuk (notifikasi aplikasi + WhatsApp).
        // Isi pesan WA diatur di Pengaturan > Nomor WhatsApp > Isi Pesan WhatsApp.
        $infoWa = '';
        $idPlhBaru = (int) $db->lastInsertId();
        if ($idPlhBaru > 0) {
            $waTerkirim = kabari_plh_ditunjuk($idPlhBaru);
            if (wa_cfg('aktif')) {
                $infoWa = $waTerkirim ? ' Pemberitahuan WhatsApp sudah dikirim ke PLH.' : ' (WhatsApp ke PLH tidak terkirim: nomor telepon PLH kosong atau WAHA gagal.)';
            }
        }

        $catatanPeran = '';
        if ($bukanPejabat) {
            $catatanPeran = $jumlahBawahan > 0
                ? ' PLH ini memproses cuti ' . $jumlahBawahan . ' bawahan langsung pejabat tersebut.'
                : ' Catatan: pegawai yang berhalangan tidak punya bawahan langsung di sistem, jadi PLH ini tidak mendapat pengajuan cuti untuk diproses. Kalau maksudnya menunjuk Plh. Ketua, pilih Ketua di kolom "Pejabat yang berhalangan".';
        }
        flash_set('success', 'PLH berhasil ditambahkan (peran terdeteksi otomatis: ' . ucfirst($peran) . ').' . $catatanPeran . $infoWa);
        redirect('/superadmin/plh.php');
    }

    if ($aksi === 'nonaktifkan') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $stmt = $db->prepare('UPDATE plh SET aktif = 0 WHERE id = :id');
        $stmt->execute(array(':id' => $id));
        flash_set('success', 'PLH berhasil dinonaktifkan.');
        redirect('/superadmin/plh.php');
    }

    redirect('/superadmin/plh.php');
}

// v2.15: seluruh pegawai aktif internal; Pejabat/Atasan ditampilkan di kelompok pertama
$daftarPejabat = $db->query("SELECT nip, nama, jabatan, is_atasan, is_pejabat FROM pegawai
    WHERE status_aktif = 1 AND is_satker_luar = 0 ORDER BY is_pejabat DESC, is_atasan DESC, nama ASC")->fetchAll();
// Calon PLH: seluruh pegawai aktif internal (pejabat maupun staf)
$daftarCalonPlh = $db->query("SELECT nip, nama, jabatan FROM pegawai
    WHERE status_aktif = 1 AND is_satker_luar = 0 ORDER BY nama ASC")->fetchAll();

$daftarPlh = $db->query("SELECT plh.*, a.nama AS nama_asli, a.jabatan AS jabatan_asli, p.nama AS nama_plh
    FROM plh
    JOIN pegawai a ON a.nip = plh.nip_pejabat_asli
    JOIN pegawai p ON p.nip = plh.nip_plh
    ORDER BY plh.aktif DESC, plh.dibuat_pada DESC")->fetchAll();

$pageTitle = 'Kelola PLH (Pelaksana Harian)';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Tunjuk PLH Baru</h2>
    <div class="sicupal-alert alert-info">
        <?php echo icon('info-circle'); ?>
        <div><strong>Contoh Plh. Ketua:</strong> Ketua berhalangan lalu digantikan Hakim Tinggi &rarr; pilih <em>Ketua</em> di kolom "Pejabat yang berhalangan" dan pilih <em>Hakim Tinggi</em> tersebut di kolom "Ditunjuk sebagai PLH".<br>Dipakai kalau Atasan/Kasubbag/Ketua/Sekretaris sedang berhalangan. <strong>PLH dapat dipilih dari seluruh pegawai aktif</strong>, pejabat maupun staf. Selama periode PLH, pegawai tersebut otomatis mendapat menu dan kewenangan menyetujui cuti milik pejabat yang digantikan. Peran yang digantikan terdeteksi otomatis dari jabatan pejabat asli. Bisa menunjuk lebih dari 1 PLH sekaligus untuk pejabat yang sama.</div>
    </div>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/plh.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="tambah">

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Pejabat yang berhalangan</label>
                <input type="text" autocomplete="off" placeholder="Ketik untuk mencari nama / jabatan..." oninput="sicupalSaringPilihan(this, 'pilih_pejabat_asli')" style="margin-bottom:6px;">
                <select name="nip_pejabat_asli" id="pilih_pejabat_asli" required>
                    <option value="">-- Pilih pejabat / pegawai --</option>
                    <?php $grupAktif = null; foreach ($daftarPejabat as $p): ?>
                        <?php $grup = ((int) $p['is_pejabat'] === 1 || (int) $p['is_atasan'] === 1) ? 'Pejabat / Atasan' : 'Pegawai lain (mis. Hakim Tinggi)'; ?>
                        <?php if ($grup !== $grupAktif): ?><?php if ($grupAktif !== null): ?></optgroup><?php endif; ?><optgroup label="<?php echo e($grup); ?>"><?php $grupAktif = $grup; endif; ?>
                        <option value="<?php echo e($p['nip']); ?>"><?php echo e($p['nama']); ?> (<?php echo e($p['jabatan']); ?>)</option>
                    <?php endforeach; ?>
                    <?php if ($grupAktif !== null): ?></optgroup><?php endif; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Ditunjuk Sebagai PLH (seluruh pegawai)</label>
                <input type="text" autocomplete="off" placeholder="Ketik untuk mencari, mis. Hakim Tinggi..." oninput="sicupalSaringPilihan(this, 'pilih_plh')" style="margin-bottom:6px;">
                <select name="nip_plh" id="pilih_plh" required>
                    <option value="">-- Pilih pegawai (ketik nama untuk mencari) --</option>
                    <?php foreach ($daftarCalonPlh as $p): ?>
                        <option value="<?php echo e($p['nip']); ?>"><?php echo e($p['nama']); ?> (<?php echo e($p['jabatan']); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Mulai</label>
                <input type="date" name="tanggal_mulai" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Selesai (kosongkan kalau belum tahu)</label>
                <input type="date" name="tanggal_selesai">
            </div>
        </div>

        <div class="form-group">
            <label>Keterangan (opsional)</label>
            <input type="text" name="keterangan" placeholder="Contoh: Atasan sedang cuti melahirkan">
        </div>

        <button type="submit" class="btn btn-primary">Tunjuk PLH</button>
    </form>
    <script>
    // Saring pilihan dropdown sesuai teks yang diketik (nama/jabatan); pilihan pertama yang cocok langsung dipilih
    function sicupalSaringPilihan(input, idSelect) {
        var q = input.value.toLowerCase().trim(), sel = document.getElementById(idSelect), pertama = null;
        for (var i = 0; i < sel.options.length; i++) {
            var o = sel.options[i];
            if (o.value === '') { continue; }
            var cocok = q === '' || o.text.toLowerCase().indexOf(q) !== -1;
            o.hidden = !cocok; o.disabled = !cocok;
            if (cocok && pertama === null) { pertama = o; }
        }
        if (q !== '' && pertama && (sel.selectedIndex <= 0 || sel.options[sel.selectedIndex].hidden)) { pertama.selected = true; }
        if (q === '') { sel.selectedIndex = sel.selectedIndex; }
    }
    </script>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Daftar PLH</h3>
    <?php if (empty($daftarPlh)): ?>
        <p style="color:var(--abu-teks);">Belum ada PLH yang pernah ditunjuk.</p>
    <?php else: ?>
    <table class="sicupal-table">
        <thead><tr><th>Peran</th><th>Pejabat Asli</th><th>PLH</th><th>Periode</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftarPlh as $row): ?>
            <?php
                $sedangBerlaku = ((int) $row['aktif'] === 1)
                    && ($row['tanggal_mulai'] <= date('Y-m-d'))
                    && (empty($row['tanggal_selesai']) || $row['tanggal_selesai'] >= date('Y-m-d'));
            ?>
            <tr<?php echo ((int) $row['aktif'] === 0) ? ' style="opacity:.5;"' : ''; ?>>
                <td><?php echo e(ucfirst($row['peran'])); ?></td>
                <td><?php echo e($row['nama_asli']); ?><br><span style="font-size:12px; color:var(--abu-teks);"><?php echo e($row['jabatan_asli']); ?></span></td>
                <td><?php echo e($row['nama_plh']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo $row['tanggal_selesai'] ? format_tanggal_indo($row['tanggal_selesai']) : 'Belum ditentukan'; ?>
                    <?php if ($row['keterangan']): ?><br><em style="font-size:12px; color:var(--abu-teks);"><?php echo e($row['keterangan']); ?></em><?php endif; ?>
                </td>
                <td>
                    <?php if ((int) $row['aktif'] === 0): ?>
                        <span class="badge badge-secondary">Dinonaktifkan</span>
                    <?php elseif ($sedangBerlaku): ?>
                        <span class="badge badge-success">Sedang Berlaku</span>
                    <?php else: ?>
                        <span class="badge badge-warning">Belum/Sudah Lewat</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ((int) $row['aktif'] === 1): ?>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/plh.php" onsubmit="return confirm('Nonaktifkan PLH ini?');" style="display:inline;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="aksi" value="nonaktifkan">
                        <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                        <button type="submit" style="background:none; border:none; padding:0; color:var(--bahaya); cursor:pointer; text-decoration:underline; font-size:13px;">Nonaktifkan</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
