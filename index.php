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

require_once __DIR__ . '/app/config.php';      // فقط اطلاعات دیتابیس (نصب‌های قدیمی: مقدارهای دیگر هم؛ در اولین اجرا به DB منتقل می‌شوند)
// عکس از مقدارهای صریحِ config.php، پیش از اعمال پیش‌فرض‌ها؛ مهاجرت ۰۰۴ آن‌ها را یک‌بار به دیتابیس می‌برد.
$GLOBALS['CLASSYAR_LEGACY'] = [
    'CFG' => isset($CFG) && is_object($CFG) ? get_object_vars($CFG) : [],
    'MDL' => isset($MDL) && is_object($MDL) ? get_object_vars($MDL) : [],
    'LTI' => isset($LTI) && is_object($LTI) ? get_object_vars($LTI) : [],
];
require_once __DIR__ . '/app/defaults.php';    // ثابت‌ها و پیش‌فرض‌ها
require_once __DIR__ . '/app/services/bootstrap.php';

Bootstrap::errors();                            // خطاها فقط در data/logs (مگر $CFG->debug)

require_once __DIR__ . '/app/models/db.php';
require_once __DIR__ . '/app/services/migrator.php';
require_once __DIR__ . '/app/models/setting.php';
require_once __DIR__ . '/app/core/ui.php';
require_once __DIR__ . '/app/services/permissions.php';
require_once __DIR__ . '/app/services/theme.php';
require_once __DIR__ . '/app/services/nav.php';
require_once __DIR__ . '/app/services/security.php';
require_once __DIR__ . '/app/services/activityLog.php';
require_once __DIR__ . '/app/core/view.php';
require_once __DIR__ . '/app/core/controller.php';
require_once __DIR__ . '/app/controllers/auth.php';

require_once __DIR__ . '/app/services/compression.php';
Compression::start();                           // gzip پاسخ‌ها (اگر zlib هست و مرورگر می‌پذیرد؛ خاموش‌کردن: $CFG->compress = false)

Bootstrap::database();                          // ساخت جدول/مهاجرت خودکار + اعمال تنظیمات دیتابیس
Security::headers();                            // هدرهای امنیتی (بعد از خواندن آدرس مودل از DB)

Auth::auth();
SessionLock::releaseForRequest(Auth::currentPath());   // قفل سشن پیش از کنترلر آزاد می‌شود؛ نویسنده‌ها دوباره باز می‌کنند

require_once __DIR__ . '/app/core/router.php';
require_once __DIR__ . '/app/core/routes.php';

Router::dispatch();
