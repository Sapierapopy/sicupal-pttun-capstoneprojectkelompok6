<?php
/**
 * SICUPAL - verifikator/arsip_formulir.php
 *
 * Arsip semua formulir cuti yang sudah SELESAI diproses (alur digital
 * maupun Catat Cuti Manual) + (revisi v2, poin 9) RIWAYAT CUTI PER PEGAWAI:
 * jenis cuti apa saja yang sudah diambil tiap pegawai (berapa kali & berapa
 * hari), lengkap dengan daftar riwayatnya.
 *
 * Nomor surat diisi MANUAL oleh Kepegawaian (khusus pegawai internal PTTUN;
 * pengajuan Satker Luar dikosongkan).
 *
 * v2.9: tombol HAPUS di kedua tab. Menghapus permanen 1 pengajuan beserta
 * riwayat persetujuan, link WA, dan lampirannya; sisa cuti yang terpotong
 * bisa dikembalikan; jejaknya dicatat di tabel log_hapus_cuti.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('verifikator', 'superadmin'));

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $id = isset($_POST['id_cuti']) ? (int) $_POST['id_cuti'] : 0;
    $kembali = isset($_POST['kembali']) ? (string) $_POST['kembali'] : '';
    $kembali = ($kembali !== '' && strpos($kembali, '?') === 0) ? $kembali : '';

    // ---------------------------------------------- HAPUS PENGAJUAN
    if (isset($_POST['aksi']) && $_POST['aksi'] === 'hapus') {
        $alasanHapus = isset($_POST['alasan_hapus']) ? trim($_POST['alasan_hapus']) : '';
        if ($id <= 0) {
            flash_set('error', 'Pengajuan yang akan dihapus tidak valid.');
        } elseif ($alasanHapus === '') {
            flash_set('error', 'Alasan penghapusan wajib diisi.');
        } else {
            $pelaku = current_user();
            $hasilHapus = hapus_cuti_permanen($id, $pelaku['nip'], (function_exists('mb_substr') ? mb_substr($alasanHapus, 0, 500, 'UTF-8') : substr($alasanHapus, 0, 500)), !empty($_POST['kembalikan_saldo']));
            flash_set($hasilHapus['ok'] ? 'success' : 'error', $hasilHapus['pesan']);
        }
        redirect('/verifikator/arsip_formulir.php' . $kembali);
    }

    $nomorManual = isset($_POST['nomor_surat_manual']) ? trim($_POST['nomor_surat_manual']) : '';

    // v2.19: dokumen yang sudah final & bernomor surat dikunci -- nomor tidak boleh diubah lagi
    $stmtKunci = $db->prepare('SELECT a.*, p.is_satker_luar FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai WHERE a.id_cuti = :id LIMIT 1');
    $stmtKunci->execute(array(':id' => $id));
    $rowKunci = $stmtKunci->fetch();
    if ($rowKunci && dokumen_cuti_terkunci($rowKunci)) {
        flash_set('error', 'Dokumen ini sudah terkunci (sudah bernomor surat dan selesai diproses), nomor surat tidak bisa diubah lagi.');
        redirect('/verifikator/arsip_formulir.php' . $kembali);
    }

    $stmt = $db->prepare('UPDATE ajukan_cuti SET nomor_surat_manual = :nomor
        WHERE id_cuti = :id AND nip_pegawai IN (SELECT nip FROM pegawai WHERE is_satker_luar = 0)');
    $stmt->execute(array(':nomor' => ($nomorManual !== '' ? $nomorManual : null), ':id' => $id));

    // v2.20: kalau pengajuan sudah final dan nomor surat baru saja diisi -> dokumen langsung dikunci
    $sekarangTerkunci = ($nomorManual !== '') ? kunci_dokumen_cuti($id) : false;
    flash_set('success', $nomorManual !== ''
        ? 'Nomor surat berhasil disimpan.' . ($sekarangTerkunci ? ' Dokumen formulir sudah dikunci dan tidak dapat diubah lagi.' : '')
        : 'Nomor surat dikosongkan.');
    redirect('/verifikator/arsip_formulir.php' . $kembali);
}

$jenisValid = array('Tahunan', 'Besar', 'Sakit', 'Melahirkan', 'Alasan Penting'); // v2.18: CLTN dihapus
$tab = (isset($_GET['tab']) && $_GET['tab'] === 'riwayat') ? 'riwayat' : 'formulir';
$tahunIni = (int) date('Y');
$tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : ($tab === 'riwayat' ? $tahunIni : 0);
if ($tahun !== 0 && ($tahun < 2000 || $tahun > 2100)) {
    $tahun = $tahunIni;
}
$filterJenis = (isset($_GET['jenis']) && in_array($_GET['jenis'], $jenisValid, true)) ? $_GET['jenis'] : '';
$filterNip = isset($_GET['nip']) ? preg_replace('/[^0-9A-Za-z]/', '', $_GET['nip']) : '';

$daftarPegawai = $db->query('SELECT nip, nama FROM pegawai ORDER BY nama ASC')->fetchAll();

// ======================= TAB 1: DAFTAR FORMULIR =======================
$statusFinalList = array('Disetujui', 'Tidak Disetujui', 'Ditolak Atasan', 'Ditolak Verifikasi', 'Ditangguhkan', 'Perubahan', 'Dikembalikan', 'Dibatalkan', 'Diteruskan ke Sekretaris MA', 'Selesai');
$daftar = array();
if ($tab === 'formulir') {
    $placeholders = implode(',', array_fill(0, count($statusFinalList), '?'));
    $sql = "SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.is_satker_luar FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
        WHERE a.status_persetujuan IN ($placeholders)";
    $param = $statusFinalList;
    if ($tahun > 0) { $sql .= ' AND YEAR(a.tanggal_mulai) = ?'; $param[] = $tahun; }
    if ($filterJenis !== '') { $sql .= ' AND a.jenis_cuti = ?'; $param[] = $filterJenis; }
    if ($filterNip !== '') { $sql .= ' AND a.nip_pegawai = ?'; $param[] = $filterNip; }
    $sql .= ' ORDER BY a.id_cuti DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute($param);
    $daftar = $stmt->fetchAll();
}

// ======================= TAB 2: RIWAYAT PER PEGAWAI =======================
$rekap = array();
$pegawaiRekap = array();
$riwayatPegawai = array();
if ($tab === 'riwayat') {
    $pegawaiRekap = $db->query("SELECT p.nip, p.nama, p.gelar_depan, p.gelar_belakang, p.jabatan, p.status_kepegawaian, COALESCE(mj.urutan, 50) AS urutan_jabatan
        FROM pegawai p LEFT JOIN master_jabatan mj ON mj.nama = TRIM(p.jabatan)
        WHERE p.status_aktif = 1 AND p.is_satker_luar = 0 AND p.nip REGEXP '^[0-9]+$'
        ORDER BY urutan_jabatan ASC, p.nama ASC")->fetchAll();

    $sql = "SELECT nip_pegawai, jenis_cuti, COUNT(*) AS kali, SUM(lama_cuti_hari) AS hari
        FROM ajukan_cuti WHERE status_persetujuan IN ('Disetujui', 'Selesai')";
    $param = array();
    if ($tahun > 0) { $sql .= ' AND YEAR(tanggal_mulai) = ?'; $param[] = $tahun; }
    $sql .= ' GROUP BY nip_pegawai, jenis_cuti';
    $stmt = $db->prepare($sql);
    $stmt->execute($param);
    foreach ($stmt->fetchAll() as $r) {
        $rekap[$r['nip_pegawai']][$r['jenis_cuti']] = array('kali' => (int) $r['kali'], 'hari' => (int) $r['hari']);
    }

    if ($filterNip !== '') {
        $sql = "SELECT * FROM ajukan_cuti WHERE nip_pegawai = ?";
        $param = array($filterNip);
        if ($tahun > 0) { $sql .= ' AND YEAR(tanggal_mulai) = ?'; $param[] = $tahun; }
        $sql .= ' ORDER BY tanggal_mulai DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute($param);
        $riwayatPegawai = $stmt->fetchAll();
    }
}

function url_arsip($ubah)
{
    $q = array_merge($_GET, $ubah);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null) { unset($q[$k]); }
    }
    return BASE_URL . '/verifikator/arsip_formulir.php' . ($q ? '?' . http_build_query($q) : '');
}

/** Tombol "Hapus" yang membuka jendela konfirmasi (data dibawa lewat atribut data-*). */
function tombol_hapus_cuti($row, $namaPegawai)
{
    $saldo = saldo_terpotong_cuti($row);
    return '<button type="button" class="btn btn-hapus-cuti" style="padding:6px 12px; font-size:12.5px; border:1px solid #f1b4b4; color:#b42318; background:#fff;"'
        . ' data-id="' . (int) $row['id_cuti'] . '"'
        . ' data-nama="' . e($namaPegawai) . '"'
        . ' data-jenis="' . e($row['jenis_cuti']) . '"'
        . ' data-tanggal="' . e(format_tanggal_indo($row['tanggal_mulai']) . ' s.d. ' . format_tanggal_indo($row['tanggal_selesai']) . ' (' . (int) $row['lama_cuti_hari'] . ' hari)') . '"'
        . ' data-status="' . e($row['status_persetujuan']) . '"'
        . ' data-nomor="' . e(isset($row['nomor_surat_manual']) ? (string) $row['nomor_surat_manual'] : '') . '"'
        . ' data-saldo="' . (int) $saldo['total'] . '"'
        . '>Hapus</button>';
}

$kembaliQuery = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';

$pageTitle = 'Arsip Formulir Cuti';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Arsip Formulir &amp; Riwayat Cuti</h2>
    <div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
        <?php foreach (array('formulir' => 'Daftar Formulir', 'riwayat' => 'Riwayat Cuti per Pegawai') as $k => $lbl): $aktif = ($tab === $k); ?>
            <a href="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php?tab=<?php echo e($k); ?>" style="padding:7px 16px; border-radius:999px; font-size:13px; font-weight:600; text-decoration:none; background:<?php echo $aktif ? 'var(--navy)' : 'var(--bg-app)'; ?>; color:<?php echo $aktif ? '#fff' : 'var(--abu-teks)'; ?>;"><?php echo e($lbl); ?></a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:10px; align-items:end;">
        <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
        <div class="form-group" style="margin:0;">
            <label>Tahun (tanggal mulai cuti)</label>
            <select name="tahun">
                <option value="0" <?php echo $tahun === 0 ? 'selected' : ''; ?>>Semua Tahun</option>
                <?php for ($t = $tahunIni + 1; $t >= $tahunIni - 6; $t--): ?>
                    <option value="<?php echo $t; ?>" <?php echo $tahun === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <?php if ($tab === 'formulir'): ?>
        <div class="form-group" style="margin:0;">
            <label>Jenis Cuti</label>
            <select name="jenis">
                <option value="">Semua Jenis</option>
                <?php foreach ($jenisValid as $j): ?><option value="<?php echo e($j); ?>" <?php echo $filterJenis === $j ? 'selected' : ''; ?>><?php echo e($j); ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group" style="margin:0;">
            <label>Pegawai</label>
            <select name="nip">
                <option value="">Semua Pegawai</option>
                <?php foreach ($daftarPegawai as $p): ?><option value="<?php echo e($p['nip']); ?>" <?php echo $filterNip === $p['nip'] ? 'selected' : ''; ?>><?php echo e($p['nama']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div style="display:flex; gap:6px;">
            <button type="submit" class="btn btn-primary">Tampilkan</button>
            <a href="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php?tab=<?php echo e($tab); ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>
</div>

<?php if ($tab === 'formulir'): ?>
<div class="sicupal-card">
    <div class="sicupal-alert alert-info">
        <?php echo icon('info-circle'); ?>
        <div>Daftar ini otomatis terisi begitu sebuah pengajuan selesai diproses. Kolom "Nomor Surat" diisi manual oleh Kepegawaian sesuai buku agenda (khusus pegawai internal PTTUN; pengajuan Satker Luar dikosongkan).</div>
    </div>
    <?php if (empty($daftar)): ?>
        <p style="color:var(--abu-teks);">Belum ada formulir yang selesai diproses untuk filter ini.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>ID</th><th>Pegawai</th><th>Jenis</th><th>Tanggal Cuti</th><th>Status Akhir</th><th>Lampiran</th><th>Nomor Surat</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $row): ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td>#<?php echo (int) $row['id_cuti']; ?><?php if ((int) $row['is_manual'] === 1): ?><br><span class="badge badge-secondary" style="font-size:10.5px;">Manual</span><?php endif; ?></td>
                <td><a href="<?php echo e(url_arsip(array('tab' => 'riwayat', 'nip' => $row['nip_pegawai']))); ?>" title="Lihat riwayat cuti pegawai ini"><?php echo e($row['nama_pegawai']); ?></a><br><span style="font-size:12px; color:var(--abu-teks);"><?php echo e($row['jabatan']); ?></span></td>
                <td><?php echo e($row['jenis_cuti']); ?><?php echo catatan_sakit_html($row); ?></td>
                <td style="white-space:nowrap;"><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash;<br><?php echo format_tanggal_indo($row['tanggal_selesai']); ?> (<?php echo (int) $row['lama_cuti_hari']; ?> hr)</td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td><?php echo lampiran_cuti_html($row, true); ?></td>
                <td>
                    <?php if ((int) $row['is_satker_luar'] === 1): ?>
                    <span style="color:var(--abu-teks); font-size:12.5px;">- (Satker Luar)</span>
                    <?php elseif (dokumen_cuti_terkunci($row)): ?>
                    <span style="font-size:13px;"><?php echo e($row['nomor_surat_manual']); ?></span>
                    <div style="font-size:11.5px; color:#047857; margin-top:2px;" title="Nomor surat dan isi PDF sudah dikunci, tidak bisa diubah lagi"><?php echo icon('shield-check'); ?> Terkunci<?php echo !empty($row['pdf_terkunci_pada']) ? ' &middot; ' . e(date('d/m/Y H:i', strtotime($row['pdf_terkunci_pada']))) : ''; ?></div>
                    <?php else: ?>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php" style="display:flex; gap:4px; align-items:center;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="id_cuti" value="<?php echo (int) $row['id_cuti']; ?>">
                        <input type="hidden" name="kembali" value="<?php echo e(isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''); ?>">
                        <input type="text" name="nomor_surat_manual" value="<?php echo e($row['nomor_surat_manual']); ?>" placeholder="Belum ada" style="width:170px; font-size:12px; padding:4px 6px;">
                        <button type="submit" class="btn btn-outline" style="padding:4px 10px; font-size:12px;">Simpan</button>
                    </form>
                    <?php endif; ?>
                </td>
                <td style="white-space:nowrap;"><div style="display:flex; flex-wrap:wrap; gap:4px; max-width:190px;"><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 12px; font-size:12.5px;" title="<?php echo !empty($row['dokumen_manual']) ? 'Membuka scan surat cuti fisik yang diunggah' : 'Membuka formulir PDF'; ?>">PDF</a>
                    <?php if (!empty($row['dokumen_penangguhan'])): ?><a href="<?php echo e(BASE_URL); ?>/lihat_lampiran.php?id=<?php echo (int) $row['id_cuti']; ?>&amp;berkas=dokumen_penangguhan" target="_blank" class="btn btn-outline" style="padding:6px 10px; font-size:12px; border-color:#7c3aed; color:#6d28d9;" title="Surat penangguhan cuti dari Ketua">Surat Penangguhan</a><?php endif; ?>
                    <?php echo form_unggah_dokumen_manual_html($row, '/verifikator/arsip_formulir.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')); ?>
                    <?php echo tombol_hapus_cuti($row, $row['nama_pegawai']); ?></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php else: ?>

<?php if ($filterNip !== ''): ?>
<?php $pg = ambil_pegawai_by_nip($filterNip); ?>
<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Riwayat Cuti: <?php echo e($pg ? nama_dengan_gelar($pg) : $filterNip); ?></h3>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;"><?php echo $pg ? e($pg['jabatan']) . ' &middot; Masa kerja ' . e(masa_kerja_info($pg)['teks']) : ''; ?> &middot; <?php echo $tahun > 0 ? 'Tahun ' . $tahun : 'Semua tahun'; ?></p>
    <?php if (empty($riwayatPegawai)): ?>
        <p style="color:var(--abu-teks);"><strong>Nihil</strong> &mdash; belum ada pengajuan cuti pada periode ini.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>No</th><th>Jenis Cuti</th><th>Tanggal</th><th>Lama</th><th>Alasan</th><th>No. Surat</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php $no = 1; foreach ($riwayatPegawai as $r): $b = status_badge_info($r['status_persetujuan']); ?>
            <tr>
                <td><?php echo $no++; ?></td>
                <td><strong><?php echo e($r['jenis_cuti']); ?></strong><?php echo catatan_sakit_html($r); ?></td>
                <td style="white-space:nowrap;"><?php echo format_tanggal_indo($r['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($r['tanggal_selesai']); ?></td>
                <td><?php echo (int) $r['lama_cuti_hari']; ?> hari</td>
                <td style="max-width:240px;"><?php echo e($r['alasan_cuti']); ?></td>
                <td><?php echo $r['nomor_surat_manual'] ? e($r['nomor_surat_manual']) : '-'; ?></td>
                <td><span class="badge <?php echo e($b['class']); ?>"><?php echo e($b['label']); ?></span></td>
                <td style="white-space:nowrap;"><div style="display:flex; flex-wrap:wrap; gap:4px; max-width:190px;"><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $r['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 12px; font-size:12.5px;">PDF</a>
                    <?php if (!empty($r['dokumen_penangguhan'])): ?><a href="<?php echo e(BASE_URL); ?>/lihat_lampiran.php?id=<?php echo (int) $r['id_cuti']; ?>&amp;berkas=dokumen_penangguhan" target="_blank" class="btn btn-outline" style="padding:6px 10px; font-size:12px; border-color:#7c3aed; color:#6d28d9;" title="Surat penangguhan cuti dari Ketua">Surat Penangguhan</a><?php endif; ?>
                    <?php echo form_unggah_dokumen_manual_html($r, '/verifikator/arsip_formulir.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')); ?>
                    <?php echo tombol_hapus_cuti($r, $pg ? nama_dengan_gelar($pg) : $filterNip); ?></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Rekap Jenis Cuti yang Diambil per Pegawai &mdash; <?php echo $tahun > 0 ? 'Tahun ' . $tahun : 'Semua Tahun'; ?></h3>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;">Hanya cuti yang <strong>disetujui</strong>. Format sel: jumlah pengajuan &times; / total hari. Klik nama pegawai untuk melihat riwayat lengkapnya.</p>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th>No</th><th>Nama</th><th>Jabatan</th>
            <?php foreach ($jenisValid as $j): ?><th style="text-align:center;"><?php echo e($j === 'Alasan Penting' ? 'Alasan Penting' : $j); ?></th><?php endforeach; ?>
            <th style="text-align:center;">Total Hari</th></tr></thead>
        <tbody>
        <?php $no = 1; foreach ($pegawaiRekap as $p): ?>
            <?php
                $baris = isset($rekap[$p['nip']]) ? $rekap[$p['nip']] : array();
                $totalHari = 0;
                foreach ($baris as $x) { $totalHari += $x['hari']; }
            ?>
            <tr<?php echo $filterNip === $p['nip'] ? ' style="background:var(--biru-pastel-bg);"' : ''; ?>>
                <td><?php echo $no++; ?></td>
                <td><a href="<?php echo e(url_arsip(array('nip' => $p['nip']))); ?>"><?php echo e(nama_dengan_gelar($p)); ?></a><?php echo $p['status_kepegawaian'] === 'PPPK' ? ' <span class="badge badge-purple" style="font-size:10.5px;">PPPK</span>' : ''; ?></td>
                <td style="font-size:12.5px;"><?php echo e($p['jabatan']); ?></td>
                <?php foreach ($jenisValid as $j): ?>
                    <td style="text-align:center; white-space:nowrap;"><?php echo isset($baris[$j]) ? (int) $baris[$j]['kali'] . '&times; / ' . (int) $baris[$j]['hari'] . ' hr' : '<span style="color:var(--abu-teks-terang);">-</span>'; ?></td>
                <?php endforeach; ?>
                <td style="text-align:center;"><?php echo $totalHari > 0 ? '<strong>' . (int) $totalHari . ' hr</strong>' : '<em style="color:var(--abu-teks);">Nihil</em>'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<!-- Jendela konfirmasi hapus pengajuan -->
<div id="modal-hapus-cuti" style="display:none; position:fixed; inset:0; background:rgba(13,39,87,.45); z-index:1000; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:14px; max-width:480px; width:100%; padding:22px 24px; box-shadow:0 20px 50px rgba(0,0,0,.25);">
        <h3 style="margin:0 0 6px 0; color:#b42318;">Hapus Pengajuan Cuti?</h3>
        <p style="margin:0 0 12px 0; font-size:13px; color:var(--abu-teks);">Data dihapus <strong>permanen</strong> dan tidak bisa dikembalikan, termasuk riwayat persetujuan dan lampirannya.</p>
        <table style="width:100%; font-size:13px; margin-bottom:12px; border-collapse:collapse;">
            <tr><td style="padding:3px 0; color:var(--abu-teks); width:110px;">Pegawai</td><td id="hc-nama" style="font-weight:600;"></td></tr>
            <tr><td style="padding:3px 0; color:var(--abu-teks);">Jenis cuti</td><td id="hc-jenis"></td></tr>
            <tr><td style="padding:3px 0; color:var(--abu-teks);">Tanggal</td><td id="hc-tanggal"></td></tr>
            <tr><td style="padding:3px 0; color:var(--abu-teks);">Status</td><td id="hc-status"></td></tr>
            <tr id="hc-baris-nomor"><td style="padding:3px 0; color:var(--abu-teks);">No. surat</td><td id="hc-nomor"></td></tr>
        </table>
        <form method="post" action="<?php echo e(BASE_URL); ?>/verifikator/arsip_formulir.php" style="margin:0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id_cuti" id="hc-id" value="">
            <input type="hidden" name="kembali" value="<?php echo e($kembaliQuery); ?>">
            <label id="hc-saldo-wrap" style="display:flex; gap:8px; align-items:flex-start; background:#eef6ff; border-radius:8px; padding:8px 10px; font-size:13px; margin-bottom:10px; cursor:pointer;">
                <input type="checkbox" name="kembalikan_saldo" value="1" checked style="margin-top:3px;">
                <span>Kembalikan sisa cuti pegawai yang terpotong oleh pengajuan ini (<strong id="hc-saldo"></strong> hari)</span>
            </label>
            <div class="form-group" style="margin-bottom:12px;">
                <label for="hc-alasan">Alasan penghapusan <span style="color:#b42318;">*</span></label>
                <textarea name="alasan_hapus" id="hc-alasan" rows="2" required maxlength="500" placeholder="Contoh: data uji coba / pengajuan ganda" style="width:100%;"></textarea>
            </div>
            <div style="display:flex; gap:8px; justify-content:flex-end;">
                <button type="button" class="btn btn-outline" id="hc-batal">Batal</button>
                <button type="submit" class="btn" style="background:#b42318; color:#fff; border:none;">Hapus Permanen</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('modal-hapus-cuti');
    function isi(id, teks) { document.getElementById(id).textContent = teks; }
    function tutup() { modal.style.display = 'none'; }
    var tombol = document.querySelectorAll('.btn-hapus-cuti');
    for (var i = 0; i < tombol.length; i++) {
        tombol[i].addEventListener('click', function () {
            var d = this.dataset;
            document.getElementById('hc-id').value = d.id;
            isi('hc-nama', d.nama + '  (#' + d.id + ')');
            isi('hc-jenis', 'Cuti ' + d.jenis);
            isi('hc-tanggal', d.tanggal);
            isi('hc-status', d.status);
            isi('hc-nomor', d.nomor);
            document.getElementById('hc-baris-nomor').style.display = d.nomor ? '' : 'none';
            var saldo = parseInt(d.saldo, 10) || 0;
            isi('hc-saldo', saldo);
            document.getElementById('hc-saldo-wrap').style.display = saldo > 0 ? 'flex' : 'none';
            document.getElementById('hc-alasan').value = '';
            modal.style.display = 'flex';
            document.getElementById('hc-alasan').focus();
        });
    }
    document.getElementById('hc-batal').addEventListener('click', tutup);
    modal.addEventListener('click', function (ev) { if (ev.target === modal) { tutup(); } });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { tutup(); } });
})();
</script>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
