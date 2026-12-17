<?php
/**
 * SICUPAL - includes/fitur.php
 *
 * Fungsi bantu untuk revisi v2:
 * - pengaturan sistem (kunci-nilai di database)        -> poin 19
 * - masa kerja (tahun + bulan)                         -> poin 7 & 10
 * - jenis kelamin (kolom atau otomatis dari NIP)       -> poin 18 & 20
 * - nama + gelar                                       -> poin 18
 * - siklus Cuti Besar 5 tahunan                        -> poin 11
 * - nomor surat otomatis saat Ketua/Sekretaris ACC     -> poin 3
 * - lampiran pengajuan bisa dilihat semua role         -> poin 5
 * - label peran pengguna                               -> poin 8
 * - master jabatan & unit kerja (dropdown)             -> poin 2, 17, 18
 * Semua kompatibel PHP 5.4.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

// =====================================================================
// PENGATURAN (tabel `pengaturan`)
// =====================================================================

function pengaturan_semua()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = array();
    try {
        foreach (get_db()->query('SELECT kunci, nilai FROM pengaturan')->fetchAll() as $r) {
            $cache[$r['kunci']] = $r['nilai'];
        }
    } catch (PDOException $e) {
        $cache = array();
    }
    return $cache;
}

function pengaturan_get($kunci, $default = null)
{
    $semua = pengaturan_semua();
    return array_key_exists($kunci, $semua) && $semua[$kunci] !== null ? $semua[$kunci] : $default;
}

function pengaturan_set($kunci, $nilai)
{
    $stmt = get_db()->prepare('INSERT INTO pengaturan (kunci, nilai, diubah_pada) VALUES (:k, :v, NOW())
        ON DUPLICATE KEY UPDATE nilai = :v2, diubah_pada = NOW()');
    $stmt->execute(array(':k' => $kunci, ':v' => $nilai, ':v2' => $nilai));
}

/**
 * Konfigurasi WAHA: diambil dari menu Pengaturan (database). Kalau belum
 * pernah diisi, jatuh ke konstanta di config/wa_config.php (perilaku lama).
 */
function wa_cfg($kunci)
{
    $peta = array(
        'aktif'   => array('wa_aktif', 'WA_GATEWAY_AKTIF'),
        'url'     => array('wa_url', 'WA_GATEWAY_URL'),
        'api_key' => array('wa_api_key', 'WA_GATEWAY_API_KEY'),
        'session' => array('wa_session', 'WA_GATEWAY_SESSION'),
    );
    if (!isset($peta[$kunci])) {
        return null;
    }
    $nilai = pengaturan_get($peta[$kunci][0], null);
    if ($nilai === null) {
        $konstanta = $peta[$kunci][1];
        $nilai = defined($konstanta) ? constant($konstanta) : null;
    }
    if ($kunci === 'aktif') {
        return ($nilai === true || $nilai === 1 || $nilai === '1');
    }
    if ($kunci === 'session' && ($nilai === null || $nilai === '')) {
        return 'default';
    }
    return $nilai === null ? '' : (string) $nilai;
}

/**
 * Nilai yang disimpan ke pegawai.status_kepegawaian untuk PNS. Normalnya
 * 'PNS'; hanya kalau migrasi v7 (ASN -> PNS) belum berhasil dan enum kolom
 * masih ('ASN','PPPK'), dipakai 'ASN' supaya simpan data tidak gagal.
 * Tampilan di mana pun tetap menulis "PNS".
 */
function kode_status_pns()
{
    static $kode = null;
    if ($kode !== null) {
        return $kode;
    }
    $kode = 'PNS';
    try {
        $rows = get_db()->query("SELECT COLUMN_TYPE AS tipe FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pegawai' AND COLUMN_NAME = 'status_kepegawaian'")->fetchAll();
        $row = $rows ? $rows[0] : null;
        $tipe = $row ? strtolower($row['tipe']) : '';
        if (strpos($tipe, 'enum(') === 0 && strpos($tipe, "'pns'") === false && strpos($tipe, "'asn'") !== false) {
            $kode = 'ASN';
        }
    } catch (PDOException $e) {
        $kode = 'PNS';
    }
    return $kode;
}

// =====================================================================
// DATA PEGAWAI: nama + gelar, jenis kelamin, masa kerja
// =====================================================================

function ambil_pegawai_by_nip($nip)
{
    static $cache = array();
    if (!isset($cache[$nip])) {
        $stmt = get_db()->prepare('SELECT * FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmt->execute(array(':nip' => $nip));
        $cache[$nip] = $stmt->fetch();
    }
    return $cache[$nip];
}

/** "Dr. Nama Lengkap, S.H., M.H." -- gelar diambil dari kolom gelar_depan/gelar_belakang. */
function nama_dengan_gelar($row, $kunciNama = 'nama')
{
    if (!$row) {
        return '-';
    }
    $nama = isset($row[$kunciNama]) ? trim($row[$kunciNama]) : '';
    $depan = isset($row['gelar_depan']) ? trim($row['gelar_depan']) : '';
    $belakang = isset($row['gelar_belakang']) ? trim($row['gelar_belakang']) : '';
    if ($depan !== '') {
        $nama = $depan . ' ' . $nama;
    }
    if ($belakang !== '') {
        $nama = rtrim($nama, ', ') . ', ' . $belakang;
    }
    return $nama;
}

/**
 * Jenis kelamin dari NIP standar:
 * - NIP PNS 18 digit: digit ke-15 (1 = laki-laki, 2 = perempuan)
 * - NI PPPK 18 digit (lahir 8 + tahun 4 + kode "2" + jk 1 + urut 4): digit ke-14
 */
function jenis_kelamin_dari_nip($nip)
{
    $nip = trim((string) $nip);
    if (!preg_match('/^\d{18}$/', $nip)) {
        return null;
    }
    $bulan = (int) substr($nip, 12, 2);
    if ($bulan >= 1 && $bulan <= 12) {
        $kode = substr($nip, 14, 1); // format PNS
    } else {
        $kode = substr($nip, 13, 1); // format NI PPPK
    }
    if ($kode === '1') { return 'L'; }
    if ($kode === '2') { return 'P'; }
    return null;
}

/** 'L' / 'P' / null. Kolom jenis_kelamin diutamakan, kalau kosong ditebak dari NIP. */
function jenis_kelamin_pegawai($row)
{
    if ($row && isset($row['jenis_kelamin']) && in_array($row['jenis_kelamin'], array('L', 'P'), true)) {
        return $row['jenis_kelamin'];
    }
    return $row && isset($row['nip']) ? jenis_kelamin_dari_nip($row['nip']) : null;
}

function label_jenis_kelamin($kode)
{
    if ($kode === 'L') { return 'Laki-laki'; }
    if ($kode === 'P') { return 'Perempuan'; }
    return '-';
}

/**
 * Masa kerja lengkap (tahun + bulan). $nipAtauRow boleh NIP (string) atau
 * baris pegawai (array berisi nip, status_kepegawaian, tmt_pengangkatan,
 * tanggal_mulai_kerja). Tanggal acuan:
 * - PNS : TMT pengangkatan (kalau diisi) -> struktur NIP -> tanggal mulai kerja
 * - PPPK: tanggal mulai kerja (kalau diisi) -> TMT -> tahun di NI PPPK (perkiraan)
 * Mengembalikan array('tahun','bulan','teks','tanggal_acuan','sumber','perkiraan').
 */
function masa_kerja_info($nipAtauRow, $padaTanggal = null)
{
    $row = is_array($nipAtauRow) ? $nipAtauRow : ambil_pegawai_by_nip($nipAtauRow);
    $kosong = array('tahun' => null, 'bulan' => null, 'teks' => 'Belum bisa dihitung', 'tanggal_acuan' => null, 'sumber' => '', 'perkiraan' => false);
    if (!$row) {
        return $kosong;
    }
    $nip = isset($row['nip']) ? trim($row['nip']) : '';

    // v2.13: Masa kerja dari KP terakhir (diisi Superadmin di Data Pegawai) diutamakan.
    // Kalau baris yang dikirim tidak memuat kolom itu (mis. array ringkas dari formulir),
    // ambil lengkapnya dari tabel pegawai.
    if (!array_key_exists('tmt_mk_kp', $row) && $nip !== '' && function_exists('ambil_pegawai_by_nip')) {
        $lengkap = ambil_pegawai_by_nip($nip);
        if ($lengkap && array_key_exists('tmt_mk_kp', $lengkap)) {
            $row['tmt_mk_kp'] = $lengkap['tmt_mk_kp'];
            $row['mk_kp_tahun'] = $lengkap['mk_kp_tahun'];
            $row['mk_kp_bulan'] = $lengkap['mk_kp_bulan'];
        }
    }
    $mkKp = masa_kerja_kp_acuan($row);
    if ($mkKp) {
        try {
            $dari = new DateTime($mkKp['acuan']);
            $sampai = new DateTime($padaTanggal ? $padaTanggal : date('Y-m-d'));
        } catch (Exception $e) {
            return $kosong;
        }
        $tahun = 0;
        $bulan = 0;
        if ($sampai >= $dari) {
            $selisih = $dari->diff($sampai);
            $tahun = (int) $selisih->y;
            $bulan = (int) $selisih->m;
        }
        return array('tahun' => $tahun, 'bulan' => $bulan,
            'teks' => trim(($tahun > 0 ? $tahun . ' tahun ' : '') . $bulan . ' bulan'),
            'tanggal_acuan' => $mkKp['acuan'], 'sumber' => 'Masa kerja KP terakhir', 'perkiraan' => false,
            'keterangan' => 'MK KP terakhir ' . $mkKp['tahun'] . ' thn ' . $mkKp['bulan'] . ' bln per TMT '
                . date('d/m/Y', strtotime($mkKp['tmt'])) . ', bertambah otomatis');
    }

    $isPppk = isset($row['status_kepegawaian']) && $row['status_kepegawaian'] === 'PPPK';
    $tmt = !empty($row['tmt_pengangkatan']) && $row['tmt_pengangkatan'] !== '0000-00-00' ? $row['tmt_pengangkatan'] : null;
    $mulai = !empty($row['tanggal_mulai_kerja']) && $row['tanggal_mulai_kerja'] !== '0000-00-00' ? $row['tanggal_mulai_kerja'] : null;

    $dariNip = null;
    $perkiraan = false;
    if (preg_match('/^\d{18}$/', $nip)) {
        $tahun = (int) substr($nip, 8, 4);
        $bulan = (int) substr($nip, 12, 2);
        if ($tahun >= 1960 && $tahun <= (int) date('Y')) {
            if ($bulan >= 1 && $bulan <= 12) {
                $dariNip = sprintf('%04d-%02d-01', $tahun, $bulan);
            } else {
                $dariNip = sprintf('%04d-01-01', $tahun); // NI PPPK cuma memuat tahun
                $perkiraan = true;
            }
        }
    }

    $urutan = $isPppk
        ? array(array($mulai, 'Tanggal mulai kerja', false), array($tmt, 'TMT pengangkatan', false), array($dariNip, 'NIP (perkiraan)', $perkiraan))
        : array(array($tmt, 'TMT pengangkatan', false), array($dariNip, 'NIP', $perkiraan), array($mulai, 'Tanggal mulai kerja', false));

    $acuan = null;
    $sumber = '';
    $isPerkiraan = false;
    foreach ($urutan as $u) {
        if (!empty($u[0])) {
            $acuan = $u[0];
            $sumber = $u[1];
            $isPerkiraan = $u[2];
            break;
        }
    }
    if ($acuan === null) {
        return $kosong;
    }

    try {
        $dari = new DateTime($acuan);
        $sampai = new DateTime($padaTanggal ? $padaTanggal : date('Y-m-d'));
    } catch (Exception $e) {
        return $kosong;
    }
    if ($sampai < $dari) {
        return array('tahun' => 0, 'bulan' => 0, 'teks' => '0 bulan', 'tanggal_acuan' => $acuan, 'sumber' => $sumber, 'perkiraan' => $isPerkiraan);
    }
    $selisih = $dari->diff($sampai);
    $tahun = (int) $selisih->y;
    $bulan = (int) $selisih->m;
    $teks = ($tahun > 0 ? $tahun . ' tahun ' : '') . $bulan . ' bulan';
    if ($isPerkiraan) {
        $teks .= ' (perkiraan)';
    }
    return array('tahun' => $tahun, 'bulan' => $bulan, 'teks' => trim($teks), 'tanggal_acuan' => $acuan, 'sumber' => $sumber, 'perkiraan' => $isPerkiraan);
}

/**
 * v2.13: kalau Superadmin mengisi Masa Kerja pada KP terakhir + TMT-nya,
 * kembalikan array('tahun','bulan','tmt','acuan') -- 'acuan' = tanggal
 * setara "mulai kerja" (TMT dikurangi masa kerja KP), supaya semua
 * perhitungan lama (cuti besar 5 tahunan, syarat 1 tahun, formulir) tetap
 * bekerja. Kalau belum diisi: null (masa kerja dihitung dari TMT/NIP).
 */
function masa_kerja_kp_acuan($row)
{
    if (!$row || empty($row['tmt_mk_kp']) || $row['tmt_mk_kp'] === '0000-00-00') {
        return null;
    }
    if (!isset($row['mk_kp_tahun']) || $row['mk_kp_tahun'] === null || $row['mk_kp_tahun'] === '') {
        return null;
    }
    $tahun = max(0, (int) $row['mk_kp_tahun']);
    $bulan = isset($row['mk_kp_bulan']) ? max(0, min(11, (int) $row['mk_kp_bulan'])) : 0;
    try {
        $d = new DateTime($row['tmt_mk_kp']);
    } catch (Exception $e) {
        return null;
    }
    $totalBulan = $tahun * 12 + $bulan;
    if ($totalBulan > 0) {
        $d->modify('first day of this month');
        $hari = (int) date('j', strtotime($row['tmt_mk_kp']));
        $d->modify('-' . $totalBulan . ' months');
        $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($hari, (int) $d->format('t')));
    }
    return array('tahun' => $tahun, 'bulan' => $bulan, 'tmt' => $row['tmt_mk_kp'], 'acuan' => $d->format('Y-m-d'));
}

/**
 * v2.13: baca & validasi input "Masa Kerja pada KP terakhir" dari form
 * Tambah/Edit Pegawai. Semua kosong = tidak dipakai (masa kerja dihitung
 * dari TMT/NIP seperti biasa). Kembalian array('tahun','bulan','tmt','error').
 */
function baca_input_mk_kp($post)
{
    $hasil = array('tahun' => null, 'bulan' => null, 'tmt' => null, 'error' => '');
    $tahun = isset($post['mk_kp_tahun']) ? trim($post['mk_kp_tahun']) : '';
    $bulan = isset($post['mk_kp_bulan']) ? trim($post['mk_kp_bulan']) : '';
    $tmt = isset($post['tmt_mk_kp']) ? trim($post['tmt_mk_kp']) : '';
    if ($tahun === '' && $bulan === '' && $tmt === '') {
        return $hasil;
    }
    if ($tahun === '' || $tmt === '') {
        $hasil['error'] = 'Masa kerja KP terakhir: isi Tahun dan TMT masa kerja (Bulan boleh 0), atau kosongkan semuanya.';
        return $hasil;
    }
    if (!preg_match('/^\d{1,2}$/', $tahun) || (int) $tahun > 50) {
        $hasil['error'] = 'Masa kerja KP terakhir: tahun harus angka 0-50.';
        return $hasil;
    }
    if ($bulan !== '' && (!preg_match('/^\d{1,2}$/', $bulan) || (int) $bulan > 11)) {
        $hasil['error'] = 'Masa kerja KP terakhir: bulan harus angka 0-11.';
        return $hasil;
    }
    $ts = strtotime($tmt);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tmt) || $ts === false) {
        $hasil['error'] = 'TMT masa kerja KP terakhir tidak valid.';
        return $hasil;
    }
    if ($tmt > date('Y-m-d')) {
        $hasil['error'] = 'TMT masa kerja KP terakhir tidak boleh lebih dari hari ini.';
        return $hasil;
    }
    $hasil['tahun'] = (int) $tahun;
    $hasil['bulan'] = ($bulan === '') ? 0 : (int) $bulan;
    $hasil['tmt'] = $tmt;
    return $hasil;
}

/**
 * v2.13: bagian form "Masa Kerja" (Tambah/Edit Pegawai) + pratinjau otomatis.
 */
function form_masa_kerja_kp_html($pegawai)
{
    $tahun = ($pegawai && isset($pegawai['mk_kp_tahun']) && $pegawai['mk_kp_tahun'] !== null) ? (int) $pegawai['mk_kp_tahun'] : '';
    $bulan = ($pegawai && isset($pegawai['mk_kp_bulan']) && $pegawai['mk_kp_bulan'] !== null) ? (int) $pegawai['mk_kp_bulan'] : '';
    $tmt = ($pegawai && !empty($pegawai['tmt_mk_kp']) && $pegawai['tmt_mk_kp'] !== '0000-00-00') ? $pegawai['tmt_mk_kp'] : '';
    ob_start();
    ?>
    <div class="form-group" id="grup_mk_kp" style="border:1px solid var(--abu-border); border-radius:10px; padding:12px 14px;">
        <label style="margin-bottom:4px;">Masa Kerja (dari Kenaikan Pangkat terakhir)</label>
        <p style="font-size:12px; color:var(--abu-teks); margin:0 0 10px 0;">Isi sesuai SK Kenaikan Pangkat (KP) terakhir. Masa kerja akan dihitung otomatis: <strong>masa kerja KP + lama sejak TMT</strong>, terus bertambah sampai hari ini. Kosongkan semuanya kalau masa kerja cukup dihitung dari TMT pengangkatan/NIP.</p>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">
            <div style="min-width:110px;">
                <label for="mk_kp_tahun" style="font-size:13px;">Masa kerja KP: Tahun</label>
                <input type="number" name="mk_kp_tahun" id="mk_kp_tahun" min="0" max="50" step="1" value="<?php echo e($tahun); ?>" placeholder="0" style="width:110px;">
            </div>
            <div style="min-width:110px;">
                <label for="mk_kp_bulan" style="font-size:13px;">Bulan</label>
                <input type="number" name="mk_kp_bulan" id="mk_kp_bulan" min="0" max="11" step="1" value="<?php echo e($bulan); ?>" placeholder="0" style="width:110px;">
            </div>
            <div style="min-width:180px;">
                <label for="tmt_mk_kp" style="font-size:13px;">TMT masa kerja tersebut</label>
                <input type="date" name="tmt_mk_kp" id="tmt_mk_kp" value="<?php echo e($tmt); ?>" max="<?php echo date('Y-m-d'); ?>">
            </div>
            <div>
                <button type="button" class="btn btn-outline" style="padding:8px 12px;" onclick="sicupalKosongkanMk();">Kosongkan</button>
            </div>
        </div>
        <p id="pratinjau_mk_kp" style="font-size:13px; margin:10px 0 0 0; color:var(--navy);"></p>
    </div>
    <script>
    function sicupalKosongkanMk() {
        document.getElementById('mk_kp_tahun').value = '';
        document.getElementById('mk_kp_bulan').value = '';
        var tmt = document.getElementById('tmt_mk_kp');
        if (tmt._flatpickr) { tmt._flatpickr.clear(); } else { tmt.value = ''; }
        sicupalPratinjauMk();
    }
    function sicupalPratinjauMk() {
        var t = document.getElementById('mk_kp_tahun').value, b = document.getElementById('mk_kp_bulan').value,
            tmt = document.getElementById('tmt_mk_kp').value, out = document.getElementById('pratinjau_mk_kp');
        if (t === '' || tmt === '') { out.innerHTML = (t === '' && b === '' && tmt === '') ? '' : '<span style="color:#b45309;">Lengkapi Tahun dan TMT untuk menghitung masa kerja.</span>'; return; }
        var p = tmt.split('-'), dari = new Date(+p[0], +p[1] - 1, +p[2]), kini = new Date();
        var bln = (kini.getFullYear() - dari.getFullYear()) * 12 + (kini.getMonth() - dari.getMonth());
        if (kini.getDate() < dari.getDate()) { bln--; }
        if (bln < 0) { bln = 0; }
        var total = (+t) * 12 + (+(b || 0)) + bln;
        out.innerHTML = 'Masa kerja hari ini: <strong>' + Math.floor(total / 12) + ' tahun ' + (total % 12) + ' bulan</strong> (' + t + ' thn ' + (b || 0) + ' bln pada TMT + ' + Math.floor(bln / 12) + ' thn ' + (bln % 12) + ' bln sejak TMT)';
    }
    (function () {
        var ids = ['mk_kp_tahun', 'mk_kp_bulan', 'tmt_mk_kp'];
        for (var i = 0; i < ids.length; i++) {
            var el = document.getElementById(ids[i]);
            if (el) { el.addEventListener('input', sicupalPratinjauMk); el.addEventListener('change', sicupalPratinjauMk); }
        }
        sicupalPratinjauMk();
    })();
    </script>
    <?php
    return ob_get_clean();
}

/** Teks singkat masa kerja untuk tabel ("12 thn 3 bln"). */
function masa_kerja_singkat($nipAtauRow)
{
    $m = masa_kerja_info($nipAtauRow);
    if ($m['tanggal_acuan'] === null) {
        return '-';
    }
    return $m['tahun'] . ' thn ' . $m['bulan'] . ' bln' . ($m['perkiraan'] ? '*' : '');
}

// =====================================================================
// CUTI BESAR: masa kerja >= 5 tahun, dan 5 tahun sekali (poin 11)
// =====================================================================

function tambah_tahun($tanggal, $tahun)
{
    $d = new DateTime($tanggal);
    $d->modify('+' . (int) $tahun . ' years');
    return $d->format('Y-m-d');
}

/**
 * Siklus Cuti Besar. Hak Cuti Besar muncul setelah 5 tahun masa kerja,
 * lalu setiap kali Cuti Besar diambil (disetujui), hitungan 5 tahun
 * DIRESET mulai dari tanggal selesai Cuti Besar tersebut. Superadmin juga
 * bisa mereset manual lewat Data Pegawai > Edit (kolom acuan_cuti_besar),
 * mis. untuk Cuti Besar lama yang diambil sebelum aplikasi ini dipakai.
 *
 * $tanggalRencana: tanggal mulai cuti yang diajukan (default hari ini).
 * Kembalikan array('boleh','berikutnya','terakhir','sumber','pesan','masa_kerja').
 */
function info_cuti_besar($nip, $tanggalRencana = null, $kecualiIdCuti = 0)
{
    $tanggalRencana = $tanggalRencana ? $tanggalRencana : date('Y-m-d');
    $pegawai = ambil_pegawai_by_nip($nip);
    $mk = masa_kerja_info($pegawai ? $pegawai : $nip);
    $hasil = array('boleh' => false, 'berikutnya' => null, 'terakhir' => null, 'sumber' => '', 'pesan' => '', 'masa_kerja' => $mk);

    if ($mk['tanggal_acuan'] === null) {
        $hasil['pesan'] = 'Masa kerja belum bisa dihitung dari NIP. Minta Superadmin mengisi TMT/Tanggal Mulai Kerja di Data Pegawai.';
        return $hasil;
    }

    $db = get_db();
    $stmt = $db->prepare("SELECT MAX(tanggal_selesai) AS terakhir FROM ajukan_cuti
        WHERE nip_pegawai = :nip AND jenis_cuti = 'Besar' AND status_persetujuan IN ('Disetujui', 'Selesai') AND id_cuti <> :id");
    $stmt->execute(array(':nip' => $nip, ':id' => (int) $kecualiIdCuti));
    $row = $stmt->fetch();
    $terakhir = ($row && !empty($row['terakhir'])) ? $row['terakhir'] : null;
    $hasil['terakhir'] = $terakhir;

    $mulaiSiklus = $mk['tanggal_acuan'];
    $sumber = 'awal masa kerja (' . format_tanggal_indo($mk['tanggal_acuan']) . ')';
    if ($terakhir !== null && $terakhir > $mulaiSiklus) {
        $mulaiSiklus = $terakhir;
        $sumber = 'Cuti Besar terakhir selesai ' . format_tanggal_indo($terakhir);
    }
    if ($pegawai && !empty($pegawai['acuan_cuti_besar']) && $pegawai['acuan_cuti_besar'] > $mulaiSiklus) {
        $mulaiSiklus = $pegawai['acuan_cuti_besar'];
        $sumber = 'reset manual per ' . format_tanggal_indo($pegawai['acuan_cuti_besar']);
    }

    $berikutnya = tambah_tahun($mulaiSiklus, 5);
    $hasil['berikutnya'] = $berikutnya;
    $hasil['sumber'] = $sumber;

    // Pengajuan Cuti Besar yang masih berjalan prosesnya
    $stmtProses = $db->prepare("SELECT COUNT(*) AS jml FROM ajukan_cuti WHERE nip_pegawai = :nip AND jenis_cuti = 'Besar'
        AND status_persetujuan IN ('Menunggu Verifikasi', 'Menunggu Atasan', 'Disetujui Atasan', 'Menunggu Ketua', 'Menunggu Sekretaris') AND id_cuti <> :id");
    $stmtProses->execute(array(':nip' => $nip, ':id' => (int) $kecualiIdCuti));
    $rowProses = $stmtProses->fetch();
    if ($rowProses && (int) $rowProses['jml'] > 0) {
        $hasil['pesan'] = 'Masih ada pengajuan Cuti Besar Anda yang sedang diproses.';
        return $hasil;
    }

    if ($tanggalRencana < $berikutnya) {
        $hasil['pesan'] = 'Cuti Besar hanya bisa diambil 5 tahun sekali (dihitung dari ' . $sumber . '). '
            . 'Hak Cuti Besar berikutnya mulai ' . format_tanggal_indo($berikutnya) . '.';
        return $hasil;
    }
    $hasil['boleh'] = true;
    $hasil['pesan'] = 'Berhak Cuti Besar (dihitung dari ' . $sumber . ').';
    return $hasil;
}

// =====================================================================
// NOMOR SURAT: dibuat otomatis saat Ketua/Sekretaris menyetujui (poin 3)
// =====================================================================

function angka_romawi($angka)
{
    $romawi = array('', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII');
    $angka = (int) $angka;
    return isset($romawi[$angka]) ? $romawi[$angka] : (string) $angka;
}

function format_nomor_surat($format, $urut, $tanggal)
{
    $ts = strtotime($tanggal);
    return strtr($format, array(
        '{NO}'    => (string) $urut,
        '{BLN}'   => angka_romawi(date('n', $ts)),
        '{BULAN}' => date('m', $ts),
        '{THN}'   => date('Y', $ts),
    ));
}

/**
 * Isi nomor surat untuk pengajuan $idCuti kalau masih kosong. Nomor urut
 * per tahun disimpan di pengaturan `nomor_surat_urut_{tahun}` dan dikunci
 * (SELECT ... FOR UPDATE) supaya 2 persetujuan bersamaan tidak dapat nomor
 * yang sama. Kalau petugas sudah mengisi nomor manual, nomor itu dipakai.
 * Mengembalikan nomor surat yang berlaku.
 */
function buat_nomor_surat_cuti($idCuti, $isPppk = false)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT nomor_surat_manual FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => $idCuti));
    $row = $stmt->fetch();
    if ($row && trim((string) $row['nomor_surat_manual']) !== '') {
        return $row['nomor_surat_manual'];
    }

    $tanggal = date('Y-m-d');
    $tahun = date('Y');
    $kunci = 'nomor_surat_urut_' . $tahun;
    $format = pengaturan_get($isPppk ? 'nomor_surat_format_pppk' : 'nomor_surat_format', '{NO}/KPTTUN.W5-TUN/KP5.3/{BLN}/{THN}');

    $mulaiSendiri = !$db->inTransaction();
    if ($mulaiSendiri) {
        $db->beginTransaction();
    }
    try {
        $db->prepare("INSERT IGNORE INTO pengaturan (kunci, nilai, diubah_pada) VALUES (:k, '0', NOW())")->execute(array(':k' => $kunci));
        $stmtUrut = $db->prepare('SELECT nilai FROM pengaturan WHERE kunci = :k FOR UPDATE');
        $stmtUrut->execute(array(':k' => $kunci));
        $rowUrut = $stmtUrut->fetch();
        $urut = ($rowUrut ? (int) $rowUrut['nilai'] : 0) + 1;

        $nomor = format_nomor_surat($format, $urut, $tanggal);
        $db->prepare('UPDATE pengaturan SET nilai = :v, diubah_pada = NOW() WHERE kunci = :k')->execute(array(':v' => (string) $urut, ':k' => $kunci));
        $db->prepare('UPDATE ajukan_cuti SET nomor_surat_manual = :n WHERE id_cuti = :id')->execute(array(':n' => $nomor, ':id' => $idCuti));
        if ($mulaiSendiri) {
            $db->commit();
        }
        return $nomor;
    } catch (Exception $e) {
        if ($mulaiSendiri && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('SICUPAL buat_nomor_surat_cuti gagal: ' . $e->getMessage());
        return null;
    }
}

// =====================================================================
// HAK AKSES PENGAJUAN & LAMPIRAN (poin 5)
// =====================================================================

/**
 * Siapa saja yang boleh melihat sebuah pengajuan (formulir PDF & lampiran):
 * pemohon sendiri, Petugas Verifikasi, Atasan langsung / PLH-nya, Ketua,
 * Sekretaris, dan Superadmin.
 */
function boleh_lihat_pengajuan($cuti, $user)
{
    if (!$cuti || !$user) {
        return false;
    }
    if ($cuti['nip_pegawai'] === $user['nip']) {
        return true;
    }
    if (has_role('superadmin') || has_role('verifikator') || has_role('ketua') || has_role('sekretaris')) {
        return true;
    }
    if ($cuti['status_persetujuan'] === 'Disetujui') {
        $perbantuan = ambil_atasan_perbantuan($cuti['nip_pegawai']);
        if ($perbantuan && $perbantuan['nip'] === $user['nip']) {
            return true;
        }
    }
    if (has_role('atasan')) {
        if ($cuti['nip_atasan_langsung'] === $user['nip']) {
            return true;
        }
        if (apakah_plh_untuk($user['nip'], $cuti['nip_atasan_langsung'], 'atasan')) {
            return true;
        }
    }
    return false;
}

/** Daftar lampiran sebuah pengajuan: array of array('jenis','label','file'). */
function daftar_lampiran_cuti($cuti)
{
    $hasil = array();
    if (!empty($cuti['surat_sakit'])) {
        $hasil[] = array('jenis' => 'surat_sakit', 'label' => 'Surat Keterangan Sakit', 'file' => $cuti['surat_sakit']);
    }
    if (!empty($cuti['dokumen_pendukung'])) {
        $hasil[] = array('jenis' => 'dokumen_pendukung', 'label' => 'Dokumen Pendukung', 'file' => $cuti['dokumen_pendukung']);
    }
    if (!empty($cuti['dokumen_manual'])) {
        $hasil[] = array('jenis' => 'dokumen_manual', 'label' => 'Scan Surat Cuti', 'file' => $cuti['dokumen_manual']);
    }
    if (!empty($cuti['dokumen_penangguhan'])) {
        $hasil[] = array('jenis' => 'dokumen_penangguhan', 'label' => 'Surat Penangguhan Cuti', 'file' => $cuti['dokumen_penangguhan']);
    }
    return $hasil;
}

// =====================================================================
// v2.14: SCAN SURAT CUTI FISIK untuk data Catat Cuti Manual
// =====================================================================

/** Batas ukuran scan surat cuti (boleh lebih besar dari lampiran biasa karena bisa beberapa halaman). */
if (!defined('SICUPAL_MAKS_DOKUMEN_MANUAL')) {
    define('SICUPAL_MAKS_DOKUMEN_MANUAL', 5 * 1024 * 1024);
}

/**
 * Validasi + simpan berkas scan surat cuti dari $_FILES[...].
 * Kembalian array('ok' => bool, 'file' => nama file tersimpan, 'pesan' => pesan galat).
 */
function simpan_dokumen_manual($berkas, $nipPegawai)
{
    return simpan_berkas_cuti($berkas, $nipPegawai, 'surat_cuti_manual', 'scan surat cuti');
}

/**
 * v2.16: validasi + simpan berkas PDF/JPG/PNG (maks SICUPAL_MAKS_DOKUMEN_MANUAL)
 * ke folder uploads. Dipakai scan surat Catat Cuti Manual dan surat penangguhan.
 * $jenisFile = awalan nama file, $label = nama dokumen untuk pesan galat.
 */
function simpan_berkas_cuti($berkas, $nipPegawai, $jenisFile, $label)
{
    if (!$berkas || !isset($berkas['error']) || $berkas['error'] === UPLOAD_ERR_NO_FILE) {
        return array('ok' => false, 'file' => null, 'pesan' => 'Pilih file ' . $label . ' (PDF/JPG/PNG) terlebih dahulu.');
    }
    if ($berkas['error'] === UPLOAD_ERR_INI_SIZE || $berkas['error'] === UPLOAD_ERR_FORM_SIZE) {
        return array('ok' => false, 'file' => null, 'pesan' => 'File ' . $label . ' terlalu besar untuk diterima server (batas server: ' . ini_get('upload_max_filesize') . '). Perkecil ukuran PDF/gambar lalu coba lagi.');
    }
    if ($berkas['error'] !== UPLOAD_ERR_OK) {
        return array('ok' => false, 'file' => null, 'pesan' => 'File ' . $label . ' gagal diunggah. Silakan coba lagi.');
    }
    $ext = strtolower(pathinfo($berkas['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, array('pdf', 'jpg', 'jpeg', 'png'), true)) {
        return array('ok' => false, 'file' => null, 'pesan' => 'Format ' . $label . ' harus PDF, JPG, atau PNG.');
    }
    if ($berkas['size'] > SICUPAL_MAKS_DOKUMEN_MANUAL) {
        return array('ok' => false, 'file' => null, 'pesan' => 'Ukuran ' . $label . ' maksimal ' . (SICUPAL_MAKS_DOKUMEN_MANUAL / 1024 / 1024) . ' MB.');
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $berkas['tmp_name']);
        finfo_close($finfo);
        if (!in_array($mime, array('application/pdf', 'image/jpeg', 'image/pjpeg', 'image/png'), true)) {
            return array('ok' => false, 'file' => null, 'pesan' => 'Isi file tidak dikenali sebagai PDF/JPG/PNG.');
        }
    }
    if (!is_dir(UPLOAD_SURAT_SAKIT_PATH)) {
        @mkdir(UPLOAD_SURAT_SAKIT_PATH, 0755, true);
    }
    $nama = nama_file_aman($nipPegawai, $jenisFile, $ext);
    if (!move_uploaded_file($berkas['tmp_name'], UPLOAD_SURAT_SAKIT_PATH . '/' . $nama)) {
        return array('ok' => false, 'file' => null, 'pesan' => 'Gagal menyimpan file ' . $label . ' di server (periksa izin folder uploads).');
    }
    return array('ok' => true, 'file' => $nama, 'pesan' => '');
}

/** Path scan surat cuti (Catat Cuti Manual) kalau ada & terbaca, selain itu false. */
function path_dokumen_manual($cuti)
{
    if (empty($cuti['dokumen_manual'])) {
        return false;
    }
    $nama = basename((string) $cuti['dokumen_manual']);
    if ($nama === '' || $nama[0] === '.') {
        return false;
    }
    $path = UPLOAD_SURAT_SAKIT_PATH . '/' . $nama;
    return (is_file($path) && is_readable($path)) ? $path : false;
}

/** Kirim berkas ke browser (inline) lalu berhenti. */
function kirim_berkas_inline($path, $namaTampil)
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');
    header('Content-Type: ' . (isset($mime[$ext]) ? $mime[$ext] : 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $namaTampil) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/**
 * Form kecil "Unggah Scan" / "Ganti Scan" untuk baris data Catat Cuti Manual
 * (dipakai di Arsip & Catat Cuti Manual). Memilih file langsung mengirim form.
 */
function form_unggah_dokumen_manual_html($row, $kembaliKe)
{
    if ((int) (isset($row['is_manual']) ? $row['is_manual'] : 0) !== 1) {
        return '';
    }
    $id = (int) $row['id_cuti'];
    $ada = !empty($row['dokumen_manual']);
    ob_start();
    ?>
    <form method="post" enctype="multipart/form-data" action="<?php echo e(BASE_URL); ?>/verifikator/unggah_dokumen_manual.php" style="display:inline;">
        <?php csrf_field(); ?>
        <input type="hidden" name="id_cuti" value="<?php echo $id; ?>">
        <input type="hidden" name="kembali" value="<?php echo e($kembaliKe); ?>">
        <input type="file" name="dokumen_manual" id="dok_manual_<?php echo $id; ?>" accept=".pdf,.jpg,.jpeg,.png" style="display:none;" onchange="if (this.files.length) { this.form.submit(); }">
        <button type="button" class="btn btn-outline" style="padding:6px 10px; font-size:12px;<?php echo $ada ? '' : ' border-color:#c9900e; color:#a16207;'; ?>" title="<?php echo $ada ? 'Ganti scan surat cuti fisik' : 'Unggah scan surat cuti fisik yang sudah ditandatangani'; ?>" onclick="document.getElementById('dok_manual_<?php echo $id; ?>').click();"><?php echo $ada ? 'Ganti Scan' : 'Unggah Scan'; ?></button>
    </form>
    <?php
    return ob_get_clean();
}

/** Tautan lampiran (dipakai di semua halaman role). $ringkas = tampilan kecil untuk tabel. */
function lampiran_cuti_html($cuti, $ringkas = false)
{
    $lampiran = daftar_lampiran_cuti($cuti);
    if (empty($lampiran)) {
        return $ringkas ? '<span style="color:var(--abu-teks-terang);">-</span>' : '<span style="color:var(--abu-teks);">Tidak ada lampiran</span>';
    }
    $html = array();
    foreach ($lampiran as $l) {
        $url = BASE_URL . '/lihat_lampiran.php?id=' . (int) $cuti['id_cuti'] . '&berkas=' . $l['jenis'];
        $ext = strtoupper(pathinfo($l['file'], PATHINFO_EXTENSION));
        if ($ringkas) {
            $html[] = '<a href="' . e($url) . '" target="_blank" title="' . e($l['label']) . '">' . e($l['jenis'] === 'surat_sakit' ? 'Surat Sakit' : ($l['jenis'] === 'dokumen_penangguhan' ? 'Surat Penangguhan' : 'Dokumen')) . '</a>';
        } else {
            $html[] = '<a href="' . e($url) . '" target="_blank" class="btn btn-outline" style="padding:5px 12px; font-size:12.5px;">'
                . icon('file-plus') . ' ' . e($l['label']) . ' (' . e($ext) . ')</a>';
        }
    }
    return $ringkas ? implode(' &middot; ', $html) : '<div style="display:flex; gap:8px; flex-wrap:wrap;">' . implode('', $html) . '</div>';
}

// =====================================================================
// PERAN PENGGUNA (poin 8) & SATKER LUAR (poin 16)
// =====================================================================

function daftar_peran_user()
{
    $user = current_user();
    if (!$user) {
        return array();
    }
    $peran = array();
    if (!empty($user['is_satker_luar'])) {
        $peran[] = 'Satker Luar';
    } else {
        $peran[] = isset($user['status_kepegawaian']) && $user['status_kepegawaian'] === 'PPPK' ? 'Pegawai PPPK' : 'Pegawai';
    }
    if (!empty($user['is_ketua'])) { $peran[] = 'Ketua'; }
    elseif (has_role('ketua')) { $peran[] = 'PLH Ketua'; }
    if (!empty($user['is_sekretaris'])) { $peran[] = 'Sekretaris'; }
    elseif (has_role('sekretaris')) { $peran[] = 'PLH Sekretaris'; }
    if (!empty($user['is_atasan'])) { $peran[] = 'Atasan'; }
    elseif (has_role('atasan')) { $peran[] = 'PLH Atasan'; }
    if (!empty($user['is_verifikator'])) { $peran[] = 'Verifikator'; }
    if (!empty($user['is_superadmin'])) { $peran[] = 'Superadmin'; }
    return $peran;
}

/** Apakah NIP ini pegawai Satker Luar (sisa cuti dikelola satker asalnya, bukan SICUPAL). */
function nip_satker_luar($nip)
{
    $p = ambil_pegawai_by_nip($nip);
    return $p && isset($p['is_satker_luar']) && (int) $p['is_satker_luar'] === 1;
}

/**
 * Sisa cuti yang DIKELOLA SENDIRI oleh pegawai Satker Luar (sistem tidak
 * menghitung/memotong). Tidak membuat baris otomatis.
 * Mengembalikan array('tahun' => array(thn => int|null), 'sakit' => int|null, 'ada' => bool).
 */
function sisa_cuti_manual_satker($nip)
{
    $db = get_db();
    $tahunIni = (int) date('Y');
    $hasil = array('tahun' => array(), 'sakit' => null, 'ada' => false);
    $stmt = $db->prepare('SELECT sisa FROM sisa_cuti_tahun WHERE nip = :nip AND tahun = :t LIMIT 1');
    for ($t = $tahunIni - 2; $t <= $tahunIni; $t++) {
        $stmt->execute(array(':nip' => $nip, ':t' => $t));
        $r = $stmt->fetch();
        $hasil['tahun'][$t] = $r ? (int) $r['sisa'] : null;
        if ($r) { $hasil['ada'] = true; }
    }
    $stmtS = $db->prepare('SELECT sisa_cuti_sakit FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmtS->execute(array(':nip' => $nip));
    $rs = $stmtS->fetch();
    if ($rs) { $hasil['sakit'] = (int) $rs['sisa_cuti_sakit']; $hasil['ada'] = true; }
    return $hasil;
}

/** Teks jabatan untuk kotak tanda tangan formulir: "Kepala Subbagian, Subbagian Tata Usaha dan Rumah Tangga" -> "Kepala Subbagian Tata Usaha dan Rumah Tangga". */
function jabatan_untuk_ttd($jabatan)
{
    $j = trim((string) $jabatan);
    if ($j === '') {
        return '-';
    }
    if (preg_match('/^(Kepala\s+Sub\s*bagian)\s*,\s*Sub\s*bagian\s+(.+)$/i', $j, $m)) {
        return trim($m[1]) . ' ' . trim($m[2]);
    }
    return trim(preg_replace('/\s*,\s*/', ' ', $j));
}

/** Baris pegawai yang menjadi atasan perbantuan dari NIP ini (atau null). */
function ambil_atasan_perbantuan($nipPegawai)
{
    $p = ambil_pegawai_by_nip($nipPegawai);
    if (!$p || empty($p['atasan_perbantuan_id'])) {
        return null;
    }
    $stmt = get_db()->prepare('SELECT * FROM pegawai WHERE id = :id AND status_aktif = 1 LIMIT 1');
    $stmt->execute(array(':id' => (int) $p['atasan_perbantuan_id']));
    $row = $stmt->fetch();
    return $row ? $row : null;
}

function is_satker_luar()
{
    $user = current_user();
    return $user && !empty($user['is_satker_luar']);
}

// =====================================================================
// MASTER JABATAN & UNIT KERJA (dropdown)
// =====================================================================

function daftar_master_jabatan()
{
    try {
        return get_db()->query('SELECT id, nama, urutan FROM master_jabatan ORDER BY urutan ASC, nama ASC')->fetchAll();
    } catch (PDOException $e) {
        return array();
    }
}

function daftar_master_unit_kerja()
{
    try {
        return get_db()->query('SELECT id, nama, urutan FROM master_unit_kerja ORDER BY urutan ASC, nama ASC')->fetchAll();
    } catch (PDOException $e) {
        return array();
    }
}

/** Pastikan sebuah jabatan/unit kerja ada di master (dipakai saat pilih "Lainnya"). */
function master_tambah_kalau_belum($tabel, $nama)
{
    $nama = trim($nama);
    if ($nama === '' || !in_array($tabel, array('master_jabatan', 'master_unit_kerja'), true)) {
        return;
    }
    $urutan = $tabel === 'master_jabatan' ? urutan_jabatan_default($nama) : 50;
    $stmt = get_db()->prepare("INSERT IGNORE INTO `$tabel` (nama, urutan) VALUES (:nama, :urutan)");
    $stmt->execute(array(':nama' => $nama, ':urutan' => $urutan));
}

/**
 * <select> dengan opsi dari master + opsi "Lainnya (ketik baru)". Nilai
 * saat ini yang belum ada di master tetap ditampilkan & terpilih supaya
 * data lama tidak hilang ketika form disimpan.
 */
function select_master_html($name, $daftar, $nilaiSaatIni, $wajib = false, $labelKosong = '-- Pilih --')
{
    $id = 'pilih_' . preg_replace('/[^a-z0-9_]/i', '', $name);
    $nilaiSaatIni = trim((string) $nilaiSaatIni);
    $ada = false;
    $opsi = '';
    foreach ($daftar as $d) {
        $pilih = (strcasecmp(trim($d['nama']), $nilaiSaatIni) === 0);
        if ($pilih) {
            $ada = true;
        }
        $opsi .= '<option value="' . e($d['nama']) . '"' . ($pilih ? ' selected' : '') . '>' . e($d['nama']) . '</option>';
    }
    if (!$ada && $nilaiSaatIni !== '') {
        $opsi = '<option value="' . e($nilaiSaatIni) . '" selected>' . e($nilaiSaatIni) . ' (data lama)</option>' . $opsi;
    }
    $html = '<select name="' . e($name) . '" id="' . e($id) . '"' . ($wajib ? ' required' : '')
        . ' onchange="var b=document.getElementById(\'' . e($id) . '_baru\'); b.style.display=(this.value===\'__baru__\')?\'block\':\'none\'; b.required=(this.value===\'__baru__\');">'
        . '<option value="">' . e($labelKosong) . '</option>' . $opsi
        . '<option value="__baru__">+ Lainnya (ketik baru)...</option></select>'
        . '<input type="text" name="' . e($name) . '_baru" id="' . e($id) . '_baru" placeholder="Ketik nama baru" style="display:none; margin-top:6px;">';
    return $html;
}

/** Ambil nilai dari select_master_html() yang dikirim lewat POST. */
function ambil_nilai_master_post($name, $tabelMaster)
{
    $nilai = isset($_POST[$name]) ? trim($_POST[$name]) : '';
    if ($nilai === '__baru__') {
        $nilai = isset($_POST[$name . '_baru']) ? trim($_POST[$name . '_baru']) : '';
        if ($nilai !== '') {
            master_tambah_kalau_belum($tabelMaster, $nilai);
        }
    }
    return $nilai;
}

// =====================================================================
// TANGGAL KETIK MANUAL (poin 15): dd/mm/yyyy -> yyyy-mm-dd
// =====================================================================

/** Terima "05/08/2026", "5-8-2026", "05.08.2026" atau "2026-08-05". null kalau tidak valid. */
function tanggal_manual_ke_sql($teks)
{
    $teks = trim((string) $teks);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $teks, $m)) {
        $th = (int) $m[1]; $bl = (int) $m[2]; $hr = (int) $m[3];
    } elseif (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $teks, $m)) {
        $hr = (int) $m[1]; $bl = (int) $m[2]; $th = (int) $m[3];
    } else {
        return null;
    }
    if (!checkdate($bl, $hr, $th) || $th < 1990 || $th > 2100) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $th, $bl, $hr);
}

// =====================================================================
// HARI LIBUR (Sabtu/Minggu otomatis + tanggal merah di tabel hari_libur)
// =====================================================================

/**
 * Daftar hari libur BAWAAN untuk satu tahun: array(array(tanggal, keterangan, jenis)).
 * - 2026 & 2027: sesuai SKB 3 Menteri (libur nasional + cuti bersama).
 * - Tahun lain: hanya yang tanggalnya tetap (1 Jan, 1 Mei, 1 Jun, 17 Agu, 25 Des);
 *   libur keagamaan yang bergeser tiap tahun harus ditambah manual
 *   (Kelola Hari Libur) setelah SKB 3 Menteri tahun itu terbit.
 * Mengembalikan array('daftar' => array, 'lengkap' => bool).
 */
function libur_bawaan_tahun($tahun)
{
    $tahun = (int) $tahun;
    $skb = array(
        2026 => array(
            array('2026-01-01', 'Tahun Baru Masehi', 'Libur Nasional'),
            array('2026-01-16', 'Isra Mikraj Nabi Muhammad SAW', 'Libur Nasional'),
            array('2026-02-16', 'Cuti Bersama Tahun Baru Imlek', 'Cuti Bersama'),
            array('2026-02-17', 'Tahun Baru Imlek 2577 Kongzili', 'Libur Nasional'),
            array('2026-03-18', 'Cuti Bersama Hari Suci Nyepi', 'Cuti Bersama'),
            array('2026-03-19', 'Hari Suci Nyepi (Tahun Baru Saka 1948)', 'Libur Nasional'),
            array('2026-03-20', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2026-03-21', 'Idulfitri 1447 Hijriah (hari pertama)', 'Libur Nasional'),
            array('2026-03-22', 'Idulfitri 1447 Hijriah (hari kedua)', 'Libur Nasional'),
            array('2026-03-23', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2026-03-24', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2026-04-03', 'Wafat Yesus Kristus', 'Libur Nasional'),
            array('2026-04-05', 'Hari Kebangkitan Yesus Kristus (Paskah)', 'Libur Nasional'),
            array('2026-05-01', 'Hari Buruh Internasional', 'Libur Nasional'),
            array('2026-05-14', 'Kenaikan Yesus Kristus', 'Libur Nasional'),
            array('2026-05-15', 'Cuti Bersama Kenaikan Yesus Kristus', 'Cuti Bersama'),
            array('2026-05-27', 'Iduladha 1447 Hijriah', 'Libur Nasional'),
            array('2026-05-28', 'Cuti Bersama Iduladha', 'Cuti Bersama'),
            array('2026-05-31', 'Hari Raya Waisak 2570 BE', 'Libur Nasional'),
            array('2026-06-01', 'Hari Lahir Pancasila', 'Libur Nasional'),
            array('2026-06-16', 'Tahun Baru Islam 1448 Hijriah', 'Libur Nasional'),
            array('2026-08-17', 'Proklamasi Kemerdekaan RI', 'Libur Nasional'),
            array('2026-08-25', 'Maulid Nabi Muhammad SAW', 'Libur Nasional'),
            array('2026-12-24', 'Cuti Bersama Natal', 'Cuti Bersama'),
            array('2026-12-25', 'Kelahiran Yesus Kristus (Natal)', 'Libur Nasional'),
        ),
        2027 => array(
            array('2027-01-01', 'Tahun Baru Masehi', 'Libur Nasional'),
            array('2027-01-05', 'Isra Mikraj Nabi Muhammad SAW', 'Libur Nasional'),
            array('2027-02-05', 'Cuti Bersama Tahun Baru Imlek', 'Cuti Bersama'),
            array('2027-02-06', 'Tahun Baru Imlek 2578 Kongzili', 'Libur Nasional'),
            array('2027-03-08', 'Hari Suci Nyepi (Tahun Baru Saka 1949)', 'Libur Nasional'),
            array('2027-03-09', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2027-03-10', 'Idulfitri 1448 Hijriah (hari pertama)', 'Libur Nasional'),
            array('2027-03-11', 'Idulfitri 1448 Hijriah (hari kedua)', 'Libur Nasional'),
            array('2027-03-12', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2027-03-15', 'Cuti Bersama Idulfitri', 'Cuti Bersama'),
            array('2027-03-25', 'Cuti Bersama Wafat Yesus Kristus', 'Cuti Bersama'),
            array('2027-03-26', 'Wafat Yesus Kristus', 'Libur Nasional'),
            array('2027-03-28', 'Hari Kebangkitan Yesus Kristus (Paskah)', 'Libur Nasional'),
            array('2027-05-01', 'Hari Buruh Internasional', 'Libur Nasional'),
            array('2027-05-06', 'Kenaikan Yesus Kristus', 'Libur Nasional'),
            array('2027-05-17', 'Iduladha 1448 Hijriah', 'Libur Nasional'),
            array('2027-05-18', 'Cuti Bersama Iduladha', 'Cuti Bersama'),
            array('2027-05-19', 'Cuti Bersama Waisak', 'Cuti Bersama'),
            array('2027-05-20', 'Hari Raya Waisak 2571 BE', 'Libur Nasional'),
            array('2027-06-01', 'Hari Lahir Pancasila', 'Libur Nasional'),
            array('2027-06-06', 'Tahun Baru Islam 1449 Hijriah', 'Libur Nasional'),
            array('2027-08-15', 'Maulid Nabi Muhammad SAW', 'Libur Nasional'),
            array('2027-08-17', 'Proklamasi Kemerdekaan RI', 'Libur Nasional'),
            array('2027-12-24', 'Cuti Bersama Natal', 'Cuti Bersama'),
            array('2027-12-25', 'Kelahiran Yesus Kristus (Natal)', 'Libur Nasional'),
            array('2027-12-26', 'Isra Mikraj Nabi Muhammad SAW', 'Libur Nasional'),
        ),
    );
    if (isset($skb[$tahun])) {
        return array('daftar' => $skb[$tahun], 'lengkap' => true);
    }
    return array('daftar' => array(
        array($tahun . '-01-01', 'Tahun Baru Masehi', 'Libur Nasional'),
        array($tahun . '-05-01', 'Hari Buruh Internasional', 'Libur Nasional'),
        array($tahun . '-06-01', 'Hari Lahir Pancasila', 'Libur Nasional'),
        array($tahun . '-08-17', 'Proklamasi Kemerdekaan RI', 'Libur Nasional'),
        array($tahun . '-12-25', 'Kelahiran Yesus Kristus (Natal)', 'Libur Nasional'),
    ), 'lengkap' => false);
}

/** Isi hari libur bawaan satu tahun ke tabel (tidak menimpa yang sudah ada). Mengembalikan jumlah baris baru. */
function isi_libur_bawaan($tahun)
{
    $info = libur_bawaan_tahun($tahun);
    $stmt = get_db()->prepare('INSERT IGNORE INTO hari_libur (tanggal, keterangan, jenis, dibuat_pada) VALUES (:t, :k, :j, NOW())');
    $baru = 0;
    foreach ($info['daftar'] as $r) {
        $stmt->execute(array(':t' => $r[0], ':k' => $r[1], ':j' => $r[2]));
        $baru += $stmt->rowCount();
    }
    return $baru;
}

/** Hari libur (tabel) dalam rentang tanggal: array('YYYY-MM-DD' => keterangan). */
function libur_dalam_rentang($mulai, $selesai)
{
    static $cache = array();
    $kunci = $mulai . '|' . $selesai;
    if (isset($cache[$kunci])) {
        return $cache[$kunci];
    }
    $hasil = array();
    try {
        $stmt = get_db()->prepare('SELECT tanggal, keterangan FROM hari_libur WHERE tanggal BETWEEN :a AND :b');
        $stmt->execute(array(':a' => $mulai, ':b' => $selesai));
        foreach ($stmt->fetchAll() as $r) {
            $hasil[$r['tanggal']] = $r['keterangan'];
        }
    } catch (PDOException $e) {
        error_log('SICUPAL libur_dalam_rentang: ' . $e->getMessage());
    }
    return $cache[$kunci] = $hasil;
}

/** Jumlah HARI KERJA (bukan Sabtu/Minggu/hari libur) dalam rentang, inklusif. */
function hitung_hari_kerja($mulai, $selesai)
{
    $ts1 = strtotime($mulai);
    $ts2 = strtotime($selesai);
    if ($ts1 === false || $ts2 === false || $ts2 < $ts1) {
        return 0;
    }
    $libur = libur_dalam_rentang(date('Y-m-d', $ts1), date('Y-m-d', $ts2));
    $n = 0;
    for ($t = $ts1; $t <= $ts2; $t = strtotime('+1 day', $t)) {
        $hariKe = (int) date('N', $t); // 6 = Sabtu, 7 = Minggu
        if ($hariKe >= 6 || isset($libur[date('Y-m-d', $t)])) {
            continue;
        }
        $n++;
    }
    return $n;
}

/** Jenis cuti yang dihitung per hari kalender (rentang bulan), bukan hari kerja.
 *  'CLTN' tetap di sini hanya agar data lama (sebelum v2.18) terhitung benar. */
function jenis_cuti_hari_kalender($jenis)
{
    return in_array($jenis, array('Melahirkan', 'Besar', 'CLTN'), true);
}

/** Daftar tanggal libur (dari hari ini -1 tahun s/d +2 tahun) untuk dipakai JavaScript di form. */
function libur_untuk_js()
{
    $hasil = array();
    try {
        $stmt = get_db()->prepare('SELECT tanggal FROM hari_libur WHERE tanggal BETWEEN :a AND :b ORDER BY tanggal');
        $stmt->execute(array(':a' => date('Y-m-d', strtotime('-1 year')), ':b' => date('Y-m-d', strtotime('+2 years'))));
        foreach ($stmt->fetchAll() as $r) {
            $hasil[] = $r['tanggal'];
        }
    } catch (PDOException $e) {
        error_log('SICUPAL libur_untuk_js: ' . $e->getMessage());
    }
    return $hasil;
}

/**
 * Teks watermark pengembang (2 baris) dalam HTML.
 * Gaya (termasuk UKURAN FONT) ditulis inline di sini supaya tetap berlaku
 * walaupun style.css di browser masih versi lama (cache).
 * Ubah angka font-size di bawah untuk mengatur ukuran:
 *   'sidebar-watermark' = sidebar, 'footer-watermark' = footer beranda.
 */
function watermark_html($kelas = 'sicupal-watermark')
{
    $gaya = array(
        'sidebar-watermark' => array(
            'wrap' => 'padding:10px 16px 14px 16px; margin-top:6px; border-top:1px solid rgba(255,255,255,0.10); text-align:center; font-size:9.5px; line-height:1.4; color:#8fa6d1; font-weight:400;',
            'baris2' => 'display:block; margin-top:3px; color:#b9cdf2;',
        ),
        'footer-watermark' => array(
            'wrap' => 'margin-top:28px; padding:14px 12px 4px 12px; border-top:1px solid #dde5f0; text-align:center; font-size:11px; line-height:1.5; color:#5b6b85;',
            'baris2' => 'display:block; font-weight:600; color:#0d2757;',
        ),
    );
    // Kelas apa pun selain footer memakai gaya kecil ala sidebar (supaya tidak pernah tampil sebesar teks biasa)
    $g = ($kelas === 'footer-watermark') ? $gaya['footer-watermark'] : $gaya['sidebar-watermark'];
    return '<div class="' . e($kelas) . '" style="' . $g['wrap'] . '"><span style="display:block;">' . e(APP_PENGEMBANG_BARIS1) . '</span><span style="' . $g['baris2'] . '">' . e(APP_PENGEMBANG_BARIS2) . '</span></div>';
}

/** Peta hari libur untuk kalender: array('YYYY-MM-DD' => keterangan), -1 s/d +2 tahun dari sekarang. */
function libur_kalender_js()
{
    if (!function_exists('get_db')) {
        return new stdClass();
    }
    try {
        $hasil = libur_dalam_rentang(date('Y-m-d', strtotime('-1 year')), date('Y-m-d', strtotime('+2 years')));
        if (empty($hasil)) {
            // Tabel hari_libur masih kosong (mis. database baru diimpor): isi data bawaan sekali
            $jml = (int) get_db()->query('SELECT COUNT(*) FROM hari_libur')->fetchColumn();
            if ($jml === 0) {
                foreach (array((int) date('Y'), (int) date('Y') + 1) as $thn) {
                    isi_libur_bawaan($thn);
                }
                $stmt = get_db()->prepare('SELECT tanggal, keterangan FROM hari_libur WHERE tanggal BETWEEN :a AND :b');
                $stmt->execute(array(':a' => date('Y-m-d', strtotime('-1 year')), ':b' => date('Y-m-d', strtotime('+2 years'))));
                $hasil = array();
                foreach ($stmt->fetchAll() as $r) {
                    $hasil[$r['tanggal']] = $r['keterangan'];
                }
            }
        }
    } catch (Exception $e) {
        $hasil = array();
    }
    return empty($hasil) ? new stdClass() : $hasil;
}

/** URL aset + ?v=waktu-ubah-file, supaya browser selalu memuat versi terbaru setelah file diganti. */
function aset_url($path)
{
    $file = dirname(dirname(__FILE__)) . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : APP_VERSION;
    return BASE_URL . '/' . ltrim($path, '/') . '?v=' . $v;
}

// =====================================================================
// ATURAN CUTI SESUAI REGULASI (v2.10)
// PNS : PP 11/2017 jo. PP 17/2020, SE Sekma No. 13 Tahun 2019
// PPPK: PP 49/2018, Kep. Sekma No. 212/SEK/SK.KP5.3/II/2024
// =====================================================================

/** Batas hitungan cuti sakit tanpa pengaruh tunjangan kinerja. */
define('SICUPAL_BATAS_HITUNG_SAKIT', 14);

/** Total hari cuti sakit (diajukan/diproses/disetujui) seorang pegawai pada 1 tahun kalender. */
function total_hari_sakit_tahun($nip, $tahun, $kecualiIdCuti = 0)
{
    $stmt = get_db()->prepare("SELECT COALESCE(SUM(lama_cuti_hari), 0) AS jml FROM ajukan_cuti
        WHERE nip_pegawai = :nip AND jenis_cuti = 'Sakit' AND YEAR(tanggal_mulai) = :th AND id_cuti <> :id
          AND status_persetujuan NOT IN ('Ditolak Atasan', 'Ditolak Verifikasi', 'Tidak Disetujui', 'Dibatalkan', 'Perubahan', 'Dikembalikan', 'Ditangguhkan')");
    $stmt->execute(array(':nip' => $nip, ':th' => (int) $tahun, ':id' => (int) $kecualiIdCuti));
    $jml = (int) $stmt->fetchColumn();
    $stmt->closeCursor();
    return $jml;
}

/**
 * Berapa hari dari 1 pengajuan cuti sakit yang MELEBIHI sisa hitungan 14 hari
 * (berpengaruh pada tunjangan kinerja). Untuk cuti yang sudah dipotong dipakai
 * angka sebenarnya; yang belum, diperkirakan dari sisa cuti sakit saat ini.
 */
function hari_sakit_melebihi($cuti)
{
    if (!isset($cuti['jenis_cuti']) || $cuti['jenis_cuti'] !== 'Sakit') {
        return 0;
    }
    $lama = (int) $cuti['lama_cuti_hari'];
    if (!empty($cuti['sudah_dipotong']) && (int) $cuti['sudah_dipotong'] === 1) {
        return max(0, $lama - (int) $cuti['potongan_sakit']);
    }
    if (in_array($cuti['status_persetujuan'], array('Ditolak Atasan', 'Ditolak Verifikasi', 'Tidak Disetujui', 'Dibatalkan', 'Ditangguhkan'), true)) {
        return 0;
    }
    $stmt = get_db()->prepare('SELECT sisa_cuti_sakit FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmt->execute(array(':nip' => $cuti['nip_pegawai']));
    $sisa = $stmt->fetchColumn();
    $stmt->closeCursor();
    return max(0, $lama - max(0, (int) $sisa));
}

/** Tanggal terakhir yang diizinkan: $mulai + N bulan/tahun - 1 hari. */
function batas_tanggal_cuti($mulai, $tambah)
{
    return date('Y-m-d', strtotime($mulai . ' ' . $tambah . ' -1 day'));
}

/**
 * Cek aturan per jenis cuti. Return array(
 *   'error'      => '' atau pesan (pengajuan DITOLAK),
 *   'peringatan' => array pesan (pengajuan tetap diteruskan, diputuskan pejabat)
 * ).
 */
function cek_aturan_cuti($nip, $jenis, $mulai, $selesai, $durasi, $isPppk, $kecualiIdCuti = 0)
{
    $hasil = array('error' => '', 'peringatan' => array());
    $pegawai = ambil_pegawai_by_nip($nip);
    $mk = masa_kerja_info($pegawai ? $pegawai : $nip);
    $masaKerja = $mk['tahun']; // null = belum bisa dihitung

    switch ($jenis) {
        case 'Tahunan':
            if ($masaKerja !== null && $masaKerja < 1) {
                $hasil['peringatan'][] = $isPppk
                    ? 'Masa kerja Anda kurang dari 1 tahun. Menurut Kep. Sekma 212/2024, PPPK dengan masa kerja kurang dari 1 tahun hanya dapat cuti tahunan paling lama 6 hari kerja untuk alasan tertentu (keluarga sakit keras/meninggal, perkawinan pertama). Pengajuan tetap diteruskan untuk diputuskan pejabat.'
                    : 'Masa kerja Anda kurang dari 1 tahun. Menurut PP 11/2017, hak cuti tahunan berlaku setelah bekerja paling singkat 1 tahun secara terus-menerus. Pengajuan tetap diteruskan untuk diputuskan pejabat.';
            }
            break;

        case 'Sakit':
            if (!$isPppk && $selesai > batas_tanggal_cuti($mulai, '+18 months')) {
                $hasil['error'] = 'Cuti sakit paling lama 1 tahun dan dapat ditambah paling lama 6 bulan (PP 11/2017). Tanggal selesai paling lambat '
                    . format_tanggal_indo(batas_tanggal_cuti($mulai, '+18 months')) . '.';
                break;
            }
            if ($durasi > SICUPAL_BATAS_HITUNG_SAKIT) {
                $hasil['peringatan'][] = 'Cuti sakit lebih dari 14 hari wajib melampirkan surat keterangan dokter pemerintah'
                    . ($isPppk ? ' (dokter PNS atau dokter di unit pelayanan kesehatan pemerintah).' : '.');
            }
            if ($isPppk) {
                $kumulatif = total_hari_sakit_tahun($nip, (int) substr($mulai, 0, 4), $kecualiIdCuti) + $durasi;
                if ($kumulatif > 30) {
                    $hasil['peringatan'][] = 'Total cuti sakit Anda tahun ini menjadi ' . $kumulatif . ' hari. Untuk PPPK, cuti sakit lebih dari 14 hari paling lama 1 bulan / 30 hari kerja kumulatif, 1 kali dalam 1 tahun masa perjanjian kerja (Kep. Sekma 212/2024); kesempatan tambahan hanya bila belum pulih.';
                }
            }
            $cek = apply_cuti_deduction($nip, 'Sakit', $durasi, false);
            if (!empty($cek['lebih_sakit'])) {
                $hasil['peringatan'][] = 'Sisa hitungan cuti sakit Anda ' . (int) $cek['sisa_sakit'] . ' hari, sehingga ' . (int) $cek['lebih_sakit']
                    . ' hari dari cuti ini melebihi batas hitungan 14 hari. Cuti sakit tetap boleh diambil, tetapi kelebihan hari tersebut berpengaruh pada tunjangan kinerja.';
            }
            break;

        case 'Alasan Penting':
            if ($selesai > batas_tanggal_cuti($mulai, '+1 month')) {
                $hasil['error'] = 'Cuti karena alasan penting paling lama 1 bulan (PP 11/2017 Pasal 330). Tanggal selesai paling lambat '
                    . format_tanggal_indo(batas_tanggal_cuti($mulai, '+1 month')) . '.';
            }
            break;

        case 'Besar':
            if ($selesai > batas_tanggal_cuti($mulai, '+3 months')) {
                $hasil['error'] = 'Cuti besar paling lama 3 bulan (PP 11/2017). Tanggal selesai paling lambat '
                    . format_tanggal_indo(batas_tanggal_cuti($mulai, '+3 months')) . '.';
                break;
            }
            $hasil['peringatan'][] = 'PNS yang menggunakan cuti besar tidak berhak atas cuti tahunan dalam tahun yang bersangkutan (PP 11/2017).';
            break;

        // v2.18: aturan CLTN dihapus (CLTN tidak lagi bisa diajukan)
    }
    return $hasil;
}

/** Catatan kecil di samping jenis cuti bila cuti sakit melebihi hitungan 14 hari. */
function catatan_sakit_html($cuti)
{
    $lebih = hari_sakit_melebihi($cuti);
    if ($lebih <= 0) {
        return '';
    }
    return '<br><span style="display:inline-block; margin-top:4px; font-size:12.5px; color:#b45309; background:#fff7e6; border-radius:6px; padding:2px 8px;">'
        . (int) $lebih . ' hari melebihi hitungan 14 hari cuti sakit (berpengaruh pada tunjangan kinerja)</span>';
}

/**
 * Daftar pegawai untuk modul Sisa Cuti (Kelola, template, import, Export Excel
 * & PDF) -- SATU sumber supaya semua tampilan sama: hanya pegawai AKTIF dan
 * bukan Satker Luar, urut sesuai urutan jabatan lalu nama.
 */
function daftar_pegawai_sisa_cuti()
{
    return get_db()->query('SELECT p.nip, p.nama, p.gelar_depan, p.gelar_belakang, p.jabatan, p.status_kepegawaian,
            COALESCE(mj.urutan, 50) AS urutan_jabatan
        FROM pegawai p LEFT JOIN master_jabatan mj ON mj.nama = TRIM(p.jabatan)
        WHERE p.status_aktif = 1 AND p.is_satker_luar = 0
        ORDER BY urutan_jabatan ASC, p.nama ASC')->fetchAll();
}

// =====================================================================
// UKURAN GAMBAR TANDA TANGAN (v2.10)
// Di Formulir Cuti PDF, tanda tangan dipasang di kotak 28 x 9,5 mm
// (perbandingan +/- 3 : 1). Gambar diperkecil/diperbesar mengikuti kotak
// itu TANPA merusak proporsi (lihat gambar_ttd() di cetak_formulir_core.php).
// =====================================================================
define('SICUPAL_TTD_KOTAK_MM', '28 x 9,5 mm');
define('SICUPAL_TTD_SARAN_PX', '600 x 200 px');
define('SICUPAL_TTD_MIN_PX', '330 x 110 px');

/** Teks panduan ukuran tanda tangan untuk ditampilkan di form unggah. */
function panduan_ukuran_ttd_html()
{
    return '<div style="font-size:12.5px; color:var(--abu-teks); background:var(--bg-app, #f4f6fa); border-radius:8px; padding:8px 12px; margin:-4px 0 14px 0; line-height:1.6;">'
        . '<strong style="color:var(--navy);">Ukuran gambar yang disarankan:</strong> ' . SICUPAL_TTD_SARAN_PX
        . ' (perbandingan lebar : tinggi = 3 : 1), minimal ' . SICUPAL_TTD_MIN_PX . '. '
        . 'Di formulir PDF tanda tangan dicetak di kotak <strong>' . SICUPAL_TTD_KOTAK_MM . '</strong> '
        . '(600 x 200 px setara &plusmn;540 dpi, cukup tajam saat dicetak).<br>'
        . 'Format PNG berlatar transparan atau JPG berlatar putih, maksimal 2 MB. Potong gambar <strong>rapat ke coretan tanda tangan</strong> '
        . '(tanpa ruang kosong lebar di sekelilingnya) supaya tanda tangan tidak tampak kecil di PDF.'
        . '</div>';
}

// =====================================================================
// WAJIB TANDA TANGAN (v2.11)
// Tanda tangan dari Profil dibubuhkan ke Formulir Cuti PDF. Tanpa tanda
// tangan, pegawai BELUM BISA mengajukan cuti dan pejabat/PLH BELUM BISA
// menyetujui cuti (tombol Setujui nonaktif + ditolak di server).
// =====================================================================

/** Apakah pegawai sudah mengunggah tanda tangan (file benar-benar ada). */
function punya_tanda_tangan($nip)
{
    // v2.21: seluruh tanda tangan di formulir kini berbentuk QR, jadi gambar tanda tangan
    // TIDAK lagi diwajibkan (mengajukan, menyetujui, maupun sebagai PLH tidak diblokir).
    return true;

    static $cache = array();
    if (isset($cache[$nip])) {
        return $cache[$nip];
    }
    $stmt = get_db()->prepare('SELECT tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmt->execute(array(':nip' => $nip));
    $f = $stmt->fetchColumn();
    $stmt->closeCursor();
    $cache[$nip] = ($f && is_readable(UPLOAD_TTD_PATH . '/' . basename($f)));
    return $cache[$nip];
}

/** Pesan baku bila tanda tangan belum ada. $untuk: 'mengajukan' | 'menyetujui'. */
function pesan_wajib_ttd($untuk = 'mengajukan', $denganTautan = false)
{
    $menu = $denganTautan
        ? '<a href="' . e(BASE_URL) . '/pegawai/profil.php#tanda-tangan" style="font-weight:700;">Profil &rsaquo; Tanda Tangan</a>'
        : 'menu Profil > Tanda Tangan';
    return 'Tanda tangan Anda belum diunggah, sehingga Anda belum bisa ' . $untuk . ' cuti. '
        . 'Unggah dulu scan tanda tangan di ' . $menu . ' (tanda tangan ini dibubuhkan ke Formulir Cuti PDF).';
}

/** Tombol "Setujui" di halaman persetujuan: nonaktif bila pejabat belum punya tanda tangan. */
function tombol_setujui_html($nip, $label = 'Setujui', $atributTambahan = '')
{
    if (punya_tanda_tangan($nip)) {
        return '<button type="submit" name="keputusan" value="setuju" class="btn btn-success" ' . $atributTambahan . '>' . $label . '</button>';
    }
    return '<button type="button" class="btn btn-success" disabled title="Unggah tanda tangan dulu di Profil" style="opacity:.45; cursor:not-allowed;">' . $label . '</button>';
}

// =====================================================================
// v2.16: PENANGGUHAN CUTI OLEH KETUA (wajib unggah surat penangguhan)
// =====================================================================

/** Tombol "Tangguhkan" (membuka panel unggah surat penangguhan). */
function tombol_tangguhkan_html()
{
    return '<button type="button" class="btn btn-outline" style="border-color:#7c3aed; color:#6d28d9;" '
        . 'onclick="var p=document.getElementById(\'panel-tangguh\'); p.style.display = (p.style.display === \'none\' ? \'block\' : \'none\'); if (p.style.display === \'block\') { p.scrollIntoView({behavior:\'smooth\', block:\'center\'}); }">'
        . 'Tangguhkan</button>';
}

/**
 * Panel unggah surat penangguhan (tersembunyi sampai tombol Tangguhkan diklik).
 * Harus berada di dalam <form enctype="multipart/form-data"> yang juga memuat textarea name="catatan".
 */
function panel_penangguhan_html()
{
    $maks = (int) (SICUPAL_MAKS_DOKUMEN_MANUAL / 1024 / 1024);
    ob_start();
    ?>
    <div id="panel-tangguh" style="display:none; margin-top:14px; border:1px solid #c4b5fd; background:#f5f3ff; border-radius:12px; padding:14px 16px;">
        <strong style="color:#5b21b6;">Penangguhan Cuti</strong>
        <p style="font-size:13px; color:var(--abu-teks); margin:6px 0 10px;">
            Cuti ditangguhkan karena kepentingan dinas mendesak. Sisa cuti pegawai <strong>tidak dipotong</strong>.
            Isi alasan penangguhan pada kolom Catatan di atas, lalu unggah surat penangguhan yang sudah ditandatangani.
        </p>
        <div class="form-group" style="margin-bottom:10px;">
            <label>Surat Penangguhan Cuti <span style="color:var(--bahaya, #dc2626);">*</span> <span style="font-weight:400; color:var(--abu-teks);">(wajib, PDF/JPG/PNG, maks <?php echo $maks; ?> MB)</span></label>
            <input type="file" name="dokumen_penangguhan" accept=".pdf,.jpg,.jpeg,.png">
        </div>
        <button type="submit" name="keputusan" value="tangguhkan" class="btn" style="background:#6d28d9; color:#fff;" onclick="return sicupalCekTangguh(this);">Simpan Penangguhan</button>
    </div>
    <script>
    function sicupalCekTangguh(btn) {
        var f = btn.form;
        var berkas = f.querySelector('input[name="dokumen_penangguhan"]');
        var catatan = f.querySelector('textarea[name="catatan"]');
        if (!berkas || !berkas.files.length) { alert('Surat penangguhan wajib diunggah.'); return false; }
        if (berkas.files[0].size > <?php echo (int) SICUPAL_MAKS_DOKUMEN_MANUAL; ?>) { alert('Ukuran surat penangguhan maksimal <?php echo $maks; ?> MB.'); return false; }
        if (catatan && catatan.value.replace(/\s+/g, '') === '') { alert('Isi alasan penangguhan pada kolom Catatan.'); catatan.focus(); return false; }
        return confirm('Tangguhkan pengajuan cuti ini?');
    }
    </script>
    <?php
    return ob_get_clean();
}

// =====================================================================
// v2.16: REKAP PEGAWAI CUTI (dashboard Ketua & Petugas Verifikasi)
// =====================================================================

/** Jumlah pegawai aktif internal PTTUN (tanpa Satker Luar), dasar persentase. */
function jumlah_pegawai_aktif_internal()
{
    try {
        return (int) get_db()->query('SELECT COUNT(*) FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0')->fetchColumn();
    } catch (PDOException $e) {
        error_log('SICUPAL jumlah_pegawai_aktif_internal: ' . $e->getMessage());
        return 0;
    }
}

/** Cuti DISETUJUI pegawai internal yang beririsan dengan rentang tanggal (Y-m-d). */
function cuti_disetujui_rentang($awal, $akhir)
{
    try {
        $stmt = get_db()->prepare("SELECT a.id_cuti, a.nip_pegawai, p.nama, p.gelar_depan, p.gelar_belakang, p.jabatan,
                a.jenis_cuti, a.tanggal_mulai, a.tanggal_selesai
            FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
            WHERE a.status_persetujuan = 'Disetujui' AND p.is_satker_luar = 0
              AND a.tanggal_mulai <= :akhir AND a.tanggal_selesai >= :awal
            ORDER BY p.nama ASC");
        $stmt->execute(array(':awal' => $awal, ':akhir' => $akhir));
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('SICUPAL cuti_disetujui_rentang: ' . $e->getMessage());
        return array();
    }
}

/**
 * Rekap per hari dalam 1 bulan: hari kerja / libur, daftar pegawai yang cuti,
 * jumlah & persentase terhadap pegawai aktif.
 */
function rekap_cuti_bulan($tahun, $bulan)
{
    $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-t', strtotime($awal));
    $total = jumlah_pegawai_aktif_internal();
    $rows = cuti_disetujui_rentang($awal, $akhir);
    $libur = libur_dalam_rentang($awal, $akhir);
    $hari = array();
    $nipBulan = array();
    $maksPersen = 0;
    for ($t = strtotime($awal); $t <= strtotime($akhir); $t = strtotime('+1 day', $t)) {
        $tgl = date('Y-m-d', $t);
        $akhirPekan = (int) date('N', $t) >= 6;
        $isLibur = $akhirPekan || isset($libur[$tgl]);
        $daftar = array();
        if (!$isLibur) {
            $sudah = array();
            foreach ($rows as $r) {
                if ($r['tanggal_mulai'] <= $tgl && $r['tanggal_selesai'] >= $tgl && !isset($sudah[$r['nip_pegawai']])) {
                    $sudah[$r['nip_pegawai']] = true;
                    $nipBulan[$r['nip_pegawai']] = true;
                    $daftar[] = array(
                        'nama' => nama_dengan_gelar($r),
                        'jabatan' => (string) $r['jabatan'],
                        'jenis' => (string) $r['jenis_cuti'],
                        'mulai' => date('d/m/Y', strtotime($r['tanggal_mulai'])),
                        'selesai' => date('d/m/Y', strtotime($r['tanggal_selesai'])),
                    );
                }
            }
        }
        $persen = ($total > 0) ? round(count($daftar) * 100 / $total, 1) : 0;
        $maksPersen = max($maksPersen, $persen);
        $hari[$tgl] = array(
            'libur' => $isLibur,
            'ket' => isset($libur[$tgl]) ? (string) $libur[$tgl] : '',
            'jumlah' => count($daftar),
            'persen' => $persen,
            'pegawai' => $daftar,
        );
    }
    return array('awal' => $awal, 'akhir' => $akhir, 'total_pegawai' => $total, 'hari' => $hari,
        'jumlah_pegawai_bulan' => count($nipBulan), 'maks_persen' => $maksPersen);
}

/** Angka persen gaya Indonesia: 13,6 */
function persen_indo($angka)
{
    return str_replace('.', ',', (string) round($angka, 1));
}

/** Kartu "Rekap Pegawai Cuti": 3 angka ringkas + kalender bulanan (heatmap) + daftar nama per tanggal. */
function kartu_rekap_cuti_html()
{
    $namaBulan = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
    $hariIni = date('Y-m-d');
    $pilih = isset($_GET['bulan']) && preg_match('/^(\d{4})-(\d{2})$/', $_GET['bulan'], $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12
        ? array((int) $m[1], (int) $m[2]) : array((int) date('Y'), (int) date('n'));
    list($tahun, $bulan) = $pilih;
    $rekap = rekap_cuti_bulan($tahun, $bulan);
    $total = $rekap['total_pegawai'];

    // Angka ringkas selalu untuk HARI INI / BULAN INI (tidak ikut navigasi kalender)
    $rekapKini = ($tahun === (int) date('Y') && $bulan === (int) date('n')) ? $rekap : rekap_cuti_bulan((int) date('Y'), (int) date('n'));
    $cutiHariIni = array();
    foreach (cuti_disetujui_rentang($hariIni, $hariIni) as $r) {
        $cutiHariIni[$r['nip_pegawai']] = true;
    }
    $jmlHariIni = count($cutiHariIni);
    $besok = date('Y-m-d', strtotime('+1 day'));
    $sepekan = date('Y-m-d', strtotime('+7 day'));
    $akanCuti = array();
    foreach (cuti_disetujui_rentang($besok, $sepekan) as $r) {
        if ($r['tanggal_mulai'] >= $besok) {
            $akanCuti[$r['nip_pegawai']] = true;
        }
    }

    $prev = date('Y-m', strtotime(sprintf('%04d-%02d-01', $tahun, $bulan) . ' -1 month'));
    $next = date('Y-m', strtotime(sprintf('%04d-%02d-01', $tahun, $bulan) . ' +1 month'));
    $urlDasar = strtok($_SERVER['REQUEST_URI'], '?');
    $maks = $rekap['maks_persen'];
    $warna = function ($persen) use ($maks) {
        if ($persen <= 0 || $maks <= 0) { return array('#f3f7fd', '#94a3b8'); }
        $r = $persen / $maks;
        if ($r <= 0.25) { return array('#dbe8fa', '#1e3a8a'); }
        if ($r <= 0.5)  { return array('#c0d7f5', '#1e3a8a'); }
        if ($r <= 0.75) { return array('#9cc0ef', '#12306b'); }
        return array('#74a5e6', '#0b2552');
    };
    $dataJs = array();
    foreach ($rekap['hari'] as $tgl => $h) {
        $dataJs[$tgl] = array('p' => $h['pegawai'], 'l' => $h['libur'], 'k' => $h['ket']);
    }
    $tglAwalPilih = isset($rekap['hari'][$hariIni]) ? $hariIni : '';
    if ($tglAwalPilih === '') {
        foreach ($rekap['hari'] as $tgl => $h) { if ($h['jumlah'] > 0) { $tglAwalPilih = $tgl; break; } }
    }
    ob_start();
    ?>
    <div class="sicupal-card" id="rekap-cuti">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
            <h3 style="margin:0; color:var(--navy);"><?php echo icon('users'); ?> Rekap Pegawai Cuti</h3>
            <span style="font-size:12.5px; color:var(--abu-teks);">Dasar persentase: <?php echo $total; ?> pegawai aktif (tanpa Satker Luar), cuti berstatus Disetujui</span>
        </div>
        <div class="sicupal-card-grid" style="margin:14px 0 6px;">
            <div class="sicupal-card stat-card" style="margin:0;">
                <div class="icon-badge blue"><?php echo icon('users'); ?></div>
                <div><div class="stat-value"><?php echo $jmlHariIni; ?> <span style="font-size:14px; font-weight:600; color:var(--abu-teks);">orang</span></div>
                <div class="stat-label">Cuti hari ini &middot; <?php echo persen_indo($total > 0 ? $jmlHariIni * 100 / $total : 0); ?>% dari <?php echo $total; ?> pegawai</div></div>
            </div>
            <div class="sicupal-card stat-card" style="margin:0;">
                <div class="icon-badge purple"><?php echo icon('calendar'); ?></div>
                <div><div class="stat-value"><?php echo (int) $rekapKini['jumlah_pegawai_bulan']; ?> <span style="font-size:14px; font-weight:600; color:var(--abu-teks);">orang</span></div>
                <div class="stat-label">Cuti pada <?php echo $namaBulan[(int) date('n')] . ' ' . date('Y'); ?></div></div>
            </div>
            <div class="sicupal-card stat-card" style="margin:0;">
                <div class="icon-badge yellow"><?php echo icon('bell'); ?></div>
                <div><div class="stat-value"><?php echo count($akanCuti); ?> <span style="font-size:14px; font-weight:600; color:var(--abu-teks);">orang</span></div>
                <div class="stat-label">Mulai cuti dalam 7 hari ke depan</div></div>
            </div>
        </div>

        <div class="kal-cuti-nav">
            <a class="btn btn-outline" href="<?php echo e($urlDasar . '?bulan=' . $prev); ?>#rekap-cuti" title="Bulan sebelumnya">&lsaquo;</a>
            <strong><?php echo $namaBulan[$bulan] . ' ' . $tahun; ?></strong>
            <a class="btn btn-outline" href="<?php echo e($urlDasar . '?bulan=' . $next); ?>#rekap-cuti" title="Bulan berikutnya">&rsaquo;</a>
            <?php if ($tahun !== (int) date('Y') || $bulan !== (int) date('n')): ?>
                <a href="<?php echo e($urlDasar); ?>#rekap-cuti" style="font-size:12.5px;">Bulan ini</a>
            <?php endif; ?>
        </div>
        <div class="kal-cuti">
            <?php foreach (array('Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min') as $nh): ?><div class="kal-cuti-hd"><?php echo $nh; ?></div><?php endforeach; ?>
            <?php $kosong = (int) date('N', strtotime($rekap['awal'])) - 1; for ($i = 0; $i < $kosong; $i++): ?><div></div><?php endfor; ?>
            <?php foreach ($rekap['hari'] as $tgl => $h):
                $nTgl = (int) substr($tgl, 8, 2);
                if ($h['libur']) {
                    $ket = $h['ket'];
                    ?><div class="kal-cuti-sel libur<?php echo $tgl === $hariIni ? ' kini' : ''; ?>" data-tgl="<?php echo $tgl; ?>" title="<?php echo e($h['ket'] !== '' ? $h['ket'] : 'Akhir pekan'); ?>"><span class="n"><?php echo $nTgl; ?></span><?php if ($ket !== ''): ?><span class="p"><?php echo e($ket); ?></span><?php endif; ?></div><?php
                } else {
                    $w = $warna($h['persen']);
                    ?><div class="kal-cuti-sel<?php echo $tgl === $hariIni ? ' kini' : ''; ?>" data-tgl="<?php echo $tgl; ?>" style="background:<?php echo $w[0]; ?>; color:<?php echo $w[1]; ?>;" title="<?php echo $h['jumlah']; ?> pegawai cuti"><span class="n"><?php echo $nTgl; ?></span><span class="p"><?php echo persen_indo($h['persen']); ?>%</span><span class="j"><?php echo $h['jumlah']; ?> org</span></div><?php
                }
            endforeach; ?>
        </div>
        <div class="kal-cuti-leg">
            <span>0%</span><i style="background:#f3f7fd"></i><i style="background:#dbe8fa"></i><i style="background:#c0d7f5"></i><i style="background:#9cc0ef"></i><i style="background:#74a5e6"></i><span><?php echo persen_indo($maks); ?>%</span>
            <span style="margin-left:10px;">Abu-abu: akhir pekan / libur &middot; Klik tanggal untuk melihat nama pegawai</span>
        </div>
        <div id="kal-cuti-detail" class="kal-cuti-detail"></div>
    </div>
    <style>
    .kal-cuti-nav { display:flex; align-items:center; gap:10px; margin:12px 0 10px; }
    .kal-cuti-nav .btn { padding:4px 12px; font-size:16px; line-height:1.2; }
    .kal-cuti-nav strong { color:var(--navy); min-width:150px; text-align:center; }
    .kal-cuti { display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:6px; max-width:760px; }
    .kal-cuti-hd { text-align:center; font-size:12px; color:var(--abu-teks); padding:2px 0; }
    .kal-cuti-sel { border-radius:9px; min-height:58px; padding:6px 4px; text-align:center; cursor:pointer; display:flex; flex-direction:column; align-items:center; justify-content:center; border:2px solid transparent; transition:transform .08s; }
    .kal-cuti-sel:hover { transform:translateY(-1px); }
    .kal-cuti-sel .n { font-weight:700; font-size:14px; }
    .kal-cuti-sel .p { font-size:11.5px; max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .kal-cuti-sel .j { font-size:10.5px; opacity:.8; }
    .kal-cuti-sel.libur { background:#eef0f3; color:#9aa3af; cursor:default; }
    .kal-cuti-sel.kini { border-color:var(--navy); }
    .kal-cuti-sel.dipilih { box-shadow:0 0 0 2px #fff, 0 0 0 4px #2563eb; }
    .kal-cuti-leg { display:flex; align-items:center; gap:4px; flex-wrap:wrap; font-size:12px; color:var(--abu-teks); margin-top:10px; }
    .kal-cuti-leg i { display:inline-block; width:18px; height:12px; border-radius:3px; }
    .kal-cuti-detail { margin-top:14px; }
    @media (max-width:560px) { .kal-cuti-sel { min-height:48px; } .kal-cuti-sel .j { display:none; } }
    </style>
    <script>
    (function () {
        var data = <?php echo json_encode($dataJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        var wadah = document.getElementById('kal-cuti-detail');
        function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
        function tampil(tgl) {
            var h = data[tgl]; if (!h) { return; }
            var sel = document.querySelectorAll('.kal-cuti-sel');
            for (var i = 0; i < sel.length; i++) { sel[i].className = sel[i].className.replace(' dipilih', ''); if (sel[i].getAttribute('data-tgl') === tgl) { sel[i].className += ' dipilih'; } }
            var p = tgl.split('-'), dt = new Date(+p[0], +p[1] - 1, +p[2]);
            var judul = namaHari[dt.getDay()] + ', ' + p[2] + '/' + p[1] + '/' + p[0];
            var html = '<h4 style="margin:0 0 8px; color:var(--navy);">Pegawai cuti pada ' + esc(judul) + ' (' + h.p.length + ' orang)</h4>';
            if (h.l) { html += '<p style="color:var(--abu-teks); margin:0;">' + esc(h.k ? h.k : 'Akhir pekan') + ' (bukan hari kerja).</p>'; }
            else if (!h.p.length) { html += '<p style="color:var(--abu-teks); margin:0;">Tidak ada pegawai yang cuti.</p>'; }
            else {
                html += '<table class="sicupal-table"><thead><tr><th>Nama</th><th>Jabatan</th><th>Jenis</th><th>Dari</th><th>Sampai</th></tr></thead><tbody>';
                for (var j = 0; j < h.p.length; j++) { var r = h.p[j]; html += '<tr><td>' + esc(r.nama) + '</td><td>' + esc(r.jabatan) + '</td><td>' + esc(r.jenis) + '</td><td>' + esc(r.mulai) + '</td><td>' + esc(r.selesai) + '</td></tr>'; }
                html += '</tbody></table>';
            }
            wadah.innerHTML = html;
        }
        var sel = document.querySelectorAll('.kal-cuti-sel');
        for (var i = 0; i < sel.length; i++) { sel[i].onclick = function () { tampil(this.getAttribute('data-tgl')); }; }
        <?php if ($tglAwalPilih !== ''): ?>tampil(<?php echo json_encode($tglAwalPilih); ?>);<?php endif; ?>
    })();
    </script>
    <?php
    return ob_get_clean();
}

// =====================================================================
// v2.17: VERIFIKASI QR TANDA TANGAN DI DALAM SISTEM (ttd.php)
// QR di formulir berisi alamat ttd.php?k=<id><blok>.<kode>; kode = HMAC
// rahasia aplikasi sehingga tidak bisa ditebak/dipalsukan. Hasil pindai
// dibuka di SICUPAL dan selalu membaca data terbaru dari database.
// =====================================================================

/** Nama jenis surat (dipakai formulir & halaman verifikasi). */
function nama_jenis_surat_cuti($jenis, $isPppk)
{
    $nama = array(
        'Tahunan' => 'Cuti Tahunan',
        'Besar' => 'Cuti Besar',
        'Sakit' => 'Cuti Sakit',
        'Melahirkan' => 'Cuti Melahirkan',
        'Alasan Penting' => 'Cuti Karena Alasan Penting',
        'CLTN' => 'Cuti di Luar Tanggungan Negara',
    );
    $teks = isset($nama[$jenis]) ? $nama[$jenis] : 'Cuti ' . $jenis;
    return $teks . ($isPppk ? ' PPPK' : '');
}

/**
 * Status bagian VII (pertimbangan atasan). v2.16: bila atasan langsung = Ketua
 * (tahap Atasan dilewati, tanpa tanggal persetujuan atasan), mengikuti keputusan
 * Ketua; sebelum Ketua memutuskan dibiarkan kosong.
 */
function status_bagian_vii($cuti)
{
    $status = $cuti['status_approval_atasan'];
    $nipAtasan = trim((string) $cuti['nip_atasan_langsung']);
    if ($status === 'Disetujui' && empty($cuti['tanggal_approval_atasan']) && $nipAtasan !== '' && $nipAtasan === trim((string) $cuti['nip_ketua'])) {
        $status = in_array($cuti['status_approval_ketua'], array('Disetujui', 'Ditolak', 'Dikembalikan', 'Perubahan', 'Ditangguhkan'), true)
            ? $cuti['status_approval_ketua'] : '';
    }
    return $status;
}

/** Kunci rahasia QR (dibuat sekali, disimpan di tabel pengaturan). */
function qr_ttd_rahasia()
{
    static $rahasia = null;
    if ($rahasia !== null) {
        return $rahasia;
    }
    $rahasia = (string) pengaturan_get('qr_ttd_rahasia', '');
    if (strlen($rahasia) < 32) {
        $rahasia = token_acak(48);
        try {
            pengaturan_set('qr_ttd_rahasia', $rahasia);
        } catch (PDOException $e) {
            error_log('SICUPAL qr_ttd_rahasia: ' . $e->getMessage());
        }
    }
    return $rahasia;
}

/**
 * Kode verifikasi 8 karakter (huruf/angka, +/- 47 bit dari HMAC-SHA256) untuk
 * 1 kotak tanda tangan ($blok: m = Pemohon/VI, a = Atasan/VII, p = Pejabat/VIII). Dibuat pendek
 * supaya QR cukup versi 3 (modul lebih besar, lebih mudah dipindai HP).
 */
function kode_verifikasi_ttd($idCuti, $blok)
{
    $hex = substr(hash_hmac('sha256', (int) $idCuti . '|' . $blok, qr_ttd_rahasia()), 0, 12);
    $abjad = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    // 48 bit -> 8 digit basis 62 (dikerjakan per 24 bit supaya aman di PHP 32-bit)
    $hasil = '';
    foreach (array(substr($hex, 0, 6), substr($hex, 6, 6)) as $bagian) {
        $n = hexdec($bagian);
        for ($i = 0; $i < 4; $i++) {
            $hasil .= $abjad[$n % 62];
            $n = (int) floor($n / 62);
        }
    }
    return $hasil;
}

/** Alamat yang dimasukkan ke QR, mis. https://cuti.pttun-palembang.go.id/q/?51aX3k9Pq2W */
function url_verifikasi_ttd($idCuti, $blok)
{
    return rtrim(BASE_URL, '/') . '/q/?' . (int) $idCuti . $blok . kode_verifikasi_ttd($idCuti, $blok);
}

/** Uraikan & periksa kode dari QR. Kembali array('id' => int, 'blok' => 'm'|'a'|'p') atau null. */
function cek_kode_verifikasi_ttd($k)
{
    if (!is_string($k) || !preg_match('/^(\d{1,10})([amp])([0-9A-Za-z]{8})$/', trim($k), $m)) {
        return null;
    }
    $benar = kode_verifikasi_ttd((int) $m[1], $m[2]);
    // perbandingan waktu-tetap (hash_equals baru ada di PHP 5.6)
    $beda = 0;
    for ($i = 0; $i < 8; $i++) {
        $beda |= ord($benar[$i]) ^ ord($m[3][$i]);
    }
    return $beda === 0 ? array('id' => (int) $m[1], 'blok' => $m[2]) : null;
}


// =====================================================================
// v2.19: KUNCI DOKUMEN PDF CUTI
// Formulir PDF dulu dibuat ulang dari data terbaru setiap dibuka, sehingga
// isinya bisa berubah (nomor surat diedit, data pegawai/jabatan berubah,
// sisa cuti berubah, dll). Sekarang, begitu pengajuan sudah selesai
// diproses DAN sudah bernomor surat, PDF-nya disimpan sebagai berkas tetap
// (uploads/arsip_pdf/) lengkap dengan sidik jari SHA-256. Setelah itu yang
// ditampilkan selalu berkas tersimpan itu, dan nomor surat tidak bisa diubah.
// =====================================================================

/** Status pengajuan yang dokumennya dianggap sudah jadi (siap dikunci). */
function status_dokumen_dikunci()
{
    return array('Disetujui', 'Tidak Disetujui', 'Ditangguhkan', 'Perubahan', 'Selesai', 'Diteruskan ke Sekretaris MA');
}

/**
 * Apakah dokumen pengajuan ini sudah memenuhi syarat dikunci:
 * status sudah final + (internal PTTUN: nomor surat sudah terisi;
 * Satker Luar: nomor memang dikosongkan, jadi cukup status final).
 * Catat Cuti Manual tidak dikunci (memakai scan surat fisik).
 */
function dokumen_cuti_siap_dikunci($cuti)
{
    if (!is_array($cuti) || !isset($cuti['status_persetujuan'])) {
        return false;
    }
    if (!in_array($cuti['status_persetujuan'], status_dokumen_dikunci(), true)) {
        return false;
    }
    if (!empty($cuti['is_manual']) && (int) $cuti['is_manual'] === 1) {
        return false;
    }
    if (!empty($cuti['is_satker_luar']) && (int) $cuti['is_satker_luar'] === 1) {
        return true;
    }
    return trim((string) (isset($cuti['nomor_surat_manual']) ? $cuti['nomor_surat_manual'] : '')) !== '';
}

/** Dokumen terkunci = sudah punya PDF tersimpan, atau sudah memenuhi syarat dikunci. */
function dokumen_cuti_terkunci($cuti)
{
    if (is_array($cuti) && !empty($cuti['pdf_terkunci_path'])) {
        return true;
    }
    return dokumen_cuti_siap_dikunci($cuti);
}

function folder_pdf_terkunci()
{
    return UPLOAD_PATH . '/arsip_pdf';
}

/**
 * Simpan byte PDF sebagai berkas terkunci untuk pengajuan $idCuti. Hanya
 * berhasil kalau pengajuan itu belum punya PDF terkunci (aman kalau dua
 * orang membuka PDF bersamaan: yang kalah balapan membuang berkasnya).
 * Kembali true kalau berkas milik pemanggil yang tersimpan.
 */
function simpan_pdf_terkunci($idCuti, $isiPdf)
{
    $dir = folder_pdf_terkunci();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('SICUPAL: folder arsip_pdf tidak bisa dibuat: ' . $dir);
        return false;
    }
    $ht = $dir . '/.htaccess';
    if (!file_exists($ht)) {
        @file_put_contents($ht, "# Berkas PDF terkunci hanya boleh dibuka lewat cetak_formulir.php\nOrder allow,deny\nDeny from all\n");
    }

    $nama = 'cuti_' . (int) $idCuti . '_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 8) . '.pdf';
    $tujuan = $dir . '/' . $nama;
    $tmp = $tujuan . '.tmp';
    if (@file_put_contents($tmp, $isiPdf) === false || !@rename($tmp, $tujuan)) {
        @unlink($tmp);
        error_log('SICUPAL: gagal menulis PDF terkunci cuti #' . (int) $idCuti);
        return false;
    }
    @chmod($tujuan, 0644);

    $db = get_db();
    $stmt = $db->prepare('UPDATE ajukan_cuti SET pdf_terkunci_path = :p, pdf_terkunci_hash = :h, pdf_terkunci_pada = NOW()
        WHERE id_cuti = :id AND (pdf_terkunci_path IS NULL OR pdf_terkunci_path = \'\')');
    $stmt->execute(array(':p' => $nama, ':h' => hash('sha256', $isiPdf), ':id' => (int) $idCuti));
    if ($stmt->rowCount() < 1) {
        @unlink($tujuan); // sudah ada yang menyimpan lebih dulu
        return false;
    }
    return true;
}

/**
 * Tampilkan PDF terkunci milik pengajuan $idCuti apa adanya (tanpa dibuat
 * ulang). Berkas diperiksa dulu terhadap sidik jari SHA-256 yang tercatat;
 * kalau hilang atau tidak cocok, TIDAK dibuat ulang diam-diam -- ditolak
 * dengan pesan jelas. Kembali false kalau pengajuan ini belum punya PDF terkunci.
 */
function kirim_pdf_terkunci($idCuti, $namaTampil)
{
    $db = get_db();
    $stmt = $db->prepare('SELECT pdf_terkunci_path, pdf_terkunci_hash FROM ajukan_cuti WHERE id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idCuti));
    $row = $stmt->fetch();
    if (!$row || empty($row['pdf_terkunci_path'])) {
        return false;
    }
    $path = folder_pdf_terkunci() . '/' . basename($row['pdf_terkunci_path']);
    if (!is_file($path)) {
        error_log('SICUPAL: PDF terkunci hilang: ' . $path);
        flash_set('error', 'Berkas PDF terkunci untuk pengajuan ini tidak ditemukan di server. Hubungi Superadmin.');
        redirect('/pegawai/dashboard.php');
    }
    if (!empty($row['pdf_terkunci_hash']) && hash_file('sha256', $path) !== $row['pdf_terkunci_hash']) {
        error_log('SICUPAL: PDF terkunci TIDAK COCOK dengan sidik jari: ' . $path);
        flash_set('error', 'Berkas PDF terkunci gagal diverifikasi (isinya tidak sama dengan saat dikunci). Hubungi Superadmin.');
        redirect('/pegawai/dashboard.php');
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $namaTampil) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($path);
    exit;
}


// =====================================================================
// v2.20: KUNCI SAAT KEPUTUSAN FINAL, PLH KETUA OTOMATIS, VERIFIKASI SATKER LUAR
// =====================================================================

/** Apakah NIP ini Superadmin aktif (flag is_admin). */
function nip_adalah_superadmin($nip)
{
    $stmt = get_db()->prepare('SELECT COUNT(*) FROM pegawai WHERE nip = :nip AND is_admin = 1 AND status_aktif = 1');
    $stmt->execute(array(':nip' => $nip));
    $ada = (int) $stmt->fetchColumn() > 0;
    $stmt->closeCursor();
    return $ada;
}

/** NIP seluruh Superadmin aktif (penerima notifikasi verifikasi Satker Luar). */
function get_superadmin_nips()
{
    $rows = get_db()->query('SELECT nip FROM pegawai WHERE is_admin = 1 AND status_aktif = 1')->fetchAll();
    $hasil = array();
    foreach ($rows as $r) {
        $hasil[] = $r['nip'];
    }
    return $hasil;
}

/** NIP Ketua yang HARI INI sedang menjalani cuti yang sudah disetujui (termasuk yang dicatat manual). */
function ketua_sedang_cuti_hari_ini()
{
    $stmt = get_db()->query("SELECT DISTINCT p.nip FROM pegawai p
        JOIN ajukan_cuti a ON a.nip_pegawai = p.nip
        WHERE p.is_pejabat = 1 AND p.status_aktif = 1 AND p.is_satker_luar = 0
          AND LOWER(TRIM(p.jabatan)) LIKE 'ketua%'
          AND a.status_persetujuan = 'Disetujui'
          AND a.tanggal_mulai <= CURDATE() AND a.tanggal_selesai >= CURDATE()");
    $hasil = array();
    foreach ($stmt->fetchAll() as $r) {
        $hasil[] = $r['nip'];
    }
    return $hasil;
}

/**
 * PLH Ketua OTOMATIS: selama Ketua menjalani cuti yang sudah disetujui, Wakil
 * Ketua otomatis berwenang memutuskan pengajuan di tahap Ketua (tanpa perlu
 * Superadmin menunjuk PLH dulu). Kembali: NIP Ketua yang diwakili oleh $nipPlh.
 */
function ketua_diwakili_otomatis($nipPlh)
{
    $stmt = get_db()->prepare("SELECT COUNT(*) FROM pegawai WHERE nip = :nip AND status_aktif = 1
        AND is_satker_luar = 0 AND LOWER(TRIM(jabatan)) LIKE 'wakil ketua%'");
    $stmt->execute(array(':nip' => $nipPlh));
    $adalahWakil = (int) $stmt->fetchColumn() > 0;
    $stmt->closeCursor();
    return $adalahWakil ? ketua_sedang_cuti_hari_ini() : array();
}

/** Seluruh NIP yang saat ini berwenang sebagai PLH Ketua (penunjukan manual + otomatis Wakil Ketua). */
function daftar_nip_plh_ketua_aktif()
{
    $db = get_db();
    $hasil = array();
    $rows = $db->query("SELECT DISTINCT nip_plh FROM plh WHERE peran = 'ketua' AND aktif = 1
        AND tanggal_mulai <= CURDATE() AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())")->fetchAll();
    foreach ($rows as $r) {
        $hasil[] = $r['nip_plh'];
    }
    if (count(ketua_sedang_cuti_hari_ini()) > 0) {
        $rows = $db->query("SELECT nip FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0
            AND LOWER(TRIM(jabatan)) LIKE 'wakil ketua%'")->fetchAll();
        foreach ($rows as $r) {
            $hasil[] = $r['nip'];
        }
    }
    return array_values(array_unique($hasil));
}

/**
 * Bangun byte PDF formulir untuk pengajuan yang sudah final (tanpa mengirim ke browser).
 * Dipakai untuk mengunci dokumen TEPAT saat keputusan akhir / nomor surat disimpan.
 * core PDF mendeklarasikan class & fungsi, jadi hanya boleh dimuat sekali per request.
 */
function bangun_pdf_formulir_bytes($idCuti)
{
    static $sudahDimuat = false;
    if ($sudahDimuat) {
        return null;
    }
    $sudahDimuat = true;

    $db = get_db();
    $stmt = $db->prepare('SELECT a.*, p.nama AS nama_pegawai, p.jabatan, p.unit_kerja,
            p.gol_ruang, p.tanda_tangan AS ttd_pegawai, p.status_kepegawaian, p.no_telepon,
            p.gelar_depan, p.gelar_belakang, p.tmt_pengangkatan, p.tanggal_mulai_kerja, p.is_satker_luar, p.satker_nama, p.satker_kota
        FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai
        WHERE a.id_cuti = :id LIMIT 1');
    $stmt->execute(array(':id' => (int) $idCuti));
    $cuti = $stmt->fetch();
    if (!$cuti) {
        return null;
    }
    $stmtP = $db->prepare('SELECT nama, gelar_depan, gelar_belakang, jabatan, tanda_tangan FROM pegawai WHERE nip = :nip LIMIT 1');
    $stmtP->execute(array(':nip' => $cuti['nip_atasan_langsung']));
    $atasan = $stmtP->fetch();
    $stmtP->execute(array(':nip' => $cuti['nip_ketua']));
    $ketua = $stmtP->fetch();

    $sisaCuti = get_sisa_cuti($cuti['nip_pegawai']);
    $namaVerifikator = null;
    if (!empty($cuti['nip_verifikator'])) {
        $stmtV = $db->prepare('SELECT nama FROM pegawai WHERE nip = :nip LIMIT 1');
        $stmtV->execute(array(':nip' => $cuti['nip_verifikator']));
        $rowV = $stmtV->fetch();
        $namaVerifikator = $rowV ? $rowV['nama'] : null;
    }
    $masaKerjaPdf = masa_kerja_info(array(
        'nip' => $cuti['nip_pegawai'],
        'status_kepegawaian' => $cuti['status_kepegawaian'],
        'tmt_pengangkatan' => $cuti['tmt_pengangkatan'],
        'tanggal_mulai_kerja' => $cuti['tanggal_mulai_kerja'],
    ), date('Y-m-d', strtotime($cuti['jenis_cuti'] === 'Sakit' && !empty($cuti['tanggal_mulai']) && $cuti['tanggal_mulai'] < substr($cuti['tanggal_diajukan'], 0, 10) ? $cuti['tanggal_mulai'] : $cuti['tanggal_diajukan'])));

    $isDraft = false;
    $modeSimpanPdf = true;
    $isiPdfHasil = null;
    require dirname(__FILE__) . '/../cetak_formulir_core.php';
    return $isiPdfHasil;
}

/**
 * Kunci dokumen SEKARANG (bukan menunggu PDF pertama dibuka): dipanggil tepat
 * setelah keputusan akhir Ketua/Sekretaris atau setelah nomor surat disimpan
 * pada pengajuan yang sudah final. Aman dipanggil berulang (tidak menimpa).
 * Kembali true bila dokumen terkunci (baru atau sudah sebelumnya).
 */
function kunci_dokumen_cuti($idCuti)
{
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT a.*, p.is_satker_luar FROM ajukan_cuti a JOIN pegawai p ON p.nip = a.nip_pegawai WHERE a.id_cuti = :id LIMIT 1');
        $stmt->execute(array(':id' => (int) $idCuti));
        $row = $stmt->fetch();
        $stmt->closeCursor();
        if (!$row) {
            return false;
        }
        if (!empty($row['pdf_terkunci_path'])) {
            return true;
        }
        if (!dokumen_cuti_siap_dikunci($row)) {
            return false;
        }
        $isi = bangun_pdf_formulir_bytes($idCuti);
        if (empty($isi)) {
            return false;
        }
        return simpan_pdf_terkunci($idCuti, $isi);
    } catch (Exception $e) {
        error_log('SICUPAL kunci_dokumen_cuti #' . (int) $idCuti . ': ' . $e->getMessage());
    } catch (Throwable $e) {
        error_log('SICUPAL kunci_dokumen_cuti #' . (int) $idCuti . ': ' . $e->getMessage());
    }
    return false;
}


// =====================================================================
// v2.23: DRAF PDF MENGIKUTI PLH YANG SEDANG AKTIF
// =====================================================================

/**
 * Penanda tangan yang SEDANG berwenang untuk jabatan $nipAsli pada tahap $peran
 * (atasan | ketua | sekretaris): PLH manual yang aktif hari ini, atau (khusus
 * Ketua) Wakil Ketua otomatis saat Ketua sedang cuti. Kalau tidak ada PLH,
 * kembali $nipAsli. $nipPemohon dijaga supaya pemohon tidak "menandatangani"
 * pengajuannya sendiri.
 */
function penandatangan_efektif($nipAsli, $peran, $nipPemohon = '')
{
    if ($nipAsli === null || $nipAsli === '') {
        return $nipAsli;
    }
    $db = get_db();
    $stmt = $db->prepare("SELECT nip_plh FROM plh WHERE nip_pejabat_asli = :nip AND peran = :peran AND aktif = 1
        AND tanggal_mulai <= CURDATE() AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
        ORDER BY id DESC LIMIT 1");
    $stmt->execute(array(':nip' => $nipAsli, ':peran' => $peran));
    $plh = $stmt->fetchColumn();
    $stmt->closeCursor();
    if (!$plh && $peran === 'ketua' && in_array($nipAsli, ketua_sedang_cuti_hari_ini(), true)) {
        $rows = $db->query("SELECT nip FROM pegawai WHERE status_aktif = 1 AND is_satker_luar = 0
            AND LOWER(TRIM(jabatan)) LIKE 'wakil ketua%' ORDER BY nip LIMIT 1")->fetchAll();
        $plh = $rows ? $rows[0]['nip'] : false;
    }
    if ($plh && $plh !== $nipPemohon) {
        return $plh;
    }
    return $nipAsli;
}
