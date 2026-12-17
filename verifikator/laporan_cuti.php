<?php
/**
 * SICUPAL - verifikator/laporan_cuti.php
 * Laporan cuti dengan filter (jenis, tahun, bulan, status, PNS/PPPK, pegawai)
 * + tombol unduh PDF dan Excel yang mengikuti filter yang sedang dipilih.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));
require_once dirname(__FILE__) . '/laporan_cuti_filter.php';

$db = get_db();
$filter = laporan_ambil_filter();
$data = laporan_ambil_data($filter);
$rekap = laporan_rekap($data);
$qs = laporan_querystring($filter);

$daftarPegawai = $db->query('SELECT nip, nama FROM pegawai WHERE status_aktif = 1 ORDER BY nama ASC')->fetchAll();

$tahunIni = (int) date('Y');
$daftarTahun = array();
for ($t = $tahunIni + 1; $t >= $tahunIni - 5; $t--) {
    $daftarTahun[] = $t;
}

$pageTitle = 'Laporan Cuti';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Laporan Cuti Pegawai</h2>
    <p style="color:var(--abu-teks); font-size:13.5px; margin-top:-6px;">
        Pilih filter lalu klik <strong>Tampilkan</strong>. Tombol <strong>Cetak PDF</strong> dan
        <strong>Unduh Excel</strong> akan mengikuti filter yang sedang dipilih. Pegawai yang tidak cuti
        pada periode tersebut tetap tercantum dengan keterangan <strong>NIHIL</strong>.
        Periode dihitung berdasarkan <em>tanggal mulai cuti</em>.
    </p>

    <form method="get" action="<?php echo e(BASE_URL); ?>/verifikator/laporan_cuti.php">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Jenis Cuti</label>
                <select name="jenis">
                    <option value="">Semua Jenis</option>
                    <?php foreach (laporan_daftar_jenis_cuti() as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo $filter['jenis'] === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Tahun</label>
                <select name="tahun">
                    <option value="0" <?php echo $filter['tahun'] === 0 ? 'selected' : ''; ?>>Semua Tahun</option>
                    <?php foreach ($daftarTahun as $t): ?>
                        <option value="<?php echo $t; ?>" <?php echo $filter['tahun'] === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Bulan</label>
                <select name="bulan">
                    <option value="0">Semua Bulan</option>
                    <?php foreach (laporan_daftar_bulan() as $k => $v): ?>
                        <option value="<?php echo $k; ?>" <?php echo $filter['bulan'] === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Status</label>
                <select name="status">
                    <?php foreach (laporan_daftar_status() as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo $filter['status'] === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Kepegawaian</label>
                <select name="kepegawaian">
                    <option value="">PNS &amp; PPPK</option>
                    <option value="PNS" <?php echo $filter['kepegawaian'] === 'PNS' ? 'selected' : ''; ?>>PNS saja</option>
                    <option value="PPPK" <?php echo $filter['kepegawaian'] === 'PPPK' ? 'selected' : ''; ?>>PPPK saja</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Pegawai Tanpa Cuti</label>
                <select name="nihil">
                    <option value="1" <?php echo $filter['nihil'] ? 'selected' : ''; ?>>Tetap tampil (NIHIL)</option>
                    <option value="0" <?php echo !$filter['nihil'] ? 'selected' : ''; ?>>Sembunyikan</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Pegawai</label>
                <select name="nip">
                    <option value="">Semua Pegawai</option>
                    <?php foreach ($daftarPegawai as $p): ?>
                        <option value="<?php echo e($p['nip']); ?>" <?php echo $filter['nip'] === $p['nip'] ? 'selected' : ''; ?>><?php echo e($p['nama']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:16px;">
            <button type="submit" class="btn btn-primary">Tampilkan</button>
            <a href="<?php echo e(BASE_URL); ?>/verifikator/laporan_cuti.php" class="btn btn-outline">Reset</a>
            <span style="flex:1;"></span>
            <a href="<?php echo e(BASE_URL); ?>/verifikator/export_laporan_cuti_pdf.php?<?php echo e($qs); ?>" target="_blank" class="btn btn-primary">Cetak PDF</a>
            <a href="<?php echo e(BASE_URL); ?>/verifikator/export_laporan_cuti_excel.php?<?php echo e($qs); ?>" class="btn btn-outline">Unduh Excel</a>
        </div>
    </form>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);"><?php echo e(laporan_judul($filter)); ?></h3>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;"><?php echo e(laporan_keterangan_filter($filter, $data)); ?></p>

    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
        <div style="border:1px solid var(--abu-border); border-radius:8px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Jumlah Pengajuan</div>
            <strong style="font-size:18px; color:var(--navy);"><?php echo (int) $rekap['total_pengajuan']; ?></strong>
        </div>
        <?php if ($filter['nihil']): ?>
        <div style="border:1px solid var(--abu-border); border-radius:8px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Pegawai Nihil</div>
            <strong style="font-size:18px; color:var(--navy);"><?php echo (int) $rekap['jumlah_nihil']; ?> orang</strong>
        </div>
        <?php endif; ?>
        <div style="border:1px solid var(--abu-border); border-radius:8px; padding:8px 14px;">
            <div style="font-size:12px; color:var(--abu-teks);">Total Hari Cuti</div>
            <strong style="font-size:18px; color:var(--navy);"><?php echo (int) $rekap['total_hari']; ?> hari</strong>
        </div>
        <?php if ($filter['jenis'] === ''): ?>
            <?php foreach ($rekap['per_jenis'] as $jenis => $r): ?>
                <div style="border:1px solid var(--abu-border); border-radius:8px; padding:8px 14px;">
                    <div style="font-size:12px; color:var(--abu-teks);"><?php echo e($jenis); ?></div>
                    <strong style="font-size:14px; color:var(--navy);"><?php echo (int) $r['jumlah']; ?> pengajuan &middot; <?php echo (int) $r['hari']; ?> hari</strong>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead>
            <tr>
                <th>No</th><th>Nama / NIP</th><th>Jabatan</th><th>Kepeg.</th><th>Jenis</th>
                <th>Tanggal Cuti</th><th>Lama</th><th>No. Surat</th><th>Status</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$data): ?>
            <tr><td colspan="10" style="text-align:center; color:var(--abu-teks);">Tidak ada data untuk filter ini.</td></tr>
        <?php endif; ?>
        <?php $no = 1; foreach ($data as $row): ?>
            <?php if (!empty($row['nihil'])): ?>
            <tr>
                <td><?php echo $no++; ?></td>
                <td><?php echo e(nama_dengan_gelar($row)); ?><br><small style="color:var(--abu-teks);"><?php echo e($row['nip_pegawai']); ?></small></td>
                <td><?php echo e($row['jabatan']); ?></td>
                <td><?php echo $row['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS'; ?></td>
                <td colspan="6" style="text-align:center; font-weight:700; color:var(--abu-teks); letter-spacing:.08em;">NIHIL</td>
            </tr>
            <?php continue; endif; ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td><?php echo $no++; ?></td>
                <td><?php echo e(nama_dengan_gelar($row)); ?><br><small style="color:var(--abu-teks);"><?php echo e($row['nip_pegawai']); ?></small></td>
                <td><?php echo e($row['jabatan']); ?></td>
                <td><?php echo $row['status_kepegawaian'] === 'PPPK' ? 'PPPK' : 'PNS'; ?></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td style="white-space:nowrap;"><?php echo e(laporan_tanggal_pendek($row['tanggal_mulai'])); ?> &ndash; <?php echo e(laporan_tanggal_pendek($row['tanggal_selesai'])); ?></td>
                <td style="white-space:nowrap;"><?php echo (int) $row['lama_cuti_hari']; ?> hari</td>
                <td><?php echo $row['nomor_surat_manual'] ? e($row['nomor_surat_manual']) : '-'; ?></td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank">PDF</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>