<?php
require_once dirname(__FILE__) . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(auth_landing_path());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e(APP_NAME); ?> - <?php echo e(APP_FULLNAME); ?></title>
<link rel="icon" type="image/svg+xml" href="<?php echo e(BASE_URL); ?>/assets/images/logo-sicupal.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,500&display=swap" rel="stylesheet">
<style>
/* Landing SICUPAL satu halaman (tanpa gulir): hero + login, strip layanan, footer watermark. */
:root {
    --biru: #1554c9; --biru-tua: #0f3a82; --biru-terang: #3b82f6;
    --biru-lembut: #e3edff; --navy: #0c2a63; --teks: #1e2b45; --pudar: #5b6780;
    --garis: #d5e2f8; --font: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif;
}
* { box-sizing: border-box; }
html, body { height: 100%; }
body.gov { margin: 0; font-family: var(--font); color: var(--teks); background: #fff; overflow-x: hidden; }
.gov a { text-decoration: none; color: inherit; }
.gov :focus-visible { outline: 3px solid var(--biru-terang); outline-offset: 2px; border-radius: 6px; }
.gov svg { flex-shrink: 0; }
.gov .wrap { width: 100%; max-width: 1240px; margin: 0 auto; padding: 0 32px; }

.gov-page { height: 100vh; height: 100dvh; min-height: 520px; display: flex; flex-direction: column; position: relative; overflow: hidden; background: linear-gradient(180deg, #ffffff 0%, #f4f8ff 100%); }

/* Navbar */
.gov-nav { flex: 0 0 auto; position: relative; z-index: 3; }
.gov-nav .wrap { display: flex; align-items: center; height: 92px; }
.gov-brand { display: flex; align-items: center; gap: 16px; }
.gov-brand-ikon { width: 56px; height: 56px; flex-shrink: 0; filter: drop-shadow(0 6px 12px rgba(21, 84, 201, .28)); }
.gov-brand-ikon svg { width: 100%; height: 100%; display: block; }
.gov-brand-garis { width: 2px; height: 46px; background: #bcd0f2; border-radius: 2px; }
.gov-brand strong { display: block; font-size: 26px; font-weight: 800; color: var(--navy); line-height: 1.05; letter-spacing: .01em; }
.gov-brand span { display: block; font-size: 14px; color: #34508f; margin-top: 3px; }

/* Area tengah + dekorasi */
.gov-body { flex: 1 1 auto; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.gov-hiasan { position: absolute; pointer-events: none; z-index: 0; }
.gov-hiasan.kanan-atas { right: 0; top: 0; width: 48vw; max-width: 760px; }
.gov-hiasan.kiri-bawah { left: 0; bottom: 0; width: 46vw; max-width: 700px; }
.gov-hiasan.kanan-bawah { right: 0; bottom: 0; width: 50vw; max-width: 760px; }
.gov-titik { position: absolute; z-index: 1; pointer-events: none; background-image: radial-gradient(circle, #b4c9ee 2.6px, transparent 3.2px); background-size: 22px 22px; }
.gov-titik.a { left: 14px; top: 10px; width: 112px; height: 90px; }
.gov-titik.b { right: 28px; top: 56px; width: 132px; height: 110px; }
.gov-titik.c { left: 14px; bottom: 150px; width: 112px; height: 66px; opacity: .8; }

.gov-hero { flex: 1 1 auto; position: relative; z-index: 2; display: flex; align-items: center; }
.gov-hero .wrap { display: flex; align-items: center; justify-content: space-between; gap: 56px; }
.gov-kiri { flex: 1 1 auto; max-width: 660px; }
.gov-badge { display: inline-flex; align-items: center; gap: 9px; background: #eef4ff; border: 1px solid #c7d9fa; color: var(--biru); font-size: 13.5px; font-weight: 700; padding: 8px 18px 8px 14px; border-radius: 999px; margin-bottom: 18px; }
.gov-badge i { width: 11px; height: 11px; border-radius: 50%; background: var(--biru); display: block; }
.gov-kiri h1 { font-size: 56px; line-height: 1.07; font-weight: 800; color: var(--navy); margin: 0 0 20px 0; letter-spacing: -.02em; }
.gov-kiri p { font-size: 19px; line-height: 1.55; font-weight: 500; color: #34508f; max-width: 600px; margin: 0 0 26px 0; }
.gov-nilai { display: flex; align-items: center; gap: 26px; flex-wrap: wrap; }
.gov-nilai .item { display: flex; align-items: center; gap: 14px; }
.gov-nilai .item + .item { border-left: 2px solid #c7d9fa; padding-left: 26px; }
.gov-bulat { width: 56px; height: 56px; border-radius: 50%; background: var(--biru-lembut); color: var(--biru); display: flex; align-items: center; justify-content: center; }
.gov-bulat svg { width: 26px; height: 26px; stroke-width: 2.1; }
.gov-nilai b { display: block; font-size: 16px; color: var(--navy); }
.gov-nilai small { display: block; font-size: 14px; color: #4a5f8f; margin-top: 2px; }

/* Kartu login */
.gov-login { flex: 0 0 470px; background: rgba(255,255,255,.96); border: 1px solid #d3e1fb; border-radius: 30px; padding: 36px 40px 40px; box-shadow: 0 24px 60px rgba(21, 84, 201, .13); }
.gov-login h2 { margin: 0 0 8px 0; text-align: center; font-size: 34px; font-weight: 800; color: var(--navy); letter-spacing: -.01em; }
.gov-login .ket { margin: 0 0 24px 0; text-align: center; font-size: 15px; color: #3f5f9c; line-height: 1.45; }
.gov-field { margin-bottom: 16px; }
.gov-input { position: relative; }
.gov-input > svg { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); width: 22px; height: 22px; color: var(--biru); pointer-events: none; }
.gov-input input { width: 100%; height: 60px; padding: 0 52px 0 56px; font: inherit; font-size: 17px; font-weight: 500; color: var(--navy); background: #eaf2ff; border: 1px solid #cfdffa; border-radius: 18px; }
.gov-input input::placeholder { color: #7f93bb; font-weight: 400; }
.gov-input input:focus { outline: none; background: #fff; border-color: var(--biru); box-shadow: 0 0 0 3px rgba(21,84,201,.15); }
.gov-input .mata { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); width: 42px; height: 42px; display: flex; align-items: center; justify-content: center; background: none; border: none; color: #3f5f9c; cursor: pointer; border-radius: 12px; }
.gov-input .mata:hover { background: rgba(21,84,201,.08); }
.gov-input .mata svg { position: static; transform: none; width: 23px; height: 23px; color: inherit; }
.gov-submit { width: 100%; height: 62px; margin-top: 6px; font: inherit; font-size: 19px; font-weight: 700; color: #fff; background: #0f3a82; border: none; border-radius: 18px; cursor: pointer; box-shadow: 0 10px 22px rgba(15,58,130,.28); }
.gov-submit:hover { background: #0b2d6b; }
.gov-login .sicupal-alert { display: flex; gap: 8px; align-items: center; font-size: 13px; padding: 10px 12px; border-radius: 12px; margin-bottom: 16px; }
.gov-login .sicupal-alert svg { width: 18px; height: 18px; }
.gov-login .alert-danger { background: #fdecec; color: #b42318; }
.gov-login .alert-success { background: #e6f7ef; color: #067647; }
.gov-login .alert-warning, .gov-login .alert-info { background: #fff4e0; color: #93550a; }

/* Strip 3 layanan */
.gov-strip { flex: 0 0 auto; position: relative; z-index: 3; margin: 0 24px 16px; background: #fff; border-radius: 28px; box-shadow: 0 6px 30px rgba(21,84,201,.12); border: 1px solid #e3ecfb; }
.gov-strip .wrap { display: grid; grid-template-columns: repeat(3, 1fr); padding-top: 20px; padding-bottom: 20px; }
.gov-strip .col { display: flex; align-items: center; gap: 16px; padding: 0 28px; }
.gov-strip .col + .col { border-left: 1px solid var(--garis); }
.gov-strip .col:first-child { padding-left: 0; }
.gov-strip .gov-bulat { width: 58px; height: 58px; }
.gov-strip .gov-bulat svg { width: 27px; height: 27px; stroke-width: 1.8; }
.gov-strip b { display: block; font-size: 17px; color: var(--navy); margin-bottom: 4px; }
.gov-strip p { margin: 0; font-size: 13.5px; line-height: 1.5; color: var(--pudar); }

/* Footer watermark */
.gov-foot { flex: 0 0 auto; position: relative; z-index: 3; background: linear-gradient(180deg, #f3f8ff, #eaf2ff); border-top: 1px solid #dde8fa; overflow: hidden; }
.gov-foot .wrap { display: flex; align-items: center; min-height: 60px; padding: 8px 0; position: relative; }
.gov-foot .hak { font-size: 13px; line-height: 1.5; color: #2c4378; }
.gov-foot .hak span { display: block; }
.gov-foot .hak span + span { font-weight: 600; }
.gov-foot .berlian { position: absolute; right: -6px; bottom: -22px; width: 150px; height: 90px; pointer-events: none; }
.gov-foot .berlian i { position: absolute; display: block; background: #cfe0fb; border-radius: 12px; transform: rotate(45deg); }
.gov-foot .berlian i:nth-child(1) { width: 44px; height: 44px; right: 82px; bottom: 6px; opacity: .8; }
.gov-foot .berlian i:nth-child(2) { width: 62px; height: 62px; right: 20px; bottom: -14px; background: #b9d1f7; }
.gov-foot .berlian i:nth-child(3) { width: 20px; height: 20px; right: 108px; bottom: 44px; opacity: .7; }

/* Layar pendek (laptop) */
@media (max-height: 760px) and (min-width: 981px) {
    .gov-nav .wrap { height: 76px; }
    .gov-kiri h1 { font-size: 46px; margin-bottom: 14px; }
    .gov-kiri p { font-size: 17px; margin-bottom: 18px; }
    .gov-login { padding: 26px 34px 28px; }
    .gov-login h2 { font-size: 29px; }
    .gov-login .ket { margin-bottom: 16px; }
    .gov-input input { height: 52px; font-size: 16px; }
    .gov-submit { height: 54px; font-size: 17px; }
    .gov-strip .wrap { padding-top: 12px; padding-bottom: 12px; }
    .gov-strip .gov-bulat { width: 48px; height: 48px; }
    .gov-strip .gov-bulat svg { width: 23px; height: 23px; }
    .gov-foot .wrap { height: 54px; }
    .gov-badge { margin-bottom: 12px; }
}

/* Tablet & HP */
@media (max-width: 980px) {
    .gov-nav .wrap { height: 72px; }
    .gov-hiasan.kanan-atas { width: 70vw; }
    .gov-hero .wrap { flex-direction: column; align-items: stretch; gap: 22px; padding-top: 18px; padding-bottom: 36px; }
    .gov-kiri { max-width: none; }
    .gov-kiri h1 { font-size: 34px; margin-bottom: 10px; }
    .gov-kiri p { font-size: 15.5px; margin-bottom: 0; }
    .gov-nilai { display: none; }
    .gov-login { flex: 0 0 auto; width: 100%; max-width: 480px; margin: 0 auto; padding: 28px 22px; border-radius: 24px; }
    .gov-login h2 { font-size: 28px; }
    .gov-titik { display: none; }
    .gov-strip .wrap { grid-template-columns: 1fr; gap: 14px; padding-top: 18px; padding-bottom: 18px; }
    .gov-strip .col, .gov-strip .col:first-child { padding: 0; border: none; }
}
@media (max-width: 700px) {
    .gov-strip { display: none; }
    .gov-foot .berlian { display: none; }
    .gov-foot .wrap { justify-content: center; text-align: center; }
    .gov-foot .hak { font-size: 11.5px; }
}
@media (max-width: 480px) {
    .gov .wrap { padding: 0 16px; }
    .gov-kiri h1 { font-size: 28px; }
    .gov-brand strong { font-size: 22px; }
    .gov-brand span { font-size: 12px; }
    .gov-brand-ikon { width: 46px; height: 46px; }
    .gov-brand-garis { height: 38px; }
}

/* Kompak otomatis supaya selalu muat satu layar */
@media (max-width: 980px) and (max-height: 820px) {
    .gov-nav .wrap { height: 60px; }
    .gov-brand-ikon { width: 42px; height: 42px; }
    .gov-brand-garis { height: 34px; }
    .gov-brand strong { font-size: 20px; }
    .gov-brand span { font-size: 11.5px; }
    .gov-hero .wrap { gap: 14px; padding-top: 6px; padding-bottom: 10px; }
    .gov-badge { margin-bottom: 8px; padding: 6px 14px 6px 11px; font-size: 12px; }
    .gov-kiri h1 { font-size: 27px; margin-bottom: 6px; }
    .gov-kiri p { font-size: 14px; line-height: 1.45; }
    .gov-login { padding: 20px 20px 22px; border-radius: 22px; }
    .gov-login h2 { font-size: 24px; margin-bottom: 4px; }
    .gov-login .ket { font-size: 13px; margin-bottom: 12px; }
    .gov-field { margin-bottom: 10px; }
    .gov-input input { height: 48px; font-size: 15.5px; border-radius: 14px; }
    .gov-submit { height: 50px; font-size: 17px; border-radius: 14px; margin-top: 2px; }
    .gov-foot .wrap { height: 42px; }
}
@media (max-width: 980px) and (max-height: 700px) {
    .gov-kiri p { display: none; }
}
@media (max-width: 980px) and (max-height: 600px) {
    .gov-badge { display: none; }
    .gov-kiri h1 { font-size: 24px; }
}
</style>
</head>
<body class="gov">
<?php
$svg_bolt = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.2 2 4.5 13.4c-.4.5 0 1.2.6 1.2H10l-1.2 7c-.1.8.9 1.2 1.4.5l8.7-11.4c.4-.5 0-1.2-.6-1.2H14l1.2-6.8c.1-.8-.9-1.2-2-.7z"/></svg>';
?>
<div class="gov-page">

    <svg class="gov-hiasan kanan-atas" viewBox="0 0 760 520" preserveAspectRatio="xMaxYMin slice" aria-hidden="true">
        <defs>
            <linearGradient id="ga" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#5b9bf5"/><stop offset="1" stop-color="#1457d6"/></linearGradient>
            <linearGradient id="gb" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#1a62e0"/><stop offset="1" stop-color="#0a45b8"/></linearGradient>
        </defs>
        <path d="M760 0 V400 C640 360 500 210 420 0 Z" fill="#dbe8fd" opacity=".75"/>
        <path d="M760 0 V250 C660 215 560 110 505 0 Z" fill="url(#ga)" opacity=".9"/>
        <path d="M760 0 V140 C705 120 650 60 625 0 Z" fill="url(#gb)"/>
        <path d="M760 160 C690 150 600 90 545 0 H560 C610 80 690 135 760 142 Z" fill="#ffffff" opacity=".55"/>
    </svg>

<nav class="gov-nav">
    <div class="wrap">
        <div class="gov-brand">
            <div class="gov-brand-ikon"><svg viewBox="0 0 64 64" role="img" aria-label="Logo SICUPAL"><defs><linearGradient id="lgSicupal" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#4f93f7"/><stop offset="1" stop-color="#0f3a82"/></linearGradient></defs><rect width="64" height="64" rx="18" fill="url(#lgSicupal)"/><rect x="14" y="17" width="36" height="33" rx="6" fill="#fff"/><path d="M14 23a6 6 0 0 1 6-6h24a6 6 0 0 1 6 6v3H14z" fill="#cfe0fb"/><rect x="21.5" y="11.5" width="5" height="11" rx="2.5" fill="#fff" stroke="#0f3a82" stroke-width="1.6"/><rect x="37.5" y="11.5" width="5" height="11" rx="2.5" fill="#fff" stroke="#0f3a82" stroke-width="1.6"/><path d="M23.5 38.5l6.2 6.2 11-12" fill="none" stroke="#1554c9" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="gov-brand-garis"></div>
            <div>
                <strong><?php echo e(APP_NAME); ?></strong>
                <span>Sistem Cuti Pegawai PTTUN Palembang</span>
            </div>
        </div>
    </div>
</nav>

<div class="gov-body">
    <!-- Hiasan gelombang -->
    <svg class="gov-hiasan kiri-bawah" viewBox="0 0 700 230" preserveAspectRatio="xMinYMax slice" aria-hidden="true">
        <defs><linearGradient id="gc" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3b82f6"/><stop offset="1" stop-color="#1554c9"/></linearGradient></defs>
        <path d="M0 230 V80 C120 70 270 140 470 230 Z" fill="url(#gc)"/>
        <path d="M0 230 V125 C140 120 300 180 540 230 Z" fill="#8fb4f3" opacity=".5"/>
        <path d="M0 62 C120 52 290 120 500 230 H480 C285 135 120 72 0 80 Z" fill="#cfe0fb" opacity=".8"/>
    </svg>
    <svg class="gov-hiasan kanan-bawah" viewBox="0 0 760 230" preserveAspectRatio="xMaxYMax slice" aria-hidden="true">
        <path d="M760 230 V30 C610 60 460 150 330 230 Z" fill="#cfe0fb" opacity=".7"/>
        <path d="M760 230 V110 C650 120 520 175 420 230 Z" fill="#7fa9ee" opacity=".65"/>
        <path d="M760 230 V160 C690 165 600 195 540 230 Z" fill="#3b82f6" opacity=".7"/>
    </svg>
    <div class="gov-titik a" aria-hidden="true"></div>
    <div class="gov-titik b" aria-hidden="true"></div>
    <div class="gov-titik c" aria-hidden="true"></div>

    <header class="gov-hero">
        <div class="wrap">
            <div class="gov-kiri">
                <div class="gov-badge"><i></i>Sistem Informasi Cuti Pegawai</div>
                <h1>Layanan Cuti Pegawai<br>Secara Digital</h1>
                <p>Ajukan cuti dengan mudah, pantau status pengajuan, dan kelola proses persetujuan secara transparan melalui satu sistem terintegrasi.</p>
                <div class="gov-nilai">
                    <div class="item">
                        <div class="gov-bulat"><?php echo icon('shield-check'); ?></div>
                        <div><b>Aman &amp; Terpercaya</b><small>Data pegawai terlindungi</small></div>
                    </div>
                    <div class="item">
                        <div class="gov-bulat"><?php echo $svg_bolt; ?></div>
                        <div><b>Mudah Digunakan</b><small>Akses cepat dan praktis</small></div>
                    </div>
                </div>
            </div>

            <div class="gov-login">
                <h2>Selamat Datang</h2>
                <p class="ket">Sistem Informasi Cuti PTTUN Palembang (<?php echo e(APP_NAME); ?>)</p>

                <?php flash_render(); ?>

                <form method="post" action="<?php echo e(BASE_URL); ?>/auth/proses_login.php" autocomplete="off">
                    <?php csrf_field(); ?>
                    <div class="gov-field">
                        <div class="gov-input">
                            <?php echo icon('user'); ?>
                            <input type="text" id="inputNip" name="nip" required maxlength="50" placeholder="NIP atau username" aria-label="NIP atau username">
                        </div>
                    </div>
                    <div class="gov-field">
                        <div class="gov-input">
                            <?php echo icon('lock'); ?>
                            <input type="password" id="inputPassword" name="password" required maxlength="100" placeholder="Password" aria-label="Password">
                            <button type="button" class="mata" aria-label="Lihat/sembunyikan password" onclick="sicupalTogglePassword()">
                                <span id="iconEye"><?php echo icon('eye'); ?></span>
                                <span id="iconEyeOff" style="display:none;"><?php echo icon('eye-off'); ?></span>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="gov-submit">Masuk</button>
                </form>
                <p style="text-align:center; margin:14px 0 0 0; font-size:14px;"><a href="<?php echo e(BASE_URL); ?>/auth/lupa_password.php" style="color:var(--biru); font-weight:700;">Lupa password?</a></p>
            </div>
        </div>
    </header>

    <section class="gov-strip">
        <div class="wrap">
            <div class="col">
                <div class="gov-bulat"><?php echo icon('file-plus'); ?></div>
                <div><b>Pengajuan Cuti</b><p>Ajukan cuti kapan saja<br>dengan mudah dan cepat.</p></div>
            </div>
            <div class="col">
                <div class="gov-bulat"><?php echo icon('search'); ?></div>
                <div><b>Pantau Status</b><p>Lihat perkembangan pengajuan<br>secara real-time.</p></div>
            </div>
            <div class="col">
                <div class="gov-bulat"><?php echo icon('calendar'); ?></div>
                <div><b>Informasi Sisa Cuti</b><p>Cek saldo cuti Anda<br>dengan mudah.</p></div>
            </div>
        </div>
    </section>
</div>

<footer class="gov-foot">
    <div class="wrap">
        <div class="hak"><span><?php echo e(APP_PENGEMBANG_BARIS1); ?></span><span><?php echo e(APP_PENGEMBANG_BARIS2); ?></span></div>
    </div>
    <div class="berlian" aria-hidden="true"><i></i><i></i><i></i></div>
</footer>

</div>
<script>
function sicupalTogglePassword() {
    var input = document.getElementById('inputPassword');
    var mata = document.getElementById('iconEye');
    var mataCoret = document.getElementById('iconEyeOff');
    if (input.type === 'password') {
        input.type = 'text'; mata.style.display = 'none'; mataCoret.style.display = 'inline-flex';
    } else {
        input.type = 'password'; mata.style.display = 'inline-flex'; mataCoret.style.display = 'none';
    }
}
</script>
</body>
</html>