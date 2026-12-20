<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/updater.php';   // Release، Changelog، Maintenance را هم می‌آورد

/** 3.8.0 فاز ۳: آپدیت امن (checksum، manifest، سینتکس، حالت تعمیر، بازگشت خودکار)، چنج‌لاگ، build-release و Actions. بدون دیتابیس و شبکه. */

function rrm2(string $d): void {
    if (!file_exists($d) && !is_link($d)) { return; }
    if (is_link($d) || is_file($d)) { @unlink($d); return; }
    foreach (scandir($d) as $i) { if ($i !== '.' && $i !== '..') { rrm2("$d/$i"); } }
    @rmdir($d);
}
function put2(string $path, string $content): void {
    @mkdir(dirname($path), 0775, true);
    file_put_contents($path, $content);
}

$base = sys_get_temp_dir() . '/cy_rel_' . getmypid();
rrm2($base);
mkdir($base, 0775, true);
$CFG->dataroot = $base . '/data';
$CFG->backuppath = $base . '/data/backups';
$CFG->logpath = $base . '/data/logs';

/* ------------------------------------------------------------------ */
T::section('چنج‌لاگ');
T::run('خواندن CHANGELOG واقعی پروژه', function () use ($ROOT) {
    $md = (string)file_get_contents($ROOT . '/CHANGELOG.md');
    $ver = json_decode((string)file_get_contents($ROOT . '/app/version.json'), true)['version'];
    $all = Changelog::parse($md);
    T::ok(count($all) >= 5, 'چند نسخه خوانده شد');
    T::eq($ver, $all[0]['version'], 'اولین ورودی همان نسخهٔ version.json است');
    T::ok($all[0]['date'] !== null && $all[0]['body'] !== '', 'تاریخ و متن دارد');
    T::ok(!str_contains($all[0]['body'], '## ['), 'متن یک نسخه وارد نسخهٔ بعدی نمی‌شود');
    $latest = Changelog::latest($md, 2);
    T::eq(2, count($latest), 'latest(2)');
    T::eq($ver, (Changelog::section($md, $ver)['version'] ?? ''), 'section()');
    T::eq(null, Changelog::section($md, '0.0.1'), 'نسخهٔ ناموجود');
});
T::run('between: فقط نسخه‌های بین دو نسخه', function () {
    $md = "# Changelog\n\n## [3.2.0] — 2026-03-01\n\n- C\n\n## [3.1.0] — 2026-02-01\n\n- B\n\n## [3.0.0] — 2026-01-01\n\n- A\n\n## آرشیو\n\nمتن بی‌ربط\n";
    $r = Changelog::between($md, '3.0.0', '3.2.0');
    T::eq(['3.2.0', '3.1.0'], array_column($r, 'version'), 'بعد از 3.0.0 تا 3.2.0');
    T::eq(['3.1.0'], array_column(Changelog::between($md, '3.0.0', '3.1.0'), 'version'), 'سقف نسخه');
    T::eq([], Changelog::between($md, '3.2.0', '3.2.0'), 'نسخهٔ یکسان = خالی');
    T::eq('- A', Changelog::section($md, '3.0.0')['body'], 'بخش «آرشیو» جزو آخرین نسخه نیست');
    T::eq(1, count(Changelog::between($md, '0.0.1', null, 1)), 'سقف تعداد');
});
T::run('html: امن و ساده', function () {
    $html = Changelog::html("### عنوان\n- مورد **پررنگ** و `کد`\n  - زیرمورد\n\n> نکته\nمتن <script>alert(1)</script> & \"q\"\n[لینک](javascript:alert(1)) <img src=x onerror=alert(1)>");
    T::ok(!str_contains($html, '<script') && !str_contains($html, '<img') && !str_contains($html, 'onerror=alert') || str_contains($html, '&lt;img'), 'HTML خام escape می‌شود');
    T::ok(str_contains($html, '&lt;script&gt;'), 'script به‌صورت متن');
    T::ok(!str_contains($html, '<a '), 'لینک ساخته نمی‌شود');
    T::ok(str_contains($html, '<h4>عنوان</h4>') && str_contains($html, '<strong>پررنگ</strong>') && str_contains($html, '<code dir="ltr">کد</code>'), 'عنوان، پررنگ و کد');
    T::ok(str_contains($html, '<ul>') && str_contains($html, 'cy-cl-sub') && str_contains($html, '<blockquote>نکته</blockquote>'), 'فهرست، زیرمورد و نقل‌قول');
    T::eq(1, substr_count($html, '<ul>'), 'یک فهرست (لیست باز بسته می‌شود)');
    T::eq('', Changelog::html(''), 'خالی');
});

/* ------------------------------------------------------------------ */
T::section('Release: checksum، آدرس‌ها، manifest، سینتکس');
T::run('parseChecksum', function () {
    $h = str_repeat('ab', 32);
    T::eq($h, Release::parseChecksum("$h  classyar-3.8.0.zip\n", 'classyar-3.8.0.zip'), 'قالب sha256sum');
    T::eq($h, Release::parseChecksum("$h *classyar-3.8.0.zip", 'classyar-3.8.0.zip'), 'قالب باینری');
    T::eq($h, Release::parseChecksum($h . "\n", 'classyar-3.8.0.zip'), 'فقط هش');
    T::eq($h, Release::parseChecksum(strtoupper($h) . "  classyar-3.8.0.zip", 'classyar-3.8.0.zip'), 'حروف بزرگ → کوچک');
    T::eq(null, Release::parseChecksum("$h  other.zip\n", 'classyar-3.8.0.zip'), 'هش فایل دیگر');
    T::eq($h, Release::parseChecksum(str_repeat('cd', 32) . "  other.zip\n$h  classyar-3.8.0.zip\n", 'classyar-3.8.0.zip'), 'چند خط: خط درست انتخاب می‌شود');
    T::eq(null, Release::parseChecksum('', 'a.zip'), 'خالی');
    T::eq(null, Release::parseChecksum('xyz', 'a.zip'), 'نامعتبر');
    T::eq(null, Release::parseChecksum(str_repeat('a', 5000), 'a.zip'), 'خیلی بلند');
});
T::run('verifyFile', function () use ($base) {
    put2("$base/v.bin", 'hello');
    $h = hash('sha256', 'hello');
    T::ok(Release::verifyFile("$base/v.bin", $h), 'هش درست');
    T::ok(!Release::verifyFile("$base/v.bin", str_repeat('0', 64)), 'هش نادرست');
    T::ok(!Release::verifyFile("$base/v.bin", 'short'), 'قالب نامعتبر');
    T::ok(!Release::verifyFile("$base/none.bin", $h), 'فایل ناموجود');
});
T::run('isAllowedAssetUrl', function () {
    $r = 'owner/classyar';
    T::ok(Release::isAllowedAssetUrl("https://github.com/$r/releases/download/v1.0.0/classyar-1.0.0.zip", $r), 'آدرس Release همین مخزن');
    foreach ([
        "http://github.com/$r/releases/download/v1/x.zip" => 'http',
        "https://evil.com/$r/releases/download/v1/x.zip" => 'میزبان دیگر',
        "https://github.com.evil.com/$r/releases/download/v1/x.zip" => 'زیردامنهٔ جعلی',
        "https://github.com/other/repo/releases/download/v1/x.zip" => 'مخزن دیگر',
        "https://github.com/$r/archive/main.zip" => 'مسیر غیر Release',
        "https://user@github.com/$r/releases/download/v1/x.zip" => 'userinfo',
        "https://github.com:8443/$r/releases/download/v1/x.zip" => 'پورت',
        "https://github.com/$r/releases/download/../../x.zip" => 'پیمایش مسیر',
        'javascript:alert(1)' => 'javascript',
        '' => 'خالی',
    ] as $url => $why) { T::ok(!Release::isAllowedAssetUrl($url, $r), "رد می‌شود: $why"); }
});
T::run('fromApi', function () {
    $r = 'owner/classyar';
    $dl = fn($n) => "https://github.com/$r/releases/download/v3.9.0/$n";
    $api = ['tag_name' => 'v3.9.0', 'body' => "نکته‌ها\n", 'html_url' => "https://github.com/$r/releases/tag/v3.9.0", 'published_at' => '2026-12-20T10:00:00Z', 'draft' => false, 'prerelease' => false,
        'assets' => [
            ['name' => 'classyar-3.9.0.zip', 'browser_download_url' => $dl('classyar-3.9.0.zip'), 'size' => 1234],
            ['name' => 'classyar-3.9.0.zip.sha256', 'browser_download_url' => $dl('classyar-3.9.0.zip.sha256')],
        ]];
    $x = Release::fromApi($api, $r);
    T::ok($x !== null && $x['version'] === '3.9.0' && $x['has_checksum'] && $x['size'] === 1234 && $x['zip_name'] === 'classyar-3.9.0.zip', 'Release کامل');
    T::ok(str_starts_with($x['url'], 'https://github.com/'), 'لینک صفحهٔ Release');
    $noSha = $api; array_pop($noSha['assets']);
    T::ok(Release::fromApi($noSha, $r)['has_checksum'] === false, 'بدون sha256 → has_checksum=false');
    $evil = $api; $evil['assets'][1]['browser_download_url'] = 'https://evil.com/x.sha256';
    T::ok(Release::fromApi($evil, $r)['sha_url'] === null, 'asset با آدرس بیگانه نادیده گرفته می‌شود');
    $evil2 = $api; $evil2['html_url'] = 'https://evil.com/phish';
    T::eq('', Release::fromApi($evil2, $r)['url'], 'html_url بیگانه حذف می‌شود');
    T::eq(null, Release::fromApi(array_merge($api, ['draft' => true]), $r), 'پیش‌نویس');
    T::eq(null, Release::fromApi(array_merge($api, ['prerelease' => true]), $r), 'پیش‌انتشار');
    T::eq(null, Release::fromApi(array_merge($api, ['tag_name' => 'nightly']), $r), 'برچسب نامعتبر');
    T::eq(null, Release::fromApi('x', $r), 'ورودی نامعتبر');
    T::eq(null, Release::fromApi(null, $r), 'null');
});
T::run('safeRel', function () {
    foreach (['app/a.php', 'index.php', 'a/b/c.txt'] as $ok) { T::ok(Release::safeRel($ok), "مجاز: $ok"); }
    foreach (['', '/etc/passwd', '../x', 'a/../../x', 'a\\b', "a\0b", 'C:/x', '..'] as $bad) { T::ok(!Release::safeRel($bad), 'رد: ' . json_encode($bad)); }
});
T::run('verifyManifest و verifyFiles', function () use ($base) {
    $d = "$base/pkg";
    rrm2($d);
    put2("$d/index.php", '<?php // a');
    put2("$d/app/x.php", '<?php // b');
    $files = ['index.php' => hash('sha256', '<?php // a'), 'app/x.php' => hash('sha256', '<?php // b')];
    T::eq(['present' => false, 'ok' => true, 'checked' => 0, 'errors' => []], Release::verifyManifest($d), 'بدون manifest: رد نمی‌شود');
    put2("$d/" . Release::MANIFEST, Release::buildManifest('9.9.9', $files));
    $v = Release::verifyManifest($d);
    T::ok($v['present'] && $v['ok'] && $v['checked'] === 2, 'بسته سالم');
    $keys = array_keys(Release::manifestFiles($d));
    sort($keys);
    T::eq(['app/x.php', 'index.php'], $keys, 'manifestFiles (مرتب‌شده بر اساس مسیر)');
    file_put_contents("$d/app/x.php", '<?php // TAMPERED');
    $v = Release::verifyManifest($d);
    T::ok(!$v['ok'] && str_contains(implode('|', $v['errors']), 'فایل تغییر کرده: app/x.php'), 'فایل تغییرکرده گرفته می‌شود');
    file_put_contents("$d/app/x.php", '<?php // b');
    unlink("$d/index.php");
    T::ok(str_contains(implode('|', Release::verifyManifest($d)['errors']), 'فایل کم است: index.php'), 'فایل کم گرفته می‌شود');
    put2("$d/index.php", '<?php // a');
    put2("$d/evil.php", '<?php // extra');
    T::ok(str_contains(implode('|', Release::verifyManifest($d)['errors']), 'فایل اضافه: evil.php'), 'فایل اضافه گرفته می‌شود');
    unlink("$d/evil.php");
    T::eq([], Release::verifyFiles($d, $files, ['index.php']), 'verifyFiles با only');
    file_put_contents("$d/" . Release::MANIFEST, '{not json');
    $v = Release::verifyManifest($d);
    T::ok($v['present'] && !$v['ok'], 'manifest خراب = رد');
    put2("$d/" . Release::MANIFEST, json_encode(['algo' => 'sha256', 'files' => ['../evil' => str_repeat('a', 64)]]));
    T::ok(!Release::verifyManifest($d)['ok'], 'مسیر خطرناک در manifest رد می‌شود');
    rrm2($d);
});
T::run('lintPhp', function () use ($base) {
    $d = "$base/lint";
    rrm2($d);
    put2("$d/ok.php", "<?php\ndeclare(strict_types=1);\nfunction f(int \$a): int { return \$a + 1; }\n");
    put2("$d/bad.php", "<?php\nfunction f( { return 1; }\n");
    put2("$d/view.php", "<div><?php if (true): ?>x<?php endif; ?></div>");
    put2("$d/skip.txt", "not php {{{");
    T::eq([], Release::lintPhp($d, ['ok.php', 'view.php', 'skip.txt']), 'فایل‌های سالم و غیر PHP');
    $e = Release::lintPhp($d, ['bad.php', 'ok.php']);
    T::ok(count($e) === 1 && str_starts_with($e[0], 'bad.php:'), 'فقط فایل خراب با شمارهٔ خط: ' . ($e[0] ?? ''));
    T::ok(Release::lintPhp($d, ['missing.php']) !== [], 'فایل ناموجود خطاست');
    rrm2($d);
});

/* ------------------------------------------------------------------ */
T::section('حالت تعمیر');
T::run('روشن، وضعیت، انقضا و خاموش', function () {
    T::eq(null, Maintenance::status(), 'پیش‌فرض خاموش');
    T::ok(Maintenance::enable('تست', 600, 'update', 7), 'روشن شد');
    $s = Maintenance::status();
    T::ok($s !== null && $s['kind'] === 'update' && $s['by'] === 7 && $s['reason'] === 'تست' && $s['until'] > time(), 'وضعیت');
    T::ok(Maintenance::status(time() + 601) === null, 'بعد از انقضا خودکار خاموش می‌شود');
    T::ok(!is_file(Maintenance::file()), 'فایل منقضی پاک شد');
    Maintenance::enable('x', 1, 'bogus');
    $s = Maintenance::status();
    T::ok($s !== null && $s['kind'] === 'manual' && $s['until'] - $s['since'] >= 60, 'ttl حداقل ۶۰ ثانیه و نوع نامعتبر = manual');
    Maintenance::disable();
    T::eq(null, Maintenance::status(), 'خاموش');
    file_put_contents(Maintenance::file(), '{broken');
    T::eq(null, Maintenance::status(), 'فایل خراب = خاموش (سایت بسته نمی‌ماند)');
    Maintenance::disable();
});
T::run('allows: مدیر و صفحه‌های ورود', function () {
    T::ok(Maintenance::allows('anything', true), 'مدیر همه‌جا');
    foreach (['login', 'lti/login', 'lti/launch', 'logout', '/login/'] as $p) { T::ok(Maintenance::allows($p, false), "باز: $p"); }
    foreach (['', 'courses', 'students', 'settings', 'backups', 'login/extra'] as $p) { T::ok(!Maintenance::allows($p, false), 'بسته: ' . ($p === '' ? '(خانه)' : $p)); }
    $r = (string)file_get_contents(dirname(__DIR__) . '/app/core/router.php');
    T::ok(str_contains($r, 'Maintenance::guard($path)'), 'گارد در Router::dispatch است');
});

/* ------------------------------------------------------------------ */
T::section('نصب بسته: checksum، manifest، سینتکس، حالت تعمیر');
if (!class_exists('ZipArchive')) {
    T::skip('نصب بسته', 'افزونهٔ zip نیست');
} else {
    $sandbox = $base . '/site';
    $mkSite = function () use ($sandbox) {
        global $base;
        rrm2($sandbox);
        rrm2("$base/data/tmp");       // دورهٔ آزمایشی/اعلان‌های تست قبلی
        rrm2("$base/data/backups");
        put2("$sandbox/index.php", '<?php // old index');
        put2("$sandbox/app/version.json", json_encode(['version' => '3.1.0', 'build' => 'a']));
        put2("$sandbox/app/config.php", '<?php // SECRET');
        put2("$sandbox/app/services/core.php", '<?php // old core');
        put2("$sandbox/app/views/.keep", '');
        put2("$sandbox/app/controllers/.keep", '');
        put2("$sandbox/data/keep.txt", 'user data');
    };
    Updater::useRoot($sandbox);

    /** بستهٔ «انتشار» ساختگی با manifest؛ $tamper = فایل‌هایی که بعد از ساخت manifest عوض می‌شوند. */
    $mkPkg = function (string $name, array $extra = [], array $tamper = [], string $version = '3.9.0', bool $withManifest = true) use ($base) {
        $files = array_merge([
            'index.php' => '<?php // new index',
            'app/version.json' => json_encode(['version' => $version, 'build' => 'b', 'min_php' => '8.0']),
            'app/services/core.php' => "<?php\nfunction cy_new_core(): int { return 1; }\n",
        ], $extra);
        $hashes = [];
        foreach ($files as $rel => $c) { $hashes[$rel] = hash('sha256', $c); }
        foreach ($tamper as $rel => $c) { $files[$rel] = $c; }
        if ($withManifest) { $files[Release::MANIFEST] = Release::buildManifest($version, $hashes); }
        $zip = "$base/$name.zip";
        @unlink($zip);
        $z = new ZipArchive();
        $z->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $rel => $c) { $z->addFromString("classyar-$version/$rel", $c); }
        $z->close();
        return $zip;
    };
    $untouched = function () use ($sandbox) {
        return file_get_contents("$sandbox/index.php") === '<?php // old index'
            && file_get_contents("$sandbox/app/services/core.php") === '<?php // old core'
            && Updater::getLocalVersion()['version'] === '3.1.0';
    };

    T::run('نصب موفق با checksum درست + حالت تعمیر + دورهٔ آزمایشی', function () use ($mkSite, $mkPkg, $sandbox) {
        $mkSite();
        $zip = $mkPkg('good');
        $sha = hash_file('sha256', $zip);
        $seen = [];
        Updater::setPreUpdateHook(function ($from, $to, $uid) use (&$seen) {
            $seen = ['from' => $from['version'], 'to' => $to['version'], 'uid' => $uid, 'maint' => Maintenance::status()];
            return ['ok' => true, 'message' => 'پشتیبان آزمایشی'];
        });
        $r = Updater::install($zip, false, strtoupper($sha), 42);
        T::ok($r['ok'] ?? false, 'نصب موفق: ' . ($r['message'] ?? ''));
        T::ok(($r['checksum'] ?? false) === true && ($r['sha256'] ?? '') === $sha && ($r['source'] ?? '') === 'upload', 'checksum تأیید و ثبت شد');
        T::eq('3.9.0', Updater::getLocalVersion()['version'], 'نسخه به‌روز شد');
        T::ok(str_contains((string)file_get_contents("$sandbox/index.php"), 'new index') && is_file("$sandbox/app/" . 'release-manifest.json'), 'فایل‌ها و manifest نصب شد');
        T::eq('<?php // SECRET', file_get_contents("$sandbox/app/config.php"), 'config.php دست‌نخورده');
        T::eq(['from' => '3.1.0', 'to' => '3.9.0', 'uid' => 42], array_intersect_key($seen, ['from' => 1, 'to' => 1, 'uid' => 1]), 'قلاب پشتیبان دیتابیس با نسخه‌ها و کاربر صدا زده شد');
        T::ok(($seen['maint']['kind'] ?? '') === 'update' && ($seen['maint']['by'] ?? 0) === 42, 'هنگام نصب حالت تعمیر (نوع update) روشن بود');
        T::eq(null, Maintenance::status(), 'بعد از نصب حالت تعمیر خاموش شد');
        $p = Updater::probation();
        T::ok($p !== null && $p['from'] === '3.1.0' && $p['to'] === '3.9.0' && $p['left'] > 800, 'دورهٔ آزمایشی فعال شد');
        T::ok(is_file($GLOBALS['CFG']->dataroot . '/tmp/updater/probation.json'), 'مسیر فایل با مسیری که Bootstrap چک می‌کند یکی است');
        Updater::setPreUpdateHook(null);
    });
    T::run('checksum نادرست یا نامعتبر: هیچ‌چیز تغییر نمی‌کند', function () use ($mkSite, $mkPkg, $untouched) {
        $mkSite();
        $zip = $mkPkg('good2');
        $r = Updater::install($zip, false, str_repeat('0', 64));
        T::ok(!$r['ok'] && str_contains($r['message'], 'checksum'), 'هش اشتباه رد شد');
        $r = Updater::install($zip, false, 'not-a-hash');
        T::ok(!$r['ok'] && str_contains($r['message'], 'نامعتبر'), 'قالب نامعتبر رد شد');
        T::ok($untouched(), 'سایت دست‌نخورده');
        T::eq(null, Maintenance::status(), 'حالت تعمیر روشن نماند');
        T::eq(null, Updater::probation(), 'دورهٔ آزمایشی شروع نشد');
        $ok = Updater::install($zip, false, '');
        T::ok($ok['ok'] && ($ok['checksum'] ?? true) === false, 'بدون checksum وارد‌شده نصب می‌شود ولی «تأییدنشده» گزارش می‌شود');
    });
    T::run('verifyManifest: مسیرهای نادیده‌گرفته‌شدهٔ آپدیتر خطا نیستند', function () use ($base) {
        $d = "$base/ign";
        rrm2($d);
        put2("$d/index.php", '<?php // a');
        put2("$d/" . Release::MANIFEST, Release::buildManifest('9.9.9', ['index.php' => hash('sha256', '<?php // a'), '.gitattributes' => hash('sha256', 'x'), '.github/w.yml' => hash('sha256', 'y')]));
        T::ok(!Release::verifyManifest($d)['ok'], 'بدون ignore: فایل کم است');
        T::ok(Release::verifyManifest($d, ['.git', '.github', '.gitattributes'])['ok'], 'با ignore آپدیتر: سالم');
        put2("$d/.github/extra.yml", 'z');
        T::ok(Release::verifyManifest($d, ['.git', '.github', '.gitattributes'])['ok'], 'فایل اضافهٔ داخل مسیر نادیده‌گرفته‌شده هم خطا نیست');
        rrm2($d);
    });
    T::run('manifest ناسازگار (دست‌کاری/خرابی): رد می‌شود', function () use ($mkSite, $mkPkg, $untouched) {
        $mkSite();
        $r = Updater::install($mkPkg('tamper', [], ['app/services/core.php' => "<?php // TAMPERED\n"]));
        T::ok(!$r['ok'] && str_contains($r['message'], 'سالم نیست') && str_contains($r['message'], 'app/services/core.php'), 'فایل تغییرکرده: ' . $r['message']);
        T::ok($untouched(), 'سایت دست‌نخورده');
        $mkSite();
        $r = Updater::install($mkPkg('extra', [], ['evil.php' => '<?php // not in manifest']));
        T::ok(!$r['ok'] && str_contains($r['message'], 'evil.php'), 'فایل اضافه رد شد');
        T::ok($untouched(), 'سایت دست‌نخورده (۲)');
    });
    T::run('سینتکس نادرست PHP: پیش از هر تغییر رد می‌شود', function () use ($mkSite, $mkPkg, $untouched) {
        $mkSite();
        $r = Updater::install($mkPkg('syntax', ['app/services/broken.php' => "<?php\nfunction ( { \n"]));
        T::ok(!$r['ok'] && str_contains($r['message'], 'سینتکس') && str_contains($r['message'], 'broken.php'), 'رد شد: ' . $r['message']);
        T::ok($untouched() && !is_file($GLOBALS['CFG']->dataroot . '/tmp/updater/probation.json'), 'سایت دست‌نخورده و بدون دورهٔ آزمایشی');
        T::eq(null, Maintenance::status(), 'حالت تعمیر روشن نشد/نماند');
    });
    T::run('بستهٔ بدون manifest (zip دستی) هنوز نصب می‌شود', function () use ($mkSite, $mkPkg) {
        $mkSite();
        $r = Updater::install($mkPkg('nomf', [], [], '3.9.1', false));
        T::ok($r['ok'] ?? false, 'نصب بدون manifest: ' . ($r['message'] ?? ''));
    });
    T::run('شکست پشتیبان دیتابیس: آپدیت شروع نمی‌شود', function () use ($mkSite, $mkPkg, $untouched) {
        $mkSite();
        Updater::setPreUpdateHook(fn() => ['ok' => false, 'message' => 'آپدیت انجام نشد چون پشتیبان دیتابیس ساخته نشد: دیسک پر است']);
        $r = Updater::install($mkPkg('nodb'));
        Updater::setPreUpdateHook(null);
        T::ok(!$r['ok'] && str_contains($r['message'], 'دیسک پر است'), 'پیام شکست');
        T::ok($untouched(), 'سایت دست‌نخورده');
        T::eq(null, Maintenance::status(), 'حالت تعمیر خاموش شد (حتی با شکست)');
    });
    T::run('حالت تعمیرِ دستی با آپدیت خاموش نمی‌شود', function () use ($mkSite, $mkPkg) {
        $mkSite();
        Maintenance::enable('دستی', 3600, 'manual', 1);
        $r = Updater::install($mkPkg('manual'));
        T::ok($r['ok'] ?? false, 'نصب موفق');
        $s = Maintenance::status();
        T::ok($s !== null && $s['kind'] === 'manual', 'پرچم دستیِ مدیر سر جایش ماند');
        Maintenance::disable();
    });

    T::run('دورهٔ آزمایشی: ۳ خطای بحرانی ← بازگشت خودکار', function () use ($mkSite, $mkPkg, $sandbox) {
        $mkSite();
        $r = Updater::install($mkPkg('prob'));
        T::ok($r['ok'] ?? false, 'نصب: ' . ($r['message'] ?? ''));
        T::eq('3.9.0', Updater::getLocalVersion()['version'], 'نسخهٔ جدید');
        T::eq(null, Updater::reportFatal('boom 1'), 'خطای اول: هنوز برنمی‌گردد');
        T::eq(null, Updater::reportFatal('boom 2'), 'خطای دوم: هنوز برنمی‌گردد');
        T::eq(2, Updater::probation()['fatals'], 'شمارنده ۲');
        $rb = Updater::reportFatal('Class "Foo" not found');
        T::ok($rb !== null && $rb['ok'], 'خطای سوم: بازگشت خودکار' . ($rb ? ' → ' . $rb['message'] : ''));
        T::eq('3.1.0', Updater::getLocalVersion()['version'], 'نسخه به 3.1.0 برگشت');
        T::eq('<?php // old index', file_get_contents("$sandbox/index.php"), 'index.php برگشت');
        T::eq('<?php // old core', file_get_contents("$sandbox/app/services/core.php"), 'core.php برگشت');
        T::eq('<?php // SECRET', file_get_contents("$sandbox/app/config.php"), 'config.php دست‌نخورده');
        T::eq(null, Updater::probation(), 'دورهٔ آزمایشی تمام شد');
        $n = Updater::autoRollbackNotice();
        T::ok($n !== null && $n['from'] === '3.1.0' && $n['to'] === '3.9.0' && str_contains($n['reason'], 'Foo'), 'اعلان بازگشت خودکار ثبت شد');
        T::eq(null, Updater::lastBackup(), 'پشتیبان آپدیت مصرف و پاک شد');
        T::eq(null, Updater::reportFatal('after'), 'بعد از پایان دورهٔ آزمایشی خطا اثری ندارد');
        Updater::dismissAutoRollbackNotice();
        T::eq(null, Updater::autoRollbackNotice(), 'dismiss');
    });
    T::run('دورهٔ آزمایشی: انقضا و بی‌اثر بودن بدون نصب', function () use ($mkSite, $mkPkg, $sandbox) {
        $mkSite();
        T::eq(null, Updater::reportFatal('x'), 'بدون دورهٔ آزمایشی: بی‌اثر');
        Updater::install($mkPkg('prob2'));
        T::ok(Updater::probation() !== null, 'فعال');
        T::eq(null, Updater::reportFatal('late 1', time() + 1000), 'بعد از ۱۵ دقیقه: بی‌اثر');
        T::eq(null, Updater::probation(time() + 1000), 'منقضی شد');
        T::eq('3.9.0', Updater::getLocalVersion()['version'], 'نسخه برنگشت');
    });
    T::run('بازگشت دستی دورهٔ آزمایشی و اعلان را پاک می‌کند', function () use ($mkSite, $mkPkg) {
        $mkSite();
        Updater::install($mkPkg('prob3'));
        T::ok(Updater::probation() !== null, 'فعال');
        $rb = Updater::rollbackLast();
        T::ok($rb['ok'] ?? false, 'بازگشت دستی');
        T::eq(null, Updater::probation(), 'دورهٔ آزمایشی پاک شد');
        T::eq(null, Updater::autoRollbackNotice(), 'اعلان پاک است');
    });
    T::run('چنج‌لاگ محلی از پوشهٔ نصب', function () use ($mkSite, $sandbox) {
        $mkSite();
        T::eq([], Updater::localChangelog(1), 'بدون CHANGELOG.md خالی');
        put2("$sandbox/CHANGELOG.md", "# x\n\n## [3.1.0] — 2026-01-01\n\n- آ\n");
        T::eq('3.1.0', Updater::localChangelog(1)[0]['version'] ?? '', 'خواندن');
        T::eq([], Updater::remoteChangelog(['has_update' => false]), 'بدون آپدیت خالی');
    });
}

/* ------------------------------------------------------------------ */
T::section('build-release و GitHub Actions');
T::run('Workflowها', function () use ($ROOT) {
    $ci = (string)file_get_contents($ROOT . '/.github/workflows/ci.yml');
    $rel = (string)file_get_contents($ROOT . '/.github/workflows/release.yml');
    foreach (["'8.0'", "'8.3'", 'mysql:8.0', 'CY_TEST_DB_HOST', 'php tests/run.php', 'workflow_call', 'tools/build-release.php', 'sha256sum -c', 'contents: read'] as $needle) {
        T::ok(str_contains($ci, $needle), "ci.yml دارد: $needle");
    }
    foreach (["tags: ['v[0-9]+.[0-9]+.[0-9]+']", 'contents: write', 'uses: ./.github/workflows/ci.yml', 'needs: ci', '--tag=', 'gh release create', '--verify-tag', '.zip.sha256', '--notes-file dist/release-notes.md', 'actions/checkout@v4'] as $needle) {
        T::ok(str_contains($rel, $needle), "release.yml دارد: $needle");
    }
    T::ok(!preg_match('/^\t/m', $ci . $rel), 'تورفتگی با tab نیست (YAML)');
    T::ok(str_contains((string)file_get_contents($ROOT . '/.gitignore'), "\ndist/"), 'dist/ در gitignore است');
});
T::run('ساخت بستهٔ انتشار از خود پروژه', function () use ($ROOT, $base) {
    if (!class_exists('ZipArchive') || !function_exists('exec')) { T::skip('build-release', 'zip یا exec نیست'); return; }
    $run = function (string $args) use ($ROOT): array {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($ROOT . '/tools/build-release.php') . ' ' . $args . ' 2>&1', $out, $code);
        return [$code, implode("\n", $out)];
    };
    $ver = json_decode((string)file_get_contents($ROOT . '/app/version.json'), true)['version'];
    $o1 = "$base/dist1";
    $o2 = "$base/dist2";
    [$code, $text] = $run('--out=' . escapeshellarg($o1) . ' --tag=v' . $ver);
    T::eq(0, $code, 'ساخت موفق' . ($code ? ": $text" : ''));
    $zip = "$o1/classyar-$ver.zip";
    T::ok(is_file($zip) && is_file("$zip.sha256") && is_file("$o1/release-notes.md"), 'zip، sha256 و یادداشت ساخته شد');
    $sha = Release::sha256File($zip);
    T::eq($sha, Release::parseChecksum((string)file_get_contents("$zip.sha256"), basename($zip)), 'فایل .sha256 با zip می‌خواند');
    T::ok(str_contains((string)file_get_contents("$o1/release-notes.md"), $sha), 'یادداشت انتشار هش را دارد');
    $run('--out=' . escapeshellarg($o2));
    T::eq($sha, Release::sha256File("$o2/classyar-$ver.zip"), 'ساخت دوباره = همان بایت‌ها (قطعی)');

    $z = new ZipArchive();
    T::ok($z->open($zip) === true, 'zip باز می‌شود');
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $names[] = $z->getNameIndex($i); }
    $z->close();
    $pre = "classyar-$ver/";
    T::ok(!in_array($pre . '.gitattributes', $names, true) && !in_array($pre . '.gitignore', $names, true), '.gitattributes و .gitignore در بستهٔ انتشار نیست');
    foreach (['index.php', 'app/version.json', 'app/release-manifest.json', 'app/services/updater.php', 'app/services/release.php', 'tools/backup-cron.php', 'tools/build-release.php', 'CHANGELOG.md', 'data/.htaccess', 'data/backups/.gitkeep'] as $must) {
        T::ok(in_array($pre . $must, $names, true), "در بسته است: $must");
    }
    $bad = array_filter($names, fn($n) => preg_match('#^' . preg_quote($pre, '#') . '(tests/|\.github/|\.git/|tasks\.md|tools/ui/|tools/demo/|app/config\.php|dist/)#', $n));
    T::eq([], array_values($bad), 'tests، .github، config.php و ابزار توسعه در بسته نیست');

    // خود آپدیتر باید این بسته را بپذیرد (استخراج، manifest، سینتکس)
    $site = "$base/realsite";
    rrm2($site);
    put2("$site/index.php", '<?php // old');
    put2("$site/app/version.json", json_encode(['version' => '3.0.0', 'build' => 'a']));
    foreach (['views', 'controllers', 'services'] as $d) { put2("$site/app/$d/.keep", ''); }
    Updater::useRoot($site);
    $r = Updater::install($zip, false, $sha, 1);
    T::ok($r['ok'] ?? false, 'آپدیتر بستهٔ ساخته‌شده را با checksum نصب می‌کند: ' . ($r['message'] ?? ''));
    T::eq($ver, Updater::getLocalVersion()['version'], 'نسخهٔ نصب‌شده');
    $mf = Release::manifestFiles($site) ?? ['x' => str_repeat('0', 64)];
    $mf = array_filter($mf, fn($h, $rel) => strpos((string)$rel, 'data/') !== 0, ARRAY_FILTER_USE_BOTH);   // data/ را آپدیتر عمداً لمس نمی‌کند
    T::ok(count($mf) > 100, 'manifest فایل‌های برنامه را دارد');
    T::eq([], Release::verifyFiles($site, $mf), 'همهٔ فایل‌های نصب‌شده با manifest می‌خواند');
    [$badTagCode] = $run('--out=' . escapeshellarg("$base/dist3") . ' --tag=v0.0.1');
    T::ok($badTagCode !== 0 && !is_file("$base/dist3/classyar-$ver.zip"), 'برچسب نامطابق = خطا و بدون خروجی');
});

rrm2($base);
exit(T::finish());
