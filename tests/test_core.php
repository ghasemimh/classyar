<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/validator.php';

T::section('Logger');
T::run('پنهان‌سازی توکن و رمز', function () {
    $r = Logger::redact('GET https://x/?wstoken=abc123&b=1 password=hunter2 token: "zzz" Bearer eyJhbGci.abc');
    T::ok(!str_contains($r, 'abc123') && !str_contains($r, 'hunter2') && !str_contains($r, 'zzz') && !str_contains($r, 'eyJhbGci'), 'مقدارهای حساس حذف شد');
    T::ok(str_contains($r, 'b=1'), 'بقیهٔ متن سالم ماند');
});
T::run('نوشتن لاگ با زمینه و بدون توکن', function () use ($CFG) {
    $CFG->logpath = sys_get_temp_dir() . '/cy_log_' . getmypid();
    Logger::exception(new RuntimeException('boom token=SECRET99'), 'Test::ctx');
    $log = (string)@file_get_contents(Logger::path());
    T::ok(str_contains($log, 'Test::ctx') && str_contains($log, 'RuntimeException: boom'), 'زمینه و پیام ثبت شد');
    T::ok(!str_contains($log, 'SECRET99'), 'توکن در لاگ نیست');
    @unlink(Logger::path());
    @rmdir($CFG->logpath);
});

T::section('Validator');
T::run('ورودی دست‌کاری‌شده', function () {
    T::eq('', Validator::str(['x'], 50), 'آرایه → رشتهٔ خالی');
    T::eq('', Validator::str(null, 50), 'null → رشتهٔ خالی');
    T::eq('abc', Validator::str('  abc  ', 50), 'فاصله‌ها حذف می‌شود');
    T::eq(3, mb_strlen(Validator::str('اببپپ', 3)), 'بریده‌شدن با نویسهٔ فارسی');
    T::eq(true, Validator::tooLong(str_repeat('ا', 101), 100), 'tooLong: بلندتر از سقف');
    T::eq(false, Validator::tooLong(str_repeat('ا', 100), 100), 'tooLong: دقیقاً سقف مجاز است');
    T::eq(false, Validator::tooLong(['x'], 1), 'tooLong: آرایه خطا نیست (str آن را خالی می‌کند)');
    T::eq(null, Validator::positiveInt('abc'), 'positiveInt: متن');
    T::eq(null, Validator::positiveInt(['1']), 'positiveInt: آرایه');
    T::eq(null, Validator::positiveInt('0'), 'positiveInt: صفر');
    T::eq(7, Validator::positiveInt('7'), 'positiveInt: عدد معتبر');
});

T::section('صفحهٔ خطا (Bootstrap::errorPage)');
T::run('HTML و JSON', function () use ($ROOT) {
    $code = '<?php define("CLASSYAR_APP", true); $CFG = new stdClass(); $CFG->wwwroot="http://x/app"; $CFG->assets="http://x/app/app/views/assets"; $CFG->sitename="کلاسیار"; $CFG->logpath=sys_get_temp_dir()."/cy_l"; require "' . $ROOT . '/app/services/bootstrap.php"; Bootstrap::errorPage(503, "سامانه در دسترس نیست", "متن تست", "db_down");';
    $f = sys_get_temp_dir() . '/cy_ep_' . getmypid() . '.php';
    file_put_contents($f, $code);
    $html = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1');
    T::ok(str_contains($html, 'cy-plain-card') && str_contains($html, 'سامانه در دسترس نیست') && str_contains($html, 'db_down'), 'صفحهٔ HTML با قالب مشترک');
    T::ok(str_contains($html, 'css/ui.css?v='), 'CSS مشترک نسخه‌دار بارگذاری می‌شود');
    T::ok(!preg_match('/Warning|Notice|Deprecated|Fatal/', $html), 'بدون هشدار PHP');
    $json = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('$_SERVER["HTTP_ACCEPT"]="application/json"; include "' . $f . '";') . ' 2>&1');
    @unlink($f);
    $j = json_decode($json, true);
    T::ok(is_array($j) && ($j['success'] ?? null) === false && ($j['code'] ?? '') === 'db_down', 'برای درخواست AJAX پاسخ JSON می‌دهد');
    T::ok(!str_contains($json, '<html'), 'در پاسخ JSON هیچ HTML نیست');
});

T::section('DB::transaction');
if (!TDB::available()) {
    T::skip('تراکنش‌ها', 'دیتابیس تست در دسترس نیست');
} else {
    TDB::fresh();
    T::run('rollback با استثنا', function () {
        try {
            DB::transaction(function () {
                DB::insert('rooms', ['name' => 'نباید بماند']);
                throw new RuntimeException('x');
            });
        } catch (RuntimeException $e) {
        }
        T::eq(0, (int)DB::getRow("SELECT COUNT(*) c FROM rooms WHERE name = 'نباید بماند'")['c'], 'ردیف برگشت داده شد');
    });
    T::run('commit عادی و مقدار برگشتی', function () {
        $r = DB::transaction(function () {
            DB::insert('rooms', ['name' => 'می‌ماند']);
            return 42;
        });
        T::eq(42, $r, 'مقدار برگشتی حفظ شد');
        T::eq(1, (int)DB::getRow("SELECT COUNT(*) c FROM rooms WHERE name = 'می‌ماند'")['c'], 'ردیف ثبت شد');
    });
    T::run('تو در تو: تراکنش بیرونی تصمیم می‌گیرد', function () {
        try {
            DB::transaction(function () {
                DB::transaction(function () { DB::insert('rooms', ['name' => 'تو در تو']); });
                throw new RuntimeException('outer fails');
            });
        } catch (RuntimeException $e) {
        }
        T::eq(0, (int)DB::getRow("SELECT COUNT(*) c FROM rooms WHERE name = 'تو در تو'")['c'], 'با شکست بیرونی، درونی هم برگشت');
    });
    T::run('تلاش مجدد فقط روی بن‌بست', function () {
        $mk = function (string $state, int $driver) {
            $e = new class($state) extends PDOException {
                public function __construct(string $s) { parent::__construct('deadlock'); $this->code = $s; }
            };
            $e->errorInfo = [$state, $driver, 'x'];
            return $e;
        };
        $n = 0;
        $r = DB::transaction(function () use (&$n, $mk) {
            $n++;
            if ($n < 3) { throw $mk('40001', 1213); }
            return 'ok';
        }, 2);
        T::eq(3, $n, 'بعد از دو بن‌بست، بار سوم موفق شد');
        T::eq('ok', $r, 'نتیجه برگشت');
        $m = 0;
        try {
            DB::transaction(function () use (&$m, $mk) { $m++; throw $mk('HY000', 1205); }, 2);
        } catch (PDOException $e) {
        }
        T::eq(1, $m, 'lock wait timeout تلاش مجدد ندارد');
        $k = 0;
        try {
            DB::transaction(function () use (&$k) { $k++; throw new RuntimeException('rule'); }, 2);
        } catch (RuntimeException $e) {
        }
        T::eq(1, $k, 'خطای عادی تلاش مجدد ندارد');
    });

    T::section('Migrator');
    T::run('ساخت از صفر و تکرارپذیر', function () {
        TDB::fresh();
        $tables = array_column(DB::getAll('SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 't');
        foreach (['users', 'students', 'classes', 'enrolls', 'terms', 'settings', 'schema_migrations'] as $t) {
            T::ok(in_array($t, $tables, true), "جدول {$t} ساخته شد");
        }
        $fks = (int)DB::getRow("SELECT COUNT(*) c FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY'")['c'];
        T::ok($fks >= 8, "کلیدهای خارجی ساخته شد ({$fks})");
        T::eq([], Migrator::createMissingTables(), 'اجرای دوباره چیزی نمی‌سازد');
        T::eq([], Migrator::pending(), 'مهاجرتی در صف نیست');
        $r = Migrator::run();
        T::eq(null, $r['error'], 'run دوباره بدون خطا');
    });
}
exit(T::finish());
