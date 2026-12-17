<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();

    $nip = isset($_POST['nip']) ? trim($_POST['nip']) : '';
    $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $gelarDepan = isset($_POST['gelar_depan']) ? trim($_POST['gelar_depan']) : '';
    $gelarBelakang = isset($_POST['gelar_belakang']) ? trim($_POST['gelar_belakang']) : '';
    $jenisKelamin = (isset($_POST['jenis_kelamin']) && in_array($_POST['jenis_kelamin'], array('L', 'P'), true)) ? $_POST['jenis_kelamin'] : null;
    $alamat = isset($_POST['alamat']) ? trim($_POST['alamat']) : '';
    $statusKepegawaian = (isset($_POST['status_kepegawaian']) && $_POST['status_kepegawaian'] === 'PPPK') ? 'PPPK' : kode_status_pns();
    $tanggalMulaiKerja = (isset($_POST['tanggal_mulai_kerja']) && $_POST['tanggal_mulai_kerja'] !== '') ? $_POST['tanggal_mulai_kerja'] : null;
    $tmtPengangkatan = (isset($_POST['tmt_pengangkatan']) && $_POST['tmt_pengangkatan'] !== '') ? $_POST['tmt_pengangkatan'] : null;
    // v2.13: Masa kerja pada KP terakhir + TMT-nya (opsional)
    $mkKp = baca_input_mk_kp($_POST);
    $isSatkerLuar = isset($_POST['is_satker_luar']) ? 1 : 0;
    $jabatan = ambil_nilai_master_post('jabatan', 'master_jabatan');
    $unitKerja = ambil_nilai_master_post('unit_kerja', 'master_unit_kerja');
    $golRuang = isset($_POST['gol_ruang']) ? trim($_POST['gol_ruang']) : '-';
    $noTelepon = isset($_POST['no_telepon']) ? trim($_POST['no_telepon']) : null;
    $email = isset($_POST['email']) ? trim($_POST['email']) : null;
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $atasanId = (isset($_POST['atasan_id']) && $_POST['atasan_id'] !== '') ? (int) $_POST['atasan_id'] : null;
    $atasanPerbantuanId = (isset($_POST['atasan_perbantuan_id']) && $_POST['atasan_perbantuan_id'] !== '') ? (int) $_POST['atasan_perbantuan_id'] : null;
    $isPejabat = isset($_POST['is_pejabat']) ? 1 : 0;
    $isAtasan = isset($_POST['is_atasan']) ? 1 : 0;
    $isVerifikator = isset($_POST['is_verifikator']) ? 1 : 0;
    $isAdmin = isset($_POST['is_admin']) ? 1 : 0;

    // ---- Validasi ----
    $errors = array();
    if (!preg_match('/^[0-9]{8,25}$/', $nip)) {
        $errors[] = 'NIP wajib diisi angka, 8-25 digit.';
    }
    if ($nama === '' || $jabatan === '') {
        $errors[] = 'Nama dan Jabatan wajib diisi.';
    }
    // Password boleh kosong (diatur kemudian lewat Kelola Akun & Password);
    // kalau diisi, minimal 6 karakter.
    if ($password !== '' && strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter (atau kosongkan dulu).';
    }
    if ($email !== '' && $email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($isPejabat && $isSatkerLuar) {
        $errors[] = 'Satker Luar tidak bisa sekaligus Pejabat (Ketua/Sekretaris) PTTUN.';
    }
    if ($mkKp['error'] !== '') {
        $errors[] = $mkKp['error'];
    }

    if (empty($errors)) {
        $stmtCek = $db->prepare('SELECT id FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtCek->execute(array(':nip' => $nip));
        if ($stmtCek->fetch()) {
            $errors[] = 'NIP ini sudah terdaftar di sistem.';
        }
    }

    if (!empty($errors)) {
        flash_set('error', implode(' ', $errors));
        redirect('/superadmin/tambah_pegawai.php');
    }

    // Akun baru langsung dibuat dengan password ter-hash (bcrypt), tidak perlu
    // fallback plaintext karena ini bukan data lama peninggalan aplikasi sebelumnya.
    // Password kosong disimpan sebagai string kosong: akun belum bisa login
    // sampai Superadmin mengatur password lewat Kelola Akun & Password.
    $passwordHash = '';
    if ($password !== '') {
        $passwordHash = sicupal_password_hash($password, 10);
        if ($passwordHash === false) {
            flash_set('error', 'Gagal memproses password. Hubungi administrator sistem.');
            redirect('/superadmin/tambah_pegawai.php');
        }
    }

    $sql = "INSERT INTO pegawai
        (nip, nama, gelar_depan, gelar_belakang, jenis_kelamin, alamat, status_kepegawaian,
         tanggal_mulai_kerja, tmt_pengangkatan, mk_kp_tahun, mk_kp_bulan, tmt_mk_kp, is_satker_luar, satker_nama, satker_kota, status_aktif,
         jabatan, unit_kerja, gol_ruang, no_telepon, email, password,
         atasan_id, atasan_perbantuan_id, is_pejabat, is_atasan, is_admin, is_verifikator, peran)
        VALUES
        (:nip, :nama, :gelar_depan, :gelar_belakang, :jk, :alamat, :status_kepegawaian,
         :tanggal_mulai_kerja, :tmt_pengangkatan, :mk_kp_tahun, :mk_kp_bulan, :tmt_mk_kp, :is_satker_luar, :satker_nama, :satker_kota, 1,
         :jabatan, :unit_kerja, :gol_ruang, :no_telepon, :email, :password,
         :atasan_id, :atasan_perbantuan_id, :is_pejabat, :is_atasan, :is_admin, :is_verifikator, 'Pegawai')";
    $stmt = $db->prepare($sql);
    $stmt->execute(array(
        ':nip' => $nip,
        ':nama' => $nama,
        ':gelar_depan' => ($gelarDepan !== '' ? $gelarDepan : null),
        ':gelar_belakang' => ($gelarBelakang !== '' ? $gelarBelakang : null),
        ':jk' => ($jenisKelamin !== null ? $jenisKelamin : jenis_kelamin_dari_nip($nip)),
        ':alamat' => ($alamat !== '' ? $alamat : null),
        ':status_kepegawaian' => $statusKepegawaian,
        ':tanggal_mulai_kerja' => $tanggalMulaiKerja,
        ':tmt_pengangkatan' => $tmtPengangkatan,
        ':mk_kp_tahun' => $mkKp['tahun'],
        ':mk_kp_bulan' => $mkKp['bulan'],
        ':tmt_mk_kp' => $mkKp['tmt'],
        ':is_satker_luar' => $isSatkerLuar,
        ':satker_nama' => ($isSatkerLuar && ($t = tebak_satker_dari_jabatan($jabatan))) ? $t['nama'] : null,
        ':satker_kota' => ($isSatkerLuar && ($t = tebak_satker_dari_jabatan($jabatan))) ? $t['kota'] : null,
        ':jabatan' => $jabatan,
        ':unit_kerja' => ($unitKerja !== '' ? $unitKerja : null),
        ':gol_ruang' => ($golRuang !== '' ? $golRuang : '-'),
        ':no_telepon' => ($noTelepon !== '' ? $noTelepon : null),
        ':email' => ($email !== '' ? $email : null),
        ':password' => $passwordHash,
        ':atasan_id' => $atasanId,
        ':atasan_perbantuan_id' => $atasanPerbantuanId,
        ':is_pejabat' => $isPejabat,
        ':is_atasan' => $isAtasan,
        ':is_admin' => $isAdmin,
        ':is_verifikator' => $isVerifikator,
    ));

    // Otomatis buatkan baris sisa_cuti supaya pegawai baru langsung bisa
    // mengajukan cuti tanpa perlu langkah manual terpisah. Default 12 hari
    // cuti tahunan & 12 hari cuti sakit (bisa disesuaikan lagi lewat
    // Superadmin > Kelola Sisa Cuti).
    // Satker Luar tidak dibuatkan saldo: sisa cuti mereka dikelola satker asalnya.
    $stmtCekSisa = $db->prepare('SELECT id FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmtCekSisa->execute(array(':nip' => $nip));
    if (!$isSatkerLuar && !$stmtCekSisa->fetch()) {
        $stmtSisa = $db->prepare('INSERT INTO sisa_cuti (nama, nip, sisa_2023, sisa_2024, sisa_2025, sisa_cuti_sakit)
            VALUES (:nama, :nip, 0, 0, 12, 12)');
        $stmtSisa->execute(array(':nama' => $nama, ':nip' => $nip));
    }
    // Sisa cuti tahunan yang BENAR-BENAR dipakai aplikasi ada di tabel
    // rolling sisa_cuti_tahun (bukan kolom sisa_2025 di atas, itu cuma
    // untuk kompatibilitas lama).
    if (!$isSatkerLuar) {
        set_sisa_cuti_tahun($nip, (int) date('Y'), 12);
    }

    $pesanSukses = 'Pegawai baru "' . $nama . '" berhasil ditambahkan'
        . ($isSatkerLuar ? ' (Satker Luar: sisa cuti tidak dihitung di SICUPAL).' : ' beserta data sisa cutinya (default 12 hari).');
    if ($password === '') {
        $pesanSukses .= ' Password belum diisi: atur lewat menu Kelola Akun & Password sebelum pegawai bisa login.';
    }
    flash_set('success', $pesanSukses);
    redirect('/superadmin/pegawai.php');
}

$daftarCalonAtasan = $db->query('SELECT id, nama, jabatan FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0 ORDER BY nama ASC')->fetchAll();

$pageTitle = 'Tambah Pegawai Baru';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Tambah Pegawai Baru</h2>

    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/tambah_pegawai.php" autocomplete="off">
        <?php csrf_field(); ?>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>NIP</label>
                <input type="text" name="nip" required pattern="[0-9]{8,25}" placeholder="18 digit NIP">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Jenis Kelamin</label>
                <select name="jenis_kelamin">
                    <option value="">Otomatis dari NIP</option>
                    <option value="L">Laki-laki</option>
                    <option value="P">Perempuan</option>
                </select>
            </div>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Gelar Depan</label>
                <input type="text" name="gelar_depan" placeholder="mis. Dr. / H.">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Nama (tanpa gelar)</label>
                <input type="text" name="nama" required placeholder="Nama lengkap">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Gelar Belakang</label>
                <input type="text" name="gelar_belakang" placeholder="mis. S.H., M.H.">
            </div>
        </div>

        <div class="form-group">
            <label>Alamat</label>
            <textarea name="alamat" rows="2"></textarea>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Jabatan</label>
                <?php echo select_master_html('jabatan', daftar_master_jabatan(), '', true, '-- Pilih jabatan --'); ?>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Unit Kerja</label>
                <?php echo select_master_html('unit_kerja', daftar_master_unit_kerja(), '', false, '-- Pilih unit kerja --'); ?>
            </div>
        </div>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Status Kepegawaian</label>
                <select name="status_kepegawaian">
                    <option value="PNS">PNS / Hakim (SE Sekma No. 13/2019)</option>
                    <option value="PPPK">PPPK (SK Sekma No. 212/2024)</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>TMT Pengangkatan (PNS, opsional)</label>
                <input type="date" name="tmt_pengangkatan">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Tanggal Mulai Kerja (PPPK)</label>
                <input type="date" name="tanggal_mulai_kerja">
            </div>
        </div>

        <?php echo form_masa_kerja_kp_html(null); ?>

        <div class="sicupal-card-grid" style="margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Golongan/Ruang</label>
                <input type="text" name="gol_ruang" placeholder="Contoh: III/a">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>No. Telepon / WhatsApp</label>
                <input type="tel" name="no_telepon" placeholder="08xxxxxxxxxx" pattern="[0-9+\s\-]{8,20}" title="Angka saja, mis. 081234567890">
                <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Dipakai untuk notifikasi WhatsApp cuti.</p>
            </div>
        </div>

        <!-- Kolom jebakan: mencegah browser mengisi otomatis email/password milik Superadmin -->
        <input type="text" name="fake_user" style="display:none;" tabindex="-1" autocomplete="username">
        <input type="password" name="fake_pass" style="display:none;" tabindex="-1" autocomplete="current-password">

        <div class="form-group">
            <label>Email <span style="font-weight:400; color:var(--abu-teks);">(opsional)</span></label>
            <input type="email" name="email" value="" autocomplete="off" placeholder="Kosongkan jika belum ada">
        </div>

        <div class="form-group">
            <label>Password Awal <span style="font-weight:400; color:var(--abu-teks);">(opsional)</span></label>
            <input type="password" name="password" value="" minlength="6" autocomplete="new-password" placeholder="Kosongkan dulu, diatur nanti">
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Kalau dikosongkan, pegawai belum bisa login. Atur lewat menu Kelola Akun &amp; Password (bisa acak lalu dikirim lewat WA).</p>
        </div>

        <div class="form-group">
            <label>Atasan Langsung</label>
            <select name="atasan_id">
                <option value="">-- Tidak ada --</option>
                <?php foreach ($daftarCalonAtasan as $calon): ?>
                    <option value="<?php echo (int) $calon['id']; ?>"><?php echo e($calon['nama']); ?> (<?php echo e($calon['jabatan']); ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label>Atasan Perbantuan <span style="font-weight:400; color:var(--abu-teks);">(opsional)</span></label>
            <select name="atasan_perbantuan_id">
                <option value="">-- Tidak ada --</option>
                <?php foreach ($daftarCalonAtasan as $calon): ?>
                    <option value="<?php echo (int) $calon['id']; ?>"><?php echo e($calon['nama']); ?> (<?php echo e($calon['jabatan']); ?>)</option>
                <?php endforeach; ?>
            </select>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Isi kalau pegawai sedang diperbantukan di unit/ruangan lain. Atasan di sana hanya mendapat pemberitahuan setelah surat cuti disetujui final, tidak ikut menyetujui.</p>
        </div>

        <div class="sicupal-card" style="background:var(--bg-app); box-shadow:none; border-style:dashed;">
            <label style="margin-bottom:12px;">Peran / Kapabilitas (bisa dicentang lebih dari satu)</label>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-weight:400; display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_pejabat" value="1" style="width:auto;"> Pejabat (Ketua/Sekretaris)</label>
                <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Jadi pejabat berwenang final. Isi kolom Jabatan persis "Ketua" untuk alur PNS, atau "Sekretaris" untuk alur PPPK.</p>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-weight:400; display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_atasan" value="1" style="width:auto;"> Atasan / Kasubbag</label>
                <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Bisa memproses pengajuan cuti bawahan langsungnya di menu "Persetujuan Bawahan".</p>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-weight:400; display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_verifikator" value="1" style="width:auto;"> Petugas Verifikasi Kepegawaian</label>
                <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Bisa memeriksa kelengkapan pengajuan cuti masuk, pakai Catat Cuti Manual & Arsip Formulir. Cocok untuk staf kepegawaian.</p>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-weight:400; display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_satker_luar" value="1" style="width:auto;"> Satker Luar</label>
                <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Pegawai/pejabat satuan kerja lain (mis. Ketua PTUN) yang mengajukan izin/cuti ke Ketua PTTUN. Hanya melihat pengajuan miliknya sendiri.</p>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label style="font-weight:400; display:flex; align-items:center; gap:8px; margin-bottom:2px;"><input type="checkbox" name="is_admin" value="1" style="width:auto;"> Superadmin</label>
                <p style="font-size:12px; color:var(--abu-teks); margin:0 0 0 26px;">Akses penuh sistem. Berikan hati-hati, hanya untuk pengelola sistem.</p>
            </div>
        </div>

        <div style="margin-top:20px;">
            <button type="submit" class="btn btn-primary">Simpan Pegawai Baru</button>
            <a href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php" class="btn btn-outline">Batal</a>
        </div>
    </form>
</div>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
