<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();

    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : 'update_data';

    if ($aksi === 'update_ttd') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $stmtCek = $db->prepare('SELECT nip FROM pegawai WHERE id = :id LIMIT 1');
        $stmtCek->execute(array(':id' => $id));
        $target = $stmtCek->fetch();

        if (!$target) {
            flash_set('error', 'Pegawai tidak ditemukan.');
            redirect('/superadmin/pegawai.php');
        }
        if (!isset($_FILES['tanda_tangan']) || $_FILES['tanda_tangan']['error'] !== UPLOAD_ERR_OK) {
            flash_set('error', 'Gagal mengupload tanda tangan.');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }

        $hasilValidasi = validasi_upload($_FILES['tanda_tangan']);
        $ekstensi = strtolower(pathinfo($_FILES['tanda_tangan']['name'], PATHINFO_EXTENSION));
        if (!$hasilValidasi['valid'] || $ekstensi === 'pdf') {
            flash_set('error', 'Tanda tangan harus berupa gambar JPG/PNG (maks 2MB).');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }

        $namaFile = nama_file_aman($target['nip'], 'ttd', $ekstensi);
        $tujuan = UPLOAD_TTD_PATH . '/' . $namaFile;
        if (!move_uploaded_file($_FILES['tanda_tangan']['tmp_name'], $tujuan)) {
            flash_set('error', 'Gagal menyimpan tanda tangan ke server.');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }

        $stmt = $db->prepare('UPDATE pegawai SET tanda_tangan = :ttd WHERE id = :id');
        $stmt->execute(array(':ttd' => $namaFile, ':id' => $id));

        flash_set('success', 'Tanda tangan berhasil disimpan.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }

    if ($aksi === 'reset_password') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $passwordBaru = isset($_POST['password_baru']) ? $_POST['password_baru'] : '';

        if (strlen($passwordBaru) < 6) {
            flash_set('error', 'Password baru minimal 6 karakter.');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }

        $hashBaru = sicupal_password_hash($passwordBaru, 10);
        if ($hashBaru === false) {
            flash_set('error', 'Gagal memproses password baru.');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }

        $stmt = $db->prepare('UPDATE pegawai SET password = :password WHERE id = :id');
        $stmt->execute(array(':password' => $hashBaru, ':id' => $id));

        flash_set('success', 'Password berhasil direset. Sampaikan password baru ini kepada pegawai ybs secara aman.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }

    if ($aksi === 'reset_cuti_besar') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $tglReset = isset($_POST['acuan_cuti_besar']) ? trim($_POST['acuan_cuti_besar']) : '';
        if ($tglReset !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglReset)) {
            flash_set('error', 'Format tanggal reset tidak valid.');
            redirect('/superadmin/edit_pegawai.php?id=' . $id);
        }
        $stmt = $db->prepare('UPDATE pegawai SET acuan_cuti_besar = :t WHERE id = :id');
        $stmt->execute(array(':t' => ($tglReset !== '' ? $tglReset : null), ':id' => $id));
        flash_set('success', $tglReset !== '' ? 'Siklus Cuti Besar direset mulai ' . format_tanggal_indo($tglReset) . ' (hak berikutnya 5 tahun setelah tanggal itu).' : 'Reset manual siklus Cuti Besar dihapus, kembali dihitung otomatis.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }

    // ---------------- Simpan data utama ----------------
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $gelarDepan = isset($_POST['gelar_depan']) ? trim($_POST['gelar_depan']) : '';
    $gelarBelakang = isset($_POST['gelar_belakang']) ? trim($_POST['gelar_belakang']) : '';
    $jenisKelamin = (isset($_POST['jenis_kelamin']) && in_array($_POST['jenis_kelamin'], array('L', 'P'), true)) ? $_POST['jenis_kelamin'] : null;
    $alamat = isset($_POST['alamat']) ? trim($_POST['alamat']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $golRuang = isset($_POST['gol_ruang']) ? trim($_POST['gol_ruang']) : '';
    $jabatan = ambil_nilai_master_post('jabatan', 'master_jabatan');
    $unitKerja = ambil_nilai_master_post('unit_kerja', 'master_unit_kerja');
    $atasanId = isset($_POST['atasan_id']) && $_POST['atasan_id'] !== '' ? (int) $_POST['atasan_id'] : null;
    $atasanPerbantuanId = isset($_POST['atasan_perbantuan_id']) && $_POST['atasan_perbantuan_id'] !== '' ? (int) $_POST['atasan_perbantuan_id'] : null;
    $isAtasan = isset($_POST['is_atasan']) ? 1 : 0;
    $isVerifikator = isset($_POST['is_verifikator']) ? 1 : 0;
    $isAdmin = isset($_POST['is_admin']) ? 1 : 0;
    $isSatkerLuar = isset($_POST['is_satker_luar']) ? 1 : 0;
    $satkerNama = isset($_POST['satker_nama']) ? trim($_POST['satker_nama']) : '';
    $satkerKota = isset($_POST['satker_kota']) ? trim($_POST['satker_kota']) : '';
    if ($isSatkerLuar && ($satkerNama === '' || $satkerKota === '')) {
        $tebak = tebak_satker_dari_jabatan($jabatan);
        if ($tebak) {
            if ($satkerNama === '') { $satkerNama = $tebak['nama']; }
            if ($satkerKota === '') { $satkerKota = $tebak['kota']; }
        }
    }
    $statusKepegawaian = (isset($_POST['status_kepegawaian']) && $_POST['status_kepegawaian'] === 'PPPK') ? 'PPPK' : kode_status_pns();
    $tanggalMulaiKerja = (isset($_POST['tanggal_mulai_kerja']) && $_POST['tanggal_mulai_kerja'] !== '') ? $_POST['tanggal_mulai_kerja'] : null;
    $tmtPengangkatan = (isset($_POST['tmt_pengangkatan']) && $_POST['tmt_pengangkatan'] !== '') ? $_POST['tmt_pengangkatan'] : null;
    $noTelepon = isset($_POST['no_telepon']) ? trim($_POST['no_telepon']) : '';

    // v2.13: Masa kerja pada KP (kenaikan pangkat) terakhir + TMT-nya
    $mkKp = baca_input_mk_kp($_POST);
    if ($mkKp['error'] !== '') {
        flash_set('error', $mkKp['error']);
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }

    if ($nama === '' || $jabatan === '') {
        flash_set('error', 'Nama dan Jabatan wajib diisi.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash_set('error', 'Format email tidak valid.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }
    if ($atasanId === $id) {
        $atasanId = null;
    }
    if ($atasanPerbantuanId === $id) {
        $atasanPerbantuanId = null;
    }

    // Pejabat berwenang (Ketua untuk PNS, Sekretaris untuk PPPK). Sistem
    // mengenali Ketua/Sekretaris dari pilihan Pejabat + Jabatan yang diawali
    // kata tersebut, jadi keduanya dipastikan konsisten di sini.
    $peranPejabat = isset($_POST['peran_pejabat']) ? $_POST['peran_pejabat'] : '';
    $isPejabat = in_array($peranPejabat, array('Ketua', 'Sekretaris')) ? 1 : 0;
    if ($isPejabat && $isSatkerLuar) {
        flash_set('error', 'Pegawai Satker Luar tidak bisa sekaligus menjadi Pejabat Berwenang (Ketua/Sekretaris) PTTUN.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }
    if ($isPejabat && strpos(strtolower($jabatan), strtolower($peranPejabat)) !== 0) {
        flash_set('error', 'Jabatan harus diawali kata "' . $peranPejabat . '" supaya dikenali sebagai ' . $peranPejabat . '. Pilih jabatan "' . $peranPejabat . '" di dropdown Jabatan.');
        redirect('/superadmin/edit_pegawai.php?id=' . $id);
    }

    $stmt = $db->prepare('UPDATE pegawai SET nama = :nama, gelar_depan = :gelar_depan, gelar_belakang = :gelar_belakang,
        jenis_kelamin = :jk, alamat = :alamat, email = :email, gol_ruang = :gol_ruang,
        jabatan = :jabatan, unit_kerja = :unit_kerja,
        atasan_id = :atasan_id, atasan_perbantuan_id = :atasan_perbantuan_id, is_atasan = :is_atasan, is_verifikator = :is_verifikator,
        is_admin = :is_admin, status_kepegawaian = :status_kepegawaian, tanggal_mulai_kerja = :tanggal_mulai_kerja,
        tmt_pengangkatan = :tmt_pengangkatan, no_telepon = :no_telepon, is_pejabat = :is_pejabat,
        mk_kp_tahun = :mk_kp_tahun, mk_kp_bulan = :mk_kp_bulan, tmt_mk_kp = :tmt_mk_kp,
        is_satker_luar = :is_satker_luar, satker_nama = :satker_nama, satker_kota = :satker_kota
        WHERE id = :id');
    $stmt->execute(array(
        ':nama' => $nama,
        ':gelar_depan' => ($gelarDepan !== '' ? $gelarDepan : null),
        ':gelar_belakang' => ($gelarBelakang !== '' ? $gelarBelakang : null),
        ':jk' => $jenisKelamin,
        ':alamat' => ($alamat !== '' ? $alamat : null),
        ':email' => ($email !== '' ? $email : null),
        ':gol_ruang' => ($golRuang !== '' ? $golRuang : '-'),
        ':jabatan' => $jabatan,
        ':unit_kerja' => ($unitKerja !== '' ? $unitKerja : null),
        ':atasan_id' => $atasanId,
        ':atasan_perbantuan_id' => $atasanPerbantuanId,
        ':is_atasan' => $isAtasan,
        ':is_verifikator' => $isVerifikator,
        ':is_admin' => $isAdmin,
        ':status_kepegawaian' => $statusKepegawaian,
        ':tanggal_mulai_kerja' => $tanggalMulaiKerja,
        ':tmt_pengangkatan' => $tmtPengangkatan,
        ':mk_kp_tahun' => $mkKp['tahun'],
        ':mk_kp_bulan' => $mkKp['bulan'],
        ':tmt_mk_kp' => $mkKp['tmt'],
        ':no_telepon' => ($noTelepon !== '' ? $noTelepon : null),
        ':is_pejabat' => $isPejabat,
        ':is_satker_luar' => $isSatkerLuar,
        ':satker_nama' => ($isSatkerLuar && $satkerNama !== '' ? $satkerNama : null),
        ':satker_kota' => ($isSatkerLuar && $satkerKota !== '' ? $satkerKota : null),
        ':id' => $id,
    ));

    // Nama di tabel sisa_cuti ikut diperbarui (dipakai di Kelola Sisa Cuti)
    $stmtNip = $db->prepare('SELECT nip FROM pegawai WHERE id = :id');
    $stmtNip->execute(array(':id' => $id));
    $rowNip = $stmtNip->fetch();
    if ($rowNip) {
        $db->prepare('UPDATE sisa_cuti SET nama = :nama WHERE nip = :nip')->execute(array(':nama' => $nama, ':nip' => $rowNip['nip']));
    }

    // Siapa pun yang dipilih sebagai Atasan Langsung otomatis berstatus
    // Atasan, supaya bisa membuka halaman Persetujuan Bawahan.
    if ($atasanId) {
        $stmtJadiAtasan = $db->prepare('UPDATE pegawai SET is_atasan = 1 WHERE id = :id');
        $stmtJadiAtasan->execute(array(':id' => $atasanId));
    }

    flash_set('success', 'Data pegawai berhasil diperbarui.');
    redirect('/superadmin/edit_pegawai.php?id=' . $id);
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $db->prepare('SELECT * FROM pegawai WHERE id = :id LIMIT 1');
$stmt->execute(array(':id' => $id));
$pegawai = $stmt->fetch();

if (!$pegawai) {
    flash_set('error', 'Data pegawai tidak ditemukan.');
    redirect('/superadmin/pegawai.php');
}

$stmtAtasan = $db->query('SELECT id, nama, jabatan FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0 ORDER BY nama ASC');
$daftarCalonAtasan = $stmtAtasan->fetchAll();

$masaKerja = masa_kerja_info($pegawai);
$jkNip = jenis_kelamin_dari_nip($pegawai['nip']);
$jkSaatIni = jenis_kelamin_pegawai($pegawai);
$infoBesar = info_cuti_besar($pegawai['nip']);

$pageTitle = 'Edit Pegawai';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
        <div>
            <h2 style="margin:0; color:var(--navy);"><?php echo e(nama_dengan_gelar($pegawai)); ?></h2>
            <p style="color:var(--abu-teks); margin:4px 0 0 0;">NIP <?php echo e($pegawai['nip']); ?> &middot; <?php echo e($pegawai['jabatan']); ?></p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <div style="border:1px solid var(--abu-border); border-radius:10px; padding:8px 14px;">
                <div style="font-size:12px; color:var(--abu-teks);">Masa Kerja</div>
                <strong style="color:var(--navy);"><?php echo e($masaKerja['teks']); ?></strong>
                <?php if (!empty($masaKerja['keterangan'])): ?><div style="font-size:11.5px; color:var(--abu-teks);"><?php echo e($masaKerja['keterangan']); ?></div>
                <?php elseif ($masaKerja['tanggal_acuan']): ?><div style="font-size:11.5px; color:var(--abu-teks);">sejak <?php echo e(format_tanggal_indo($masaKerja['tanggal_acuan'])); ?> (<?php echo e($masaKerja['sumber']); ?>)</div><?php endif; ?>
            </div>
            <div style="border:1px solid var(--abu-border); border-radius:10px; padding:8px 14px;">
                <div style="font-size:12px; color:var(--abu-teks);">Status Akun</div>
                <span class="badge <?php echo (int) $pegawai['status_aktif'] === 1 ? 'badge-success' : 'badge-secondary'; ?>"><?php echo (int) $pegawai['status_aktif'] === 1 ? 'Aktif' : 'Nonaktif'; ?></span>
            </div>
        </div>
    </div>
</div>

<form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php">
<?php csrf_field(); ?>
<input type="hidden" name="id" value="<?php echo (int) $pegawai['id']; ?>">

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Identitas Pegawai</h3>
    <div class="sicupal-card-grid" style="margin-bottom:0;">
        <div class="form-group">
            <label>Gelar Depan</label>
            <input type="text" name="gelar_depan" id="gelarDepan" value="<?php echo e($pegawai['gelar_depan']); ?>" placeholder="mis. Dr. / H. / Hj." oninput="sicupalPratinjauNama()">
        </div>
        <div class="form-group">
            <label>Nama <span style="color:var(--bahaya);">*</span></label>
            <input type="text" name="nama" id="namaPegawai" value="<?php echo e($pegawai['nama']); ?>" required oninput="sicupalPratinjauNama()">
        </div>
        <div class="form-group">
            <label>Gelar Belakang</label>
            <input type="text" name="gelar_belakang" id="gelarBelakang" value="<?php echo e($pegawai['gelar_belakang']); ?>" placeholder="mis. S.H., M.H." oninput="sicupalPratinjauNama()">
        </div>
    </div>
    <p style="font-size:12.5px; color:var(--abu-teks); margin:-6px 0 16px 0;">
        Tampil di formulir cuti sebagai: <strong id="pratinjauNama"><?php echo e(nama_dengan_gelar($pegawai)); ?></strong>
        &middot; <a href="#" onclick="sicupalPisahkanGelar(); return false;">Pisahkan gelar dari kolom Nama secara otomatis</a> (periksa hasilnya sebelum menyimpan).
    </p>

    <div class="sicupal-card-grid" style="margin-bottom:0;">
        <div class="form-group">
            <label>Jenis Kelamin</label>
            <select name="jenis_kelamin">
                <option value="" <?php echo empty($pegawai['jenis_kelamin']) ? 'selected' : ''; ?>>Otomatis dari NIP<?php echo $jkNip ? ' (' . e(label_jenis_kelamin($jkNip)) . ')' : ' (tidak terbaca)'; ?></option>
                <option value="L" <?php echo $pegawai['jenis_kelamin'] === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                <option value="P" <?php echo $pegawai['jenis_kelamin'] === 'P' ? 'selected' : ''; ?>>Perempuan</option>
            </select>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Menentukan hak Cuti Melahirkan (hanya pegawai perempuan).</p>
        </div>
        <div class="form-group">
            <label>Golongan / Ruang</label>
            <input type="text" name="gol_ruang" value="<?php echo e($pegawai['gol_ruang']); ?>" placeholder="mis. III/a">
        </div>
        <div class="form-group">
            <label>No. Telepon / WhatsApp</label>
            <input type="tel" name="no_telepon" value="<?php echo e($pegawai['no_telepon']); ?>" placeholder="08xxxxxxxxxx" pattern="[0-9+\s\-]{8,20}" title="Angka saja, mis. 081234567890">
        </div>
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" value="<?php echo e($pegawai['email']); ?>" autocomplete="off">
        </div>
    </div>
    <div class="form-group">
        <label>Alamat</label>
        <textarea name="alamat" rows="2" placeholder="Alamat tempat tinggal (otomatis jadi isian awal 'Alamat Selama Cuti')"><?php echo e($pegawai['alamat']); ?></textarea>
    </div>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Kepegawaian</h3>
    <?php
        $jabatanKecil = strtolower(trim($pegawai['jabatan']));
        $peranPejabatSaatIni = '';
        if ((int) $pegawai['is_pejabat'] === 1) {
            if (strpos($jabatanKecil, 'sekretaris') === 0) { $peranPejabatSaatIni = 'Sekretaris'; }
            elseif (strpos($jabatanKecil, 'ketua') === 0) { $peranPejabatSaatIni = 'Ketua'; }
        }
    ?>
    <div class="sicupal-card-grid" style="margin-bottom:0;">
        <div class="form-group">
            <label>Jabatan <span style="color:var(--bahaya);">*</span></label>
            <?php echo select_master_html('jabatan', daftar_master_jabatan(), $pegawai['jabatan'], true, '-- Pilih jabatan --'); ?>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Jabatan ini otomatis tercetak di Formulir Cuti. Daftar jabatan dikelola di Pengaturan &rsaquo; Master Jabatan.</p>
        </div>
        <div class="form-group">
            <label>Unit Kerja</label>
            <?php echo select_master_html('unit_kerja', daftar_master_unit_kerja(), $pegawai['unit_kerja'], false, '-- Pilih unit kerja --'); ?>
        </div>
    </div>

    <div class="sicupal-card-grid" style="margin-bottom:0;">
        <div class="form-group">
            <label>Pejabat Berwenang</label>
            <select name="peran_pejabat" id="pilihPejabat" onchange="sicupalSesuaikanJabatan(this.value)">
                <option value="" <?php echo $peranPejabatSaatIni === '' ? 'selected' : ''; ?>>Bukan Pejabat</option>
                <option value="Ketua" <?php echo $peranPejabatSaatIni === 'Ketua' ? 'selected' : ''; ?>>Ketua (memutuskan cuti PNS)</option>
                <option value="Sekretaris" <?php echo $peranPejabatSaatIni === 'Sekretaris' ? 'selected' : ''; ?>>Sekretaris (memutuskan cuti PPPK)</option>
            </select>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Hanya untuk pejabat yang memberi keputusan akhir cuti. Jabatan otomatis disesuaikan.</p>
        </div>
        <div class="form-group">
            <label>Atasan Langsung</label>
            <select name="atasan_id">
                <option value="">-- Tidak ada --</option>
                <?php foreach ($daftarCalonAtasan as $calon): ?>
                    <?php if ((int) $calon['id'] === (int) $pegawai['id']) { continue; } ?>
                    <option value="<?php echo (int) $calon['id']; ?>" <?php echo ((int) $pegawai['atasan_id'] === (int) $calon['id']) ? 'selected' : ''; ?>>
                        <?php echo e($calon['nama']); ?> (<?php echo e($calon['jabatan']); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label>Atasan Perbantuan <span style="font-weight:400; color:var(--abu-teks);">(opsional)</span></label>
        <select name="atasan_perbantuan_id">
            <option value="">-- Tidak ada --</option>
            <?php foreach ($daftarCalonAtasan as $calon): ?>
                <?php if ((int) $calon['id'] === (int) $pegawai['id']) { continue; } ?>
                <option value="<?php echo (int) $calon['id']; ?>" <?php echo ((int) $pegawai['atasan_perbantuan_id'] === (int) $calon['id']) ? 'selected' : ''; ?>>
                    <?php echo e($calon['nama']); ?> (<?php echo e($calon['jabatan']); ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Isi kalau pegawai sedang diperbantukan di unit/ruangan lain. Atasan di sana hanya mendapat pemberitahuan (aplikasi + WhatsApp) setelah surat cuti disetujui final oleh Ketua/Sekretaris, tidak ikut menyetujui. Kosongkan kalau perbantuan sudah berakhir.</p>
    </div>

    <div class="sicupal-card-grid" style="margin-bottom:0;">
        <div class="form-group">
            <label for="status_kepegawaian">Status Kepegawaian</label>
            <select name="status_kepegawaian" id="status_kepegawaian" onchange="document.getElementById('grup_tanggal_mulai_kerja').style.display = (this.value === 'PPPK') ? 'block' : 'none'; document.getElementById('grup_tmt_pengangkatan').style.display = (this.value === 'PNS') ? 'block' : 'none';">
                <option value="PNS" <?php echo $pegawai['status_kepegawaian'] !== 'PPPK' ? 'selected' : ''; ?>>PNS / Hakim (SE Sekma No. 13/2019)</option>
                <option value="PPPK" <?php echo $pegawai['status_kepegawaian'] === 'PPPK' ? 'selected' : ''; ?>>PPPK (SK Sekma No. 212/2024)</option>
            </select>
        </div>
        <div class="form-group" id="grup_tmt_pengangkatan" style="<?php echo $pegawai['status_kepegawaian'] === 'PPPK' ? 'display:none;' : ''; ?>">
            <label for="tmt_pengangkatan">TMT Pengangkatan (khusus PNS)</label>
            <input type="date" name="tmt_pengangkatan" id="tmt_pengangkatan" value="<?php echo e($pegawai['tmt_pengangkatan']); ?>">
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Opsional. Kosongkan kalau masa kerja cukup dihitung dari NIP.</p>
        </div>
        <div class="form-group" id="grup_tanggal_mulai_kerja" style="<?php echo $pegawai['status_kepegawaian'] === 'PPPK' ? '' : 'display:none;'; ?>">
            <label for="tanggal_mulai_kerja">Tanggal Mulai Kerja (khusus PPPK)</label>
            <input type="date" name="tanggal_mulai_kerja" id="tanggal_mulai_kerja" value="<?php echo e($pegawai['tanggal_mulai_kerja']); ?>">
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Dasar masa kerja PPPK (hak cuti tahunan SK 212/2024).</p>
        </div>
    </div>

    <?php echo form_masa_kerja_kp_html($pegawai); ?>

    <div class="form-group">
        <label style="display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_satker_luar" value="1" <?php echo (int) $pegawai['is_satker_luar'] === 1 ? 'checked' : ''; ?> style="width:auto;" onchange="document.getElementById('grupSatker').style.display = this.checked ? 'grid' : 'none';"> Satker Luar</label>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Untuk pejabat/pegawai dari satuan kerja lain (mis. Ketua PTUN tingkat pertama) yang mengajukan izin/cuti ke Ketua PTTUN. Akun ini hanya melihat menu pengajuan miliknya sendiri, tidak dianggap Ketua PTTUN, dan tidak masuk laporan pegawai internal.</p>
        <div id="grupSatker" class="sicupal-card-grid" style="margin:10px 0 0 26px; display:<?php echo (int) $pegawai['is_satker_luar'] === 1 ? 'grid' : 'none'; ?>;">
            <div class="form-group" style="margin:0;">
                <label>Nama Satker</label>
                <input type="text" name="satker_nama" value="<?php echo e($pegawai['satker_nama']); ?>" placeholder="Pengadilan Tata Usaha Negara Bandar Lampung">
            </div>
            <div class="form-group" style="margin:0;">
                <label>Kota Satker (dicetak di formulir)</label>
                <input type="text" name="satker_kota" value="<?php echo e($pegawai['satker_kota']); ?>" placeholder="Bandar Lampung">
                <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Formulir cuti pegawai ini bertanggal di kota ini (mis. "Bandar Lampung, 11 November 2026"). Kosongkan = ditebak dari jabatan.</p>
            </div>
        </div>
    </div>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Peran / Kapabilitas</h3>
    <div class="form-group">
        <label style="display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_atasan" value="1" <?php echo ((int) $pegawai['is_atasan'] === 1) ? 'checked' : ''; ?> style="width:auto;"> Atasan / Kasubbag</label>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Bisa memproses pengajuan cuti bawahan langsungnya di menu "Persetujuan Bawahan".</p>
    </div>
    <div class="form-group">
        <label style="display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_verifikator" value="1" <?php echo ((int) $pegawai['is_verifikator'] === 1) ? 'checked' : ''; ?> style="width:auto;"> Petugas Verifikasi Kepegawaian</label>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Memeriksa kelengkapan pengajuan cuti, Catat Cuti Manual, Arsip Formulir, Laporan.</p>
    </div>
    <div class="form-group">
        <label style="display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_admin" value="1" <?php echo ((int) $pegawai['is_admin'] === 1) ? 'checked' : ''; ?> style="width:auto;"> Superadmin</label>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Akses penuh: data pegawai, akun & password, sisa cuti, PLH, pengaturan sistem.</p>
    </div>

    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    <a href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php" class="btn btn-outline">Kembali ke Data Pegawai</a>
</div>
</form>

<script>
function sicupalPratinjauNama() {
    var d = document.getElementById('gelarDepan').value.trim();
    var n = document.getElementById('namaPegawai').value.trim();
    var b = document.getElementById('gelarBelakang').value.trim();
    var hasil = (d ? d + ' ' : '') + n;
    if (b) { hasil = hasil.replace(/[,\s]+$/, '') + ', ' + b; }
    document.getElementById('pratinjauNama').textContent = hasil;
}
function sicupalPisahkanGelar() {
    var inNama = document.getElementById('namaPegawai');
    var nama = inNama.value.trim();
    var depan = [];
    var cocok;
    // Gelar depan umum: Dr., Drs., Dra., Ir., Prof., H., Hj.
    while ((cocok = nama.match(/^(Prof\.|Dr\.|Drs\.|Dra\.|Ir\.|Hj\.|H\.)\s*/i))) {
        depan.push(cocok[1]);
        nama = nama.substring(cocok[0].length);
    }
    var belakang = '';
    var koma = nama.indexOf(',');
    if (koma > 0) {
        belakang = nama.substring(koma + 1).trim();
        nama = nama.substring(0, koma).trim();
    }
    if (depan.length) {
        var gd = document.getElementById('gelarDepan');
        gd.value = (gd.value ? gd.value + ' ' : '') + depan.join(' ');
    }
    if (belakang) {
        var gb = document.getElementById('gelarBelakang');
        gb.value = gb.value ? gb.value + ', ' + belakang : belakang;
    }
    inNama.value = nama;
    sicupalPratinjauNama();
}
function sicupalSesuaikanJabatan(peran) {
    if (peran === '') { return; }
    var sel = document.getElementById('pilih_jabatan');
    if (!sel) { return; }
    if (sel.value.toLowerCase().indexOf(peran.toLowerCase()) === 0) { return; }
    for (var i = 0; i < sel.options.length; i++) {
        if (sel.options[i].value.toLowerCase() === peran.toLowerCase()) {
            sel.selectedIndex = i;
            sel.onchange && sel.onchange();
            return;
        }
    }
    sel.value = '__baru__';
    sel.onchange && sel.onchange();
    var baru = document.getElementById('pilih_jabatan_baru');
    baru.value = peran;
    baru.focus();
}
</script>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Siklus Cuti Besar (5 tahun sekali)</h3>
    <table class="sicupal-table" style="margin-bottom:14px;">
        <tr><td style="width:240px; color:var(--abu-teks);">Cuti Besar terakhir (disetujui)</td><td><?php echo $infoBesar['terakhir'] ? e(format_tanggal_indo($infoBesar['terakhir'])) : 'Belum pernah'; ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Dihitung dari</td><td><?php echo e($infoBesar['sumber'] !== '' ? $infoBesar['sumber'] : '-'); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Hak Cuti Besar berikutnya</td><td><?php if ($infoBesar['berikutnya'] && $infoBesar['berikutnya'] <= date('Y-m-d')): ?><span class="badge badge-success">Sudah berhak</span> sejak <?php echo e(format_tanggal_indo($infoBesar['berikutnya'])); ?>
            <?php else: ?><strong><?php echo $infoBesar['berikutnya'] ? e(format_tanggal_indo($infoBesar['berikutnya'])) : '-'; ?></strong><?php endif; ?></td></tr>
    </table>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end;">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="reset_cuti_besar">
        <input type="hidden" name="id" value="<?php echo (int) $pegawai['id']; ?>">
        <div class="form-group" style="margin:0;">
            <label>Reset siklus mulai tanggal</label>
            <input type="date" name="acuan_cuti_besar" value="<?php echo e($pegawai['acuan_cuti_besar']); ?>">
        </div>
        <button type="submit" class="btn btn-outline">Simpan Reset</button>
    </form>
    <p style="font-size:12px; color:var(--abu-teks); margin-top:8px;">Siklus otomatis direset setiap kali Cuti Besar disetujui. Isi tanggal di atas hanya untuk Cuti Besar yang diambil sebelum memakai SICUPAL (isi tanggal selesai cuti besar tersebut). Kosongkan lalu simpan untuk menghapus reset manual.</p>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Tanda Tangan</h3>
    <?php echo panduan_ukuran_ttd_html(); ?>
    <?php if (!empty($pegawai['tanda_tangan']) && is_readable(UPLOAD_TTD_PATH . '/' . $pegawai['tanda_tangan'])): ?>
        <img src="<?php echo e(UPLOAD_TTD_URL . '/' . $pegawai['tanda_tangan']); ?>" alt="Tanda Tangan" style="max-width:220px; border:1px solid var(--abu-border); border-radius:8px; padding:8px; background:#fff; display:block; margin-bottom:16px;">
    <?php else: ?>
        <div class="sicupal-alert alert-warning">Pegawai ini belum punya tanda tangan tersimpan.</div>
    <?php endif; ?>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php" enctype="multipart/form-data">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="update_ttd">
        <input type="hidden" name="id" value="<?php echo (int) $pegawai['id']; ?>">
        <div class="form-group">
            <input type="file" name="tanda_tangan" accept=".jpg,.jpeg,.png" required>
        </div>
        <button type="submit" class="btn btn-primary">Simpan/Ganti Tanda Tangan</button>
    </form>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Reset Password</h3>
    <p style="color:var(--abu-teks); font-size:13.5px;">Gunakan ini kalau pegawai lupa password. Password lama langsung diganti tanpa perlu tahu password lama-nya.</p>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/edit_pegawai.php" onsubmit="return confirm('Reset password <?php echo e(addslashes($pegawai['nama'])); ?>? Password lama tidak bisa dipakai lagi setelah ini.');">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="reset_password">
        <input type="hidden" name="id" value="<?php echo (int) $pegawai['id']; ?>">
        <div class="form-group">
            <label>Password Baru (minimal 6 karakter)</label>
            <input type="text" name="password_baru" required minlength="6" placeholder="Ketik password baru, catat untuk disampaikan ke pegawai ybs">
        </div>
        <button type="submit" class="btn btn-danger">Reset Password</button>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>