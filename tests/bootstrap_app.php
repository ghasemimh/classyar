<?php
/**
 * بارگذاری «همان‌طور که index.php واقعی انجام می‌دهد» و نه بیشتر.
 * اگر کنترلری require لازمش را فراموش کرده باشد، اینجا (برخلاف tests/bootstrap.php که چند مدل را از قبل بار می‌کند)
 * با «Class not found» دیده می‌شود.
 */
define('CLASSYAR_APP', true);
date_default_timezone_set('Asia/Tehran');
error_reporting(E_ALL);
ini_set('display_errors', '1');

$ROOT = dirname(__DIR__);
$CFG = new stdClass();
$MDL = new stdClass();
$LTI = new stdClass();
$CFG->dbhost = getenv('CY_TEST_DB_HOST') ?: 'localhost';
$CFG->dbname = getenv('CY_TEST_DB_NAME') ?: 'classyar_test';
$CFG->dbuser = getenv('CY_TEST_DB_USER') ?: 'cy';
$CFG->dbpass = getenv('CY_TEST_DB_PASS') !== false ? getenv('CY_TEST_DB_PASS') : 'cy';
$CFG->wwwroot = 'http://localhost/classyar';
$CFG->dataroot = getenv('CY_DATAROOT') ?: (sys_get_temp_dir() . '/classyar_test_data_' . getmypid());
$CFG->debug = true;
$MDL->wwwroot = 'http://localhost/moodle';
$MDL->token = 'test';

$GLOBALS['CLASSYAR_LEGACY'] = ['CFG' => [], 'MDL' => [], 'LTI' => []];
require_once $ROOT . '/app/defaults.php';
require_once $ROOT . '/app/services/bootstrap.php';
require_once $ROOT . '/app/models/db.php';
require_once $ROOT . '/app/services/migrator.php';
require_once $ROOT . '/app/models/setting.php';
require_once $ROOT . '/app/core/ui.php';
require_once $ROOT . '/app/services/permissions.php';
require_once $ROOT . '/app/services/theme.php';
require_once $ROOT . '/app/services/nav.php';
require_once $ROOT . '/app/services/security.php';
require_once $ROOT . '/app/services/activityLog.php';
require_once $ROOT . '/app/core/view.php';
require_once $ROOT . '/app/core/controller.php';
require_once $ROOT . '/app/controllers/auth.php';
require_once $ROOT . '/app/core/router.php';
require_once $ROOT . '/app/core/routes.php';
