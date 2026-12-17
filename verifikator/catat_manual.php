<?php
/**
 * SICUPAL - verifikator/catat_manual.php
 *
 * Untuk mencatat cuti yang prosesnya sudah selesai secara FISIK (surat sudah
 * ditandatangani Ketua di luar sistem) -- termasuk untuk Ketua dan Wakil Ketua
 * sendiri, yang secara struktur tidak punya "atasan digital" di sistem ini
 * sehingga tidak bisa mengajukan lewat alur normal. Juga dipakai untuk
 * mencatat penundaan/pembatalan cuti secara administratif.
 *
 * v2.14: scan surat cuti fisik yang sudah ditandatangani wajib diunggah;
 * tombol PDF untuk data manual membuka scan tersebut.
 *
 * Aksi ini langsung memotong/menyesuaikan sisa cuti pegawai ybs, jadi HANYA
 * boleh dipakai oleh Petugas Verifikasi Kepegawaian, dan setiap pencatatan
 * meninggalkan jejak siapa yang mencatat (nip_verifikator + catatan).
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('verifikator');

$user = current_user();
$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();

    $nipTarget = isset($_POST['nip_pegawai']) ? trim($_POST['nip_pegawai']) : '';
    $jenisCuti = isset($_POST['jenis_cuti']) ? trim($_POST['jenis_cuti']) : '';
    $alasanCuti = isset($_POST['alasan_cuti']) ? trim($_POST['alasan_cuti']) : '';
    // Poin revisi 15: semua tanggal diketik MANUAL (format dd/mm/yyyy) sesuai
    // surat cuti fisik, termasuk tanggal surat yang tercetak di formulir.
    $tanggalMulai = tanggal_manual_ke_sql(isset($_POST['tanggal_mulai']) ? $_POST['tanggal_mulai'] : '');
    $tanggalSelesai = tanggal_manual_ke_sql(isset($_POST['tanggal_selesai']) ? $_POST['tanggal_selesai'] : '');
    $tanggalSurat = tanggal_manual_ke_sql(isset($_POST['tanggal_surat']) ? $_POST['tanggal_surat'] : '');
    $nomorSuratManual = isset($_POST['nomor_surat']) ? trim($_POST['nomor_surat']) : '';
    $alamatCuti = isset($_POST['alamat_cuti']) ? trim($_POST['alamat_cuti']) : '';
    $statusCatat = isset($_POST['status_catat']) ? trim($_POST['status_catat']) : '';
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';

    if ($tanggalMulai === null || $tanggalSelesai === null || $tanggalSurat === null) {
        flash_set('error', 'Tanggal mulai, tanggal selesai, dan tanggal surat wajib diisi dengan format dd/mm/yyyy (contoh 05/08/2026).');
        redirect('/verifikator/catat_manual.php');
    }

    $jenisValid = array('Tahunan', 'Sakit', 'Melahirkan', 'Alasan Penting', 'Besar'); // v2.18: CLTN dihapus
    $statusValid = array('Disetujui', 'Ditangguhkan', 'Tidak Disetujui');

    if ($nipTarget === '' || !in_array($jenisCuti, $jenisValid) || !in_array($statusCatat, $statusValid)) {
        flash_set('error', 'Data tidak lengkap atau tidak valid.');
        redirect('/verifikator/catat_manual.php');
    }

    $durasi = hitung_durasi_cuti($tanggalMulai, $tanggalSelesai, $jenisCuti);
    if ($durasi <= 0) {
        flash_set('error', $tanggalSelesai < $tanggalMulai
            ? 'Tanggal mulai harus sebelum atau sama dengan tanggal selesai.'
            : 'Rentang tanggal hanya berisi Sabtu, Minggu, atau hari libur (tidak ada hari kerja).');
        redirect('/verifikator/catat_manual.php');
    }

    $stmtP = $db->prepare('SELECT * FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmtP->execute(array(':nip' => $nipTarget));
    $pegawaiTarget = $stmtP->fetch();
    if (!$pegawaiTarget) {
        flash_set('error', 'Pegawai tidak ditemukan.');
        redirect('/verifikator/catat_manual.php');
    }
    if ($jenisCuti === 'Melahirkan' && jenis_kelamin_pegawai($pegawaiTarget) !== 'P') {
        flash_set('error', 'Cuti Melahirkan hanya untuk pegawai perempuan. Periksa Jenis Kelamin pegawai ini di Data Pegawai.');
        redirect('/verifikator/catat_manual.php');
    }
    if ($pegawaiTarget['status_kepegawaian'] === 'PPPK' && !in_array($jenisCuti, array('Tahunan', 'Sakit', 'Melahirkan'), true)) {
        flash_set('error', 'Pegawai PPPK hanya berhak Cuti Tahunan, Sakit, dan Melahirkan (SK Sekma 212/2024).');
        redirect('/verifikator/catat_manual.php');
    }

    // v2.14: scan surat cuti fisik yang sudah ditandatangani WAJIB diunggah.
    // Disimpan dulu sebelum sisa cuti dipotong; kalau langkah berikutnya gagal, file dibuang lagi.
    $hasilDokumen = simpan_dokumen_manual(isset($_FILES['dokumen_manual']) ? $_FILES['dokumen_manual'] : null, $nipTarget);
    if (!$hasilDokumen['ok']) {
        flash_set('error', $hasilDokumen['pesan']);
        redirect('/verifikator/catat_manual.php');
    }

    // Potong sisa cuti dulu KALAU dicatat sebagai Disetujui (sama seperti alur normal di tahap Ketua)
    if ($statusCatat === 'Disetujui') {
        $hasilPotong = apply_cuti_deduction($nipTarget, $jenisCuti, $durasi, true);
        if (!$hasilPotong['success']) {
            @unlink(UPLOAD_SURAT_SAKIT_PATH . '/' . $hasilDokumen['file']);
            flash_set('error', 'Gagal mencatat: ' . $hasilPotong['message']);
            redirect('/verifikator/catat_manual.php');
        }
    }

    $nipAtasan = null;
    if (!empty($pegawaiTarget['atasan_id'])) {
        $stmtA = $db->prepare('SELECT nip FROM pegawai WHERE id = :id LIMIT 1');
        $stmtA->execute(array(':id' => $pegawaiTarget['atasan_id']));
        $rowA = $stmtA->fetch();
        $nipAtasan = $rowA ? $rowA['nip'] : null;
    }
    $nipKetua = $pegawaiTarget['status_kepegawaian'] === 'PPPK' ? get_sekretaris_nip() : get_ketua_nip();

    $catatanLengkap = 'Dicatat manual oleh Petugas Verifikasi Kepegawaian (' . $user['nama'] . ') berdasarkan surat cuti fisik.'
        . ($catatan !== '' ? ' Catatan: ' . $catatan : '');

    $sql = "INSERT INTO ajukan_cuti
        (nip_pegawai, status_verifikasi, nip_verifikator, catatan_verifikasi, tanggal_verifikasi,
         jenis_cuti, alasan_cuti, alamat_cuti, tanggal_mulai, tanggal_selesai, lama_cuti_hari,
         nip_atasan_langsung, nip_ketua, status_approval_atasan, catatan_atasan,
         status_approval_ketua, catatan_ketua, status_persetujuan,
         tanggal_diajukan, tanggal_disetujui, nomor_surat_manual, is_manual, dokumen_manual)
        VALUES
        (:nip_pegawai, 'Diterima', :nip_verifikator, :catatan_verifikasi, :tgl_verif,
         :jenis_cuti, :alasan_cuti, :alamat_cuti, :tanggal_mulai, :tanggal_selesai, :lama,
         :nip_atasan, :nip_ketua, :status_gen, :catatan_gen,
         :status_gen2, :catatan_gen2, :status_final,
         :tgl_surat, :tgl_setuju, :nomor_surat, 1, :dokumen_manual)";
    $stmt = $db->prepare($sql);
    $stmt->execute(array(
        ':nip_pegawai' => $nipTarget,
        ':nip_verifikator' => $user['nip'],
        ':catatan_verifikasi' => $catatanLengkap,
        ':jenis_cuti' => $jenisCuti,
        ':alasan_cuti' => ($alasanCuti !== '' ? $alasanCuti : '-'),
        ':tanggal_mulai' => $tanggalMulai,
        ':tanggal_selesai' => $tanggalSelesai,
        ':lama' => $durasi,
        ':nip_atasan' => $nipAtasan,
        ':nip_ketua' => $nipKetua,
        ':status_gen' => ($statusCatat === 'Disetujui') ? 'Disetujui' : (($statusCatat === 'Ditangguhkan') ? 'Ditangguhkan' : 'Ditolak'),
        ':catatan_gen' => $catatanLengkap,
        ':status_gen2' => ($statusCatat === 'Disetujui') ? 'Disetujui' : (($statusCatat === 'Ditangguhkan') ? 'Ditangguhkan' : 'Ditolak'),
        ':catatan_gen2' => $catatanLengkap,
        ':status_final' => $statusCatat,
        ':alamat_cuti' => ($alamatCuti !== '' ? $alamatCuti : '-'),
        ':tgl_verif' => $tanggalSurat . ' 08:00:00',
        ':tgl_surat' => $tanggalSurat . ' 08:00:00',
        ':tgl_setuju' => ($statusCatat === 'Disetujui' ? $tanggalSurat . ' 08:00:00' : null),
        ':nomor_surat' => ($nomorSuratManual !== '' && (int) $pegawaiTarget['is_satker_luar'] === 0 ? $nomorSuratManual : null),
        ':dokumen_manual' => $hasilDokumen['file'],
    ));

    if ($statusCatat === 'Disetujui' && !empty($hasilPotong['rincian'])) {
        $idBaru = $db->lastInsertId();
        $r = $hasilPotong['rincian'];
        $stmtRincian = $db->prepare("UPDATE ajukan_cuti SET
            potongan_tahun_n2 = :pn2, potongan_tahun_n1 = :pn1, potongan_tahun_n = :pn,
            potongan_sakit = :psakit, sudah_dipotong = 1 WHERE id_cuti = :id");
        $stmtRincian->execute(array(
            ':pn2' => isset($r['potongan_n2']) ? $r['potongan_n2'] : 0,
            ':pn1' => isset($r['potongan_n1']) ? $r['potongan_n1'] : 0,
            ':pn' => isset($r['potongan_n']) ? $r['potongan_n'] : 0,
            ':psakit' => isset($r['potongan_sakit']) ? $r['potongan_sakit'] : 0,
            ':id' => $idBaru,
        ));
    }

    notify($nipTarget, 'pegawai', 'Petugas kepegawaian telah mencatat cuti ' . $jenisCuti . ' Anda (' . $statusCatat . ') berdasarkan surat fisik.');

    flash_set('success', 'Cuti berhasil dicatat untuk ' . $pegawaiTarget['nama'] . '.');
    redirect('/verifikator/catat_manual.php');
}

$daftarPegawai = $db->query('SELECT nip, nama, jabatan, alamat FROM pegawai WHERE status_aktif = 1 ORDER BY nama ASC')->fetchAll();

$daftarCatatanManual = $db->prepare("SELECT a.*, p.nama AS nama_pegawai FROM ajukan_cuti a
    JOIN pegawai p ON p.nip = a.nip_pegawai
    WHERE a.nip_verifikator = :nip AND a.is_manual = 1
    ORDER BY a.id_cuti DESC LIMIT 20");
$daftarCatatanManual->execute(array(':nip' => $user['nip']));
$riwayatCatatan = $daftarCatatanManual->fetchAll();

$pageTitle = 'Catat Cuti Manual';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Catat Cuti Manual</h2>
    <div class="sicupal-alert alert-info">
        <?php echo icon('info-circle'); ?>
        <div>Khusus untuk surat cuti fisik yang sudah ditandatangani Ketua di luar sistem (termasuk cuti Ketua dan Wakil Ketua sendiri yang tidak punya alur digital di sini), atau untuk mencatat penundaan/pembatalan cuti secara administratif. Sisa cuti pegawai akan otomatis disesuaikan.</div>
    </div>

    <form method="post" enctype="multipart/form-data" action="<?php echo e(BASE_URL); ?>/verifikator/catat_manual.php">
        <?php csrf_field(); ?>

        <div class="form-group">
            <label>Pegawai</label>
            <select name="nip_pegawai" required onchange="var o=this.options[this.selectedIndex]; var a=document.getElementById('alamatCutiManual'); if (a && a.value === '') { a.value = o.getAttribute('data-alamat') || ''; }">
                <option value="">-- Pilih pegawai --</option>
                <?php foreach ($daftarPegawai as $p): ?>
                    <option value="<?php echo e($p['nip']); ?>" data-alamat="<?php echo e($p['alamat']); ?>"><?php echo e($p['nama']); ?> &mdash; <?php echo e($p['jabatan']); ?> (<?php echo e($p['nip']); ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Jenis Cuti</label>
                <select name="jenis_cuti" required>
                    <option value="">-- Pilih --</option>
                    <option value="Tahunan">Tahunan</option>
                    <option value="Sakit">Sakit</option>
                    <option value="Melahirkan">Melahirkan</option>
                    <option value="Alasan Penting">Alasan Penting</option>
                    <option value="Besar">Besar</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Dicatat Sebagai</label>
                <select name="status_catat" required>
                    <option value="Disetujui">Disetujui (potong sisa cuti)</option>
                    <option value="Ditangguhkan">Ditangguhkan</option>
                    <option value="Tidak Disetujui">Tidak Disetujui</option>
                </select>
            </div>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:6px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Mulai Cuti</label>
                <input type="text" name="tanggal_mulai" required placeholder="dd/mm/yyyy" pattern="\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4}" inputmode="numeric" class="input-tgl-manual">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Selesai Cuti</label>
                <input type="text" name="tanggal_selesai" required placeholder="dd/mm/yyyy" pattern="\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4}" inputmode="numeric" class="input-tgl-manual">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Surat / Pengajuan</label>
                <input type="text" name="tanggal_surat" required placeholder="dd/mm/yyyy" pattern="\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4}" inputmode="numeric" class="input-tgl-manual" value="<?php echo date('d/m/Y'); ?>">
            </div>
        </div>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 18px 0;">Ketik tanggal sesuai surat cuti fisik dengan format <strong>dd/mm/yyyy</strong> (contoh 05/08/2026). "Tanggal Surat" dipakai sebagai tanggal formulir ("Palembang, ...") dan tanggal keputusan.</p>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Nomor Surat (opsional)</label>
                <input type="text" name="nomor_surat" placeholder="sesuai surat fisik, mis. 45/KPTTUN.W5-TUN/KP5.3/VIII/2026">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Alamat Selama Cuti (opsional)</label>
                <input type="text" name="alamat_cuti" id="alamatCutiManual">
            </div>
        </div>

        <div class="form-group">
            <label>Alasan Cuti (opsional)</label>
            <input type="text" name="alasan_cuti">
        </div>

        <div class="form-group">
            <label>Catatan Tambahan (misal: nomor surat fisik)</label>
            <textarea name="catatan" rows="2" placeholder="Contoh: sesuai surat cuti No. W5-TUN/KP5.3/045/VIII/2026"></textarea>
        </div>

        <div class="form-group">
            <label for="dokumen_manual">Scan Surat Cuti yang Sudah Ditandatangani <span style="color:var(--bahaya);">*</span></label>
            <input type="file" name="dokumen_manual" id="dokumen_manual" accept=".pdf,.jpg,.jpeg,.png" required>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">PDF/JPG/PNG, maksimal <?php echo (int) (SICUPAL_MAKS_DOKUMEN_MANUAL / 1024 / 1024); ?> MB. Scan inilah yang dibuka tombol <strong>PDF</strong> di Arsip &amp; Riwayat Cuti (bukan formulir buatan sistem), karena surat fisiknya ditandatangani di luar sistem, mis. cuti Ketua yang ditandatangani Dirjen Badilmiltun.</p>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Catatan</button>
    </form>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Riwayat Pencatatan Manual Anda</h3>
    <?php if (empty($riwayatCatatan)): ?>
        <p style="color:var(--abu-teks);">Belum ada pencatatan manual.</p>
    <?php else: ?>
    <table class="sicupal-table">
        <thead><tr><th>Pegawai</th><th>Jenis</th><th>Tanggal</th><th>Tgl. Surat</th><th>No. Surat</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($riwayatCatatan as $row): ?>
            <?php $badge = status_badge_info($row['status_persetujuan']); ?>
            <tr>
                <td><?php echo e($row['nama_pegawai']); ?></td>
                <td><?php echo e($row['jenis_cuti']); ?></td>
                <td><?php echo format_tanggal_indo($row['tanggal_mulai']); ?> &ndash; <?php echo format_tanggal_indo($row['tanggal_selesai']); ?></td>
                <td><?php echo format_tanggal_indo(substr($row['tanggal_diajukan'], 0, 10)); ?></td>
                <td><?php echo $row['nomor_surat_manual'] ? e($row['nomor_surat_manual']) : '-'; ?></td>
                <td><span class="badge <?php echo e($badge['class']); ?>"><?php echo e($badge['label']); ?></span></td>
                <td style="white-space:nowrap;"><a href="<?php echo e(BASE_URL); ?>/cetak_formulir.php?id=<?php echo (int) $row['id_cuti']; ?>" target="_blank" class="btn btn-outline" style="padding:6px 10px; font-size:12px;"><?php echo !empty($row['dokumen_manual']) ? 'Scan Surat' : 'PDF'; ?></a>
                    <?php echo form_unggah_dokumen_manual_html($row, '/verifikator/catat_manual.php'); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
