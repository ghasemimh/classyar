<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/permissions.php';
require_once $ROOT . '/app/services/backup.php';
require_once $ROOT . '/app/services/health.php';

/** صفحهٔ سلامت سامانه و نمایش لاگ‌ها (3.8.0، فاز ۲). بخش دیتابیسی بدون دیتابیس تست skip می‌شود. */

$logDir = sys_get_temp_dir() . '/cy_health_logs_' . getmypid();
@mkdir($logDir, 0775, true);
$CFG->logpath = $logDir;
$rmLogs = function () use ($logDir) { foreach (glob($logDir . '/*') ?: [] as $f) { @unlink($f); } };

T::section('سلامت: ابزارهای کمکی');
T::run('classify', function () {
    T::eq('error', Health::classify('[2026-12-18 10:00:00] ERROR Backup::create | boom | /x'), 'ERROR برنامه');
    T::eq('error', Health::classify('[18-Dec-2026 10:00:00 Asia/Tehran] PHP Fatal error:  Uncaught Exception'), 'Fatal PHP');
    T::eq('error', Health::classify('PHP Parse error: syntax error'), 'Parse error');
    T::eq('warn', Health::classify('[2026-12-18 10:00:00] WARN Backup::restore | x | /y'), 'WARN برنامه');
    T::eq('warn', Health::classify('[x] PHP Warning:  Undefined variable'), 'Warning PHP');
    T::eq('warn', Health::classify('[x] PHP Deprecated:  foo'), 'Deprecated PHP');
    T::eq('info', Health::classify('#0 /app/file.php(10): foo()'), 'خط ردیاب = info');
    T::eq('info', Health::classify('هر متن دیگر'), 'متن عادی = info');
});
T::run('bytes', function () {
    T::eq(268435456, Health::bytes('256M'), '256M');
    T::eq(1073741824, Health::bytes('1G'), '1G');
    T::eq(524288, Health::bytes('512K'), '512K');
    T::eq(-1, Health::bytes('-1'), 'نامحدود');
    T::eq(-1, Health::bytes(''), 'خالی = نامحدود');
    T::eq(1000, Health::bytes('1000'), 'عدد ساده');
});
T::run('counts', function () {
    T::eq(['ok' => 2, 'warn' => 1, 'fail' => 1], Health::counts([['status' => 'ok'], ['status' => 'warn'], ['status' => 'ok'], ['status' => 'fail'], ['status' => 'bogus']]), 'شمارش وضعیت‌ها');
});

T::section('سلامت: خواندن و فیلتر لاگ');
T::run('منابع لاگ', function () use ($logDir) {
    $src = Health::logSources();
    T::eq(['app', 'php', 'update', 'cron'], array_keys($src), 'کلیدها');
    foreach ($src as $k => $d) { T::ok(str_starts_with($d['path'], $logDir . '/'), "مسیر {$k} داخل logpath"); }
    $r = Health::readLog('nope');
    T::ok(!$r['exists'] && $r['lines'] === [], 'کلید ناشناخته = خالی');
    $r = Health::readLog('app');
    T::ok(!$r['exists'] && $r['lines'] === [], 'فایل ناموجود = خالی');
});
T::run('جدیدترین اول، فیلتر سطح و جست‌وجو', function () use ($logDir, $rmLogs) {
    $rmLogs();
    file_put_contents($logDir . '/app.log', implode("\n", [
        '[2026-12-18 10:00:01] ERROR A::one | اولین خطا | /x',
        '[2026-12-18 10:00:02] WARN B::two | یک هشدار | /y',
        '#0 ردیاب بدون سطح',
        '[2026-12-18 10:00:03] ERROR C::three | سومین خطا token=SUPERSECRET123 | /z',
        '',
    ]));
    $all = Health::readLog('app', 100, 'all', '');
    T::ok($all['exists'] && $all['matched'] === 4 && count($all['lines']) === 4, 'چهار خط غیرخالی');
    T::ok(str_contains($all['lines'][0]['text'], 'سومین خطا'), 'جدیدترین اول');
    T::ok(str_contains($all['lines'][3]['text'], 'اولین خطا'), 'قدیمی‌ترین آخر');
    T::eq(['error', 'info', 'warn', 'error'], array_column($all['lines'], 'level'), 'سطح هر خط');
    T::ok(!str_contains(json_encode($all['lines'], JSON_UNESCAPED_UNICODE), 'SUPERSECRET123'), 'توکن پنهان شد');
    T::ok(str_contains(json_encode($all['lines'], JSON_UNESCAPED_UNICODE), 'token=***'), 'جایگزین *** هست');
    $err = Health::readLog('app', 100, 'error', '');
    T::eq(2, $err['matched'], 'فقط خطا: ۲ مورد');
    $warn = Health::readLog('app', 100, 'warn', '');
    T::eq(3, $warn['matched'], 'هشدار و خطا: ۳ مورد');
    $q = Health::readLog('app', 100, 'all', 'هشدار');
    T::eq(1, $q['matched'], 'جست‌وجو');
    T::eq(0, Health::readLog('app', 100, 'all', 'چیزی-که-نیست')['matched'], 'جست‌وجوی بی‌نتیجه');
    T::eq(4, count(Health::readLog('app', 1, 'all', '')['lines']), 'کف تعداد خط ۱۰ است (درخواست ۱ → ۱۰)');
});
T::run('فایل بزرگ: فقط انتهای فایل و خط ناقص حذف', function () use ($logDir, $rmLogs) {
    $rmLogs();
    $fh = fopen($logDir . '/php-error.log', 'wb');
    for ($i = 1; $i <= 12000; $i++) { fwrite($fh, sprintf("[18-Dec-2026 10:00:00] PHP Warning:  شمارندهٔ %06d در فایل x.php\n", $i)); }
    fclose($fh);
    $r = Health::readLog('php', 50, 'all', '');
    T::ok($r['truncated'], 'truncated');
    T::eq(50, count($r['lines']), 'فقط ۵۰ خط');
    T::ok(str_contains($r['lines'][0]['text'], '012000'), 'جدیدترین خط آخر فایل است');
    $bad = array_filter($r['lines'], fn($l) => !preg_match('/^\[18-Dec-2026 10:00:00\] PHP Warning:  شمارندهٔ \d{6} در فایل x\.php$/u', $l['text']));
    T::eq([], array_values($bad), 'هیچ خط ناقصی نیست');
    $all = Health::readLog('php', 1000, 'all', '');
    T::ok($all['matched'] < 12000 && count($all['lines']) === 1000, 'سقف ۱۰۰۰ خط و محدودیت ۵۱۲KB');
});
T::run('پاک‌کردن لاگ', function () use ($logDir, $rmLogs) {
    $rmLogs();
    file_put_contents($logDir . '/app.log', "[x] ERROR a | b | /c\n");
    file_put_contents($logDir . '/app.log.1', "old\n");
    [$ok, $msg] = Health::clearLog('app');
    T::ok($ok, 'پاک شد: ' . $msg);
    T::ok(!is_file($logDir . '/app.log.1'), 'app.log.1 هم پاک شد');
    $left = (string)file_get_contents($logDir . '/app.log');
    T::ok(substr_count(trim($left), "\n") === 0 && str_contains($left, 'پاک شد'), 'فقط یک خط ثبت ممیزی مانده است');
    T::eq(false, Health::clearLog('../etc/passwd')[0], 'کلید نامعتبر رد می‌شود');
    T::eq(true, Health::clearLog('cron')[0], 'لاگ ناموجود = خالی از قبل');
});
T::run('اطلاعات محیط', function () {
    $env = Health::environment();
    foreach (['نسخهٔ کلاسیار', 'نسخهٔ PHP', 'memory_limit', 'upload_max_filesize', 'افزونه‌های PHP'] as $k) { T::ok(isset($env[$k]) && $env[$k] !== '', "کلید {$k}"); }
    T::ok(str_contains($env['نسخهٔ PHP'], PHP_VERSION), 'نسخهٔ PHP درست است');
});

T::section('سلامت: قابلیت، مسیرها و منو');
T::run('دسترسی و گارد مسیرها', function () use ($ROOT) {
    $reg = Permissions::registry();
    T::ok(isset($reg['health.view']) && !empty($reg['health.view']['locked']) && $reg['health.view']['roles'] === ['admin'], 'health.view قفل و فقط مدیر');
    foreach (['guide', 'teacher', 'student'] as $role) { T::ok(!Permissions::can($role, 'health.view'), "{$role} دسترسی ندارد"); }
    $src = (string)file_get_contents($ROOT . '/app/core/routes.php');
    foreach (["get('health'", "post('health/network'", "post('health/fix'", "post('health/log/clear'"] as $needle) {
        T::ok(preg_match('/Router::' . preg_quote($needle, '/') . "[^;]*'can' => 'health\\.view'/", $src) === 1, "مسیر {$needle} با گارد health.view");
    }
    T::ok(is_file($ROOT . '/app/controllers/diagnostics.php') && str_contains($src, "'diagnostics@index'"), 'کنترلر Diagnostics');
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/services/nav.php'), "'health', 'activity'"), 'آیتم منو');
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/views/layouts/icons.php'), 'id="i-activity"'), 'آیکن activity');
});

if (!TDB::available()) {
    T::skip('بررسی‌های سلامت با دیتابیس', 'دیتابیس تست در دسترس نیست');
    $rmLogs(); @rmdir($logDir);
    exit(T::finish());
}

TDB::fresh();
TDB::seedBasics();
DB::insert('users', ['mdl_id' => 720001, 'role' => 'admin']);

T::section('سلامت: بررسی‌ها با دیتابیس');
T::run('ساختار quick()', function () {
    $checks = Health::quick();
    $ids = array_column($checks, 'id');
    foreach (['php', 'dirs', 'memory', 'perm_config', 'perm_data', 'db_latency', 'tables', 'migrations', 'backup', 'admin'] as $id) {
        T::ok(in_array($id, $ids, true), "بررسی {$id} هست");
    }
    foreach ($checks as $c) {
        T::ok(in_array($c['status'], ['ok', 'warn', 'fail'], true) && $c['label'] !== '', 'وضعیت و برچسب معتبر: ' . $c['id']);
    }
    T::eq(count($checks), array_sum(Health::counts($checks)), 'شمارنده‌ها با تعداد بررسی‌ها برابر است');
});
T::run('بررسی پشتیبان', function () {
    $find = fn() => array_values(array_filter(Health::quick(), fn($c) => $c['id'] === 'backup'))[0];
    $c = $find();
    T::eq('warn', $c['status'], 'بدون پشتیبان = هشدار');
    T::ok(str_contains($c['detail'], 'هیچ پشتیبانی'), 'متن هشدار');
    $r = Backup::create('manual', 1);
    T::ok($r['ok'], 'ساخت پشتیبان');
    $c = $find();
    T::eq('ok', $c['status'], 'با پشتیبان تازه = سالم: ' . $c['detail']);
    // پشتیبان خودکار شکست‌خورده
    Setting::write('Backup Daily Enabled', '1');
    $state = rtrim($GLOBALS['CFG']->dataroot, '/') . '/tmp/backup_daily.json';
    @mkdir(dirname($state), 0775, true);
    file_put_contents($state, json_encode(['last_ok' => false, 'last_message' => 'دیسک پر است', 'last_run' => time()]));
    $c = $find();
    T::eq('warn', $c['status'], 'آخرین اجرای خودکار ناموفق = هشدار');
    T::ok(str_contains($c['detail'], 'دیسک پر است'), 'پیام شکست نمایش داده می‌شود');
    file_put_contents($state, json_encode(['last_ok' => true, 'last_run' => time()]));
    T::eq('ok', $find()['status'], 'بعد از موفقیت دوباره سالم');
    Setting::write('Backup Daily Enabled', '0');
    @unlink($state);
    foreach (glob(Backup::dir() . '/*') ?: [] as $f) { @unlink($f); }
});
T::run('تعمیر ناشناخته و network ساختار', function () {
    T::eq(false, Health::fix('no_such_fix')[0], 'تعمیر ناشناخته رد می‌شود');
});

$rmLogs(); @rmdir($logDir);
exit(T::finish());
