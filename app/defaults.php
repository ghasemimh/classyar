<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * مقادیر پیش‌فرض و ثابت‌های برنامه
 *
 * ⚠️ این فایل جزو کد برنامه است و آپدیتر آن را بازنویسی می‌کند؛ ویرایشش نکن.
 * فقط مقدارهای مخصوص هر نصب (دیتابیس، آدرس‌ها، توکن مودل، کلیدهای LTI) در app/config.php می‌آیند.
 * هر مقداری که در config.php نوشته شده باشد بر پیش‌فرض این فایل مقدم است؛
 * مقدارهای قابل تنظیم توسط مدیر (نام سایت، زنگ‌ها، …) هم از «تنظیمات» در دیتابیس خوانده می‌شوند.
 */

require_once __DIR__ . '/services/flash.php';

/** فقط کلیدهایی را که هنوز تعیین نشده‌اند پر می‌کند. */
if (!function_exists('classyar_defaults')) {
    function classyar_defaults(object $target, array $defaults): void {
        foreach ($defaults as $key => $value) {
            if (!property_exists($target, $key)) {
                $target->$key = $value;
            }
        }
    }
}

global $CFG, $MDL, $MSG, $LTI;
foreach (['CFG', 'MDL', 'MSG', 'LTI'] as $__obj) {
    if (!isset($$__obj) || !is_object($$__obj)) {
        $$__obj = new stdClass();
    }
}
unset($__obj);

// ---------------------------------------------------------------- مسیرها و دیتابیس
/** آدرس سایت را از درخواست حدس می‌زند (فقط تا زمانی که دیتابیس هنوز خوانده نشده؛ مقدار قطعی در تنظیمات است). */
function classyar_detect_wwwroot(): string {
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        return '';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $dir = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : rtrim($dir, '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

$CFG->wwwroot = rtrim((string)($CFG->wwwroot ?? ''), '/');
if ($CFG->wwwroot === '') {
    $CFG->wwwroot = classyar_detect_wwwroot();
}
/*
 * مسیر پایهٔ روتر باید همیشه با مسیر «واقعی» درخواست بخواند، نه با «آدرس سایت»ِ ذخیره‌شده در DB؛
 * وگرنه یک آدرس اشتباه در تنظیمات همهٔ صفحه‌ها (حتی خود تنظیمات) را ۴۰۴ می‌کرد و راه اصلاح نمی‌ماند.
 */
if (!isset($CFG->routerbasepath)) {
    $script = !empty($_SERVER['HTTP_HOST']) ? (string)($_SERVER['SCRIPT_NAME'] ?? '') : '';   // فقط در درخواست وب (نه CLI/تست)
    $dir = $script !== '' ? str_replace('\\', '/', dirname($script)) : (string)parse_url($CFG->wwwroot, PHP_URL_PATH);
    $CFG->routerbasepath = ($dir === '' || $dir === '.' || $dir === '/') ? '/' : rtrim($dir, '/');
}
$MDL->wwwroot ??= '';
$MDL->token   ??= '';

classyar_defaults($CFG, [
    'dbtype'      => 'mysql',
    'dbhost'      => 'localhost',
    'dbport'      => 3306,
    'dbcharset'   => 'utf8mb4',
    'dbcollation' => 'utf8mb4_unicode_ci',

    'dataroot'    => __DIR__ . '/../data',
    'assets'      => $CFG->wwwroot . '/app/views/assets',
    'sessionname' => 'classyar',
    // مسیر برنامه روی دامنه؛ از آدرس سایت به‌دست می‌آید (مثلاً «/classyar» یا «/»).
    'routerbasepath' => (rtrim((string)parse_url($CFG->wwwroot, PHP_URL_PATH), '/') ?: '/'),
    'directorypermissions' => 0775,

    // false = خطاها فقط در لاگ؛ true = نمایش روی صفحه (فقط برای توسعه)
    'debug'       => false,
    // اجرای خودکار مهاجرت‌های دیتابیس بعد از هر آپدیت/تغییر نسخه
    'automigrate' => true,
]);
classyar_defaults($CFG, [
    'sessionpath' => $CFG->dataroot . '/sessions',
    'logpath'     => $CFG->dataroot . '/logs',
    'backuppath'  => $CFG->dataroot . '/backups',
]);

// ---------------------------------------------------------------- نام جدول‌ها
classyar_defaults($CFG, [
    'categoriestable'    => 'categories',
    'classestable'       => 'classes',
    'coursestable'       => 'courses',
    'enrollstable'       => 'enrolls',
    'prerequisitestable' => 'prerequisites',
    'prerequisiterequeststable' => 'prerequisite_requests',
    'termgradewindowstable' => 'term_grade_windows',
    'studenttermwindowstable' => 'student_term_windows',
    'roomstable'         => 'rooms',
    'settingstable'      => 'settings',
'permissionstable'  => 'permissions',
    'backupstable'       => 'backups',
    'userprofilestable'  => 'user_profiles',
    'localadminstable'   => 'local_admins',
    'activitylogtable'   => 'activity_log',
    'syncerrorstable'    => 'sync_errors',
    'notificationstable' => 'notifications',
    'notificationreadstable' => 'notification_reads',
    'messagestable'      => 'messages',
    'studentstable'      => 'students',
    'teacherstable'      => 'teachers',
    'teacherclassestable'=> 'teacher_class',
    'termstable'         => 'terms',
    'userstable'         => 'users',
]);

// ---------------------------------------------------------------- متن و مقدارهای پیش‌فرض سایت
// (بعد از نصب از «تنظیمات ← عمومی» قابل تغییرند و از دیتابیس خوانده می‌شوند.)
classyar_defaults($CFG, [
    'defaultenglish'               => 4110,   // Eng STARTER
    'yearofestablishmentiran'      => 1334,   // سال تأسیس مدرسه (شمسی)
    'yearofestablishmentgregorian' => 1955,   // سال تأسیس مدرسه (میلادی)
    'sitetitle'                    => 'کلاسیار',
    'sitename'                     => 'کلاسیار',
    'sitedescription'              => 'سامانه مدیریت پویش',
]);
classyar_defaults($CFG, [
    'siteiconurl' => ($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/views/assets/images/site-icon.png')),
]);

// ---------------------------------------------------------------- وب‌سرویس‌های مودل
classyar_defaults($MDL, [
    'getUsers'               => 'core_user_get_users',  // search for users matching the parameters
    'getUsersByField'        => 'core_user_get_users_by_field',  // Retrieve users' information for a specified unique field
    'createUsers'            => 'core_user_create_users',  // Create users
    'createCourses'          => 'core_course_create_courses',  // Create new courses
    'getCourses'             => 'core_course_get_courses',  // Return course details
    'getCoursesByField'      => 'core_course_get_courses_by_field',  // Get courses matching a specific field (id/s, shortname, idnumber, category)
    'updateCourses'          => 'core_course_update_courses',  // Update courses
    'createCategories'       => 'core_course_create_categories',  // Create categories
    'updateCategories'       => 'core_course_update_categories',  // Update categories
    'getGradeTree'           => 'core_grades_get_grade_tree',  // Get gradebook tree
    'createGradeCategories'  => 'core_grades_create_gradecategories',  // Create grade categories
    'defaultParentCategoryId'=> 1,  // Parent category for terms in Moodle
    'teacherRoleId'          => 3,  // Teacher role id in Moodle (usually editingteacher)
    'studentRoleId'          => 5,  // Student role id in Moodle (usually student)
    'getEnrolledUsers'       => 'core_enrol_get_enrolled_users',  // Get enrolled users by course id
    'enrollUsers'            => 'enrol_manual_enrol_users',  // Manual enrol users
    'unenrolUsers'           => 'enrol_manual_unenrol_users',  // Manual unenrol users
    'deleteCourses'          => 'core_course_delete_courses',  // Delete courses
    'assignRoles'            => 'core_role_assign_roles',  // Fallback role assignment
]);

// ---------------------------------------------------------------- پیام‌ها
classyar_defaults($MSG, [
    'pagenotfound'                   => 'صفحه‌ای که به دنبال آن بودید پیدا نشد!',
    'notallowed'                     => 'دسترسی رد شد! شما اجازۀ دسترسی به این صفحه را ندارید.',
    'idnotgiven'                     => 'یک مقدار ضروری {id} داده نشده!',
    'badrequest'                     => 'درخواست نامعتبر! لطفاً دوباره تلاش کنید.',
    'baddata'                        => 'داده‌های نامعتبر! لطفاً دوباره تلاش کنید.',
    'unknownerror'                   => 'خطای ناشناخته! لطفاً دوباره تلاش کنید.',
    'categorynotfound'               => 'دسته‌بندی پیدا نشد!',
    'categorycreateerror'            => 'خطا در ایجاد دسته‌بندی! لطفاً دوباره تلاش کنید.',
    'categorycreated'                => 'دسته‌بندی با موفقیت ایجاد شد.',
    'categorynameemptyerror'         => 'نام دسته‌بندی نمی‌تواند خالی باشد!',
    'categoryedited'                 => 'دسته‌بندی با موفقیت ویرایش شد.',
    'categoryediterror'              => 'خطا در ویرایش دسته‌بندی! لطفاً دوباره تلاش کنید.',
    'categorydeleteconfirmationerror'=> 'برای حذف، باید نام دسته بندی را دقیقاً وارد کنید.',
    'categorydeleted'                => 'دسته‌بندی با موفقیت حذف شد.',
    'categorydeleteerror'            => 'خطا در حذف دسته‌بندی! لطفاً دوباره تلاش کنید.',
    'roomnotfound'                   => 'مکان پیدا نشد!',
    'roomcreateerror'                => 'خطا در ایجاد مکان! لطفاً دوباره تلاش کنید.',
    'roomcreated'                    => 'مکان با موفقیت ایجاد شد.',
    'roomnameemptyerror'             => 'نام مکان نمی‌تواند خالی باشد!',
    'roomedited'                     => 'مکان با موفقیت ویرایش شد.',
    'roomediterror'                  => 'خطا در ویرایش مکان! لطفاً دوباره تلاش کنید.',
    'roomdeleteconfirmationerror'    => 'برای حذف، باید نام مکان را دقیقاً وارد کنید.',
    'roomdeleted'                    => 'مکان با موفقیت حذف شد.',
    'roomdeleteerror'                => 'خطا در حذف مکان! لطفاً دوباره تلاش کنید.',
    'coursenotfound'                 => 'دوره پیدا نشد!',
    'coursecreateerror'              => 'خطا در ایجاد دوره! لطفاً دوباره تلاش کنید.',
    'coursecreated'                  => 'دوره با موفقیت ایجاد شد.',
    'coursenameemptyerror'           => 'نام دوره نمی‌تواند خالی باشد!',
    'coursecrsidemptyerror'          => 'آی‌دی دوره (crsid)  نمی‌تواند خالی یا حروف باشد!',
    'coursecategoryemptyerror'       => 'دسته‌بندی دوره نمی‌تواند خالی باشد!',
    'coursenameexisterror'           => 'نام دوره وجود دارد!',
    'coursecrsidexisterror'          => 'آی‌دی دوره (crsid)  وجود دارد!',
    'courseedited'                   => 'دوره با موفقیت ویرایش شد.',
    'courseediterror'                => 'خطا در ویرایش دوره! لطفاً دوباره تلاش کنید.',
    'coursedeleteconfirmationerror'  => 'برای حذف، باید نام دوره را دقیقاً وارد کنید.',
    'coursedeleted'                  => 'دوره با موفقیت حذف شد.',
    'coursedeleteerror'              => 'خطا در حذف دوره! لطفاً دوباره تلاش کنید.',
    'usernotfound'                   => 'کاربر پیدا نشد!',
    'usercreateerror'                => 'خطا در ایجاد کاربر! لطفاً دوب اره تلاش کنید.',
    'usercreated'                    => 'کاربر با موفقیت ایجاد شد.',
    'useralreadyexists'              => 'کاربر قبلاً ایجاد شده است.',
]);

// ---------------------------------------------------------------- ورود با LTI 1.3 (پیش‌فرض‌ها)
/*
 * مودل = Platform، کلاسیار = Tool.
 * مقدارهای مخصوص هر نصب (آدرس مودل، توکن، client_id، deployment_id و …) در «تنظیمات ← مودل و LTI» (دیتابیس) هستند
 * و بعد از آماده شدن دیتابیس با Setting::applyToConfig() اینجا را بازنویسی می‌کنند.
 * مقدارهای این بخش فقط پیش‌فرضِ پیش از خواندن دیتابیس‌اند.
 * (نصب‌های قدیمی که این مقدارها را در config.php داشتند: در اولین اجرا خودکار به دیتابیس منتقل می‌شوند.)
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
