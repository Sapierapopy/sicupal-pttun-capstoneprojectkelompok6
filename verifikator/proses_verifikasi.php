<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('verifikator', 'superadmin'));

$user = current_user();
$db = get_db();

// ============================================================
// POST: eksekusi keputusan verifikasi
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $id = isset($_POST['id_cuti']) ? (int) $_POST['id_cuti'] : 0;
    $keputusan = isset($_POST['keputusan']) ? $_POST['keputusan'] : '';
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
    $nomorSurat = isset($_POST['nomor_surat']) ? trim($_POST['nomor_surat']) : '';

    // Logika keputusan ada di includes/aksi_cuti.php (dipakai juga oleh link WA tanpa login)
    $hasil = aksi_verifikasi($id, $user['nip'], $keputusan, $catatan, $nomorSurat);
    flash_set($hasil['ok'] ? 'success' : 'error', $hasil['pesan']);
    if (!$hasil['ok'] && $catatan === '' && in_array($keputusan, array('perubahan', 'tolak'), true)) {
        redirect('/verifikator/proses_verifikasi.php?id=' . $id);
    }
    redirect($keputusan === 'simpan_nomor' ? '/verifikator/proses_verifikasi.php?id=' . $id : '/verifikator/daftar_pengajuan.php');
}

// ============================================================
// GET: tampilkan form keputusan
// ============================================================
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $db->prepare("SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja, p.is_verifikator AS pemohon_is_verifikator, p.is_satker_luar
    FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.id_cuti = :id LIMIT 1");
$stmt->execute(array(':id' => $id));
$cuti = $stmt->fetch();

$bolehRole = ($cuti && (int) $cuti['is_satker_luar'] === 1) ? has_role('superadmin') : has_role('verifikator');
if (!$cuti || !$bolehRole || !verifikasi_boleh_proses_status($cuti) || !verifikator_boleh_proses($cuti, $user['nip'], (int) $cuti['pemohon_is_verifikator'] === 1)) {
    flash_set('error', 'Pengajuan tidak ditemukan atau tidak bisa diproses.');
    redirect('/verifikator/daftar_pengajuan.php');
}

$pageTitle = 'Proses Verifikasi Cuti';
$pemohonView = ambil_pegawai_by_nip($cuti['nip_pegawai']);
$isPppkPemohonView = $pemohonView && $pemohonView['status_kepegawaian'] === 'PPPK';
$sisaCutiPemohon = get_sisa_cuti($cuti['nip_pegawai']);
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);"><?php echo e($cuti['nama_pegawai']); ?></h2>
    <p style="color:var(--abu-teks); margin-top:-10px;"><?php echo e($cuti['jabatan']); ?> &middot; <?php echo e($cuti['unit_kerja']); ?> &middot; Masa kerja <?php echo e(masa_kerja_info($pemohonView)['teks']); ?> &middot; <?php echo $pemohonView && (int) $pemohonView['is_satker_luar'] === 1 ? 'Satker Luar' : ($isPppkPemohonView ? 'PPPK' : 'PNS'); ?></p>

    <div class="sicupal-alert alert-info">
        <?php echo icon('check-circle'); ?>
        <div>
            <strong>Sisa Cuti Saat Ini:</strong>
            <?php if ($sisaCutiPemohon): ?>
                Tahunan tersedia <?php echo (int) $sisaCutiPemohon['sisa_tahunan_tersedia']; ?> hari
                (jatah tahun ini <?php echo (int) $sisaCutiPemohon['sisa_tahun_ini']; ?> hari<?php if ((int) $sisaCutiPemohon['sisa_bawaan'] > 0): ?> + bawaan tahun sebelumnya <?php echo (int) $sisaCutiPemohon['sisa_bawaan']; ?> hari<?php endif; ?>)
                &middot; Sakit <?php echo (int) $sisaCutiPemohon['sisa_cuti_sakit']; ?> hari
                <?php if (!empty($sisaCutiPemohon['is_pppk'])): ?>
                    <br><span style="font-size:12.5px;">PPPK<?php if ($sisaCutiPemohon['masa_kerja_tahun'] !== null): ?> &middot; masa kerja <?php echo (int) $sisaCutiPemohon['masa_kerja_tahun']; ?> tahun<?php endif; ?>. Hak cuti tahunan PPPK mengikuti SK Sekma 212/2024.</span>
                    <?php if (!empty($sisaCutiPemohon['catatan_sisa'])): ?>
                        <br><span style="font-size:12.5px; color:var(--bahaya);"><?php echo e($sisaCutiPemohon['catatan_sisa']); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            <?php else: ?>
                <span style="color:var(--bahaya);">Data sisa cuti belum tercatat di sistem — koordinasikan dengan Superadmin sebelum menerima pengajuan ini.</span>
            <?php endif; ?>
        </div>
    </div>

    <table class="sicupal-table">
        <tr><td style="width:200px; color:var(--abu-teks);">Jenis Cuti</td><td><?php echo e($cuti['jenis_cuti']); ?><?php echo catatan_sakit_html($cuti); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Tanggal</td><td><?php echo format_tanggal_indo($cuti['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($cuti['tanggal_selesai']); ?> (<?php echo (int) $cuti['lama_cuti_hari']; ?> hari)</td></tr>
        <tr><td style="color:var(--abu-teks);">Alasan</td><td><?php echo nl2br(e($cuti['alasan_cuti'])); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Alamat Selama Cuti</td><td><?php echo e($cuti['alamat_cuti']); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Lampiran</td><td><?php echo lampiran_cuti_html($cuti); ?></td></tr>
    </table>
</div>

<div class="sicupal-card">
    <a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $cuti['id_cuti']; ?>" target="_blank" class="btn btn-outline">Lihat Draft Formulir PDF (sejauh ini)</a>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Keputusan Verifikasi</h3>
    <form method="post" action="<?php echo e(BASE_URL); ?>/verifikator/proses_verifikasi.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="id_cuti" value="<?php echo (int) $cuti['id_cuti']; ?>">
        <div class="form-group">
            <label>Nomor Surat</label>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="text" name="nomor_surat" value="<?php echo e($cuti['nomor_surat_manual']); ?>" placeholder="contoh: 123/KPTTUN.W5-TUN/KP5.3/XI/2026" style="flex:1; min-width:240px;">
                <button type="submit" name="keputusan" value="simpan_nomor" class="btn btn-outline" formnovalidate>Simpan Nomor Surat</button>
            </div>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Diisi manual sesuai buku agenda Kepegawaian. Ikut tersimpan saat klik "Terima &amp; Teruskan". Masih bisa diisi/dikoreksi nanti di Arsip Formulir.</p>
        </div>
        <div class="form-group">
            <label>Catatan (wajib diisi kecuali memilih Terima & Teruskan)</label>
            <textarea name="catatan" rows="3" placeholder="Catatan pemeriksaan kelengkapan administratif"></textarea>
        </div>
        <button type="submit" name="keputusan" value="terima" class="btn btn-success">Terima &amp; Teruskan</button>
        <button type="submit" name="keputusan" value="perubahan" class="btn btn-outline" style="border-color:var(--peringatan); color:var(--peringatan);">Permohonan Dikembalikan</button>
        <button type="submit" name="keputusan" value="tolak" class="btn btn-danger">Tolak</button>
        <a href="<?php echo e(BASE_URL); ?>/verifikator/daftar_pengajuan.php" class="btn btn-outline">Batal</a>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>