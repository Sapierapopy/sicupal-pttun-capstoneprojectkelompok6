<?php
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}
/**
 * SICUPAL - layouts/signature_pad.php
 *
 * Komponen tanda tangan LIVE (digambar langsung pakai mouse/jari di layar,
 * bukan upload gambar hasil scan). Dipakai di form Ajukan Cuti dan di
 * setiap tahap persetujuan (Atasan/Ketua/Sekretaris) supaya tanda tangan
 * yang tercetak di PDF benar-benar "segar" setiap kali, mirip tanda
 * tangan basah -- bukan gambar lama yang dipakai berulang-ulang.
 *
 * Cara pakai: include file ini, lalu panggil signature_pad_html($idUnik,
 * $namaFieldHidden) di dalam <form> yang sesuai. Setelah form disubmit,
 * $_POST[$namaFieldHidden] berisi data gambar base64 PNG kalau pegawai
 * memang menggambar, atau string kosong kalau belum sempat menggambar
 * (validasi wajib isi dilakukan di JS sebelum submit).
 */
function signature_pad_html($idUnik, $namaFieldHidden, $wajib = true)
{
    ob_start();
    ?>
    <div class="sicupal-sigpad-wrap" style="border:1.5px solid var(--abu-border); border-radius:10px; padding:12px; background:#fff;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <label style="margin:0; font-size:13px; color:var(--abu-teks);">Tanda Tangan (gambar langsung pakai mouse atau jari)<?php echo $wajib ? ' <span style="color:var(--bahaya);">*</span>' : ''; ?></label>
            <button type="button" onclick="sicupalSigClear('<?php echo e($idUnik); ?>')" style="background:none; border:none; color:var(--bahaya); font-size:12.5px; cursor:pointer; text-decoration:underline;">Hapus &amp; Ulangi</button>
        </div>
        <canvas id="sigCanvas_<?php echo e($idUnik); ?>" style="width:100%; height:150px; border:1px dashed var(--abu-border); border-radius:8px; background:#fcfcfd; touch-action:none; cursor:crosshair;"></canvas>
        <input type="hidden" name="<?php echo e($namaFieldHidden); ?>" id="sigInput_<?php echo e($idUnik); ?>" value="">
        <p style="font-size:11.5px; color:var(--abu-teks-terang); margin:6px 0 0;">Digambar langsung saat ini juga, bukan gambar tersimpan/hasil scan lama.</p>
    </div>
    <script>
    (function() {
        var canvas = document.getElementById('sigCanvas_<?php echo e($idUnik); ?>');
        var ctx = canvas.getContext('2d');
        var menggambar = false;
        var sudahMenggambar = false;
        var posisiTerakhir = null;

        function aturUkuranCanvas() {
            var rect = canvas.getBoundingClientRect();
            var rasio = window.devicePixelRatio || 1;
            canvas.width = rect.width * rasio;
            canvas.height = rect.height * rasio;
            ctx.scale(rasio, rasio);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0D2757';
        }
        aturUkuranCanvas();
        window.addEventListener('resize', function() {
            var data = sudahMenggambar ? canvas.toDataURL('image/png') : null;
            aturUkuranCanvas();
            if (data) {
                var img = new Image();
                img.onload = function() { ctx.drawImage(img, 0, 0, canvas.width / (window.devicePixelRatio || 1), canvas.height / (window.devicePixelRatio || 1)); };
                img.src = data;
            }
        });

        function posisiDariEvent(e) {
            var rect = canvas.getBoundingClientRect();
            if (e.touches && e.touches.length > 0) {
                return { x: e.touches[0].clientX - rect.left, y: e.touches[0].clientY - rect.top };
            }
            return { x: e.clientX - rect.left, y: e.clientY - rect.top };
        }

        function mulai(e) {
            e.preventDefault();
            menggambar = true;
            posisiTerakhir = posisiDariEvent(e);
        }
        function gerak(e) {
            if (!menggambar) { return; }
            e.preventDefault();
            var posisi = posisiDariEvent(e);
            ctx.beginPath();
            ctx.moveTo(posisiTerakhir.x, posisiTerakhir.y);
            ctx.lineTo(posisi.x, posisi.y);
            ctx.stroke();
            posisiTerakhir = posisi;
            sudahMenggambar = true;
        }
        function selesai() {
            menggambar = false;
            if (sudahMenggambar) {
                document.getElementById('sigInput_<?php echo e($idUnik); ?>').value = canvas.toDataURL('image/png');
            }
        }

        canvas.addEventListener('mousedown', mulai);
        canvas.addEventListener('mousemove', gerak);
        window.addEventListener('mouseup', selesai);
        canvas.addEventListener('touchstart', mulai, { passive: false });
        canvas.addEventListener('touchmove', gerak, { passive: false });
        canvas.addEventListener('touchend', selesai);

        window['sicupalSigClear_<?php echo e($idUnik); ?>'] = function() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            sudahMenggambar = false;
            document.getElementById('sigInput_<?php echo e($idUnik); ?>').value = '';
        };
    })();

    function sicupalSigClear(id) {
        var fn = window['sicupalSigClear_' + id];
        if (fn) { fn(); }
    }
    </script>
    <?php
    return ob_get_clean();
}

/**
 * Simpan data base64 PNG dari signature pad ke file, kembalikan nama
 * file yang tersimpan (atau null kalau data kosong/tidak valid).
 */
function simpan_tanda_tangan_live($dataBase64, $nip, $suffix)
{
    if (empty($dataBase64) || strpos($dataBase64, 'data:image/png;base64,') !== 0) {
        return null;
    }
    $data = substr($dataBase64, strlen('data:image/png;base64,'));
    $data = base64_decode($data);
    if ($data === false) {
        return null;
    }
    $namaFile = nama_file_aman($nip, $suffix, 'png');
    $tujuan = UPLOAD_TTD_LIVE_PATH . '/' . $namaFile;
    if (file_put_contents($tujuan, $data) === false) {
        return null;
    }
    return $namaFile;
}
