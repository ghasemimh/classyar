<?php
require __DIR__ . '/bootstrap_app.php';
require_once $ROOT . '/tests/lib.php';
require_once $ROOT . '/tests/db.php';

Auth::startSession();   // پیش از هر خروجی (در CLI بعد از اولین echo سشن شروع نمی‌شود)

if (TDB::available()) {
    TDB::fresh();   // بدون ردیف‌های باقی‌مانده از اجرای قبلی؛ پیش‌فرض‌ها باید روی دیتابیس تمیز سنجیده شوند
    Permissions::flush();
}

class TRouter extends Router { public static function t(array $g): bool { return self::allowed($g); } }

T::section('دسترسی‌ها: ثبت قابلیت‌ها');
T::run('registry', function () {
    $reg = Permissions::registry();
    $bad = [];
    foreach ($reg as $cap => $d) {
        if (!preg_match('/^[a-z]+\.[a-z]+$/', $cap) || empty($d['label']) || empty($d['group']) || !$d['roles']) { $bad[] = $cap; }
        foreach ($d['roles'] as $r) { if (!isset(Permissions::ROLE_LABELS[$r])) { $bad[] = "$cap:$r"; } }
    }
    T::eq([], $bad, 'همهٔ قابلیت‌ها برچسب، گروه و نقش معتبر دارند');
    T::ok(!empty($reg['permissions.manage']['locked']), 'مدیریت دسترسی‌ها قفل است');
});
T::run('پیش‌فرض‌ها = رفتار قبلی برنامه', function () {
    $exp = [
        'dashboard.view' => ['admin', 'guide'], 'catalog.manage' => ['admin'], 'catalog.view' => ['admin', 'guide'],
        'teacher.panel' => ['admin', 'guide', 'teacher'], 'enroll.student' => ['admin', 'student'], 'enroll.admin' => ['admin', 'guide'],
        'finance.view' => ['admin', 'guide'], 'finance.sms' => ['admin'], 'settings.view' => ['admin', 'guide'], 'settings.manage' => ['admin'],
        'users.manage' => ['admin'], 'students.edit' => ['admin', 'guide'], 'permissions.manage' => ['admin'],
    ];
    foreach ($exp as $cap => $roles) {
        foreach (array_keys(Permissions::ROLE_LABELS) as $role) {
            T::eq(in_array($role, $roles, true), Permissions::can($role, $cap), "{$cap} برای {$role}");
        }
    }
    T::eq(false, Permissions::can(null, 'dashboard.view'), 'مهمان هیچ قابلیتی ندارد');
    T::eq(false, Permissions::can('admin', 'no.such'), 'قابلیت ناموجود رد می‌شود (حتی برای مدیر)');
    T::eq(false, Permissions::can('hacker', 'dashboard.view'), 'نقش ناشناخته رد می‌شود');
});

T::section('گارد مسیرها');
T::run('هر مسیر گارد صریح و معتبر دارد', function () use ($ROOT) {
    $src = (string)file_get_contents($ROOT . '/app/core/routes.php');
    preg_match_all("/Router::(get|post)\('([^']*)',\s*'([^']+)'(,\s*(\[[^\]]*\]))?\);/", $src, $m, PREG_SET_ORDER);
    $noGuard = []; $badCap = []; $public = [];
    $reg = Permissions::registry();
    foreach ($m as $r) {
        $g = $r[5] ?? '';
        if ($g === '') { $noGuard[] = $r[1] . ' ' . $r[2]; continue; }
        if (str_contains($g, "'public'")) { $public[] = $r[1] . ' ' . $r[2]; }
        if (preg_match("/'can'\s*=>\s*'([^']+)'/", $g, $c) && !isset($reg[$c[1]])) { $badCap[] = $r[2] . ' → ' . $c[1]; }
    }
    T::ok(count($m) >= 85, 'مسیرها خوانده شد (' . count($m) . ')');
    T::eq([], $noGuard, 'هیچ مسیری بدون گارد نیست');
    T::eq([], $badCap, 'همهٔ قابلیت‌های مسیرها در registry هستند');
    sort($public);
    $expect = ['get brand/{kind}', 'get font/{id}', 'get login', 'get login/emergency', 'get lti/login', 'post login', 'post login/emergency', 'post lti/launch', 'post lti/login'];
    sort($expect);
    T::eq($expect, $public, 'فقط ورود/LTI عمومی‌اند');
});
T::run('پیش‌فرضِ بسته (fail-closed)', function () {
    T::eq(false, TRouter::t([]), 'مسیر بدون گارد بسته است');
    T::eq(true, TRouter::t(['public' => true]), 'public');
    T::eq(true, TRouter::t(['auth' => true]), 'auth');
    T::eq(false, TRouter::t(['can' => 'no.such']), 'can با قابلیت ناموجود بسته است');
});
T::run('هدرهای امنیتی', function () {
    $h = Security::build('https://lms.school.test:8443/moodle', true);
    T::ok(in_array('X-Content-Type-Options: nosniff', $h, true), 'nosniff');
    T::ok(in_array("Content-Security-Policy: frame-ancestors 'self' https://lms.school.test:8443", $h, true), 'فقط مودل اجازهٔ قاب‌گرفتن دارد');
    T::ok((bool)array_filter($h, fn($x) => str_starts_with($x, 'Strict-Transport-Security')), 'HSTS روی https');
    T::eq(false, (bool)array_filter(Security::build('', false), fn($x) => str_starts_with($x, 'Strict-Transport-Security')), 'بدون HSTS روی http');
    T::ok(str_contains(implode('|', Security::build('', false)), "frame-ancestors 'self'"), 'بدون مودل فقط خودش');
    foreach (['javascript:alert(1)', 'ftp://x.test', 'https://evil.test; script-src *', "https://a.test'b"] as $bad) {
        T::ok(!str_contains(implode('|', Security::build($bad, false)), 'script-src') && !str_contains(implode('|', Security::build($bad, false)), 'ftp:'), "آدرس مخرب تزریق نمی‌شود: {$bad}");
    }
});

if (!TDB::available()) { T::skip('بخش دیتابیسی', 'دیتابیس تست در دسترس نیست'); exit(T::finish()); }

TDB::fresh();
TDB::seedBasics();
DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);
DB::insert('users', ['mdl_id' => 700003, 'role' => 'guide']);
TDB::makeStudent(1);
$run = function (string $method, string $path, string $role, array $post = [], bool $csrf = true) {
    putenv($csrf ? 'CY_NO_CSRF' : 'CY_NO_CSRF=1');
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', $method, $path, $role, json_encode($post)];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    putenv('CY_NO_CSRF');
    return $out;
};
$denied = fn($o) => str_contains($o, 'cy-error-code') && str_contains($o, '>403<');

T::section('دسترسی‌ها: ذخیره و اثر واقعی');
T::run('ذخیره فقط تفاوت‌ها', function () {
    Permissions::reset();
    $matrix = [];
    foreach (Permissions::EDITABLE_ROLES as $role) {
        foreach (Permissions::registry() as $cap => $d) {
            if (empty($d['locked']) && in_array($role, $d['roles'], true)) { $matrix[$role][$cap] = '1'; }
        }
    }
    T::eq(0, Permissions::save($matrix), 'ماتریسِ برابر پیش‌فرض = صفر ردیف');
    T::eq(0, (int)DB::getRow('SELECT COUNT(*) c FROM permissions')['c'], 'جدول خالی است');
    $matrix['student']['finance.view'] = '1';
    T::eq(1, Permissions::save($matrix), 'یک تفاوت = یک ردیف');
    T::eq(true, Permissions::can('student', 'finance.view'), 'دانش‌آموز حالا مالی را می‌بیند');
    T::eq(false, Permissions::can('student', 'finance.sms'), 'بقیه تغییری نکرد');
    unset($matrix['guide']['dashboard.view']);
    Permissions::save($matrix);
    T::eq(false, Permissions::can('guide', 'dashboard.view'), 'راهنما داشبورد را از دست داد');
    T::eq(true, Permissions::can('admin', 'dashboard.view'), 'مدیر همیشه دارد');
    Permissions::reset();
    T::eq(false, Permissions::can('student', 'finance.view'), 'برگشت به پیش‌فرض');
});
T::run('دسترسی به صفحهٔ دسترسی‌ها', function () use ($run, $denied) {
    $o = $run('GET', 'permissions', 'admin');
    T::ok(str_contains($o, 'allow[student][finance.view]') && !preg_match('/Warning|Notice|UNCAUGHT/', $o), 'مدیر ماتریس را می‌بیند');
    T::ok(!str_contains($o, 'name="allow[student][permissions.manage]"'), 'قابلیت قفل‌شده تیک ندارد');
    foreach (['guide', 'teacher', 'student', 'guest'] as $r) {
        $o = $run('GET', 'permissions', $r);
        T::ok(!str_contains($o, 'allow[student]') , "{$r} ماتریس را نمی‌بیند");
    }
    $o = $run('POST', 'permissions', 'student', ['allow' => ['student' => ['permissions.manage' => '1']]]);
    T::eq(0, (int)DB::getRow("SELECT COUNT(*) c FROM permissions WHERE capability = 'permissions.manage'")['c'], 'دانش‌آموز نمی‌تواند دسترسی را عوض کند');
});
T::run('تغییر دسترسی روی صفحه‌ها اثر واقعی دارد', function () use ($run, $denied) {
    T::ok($denied($run('GET', 'finance', 'student')), 'پیش‌فرض: دانش‌آموز مالی را نمی‌بیند (۴۰۳)');
    $m = [];
    foreach (Permissions::EDITABLE_ROLES as $role) { foreach (Permissions::registry() as $cap => $d) { if (empty($d['locked']) && in_array($role, $d['roles'], true)) { $m[$role][$cap] = '1'; } } }
    $m['student']['finance.view'] = '1';
    $run('POST', 'permissions', 'admin', ['allow' => $m]);
    $o = $run('GET', 'finance', 'student');
    T::ok(!$denied($o) && str_contains($o, 'مالی'), 'بعد از دادن دسترسی، دانش‌آموز مالی را می‌بیند');
    $m2 = $m; unset($m2['guide']['finance.view']);
    $run('POST', 'permissions', 'admin', ['allow' => $m2]);
    T::ok($denied($run('GET', 'finance', 'guide')), 'بعد از گرفتن دسترسی، راهنما ۴۰۳ می‌گیرد');
    T::ok(!$denied($run('GET', 'finance', 'admin')), 'مدیر همیشه دارد');
    $run('POST', 'permissions', 'admin', ['action' => 'reset']);
    T::ok($denied($run('GET', 'finance', 'student')), 'بعد از بازنشانی دوباره بسته است');
});

T::section('CSRF روی همهٔ POSTها');
T::run('POST بدون توکن رد می‌شود (به‌جز LTI)', function () use ($ROOT, $run) {
    preg_match_all("/Router::post\('([^']*)'/", (string)file_get_contents($ROOT . '/app/core/routes.php'), $m);
    $leaks = [];
    foreach ($m[1] as $path) {
        if (in_array($path, ['lti/login', 'lti/launch'], true)) { continue; }
        $p = preg_replace('/\{\w+\}/', '1', $path);
        $o = $run('POST', $p, 'admin', ['x' => '1'], false);
        if (!(str_contains($o, 'cy-error-code') && str_contains($o, '>400<'))) { $leaks[] = $path; }
    }
    T::eq([], $leaks, 'همهٔ POSTها (' . (count($m[1]) - 2) . ') توکن CSRF می‌خواهند');
});
exit(T::finish());
