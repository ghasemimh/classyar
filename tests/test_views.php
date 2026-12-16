<?php
require __DIR__ . '/bootstrap.php';

T::section('قالب‌ها: قواعد ظاهر یکدست');
$viewsDir = $ROOT . '/app/views';
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
        $files[] = $f->getPathname();
    }
}
sort($files);
T::ok(count($files) > 25, 'قالب‌ها پیدا شد (' . count($files) . ')');

T::run('بدون خطای سینتکس', function () use ($files) {
    $bad = [];
    foreach ($files as $f) {
        $out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f) . ' 2>&1');
        if (!str_contains($out, 'No syntax errors')) { $bad[] = basename($f); }
    }
    T::eq([], $bad, 'همهٔ قالب‌ها سالم‌اند');
});

T::run('قواعد یکدستی', function () use ($files, $viewsDir) {
    $legacyGrad = [];
    $nativeDialogs = [];
    $noGuard = [];
    foreach ($files as $f) {
        $rel = str_replace($viewsDir . '/', '', $f);
        $s = str_replace("\r", '', (string)file_get_contents($f));
        if (preg_match('/bg-gradient-to-r from-(?:amber|yellow)-400 to-orange-500|from-(?:rose-500 to-red-600|red-500 to-pink-600)|from-sky-[56]00 to-indigo-600|from-teal-600 to-emerald-500|from-(?:gray|slate)-400 to-(?:gray|slate)-600/', $s)) {
            $legacyGrad[] = $rel;
        }
        if (preg_match('/(?<![A-Za-z_.$])(?:alert|confirm)\(/', $s)) {
            $nativeDialogs[] = $rel;
        }
        if (!str_contains($s, "defined('CLASSYAR_APP')") && !str_starts_with($rel, 'assets/')) {
            $noGuard[] = $rel;
        }
    }
    T::eq([], $legacyGrad, 'گرادیان دکمه‌ها فقط از کلاس‌های cy-grad-* می‌آید');
    T::eq([], $nativeDialogs, 'alert/confirm مرورگر استفاده نشده (به‌جایش classyarConfirm)');
    T::eq([], $noGuard, 'همهٔ قالب‌ها گارد CLASSYAR_APP دارند');
});

T::run('کلاس‌های مشترک در CSS تعریف شده‌اند', function () use ($viewsDir) {
    $css = (string)file_get_contents($viewsDir . '/assets/css/ui.css') . (string)file_get_contents($viewsDir . '/assets/css/palette.css');
    foreach (['cy-grad-warn', 'cy-grad-danger', 'cy-grad-info', 'cy-grad-success', 'cy-grad-muted', 'cy-alert-success', 'cy-alert-error', 'cy-plain-card', 'cy-error-code', '--p-500:', '[data-theme="dark"]', '.glass-card'] as $needle) {
        T::ok(str_contains($css, $needle), "style.css شامل {$needle}");
    }
    // هر cy-grad-* که در قالب‌ها استفاده شده باید در CSS تعریف شده باشد
    $used = [];
    foreach (glob($viewsDir . '/*/*.php') as $f) {
        preg_match_all('/cy-(?:grad|alert)-[a-z]+/', (string)file_get_contents($f), $m);
        foreach ($m[0] as $c) { $used[$c] = true; }
    }
    $undefined = array_values(array_filter(array_keys($used), fn($c) => !str_contains($css, '.' . $c)));
    T::eq([], $undefined, 'هیچ کلاس cy-* بی‌تعریف نیست');
    $header = (string)file_get_contents($viewsDir . '/layouts/header.php');
    T::ok(!str_contains($header, '--page-grad-from'), 'توکن‌های قدیمی در هدر نیست');
    T::ok(str_contains((string)file_get_contents($viewsDir . '/layouts/assets_head.php'), 'ui.css') && str_contains($header, 'assets_head.php'), 'هدر CSSهای جدید را (نسخه‌دار) می‌خواند');
});

T::section('قالب‌ها: رندر واقعی');
T::run('صفحهٔ ورود (ترکیب روش‌ها) و صفحهٔ پیام', function () use ($CFG, $viewsDir) {
    $CFG->assets = 'http://localhost/classyar/app/views/assets';
    foreach ([['lti'], ['password'], ['lti', 'password']] as $methods) {
        $csrfField = '_csrf'; $csrfToken = 'tok'; $error = ''; $username = 'ali<b>'; $moodleUrl = 'https://m.example/';
        ob_start();
        include $viewsDir . '/auth/login.php';
        $html = ob_get_clean();
        $label = implode('+', $methods);
        T::ok(str_contains($html, 'cy-plain-card') && str_contains($html, 'css/ui.css?v='), "ورود [{$label}] با قالب مشترک");
        T::ok(!str_contains($html, '<b>'), "ورود [{$label}] ورودی کاربر escape می‌شود");
        T::ok(!preg_match('/Warning|Notice|Deprecated/', $html), "ورود [{$label}] بدون هشدار");
        T::eq(in_array('password', $methods, true), str_contains($html, 'name="password"'), "ورود [{$label}] فرم رمز فقط وقتی فعال است");
    }
    $title = 'عنوان <x>'; $text = 'متن'; $code = 'c1'; $moodleUrl = ''; $homeUrl = 'http://h/';
    ob_start();
    include $viewsDir . '/auth/message.php';
    $html = ob_get_clean();
    T::ok(str_contains($html, 'بازگشت به صفحه اصلی') && str_contains($html, 'کد: c1') && !str_contains($html, '<x>'), 'صفحهٔ پیام: دکمه، کد، escape');
});

if (!TDB::available()) {
    T::skip('رندر صفحه‌های خطای داخل برنامه', 'دیتابیس تست در دسترس نیست');
} else {
    TDB::fresh();
    TDB::seedBasics();
    DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);
    $run = function (string $method, string $path, string $role) {
        $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', $method, $path, $role, '{}'];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($p);
        return $out;
    };
    T::run('خطای ۴۰۴ داخل برنامه', function () use ($run) {
        $out = $run('GET', 'no/such/page', 'admin');
        T::ok(str_contains($out, 'cy-error-code') && str_contains($out, '404'), 'کارت خطای مشترک نمایش داده می‌شود');
        T::ok(!preg_match('/from-(?:yellow|orange|red|pink|purple)-/', $out), 'رنگ‌های رنگین‌کمانیِ قدیمی نیست');
        T::ok(!preg_match('/Warning|Notice|Deprecated/', $out), 'بدون هشدار PHP');
    });
    T::run('صفحهٔ ورود برای مهمان', function () use ($run) {
        $out = $run('GET', 'login', 'guest');
        T::ok(str_contains($out, 'cy-plain-card'), 'صفحهٔ ورود با قالب مشترک');
    });
    T::run('۴۰۳ برای دانش‌آموزِ وارد‌شده در صفحهٔ مدیر', function () use ($run) {
        $out = $run('GET', 'category', 'student');
        T::ok(str_contains($out, 'cy-error-code') && str_contains($out, '403'), 'کارت ۴۰۳ مشترک');
    });
}
exit(T::finish());
