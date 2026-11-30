<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 003 — روش‌های ورود: ردیف «Auth Methods» (پیش‌فرض: فقط LTI، مثل قبل) ساخته می‌شود.
 */
return function (): void {
    Setting::flushCache();
    Setting::seedMissing();
};
