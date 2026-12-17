<?php
/**
 * SICUPAL - q/?KODE  (v2.17)
 * Alamat pendek untuk QR tanda tangan di formulir cuti. Isinya sama dengan
 * ttd.php?k=KODE; dibuat pendek supaya QR kecil di formulir mudah dipindai.
 */
$_GET['k'] = isset($_SERVER['QUERY_STRING']) ? rawurldecode($_SERVER['QUERY_STRING']) : '';
require dirname(__FILE__) . '/../ttd.php';
