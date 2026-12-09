<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/moodleAPI.php';

T::section('ورود با رمز: مهلت قابل تنظیم');

// ---- اعتبارسنجی تنظیم
T::run('اعتبارسنجی «مهلت ورود با رمز»', function () {
    T::eq([true, '60'], Setting::validate('Login Timeout', '60'), '60 معتبر است');
    T::eq(false, Setting::validate('Login Timeout', '3')[0], '3 (زیر حداقل) رد می‌شود');
    T::eq(false, Setting::validate('Login Timeout', '500')[0], '500 (بالای حداکثر) رد می‌شود');
    T::eq(false, Setting::validate('Login Timeout', 'abc')[0], 'متن رد می‌شود');
    T::eq(30, (int)(Setting::definitions()['Login Timeout']['default']), 'پیش‌فرض 30 ثانیه');
});

// ---- مودلِ ساختگی که دیر جواب می‌دهد
$port = 20000 + random_int(0, 9000);
$dir = sys_get_temp_dir() . '/cy_slow_' . getmypid();
@mkdir($dir);
file_put_contents($dir . '/router.php', '<?php sleep(6); header("Content-Type: application/json"); echo json_encode(["token" => "abc"]);');
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $dir . '/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$up = false;
for ($i = 0; $i < 40 && !$up; $i++) {
    $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
    if ($s) { fclose($s); $up = true; } else { usleep(100000); }
}
if (!$up) {
    T::skip('سرور مودل ساختگی', 'سرور داخلی PHP بالا نیامد');
} else {
    $base = "http://127.0.0.1:{$port}";
    T::run('مهلت کوتاه → timeout با پیام راهنما', function () use ($base) {
        $t = microtime(true);
        $r = Moodle::passwordCheck($base, 'u', 'p', 'svc', null, 5);
        $el = microtime(true) - $t;
        T::eq('timeout', $r['code'], 'کد timeout (نه network)');
        T::ok(str_contains($r['message'], 'مهلت ورود با رمز'), 'پیام به تنظیمات اشاره می‌کند');
        T::ok($el >= 4.5 && $el < 8, 'حدود 5 ثانیه صبر کرد (' . round($el, 1) . 's)');
    });
    T::run('مهلت بلندتر → مودل کند هم جواب می‌دهد', function () use ($base) {
        $r = Moodle::passwordCheck($base, 'u', 'p', 'svc', null, 15);
        T::eq(true, $r['ok'], 'با مهلت 15 ثانیه ورود تأیید شد');
    });
    T::run('مهلت خارج از بازه مهار می‌شود', function () use ($base) {
        $t = microtime(true);
        $r = Moodle::passwordCheck($base, 'u', 'p', 'svc', null, 1);   // کمتر از حداقل ۵ → ۵
        T::eq('timeout', $r['code'], '1 ثانیه به 5 رسید و باز هم timeout شد');
        T::ok((microtime(true) - $t) >= 4.5, 'حداقل ۵ ثانیه اعمال شد');
    });
}
if (is_resource($srv)) { proc_terminate($srv); proc_close($srv); }
array_map('unlink', glob($dir . '/*') ?: []);
@rmdir($dir);

// ---- خواندن مهلت از تنظیمات (نیاز به دیتابیس)
if (!TDB::available()) {
    T::skip('Auth::loginTimeout', 'دیتابیس تست در دسترس نیست');
} else {
    TDB::fresh();
    require_once $ROOT . '/app/controllers/auth.php';
    T::run('Auth::loginTimeout از تنظیمات', function () {
        T::eq(30, Auth::loginTimeout(), 'بدون مقدار ذخیره‌شده: پیش‌فرض 30');
        Setting::write('Login Timeout', '75');
        Setting::flushCache();
        T::eq(75, Auth::loginTimeout(), 'مقدار ذخیره‌شدهٔ مدیر اعمال می‌شود');
        Setting::write('Login Timeout', '9999');
        Setting::flushCache();
        T::eq(120, Auth::loginTimeout(), 'مقدار خراب در دیتابیس به حداکثر مهار می‌شود');
    });
}
exit(T::finish());
