<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * پیش‌فرض‌های ورود با LTI 1.3 (مودل = Platform، کلاسیار = Tool)
 *
 * ⚠️ این فایل جزو کد برنامه است و آپدیتر آن را بازنویسی می‌کند. هیچ مقدار مخصوص سایت خودت را اینجا ننویس.
 * مقادیر مخصوص هر نصب (client_id، deployment_id و …) را در app/config.php و *قبل از* فراخوانی این فایل
 * بنویس؛ این فایل فقط مقدارهایی را پر می‌کند که در config.php تعیین نشده باشند.
 */

global $LTI;
if (!isset($LTI) || !is_object($LTI)) {
    $LTI = new stdClass();
}

// ---------- مقادیر مودل (در config.php تنظیم کن؛ از «View configuration details» ابزار در مودل) ----------
$LTI->issuer        ??= $MDL->wwwroot;                       // Platform ID (معمولاً همان آدرس مودل)
$LTI->client_id     ??= '';                                  // Client ID
$LTI->deployment_id ??= '';                                  // Deployment ID
$LTI->auth_url      ??= $MDL->wwwroot . '/mod/lti/auth.php';   // Authentication request URL
$LTI->jwks_url      ??= $MDL->wwwroot . '/mod/lti/certs.php';  // Public keyset URL

// ---------- آدرس‌های برنامه (همین‌ها را در فرم مودل وارد کن) ----------
$LTI->login_url  = $CFG->wwwroot . '/lti/login';    // Initiate login URL
$LTI->launch_url = $CFG->wwwroot . '/lti/launch';   // Redirection URI(s)

// ---------- رفتار (هرکدام را بخواهی در config.php تغییر بده) ----------
$LTI->autocreate_students ??= true;    // کاربر ناشناس مودل خودکار «دانش‌آموز» شود؟ (false = باید ادمین ثبتش کند)
$LTI->require_binding     ??= true;    // اتصال state به مرورگر (کوکی). فقط روی HTTP محلی false کن.
$LTI->state_ttl           ??= 300;     // عمر state ورود (ثانیه)
$LTI->leeway              ??= 60;      // تلورانس ساعت سرورها (ثانیه)
$LTI->session_idle        ??= 7200;    // بی‌فعالیتی مجاز (ثانیه)
$LTI->session_absolute    ??= 28800;   // حداکثر عمر یک ورود (ثانیه)
$LTI->moodle_entry_url    ??= $MDL->wwwroot;   // لینکی که در صفحه‌ی «ورود از مودل» نمایش داده می‌شود

// ---------- ارتباط با مودل (هم برای کلید عمومی LTI و هم برای API وب‌سرویس) ----------
$MDL->verify_ssl ??= true;   // فقط برای تست محلی false کن
$MDL->ca_bundle  ??= '';     // مثلاً 'C:/xampp/php/extras/ssl/cacert.pem'
$MDL->login_service ??= 'moodle_mobile_app';   // سرویس صدور توکن برای ورود با رمز مودل (/login/token.php)

// جدول state
$CFG->ltistatestable ??= 'lti_states';
