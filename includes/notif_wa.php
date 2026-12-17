<?php
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

/**
 * SICUPAL - includes/notif_wa.php
 *
 * Notifikasi WhatsApp lewat WAHA (WhatsApp HTTP API, self-hosted PTTUN).
 * AMAN dipanggil kapan pun -- kalau gateway belum dikonfigurasi/diaktifkan
 * (lihat config/wa_config.php), fungsi ini diam-diam tidak melakukan apa
 * pun (tidak akan menghentikan alur utama aplikasi).
 *
 * Format API WAHA (dari dokumentasi resmi https://waha.devlike.pro/):
 *   POST {WAHA_BASE_URL}/api/sendText
 *   Header : Content-Type: application/json, X-Api-Key: {WAHA_API_KEY}
 *   Body   : {"chatId": "62812xxxxxxx@c.us", "text": "...", "session": "default"}
 */

/**
 * Kirim notifikasi WA ke satu nomor lewat WAHA. $nomorTujuan format bebas
 * (0812../62812../+62812..) -- otomatis dirapikan ke format 62xxxxxxxxxx@c.us
 * sesuai yang diminta WAHA.
 * Mengembalikan true kalau berhasil terkirim (atau kalau gateway memang
 * belum aktif -- supaya tidak menghentikan alur utama aplikasi), false
 * kalau gateway aktif tapi pengiriman gagal (dicatat ke error_log).
 */
function notify_wa($nomorTujuan, $pesan)
{
    if (!wa_cfg('aktif') || wa_cfg('url') === '') {
        return true; // fitur belum diaktifkan, diam-diam dilewati
    }
    if (empty($nomorTujuan)) {
        return true; // pegawai belum punya nomor tercatat, tidak dianggap error
    }

    // Rapikan nomor ke format 62xxxxxxxxxx (kode negara 62, tanpa 0/+ di depan)
    $nomorRapi = preg_replace('/[^0-9]/', '', $nomorTujuan);
    if (substr($nomorRapi, 0, 1) === '0') {
        $nomorRapi = '62' . substr($nomorRapi, 1);
    } elseif (substr($nomorRapi, 0, 2) !== '62') {
        $nomorRapi = '62' . $nomorRapi;
    }
    $chatId = $nomorRapi . '@c.us';

    $url = rtrim(wa_cfg('url'), '/') . '/api/sendText';
    $payload = json_encode(array(
        'chatId'  => $chatId,
        'text'    => $pesan,
        'session' => wa_cfg('session'),
    ));

    $header = array('Content-Type: application/json', 'Accept: application/json');
    if (wa_cfg('api_key') !== '') {
        $header[] = 'X-Api-Key: ' . wa_cfg('api_key');
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $hasil = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errorCurl = curl_error($ch);
    curl_close($ch);

    if ($errorCurl || $httpCode >= 400) {
        error_log('SICUPAL notify_wa (WAHA) gagal: ' . $errorCurl . ' | HTTP ' . $httpCode . ' | respon: ' . $hasil);
        return false;
    }
    return true;
}

/**
 * Kirim WA ke banyak nomor sekaligus (array NIP -> otomatis ambil nomor
 * dari tabel pegawai). Dipakai supaya kode pemanggil tidak perlu query
 * nomor telepon manual tiap kali.
 */
function notify_wa_nips($nips, $pesan)
{
    if (!wa_cfg('aktif')) {
        return;
    }
    if (!is_array($nips)) {
        $nips = array($nips);
    }
    if (empty($nips)) {
        return;
    }
    $db = get_db();
    $placeholders = implode(',', array_fill(0, count($nips), '?'));
    $stmt = $db->prepare("SELECT no_telepon FROM pegawai WHERE nip IN ($placeholders) AND no_telepon IS NOT NULL AND no_telepon != ''");
    $stmt->execute($nips);
    foreach ($stmt->fetchAll() as $row) {
        notify_wa($row['no_telepon'], $pesan);
    }
}
/**
 * Panggil API WAHA apa saja (dipakai menu Pengaturan > Nomor WhatsApp untuk
 * cek status sesi, ganti nomor/scan QR, dsb -- poin revisi 19).
 * Mengembalikan array('ok' => bool, 'http' => int, 'json' => array|null,
 * 'mentah' => string, 'error' => string).
 */
function waha_request($metode, $path, $body = null, $timeout = 12)
{
    $urlDasar = rtrim(wa_cfg('url'), '/');
    if ($urlDasar === '') {
        return array('ok' => false, 'http' => 0, 'json' => null, 'mentah' => '', 'error' => 'Alamat server WAHA belum diisi di Pengaturan > Token WAHA.');
    }
    $header = array('Accept: application/json');
    if (wa_cfg('api_key') !== '') {
        $header[] = 'X-Api-Key: ' . wa_cfg('api_key');
    }
    $ch = curl_init($urlDasar . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($metode));
    if ($body !== null) {
        $header[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    } elseif (strtoupper($metode) === 'POST') {
        $header[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
    $mentah = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    $json = null;
    if (is_string($mentah) && $mentah !== '') {
        $json = json_decode($mentah, true);
    }
    return array(
        'ok' => ($err === '' && $http >= 200 && $http < 300),
        'http' => $http,
        'json' => is_array($json) ? $json : null,
        'mentah' => is_string($mentah) ? $mentah : '',
        'error' => $err,
    );
}

/** Rapikan nomor HP ke format 62xxxxxxxxxx (tanpa +/0 di depan). */
function rapikan_nomor_wa($nomor)
{
    $n = preg_replace('/[^0-9]/', '', (string) $nomor);
    if (substr($n, 0, 1) === '0') {
        $n = '62' . substr($n, 1);
    } elseif ($n !== '' && substr($n, 0, 2) !== '62') {
        $n = '62' . $n;
    }
    return $n;
}

// =====================================================================
// TEMPLATE ISI PESAN WHATSAPP (diatur di Pengaturan > Nomor WhatsApp)
// =====================================================================
//
// Isi setiap pesan WA disimpan di tabel `pengaturan` dengan kunci
// "wa_tpl_<kode>". Kalau belum pernah diubah, dipakai teks bawaan di bawah
// (sama persis dengan pesan versi sebelumnya), jadi Superadmin bisa
// mengubah kata-kata pesan tanpa membongkar kode.
//
// Aturan penulisan template:
// - {nama_variabel} diganti data sebenarnya (daftar per template di UI).
// - Baris yang berisi variabel KOSONG otomatis dihilangkan (mis. baris
//   "*Nomor Surat:* {nomor_surat}" tidak muncul kalau nomor surat belum ada).
// - Format WhatsApp biasa: *tebal*, _miring_, ~coret~.

/** Variabel yang tersedia di semua template berbasis data cuti. */
function wa_variabel_cuti()
{
    return array(
        'nama_penerima'   => 'Nama penerima pesan ini (dengan gelar)',
        'nama'            => 'Nama pemohon cuti (huruf besar + gelar)',
        'nip'             => 'NIP pemohon',
        'jabatan'         => 'Jabatan pemohon',
        'unit_kerja'      => 'Unit kerja pemohon',
        'status_pegawai'  => 'Jabatan + keterangan (PPPK)/(Satker Luar)',
        'jenis_cuti'      => 'Jenis cuti, mis. Tahunan',
        'tanggal_mulai'   => 'Tanggal mulai cuti (DD/MM/YYYY)',
        'tanggal_selesai' => 'Tanggal selesai cuti (DD/MM/YYYY)',
        'lama_cuti'       => 'Lama cuti (angka hari)',
        'keperluan'       => 'Alasan/keperluan cuti',
        'alamat_cuti'     => 'Alamat selama cuti',
        'nomor_wa'        => 'Nomor WhatsApp pemohon',
        'waktu_pengajuan' => 'Waktu pengajuan',
        'nomor_surat'     => 'Nomor surat (kosong = baris dihilangkan)',
        'status'          => 'Status/tahap terbaru pengajuan',
        'waktu_disetujui' => 'Waktu disetujui final (kosong = baris dihilangkan)',
        'waktu_proses'    => 'Waktu tahap terakhir diproses (DD/MM/YYYY JJ:MM)',
        'link'            => 'Link pribadi ke halaman persetujuan / lihat surat',
        'nama_aplikasi'   => 'Nama aplikasi (' . APP_NAME . ')',
    );
}

function wa_variabel_plh()
{
    return array(
        'nama_penerima'   => 'Nama PLH (dengan gelar)',
        'peran_plh'       => 'PLH Atasan / PLH Ketua / PLH Sekretaris',
        'nama_pejabat'    => 'Nama pejabat yang digantikan (dengan gelar)',
        'jabatan_pejabat' => 'Jabatan pejabat yang digantikan',
        'link_aplikasi'   => 'Alamat login SICUPAL',
        'nama_aplikasi'   => 'Nama aplikasi (' . APP_NAME . ')',
    );
}

/** Daftar semua template pesan WA: grup, judul, keterangan, variabel, teks bawaan. */
function wa_template_daftar()
{
    // Blok rincian cuti yang sama untuk semua pesan berbasis pengajuan cuti
    $rincian = "*Nama:* {nama}\n"
        . "*Status Pegawai:* {status_pegawai}\n"
        . "*Jenis Cuti:* Cuti {jenis_cuti}\n"
        . "*Tanggal Mulai:* {tanggal_mulai}\n"
        . "*Tanggal Selesai:* {tanggal_selesai}\n"
        . "*Lama Cuti:* {lama_cuti} hari\n"
        . "*Keperluan:* {keperluan}\n"
        . "*Alamat Selama Cuti:* {alamat_cuti}\n"
        . "*Nomor WhatsApp:* {nomor_wa}\n"
        . "*Waktu Pengajuan:* {waktu_pengajuan}\n"
        . "*Nomor Surat:* {nomor_surat}\n";
    $linkProses = "\nKlik link berikut untuk melihat dan memproses permohonan cuti (tanpa login):\n{link}\n\nTerima kasih.";
    $linkLihat = "\nKlik link berikut untuk melihat surat permohonan cuti:\n{link}\n\nTerima kasih.";

    $varCuti = wa_variabel_cuti();
    $varPlh = wa_variabel_plh();
    $gProses = 'Ke Pemroses (yang memverifikasi / menyetujui)';
    $gPemohon = 'Ke Pemohon Cuti';
    $gLain = 'Pemberitahuan Lain';
    $gAkun = 'Akun & Tes';

    return array(
        // ------------------------------------------------ KE PEMROSES
        'pemroses_verifikasi' => array(
            'grup' => $gProses,
            'judul' => 'Ke Petugas Verifikasi Kepegawaian',
            'keterangan' => 'Dikirim ke semua Petugas Verifikasi Kepegawaian saat ada pengajuan cuti baru yang harus diverifikasi.',
            'variabel' => $varCuti, 'wajib' => array('link'),
            'bawaan' => "*{nama_aplikasi} - Pengajuan Cuti Baru*\n\n"
                . "Yth. Petugas Verifikasi Kepegawaian,\n\n"
                . "Ada pengajuan cuti baru yang menunggu diverifikasi:\n\n"
                . $rincian . $linkProses,
        ),
        'pemroses_atasan' => array(
            'grup' => $gProses,
            'judul' => 'Ke Atasan Langsung',
            'keterangan' => 'Dikirim ke Atasan Langsung pemohon setelah pengajuan diverifikasi Kepegawaian.',
            'variabel' => $varCuti, 'wajib' => array('link'),
            'bawaan' => "*{nama_aplikasi} - Permohonan Persetujuan Cuti*\n\n"
                . "Yth. Atasan Langsung,\n\n"
                . "Ada pengajuan cuti pegawai yang telah diverifikasi Kepegawaian dan menunggu persetujuan Bapak/Ibu:\n\n"
                . $rincian . $linkProses,
        ),
        'pemroses_ketua' => array(
            'grup' => $gProses,
            'judul' => 'Ke Ketua (PNS & Satker Luar)',
            'keterangan' => 'Dikirim ke Ketua untuk persetujuan akhir cuti PNS (setelah Atasan Langsung) dan pengajuan Satker Luar (langsung ke Ketua).',
            'variabel' => $varCuti, 'wajib' => array('link'),
            'bawaan' => "*{nama_aplikasi} - Permohonan Persetujuan Cuti*\n\n"
                . "Yth. Ketua Pengadilan Tinggi Tata Usaha Negara Palembang,\n\n"
                . "Ada pengajuan cuti yang menunggu persetujuan akhir Bapak/Ibu:\n\n"
                . $rincian . $linkProses,
        ),
        'pemroses_sekretaris' => array(
            'grup' => $gProses,
            'judul' => 'Ke Sekretaris (PPPK)',
            'keterangan' => 'Dikirim ke Sekretaris untuk persetujuan akhir cuti PPPK (setelah Atasan Langsung).',
            'variabel' => $varCuti, 'wajib' => array('link'),
            'bawaan' => "*{nama_aplikasi} - Permohonan Persetujuan Cuti*\n\n"
                . "Yth. Sekretaris Pengadilan Tinggi Tata Usaha Negara Palembang,\n\n"
                . "Ada pengajuan cuti PPPK yang menunggu persetujuan akhir Bapak/Ibu:\n\n"
                . $rincian . $linkProses,
        ),

        // ------------------------------------------------ KE PEMOHON
        'pemohon_diajukan' => array(
            'grup' => $gPemohon,
            'judul' => 'Pengajuan berhasil dikirim',
            'keterangan' => 'Dikirim ke pemohon sesaat setelah ia mengajukan cuti.',
            'variabel' => $varCuti, 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Pengajuan Cuti Terkirim*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Pengajuan cuti Anda berhasil dikirim dengan rincian berikut:\n\n"
                . $rincian
                . "\n*Status:* {status}\n" . $linkLihat,
        ),
        'pemohon_diproses' => array(
            'grup' => $gPemohon,
            'judul' => 'Pengajuan diteruskan ke tahap berikutnya',
            'keterangan' => 'Dikirim ke pemohon setiap kali pengajuannya lolos satu tahap (diverifikasi Kepegawaian, disetujui Atasan, atau diteruskan ke Sekretaris MA).',
            'variabel' => $varCuti, 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Perkembangan Pengajuan Cuti*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Pengajuan cuti Anda telah diproses dan diteruskan ke tahap berikutnya:\n\n"
                . $rincian
                . "\n*Status:* {status}\n*Waktu Diproses:* {waktu_proses}\n" . $linkLihat,
        ),
        'pemohon_disetujui' => array(
            'grup' => $gPemohon,
            'judul' => 'Cuti disetujui (final)',
            'keterangan' => 'Dikirim ke pemohon setelah Ketua / Sekretaris menyetujui cuti.',
            'variabel' => $varCuti, 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Cuti Disetujui*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Pengajuan cuti Anda telah *disetujui*:\n\n"
                . $rincian
                . "\n*Status:* {status}\n*Waktu Disetujui:* {waktu_disetujui}\n"
                . "\nKlik link berikut untuk melihat dan mengunduh formulir cuti Anda:\n{link}\n\nTerima kasih.",
        ),
        'pemohon_dikembalikan' => array(
            'grup' => $gPemohon,
            'judul' => 'Pengajuan dikembalikan untuk diperbaiki',
            'keterangan' => 'Dikirim ke pemohon saat Kepegawaian / Atasan / Ketua / Sekretaris mengembalikan pengajuan untuk diperbaiki.',
            'variabel' => array_merge($varCuti, array('catatan' => 'Catatan dari yang mengembalikan')), 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Pengajuan Cuti Dikembalikan*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Pengajuan cuti Anda dikembalikan untuk diperbaiki:\n\n"
                . $rincian
                . "\n*Status:* {status}\n*Catatan:* {catatan}\n*Waktu Diproses:* {waktu_proses}\n"
                . "\nSilakan perbaiki pengajuan Anda di {nama_aplikasi}. Detail dapat dilihat melalui link berikut:\n{link}\n\nTerima kasih.",
        ),
        'pemohon_ditolak' => array(
            'grup' => $gPemohon,
            'judul' => 'Pengajuan ditolak / tidak disetujui',
            'keterangan' => 'Dikirim ke pemohon saat pengajuan ditolak Kepegawaian / Atasan, atau tidak disetujui Ketua / Sekretaris.',
            'variabel' => array_merge($varCuti, array('catatan' => 'Alasan penolakan')), 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Pengajuan Cuti Tidak Disetujui*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Mohon maaf, pengajuan cuti Anda tidak dapat disetujui:\n\n"
                . $rincian
                . "\n*Status:* {status}\n*Catatan:* {catatan}\n*Waktu Diproses:* {waktu_proses}\n" . $linkLihat,
        ),

        'pemohon_ditangguhkan' => array(
            'grup' => $gPemohon,
            'judul' => 'Cuti ditangguhkan',
            'keterangan' => 'Dikirim ke pemohon saat Ketua menangguhkan cuti (disertai surat penangguhan). Sisa cuti tidak dipotong.',
            'variabel' => array_merge($varCuti, array('catatan' => 'Alasan penangguhan')), 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Pengajuan Cuti Ditangguhkan*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Pengajuan cuti Anda *ditangguhkan* karena kepentingan dinas:\n\n"
                . $rincian
                . "\n*Status:* {status}\n*Alasan:* {catatan}\n*Waktu Diproses:* {waktu_proses}\n"
                . "\nSisa cuti Anda tidak dipotong. Surat penangguhan dan formulir dapat dilihat melalui link berikut:\n{link}\n\nTerima kasih.",
        ),

        // ------------------------------------------------ PEMBERITAHUAN LAIN
        'atasan_perbantuan' => array(
            'grup' => $gLain,
            'judul' => 'Ke Atasan Perbantuan',
            'keterangan' => 'Dikirim ke Atasan Perbantuan (atasan di unit tempat pegawai diperbantukan) setelah cuti pegawai tsb disetujui final. Hanya pemberitahuan.',
            'variabel' => $varCuti, 'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Informasi Cuti Pegawai Perbantuan*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Untuk diketahui, cuti pegawai perbantuan di unit Bapak/Ibu telah disetujui (tidak memerlukan persetujuan Bapak/Ibu):\n\n"
                . $rincian
                . "*Waktu Disetujui:* {waktu_disetujui}\n"
                . "\nKlik link berikut untuk melihat surat cuti yang telah disetujui:\n{link}\n\nTerima kasih.",
        ),
        'plh_ditunjuk' => array(
            'grup' => $gLain,
            'judul' => 'Ke PLH saat ditunjuk',
            'keterangan' => 'Dikirim ke pegawai yang ditunjuk sebagai PLH di menu Kelola PLH, sesaat setelah Superadmin menyimpan penunjukan.',
            'variabel' => array_merge($varPlh, array(
                'tanggal_mulai'   => 'Tanggal mulai tugas PLH',
                'tanggal_selesai' => 'Tanggal selesai tugas PLH (atau "waktu yang belum ditentukan")',
                'keterangan'      => 'Keterangan penunjukan (kosong = baris dihilangkan)',
            )),
            'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Penunjukan PLH*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Bapak/Ibu ditunjuk sebagai *{peran_plh}* untuk menggantikan sementara:\n\n"
                . "*Nama:* {nama_pejabat}\n"
                . "*Jabatan:* {jabatan_pejabat}\n"
                . "*Periode:* {tanggal_mulai} s.d. {tanggal_selesai}\n"
                . "*Keterangan:* {keterangan}\n\n"
                . "Selama periode tersebut, permohonan cuti yang menjadi wewenang pejabat di atas dapat Bapak/Ibu proses melalui link berikut:\n"
                . "{link_aplikasi}\n\nTerima kasih.",
        ),
        'plh_cuti' => array(
            'grup' => $gLain,
            'judul' => 'Ke PLH saat pejabat yang digantikan cuti',
            'keterangan' => 'Dikirim ke PLH aktif setelah cuti pejabat yang ia gantikan disetujui final (periode PLH beririsan dengan tanggal cuti).',
            'variabel' => array_merge($varPlh, array(
                'jenis_cuti'      => 'Jenis cuti pejabat',
                'tanggal_mulai'   => 'Tanggal mulai cuti (DD/MM/YYYY)',
                'tanggal_selesai' => 'Tanggal selesai cuti (DD/MM/YYYY)',
                'lama_cuti'       => 'Lama cuti (angka hari)',
            )),
            'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Pemberitahuan Tugas PLH*\n\n"
                . "Yth. {nama_penerima},\n\n"
                . "Cuti pejabat yang Bapak/Ibu gantikan sebagai *{peran_plh}* telah disetujui:\n\n"
                . "*Nama:* {nama_pejabat}\n"
                . "*Jabatan:* {jabatan_pejabat}\n"
                . "*Jenis Cuti:* Cuti {jenis_cuti}\n"
                . "*Tanggal Mulai:* {tanggal_mulai}\n"
                . "*Tanggal Selesai:* {tanggal_selesai}\n"
                . "*Lama Cuti:* {lama_cuti} hari\n\n"
                . "Selama masa cuti tersebut, mohon Bapak/Ibu melaksanakan tugas sebagai {peran_plh}, termasuk memproses permohonan cuti melalui link berikut:\n"
                . "{link_aplikasi}\n\nTerima kasih.",
        ),

        // ------------------------------------------------ AKUN & TES
        'lupa_password' => array(
            'grup' => $gAkun,
            'judul' => 'Ke Superadmin: permintaan reset password',
            'keterangan' => 'Dikirim ke semua Superadmin saat pegawai mengisi form "Lupa password?" di halaman login.',
            'variabel' => array(
                'nama' => 'Nama pegawai yang meminta reset',
                'nip' => 'NIP pegawai',
                'keterangan' => 'Keterangan yang ditulis pegawai (kosong = baris dihilangkan)',
                'link_aplikasi' => 'Alamat login SICUPAL',
                'nama_aplikasi' => 'Nama aplikasi (' . APP_NAME . ')',
            ),
            'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Permintaan Reset Password*\n\n"
                . "Yth. Superadmin,\n\n"
                . "Ada permintaan reset password dari pegawai berikut:\n\n"
                . "*Nama:* {nama}\n*NIP:* {nip}\n*Keterangan:* {keterangan}\n\n"
                . "Silakan proses di {nama_aplikasi} > Kelola Akun & Password.\n\nTerima kasih.",
        ),
        'reset_password' => array(
            'grup' => $gAkun,
            'judul' => 'Ke Pegawai: password baru',
            'keterangan' => 'Dikirim ke pegawai saat Superadmin mereset password di Kelola Akun & Password dan mencentang "kirim via WhatsApp".',
            'variabel' => array(
                'nama' => 'Nama pegawai',
                'nip' => 'NIP pegawai',
                'password_baru' => 'Password baru (WAJIB ada)',
                'link_aplikasi' => 'Alamat login SICUPAL',
                'nama_aplikasi' => 'Nama aplikasi (' . APP_NAME . ')',
            ),
            'wajib' => array('password_baru'),
            'bawaan' => "*{nama_aplikasi} - Password Direset*\n\n"
                . "Yth. {nama},\n\n"
                . "Password akun {nama_aplikasi} Anda sudah direset oleh Superadmin:\n\n"
                . "*NIP:* {nip}\n*Password Baru:* {password_baru}\n\n"
                . "Segera login melalui link berikut lalu ganti password Anda di menu Profil:\n{link_aplikasi}\n\n"
                . "Abaikan pesan ini jika Anda tidak meminta reset password.\n\nTerima kasih.",
        ),
        'tes' => array(
            'grup' => $gAkun,
            'judul' => 'Pesan tes',
            'keterangan' => 'Dikirim lewat tombol "Kirim Tes" di halaman ini.',
            'variabel' => array(
                'waktu' => 'Waktu pengiriman (DD/MM/YYYY JJ:MM)',
                'nama_aplikasi' => 'Nama aplikasi (' . APP_NAME . ')',
            ),
            'wajib' => array(),
            'bawaan' => "*{nama_aplikasi} - Tes Notifikasi*\n\nTes notifikasi WhatsApp dari {nama_aplikasi} ({waktu}).\n\nTerima kasih.",
        ),
    );
}

/** Teks template yang berlaku (hasil ubahan Superadmin, atau bawaan). */
function wa_template_get($kode)
{
    $daftar = wa_template_daftar();
    if (!isset($daftar[$kode])) {
        return '';
    }
    $simpanan = function_exists('pengaturan_get') ? pengaturan_get('wa_tpl_' . $kode, null) : null;
    if ($simpanan !== null && trim($simpanan) !== '') {
        return $simpanan;
    }
    return $daftar[$kode]['bawaan'];
}

/** Apakah template ini sudah diubah dari teks bawaan. */
function wa_template_diubah($kode)
{
    $daftar = wa_template_daftar();
    return isset($daftar[$kode]) && str_replace("\r\n", "\n", wa_template_get($kode)) !== $daftar[$kode]['bawaan'];
}

/** Daftar {variabel} di teks yang tidak dikenal oleh template $kode. */
function wa_template_variabel_asing($kode, $teks)
{
    $daftar = wa_template_daftar();
    $kenal = isset($daftar[$kode]) ? $daftar[$kode]['variabel'] : array();
    $asing = array();
    if (preg_match_all('/\{([A-Za-z0-9_]+)\}/', (string) $teks, $m)) {
        foreach (array_unique($m[1]) as $v) {
            if (!array_key_exists($v, $kenal)) {
                $asing[] = '{' . $v . '}';
            }
        }
    }
    return $asing;
}

/**
 * Ubah template jadi pesan siap kirim. Variabel dikenal diganti nilainya;
 * baris yang memuat variabel bernilai kosong dihilangkan; baris kosong
 * berlebih dirapikan. $teks opsional (dipakai pratinjau sebelum disimpan).
 */
function wa_render($kode, $vars, $teks = null)
{
    if ($teks === null) {
        $teks = wa_template_get($kode);
    }
    if (!isset($vars['nama_aplikasi'])) {
        $vars['nama_aplikasi'] = APP_NAME;
    }
    if (!isset($vars['link_aplikasi'])) {
        $vars['link_aplikasi'] = rtrim(BASE_URL, '/') . '/';
    }
    $teks = str_replace(array("\r\n", "\r"), "\n", (string) $teks);
    $hasil = array();
    foreach (explode("\n", $teks) as $baris) {
        $adaKosong = false;
        $baru = preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function ($m) use ($vars, &$adaKosong) {
            if (!array_key_exists($m[1], $vars)) {
                return $m[0]; // variabel tidak dikenal: biarkan apa adanya
            }
            $nilai = trim((string) $vars[$m[1]]);
            if ($nilai === '') {
                $adaKosong = true;
            }
            return $nilai;
        }, $baris);
        if ($adaKosong) {
            continue;
        }
        $hasil[] = rtrim($baru);
    }
    $pesan = preg_replace("/\n{3,}/", "\n\n", implode("\n", $hasil));
    return trim($pesan);
}

/** Data contoh untuk pratinjau & kirim tes template. */
function wa_contoh_vars($kode)
{
    $cuti = array(
        'nama_penerima' => 'Dr. Contoh Pejabat, S.H., M.H.',
        'nama' => 'BUDI SANTOSO, S.H.',
        'nip' => '199001012015031001',
        'jabatan' => 'Panitera Pengganti',
        'unit_kerja' => 'Kepaniteraan',
        'status_pegawai' => 'Panitera Pengganti',
        'jenis_cuti' => 'Tahunan',
        'tanggal_mulai' => '01/12/2026',
        'tanggal_selesai' => '05/12/2026',
        'lama_cuti' => '5',
        'keperluan' => 'Urusan keluarga',
        'alamat_cuti' => 'Jl. Contoh No. 1, Palembang',
        'nomor_wa' => '081234567890',
        'waktu_pengajuan' => date('Y-m-d H:i:s'),
        'nomor_surat' => 'W6-TUN/123/KP.05.1/XII/2026',
        'status' => 'Diverifikasi Kepegawaian, Menunggu Persetujuan Atasan Langsung',
        'waktu_disetujui' => date('d/m/Y H:i'),
        'link' => rtrim(BASE_URL, '/') . '/persetujuan.php?k=contoh',
    );
    $plh = array(
        'nama_penerima' => 'Contoh PLH, S.H.',
        'peran_plh' => 'PLH Atasan',
        'nama_pejabat' => 'Contoh Kepala Subbagian, S.E.',
        'jabatan_pejabat' => 'Kepala Subbagian Kepegawaian dan Teknologi Informasi',
    );
    $cuti['waktu_proses'] = date('d/m/Y H:i');
    $cuti['catatan'] = $kode === 'pemohon_ditangguhkan' ? 'Kepentingan dinas mendesak (persiapan pemeriksaan).' : 'Mohon lampirkan dokumen pendukung.';
    $statusContoh = array(
        'pemohon_diajukan' => 'Diajukan, menunggu verifikasi Kepegawaian',
        'pemohon_diproses' => 'Diverifikasi Kepegawaian, Menunggu Atasan',
        'pemohon_disetujui' => 'Disetujui Ketua',
        'pemohon_dikembalikan' => 'Dikembalikan Kepegawaian untuk diperbaiki',
        'pemohon_ditolak' => 'Ditolak Atasan Langsung',
        'pemohon_ditangguhkan' => 'Ditangguhkan Ketua',
        'atasan_perbantuan' => 'Disetujui',
    );
    if (isset($statusContoh[$kode])) {
        $cuti['status'] = $statusContoh[$kode];
    }
    if (strpos($kode, 'pemohon_') === 0) {
        $cuti['nama_penerima'] = 'Budi Santoso, S.H.';
    }
    if (strpos($kode, 'pemroses_') === 0 || strpos($kode, 'pemohon_') === 0 || $kode === 'atasan_perbantuan') {
        if (in_array($kode, array('pemroses_ketua', 'pemroses_sekretaris'), true)) {
            $cuti['status_pegawai'] = $kode === 'pemroses_sekretaris' ? 'Pranata Komputer (PPPK)' : 'Panitera Pengganti';
        }
        return $cuti;
    }
    switch ($kode) {
        case 'plh_ditunjuk':
            return array_merge($plh, array('tanggal_mulai' => '01/12/2026', 'tanggal_selesai' => '05/12/2026', 'keterangan' => 'Pejabat yang bersangkutan cuti tahunan'));
        case 'plh_cuti':
            return array_merge($plh, array('jenis_cuti' => 'Tahunan', 'tanggal_mulai' => '01/12/2026', 'tanggal_selesai' => '05/12/2026', 'lama_cuti' => '5'));
        case 'lupa_password':
            return array('nama' => 'Budi Santoso, S.H.', 'nip' => '199001012015031001', 'keterangan' => 'Lupa password setelah ganti HP');
        case 'reset_password':
            return array('nama' => 'Budi Santoso, S.H.', 'nip' => '199001012015031001', 'password_baru' => 'Contoh1234');
        case 'tes':
            return array('waktu' => date('d/m/Y H:i'));
    }
    return array();
}

/** Render template lalu kirim ke 1 NIP (nomor diambil dari data pegawai). */
function kirim_wa_tpl_ke_nip($nip, $kode, $vars)
{
    if (!wa_cfg('aktif')) {
        return true;
    }
    $p = ambil_pegawai_by_nip($nip);
    if (!$p || empty($p['no_telepon'])) {
        return false;
    }
    if (!isset($vars['nama_penerima'])) {
        $vars['nama_penerima'] = nama_dengan_gelar($p);
    }
    $pesan = wa_render($kode, $vars);
    if ($pesan === '') {
        return false;
    }
    return notify_wa($p['no_telepon'], $pesan);
}
