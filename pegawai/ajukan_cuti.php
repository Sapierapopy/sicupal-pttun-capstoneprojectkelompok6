<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('pegawai');

$pageTitle = 'Ajukan Cuti';
$user = current_user();
$punyaTtd = punya_tanda_tangan($user['nip']); // v2.11: wajib tanda tangan sebelum mengajukan
$statusKepegawaian = isset($user['status_kepegawaian']) ? $user['status_kepegawaian'] : 'PNS';
$isPppk = ($statusKepegawaian === 'PPPK');

$isSatkerLuar = !empty($user['is_satker_luar']);
if ($isSatkerLuar) {
    // Satker Luar mengelola sisa cutinya sendiri; tidak dihitung sistem
    $sisaInfo = null;
    $sisaCuti = null;
    $sisaManual = sisa_cuti_manual_satker($user['nip']);
} elseif ($isPppk) {
    $sisaInfo = hitung_sisa_cuti_tahunan_pppk($user['nip']);
    $sisaCuti = get_sisa_cuti($user['nip']);
} else {
    $sisaInfo = hitung_sisa_cuti_tahunan_tersedia($user['nip']);
    $sisaCuti = get_sisa_cuti($user['nip']);
}

// ---- Data pegawai otomatis (poin 4 & 10): jabatan, unit kerja, masa kerja, dll ----
$dataSaya = ambil_pegawai_by_nip($user['nip']);
$jkSaya = jenis_kelamin_pegawai($dataSaya);
$bolehMelahirkan = ($jkSaya === 'P');
$infoBesar = info_cuti_besar($user['nip']);

$namaAtasan = '-';
if (!empty($dataSaya['atasan_id'])) {
    $stmtAt = get_db()->prepare('SELECT nama, jabatan FROM pegawai WHERE id = :id LIMIT 1');
    $stmtAt->execute(array(':id' => $dataSaya['atasan_id']));
    $rowAt = $stmtAt->fetch();
    if ($rowAt) {
        $namaAtasan = $rowAt['nama'] . ' (' . $rowAt['jabatan'] . ')';
    }
} elseif ($isSatkerLuar) {
    $namaAtasan = 'Langsung ke Ketua PTTUN Palembang';
}
$labelPejabatFinal = $isPppk ? 'Sekretaris PTTUN Palembang (SK Sekma 212/2024)' : 'Ketua PTTUN Palembang';

// ---- Prefill kalau ini "Ajukan Ulang" dari pengajuan yang dikembalikan ----
$dataLama = null;
$ulangDariId = isset($_GET['ulang_dari']) ? (int) $_GET['ulang_dari'] : 0;
if ($ulangDariId > 0) {
    $db = get_db();
    $stmtLama = $db->prepare("SELECT * FROM ajukan_cuti WHERE id_cuti = :id AND nip_pegawai = :nip AND status_persetujuan IN ('Perubahan', 'Dikembalikan', 'Ditangguhkan') LIMIT 1");
    $stmtLama->execute(array(':id' => $ulangDariId, ':nip' => $user['nip']));
    $dataLama = $stmtLama->fetch();
}

require dirname(__FILE__) . '/../layouts/header.php';
?>

<?php if (!$punyaTtd): ?>
<div class="sicupal-alert alert-danger" style="margin-bottom:16px;"><?php echo icon('alert-circle'); ?><div>
    <strong>Anda belum bisa mengajukan cuti.</strong> <?php echo pesan_wajib_ttd('mengajukan', true); ?>
    <div style="margin-top:8px;"><a href="<?php echo e(BASE_URL); ?>/pegawai/profil.php#tanda-tangan" class="btn btn-primary" style="padding:7px 16px; font-size:13px;">Unggah Tanda Tangan Sekarang</a></div>
</div></div>
<?php endif; ?>
<div class="sicupal-card">
    <h2 style="margin-top:0; color: var(--navy);">Form Pengajuan Cuti<?php echo $isPppk ? ' PPPK' : ''; ?></h2>

    <div style="border:1px solid var(--abu-border); border-radius:12px; padding:14px 16px; margin-bottom:16px;">
        <div style="font-weight:700; color:var(--navy); margin-bottom:8px;">I. Data Pegawai <span style="font-weight:400; font-size:12px; color:var(--abu-teks);">(terisi otomatis dari Data Pegawai, ikut tercetak di formulir)</span></div>
        <table class="sicupal-table" style="margin:0;">
            <tr><td style="width:190px; color:var(--abu-teks);">Nama</td><td><?php echo e(nama_dengan_gelar($dataSaya)); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">NIP</td><td><?php echo e($user['nip']); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Jabatan</td><td><?php echo e($dataSaya['jabatan']); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Unit Kerja</td><td><?php echo e($dataSaya['unit_kerja'] ? $dataSaya['unit_kerja'] : '-'); ?></td></tr>
            <?php if (!$isPppk): ?><tr><td style="color:var(--abu-teks);">Gol. Ruang</td><td><?php echo e($dataSaya['gol_ruang']); ?></td></tr><?php endif; ?>
            <tr><td style="color:var(--abu-teks);">Atasan Langsung</td><td><?php echo e($namaAtasan); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Pejabat Berwenang</td><td><?php echo e($labelPejabatFinal); ?></td></tr>
        </table>
        <p style="font-size:12px; color:var(--abu-teks); margin:8px 0 0 0;">Data keliru? Hubungi Superadmin/Kepegawaian untuk memperbaikinya di Data Pegawai.</p>
    </div>

    <?php if ($isSatkerLuar): ?>
    <div class="sicupal-alert alert-info">Sisa cuti Anda dikelola sendiri (tidak dihitung atau dipotong otomatis oleh SICUPAL). Pengajuan ini diteruskan ke Ketua PTTUN Palembang.
        Sisa tahunan <?php echo date('Y'); ?>: <strong><?php $tIni = isset($sisaManual['tahun'][(int) date('Y')]) ? $sisaManual['tahun'][(int) date('Y')] : null; echo $tIni === null ? 'belum diisi' : (int) $tIni . ' hari'; ?></strong>,
        sisa sakit: <strong><?php echo $sisaManual['sakit'] === null ? 'belum diisi' : (int) $sisaManual['sakit'] . ' hari'; ?></strong>.
        <a href="<?php echo e(BASE_URL); ?>/pegawai/sisa_cuti_saya.php">Perbarui sisa cuti</a></div>
    <?php else: ?>
    <div class="sicupal-card-grid" style="margin-bottom:16px; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));">
        <div class="sicupal-card stat-card" style="margin:0;">
            <div class="icon-badge green"><?php echo icon('check-circle'); ?></div>
            <div><div class="stat-value" style="font-size:19px;"><?php echo (int) $sisaInfo['total']; ?> hari</div>
                <div class="stat-label">Sisa Cuti Tahunan<?php if (!$isPppk): ?> (<?php echo (int) $sisaInfo['sisa_ini']; ?> jatah <?php echo date('Y'); ?><?php echo $sisaInfo['bawaan_n1'] > 0 ? ' + ' . (int) $sisaInfo['bawaan_n1'] . ' bawaan' : ''; ?><?php echo $sisaInfo['bawaan_n2_ditangguhkan'] > 0 ? ' + ' . (int) $sisaInfo['bawaan_n2_ditangguhkan'] . ' ditangguhkan' : ''; ?>)<?php endif; ?></div></div>
        </div>
        <div class="sicupal-card stat-card" style="margin:0;">
            <div class="icon-badge purple"><?php echo icon('calendar'); ?></div>
            <div><div class="stat-value" style="font-size:19px;"><?php echo $sisaCuti ? (int) $sisaCuti['sisa_cuti_sakit'] : 0; ?> hari</div><div class="stat-label">Sisa Hitungan Cuti Sakit (dari 14 hari)</div></div>
        </div>
        <?php if (!$isPppk): ?>
        <div class="sicupal-card stat-card" style="margin:0;">
            <div class="icon-badge <?php echo $infoBesar['boleh'] ? 'green' : 'yellow'; ?>"><?php echo icon('shield-check'); ?></div>
            <div><div class="stat-value" style="font-size:16px;"><?php echo $infoBesar['boleh'] ? 'Sudah berhak' : ($infoBesar['berikutnya'] ? e(format_tanggal_indo($infoBesar['berikutnya'])) : '-'); ?></div><div class="stat-label">Hak Cuti Besar<?php echo $infoBesar['boleh'] ? '' : ' mulai'; ?></div></div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($isPppk): ?>
    <div class="sicupal-alert alert-info">
        Status kepegawaian <strong>PPPK</strong> &mdash; mengikuti Keputusan Sekretaris MA No. 212/SEK/SK.KP5.3/II/2024, diputuskan Sekretaris, formulir PPPK.<?php echo !empty($sisaInfo['catatan']) ? ' ' . e($sisaInfo['catatan']) : ''; ?>
    </div>
    <?php endif; ?>

    <?php if ($dataLama): ?>
    <div class="sicupal-alert alert-warning">
        <?php echo icon('info-circle'); ?>
        <div>Ini pengajuan ulang (revisi) dari pengajuan #<?php echo (int) $dataLama['id_cuti']; ?> yang dikembalikan.
        <?php if (!empty($dataLama['catatan_verifikasi']) || !empty($dataLama['catatan_atasan']) || !empty($dataLama['catatan_ketua'])): ?>
            Catatan: <em><?php echo e($dataLama['catatan_ketua'] ?: $dataLama['catatan_atasan'] ?: $dataLama['catatan_verifikasi']); ?></em>
        <?php endif; ?>
        Silakan perbaiki data di bawah sesuai catatan tersebut, lalu ajukan kembali.</div>
    </div>
    <?php endif; ?>

    <form method="post" action="<?php echo e(BASE_URL); ?>/pegawai/proses_ajukan_cuti.php" enctype="multipart/form-data" id="formAjukanCuti">
        <?php csrf_field(); ?>

        <div class="form-group">
            <label for="jenis_cuti">Jenis Cuti</label>
            <select name="jenis_cuti" id="jenis_cuti" required onchange="aturTampilanUpload(this.value)">
                <option value="">-- Pilih jenis cuti --</option>
                <option value="Tahunan" <?php echo ($dataLama && $dataLama['jenis_cuti'] === 'Tahunan') ? 'selected' : ''; ?>>Tahunan</option>
                <option value="Sakit" <?php echo ($dataLama && $dataLama['jenis_cuti'] === 'Sakit') ? 'selected' : ''; ?>>Sakit</option>
                <?php if ($bolehMelahirkan): ?>
                <option value="Melahirkan" <?php echo ($dataLama && $dataLama['jenis_cuti'] === 'Melahirkan') ? 'selected' : ''; ?>>Melahirkan</option>
                <?php endif; ?>
                <?php if (!$isPppk): ?>
                <option value="Alasan Penting" <?php echo ($dataLama && $dataLama['jenis_cuti'] === 'Alasan Penting') ? 'selected' : ''; ?>>Alasan Penting</option>
                <option value="Besar" <?php echo ($dataLama && $dataLama['jenis_cuti'] === 'Besar') ? 'selected' : ''; ?> <?php echo (!$infoBesar['boleh'] && !$infoBesar['berikutnya']) ? 'disabled' : ''; ?>>Besar<?php echo !$infoBesar['boleh'] && $infoBesar['berikutnya'] ? ' (berhak mulai ' . e(format_tanggal_indo($infoBesar['berikutnya'])) . ')' : ''; ?></option>
                <?php endif; ?>
            </select>
            <?php if ($isPppk): ?>
            <p style="font-size:12.5px; color:var(--abu-teks); margin-top:6px;">Sebagai PPPK, jenis cuti yang tersedia terbatas pada Tahunan, Sakit<?php echo $bolehMelahirkan ? ', dan Melahirkan' : ''; ?> sesuai SK Sekma No. 212/SEK/SK.KP5.3/II/2024, dan diputuskan oleh Sekretaris.</p>
            <?php endif; ?>
            <?php if (!$bolehMelahirkan): ?>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Cuti Melahirkan hanya untuk pegawai perempuan<?php echo $jkSaya === null ? ' (jenis kelamin Anda belum tercatat, hubungi Superadmin)' : ''; ?>.</p>
            <?php endif; ?>
            <p id="ket_cuti_besar" style="font-size:12.5px; margin-top:6px; display:none; color:<?php echo $infoBesar['boleh'] ? 'var(--sukses)' : 'var(--bahaya)'; ?>;"><?php echo e($infoBesar['pesan']); ?><?php if ($infoBesar['boleh'] && $infoBesar['berikutnya']): ?> Berhak sejak: <strong><?php echo e(format_tanggal_indo($infoBesar['berikutnya'])); ?></strong>.<?php endif; ?></p>
            <p id="ket_aturan" style="font-size:12.5px; margin-top:6px; display:none; color:var(--abu-teks); line-height:1.5;"></p>
            <p id="ket_melahirkan" style="font-size:12.5px; margin-top:6px; display:none; color:var(--abu-teks);">Cuti Melahirkan paling lama 3 bulan<?php echo $isPppk ? ' (untuk kelahiran anak ke-1 s/d ke-3 selama menjadi PPPK)' : ''; ?>.</p>
        </div>

        <div class="form-group">
            <label for="alasan_cuti">Alasan Cuti</label>
            <textarea name="alasan_cuti" id="alasan_cuti" rows="3" required placeholder="Jelaskan alasan pengajuan cuti"><?php echo $dataLama ? e($dataLama['alasan_cuti']) : ''; ?></textarea>
        </div>

        <div class="form-group">
            <label for="alamat_cuti">Alamat Selama Cuti</label>
            <input type="text" name="alamat_cuti" id="alamat_cuti" required minlength="5" placeholder="Alamat lengkap selama cuti" value="<?php echo $dataLama ? e($dataLama['alamat_cuti']) : e($dataSaya['alamat']); ?>">
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label for="tanggal_mulai">Tanggal Mulai</label>
                <input type="date" name="tanggal_mulai" id="tanggal_mulai" required value="<?php echo $dataLama ? e($dataLama['tanggal_mulai']) : ''; ?>">
                <p id="ket_tanggal_mundur" style="font-size:12px; color:var(--abu-teks); margin-top:4px; display:none;">Khusus Cuti Sakit, tanggal boleh mundur (diajukan setelah sembuh, sesuai surat dokter).</p>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label for="tanggal_selesai">Tanggal Selesai</label>
                <input type="date" name="tanggal_selesai" id="tanggal_selesai" required value="<?php echo $dataLama ? e($dataLama['tanggal_selesai']) : ''; ?>">
            </div>
        </div>

        <?php if (!$isPppk): ?>
        <div class="form-group" id="grup_luar_negeri" style="display:none;">
            <label style="display:flex; align-items:center; gap:8px; font-weight:normal;">
                <input type="checkbox" name="lokasi_luar_negeri" id="lokasi_luar_negeri" value="1" style="width:auto;">
                Cuti ini akan dijalankan di luar negeri
            </label>
            <p style="font-size:12.5px; color:var(--abu-teks); margin-top:4px;">Sesuai SE Sekma No. 13/2019 poin F.8-9, cuti yang dijalankan di luar negeri wewenangnya ada pada Sekretaris Mahkamah Agung RI (bukan Ketua PTTUN), dan diajukan paling lambat 1 bulan sebelumnya.</p>
        </div>
        <?php endif; ?>

        <div class="form-group" id="grup_surat_sakit" style="display:none;">
            <label for="surat_sakit">Surat Keterangan Sakit <span id="label_wajib_sakit" style="color:var(--bahaya);"></span> (PDF/JPG/PNG, maks 2MB)</label>
            <input type="file" name="surat_sakit" id="surat_sakit" accept=".pdf,.jpg,.jpeg,.png">
        </div>

        <div class="form-group" id="grup_dokumen_pendukung" style="display:none;">
            <label for="dokumen_pendukung">Dokumen Pendukung <span id="label_wajib_dokumen" style="color:var(--bahaya);"></span> (PDF/JPG/PNG, maks 2MB)</label>
            <input type="file" name="dokumen_pendukung" id="dokumen_pendukung" accept=".pdf,.jpg,.jpeg,.png">
            <p id="ket_dokumen_pendukung" style="font-size:12.5px; color:var(--abu-teks); margin-top:4px;"></p>
        </div>

        <p id="ringkasLama" style="font-size:13px; color:var(--navy); margin:0 0 14px 0;"></p>
        <?php if ($punyaTtd): ?>
        <button type="submit" class="btn btn-primary">Periksa &amp; Ajukan</button>
        <?php else: ?>
        <button type="button" class="btn btn-primary" disabled title="Unggah tanda tangan dulu di Profil" style="opacity:.45; cursor:not-allowed;">Periksa &amp; Ajukan</button>
        <span style="font-size:13px; color:var(--bahaya); margin-left:8px;">Unggah tanda tangan dulu di Profil.</span>
        <?php endif; ?>
        <a href="<?php echo e(BASE_URL); ?>/pegawai/dashboard.php" class="btn btn-outline">Batal</a>
    </form>
</div>

<!-- ================= REVIEW SEBELUM MENGAJUKAN (poin 12) ================= -->
<div id="modalReview" style="display:none; position:fixed; inset:0; background:rgba(13,39,87,.55); z-index:1000; align-items:flex-start; justify-content:center; overflow-y:auto; padding:30px 12px;">
    <div class="sicupal-card" style="max-width:640px; width:100%; margin:0;">
        <h3 style="margin-top:0; color:var(--navy);">Periksa Kembali Pengajuan Anda</h3>
        <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;">Pastikan semua data sudah benar. Setelah diajukan, pengajuan langsung masuk ke <?php echo $isSatkerLuar ? 'Ketua PTTUN Palembang' : 'Petugas Verifikasi Kepegawaian'; ?>.</p>
        <table class="sicupal-table">
            <tr><td style="width:170px; color:var(--abu-teks);">Nama / NIP</td><td><?php echo e(nama_dengan_gelar($dataSaya)); ?> / <?php echo e($user['nip']); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Jabatan</td><td><?php echo e($dataSaya['jabatan']); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Jenis Cuti</td><td id="rv_jenis"></td></tr>
            <tr><td style="color:var(--abu-teks);">Tanggal</td><td id="rv_tanggal"></td></tr>
            <tr><td style="color:var(--abu-teks);">Lama Cuti</td><td id="rv_lama"></td></tr>
            <tr><td style="color:var(--abu-teks);">Alasan</td><td id="rv_alasan" style="white-space:pre-wrap;"></td></tr>
            <tr><td style="color:var(--abu-teks);">Alamat Selama Cuti</td><td id="rv_alamat"></td></tr>
            <tr id="rv_baris_ln" style="display:none;"><td style="color:var(--abu-teks);">Lokasi</td><td>Dijalankan di luar negeri</td></tr>
            <tr><td style="color:var(--abu-teks);">Lampiran</td><td id="rv_lampiran"></td></tr>
            <tr><td style="color:var(--abu-teks);">Alur Persetujuan</td><td><?php echo e($isSatkerLuar ? 'Langsung ke Ketua PTTUN Palembang (tanpa verifikasi Kepegawaian PTTUN)' : 'Verifikasi Kepegawaian → Atasan Langsung → ' . ($isPppk ? 'Sekretaris' : 'Ketua')); ?></td></tr>
        </table>
        <div id="rv_peringatan" class="sicupal-alert alert-warning" style="display:none; margin-top:12px;"></div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:16px;">
            <button type="button" class="btn btn-primary" id="tombolKirimFinal" onclick="sicupalKirimFinal()">Ya, Ajukan Sekarang</button>
            <button type="button" class="btn btn-outline" onclick="document.getElementById('modalReview').style.display='none';">Perbaiki Data</button>
        </div>
    </div>
</div>

<script>
function aturTampilanUpload(jenis) {
    var inputMulai = document.getElementById('tanggal_mulai');
    var inputSelesai = document.getElementById('tanggal_selesai');
    var hariIni = new Date().toISOString().split('T')[0];

    // Cuti Sakit sering diajukan SETELAH sembuh (bawa surat dokter belakangan),
    // jadi boleh pilih tanggal yang sudah lewat. Jenis cuti lain tetap harus
    // hari ini atau ke depan (tidak masuk akal mengajukan cuti tahunan mundur).
    if (jenis === 'Sakit') {
        inputMulai.removeAttribute('min');
        inputSelesai.removeAttribute('min');
    } else {
        inputMulai.setAttribute('min', hariIni);
        inputSelesai.setAttribute('min', hariIni);
    }

    var grupSakit = document.getElementById('grup_surat_sakit');
    var grupDokumen = document.getElementById('grup_dokumen_pendukung');
    var grupLuarNegeri = document.getElementById('grup_luar_negeri');
    var inputSakit = document.getElementById('surat_sakit');
    var inputDokumen = document.getElementById('dokumen_pendukung');
    var inputLuarNegeri = document.getElementById('lokasi_luar_negeri');
    var labelWajibSakit = document.getElementById('label_wajib_sakit');
    var labelWajibDokumen = document.getElementById('label_wajib_dokumen');
    var ketDokumen = document.getElementById('ket_dokumen_pendukung');
    var tglMulai = document.getElementById('tanggal_mulai');
    var ketTanggalMundur = document.getElementById('ket_tanggal_mundur');

    // Cuti Sakit: boleh tanggal mundur (baru diajukan setelah sembuh +
    // bawa surat dokter). Jenis lain: tidak boleh mundur dari hari ini.
    if (jenis === 'Sakit') {
        tglMulai.removeAttribute('min');
        ketTanggalMundur.style.display = 'block';
    } else {
        var hariIni = new Date().toISOString().split('T')[0];
        tglMulai.setAttribute('min', hariIni);
        ketTanggalMundur.style.display = 'none';
    }

    grupSakit.style.display = 'none';
    grupDokumen.style.display = 'none';
    inputSakit.required = false;
    inputDokumen.required = false;
    labelWajibSakit.textContent = '';
    labelWajibDokumen.textContent = '';
    ketDokumen.textContent = '';

    // v2.18: CLTN dihapus dari pilihan, isian "di luar negeri" (khusus CLTN) selalu disembunyikan
    if (grupLuarNegeri) {
        grupLuarNegeri.style.display = 'none';
        if (inputLuarNegeri) { inputLuarNegeri.checked = false; }
    }

    if (jenis === 'Sakit') {
        grupSakit.style.display = 'block';
        inputSakit.required = true;
        labelWajibSakit.textContent = '(wajib)';
    } else if (jenis === 'Alasan Penting') {
        grupDokumen.style.display = 'block';
        inputDokumen.required = true;
        labelWajibDokumen.textContent = '(wajib)';
        ketDokumen.textContent = 'Lampirkan surat keterangan rawat inap/kematian/keterangan RT sesuai alasan yang dipilih.';
    } else if (jenis === 'Besar') {
        grupDokumen.style.display = 'block';
        inputDokumen.required = true;
        labelWajibDokumen.textContent = '(wajib)';
        ketDokumen.textContent = 'Untuk ibadah haji, lampirkan jadwal keberangkatan/kloter.';
    } else if (jenis === 'Tahunan') {
        grupDokumen.style.display = 'block';
        inputDokumen.required = false;
        ketDokumen.textContent = 'Opsional, kalau ada dokumen pendukung yang relevan.';
    } else if (jenis === 'Melahirkan') {
        grupDokumen.style.display = 'block';
        inputDokumen.required = false;
        ketDokumen.textContent = 'Opsional: surat keterangan dokter/bidan tentang perkiraan kelahiran.';
    }
    document.getElementById('ket_cuti_besar').style.display = (jenis === 'Besar') ? 'block' : 'none';
    document.getElementById('ket_melahirkan').style.display = (jenis === 'Melahirkan') ? 'block' : 'none';
    var ketAturan = document.getElementById('ket_aturan');
    ketAturan.textContent = SICUPAL_ATURAN[jenis] || '';
    ketAturan.style.display = SICUPAL_ATURAN[jenis] ? 'block' : 'none';
    sicupalHitungLama();
}

function sicupalTglIndo(v) {
    if (!v) { return '-'; }
    var p = v.split('-');
    return p[2] + '/' + p[1] + '/' + p[0];
}
var SICUPAL_LIBUR = <?php echo json_encode(libur_untuk_js()); ?>;
function sicupalPad(n) { return (n < 10 ? '0' : '') + n; }
function sicupalHariKalender() {
    var m = document.getElementById('tanggal_mulai').value;
    var s = document.getElementById('tanggal_selesai').value;
    if (!m || !s) { return 0; }
    var d1 = new Date(m + 'T00:00:00'), d2 = new Date(s + 'T00:00:00');
    var hari = Math.round((d2 - d1) / 86400000) + 1;
    return hari > 0 ? hari : 0;
}
// Tahunan/Sakit/Alasan Penting = hari kerja (tanpa Sabtu, Minggu, hari libur);
// Melahirkan/Besar = hari kalender.
function sicupalLamaHari() {
    var kal = sicupalHariKalender();
    if (kal <= 0) { return 0; }
    var jenis = document.getElementById('jenis_cuti').value;
    if (jenis === 'Melahirkan' || jenis === 'Besar') { return kal; }
    var d = new Date(document.getElementById('tanggal_mulai').value + 'T00:00:00');
    var n = 0;
    for (var i = 0; i < kal; i++) {
        var hk = d.getDay();
        var iso = d.getFullYear() + '-' + sicupalPad(d.getMonth() + 1) + '-' + sicupalPad(d.getDate());
        if (hk !== 0 && hk !== 6 && SICUPAL_LIBUR.indexOf(iso) === -1) { n++; }
        d.setDate(d.getDate() + 1);
    }
    return n;
}
// Ringkasan aturan per jenis cuti (v2.10, sesuai regulasi; lihat cek_aturan_cuti())
var SICUPAL_SISA_SAKIT = <?php echo $sisaCuti ? max(0, (int) $sisaCuti['sisa_cuti_sakit']) : 0; ?>;
var SICUPAL_IS_PPPK = <?php echo $isPppk ? 'true' : 'false'; ?>;
var SICUPAL_ATURAN = {
    'Tahunan': <?php echo json_encode($isPppk
        ? 'Cuti tahunan 12 hari kerja per tahun, berlaku setelah bekerja 1 tahun terus-menerus (Kep. Sekma 212/2024).'
        : 'Cuti tahunan 12 hari kerja per tahun, berlaku setelah bekerja 1 tahun terus-menerus. Sisa tahun lalu dapat dibawa paling banyak 6 hari kerja (SE Sekma 13/2019).'); ?>,
    'Sakit': <?php echo json_encode('Cuti sakit tidak dibatasi sisa cuti. Sisa hitungan Anda ' . ($sisaCuti ? max(0, (int) $sisaCuti['sisa_cuti_sakit']) : 0) . ' dari 14 hari; hari sakit di atas hitungan tersebut tetap boleh diambil tetapi berpengaruh pada tunjangan kinerja. Lebih dari 14 hari wajib surat keterangan dokter pemerintah. '
        . ($isPppk ? 'PPPK: paling lama 1 bulan / 30 hari kerja kumulatif, 1 kali dalam 1 tahun masa perjanjian kerja (Kep. Sekma 212/2024).' : 'PNS: paling lama 1 tahun, dapat ditambah paling lama 6 bulan (PP 11/2017).')); ?>,
    'Alasan Penting': 'Cuti karena alasan penting paling lama 1 bulan (PP 11/2017 Pasal 330).',
    'Besar': 'Cuti besar paling lama 3 bulan, untuk masa kerja paling singkat 5 tahun. Tidak berhak cuti tahunan pada tahun yang sama (PP 11/2017).'
};
/** Tanggal terakhir yang diizinkan: mulai + n bulan - 1 hari (format YYYY-MM-DD). */
function sicupalBatasBulan(mulai, bulan) {
    if (!mulai) { return ''; }
    var p = mulai.split('-');
    var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1 + bulan, parseInt(p[2], 10));
    d.setDate(d.getDate() - 1);
    return d.getFullYear() + '-' + sicupalPad(d.getMonth() + 1) + '-' + sicupalPad(d.getDate());
}
function sicupalHitungLama() {
    var lama = sicupalLamaHari();
    var el = document.getElementById('ringkasLama');
    var jenis = document.getElementById('jenis_cuti').value;
    var kalender = (jenis === 'Melahirkan' || jenis === 'Besar');
    if (lama > 0) {
        el.textContent = 'Lama cuti: ' + lama + (kalender ? ' hari kalender.' : ' hari kerja (tidak termasuk Sabtu, Minggu, dan hari libur).');
    } else if (sicupalHariKalender() > 0) {
        el.textContent = 'Rentang tanggal ini hanya berisi Sabtu, Minggu, atau hari libur (tidak ada hari kerja).';
    } else {
        el.textContent = '';
    }
}
document.getElementById('tanggal_mulai').addEventListener('change', sicupalHitungLama);
document.getElementById('tanggal_selesai').addEventListener('change', sicupalHitungLama);

var sicupalSudahKonfirmasi = false;
document.getElementById('formAjukanCuti').addEventListener('submit', function (ev) {
    if (sicupalSudahKonfirmasi) { return; }
    ev.preventDefault();
    var form = this;
    if (form.checkValidity && !form.checkValidity()) {
        if (form.reportValidity) { form.reportValidity(); }
        return;
    }
    var selJenis = document.getElementById('jenis_cuti');
    var jenis = selJenis.value;
    var lama = sicupalLamaHari();
    var peringatan = [];
    if (lama <= 0) { peringatan.push(sicupalHariKalender() > 0 ? 'Rentang tanggal hanya berisi Sabtu, Minggu, atau hari libur.' : 'Tanggal selesai tidak boleh sebelum tanggal mulai.'); }
    if (jenis === 'Melahirkan' && lama > 92) { peringatan.push('Cuti Melahirkan paling lama 3 bulan.'); }
    var tglMulai = document.getElementById('tanggal_mulai').value;
    var tglSelesai = document.getElementById('tanggal_selesai').value;
    if (jenis === 'Alasan Penting' && tglSelesai > sicupalBatasBulan(tglMulai, 1)) { peringatan.push('Cuti Alasan Penting paling lama 1 bulan. Pengajuan akan ditolak sistem.'); }
    if (jenis === 'Besar' && tglSelesai > sicupalBatasBulan(tglMulai, 3)) { peringatan.push('Cuti Besar paling lama 3 bulan. Pengajuan akan ditolak sistem.'); }
    if (jenis === 'Sakit' && !SICUPAL_IS_PPPK && tglSelesai > sicupalBatasBulan(tglMulai, 18)) { peringatan.push('Cuti sakit PNS paling lama 1 tahun + 6 bulan. Pengajuan akan ditolak sistem.'); }
    if (jenis === 'Sakit' && lama > SICUPAL_SISA_SAKIT) { peringatan.push((lama - SICUPAL_SISA_SAKIT) + ' hari dari cuti sakit ini melebihi sisa hitungan 14 hari (' + SICUPAL_SISA_SAKIT + ' hari). Cuti tetap bisa diajukan, tetapi kelebihan hari berpengaruh pada tunjangan kinerja.'); }
    if (jenis === 'Sakit' && lama > 14) { peringatan.push('Cuti sakit lebih dari 14 hari wajib melampirkan surat keterangan dokter pemerintah.'); }
<?php if (!$isSatkerLuar): ?>
    if (jenis === 'Tahunan' && lama > <?php echo (int) $sisaInfo['total']; ?>) { peringatan.push('Lama cuti melebihi sisa cuti tahunan tersedia (<?php echo (int) $sisaInfo['total']; ?> hari). Pengajuan kemungkinan ditolak sistem.'); }
<?php endif; ?>

    document.getElementById('rv_jenis').textContent = selJenis.options[selJenis.selectedIndex].text;
    document.getElementById('rv_tanggal').textContent = sicupalTglIndo(document.getElementById('tanggal_mulai').value) + ' s/d ' + sicupalTglIndo(document.getElementById('tanggal_selesai').value);
    document.getElementById('rv_lama').textContent = lama + ((jenis === 'Melahirkan' || jenis === 'Besar') ? ' hari kalender' : ' hari kerja');
    document.getElementById('rv_alasan').textContent = document.getElementById('alasan_cuti').value;
    document.getElementById('rv_alamat').textContent = document.getElementById('alamat_cuti').value;
    var ln = document.getElementById('lokasi_luar_negeri');
    document.getElementById('rv_baris_ln').style.display = (ln && ln.checked) ? '' : 'none';
    var lampiran = [];
    var fs = document.getElementById('surat_sakit');
    var fd = document.getElementById('dokumen_pendukung');
    if (fs.files && fs.files[0]) { lampiran.push('Surat sakit: ' + fs.files[0].name); }
    if (fd.files && fd.files[0]) { lampiran.push('Dokumen pendukung: ' + fd.files[0].name); }
    document.getElementById('rv_lampiran').textContent = lampiran.length ? lampiran.join(' | ') : 'Tidak ada';

    var boxP = document.getElementById('rv_peringatan');
    boxP.style.display = peringatan.length ? 'flex' : 'none';
    boxP.textContent = peringatan.join(' ');
    document.getElementById('tombolKirimFinal').disabled = (lama <= 0);
    document.getElementById('modalReview').style.display = 'flex';
});
function sicupalKirimFinal() {
    sicupalSudahKonfirmasi = true;
    var t = document.getElementById('tombolKirimFinal');
    t.disabled = true;
    t.textContent = 'Mengirim...';
    document.getElementById('formAjukanCuti').submit();
}

// Kalau ini halaman "Ajukan Ulang" (jenis_cuti sudah terisi dari data lama),
// langsung jalankan sekali supaya field upload/keterangan ikut muncul,
// bukan cuma saat pegawai ganti dropdown secara manual.
document.addEventListener('DOMContentLoaded', function () {
    var jenisTerpilih = document.getElementById('jenis_cuti').value;
    if (jenisTerpilih !== '') {
        aturTampilanUpload(jenisTerpilih);
    }
});

</script>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>