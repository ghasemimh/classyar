<?php
/**
 * پشتیبان روزانهٔ خودکار با cron (مطمئن‌تر از اجرای تنبل داخل درخواست‌های وب).
 *
 *   php tools/backup-cron.php            فقط اگر «پشتیبان روزانه» در صفحهٔ پشتیبان‌ها روشن و سررسید باشد می‌سازد
 *   php tools/backup-cron.php --force    بی‌توجه به روشن‌بودن و سررسید، همین حالا یک پشتیبان روزانه می‌سازد
 *
 * نمونهٔ cron (هر ساعت؛ فقط یک‌بار در روز واقعاً چیزی ساخته می‌شود):
 *   0 * * * *  php /مسیر/classyar/tools/backup-cron.php >> /مسیر/classyar/data/logs/cron.log 2>&1
 *
 * خروجی: ۰ = موفق یا نیازی نبود، ۱ = پشتیبان‌گیری شکست خورد، ۲ = برنامه نصب/آماده نیست.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLASSYAR_APP', true);
date_default_timezone_set('Asia/Tehran');
$root = dirname(__DIR__);

if (!is_file($root . '/app/config.php')) {
    fwrite(STDERR, "برنامه هنوز نصب نشده است (app/config.php وجود ندارد).\n");
    exit(2);
}

require_once $root . '/app/config.php';
$GLOBALS['CLASSYAR_LEGACY'] = [
    'CFG' => isset($CFG) && is_object($CFG) ? get_object_vars($CFG) : [],
    'MDL' => isset($MDL) && is_object($MDL) ? get_object_vars($MDL) : [],
    'LTI' => isset($LTI) && is_object($LTI) ? get_object_vars($LTI) : [],
];
require_once $root . '/app/defaults.php';
require_once $root . '/app/services/bootstrap.php';
require_once $root . '/app/models/db.php';
require_once $root . '/app/services/migrator.php';
require_once $root . '/app/models/setting.php';
require_once $root . '/app/services/backup.php';

try {
    Migrator::ensureCurrent();
    Setting::applyToConfig();
    $force = in_array('--force', array_slice($argv ?? [], 1), true);
    $res = Backup::runDaily($force);
} catch (Throwable $e) {
    Logger::exception($e, 'backup-cron');
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] خطا: ' . Logger::redact($e->getMessage()) . "\n");
    exit(2);
}

echo '[' . date('Y-m-d H:i:s') . '] ' . $res['message'] . "\n";
exit($res['ok'] ? 0 : 1);
