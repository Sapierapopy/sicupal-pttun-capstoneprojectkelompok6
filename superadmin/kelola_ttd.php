<?php
/**
 * SICUPAL - superadmin/kelola_ttd.php
 *
 * Halaman ini sudah tidak dipakai lagi -- kelola tanda tangan cukup
 * lewat Superadmin > Data Pegawai > Edit (sudah ada field Tanda Tangan
 * di sana), supaya tidak ada 2 cara berbeda untuk hal yang sama.
 * Dibiarkan sebagai redirect saja untuk jaga-jaga kalau ada yang masih
 * bookmark link lama.
 */
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');
redirect('/superadmin/pegawai.php');