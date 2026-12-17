<?php
/**
 * SICUPAL - includes/skema.php
 *
 * Migrasi database OTOMATIS (revisi v2). Dipanggil sekali per permintaan
 * dari bootstrap.php, tapi hanya benar-benar bekerja kalau versi skema di
 * tabel `pengaturan` masih di bawah SICUPAL_SKEMA_VERSI -- setelah itu cuma
 * 1 query ringan per halaman.
 *
 * Kenapa otomatis: bug "Nonaktifkan pegawai error" (poin revisi 1) terjadi
 * karena kode memakai kolom `status_aktif` yang ternyata belum pernah dibuat
 * di database. Supaya kejadian serupa tidak terulang setiap ada kolom baru,
 * semua kolom/tabel baru dibuat di sini, aman dijalankan berulang kali
 * (setiap langkah dicek dulu apakah sudah ada).
 *
 * Alternatif manual: file migrasi_revisi_v2.sql di folder yang sama dengan
 * file .sql database (isinya setara).
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

define('SICUPAL_SKEMA_VERSI', 13);

function skema_kolom_ada($db, $tabel, $kolom)
{
    $stmt = $db->prepare('SELECT COUNT(*) AS jml FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :k');
    $stmt->execute(array(':t' => $tabel, ':k' => $kolom));
    $row = $stmt->fetch();
    return $row && (int) $row['jml'] > 0;
}

function skema_tambah_kolom($db, $tabel, $kolom, $definisi)
{
    if (skema_kolom_ada($db, $tabel, $kolom)) {
        return;
    }
    try {
        $db->exec("ALTER TABLE `$tabel` ADD COLUMN `$kolom` $definisi");
    } catch (PDOException $e) {
        // Bisa terjadi kalau 2 permintaan menjalankan migrasi bersamaan
        // (kolom sudah dibuat oleh permintaan lain) -- cek ulang saja.
        if (!skema_kolom_ada($db, $tabel, $kolom)) {
            throw $e;
        }
    }
}

/**
 * Urutan default jabatan (untuk mengurutkan Data Pegawai berdasarkan
 * jabatan, poin revisi 6). Angka kecil = lebih tinggi di struktur.
 * Bisa diubah lagi lewat Pengaturan > Master Jabatan.
 */
function urutan_jabatan_default($nama)
{
    $j = strtolower(trim($nama));
    if ($j === 'ketua') { return 1; }
    if (strpos($j, 'wakil ketua') === 0) { return 2; }
    if (strpos($j, 'hakim') === 0) { return 3; }
    if ($j === 'panitera') { return 4; }
    if ($j === 'sekretaris') { return 5; }
    if (strpos($j, 'panitera muda') === 0) { return 6; }
    if (strpos($j, 'kepala bagian') === 0) { return 7; }
    if (strpos($j, 'kepala subbagian') === 0 || strpos($j, 'kepala sub bagian') === 0) { return 8; }
    if (strpos($j, 'panitera pengganti') === 0) { return 9; }
    if (strpos($j, 'juru sita') === 0 || strpos($j, 'jurusita') === 0) { return 10; }
    if (strpos($j, 'ketua pengadilan') === 0) { return 90; }
    if (strpos($j, 'administrator') === 0) { return 99; }
    if (strpos($j, 'staf') === 0 || strpos($j, 'operator') === 0 || strpos($j, 'klerek') === 0) { return 30; }
    return 20; // jabatan fungsional & lainnya
}

/**
 * "Ketua Pengadilan Tata Usaha Negara Bandar Lampung" ->
 * array('nama' => 'Pengadilan Tata Usaha Negara Bandar Lampung', 'kota' => 'Bandar Lampung')
 */
function tebak_satker_dari_jabatan($jabatan)
{
    if (preg_match('/(Pengadilan\s+(?:Tinggi\s+)?(?:Tata Usaha Negara|TUN|Agama|Negeri|Militer)\s+(.+))$/i', trim($jabatan), $m)) {
        return array('nama' => trim($m[1]), 'kota' => trim($m[2]));
    }
    return null;
}

function sicupal_pastikan_skema()
{
    static $sudahDicek = false;
    if ($sudahDicek) {
        return;
    }
    $sudahDicek = true;

    $db = get_db();

    $versi = 0;
    try {
        $row = $db->query("SELECT nilai FROM pengaturan WHERE kunci = 'skema_versi' LIMIT 1")->fetch();
        $versi = $row ? (int) $row['nilai'] : 0;
    } catch (PDOException $e) {
        $versi = 0; // tabel pengaturan belum ada
    }
    if ($versi >= SICUPAL_SKEMA_VERSI) {
        return;
    }

    try {
        sicupal_jalankan_migrasi($db, $versi);
    } catch (PDOException $e) {
        error_log('SICUPAL migrasi skema gagal: ' . $e->getMessage());
        $pesan = 'Pembaruan struktur database SICUPAL gagal dijalankan otomatis. '
            . 'Jalankan file migrasi_revisi_v2.sql lewat phpMyAdmin, atau pastikan user database punya hak ALTER/CREATE.';
        if (defined('APP_ENV') && APP_ENV === 'development') {
            $pesan .= ' Detail: ' . $e->getMessage();
        }
        exit($pesan);
    }
}

function sicupal_jalankan_migrasi($db, $versiLama)
{
    // ---------- Tabel pengaturan (kunci-nilai) ----------
    $db->exec("CREATE TABLE IF NOT EXISTS `pengaturan` (
        `kunci` varchar(100) NOT NULL,
        `nilai` text,
        `diubah_pada` datetime DEFAULT NULL,
        PRIMARY KEY (`kunci`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // ---------- Kolom baru tabel pegawai ----------
    skema_tambah_kolom($db, 'pegawai', 'status_aktif', "tinyint(1) NOT NULL DEFAULT '1'");
    skema_tambah_kolom($db, 'pegawai', 'gelar_depan', "varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL");
    skema_tambah_kolom($db, 'pegawai', 'gelar_belakang', "varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL");
    skema_tambah_kolom($db, 'pegawai', 'alamat', "text COLLATE utf8mb4_general_ci");
    skema_tambah_kolom($db, 'pegawai', 'jenis_kelamin', "enum('L','P') COLLATE utf8mb4_general_ci DEFAULT NULL");
    skema_tambah_kolom($db, 'pegawai', 'is_satker_luar', "tinyint(1) NOT NULL DEFAULT '0'");
    skema_tambah_kolom($db, 'pegawai', 'acuan_cuti_besar', "date DEFAULT NULL COMMENT 'Reset manual siklus 5 tahunan Cuti Besar'");
    // Kolom lama yang mungkin belum ada di database lama
    skema_tambah_kolom($db, 'pegawai', 'status_kepegawaian', "enum('PNS','PPPK') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'PNS'");
    skema_tambah_kolom($db, 'pegawai', 'tanggal_mulai_kerja', "date DEFAULT NULL");
    skema_tambah_kolom($db, 'pegawai', 'tmt_pengangkatan', "date DEFAULT NULL");

    // ---------- Kolom baru tabel ajukan_cuti ----------
    skema_tambah_kolom($db, 'ajukan_cuti', 'nomor_surat_manual', "varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL");
    skema_tambah_kolom($db, 'ajukan_cuti', 'tanggal_disetujui', "datetime DEFAULT NULL COMMENT 'Waktu keputusan final Ketua/Sekretaris'");
    skema_tambah_kolom($db, 'ajukan_cuti', 'is_manual', "tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = dicatat lewat Catat Cuti Manual'");

    // ---------- PLH: enum peran belum memuat 'sekretaris' ----------
    try {
        $db->exec("ALTER TABLE `plh` MODIFY `peran` enum('atasan','ketua','sekretaris') COLLATE utf8mb4_general_ci NOT NULL");
    } catch (PDOException $e) {
        error_log('SICUPAL migrasi plh.peran: ' . $e->getMessage());
    }

    // ---------- Master jabatan & unit kerja (untuk dropdown) ----------
    $db->exec("CREATE TABLE IF NOT EXISTS `master_jabatan` (
        `id` int NOT NULL AUTO_INCREMENT,
        `nama` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
        `urutan` int NOT NULL DEFAULT '50',
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_nama_jabatan` (`nama`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS `master_unit_kerja` (
        `id` int NOT NULL AUTO_INCREMENT,
        `nama` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
        `urutan` int NOT NULL DEFAULT '50',
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_nama_unit` (`nama`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // ---------- Permintaan reset password (lupa password) ----------
    $db->exec("CREATE TABLE IF NOT EXISTS `permintaan_reset_password` (
        `id` int NOT NULL AUTO_INCREMENT,
        `nip` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
        `keterangan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
        `status` enum('Menunggu','Selesai','Ditolak') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Menunggu',
        `dibuat_pada` datetime NOT NULL,
        `diproses_oleh` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
        `diproses_pada` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    if ($versiLama < 2) {
        // Isi awal master dari data pegawai yang sudah ada (tidak menimpa).
        $stmtJab = $db->prepare('INSERT IGNORE INTO master_jabatan (nama, urutan) VALUES (:nama, :urutan)');
        foreach ($db->query("SELECT DISTINCT TRIM(jabatan) AS j FROM pegawai WHERE jabatan IS NOT NULL AND TRIM(jabatan) <> ''")->fetchAll() as $r) {
            $stmtJab->execute(array(':nama' => $r['j'], ':urutan' => urutan_jabatan_default($r['j'])));
        }
        // Urutan jabatan (kalau master diisi lewat file SQL manual, urutannya masih 50 semua)
        $stmtUrut = $db->prepare('UPDATE master_jabatan SET urutan = :urutan WHERE id = :id AND urutan = 50');
        foreach ($db->query('SELECT id, nama FROM master_jabatan')->fetchAll() as $r) {
            $stmtUrut->execute(array(':urutan' => urutan_jabatan_default($r['nama']), ':id' => $r['id']));
        }
        $stmtUnit = $db->prepare('INSERT IGNORE INTO master_unit_kerja (nama, urutan) VALUES (:nama, 50)');
        foreach ($db->query("SELECT DISTINCT TRIM(unit_kerja) AS u FROM pegawai WHERE unit_kerja IS NOT NULL AND TRIM(unit_kerja) <> ''")->fetchAll() as $r) {
            $stmtUnit->execute(array(':nama' => $r['u']));
        }

        // Ketua Pengadilan TUN tingkat pertama (PTUN Bandar Lampung, Jambi,
        // dst.) yang tercatat di tabel pegawai = Satker Luar (poin revisi 16).
        $db->exec("UPDATE pegawai SET is_satker_luar = 1
            WHERE LOWER(TRIM(jabatan)) LIKE 'ketua pengadilan tata usaha negara%' AND is_pejabat = 0");

        // Pengajuan lama yang dicatat manual ditandai is_manual
        $db->exec("UPDATE ajukan_cuti SET is_manual = 1 WHERE catatan_verifikasi LIKE 'Dicatat manual%'");

        // Pengaturan WA awal diambil dari config/wa_config.php (kalau ada),
        // supaya setelah ini bisa diubah dari menu Pengaturan tanpa edit kode.
        $awal = array(
            'wa_aktif'   => defined('WA_GATEWAY_AKTIF') ? (WA_GATEWAY_AKTIF ? '1' : '0') : '0',
            'wa_url'     => defined('WA_GATEWAY_URL') ? WA_GATEWAY_URL : '',
            'wa_api_key' => defined('WA_GATEWAY_API_KEY') ? WA_GATEWAY_API_KEY : '',
            'wa_session' => defined('WA_GATEWAY_SESSION') ? WA_GATEWAY_SESSION : 'default',
            'nomor_surat_format' => '{NO}/KPTTUN.W5-TUN/KP5.3/{BLN}/{THN}',
            'nomor_surat_format_pppk' => '{NO}/KPTTUN.W5-TUN/KP5.3/{BLN}/{THN}',
        );
        $stmtSet = $db->prepare('INSERT IGNORE INTO pengaturan (kunci, nilai, diubah_pada) VALUES (:k, :v, NOW())');
        foreach ($awal as $k => $v) {
            $stmtSet->execute(array(':k' => $k, ':v' => $v));
        }
    }

    // ---------- v3: nama & kota satker (PDF Satker Luar dibuat di kota satker-nya) ----------
    skema_tambah_kolom($db, 'pegawai', 'satker_nama', "varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL");
    skema_tambah_kolom($db, 'pegawai', 'satker_kota', "varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL");
    if ($versiLama < 3) {
        $stmtSatker = $db->prepare('UPDATE pegawai SET satker_nama = :n, satker_kota = :k WHERE id = :id');
        foreach ($db->query("SELECT id, jabatan FROM pegawai WHERE is_satker_luar = 1 AND (satker_kota IS NULL OR satker_kota = '')")->fetchAll() as $r) {
            $tebak = tebak_satker_dari_jabatan($r['jabatan']);
            if ($tebak) {
                $stmtSatker->execute(array(':n' => $tebak['nama'], ':k' => $tebak['kota'], ':id' => $r['id']));
            }
        }
    }

    // ---------- v4: link WA tanpa login (token) & waktu persetujuan atasan ----------
    skema_tambah_kolom($db, 'ajukan_cuti', 'tanggal_approval_atasan', "datetime DEFAULT NULL");
    $db->exec("CREATE TABLE IF NOT EXISTS `token_akses` (
        `id` int NOT NULL AUTO_INCREMENT,
        `token_hash` char(64) COLLATE utf8mb4_general_ci NOT NULL,
        `id_cuti` int NOT NULL,
        `nip_penerima` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
        `tahap` enum('verifikasi','atasan','ketua','sekretaris','lihat') COLLATE utf8mb4_general_ci NOT NULL,
        `dibuat_pada` datetime NOT NULL,
        `kedaluwarsa` datetime NOT NULL,
        `dipakai_pada` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_token_hash` (`token_hash`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // ---------- v5: atasan perbantuan (hanya diberi tahu, bukan penyetuju) ----------
    skema_tambah_kolom($db, 'pegawai', 'atasan_perbantuan_id', "int DEFAULT NULL COMMENT 'Atasan di unit tempat pegawai diperbantukan (hanya menerima pemberitahuan)'");

    // ---------- v6: hari libur (dipakai menghitung lama cuti = hari kerja) ----------
    $db->exec("CREATE TABLE IF NOT EXISTS `hari_libur` (
        `id` int NOT NULL AUTO_INCREMENT,
        `tanggal` date NOT NULL,
        `keterangan` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
        `jenis` enum('Libur Nasional','Cuti Bersama','Lainnya') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Libur Nasional',
        `dibuat_pada` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_tanggal_libur` (`tanggal`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    if ($versiLama < 6) {
        // Isi awal: SKB 3 Menteri 2026 & 2027 (bisa diubah di menu Kelola Hari Libur)
        foreach (array(2026, 2027) as $thnLibur) {
            isi_libur_bawaan($thnLibur);
        }
    }

    // ---------- v7: istilah ASN diganti PNS (PPPK juga termasuk ASN) ----------
    // Nilai 'ASN' di kolom pegawai.status_kepegawaian diubah jadi 'PNS'.
    // Kalau gagal (user DB tanpa hak ALTER), aplikasi tetap jalan: semua
    // tampilan sudah menulis "PNS", dan kode_status_pns() menyesuaikan nilai
    // yang disimpan dengan isi enum yang ada.
    try {
        $rowsTipe = $db->query("SELECT COLUMN_TYPE AS tipe FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pegawai' AND COLUMN_NAME = 'status_kepegawaian'")->fetchAll();
        $rowTipe = $rowsTipe ? $rowsTipe[0] : null;
        $tipeKolom = $rowTipe ? strtolower($rowTipe['tipe']) : '';
        if (strpos($tipeKolom, 'enum(') === 0 && strpos($tipeKolom, "'asn'") !== false) {
            $db->exec("ALTER TABLE `pegawai` MODIFY `status_kepegawaian` enum('ASN','PNS','PPPK') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'PNS'");
            $db->exec("UPDATE `pegawai` SET `status_kepegawaian` = 'PNS' WHERE `status_kepegawaian` = 'ASN'");
            $db->exec("ALTER TABLE `pegawai` MODIFY `status_kepegawaian` enum('PNS','PPPK') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'PNS'");
        } elseif ($tipeKolom !== '' && strpos($tipeKolom, 'enum(') !== 0) {
            $db->exec("UPDATE `pegawai` SET `status_kepegawaian` = 'PNS' WHERE `status_kepegawaian` = 'ASN'");
        }
    } catch (PDOException $e) {
        error_log('SICUPAL migrasi ASN -> PNS: ' . $e->getMessage());
    }

    // ---------- v8: catatan pengajuan cuti yang DIHAPUS dari Arsip & Riwayat Cuti ----------
    // Data cuti dihapus permanen, jadi ringkasannya disimpan di sini sebagai jejak:
    // siapa menghapus, kapan, alasannya, dan berapa saldo yang dikembalikan.
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `log_hapus_cuti` (
            `id` int NOT NULL AUTO_INCREMENT,
            `id_cuti` int NOT NULL,
            `nip_pegawai` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
            `nama_pegawai` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `jenis_cuti` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `tanggal_mulai` date DEFAULT NULL,
            `tanggal_selesai` date DEFAULT NULL,
            `lama_cuti_hari` int DEFAULT NULL,
            `status_terakhir` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `nomor_surat` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `saldo_dikembalikan` int NOT NULL DEFAULT '0',
            `alasan` text COLLATE utf8mb4_general_ci,
            `dihapus_oleh` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `dihapus_pada` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_log_hapus_nip` (`nip_pegawai`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (PDOException $e) {
        error_log('SICUPAL migrasi log_hapus_cuti: ' . $e->getMessage());
    }

    // ---------- v9: catatan pegawai yang DIHAPUS dari Data Pegawai ----------
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `log_hapus_pegawai` (
            `id` int NOT NULL AUTO_INCREMENT,
            `nip` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
            `nama` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `jabatan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `jumlah_cuti_dihapus` int NOT NULL DEFAULT '0',
            `alasan` text COLLATE utf8mb4_general_ci,
            `dihapus_oleh` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
            `dihapus_pada` datetime NOT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (PDOException $e) {
        error_log('SICUPAL migrasi log_hapus_pegawai: ' . $e->getMessage());
    }

    // ---------- v10: masa kerja dari Kenaikan Pangkat (KP) terakhir ----------
    // Masa kerja = MK pada SK KP terakhir + lama sejak TMT KP tersebut (berjalan otomatis).
    skema_tambah_kolom($db, 'pegawai', 'mk_kp_tahun', "smallint DEFAULT NULL COMMENT 'Masa kerja (tahun) pada KP terakhir'");
    skema_tambah_kolom($db, 'pegawai', 'mk_kp_bulan', "smallint DEFAULT NULL COMMENT 'Masa kerja (bulan) pada KP terakhir'");
    skema_tambah_kolom($db, 'pegawai', 'tmt_mk_kp', "date DEFAULT NULL COMMENT 'TMT masa kerja KP terakhir'");

    // ---------- v11: scan surat cuti fisik untuk data Catat Cuti Manual ----------
    skema_tambah_kolom($db, 'ajukan_cuti', 'dokumen_manual', "varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'Scan surat cuti fisik (Catat Cuti Manual)'");

    // ---------- v12: surat penangguhan cuti (keputusan Ditangguhkan oleh Ketua) ----------
    skema_tambah_kolom($db, 'ajukan_cuti', 'dokumen_penangguhan', "varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'Surat penangguhan cuti (wajib saat Ketua menangguhkan)'");

    // ---------- v13: PDF formulir cuti terkunci (tidak bisa berubah setelah bernomor surat) ----------
    skema_tambah_kolom($db, 'ajukan_cuti', 'pdf_terkunci_path', "varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'Nama berkas PDF terkunci di uploads/arsip_pdf'");
    skema_tambah_kolom($db, 'ajukan_cuti', 'pdf_terkunci_hash', "char(64) COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'SHA-256 berkas PDF terkunci'");
    skema_tambah_kolom($db, 'ajukan_cuti', 'pdf_terkunci_pada', "datetime DEFAULT NULL COMMENT 'Waktu PDF dikunci'");

    $stmtVersi = $db->prepare("INSERT INTO pengaturan (kunci, nilai, diubah_pada) VALUES ('skema_versi', :v, NOW())
        ON DUPLICATE KEY UPDATE nilai = :v2, diubah_pada = NOW()");
    $stmtVersi->execute(array(':v' => SICUPAL_SKEMA_VERSI, ':v2' => SICUPAL_SKEMA_VERSI));
}
