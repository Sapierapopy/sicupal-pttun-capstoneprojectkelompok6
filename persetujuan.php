<?php
/**
 * SICUPAL - persetujuan.php?k=TOKEN
 *
 * Halaman yang dibuka dari link WhatsApp, TANPA LOGIN.
 * - Pemroses (Verifikator / Atasan / Ketua / Sekretaris) mendapat link
 *   pribadi untuk melihat detail + langsung memutuskan pengajuan.
 * - Pemohon mendapat link untuk melihat status & formulirnya.
 *
 * Keamanan:
 * - Setiap link unik per orang & per pengajuan (token acak 96-bit, yang
 *   disimpan di database hanya hash SHA-256-nya).
 * - Link pemroses hanya bisa dipakai memutuskan selama pengajuan masih di
 *   tahap orang tsb, dan otomatis kedaluwarsa (14 hari); setelah itu hanya
 *   bisa dipakai melihat.
 * - Keputusan dicatat atas nama pemilik link (NIP penerima WA).
 */
require_once dirname(__FILE__) . '/includes/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$tokenMentah = isset($_GET['k']) ? $_GET['k'] : (isset($_POST['k']) ? $_POST['k'] : '');
$token = token_cek($tokenMentah);
$pesanHasil = null;

$cuti = $token ? ambil_cuti_lengkap($token['id_cuti']) : null;
$penerima = $token ? ambil_pegawai_by_nip($token['nip_penerima']) : null;
if ($penerima && (int) $penerima['status_aktif'] !== 1) {
    $token = null; // akun penerima sudah nonaktif
}

/** Apakah pemilik link MASIH berhak memutuskan pengajuan ini sekarang. */
function link_boleh_memutuskan($token, $cuti, $penerima)
{
    if (!$token || !$cuti || !$penerima || $token['tahap'] === 'lihat') {
        return false;
    }
    if ($cuti['status_persetujuan'] !== status_untuk_tahap($token['tahap'])) {
        return false;
    }
    if ($token['tahap'] === 'verifikasi') {
        return (int) $penerima['is_verifikator'] === 1;
    }
    if ($token['tahap'] === 'atasan') {
        return $cuti['nip_atasan_langsung'] === $penerima['nip'];
    }
    // ketua / sekretaris: pejabat yang tercatat pada pengajuan
    return $cuti['nip_ketua'] === $penerima['nip'];
}

if ($token && $cuti && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    if (!link_boleh_memutuskan($token, $cuti, $penerima)) {
        $pesanHasil = array('ok' => false, 'pesan' => 'Pengajuan ini sudah tidak bisa diputuskan lewat link ini (status sekarang: ' . $cuti['status_persetujuan'] . ').');
    } else {
        $keputusan = isset($_POST['keputusan']) ? $_POST['keputusan'] : '';
        $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
        if ($token['tahap'] === 'verifikasi') {
            $nomor = isset($_POST['nomor_surat']) ? trim($_POST['nomor_surat']) : '';
            $pesanHasil = aksi_verifikasi($cuti['id_cuti'], $penerima['nip'], $keputusan, $catatan, $nomor);
        } elseif ($token['tahap'] === 'atasan') {
            $pesanHasil = aksi_atasan($cuti['id_cuti'], $penerima['nip'], $keputusan, $catatan);
        } else {
            $berkas = ($token['tahap'] === 'ketua' && isset($_FILES['dokumen_penangguhan'])) ? $_FILES['dokumen_penangguhan'] : null;
            if ($keputusan === 'tangguhkan' && $token['tahap'] !== 'ketua') {
                $pesanHasil = hasil(false, 'Keputusan tidak valid.');
            } else {
                $pesanHasil = aksi_pejabat($cuti['id_cuti'], $penerima['nip'], $keputusan, $catatan, $token['tahap'], $berkas);
            }
        }
        if ($pesanHasil['ok'] && $keputusan !== 'simpan_nomor') {
            token_tandai_dipakai($token['id']);
        }
        $cuti = ambil_cuti_lengkap($token['id_cuti']); // muat ulang status terbaru
    }
}

$bolehMemutuskan = link_boleh_memutuskan($token, $cuti, $penerima);
$labelTahap = array('verifikasi' => 'Petugas Verifikasi Kepegawaian', 'atasan' => 'Atasan Langsung', 'ketua' => 'Ketua', 'sekretaris' => 'Sekretaris', 'lihat' => 'Pemohon');
$badge = $cuti ? status_badge_info($cuti['status_persetujuan']) : null;
$urlPdf = $token ? BASE_URL . '/cetak_formulir.php?id=' . (int) $token['id_cuti'] . '&k=' . $token['token'] : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Permohonan Cuti - <?php echo e(APP_NAME); ?></title>
<link rel="stylesheet" href="<?php echo e(BASE_URL); ?>/assets/css/style.css">
<style>
body { background: var(--bg-app); margin: 0; font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; }
.wadah { max-width: 760px; margin: 0 auto; padding: 18px 14px 40px; }
.kepala { background: var(--navy); color: #fff; border-radius: 16px; padding: 16px 20px; margin-bottom: 16px; }
.kepala strong { font-size: 18px; display: block; }
.kepala span { font-size: 12.5px; color: #b9cdf2; }
.data td:first-child { width: 170px; color: var(--abu-teks); vertical-align: top; }
.tombol { display: flex; gap: 8px; flex-wrap: wrap; }
.tombol .btn { flex: 1 1 140px; justify-content: center; }
@media (max-width: 560px) { .data td:first-child { width: 120px; } }
</style>
</head>
<body>
<div class="wadah">
    <div class="kepala">
        <strong><?php echo e(APP_NAME); ?> &middot; Surat Permohonan Cuti</strong>
        <span><?php echo e(APP_FULLNAME); ?></span>
    </div>

<?php if (!$token || !$cuti): ?>
    <div class="sicupal-card">
        <div class="sicupal-alert alert-danger"><?php echo icon('alert-circle'); ?><div>Link tidak valid atau sudah kedaluwarsa. Silakan buka melalui aplikasi SICUPAL.</div></div>
        <a href="<?php echo e(BASE_URL); ?>/index.php" class="btn btn-primary">Masuk ke SICUPAL</a>
    </div>
<?php else: ?>

    <?php if ($pesanHasil): ?>
        <div class="sicupal-alert <?php echo $pesanHasil['ok'] ? 'alert-success' : 'alert-danger'; ?>"><?php echo icon($pesanHasil['ok'] ? 'check-circle' : 'alert-circle'); ?><div><?php echo e($pesanHasil['pesan']); ?></div></div>
    <?php endif; ?>

    <div class="sicupal-card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">
            <div>
                <h2 style="margin:0; color:var(--navy);"><?php echo e(nama_wa($cuti)); ?></h2>
                <div style="color:var(--abu-teks); font-size:13.5px;"><?php echo e($cuti['jabatan']); ?><?php echo (int) $cuti['is_satker_luar'] === 1 ? ' &middot; Satker Luar' : ($cuti['status_kepegawaian'] === 'PPPK' ? ' &middot; PPPK' : ''); ?></div>
            </div>
            <span class="badge <?php echo e($badge['class']); ?>" style="font-size:13px;"><?php echo e($badge['label']); ?></span>
        </div>
        <table class="sicupal-table data" style="margin-top:12px;">
            <tr><td>Jenis Cuti</td><td><strong>Cuti <?php echo e($cuti['jenis_cuti']); ?></strong><?php echo catatan_sakit_html($cuti); ?></td></tr>
            <tr><td>Tanggal</td><td><?php echo format_tanggal_indo($cuti['tanggal_mulai']); ?> s/d <?php echo format_tanggal_indo($cuti['tanggal_selesai']); ?> (<?php echo (int) $cuti['lama_cuti_hari']; ?> hari)</td></tr>
            <tr><td>Keperluan</td><td><?php echo nl2br(e($cuti['alasan_cuti'])); ?></td></tr>
            <tr><td>Alamat Selama Cuti</td><td><?php echo e($cuti['alamat_cuti']); ?></td></tr>
            <tr><td>Nomor WhatsApp</td><td><?php echo e($cuti['no_telepon'] ? $cuti['no_telepon'] : '-'); ?></td></tr>
            <tr><td>Waktu Pengajuan</td><td><?php echo e(date('d/m/Y H:i', strtotime($cuti['tanggal_diajukan']))); ?></td></tr>
            <tr><td>Nomor Surat</td><td><?php echo $cuti['nomor_surat_manual'] ? e($cuti['nomor_surat_manual']) : '-'; ?></td></tr>
            <?php if ($cuti['catatan_verifikasi'] && (int) $cuti['is_manual'] !== 1): ?><tr><td>Catatan Kepegawaian</td><td><?php echo e($cuti['catatan_verifikasi']); ?></td></tr><?php endif; ?>
            <?php if ($cuti['catatan_atasan']): ?><tr><td>Catatan Atasan</td><td><?php echo e($cuti['catatan_atasan']); ?></td></tr><?php endif; ?>
            <?php if ($cuti['catatan_ketua'] && $cuti['status_approval_ketua'] !== 'Menunggu Ketua'): ?><tr><td>Catatan <?php echo $cuti['status_kepegawaian'] === 'PPPK' ? 'Sekretaris' : 'Ketua'; ?></td><td><?php echo e($cuti['catatan_ketua']); ?></td></tr><?php endif; ?>
            <?php if ($cuti['tanggal_disetujui'] && $cuti['status_persetujuan'] === 'Disetujui'): ?><tr><td>Waktu Disetujui</td><td><?php echo e(date('d/m/Y H:i', strtotime($cuti['tanggal_disetujui']))); ?></td></tr><?php endif; ?>
            <tr><td>Lampiran</td><td>
                <?php $lmp = daftar_lampiran_cuti($cuti); if (!$lmp): ?>-<?php endif; ?>
                <?php foreach ($lmp as $l): ?>
                    <a href="<?php echo e(BASE_URL . '/lihat_lampiran.php?id=' . (int) $cuti['id_cuti'] . '&berkas=' . $l['jenis'] . '&k=' . $token['token']); ?>" target="_blank" class="btn btn-outline" style="padding:5px 12px; font-size:12.5px; margin:0 6px 6px 0;"><?php echo e($l['label']); ?></a>
                <?php endforeach; ?>
            </td></tr>
        </table>
        <a href="<?php echo e($urlPdf); ?>" target="_blank" class="btn btn-primary" style="margin-top:14px;">Lihat Formulir Cuti (PDF)</a>
    </div>

    <?php if ($bolehMemutuskan): ?>
    <div class="sicupal-card">
        <h3 style="margin-top:0; color:var(--navy);">Keputusan <?php echo e($labelTahap[$token['tahap']]); ?></h3>
        <p style="font-size:13px; color:var(--abu-teks); margin-top:-6px;">Anda memproses sebagai <strong><?php echo e($penerima['nama']); ?></strong> (<?php echo e($penerima['jabatan']); ?>). Keputusan langsung tercatat atas nama Anda.</p>
        <form method="post" enctype="multipart/form-data" action="<?php echo e(BASE_URL); ?>/persetujuan.php?k=<?php echo e($token['token']); ?>">
            <?php csrf_field(); ?>
            <?php if ($token['tahap'] === 'verifikasi' && (int) $cuti['is_satker_luar'] !== 1): ?>
            <div class="form-group">
                <label>Nomor Surat (diisi Kepegawaian)</label>
                <input type="text" name="nomor_surat" value="<?php echo e($cuti['nomor_surat_manual']); ?>" placeholder="contoh: 123/KPTTUN.W5-TUN/KP5.3/XI/2026">
            </div>
            <?php endif; ?>
            <div class="form-group">
                <label>Catatan <span style="font-weight:400; color:var(--abu-teks);">(wajib kalau dikembalikan / ditolak<?php echo $token['tahap'] === 'ketua' ? ' / ditangguhkan' : ''; ?>)</span></label>
                <textarea name="catatan" rows="3"></textarea>
            </div>
            <?php $perluTtd = $token['tahap'] !== 'verifikasi' && !punya_tanda_tangan($penerima['nip']); ?>
            <?php if ($perluTtd): ?>
            <div class="sicupal-alert alert-warning"><?php echo icon('alert-circle'); ?><div><strong>Tombol Setujui dinonaktifkan.</strong>
                Tanda tangan Anda belum diunggah, sehingga Anda belum bisa menyetujui cuti. Login ke SICUPAL lalu unggah scan tanda tangan di menu <strong>Profil &rsaquo; Tanda Tangan</strong>, kemudian buka kembali link ini.</div></div>
            <?php endif; ?>
            <div class="tombol">
                <?php if ($token['tahap'] === 'verifikasi'): ?>
                <button type="submit" name="keputusan" value="terima" class="btn btn-success" onclick="return confirm('Terima dan teruskan pengajuan ini?');">Terima &amp; Teruskan</button>
                <?php else: ?>
                <?php echo tombol_setujui_html($penerima['nip'], 'Setujui', 'onclick="return confirm(\'Setujui pengajuan cuti ini?\');"'); ?>
                <?php endif; ?>
                <button type="submit" name="keputusan" value="perubahan" class="btn btn-outline" style="border-color:var(--peringatan); color:var(--peringatan);">Kembalikan</button>
                <button type="submit" name="keputusan" value="tolak" class="btn btn-danger" onclick="return confirm('Tolak pengajuan ini?');">Tolak</button>
                <?php if ($token['tahap'] === 'ketua') { echo tombol_tangguhkan_html(); } ?>
            </div>
            <?php if ($token['tahap'] === 'ketua') { echo panel_penangguhan_html(); } ?>
        </form>
    </div>
    <?php elseif ($token['tahap'] !== 'lihat'): ?>
    <div class="sicupal-alert alert-info"><?php echo icon('info-circle'); ?><div>Pengajuan ini sudah tidak menunggu keputusan Anda (status sekarang: <strong><?php echo e($cuti['status_persetujuan']); ?></strong>). Halaman ini hanya untuk dilihat.</div></div>
    <?php endif; ?>

    <p style="text-align:center; font-size:12px; color:var(--abu-teks); margin-top:20px;">Link ini bersifat pribadi, jangan dibagikan. &middot; <a href="<?php echo e(BASE_URL); ?>/index.php">Masuk ke SICUPAL</a></p>
<?php endif; ?>
</div>
</body>
</html>
