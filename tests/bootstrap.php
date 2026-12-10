<?php
/**
 * راه‌اندازی مشترک تست‌ها (CLI).
 *
 * دیتابیس تست با متغیرهای محیطی تنظیم می‌شود (پیش‌فرض‌ها برای توسعه‌ی محلی):
 *   CY_TEST_DB_HOST, CY_TEST_DB_NAME, CY_TEST_DB_USER, CY_TEST_DB_PASS
 * هشدار: جدول‌های این دیتابیس در هر اجرا پاک می‌شوند؛ هرگز آن را روی دیتابیس واقعی نگذار.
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
$CFG->dataroot = sys_get_temp_dir() . '/classyar_test_data_' . getmypid();
$CFG->debug = true;
$MDL->wwwroot = 'http://localhost/moodle';
$MDL->token = 'test';

$GLOBALS['CLASSYAR_LEGACY'] = ['CFG' => [], 'MDL' => [], 'LTI' => []];   // مثل index.php: عکس از config.php (در تست خالی)
require_once $ROOT . '/app/defaults.php';
require_once $ROOT . '/app/services/logger.php';
require_once $ROOT . '/tests/lib.php';

require_once $ROOT . '/app/models/db.php';
require_once $ROOT . '/app/services/migrator.php';
require_once $ROOT . '/app/models/setting.php';
require_once $ROOT . '/app/models/term.php';
require_once $ROOT . '/app/models/student.php';
require_once $ROOT . '/app/models/enroll.php';
require_once $ROOT . '/tests/db.php';
