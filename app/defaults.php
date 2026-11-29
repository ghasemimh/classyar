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
$CFG->wwwroot = rtrim((string)($CFG->wwwroot ?? ''), '/');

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
    'roomstable'         => 'rooms',
    'settingstable'      => 'settings',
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
    'siteiconurl' => $CFG->assets . '/images/site-icon.png',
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

// ---------------------------------------------------------------- ورود با LTI (پیش‌فرض‌ها)
require_once __DIR__ . '/config.lti.php';
