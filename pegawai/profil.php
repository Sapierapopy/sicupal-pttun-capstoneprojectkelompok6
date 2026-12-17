<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');

$pageTitle = 'Profil Saya';
$user = current_user();
$sisaCuti = get_sisa_cuti($user['nip']);
$infoSisaTahunan = (isset($user['status_kepegawaian']) && $user['status_kepegawaian'] === 'PPPK')
    ? hitung_sisa_cuti_tahunan_pppk($user['nip'])
    : hitung_sisa_cuti_tahunan_tersedia($user['nip']);
$sisaTahunanTersedia = isset($infoSisaTahunan['total']) ? $infoSisaTahunan['total'] : 0;

$db = get_db();

// Dibungkus try/catch: kalau migrasi_bsre_akun.sql belum dijalankan di
// database (kolom bsre_nik dkk belum ada), jangan sampai seluruh halaman
// Profil error -- cukup sembunyikan kartu BSrE-nya saja.
$tampilkanBsre = false;
$dataBsre = null;
try {
    $stmtBsre = $db->prepare('SELECT bsre_nik, bsre_terhubung_pada, is_pejabat, jabatan FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmtBsre->execute(array(':nip' => $user['nip']));
    $dataBsre = $stmtBsre->fetch();
    $tampilkanBsre = $dataBsre && (int) $dataBsre['is_pejabat'] === 1; // Ketua, Sekretaris, dll -- pihak yang menandatangani formulir
} catch (PDOException $e) {
    // Kolom BSrE belum ada (migrasi_bsre_akun.sql belum dijalankan) -- aman diabaikan.
}

$stmtTelepon = $db->prepare('SELECT no_telepon FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtTelepon->execute(array(':nip' => $user['nip']));
$dataTelepon = $stmtTelepon->fetch();
$noTeleponSaatIni = $dataTelepon ? $dataTelepon['no_telepon'] : '';

$stmtTtd = $db->prepare('SELECT tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtTtd->execute(array(':nip' => $user['nip']));
$dataTtd = $stmtTtd->fetch();
$ttdSaatIni = ($dataTtd && !empty($dataTtd['tanda_tangan']) && is_readable(UPLOAD_TTD_PATH . '/' . $dataTtd['tanda_tangan'])) ? $dataTtd['tanda_tangan'] : '';

$stmtFoto = $db->prepare('SELECT foto_profile FROM pegawai WHERE nip = :nip LIMIT 1');
$stmtFoto->execute(array(':nip' => $user['nip']));
$dataFoto = $stmtFoto->fetch();
$fotoSaatIni = ($dataFoto && !empty($dataFoto['foto_profile']) && is_readable(UPLOAD_FOTO_PATH . '/' . $dataFoto['foto_profile'])) ? $dataFoto['foto_profile'] : '';

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; align-items:center; gap:18px; margin-bottom:20px;">
        <div style="width:72px; height:72px; border-radius:50%; overflow:hidden; flex-shrink:0; background:var(--navy); color:#fff; display:flex; align-items:center; justify-content:center; font-size:26px; font-weight:700;">
            <?php if ($fotoSaatIni !== ''): ?>
                <img src="<?php echo e(UPLOAD_FOTO_URL . '/' . $fotoSaatIni); ?>" alt="Foto" style="width:100%; height:100%; object-fit:cover; display:block;">
            <?php else: ?>
                <?php echo e(strtoupper(substr($user['nama'], 0, 1))); ?>
            <?php endif; ?>
        </div>
        <div>
            <h2 style="margin:0; color:var(--navy);"><?php echo e($user['nama']); ?></h2>
            <div style="color:var(--abu-teks);"><?php echo e($user['jabatan']); ?> &middot; <?php echo e($user['unit_kerja']); ?></div>
        </div>
    </div>
    <table class="sicupal-table">
        <?php $dataProfil = ambil_pegawai_by_nip($user['nip']); ?>
        <tr><td style="width:200px; color:var(--abu-teks);">NIP</td><td><?php echo e($user['nip']); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Nama &amp; Gelar</td><td><?php echo e(nama_dengan_gelar($dataProfil)); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Jenis Kelamin</td><td><?php echo e(label_jenis_kelamin(jenis_kelamin_pegawai($dataProfil))); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Alamat</td><td><?php echo e($dataProfil['alamat'] ? $dataProfil['alamat'] : '-'); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Peran</td><td><?php echo e(implode(', ', daftar_peran_user())); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Sisa Cuti Tahunan Tersedia</td><td><?php echo (int) $sisaTahunanTersedia; ?> hari</td></tr>
        <tr><td style="color:var(--abu-teks);">Sisa Cuti Sakit</td><td><?php echo $sisaCuti ? (int) $sisaCuti['sisa_cuti_sakit'] . ' hari' : '-'; ?></td></tr>
    </table>
    <p style="font-size:12px; color:var(--abu-teks); margin:10px 0 0 0;">Data jabatan, unit kerja, gelar, alamat, dan jenis kelamin dikelola Superadmin di Data Pegawai.</p>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">No. Telepon / WhatsApp</h3>
    <p style="color:var(--abu-teks); font-size:13px;">Dipakai untuk notifikasi WhatsApp otomatis (pengajuan cuti, verifikasi, persetujuan, dll) kalau fitur WA sudah diaktifkan PTTUN.</p>
    <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="update_telepon">
        <div class="form-group">
            <label>No. Telepon (format 08xxxxxxxxxx)</label>
            <input type="text" name="no_telepon" value="<?php echo e($noTeleponSaatIni); ?>" placeholder="08xxxxxxxxxx">
        </div>
        <button type="submit" class="btn btn-primary">Simpan No. Telepon</button>
    </form>
</div>

<div class="sicupal-card" id="tanda-tangan">
    <h3 style="margin-top:0; color:var(--navy);">Tanda Tangan</h3>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-4px;">Tanda tangan ini otomatis dibubuhkan pada Formulir Cuti PDF Anda.</p>
    <?php echo panduan_ukuran_ttd_html(); ?>
    <div style="display:flex; gap:20px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
        <div>
            <div style="font-size:12px; color:var(--abu-teks); margin-bottom:6px;">Saat ini</div>
            <div style="width:200px; height:80px; border:1px solid var(--abu-border); border-radius:8px; background:#fff; display:flex; align-items:center; justify-content:center; padding:6px;">
                <?php if ($ttdSaatIni !== ''): ?>
                    <img src="<?php echo e(UPLOAD_TTD_URL . '/' . $ttdSaatIni); ?>" alt="Tanda tangan saat ini" style="max-width:100%; max-height:100%;">
                <?php else: ?>
                    <span style="font-size:12px; color:var(--peringatan);">Belum ada tanda tangan</span>
                <?php endif; ?>
            </div>
        </div>
        <div id="ttdPratinjauWrap" style="display:none;">
            <div style="font-size:12px; color:var(--abu-teks); margin-bottom:6px;">Akan disimpan</div>
            <div style="width:200px; height:80px; border:1px dashed var(--navy-mid); border-radius:8px; background:#fff; display:flex; align-items:center; justify-content:center; padding:6px;">
                <img id="ttdPratinjau" alt="Pratinjau" style="max-width:100%; max-height:100%;">
            </div>
        </div>
    </div>
    <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php" enctype="multipart/form-data">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="update_ttd">
        <input type="file" name="tanda_tangan" id="inputTtd" accept=".jpg,.jpeg,.png" required style="display:none;" onchange="sicupalPratinjauTtd(this)">
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <label for="inputTtd" class="btn btn-outline" style="cursor:pointer; margin:0;">Pilih Gambar Tanda Tangan</label>
            <span id="namaFileTtd" style="font-size:13px; color:var(--abu-teks);">Belum ada file dipilih</span>
            <span id="ukuranFileTtd" style="font-size:12.5px;"></span>
            <button type="submit" class="btn btn-primary" id="tombolSimpanTtd" disabled>Simpan Tanda Tangan</button>
        </div>
    </form>
</div>
<script>
function sicupalPratinjauTtd(input) {
    if (!input.files || !input.files[0]) { return; }
    var file = input.files[0];
    document.getElementById('namaFileTtd').textContent = file.name;
    document.getElementById('tombolSimpanTtd').disabled = false;
    var reader = new FileReader();
    reader.onload = function (e) {
        document.getElementById('ttdPratinjau').src = e.target.result;
        document.getElementById('ttdPratinjauWrap').style.display = 'block';
        // Tampilkan resolusi gambar + saran bila terlalu kecil / proporsinya jauh dari 3:1
        var uji = new Image();
        uji.onload = function () {
            var w = uji.naturalWidth, h = uji.naturalHeight, rasio = h ? w / h : 0;
            var el = document.getElementById('ukuranFileTtd');
            var catatan = [];
            if (w < 330 || h < 110) { catatan.push('terlalu kecil, bisa buram saat dicetak (minimal 330 x 110 px)'); }
            if (rasio && (rasio < 2 || rasio > 4.5)) { catatan.push('proporsi ' + rasio.toFixed(1) + ' : 1, disarankan 3 : 1 (potong rapat ke coretan)'); }
            el.textContent = 'Ukuran: ' + w + ' x ' + h + ' px' + (catatan.length ? ' \u2014 ' + catatan.join('; ') : ' \u2014 sesuai');
            el.style.color = catatan.length ? '#b45309' : 'var(--sukses, #1a7f3b)';
        };
        uji.src = e.target.result;
    };
    reader.readAsDataURL(file);
}
</script>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Foto Profil</h3>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-4px;">Format JPG/PNG, maksimal 2MB. Foto otomatis dipotong bulat; gunakan foto dengan wajah di tengah.</p>
    <div style="display:flex; gap:24px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
        <div style="text-align:center;">
            <div style="font-size:12px; color:var(--abu-teks); margin-bottom:6px;">Saat ini</div>
            <div style="width:96px; height:96px; border-radius:50%; overflow:hidden; background:var(--navy); color:#fff; display:flex; align-items:center; justify-content:center; font-size:34px; font-weight:700; margin:0 auto;">
                <?php if ($fotoSaatIni !== ''): ?>
                    <img src="<?php echo e(UPLOAD_FOTO_URL . '/' . $fotoSaatIni); ?>" alt="Foto saat ini" style="width:100%; height:100%; object-fit:cover; display:block;">
                <?php else: ?>
                    <?php echo e(strtoupper(substr($user['nama'], 0, 1))); ?>
                <?php endif; ?>
            </div>
        </div>
        <div id="fotoPratinjauWrap" style="display:none; text-align:center;">
            <div style="font-size:12px; color:var(--abu-teks); margin-bottom:6px;">Akan disimpan</div>
            <div style="width:96px; height:96px; border-radius:50%; overflow:hidden; border:2px dashed var(--navy-mid); margin:0 auto;">
                <img id="fotoPratinjau" alt="Pratinjau" style="width:100%; height:100%; object-fit:cover; display:block;">
            </div>
        </div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php" enctype="multipart/form-data" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin:0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="update_foto">
            <input type="file" name="foto_profile" id="inputFoto" accept=".jpg,.jpeg,.png" required style="display:none;" onchange="sicupalPratinjauFoto(this)">
            <label for="inputFoto" class="btn btn-outline" style="cursor:pointer; margin:0;">Pilih Foto</label>
            <span id="namaFileFoto" style="font-size:13px; color:var(--abu-teks);">Belum ada file dipilih</span>
            <button type="submit" class="btn btn-primary" id="tombolSimpanFoto" disabled>Simpan Foto</button>
        </form>
        <?php if ($fotoSaatIni !== ''): ?>
        <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php" onsubmit="return confirm('Hapus foto profil Anda?');" style="margin:0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="hapus_foto">
            <button type="submit" class="btn btn-outline" style="border-color:var(--bahaya); color:var(--bahaya);">Hapus Foto</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<script>
function sicupalPratinjauFoto(input) {
    if (!input.files || !input.files[0]) { return; }
    document.getElementById('namaFileFoto').textContent = input.files[0].name;
    document.getElementById('tombolSimpanFoto').disabled = false;
    var reader = new FileReader();
    reader.onload = function (e) {
        document.getElementById('fotoPratinjau').src = e.target.result;
        document.getElementById('fotoPratinjauWrap').style.display = 'block';
    };
    reader.readAsDataURL(input.files[0]);
}
</script>


<?php if ($tampilkanBsre): ?>
<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Akun Tanda Tangan Elektronik (BSrE)</h3>
    <div class="sicupal-alert alert-info">
        <?php echo icon('info-circle'); ?>
        <div>Fitur ini masih dalam persiapan &mdash; PTTUN Palembang belum terdaftar di BSrE (BSSN), jadi tombol "Tanda Tangani via BSrE" belum bisa dipakai sampai proses registrasi ke BSSN selesai. Anda tetap bisa menghubungkan akun ini sekarang supaya siap begitu integrasinya aktif.</div>
    </div>

    <?php if (!empty($dataBsre['bsre_nik'])): ?>
        <p style="color:var(--abu-teks); font-size:13.5px;">
            Akun BSrE terhubung sejak <?php echo $dataBsre['bsre_terhubung_pada'] ? date('d/m/Y H:i', strtotime($dataBsre['bsre_terhubung_pada'])) : '-'; ?>,
            NIK: <strong><?php echo e(substr($dataBsre['bsre_nik'], 0, 4)) . str_repeat('*', max(0, strlen($dataBsre['bsre_nik']) - 4)); ?></strong>
        </p>
        <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php" onsubmit="return confirm('Putuskan sambungan akun BSrE Anda? Anda perlu menghubungkan ulang untuk memakainya lagi.');" style="display:inline;">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="putus_bsre">
            <button type="submit" class="btn btn-outline" style="border-color:var(--bahaya); color:var(--bahaya);">Putuskan Sambungan</button>
        </form>
    <?php else: ?>
        <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php">
            <?php csrf_field(); ?>
            <input type="hidden" name="aksi" value="hubungkan_bsre">
            <div class="form-group">
                <label>NIK (sesuai KTP, yang terdaftar di BSrE)</label>
                <input type="text" name="bsre_nik" pattern="[0-9]{16}" maxlength="16" minlength="16" required placeholder="16 digit NIK">
            </div>
            <div class="form-group">
                <label>Passphrase BSrE</label>
                <input type="password" name="bsre_passphrase" required placeholder="Passphrase pribadi Anda dari BSrE">
                <p style="font-size:12.5px; color:var(--abu-teks); margin-top:4px;">Disimpan terenkripsi, khusus untuk akun Anda sendiri. Tidak bisa dilihat pihak lain termasuk Superadmin.</p>
            </div>
            <button type="submit" class="btn btn-primary">Hubungkan Akun BSrE</button>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Ubah Password</h3>
    <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_profil.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="update_password">
        <div class="form-group">
            <label>Password Lama</label>
            <input type="password" name="password_lama" required>
        </div>
        <div class="form-group">
            <label>Password Baru (minimal 6 karakter)</label>
            <input type="password" name="password_baru" required minlength="6">
        </div>
        <div class="form-group">
            <label>Ulangi Password Baru</label>
            <input type="password" name="password_baru_ulang" required minlength="6">
        </div>
        <button type="submit" class="btn btn-primary">Simpan Password</button>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>