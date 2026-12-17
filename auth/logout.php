<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';

auth_logout();

// Perlu session baru untuk menampung flash message di halaman login
sicupal_session_start();
flash_set('success', 'Anda berhasil keluar.');
redirect('/index.php');