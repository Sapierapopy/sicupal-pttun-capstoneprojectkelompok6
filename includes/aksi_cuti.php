<?php
/**
 * SICUPAL - includes/aksi_cuti.php
 *
 * Logika keputusan pengajuan cuti yang DIPAKAI BERSAMA oleh:
 *  - halaman role biasa (verifikator/atasan/ketua/sekretaris, butuh login), dan
 *  - halaman persetujuan.php (dibuka dari link WhatsApp TANPA login, pakai token).
 * Supaya aturan bisnis cukup ditulis sekali.
 *
 * Juga berisi pembuat pesan WhatsApp berformat baku + token link.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

// =====================================================================
// TOKEN LINK (persetujuan tanpa login)
// =====================================================================

/** Masa berlaku link (hari). Link juga otomatis tidak berlaku begitu tahapnya lewat. */
define('SICUPAL_TOKEN_HARI', 14);

function token_acak($panjang = 24)
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        return substr(bin2hex(openssl_random_pseudo_bytes($panjang)), 0, $panjang);
    }
    $s = '';
    for ($i = 0; $i < $panjang; $i++) {
        $s .= dechex(mt_rand(0, 15));
    }
    return $s;
}

/**
 * Buat link untuk 1 penerima. $tahap: 'verifikasi' | 'atasan' | 'ketua' |
 * 'sekretaris' (boleh memutuskan) atau 'lihat' (pemohon, hanya melihat).
 */
function token_buat($idCuti, $nip, $tahap)
{
    $token = token_acak(24);
    $stmt = get_db()->prepare('INSERT INTO token_akses (token_hash, id_cuti, nip_penerima, tahap, dibuat_pada, kedaluwarsa)
        VALUES (:h, :id, :nip, :tahap, NOW(), :exp)');
    $stmt->execute(array(
        ':h' => hash('sha256', $token), ':id' => (int) $idCuti, ':nip' => $nip, ':tahap' => $tahap,
        ':exp' => date('Y-m-d H:i:s', time() + ($tahap === 'lihat' ? 90 : SICUPAL_TOKEN_HARI) * 86400),
    ));
    return $token;
}

function url_token($token)
{
    return rtrim(BASE_URL, '/') . '/persetujuan.php?k=' . $token;
}

/** Status pengajuan yang harus berlaku supaya token tahap tsb masih boleh memutuskan. */
function status_untuk_tahap($tahap)
{
    $peta = array('verifikasi' => 'Menunggu Verifikasi', 'atasan' => 'Menunggu Atasan', 'ketua' => 'Menunggu Ketua', 'sekretaris' => 'Menunggu Sekretaris');
    return isset($peta[$tahap]) ? $peta[$tahap] : null;
}

/** Ambil data token yang masih berlaku (belum kedaluwarsa). null kalau tidak valid. */
function token_cek($token)
{
    $token = preg_replace('/[^a-f0-9]/', '', strtolower((string) $token));
    if (strlen($token) < 20) {
        return null;
    }
    $stmt = get_db()->prepare('SELECT * FROM token_akses WHERE token_hash = :h LIMIT 1');
    $stmt->execute(array(':h' => hash('sha256', $token)));
    $row = $stmt->fetch();
    if (!$row || $row['kedaluwarsa'] < date('Y-m-d H:i:s')) {
        return null;
    }
    $row['token'] = $token;
    return $row;
}

function token_tandai_dipakai($idToken)
{
    get_db()->prepare('UPDATE token_akses SET dipakai_pada = NOW() WHERE id = :id')->execute(array(':id' => (int) $idToken));
}

// =====================================================================
// PESAN WHATSAPP BERFORMAT BAKU
// =====================================================================

function ambil_cuti_lengkap($idCuti)
{
    $stmt = get_db()->prepare('SELECT a.*, p.nama AS nama_pegawai, p.gelar_depan, p.gelar_belakang, p.jabatan,
            p.unit_kerja, p.no_telepon, p.status_kepegawaian, p.is_satker_luar
        FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai WHERE a.id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idCuti));
    return $stmt->fetch();
}

/** "MUHAMMAD ABDULLAH, S.H." -- nama huruf besar, gelar tetap seperti aslinya. */
function nama_wa($cuti)
{
    $nama = trim($cuti['nama_pegawai']);
    $gelarDiNama = '';
    $koma = strpos($nama, ',');
    if ($koma !== false) {
        $gelarDiNama = trim(substr($nama, $koma + 1));
        $nama = trim(substr($nama, 0, $koma));
    }
    $hasil = (trim((string) $cuti['gelar_depan']) !== '' ? trim($cuti['gelar_depan']) . ' ' : '') . strtoupper($nama);
    $gelar = array_filter(array($gelarDiNama, trim((string) $cuti['gelar_belakang'])));
    return $hasil . ($gelar ? ', ' . implode(', ', $gelar) : '');
}

/**
 * Nilai variabel template WA dari 1 data cuti. Teks pesannya sendiri diatur
 * Superadmin di Pengaturan > Nomor WhatsApp > Isi Pesan WhatsApp
 * (lihat wa_template_daftar() di includes/notif_wa.php).
 */
function wa_vars_cuti($cuti, $status, $waktuDisetujui = null, $link = null, $catatan = '', $waktuProses = null)
{
    $tgl = function ($t) { return $t ? date('d/m/Y', strtotime($t)) : '-'; };
    return array(
        'nama'            => nama_wa($cuti),
        'nip'             => $cuti['nip_pegawai'],
        'jabatan'         => $cuti['jabatan'],
        'unit_kerja'      => isset($cuti['unit_kerja']) ? (string) $cuti['unit_kerja'] : '',
        'status_pegawai'  => $cuti['jabatan'] . ((int) $cuti['is_satker_luar'] === 1 ? ' (Satker Luar)' : ($cuti['status_kepegawaian'] === 'PPPK' ? ' (PPPK)' : '')),
        'jenis_cuti'      => $cuti['jenis_cuti'],
        'tanggal_mulai'   => $tgl($cuti['tanggal_mulai']),
        'tanggal_selesai' => $tgl($cuti['tanggal_selesai']),
        'lama_cuti'       => (string) (int) $cuti['lama_cuti_hari'],
        'keperluan'       => trim((string) $cuti['alasan_cuti']),
        'alamat_cuti'     => trim((string) $cuti['alamat_cuti']),
        'nomor_wa'        => $cuti['no_telepon'] ? $cuti['no_telepon'] : '-',
        'waktu_pengajuan' => date('Y-m-d H:i:s', strtotime($cuti['tanggal_diajukan'])),
        'nomor_surat'     => !empty($cuti['nomor_surat_manual']) ? $cuti['nomor_surat_manual'] : '',
        'status'          => $status,
        'waktu_disetujui' => $waktuDisetujui ? date('d/m/Y H:i', strtotime($waktuDisetujui)) : '',
        'waktu_proses'    => date('d/m/Y H:i', $waktuProses ? strtotime($waktuProses) : time()),
        'catatan'         => trim((string) $catatan),
        'link'            => $link ? $link : '',
    );
}

/** Kompatibilitas: pesan cuti berformat baku memakai template 'pemohon_diproses'. */
function pesan_wa_cuti($cuti, $status, $waktuDisetujui = null, $link = null, $kodeTemplate = 'pemohon_diproses')
{
    return wa_render($kodeTemplate, wa_vars_cuti($cuti, $status, $waktuDisetujui, $link));
}

/** Kirim WA ke 1 NIP (ambil nomor dari data pegawai). */
function kirim_wa_ke_nip($nip, $pesan)
{
    $p = ambil_pegawai_by_nip($nip);
    if ($p && !empty($p['no_telepon'])) {
        notify_wa($p['no_telepon'], $pesan);
    }
}

/**
 * Kabari pemroses tahap berikutnya: masing-masing dapat link PRIBADI ke
 * halaman persetujuan (tanpa login) + notifikasi aplikasi.
 */
function kabari_pemroses($idCuti, $nips, $tahap, $status, $waktuDisetujui = null)
{
    if (!is_array($nips)) {
        $nips = array($nips);
    }
    $cuti = ambil_cuti_lengkap($idCuti);
    if (!$cuti) {
        return;
    }
    $peranNotif = array('verifikasi' => 'verifikator', 'atasan' => 'atasan', 'ketua' => 'ketua', 'sekretaris' => 'sekretaris');
    // v2.20: pengajuan tahap Ketua juga diberitahukan ke PLH Ketua yang sedang aktif (mis. Wakil Ketua)
    if ($tahap === 'ketua' && function_exists('daftar_nip_plh_ketua_aktif')) {
        $nips = array_merge($nips, daftar_nip_plh_ketua_aktif());
    }
    foreach (array_unique(array_filter($nips)) as $nip) {
        notify($nip, isset($peranNotif[$tahap]) ? $peranNotif[$tahap] : 'pegawai',
            $cuti['nama_pegawai'] . ' mengajukan cuti ' . $cuti['jenis_cuti'] . ' (' . $status . ').');
        if (!wa_cfg('aktif')) {
            continue;
        }
        $link = url_token(token_buat($idCuti, $nip, $tahap));
        // Template per peran: pemroses_verifikasi / _atasan / _ketua / _sekretaris
        $kodeTpl = in_array($tahap, array('verifikasi', 'atasan', 'ketua', 'sekretaris'), true) ? 'pemroses_' . $tahap : 'pemroses_verifikasi';
        kirim_wa_tpl_ke_nip($nip, $kodeTpl, wa_vars_cuti($cuti, $status, $waktuDisetujui, $link));
    }
}

/**
 * Kabari pemohon tentang status terbaru + link melihat surat (tanpa login).
 * $jenis menentukan template WA: diajukan | diproses | disetujui |
 * dikembalikan | ditolak | ditangguhkan (lihat Pengaturan > Nomor WhatsApp).
 */
function kabari_pemohon($idCuti, $status, $pesanAplikasi, $waktuDisetujui = null, $jenis = 'diproses', $catatan = '')
{
    $cuti = ambil_cuti_lengkap($idCuti);
    if (!$cuti) {
        return;
    }
    notify($cuti['nip_pegawai'], 'pegawai', $pesanAplikasi);
    if (!wa_cfg('aktif')) {
        return;
    }
    $link = url_token(token_buat($idCuti, $cuti['nip_pegawai'], 'lihat'));
    $jenisValid = array('diajukan', 'diproses', 'disetujui', 'dikembalikan', 'ditolak', 'ditangguhkan');
    $kodeTpl = 'pemohon_' . (in_array($jenis, $jenisValid, true) ? $jenis : 'diproses');
    kirim_wa_tpl_ke_nip($cuti['nip_pegawai'], $kodeTpl, wa_vars_cuti($cuti, $status, $jenis === 'disetujui' ? $waktuDisetujui : null, $link, $catatan, $waktuDisetujui));
}

/**
 * Atasan PERBANTUAN (atasan di unit tempat pegawai sedang diperbantukan):
 * hanya diberi tahu setelah surat cuti FINAL disetujui. Tidak ikut menyetujui
 * dan tidak bisa memutuskan apa pun (link bertahap 'lihat' = hanya melihat).
 */
function kabari_atasan_perbantuan($idCuti, $nipDikecualikan = array())
{
    $cuti = ambil_cuti_lengkap($idCuti);
    if (!$cuti) {
        return;
    }
    $atasan = ambil_atasan_perbantuan($cuti['nip_pegawai']);
    if (!$atasan || in_array($atasan['nip'], (array) $nipDikecualikan, true) || $atasan['nip'] === $cuti['nip_pegawai']) {
        return;
    }
    notify($atasan['nip'], 'atasan', 'Untuk diketahui: ' . $cuti['nama_pegawai'] . ' (pegawai perbantuan di unit Anda) mendapat cuti ' . $cuti['jenis_cuti']
        . ' yang telah disetujui, ' . date('d/m/Y', strtotime($cuti['tanggal_mulai'])) . ' s.d. ' . date('d/m/Y', strtotime($cuti['tanggal_selesai'])) . '.');
    if (!wa_cfg('aktif')) {
        return;
    }
    $waktu = !empty($cuti['tanggal_disetujui']) ? $cuti['tanggal_disetujui'] : date('Y-m-d H:i:s');
    $link = url_token(token_buat($idCuti, $atasan['nip'], 'lihat'));
    kirim_wa_tpl_ke_nip($atasan['nip'], 'atasan_perbantuan', wa_vars_cuti($cuti, 'Disetujui', $waktu, $link));
}

// =====================================================================
// PLH (Pelaksana Harian) -- pemberitahuan WA
// =====================================================================

function label_peran_plh($peran)
{
    $peta = array('atasan' => 'PLH Atasan', 'ketua' => 'PLH Ketua', 'sekretaris' => 'PLH Sekretaris');
    return isset($peta[$peran]) ? $peta[$peran] : 'PLH';
}

/** Variabel dasar template PLH dari 1 baris tabel plh. */
function wa_vars_plh($plh)
{
    $asli = ambil_pegawai_by_nip($plh['nip_pejabat_asli']);
    return array(
        'peran_plh'       => label_peran_plh($plh['peran']),
        'nama_pejabat'    => $asli ? nama_dengan_gelar($asli) : $plh['nip_pejabat_asli'],
        'jabatan_pejabat' => $asli ? jabatan_rapi_wa($asli['jabatan']) : '-',
    );
}

/** "Kepala Subbagian, Subbagian Umum" -> "Kepala Subbagian Umum". */
function jabatan_rapi_wa($jabatan)
{
    return function_exists('jabatan_untuk_ttd') ? jabatan_untuk_ttd($jabatan) : trim((string) $jabatan);
}

/**
 * Beri tahu pegawai yang baru DITUNJUK sebagai PLH (notifikasi aplikasi + WA).
 * Mengembalikan true kalau WA terkirim.
 */
function kabari_plh_ditunjuk($idPlh)
{
    $stmt = get_db()->prepare('SELECT * FROM plh WHERE id = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idPlh));
    $plh = $stmt->fetch();
    if (!$plh) {
        return false;
    }
    $vars = wa_vars_plh($plh);
    $vars['tanggal_mulai'] = date('d/m/Y', strtotime($plh['tanggal_mulai']));
    $vars['tanggal_selesai'] = !empty($plh['tanggal_selesai']) ? date('d/m/Y', strtotime($plh['tanggal_selesai'])) : 'waktu yang belum ditentukan';
    $vars['keterangan'] = (string) $plh['keterangan'];

    notify($plh['nip_plh'], $plh['peran'], 'Anda ditunjuk sebagai ' . $vars['peran_plh'] . ' menggantikan ' . $vars['nama_pejabat']
        . ' (' . $vars['tanggal_mulai'] . ' s.d. ' . $vars['tanggal_selesai'] . ').');
    if (!wa_cfg('aktif')) {
        return false;
    }
    return kirim_wa_tpl_ke_nip($plh['nip_plh'], 'plh_ditunjuk', $vars);
}

/**
 * Setelah cuti seorang pejabat disetujui final: beri tahu PLH aktif yang
 * menggantikannya (periode PLH beririsan dengan tanggal cuti).
 */
function kabari_plh_cuti($idCuti, $nipDikecualikan = array())
{
    $cuti = ambil_cuti_lengkap($idCuti);
    if (!$cuti || $cuti['tanggal_selesai'] < date('Y-m-d')) {
        return;
    }
    try {
        $stmt = get_db()->prepare('SELECT * FROM plh WHERE nip_pejabat_asli = :nip AND aktif = 1
            AND tanggal_mulai <= :selesai AND (tanggal_selesai IS NULL OR tanggal_selesai >= :mulai)');
        $stmt->execute(array(':nip' => $cuti['nip_pegawai'], ':selesai' => $cuti['tanggal_selesai'], ':mulai' => $cuti['tanggal_mulai']));
        $daftar = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('SICUPAL kabari_plh_cuti: ' . $e->getMessage());
        return;
    }
    $sudah = array();
    foreach ($daftar as $plh) {
        $nipPlh = $plh['nip_plh'];
        if (isset($sudah[$nipPlh]) || in_array($nipPlh, (array) $nipDikecualikan, true) || $nipPlh === $cuti['nip_pegawai']) {
            continue;
        }
        $sudah[$nipPlh] = true;
        $vars = wa_vars_plh($plh);
        $vars['jenis_cuti'] = $cuti['jenis_cuti'];
        $vars['tanggal_mulai'] = date('d/m/Y', strtotime($cuti['tanggal_mulai']));
        $vars['tanggal_selesai'] = date('d/m/Y', strtotime($cuti['tanggal_selesai']));
        $vars['lama_cuti'] = (string) (int) $cuti['lama_cuti_hari'];
        notify($nipPlh, $plh['peran'], 'Untuk diketahui: cuti ' . $cuti['jenis_cuti'] . ' ' . $vars['nama_pejabat'] . ' (' . $vars['tanggal_mulai']
            . ' s.d. ' . $vars['tanggal_selesai'] . ') telah disetujui. Anda bertugas sebagai ' . $vars['peran_plh'] . '.');
        if (wa_cfg('aktif')) {
            kirim_wa_tpl_ke_nip($nipPlh, 'plh_cuti', $vars);
        }
    }
}

// =====================================================================
// KEPUTUSAN PER TAHAP
// Semua mengembalikan array('ok' => bool, 'pesan' => string).
// Pemeriksaan "siapa boleh" dilakukan pemanggil (role login / token).
// =====================================================================

function hasil($ok, $pesan)
{
    return array('ok' => $ok, 'pesan' => $pesan);
}

/** Tahap Verifikasi Kepegawaian. $keputusan: simpan_nomor | terima | perubahan | tolak */
function aksi_verifikasi($id, $nipPelaku, $keputusan, $catatan, $nomorSurat)
{
    $db = get_db();
    $cuti = ambil_cuti_lengkap($id);
    if (!$cuti) {
        return hasil(false, 'Data pengajuan tidak ditemukan.');
    }
    if ($cuti['status_persetujuan'] !== 'Menunggu Verifikasi') {
        return hasil(false, 'Pengajuan ini sudah tidak dalam tahap Menunggu Verifikasi.');
    }
    $isSatker = (int) $cuti['is_satker_luar'] === 1;
    // v2.20: pengajuan Satker Luar tidak melewati Kepegawaian PTTUN; hanya Superadmin yang memverifikasi
    if ($isSatker && !nip_adalah_superadmin($nipPelaku)) {
        return hasil(false, 'Pengajuan dari Satker Luar hanya dapat diverifikasi oleh Superadmin.');
    }

    // Nomor surat MANUAL oleh Kepegawaian (khusus internal PTTUN)
    if (!$isSatker && ($keputusan === 'simpan_nomor' || ($keputusan === 'terima' && $nomorSurat !== ''))) {
        $db->prepare('UPDATE ajukan_cuti SET nomor_surat_manual = :n WHERE id_cuti = :id')
            ->execute(array(':n' => ($nomorSurat !== '' ? $nomorSurat : null), ':id' => $id));
        if ($keputusan === 'simpan_nomor') {
            return hasil(true, $nomorSurat !== '' ? 'Nomor surat berhasil disimpan.' : 'Nomor surat dikosongkan.');
        }
    }

    if ($keputusan === 'terima') {
        $isPppk = $cuti['status_kepegawaian'] === 'PPPK';
        $labelMenunggu = $isPppk ? 'Menunggu Sekretaris' : 'Menunggu Ketua';
        if ($cuti['jenis_cuti'] === 'CLTN' || (int) $cuti['lokasi_luar_negeri'] === 1) {
            // Wewenang Sekretaris MA (di luar sistem)
            $statusBerikut = 'Diteruskan ke Sekretaris MA';
            $statusAtasan = 'Menunggu Atasan';
        } else {
            $statusBerikut = 'Menunggu Atasan';
            $statusAtasan = 'Menunggu Atasan';
            if (!$isPppk && !empty($cuti['nip_ketua']) && trim($cuti['nip_atasan_langsung']) === trim($cuti['nip_ketua'])) {
                $statusBerikut = $labelMenunggu;
                $statusAtasan = 'Disetujui';
            }
        }
        $db->prepare("UPDATE ajukan_cuti SET status_verifikasi = 'Diterima', nip_verifikator = :nv,
            catatan_verifikasi = :c, tanggal_verifikasi = NOW(), status_approval_atasan = :sa, status_persetujuan = :sb
            WHERE id_cuti = :id")->execute(array(':nv' => $nipPelaku, ':c' => ($catatan !== '' ? $catatan : null),
            ':sa' => $statusAtasan, ':sb' => $statusBerikut, ':id' => $id));
        $waktu = date('Y-m-d H:i:s');

        if ($statusBerikut === 'Diteruskan ke Sekretaris MA') {
            kabari_pemohon($id, 'Diverifikasi Kepegawaian, diteruskan ke Sekretaris Mahkamah Agung RI',
                'Pengajuan cuti ' . $cuti['jenis_cuti'] . ' Anda telah diverifikasi dan diteruskan ke Sekretaris Mahkamah Agung RI (di luar sistem).', $waktu, 'diproses');
        } else {
            kabari_pemohon($id, 'Diverifikasi Kepegawaian, ' . $statusBerikut,
                'Pengajuan cuti Anda telah diverifikasi kepegawaian dan diteruskan ke tahap berikutnya.', $waktu, 'diproses');
            if ($statusBerikut === 'Menunggu Atasan') {
                kabari_pemroses($id, $cuti['nip_atasan_langsung'], 'atasan', 'Diverifikasi Kepegawaian, Menunggu Persetujuan Atasan Langsung', $waktu);
            } else {
                kabari_pemroses($id, $cuti['nip_ketua'], $isPppk ? 'sekretaris' : 'ketua',
                    'Diverifikasi Kepegawaian, Menunggu Persetujuan ' . ($isPppk ? 'Sekretaris' : 'Ketua'), $waktu);
            }
        }
        return hasil(true, 'Pengajuan berhasil diverifikasi dan diteruskan.');
    }

    if ($keputusan === 'perubahan' || $keputusan === 'tolak') {
        if ($catatan === '') {
            return hasil(false, 'Catatan wajib diisi untuk keputusan ini.');
        }
        $sv = $keputusan === 'tolak' ? 'Ditolak' : 'Dikembalikan';
        $sp = $keputusan === 'tolak' ? 'Ditolak Verifikasi' : 'Dikembalikan';
        $db->prepare('UPDATE ajukan_cuti SET status_verifikasi = :sv, nip_verifikator = :nv, catatan_verifikasi = :c,
            tanggal_verifikasi = NOW(), status_persetujuan = :sp WHERE id_cuti = :id')
            ->execute(array(':sv' => $sv, ':nv' => $nipPelaku, ':c' => $catatan, ':sp' => $sp, ':id' => $id));
        kabari_pemohon($id, ($keputusan === 'tolak' ? 'Ditolak Kepegawaian' : 'Dikembalikan Kepegawaian untuk diperbaiki'),
            ($keputusan === 'tolak' ? 'Pengajuan cuti Anda ditolak pada tahap verifikasi kepegawaian. Catatan: ' : 'Petugas Verifikasi Kepegawaian mengembalikan pengajuan cuti Anda untuk diperbaiki. Catatan: ') . $catatan,
            date('Y-m-d H:i:s'), $keputusan === 'tolak' ? 'ditolak' : 'dikembalikan', $catatan);
        return hasil(true, 'Keputusan berhasil disimpan.');
    }
    return hasil(false, 'Keputusan tidak valid.');
}

/** Tahap Atasan Langsung. $keputusan: setuju | perubahan | tolak */
function aksi_atasan($id, $nipPelaku, $keputusan, $catatan)
{
    $db = get_db();
    $cuti = ambil_cuti_lengkap($id);
    if (!$cuti) {
        return hasil(false, 'Data pengajuan tidak ditemukan.');
    }
    if ($cuti['status_persetujuan'] !== 'Menunggu Atasan') {
        return hasil(false, 'Pengajuan ini sudah tidak dalam tahap Menunggu Atasan (status: ' . $cuti['status_persetujuan'] . ').');
    }
    if ($keputusan === 'setuju' && !punya_tanda_tangan($nipPelaku)) {
        return hasil(false, pesan_wajib_ttd('menyetujui'));
    }
    if ($keputusan === 'setuju') {
        $isPppk = $cuti['status_kepegawaian'] === 'PPPK';
        $statusBerikut = $isPppk ? 'Menunggu Sekretaris' : 'Menunggu Ketua';
        $db->prepare("UPDATE ajukan_cuti SET status_approval_atasan = 'Disetujui', catatan_atasan = :c,
            status_persetujuan = :sb, nip_atasan_langsung = :na, tanggal_approval_atasan = NOW() WHERE id_cuti = :id")
            ->execute(array(':c' => ($catatan !== '' ? $catatan : null), ':sb' => $statusBerikut, ':na' => $nipPelaku, ':id' => $id));
        $label = $isPppk ? 'Sekretaris' : 'Ketua';
        $waktu = date('Y-m-d H:i:s');
        kabari_pemohon($id, 'Disetujui Atasan Langsung, menunggu persetujuan ' . $label,
            'Pengajuan cuti Anda telah disetujui Atasan dan menunggu persetujuan ' . $label . '.', $waktu, 'diproses');
        if (!empty($cuti['nip_ketua'])) {
            kabari_pemroses($id, $cuti['nip_ketua'], $isPppk ? 'sekretaris' : 'ketua', 'Disetujui Atasan Langsung, Menunggu Persetujuan ' . $label, $waktu);
        }
        return hasil(true, 'Pengajuan disetujui dan diteruskan ke ' . $label . '.');
    }
    if ($keputusan === 'perubahan' || $keputusan === 'tolak') {
        if ($catatan === '') {
            return hasil(false, 'Catatan wajib diisi untuk keputusan ini.');
        }
        $sa = $keputusan === 'tolak' ? 'Ditolak' : 'Dikembalikan';
        $sp = $keputusan === 'tolak' ? 'Ditolak Atasan' : 'Dikembalikan';
        $db->prepare('UPDATE ajukan_cuti SET status_approval_atasan = :sa, catatan_atasan = :c, status_persetujuan = :sp,
            nip_atasan_langsung = :na, tanggal_approval_atasan = NOW() WHERE id_cuti = :id')
            ->execute(array(':sa' => $sa, ':c' => $catatan, ':sp' => $sp, ':na' => $nipPelaku, ':id' => $id));
        kabari_pemohon($id, ($keputusan === 'tolak' ? 'Ditolak Atasan Langsung' : 'Dikembalikan Atasan Langsung untuk diperbaiki'),
            ($keputusan === 'tolak' ? 'Pengajuan cuti Anda ditolak oleh Atasan. Catatan: ' : 'Atasan mengembalikan pengajuan cuti Anda untuk diperbaiki. Catatan: ') . $catatan,
            date('Y-m-d H:i:s'), $keputusan === 'tolak' ? 'ditolak' : 'dikembalikan', $catatan);
        return hasil(true, 'Keputusan berhasil disimpan.');
    }
    return hasil(false, 'Keputusan tidak valid.');
}

/**
 * v2.16: kalau tahap Atasan Langsung DILEWATI (atasan langsung pegawai = Ketua,
 * mis. Hakim Tinggi / Sekretaris / Panitera), bagian VII formulir harus sama
 * dengan keputusan Ketua di bagian VIII. Ciri dilewati: status atasan sudah
 * 'Disetujui' otomatis saat verifikasi tetapi tanggal_approval_atasan kosong.
 */
function tahap_atasan_dilewati($cuti)
{
    return isset($cuti['status_approval_atasan']) && $cuti['status_approval_atasan'] === 'Disetujui'
        && empty($cuti['tanggal_approval_atasan']);
}

/** Samakan bagian VII (atasan = Ketua) dengan keputusan pejabat. */
function samakan_atasan_dengan_pejabat($id, $cuti, $statusAtasan, $nipPelaku)
{
    if (!tahap_atasan_dilewati($cuti)) {
        return;
    }
    get_db()->prepare('UPDATE ajukan_cuti SET status_approval_atasan = :sa, nip_atasan_langsung = :na,
        tanggal_approval_atasan = NOW() WHERE id_cuti = :id')
        ->execute(array(':sa' => $statusAtasan, ':na' => $nipPelaku, ':id' => $id));
}

/**
 * Tahap akhir Ketua (PNS/Satker Luar) atau Sekretaris (PPPK).
 * $keputusan: setuju | perubahan | tolak | tangguhkan (v2.16, wajib $berkas = $_FILES['dokumen_penangguhan'])
 */
function aksi_pejabat($id, $nipPelaku, $keputusan, $catatan, $peran, $berkas = null)
{
    $db = get_db();
    $label = $peran === 'sekretaris' ? 'Sekretaris' : 'Ketua';
    $cuti = ambil_cuti_lengkap($id);
    if (!$cuti) {
        return hasil(false, 'Data pengajuan tidak ditemukan.');
    }
    if ($cuti['status_persetujuan'] !== 'Menunggu ' . $label) {
        return hasil(false, 'Pengajuan ini sudah tidak dalam tahap Menunggu ' . $label . ' (status: ' . $cuti['status_persetujuan'] . ').');
    }

    if ($keputusan === 'setuju' && !punya_tanda_tangan($nipPelaku)) {
        return hasil(false, pesan_wajib_ttd('menyetujui'));
    }
    if ($keputusan === 'setuju') {
        // Potong sisa cuti SEKARANG (saat disetujui final)
        $potong = apply_cuti_deduction($cuti['nip_pegawai'], $cuti['jenis_cuti'], (int) $cuti['lama_cuti_hari'], true);
        if (!$potong['success']) {
            return hasil(false, 'Gagal memotong sisa cuti: ' . $potong['message'] . ' Pengajuan TIDAK disetujui, mohon koordinasi dengan Petugas Verifikasi Kepegawaian.');
        }
        $db->prepare("UPDATE ajukan_cuti SET status_approval_ketua = 'Disetujui', catatan_ketua = :c,
            status_persetujuan = 'Disetujui', nip_ketua = :nk, tanggal_disetujui = NOW(), ttd_ketua_live = NULL WHERE id_cuti = :id")
            ->execute(array(':c' => ($catatan !== '' ? $catatan : 'Disetujui oleh ' . $label . '.'), ':nk' => $nipPelaku, ':id' => $id));
        samakan_atasan_dengan_pejabat($id, $cuti, 'Disetujui', $nipPelaku);
        if (!empty($potong['rincian'])) {
            $r = $potong['rincian'];
            $db->prepare('UPDATE ajukan_cuti SET potongan_tahun_n2 = :a, potongan_tahun_n1 = :b, potongan_tahun_n = :c,
                potongan_sakit = :d, sudah_dipotong = 1 WHERE id_cuti = :id')->execute(array(
                ':a' => isset($r['potongan_n2']) ? $r['potongan_n2'] : 0, ':b' => isset($r['potongan_n1']) ? $r['potongan_n1'] : 0,
                ':c' => isset($r['potongan_n']) ? $r['potongan_n'] : 0, ':d' => isset($r['potongan_sakit']) ? $r['potongan_sakit'] : 0, ':id' => $id));
        }
        $waktu = date('Y-m-d H:i:s');
        kabari_pemohon($id, 'Disetujui ' . $label,
            'Pengajuan cuti Anda telah disetujui oleh ' . $label . '. Silakan unduh PDF formulir cuti Anda di SICUPAL.', $waktu, 'disetujui');
        if (!empty($cuti['nip_atasan_langsung']) && $cuti['nip_atasan_langsung'] !== $nipPelaku) {
            notify($cuti['nip_atasan_langsung'], 'atasan', 'Pengajuan cuti ' . $cuti['nama_pegawai'] . ' telah disetujui final oleh ' . $label . '.');
        }
        // Atasan perbantuan (kalau ada) hanya diberi tahu setelah final
        kabari_atasan_perbantuan($id, array($nipPelaku, $cuti['nip_atasan_langsung']));
        // PLH yang menggantikan pejabat ini selama cuti (kalau ada) ikut diberi tahu
        kabari_plh_cuti($id, array($nipPelaku));
        $nomor = trim((string) $cuti['nomor_surat_manual']);
        // v2.20: begitu keputusan final disimpan (dan nomor surat sudah ada), PDF langsung dikunci
        $terkunci = kunci_dokumen_cuti($id);
        return hasil(true, 'Pengajuan disetujui' . ($nomor !== '' ? ' dengan nomor surat ' . $nomor : '') . '. Sisa cuti pegawai telah diperbarui.'
            . ($terkunci ? ' Dokumen formulir sudah dikunci dan tidak dapat diubah lagi.' : ''));
    }
    if ($keputusan === 'perubahan' || $keputusan === 'tolak') {
        if ($catatan === '') {
            return hasil(false, 'Catatan wajib diisi untuk keputusan ini.');
        }
        $sk = $keputusan === 'tolak' ? 'Ditolak' : 'Dikembalikan';
        $sp = $keputusan === 'tolak' ? 'Tidak Disetujui' : 'Dikembalikan';
        $db->prepare('UPDATE ajukan_cuti SET status_approval_ketua = :sk, catatan_ketua = :c, status_persetujuan = :sp,
            nip_ketua = :nk, tanggal_disetujui = NOW() WHERE id_cuti = :id')
            ->execute(array(':sk' => $sk, ':c' => $catatan, ':sp' => $sp, ':nk' => $nipPelaku, ':id' => $id));
        samakan_atasan_dengan_pejabat($id, $cuti, $sk, $nipPelaku);
        kabari_pemohon($id, ($keputusan === 'tolak' ? 'Tidak Disetujui ' . $label : 'Dikembalikan ' . $label . ' untuk diperbaiki'),
            ($keputusan === 'tolak' ? 'Pengajuan cuti Anda tidak disetujui oleh ' . $label . '. Catatan: ' : $label . ' mengembalikan pengajuan cuti Anda untuk diperbaiki. Catatan: ') . $catatan,
            date('Y-m-d H:i:s'), $keputusan === 'tolak' ? 'ditolak' : 'dikembalikan', $catatan);
        kunci_dokumen_cuti($id); // v2.20: hanya terkunci untuk keputusan final (Tidak Disetujui) yang bernomor surat
        return hasil(true, 'Keputusan berhasil disimpan.');
    }
    if ($keputusan === 'tangguhkan') {
        // v2.16: penangguhan cuti -- wajib alasan + surat penangguhan; sisa cuti TIDAK dipotong
        if ($catatan === '') {
            return hasil(false, 'Alasan penangguhan wajib diisi pada kolom Catatan.');
        }
        $simpan = simpan_berkas_cuti($berkas, $cuti['nip_pegawai'], 'surat_penangguhan', 'surat penangguhan');
        if (!$simpan['ok']) {
            return hasil(false, $simpan['pesan'] . ' Pengajuan belum ditangguhkan.');
        }
        $db->prepare("UPDATE ajukan_cuti SET status_approval_ketua = 'Ditangguhkan', catatan_ketua = :c,
            status_persetujuan = 'Ditangguhkan', nip_ketua = :nk, tanggal_disetujui = NOW(), dokumen_penangguhan = :d
            WHERE id_cuti = :id")->execute(array(':c' => $catatan, ':nk' => $nipPelaku, ':d' => $simpan['file'], ':id' => $id));
        samakan_atasan_dengan_pejabat($id, $cuti, 'Ditangguhkan', $nipPelaku);
        kabari_pemohon($id, 'Ditangguhkan ' . $label,
            'Pengajuan cuti Anda ditangguhkan oleh ' . $label . '. Alasan: ' . $catatan . ' Sisa cuti Anda tidak dipotong.',
            date('Y-m-d H:i:s'), 'ditangguhkan', $catatan);
        if (!empty($cuti['nip_atasan_langsung']) && $cuti['nip_atasan_langsung'] !== $nipPelaku && !tahap_atasan_dilewati($cuti)) {
            notify($cuti['nip_atasan_langsung'], 'atasan', 'Pengajuan cuti ' . $cuti['nama_pegawai'] . ' ditangguhkan oleh ' . $label . '.');
        }
        kunci_dokumen_cuti($id); // v2.20
        return hasil(true, 'Pengajuan cuti ditangguhkan dan surat penangguhan tersimpan. Sisa cuti pegawai tidak dipotong.');
    }
    return hasil(false, 'Keputusan tidak valid.');
}

// =====================================================================
// HAPUS PENGAJUAN CUTI PERMANEN (Arsip & Riwayat Cuti)
// =====================================================================

/**
 * Saldo yang terpotong oleh 1 pengajuan dan BELUM dikembalikan.
 * Cuti berstatus 'Dibatalkan' sudah dikembalikan saldonya saat dibatalkan.
 * Return array('tahunan' => n, 'sakit' => n, 'total' => n).
 */
function saldo_terpotong_cuti($cuti)
{
    $hasil = array('tahunan' => 0, 'sakit' => 0, 'total' => 0);
    if ((int) $cuti['sudah_dipotong'] !== 1 || $cuti['status_persetujuan'] === 'Dibatalkan') {
        return $hasil;
    }
    $hasil['tahunan'] = (int) $cuti['potongan_tahun_n2'] + (int) $cuti['potongan_tahun_n1'] + (int) $cuti['potongan_tahun_n'];
    $hasil['sakit'] = (int) $cuti['potongan_sakit'];
    $hasil['total'] = $hasil['tahunan'] + $hasil['sakit'];
    return $hasil;
}

/**
 * Hapus 1 pengajuan cuti beserta riwayat persetujuan, link WA, dan file
 * lampirannya. Kalau $kembalikanSaldo, potongan sisa cuti dikembalikan ke
 * tahun asal potongannya (N = tahun cuti disetujui, N-1, N-2).
 * Ringkasannya dicatat di tabel log_hapus_cuti.
 *
 * Return array('ok' => bool, 'pesan' => string).
 */
function hapus_cuti_permanen($idCuti, $nipPelaku, $alasan, $kembalikanSaldo = true)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT a.*, p.nama AS nama_pegawai FROM ajukan_cuti a
        LEFT JOIN pegawai p ON p.nip = a.nip_pegawai WHERE a.id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idCuti));
    $cuti = $stmt->fetch();
    $stmt->closeCursor();
    if (!$cuti) {
        return array('ok' => false, 'pesan' => 'Pengajuan cuti tidak ditemukan (mungkin sudah dihapus).');
    }

    $saldo = saldo_terpotong_cuti($cuti);
    $dikembalikan = 0;

    try {
        $db->beginTransaction();

        if ($kembalikanSaldo && $saldo['total'] > 0) {
            $acuan = !empty($cuti['tanggal_disetujui']) ? $cuti['tanggal_disetujui']
                : (!empty($cuti['tanggal_verifikasi']) ? $cuti['tanggal_verifikasi'] : $cuti['tanggal_diajukan']);
            $tahunN = (int) date('Y', strtotime($acuan));
            $potongan = array(
                $tahunN - 2 => (int) $cuti['potongan_tahun_n2'],
                $tahunN - 1 => (int) $cuti['potongan_tahun_n1'],
                $tahunN     => (int) $cuti['potongan_tahun_n'],
            );
            foreach ($potongan as $tahun => $jml) {
                if ($jml > 0) {
                    set_sisa_cuti_tahun($cuti['nip_pegawai'], $tahun, get_sisa_cuti_tahun($cuti['nip_pegawai'], $tahun, true) + $jml);
                    $dikembalikan += $jml;
                }
            }
            if ($saldo['sakit'] > 0) {
                $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = sisa_cuti_sakit + :n WHERE nip = :nip')
                    ->execute(array(':n' => $saldo['sakit'], ':nip' => $cuti['nip_pegawai']));
                $dikembalikan += $saldo['sakit'];
            }
        }

        $db->prepare('DELETE FROM approval_cuti WHERE cuti_id = :id')->execute(array(':id' => (int) $idCuti));
        $db->prepare('DELETE FROM token_akses WHERE id_cuti = :id')->execute(array(':id' => (int) $idCuti));
        $db->prepare('DELETE FROM ajukan_cuti WHERE id_cuti = :id')->execute(array(':id' => (int) $idCuti));

        try {
            $db->prepare('INSERT INTO log_hapus_cuti (id_cuti, nip_pegawai, nama_pegawai, jenis_cuti, tanggal_mulai, tanggal_selesai,
                    lama_cuti_hari, status_terakhir, nomor_surat, saldo_dikembalikan, alasan, dihapus_oleh, dihapus_pada)
                VALUES (:id, :nip, :nama, :jenis, :mulai, :selesai, :lama, :status, :nomor, :saldo, :alasan, :oleh, NOW())')
                ->execute(array(
                    ':id' => (int) $idCuti, ':nip' => $cuti['nip_pegawai'], ':nama' => $cuti['nama_pegawai'],
                    ':jenis' => $cuti['jenis_cuti'], ':mulai' => $cuti['tanggal_mulai'], ':selesai' => $cuti['tanggal_selesai'],
                    ':lama' => (int) $cuti['lama_cuti_hari'], ':status' => $cuti['status_persetujuan'],
                    ':nomor' => isset($cuti['nomor_surat_manual']) ? $cuti['nomor_surat_manual'] : null,
                    ':saldo' => $dikembalikan, ':alasan' => $alasan, ':oleh' => $nipPelaku,
                ));
        } catch (PDOException $e) {
            // Tabel log belum ada (migrasi v8 gagal): penghapusan tetap jalan.
            error_log('SICUPAL log_hapus_cuti: ' . $e->getMessage());
        }

        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('SICUPAL hapus_cuti_permanen #' . (int) $idCuti . ': ' . $e->getMessage());
        return array('ok' => false, 'pesan' => 'Gagal menghapus pengajuan. Tidak ada data yang berubah.');
    }

    // File lampiran & tanda tangan live milik pengajuan ini (setelah data terhapus)
    $berkas = array(
        'surat_sakit' => UPLOAD_SURAT_SAKIT_PATH, 'dokumen_pendukung' => UPLOAD_SURAT_SAKIT_PATH, 'dokumen_manual' => UPLOAD_SURAT_SAKIT_PATH,
        'dokumen_penangguhan' => UPLOAD_SURAT_SAKIT_PATH,
        'ttd_pegawai_live' => UPLOAD_TTD_LIVE_PATH, 'ttd_atasan_live' => UPLOAD_TTD_LIVE_PATH, 'ttd_ketua_live' => UPLOAD_TTD_LIVE_PATH,
    );
    foreach ($berkas as $kolom => $folder) {
        if (empty($cuti[$kolom])) {
            continue;
        }
        $nama = basename((string) $cuti[$kolom]);
        if ($nama === '' || $nama[0] === '.') {
            continue;
        }
        try {
            $cek = $db->prepare('SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE `' . $kolom . '` = :f');
            $cek->execute(array(':f' => $cuti[$kolom]));
            $dipakai = (int) $cek->fetchColumn();
            $cek->closeCursor();
        } catch (PDOException $e) {
            $dipakai = 1; // ragu: jangan hapus file
        }
        if ($dipakai === 0 && is_file($folder . '/' . $nama)) {
            @unlink($folder . '/' . $nama);
        }
    }

    $pesan = 'Pengajuan cuti ' . $cuti['jenis_cuti'] . ' a.n. ' . $cuti['nama_pegawai'] . ' (#' . (int) $idCuti . ') berhasil dihapus.';
    if ($dikembalikan > 0) {
        $pesan .= ' Sisa cuti sebanyak ' . $dikembalikan . ' hari sudah dikembalikan.';
    } elseif ($saldo['total'] > 0) {
        $pesan .= ' Sisa cuti TIDAK dikembalikan (sesuai pilihan).';
    }
    return array('ok' => true, 'pesan' => $pesan);
}

// =====================================================================
// HAPUS PEGAWAI PERMANEN (Data Pegawai) -- v2.10
// =====================================================================

/**
 * Cek apakah pegawai boleh dihapus permanen. Pegawai TIDAK boleh dihapus
 * kalau penghapusannya akan merusak data orang lain:
 * - masih menjadi atasan langsung pegawai lain,
 * - pernah memproses (verifikasi/atasan/ketua/approval) cuti pegawai lain,
 * - akun sendiri, atau Superadmin terakhir.
 * Return array('boleh' => bool, 'alasan' => array, 'pegawai' => row, 'jml_cuti' => int).
 */
function cek_hapus_pegawai($idPegawai, $nipPelaku)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM pegawai WHERE id = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idPegawai));
    $p = $stmt->fetch();
    $stmt->closeCursor();
    $hasil = array('boleh' => false, 'alasan' => array(), 'pegawai' => $p, 'jml_cuti' => 0);
    if (!$p) {
        $hasil['alasan'][] = 'Pegawai tidak ditemukan (mungkin sudah dihapus).';
        return $hasil;
    }
    $nip = $p['nip'];

    if ($nip === $nipPelaku) {
        $hasil['alasan'][] = 'Anda tidak bisa menghapus akun Anda sendiri.';
    }
    if ((int) $p['is_admin'] === 1) {
        $jmlAdmin = (int) $db->query('SELECT COUNT(*) FROM pegawai WHERE is_admin = 1')->fetchColumn();
        if ($jmlAdmin <= 1) {
            $hasil['alasan'][] = 'Ini Superadmin terakhir.';
        }
    }

    $stmt = $db->prepare('SELECT nama FROM pegawai WHERE atasan_id = :id ORDER BY nama');
    $stmt->execute(array(':id' => (int) $p['id']));
    $bawahan = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if ($bawahan) {
        $hasil['alasan'][] = 'Masih menjadi atasan langsung ' . count($bawahan) . ' pegawai ('
            . implode(', ', array_slice($bawahan, 0, 5)) . (count($bawahan) > 5 ? ', dst.' : '')
            . '). Ganti dulu atasan mereka di Edit Pegawai.';
    }

    $stmt = $db->prepare('SELECT COUNT(*) FROM ajukan_cuti WHERE nip_pegawai <> :nip
        AND (nip_atasan_langsung = :nip2 OR nip_ketua = :nip3 OR nip_verifikator = :nip4)');
    $stmt->execute(array(':nip' => $nip, ':nip2' => $nip, ':nip3' => $nip, ':nip4' => $nip));
    $jmlProses = (int) $stmt->fetchColumn();
    $stmt->closeCursor();
    $stmt = $db->prepare('SELECT COUNT(*) FROM approval_cuti ap JOIN ajukan_cuti a ON a.id_cuti = ap.cuti_id
        WHERE ap.approver_id = :id AND a.nip_pegawai <> :nip');
    $stmt->execute(array(':id' => (int) $p['id'], ':nip' => $nip));
    $jmlProses += (int) $stmt->fetchColumn();
    $stmt->closeCursor();
    if ($jmlProses > 0) {
        $hasil['alasan'][] = 'Tercatat sebagai pemroses (verifikator/atasan/ketua) pada ' . $jmlProses
            . ' data cuti pegawai lain. Menghapusnya akan merusak riwayat cuti tersebut. Gunakan Nonaktifkan, atau hapus dulu cuti-cuti itu di Arsip & Riwayat Cuti.';
    }

    $stmt = $db->prepare('SELECT COUNT(*) FROM ajukan_cuti WHERE nip_pegawai = :nip');
    $stmt->execute(array(':nip' => $nip));
    $hasil['jml_cuti'] = (int) $stmt->fetchColumn();
    $stmt->closeCursor();

    $hasil['boleh'] = empty($hasil['alasan']);
    return $hasil;
}

/**
 * Hapus pegawai permanen beserta seluruh cuti miliknya, sisa cuti, PLH,
 * notifikasi, link WA, permintaan reset password, foto & tanda tangan.
 * Return array('ok' => bool, 'pesan' => string).
 */
function hapus_pegawai_permanen($idPegawai, $nipPelaku, $alasan)
{
    $cek = cek_hapus_pegawai($idPegawai, $nipPelaku);
    if (!$cek['boleh']) {
        return array('ok' => false, 'pesan' => 'Pegawai tidak bisa dihapus: ' . implode(' ', $cek['alasan']));
    }
    $p = $cek['pegawai'];
    $nip = $p['nip'];
    $db = get_db();

    // 1. Cuti milik pegawai ini (pakai fungsi hapus cuti supaya lampiran ikut
    //    terhapus dan tercatat di log). Saldo tidak perlu dikembalikan karena
    //    data sisa cutinya ikut dihapus.
    $stmt = $db->prepare('SELECT id_cuti FROM ajukan_cuti WHERE nip_pegawai = :nip');
    $stmt->execute(array(':nip' => $nip));
    $daftarCuti = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($daftarCuti as $idCuti) {
        $h = hapus_cuti_permanen((int) $idCuti, $nipPelaku, 'Pegawai dihapus dari Data Pegawai: ' . $alasan, false);
        if (!$h['ok']) {
            return array('ok' => false, 'pesan' => 'Gagal menghapus cuti #' . (int) $idCuti . ' milik pegawai ini. Pegawai belum dihapus. ' . $h['pesan']);
        }
    }

    // 2. Data lain + baris pegawai (dalam 1 transaksi)
    try {
        $db->beginTransaction();
        $hapus = array(
            'DELETE FROM approval_cuti WHERE approver_id = :v' => (int) $p['id'],
            'DELETE FROM plh WHERE nip_plh = :v OR nip_pejabat_asli = :v2' => $nip,
            'DELETE FROM notifikasi WHERE user_nip = :v' => $nip,
            'DELETE FROM token_akses WHERE nip_penerima = :v' => $nip,
            'DELETE FROM permintaan_reset_password WHERE nip = :v' => $nip,
            'DELETE FROM sisa_cuti_tahun WHERE nip = :v' => $nip,
            'DELETE FROM sisa_cuti WHERE nip = :v' => $nip,
            'UPDATE pegawai SET atasan_perbantuan_id = NULL WHERE atasan_perbantuan_id = :v' => (int) $p['id'],
        );
        foreach ($hapus as $sql => $nilai) {
            try {
                $param = array(':v' => $nilai);
                if (strpos($sql, ':v2') !== false) {
                    $param[':v2'] = $nilai;
                }
                $db->prepare($sql)->execute($param);
            } catch (PDOException $e) {
                // Tabel/kolom opsional belum ada (migrasi lama): abaikan, sisanya tetap jalan.
                if (strpos($e->getMessage(), '42S02') === false && strpos($e->getMessage(), '42S22') === false) {
                    throw $e;
                }
            }
        }
        $db->prepare('DELETE FROM pegawai WHERE id = :id')->execute(array(':id' => (int) $p['id']));
        try {
            $db->prepare('INSERT INTO log_hapus_pegawai (nip, nama, jabatan, jumlah_cuti_dihapus, alasan, dihapus_oleh, dihapus_pada)
                VALUES (:nip, :nama, :jab, :jml, :alasan, :oleh, NOW())')->execute(array(
                ':nip' => $nip, ':nama' => $p['nama'], ':jab' => $p['jabatan'], ':jml' => count($daftarCuti),
                ':alasan' => $alasan, ':oleh' => $nipPelaku,
            ));
        } catch (PDOException $e) {
            error_log('SICUPAL log_hapus_pegawai: ' . $e->getMessage());
        }
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('SICUPAL hapus_pegawai_permanen ' . $nip . ': ' . $e->getMessage());
        return array('ok' => false, 'pesan' => 'Gagal menghapus pegawai karena kesalahan database. Data pegawai tidak berubah'
            . (count($daftarCuti) ? ' (tetapi ' . count($daftarCuti) . ' data cutinya sudah terhapus).' : '.'));
    }

    // 3. File foto & tanda tangan
    foreach (array('foto_profile' => UPLOAD_FOTO_PATH, 'tanda_tangan' => UPLOAD_TTD_PATH) as $kolom => $folder) {
        if (!empty($p[$kolom])) {
            $nama = basename((string) $p[$kolom]);
            if ($nama !== '' && $nama[0] !== '.' && is_file($folder . '/' . $nama)) {
                @unlink($folder . '/' . $nama);
            }
        }
    }

    return array('ok' => true, 'pesan' => 'Pegawai ' . $p['nama'] . ' (' . $nip . ') berhasil dihapus permanen'
        . (count($daftarCuti) ? ' beserta ' . count($daftarCuti) . ' data cutinya.' : '.'));
}
