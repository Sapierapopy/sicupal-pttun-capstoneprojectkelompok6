<?php
/**
 * SICUPAL - superadmin/pegawai.php
 *
 * Data Pegawai -- revisi v2:
 * - diurutkan & dikelompokkan BERDASARKAN JABATAN (urutan dari Master Jabatan,
 *   bisa diatur di Pengaturan) -- poin 6
 * - kolom masa kerja & jenis kelamin -- poin 7, 10
 * - tab Satker Luar & Nonaktif -- poin 16, poin 1
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$pageTitle = 'Data Pegawai';
$db = get_db();

$semua = $db->query('SELECT p.*, COALESCE(mj.urutan, 50) AS urutan_jabatan
    FROM pegawai p
    LEFT JOIN master_jabatan mj ON mj.nama = TRIM(p.jabatan)
    ORDER BY urutan_jabatan ASC, TRIM(p.jabatan) ASC, p.nama ASC')->fetchAll();

// v2.10: data untuk tombol Hapus -- siapa yang TIDAK boleh dihapus (masih jadi
// atasan pegawai lain / pernah memproses cuti pegawai lain) dan jumlah cutinya.
$jmlBawahan = array();
foreach ($db->query('SELECT atasan_id, COUNT(*) AS jml FROM pegawai WHERE atasan_id IS NOT NULL GROUP BY atasan_id')->fetchAll() as $r) {
    $jmlBawahan[(int) $r['atasan_id']] = (int) $r['jml'];
}
$jmlMemproses = array();
foreach (array('nip_atasan_langsung', 'nip_ketua', 'nip_verifikator') as $kolomProses) {
    foreach ($db->query("SELECT $kolomProses AS nip, COUNT(*) AS jml FROM ajukan_cuti
        WHERE $kolomProses IS NOT NULL AND $kolomProses <> nip_pegawai GROUP BY $kolomProses")->fetchAll() as $r) {
        $jmlMemproses[$r['nip']] = (isset($jmlMemproses[$r['nip']]) ? $jmlMemproses[$r['nip']] : 0) + (int) $r['jml'];
    }
}
$jmlCutiMilik = array();
foreach ($db->query('SELECT nip_pegawai, COUNT(*) AS jml FROM ajukan_cuti GROUP BY nip_pegawai')->fetchAll() as $r) {
    $jmlCutiMilik[$r['nip_pegawai']] = (int) $r['jml'];
}
$jmlSuperadmin = 0;
foreach ($semua as $r) {
    if ((int) $r['is_admin'] === 1) { $jmlSuperadmin++; }
}
$userLogin = current_user();

/** Alasan pegawai tidak boleh dihapus ('' = boleh). Pemeriksaan final tetap di server. */
function alasan_tidak_bisa_hapus($row, $jmlBawahan, $jmlMemproses, $jmlSuperadmin, $nipLogin)
{
    if ($row['nip'] === $nipLogin) { return 'Akun Anda sendiri'; }
    if ((int) $row['is_admin'] === 1 && $jmlSuperadmin <= 1) { return 'Superadmin terakhir'; }
    if (!empty($jmlBawahan[(int) $row['id']])) { return 'Masih menjadi atasan ' . $jmlBawahan[(int) $row['id']] . ' pegawai. Ganti dulu atasan mereka.'; }
    if (!empty($jmlMemproses[$row['nip']])) { return 'Pernah memproses ' . $jmlMemproses[$row['nip']] . ' cuti pegawai lain. Gunakan Nonaktifkan.'; }
    return '';
}

$tab = isset($_GET['status']) ? $_GET['status'] : 'semua';
if ($tab === 'asn') {
    $tab = 'pns'; // tautan lama (sebelum istilah ASN diganti PNS)
}
if (!in_array($tab, array('semua', 'pns', 'pppk', 'satker', 'nonaktif'), true)) {
    $tab = 'semua';
}
$filterJabatan = isset($_GET['jabatan']) ? trim($_GET['jabatan']) : '';
$filterUnit = isset($_GET['unit']) ? trim($_GET['unit']) : '';
$cari = isset($_GET['q']) ? trim($_GET['q']) : '';
$kelompok = isset($_GET['kelompok_kirim']) ? isset($_GET['kelompok']) : true;

$jumlah = array('semua' => 0, 'pns' => 0, 'pppk' => 0, 'satker' => 0, 'nonaktif' => 0);
$daftar = array();
foreach ($semua as $r) {
    $aktif = (int) $r['status_aktif'] === 1;
    $satker = (int) $r['is_satker_luar'] === 1;
    $pppk = $r['status_kepegawaian'] === 'PPPK';
    if (!$aktif) {
        $jumlah['nonaktif']++;
    } elseif ($satker) {
        $jumlah['satker']++;
    } else {
        $jumlah['semua']++;
        $jumlah[$pppk ? 'pppk' : 'pns']++;
    }

    if ($tab === 'nonaktif' && $aktif) { continue; }
    if ($tab !== 'nonaktif' && !$aktif) { continue; }
    if ($tab === 'satker' && !$satker) { continue; }
    if (in_array($tab, array('semua', 'pns', 'pppk'), true) && $satker) { continue; }
    if ($tab === 'pns' && $pppk) { continue; }
    if ($tab === 'pppk' && !$pppk) { continue; }
    if ($filterJabatan !== '' && strcasecmp(trim($r['jabatan']), $filterJabatan) !== 0) { continue; }
    if ($filterUnit !== '' && strcasecmp(trim($r['unit_kerja']), $filterUnit) !== 0) { continue; }
    if ($cari !== '' && stripos($r['nama'] . ' ' . $r['nip'] . ' ' . $r['no_telepon'], $cari) === false) { continue; }
    $daftar[] = $r;
}

$daftarJabatan = daftar_master_jabatan();
$daftarUnit = daftar_master_unit_kerja();

function url_tab_pegawai($tab)
{
    $q = $_GET;
    $q['status'] = $tab;
    return BASE_URL . '/superadmin/pegawai.php?' . http_build_query($q);
}

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
        <h2 style="margin:0; color:var(--navy);">Data Pegawai</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php" class="btn btn-outline">Kelola Akun &amp; Password</a>
            <a href="<?php echo e(BASE_URL); ?>/superadmin/tambah_pegawai.php" class="btn btn-primary">+ Tambah Pegawai</a>
        </div>
    </div>

    <div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
        <?php
        $labelTab = array('semua' => 'Semua Pegawai', 'pns' => 'PNS', 'pppk' => 'PPPK', 'satker' => 'Satker Luar', 'nonaktif' => 'Nonaktif');
        foreach ($labelTab as $k => $lbl):
            $aktifTab = ($tab === $k);
        ?>
        <a href="<?php echo e(url_tab_pegawai($k)); ?>" style="padding:6px 14px; border-radius:999px; font-size:13px; font-weight:600; text-decoration:none; background:<?php echo $aktifTab ? 'var(--navy)' : 'var(--bg-app)'; ?>; color:<?php echo $aktifTab ? '#fff' : 'var(--abu-teks)'; ?>;"><?php echo e($lbl); ?> (<?php echo (int) $jumlah[$k]; ?>)</a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:10px; align-items:end; margin-bottom:16px;">
        <input type="hidden" name="status" value="<?php echo e($tab); ?>">
        <div class="form-group" style="margin:0;">
            <label>Jabatan</label>
            <select name="jabatan">
                <option value="">Semua Jabatan</option>
                <?php foreach ($daftarJabatan as $j): ?>
                    <option value="<?php echo e($j['nama']); ?>" <?php echo strcasecmp($filterJabatan, $j['nama']) === 0 ? 'selected' : ''; ?>><?php echo e($j['nama']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Unit Kerja</label>
            <select name="unit">
                <option value="">Semua Unit Kerja</option>
                <?php foreach ($daftarUnit as $u): ?>
                    <option value="<?php echo e($u['nama']); ?>" <?php echo strcasecmp($filterUnit, $u['nama']) === 0 ? 'selected' : ''; ?>><?php echo e($u['nama']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Cari Nama / NIP</label>
            <input type="text" name="q" value="<?php echo e($cari); ?>" placeholder="Ketik nama, NIP, atau no. telepon">
        </div>
        <div class="form-group" style="margin:0;">
            <label style="display:flex; align-items:center; gap:8px; font-weight:500;"><input type="checkbox" name="kelompok" value="1" <?php echo $kelompok ? 'checked' : ''; ?> style="width:auto;"> Kelompokkan per jabatan</label>
            <input type="hidden" name="kelompok_kirim" value="1">
            <div style="display:flex; gap:6px;">
                <button type="submit" class="btn btn-primary" style="padding:8px 14px;">Tampilkan</button>
                <a href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php?status=<?php echo e($tab); ?>" class="btn btn-outline" style="padding:8px 14px;">Reset</a>
            </div>
        </div>
    </form>

    <p style="color:var(--abu-teks); font-size:13px; margin:0 0 10px 0;">Menampilkan <strong><?php echo count($daftar); ?></strong> pegawai, diurutkan berdasarkan jabatan (urutan jabatan bisa diatur di Pengaturan &rsaquo; Master Jabatan). <span style="white-space:nowrap;">* = masa kerja perkiraan dari NIP</span></p>

    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>No</th><th>Nama / NIP</th><th>Jabatan</th><th>Unit Kerja</th><th>No. Telepon / WA</th><th>JK</th><th>Masa Kerja</th><th>Kepeg.</th><th>Peran</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($daftar)): ?>
            <tr><td colspan="11" style="text-align:center; color:var(--abu-teks);">Tidak ada pegawai pada filter ini.</td></tr>
        <?php endif; ?>
        <?php $no = 1; $jabatanSebelumnya = null; foreach ($daftar as $row): ?>
            <?php
                $aktif = (int) $row['status_aktif'] === 1;
                $isPppkRow = $row['status_kepegawaian'] === 'PPPK';
                $isSatkerRow = (int) $row['is_satker_luar'] === 1;
                $jabatanLower = strtolower(trim($row['jabatan']));
                $isSekretarisRow = !$isSatkerRow && ((int) $row['is_pejabat'] === 1) && (strpos($jabatanLower, 'sekretaris') === 0);
                $isKetuaRow = !$isSatkerRow && ((int) $row['is_pejabat'] === 1) && (strpos($jabatanLower, 'ketua') === 0);
                $jk = jenis_kelamin_pegawai($row);
                $jabatanIni = trim($row['jabatan']);
            ?>
            <?php if ($kelompok && strcasecmp((string) $jabatanSebelumnya, $jabatanIni) !== 0): ?>
            <tr><td colspan="11" style="background:var(--bg-app); font-weight:700; color:var(--navy); font-size:13px;"><?php echo e($jabatanIni !== '' ? $jabatanIni : '(Jabatan belum diisi)'); ?></td></tr>
            <?php $jabatanSebelumnya = $jabatanIni; endif; ?>
            <tr<?php echo $aktif ? '' : ' style="opacity:.6;"'; ?>>
                <td><?php echo $no++; ?></td>
                <td><strong><?php echo e(nama_dengan_gelar($row)); ?></strong><br><small style="color:var(--abu-teks);"><?php echo e($row['nip']); ?></small></td>
                <td><?php echo e($row['jabatan']); ?></td>
                <td><?php echo e($row['unit_kerja']); ?></td>
                <td style="white-space:nowrap;">
                    <?php if (!empty($row['no_telepon'])): ?>
                        <?php $waNomor = preg_replace('/\D/', '', $row['no_telepon']); if (strpos($waNomor, '0') === 0) { $waNomor = '62' . substr($waNomor, 1); } ?>
                        <a href="https://wa.me/<?php echo e($waNomor); ?>" target="_blank" rel="noopener" title="Buka WhatsApp"><?php echo e($row['no_telepon']); ?></a>
                    <?php else: ?>
                        <span style="color:var(--abu-teks);">-</span>
                    <?php endif; ?>
                </td>
                <td title="<?php echo e(label_jenis_kelamin($jk)); ?>"><?php echo $jk ? e($jk) : '-'; ?></td>
                <td style="white-space:nowrap;"><?php echo e(masa_kerja_singkat($row)); ?></td>
                <td><span class="badge <?php echo $isSatkerRow ? 'badge-warning' : ($isPppkRow ? 'badge-purple' : 'badge-secondary'); ?>"><?php echo $isSatkerRow ? 'Satker Luar' : ($isPppkRow ? 'PPPK' : 'PNS'); ?></span></td>
                <td>
                    <?php if ($isKetuaRow): ?><span class="badge badge-navy">Ketua</span><?php endif; ?>
                    <?php if ($isSekretarisRow): ?><span class="badge badge-navy">Sekretaris</span><?php endif; ?>
                    <?php if ((int) $row['is_atasan'] === 1): ?><span class="badge badge-info">Atasan</span><?php endif; ?>
                    <?php if ((int) $row['is_verifikator'] === 1): ?><span class="badge badge-warning">Verifikator</span><?php endif; ?>
                    <?php if ((int) $row['is_admin'] === 1): ?><span class="badge badge-danger">Superadmin</span><?php endif; ?>
                </td>
                <td><span class="badge <?php echo $aktif ? 'badge-success' : 'badge-secondary'; ?>"><?php echo $aktif ? 'Aktif' : 'Nonaktif'; ?></span></td>
                <td style="white-space:nowrap;">
                    <a href="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php?id=<?php echo (int) $row['id']; ?>">Edit</a>
                    &middot;
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/toggle_status_pegawai.php" style="display:inline;" onsubmit="return confirm(this.getAttribute('data-konfirmasi'));" data-konfirmasi="<?php echo e(($aktif ? 'Nonaktifkan' : 'Aktifkan kembali') . ' akun ' . $row['nama'] . '?'); ?>">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                        <input type="hidden" name="aksi_status" value="<?php echo $aktif ? 'nonaktifkan' : 'aktifkan'; ?>">
                        <input type="hidden" name="kembali" value="<?php echo e($tab); ?>">
                        <button type="submit" style="background:none; border:none; padding:0; color:<?php echo $aktif ? 'var(--bahaya)' : 'var(--sukses)'; ?>; cursor:pointer; font-size:14px; text-decoration:underline;"><?php echo $aktif ? 'Nonaktifkan' : 'Aktifkan'; ?></button>
                    </form>
                    &middot;
                    <?php $alasanBlok = alasan_tidak_bisa_hapus($row, $jmlBawahan, $jmlMemproses, $jmlSuperadmin, $userLogin['nip']); ?>
                    <?php if ($alasanBlok === ''): ?>
                    <button type="button" class="btn-hapus-pegawai" style="background:none; border:none; padding:0; color:#b42318; cursor:pointer; font-size:14px; text-decoration:underline; font-weight:600;"
                        data-id="<?php echo (int) $row['id']; ?>" data-nama="<?php echo e($row['nama']); ?>" data-nip="<?php echo e($row['nip']); ?>"
                        data-jabatan="<?php echo e($row['jabatan']); ?>" data-cuti="<?php echo isset($jmlCutiMilik[$row['nip']]) ? (int) $jmlCutiMilik[$row['nip']] : 0; ?>">Hapus</button>
                    <?php else: ?>
                    <span title="Tidak bisa dihapus: <?php echo e($alasanBlok); ?>" style="color:var(--abu-teks-terang, #9aa3b2); font-size:14px; cursor:help; text-decoration:underline dotted;">Hapus</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Jendela konfirmasi hapus pegawai (v2.10) -->
<div id="modal-hapus-pegawai" style="display:none; position:fixed; inset:0; background:rgba(13,39,87,.45); z-index:1000; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:14px; max-width:500px; width:100%; padding:22px 24px; box-shadow:0 20px 50px rgba(0,0,0,.25);">
        <h3 style="margin:0 0 6px 0; color:#b42318;">Hapus Pegawai Permanen?</h3>
        <p style="margin:0 0 12px 0; font-size:13px; color:var(--abu-teks);">Untuk akun uji coba atau data yang salah input. Pegawai yang <strong>pensiun/mutasi</strong> sebaiknya <strong>dinonaktifkan</strong> saja supaya riwayat cutinya tetap tersimpan.</p>
        <table style="width:100%; font-size:13px; margin-bottom:10px; border-collapse:collapse;">
            <tr><td style="padding:3px 0; color:var(--abu-teks); width:110px;">Nama</td><td id="hp-nama" style="font-weight:600;"></td></tr>
            <tr><td style="padding:3px 0; color:var(--abu-teks);">NIP</td><td id="hp-nip"></td></tr>
            <tr><td style="padding:3px 0; color:var(--abu-teks);">Jabatan</td><td id="hp-jabatan"></td></tr>
        </table>
        <div style="background:#fdecec; color:#8a1c12; border-radius:8px; padding:8px 12px; font-size:13px; margin-bottom:12px;">
            Ikut terhapus: akun &amp; password, <strong id="hp-cuti"></strong>, sisa cuti, penunjukan PLH, notifikasi, foto profil, dan tanda tangan.
        </div>
        <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/hapus_pegawai.php" style="margin:0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="id" id="hp-id" value="">
            <input type="hidden" name="kembali" value="<?php echo e($tab); ?>">
            <div class="form-group" style="margin-bottom:10px;">
                <label for="hp-alasan">Alasan penghapusan <span style="color:#b42318;">*</span></label>
                <textarea name="alasan_hapus" id="hp-alasan" rows="2" required maxlength="500" placeholder="Contoh: akun uji coba sebelum launching" style="width:100%;"></textarea>
            </div>
            <label style="display:flex; gap:8px; align-items:flex-start; font-size:13px; margin-bottom:14px; cursor:pointer;">
                <input type="checkbox" name="paham" value="1" required style="margin-top:3px; width:auto;">
                <span>Saya mengerti data ini dihapus permanen dan tidak bisa dikembalikan.</span>
            </label>
            <div style="display:flex; gap:8px; justify-content:flex-end;">
                <button type="button" class="btn btn-outline" id="hp-batal">Batal</button>
                <button type="submit" class="btn" style="background:#b42318; color:#fff; border:none;">Hapus Permanen</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('modal-hapus-pegawai');
    if (!modal) { return; }
    function isi(id, teks) { document.getElementById(id).textContent = teks; }
    function tutup() { modal.style.display = 'none'; }
    var tombol = document.querySelectorAll('.btn-hapus-pegawai');
    for (var i = 0; i < tombol.length; i++) {
        tombol[i].addEventListener('click', function () {
            var d = this.dataset;
            document.getElementById('hp-id').value = d.id;
            isi('hp-nama', d.nama);
            isi('hp-nip', d.nip);
            isi('hp-jabatan', d.jabatan);
            var jml = parseInt(d.cuti, 10) || 0;
            isi('hp-cuti', jml > 0 ? jml + ' data cuti miliknya' : 'data cuti (tidak ada)');
            document.getElementById('hp-alasan').value = '';
            modal.querySelector('input[name=paham]').checked = false;
            modal.style.display = 'flex';
            document.getElementById('hp-alasan').focus();
        });
    }
    document.getElementById('hp-batal').addEventListener('click', tutup);
    modal.addEventListener('click', function (ev) { if (ev.target === modal) { tutup(); } });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { tutup(); } });
})();
</script>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
