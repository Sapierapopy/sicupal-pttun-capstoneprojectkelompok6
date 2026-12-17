<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('ketua');
redirect('/pegawai/dashboard.php');
