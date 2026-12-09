<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * تنظیمات مخصوص این نصب — این فایل را به config.php کپی و پر کنید
 * (یا بگذارید نصب‌کننده‌ی وبی آن را بسازد: فقط آدرس سایت را باز کنید).
 *
 * فقط مقدارهایی که در هر نصب فرق می‌کنند یا محرمانه‌اند اینجا هستند.
 * ثابت‌ها و پیش‌فرض‌ها: app/defaults.php   |   تنظیمات قابل ویرایش توسط مدیر: «تنظیمات» در خود برنامه
 * آپدیتر به این فایل دست نمی‌زند.
 */

$CFG = new stdClass();
$MDL = new stdClass();
$LTI = new stdClass();

// ---------------------------------------------------------------- دیتابیس
$CFG->dbhost = 'localhost';
$CFG->dbname = '';          // FILL
$CFG->dbuser = '';          // FILL
$CFG->dbpass = '';          // FILL
// $CFG->dbport = 3306;

// ---------------------------------------------------------------- آدرس کلاسیار
// آدرس کامل، بدون «/» آخر؛ مثل https://classyar.example.ir  یا  https://example.ir/classyar
$CFG->wwwroot = '';         // FILL
// $CFG->sessionname = 'classyar';   // اگر چند نصب روی یک دامنه دارید، برای هرکدام متفاوت بگذارید
// $CFG->debug = false;              // true فقط هنگام توسعه (نمایش خطا روی صفحه)

// ---------------------------------------------------------------- مودل (وب‌سرویس)
$MDL->wwwroot = '';         // FILL: آدرس مودل بدون «/» آخر
$MDL->token   = '';         // FILL: توکن وب‌سرویس مودل
// $MDL->verify_ssl = true;
// $MDL->ca_bundle  = '';   // مثلاً C:/xampp/php/extras/ssl/cacert.pem

// ---------------------------------------------------------------- ورود با LTI 1.3
// از مودل: Site administration ← Plugins ← Activity modules ← External tool ← Manage tools ← View configuration details
$LTI->client_id     = '';   // FILL
$LTI->deployment_id = '';   // FILL
// $LTI->autocreate_students = false;   // true = هر کاربر ناشناسِ مودل خودکار دانش‌آموز شود

// ---- اختیاری: پیامک مالی با sms.ir (پنل ← کلیدهای API)
// $CFG->sms_api_key = '';   // کلید API
// $CFG->sms_line    = 0;    // شمارهٔ خط ارسال
