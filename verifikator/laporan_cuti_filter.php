<?php
/**
 * SICUPAL - verifikator/laporan_cuti_filter.php
 *
 * File BANTUAN (bukan halaman). Dipakai bersama oleh:
 *   - verifikator/laporan_cuti.php               (tampilan tabel)
 *   - verifikator/export_laporan_cuti_excel.php  (unduh Excel)
 *   - verifikator/export_laporan_cuti_pdf.php    (unduh PDF)
 * supaya isi tabel, Excel, dan PDF SELALU sama persis mengikuti filter.
 */
if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

function laporan_daftar_jenis_cuti()
{
    return array(
        'Tahunan'        => 'Cuti Tahunan',
        'Sakit'          => 'Cuti Sakit',
        'Melahirkan'     => 'Cuti Melahirkan',
        'Alasan Penting' => 'Cuti Karena Alasan Penting',
        'Besar'          => 'Cuti Besar',
        // v2.18: Cuti di Luar Tanggungan Negara (CLTN) dihapus dari SICUPAL
    );
}

function laporan_daftar_status()
{
    return array(
        'disetujui' => 'Disetujui (final)',
        'proses'    => 'Masih dalam proses',
        'ditolak'   => 'Ditolak / Tidak Disetujui',
        'kembali'   => 'Dikembalikan / Perubahan / Ditangguhkan',
        'batal'     => 'Dibatalkan',
        'semua'     => 'Semua status',
    );
}

function laporan_daftar_bulan()
{
    return array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
}

/** Ambil & bersihkan filter dari $_GET. */
function laporan_ambil_filter()
{
    $jenisValid = laporan_daftar_jenis_cuti();
    $statusValid = laporan_daftar_status();

    $f = array();
    $f['jenis'] = (isset($_GET['jenis']) && isset($jenisValid[$_GET['jenis']])) ? $_GET['jenis'] : '';
    $f['status'] = (isset($_GET['status']) && isset($statusValid[$_GET['status']])) ? $_GET['status'] : 'disetujui';

    $tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
    $f['tahun'] = ($tahun === 0 || ($tahun >= 2000 && $tahun <= 2100)) ? $tahun : (int) date('Y'); // 0 = semua tahun

    $bulan = isset($_GET['bulan']) ? (int) $_GET['bulan'] : 0;
    $f['bulan'] = ($bulan >= 1 && $bulan <= 12) ? $bulan : 0; // 0 = semua bulan

    $kep = isset($_GET['kepegawaian']) ? $_GET['kepegawaian'] : '';
    if ($kep === 'ASN') {
        $kep = 'PNS'; // tautan lama (sebelum istilah ASN diganti PNS)
    }
    $f['kepegawaian'] = in_array($kep, array('PNS', 'PPPK'), true) ? $kep : '';

    $f['nip'] = isset($_GET['nip']) ? preg_replace('/[^0-9A-Za-z]/', '', $_GET['nip']) : '';

    // Poin revisi 13: pegawai yang tidak cuti pada periode tsb tetap tercantum
    // dengan keterangan NIHIL (default aktif). Form mengirim nihil=1/0.
    $f['nihil'] = isset($_GET['nihil']) ? ($_GET['nihil'] === '1' ? 1 : 0) : 1;
    return $f;
}

/** Querystring filter aktif (untuk tombol export). */
function laporan_querystring($f)
{
    return http_build_query(array(
        'jenis' => $f['jenis'], 'status' => $f['status'], 'tahun' => $f['tahun'],
        'bulan' => $f['bulan'], 'kepegawaian' => $f['kepegawaian'], 'nip' => $f['nip'],
        'nihil' => $f['nihil'],
    ));
}

/** Jalankan query laporan sesuai filter. */
function laporan_ambil_data($f)
{
    $db = get_db();
    $where = array();
    $param = array();

    if ($f['jenis'] !== '') {
        $where[] = 'a.jenis_cuti = :jenis';
        $param[':jenis'] = $f['jenis'];
    }

    switch ($f['status']) {
        case 'disetujui':
            $where[] = "a.status_persetujuan IN ('Disetujui','Selesai')";
            break;
        case 'proses':
            $where[] = "a.status_persetujuan IN ('Menunggu Verifikasi','Menunggu Atasan','Disetujui Atasan','Menunggu Ketua','Menunggu Sekretaris','Diteruskan ke Sekretaris MA')";
            break;
        case 'ditolak':
            $where[] = "a.status_persetujuan IN ('Ditolak Verifikasi','Ditolak Atasan','Tidak Disetujui')";
            break;
        case 'kembali':
            $where[] = "a.status_persetujuan IN ('Dikembalikan','Perubahan','Ditangguhkan')";
            break;
        case 'batal':
            $where[] = "a.status_persetujuan = 'Dibatalkan'";
            break;
    }

    // Periode berdasarkan TANGGAL MULAI cuti
    if ($f['tahun'] > 0) {
        $where[] = 'YEAR(a.tanggal_mulai) = :tahun';
        $param[':tahun'] = $f['tahun'];
    }
    if ($f['bulan'] > 0) {
        $where[] = 'MONTH(a.tanggal_mulai) = :bulan';
        $param[':bulan'] = $f['bulan'];
    }

    if ($f['kepegawaian'] === 'PPPK') {
        $where[] = "p.status_kepegawaian = 'PPPK'";
    } elseif ($f['kepegawaian'] === 'PNS') {
        $where[] = "(p.status_kepegawaian IS NULL OR p.status_kepegawaian <> 'PPPK')";
    }

    if ($f['nip'] !== '') {
        $where[] = 'a.nip_pegawai = :nip';
        $param[':nip'] = $f['nip'];
    }

    $sql = "SELECT a.id_cuti, a.nip_pegawai, a.jenis_cuti, a.tanggal_mulai, a.tanggal_selesai,
                   a.lama_cuti_hari, a.alasan_cuti, a.status_persetujuan, a.tanggal_diajukan,
                   a.nomor_surat_manual,
                   p.nama, p.gelar_depan, p.gelar_belakang, p.jabatan, p.status_kepegawaian
            FROM ajukan_cuti a
            JOIN pegawai p ON p.nip = a.nip_pegawai";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY a.tanggal_mulai ASC, p.nama ASC';

    $stmt = $db->prepare($sql);
    $stmt->execute($param);
    $dataCuti = $stmt->fetchAll();
    foreach ($dataCuti as $i => $r) {
        $dataCuti[$i]['nihil'] = false;
    }

    if (empty($f['nihil'])) {
        return $dataCuti;
    }

    // ---- Mode lengkap: SEMUA pegawai tercantum, yang tidak cuti = NIHIL ----
    $wherePeg = array("p.status_aktif = 1", "p.is_satker_luar = 0", "p.nip REGEXP '^[0-9]+$'");
    $paramPeg = array();
    if ($f['kepegawaian'] === 'PPPK') {
        $wherePeg[] = "p.status_kepegawaian = 'PPPK'";
    } elseif ($f['kepegawaian'] === 'PNS') {
        $wherePeg[] = "(p.status_kepegawaian IS NULL OR p.status_kepegawaian <> 'PPPK')";
    }
    if ($f['nip'] !== '') {
        $wherePeg[] = 'p.nip = :nip';
        $paramPeg[':nip'] = $f['nip'];
    }
    $stmtPeg = $db->prepare('SELECT p.nip, p.nama, p.gelar_depan, p.gelar_belakang, p.jabatan, p.status_kepegawaian,
            COALESCE(mj.urutan, 50) AS urutan_jabatan
        FROM pegawai p LEFT JOIN master_jabatan mj ON mj.nama = TRIM(p.jabatan)
        WHERE ' . implode(' AND ', $wherePeg) . '
        ORDER BY urutan_jabatan ASC, p.nama ASC');
    $stmtPeg->execute($paramPeg);
    $daftarPegawai = $stmtPeg->fetchAll();

    $perNip = array();
    foreach ($dataCuti as $r) {
        $perNip[$r['nip_pegawai']][] = $r;
    }

    $hasil = array();
    foreach ($daftarPegawai as $p) {
        if (isset($perNip[$p['nip']])) {
            foreach ($perNip[$p['nip']] as $r) {
                $hasil[] = $r;
            }
            unset($perNip[$p['nip']]);
        } else {
            $hasil[] = array(
                'id_cuti' => null, 'nip_pegawai' => $p['nip'], 'jenis_cuti' => 'NIHIL',
                'tanggal_mulai' => null, 'tanggal_selesai' => null, 'lama_cuti_hari' => 0,
                'alasan_cuti' => '', 'status_persetujuan' => '', 'tanggal_diajukan' => null,
                'nomor_surat_manual' => null, 'nama' => $p['nama'], 'gelar_depan' => $p['gelar_depan'],
                'gelar_belakang' => $p['gelar_belakang'], 'jabatan' => $p['jabatan'],
                'status_kepegawaian' => $p['status_kepegawaian'], 'nihil' => true,
            );
        }
    }
    // Cuti milik akun di luar daftar (nonaktif / satker luar) tetap ditampilkan di akhir
    foreach ($perNip as $baris) {
        foreach ($baris as $r) {
            $hasil[] = $r;
        }
    }
    return $hasil;
}

/** Rekap jumlah pengajuan & total hari per jenis cuti. */
function laporan_rekap($data)
{
    $rekap = array();
    $totalHari = 0;
    $jumlahNihil = 0;
    $jumlahPengajuan = 0;
    foreach ($data as $r) {
        if (!empty($r['nihil'])) {
            $jumlahNihil++;
            continue;
        }
        $jumlahPengajuan++;
        $j = $r['jenis_cuti'];
        if (!isset($rekap[$j])) {
            $rekap[$j] = array('jumlah' => 0, 'hari' => 0);
        }
        $rekap[$j]['jumlah']++;
        $rekap[$j]['hari'] += (int) $r['lama_cuti_hari'];
        $totalHari += (int) $r['lama_cuti_hari'];
    }
    return array('per_jenis' => $rekap, 'total_pengajuan' => $jumlahPengajuan, 'total_hari' => $totalHari, 'jumlah_nihil' => $jumlahNihil);
}

/** Judul laporan sesuai filter, mis. "LAPORAN CUTI TAHUNAN - MARET 2026". */
function laporan_judul($f)
{
    $jenis = laporan_daftar_jenis_cuti();
    $bulan = laporan_daftar_bulan();
    $judul = 'LAPORAN ' . strtoupper($f['jenis'] !== '' ? $jenis[$f['jenis']] : 'Cuti Pegawai (Semua Jenis)');

    $periode = '';
    if ($f['bulan'] > 0) {
        $periode = strtoupper($bulan[$f['bulan']]) . ' ';
    }
    $periode .= ($f['tahun'] > 0) ? $f['tahun'] : 'SEMUA TAHUN';
    return $judul . ' - ' . $periode;
}

/** Keterangan filter lain (status, kepegawaian, pegawai). */
function laporan_keterangan_filter($f, $data)
{
    $status = laporan_daftar_status();
    $bagian = array('Status: ' . $status[$f['status']]);
    $bagian[] = 'Kepegawaian: ' . ($f['kepegawaian'] !== '' ? $f['kepegawaian'] : 'PNS & PPPK');
    if ($f['nip'] !== '') {
        $nama = $f['nip'];
        foreach ($data as $r) {
            $nama = $r['nama'] . ' (' . $f['nip'] . ')';
            break;
        }
        $bagian[] = 'Pegawai: ' . $nama;
    }
    if (!empty($f['nihil'])) {
        $bagian[] = 'Pegawai tanpa cuti ditulis NIHIL';
    }
    return implode('  |  ', $bagian);
}

function laporan_tanggal_pendek($tgl)
{
    if (empty($tgl) || $tgl === '0000-00-00') {
        return '-';
    }
    return date('d/m/Y', strtotime($tgl));
}

function laporan_nama_file($f, $ext)
{
    $nama = 'Laporan_Cuti_' . ($f['jenis'] !== '' ? str_replace(' ', '_', $f['jenis']) : 'Semua');
    if ($f['bulan'] > 0) {
        $nama .= '_' . sprintf('%02d', $f['bulan']);
    }
    $nama .= '_' . ($f['tahun'] > 0 ? $f['tahun'] : 'SemuaTahun');
    return $nama . '.' . $ext;
}