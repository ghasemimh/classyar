<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** 008 — تنظیمات پشتیبان روزانه (فعال‌بودن، تعداد نگه‌داری، ساعت) با پیش‌فرض‌های امن (خاموش، ۷ نسخه، ساعت ۳). */
return function (): void {
    Setting::flushCache();
    Setting::seedMissing();
};
