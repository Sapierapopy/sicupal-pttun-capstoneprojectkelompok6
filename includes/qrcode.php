<?php
/**
 * SICUPAL v2.12 - Pembuat QR Code mandiri (PHP murni, kompatibel PHP 5.4).
 *
 * Tidak memakai layanan/API luar dan tidak butuh ekstensi GD: QR dihitung
 * langsung di server lalu digambar sebagai kotak-kotak hitam di PDF (FPDF).
 * Mendukung mode byte (UTF-8), versi 1-40, tingkat koreksi L/M/Q/H.
 * Algoritma mengikuti standar ISO/IEC 18004 (porting dari implementasi
 * referensi "QR Code generator library" karya Project Nayuki, lisensi MIT).
 *
 * Pemakaian:
 *   $m = qr_matriks('teks apa saja', 'M');   // array baris -> kolom, true = hitam
 *   qr_gambar_pdf($pdf, 'teks', $x, $y, 24); // gambar QR 24 x 24 mm di FPDF
 */

function qr_tabel_ecc($tingkat)
{
    // Indeks = versi (0 tidak dipakai)
    $eccPerBlok = array(
        'L' => array(-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30),
        'M' => array(-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28),
        'Q' => array(-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30),
        'H' => array(-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30),
    );
    $jumlahBlok = array(
        'L' => array(-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25),
        'M' => array(-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49),
        'Q' => array(-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68),
        'H' => array(-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81),
    );
    return array($eccPerBlok[$tingkat], $jumlahBlok[$tingkat]);
}

function qr_modul_data_mentah($ver)
{
    $hasil = (16 * $ver + 128) * $ver + 64;
    if ($ver >= 2) {
        $jumlahAlign = (int) floor($ver / 7) + 2;
        $hasil -= (25 * $jumlahAlign - 10) * $jumlahAlign - 55;
        if ($ver >= 7) {
            $hasil -= 36;
        }
    }
    return $hasil;
}

function qr_jumlah_codeword_data($ver, $tingkat)
{
    list($ecc, $blok) = qr_tabel_ecc($tingkat);
    return (int) floor(qr_modul_data_mentah($ver) / 8) - $ecc[$ver] * $blok[$ver];
}

function qr_gf_kali($x, $y)
{
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z & 0xFF;
}

function qr_rs_pembagi($derajat)
{
    $hasil = array_fill(0, $derajat, 0);
    $hasil[$derajat - 1] = 1;
    $akar = 1;
    for ($i = 0; $i < $derajat; $i++) {
        for ($j = 0; $j < $derajat; $j++) {
            $hasil[$j] = qr_gf_kali($hasil[$j], $akar);
            if ($j + 1 < $derajat) {
                $hasil[$j] ^= $hasil[$j + 1];
            }
        }
        $akar = qr_gf_kali($akar, 0x02);
    }
    return $hasil;
}

function qr_rs_sisa($data, $pembagi)
{
    $n = count($pembagi);
    $hasil = array_fill(0, $n, 0);
    foreach ($data as $b) {
        $faktor = $b ^ $hasil[0];
        array_shift($hasil);
        $hasil[] = 0;
        for ($i = 0; $i < $n; $i++) {
            $hasil[$i] ^= qr_gf_kali($pembagi[$i], $faktor);
        }
    }
    return $hasil;
}

function qr_posisi_align($ver, $ukuran)
{
    if ($ver === 1) {
        return array();
    }
    $jumlah = (int) floor($ver / 7) + 2;
    $langkah = (int) floor(($ver * 8 + $jumlah * 3 + 5) / ($jumlah * 4 - 4)) * 2;
    $hasil = array();
    for ($i = 0, $pos = $ukuran - 7; $i < $jumlah - 1; $i++, $pos -= $langkah) {
        array_unshift($hasil, $pos);
    }
    array_unshift($hasil, 6);
    return $hasil;
}

/**
 * Hasilkan matriks QR. Kembalian: array($ukuran)[$ukuran] berisi true (hitam)
 * / false (putih), tanpa zona tenang. Melempar Exception kalau teks terlalu panjang.
 */
function qr_matriks($teks, $tingkat = 'M')
{
    $tingkat = strtoupper($tingkat);
    $bytes = array_values(unpack('C*', (string) $teks));
    if ($bytes === false) {
        $bytes = array();
    }
    $n = count($bytes);

    // 1. Pilih versi terkecil yang muat (mode byte)
    $ver = 0;
    for ($v = 1; $v <= 40; $v++) {
        $bitHitung = ($v <= 9) ? 8 : 16;
        $bitPerlu = 4 + $bitHitung + 8 * $n;
        if ($bitPerlu <= qr_jumlah_codeword_data($v, $tingkat) * 8) {
            $ver = $v;
            break;
        }
    }
    if ($ver === 0) {
        throw new Exception('Teks terlalu panjang untuk QR Code.');
    }

    // 2. Susun bit data
    $bits = array();
    $tambahBit = function ($nilai, $panjang) use (&$bits) {
        for ($i = $panjang - 1; $i >= 0; $i--) {
            $bits[] = ($nilai >> $i) & 1;
        }
    };
    $tambahBit(0x4, 4);
    $tambahBit($n, ($ver <= 9) ? 8 : 16);
    foreach ($bytes as $b) {
        $tambahBit($b, 8);
    }
    $kapasitasBit = qr_jumlah_codeword_data($ver, $tingkat) * 8;
    $tambahBit(0, min(4, $kapasitasBit - count($bits)));
    $tambahBit(0, (8 - count($bits) % 8) % 8);
    for ($pad = 0xEC; count($bits) < $kapasitasBit; $pad ^= 0xEC ^ 0x11) {
        $tambahBit($pad, 8);
    }
    $data = array();
    for ($i = 0; $i < count($bits); $i += 8) {
        $b = 0;
        for ($j = 0; $j < 8; $j++) {
            $b = ($b << 1) | $bits[$i + $j];
        }
        $data[] = $b;
    }

    // 3. Tambah ECC (Reed-Solomon) per blok, lalu sisipkan (interleave)
    list($tabelEcc, $tabelBlok) = qr_tabel_ecc($tingkat);
    $jumlahBlok = $tabelBlok[$ver];
    $panjangEcc = $tabelEcc[$ver];
    $codewordMentah = (int) floor(qr_modul_data_mentah($ver) / 8);
    $blokPendek = $jumlahBlok - $codewordMentah % $jumlahBlok;
    $panjangBlokPendek = (int) floor($codewordMentah / $jumlahBlok);
    $pembagi = qr_rs_pembagi($panjangEcc);
    $blokList = array();
    $k = 0;
    for ($i = 0; $i < $jumlahBlok; $i++) {
        $panjangData = $panjangBlokPendek - $panjangEcc + ($i < $blokPendek ? 0 : 1);
        $dat = array_slice($data, $k, $panjangData);
        $k += $panjangData;
        $ecc = qr_rs_sisa($dat, $pembagi);
        if ($i < $blokPendek) {
            $dat[] = 0;
        }
        $blokList[] = array_merge($dat, $ecc);
    }
    $final = array();
    $panjangBlok = count($blokList[0]);
    for ($i = 0; $i < $panjangBlok; $i++) {
        for ($j = 0; $j < $jumlahBlok; $j++) {
            if ($i !== $panjangBlokPendek - $panjangEcc || $j >= $blokPendek) {
                $final[] = $blokList[$j][$i];
            }
        }
    }

    // 4. Gambar pola fungsi
    $ukuran = $ver * 4 + 17;
    $mod = array_fill(0, $ukuran, array_fill(0, $ukuran, false));
    $fungsi = array_fill(0, $ukuran, array_fill(0, $ukuran, false));
    $set = function ($x, $y, $hitam) use (&$mod, &$fungsi) {
        $mod[$y][$x] = (bool) $hitam;
        $fungsi[$y][$x] = true;
    };
    for ($i = 0; $i < $ukuran; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    foreach (array(array(3, 3), array($ukuran - 4, 3), array(3, $ukuran - 4)) as $p) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $xx = $p[0] + $dx;
                $yy = $p[1] + $dy;
                if ($xx >= 0 && $xx < $ukuran && $yy >= 0 && $yy < $ukuran) {
                    $jarak = max(abs($dx), abs($dy));
                    $set($xx, $yy, $jarak !== 2 && $jarak !== 4);
                }
            }
        }
    }
    $align = qr_posisi_align($ver, $ukuran);
    $na = count($align);
    for ($i = 0; $i < $na; $i++) {
        for ($j = 0; $j < $na; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $set($align[$i] + $dx, $align[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    $gambarFormat = function ($mask) use (&$set, $ukuran, $tingkat) {
        $kodeTingkat = array('L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2);
        $d = ($kodeTingkat[$tingkat] << 3) | $mask;
        $sisa = $d;
        for ($i = 0; $i < 10; $i++) {
            $sisa = ($sisa << 1) ^ (($sisa >> 9) * 0x537);
        }
        $b = (($d << 10) | $sisa) ^ 0x5412;
        for ($i = 0; $i <= 5; $i++) {
            $set(8, $i, ($b >> $i) & 1);
        }
        $set(8, 7, ($b >> 6) & 1);
        $set(8, 8, ($b >> 7) & 1);
        $set(7, 8, ($b >> 8) & 1);
        for ($i = 9; $i < 15; $i++) {
            $set(14 - $i, 8, ($b >> $i) & 1);
        }
        for ($i = 0; $i < 8; $i++) {
            $set($ukuran - 1 - $i, 8, ($b >> $i) & 1);
        }
        for ($i = 8; $i < 15; $i++) {
            $set(8, $ukuran - 15 + $i, ($b >> $i) & 1);
        }
        $set(8, $ukuran - 8, true);
    };
    $gambarFormat(0);
    if ($ver >= 7) {
        $sisa = $ver;
        for ($i = 0; $i < 12; $i++) {
            $sisa = ($sisa << 1) ^ (($sisa >> 11) * 0x1F25);
        }
        $b = ($ver << 12) | $sisa;
        for ($i = 0; $i < 18; $i++) {
            $bit = ($b >> $i) & 1;
            $a = $ukuran - 11 + $i % 3;
            $c = (int) floor($i / 3);
            $set($a, $c, $bit);
            $set($c, $a, $bit);
        }
    }

    // 5. Tempatkan codeword secara zig-zag
    $i = 0;
    $totalBit = count($final) * 8;
    for ($kanan = $ukuran - 1; $kanan >= 1; $kanan -= 2) {
        if ($kanan === 6) {
            $kanan = 5;
        }
        for ($vert = 0; $vert < $ukuran; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $kanan - $j;
                $naik = (($kanan + 1) & 2) === 0;
                $y = $naik ? $ukuran - 1 - $vert : $vert;
                if (!$fungsi[$y][$x] && $i < $totalBit) {
                    $mod[$y][$x] = (bool) (($final[$i >> 3] >> (7 - ($i & 7))) & 1);
                    $i++;
                }
            }
        }
    }

    // 6. Pilih mask dengan penalti terkecil
    $dasar = $mod;
    $terbaik = null;
    $penaltiTerkecil = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $mod = $dasar;
        qr_terapkan_mask($mod, $fungsi, $mask, $ukuran);
        $gambarFormat($mask);
        $p = qr_penalti($mod, $ukuran);
        if ($p < $penaltiTerkecil) {
            $penaltiTerkecil = $p;
            $terbaik = $mod;
        }
    }
    return $terbaik;
}

function qr_terapkan_mask(&$mod, $fungsi, $mask, $ukuran)
{
    for ($y = 0; $y < $ukuran; $y++) {
        for ($x = 0; $x < $ukuran; $x++) {
            if ($fungsi[$y][$x]) {
                continue;
            }
            switch ($mask) {
                case 0: $balik = ($x + $y) % 2 === 0; break;
                case 1: $balik = $y % 2 === 0; break;
                case 2: $balik = $x % 3 === 0; break;
                case 3: $balik = ($x + $y) % 3 === 0; break;
                case 4: $balik = ((int) floor($x / 3) + (int) floor($y / 2)) % 2 === 0; break;
                case 5: $balik = ($x * $y % 2 + $x * $y % 3) === 0; break;
                case 6: $balik = (($x * $y % 2 + $x * $y % 3) % 2) === 0; break;
                default: $balik = ((($x + $y) % 2 + $x * $y % 3) % 2) === 0; break;
            }
            if ($balik) {
                $mod[$y][$x] = !$mod[$y][$x];
            }
        }
    }
}

function qr_penalti($mod, $ukuran)
{
    $hasil = 0;
    $gelap = 0;
    // Aturan 1 & 3 per baris dan per kolom
    for ($arah = 0; $arah < 2; $arah++) {
        for ($a = 0; $a < $ukuran; $a++) {
            $baris = array();
            for ($b = 0; $b < $ukuran; $b++) {
                $baris[] = $arah === 0 ? $mod[$a][$b] : $mod[$b][$a];
            }
            $run = 1;
            for ($b = 1; $b <= $ukuran; $b++) {
                if ($b < $ukuran && $baris[$b] === $baris[$b - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $hasil += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            // Pola mirip finder 1:1:3:1:1 dengan 4 putih di salah satu sisi
            $s = '';
            foreach ($baris as $m) {
                $s .= $m ? '1' : '0';
            }
            $s = '0000' . $s . '0000';
            $hasil += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
        }
    }
    // Aturan 2: blok 2x2 sewarna
    for ($y = 0; $y < $ukuran - 1; $y++) {
        for ($x = 0; $x < $ukuran - 1; $x++) {
            $c = $mod[$y][$x];
            if ($c === $mod[$y][$x + 1] && $c === $mod[$y + 1][$x] && $c === $mod[$y + 1][$x + 1]) {
                $hasil += 3;
            }
        }
    }
    // Aturan 4: keseimbangan gelap/terang
    foreach ($mod as $baris) {
        foreach ($baris as $m) {
            if ($m) {
                $gelap++;
            }
        }
    }
    $total = $ukuran * $ukuran;
    $k = (int) ceil(abs($gelap * 20 - $total * 10) / $total) - 1;
    $hasil += max(0, $k) * 10;
    return $hasil;
}

/**
 * Pilih tingkat koreksi tertinggi (H > Q > M > L) yang masih muat di QR
 * versi <= $versiMaks. Untuk QR kecil di kertas (+/- 24 mm), versi 10 ke bawah
 * (modul >= 0,37 mm) tetap mudah dipindai kamera HP dari hasil cetak.
 */
function qr_pilih_tingkat($teks, $versiMaks = 10)
{
    $n = strlen((string) $teks);
    foreach (array('H', 'Q', 'M', 'L') as $tingkat) {
        $bitPerlu = 4 + ($versiMaks <= 9 ? 8 : 16) + 8 * $n;
        if ($bitPerlu <= qr_jumlah_codeword_data($versiMaks, $tingkat) * 8) {
            return $tingkat;
        }
    }
    return 'L';
}

/**
 * Gambar QR ke FPDF di ($x, $y) dengan sisi $sisi mm (sudah termasuk zona
 * tenang $zonaTenang modul di setiap sisi; standar 4, boleh 2 kalau sekeliling
 * QR memang kosong/putih). Modul hitam yang berurutan dalam satu baris
 * digabung jadi satu persegi panjang supaya PDF tetap ringan.
 */
function qr_gambar_pdf($pdf, $teks, $x, $y, $sisi, $tingkat = 'auto', $zonaTenang = 4, $versiMaks = 10)
{
    if ($tingkat === 'auto') {
        $tingkat = qr_pilih_tingkat($teks, $versiMaks);
    }
    $m = qr_matriks($teks, $tingkat);
    $n = count($m);
    $modul = $sisi / ($n + 2 * $zonaTenang);
    $x0 = $x + $zonaTenang * $modul;
    $y0 = $y + $zonaTenang * $modul;
    $pdf->SetFillColor(0, 0, 0);
    for ($r = 0; $r < $n; $r++) {
        $c = 0;
        while ($c < $n) {
            if (!$m[$r][$c]) {
                $c++;
                continue;
            }
            $awal = $c;
            while ($c < $n && $m[$r][$c]) {
                $c++;
            }
            // Sedikit dilebihkan (0.01 mm) agar tidak muncul garis tipis antar-modul di layar
            $pdf->Rect($x0 + $awal * $modul, $y0 + $r * $modul, ($c - $awal) * $modul + 0.01, $modul + 0.01, 'F');
        }
    }
    $pdf->SetFillColor(255, 255, 255);
    return $n;
}
