<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/throttle.php';
require_once $ROOT . '/app/services/userCache.php';
require_once $ROOT . '/app/services/localAdmin.php';
require_once $ROOT . '/app/services/backup.php';

/** 3.9.0 فاز ۱: کش محلی کاربران و ادمین اضطراری محلی. بخش دیتابیسی بدون دیتابیس تست skip می‌شود. */

T::section('ادمین اضطراری: بدون دیتابیس');
T::run('سیاست رمز و نام‌کاربری', function () {
    T::eq(null, LocalAdmin::passwordProblem('درست-و-حسابی 2026', 'emergency'), 'رمز فارسی/ترکیبی معتبر است');
    T::eq(null, LocalAdmin::passwordProblem('Tr0ub4dor&3xyz', 'emergency'), 'رمز لاتین ترکیبی معتبر است');
    T::ok(LocalAdmin::passwordProblem('Short1!') !== null, 'کوتاه‌تر از ۱۲ رد می‌شود');
    T::ok(LocalAdmin::passwordProblem(str_repeat('a1', 37)) !== null, 'بیش از ۷۲ بایت رد می‌شود (محدودیت bcrypt)');
    T::ok(LocalAdmin::passwordProblem('aaaaaaaaaaaa1') !== null, 'تکراری رد می‌شود');
    T::ok(LocalAdmin::passwordProblem('abcdefghijklmnop') !== null, 'فقط یک نوع نویسه رد می‌شود');
    T::ok(LocalAdmin::passwordProblem('1234567890123456') !== null, 'فقط عدد رد می‌شود');
    T::ok(LocalAdmin::passwordProblem(' Valid pass 12345 ') !== null, 'فاصلهٔ ابتدا/انتها رد می‌شود');
    T::ok(LocalAdmin::passwordProblem("Valid\x07pass12345") !== null, 'نویسهٔ کنترلی رد می‌شود');
    T::ok(LocalAdmin::passwordProblem('xx-emergency-7391', 'emergency') !== null, 'شامل نام کاربری رد می‌شود');
    T::ok(LocalAdmin::passwordProblem('Password1234') !== null, 'رمز رایج رد می‌شود');

    foreach (['emergency', 'ali.rezaei', 'a-b_c9', 'abc'] as $ok) { T::ok(LocalAdmin::validUsername($ok), "نام معتبر: $ok"); }
    foreach (['ab', 'Admin', '-abc', 'a b c', 'نام', str_repeat('a', 33), ''] as $bad) { T::ok(!LocalAdmin::validUsername($bad), 'نام نامعتبر: ' . ($bad === '' ? '(خالی)' : $bad)); }
});
T::run('IP و CIDR', function () {
    T::ok(LocalAdmin::ipAllowed('1.2.3.4', []), 'فهرست خالی = همه');
    T::ok(LocalAdmin::ipAllowed('203.0.113.5', ['203.0.113.5']), 'IP دقیق');
    T::ok(!LocalAdmin::ipAllowed('203.0.113.6', ['203.0.113.5']), 'IP دیگر رد');
    T::ok(LocalAdmin::ipAllowed('10.0.5.9', ['10.0.0.0/16']), 'داخل /16');
    T::ok(!LocalAdmin::ipAllowed('10.1.5.9', ['10.0.0.0/16']), 'بیرون /16');
    T::ok(LocalAdmin::ipAllowed('192.168.1.130', ['192.168.1.128/25']), 'مرز بیتی /25 (داخل)');
    T::ok(!LocalAdmin::ipAllowed('192.168.1.127', ['192.168.1.128/25']), 'مرز بیتی /25 (بیرون)');
    T::ok(LocalAdmin::ipAllowed('2001:db8::1', ['2001:db8::/32']), 'IPv6 داخل');
    T::ok(!LocalAdmin::ipAllowed('2001:db9::1', ['2001:db8::/32']), 'IPv6 بیرون');
    T::ok(!LocalAdmin::ipAllowed('2001:db8::1', ['10.0.0.0/8']), 'نسخهٔ IP نامطابق رد');
    T::ok(!LocalAdmin::ipAllowed('not-an-ip', ['10.0.0.0/8']), 'IP خراب رد');
    [$ok, $bad] = LocalAdmin::parseRules("1.2.3.4, 10.0.0.0/8;  bad  , 1.2.3.4/40 ::1");
    T::eq(['1.2.3.4', '10.0.0.0/8', '::1'], $ok, 'قاعده‌های معتبر');
    T::eq(['bad', '1.2.3.4/40'], $bad, 'قاعده‌های نامعتبر');
});
T::run('هش ساختگی و تعریف تنظیم‌ها', function () {
    $dummy = (new ReflectionClassConstant('LocalAdmin', 'DUMMY_HASH'))->getValue();
    $info = password_get_info($dummy);
    T::eq('2y', $info['algo'], 'هش ساختگی bcrypt است');
    T::eq(12, $info['options']['cost'] ?? 0, 'هزینهٔ هش ساختگی با هش واقعی برابر است');
    $defs = Setting::definitions();
    T::eq(LocalAdmin::MODES, array_keys($defs['Emergency Login Mode']['options']), 'گزینه‌های حالت = MODES');
    T::eq('off', $defs['Emergency Login Mode']['default'], 'پیش‌فرض: خاموش');
    foreach (['Emergency Login Mode', 'Emergency Allowed IPs', 'Emergency Session Minutes', 'Profile Cache Max Age'] as $n) {
        T::ok(!empty($defs[$n]['hidden']), "$n در فرم تنظیمات نمایش داده نمی‌شود");
    }
});

T::section('کش مشخصات کاربر: بدون دیتابیس');
T::run('normalize / toMoodleUser / تازگی', function () {
    $d = UserCache::normalize([
        'id' => '77', 'username' => ' Ali.R ', 'firstname' => 'علی', 'lastname' => 'رضایی', 'email' => 'a@b.c', 'idnumber' => "12\x00 34",
        'profileimageurl' => 'https://m.test/p.png', 'suspended' => 0, 'confirmed' => 1, 'firstaccess' => 1700000000, 'phone1' => '0912', 'phone2' => '0913',
    ]);
    T::eq(77, $d['mdl_id'], 'mdl_id عدد می‌شود');
    T::eq('ali.r', $d['username'], 'نام کاربری trim و lowercase می‌شود');
    T::eq('علی رضایی', $d['fullname'], 'نام کامل از نام و نام‌خانوادگی ساخته می‌شود');
    T::eq('12 34', $d['idnumber'], 'نویسهٔ کنترلی حذف می‌شود');
    T::ok(!array_key_exists('phone1', $d) && !array_key_exists('phone2', $d), 'شماره تلفن ذخیره نمی‌شود');
    T::eq(0, $d['mdl_suspended'], 'فعال');
    T::eq(1, UserCache::normalize(['id' => 1, 'suspended' => 1])['mdl_suspended'], 'معلق مودل');
    T::eq(1, UserCache::normalize(['id' => 1, 'confirmed' => 0])['mdl_suspended'], 'تأییدنشده هم مانند معلق');
    T::eq(100, mb_strlen(UserCache::normalize(['id' => 1, 'firstname' => str_repeat('ب', 500)])['firstname'], 'UTF-8'), 'طول بریده می‌شود');

    $back = UserCache::toMoodleUser($d + ['source' => 'login', 'synced_at' => 1]);
    T::eq(77, $back['id'], 'id برمی‌گردد');
    T::eq('https://m.test/p.png', $back['profileimageurl'], 'نام ستون به کلید مودل برمی‌گردد');
    T::eq(1, $back['confirmed'], 'confirmed ثابت 1');

    T::ok(UserCache::isFresh(['synced_at' => 1000], 1000 + 86400, 2 * 86400), 'تازه');
    T::ok(!UserCache::isFresh(['synced_at' => 1000], 1000 + 3 * 86400, 2 * 86400), 'کهنه');
    T::ok(!UserCache::isFresh(['synced_at' => 0], 5, 100), 'بدون زمان همگام‌سازی = کهنه');
});

T::section('مسیرها، مهاجرت‌ها و پشتیبان (ایستا)');
T::run('اتصال بخش‌ها', function () use ($ROOT) {
    $routes = (string)file_get_contents($ROOT . '/app/core/routes.php');
    T::ok((bool)preg_match("/Router::get\('login\/emergency', 'lti@emergency', \['public' => true\]\)/", $routes), 'GET login/emergency عمومی است');
    T::ok((bool)preg_match("/Router::post\('login\/emergency', 'lti@emergencyLogin', \['public' => true\]\)/", $routes), 'POST login/emergency عمومی است (CSRF روتر اعمال می‌شود)');
    $auth = (string)file_get_contents($ROOT . '/app/controllers/auth.php');
    T::ok(str_contains($auth, "'login/emergency'"), 'Auth: مسیر عمومی');
    $maint = (string)file_get_contents($ROOT . '/app/services/maintenance.php');
    T::ok(str_contains($maint, "'login/emergency'"), 'حالت تعمیر: مسیر باز می‌ماند');
    foreach (['009_user_profiles.php', '010_local_admins.php'] as $f) { T::ok(is_file($ROOT . '/app/migrations/' . $f), "مهاجرت $f"); }
    $bk = (string)file_get_contents($ROOT . '/app/services/backup.php');
    T::ok(str_contains($bk, 'userprofilestable') && str_contains($bk, 'localadminstable'), 'جدول‌های تازه در Backup::tables');
    T::ok(str_contains((string)file_get_contents($ROOT . '/tools/local-admin.php'), "PHP_SAPI !== 'cli'"), 'ابزار فقط CLI');
});

if (!TDB::available()) {
    T::skip('ادمین اضطراری و کش با دیتابیس', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}

TDB::fresh();
$adminUid = (int)DB::insert('users', ['mdl_id' => 810001, 'role' => 'admin']);
$teacherUid = (int)DB::insert('users', ['mdl_id' => 810002, 'role' => 'teacher']);
$goodPw = 'درست-و-حسابی 2026';

T::section('مهاجرت‌ها و کش با دیتابیس');
T::run('جدول‌ها و پشتیبان', function () {
    T::ok(Migrator::tableExists('user_profiles') && Migrator::tableExists('local_admins'), 'جدول‌ها ساخته شدند');
    T::eq('off', LocalAdmin::mode(), 'حالت پیش‌فرض: خاموش');
    $tables = Backup::tables();
    T::ok(in_array('user_profiles', $tables, true) && in_array('local_admins', $tables, true), 'در پشتیبان می‌آیند');
});
T::run('UserCache: ذخیره، به‌روزرسانی، جابه‌جایی mdl_id', function () use ($adminUid, $teacherUid) {
    T::ok(UserCache::store($adminUid, ['id' => 810001, 'username' => 'Boss', 'fullname' => 'مدیر تست', 'email' => 'b@x.y']), 'ذخیره');
    $r = UserCache::find($adminUid);
    T::eq('boss', $r['username'], 'نام کاربری ذخیره شد');
    T::ok(UserCache::store($adminUid, ['id' => 810001, 'username' => 'boss', 'fullname' => 'نام تازه']), 'به‌روزرسانی (upsert)');
    T::eq('نام تازه', UserCache::find($adminUid)['fullname'], 'ردیف به‌روز شد');
    T::eq(1, (int)DB::getRow('SELECT COUNT(*) c FROM user_profiles')['c'], 'ردیف تکراری ساخته نشد');
    T::ok(UserCache::store($teacherUid, ['id' => 810001, 'username' => 'boss']), 'همان mdl_id برای users.id دیگر');
    T::eq(null, UserCache::find($adminUid), 'ردیف کهنه برداشته شد');
    UserCache::store($adminUid, ['id' => 810001, 'username' => 'boss', 'fullname' => 'مدیر تست']);
    T::ok(UserCache::asMoodleUser(810001) !== null, 'کش تازه برای ورود قابل استفاده است');
    T::ok(UserCache::asMoodleUser(810001, time() + 400 * 86400) === null, 'کش خیلی کهنه استفاده نمی‌شود');
    T::eq(null, UserCache::asMoodleUser(999999), 'کاربر ناشناس: null');
    T::ok(!UserCache::store(0, ['id' => 5]), 'users.id نامعتبر ذخیره نمی‌شود');
});

T::section('ادمین اضطراری با دیتابیس');
T::run('ساخت حساب و قوانین', function () use ($adminUid, $teacherUid, $goodPw) {
    [$ok] = LocalAdmin::create($teacherUid, 'teach', $goodPw);
    T::ok(!$ok, 'برای غیرمدیر ساخته نمی‌شود');
    [$ok] = LocalAdmin::create(424242, 'ghost', $goodPw);
    T::ok(!$ok, 'برای کاربر ناموجود ساخته نمی‌شود');
    [$ok] = LocalAdmin::create($adminUid, 'boss-local', 'short');
    T::ok(!$ok, 'رمز ضعیف رد می‌شود');
    [$ok, $msg] = LocalAdmin::create($adminUid, 'boss-local', $goodPw);
    T::ok($ok, 'ساخته شد: ' . $msg);
    [$ok] = LocalAdmin::create($adminUid, 'other-name', $goodPw);
    T::ok(!$ok, 'حساب دوم برای همین مدیر رد می‌شود');
    $row = LocalAdmin::find('boss-local');
    T::ok(str_starts_with((string)$row['password_hash'], '$2y$12$') && !str_contains((string)$row['password_hash'], $goodPw), 'رمز فقط به‌صورت bcrypt ذخیره شد');
});
T::run('حالت خاموش و IP', function () use ($goodPw) {
    T::eq('disabled', LocalAdmin::availability('127.0.0.1'), 'خاموش');
    T::eq('emergency_unavailable', LocalAdmin::attempt('boss-local', $goodPw, '127.0.0.1')['code'], 'خاموش: ورود رد می‌شود حتی با رمز درست');
    LocalAdmin::setMode('always');
    [$ok] = LocalAdmin::setAllowedIps('10.9.9.9');
    T::ok($ok, 'IP مجاز تنظیم شد');
    T::eq('ip_denied', LocalAdmin::availability('127.0.0.1'), 'IP غیرمجاز');
    T::eq('emergency_unavailable', LocalAdmin::attempt('boss-local', $goodPw, '127.0.0.1')['code'], 'IP غیرمجاز: رد');
    T::ok(!LocalAdmin::setAllowedIps('zzz')[0], 'IP نامعتبر ذخیره نمی‌شود');
    LocalAdmin::setAllowedIps('');
    T::eq('ok', LocalAdmin::availability('127.0.0.1'), 'بدون محدودیت IP: مجاز');
});
T::run('حالت outage', function () use ($goodPw) {
    global $MDL;
    $old = $MDL->wwwroot;
    $srv = stream_socket_server('tcp://127.0.0.1:0', $en, $es);
    T::ok((bool)$srv, 'سرور TCP ساختگیِ مودل بالا آمد');
    if ($srv) {
        $MDL->wwwroot = 'http://' . stream_socket_get_name($srv, false);
        LocalAdmin::setMode('outage');
        LocalAdmin::noteMoodleUp();
        T::eq('not_outage', LocalAdmin::availability('127.0.0.1'), 'مودل در دسترس و بدون نشانه: بسته');
        T::eq('emergency_unavailable', LocalAdmin::attempt('boss-local', $goodPw, '127.0.0.1')['code'], 'مودل سالم: ورود اضطراری رد');
        LocalAdmin::noteMoodleDown();
        T::eq('ok', LocalAdmin::availability('127.0.0.1'), 'نشانهٔ تازهٔ قطعی: باز');
        T::ok(LocalAdmin::linkVisible(), 'لینک در صفحهٔ ورود دیده می‌شود');
        LocalAdmin::noteMoodleUp();
        T::ok(!LocalAdmin::recentlyDown(), 'پاک‌شدن نشانه بعد از ارتباط موفق');
        LocalAdmin::noteMoodleDown(time() - LocalAdmin::DOWN_TTL - 5);
        T::ok(!LocalAdmin::recentlyDown(), 'نشانهٔ کهنه منقضی می‌شود');
        LocalAdmin::noteMoodleUp();
        fclose($srv);
        $MDL->wwwroot = 'http://127.0.0.1:1';
        T::eq('ok', LocalAdmin::availability('127.0.0.1'), 'پورت مودل بسته: قطعی تشخیص داده می‌شود');
    }
    $MDL->wwwroot = $old;
    LocalAdmin::setMode('always');
});
T::run('ورود: موفق، رمز غلط، قفل، غیرفعال، تغییر نقش', function () use ($goodPw, $adminUid) {
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $bad = LocalAdmin::attempt('boss-local', 'wrong-pass-123', '127.0.0.1');
    T::eq('invalid_credentials', $bad['code'], 'رمز غلط');
    T::eq('invalid_credentials', LocalAdmin::attempt('nobody-here', 'wrong-pass-123', '127.0.0.1')['code'], 'کاربر ناموجود: همان پیام');
    $ok = LocalAdmin::attempt('boss-local', $goodPw, '127.0.0.1');
    T::ok($ok['ok'] && (int)$ok['user']['id'] === $adminUid, 'ورود با رمز درست');
    T::ok(LocalAdmin::sessionStillValid((int)$ok['admin']['id'], (int)$ok['admin']['password_changed_at']), 'سشن معتبر');
    T::eq('127.0.0.1', LocalAdmin::find('boss-local')['last_login_ip'], 'آخرین IP ثبت شد');

    // تغییر رمز سشن‌های باز را باطل می‌کند
    [$changed] = LocalAdmin::setPassword('boss-local', 'رمز-تازهٔ-خوب 777', time() + 5);
    T::ok($changed, 'تغییر رمز');
    T::ok(!LocalAdmin::sessionStillValid((int)$ok['admin']['id'], (int)$ok['admin']['password_changed_at']), 'سشن قدیمی باطل شد');
    T::eq('invalid_credentials', LocalAdmin::attempt('boss-local', $goodPw, '127.0.0.1')['code'], 'رمز قدیمی دیگر کار نمی‌کند');

    LocalAdmin::setEnabled('boss-local', false);
    T::eq('invalid_credentials', LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.1')['code'], 'غیرفعال: رد');
    LocalAdmin::setEnabled('boss-local', true);

    DB::query("UPDATE users SET role = 'teacher' WHERE id = :i", [':i' => $adminUid]);
    T::eq('invalid_credentials', LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.1')['code'], 'دیگر مدیر نیست: رد');
    DB::query("UPDATE users SET role = 'admin', suspend = 1 WHERE id = :i", [':i' => $adminUid]);
    T::eq('invalid_credentials', LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.1')['code'], 'معلق: رد');
    DB::query("UPDATE users SET suspend = 0 WHERE id = :i", [':i' => $adminUid]);
    T::ok(LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.1')['ok'], 'بعد از رفع تعلیق دوباره وارد می‌شود');
});
T::run('قفل حساب بعد از رمزهای غلط', function () {
    $row = LocalAdmin::find('boss-local');
    DB::query('UPDATE local_admins SET failed_count = :n WHERE id = :i', [':n' => LocalAdmin::MAX_FAILS - 1, ':i' => (int)$row['id']]);
    foreach (glob(rtrim($GLOBALS['CFG']->dataroot, '/') . '/tmp/throttle/*.json') ?: [] as $f) { @unlink($f); }
    LocalAdmin::attempt('boss-local', 'wrong-pass-123', '127.0.0.2');
    T::ok((int)LocalAdmin::find('boss-local')['locked_until'] > time(), 'قفل شد');
    T::eq('invalid_credentials', LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.3')['code'], 'حساب قفل: حتی رمز درست رد می‌شود');
    LocalAdmin::unlock('boss-local');
    T::ok(LocalAdmin::attempt('boss-local', 'رمز-تازهٔ-خوب 777', '127.0.0.3')['ok'], 'بعد از unlock وارد می‌شود');
});
T::run('محدودیت تلاش (LoginThrottle) روی نام اضطراری', function () {
    foreach (glob(rtrim($GLOBALS['CFG']->dataroot, '/') . '/tmp/throttle/*.json') ?: [] as $f) { @unlink($f); }
    $code = '';
    for ($i = 0; $i < 7; $i++) { $code = LocalAdmin::attempt('nobody-here', 'wrong-pass-123', '127.0.0.9')['code']; }
    T::eq('too_many_attempts', $code, 'پس از چند تلاش ناموفق، ورود بسته می‌شود');
});
T::run('حذف حساب', function () {
    [$ok] = LocalAdmin::remove('boss-local');
    T::ok($ok && LocalAdmin::find('boss-local') === null, 'حذف شد');
    T::ok(!LocalAdmin::sessionStillValid(1, 1), 'سشن حساب حذف‌شده باطل است');
});

exit(T::finish());
