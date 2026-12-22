<?php
require __DIR__ . '/bootstrap_app.php';
require_once $ROOT . '/tests/lib.php';
require_once $ROOT . '/tests/db.php';
require_once $ROOT . '/app/controllers/brand.php';
Auth::startSession();

T::section('رنگ و پالت');
$lum = function (array $c) { $a = array_map(fn($v) => ($v /= 255) <= .03928 ? $v / 12.92 : pow(($v + .055) / 1.055, 2.4), $c); return .2126 * $a[0] + .7152 * $a[1] + .0722 * $a[2]; };
$ratio = function (array $a, array $b) use ($lum) { $x = $lum($a); $y = $lum($b); return (max($x, $y) + .05) / (min($x, $y) + .05); };
$vars = function (string $css, string $block) {
    $o = [];
    if (preg_match('/' . preg_quote($block, '/') . '\s*\{([^}]*)\}/', $css, $m)) {
        preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/', $m[1], $v, PREG_SET_ORDER);
        foreach ($v as $x) { $o[$x[1]] = array_map('intval', preg_split('/\s+/', trim($x[2]))); }
    }
    return $o;
};
T::run('PHP و JS یک پالت می‌سازند', function () use ($ROOT) {
    $node = trim((string)shell_exec('command -v node 2>/dev/null'));
    if ($node === '') { T::skip('برابری PHP/JS', 'node نصب نیست'); return; }
    $js = <<<'JS'
const noop = () => {}; global.window = { addEventListener: noop, scrollY: 0 };
global.document = { documentElement: { getAttribute: () => null, setAttribute: noop, removeAttribute: noop, classList: { toggle: noop, contains: () => false } }, querySelector: () => null, querySelectorAll: () => [], addEventListener: noop, readyState: 'complete', createElement: () => ({ style: {}, classList: { add: noop }, appendChild: noop, addEventListener: noop }), head: { appendChild: noop }, body: { appendChild: noop }, cookie: '' };
global.localStorage = { getItem: () => null, setItem: noop };
require(process.argv[2]);
for (const h of process.argv.slice(3)) console.log(window.CY.paletteCss(h));
JS;
    $f = sys_get_temp_dir() . '/cy_pal_' . getmypid() . '.cjs'; file_put_contents($f, $js);
    $hexes = ['#0d9488', '#4f46e5', '#ffd400', '#475569', '#e11d48', '#ffffff', '#000000', '#7c3aed', '#16a34a'];
    $out = array_values(array_filter(explode("\n", (string)shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' ' . escapeshellarg($ROOT . '/app/views/assets/js/ui.js') . ' ' . implode(' ', array_map('escapeshellarg', $hexes)) . ' 2>&1'))));
    @unlink($f);
    T::eq(count($hexes), count($out), 'node برای همهٔ رنگ‌ها خروجی داد');
    foreach ($hexes as $i => $h) { T::eq(Theme::paletteCss($h), $out[$i] ?? null, "پالت {$h} در PHP و JS یکی است"); }
});
T::run('کنتراست متن‌ها در هر دو تم (WCAG AA)', function () use ($ROOT, $vars, $ratio) {
    $pal = (string)file_get_contents($ROOT . '/app/views/assets/css/palette.css');
    $ui = (string)file_get_contents($ROOT . '/app/views/assets/css/ui.css');
    foreach (['light' => ':root', 'dark' => '[data-theme="dark"]'] as $mode => $blk) {
        $v = $vars($pal, ':root');
        if ($mode === 'dark') { $v = array_merge($v, $vars($pal, '[data-theme="dark"]')); }
        $bg = $mode === 'dark' ? [7, 11, 22] : [243, 246, 251];
        $surface = $v['n-0'];
        $pairs = [
            'متن اصلی روی کارت' => [$v['n-t800'], $surface, 4.5], 'متن اصلی روی پس‌زمینه' => [$v['n-t800'], $bg, 4.5],
            'عنوان روی کارت' => [$v['n-t900'], $surface, 4.5], 'متن ثانویه روی کارت' => [$v['n-t600'], $surface, 4.5],
            'متن کم‌رنگ روی کارت' => [$v['n-t500'], $surface, 4.5], 'متن منوی فعال روی کارت' => [$v['p-t800'], $surface, 4.5],
        ];
        foreach (['emerald', 'rose', 'sky', 'amber'] as $h) { $pairs["پیام {$h}"] = [$v["{$h}-t800"], $v["{$h}-100"], 4.5]; }
        foreach ($pairs as $label => [$fg, $bgc, $min]) { $r = $ratio($fg, $bgc); T::ok($r >= $min, "{$mode}: {$label} (" . round($r, 1) . ':1)'); }
    }
    foreach (array_merge(array_keys(Theme::ACCENTS), array_column(Theme::PRESETS, 'accent')) as $hex) {
        $css = Theme::paletteCss($hex);
        $v = $vars($css, ':root'); $d = array_merge($v, $vars($css, '[data-theme="dark"]'));
        T::ok($ratio([255, 255, 255], $v['p-600']) >= 4.5, "رنگ {$hex}: متن سفید روی دکمهٔ اصلی خوانا است");
        T::ok($ratio($v['p-t700'], [255, 255, 255]) >= 4.5, "رنگ {$hex}: متن رنگی روی کارت روشن خوانا است");
        T::ok($ratio($d['p-t700'], [24, 32, 51]) >= 4.5, "رنگ {$hex}: متن رنگی روی کارت تیره خوانا است");
    }
});

T::section('تم، ترجیحات و برند');
T::run('Theme::clean و safeCss', function () {
    T::eq(['mode' => 'dark', 'accent' => '#aabbcc'], Theme::clean(['mode' => 'dark', 'accent' => '#AABBCC', 'evil' => 'x']), 'فقط کلیدهای معتبر');
    T::eq([], Theme::clean(['mode' => 'neon', 'accent' => 'red', 'scale' => '500', 'font' => ['x']]), 'مقدار نامعتبر رد می‌شود');
    T::eq(null, Theme::safeCss('@import url(x);'), '@import رد می‌شود');
    T::eq(null, Theme::safeCss('a{background:url(https://evil.test/x.png)}'), 'آدرس بیرونی رد می‌شود');
    T::eq(null, Theme::safeCss('</style><script>alert(1)</script>'), 'تگ رد می‌شود');
    T::eq(null, Theme::safeCss('a{width:expression(alert(1))}'), 'expression رد می‌شود');
    T::eq(':root{--r:20px}', Theme::safeCss(':root{--r:20px}'), 'CSS ساده مجاز است');
    T::ok(str_contains(Theme::htmlAttrs(Theme::DEFAULTS), 'data-glass="medium"'), 'ویژگی‌های html ساخته می‌شود');
});
if (!TDB::available()) { T::skip('بخش دیتابیسی', 'دیتابیس تست در دسترس نیست'); exit(T::finish()); }
TDB::fresh(); TDB::seedBasics();
DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);
DB::insert('users', ['mdl_id' => 700003, 'role' => 'guide']);
$uid = (int)DB::insert('users', ['mdl_id' => 700009, 'role' => 'student']);
T::run('ترجیحات کاربر', function () use ($uid) {
    $_SESSION['USER'] = (object)['id' => $uid, 'role' => 'student'];
    Theme::flush();
    T::eq('auto', Theme::resolve()['mode'], 'بدون انتخاب شخصی: پیش‌فرض سایت');
    $saved = Theme::saveUser($uid, ['mode' => 'dark', 'accent' => '#7c3aed', 'font' => 'vazir', 'bad' => 'x']);
    T::eq(['mode' => 'dark', 'accent' => '#7c3aed', 'font' => 'vazir'], $saved, 'فقط مقدارهای معتبر ذخیره شد');
    $e = Theme::resolve();
    T::eq('dark', $e['mode'], 'انتخاب کاربر اعمال شد'); T::eq('#7c3aed', $e['accent'], 'رنگ'); T::eq('normal', $e['radius'], 'بقیه از پیش‌فرض سایت');
    Theme::saveUser($uid, ['mode' => 'auto']);
    T::eq(['accent' => '#7c3aed', 'font' => 'vazir'], Theme::userPrefs($uid), 'مقدار برابر پیش‌فرض سایت، «انتخاب شخصی» نیست و حذف می‌شود');
    Setting::write('UI Allow User Prefs', '0'); Setting::flushCache(); Theme::flush();
    T::eq('#0d9488', Theme::resolve()['accent'], 'با غیرفعال‌شدن شخصی‌سازی، انتخاب کاربر نادیده گرفته می‌شود');
    Setting::write('UI Allow User Prefs', '1'); Setting::flushCache(); Theme::flush();
    Theme::resetUser($uid);
    T::eq([], Theme::userPrefs($uid), 'بازنشانی همه را پاک می‌کند');
    T::eq(true, Setting::validate('UI Accent', '#ABCDEF')[0], 'تنظیم رنگ معتبر'); T::eq(false, Setting::validate('UI Accent', 'blue')[0], 'رنگ نامعتبر رد می‌شود');
    T::eq(false, Setting::validate('UI Font', 'comic')[0], 'گزینهٔ نامعتبر رد می‌شود'); T::eq(false, Setting::validate('Custom CSS', '@import "x";')[0], 'CSS خطرناک ذخیره نمی‌شود');
});
T::run('آپلود برند', function () use ($ROOT) {
    define('CY_TESTING', true);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $mk = function (string $bytes) { $f = tempnam(sys_get_temp_dir(), 'cyb'); file_put_contents($f, $bytes); return ['error' => UPLOAD_ERR_OK, 'tmp_name' => $f, 'name' => 'x.png']; };
    $r = Brand::store('logo', $mk($png));
    T::eq(true, $r['ok'], 'PNG معتبر آپلود می‌شود');
    $name = (string)Setting::get('Brand Logo');
    T::ok(is_file(Brand::dir() . '/' . $name) && str_ends_with($name, '.png'), 'فایل با نام تصادفی در data/brand ذخیره شد');
    T::eq(false, Brand::store('logo', $mk('<?php echo 1;'))['ok'], 'فایل PHP با هر پسوند رد می‌شود');
    T::eq(false, Brand::store('logo', $mk('<svg onload=alert(1)></svg>'))['ok'], 'SVG رد می‌شود');
    T::eq(false, Brand::store('logo', $mk($png . str_repeat('A', 600000)))['ok'], 'فایل بزرگ‌تر از ۵۱۲KB رد می‌شود');
    T::eq(false, Brand::store('logo', $mk("\x00\x00\x01\x00" . str_repeat("\0", 30)))['ok'], 'ICO برای لوگو رد می‌شود');
    T::eq(true, Brand::store('favicon', $mk("\x00\x00\x01\x00" . str_repeat("\0", 30)))['ok'], 'ICO برای favicon مجاز است');
    T::eq(false, Brand::store('../evil', $mk($png))['ok'], 'نوع نامعتبر رد می‌شود');
    $old = $name; Brand::store('logo', $mk($png));
    T::ok(!is_file(Brand::dir() . '/' . $old), 'فایل قبلی هنگام جایگزینی پاک می‌شود');
    Brand::remove('logo'); Brand::remove('favicon');
    T::eq('', (string)Setting::get('Brand Logo'), 'حذف لوگو'); T::eq([], glob(Brand::dir() . '/*') ?: [], 'پوشهٔ برند خالی شد');
});
T::run('منوی نقش‌محور', function () use ($ROOT) {
    $routes = (string)file_get_contents($ROOT . '/app/core/routes.php');
    preg_match_all("/Router::get\('([^']*)'/", $routes, $m); $get = array_flip($m[1]);
    $paths = function (string $role) {
        $_SESSION['USER'] = (object)['id' => 1, 'role' => $role]; Permissions::flush();
        $p = [];
        foreach (Nav::groups() as $g) { foreach ($g['items'] as $i) { $p[] = $i['p']; } }
        return $p;
    };
    $all = [];
    foreach (['admin', 'guide', 'teacher', 'student'] as $role) { $all[$role] = $paths($role); }
    T::ok(in_array('permissions', $all['admin'], true) && in_array('settings', $all['admin'], true), 'مدیر همه‌چیز را می‌بیند');
    T::ok(!in_array('permissions', $all['guide'], true) && in_array('finance', $all['guide'], true), 'راهنما: مالی بله، دسترسی‌ها خیر');
    T::ok(in_array('panel', $all['teacher'], true) && !in_array('users', $all['teacher'], true) && !in_array('finance', $all['teacher'], true), 'معلم: پنل بله، کاربران/مالی خیر');
    T::eq(['', 'enroll'], $all['student'], 'دانش‌آموز فقط خانه و ثبت‌نام');
    $bad = [];
    foreach ($all as $role => $list) { foreach ($list as $p) { if (!isset($get[$p])) { $bad[] = "{$role}:{$p}"; } } }
    T::eq([], $bad, 'هر لینک منو یک مسیر GET واقعی است');
    $_SESSION['USER'] = (object)['id' => 1, 'role' => 'admin'];
});
T::section('قالب‌ها و CSS ساخته‌شده');
T::run('بدون رنگ ثابت و بدون وابستگی قدیمی', function () use ($ROOT) {
    $bad = []; $old = [];
    foreach (glob($ROOT . '/app/views/*/*.php') as $f) {
        $s = (string)file_get_contents($f);
        if (preg_match('/(?<![\w-])(?:bg|border|ring|from|to|via|divide)-white(?![\w-])/', $s)) { $bad[] = basename(dirname($f)) . '/' . basename($f); }
        if (str_contains($s, 'tailwindcss.js') || str_contains($s, 'style.css')) { $old[] = basename($f); }
    }
    T::eq([], $bad, 'هیچ قالبی bg-white ثابت ندارد (همه surface هستند تا در تم تیره درست شوند)');
    T::eq([], $old, 'هیچ قالبی به Tailwind زمان‌اجرا/style.css قدیمی وابسته نیست');
    $tw = (string)file_get_contents($ROOT . '/app/views/assets/css/tailwind.css');
    T::ok(str_contains($tw, 'var(--n-t700)') && str_contains($tw, 'var(--p-600)'), 'Tailwind ساخته‌شده از متغیرهای پالت می‌خواند (تم تیره/رنگ اصلی کار می‌کند)');
    T::ok(filesize($ROOT . '/app/views/assets/css/tailwind.css') < 120000, 'حجم Tailwind کم است (' . round(filesize($ROOT . '/app/views/assets/css/tailwind.css') / 1024) . 'KB)');
    T::ok(!file_exists($ROOT . '/app/views/assets/js/tailwindcss.js'), 'Tailwind زمان‌اجرای قدیمی حذف شده');
    foreach (['alibaba/Alibaba-Regular', 'alibaba/Alibaba-Bold', 'vazirmatn/Vazirmatn-Regular'] as $f) { T::ok(is_file($ROOT . "/app/views/assets/fonts/{$f}.woff2"), "فونت {$f} همراه برنامه است"); }
});
$run = function (string $method, string $path, string $role, array $post = []) {
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', $method, $path, $role, json_encode($post)];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); proc_close($p); return $out;
};
T::section('صفحه‌های ظاهر');
T::run('صفحهٔ ظاهر من برای هر نقش', function () use ($run) {
    foreach (['admin', 'guide', 'teacher', 'student'] as $r) {
        $o = $run('GET', 'appearance', $r);
        T::ok(str_contains($o, 'data-appearance') && str_contains($o, 'data-preset') && !preg_match('/Warning|Notice|UNCAUGHT/', $o), "{$r}: صفحه با گالری قالب‌ها بالا می‌آید");
        T::ok(str_contains($o, 'cy-sidebar') && str_contains($o, 'data-theme="'), "{$r}: پوسته و تم در HTML هست");
    }
    $g = $run('GET', 'appearance', 'guest');
    T::ok(!str_contains($g, 'data-appearance'), 'مهمان فرم را نمی‌بیند');
});
T::run('ذخیره و بازنشانی از طریق صفحه', function () use ($run) {
    $uid = (int)DB::getRow("SELECT id FROM users WHERE role='student' ORDER BY id LIMIT 1")['id'];
    $run('POST', 'appearance/save', 'student', ['prefs' => ['mode' => 'dark', 'accent' => '#db2777', 'radius' => 'round']]);
    Theme::flush();
    T::eq(['mode' => 'dark', 'accent' => '#db2777', 'radius' => 'round'], Theme::userPrefs($uid), 'ترجیحات دانش‌آموز ذخیره شد');
    $o = $run('GET', 'appearance', 'student');
    T::ok(str_contains($o, 'data-theme="dark"') && str_contains($o, 'data-radius="round"') && str_contains($o, '--p-600'), 'در درخواست بعد، تم و رنگ شخصی اعمال می‌شود');
    $run('POST', 'appearance/reset', 'student'); Theme::flush();
    T::eq([], Theme::userPrefs($uid), 'بازنشانی انجام شد');
    Setting::write('UI Allow User Prefs', '0'); Setting::flushCache();
    $run('POST', 'appearance/save', 'student', ['prefs' => ['mode' => 'dark']]); Theme::flush();
    T::eq([], Theme::userPrefs($uid), 'وقتی مدیر شخصی‌سازی را بسته، ذخیره رد می‌شود');
    Setting::write('UI Allow User Prefs', '1'); Setting::flushCache();
});
T::run('تب ظاهر در تنظیمات', function () use ($run) {
    $o = $run('GET', 'settings?tab=appearance', 'admin');
    T::ok(str_contains($o, 'قالب‌های آماده') && str_contains($o, 'upload_brand') && str_contains($o, 'CSS سفارشی') && !preg_match('/Warning|Notice|UNCAUGHT/', $o), 'مدیر تب ظاهر را کامل می‌بیند');
    $k = fn($n) => 's[' . md5($n) . ']';
    $form = [$k('UI Mode') => 'dark', $k('UI Accent') => '#e11d48', $k('UI Radius') => 'round', $k('UI Density') => 'normal', $k('UI Scale') => '110', $k('UI Font') => 'vazir', $k('UI Background') => 'mesh', $k('UI Glass') => 'high', $k('UI Layout') => 'topbar', $k('UI Skin') => 'standard', $k('UI Motion') => 'full', $k('Banner Text') => 'اطلاعیهٔ تست', $k('Banner Type') => 'warn', $k('Banner Audience') => 'all'];
    $post = ['tab' => 'appearance', 'action' => 'save_appearance', 's' => []];
    foreach ($form as $name => $v) { $post['s'][preg_replace('/^s\[(.+)\]$/', '$1', $name)] = $v; }
    $post['s'][md5('UI Allow User Prefs')] = '1';
    $run('POST', 'settings', 'admin', $post); Setting::flushCache();
    T::eq('#e11d48', Setting::get('UI Accent'), 'رنگ اصلی سایت ذخیره شد'); T::eq('topbar', Setting::get('UI Layout'), 'چیدمان سایت ذخیره شد');
    $o = $run('GET', 'appearance', 'teacher');
    T::ok(str_contains($o, 'data-layout="topbar"') && str_contains($o, 'اطلاعیهٔ تست') && str_contains($o, '--p-600'), 'پیش‌فرض جدید سایت و اطلاعیه برای کاربران اعمال می‌شود');
    $post['s'][md5('UI Accent')] = 'نه-رنگ'; $run('POST', 'settings', 'admin', $post); Setting::flushCache();
    T::eq('#e11d48', Setting::get('UI Accent'), 'رنگ نامعتبر ذخیره نمی‌شود');
    $post['s'][md5('UI Accent')] = '#0d9488'; $post['s'][md5('Custom CSS')] = '@import "https://evil.test/x.css";'; $run('POST', 'settings', 'admin', $post); Setting::flushCache();
    T::eq('', (string)Setting::get('Custom CSS'), 'CSS خطرناک ذخیره نمی‌شود');
});
exit(T::finish());
