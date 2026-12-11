<?php
require __DIR__ . '/bootstrap.php';

T::section('مخزن: قواعد تمیزکاری');
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ROOT, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $p = str_replace('\\', '/', $f->getPathname());
    $rel = ltrim(substr($p, strlen(str_replace('\\', '/', $ROOT))), '/');
    if ($f->isFile() && !preg_match('#^(app8|\.git|data/(sessions|tmp|logs|backups))/#', $rel) && !preg_match('#\.(zip|png|jpe?g|ico|woff2?|ttf|eot)$#i', $rel)) {
        $files[$rel] = $p;
    }
}

T::run('همه‌ی فایل‌های متنی LF هستند', function () use ($files) {
    $crlf = [];
    foreach ($files as $rel => $p) {
        if (preg_match('#\.(php|md|css|js|json|sql|txt|html|pem)$#i', $rel) && str_contains((string)file_get_contents($p), "\r")) {
            $crlf[] = $rel;
        }
    }
    T::eq([], $crlf, 'هیچ فایلی CRLF ندارد');
});
T::run('فایل‌های تنظیمی', function () use ($ROOT, $files) {
    T::ok(str_contains((string)file_get_contents($ROOT . '/.gitattributes'), 'eol=lf'), '.gitattributes پایان خط LF را اجبار می‌کند');
    $ig = (string)file_get_contents($ROOT . '/.gitignore');
    foreach (['.vscode/', 'app/config.php', 'data/*.sql', 'app8/', 'data/backups/*', 'data/sessions/*'] as $needle) {
        T::ok(str_contains($ig, $needle), ".gitignore شامل {$needle}");
    }
    T::ok(!isset($files['app/config.lti.php']), 'config.lti.php دیگر وجود ندارد');
    $defaults = (string)file_get_contents($ROOT . '/app/defaults.php');
    T::ok(str_contains($defaults, '$LTI->client_id') && str_contains($defaults, '$MDL->login_service'), 'پیش‌فرض‌های LTI در defaults.php است');
    T::ok(!str_contains($defaults, 'config.lti.php'), 'defaults.php به config.lti.php ارجاع نمی‌دهد');
    $empty = [];
    foreach ($files as $rel => $p) {
        if (str_ends_with($rel, '.php') && filesize($p) === 0) { $empty[] = $rel; }
    }
    T::eq([], $empty, 'فایل PHP خالی نداریم');
});
T::run('obsolete.json امن و معتبر است', function () use ($ROOT) {
    $j = json_decode((string)file_get_contents($ROOT . '/app/obsolete.json'), true);
    T::ok(is_array($j) && is_array($j['remove'] ?? null), 'ساختار درست');
    $bad = [];
    foreach ($j['remove'] ?? [] as $e) {
        if (!is_string($e) || $e === '' || str_contains($e, '..') || $e[0] === '/' || preg_match('#^(data|app/config\.php|\.git)(/|$)#', $e)) { $bad[] = $e; }
    }
    T::eq([], $bad, 'هیچ مسیر خطرناکی نیست');
    foreach (['gupdate.php', 'app/config.lti.php', '.vscode/'] as $must) {
        T::ok(in_array($must, $j['remove'], true), "{$must} در فهرست منسوخ‌هاست");
    }
});
T::run('سخت‌کردن و ساختار کنترلرها', function () use ($ROOT, $files) {
    foreach (['app/.htaccess', 'tests/.htaccess'] as $h) {
        T::ok(isset($files[$h]) && str_contains((string)file_get_contents($ROOT . '/' . $h), 'denied') || str_contains((string)file_get_contents($ROOT . '/' . $h), 'Deny'), "{$h} دسترسی مستقیم از وب را می‌بندد");
    }
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/.htaccess'), 'php'), 'app/.htaccess اجرای مستقیم PHP را می‌بندد');
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/controllers/auth.php'), 'session_regenerate_id'), 'بعد از ورود شناسهٔ سشن عوض می‌شود');
    $old = [];
    foreach (glob($ROOT . '/app/controllers/*.php') as $f) {
        if (preg_match("#(include_once|require_once|include|require)\s+__DIR__\s*\.\s*'/\.\./views/#", (string)file_get_contents($f))) { $old[] = basename($f); }
    }
    T::eq([], $old, 'هیچ کنترلری قالب را با include مستقیم رندر نمی‌کند (View::render)');
    $inline = [];
    foreach (glob($ROOT . '/app/controllers/*.php') as $f) {
        if (basename($f) !== 'auth.php' && preg_match('/^\s*if \(!Auth::hasPermission\(role: \'\w+\'\)\) \{\s*\n\s*\$msg = /m', (string)file_get_contents($f))) { $inline[] = basename($f); }
    }
    T::eq([], $inline, 'بررسی نقشِ تکراری ابتدای متدها نیست (گارد در routes.php است)');
});
T::run('هر متدِ صدا زده‌شده وجود دارد (self::/static::/Class::)', function () use ($ROOT, $files) {
    $classes = []; $parent = [];
    $src = [];
    foreach ($files as $rel => $p) {
        if (!str_ends_with($rel, '.php') || str_starts_with($rel, 'tests/') || str_contains($rel, 'jalali')) { continue; }
        $t = (string)file_get_contents($p);
        $src[$rel] = $t;
        preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)(?:\s+extends\s+(\w+))?[^{]*\{/m', $t, $cm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($cm as $c) {
            $name = $c[1][0];
            $parent[$name] = $c[2][0] ?? null;
            $classes[$name]['file'] = $rel;
        }
    }
    foreach ($src as $rel => $t) {
        preg_match_all('/function\s+(\w+)\s*\(/', $t, $fm);
        foreach ($classes as $name => $info) {
            if ($info['file'] === $rel) { $classes[$name]['m'] = array_fill_keys(array_map('strtolower', $fm[1]), true); }
        }
    }
    $has = function (string $class, string $m) use (&$has, $classes, $parent): bool {
        for ($c = $class; $c !== null && isset($classes[$c]); $c = $parent[$c] ?? null) {
            if (isset($classes[$c]['m'][strtolower($m)])) { return true; }
        }
        return false;
    };
    $missing = [];
    foreach ($src as $rel => $t) {
        $own = null;
        foreach ($classes as $name => $info) { if ($info['file'] === $rel) { $own = $name; break; } }
        preg_match_all('/\b(self|static|[A-Z][A-Za-z0-9_]*)::(\w+)\s*\(/', $t, $m, PREG_SET_ORDER);
        foreach ($m as [, $c, $meth]) {
            $target = ($c === 'self' || $c === 'static') ? $own : $c;
            if ($target === null || !isset($classes[$target])) { continue; }   // کلاس‌های PHP/خارجی
            if (!$has($target, $meth)) { $missing[$rel . ' → ' . $c . '::' . $meth] = true; }
        }
    }
    T::eq([], array_keys($missing), 'هیچ فراخوانی به متد ناموجود نیست (' . count($classes) . ' کلاس بررسی شد)');
});
T::run('نسخه در همه‌جا یکی است', function () use ($ROOT) {
    $v = json_decode((string)file_get_contents($ROOT . '/app/version.json'), true)['version'] ?? '';
    T::ok((bool)preg_match('/^\d+\.\d+\.\d+$/', $v), "نسخه معتبر است ({$v})");
    preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', (string)file_get_contents($ROOT . '/CHANGELOG.md'), $m);
    T::eq($v, $m[1] ?? null, 'بالاترین ورودی CHANGELOG همان نسخه است');
    T::ok(str_contains((string)file_get_contents($ROOT . '/ROADMAP.md'), "**{$v}**"), 'ROADMAP نسخهٔ فعلی را دارد');
});
T::run('هر مسیر کنترلر و متدش را دارد (شامل مالی)', function () use ($ROOT) {
    $src = (string)file_get_contents($ROOT . '/app/core/routes.php');
    preg_match_all("/Router::(?:get|post)\('([^']*)',\s*'(\w+)@(\w+)'/", $src, $m, PREG_SET_ORDER);
    $missing = [];
    foreach ($m as [, $path, $ctl, $method]) {
        $file = $ROOT . '/app/controllers/' . $ctl . '.php';
        if (!is_file($file) || !preg_match('/public static function ' . $method . '\b/', (string)file_get_contents($file))) { $missing[] = "{$path} → {$ctl}@{$method}"; }
    }
    T::eq([], $missing, 'همهٔ مسیرها به متد عمومی واقعی می‌رسند (' . count($m) . ')');
    T::ok(str_contains($src, "'finance@index'"), 'مسیر مالی ثبت شده');
});
exit(T::finish());
