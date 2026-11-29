<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 002 — تنظیمات سامانه در دیتابیس
 * ردیف‌های ناموجود جدول settings با پیش‌فرض ساخته می‌شوند؛ در نصب‌های قدیمی مقدارِ فعلیِ
 * config.php (عنوان سایت، سال تأسیس، …) به دیتابیس منتقل می‌شود تا چیزی عوض نشود.
 */
return function (): void {
    Setting::flushCache();
    Setting::seedMissing();
};
