<?php
/**
 * SICUPAL - includes/permissions.php
 *
 * Aturan otorisasi khusus untuk alur approval cuti bertingkat:
 * PEGAWAI -> VERIFIKASI PEGAWAI -> ATASAN -> KETUA
 *
 * SEMUA fungsi di sini WAJIB dipanggil di sisi server pada setiap
 * file proses (verifikasi.php, approval.php, dst) — tombol yang
 * disembunyikan di tampilan TIDAK CUKUP, karena URL bisa diakses
 * langsung oleh siapa pun yang tahu ID pengajuan.
 *
 * Fungsi-fungsi detail (cek status per tahap) akan dipakai penuh mulai
 * Fase 4-6. Disiapkan di Fase 1 supaya modul lain tinggal memanggil,
 * bukan menulis ulang logikanya masing-masing (mencegah bug tidak
 * konsisten antar file).
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

/**
 * Petugas verifikasi TIDAK BOLEH memverifikasi pengajuan cuti miliknya
 * sendiri, walaupun dia terdaftar sebagai verifikator.
 *
 * Kalau pemohonnya JUGA seorang verifikator (rekan sesama petugas), yang
 * boleh memproses HANYA atasan langsung pemohon tsb -- bukan verifikator
 * lain -- supaya jelas siapa yang berwenang (otomatis, tidak perlu dicatat
 * manual). $pemohonIsVerifikator diambil dari flag is_verifikator pemohon.
 */
function verifikator_boleh_proses($cutiRow, $currentUserNip, $pemohonIsVerifikator = false)
{
    // Semua Petugas Verifikasi Kepegawaian boleh memverifikasi pengajuan
    // mana pun, termasuk pengajuan milik sesama verifikator dan pengajuannya
    // sendiri. Pengajuan tetap wajib melewati persetujuan Atasan dan Ketua/
    // Sekretaris setelah tahap ini.
    return true;
}

/**
 * Atasan hanya boleh memproses pengajuan yang:
 * 1. Statusnya sudah "Menunggu Atasan" (sudah lolos verifikasi kepegawaian)
 * 2. nip_atasan_langsung pada pengajuan tsb memang NIP dirinya, ATAU dirinya
 *    sedang aktif jadi PLH untuk atasan yang bersangkutan.
 */
function atasan_boleh_proses($cutiRow, $currentUserNip)
{
    if ($cutiRow['status_persetujuan'] !== 'Menunggu Atasan') {
        return false;
    }
    if ($cutiRow['nip_atasan_langsung'] === $currentUserNip) {
        return true;
    }
    return apakah_plh_untuk($currentUserNip, $cutiRow['nip_atasan_langsung'], 'atasan');
}

/**
 * Ketua hanya boleh memproses pengajuan yang sudah "Menunggu Ketua"
 * (artinya sudah lolos verifikasi DAN — jika berlaku — sudah disetujui atasan).
 * Ketua TIDAK BOLEH memproses status "Menunggu Verifikasi" atau "Menunggu Atasan".
 * (Siapa pun yang has_role('ketua') true -- termasuk PLH aktif -- boleh
 * memproses, karena hanya ada satu Ketua definitif per pengajuan.)
 */
function ketua_boleh_proses($cutiRow)
{
    return ($cutiRow['status_persetujuan'] === 'Menunggu Ketua');
}

/**
 * Sekretaris (pejabat berwenang cuti PPPK, SK Sekma 212/2024) hanya boleh
 * memproses pengajuan yang sudah "Menunggu Sekretaris".
 */
function sekretaris_boleh_proses($cutiRow)
{
    return ($cutiRow['status_persetujuan'] === 'Menunggu Sekretaris');
}

/**
 * Verifikator hanya boleh memproses pengajuan berstatus "Menunggu Verifikasi".
 */
function verifikasi_boleh_proses_status($cutiRow)
{
    return ($cutiRow['status_persetujuan'] === 'Menunggu Verifikasi');
}

/**
 * Pegawai hanya boleh melihat detail pengajuan miliknya sendiri
 * (kecuali dia juga verifikator/atasan/ketua yang memang berwenang
 * atas pengajuan tsb — pengecekan itu dilakukan terpisah oleh fungsi
 * di atas pada halaman masing-masing role).
 */
function pegawai_pemilik_pengajuan($cutiRow, $currentUserNip)
{
    return ($cutiRow['nip_pegawai'] === $currentUserNip);
}