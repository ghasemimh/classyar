<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/models/billing.php';
require_once $ROOT . '/app/services/sms.php';
require_once $ROOT . '/app/services/moodleAPI.php';

T::section('مالی: اعداد و پیامک');
T::run('Billing::toNumber و fa', function () {
    T::eq(40.0, Billing::toNumber('۴۰'), 'رقم فارسی');
    T::eq(1250.0, Billing::toNumber('1,250'), 'جداکنندهٔ هزارگان');
    T::eq(0.0, Billing::toNumber('abc'), 'متن = 0');
    T::eq(0.0, Billing::toNumber(-5), 'منفی = 0');
    T::eq(0.0, Billing::toNumber(null), 'null = 0');
    T::eq('۱٬۲۳۴٬۰۰۰', Billing::fa(1234000), 'رقم فارسی با جداکننده');
});
T::run('Sms::normalize', function () {
    foreach (['09123456789', '+989123456789', '00989123456789', '989123456789', '۰۹۱۲۳۴۵۶۷۸۹', '0912 345 6789', '9123456789'] as $m) {
        T::eq('9123456789', Sms::normalize($m), "«{$m}» معتبر است");
    }
    foreach (['', '0212345678', '091234', '12345678901', null, ['x']] as $m) {
        T::eq(null, Sms::normalize($m), 'نامعتبر: ' . json_encode($m));
    }
});

// ---- ارسال پیامک با یک sms.ir ساختگی
$port = 30000 + random_int(0, 9000);
$dir = sys_get_temp_dir() . '/cy_sms_' . getmypid();
@mkdir($dir);
file_put_contents($dir . '/router.php', '<?php
$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
file_put_contents("' . $dir . '/last.json", json_encode(["path" => $path, "key" => $_SERVER["HTTP_X_API_KEY"] ?? "", "body" => json_decode(file_get_contents("php://input"), true)]));
header("Content-Type: application/json");
if (($_SERVER["HTTP_X_API_KEY"] ?? "") !== "goodkey") { http_response_code(401); echo json_encode(["status" => 0, "message" => "کلید نامعتبر"]); return; }
if ($path === "/v1/credit") { echo json_encode(["status" => 1, "message" => "موفق", "data" => 1234]); return; }
echo json_encode(["status" => 1, "message" => "موفق", "data" => ["packId" => "x"]]);');
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $dir . '/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$up = false;
for ($i = 0; $i < 40 && !$up; $i++) {
    $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
    if ($s) { fclose($s); $up = true; } else { usleep(100000); }
}
if (!$up) {
    T::skip('sms.ir ساختگی', 'سرور داخلی PHP بالا نیامد');
} else {
    $CFG->sms_base_url = "http://127.0.0.1:{$port}/v1";
    $CFG->logpath = $dir . '/logs';
    T::run('بدون تنظیم', function () use ($CFG) {
        $CFG->sms_api_key = ''; $CFG->sms_line = 0;
        T::eq(false, Sms::configured(), 'تنظیم‌نشده شناسایی می‌شود');
        T::eq(false, Sms::credit()['ok'], 'credit بدون کلید رد می‌شود');
        T::eq(false, Sms::send([['mobile' => '9123456789', 'text' => 'x']])['ok'], 'send بدون کلید رد می‌شود');
    });
    T::run('کلید درست', function () use ($CFG, $dir) {
        $CFG->sms_api_key = 'goodkey'; $CFG->sms_line = 30001234;
        T::eq(true, Sms::configured(), 'تنظیم‌شده');
        $c = Sms::credit();
        T::ok($c['ok'] && str_contains($c['message'], '1234'), 'اعتبار خوانده شد');
        $r = Sms::send([['mobile' => '9123456789', 'text' => 'سلام الف'], ['mobile' => '9120000001', 'text' => 'سلام ب']]);
        T::eq(2, $r['sent'], 'دو پیامک ارسال شد');
        $last = json_decode(file_get_contents($dir . '/last.json'), true);
        T::eq('/v1/send/liketolike', $last['path'], 'مسیر like-to-like');
        T::eq('goodkey', $last['key'], 'کلید در هدر X-API-KEY');
        T::eq(30001234, $last['body']['lineNumber'], 'شمارهٔ خط عددی');
        T::eq(['سلام الف', 'سلام ب'], $last['body']['messageTexts'], 'متن هر گیرنده جدا');
        T::eq(['9123456789', '9120000001'], $last['body']['mobiles'], 'موبایل‌ها');
        $many = array_map(fn($i) => ['mobile' => '91200' . str_pad((string)$i, 5, '0', STR_PAD_LEFT), 'text' => 't'], range(1, 250));
        T::eq(250, Sms::send($many)['sent'], '۲۵۰ پیامک در چند بستهٔ ۱۰۰تایی');
    });
    T::run('کلید غلط و عدم نشت کلید در لاگ', function () use ($CFG, $dir) {
        $CFG->sms_api_key = 'badkey-SECRET123';
        $r = Sms::send([['mobile' => '9123456789', 'text' => 'x']]);
        T::eq(false, $r['ok'], 'رد شد');
        T::eq(1, $r['failed'], 'یک مورد ناموفق');
        T::ok(str_contains($r['message'], 'کلید نامعتبر'), 'پیام سرویس‌دهنده نشان داده می‌شود');
        $log = (string)@file_get_contents(Logger::path());
        T::ok(!str_contains($log, 'SECRET123'), 'کلید در لاگ نیست');
    });
}
if (is_resource($srv)) { proc_terminate($srv); proc_close($srv); }

// ---- محاسبهٔ صورت‌حساب (دیتابیس)
if (!TDB::available()) {
    T::skip('Billing::rows', 'دیتابیس تست در دسترس نیست');
    foreach (array_merge(glob($dir . '/*') ?: [], glob($dir . '/logs/*') ?: []) as $f) { if (is_file($f)) { @unlink($f); } }
    exit(T::finish());
}
TDB::fresh();
$b = TDB::seedBasics();
T::run('Billing::rows: جمع، ضریب، ملزومات پایه', function () use ($b, $CFG) {
    $c1 = TDB::makeClass($b, '1', 5);
    $b2 = $b;
    $b2['course'] = (int)DB::insert('courses', ['crsid' => 9002, 'name' => 'درس دوم', 'category_id' => $b['category']]);
    $c2 = TDB::makeClass($b2, '2', 5);   // درس متفاوت (یک درس را نمی‌شود دو بار برداشت)
    DB::query('UPDATE classes SET price = :p WHERE id = :i', [':p' => '120', ':i' => $c1]);
    DB::query('UPDATE classes SET price = :p WHERE id = :i', [':p' => '80', ':i' => $c2]);
    $s = TDB::makeStudent(1);
    $s2 = TDB::makeStudent(2);   // بدون کلاس: در صورت‌حساب نمی‌آید
    Enroll::addClass($s, $c1, $b['term']);
    Enroll::addClass($s, $c2, $b['term']);
    // دانش‌آموزِ پایهٔ ۷: ملزومات پایه هم اضافه می‌شود
    $seventh = Student::getCohortForGrade(7);
    DB::query('UPDATE students SET cohort = :c WHERE id = :i', [':c' => $seventh, ':i' => $s['id']]);
    Setting::write('Invoice Extras', json_encode(['7' => [['name' => 'جزوه', 'price' => 40]], '8' => [['name' => 'کتاب', 'price' => 999]]], JSON_UNESCAPED_UNICODE));
    Setting::write('Price Multiplier', '1000');
    Setting::flushCache();
    $rows = Billing::rows($b['term']);
    T::eq(1, count($rows), 'فقط دانش‌آموز دارای کلاس');
    $r = $rows[0];
    T::eq(3, count($r['items']), 'دو کلاس + یک ملزومات پایهٔ ۷ (کتاب پایهٔ ۸ نه)');
    T::eq(240.0, $r['sum'], '120 + 80 + 40');
    T::eq(240000.0, $r['total'], 'با ضریب 1000');
    T::eq(7, $r['grade'], 'پایه ۷');
    Setting::write('Price Multiplier', '1');
    Setting::flushCache();
    T::eq(240.0, Billing::rows($b['term'])[0]['total'], 'با ضریب 1');
    T::eq(1, count(Billing::rows($b['term'], (int)$s['id'])), 'فیلتر یک دانش‌آموز');
    T::eq([], Billing::rows($b['term'], (int)$s2['id']), 'دانش‌آموز بدون کلاس: خالی');
    T::eq([], Billing::rows($b['term'] + 999), 'ترم دیگر: خالی');
});
T::run('حذف کلاس از صورت‌حساب', function () use ($b) {
    $s = TDB::makeStudent(3);
    $c = TDB::makeClass($b, '3', 5);
    DB::query('UPDATE classes SET price = :p WHERE id = :i', [':p' => '50', ':i' => $c]);
    Enroll::addClass($s, $c, $b['term']);
    Enroll::removeClass($s, $c, $b['term']);
    $ids = array_column(Billing::rows($b['term']), 'student_id');
    T::ok(!in_array((int)$s['id'], $ids, true), 'کلاس حذف‌شده در صورت‌حساب نیست');
});
T::run('اعتبارسنجی تنظیم ملزومات', function () {
    T::eq(true, Setting::validate('Invoice Extras', '{"7":[{"name":"x","price":5}]}')[0], 'معتبر');
    T::eq(true, Setting::validate('Invoice Extras', '')[0], 'خالی = {}');
    T::eq(false, Setting::validate('Invoice Extras', 'not json')[0], 'JSON خراب');
    T::eq(false, Setting::validate('Invoice Extras', '{"7":[{"name":"","price":5}]}')[0], 'نام خالی');
    T::eq(false, Setting::validate('Invoice Extras', '{"7":[{"name":"x","price":"abc"}]}')[0], 'قیمت غیرعددی');
    T::eq(false, Setting::validate('Invoice Extras', '{"abc":[]}')[0], 'کلید غیرعددی');
    T::eq(false, Setting::validate('Price Multiplier', '0')[0], 'ضریب صفر');
});
foreach (array_merge(glob($dir . '/*') ?: [], glob($dir . '/logs/*') ?: []) as $f) { if (is_file($f)) { @unlink($f); } }
exit(T::finish());
