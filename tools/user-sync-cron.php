<?php
/**
 * همگام‌سازی کاربران با مودل از خط فرمان (cron) — 3.9.0.
 *
 *   php tools/user-sync-cron.php            یک اجرا با بودجه‌ی زمانی عادی (۲۰ ثانیه)
 *   php tools/user-sync-cron.php --all      تا تمام‌شدن همه‌ی کاربران (برای پر کردن اولیه‌ی کش)
 *   php tools/user-sync-cron.php --status   فقط وضعیت
 *
 * نمونه cron (هر ۱۵ دقیقه):  *​/15 * * * * php /path/to/classyar/tools/user-sync-cron.php >/dev/null 2>&1
 * روی سرورهایی که fastcgi_finish_request ندارند (mod_php) فقط cron امن است؛ اجرای تنبل آنجا خاموش می‌ماند.
 * خروجی: ۰ موفق یا چیزی برای انجام نبود، ۱ شکست مودل، ۲ برنامه آماده نیست.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLASSYAR_APP', true);
date_default_timezone_set('Asia/Tehran');
$root = dirname(__DIR__);

if (!is_file($root . '/app/config.php')) {
    fwrite(STDERR, "برنامه هنوز نصب نشده است.\n");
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
require_once $root . '/app/services/userSync.php';

try {
    Migrator::ensureCurrent();
    Setting::applyToConfig();

    if (in_array('--status', $argv, true)) {
        $st = UserSync::state();
        $set = UserSync::settings();
        echo 'فعال: ' . ($set['enabled'] ? 'بله' : 'خیر') . ' | فاصله: ' . $set['interval'] . " دقیقه | دسته: " . $set['batch'] . "\n";
        echo 'مانده برای همگام‌سازی: ' . UserSync::pendingCount() . "\n";
        echo 'آخرین اجرا: ' . (isset($st['last_run']) ? date('Y-m-d H:i', (int)$st['last_run']) : '—') . ' | ' . (string)($st['last_message'] ?? '') . "\n";
        exit(0);
    }
    if (!UserSync::moodleConfigured()) {
        fwrite(STDERR, "آدرس یا توکن مودل تنظیم نشده است.\n");
        exit(2);
    }
    $res = UserSync::run(in_array('--all', $argv, true));
    echo ($res['ran'] ? ($res['ok'] ? 'OK' : 'FAIL') : 'SKIP') . ": {$res['message']} | به‌روز={$res['updated']} ناموجود={$res['missing']} مانده={$res['remaining']}\n";
    exit($res['ok'] ? 0 : 1);
} catch (Throwable $e) {
    Logger::exception($e, 'user-sync-cron');
    fwrite(STDERR, 'خطا: ' . Logger::redact($e->getMessage()) . "\n");
    exit(2);
}
