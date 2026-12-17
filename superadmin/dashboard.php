<?php
require_once dirname(__FILE__) . '/../includes/bootstrap.php';
require_role('superadmin');
redirect('/pegawai/dashboard.php');
