<?php
define('CLASSYAR_APP', true);
ob_start();

// Force Tehran timezone to avoid UTC offsets in timestamp calculations.
date_default_timezone_set('Asia/Tehran');

// هنوز نصب نشده؟ (فایل تنظیمات وجود ندارد) → نصب‌کننده‌ی وبی
if (!is_file(__DIR__ . '/app/config.php')) {
    require_once __DIR__ . '/app/installer/installer.php';
    Installer::run();
    exit;
}

require_once __DIR__ . '/app/config.php';      // مقدارهای مخصوص این نصب
require_once __DIR__ . '/app/defaults.php';    // ثابت‌ها و پیش‌فرض‌ها
require_once __DIR__ . '/app/services/bootstrap.php';

Bootstrap::errors();                            // خطاها فقط در data/logs (مگر $CFG->debug)

require_once __DIR__ . '/app/models/db.php';
require_once __DIR__ . '/app/services/migrator.php';
require_once __DIR__ . '/app/models/setting.php';
require_once __DIR__ . '/app/controllers/auth.php';

Bootstrap::database();                          // ساخت جدول/مهاجرت خودکار + اعمال تنظیمات دیتابیس

Auth::auth();

require_once __DIR__ . '/app/core/router.php';
require_once __DIR__ . '/app/core/routes.php';

Router::dispatch();
