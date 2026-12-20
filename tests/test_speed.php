<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/sessionLock.php';
require_once $ROOT . '/app/services/compression.php';
require_once $ROOT . '/app/services/sharedCache.php';

/** 3.9.0 فاز ۲: آزادکردن قفل سشن، فشرده‌سازی، کش مشترک و همگام‌سازی پس‌زمینه. همه بدون دیتابیس. */

T::section('SessionLock: تصمیم‌ها');
T::run('چه وقت سشن آزاد می‌شود', function () {
    T::ok(SessionLock::shouldRelease('students', true, false), 'صفحهٔ عادی: آزاد');
    T::ok(SessionLock::shouldRelease('sync/data', true, false), 'مسیر AJAX: آزاد');
    foreach (SessionLock::KEEP_OPEN as $p) {
        T::ok(!SessionLock::shouldRelease($p, true, false), "مسیر $p باز می‌ماند");
    }
    T::ok(!SessionLock::shouldRelease('/login/', true, false), 'اسلش اضافه نادیده گرفته می‌شود');
    T::ok(!SessionLock::shouldRelease('students', true, true), 'پیام flash منتظر نمایش: باز می‌ماند');
    T::ok(!SessionLock::shouldRelease('students', false, false), 'سشن فعال نیست: کاری نمی‌کند');
    T::ok(!SessionLock::shouldRelease('students', true, false, true), 'CLI: آزاد نمی‌شود');
});
T::run('بدون سشن فعال، release/ensureWritable امن‌اند', function () {
    SessionLock::reset();
    T::ok(!SessionLock::release(), 'release بدون سشن فعال: false');
    T::ok(!SessionLock::isReleased(), 'وضعیت آزادشده تغییر نکرد');
    T::ok(!SessionLock::ensureWritable(), 'بدون سشن و بدون آزادسازی: نوشتن ممکن نیست');
    T::ok(!SessionLock::available(), 'در دسترس نیست');
});

T::section('فشرده‌سازی');
T::run('تصمیم gzip', function () {
    $gz = 'gzip, deflate, br';
    T::ok(Compression::shouldStart($gz, false, true, false), 'مرورگر gzip می‌پذیرد');
    T::ok(Compression::shouldStart('gzip', false, true, false), 'فقط gzip');
    T::ok(Compression::shouldStart('deflate, x-gzip;q=0.5', false, true, false), 'x-gzip با q');
    T::ok(!Compression::shouldStart('gzip;q=0, deflate', false, true, false), 'q=0 یعنی نمی‌پذیرد');
    T::ok(!Compression::shouldStart('identity', false, true, false), 'identity');
    T::ok(!Compression::shouldStart('', false, true, false), 'بدون هدر');
    T::ok(!Compression::shouldStart($gz, true, true, false), 'CLI');
    T::ok(!Compression::shouldStart($gz, false, false, false), 'بدون zlib');
    T::ok(!Compression::shouldStart($gz, false, true, true), 'zlib.output_compression روشن است');
    T::ok(!Compression::shouldStart($gz, false, true, false, false), 'با $CFG->compress=false خاموش');
});

T::section('SharedCache');
T::run('ذخیره، TTL، حذف', function () {
    global $CFG;
    $CFG = $CFG ?? new stdClass();
    $old = $CFG->dataroot ?? null;
    $CFG->dataroot = sys_get_temp_dir() . '/classyar_sc_' . bin2hex(random_bytes(4));
    try {
        T::eq(null, SharedCache::get('k1', 60), 'خالی');
        T::ok(SharedCache::put('k1', ['a' => 'سلام', 'n' => [1, 2]], 1000), 'نوشتن');
        T::eq(['a' => 'سلام', 'n' => [1, 2]], SharedCache::get('k1', 60, 1030), 'خواندن در TTL');
        T::eq(null, SharedCache::get('k1', 60, 1100), 'بعد از TTL: null');
        T::eq(null, SharedCache::get('k1', 60, 900), 'زمان ناممکن (آینده) معتبر نیست');
        SharedCache::put('k2', [], 1000);
        T::eq([], SharedCache::get('k2', 60, 1001), 'آرایهٔ خالی هم ذخیره می‌شود');
        SharedCache::forget('k1');
        T::eq(null, SharedCache::get('k1', 60, 1001), 'forget');
        file_put_contents($CFG->dataroot . '/tmp/cache/bad.cache', '{not json');
        T::eq(null, SharedCache::get('bad', 60), 'فایل خراب: null بدون استثنا');
        T::ok(count(glob($CFG->dataroot . '/tmp/cache/*.tmp') ?: []) === 0, 'فایل موقت باقی نماند');
    } finally {
        foreach (glob($CFG->dataroot . '/tmp/cache/*') ?: [] as $f) { @unlink($f); }
        @rmdir($CFG->dataroot . '/tmp/cache'); @rmdir($CFG->dataroot . '/tmp'); @rmdir($CFG->dataroot);
        $CFG->dataroot = $old;
    }
});

T::section('UserSync: بدون دیتابیس');
T::run('سررسید اجرای تنبل', function () use ($ROOT) {
    require_once $ROOT . '/app/models/setting.php';
    require_once $ROOT . '/app/services/userSync.php';
    $on = ['enabled' => true, 'interval' => 15, 'batch' => 50];
    $now = 10000;
    T::ok(UserSync::lazyDue($on, [], true, true, false, $now), 'بدون حالت قبلی و همه‌چیز آماده: سررسید');
    T::ok(UserSync::lazyDue($on, ['next_check' => 9999], true, true, false, $now), 'زمان گذشته');
    T::ok(!UserSync::lazyDue($on, ['next_check' => 10001], true, true, false, $now), 'هنوز زود است');
    T::ok(!UserSync::lazyDue(['enabled' => false] + $on, [], true, true, false, $now), 'خاموش');
    T::ok(!UserSync::lazyDue($on, [], false, true, false, $now), 'مودل تنظیم نشده');
    T::ok(!UserSync::lazyDue($on, [], true, false, false, $now), 'سرور اجرای بعد از پاسخ ندارد: فقط cron');
    T::ok(!UserSync::lazyDue($on, [], true, true, true, $now), 'CLI');
    $defs = Setting::definitions();
    T::eq(1, $defs['User Sync Enabled']['default'], 'پیش‌فرض روشن');
    foreach (['User Sync Enabled', 'User Sync Interval', 'User Sync Batch'] as $n) { T::ok(!empty($defs[$n]['hidden']), "$n پنهان"); }
});

T::section('اتصال بخش‌ها (ایستا)');
T::run('index.php و نویسنده‌های سشن', function () use ($ROOT) {
    $idx = (string)file_get_contents($ROOT . '/index.php');
    $a = strpos($idx, 'Auth::auth();');
    $b = strpos($idx, 'SessionLock::releaseForRequest(');
    $c = strpos($idx, 'Router::dispatch();');
    T::ok($a !== false && $b !== false && $c !== false && $a < $b && $b < $c, 'آزادسازی بعد از Auth::auth و پیش از Router::dispatch');
    T::ok(strpos($idx, 'Compression::start()') !== false && strpos($idx, 'Compression::start()') < $a, 'فشرده‌سازی پیش از هر خروجی');
    foreach (['services/csrf.php', 'services/flash.php', 'models/term.php'] as $f) {
        $src = (string)file_get_contents($ROOT . '/app/' . $f);
        T::ok(str_contains($src, 'SessionLock::'), "$f با SessionLock کار می‌کند");
    }
    $auth = (string)file_get_contents($ROOT . '/app/controllers/auth.php');
    T::ok(substr_count($auth, 'session_start();') === 1, 'Auth فقط یک‌جا (startSession) سشن را مستقیم شروع می‌کند');
    $mdl = (string)file_get_contents($ROOT . '/app/services/moodleAPI.php');
    T::ok(!str_contains($mdl, '$_SESSION') && str_contains($mdl, 'SharedCache::'), 'کش کاربران مودل دیگر در سشن نیست');
    $bs = (string)file_get_contents($ROOT . '/app/services/bootstrap.php');
    T::ok(str_contains($bs, 'UserSync::scheduleLazy()'), 'اجرای تنبل همگام‌سازی در Bootstrap');
    T::ok(is_file($ROOT . '/app/migrations/011_user_sync_settings.php') && is_file($ROOT . '/tools/user-sync-cron.php'), 'مهاجرت ۰۱۱ و ابزار cron');
    T::ok(str_contains((string)file_get_contents($ROOT . '/tools/user-sync-cron.php'), "PHP_SAPI !== 'cli'"), 'cron فقط CLI');
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/services/backup.php'), 'SessionLock::release()'), 'پشتیبان تنبل قفل سشن را نگه نمی‌دارد');
});
exit(T::finish());
