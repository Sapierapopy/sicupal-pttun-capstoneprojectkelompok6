<?php
/**
 * SICUPAL - superadmin/test_wa.php
 *
 * Halaman diagnostik: kirim 1 pesan WA percobaan dan tampilkan LANGSUNG di
 * layar apa yang terjadi (bukan cuma dicatat ke error_log yang susah
 * dicari) -- untuk memastikan koneksi ke WAHA benar-benar berfungsi.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');

$hasilTes = null;
$detailTes = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();
    $nomorTes = isset($_POST['nomor_tes']) ? trim($_POST['nomor_tes']) : '';
    $pesanTes = isset($_POST['pesan_tes']) ? trim($_POST['pesan_tes']) : 'Tes notifikasi WA dari SICUPAL.';

    $apiKeyTes = wa_cfg('api_key');
    $detailTes['Notifikasi WA Aktif'] = wa_cfg('aktif') ? 'ya' : 'tidak';
    $detailTes['Alamat Server WAHA']   = wa_cfg('url') !== '' ? wa_cfg('url') : '(kosong)';
    $detailTes['Token / API Key'] = $apiKeyTes !== '' ? str_repeat('*', max(0, strlen($apiKeyTes) - 4)) . substr($apiKeyTes, -4) : '(kosong)';
    $detailTes['Nama Sesi'] = wa_cfg('session');

    if (!wa_cfg('aktif')) {
        $hasilTes = array('sukses' => false, 'pesan' => 'Notifikasi WA sedang nonaktif. Aktifkan di Pengaturan > Token WAHA.');
    } elseif ($nomorTes === '') {
        $hasilTes = array('sukses' => false, 'pesan' => 'Nomor tujuan wajib diisi.');
    } else {
        // Jalankan langkah yang SAMA PERSIS seperti notify_wa(), tapi
        // tangkap detailnya untuk ditampilkan di layar (bukan cuma error_log).
        $nomorRapi = preg_replace('/[^0-9]/', '', $nomorTes);
        if (substr($nomorRapi, 0, 1) === '0') {
            $nomorRapi = '62' . substr($nomorRapi, 1);
        } elseif (substr($nomorRapi, 0, 2) !== '62') {
            $nomorRapi = '62' . $nomorRapi;
        }
        $chatId = $nomorRapi . '@c.us';
        $url = rtrim(wa_cfg('url'), '/') . '/api/sendText';
        $payload = json_encode(array(
            'chatId'  => $chatId,
            'text'    => $pesanTes,
            'session' => wa_cfg('session'),
        ));
        $header = array('Content-Type: application/json', 'Accept: application/json');
        if ($apiKeyTes !== '') {
            $header[] = 'X-Api-Key: ' . $apiKeyTes;
        }

        $detailTes['URL Lengkap yang Dipanggil'] = $url;
        $detailTes['chatId yang Dikirim'] = $chatId;
        $detailTes['Payload JSON'] = $payload;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        $respon = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorCurl = curl_error($ch);
        curl_close($ch);

        $detailTes['HTTP Status Code'] = $httpCode ? $httpCode : '(tidak ada respon sama sekali)';
        $detailTes['Error cURL'] = $errorCurl ? $errorCurl : '(tidak ada error koneksi)';
        $detailTes['Respon Mentah dari WAHA'] = $respon ? $respon : '(kosong)';

        if ($errorCurl) {
            $hasilTes = array('sukses' => false, 'pesan' => 'Gagal terhubung ke server WAHA. Kemungkinan: alamat URL salah, server WAHA mati, atau ada firewall yang memblokir.');
        } elseif ($httpCode === 401 || $httpCode === 403) {
            $hasilTes = array('sukses' => false, 'pesan' => 'Ditolak WAHA (HTTP ' . $httpCode . ') -- Token/API Key kemungkinan salah. Ubah di Pengaturan > Token WAHA.');
        } elseif ($httpCode === 404) {
            $hasilTes = array('sukses' => false, 'pesan' => 'Endpoint tidak ditemukan (HTTP 404) -- cek lagi Alamat Server WAHA di Pengaturan, mungkin salah ketik atau nama sesi salah.');
        } elseif ($httpCode >= 400) {
            $hasilTes = array('sukses' => false, 'pesan' => 'WAHA menolak permintaan (HTTP ' . $httpCode . '). Lihat "Respon Mentah dari WAHA" di bawah untuk pesan error persisnya.');
        } elseif ($httpCode >= 200 && $httpCode < 300) {
            $hasilTes = array('sukses' => true, 'pesan' => 'Berhasil! WAHA merespon OK (HTTP ' . $httpCode . '). Cek HP tujuan, pesan seharusnya sudah masuk dalam beberapa detik.');
        } else {
            $hasilTes = array('sukses' => false, 'pesan' => 'Respon tidak terduga (HTTP ' . $httpCode . '). Lihat detail di bawah.');
        }
    }
}

$pageTitle = 'Tes Koneksi WhatsApp (WAHA)';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <h2 style="margin-top:0; color:var(--navy);">Tes Koneksi WhatsApp (WAHA)</h2>
    <p style="color:var(--abu-teks); font-size:13.5px;">Kirim 1 pesan percobaan dan lihat langsung hasilnya di sini -- tidak perlu cari file log manual.</p>

    <form method="post" action="<?php echo e(BASE_URL); ?>/superadmin/test_wa.php">
        <?php csrf_field(); ?>
        <div class="form-group">
            <label>Nomor Tujuan (HP Anda sendiri, supaya bisa langsung dicek)</label>
            <input type="text" name="nomor_tes" placeholder="08xxxxxxxxxx" value="<?php echo isset($_POST['nomor_tes']) ? e($_POST['nomor_tes']) : ''; ?>" required>
        </div>
        <div class="form-group">
            <label>Pesan</label>
            <input type="text" name="pesan_tes" value="<?php echo isset($_POST['pesan_tes']) ? e($_POST['pesan_tes']) : 'Tes notifikasi WA dari SICUPAL.'; ?>">
        </div>
        <button type="submit" class="btn btn-primary">Kirim Tes Sekarang</button>
    </form>
</div>

<?php if ($hasilTes): ?>
<div class="sicupal-card">
    <div class="sicupal-alert <?php echo $hasilTes['sukses'] ? 'alert-info' : ''; ?>" style="<?php echo $hasilTes['sukses'] ? '' : 'background:var(--bahaya-bg); border-color:#f5c2c2;'; ?>">
        <?php echo icon($hasilTes['sukses'] ? 'check-circle' : 'alert-circle'); ?>
        <div><strong><?php echo $hasilTes['sukses'] ? 'BERHASIL' : 'GAGAL'; ?>:</strong> <?php echo e($hasilTes['pesan']); ?></div>
    </div>

    <h3 style="color:var(--navy); margin-top:20px;">Detail Teknis</h3>
    <table class="sicupal-table">
        <?php foreach ($detailTes as $label => $nilai): ?>
        <tr>
            <td style="width:220px; color:var(--abu-teks); vertical-align:top;"><?php echo e($label); ?></td>
            <td style="word-break:break-all; font-family:monospace; font-size:12.5px;"><?php echo e($nilai); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>