<?php
/**
 * SICUPAL - superadmin/pengaturan.php
 *
 * Revisi v2 (poin 19): semua pengaturan yang dulu harus diubah di kode
 * (config/wa_config.php) sekarang bisa diubah dari sini:
 * - Token WAHA      : alamat server, API key (token), nama sesi, aktif/nonaktif
 * - Nomor WhatsApp  : cek status sesi WAHA, ganti nomor pengirim (logout +
 *                     scan QR / kode pairing), kirim pesan tes, dan ATUR ISI
 *                     PESAN WHATSAPP (template, tanpa membongkar kode)
 * - Master Data     : daftar jabatan & unit kerja untuk dropdown
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$db = get_db();
$tabValid = array('umum' => 'Umum', 'token' => 'Token WAHA', 'nomor_wa' => 'Nomor WhatsApp', 'master' => 'Master Jabatan & Unit Kerja');
$tab = (isset($_GET['tab']) && isset($tabValid[$_GET['tab']])) ? $_GET['tab'] : 'umum';
$sesiWa = rawurlencode(wa_cfg('session'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    // ------------------------------------------------------------ TOKEN WAHA
    if ($aksi === 'simpan_token') {
        $url = isset($_POST['wa_url']) ? rtrim(trim($_POST['wa_url']), '/') : '';
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            flash_set('error', 'Alamat server WAHA harus diawali http:// atau https://');
            redirect('/superadmin/pengaturan.php?tab=token');
        }
        $sesi = isset($_POST['wa_session']) ? trim($_POST['wa_session']) : '';
        if ($sesi !== '' && !preg_match('/^[A-Za-z0-9_-]{1,60}$/', $sesi)) {
            flash_set('error', 'Nama sesi hanya boleh huruf, angka, garis bawah, atau tanda minus.');
            redirect('/superadmin/pengaturan.php?tab=token');
        }
        pengaturan_set('wa_aktif', isset($_POST['wa_aktif']) ? '1' : '0');
        pengaturan_set('wa_url', $url);
        pengaturan_set('wa_session', $sesi !== '' ? $sesi : 'default');
        $tokenBaru = isset($_POST['wa_api_key_baru']) ? trim($_POST['wa_api_key_baru']) : '';
        if (isset($_POST['hapus_api_key'])) {
            pengaturan_set('wa_api_key', '');
        } elseif ($tokenBaru !== '') {
            pengaturan_set('wa_api_key', $tokenBaru);
        } elseif (pengaturan_get('wa_api_key', null) === null) {
            pengaturan_set('wa_api_key', wa_cfg('api_key')); // simpan nilai lama dari wa_config.php
        }
        flash_set('success', 'Pengaturan token & server WAHA berhasil disimpan.');
        redirect('/superadmin/pengaturan.php?tab=token');
    }

    // ------------------------------------------------------- NOMOR WHATSAPP
    if ($aksi === 'waha') {
        $perintah = isset($_POST['perintah']) ? $_POST['perintah'] : '';
        $hasil = null;
        $pesan = '';
        if ($perintah === 'start') {
            $hasil = waha_request('POST', '/api/sessions/' . $sesiWa . '/start');
            $pesan = 'Perintah mulai sesi dikirim.';
        } elseif ($perintah === 'restart') {
            $hasil = waha_request('POST', '/api/sessions/' . $sesiWa . '/restart');
            $pesan = 'Perintah restart sesi dikirim.';
        } elseif ($perintah === 'logout') {
            // Lepas nomor lama, lalu nyalakan lagi sesinya supaya siap scan QR nomor baru
            $hasil = waha_request('POST', '/api/sessions/' . $sesiWa . '/logout');
            if ($hasil['ok']) {
                waha_request('POST', '/api/sessions/' . $sesiWa . '/start');
                $pesan = 'Nomor lama sudah dilepas dari WAHA. Tunggu beberapa detik, lalu klik "Tampilkan QR" dan scan dengan WhatsApp nomor baru.';
            }
        } elseif ($perintah === 'qr') {
            $hasil = waha_request('GET', '/api/' . $sesiWa . '/auth/qr');
            if ($hasil['ok'] && $hasil['json'] && !empty($hasil['json']['data'])) {
                $_SESSION['waha_qr'] = array(
                    'mime' => !empty($hasil['json']['mimetype']) ? $hasil['json']['mimetype'] : 'image/png',
                    'data' => $hasil['json']['data'],
                    'waktu' => time(),
                );
                $pesan = 'QR berhasil diambil. Scan dalam 20-60 detik (WhatsApp > Perangkat Tertaut > Tautkan Perangkat).';
            } elseif ($hasil['ok']) {
                $hasil['ok'] = false;
                $pesan = 'WAHA tidak mengirim QR. Pastikan status sesi "SCAN_QR_CODE" (sesi belum tertaut ke nomor mana pun).';
            }
        } elseif ($perintah === 'kode') {
            $nomor = rapikan_nomor_wa(isset($_POST['nomor_pairing']) ? $_POST['nomor_pairing'] : '');
            if (strlen($nomor) < 10) {
                flash_set('error', 'Nomor WhatsApp untuk kode pairing tidak valid.');
                redirect('/superadmin/pengaturan.php?tab=nomor_wa');
            }
            $hasil = waha_request('POST', '/api/' . $sesiWa . '/auth/request-code', array('phoneNumber' => $nomor));
            if ($hasil['ok'] && $hasil['json'] && !empty($hasil['json']['code'])) {
                $_SESSION['waha_kode'] = array('kode' => $hasil['json']['code'], 'nomor' => $nomor, 'waktu' => time());
                $pesan = 'Kode pairing didapat. Di HP nomor baru: WhatsApp > Perangkat Tertaut > Tautkan dengan nomor telepon, lalu masukkan kode.';
            }
        } else {
            flash_set('error', 'Perintah tidak dikenal.');
            redirect('/superadmin/pengaturan.php?tab=nomor_wa');
        }

        if ($hasil && $hasil['ok']) {
            flash_set('success', $pesan);
        } else {
            $detail = $hasil ? ($hasil['error'] !== '' ? $hasil['error'] : 'HTTP ' . $hasil['http'] . ' ' . substr($hasil['mentah'], 0, 200)) : '';
            flash_set('error', ($pesan !== '' ? $pesan . ' ' : '') . 'WAHA menolak/tidak merespon. ' . $detail);
        }
        redirect('/superadmin/pengaturan.php?tab=nomor_wa');
    }

    if ($aksi === 'tes_wa') {
        $nomor = isset($_POST['nomor_tes']) ? trim($_POST['nomor_tes']) : '';
        $daftarTpl = wa_template_daftar();
        $kodeTes = (isset($_POST['template_tes']) && isset($daftarTpl[$_POST['template_tes']])) ? $_POST['template_tes'] : 'tes';
        if ($nomor === '') {
            flash_set('error', 'Nomor tujuan wajib diisi.');
        } elseif (!wa_cfg('aktif')) {
            flash_set('error', 'Notifikasi WA sedang nonaktif. Aktifkan dulu di tab Token WAHA.');
        } else {
            $teksTes = wa_render($kodeTes, wa_contoh_vars($kodeTes));
            if ($kodeTes !== 'tes') {
                $teksTes = "_[CONTOH PESAN - data fiktif]_\n\n" . $teksTes;
            }
            $hasil = waha_request('POST', '/api/sendText', array(
                'chatId' => rapikan_nomor_wa($nomor) . '@c.us',
                'text' => $teksTes,
                'session' => wa_cfg('session'),
            ));
            if ($hasil['ok']) {
                flash_set('success', 'Pesan tes (' . $daftarTpl[$kodeTes]['judul'] . ') terkirim ke ' . $nomor . '. Cek WhatsApp tujuan.');
            } else {
                flash_set('error', 'Pesan tes gagal: ' . ($hasil['error'] !== '' ? $hasil['error'] : 'HTTP ' . $hasil['http'] . ' ' . substr($hasil['mentah'], 0, 200)));
            }
        }
        redirect('/superadmin/pengaturan.php?tab=nomor_wa');
    }

    // ------------------------------------------------- ISI PESAN WHATSAPP
    if ($aksi === 'simpan_template' || $aksi === 'reset_template') {
        $daftarTpl = wa_template_daftar();
        $kodeTpl = isset($_POST['kode']) ? $_POST['kode'] : '';
        if (!isset($daftarTpl[$kodeTpl])) {
            flash_set('error', 'Template pesan tidak dikenal.');
            redirect('/superadmin/pengaturan.php?tab=nomor_wa#isi-pesan');
        }
        $judulTpl = $daftarTpl[$kodeTpl]['judul'];
        $kembali = '/superadmin/pengaturan.php?tab=nomor_wa&tpl=' . rawurlencode($kodeTpl) . '#tpl-' . $kodeTpl;

        if ($aksi === 'reset_template') {
            pengaturan_set('wa_tpl_' . $kodeTpl, '');
            flash_set('success', 'Isi pesan "' . $judulTpl . '" dikembalikan ke teks bawaan.');
            redirect($kembali);
        }

        $isi = isset($_POST['isi']) ? str_replace(array("\r\n", "\r"), "\n", (string) $_POST['isi']) : '';
        $isi = rtrim($isi);
        if (trim($isi) === '') {
            flash_set('error', 'Isi pesan tidak boleh kosong. Gunakan tombol "Kembalikan ke Bawaan" kalau ingin memakai teks awal.');
            redirect($kembali);
        }
        if (strlen($isi) > 4000) {
            flash_set('error', 'Isi pesan terlalu panjang (maksimal 4000 karakter).');
            redirect($kembali);
        }
        $kurang = array();
        foreach ($daftarTpl[$kodeTpl]['wajib'] as $vWajib) {
            if (strpos($isi, '{' . $vWajib . '}') === false) {
                $kurang[] = '{' . $vWajib . '}';
            }
        }
        if ($kurang) {
            flash_set('error', 'Isi pesan "' . $judulTpl . '" wajib memuat ' . implode(', ', $kurang) . '. Perubahan belum disimpan.');
            redirect($kembali);
        }
        // Sama dengan bawaan -> simpan kosong supaya ikut teks bawaan versi terbaru
        pengaturan_set('wa_tpl_' . $kodeTpl, $isi === $daftarTpl[$kodeTpl]['bawaan'] ? '' : $isi);
        $asing = wa_template_variabel_asing($kodeTpl, $isi);
        if ($asing) {
            flash_set('warning', 'Isi pesan "' . $judulTpl . '" disimpan, tetapi ' . implode(', ', $asing)
                . ' tidak dikenal untuk pesan ini sehingga akan terkirim apa adanya. Periksa ejaan variabelnya.');
        } else {
            flash_set('success', 'Isi pesan "' . $judulTpl . '" berhasil disimpan.');
        }
        redirect($kembali);
    }

    // --------------------------------------------------------- MASTER DATA
    if (in_array($aksi, array('master_tambah', 'master_urutan', 'master_hapus', 'master_ganti_nama'), true)) {
        $jenisMaster = (isset($_POST['jenis_master']) && $_POST['jenis_master'] === 'unit') ? 'unit' : 'jabatan';
        $tabel = $jenisMaster === 'unit' ? 'master_unit_kerja' : 'master_jabatan';
        $kolomPegawai = $jenisMaster === 'unit' ? 'unit_kerja' : 'jabatan';

        if ($aksi === 'master_tambah') {
            $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
            if ($nama === '') {
                flash_set('error', 'Nama wajib diisi.');
            } else {
                master_tambah_kalau_belum($tabel, $nama);
                if (isset($_POST['urutan']) && $_POST['urutan'] !== '') {
                    $db->prepare("UPDATE `$tabel` SET urutan = :u WHERE nama = :n")->execute(array(':u' => (int) $_POST['urutan'], ':n' => $nama));
                }
                flash_set('success', '"' . $nama . '" ditambahkan ke daftar ' . ($jenisMaster === 'unit' ? 'unit kerja' : 'jabatan') . '.');
            }
        } elseif ($aksi === 'master_urutan') {
            $urutan = isset($_POST['urutan']) && is_array($_POST['urutan']) ? $_POST['urutan'] : array();
            $stmt = $db->prepare("UPDATE `$tabel` SET urutan = :u WHERE id = :id");
            foreach ($urutan as $idM => $u) {
                $stmt->execute(array(':u' => (int) $u, ':id' => (int) $idM));
            }
            flash_set('success', 'Urutan disimpan. Data Pegawai & laporan akan mengikuti urutan ini.');
        } elseif ($aksi === 'master_ganti_nama') {
            $idM = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            $namaBaru = isset($_POST['nama_baru']) ? trim($_POST['nama_baru']) : '';
            $row = $db->prepare("SELECT nama FROM `$tabel` WHERE id = :id");
            $row->execute(array(':id' => $idM));
            $lama = $row->fetch();
            if ($lama && $namaBaru !== '') {
                try {
                    $db->prepare("UPDATE `$tabel` SET nama = :b WHERE id = :id")->execute(array(':b' => $namaBaru, ':id' => $idM));
                    $upd = $db->prepare("UPDATE pegawai SET `$kolomPegawai` = :b WHERE TRIM(`$kolomPegawai`) = :l");
                    $upd->execute(array(':b' => $namaBaru, ':l' => trim($lama['nama'])));
                    flash_set('success', 'Nama diganti. ' . $upd->rowCount() . ' data pegawai ikut diperbarui.');
                } catch (PDOException $e) {
                    flash_set('error', 'Gagal mengganti nama (mungkin nama tersebut sudah ada di daftar).');
                }
            }
        } elseif ($aksi === 'master_hapus') {
            $idM = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            $row = $db->prepare("SELECT nama FROM `$tabel` WHERE id = :id");
            $row->execute(array(':id' => $idM));
            $data = $row->fetch();
            if ($data) {
                $cek = $db->prepare("SELECT COUNT(*) AS jml FROM pegawai WHERE TRIM(`$kolomPegawai`) = :n");
                $cek->execute(array(':n' => trim($data['nama'])));
                $dipakai = (int) $cek->fetch()['jml'];
                if ($dipakai > 0) {
                    flash_set('error', '"' . $data['nama'] . '" masih dipakai ' . $dipakai . ' pegawai, tidak bisa dihapus. Ganti dulu jabatan/unit kerja pegawai tsb.');
                } else {
                    $db->prepare("DELETE FROM `$tabel` WHERE id = :id")->execute(array(':id' => $idM));
                    flash_set('success', '"' . $data['nama'] . '" dihapus dari daftar.');
                }
            }
        }
        redirect('/superadmin/pengaturan.php?tab=master');
    }

    redirect('/superadmin/pengaturan.php?tab=' . $tab);
}

// =================================================================== DATA TAMPILAN
$pageTitle = 'Pengaturan Sistem';

$statusSesi = null;
if ($tab === 'nomor_wa' && wa_cfg('url') !== '') {
    $statusSesi = waha_request('GET', '/api/sessions/' . $sesiWa, null, 6);
}
$daftarTemplateWa = wa_template_daftar();
$tplTerbuka = (isset($_GET['tpl']) && isset($daftarTemplateWa[$_GET['tpl']])) ? $_GET['tpl'] : '';
$contohTemplateWa = array();
$variabelTemplateWa = array();
foreach ($daftarTemplateWa as $kodeT => $tpl) {
    $contohTemplateWa[$kodeT] = array_merge(array('nama_aplikasi' => APP_NAME, 'link_aplikasi' => rtrim(BASE_URL, '/') . '/'), wa_contoh_vars($kodeT));
    $variabelTemplateWa[$kodeT] = array_keys($tpl['variabel']);
}
$qrTampil = (!empty($_SESSION['waha_qr']) && (time() - $_SESSION['waha_qr']['waktu']) < 90) ? $_SESSION['waha_qr'] : null;
$kodeTampil = (!empty($_SESSION['waha_kode']) && (time() - $_SESSION['waha_kode']['waktu']) < 180) ? $_SESSION['waha_kode'] : null;
unset($_SESSION['waha_qr'], $_SESSION['waha_kode']);

require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card" style="padding:12px 16px;">
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php foreach ($tabValid as $k => $lbl): $aktif = ($tab === $k); ?>
            <a href="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=<?php echo e($k); ?>" style="padding:7px 16px; border-radius:999px; font-size:13px; font-weight:600; text-decoration:none; background:<?php echo $aktif ? 'var(--navy)' : 'var(--bg-app)'; ?>; color:<?php echo $aktif ? '#fff' : 'var(--abu-teks)'; ?>;"><?php echo e($lbl); ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($tab === 'umum'): ?>
<?php
$jmlAtasan = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE is_atasan = 1 AND status_aktif = 1')->fetch()['jml'];
$jmlVerifikator = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE is_verifikator = 1 AND status_aktif = 1')->fetch()['jml'];
$jmlSuperadmin = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE is_admin = 1 AND status_aktif = 1')->fetch()['jml'];
$jmlSatker = (int) $db->query('SELECT COUNT(*) AS jml FROM pegawai WHERE is_satker_luar = 1 AND status_aktif = 1')->fetch()['jml'];
?>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Informasi Aplikasi</h2>
    <table class="sicupal-table">
        <tr><td style="width:220px; color:var(--abu-teks);">Nama Aplikasi</td><td><?php echo e(APP_NAME); ?> &mdash; <?php echo e(APP_FULLNAME); ?></td></tr>
        <tr><td style="color:var(--abu-teks);">Pengembang</td><td><?php echo e(APP_PENGEMBANG_BARIS1); ?><br><strong><?php echo e(APP_PENGEMBANG_BARIS2); ?></strong></td></tr>
        <tr><td style="color:var(--abu-teks);">Versi</td><td><?php echo e(APP_VERSION); ?> (skema database v<?php echo (int) SICUPAL_SKEMA_VERSI; ?>)</td></tr>
        <tr><td style="color:var(--abu-teks);">Mode Aplikasi</td><td><span class="badge <?php echo (APP_ENV === 'production') ? 'badge-success' : 'badge-warning'; ?>"><?php echo e(APP_ENV); ?></span>
            <?php if (APP_ENV !== 'production'): ?><br><small style="color:var(--abu-teks);">Ubah ke 'production' di config/config.php sebelum dipakai resmi.</small><?php endif; ?>
        </td></tr>
        <tr><td style="color:var(--abu-teks);">Notifikasi WhatsApp</td><td><span class="badge <?php echo wa_cfg('aktif') ? 'badge-success' : 'badge-secondary'; ?>"><?php echo wa_cfg('aktif') ? 'Aktif' : 'Nonaktif'; ?></span> &middot; <a href="?tab=token">ubah</a></td></tr>
        <tr><td style="color:var(--abu-teks);">Batas Waktu Sesi</td><td><?php echo (int) (SESSION_LIFETIME / 60); ?> menit tidak aktif</td></tr>
        <tr><td style="color:var(--abu-teks);">Batas Ukuran Upload</td><td><?php echo (int) (MAX_UPLOAD_SIZE / 1024 / 1024); ?> MB, format: <?php echo e(ALLOWED_UPLOAD_EXT); ?></td></tr>
    </table>
</div>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Ringkasan Peran Pengguna Aktif</h2>
    <div class="sicupal-card-grid">
        <div class="stat-card"><div class="icon-badge blue"><?php echo icon('users-check'); ?></div><div><div class="stat-value"><?php echo $jmlAtasan; ?></div><div class="stat-label">Atasan</div></div></div>
        <div class="stat-card"><div class="icon-badge yellow"><?php echo icon('check-circle'); ?></div><div><div class="stat-value"><?php echo $jmlVerifikator; ?></div><div class="stat-label">Verifikator Kepegawaian</div></div></div>
        <div class="stat-card"><div class="icon-badge red"><?php echo icon('settings'); ?></div><div><div class="stat-value"><?php echo $jmlSuperadmin; ?></div><div class="stat-label">Superadmin</div></div></div>
        <div class="stat-card"><div class="icon-badge purple"><?php echo icon('users'); ?></div><div><div class="stat-value"><?php echo $jmlSatker; ?></div><div class="stat-label">Satker Luar</div></div></div>
    </div>
    <p style="margin-top:16px;"><a href="<?php echo e(BASE_URL); ?>/superadmin/pegawai.php">Kelola peran per pegawai di Data Pegawai &rarr;</a> &middot; <a href="<?php echo e(BASE_URL); ?>/superadmin/kelola_akun.php">Kelola akun &amp; password &rarr;</a></p>
</div>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Jenis Cuti yang Berlaku</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;"><strong>PNS</strong> (PP 11/2017 jo. PP 17/2020, SE Sekma No. 13 Tahun 2019): Tahunan, Besar, Sakit, Melahirkan, Alasan Penting &mdash; diputuskan Ketua.<br>
    <strong>PPPK</strong> (PP 49/2018, Keputusan Sekma No. 212/SEK/SK.KP5.3/II/2024): Tahunan, Sakit, Melahirkan &mdash; diputuskan Sekretaris, memakai formulir Lampiran II SK 212/2024.</p>
    <div style="overflow-x:auto;">
    <table class="sicupal-table" style="font-size:13px;">
        <thead><tr><th style="width:150px;">Jenis Cuti</th><th>Aturan yang diterapkan SICUPAL</th><th style="width:150px;">Bila dilanggar</th></tr></thead>
        <tbody>
            <tr><td><strong>Tahunan</strong></td><td>12 hari kerja/tahun, berlaku setelah masa kerja 1 tahun. PNS: sisa tahun lalu dibawa paling banyak 6 hari kerja; sisa 2 tahun lalu hanya bila ditangguhkan. PPPK: sesuai masa perjanjian kerja (SK 212/2024).</td><td>Sisa kurang: ditolak. Masa kerja &lt; 1 tahun: peringatan.</td></tr>
            <tr><td><strong>Sakit</strong></td><td><strong>Tidak dibatasi sisa cuti.</strong> &ldquo;Sisa Cuti Sakit&rdquo; (14 hari) hanya hitungan: hari sakit di atasnya tetap boleh diambil tetapi ditandai <em>berpengaruh pada tunjangan kinerja</em>. Lebih dari 14 hari wajib surat dokter pemerintah. PNS paling lama 1 tahun + 6 bulan; PPPK paling lama 1 bulan/30 hari kerja kumulatif per tahun.</td><td>PNS &gt; 1,5 tahun: ditolak. Lainnya: peringatan.</td></tr>
            <tr><td><strong>Melahirkan</strong></td><td>Paling lama 3 bulan, hanya pegawai perempuan (anak ke-1 s.d. ke-3).</td><td>Ditolak.</td></tr>
            <tr><td><strong>Alasan Penting</strong></td><td>Paling lama 1 bulan (PP 11/2017 Pasal 330). Wajib dokumen pendukung.</td><td>Ditolak.</td></tr>
            <tr><td><strong>Besar</strong></td><td>Masa kerja paling singkat 5 tahun dan 5 tahun sekali; paling lama 3 bulan; tidak berhak cuti tahunan di tahun yang sama.</td><td>Ditolak (tahunan di tahun yang sama: peringatan).</td></tr>
        </tbody>
    </table>
    </div>
</div>

<?php elseif ($tab === 'token'): ?>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Token &amp; Server WAHA</h2>
    <p style="color:var(--abu-teks); font-size:13.5px; margin-top:-6px;">Tidak perlu lagi mengubah <code>config/wa_config.php</code>. Nilai di sini otomatis dipakai untuk semua notifikasi WhatsApp.</p>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=token" autocomplete="off">
        <?php csrf_field(); ?>
        <input type="hidden" name="aksi" value="simpan_token">
        <div class="form-group">
            <label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="wa_aktif" value="1" <?php echo wa_cfg('aktif') ? 'checked' : ''; ?> style="width:auto;"> Aktifkan notifikasi WhatsApp</label>
        </div>
        <div class="sicupal-card-grid" style="margin-bottom:0;">
            <div class="form-group">
                <label>Alamat Server WAHA</label>
                <input type="text" name="wa_url" value="<?php echo e(wa_cfg('url')); ?>" placeholder="http://192.168.1.10:3000">
            </div>
            <div class="form-group">
                <label>Nama Sesi WAHA</label>
                <input type="text" name="wa_session" value="<?php echo e(wa_cfg('session')); ?>" placeholder="default">
            </div>
        </div>
        <div class="form-group">
            <label>Token / API Key WAHA</label>
            <?php $tokenLama = wa_cfg('api_key'); ?>
            <p style="font-size:13px; margin:0 0 6px 0;">Token saat ini: <code><?php echo $tokenLama !== '' ? e(str_repeat('•', max(4, strlen($tokenLama) - 4)) . substr($tokenLama, -4)) : '(kosong)'; ?></code></p>
            <input type="password" name="wa_api_key_baru" placeholder="Ketik token baru (kosongkan kalau tidak diganti)" autocomplete="new-password">
            <label style="display:flex; align-items:center; gap:8px; font-weight:400; margin-top:6px;"><input type="checkbox" name="hapus_api_key" value="1" style="width:auto;"> Hapus token (WAHA tanpa autentikasi)</label>
            <p style="font-size:12px; color:var(--abu-teks); margin-top:4px;">Token = nilai <code>WAHA_API_KEY</code> pada instalasi WAHA. Dikirim sebagai header <code>X-Api-Key</code>.</p>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="?tab=nomor_wa" class="btn btn-outline">Cek Koneksi &amp; Nomor WA &rarr;</a>
    </form>
</div>

<?php elseif ($tab === 'nomor_wa'): ?>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Nomor WhatsApp Pengirim</h2>
    <p style="color:var(--abu-teks); font-size:13.5px; margin-top:-6px;">Nomor pengirim notifikasi adalah nomor WhatsApp yang tertaut ke sesi <strong><?php echo e(wa_cfg('session')); ?></strong> di server WAHA. Untuk mengganti nomor: lepas nomor lama, lalu tautkan nomor baru dengan scan QR atau kode pairing.</p>
    <?php if (wa_cfg('url') === ''): ?>
        <div class="sicupal-alert alert-warning"><?php echo icon('alert-circle'); ?><div>Alamat server WAHA belum diisi. Isi dulu di tab <a href="?tab=token">Token WAHA</a>.</div></div>
    <?php else: ?>
        <?php
            $info = $statusSesi && $statusSesi['json'] ? $statusSesi['json'] : null;
            $status = $info && isset($info['status']) ? $info['status'] : null;
            $nomorTertaut = ($info && !empty($info['me']['id'])) ? preg_replace('/@.*$/', '', $info['me']['id']) : null;
            $namaWa = ($info && !empty($info['me']['pushName'])) ? $info['me']['pushName'] : null;
            $warna = array('WORKING' => 'badge-success', 'SCAN_QR_CODE' => 'badge-warning', 'STARTING' => 'badge-info', 'STOPPED' => 'badge-secondary', 'FAILED' => 'badge-danger');
        ?>
        <table class="sicupal-table" style="margin-bottom:16px;">
            <tr><td style="width:220px; color:var(--abu-teks);">Server</td><td><?php echo e(wa_cfg('url')); ?></td></tr>
            <tr><td style="color:var(--abu-teks);">Status Sesi</td><td>
                <?php if ($status): ?>
                    <span class="badge <?php echo isset($warna[$status]) ? $warna[$status] : 'badge-secondary'; ?>"><?php echo e($status); ?></span>
                    <?php if ($status === 'WORKING'): ?> Siap mengirim pesan.<?php elseif ($status === 'SCAN_QR_CODE'): ?> Menunggu nomor ditautkan (scan QR / kode pairing).<?php elseif ($status === 'STOPPED'): ?> Sesi berhenti, klik "Mulai Sesi".<?php endif; ?>
                <?php else: ?>
                    <span class="badge badge-danger">Tidak terhubung</span>
                    <span style="font-size:12.5px; color:var(--abu-teks);"><?php echo e($statusSesi ? ($statusSesi['error'] !== '' ? $statusSesi['error'] : 'HTTP ' . $statusSesi['http']) : ''); ?></span>
                <?php endif; ?>
            </td></tr>
            <tr><td style="color:var(--abu-teks);">Nomor Tertaut Saat Ini</td><td><?php echo $nomorTertaut ? '<strong>+' . e($nomorTertaut) . '</strong>' . ($namaWa ? ' (' . e($namaWa) . ')' : '') : '-'; ?></td></tr>
        </table>

        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
            <a href="?tab=nomor_wa" class="btn btn-outline">Segarkan Status</a>
            <?php foreach (array('start' => 'Mulai Sesi', 'restart' => 'Restart Sesi', 'qr' => 'Tampilkan QR') as $cmd => $lbl): ?>
            <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="margin:0;">
                <?php csrf_field(); ?><input type="hidden" name="aksi" value="waha"><input type="hidden" name="perintah" value="<?php echo e($cmd); ?>">
                <button type="submit" class="btn btn-outline"><?php echo e($lbl); ?></button>
            </form>
            <?php endforeach; ?>
            <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="margin:0;" onsubmit="return confirm('Lepas nomor WhatsApp yang sekarang tertaut? Notifikasi berhenti terkirim sampai nomor baru ditautkan.');">
                <?php csrf_field(); ?><input type="hidden" name="aksi" value="waha"><input type="hidden" name="perintah" value="logout">
                <button type="submit" class="btn btn-danger">Ganti Nomor (Lepas Nomor Lama)</button>
            </form>
        </div>

        <?php if ($qrTampil): ?>
        <div style="border:1px dashed var(--navy-mid); border-radius:12px; padding:16px; margin-top:14px; text-align:center;">
            <img src="data:<?php echo e($qrTampil['mime']); ?>;base64,<?php echo e($qrTampil['data']); ?>" alt="QR WhatsApp" style="width:260px; height:260px; image-rendering:pixelated;">
            <p style="font-size:13px; color:var(--abu-teks);">Buka WhatsApp di HP nomor baru &rsaquo; <strong>Perangkat Tertaut</strong> &rsaquo; <strong>Tautkan Perangkat</strong>, lalu scan QR ini. QR kedaluwarsa dalam &plusmn;20&ndash;60 detik; klik "Tampilkan QR" lagi kalau gagal.</p>
        </div>
        <?php endif; ?>
        <?php if ($kodeTampil): ?>
        <div style="border:1px dashed var(--navy-mid); border-radius:12px; padding:16px; margin-top:14px; text-align:center;">
            <div style="font-size:13px; color:var(--abu-teks);">Kode pairing untuk +<?php echo e($kodeTampil['nomor']); ?></div>
            <div style="font-size:30px; font-weight:800; letter-spacing:.15em; color:var(--navy);"><?php echo e($kodeTampil['kode']); ?></div>
        </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-top:16px;">
            <?php csrf_field(); ?><input type="hidden" name="aksi" value="waha"><input type="hidden" name="perintah" value="kode">
            <div class="form-group" style="margin:0;">
                <label>Alternatif tanpa scan: kode pairing untuk nomor</label>
                <input type="text" name="nomor_pairing" placeholder="08xxxxxxxxxx">
            </div>
            <button type="submit" class="btn btn-outline">Minta Kode Pairing</button>
        </form>
    <?php endif; ?>
</div>

<div class="sicupal-card">
    <h3 style="margin-top:0; color:var(--navy);">Kirim Pesan Tes</h3>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end;">
        <?php csrf_field(); ?><input type="hidden" name="aksi" value="tes_wa">
        <div class="form-group" style="margin:0;">
            <label>Nomor tujuan</label>
            <input type="text" name="nomor_tes" placeholder="08xxxxxxxxxx" required>
        </div>
        <div class="form-group" style="margin:0; min-width:260px;">
            <label>Isi pesan</label>
            <select name="template_tes">
                <option value="tes">Pesan tes biasa</option>
                <?php $grupOpt = null; foreach ($daftarTemplateWa as $kodeT => $tpl): if ($kodeT === 'tes') { continue; } ?>
                <?php if ($tpl['grup'] !== $grupOpt): if ($grupOpt !== null) { echo '</optgroup>'; } $grupOpt = $tpl['grup']; ?><optgroup label="<?php echo e($tpl['grup']); ?>"><?php endif; ?>
                <option value="<?php echo e($kodeT); ?>"><?php echo e('Contoh: ' . $tpl['judul']); ?></option>
                <?php endforeach; ?><?php if ($grupOpt !== null) { echo '</optgroup>'; } ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Kirim Tes</button>
        <a href="<?php echo e(BASE_URL); ?>/superadmin/test_wa.php" class="btn btn-outline">Diagnostik Lengkap</a>
    </form>
    <p style="font-size:12px; color:var(--abu-teks); margin:8px 0 0 0;">Pilih "Contoh: ..." untuk melihat langsung di WhatsApp tampilan isi pesan yang sudah Anda atur di bawah (memakai data fiktif).</p>
</div>

<div class="sicupal-card" id="isi-pesan">
    <h2 style="margin-top:0; color:var(--navy);">Isi Pesan WhatsApp</h2>
    <p style="color:var(--abu-teks); font-size:13.5px; margin-top:-6px;">Atur kata-kata setiap pesan WhatsApp yang dikirim SICUPAL tanpa mengubah kode program. Setiap penerima (Petugas Verifikasi, Atasan, Ketua, Sekretaris, pemohon, PLH, dst.) punya pesannya sendiri. Klik nama pesan untuk membuka editornya.</p>
    <div class="sicupal-alert alert-info" style="margin-bottom:14px;"><?php echo icon('info-circle'); ?><div style="font-size:13px;">
        <strong>Cara menulis:</strong> ketik teks biasa, lalu sisipkan data otomatis dengan <code>{nama_variabel}</code> (klik tombol variabel untuk menyisipkan di posisi kursor).
        Baris yang variabelnya <strong>kosong otomatis dihilangkan</strong> (mis. baris Nomor Surat bila nomor belum diisi).
        Format WhatsApp: <code>*tebal*</code>, <code>_miring_</code>, <code>~coret~</code>.
    </div></div>

    <?php $grupSebelum = null; foreach ($daftarTemplateWa as $kodeT => $tpl):
        $teksT = str_replace(array("\r\n", "\r"), "\n", wa_template_get($kodeT));
        if ($tpl['grup'] !== $grupSebelum): $grupSebelum = $tpl['grup']; ?>
    <h3 style="margin:18px 0 8px 0; font-size:14px; color:var(--navy); text-transform:uppercase; letter-spacing:.04em;"><?php echo e($tpl['grup']); ?></h3>
    <?php endif;
        $diubahT = wa_template_diubah($kodeT);
        $terbuka = ($tplTerbuka === $kodeT);
    ?>
    <details id="tpl-<?php echo e($kodeT); ?>" class="wa-tpl" <?php echo $terbuka ? 'open' : ''; ?> style="border:1px solid #dbe1ea; border-radius:12px; margin-bottom:10px; background:#fff;">
        <summary style="padding:12px 16px; cursor:pointer; font-weight:700; color:var(--navy); display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <?php echo e($tpl['judul']); ?>
            <span class="badge <?php echo $diubahT ? 'badge-info' : 'badge-secondary'; ?>" style="font-weight:600;"><?php echo $diubahT ? 'Sudah diubah' : 'Teks bawaan'; ?></span>
        </summary>
        <div style="padding:0 16px 16px 16px;">
            <p style="font-size:13px; color:var(--abu-teks); margin:0 0 10px 0;"><?php echo e($tpl['keterangan']); ?></p>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:14px; align-items:start;">
                <div>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="margin:0;">
                        <?php csrf_field(); ?><input type="hidden" name="aksi" value="simpan_template"><input type="hidden" name="kode" value="<?php echo e($kodeT); ?>">
                        <textarea name="isi" class="wa-tpl-isi" data-kode="<?php echo e($kodeT); ?>" rows="<?php echo max(6, min(26, substr_count($teksT, "\n") + 3)); ?>" maxlength="4000" style="width:100%; font-family:Consolas, 'Courier New', monospace; font-size:13px; line-height:1.45;"><?php echo e($teksT); ?></textarea>
                        <div style="margin:8px 0 4px 0; font-size:12px; color:var(--abu-teks);">Variabel (klik untuk menyisipkan)<?php echo $tpl['wajib'] ? ' &mdash; wajib ada: <strong>' . e('{' . implode('}, {', $tpl['wajib']) . '}') . '</strong>' : ''; ?>:</div>
                        <div style="display:flex; flex-wrap:wrap; gap:5px; margin-bottom:10px;">
                            <?php foreach ($tpl['variabel'] as $namaV => $ketV): ?>
                            <button type="button" class="wa-var" data-var="<?php echo e($namaV); ?>" title="<?php echo e($ketV); ?>" style="border:1px solid #c7d4ec; background:#e6ecf7; color:#0D2757; border-radius:999px; padding:3px 10px; font-size:12px; cursor:pointer; font-family:Consolas, monospace;">{<?php echo e($namaV); ?>}</button>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-primary">Simpan Isi Pesan</button>
                    </form>
                    <?php if ($diubahT): ?>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=nomor_wa" style="margin:8px 0 0 0;" onsubmit="return confirm('Kembalikan isi pesan ini ke teks bawaan? Perubahan Anda akan hilang.');">
                        <?php csrf_field(); ?><input type="hidden" name="aksi" value="reset_template"><input type="hidden" name="kode" value="<?php echo e($kodeT); ?>">
                        <button type="submit" class="btn btn-outline">Kembalikan ke Bawaan</button>
                    </form>
                    <?php endif; ?>
                </div>
                <div>
                    <div style="font-size:12px; color:var(--abu-teks); margin-bottom:6px;">Pratinjau (data contoh, ikut berubah saat Anda mengetik):</div>
                    <div style="background:#e5ddd5; border-radius:12px; padding:12px;">
                        <div class="wa-pratinjau" id="pratinjau-<?php echo e($kodeT); ?>" style="background:#dcf8c6; border-radius:8px; padding:10px 12px; font-size:13.5px; line-height:1.45; white-space:pre-wrap; word-break:break-word; color:#111; box-shadow:0 1px 1px rgba(0,0,0,.12);"></div>
                    </div>
                </div>
            </div>
        </div>
    </details>
    <?php endforeach; ?>
</div>

<script>
(function () {
    var contoh = <?php echo json_encode($contohTemplateWa, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var dikenal = <?php echo json_encode($variabelTemplateWa, JSON_HEX_TAG | JSON_HEX_AMP); ?>;

    function escapeHtml(t) {
        return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    // Sama dengan wa_render() di PHP: ganti variabel, buang baris yg variabelnya kosong
    function render(kode, teks) {
        var vars = contoh[kode] || {};
        var hasil = [];
        teks.replace(/\r\n?/g, '\n').split('\n').forEach(function (baris) {
            var kosong = false;
            var baru = baris.replace(/\{([A-Za-z0-9_]+)\}/g, function (m, nama) {
                if (!Object.prototype.hasOwnProperty.call(vars, nama)) { return m; }
                var v = String(vars[nama]).trim();
                if (v === '') { kosong = true; }
                return v;
            });
            if (!kosong) { hasil.push(baru.replace(/\s+$/, '')); }
        });
        return hasil.join('\n').replace(/\n{3,}/g, '\n\n').trim();
    }
    // Tampilan ala WhatsApp: *tebal* _miring_ ~coret~ ; variabel tak dikenal ditandai merah
    function formatWa(kode, teks) {
        var h = escapeHtml(teks);
        h = h.replace(/\{([A-Za-z0-9_]+)\}/g, function (m, nama) {
            var ok = dikenal[kode] && dikenal[kode].indexOf(nama) !== -1;
            return ok ? m : '<span style="background:#fde2e2; color:#b42318; border-radius:4px; padding:0 3px;" title="Variabel tidak dikenal">' + m + '</span>';
        });
        h = h.replace(/(^|[\s(])\*([^*\n]+)\*(?=$|[\s).,:;!?])/g, '$1<strong>$2</strong>');
        h = h.replace(/(^|[\s(])_([^_\n]+)_(?=$|[\s).,:;!?])/g, '$1<em>$2</em>');
        h = h.replace(/(^|[\s(])~([^~\n]+)~(?=$|[\s).,:;!?])/g, '$1<s>$2</s>');
        return h;
    }
    function segarkan(ta) {
        var kode = ta.getAttribute('data-kode');
        var box = document.getElementById('pratinjau-' + kode);
        if (box) { box.innerHTML = formatWa(kode, render(kode, ta.value)) || '<em style="color:#777;">(kosong)</em>'; }
    }
    var semua = document.querySelectorAll('.wa-tpl-isi');
    for (var i = 0; i < semua.length; i++) {
        segarkan(semua[i]);
        semua[i].addEventListener('input', function () { segarkan(this); });
    }
    var tombol = document.querySelectorAll('.wa-var');
    for (var j = 0; j < tombol.length; j++) {
        tombol[j].addEventListener('click', function () {
            var ta = this.closest('form').querySelector('textarea');
            var sisip = '{' + this.getAttribute('data-var') + '}';
            var awal = ta.selectionStart || 0, akhir = ta.selectionEnd || 0;
            ta.value = ta.value.substring(0, awal) + sisip + ta.value.substring(akhir);
            ta.focus();
            ta.selectionStart = ta.selectionEnd = awal + sisip.length;
            segarkan(ta);
        });
    }
})();
</script>

<?php else: ?>
<?php
$masterJabatan = daftar_master_jabatan();
$masterUnit = daftar_master_unit_kerja();
$pakaiJabatan = array();
foreach ($db->query('SELECT TRIM(jabatan) AS n, COUNT(*) AS jml FROM pegawai GROUP BY TRIM(jabatan)')->fetchAll() as $r) { $pakaiJabatan[strtolower($r['n'])] = (int) $r['jml']; }
$pakaiUnit = array();
foreach ($db->query('SELECT TRIM(unit_kerja) AS n, COUNT(*) AS jml FROM pegawai GROUP BY TRIM(unit_kerja)')->fetchAll() as $r) { $pakaiUnit[strtolower((string) $r['n'])] = (int) $r['jml']; }
?>
<?php foreach (array('jabatan' => array('Master Jabatan', $masterJabatan, $pakaiJabatan), 'unit' => array('Master Unit Kerja', $masterUnit, $pakaiUnit)) as $jm => $cfg): ?>
<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);"><?php echo e($cfg[0]); ?></h2>
    <p style="color:var(--abu-teks); font-size:13px; margin-top:-6px;">Daftar ini menjadi pilihan dropdown di Data Pegawai.<?php echo $jm === 'jabatan' ? ' Angka <strong>Urutan</strong> menentukan urutan Data Pegawai & laporan (kecil = lebih atas).' : ''; ?> Mengganti nama otomatis memperbarui pegawai yang memakainya.</p>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=master" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-bottom:14px;">
        <?php csrf_field(); ?><input type="hidden" name="aksi" value="master_tambah"><input type="hidden" name="jenis_master" value="<?php echo e($jm); ?>">
        <div class="form-group" style="margin:0; flex:1; min-width:240px;"><label>Tambah baru</label><input type="text" name="nama" required></div>
        <div class="form-group" style="margin:0; width:110px;"><label>Urutan</label><input type="number" name="urutan" value="50"></div>
        <button type="submit" class="btn btn-primary">Tambah</button>
    </form>
    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=master" id="formUrutan_<?php echo e($jm); ?>">
        <?php csrf_field(); ?><input type="hidden" name="aksi" value="master_urutan"><input type="hidden" name="jenis_master" value="<?php echo e($jm); ?>">
    </form>
    <div style="overflow-x:auto; max-height:460px; overflow-y:auto;">
    <table class="sicupal-table">
        <thead><tr><th style="width:90px;">Urutan</th><th>Nama</th><th style="width:110px;">Dipakai</th><th style="width:300px;">Ganti Nama</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($cfg[1] as $m): $dipakai = isset($cfg[2][strtolower(trim($m['nama']))]) ? $cfg[2][strtolower(trim($m['nama']))] : 0; ?>
            <tr>
                <td><input type="number" name="urutan[<?php echo (int) $m['id']; ?>]" value="<?php echo (int) $m['urutan']; ?>" form="formUrutan_<?php echo e($jm); ?>" style="width:75px; padding:4px 6px;"></td>
                <td><?php echo e($m['nama']); ?></td>
                <td><?php echo $dipakai; ?> pegawai</td>
                <td>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=master" style="display:flex; gap:4px; margin:0;">
                        <?php csrf_field(); ?><input type="hidden" name="aksi" value="master_ganti_nama"><input type="hidden" name="jenis_master" value="<?php echo e($jm); ?>"><input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                        <input type="text" name="nama_baru" value="<?php echo e($m['nama']); ?>" style="padding:4px 6px; font-size:12.5px;">
                        <button type="submit" class="btn btn-outline" style="padding:4px 10px; font-size:12px;">Simpan</button>
                    </form>
                </td>
                <td>
                    <?php if ($dipakai === 0): ?>
                    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/pengaturan.php?tab=master" style="margin:0;" onsubmit="return confirm('Hapus dari daftar?');">
                        <?php csrf_field(); ?><input type="hidden" name="aksi" value="master_hapus"><input type="hidden" name="jenis_master" value="<?php echo e($jm); ?>"><input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                        <button type="submit" style="background:none; border:none; color:var(--bahaya); cursor:pointer; text-decoration:underline; padding:0;">Hapus</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <button type="submit" form="formUrutan_<?php echo e($jm); ?>" class="btn btn-primary" style="margin-top:12px;">Simpan Urutan</button>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>
