<?php
/**
 * SICUPAL - includes/functions.php
 * Kumpulan fungsi bantu umum. Semua kompatibel PHP 5.4.16.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

/**
 * Escape output untuk mencegah XSS. Selalu gunakan ini saat mencetak
 * data yang berasal dari user/database ke HTML.
 */
function e($string)
{
    return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect ke path relatif (relatif terhadap BASE_URL) lalu hentikan eksekusi.
 */
function redirect($path)
{
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        $url = $path;
    } else {
        $url = rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Set pesan flash (sekali tampil) untuk ditampilkan di halaman berikutnya.
 * $type: 'success' | 'error' | 'warning' | 'info'
 */
function flash_set($type, $message)
{
    $_SESSION['flash'][$type] = $message;
}

/**
 * Ambil & hapus semua flash message yang tersimpan.
 * Mengembalikan array asosiatif type => message.
 */
function flash_get_all()
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return array();
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Cetak semua flash message sebagai alert dengan ikon SVG (bukan Font Awesome
 * yang tidak dimuat di project ini). Dipanggil di layouts/header.php.
 */
function flash_render()
{
    $flashes = flash_get_all();
    foreach ($flashes as $type => $message) {
        $cssClass = 'alert-info';
        $namaIkon = 'info-circle';
        if ($type === 'success') {
            $cssClass = 'alert-success';
            $namaIkon = 'check-circle';
        } elseif ($type === 'error') {
            $cssClass = 'alert-danger';
            $namaIkon = 'alert-circle';
        } elseif ($type === 'warning') {
            $cssClass = 'alert-warning';
            $namaIkon = 'alert-circle';
        }
        echo '<div class="sicupal-alert ' . $cssClass . '">' . icon($namaIkon) . '<span>' . e($message) . '</span></div>';
    }
}

/**
 * Format tanggal standar SICUPAL: DD/MM/YYYY (mis. 17/09/2026).
 */
function format_tanggal_indo($tanggalSql)
{
    if (empty($tanggalSql) || $tanggalSql === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($tanggalSql);
    if ($ts === false) {
        return e($tanggalSql);
    }
    return date('d/m/Y', $ts);
}

/**
 * Format tanggal panjang: 17 September 2026. Hanya dipakai pada baris
 * tempat & tanggal surat di formulir PDF (bentuk surat dinas).
 */
function format_tanggal_panjang($tanggalSql)
{
    if (empty($tanggalSql) || $tanggalSql === '0000-00-00') {
        return '-';
    }
    $bulanIndo = array(
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    );
    $ts = strtotime($tanggalSql);
    if ($ts === false) {
        return e($tanggalSql);
    }
    return date('j', $ts) . ' ' . $bulanIndo[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Hitung durasi cuti (inklusif tanggal mulai & selesai).
 * Cuti Tahunan, Sakit, dan Alasan Penting dihitung HARI KERJA (Sabtu, Minggu,
 * dan hari libur nasional/cuti bersama di tabel hari_libur tidak dihitung).
 * Cuti Melahirkan dan Besar (rentang bulan) dihitung hari kalender.
 * (CLTN tetap dihitung hari kalender hanya untuk data lama; v2.18 CLTN dihapus dari pilihan.)
 */
function hitung_durasi_cuti($tanggalMulai, $tanggalSelesai, $jenisCuti = null)
{
    $ts1 = strtotime($tanggalMulai);
    $ts2 = strtotime($tanggalSelesai);
    if ($ts1 === false || $ts2 === false || $ts2 < $ts1) {
        return 0;
    }
    if ($jenisCuti !== null && jenis_cuti_hari_kalender($jenisCuti)) {
        return (int) round(($ts2 - $ts1) / 86400) + 1;
    }
    return hitung_hari_kerja($tanggalMulai, $tanggalSelesai);
}

/**
 * Badge status untuk tampilan (teks + kelas warna), TIDAK hanya
 * mengandalkan warna (sesuai aturan aksesibilitas di brief).
 * Mengembalikan array(label, css_class).
 */
function status_badge_info($status)
{
    $map = array(
        'Menunggu Verifikasi' => array('label' => 'Menunggu Verifikasi', 'class' => 'badge-warning'),
        'Ditolak Verifikasi'  => array('label' => 'Ditolak Verifikasi', 'class' => 'badge-danger'),
        'Menunggu Atasan'     => array('label' => 'Menunggu Atasan', 'class' => 'badge-warning'),
        'Disetujui Atasan'    => array('label' => 'Disetujui Atasan', 'class' => 'badge-info'),
        'Ditolak Atasan'      => array('label' => 'Ditolak Atasan', 'class' => 'badge-danger'),
        'Menunggu Ketua'      => array('label' => 'Menunggu Ketua', 'class' => 'badge-info'),
        'Menunggu Sekretaris' => array('label' => 'Menunggu Sekretaris', 'class' => 'badge-info'),
        'Diteruskan ke Sekretaris MA' => array('label' => 'Diteruskan ke Sekretaris MA', 'class' => 'badge-secondary'),
        'Dibatalkan'          => array('label' => 'Dibatalkan', 'class' => 'badge-danger'),
        'Disetujui'           => array('label' => 'Disetujui', 'class' => 'badge-success'),
        'Tidak Disetujui'     => array('label' => 'Tidak Disetujui', 'class' => 'badge-danger'),
        'Ditangguhkan'        => array('label' => 'Ditangguhkan', 'class' => 'badge-secondary'),
        'Perubahan'           => array('label' => 'Dikembalikan', 'class' => 'badge-secondary'),
        'Selesai'             => array('label' => 'Selesai', 'class' => 'badge-success'),
    );

    if (isset($map[$status])) {
        return $map[$status];
    }
    return array('label' => $status, 'class' => 'badge-secondary');
}

/**
 * Validasi ekstensi & ukuran file upload sesuai batas di config.php.
 * Mengembalikan array('valid' => bool, 'message' => string).
 */
function validasi_upload($fileArray)
{
    if (!isset($fileArray) || $fileArray['error'] !== UPLOAD_ERR_OK) {
        return array('valid' => false, 'message' => 'File gagal diupload.');
    }

    $ext = strtolower(pathinfo($fileArray['name'], PATHINFO_EXTENSION));
    $allowed = explode(',', ALLOWED_UPLOAD_EXT);

    if (!in_array($ext, $allowed)) {
        return array('valid' => false, 'message' => 'Format file tidak diizinkan. Hanya: ' . ALLOWED_UPLOAD_EXT);
    }

    if ($fileArray['size'] > MAX_UPLOAD_SIZE) {
        return array('valid' => false, 'message' => 'Ukuran file melebihi batas maksimal (' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' MB).');
    }

    // Validasi MIME asli file (bukan sekadar ekstensi) menggunakan fileinfo
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $fileArray['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = array(
            'application/pdf', 'image/jpeg', 'image/pjpeg', 'image/png',
        );
        if (!in_array($mime, $allowedMimes)) {
            return array('valid' => false, 'message' => 'Jenis file terdeteksi tidak valid (' . e($mime) . ').');
        }
    }

    return array('valid' => true, 'message' => 'OK');
}

/**
 * Ambil daftar NIP pejabat asli yang SAAT INI diwakilkan ke $nipPlh untuk
 * peran tertentu ('atasan' atau 'ketua'). PLH dianggap aktif kalau
 * aktif=1 DAN tanggal_mulai <= hari ini DAN (tanggal_selesai kosong ATAU
 * tanggal_selesai >= hari ini).
 */
function get_pejabat_asli_yang_diwakili($nipPlh, $peran)
{
    $db = get_db();
    $stmt = $db->prepare("SELECT nip_pejabat_asli FROM plh
        WHERE nip_plh = :nip_plh AND peran = :peran AND aktif = 1
          AND tanggal_mulai <= CURDATE()
          AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())");
    $stmt->execute(array(':nip_plh' => $nipPlh, ':peran' => $peran));
    $rows = $stmt->fetchAll();
    $hasil = array();
    foreach ($rows as $r) {
        $hasil[] = $r['nip_pejabat_asli'];
    }
    // v2.20: Wakil Ketua otomatis menjadi PLH Ketua selama Ketua menjalani cuti yang disetujui
    if ($peran === 'ketua' && function_exists('ketua_diwakili_otomatis')) {
        $hasil = array_values(array_unique(array_merge($hasil, ketua_diwakili_otomatis($nipPlh))));
    }
    return $hasil;
}

/**
 * Cek apakah $nipPlh sedang aktif jadi PLH untuk $nipAsli pada peran tertentu.
 */
function apakah_plh_untuk($nipPlh, $nipAsli, $peran)
{
    return in_array($nipAsli, get_pejabat_asli_yang_diwakili($nipPlh, $peran));
}

/**
 * Apakah seseorang SEDANG jadi PLH aktif untuk peran tertentu (atasan/ketua),
 * tidak peduli mewakili siapa -- dipakai untuk menentukan apakah menu
 * Atasan/Ketua perlu ditampilkan untuknya.
 */
function punya_plh_aktif($nipPlh, $peran)
{
    return count(get_pejabat_asli_yang_diwakili($nipPlh, $peran)) > 0;
}

/**
 * Enkripsi/dekripsi data sensitif yang perlu BISA dibaca ulang (bukan
 * password login yang di-hash satu arah pakai bcrypt). Dipakai khusus
 * untuk passphrase akun BSrE tiap pejabat -- supaya tidak tersimpan
 * plaintext di database, tapi tetap bisa dipakai sistem saat mengirim
 * dokumen ke API BSrE untuk ditandatangani.
 */
function bsre_enkripsi($teksAsli)
{
    if ($teksAsli === '' || $teksAsli === null) {
        return null;
    }
    $iv = openssl_random_pseudo_bytes(16);
    $terenkripsi = openssl_encrypt($teksAsli, 'AES-256-CBC', BSRE_ENCRYPTION_KEY, 0, $iv);
    if ($terenkripsi === false) {
        return null;
    }
    // IV disimpan bareng (di-prepend) supaya bisa dipakai lagi saat dekripsi
    return base64_encode($iv . $terenkripsi);
}

function bsre_dekripsi($teksTerenkripsi)
{
    if (empty($teksTerenkripsi)) {
        return null;
    }
    $gabungan = base64_decode($teksTerenkripsi);
    if ($gabungan === false || strlen($gabungan) < 17) {
        return null;
    }
    $iv = substr($gabungan, 0, 16);
    $cipherText = substr($gabungan, 16);
    $hasil = openssl_decrypt($cipherText, 'AES-256-CBC', BSRE_ENCRYPTION_KEY, 0, $iv);
    return $hasil === false ? null : $hasil;
}

/**
 * Hitung masa kerja (dalam tahun) otomatis dari STRUKTUR NIP PNS Indonesia
 * (18 digit: 8 digit tanggal lahir + 6 digit TMT pengangkatan YYYYMM +
 * 1 digit kode gender + 3 digit nomor urut). Dipakai untuk syarat Cuti
 * Besar (minimal 5 tahun kerja) TANPA perlu isi tanggal mulai kerja
 * manual satu-satu (poin 13 revisi).
 *
 * Kalau pegawai punya kolom tmt_pengangkatan/tanggal_mulai_kerja terisi
 * manual, itu diutamakan (lebih akurat kalau memang beda dari NIP
 * standarnya, mis. pindahan dari instansi lain).
 */
function hitung_masa_kerja_tahun($nip)
{
    $info = masa_kerja_info($nip);
    return $info['tanggal_acuan'] === null ? null : (int) $info['tahun'];
}

/**
 * Hitung masa kerja (dalam tahun) dari format NIP/NI standar 18 digit (PNS & PPPK):
 * 8 digit tanggal lahir + 6 digit TMT (tahun+bulan pengangkatan CPNS/PPPK)
 * + 1 digit jenis kelamin + 3 digit nomor urut.
 * Contoh: 198904192020121003 -> lahir 1989-04-19, TMT 2020-12.
 * Dipakai untuk gerbang otomatis Cuti Besar (wajib masa kerja >= 5 tahun,
 * SE 13/2019 poin D.2.a) tanpa perlu input manual tanggal mulai kerja.
 * Kembalikan null kalau NIP tidak sesuai format 18 digit standar (mis.
 * data lama/tidak lengkap) -- supaya tidak salah blokir gara-gara data aneh.
 */
function hitung_masa_kerja_dari_nip($nip)
{
    $nip = trim($nip);
    if (!preg_match('/^\d{18}$/', $nip)) {
        return null;
    }
    $tahunTmt = (int) substr($nip, 8, 4);
    $bulanTmt = (int) substr($nip, 12, 2);
    if ($tahunTmt < 1960 || $tahunTmt > (int) date('Y') || $bulanTmt < 1 || $bulanTmt > 12) {
        return null;
    }
    $tmtTimestamp = mktime(0, 0, 0, $bulanTmt, 1, $tahunTmt);
    return (time() - $tmtTimestamp) / (365.25 * 86400);
}

/**
 * Buat nama file upload yang aman (tidak mengandung karakter berbahaya).
 */
function nama_file_aman($nip, $suffix, $ekstensi)
{
    $nipAman = preg_replace('/[^A-Za-z0-9_-]/', '', $nip);
    $suffixAman = preg_replace('/[^A-Za-z0-9_-]/', '', $suffix);
    $ekstensiAman = preg_replace('/[^A-Za-z0-9]/', '', $ekstensi);
    return $nipAman . '_' . $suffixAman . '_' . date('Y-m-d_H-i-s') . '.' . $ekstensiAman;
}

/**
 * Ikon SVG line-style (bukan emoji) dengan ukuran & ketebalan garis konsisten,
 * warnanya otomatis mengikuti warna teks (stroke="currentColor").
 * Dipakai di sidebar, topbar, dan kartu statistik supaya tampilan lebih formal.
 */
function icon($nama)
{
    $peta = array(
        'bell'          => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'grid'          => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'file-plus'     => '<path d="M13 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M13 3v6h6"/><line x1="12" y1="12" x2="12" y2="18"/><line x1="9" y1="15" x2="15" y2="15"/>',
        'calendar'      => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><line x1="16" y1="2.5" x2="16" y2="6.5"/><line x1="8" y1="2.5" x2="8" y2="6.5"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'user'          => '<circle cx="12" cy="7.5" r="4"/><path d="M4.5 21c0-4.2 3.4-7 7.5-7s7.5 2.8 7.5 7"/>',
        'lock'          => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7.5a4 4 0 0 1 8 0V11"/>',
        'eye'           => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'       => '<path d="M3 3l18 18"/><path d="M10.6 5.2A10.6 10.6 0 0 1 12 5c6.5 0 10 7 10 7a17.7 17.7 0 0 1-3.2 4.2M6.6 6.6C4 8.3 2 12 2 12s3.5 7 10 7a10 10 0 0 0 4-0.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'check-circle'  => '<circle cx="12" cy="12" r="9"/><path d="M8.5 12.5l2.4 2.4L16 9.7"/>',
        'alert-circle'  => '<circle cx="12" cy="12" r="9"/><line x1="12" y1="7.5" x2="12" y2="13"/><circle cx="12" cy="16.5" r="0.9" fill="currentColor" stroke="none"/>',
        'info-circle'   => '<circle cx="12" cy="12" r="9"/><line x1="12" y1="10.5" x2="12" y2="16.5"/><circle cx="12" cy="7.5" r="0.9" fill="currentColor" stroke="none"/>',
        'inbox'         => '<path d="M4 12h4l1.8 3h4.4l1.8-3h4"/><path d="M5.5 5h13l2 7v6a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2v-6z"/>',
        'users-check'   => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.6 2.7-6 6-6s6 2.4 6 6"/><path d="M16 11l1.6 1.6L21 9"/>',
        'shield-check'  => '<path d="M12 3l7 3v6c0 4.8-3 8.4-7 9-4-0.6-7-4.2-7-9V6z"/><path d="M9 12l2 2 4-4.5"/>',
        'users'         => '<circle cx="8.5" cy="8" r="3.2"/><circle cx="16.5" cy="9" r="2.6"/><path d="M2.8 20c0-3.4 2.5-5.8 5.7-5.8s5.7 2.4 5.7 5.8"/><path d="M14.8 14.6c2.5.3 4.4 2.5 4.4 5.4"/>',
        'settings'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 13.5a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V19a2 2 0 1 1-4 0v-.2a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H4a2 2 0 1 1 0-4h.2a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H10a1.7 1.7 0 0 0 1-1.5V4a2 2 0 1 1 4 0v.2a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V10c.4.3.9.5 1.5.5H20a2 2 0 1 1 0 4h-.2a1.7 1.7 0 0 0-1.4 1z"/>',
        'log-out'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'log-in'        => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
        'search'        => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/>',
        'scale'         => '<line x1="12" y1="3" x2="12" y2="21"/><path d="M12 5l-6 3.5 3 6.5h6l3-6.5z" fill="none"/><path d="M5 8.5l-3 5.5a3 3 0 0 0 6 0z"/><path d="M19 8.5l-3 5.5a3 3 0 0 0 6 0z"/><line x1="8" y1="21" x2="16" y2="21"/>',
        'chevron-down'  => '<polyline points="6 9 12 15 18 9"/>',
        'pen-tool'      => '<path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.586 7.586"/><circle cx="11" cy="11" r="2"/>',
    );

    if (!isset($peta[$nama])) {
        return '';
    }

    return '<svg class="icon-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $peta[$nama] . '</svg>';
}

/**
 * Ambil daftar pegawai yang sedang cuti PADA HARI INI (status sudah
 * "Disetujui" dan tanggal hari ini ada di antara tanggal_mulai s/d
 * tanggal_selesai). Dipakai di panel "welcome" halaman login.
 * Ini adalah fitur yang sudah ada di aplikasi lama (CutiModel::getCutiAktifHariIni()),
 * dihidupkan lagi di sini dengan query yang sama fungsinya.
 */
function get_cuti_aktif_hari_ini()
{
    try {
        $db = get_db();
        $sql = "SELECT p.nama, a.jenis_cuti, a.tanggal_mulai, a.tanggal_selesai
                FROM ajukan_cuti a
                JOIN pegawai p ON p.nip = a.nip_pegawai
                WHERE a.status_persetujuan = 'Disetujui'
                  AND CURDATE() BETWEEN a.tanggal_mulai AND a.tanggal_selesai
                ORDER BY a.tanggal_mulai ASC";
        $stmt = $db->query($sql);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('SICUPAL get_cuti_aktif_hari_ini ERROR: ' . $e->getMessage());
        return array();
    }
}

/**
 * NIP Ketua PTTUN Palembang (jabatan == 'Ketua' persis, is_pejabat=1).
 * Dipakai untuk menentukan nip_ketua saat pengajuan cuti dibuat, dan
 * untuk mengecek apakah atasan langsung seseorang = Ketua (skip 1 tahap).
 * ORDER BY id DESC: kalau karena kesalahan data ada lebih dari satu akun
 * yang sama-sama tercatat is_pejabat=1 + jabatan='Ketua' secara
 * bersamaan, yang dipakai konsisten adalah yang PALING BARU ditambahkan.
 */
function get_ketua_nip()
{
    $db = get_db();
    $stmt = $db->prepare("SELECT nip FROM pegawai WHERE is_pejabat = 1 AND LOWER(TRIM(jabatan)) LIKE 'ketua%'
        AND is_satker_luar = 0 AND status_aktif = 1 ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    return $row ? $row['nip'] : null;
}

/**
 * Cari NIP Sekretaris Pengadilan yang aktif -- pejabat yang berwenang
 * memberikan cuti untuk PPPK (SK Sekma No. 212/2024, Bagian E poin 2,
 * baris "Sekretaris Pengadilan Tingkat Banding"). Sama polanya dengan
 * get_ketua_nip(): cari is_pejabat=1 + jabatan='Sekretaris', pakai yang
 * paling baru kalau ada duplikat data.
 */
function get_sekretaris_nip()
{
    $db = get_db();
    $stmt = $db->prepare("SELECT nip FROM pegawai WHERE is_pejabat = 1 AND LOWER(TRIM(jabatan)) LIKE 'sekretaris%'
        AND is_satker_luar = 0 AND status_aktif = 1 ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    return $row ? $row['nip'] : null;
}

/**
 * Hitung sisa cuti tahunan PPPK, sesuai SK Sekma No. 212/2024 Lampiran I
 * huruf D.1 -- BEDA dari PNS karena hak carry-over-nya digerbangi masa
 * kerja (masa perjanjian kerja), bukan otomatis untuk semua orang:
 * - Masa kerja < 1 tahun : belum berhak cuti tahunan reguler (0 hari,
 *   kecuali kondisi darurat yang tidak dihitung di sini).
 * - Masa kerja 1-2 tahun : cuma jatah tahun berjalan (12 hari), TANPA
 *   bisa membawa sisa tahun lalu (poin c: carry-over cuma untuk masa
 *   kerja "di atas 2 tahun").
 * - Masa kerja > 2 tahun : + carry dari N-1 maksimal 6 hari (poin c).
 * - Masa kerja > 3 tahun : sisa N-2 juga ikut terhitung kalau 2 tahun
 *   berturut-turut sama sekali tidak dipakai (poin d) -- disederhanakan
 *   di sini: kalau sisa N-1 dan N-2 sama-sama masih penuh (>=12), berarti
 *   memang tidak dipakai sama sekali, jadi N-2 turut ditambahkan (maks 12).
 */
function hitung_sisa_cuti_tahunan_pppk($nip)
{
    $tahunIni = (int) date('Y');
    $tahunLalu = $tahunIni - 1;
    $tahunLaluLagi = $tahunIni - 2;

    $db = get_db();
    $infoMasaKerja = masa_kerja_info($nip);
    $tanggalMulai = $infoMasaKerja['tanggal_acuan'];

    $masaKerjaTahun = 0;
    if (!empty($tanggalMulai)) {
        $masaKerjaTahun = (int) $infoMasaKerja['tahun'];
    }

    $sisaIni = get_sisa_cuti_tahun($nip, $tahunIni, true);

    if (empty($tanggalMulai)) {
        return array('sisa_ini' => $sisaIni, 'bawaan_n1' => 0, 'bawaan_n2' => 0, 'total' => 0, 'masa_kerja_tahun' => null,
            'catatan' => 'Tanggal Mulai Kerja PPPK belum diisi di Data Pegawai, sehingga hak cuti tahunan belum bisa dihitung. Minta Superadmin mengisinya lewat Data Pegawai > Edit.');
    }

    if ($masaKerjaTahun < 1) {
        return array('sisa_ini' => $sisaIni, 'bawaan_n1' => 0, 'bawaan_n2' => 0, 'total' => 0, 'masa_kerja_tahun' => $masaKerjaTahun,
            'catatan' => 'Masa kerja belum genap 1 tahun, belum berhak cuti tahunan reguler.');
    }

    if ($masaKerjaTahun <= 2) {
        return array('sisa_ini' => $sisaIni, 'bawaan_n1' => 0, 'bawaan_n2' => 0, 'total' => $sisaIni, 'masa_kerja_tahun' => $masaKerjaTahun,
            'catatan' => 'Masa kerja 1-2 tahun: belum berhak membawa sisa cuti tahun lalu.');
    }

    $sisaLalu = get_sisa_cuti_tahun($nip, $tahunLalu, true);
    $bawaanN1 = min($sisaLalu, 6);

    $bawaanN2 = 0;
    if ($masaKerjaTahun > 3) {
        $sisaDuaLalu = get_sisa_cuti_tahun($nip, $tahunLaluLagi, true);
        if ($sisaLalu >= 12 && $sisaDuaLalu >= 12) {
            $bawaanN2 = min($sisaDuaLalu, 12);
        }
    }

    $total = $sisaIni + $bawaanN1 + $bawaanN2;

    return array('sisa_ini' => $sisaIni, 'bawaan_n1' => $bawaanN1, 'bawaan_n2' => $bawaanN2, 'total' => $total,
        'masa_kerja_tahun' => $masaKerjaTahun, 'catatan' => '');
}

/**
 * Daftar NIP semua Petugas Verifikasi Kepegawaian (is_verifikator = 1).
 */
function get_verifikator_nips()
{
    $db = get_db();
    $stmt = $db->prepare('SELECT nip FROM pegawai WHERE is_verifikator = 1 AND status_aktif = 1');
    $stmt->execute();
    $rows = $stmt->fetchAll();
    $nips = array();
    foreach ($rows as $row) {
        $nips[] = $row['nip'];
    }
    return $nips;
}

/**
 * Kirim notifikasi ke satu atau beberapa NIP sekaligus (role sama untuk semua).
 * $nipList bisa string tunggal atau array of string.
 */
function notify($nipList, $role, $pesan)
{
    if (!is_array($nipList)) {
        $nipList = array($nipList);
    }
    $db = get_db();
    $stmt = $db->prepare('INSERT INTO notifikasi (user_nip, role, pesan) VALUES (:nip, :role, :pesan)');
    foreach ($nipList as $nip) {
        if (empty($nip)) {
            continue;
        }
        // Notifikasi bersifat pelengkap: kalau gagal tercatat, proses utama
        // (pengajuan/verifikasi/persetujuan) tidak boleh ikut gagal.
        try {
            $stmt->execute(array(':nip' => $nip, ':role' => $role, ':pesan' => $pesan));
        } catch (PDOException $e) {
            error_log('SICUPAL notify gagal (' . $role . ' / ' . $nip . '): ' . $e->getMessage());
        }
    }
}

/**
 * Ambil jumlah notifikasi belum dibaca untuk NIP tertentu (untuk badge lonceng di topbar).
 */
function count_notifikasi_belum_dibaca($nip)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT COUNT(*) AS jml FROM notifikasi WHERE user_nip = :nip AND is_read = 0');
    $stmt->execute(array(':nip' => $nip));
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row ? (int) $row['jml'] : 0;
}

/**
 * Ambil sisa cuti TAHUNAN untuk satu tahun tertentu. Kalau baris untuk
 * tahun itu belum ada (mis. pegawai baru, atau tahun baru mulai), buat
 * otomatis dengan default 12 hari.
 */
function get_sisa_cuti_tahun($nip, $tahun, $buatOtomatis = true)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT sisa FROM sisa_cuti_tahun WHERE nip = :nip AND tahun = :tahun LIMIT 1');
    $stmt->execute(array(':nip' => $nip, ':tahun' => $tahun));
    $row = $stmt->fetch();
    $stmt->closeCursor(); // tutup hasil query sebelum INSERT (server hosting)

    if ($row) {
        return (int) $row['sisa'];
    }

    if (!$buatOtomatis) {
        return 0;
    }

    $default = 12;
    $stmtInsert = $db->prepare('INSERT INTO sisa_cuti_tahun (nip, tahun, sisa) VALUES (:nip, :tahun, :sisa)
        ON DUPLICATE KEY UPDATE sisa = sisa');
    $stmtInsert->execute(array(':nip' => $nip, ':tahun' => $tahun, ':sisa' => $default));
    return $default;
}

/**
 * Set/timpa langsung sisa cuti tahunan untuk satu tahun tertentu.
 */
function set_sisa_cuti_tahun($nip, $tahun, $sisaBaru)
{
    $db = get_db();
    $stmt = $db->prepare('INSERT INTO sisa_cuti_tahun (nip, tahun, sisa) VALUES (:nip, :tahun, :sisa)
        ON DUPLICATE KEY UPDATE sisa = :sisa2');
    $stmt->execute(array(':nip' => $nip, ':tahun' => $tahun, ':sisa' => (int) $sisaBaru, ':sisa2' => (int) $sisaBaru));
}

/**
 * Ambil sisa cuti tahunan ROLLING 3 tahun terakhir (tahun berjalan + 2
 * tahun sebelumnya), otomatis mengikuti tanggal server -- TIDAK perlu
 * migrasi kolom baru tiap ganti tahun. Array tahun => sisa, urut lama->baru.
 */
function get_sisa_cuti_rolling($nip)
{
    $tahunIni = (int) date('Y');
    $hasil = array();
    for ($t = $tahunIni - 2; $t <= $tahunIni; $t++) {
        $hasil[$t] = get_sisa_cuti_tahun($nip, $t, true);
    }
    return $hasil;
}

/**
 * Validasi (dan opsional potong) saldo cuti. Sekarang pakai tabel rolling
 * sisa_cuti_tahun: potong dari TAHUN LALU dulu (kalau masih ada sisa),
 * baru TAHUN BERJALAN -- otomatis ikut tanggal server, tidak perlu
 * diprogram ulang tiap ganti tahun.
 * Mengembalikan array('success' => bool, 'message' => string).
 */
/**
 * Hitung sisa cuti tahunan yang BENAR-BENAR bisa dipakai sekarang, sesuai
 * PP No. 11 Tahun 2017 jo. Peraturan BKN No. 24 Tahun 2017 (rujukan dasar
 * SE Sekma No. 13/2019 & SK Sekma No. 212/2024):
 * - Jatah pokok: 12 hari/tahun.
 * - Kalau tahun lalu ada sisa (dipakai sebagian/tidak dipakai sama sekali):
 *   boleh dibawa ke tahun ini, TAPI totalnya dibatasi maksimal 18 hari.
 * - Kalau 2 tahun berturut-turut SAMA SEKALI tidak dipakai (tahun lalu &
 *   2 tahun lalu penuh 12/12): baru maksimal jadi 24 hari.
 * - Sisa dari LEBIH dari 2 tahun lalu dianggap sudah hangus (tidak
 *   ditambahkan lagi), kecuali sempat diformalkan lewat "Ditangguhkan".
 * Mengembalikan array('sisa_ini' => int, 'bawaan' => int, 'total' => int, 'plafon' => int).
 */
/**
 * Hitung sisa cuti tahunan yang BENAR-BENAR bisa dipakai sekarang, sesuai
 * SE Sekretaris MA RI No. 13 Tahun 2019, Lampiran I huruf F.1:
 * - Jatah pokok: 12 hari kerja/tahun (poin b.1).
 * - Sisa dari tahun lalu (N-1) yang tidak digunakan boleh dibawa ke tahun
 *   ini, TAPI paling banyak 6 hari kerja -- berapa pun sisa aslinya
 *   (poin g, contoh a & b).
 * - Sisa dari 2 tahun lalu (N-2) TIDAK BISA dipakai di tahun berjalan
 *   (poin h) -- KECUALI ada penangguhan resmi oleh Pejabat Yang Berwenang
 *   untuk cuti tahun itu (poin i), yang dalam kasus itu dihitung PENUH
 *   (tidak dibatasi 6 hari).
 * Mengembalikan array('sisa_ini'=>int, 'bawaan_n1'=>int, 'bawaan_n2_ditangguhkan'=>int, 'total'=>int).
 */
function hitung_sisa_cuti_tahunan_tersedia($nip)
{
    $tahunIni = (int) date('Y');
    $tahunLalu = $tahunIni - 1;
    $tahunLaluLagi = $tahunIni - 2;

    $sisaIni = get_sisa_cuti_tahun($nip, $tahunIni, true);
    $sisaLalu = get_sisa_cuti_tahun($nip, $tahunLalu, true);

    // Poin g: carry dari N-1 SELALU dibatasi maksimal 6 hari, tidak peduli
    // sisa aslinya berapa (dipakai sebagian atau sama sekali tidak dipakai).
    $bawaanN1 = min($sisaLalu, 6);

    // Poin h + i: sisa N-2 hangus KECUALI ada pengajuan Cuti Tahunan di
    // tahun N-2 yang statusnya "Ditangguhkan" secara resmi -- itu berarti
    // Pejabat Yang Berwenang yang menunda pelaksanaannya (bukan pegawai
    // yang lalai memakai), sehingga dihitung penuh di tahun ini.
    $db = get_db();
    $stmt = $db->prepare("SELECT COUNT(*) AS jml FROM ajukan_cuti
        WHERE nip_pegawai = :nip AND jenis_cuti = 'Tahunan'
          AND status_persetujuan = 'Ditangguhkan'
          AND YEAR(tanggal_mulai) = :tahun");
    $stmt->execute(array(':nip' => $nip, ':tahun' => $tahunLaluLagi));
    $rowTangguh = $stmt->fetch();
    $stmt->closeCursor();
    $adaPenangguhan = ((int) $rowTangguh['jml']) > 0;

    $bawaanN2 = 0;
    if ($adaPenangguhan) {
        $bawaanN2 = get_sisa_cuti_tahun($nip, $tahunLaluLagi, true);
    }

    $total = $sisaIni + $bawaanN1 + $bawaanN2;

    return array(
        'sisa_ini' => $sisaIni,
        'bawaan_n1' => $bawaanN1,
        'bawaan_n2_ditangguhkan' => $bawaanN2,
        'total' => $total,
        // Kompatibilitas kode lama:
        'bawaan' => $bawaanN1 + $bawaanN2,
        'plafon' => 12 + 6 + $bawaanN2,
    );
}

function apply_cuti_deduction($nip, $jenisCuti, $lamaCuti, $commit)
{
    $jenis = strtolower(trim($jenisCuti));
    if ($lamaCuti <= 0) {
        return array('success' => true, 'message' => 'Durasi cuti tidak valid, tidak ada pemotongan.');
    }

    $db = get_db();

    // Satker Luar: sisa cuti dikelola satker asalnya, bukan SICUPAL. Tidak ada
    // pengecekan saldo dan tidak ada pemotongan.
    if (nip_satker_luar($nip)) {
        return array('success' => true, 'message' => 'Satker Luar: sisa cuti tidak dihitung di SICUPAL.');
    }

    if ($jenis === 'tahunan') {
        $tahunIni = (int) date('Y');
        $tahunLalu = $tahunIni - 1;
        $tahunLaluLagi = $tahunIni - 2;

        $stmtCek = $db->prepare('SELECT status_kepegawaian FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtCek->execute(array(':nip' => $nip));
        $rowCek = $stmtCek->fetch();
        $stmtCek->closeCursor();
        $statusKepegawaian = ($rowCek && $rowCek['status_kepegawaian'] === 'PPPK') ? 'PPPK' : 'PNS';

        if ($statusKepegawaian === 'PPPK') {
            $info = hitung_sisa_cuti_tahunan_pppk($nip);
        } else {
            $info = hitung_sisa_cuti_tahunan_tersedia($nip);
        }
        $sisaIni = $info['sisa_ini'];
        $bawaanN1 = $statusKepegawaian === 'PPPK' ? $info['bawaan_n1'] : $info['bawaan_n1'];
        $bawaanN2 = $statusKepegawaian === 'PPPK' ? $info['bawaan_n2'] : $info['bawaan_n2_ditangguhkan'];
        $tersedia = $info['total'];

        if ($tersedia < $lamaCuti) {
            $tipeLabel = $statusKepegawaian === 'PPPK' ? ' (PPPK)' : '';
            $catatanTambahan = ($statusKepegawaian === 'PPPK' && !empty($info['catatan'])) ? ' ' . $info['catatan'] : '';
            return array('success' => false, 'message' => "Sisa cuti tahunan{$tipeLabel} tidak mencukupi. Tersedia {$tersedia} hari: {$sisaIni} hari jatah {$tahunIni} + {$bawaanN1} hari bawaan {$tahunLalu}" . ($bawaanN2 > 0 ? " + {$bawaanN2} hari dari {$tahunLaluLagi}" : '') . ". Dibutuhkan {$lamaCuti} hari.{$catatanTambahan}");
        }

        // Potong dari yang PALING LAMA dulu: N-2 -> N-1 (bawaan) -> N (jatah tahun ini)
        $butuh = $lamaCuti;
        $pakaiN2 = min($bawaanN2, $butuh);
        $butuh -= $pakaiN2;
        $pakaiN1 = min($bawaanN1, $butuh);
        $butuh -= $pakaiN1;

        $sisaN2Baru = get_sisa_cuti_tahun($nip, $tahunLaluLagi, true) - $pakaiN2;
        $sisaLaluBaru = get_sisa_cuti_tahun($nip, $tahunLalu, true) - $pakaiN1;
        $sisaIniBaru = $sisaIni - $butuh;

        if (!$commit) {
            return array('success' => true, 'message' => 'Saldo cuti mencukupi.');
        }

        if ($pakaiN2 > 0) {
            set_sisa_cuti_tahun($nip, $tahunLaluLagi, $sisaN2Baru);
        }
        set_sisa_cuti_tahun($nip, $tahunLalu, $sisaLaluBaru);
        set_sisa_cuti_tahun($nip, $tahunIni, $sisaIniBaru);
        return array(
            'success' => true, 'message' => 'Sisa cuti berhasil dipotong.',
            'rincian' => array(
                'potongan_n2' => $pakaiN2, 'tahun_n2' => $tahunLaluLagi,
                'potongan_n1' => $pakaiN1, 'tahun_n1' => $tahunLalu,
                'potongan_n' => $butuh, 'tahun_n' => $tahunIni,
            ),
        );
    }

    if ($jenis === 'sakit') {
        // v2.10: cuti sakit TIDAK PERNAH ditolak karena saldo. Sesuai PP 11/2017
        // jo. PP 17/2020 (PNS) dan Kep. Sekma 212/2024 (PPPK), pegawai yang sakit
        // berhak atas cuti sakit. "Sisa Cuti Sakit" (bawaan 14 hari) hanya
        // HITUNGAN: hari sakit yang melebihi sisa tetap boleh diambil, tetapi
        // berpengaruh pada tunjangan kinerja. Yang dipotong dari saldo hanya
        // sebanyak sisa yang ada (saldo tidak pernah minus).
        $stmt = $db->prepare('SELECT * FROM sisa_cuti WHERE nip = :nip LIMIT 1');
        $stmt->execute(array(':nip' => $nip));
        $row = $stmt->fetch();
        $stmt->closeCursor();

        $sisaSakit = $row ? max(0, (int) $row['sisa_cuti_sakit']) : 0;
        $dipotong = min($sisaSakit, $lamaCuti);
        $lebih = $lamaCuti - $dipotong;
        $pesan = $lebih > 0
            ? "Cuti sakit {$lamaCuti} hari: {$dipotong} hari dari sisa cuti sakit, {$lebih} hari melebihi batas hitungan 14 hari (berpengaruh pada tunjangan kinerja)."
            : 'Sisa cuti sakit mencukupi.';

        if (!$commit) {
            return array('success' => true, 'message' => $pesan, 'lebih_sakit' => $lebih, 'sisa_sakit' => $sisaSakit);
        }

        if ($row && $dipotong > 0) {
            $stmtUpdate = $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = :sisa WHERE nip = :nip');
            $stmtUpdate->execute(array(':sisa' => $sisaSakit - $dipotong, ':nip' => $nip));
        }
        return array(
            'success' => true, 'message' => $pesan, 'lebih_sakit' => $lebih,
            'rincian' => array('potongan_sakit' => $dipotong),
        );
    }

    return array('success' => true, 'message' => 'Jenis cuti ini tidak memotong saldo cuti.');
}

/**
 * Ambil baris sisa_cuti (cuti sakit) untuk satu NIP, dilengkapi sisa cuti
 * tahunan tahun berjalan (diambil dari sisa_cuti_tahun, bukan kolom tetap)
 * supaya kode lama yang akses $sisaCuti['sisa_2025'] tetap jalan.
 */
function get_sisa_cuti($nip)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmt->execute(array(':nip' => $nip));
    $row = $stmt->fetch();
    $stmt->closeCursor();

    // Pakai rumus sesuai status kepegawaian: PPPK (SK Sekma 212/2024,
    // bergantung masa kerja) atau PNS (SE Sekma 13/2019).
    $isPppk = false;
    try {
        $stmtStatus = $db->prepare('SELECT status_kepegawaian FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtStatus->execute(array(':nip' => $nip));
        $rowStatus = $stmtStatus->fetch();
        $stmtStatus->closeCursor();
        $isPppk = $rowStatus && isset($rowStatus['status_kepegawaian']) && $rowStatus['status_kepegawaian'] === 'PPPK';
    } catch (PDOException $e) {
        $isPppk = false; // kolom belum ada (migrasi PPPK belum dijalankan)
    }
    $info = $isPppk ? hitung_sisa_cuti_tahunan_pppk($nip) : hitung_sisa_cuti_tahunan_tersedia($nip);

    if (!$row) {
        $row = array('nip' => $nip, 'sisa_cuti_sakit' => 0);
    }
    $bawaanN2 = isset($info['bawaan_n2']) ? $info['bawaan_n2'] : (isset($info['bawaan_n2_ditangguhkan']) ? $info['bawaan_n2_ditangguhkan'] : 0);
    // 'sisa_2025' dipertahankan untuk kompatibilitas kode lama -- isinya
    // TOTAL yang benar-benar bisa dipakai, bukan jatah tahun tertentu.
    $row['sisa_2025'] = $info['total'];
    $row['sisa_tahunan_tersedia'] = $info['total'];
    $row['sisa_tahun_ini'] = $info['sisa_ini'];
    $row['sisa_bawaan'] = (isset($info['bawaan_n1']) ? $info['bawaan_n1'] : 0) + $bawaanN2;
    $row['plafon'] = isset($info['plafon']) ? $info['plafon'] : $info['total'];
    $row['is_pppk'] = $isPppk;
    $row['masa_kerja_tahun'] = isset($info['masa_kerja_tahun']) ? $info['masa_kerja_tahun'] : null;
    $row['catatan_sisa'] = isset($info['catatan']) ? $info['catatan'] : '';
    return $row;
}

/**
 * Pratinjau tanda tangan tersimpan milik pejabat yang sedang login, tampil
 * di form persetujuan supaya jelas tanda tangan mana yang akan dibubuhkan
 * ke formulir saat menekan "Setujui".
 */
function info_ttd_tersimpan_html()
{
    $user = current_user();
    $db = get_db();
    $stmt = $db->prepare('SELECT tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmt->execute(array(':nip' => $user['nip']));
    $row = $stmt->fetch();
    if ($row && !empty($row['tanda_tangan']) && is_readable(UPLOAD_TTD_PATH . '/' . $row['tanda_tangan'])) {
        return '<p style="font-size:12px; color:var(--abu-teks); margin:0 0 6px 0;">Tanda tangan yang akan dibubuhkan ke formulir jika Anda menekan Setujui:</p>'
            . '<img src="' . e(UPLOAD_TTD_URL . '/' . $row['tanda_tangan']) . '" alt="Tanda tangan" style="max-width:160px; max-height:60px; border:1px solid var(--abu-border); border-radius:6px; padding:4px; background:#fff;">';
    }
    return '<div class="sicupal-alert alert-warning" style="margin:0;">' . icon('alert-circle') . '<div><strong>Tombol Setujui dinonaktifkan.</strong> '
        . pesan_wajib_ttd('menyetujui', true) . '</div></div>';
}