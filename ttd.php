<?php
/**
 * SICUPAL - ttd.php?k=KODE
 *
 * v2.17: halaman hasil pindai QR tanda tangan pada formulir cuti.
 * Dibuka TANPA LOGIN (siapa pun yang memegang formulir bisa memeriksa
 * keasliannya). Kode di QR berisi HMAC rahasia aplikasi sehingga tidak
 * bisa ditebak; data selalu dibaca langsung dari database SICUPAL,
 * jadi kalau cuti kemudian dibatalkan/dihapus, halaman ini ikut menunjukkannya.
 * Hanya informasi seperlunya yang ditampilkan (NIP disamarkan, tanpa alamat/
 * nomor telepon/lampiran).
 */
require_once dirname(__FILE__) . '/includes/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$kode = isset($_GET['k']) ? $_GET['k'] : '';
$hasil = cek_kode_verifikasi_ttd($kode);
$cuti = $hasil ? ambil_cuti_lengkap($hasil['id']) : null;

/** NIP disamarkan: 6 digit awal + **** + 4 digit akhir. */
function nip_samar($nip)
{
    $nip = preg_replace('/\D/', '', (string) $nip);
    return strlen($nip) > 10 ? substr($nip, 0, 6) . str_repeat('*', strlen($nip) - 10) . substr($nip, -4) : $nip;
}

$keadaan = 'tidak_valid';
$info = array();
if ($cuti) {
    $isPppk = isset($cuti['status_kepegawaian']) && $cuti['status_kepegawaian'] === 'PPPK';
    if ($hasil['blok'] === 'm') {
        // v2.21: tanda tangan PEMOHON (bagian VI "Hormat Saya") juga berbentuk QR
        $status = 'Diajukan';
        $nipTtd = $cuti['nip_pegawai'];
        $peranTtd = 'Pemohon Cuti (Hormat Saya, bagian VI)';
        $waktuTtd = $cuti['tanggal_diajukan'];
    } elseif ($hasil['blok'] === 'a') {
        $status = status_bagian_vii($cuti);
        $nipTtd = $cuti['nip_atasan_langsung'];
        $peranTtd = 'Atasan Langsung (Pertimbangan, bagian VII)';
        $waktuTtd = !empty($cuti['tanggal_approval_atasan']) ? $cuti['tanggal_approval_atasan']
            : ($status !== '' && $status !== 'Menunggu Atasan' ? $cuti['tanggal_disetujui'] : null);
    } else {
        $status = $cuti['status_approval_ketua'];
        $nipTtd = $cuti['nip_ketua'];
        $peranTtd = ($isPppk ? 'Sekretaris' : 'Ketua') . ' (Keputusan Pejabat yang Berwenang, bagian VIII)';
        $waktuTtd = $cuti['tanggal_disetujui'];
    }
    $labelKeputusan = array('Diajukan' => 'DIAJUKAN OLEH PEMOHON', 'Disetujui' => 'DISETUJUI', 'Ditolak' => 'TIDAK DISETUJUI', 'Ditangguhkan' => 'DITANGGUHKAN',
        'Dikembalikan' => 'PERUBAHAN / DIKEMBALIKAN', 'Perubahan' => 'PERUBAHAN / DIKEMBALIKAN');
    $penandatangan = ambil_pegawai_by_nip($nipTtd);
    if (!isset($labelKeputusan[$status]) || empty($waktuTtd)) {
        $keadaan = 'belum';
    } elseif ($cuti['status_persetujuan'] === 'Dibatalkan') {
        $keadaan = 'dibatalkan';
    } else {
        $keadaan = 'sah';
    }
    $info = array(
        'Jenis Surat' => nama_jenis_surat_cuti($cuti['jenis_cuti'], $isPppk),
        'Nomor Surat' => trim((string) $cuti['nomor_surat_manual']) !== '' ? $cuti['nomor_surat_manual'] : '-',
        'Keputusan' => isset($labelKeputusan[$status]) ? ($hasil['blok'] === 'm' ? 'Diajukan oleh pemohon' : $labelKeputusan[$status]) : '-',
        'Ditandatangani oleh' => $penandatangan ? nama_dengan_gelar($penandatangan) : '-',
        'Jabatan Penandatangan' => $penandatangan ? $penandatangan['jabatan'] : '-',
        'Sebagai' => $peranTtd,
        'Tanggal Tanda Tangan' => $waktuTtd ? format_tanggal_indo(substr($waktuTtd, 0, 10)) . ', pukul ' . date('H:i', strtotime($waktuTtd)) . ' WIB' : '-',
        'Pemohon Cuti' => nama_wa($cuti),
        'NIP Pemohon' => nip_samar($cuti['nip_pegawai']),
        'Tanggal Cuti' => format_tanggal_indo($cuti['tanggal_mulai']) . ' s/d ' . format_tanggal_indo($cuti['tanggal_selesai']) . ' (' . (int) $cuti['lama_cuti_hari'] . ' hari)',
    );
}
$tema = array(
    'sah' => array('#15803d', '#dcfce7', 'check-circle', 'Tanda Tangan Sah', 'Surat telah ditandatangani dan tercatat di SICUPAL.'),
    'dibatalkan' => array('#b45309', '#fef3c7', 'alert-circle', 'Surat Telah Ditandatangani, Cuti DIBATALKAN', 'Tanda tangan tercatat, tetapi cuti ini kemudian dibatalkan' . (!empty($cuti['dibatalkan_pada']) ? ' pada ' . date('d/m/Y H:i', strtotime($cuti['dibatalkan_pada'])) : '') . '. Formulir ini tidak berlaku lagi.'),
    'belum' => array('#b45309', '#fef3c7', 'alert-circle', 'Belum Ditandatangani', 'Bagian tanda tangan ini belum diputuskan di SICUPAL.'),
    'tidak_valid' => array('#b91c1c', '#fee2e2', 'alert-circle', 'Tidak Terverifikasi', 'Kode QR tidak dikenal atau surat tidak terdaftar di SICUPAL. Harap periksa keaslian formulir ke Subbagian Kepegawaian PTTUN Palembang.'),
);
$t = $tema[$keadaan];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Verifikasi Tanda Tangan - <?php echo e(APP_NAME); ?></title>
<link rel="stylesheet" href="<?php echo e(BASE_URL); ?>/assets/css/style.css">
<style>
body { background: var(--bg-app); margin: 0; font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; }
.wadah { max-width: 680px; margin: 0 auto; padding: 18px 14px 40px; }
.kepala { background: var(--navy); color: #fff; border-radius: 16px; padding: 16px 20px; margin-bottom: 16px; }
.kepala strong { font-size: 18px; display: block; }
.kepala span { font-size: 12.5px; color: #b9cdf2; }
.status-ttd { border-radius: 14px; padding: 18px 18px; display: flex; gap: 14px; align-items: flex-start; margin-bottom: 16px; }
.status-ttd .ikon { width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; flex: 0 0 44px; }
.status-ttd .ikon svg { width: 26px; height: 26px; }
.status-ttd h2 { margin: 0 0 4px; font-size: 19px; }
.status-ttd p { margin: 0; font-size: 13.5px; }
.data td:first-child { width: 190px; color: var(--abu-teks); vertical-align: top; }
@media (max-width: 560px) { .data td:first-child { width: 120px; } }
</style>
</head>
<body>
<div class="wadah">
    <div class="kepala">
        <strong><?php echo e(APP_NAME); ?> &middot; Verifikasi Tanda Tangan</strong>
        <span><?php echo e(APP_FULLNAME); ?></span>
    </div>

    <div class="status-ttd" style="background:<?php echo $t[1]; ?>; color:<?php echo $t[0]; ?>;">
        <div class="ikon" style="background:<?php echo $t[0]; ?>;"><?php echo icon($t[2]); ?></div>
        <div>
            <h2><?php echo e($t[3]); ?></h2>
            <p><?php echo e($t[4]); ?></p>
        </div>
    </div>

    <?php if ($info): ?>
    <div class="sicupal-card">
        <h3 style="margin-top:0; color:var(--navy);">Keterangan Surat</h3>
        <table class="sicupal-table data">
            <?php foreach ($info as $label => $nilai): ?>
            <tr><td><?php echo e($label); ?></td><td><?php echo $label === 'Keputusan' || $label === 'Jenis Surat' ? '<strong>' . e($nilai) . '</strong>' : e($nilai); ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>

    <p style="text-align:center; font-size:12px; color:var(--abu-teks); margin-top:18px;">
        Diperiksa langsung dari basis data SICUPAL pada <?php echo e(date('d/m/Y H:i')); ?> WIB.<br>
        <a href="<?php echo e(BASE_URL); ?>/index.php">Masuk ke SICUPAL</a>
    </p>
</div>
</body>
</html>
