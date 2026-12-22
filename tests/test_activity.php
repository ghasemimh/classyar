<?php
/** 3.11.0: لاگ فعالیت، خطای سینک، ورود به‌جای کاربر و پیش‌نیازها. */
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/activityLog.php';
require_once $ROOT . '/app/services/syncErrors.php';
require_once $ROOT . '/app/services/impersonation.php';
require_once $ROOT . '/app/services/requirements.php';
require_once $ROOT . '/app/models/activity.php';
require_once $ROOT . '/app/models/user.php';

T::section('توابع خالص');
T::run('پاک‌سازی، مجوز، تاریخ، دیتابیس', function () {
    $s = ActivityLog::sanitize(['password' => 'x', 'a' => ['token' => 'y', 'n' => 2]]);
    T::eq(['password' => '***', 'a' => ['token' => '***', 'n' => 2]], $s, 'اسرار ذخیره نمی‌شوند');
    $t = ['id' => 5, 'role' => 'student', 'suspend' => 0];
    T::eq(null, Impersonation::denyReason(1, 'admin', 'lti', false, $t), 'مدیر مجاز است');
    foreach ([
        'راهنما' => [1, 'guide', 'lti', false, $t],
        'خودش' => [5, 'admin', 'lti', false, $t],
        'مدیر دیگر' => [1, 'admin', 'lti', false, ['role' => 'admin'] + $t],
        'غیرفعال' => [1, 'admin', 'lti', false, ['suspend' => 1] + $t],
        'تو در تو' => [1, 'admin', 'lti', true, $t],
        'ورود اضطراری' => [1, 'admin', 'local', false, $t],
        'کاربر ناموجود' => [1, 'admin', 'lti', false, null],
    ] as $label => $args) {
        T::ok(Impersonation::denyReason(...$args) !== null, "رد می‌شود: {$label}");
    }
    T::ok(Activity::dayStart('۱۴۰۵/۰۹/۳۰') !== null, 'تاریخ شمسی با رقم فارسی');
    T::eq(null, Activity::dayStart('1405/13/01'), 'تاریخ نامعتبر');
    T::ok(Requirements::versionCheck('10.11.6-MariaDB')[0], 'MariaDB جدید');
    T::ok(!Requirements::versionCheck('5.6.40')[0], 'MySQL قدیمی');
    T::eq([], Requirements::missingPrivileges(['GRANT ALL PRIVILEGES ON `x`.* TO `u`']), 'ALL PRIVILEGES');
    T::eq(['ALTER', 'INDEX', 'DROP'], Requirements::missingPrivileges(['GRANT SELECT, CREATE ON `x`.* TO `u`']), 'مجوز کم');
});

T::section('دیتابیس');
if (!TDB::available()) {
    T::skip('لاگ و خطای سینک', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}
TDB::fresh();
T::run('مهاجرت 012 و ثبت رویداد', function () use ($ROOT) {
    (require $ROOT . '/app/migrations/012_activity_log.php')();
    T::ok(Migrator::tableExists('activity_log') && Migrator::tableExists('sync_errors'), 'جدول‌ها (اجرای دوباره امن است)');
    T::ok(ActivityLog::record('auth.login', 'user', 1, 'ورود', [], 1, 'admin'), 'ثبت شد');
    $f = Activity::filters(['q' => 'ورود', 'action' => 'auth.login', 'user' => '1']);
    T::eq(1, Activity::count($f), 'فیلتر و جستجو');
    T::eq(0, Activity::count(Activity::filters(['q' => '%%%'])), 'کاراکتر LIKE خنثی است');
    ActivityLog::prune(time() + 400 * 86400);
    T::eq(0, Activity::count(Activity::filters([])), 'پاک‌سازی قدیمی‌ها');
});
T::run('خطای سینک', function () {
    SyncErrors::record('course', 'sync', 7, 'a');
    SyncErrors::record('course', 'sync', 7, 'b');
    T::eq(2, (int)SyncErrors::all(false, '', 10, 0)[0]['attempts'], 'تکرار شمرده می‌شود');
    SyncErrors::track('course', 'sync', 7, ['success' => true]);
    T::eq(0, SyncErrors::openCount(), 'موفقیت خطا را می‌بندد');
    SyncErrors::record('course', 'sync', 7, 'c');
    T::eq(1, (int)SyncErrors::all(false, '', 10, 0)[0]['attempts'], 'خطای تازه از ۱');
});
T::run('قاعدهٔ نقش مدیر', function () {
    global $CFG;
    $admin = (int)DB::insert($CFG->userstable, ['mdl_id' => 1001, 'role' => 'admin']);
    $guide = (int)DB::insert($CFG->userstable, ['mdl_id' => 1002, 'role' => 'guide']);
    T::ok(User::adminRuleViolation($guide, 'guide', 'admin') !== null, 'راهنما مدیر نمی‌سازد');
    T::ok(User::adminRuleViolation($guide, 'admin') !== null, 'راهنما مدیر را تغییر نمی‌دهد');
    T::eq(null, User::adminRuleViolation($admin, 'guide', 'admin'), 'مدیر مجاز است');
});
exit(T::finish());
