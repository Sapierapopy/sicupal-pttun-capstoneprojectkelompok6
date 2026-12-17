<?php
// Form login kini ada di halaman depan (index.php). File ini dipertahankan
// supaya tautan/bookmark lama tetap berfungsi.
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
redirect('/index.php');