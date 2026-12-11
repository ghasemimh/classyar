<?php
require __DIR__ . '/bootstrap.php';

/**
 * تست دودی: هر مسیر برنامه با ورودی خالی/خراب و نقش‌های مختلف اجرا می‌شود.
 * معیار: هیچ Warning/Notice/Deprecated/استثنای کنترل‌نشده/خطای مرگبار نباید رخ دهد
 * (رد شدن درخواست با ۴۰۳/۴۰۰/پیام خطا کاملاً درست است؛ فقط «شکستن» ممنوع است).
 */
T::section('تست دودی مسیرها (ورودی خالی و خراب)');
if (!TDB::available()) {
    T::skip('همهٔ مسیرها', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}
TDB::fresh();
$b = TDB::seedBasics();
DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);
DB::insert('users', ['mdl_id' => 700003, 'role' => 'guide']);
$cls = TDB::makeClass($b, '1', 3);
$st = TDB::makeStudent(1);
DB::insert('students', ['user_id' => (int)DB::insert('users', ['mdl_id' => 700002, 'role' => 'student'])]);

// ---- مسیرها را از routes.php می‌خوانیم
$routes = [];
$src = file_get_contents($ROOT . '/app/core/routes.php');
preg_match_all("/Router::(get|post)\('([^']*)'/", $src, $m, PREG_SET_ORDER);
foreach ($m as $r) {
    $routes[] = [strtoupper($r[1]), $r[2]];
}
T::ok(count($routes) > 60, 'مسیرها خوانده شد (' . count($routes) . ')');

$paramValues = ['1', '0', 'abc', '999999'];
$garbage = [
    '{}',
    json_encode(['id' => 'abc', 'name' => '', 'role' => ['x'], 'suspend' => 'zz', 'add_class_id' => 'x', 'remove_class_id' => [1], 'term_id' => '-5']),
    json_encode(['name' => str_repeat('ا', 5000), 'email' => 'not-an-email', 'ids' => 'not-array', 'times' => ['a' => ['b']]]),
];

$jobs = [];
foreach ($routes as [$method, $pattern]) {
    // مسیرهای خطرناک برای آزمون خودکار (آپدیت‌کننده در ریشهٔ ساختگی اجرا می‌شود، ولی برای اطمینان ردشان می‌کنیم)
    $variants = [];
    $hasParam = str_contains($pattern, '{');
    $paths = [];
    if ($hasParam) {
        foreach ($paramValues as $pv) {
            $paths[] = preg_replace('/\{\w+\}/', $pv, $pattern);
        }
    } else {
        $paths[] = $pattern;
    }
    foreach ($paths as $path) {
        $roles = ['admin', 'guide', 'teacher', 'student', 'guest'];
        foreach ($roles as $role) {
            if ($method === 'POST') {
                $posts = $role === 'admin' ? $garbage : [$garbage[1]];
                foreach ($posts as $p) {
                    $jobs[] = [$method, $path, $role, $p];
                }
            } else {
                $jobs[] = [$method, $path, $role, '{}'];
            }
        }
    }
}
// هر تب تنظیمات جدا (قبلاً فقط تب پیش‌فرض باز می‌شد و خطای تب‌های دیگر دیده نمی‌شد)
foreach (['general', 'academic', 'auth', 'moodle', 'finance', 'connections', 'updates', 'system', 'bogus'] as $tabName) {
    foreach (['admin', 'guide', 'teacher', 'student'] as $role) {
        $jobs[] = ['GET', 'settings?tab=' . $tabName, $role, '{}'];
    }
}
// تکرارهای بی‌اثر را حذف و برای سرعت کم می‌کنیم: مسیرهای پارامتردار فقط با دو مقدار برای نقش‌های غیرادمین
$seen = [];
$jobs = array_values(array_filter($jobs, function ($j) use (&$seen) {
    $k = implode('|', $j);
    if (isset($seen[$k])) {
        return false;
    }
    $seen[$k] = true;
    return true;
}));
// تقسیم کار برای محیط‌هایی با محدودیت زمان: CY_SMOKE_SHARD=0/2 و 1/2
if (preg_match('#^(\d+)/(\d+)$#', (string)getenv('CY_SMOKE_SHARD'), $sh) && (int)$sh[2] > 0) {
    $jobs = array_values(array_filter($jobs, fn($k) => $k % (int)$sh[2] === (int)$sh[1], ARRAY_FILTER_USE_KEY));
}
echo '    تعداد اجرا: ' . count($jobs) . "\n";

$bad = [];
$phpBin = PHP_BINARY;
$running = [];
$pending = $jobs;
$checked = 0;
$flush = function (array $entry) use (&$bad, &$checked) {
    [$proc, $pipes, $job, , $buf] = $entry;
    $out = $buf . stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($proc);
    $checked++;
    if (preg_match('/(PHP\s+)?(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught)[: ]|UNCAUGHT\[/i', $out)) {
        $first = '';
        foreach (preg_split('/\R/', $out) as $line) {
            if (preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught|UNCAUGHT)/i', $line)) {
                $first = trim($line);
                break;
            }
        }
        $bad[$job[0] . ' ' . $job[1] . ' [' . $job[2] . ']'] = substr($first, 0, 220);
    }
};
while ($pending || $running) {
    while ($pending && count($running) < 12) {
        $job = array_shift($pending);
        $cmd = [$phpBin, '-d', 'display_errors=1', '-d', 'error_reporting=-1', __DIR__ . '/worker_route.php', $job[0], $job[1], $job[2], $job[3]];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $running[] = [$proc, $pipes, $job, microtime(true), ''];
    }
    foreach ($running as $k => $entry) {
        // خروجی را حین اجرا خالی می‌کنیم؛ وگرنه صفحه‌های بزرگ‌تر از بافر لوله (۶۴KB) فرایند را معلق می‌کنند
        $running[$k][4] .= (string)stream_get_contents($entry[1][1]) . (string)stream_get_contents($entry[1][2]);
        $entry = $running[$k];
        $st = proc_get_status($entry[0]);
        if ($st['running'] && microtime(true) - $entry[3] > 20) {   // هیچ مسیری نباید بیش از ۲۰ ثانیه طول بکشد
            proc_terminate($entry[0], 9);
            $bad[$entry[2][0] . ' ' . $entry[2][1] . ' [' . $entry[2][2] . ']'] = 'TIMEOUT: بیش از ۲۰ ثانیه طول کشید';
            proc_close($entry[0]);
            $checked++;
            unset($running[$k]);
            continue;
        }
        if (!$st['running']) {
            stream_set_blocking($entry[1][1], true);
            stream_set_blocking($entry[1][2], true);
            $flush($entry);
            unset($running[$k]);
        }
    }
    usleep(5000);
}

echo "    بررسی‌شده: {$checked}\n";
T::eq(0, count($bad), 'هیچ مسیری هشدار/استثنا/خطای مرگبار نمی‌دهد');
// گروه‌بندی بر اساس متن خطا (بدون مسیر فایل و شماره خط) تا خروجی خوانا بماند
$groups = [];
foreach ($bad as $k => $v) {
    $norm = preg_replace('#/[^\s:]+/#', '', $v);
    $norm = preg_replace('/ on line \d+/', '', (string)$norm);
    $groups[$norm][] = $k;
}
foreach ($groups as $text => $keys) {
    echo '      * ' . count($keys) . "× {$text}\n";
    foreach (array_slice($keys, 0, 4) as $k) {
        echo "          {$k}\n";
    }
}
exit(T::finish());
