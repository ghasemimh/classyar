<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 011 — تنظیم‌های همگام‌سازی پس‌زمینه‌ی کاربران و فشرده‌سازی (3.9.0، فاز ۲).
 * جدول تازه‌ای ندارد؛ فقط تنظیم‌های پیش‌فرض را در دیتابیس ثبت می‌کند. idempotent است.
 */
return function (): void {
    Setting::flushCache();
    Setting::seedMissing();
};
