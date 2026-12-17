<?php


define('SICUPAL_APP', true);

$ROOT = dirname(dirname(__FILE__));

require_once $ROOT . '/config/config.php';
require_once $ROOT . '/config/database.php';


if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
    try {
        get_db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    } catch (Exception $e) {
        error_log('SICUPAL buffered query: ' . $e->getMessage());
    }
}

require_once $ROOT . '/includes/session.php';
require_once $ROOT . '/includes/csrf.php';
require_once $ROOT . '/includes/functions.php';
require_once $ROOT . '/includes/skema.php';
require_once $ROOT . '/includes/fitur.php';
require_once $ROOT . '/includes/notif_wa.php';
require_once $ROOT . '/layouts/signature_pad.php';
require_once $ROOT . '/includes/password_compat.php';
require_once $ROOT . '/includes/auth.php';
require_once $ROOT . '/includes/permissions.php';
require_once $ROOT . '/includes/aksi_cuti.php';


sicupal_pastikan_skema();

sicupal_session_start();

unset($ROOT);
