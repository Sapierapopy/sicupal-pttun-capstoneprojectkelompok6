<?php
/**
 * SICUPAL - superadmin/sisa_cuti.php
 *
 * Kelola sisa cuti TAHUNAN (rolling 3 tahun terakhir, otomatis mengikuti
 * tahun berjalan -- tidak perlu ubah kode tiap ganti tahun) + cuti sakit
 * (tetap 1 saldo, tidak per-tahun).
 *
 * v2.10: daftar pegawai sama dengan Export Excel/PDF (hanya pegawai aktif,
 * bukan Satker Luar, urut jabatan) lewat daftar_pegawai_sisa_cuti(); import
 * mengenali baris judul tabel sendiri sehingga file hasil Export Excel bisa
 * langsung diedit lalu diimpor kembali.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role(array('superadmin', 'verifikator'));

$db = get_db();
$tahunIni = (int) date('Y');
$tahunLalu = $tahunIni - 1;
$tahunLaluLagi = $tahunIni - 2;

// ============================================================
// HELPER IMPORT (CSV / XLSX)
// ============================================================

/** Bersihkan NIP dari pembungkus Excel (="..." / apostrof / spasi). */
function sicupal_bersihkan_nip($v)
{
    $v = trim((string) $v);
    $v = trim($v, "=\"' \t\r\n");
    $v = str_replace(array(' ', "\xC2\xA0"), '', $v);
    return $v;
}

/** Baca CSV (pemisah ; atau , terdeteksi otomatis) -> array baris. */
function sicupal_baca_csv($path)
{
    $isi = file_get_contents($path);
    if ($isi === false) {
        return false;
    }
    if (substr($isi, 0, 3) === "\xEF\xBB\xBF") {
        $isi = substr($isi, 3);
    }
    $baris = preg_split('/\r\n|\r|\n/', $isi);
    $contoh = '';
    foreach ($baris as $b) {
        if (trim($b) !== '') {
            $contoh = $b;
            break;
        }
    }
    $delim = (substr_count($contoh, ';') >= substr_count($contoh, ',')) ? ';' : ',';
    $hasil = array();
    foreach ($baris as $b) {
        if (trim($b) === '') {
            continue;
        }
        $hasil[] = str_getcsv($b, $delim);
    }
    return $hasil;
}

/** Baca XLSX sheet pertama (butuh ekstensi ZipArchive) -> array baris. */
function sicupal_baca_xlsx($path)
{
    if (!class_exists('ZipArchive')) {
        return false;
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return false;
    }
    $shared = array();
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $sx = @simplexml_load_string($ssXml);
        if ($sx) {
            foreach ($sx->si as $si) {
                $t = '';
                if (isset($si->t)) {
                    $t = (string) $si->t;
                } else {
                    foreach ($si->r as $r) {
                        $t .= (string) $r->t;
                    }
                }
                $shared[] = $t;
            }
        }
    }
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if ($sheetXml === false) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nama = $zip->getNameIndex($i);
            if (strpos($nama, 'xl/worksheets/') === 0 && substr($nama, -4) === '.xml') {
                $sheetXml = $zip->getFromIndex($i);
                break;
            }
        }
    }
    $zip->close();
    if ($sheetXml === false) {
        return false;
    }
    $sx = @simplexml_load_string($sheetXml);
    if (!$sx || !isset($sx->sheetData)) {
        return false;
    }
    $hasil = array();
    foreach ($sx->sheetData->row as $row) {
        $kolom = array();
        $maks = -1;
        foreach ($row->c as $c) {
            $huruf = preg_replace('/[^A-Z]/', '', strtoupper((string) $c['r']));
            $idx = 0;
            for ($k = 0; $k < strlen($huruf); $k++) {
                $idx = $idx * 26 + (ord($huruf[$k]) - 64);
            }
            $idx = $idx - 1;
            if ($idx < 0) {
                continue;
            }
            $tipe = (string) $c['t'];
            if ($tipe === 's') {
                $n = (int) $c->v;
                $val = isset($shared[$n]) ? $shared[$n] : '';
            } elseif ($tipe === 'inlineStr') {
                $val = isset($c->is->t) ? (string) $c->is->t : '';
            } else {
                $val = (string) $c->v;
            }
            $kolom[$idx] = $val;
            if ($idx > $maks) {
                $maks = $idx;
            }
        }
        $baru = array();
        for ($j = 0; $j <= $maks; $j++) {
            $baru[] = isset($kolom[$j]) ? $kolom[$j] : '';
        }
        if (count($baru) > 0) {
            $hasil[] = $baru;
        }
    }
    return $hasil;
}

/** Teks sel judul -> huruf kecil tanpa spasi berlebih. */
function sicupal_norm_judul($v)
{
    return strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));
}

/**
 * Cari baris judul tabel (yang berisi sel "NIP") dan petakan kolomnya:
 * 'nip', tahun => indeks kolom "Sisa <tahun>", 'sakit' => kolom "Sisa (Cuti) Sakit".
 * Kalau tidak ada baris judul, pakai format lama: A=NIP, C/D/E = 3 tahun, F = sakit.
 * Return array('mulai' => indeks baris data pertama, 'kolom' => peta, 'abaikan' => judul tahun di luar 3 tahun).
 */
function sicupal_peta_kolom_import($rows, $tahunList)
{
    $batasCari = min(count($rows), 25);
    for ($i = 0; $i < $batasCari; $i++) {
        $peta = array();
        $abaikan = array();
        foreach ($rows[$i] as $idx => $sel) {
            $j = sicupal_norm_judul($sel);
            if ($j === 'nip' || $j === 'nip/nippk' || $j === 'nip / ni pppk') {
                $peta['nip'] = $idx;
            } elseif (strpos($j, 'sakit') !== false) {
                $peta['sakit'] = $idx;
            } elseif (preg_match('/^sisa\s*(?:cuti\s*)?(?:tahunan\s*)?(\d{4})$/', $j, $m)) {
                if (in_array((int) $m[1], $tahunList, true)) {
                    $peta[(int) $m[1]] = $idx;
                } else {
                    $abaikan[] = 'Sisa ' . $m[1];
                }
            }
        }
        if (isset($peta['nip'])) {
            return array('mulai' => $i + 1, 'kolom' => $peta, 'abaikan' => $abaikan, 'format_lama' => false);
        }
    }
    return array(
        'mulai' => 0,
        'kolom' => array('nip' => 0, $tahunList[0] => 2, $tahunList[1] => 3, $tahunList[2] => 4, 'sakit' => 5),
        'abaikan' => array(),
        'format_lama' => true,
    );
}

/**
 * Ubah sel jadi bilangan bulat hari cuti.
 * Return: null = kosong (tidak diubah), false = tidak valid, int = nilai.
 */
function sicupal_nilai_sisa($v)
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    $v = str_replace(',', '.', $v);
    if (!is_numeric($v)) {
        return false;
    }
    $f = (float) $v;
    if ($f != floor($f) || $f < 0 || $f > 365) {
        return false;
    }
    return (int) $f;
}

// ============================================================
// GET ?template=1 : unduh template CSV berisi data sisa cuti saat ini
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['template'])) {
    $listPeg = daftar_pegawai_sisa_cuti();
    $sakitTpl = array();
    foreach ($db->query('SELECT nip, sisa_cuti_sakit FROM sisa_cuti')->fetchAll() as $r) {
        $sakitTpl[$r['nip']] = (int) $r['sisa_cuti_sakit'];
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="template_sisa_cuti_' . $tahunIni . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('NIP', 'Nama', 'Sisa ' . $tahunLaluLagi, 'Sisa ' . $tahunLalu, 'Sisa ' . $tahunIni, 'Sisa Sakit'), ';');
    foreach ($listPeg as $pg) {
        $n = $pg['nip'];
        fputcsv($out, array(
            '="' . $n . '"',
            $pg['nama'],
            get_sisa_cuti_tahun($n, $tahunLaluLagi, true),
            get_sisa_cuti_tahun($n, $tahunLalu, true),
            get_sisa_cuti_tahun($n, $tahunIni, true),
            isset($sakitTpl[$n]) ? $sakitTpl[$n] : 0
        ), ';');
    }
    fclose($out);
    exit;
}

// ============================================================
// POST: simpan sisa cuti satu pegawai (3 tahun rolling + sakit)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require_valid();

    // ---------- IMPORT MASSAL (CSV / XLSX) ----------
    if (isset($_POST['aksi']) && $_POST['aksi'] === 'import') {
        if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
            flash_set('error', 'File belum dipilih atau gagal diunggah.');
            redirect('/superadmin/sisa_cuti.php');
        }
        $f = $_FILES['file_import'];
        if ($f['size'] > 2 * 1024 * 1024) {
            flash_set('error', 'Ukuran file maksimal 2 MB.');
            redirect('/superadmin/sisa_cuti.php');
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($ext === 'xlsx') {
            $rows = sicupal_baca_xlsx($f['tmp_name']);
            if ($rows === false) {
                flash_set('error', 'File XLSX tidak bisa dibaca. Simpan ulang sebagai CSV lalu unggah kembali.');
                redirect('/superadmin/sisa_cuti.php');
            }
        } elseif ($ext === 'csv' || $ext === 'txt') {
            $rows = sicupal_baca_csv($f['tmp_name']);
            if ($rows === false) {
                flash_set('error', 'File CSV tidak bisa dibaca.');
                redirect('/superadmin/sisa_cuti.php');
            }
        } else {
            flash_set('error', 'Format file harus .csv atau .xlsx.');
            redirect('/superadmin/sisa_cuti.php');
        }

        // Peta NIP -> nama dari database (pegawai aktif, bukan Satker Luar)
        $petaPegawai = array();
        foreach (daftar_pegawai_sisa_cuti() as $pg) {
            $petaPegawai[$pg['nip']] = $pg['nama'];
        }

        $tahunList = array($tahunLaluLagi, $tahunLalu, $tahunIni);
        $petaKolom = sicupal_peta_kolom_import($rows, $tahunList);
        $kol = $petaKolom['kolom'];
        $adaNilai = false;
        foreach ($kol as $k => $v) {
            if ($k !== 'nip') { $adaNilai = true; }
        }
        if (!$adaNilai) {
            flash_set('error', 'Kolom sisa cuti tidak ditemukan di file. Judul kolom harus "Sisa ' . $tahunLaluLagi . '", "Sisa ' . $tahunLalu . '", "Sisa ' . $tahunIni . '" dan/atau "Sisa Cuti Sakit".');
            redirect('/superadmin/sisa_cuti.php');
        }

        $berhasil = 0;
        $dilewati = 0;
        $galat = array();
        $jmlBaris = count($rows);

        $db->beginTransaction();
        try {
            for ($i = $petaKolom['mulai']; $i < $jmlBaris; $i++) {
                $baris = $rows[$i];
                $nomor = $i + 1; // nomor baris seperti di Excel
                $nip = sicupal_bersihkan_nip(isset($baris[$kol['nip']]) ? $baris[$kol['nip']] : '');
                if ($nip === '') {
                    $dilewati++;
                    continue;
                }
                if (preg_match('/^[0-9.,]+[eE]\+?[0-9]+$/', $nip)) {
                    $galat[] = 'Baris ' . $nomor . ': NIP berubah ke notasi ilmiah (' . $nip . '). Format kolom NIP sebagai Teks.';
                    continue;
                }
                if (!preg_match('/^[0-9]+$/', $nip)) {
                    // Baris judul lama / keterangan / jumlah di bawah tabel: lewati diam-diam
                    if ($petaKolom['format_lama'] && $i === 0) { continue; }
                    $dilewati++;
                    continue;
                }
                if (!isset($petaPegawai[$nip])) {
                    $galat[] = 'Baris ' . $nomor . ': NIP ' . $nip . ' tidak ditemukan di pegawai aktif.';
                    continue;
                }

                $nilai = array();
                $salah = false;
                foreach ($kol as $kunci => $idx) {
                    if ($kunci === 'nip') { continue; }
                    $n = sicupal_nilai_sisa(isset($baris[$idx]) ? $baris[$idx] : '');
                    if ($n === false) {
                        $galat[] = 'Baris ' . $nomor . ' (' . $nip . '): nilai ' . ($kunci === 'sakit' ? 'Sisa Sakit' : 'Sisa ' . $kunci) . ' harus bilangan bulat 0-365.';
                        $salah = true;
                        break;
                    }
                    $nilai[$kunci] = $n;
                }
                if ($salah) {
                    continue;
                }
                $adaIsi = false;
                foreach ($nilai as $n) {
                    if ($n !== null) { $adaIsi = true; }
                }
                if (!$adaIsi) {
                    $dilewati++;
                    continue;
                }

                foreach ($tahunList as $th) {
                    if (isset($nilai[$th]) && $nilai[$th] !== null) {
                        set_sisa_cuti_tahun($nip, $th, $nilai[$th]);
                    }
                }
                if (isset($nilai['sakit']) && $nilai['sakit'] !== null) {
                    $stmtCekS = $db->prepare('SELECT id FROM sisa_cuti WHERE nip = :nip LIMIT 1');
                    $stmtCekS->execute(array(':nip' => $nip));
                    $adaBarisS = (bool) $stmtCekS->fetch();
                    $stmtCekS->closeCursor();
                    if ($adaBarisS) {
                        $stmtS = $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = :sakit WHERE nip = :nip');
                        $stmtS->execute(array(':sakit' => $nilai['sakit'], ':nip' => $nip));
                    } else {
                        $stmtS = $db->prepare('INSERT INTO sisa_cuti (nama, nip, sisa_2023, sisa_2024, sisa_2025, sisa_cuti_sakit)
                            VALUES (:nama, :nip, 0, 0, 0, :sakit)');
                        $stmtS->execute(array(':nama' => $petaPegawai[$nip], ':nip' => $nip, ':sakit' => $nilai['sakit']));
                    }
                }
                $berhasil++;
            }
            $db->commit();
        } catch (Exception $ex) {
            $db->rollBack();
            error_log('SICUPAL import sisa cuti: ' . $ex->getMessage());
            flash_set('error', 'Import dibatalkan karena kesalahan database. Tidak ada data yang diubah.');
            redirect('/superadmin/sisa_cuti.php');
        }

        $pesan = 'Import selesai: ' . $berhasil . ' pegawai diperbarui';
        if ($dilewati > 0) {
            $pesan .= ', ' . $dilewati . ' baris tanpa data dilewati';
        }
        if ($petaKolom['abaikan']) {
            $pesan .= '. Kolom ' . implode(', ', array_unique($petaKolom['abaikan'])) . ' diabaikan karena di luar 3 tahun terakhir';
        }
        if (count($galat) > 0) {
            $pesan .= ', ' . count($galat) . ' baris bermasalah (tidak diimpor): ' . implode(' | ', array_slice($galat, 0, 8));
            if (count($galat) > 8) {
                $pesan .= ' | ...dan ' . (count($galat) - 8) . ' lainnya';
            }
        }
        flash_set(count($galat) > 0 ? 'warning' : 'success', $pesan);
        redirect('/superadmin/sisa_cuti.php');
    }


    $nip = isset($_POST['nip']) ? trim($_POST['nip']) : '';
    $sisaLaluLagi = isset($_POST['sisa_lalu_lagi']) ? (int) $_POST['sisa_lalu_lagi'] : 0;
    $sisaLalu = isset($_POST['sisa_lalu']) ? (int) $_POST['sisa_lalu'] : 0;
    $sisaIni = isset($_POST['sisa_ini']) ? (int) $_POST['sisa_ini'] : 0;
    $sisaSakit = isset($_POST['sisa_cuti_sakit']) ? (int) $_POST['sisa_cuti_sakit'] : 0;
    $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';

    if ($nip === '') {
        flash_set('error', 'NIP tidak valid.');
        redirect('/superadmin/sisa_cuti.php');
    }

    set_sisa_cuti_tahun($nip, $tahunLaluLagi, $sisaLaluLagi);
    set_sisa_cuti_tahun($nip, $tahunLalu, $sisaLalu);
    set_sisa_cuti_tahun($nip, $tahunIni, $sisaIni);

    // Cuti sakit tetap di tabel lama (bukan per-tahun)
    $stmtCek = $db->prepare('SELECT id FROM sisa_cuti WHERE nip = :nip LIMIT 1');
    $stmtCek->execute(array(':nip' => $nip));
    $adaBarisSakit = (bool) $stmtCek->fetch();
    $stmtCek->closeCursor();
    if ($adaBarisSakit) {
        $stmt = $db->prepare('UPDATE sisa_cuti SET sisa_cuti_sakit = :sakit WHERE nip = :nip');
        $stmt->execute(array(':sakit' => $sisaSakit, ':nip' => $nip));
    } else {
        $stmt = $db->prepare('INSERT INTO sisa_cuti (nama, nip, sisa_2023, sisa_2024, sisa_2025, sisa_cuti_sakit)
            VALUES (:nama, :nip, 0, 0, 0, :sakit)');
        $stmt->execute(array(':nama' => $nama, ':nip' => $nip, ':sakit' => $sisaSakit));
    }

    flash_set('success', 'Sisa cuti ' . $nama . ' berhasil diperbarui.');
    redirect('/superadmin/sisa_cuti.php');
}

// ============================================================
// GET: tampilkan semua pegawai + sisa cuti rolling 3 tahun terakhir
// ============================================================
$daftarPegawai = daftar_pegawai_sisa_cuti();

// Ambil sisa cuti sakit sekalian dalam 1 query (bukan per-baris, hemat query)
$sakitMap = array();
$stmtSakit = $db->query('SELECT nip, sisa_cuti_sakit FROM sisa_cuti');
foreach ($stmtSakit->fetchAll() as $s) {
    $sakitMap[$s['nip']] = (int) $s['sisa_cuti_sakit'];
}

$pageTitle = 'Kelola Sisa Cuti';
require dirname(__FILE__) . '/../layouts/header.php';
?>

<div class="sicupal-card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h2 style="margin-top:0; margin-bottom:0; color:var(--navy);">Sisa Cuti Tahunan Semua Pegawai</h2>
        <div style="display:flex; gap:8px;">
            <form id="formImportSisa" method="post" action="<?php echo e(BASE_URL); ?>/superadmin/sisa_cuti.php" enctype="multipart/form-data" style="display:inline; margin:0;">
                <?php csrf_field(); ?>
                <input type="hidden" name="aksi" value="import">
                <input type="file" name="file_import" id="fileImportSisa" accept=".csv,.xlsx,.txt" style="display:none;">
                <button type="button" class="btn btn-outline" style="padding:6px 12px; font-size:13px;" onclick="document.getElementById('fileImportSisa').click();">Import Excel</button>
            </form>
            <a href="<?php echo e(BASE_URL); ?>/superadmin/export_sisa_cuti_pdf.php" target="_blank" class="btn btn-outline" style="padding:6px 12px; font-size:13px;">Export PDF</a>
            <a href="<?php echo e(BASE_URL); ?>/superadmin/export_sisa_cuti_excel.php" class="btn btn-outline" style="padding:6px 12px; font-size:13px;">Export Excel</a>
        </div>
    </div>
    <p style="color:var(--abu-teks); font-size:13.5px;">
        Menampilkan 3 tahun terakhir (<?php echo $tahunLaluLagi; ?>, <?php echo $tahunLalu; ?>, <?php echo $tahunIni; ?>) secara otomatis mengikuti tahun berjalan —
        tidak perlu diubah manual saat ganti tahun. Baris yang belum pernah diisi otomatis dianggap 12 hari (jatah standar).
        Hanya pegawai <b>aktif</b> (bukan Satker Luar) yang ditampilkan, sama dengan hasil Export.
        <br>Import: klik <b>Import Excel</b> lalu pilih file .csv/.xlsx. Paling mudah: <b>Export Excel</b>, ubah angkanya, lalu impor file itu kembali.
        Kolom dikenali dari judulnya: NIP, Sisa <?php echo $tahunLaluLagi; ?>, Sisa <?php echo $tahunLalu; ?>, Sisa <?php echo $tahunIni; ?>, Sisa Cuti Sakit (kolom lain seperti No, Nama, Total diabaikan; sel kosong = tidak diubah).
        Atau <a href="<?php echo e(BASE_URL); ?>/superadmin/sisa_cuti.php?template=1">unduh template CSV berisi data saat ini</a>.
    </p>
    <div style="overflow-x:auto;">
    <table class="sicupal-table">
        <thead><tr><th style="width:40px;">No</th><th>Nama</th><th>NIP</th><th>Sisa <?php echo $tahunLaluLagi; ?></th><th>Sisa <?php echo $tahunLalu; ?></th><th>Sisa <?php echo $tahunIni; ?></th><th>Sisa Sakit</th><th></th></tr></thead>
        <tbody>
        <?php $noUrut = 1; foreach ($daftarPegawai as $p): ?>
            <?php
                $nip = $p['nip'];
                $sLaluLagi = get_sisa_cuti_tahun($nip, $tahunLaluLagi, true);
                $sLalu = get_sisa_cuti_tahun($nip, $tahunLalu, true);
                $sIni = get_sisa_cuti_tahun($nip, $tahunIni, true);
                $sSakit = isset($sakitMap[$nip]) ? $sakitMap[$nip] : 0;
                $formId = 'form-sisa-' . preg_replace('/[^A-Za-z0-9]/', '', $nip);
            ?>
            <tr>
                <td><?php echo $noUrut++; ?></td>
                <td><?php echo e(nama_dengan_gelar($p)); ?><br><span style="font-size:12px; color:var(--abu-teks);"><?php echo e($p['jabatan']); ?></span></td>
                <td><?php echo e($nip); ?></td>
                <td><input form="<?php echo e($formId); ?>" type="number" name="sisa_lalu_lagi" value="<?php echo $sLaluLagi; ?>" style="width:65px;"></td>
                <td><input form="<?php echo e($formId); ?>" type="number" name="sisa_lalu" value="<?php echo $sLalu; ?>" style="width:65px;"></td>
                <td><input form="<?php echo e($formId); ?>" type="number" name="sisa_ini" value="<?php echo $sIni; ?>" style="width:65px;"></td>
                <td><input form="<?php echo e($formId); ?>" type="number" name="sisa_cuti_sakit" value="<?php echo $sSakit; ?>" style="width:65px;"></td>
                <td>
                    <form id="<?php echo e($formId); ?>" method="post" action="<?php echo e(BASE_URL); ?>/superadmin/sisa_cuti.php" style="display:inline;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="nip" value="<?php echo e($nip); ?>">
                        <input type="hidden" name="nama" value="<?php echo e($p['nama']); ?>">
                        <button type="submit" class="btn btn-outline" style="padding:6px 12px; font-size:12.5px;">Simpan</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<script>
document.getElementById('fileImportSisa').addEventListener('change', function () {
    if (!this.files || !this.files.length) { return; }
    if (confirm('Import file "' + this.files[0].name + '"? Sisa cuti pegawai yang ada di file akan diperbarui.')) {
        document.getElementById('formImportSisa').submit();
    } else {
        this.value = '';
    }
});
</script>

<?php require dirname(__FILE__) . '/../layouts/footer.php'; ?>