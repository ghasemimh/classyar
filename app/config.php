<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/services/flash.php';

unset($CFG);
global $CFG;
$CFG = new stdClass();

// تنظیمات دیتابیس
$CFG->dbtype = 'mysql';           // یا 'mariadb' اگر ماریادبی داری
$CFG->dbhost = 'localhost';
$CFG->dbname = 'classyar';        // اسم دیتابیس پروژه‌
$CFG->dbuser = 'root';            // یوزر دیتابیس
$CFG->dbpass = '';                // پسورد دیتابیس
$CFG->dbport = 3306;
$CFG->dbcharset = 'utf8mb4';
$CFG->dbcollation = 'utf8mb4_unicode_ci';

// تنظیمات مسیرها
$CFG->wwwroot        = 'http://localhost/moodle/app/classyar';   // آدرس پروژه
$CFG->dataroot       = __DIR__ . '/../data';              // مسیر فولدر data
$CFG->assets         = $CFG->wwwroot . '/app/views/assets';         // مسیر فایل‌های استاتیک
$CFG->sessionpath    = $CFG->dataroot . '/sessions';      // مسیر سشن‌ها
$CFG->sessionname    = 'classyar';                        // نام سشن‌های برنامه
$CFG->routerbasepath = '/moodle/app/classyar/';

// مجوز فولدرها
$CFG->directorypermissions = 0775;


// نام جدول ها
$CFG->categoriestable     = 'categories';
$CFG->classestable        = 'classes';
$CFG->coursestable        = 'courses';
$CFG->enrollstable        = 'enrolls';
$CFG->prerequisitestable  = 'prerequisites';
$CFG->roomstable          = 'rooms';
$CFG->settingstable       = 'settings';
$CFG->studentstable       = 'students';
$CFG->teacherstable       = 'teachers';
$CFG->teacherclassestable = 'teacher_class';
$CFG->termstable          = 'terms';
$CFG->userstable          = 'users';



// سایر تنظیمات
$CFG->defaultenglish               = 4110; // Eng STARTER
$CFG->yearofestablishmentiran      = 1334; // The year the school was founded in the iranian calendar
$CFG->yearofestablishmentgregorian = 1955; // The year the school was founded in the gregorian calendar
$CFG->sitetitle                    = 'کلاسیار'; // عنوان سایت
$CFG->sitename                     = 'کلاسیار'; // نام سایت  
$CFG->sitedescription              = 'سامانه مدیریت پویش'; // توضیحات سایت
$CFG->siteiconurl                  = $CFG->assets . '/images/site-icon.png'; // site icon url





unset($MDL);
global $MDL;

$MDL = new stdClass();


$MDL->wwwroot           = 'http://localhost/moodle';          // فولدر اصلی مودل
$MDL->dataroot          = 'C:\\xampp\\moodledata';            // مسیر دیتاهای مودل
$MDL->sessionpath       = $MDL->dataroot . '/sessions';       // مسیر سشن‌های مودل
$MDL->sessionname       = 'MoodleSession';                    // نام سشن‌های مودل
$MDL->token             = '35edb1263a599b7159f82dd48ec50f0f'; // توکن مودل برای API ها

$MDL->getUsers          = 'core_user_get_users';              // search for users matching the parameters
$MDL->getUsersByField   = 'core_user_get_users_by_field';     // Retrieve users' information for a specified unique field
$MDL->createUsers       = 'core_user_create_users';           // Create users
$MDL->createCourses     = 'core_course_create_courses';       // Create new courses
$MDL->getCourses        = 'core_course_get_courses';          // Return course details
$MDL->getCoursesByField = 'core_course_get_courses_by_field'; // Get courses matching a specific field (id/s, shortname, idnumber, category)
$MDL->updateCourses     = 'core_course_update_courses';       // Update courses
$MDL->createCategories  = 'core_course_create_categories';    // Create categories
$MDL->updateCategories  = 'core_course_update_categories';    // Update categories
$MDL->getGradeTree      = 'core_grades_get_grade_tree';       // Get gradebook tree
$MDL->createGradeCategories = 'core_grades_create_gradecategories'; // Create grade categories
$MDL->defaultParentCategoryId = 1;                            // Parent category for terms in Moodle
$MDL->teacherRoleId     = 3;                                  // Teacher role id in Moodle (usually editingteacher)
$MDL->studentRoleId     = 5;                                  // Student role id in Moodle (usually student)
$MDL->getEnrolledUsers  = 'core_enrol_get_enrolled_users';    // Get enrolled users by course id
$MDL->enrollUsers       = 'enrol_manual_enrol_users';         // Manual enrol users
$MDL->unenrolUsers      = 'enrol_manual_unenrol_users';       // Manual unenrol users
$MDL->deleteCourses     = 'core_course_delete_courses';       // Delete courses
$MDL->assignRoles       = 'core_role_assign_roles';           // Fallback role assignment










unset($MSG);
global $MSG;

$MSG = new stdClass();

$MSG->pagenotfound            = 'صفحه‌ای که به دنبال آن بودید پیدا نشد!';

$MSG->notallowed              = 'دسترسی رد شد! شما اجازۀ دسترسی به این صفحه را ندارید.';
$MSG->idnotgiven              = 'یک مقدار ضروری {id} داده نشده!';
$MSG->badrequest              = 'درخواست نامعتبر! لطفاً دوباره تلاش کنید.';
$MSG->baddata                 = 'داده‌های نامعتبر! لطفاً دوباره تلاش کنید.';
$MSG->unknownerror            = 'خطای ناشناخته! لطفاً دوباره تلاش کنید.';

$MSG->categorynotfound                = 'دسته‌بندی پیدا نشد!';
$MSG->categorycreateerror             = 'خطا در ایجاد دسته‌بندی! لطفاً دوباره تلاش کنید.';
$MSG->categorycreated                 = 'دسته‌بندی با موفقیت ایجاد شد.';
$MSG->categorynameemptyerror          = 'نام دسته‌بندی نمی‌تواند خالی باشد!';
$MSG->categoryedited                  = 'دسته‌بندی با موفقیت ویرایش شد.';
$MSG->categoryediterror               = 'خطا در ویرایش دسته‌بندی! لطفاً دوباره تلاش کنید.';
$MSG->categorydeleteconfirmationerror = 'برای حذف، باید نام دسته بندی را دقیقاً وارد کنید.';
$MSG->categorydeleted                 = 'دسته‌بندی با موفقیت حذف شد.';
$MSG->categorydeleteerror             = 'خطا در حذف دسته‌بندی! لطفاً دوباره تلاش کنید.';


$MSG->roomnotfound                = 'مکان پیدا نشد!';
$MSG->roomcreateerror             = 'خطا در ایجاد مکان! لطفاً دوباره تلاش کنید.';
$MSG->roomcreated                 = 'مکان با موفقیت ایجاد شد.';
$MSG->roomnameemptyerror          = 'نام مکان نمی‌تواند خالی باشد!';
$MSG->roomedited                  = 'مکان با موفقیت ویرایش شد.';
$MSG->roomediterror               = 'خطا در ویرایش مکان! لطفاً دوباره تلاش کنید.';
$MSG->roomdeleteconfirmationerror = 'برای حذف، باید نام مکان را دقیقاً وارد کنید.';
$MSG->roomdeleted                 = 'مکان با موفقیت حذف شد.';
$MSG->roomdeleteerror             = 'خطا در حذف مکان! لطفاً دوباره تلاش کنید.';


$MSG->coursenotfound                = 'دوره پیدا نشد!';
$MSG->coursecreateerror             = 'خطا در ایجاد دوره! لطفاً دوباره تلاش کنید.';
$MSG->coursecreated                 = 'دوره با موفقیت ایجاد شد.';
$MSG->coursenameemptyerror          = 'نام دوره نمی‌تواند خالی باشد!';
$MSG->coursecrsidemptyerror         = 'آی‌دی دوره (crsid)  نمی‌تواند خالی یا حروف باشد!';
$MSG->coursecategoryemptyerror      = 'دسته‌بندی دوره نمی‌تواند خالی باشد!';
$MSG->coursenameexisterror          = 'نام دوره وجود دارد!';
$MSG->coursecrsidexisterror         = 'آی‌دی دوره (crsid)  وجود دارد!';
$MSG->courseedited                  = 'دوره با موفقیت ویرایش شد.';
$MSG->courseediterror               = 'خطا در ویرایش دوره! لطفاً دوباره تلاش کنید.';
$MSG->coursedeleteconfirmationerror = 'برای حذف، باید نام دوره را دقیقاً وارد کنید.';
$MSG->coursedeleted                 = 'دوره با موفقیت حذف شد.';
$MSG->coursedeleteerror             = 'خطا در حذف دوره! لطفاً دوباره تلاش کنید.';



$MSG->usernotfound              = 'کاربر پیدا نشد!';
$MSG->usercreateerror           = 'خطا در ایجاد کاربر! لطفاً دوب اره تلاش کنید.';
$MSG->usercreated               = 'کاربر با موفقیت ایجاد شد.';
$MSG->useralreadyexists         = 'کاربر قبلاً ایجاد شده است.';
