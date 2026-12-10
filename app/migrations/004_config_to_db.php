<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 004 — تنظیمات مودل، LTI، پیامک، آدرس سایت و debug از config.php به دیتابیس منتقل می‌شود.
 * مقدارهای صریحِ config.php (عکس گرفته‌شده در index.php پیش از اعمال پیش‌فرض‌ها) یک‌بار در DB ذخیره می‌شوند؛
 * از آن به بعد DB مرجع است و config.php فقط اطلاعات دیتابیس را لازم دارد.
 */
return function (): void {
    if (!isset($GLOBALS['CLASSYAR_LEGACY'])) {
        // بدون عکس config.php مقدارهای قدیمی گم می‌شد؛ مهاجرت اجرا نمی‌شود و درخواست بعدی دوباره تلاش می‌کند.
        throw new RuntimeException('legacy config snapshot is missing');
    }
    Setting::flushCache();
    Setting::seedMissing();
};
