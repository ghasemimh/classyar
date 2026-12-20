<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/csrf.php';
Csrf::token();   // سشن باید قبل از اولین خروجی تست شروع شود

/**
 * تست قرارداد AJAX/CSRF (نسخهٔ 3.7.1)
 *
 * قرارداد:
 *  ۱) هر درخواست تغییردهنده (POST/PUT/PATCH/DELETE) باید توکن CSRF بفرستد: فیلد `_csrf` در بدنه یا هدر `X-CSRF-Token`.
 *  ۲) سمت کلاینت: $.post / $.ajax (با پیش‌فیلتر سراسری هدر)، fetch، XMLHttpRequest، sendBeacon و فرم‌های POST.
 *  ۳) سمت سرور: درخواست AJAX بدون توکن یا با توکن غلط → ۴۱۹ و JSON؛ توکن درست در فیلد یا هدر → رد نمی‌شود.
 * آشکارساز ایستا با نمونه‌های ساختگیِ خراب هم آزموده می‌شود تا مطمئن باشیم واقعاً «گیر می‌اندازد».
 */

/* ============================ آشکارساز ایستا ============================ */

/** حذف کامنت‌های JS (بدون آسیب به آدرس‌هایی مثل https://). */
function cyStripComments(string $s): string {
    $s = preg_replace('#/\*.*?\*/#s', '', $s) ?? $s;
    return preg_replace('#(?<![:\'"\w\\\\])//[^\n]*#', '', $s) ?? $s;
}

/** متن داخل پرانتزهای فراخوانی که در $open (محل «(») شروع می‌شود؛ رشته‌ها را نادیده می‌گیرد. */
function cyBalanced(string $s, int $open): string {
    $depth = 0; $len = strlen($s); $q = '';
    for ($i = $open; $i < $len; $i++) {
        $c = $s[$i];
        if ($q !== '') {
            if ($c === '\\') { $i++; continue; }
            if ($c === $q) { $q = ''; }
            continue;
        }
        if ($c === '"' || $c === "'" || $c === '`') { $q = $c; continue; }
        if ($c === '(') { $depth++; }
        elseif ($c === ')') { $depth--; if ($depth === 0) { return substr($s, $open + 1, $i - $open - 1); } }
    }
    return substr($s, $open + 1);
}

/** آرگومان دوم یک فراخوانی (بعد از اولین ویرگول سطح صفر) یا رشتهٔ خالی. */
function cySecondArg(string $call): string {
    $depth = 0; $q = ''; $len = strlen($call);
    for ($i = 0; $i < $len; $i++) {
        $c = $call[$i];
        if ($q !== '') { if ($c === '\\') { $i++; continue; } if ($c === $q) { $q = ''; } continue; }
        if ($c === '"' || $c === "'" || $c === '`') { $q = $c; continue; }
        if ($c === '(' || $c === '{' || $c === '[') { $depth++; }
        elseif ($c === ')' || $c === '}' || $c === ']') { $depth--; }
        elseif ($c === ',' && $depth === 0) { return trim(substr($call, $i + 1)); }
    }
    return '';
}

const CY_CSRF_EVIDENCE = '/X-CSRF-Token|CSRF_FIELD|CSRF_TOKEN|csrfField|csrfToken|csrf\.field|csrf\.token|[\'"]_csrf[\'"]/i';

/** متن «تابع محیطی» فراخوانی: از ابتدای نزدیک‌ترین function/arrow که فراخوانی داخل بدنهٔ آن است تا خود فراخوانی. */
function cyEnclosingWindow(string $s, int $pos): string {
    $depth = 0;
    for ($i = $pos - 1; $i >= 0; $i--) {
        $c = $s[$i];
        if ($c === '}') { $depth++; continue; }
        if ($c !== '{') { continue; }
        if ($depth > 0) { $depth--; continue; }
        $head = rtrim(substr($s, max(0, $i - 200), min(200, $i)));
        if (preg_match('/(?:\bfunction\b[^{};]*|=>)$/u', $head)) { return substr($s, $i, $pos - $i); }
    }
    return substr($s, max(0, $pos - 3000), min(3000, $pos));   // خارج از هر تابعی: بالاترین سطح فایل
}

/**
 * @return array{violations:string[], stats:array<string,int>}
 *  $hasLayout: صفحه با قالب هدر رندر می‌شود (jQuery + پیش‌فیلتر CSRF بارگذاری شده است).
 */
function cyCsrfScan(string $src, string $label, bool $hasLayout): array {
    $v = [];
    $stats = ['fetch' => 0, 'jquery' => 0, 'xhr' => 0, 'beacon' => 0, 'form' => 0];
    $js = cyStripComments($src);

    // --- fetch ---
    if (preg_match_all('/(?<![\w.$>])fetch\s*\(/', $js, $mm, PREG_OFFSET_CAPTURE)) {
        foreach ($mm[0] as [$txt, $off]) {
            $open = $off + strlen($txt) - 1;
            $call = cyBalanced($js, $open);
            $opts = cySecondArg($call);
            $where = $label . ' @fetch#' . substr_count($js, "\n", 0, $off);
            if ($opts === '') { continue; }                                  // fetch(url) ⇒ GET
            if ($opts[0] !== '{') { $v[] = "{$where}: گزینه‌های fetch ثابت (literal) نیست؛ قابل بررسی نیست"; continue; }
            $method = preg_match('/\bmethod\s*:\s*[\'"`](\w+)[\'"`]/i', $opts, $m) ? strtoupper($m[1]) : 'GET';
            if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) { continue; }
            $stats['fetch']++;
            $evidence = preg_match(CY_CSRF_EVIDENCE, $call) || preg_match(CY_CSRF_EVIDENCE, cyEnclosingWindow($js, $off));
            if (!$evidence) { $v[] = "{$where}: fetch {$method} بدون توکن CSRF (هدر X-CSRF-Token یا فیلد _csrf)"; }
        }
    }

    // --- jQuery: $.post / $.ajax ---
    if (preg_match_all('/(?<![\w.$])(?:\$|jQuery)\.(post|ajax)\s*\(/', $js, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
        foreach ($mm as $set) {
            [$txt, $off] = $set[0];
            $kind = $set[1][0];
            $call = cyBalanced($js, $off + strlen($txt) - 1);
            $where = $label . ' @$.' . $kind . '#' . substr_count($js, "\n", 0, $off);
            if ($kind === 'ajax') {
                if (preg_match('/^\s*[A-Za-z_$][\w$]*\s*$/', $call)) { $v[] = "{$where}: تنظیمات \$.ajax متغیر است؛ قابل بررسی نیست"; continue; }
                $method = preg_match('/\b(?:method|type)\s*:\s*[\'"`](\w+)[\'"`]/i', $call, $m) ? strtoupper($m[1]) : 'GET';
                if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) { continue; }
            }
            $stats['jquery']++;
            if (!$hasLayout) { $v[] = "{$where}: صفحه با قالب هدر رندر نمی‌شود؛ پیش‌فیلتر CSRF در آن نیست"; }
            if (preg_match('/crossDomain\s*:\s*true/i', $call)) { $v[] = "{$where}: crossDomain:true پیش‌فیلتر CSRF را دور می‌زند"; }
            if (preg_match('/[\'"`]\s*(?:https?:)?\/\/(?!\s*<\?)/i', $call)) { $v[] = "{$where}: آدرس مطلق/بیرونی؛ پیش‌فیلتر CSRF فقط درخواست هم‌مبدأ را پوشش می‌دهد"; }
        }
    }

    // --- XMLHttpRequest خام ---
    if (preg_match('/new\s+XMLHttpRequest/', $js)) {
        $stats['xhr']++;
        if (preg_match_all('/\.open\s*\(\s*([\'"`]?)(\w+)\1/', $js, $mm2, PREG_SET_ORDER)) {
            foreach ($mm2 as $o) {
                $isLiteral = $o[1] !== '';
                if ($isLiteral && in_array(strtoupper($o[2]), ['GET', 'HEAD', 'OPTIONS'], true)) { continue; }
                if (!preg_match('/setRequestHeader\s*\(\s*[\'"]X-CSRF-Token[\'"]/i', $js) && !preg_match(CY_CSRF_EVIDENCE, $js)) {
                    $v[] = "{$label}: XMLHttpRequest غیر-GET بدون X-CSRF-Token";
                }
            }
        }
    }

    // --- sendBeacon (همیشه POST و بدون امکان هدر) ---
    if (preg_match_all('/navigator\.sendBeacon\s*\(/', $js, $mm3, PREG_OFFSET_CAPTURE)) {
        foreach ($mm3[0] as [$txt, $off]) {
            $stats['beacon']++;
            $call = cyBalanced($js, $off + strlen($txt) - 1);
            if (!preg_match(CY_CSRF_EVIDENCE, $call) && !preg_match(CY_CSRF_EVIDENCE, cyEnclosingWindow($js, $off))) {
                $v[] = "{$label}: sendBeacon بدون فیلد _csrf در بدنه";
            }
        }
    }

    // --- فرم‌های POST (HTML اصلی، با کامنت‌ها) ---
    if (preg_match_all('/<form\b[^>]*>/i', $src, $mm4, PREG_OFFSET_CAPTURE)) {
        foreach ($mm4[0] as [$tag, $off]) {
            if (!preg_match('/method\s*=\s*["\']?post/i', $tag)) { continue; }
            $stats['form']++;
            $end = stripos($src, '</form>', $off);
            $body = substr($src, $off, $end === false ? 4000 : $end - $off);
            if (!preg_match('/csrf/i', $body)) {
                $v[] = $label . ' @form#' . substr_count($src, "\n", 0, $off) . ': فرم POST بدون فیلد CSRF';
            }
        }
    }
    return ['violations' => $v, 'stats' => $stats];
}

/* ============================ ۱) واحد: Csrf::validateRequest ============================ */

T::section('CSRF: اعتبارسنجی توکن (واحد)');
T::run('رفتار validateRequest', function () {
    $tok = Csrf::token();
    T::ok(strlen($tok) === 64 && ctype_xdigit($tok), 'توکن ۶۴ نویسهٔ هگز است');
    T::eq($tok, Csrf::token(), 'توکن در یک سشن پایدار است');
    T::eq(false, Csrf::validateRequest([], []), 'بدون هیچ توکنی رد می‌شود');
    T::eq(false, Csrf::validateRequest(['_csrf' => ''], ['HTTP_X_CSRF_TOKEN' => '']), 'توکن خالی رد می‌شود');
    T::eq(false, Csrf::validateRequest(['_csrf' => 'wrong'], []), 'توکن غلط در فیلد رد می‌شود');
    T::eq(false, Csrf::validateRequest([], ['HTTP_X_CSRF_TOKEN' => 'wrong']), 'توکن غلط در هدر رد می‌شود');
    T::eq(false, Csrf::validateRequest([], ['HTTP_X_CSRF_TOKEN' => substr($tok, 0, 63)]), 'توکن ناقص رد می‌شود');
    T::eq(false, Csrf::validateRequest(['_csrf' => [$tok]], []), 'توکن آرایه‌ای رد می‌شود');
    T::eq(true, Csrf::validateRequest(['_csrf' => $tok], []), 'توکن درست در فیلد پذیرفته می‌شود');
    T::eq(true, Csrf::validateRequest([], ['HTTP_X_CSRF_TOKEN' => $tok]), 'توکن درست در هدر پذیرفته می‌شود (برای fetch / $.ajax)');
    T::eq('_csrf', Csrf::fieldName(), 'نام فیلد همان _csrf است (قرارداد با JS)');
});

/* ============================ ۲) ایستا: آشکارساز روی نمونه‌های ساختگی ============================ */

T::section('آشکارساز CSRF: نمونه‌های خراب باید گیر بیفتند');
$bad = [
    'fetch POST بدون توکن'                     => ["fetch(url, { method: 'POST', body: b });", true],
    'fetch DELETE فقط با Accept'               => ["fetch(u, { method:'DELETE', headers:{ Accept:'application/json' } });", true],
    'fetch با گزینه‌های متغیر'                  => ["const o = {method:'POST'}; fetch(u, o);", true],
    'توکن فقط در تابع دیگر'                     => ["function a(){ var t = window.CSRF_TOKEN; }\nfunction b(){ fetch(u, { method:'POST', body: x }); }", true],
    '$.post بدون قالب هدر'                      => ["\$.post('/x', {a:1});", false],
    '$.ajax POST بدون قالب هدر'                 => ["\$.ajax({ url:'/x', method:'POST' });", false],
    '$.ajax با crossDomain'                     => ["\$.ajax({ url:'/x', method:'POST', crossDomain:true });", true],
    '$.ajax با آدرس بیرونی'                     => ["\$.ajax({ url:'https://evil.example/x', type:'POST' });", true],
    '$.ajax با تنظیمات متغیر'                   => ["\$.ajax(settings);", true],
    'XMLHttpRequest POST بدون هدر'              => ["var x = new XMLHttpRequest(); x.open('POST', '/x'); x.send(d);", true],
    'sendBeacon بدون توکن'                      => ["navigator.sendBeacon('/x', data);", true],
    'فرم POST بدون فیلد CSRF'                   => ['<form method="post" action="/x"><input name="a"></form>', true],
];
foreach ($bad as $label => [$code, $layout]) {
    $r = cyCsrfScan($code, 'نمونه', $layout);
    T::ok(count($r['violations']) >= 1, "گیر افتاد: {$label}");
}

T::section('آشکارساز CSRF: نمونه‌های سالم نباید هشدار بدهند');
$good = [
    'fetch POST با هدر'                         => ["fetch(u, { method:'POST', headers:{ 'X-CSRF-Token': window.CSRF_TOKEN }, body: b });", true],
    'fetch POST با فیلد در همان تابع'           => ["function s(){ var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token); fetch(u, { method:'POST', body: b }); }", true],
    'fetch GET'                                 => ["fetch(u, { headers:{ Accept:'application/json' } }); fetch(u2);", true],
    '$.ajax GET بدون قالب'                      => ["\$.ajax({ url:'/x', method:'GET' });", false],
    '$.ajax POST با قالب هدر'                   => ["\$.ajax({ url:'<?= \$CFG->wwwroot ?>/x', method:'POST', data:{a:1} });", true],
    'XMLHttpRequest با هدر'                     => ["var x = new XMLHttpRequest(); x.open('POST','/x'); x.setRequestHeader('X-CSRF-Token', t);", true],
    'کامنتِ حاوی $.post نادیده گرفته می‌شود'      => ["// \$.post('/x') مثال\n/* fetch(u,{method:'POST'}) */", false],
    'فرم POST با فیلد'                          => ['<form method="post"><?= Csrf::field() ?></form>', true],
    'فرم GET'                                   => ['<form method="get"><input name="q"></form>', true],
];
foreach ($good as $label => [$code, $layout]) {
    $r = cyCsrfScan($code, 'نمونه', $layout);
    T::eq([], $r['violations'], "سالم: {$label}");
}

/* ============================ ۳) ایستا: کد واقعی برنامه ============================ */

T::section('قرارداد CSRF در کد واقعی (header، views، assets)');
T::run('پیش‌فیلتر سراسری jQuery در هدر', function () use ($ROOT) {
    $h = (string)file_get_contents($ROOT . '/app/views/layouts/header.php');
    $posJq = strpos($h, 'jquery-');
    $posPre = strpos($h, 'ajaxPrefilter');
    T::ok($posJq !== false && $posPre !== false && $posPre > $posJq, 'پیش‌فیلتر بعد از بارگذاری jQuery آمده است');
    T::ok(str_contains($h, 'window.CSRF_TOKEN') && str_contains($h, 'window.CSRF_FIELD'), 'CSRF_TOKEN و CSRF_FIELD برای همهٔ صفحه‌ها تعریف می‌شود');
    T::ok((bool)preg_match("/X-CSRF-Token'\s*,\s*window\.CSRF_TOKEN/", $h), 'هدر X-CSRF-Token با توکن سشن ست می‌شود');
    T::ok(str_contains($h, "t !== 'GET' && t !== 'HEAD'"), 'فقط GET/HEAD معاف‌اند (POST/PUT/PATCH/DELETE توکن می‌گیرند)');
    T::ok(str_contains($h, '!o.crossDomain'), 'توکن به دامنهٔ بیرونی نشت نمی‌کند');
});

T::run('اسکن همهٔ فایل‌های JS و قالب‌ها', function () use ($ROOT) {
    $files = [$ROOT . '/index.php'];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ROOT . '/app', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $n = $f->getFilename();
        if (!$f->isFile() || !preg_match('/\.(php|js)$/', $n)) { continue; }
        if (preg_match('/jquery|\.min\.js$/i', $n)) { continue; }                  // کتابخانه‌های بیرونی
        $files[] = $f->getPathname();
    }
    sort($files);
    $violations = [];
    $tot = ['fetch' => 0, 'jquery' => 0, 'xhr' => 0, 'beacon' => 0, 'form' => 0];
    foreach ($files as $f) {
        $src = str_replace("\r", '', (string)file_get_contents($f));
        $rel = str_replace($ROOT . '/', '', $f);
        $layout = str_contains($src, 'layouts/header') || str_contains($rel, 'assets/js/');
        $r = cyCsrfScan($src, $rel, $layout);
        foreach ($r['violations'] as $x) { $violations[] = $x; }
        foreach ($tot as $k => $_) { $tot[$k] += $r['stats'][$k]; }
    }
    T::ok(count($files) > 60, 'فایل‌ها اسکن شد (' . count($files) . ')');
    T::ok($tot['jquery'] >= 20, 'فراخوانی‌های jQuery تغییردهنده دیده شد (' . $tot['jquery'] . ') — اسکنر کور نیست');
    T::ok($tot['fetch'] >= 4, 'فراخوانی‌های fetch تغییردهنده دیده شد (' . $tot['fetch'] . ')');
    T::ok($tot['form'] >= 25, 'فرم‌های POST دیده شد (' . $tot['form'] . ')');
    T::eq([], $violations, 'هیچ درخواست تغییردهنده‌ای بدون توکن CSRF نیست');
});

/* ============================ ۴) زمان‌اجرا: روتر واقعی ============================ */

if (!TDB::available()) {
    T::skip('قرارداد روتر با درخواست AJAX', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}

TDB::fresh();
TDB::seedBasics();
DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);

/** اجرای یک درخواست در روتر واقعی. @return array{status:int,body:string} */
$call = function (string $method, string $path, array $post, array $env) use ($ROOT) {
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', $method, $path, 'admin', json_encode($post)];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), ['CY_NO_CSRF' => '1'], $env));
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    $status = preg_match('/HTTP_STATUS=(\d+)\s*$/', $out, $m) ? (int)$m[1] : 0;
    return ['status' => $status, 'body' => $out];
};
$isCsrfJson = function (array $r): bool {   // کد ۴۱۹ و بدنهٔ JSON با success=false (نه صفحهٔ HTML)
    $json = json_decode(trim((string)preg_replace('/\s*HTTP_STATUS=\d+\s*$/', '', $r['body'])), true);
    return $r['status'] === 419 && is_array($json) && ($json['success'] ?? null) === false && !empty($json['msg']);
};

T::section('روتر: درخواست AJAX بدون توکن');
$postRoutes = [];
preg_match_all("/Router::post\('([^']*)'/", (string)file_get_contents($ROOT . '/app/core/routes.php'), $mr);
foreach ($mr[1] as $path) {
    if (in_array($path, ['lti/login', 'lti/launch'], true)) { continue; }   // با JWT/state محافظت می‌شوند
    $postRoutes[] = $path;
}
T::run('همهٔ مسیرهای POST: بدون توکن ⇒ ۴۱۹ و JSON', function () use ($postRoutes, $call, $isCsrfJson) {
    $leaks = [];
    foreach ($postRoutes as $path) {
        $r = $call('POST', preg_replace('/\{\w+\}/', '1', $path), ['x' => '1'], ['CY_AJAX' => '1']);
        if (!$isCsrfJson($r)) { $leaks[] = $path . ' [' . $r['status'] . ']'; }
    }
    T::eq([], $leaks, 'همهٔ ' . count($postRoutes) . ' مسیر POST بدون توکن، ۴۱۹ JSON می‌دهند');
});
T::run('تشخیص AJAX با Accept یا X-Requested-With (هرکدام به‌تنهایی)', function () use ($call, $isCsrfJson) {
    T::ok($isCsrfJson($call('POST', 'room/new', ['name' => 'x'], ['CY_AJAX' => 'accept'])), 'فقط Accept: application/json (مثل fetch در enroll)');
    T::ok($isCsrfJson($call('POST', 'room/new', ['name' => 'x'], ['CY_AJAX' => 'xhr'])), 'فقط X-Requested-With (مثل $.ajax)');
});

T::section('روتر: توکن غلط، و توکن درست در فیلد یا هدر');
T::run('توکن غلط رد می‌شود', function () use ($call, $isCsrfJson) {
    foreach (['room/new', 'term/new', 'appearance/save'] as $path) {
        T::ok($isCsrfJson($call('POST', $path, ['x' => '1'], ['CY_AJAX' => '1', 'CY_CSRF_MODE' => 'bad_field'])), "{$path}: فیلد _csrf غلط ⇒ ۴۱۹");
        T::ok($isCsrfJson($call('POST', $path, ['x' => '1'], ['CY_AJAX' => '1', 'CY_CSRF_MODE' => 'bad_header'])), "{$path}: هدر X-CSRF-Token غلط ⇒ ۴۱۹");
    }
});
T::run('توکن درست از سد CSRF رد می‌شود', function () use ($call) {
    $csrfMsg = 'درخواست نامعتبر است';
    foreach (['room/new', 'term/new', 'appearance/save'] as $path) {
        foreach (['header' => 'فقط هدر X-CSRF-Token (مثل $.ajax)', 'field' => 'فقط فیلد _csrf (مثل enroll/ui.js)'] as $mode => $label) {
            $r = $call('POST', $path, ['x' => '1'], ['CY_AJAX' => '1', 'CY_CSRF_MODE' => $mode]);
            T::ok($r['status'] !== 419 && !str_contains($r['body'], $csrfMsg) && !preg_match('/UNCAUGHT|Warning|Notice/', $r['body']), "{$path}: {$label} پذیرفته می‌شود (کد {$r['status']})");
        }
    }
});
T::run('معافیت‌ها: GET و مسیرهای LTI', function () use ($call) {
    $r = $call('GET', 'dashboard', [], ['CY_AJAX' => '1']);
    T::ok($r['status'] !== 419, 'GET بدون توکن به ۴۱۹ نمی‌خورد');
    foreach (['lti/login', 'lti/launch'] as $path) {
        $r = $call('POST', $path, [], ['CY_AJAX' => '1']);
        T::ok($r['status'] !== 419 && !str_contains($r['body'], 'درخواست نامعتبر است. صفحه را رفرش'), "{$path}: معاف از CSRF سشن (محافظت با JWT/state)");
    }
});

exit(T::finish());
