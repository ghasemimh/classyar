<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/updater.php';

T::section('آپدیتر: حذف فایل‌های منسوخ');

if (!class_exists('ZipArchive')) {
    T::skip('همهٔ تست‌های آپدیتر', 'افزونهٔ zip نصب نیست');
    exit(T::finish());
}

function rrm(string $d): void {
    if (!file_exists($d) && !is_link($d)) { return; }
    if (is_link($d) || is_file($d)) { @unlink($d); return; }
    foreach (scandir($d) as $i) { if ($i !== '.' && $i !== '..') { rrm("$d/$i"); } }
    @rmdir($d);
}
function put(string $path, string $content): void {
    @mkdir(dirname($path), 0775, true);
    file_put_contents($path, $content);
}
function buildZip(string $zipPath, array $files): void {
    $z = new ZipArchive();
    $z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) { $z->addFromString($name, $content); }
    $z->close();
}

$base = sys_get_temp_dir() . '/cy_upd_' . getmypid();
rrm($base);
$sandbox = $base . '/site';
mkdir($sandbox, 0775, true);
Updater::useRoot($sandbox);
$CFG->dataroot = $sandbox . '/data';
$CFG->backuppath = $sandbox . '/data/backups';
$CFG->logpath = $sandbox . '/data/logs';

// ---- پروژهٔ ساختگی نسخهٔ قدیم
put("$sandbox/index.php", "<?php // old index");
put("$sandbox/app/version.json", json_encode(['version' => '3.1.7', 'build' => 'a']));
put("$sandbox/app/config.php", "<?php // SECRET CONFIG");
put("$sandbox/app/config.lti.php", "<?php // local lti");
put("$sandbox/app/controllers/old.php", "<?php // obsolete controller");
put("$sandbox/app/controllers/keepme.php", "<?php // old keepme");
put("$sandbox/app/services/updater.php", "<?php // updater");
put("$sandbox/app/views/.keep", "");
put("$sandbox/gupdate.php", "<?php // temp tool");
put("$sandbox/old/dir/a.php", "a");
put("$sandbox/old/dir/sub/b.php", "b");
put("$sandbox/app8/legacy.php", "<?php // app8 stays");
put("$sandbox/data/keep.txt", "user data");
put($base . '/outside.txt', "outside the project");
@symlink($base . '/outside.txt', "$sandbox/linkme.php");

$manifest = json_encode(['remove' => [
    'gupdate.php',                 // فایل معمولی → حذف می‌شود
    'old/dir/',                    // پوشه → با همهٔ محتوا حذف می‌شود
    'app/controllers/old.php',     // فایل داخل پوشه‌ی اصلی → حذف می‌شود
    'app/controllers/keepme.php',  // در بستهٔ جدید هم هست → نباید حذف شود
    'nonexistent.php',             // وجود ندارد → بی‌اثر
    '../outside.txt',              // خروج از پروژه → رد می‌شود
    '/etc/passwd',                 // مسیر مطلق → رد می‌شود
    'app/config.php',              // محافظت‌شده → رد می‌شود
    'data/keep.txt',               // محافظت‌شده → رد می‌شود
    'app/version.json',            // هرگز حذف نمی‌شود
    'index.php',                   // هرگز حذف نمی‌شود
    'app', 'app/',                 // هرگز حذف نمی‌شود
    'linkme.php',                  // لینک نمادین → رد می‌شود
    42, null, ['x'],               // نوع نامعتبر → نادیده گرفته می‌شود
]]);

$zipPath = $base . '/new.zip';
buildZip($zipPath, [
    'classyar-main/index.php' => '<?php // new index',
    'classyar-main/app/version.json' => json_encode(['version' => '3.2.0', 'build' => 'b']),
    'classyar-main/app/obsolete.json' => $manifest,
    'classyar-main/app/controllers/keepme.php' => '<?php // new keepme',
]);

T::run('resolveObsolete: فقط مسیرهای امن', function () use ($manifest, $sandbox) {
    $inPkg = ['app/controllers/keepme.php' => true];
    $list = Updater::resolveObsolete($manifest, $inPkg);
    sort($list);
    T::eq(['app/controllers/old.php', 'gupdate.php', 'old/dir/a.php', 'old/dir/sub/b.php'], $list, 'دقیقاً همین چهار فایل انتخاب می‌شوند');
});

T::run('resolveObsolete: ورودی خراب', function () {
    T::eq([], Updater::resolveObsolete(''), 'رشتهٔ خالی');
    T::eq([], Updater::resolveObsolete('not json'), 'JSON نامعتبر');
    T::eq([], Updater::resolveObsolete('{"remove":"gupdate.php"}'), 'remove غیرآرایه');
    T::eq([], Updater::resolveObsolete('[]'), 'آرایهٔ بدون کلید');
});

$result = null;
T::run('نصب بسته', function () use ($zipPath, &$result) {
    $result = Updater::install($zipPath);
    T::eq(true, $result['ok'] ?? false, 'نصب موفق است' . (($result['ok'] ?? false) ? '' : ' → ' . ($result['message'] ?? '')));
});

T::run('نتیجهٔ نصب', function () use ($sandbox, $base, &$result) {
    T::eq('3.2.0', Updater::getLocalVersion()['version'], 'نسخهٔ محلی 3.2.0 شد');
    T::eq(4, (int)($result['removed_files'] ?? -1), 'چهار فایل منسوخ حذف شد');
    T::ok(!file_exists("$sandbox/gupdate.php"), 'gupdate.php حذف شد');
    T::ok(!file_exists("$sandbox/app/controllers/old.php"), 'کنترلر منسوخ حذف شد');
    T::ok(!file_exists("$sandbox/old/dir/a.php") && !file_exists("$sandbox/old/dir/sub/b.php"), 'محتوای پوشهٔ منسوخ حذف شد');
    T::ok(!is_dir("$sandbox/old/dir") && !is_dir("$sandbox/old"), 'پوشه‌های خالی‌شده پاک شدند');
    T::eq('<?php // new keepme', file_get_contents("$sandbox/app/controllers/keepme.php"), 'فایلی که در بستهٔ جدید هست، حذف نشد و به‌روز شد');
    T::eq('<?php // new index', file_get_contents("$sandbox/index.php"), 'index.php به‌روز شد');
    T::eq('<?php // SECRET CONFIG', file_get_contents("$sandbox/app/config.php"), 'config.php دست‌نخورده');
    T::eq('<?php // local lti', file_get_contents("$sandbox/app/config.lti.php"), 'فایل محلیِ خارج از فهرست دست‌نخورده');
    T::eq('<?php // app8 stays', file_get_contents("$sandbox/app8/legacy.php"), 'app8 دست‌نخورده');
    T::eq('user data', file_get_contents("$sandbox/data/keep.txt"), 'پوشهٔ data دست‌نخورده');
    T::eq('outside the project', file_get_contents($base . '/outside.txt'), 'فایل بیرون از پروژه دست‌نخورده');
    T::ok(is_link("$sandbox/linkme.php") && file_exists($base . '/outside.txt'), 'لینک نمادین حذف نشد');
    T::ok(is_file("$sandbox/app/obsolete.json"), 'obsolete.json خودش نصب شد');
});

T::run('بازگشت به نسخهٔ قبل فایل‌های حذف‌شده را برمی‌گرداند', function () use ($sandbox) {
    $rb = Updater::rollbackLast();
    T::eq(true, $rb['ok'] ?? false, 'rollback موفق است' . (($rb['ok'] ?? false) ? '' : ' → ' . ($rb['message'] ?? '')));
    T::eq('3.1.7', Updater::getLocalVersion()['version'], 'نسخه به 3.1.7 برگشت');
    T::eq('<?php // temp tool', @file_get_contents("$sandbox/gupdate.php"), 'gupdate.php برگشت');
    T::eq('<?php // obsolete controller', @file_get_contents("$sandbox/app/controllers/old.php"), 'کنترلر منسوخ برگشت');
    T::eq('a', @file_get_contents("$sandbox/old/dir/a.php"), 'فایل پوشهٔ حذف‌شده برگشت');
    T::eq('b', @file_get_contents("$sandbox/old/dir/sub/b.php"), 'فایل زیرپوشه برگشت');
    T::eq('<?php // old keepme', file_get_contents("$sandbox/app/controllers/keepme.php"), 'فایل تغییرکرده به محتوای قبل برگشت');
});

T::run('بسته بدون obsolete.json چیزی حذف نمی‌کند', function () use ($base, $sandbox) {
    $zip2 = $base . '/plain.zip';
    buildZip($zip2, [
        'index.php' => '<?php // idx',
        'app/version.json' => json_encode(['version' => '3.2.1', 'build' => 'c']),
    ]);
    $r = Updater::install($zip2);
    T::eq(true, $r['ok'] ?? false, 'نصب موفق است' . (($r['ok'] ?? false) ? '' : ' → ' . ($r['message'] ?? '')));
    T::eq(0, (int)($r['removed_files'] ?? -1), 'هیچ فایلی حذف نشد');
    T::ok(file_exists("$sandbox/gupdate.php") && file_exists("$sandbox/old/dir/a.php"), 'فایل‌های قبلی سر جایشان‌اند');
});

T::run('بستهٔ قدیمی‌تر رد می‌شود', function () use ($base) {
    $zip3 = $base . '/older.zip';
    buildZip($zip3, ['index.php' => 'x', 'app/version.json' => json_encode(['version' => '3.0.0', 'build' => 'z'])]);
    $r = Updater::install($zip3);
    T::eq(false, $r['ok'] ?? true, 'نسخهٔ قدیمی نصب نمی‌شود');
});

T::run('مسیر مخرب در zip رد می‌شود', function () use ($base, $sandbox) {
    $zip4 = $base . '/evil.zip';
    buildZip($zip4, [
        'index.php' => 'x', 'app/version.json' => json_encode(['version' => '9.9.9', 'build' => 'e']),
        '../escape.txt' => 'pwn',
    ]);
    $r = Updater::install($zip4);
    T::eq(false, $r['ok'] ?? true, 'بستهٔ دارای ../ نصب نمی‌شود');
    T::ok(!file_exists($base . '/escape.txt') && !file_exists(dirname($sandbox) . '/escape.txt'), 'فایلی بیرون از پروژه ساخته نشد');
});

Updater::useRoot(null);
rrm($base);
exit(T::finish());
