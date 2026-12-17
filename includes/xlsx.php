<?php
/**
 * SICUPAL - includes/xlsx.php
 *
 * Penulis file Excel .xlsx ASLI yang ringan (tanpa library pihak ketiga,
 * cukup ekstensi ZipArchive bawaan PHP). Dipakai untuk unduhan Laporan Cuti
 * & Sisa Cuti supaya hasilnya langsung rapi saat dibuka di Excel: judul,
 * header berwarna, garis tabel, lebar kolom, teks terbungkus, NIP tidak
 * berubah jadi 1,98E+17, baris judul tabel tetap terlihat saat digulir.
 * Kompatibel PHP 5.4.
 */

if (!defined('SICUPAL_APP')) {
    exit('Akses langsung tidak diizinkan.');
}

class XlsxSederhana
{
    // Gaya sel (indeks cellXfs di styles.xml)
    const BIASA = 0;
    const JUDUL = 1;
    const SUBJUDUL = 2;
    const HEADER = 3;
    const TEKS = 4;
    const TENGAH = 5;
    const ANGKA = 6;
    const NIHIL = 7;
    const TOTAL_LABEL = 8;
    const TOTAL_ANGKA = 9;
    const KECIL = 10;
    const TEBAL = 11;
    const TEKS_TENGAH_POLOS = 12;
    const TEBAL_TENGAH = 13;

    private $judulSheet;
    private $baris = array();      // nomorBaris => array(kolom => array(nilai, gaya))
    private $tinggi = array();     // nomorBaris => tinggi (pt)
    private $gabung = array();     // "A1:M1"
    private $lebar = array();      // kolom (1-based) => lebar
    private $bekuBaris = 0;
    private $barisAktif = 0;
    private $orientasiLandscape = true;

    public function __construct($judulSheet = 'Laporan')
    {
        $this->judulSheet = substr(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $judulSheet), 0, 31);
    }

    public static function huruf($kolom)
    {
        $s = '';
        while ($kolom > 0) {
            $m = ($kolom - 1) % 26;
            $s = chr(65 + $m) . $s;
            $kolom = (int) (($kolom - $m) / 26);
        }
        return $s;
    }

    public function setLebar($daftar)
    {
        foreach ($daftar as $i => $w) {
            $this->lebar[$i + 1] = $w;
        }
    }

    public function bekukanSampaiBaris($baris)
    {
        $this->bekuBaris = (int) $baris;
    }

    public function potret()
    {
        $this->orientasiLandscape = false;
    }

    /** Tambah 1 baris. $sel = array of nilai, atau array(nilai, gaya). Kembalikan nomor baris. */
    public function tambahBaris($sel = array(), $gayaDefault = self::TEKS, $tinggi = null)
    {
        $this->barisAktif++;
        $r = $this->barisAktif;
        $this->baris[$r] = array();
        $k = 1;
        foreach ($sel as $s) {
            if (is_array($s)) {
                $this->baris[$r][$k] = array($s[0], isset($s[1]) ? $s[1] : $gayaDefault);
            } else {
                $this->baris[$r][$k] = array($s, $gayaDefault);
            }
            $k++;
        }
        if ($tinggi !== null) {
            $this->tinggi[$r] = $tinggi;
        }
        return $r;
    }

    public function barisKosong()
    {
        return $this->tambahBaris(array());
    }

    /** Gabungkan sel dari kolom $k1 s/d $k2 pada baris $r (kolom 1-based). */
    public function gabung($r, $k1, $k2, $r2 = null)
    {
        $this->gabung[] = self::huruf($k1) . $r . ':' . self::huruf($k2) . ($r2 === null ? $r : $r2);
    }

    /** Beri gaya ke sel kosong dalam rentang (supaya garis tabel gabungan tetap utuh). */
    public function isiGaya($r, $k1, $k2, $gaya)
    {
        for ($k = $k1; $k <= $k2; $k++) {
            if (!isset($this->baris[$r][$k])) {
                $this->baris[$r][$k] = array('', $gaya);
            }
        }
    }

    private static function x($s)
    {
        $s = (string) $s;
        $s = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s);
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function xmlSheet()
    {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';
        if ($this->bekuBaris > 0) {
            $o .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $this->bekuBaris . '" topLeftCell="A' . ($this->bekuBaris + 1)
                . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        }
        $o .= '<sheetFormatPr defaultRowHeight="15"/>';
        if ($this->lebar) {
            $o .= '<cols>';
            foreach ($this->lebar as $k => $w) {
                $o .= '<col min="' . $k . '" max="' . $k . '" width="' . $w . '" customWidth="1"/>';
            }
            $o .= '</cols>';
        }
        $o .= '<sheetData>';
        foreach ($this->baris as $r => $sel) {
            $o .= '<row r="' . $r . '"' . (isset($this->tinggi[$r]) ? ' ht="' . $this->tinggi[$r] . '" customHeight="1"' : '') . '>';
            ksort($sel);
            foreach ($sel as $k => $isi) {
                $ref = self::huruf($k) . $r;
                list($nilai, $gaya) = $isi;
                if ($nilai === null || $nilai === '') {
                    $o .= '<c r="' . $ref . '" s="' . $gaya . '"/>';
                } elseif (is_int($nilai) || is_float($nilai)) {
                    $o .= '<c r="' . $ref . '" s="' . $gaya . '"><v>' . $nilai . '</v></c>';
                } else {
                    $o .= '<c r="' . $ref . '" s="' . $gaya . '" t="inlineStr"><is><t xml:space="preserve">' . self::x($nilai) . '</t></is></c>';
                }
            }
            $o .= '</row>';
        }
        $o .= '</sheetData>';
        if ($this->gabung) {
            $o .= '<mergeCells count="' . count($this->gabung) . '">';
            foreach ($this->gabung as $g) {
                $o .= '<mergeCell ref="' . $g . '"/>';
            }
            $o .= '</mergeCells>';
        }
        $o .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . ($this->orientasiLandscape ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
        return $o;
    }

    private static function xmlStyles()
    {
        $tipis = '<left style="thin"><color rgb="FF9AA8BF"/></left><right style="thin"><color rgb="FF9AA8BF"/></right><top style="thin"><color rgb="FF9AA8BF"/></top><bottom style="thin"><color rgb="FF9AA8BF"/></bottom><diagonal/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="7">'
            . '<font><sz val="10"/><name val="Arial"/></font>'                                     // 0 biasa
            . '<font><b/><sz val="14"/><color rgb="FF0D2757"/><name val="Arial"/></font>'           // 1 judul
            . '<font><i/><sz val="9"/><color rgb="FF5B6B85"/><name val="Arial"/></font>'            // 2 subjudul/kecil
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'           // 3 header
            . '<font><b/><sz val="10"/><color rgb="FF5B6B85"/><name val="Arial"/></font>'           // 4 nihil
            . '<font><b/><sz val="10"/><color rgb="FF0D2757"/><name val="Arial"/></font>'           // 5 tebal navy
            . '<font><b/><sz val="11"/><color rgb="FF0D2757"/><name val="Arial"/></font>'           // 6 subjudul tebal
            . '</fonts>'
            . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0D2757"/><bgColor indexed="64"/></patternFill></fill>'   // 2 navy
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F4F8"/><bgColor indexed="64"/></patternFill></fill>'   // 3 abu muda
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE3EDFF"/><bgColor indexed="64"/></patternFill></fill>'   // 4 biru muda
            . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>' . $tipis . '</border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="14">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                                                         // 0 BIASA
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'   // 1 JUDUL
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 2 SUBJUDUL
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 3 HEADER
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>' // 4 TEKS
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top" wrapText="1"/></xf>' // 5 TENGAH
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>' // 6 ANGKA
            . '<xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 7 NIHIL
            . '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>' // 8 TOTAL_LABEL
            . '<xf numFmtId="1" fontId="5" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 9 TOTAL_ANGKA
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top"/></xf>' // 10 KECIL
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>' // 11 TEBAL
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 12 TEKS_TENGAH_POLOS
            . '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 13 TEBAL_TENGAH
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** Simpan ke file; kembalikan true/false. */
    public function simpan($path)
    {
        if (!class_exists('ZipArchive')) {
            return false;
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::x($this->judulSheet) . '</dc:title><dc:creator>SICUPAL</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created></cp:coreProperties>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::x($this->judulSheet) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\'' . self::x($this->judulSheet) . '\'!$1:$' . max(1, $this->bekuBaris) . '</definedName></definedNames>'
            . '</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', self::xmlStyles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->xmlSheet());
        return $zip->close();
    }

    /** Kirim ke browser sebagai unduhan lalu exit. */
    public function unduh($namaFile)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if (!$this->simpan($tmp)) {
            exit('Gagal membuat file Excel (ekstensi PHP ZipArchive belum aktif di server).');
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $namaFile) . '"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: max-age=0');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
}
