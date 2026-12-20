<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/permissions.php';
require_once $ROOT . '/app/services/backup.php';

/** پشتیبان‌گیری و بازیابی دیتابیس (3.8.0، فاز ۱). بخش دیتابیسی بدون دیتابیس تست skip می‌شود. */

T::section('پشتیبان‌ها: بدون دیتابیس');
T::run('نام فایل و مسیر امن', function () {
    T::ok(Backup::validName('db-20261218-101500-a1b2c3.sql.gz'), 'نام gz معتبر');
    T::ok(Backup::validName('db-20261218-101500-a1b2c3.sql'), 'نام ساده معتبر');
    foreach (['../x.sql', 'db-1.sql', 'db-20261218-101500-a1b2c3.sql.php', 'x/db-20261218-101500-a1b2c3.sql', ''] as $bad) {
        T::ok(!Backup::validName($bad), 'نام نامعتبر رد می‌شود: ' . ($bad === '' ? '(خالی)' : $bad));
    }
    $threw = false;
    try { Backup::path(['filename' => '../../etc/passwd']); } catch (RuntimeException $e) { $threw = true; }
    T::ok($threw, 'path() برای نام نامعتبر استثنا می‌دهد');
    T::eq('0 B', Backup::humanSize(0), 'humanSize صفر');
    T::eq('1.5 KB', Backup::humanSize(1536), 'humanSize کیلوبایت');
    T::eq('5 MB', Backup::humanSize(5 * 1048576), 'humanSize مگابایت');
});
T::run('قابلیت، مسیرها و منو', function () use ($ROOT) {
    $reg = Permissions::registry();
    T::ok(isset($reg['backups.manage']) && !empty($reg['backups.manage']['locked']) && $reg['backups.manage']['roles'] === ['admin'], 'backups.manage قفل و فقط مدیر');
    foreach (['guide', 'teacher', 'student'] as $role) {
        T::ok(!Permissions::can($role, 'backups.manage'), "{$role} به پشتیبان‌ها دسترسی ندارد");
    }
    T::ok(Permissions::can('admin', 'backups.manage'), 'مدیر دسترسی دارد');
    $src = (string)file_get_contents($ROOT . '/app/core/routes.php');
    foreach (["get('backups'", "post('backups/create'", "post('backups/settings'", "get('backups/download/{id}'", "post('backups/restore/{id}'", "post('backups/delete/{id}'"] as $needle) {
        T::ok(preg_match('/Router::' . preg_quote($needle, '/') . "[^;]*'can' => 'backups\\.manage'/", $src) === 1, "مسیر {$needle} با گارد backups.manage");
    }
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/services/nav.php'), "'backups', 'database'"), 'آیتم منو');
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/views/layouts/icons.php'), 'id="i-database"'), 'آیکن database');
});

T::section('پشتیبان روزانه: منطق سررسید (بدون دیتابیس)');
T::run('slotStart و isDue', function () {
    $now = mktime(10, 0, 0, 12, 18, 2026);
    $slot = Backup::slotStart($now, 3);
    T::eq(mktime(3, 0, 0, 12, 18, 2026), $slot, 'slotStart امروز ساعت ۳');
    T::ok(Backup::isDue($now, 3, null), 'هرگز نساخته + ساعت گذشته = سررسید');
    T::ok(Backup::isDue($now, 3, $slot - 60), 'آخرین پشتیبان قبل از بازهٔ امروز = سررسید');
    T::ok(!Backup::isDue($now, 3, $slot + 1), 'امروز بعد از ساعت ساخته شده = سررسید نیست');
    T::ok(!Backup::isDue($slot - 1, 3, null), 'هنوز ساعتش نرسیده');
    T::ok(Backup::isDue($slot, 3, null), 'دقیقاً سر ساعت سررسید است');
    T::ok(!Backup::isDue($now, 23, null), 'ساعت ۲۳ هنوز نرسیده');
    T::ok(!Backup::isDue($now, 3, $now), 'بلافاصله بعد از ساخت دوباره سررسید نیست');
});
T::run('اجرای تنبل به بوت‌استرپ وصل است و در CLI چیزی ثبت نمی‌کند', function () use ($ROOT) {
    T::ok(str_contains((string)file_get_contents($ROOT . '/app/services/bootstrap.php'), 'Backup::scheduleLazy()'), 'Bootstrap::database پشتیبان تنبل را زمان‌بندی می‌کند');
    Backup::scheduleLazy();   // در CLI باید بی‌اثر باشد (استثنا ندهد)
    T::ok(true, 'scheduleLazy در CLI بی‌خطر است');
    T::ok(is_file($ROOT . '/tools/backup-cron.php') && str_contains((string)file_get_contents($ROOT . '/tools/backup-cron.php'), "PHP_SAPI !== 'cli'"), 'اسکریپت cron هست و از وب بسته است');
});

if (!TDB::available()) {
    T::skip('پشتیبان‌ها با دیتابیس', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}

$cleanup = function () {
    foreach (glob(Backup::dir() . '/*') ?: [] as $f) { @unlink($f); }
};
$read = function (array $row): string {
    $p = Backup::path($row);
    if (!str_ends_with($p, '.gz')) { return (string)file_get_contents($p); }
    $h = gzopen($p, 'rb'); $t = '';
    while (!gzeof($h)) { $t .= gzread($h, 65536); }
    gzclose($h);
    return $t;
};

TDB::fresh();
$b = TDB::seedBasics();
DB::insert('users', ['mdl_id' => 710001, 'role' => 'admin']);
$tricky = "ترم 'x'; DROP TABLE users;--\nخط دوم \\ \"q\" ; /* c */";
$termId = (int)DB::insert('terms', ['name' => $tricky, 'start' => '1405/01/01', 'end' => '1405/12/29']);

T::section('پشتیبان‌ها: ساخت');
T::run('جدول backups و پوشش جدول‌ها', function () {
    T::ok(Migrator::tableExists(Backup::tableName()), 'جدول backups با مهاجرت ساخته شد');
    $all = array_column(DB::getAll("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"), 't');
    $expect = array_values(array_diff($all, [Backup::tableName(), 'lti_states']));   // lti_states: state/nonce یک‌بارمصرف، عمداً بیرون
    sort($expect, SORT_STRING);
    T::eq($expect, Backup::tables(), 'tables() همهٔ جدول‌های دیتابیس جز backups و lti_states را می‌پوشاند (جدول تازه را به Backup::tables اضافه کن)');
});
$made = null;
T::run('ساخت پشتیبان دستی', function () use (&$made, $read) {
    $made = Backup::create('manual', 1, 'یادداشت تست');
    T::ok($made['ok'], 'ساخت موفق: ' . $made['message']);
    $row = Backup::find((int)$made['id']);
    T::ok($row !== null && $row['kind'] === 'manual' && (int)$row['created_by'] === 1 && $row['note'] === 'یادداشت تست', 'ردیف درست ثبت شد');
    T::ok(Backup::verify($row)['ok'], 'verify سالم');
    T::eq(64, strlen((string)$row['sha256']), 'checksum ثبت شد');
    T::ok((int)$row['table_count'] === count(Backup::tables()) && (int)$row['row_count'] > 0, 'تعداد جدول/ردیف ثبت شد');
    T::eq(Backup::appVersion(), $row['app_version'], 'نسخهٔ برنامه ثبت شد');
    $txt = $read($row);
    T::ok(str_starts_with($txt, '-- classyar-backup v1') && str_contains($txt, '-- end classyar-backup'), 'سرفایل و پایان فایل');
    T::ok(str_contains($txt, 'INSERT INTO `users`') && !str_contains($txt, '`' . Backup::tableName() . '`'), 'دامپ داده دارد و جدول backups را ندارد');
    T::ok(!is_file(Backup::path($row) . '.part'), 'فایل موقت باقی نمانده');
    T::ok(count(Backup::all()) === 1 && Backup::all()[0]['exists'] === true, 'فهرست');
});
T::run('قفل: عملیات هم‌زمان رد می‌شود', function () {
    global $CFG;
    $fh = fopen(rtrim($CFG->dataroot, '/') . '/tmp/backup.lock', 'c');
    flock($fh, LOCK_EX);
    $r = Backup::create();
    flock($fh, LOCK_UN); fclose($fh);
    T::ok(!$r['ok'] && str_contains($r['message'], 'در حال اجراست'), 'ساخت هم‌زمان رد شد');
});

T::section('پشتیبان‌ها: بازیابی');
T::run('بازیابی کامل (رفت‌وبرگشت با متن دشوار)', function () use (&$made, $termId, $tricky) {
    $id = (int)$made['id'];
    $usersBefore = (int)DB::getRow('SELECT COUNT(*) c FROM users')['c'];
    DB::query('DELETE FROM terms WHERE id = :i', [':i' => $termId]);
    DB::insert('users', ['mdl_id' => 710002, 'role' => 'student']);
    $r = Backup::restore($id, 1);
    T::ok($r['ok'], 'بازیابی موفق: ' . $r['message']);
    $t = DB::getRow('SELECT name FROM terms WHERE id = :i', [':i' => $termId]);
    T::ok($t && $t['name'] === $tricky, 'متن با کوتیشن، ; ، خط جدید، بک‌اسلش و فارسی عیناً برگشت');
    T::eq($usersBefore, (int)DB::getRow('SELECT COUNT(*) c FROM users')['c'], 'کاربر اضافه‌شده بعد از پشتیبان از بین رفت');
    T::ok((int)(Backup::find($id)['restored_at'] ?? 0) > 0, 'زمان بازیابی ثبت شد');
    T::eq(1, (int)DB::getRow("SELECT COUNT(*) c FROM " . Backup::tableName() . " WHERE kind = 'pre_restore'")['c'], 'پشتیبان ایمنی ساخته شد');
    T::ok(Migrator::tableExists(Backup::tableName()) && Backup::find($id) !== null, 'فهرست پشتیبان‌ها با بازیابی پاک نشد');
    T::eq([], Migrator::pending(), 'مهاجرتی در صف نیست');
    // AUTO_INCREMENT سالم ماند
    $new = (int)DB::insert('terms', ['name' => 'جدید', 'start' => '1405/01/01', 'end' => '1405/12/29']);
    T::ok($new > $termId, 'AUTO_INCREMENT بعد از بازیابی درست ادامه دارد');
    DB::query('DELETE FROM terms WHERE id = :i', [':i' => $new]);
});
T::run('فایل دست‌خورده بازیابی نمی‌شود', function () use (&$made) {
    $row = Backup::find((int)$made['id']);
    $path = Backup::path($row);
    $orig = (string)file_get_contents($path);
    file_put_contents($path, 'x', FILE_APPEND);
    $before = (int)DB::getRow('SELECT COUNT(*) c FROM ' . Backup::tableName())['c'];
    $v = Backup::verify($row);
    T::ok(!$v['ok'], 'verify خراب را می‌گیرد');
    $r = Backup::restore((int)$row['id'], 1);
    T::ok(!$r['ok'], 'بازیابی رد شد');
    T::eq($before, (int)DB::getRow('SELECT COUNT(*) c FROM ' . Backup::tableName())['c'], 'پشتیبان ایمنی هم ساخته نشد');
    file_put_contents($path, $orig);
    T::ok(Backup::verify(Backup::find((int)$row['id']))['ok'], 'بعد از برگرداندن فایل دوباره سالم است');
});
T::run('پشتیبان جدیدتر از برنامه رد می‌شود', function () use (&$made) {
    $id = (int)$made['id'];
    DB::query('UPDATE ' . Backup::tableName() . " SET app_version = '99.0.0' WHERE id = :i", [':i' => $id]);
    $r = Backup::restore($id, 1);
    T::ok(!$r['ok'] && str_contains($r['message'], 'جدیدتر'), 'نسخهٔ جدیدتر رد شد');
    DB::query('UPDATE ' . Backup::tableName() . " SET app_version = :v WHERE id = :i", [':v' => Backup::appVersion(), ':i' => $id]);
});

/** فایل پشتیبانِ ساختگی با checksum درست (برای آزمودن خطا هنگام اجرا). */
$fake = function (string $body, string $kind = 'manual') {
    $name = 'db-20200101-000000-' . bin2hex(random_bytes(3)) . '.sql';
    $path = Backup::dir() . '/' . $name;
    file_put_contents($path, $body);
    $id = (int)DB::insert(Backup::tableName(), [
        'filename' => $name, 'kind' => $kind, 'size_bytes' => filesize($path), 'sha256' => hash_file('sha256', $path),
        'app_version' => Backup::appVersion(), 'created_at' => time(),
    ]);
    return $id;
};
T::run('فایل بی‌اعتبار: برگشت خودکار', function () use ($fake, $termId, $tricky) {
    $head = "-- classyar-backup v1\n-- tables: terms\n\nSET FOREIGN_KEY_CHECKS=0;\n";
    // وسط کار شکست می‌خورد (بعد از DROP): باید به پشتیبان ایمنی برگردد
    $id = $fake($head . "DROP TABLE IF EXISTS `terms`;\nCREATE TABLE `terms` (`id` int, BROKEN;\nSET FOREIGN_KEY_CHECKS=1;\n-- end classyar-backup\n");
    $r = Backup::restore($id, 1);
    T::ok(!$r['ok'] && str_contains($r['message'], 'برگشت'), 'شکست و برگشت خودکار: ' . $r['message']);
    $t = DB::getRow('SELECT name FROM terms WHERE id = :i', [':i' => $termId]);
    T::ok($t && $t['name'] === $tricky, 'جدول terms بعد از برگشت سالم و دست‌نخورده است');
    // فایل غیرپشتیبان
    $id2 = $fake("SELECT 1;\n");
    $r2 = Backup::restore($id2, 1);
    T::ok(!$r2['ok'], 'فایل غیرپشتیبان رد شد');
    // دستور غیرمجاز
    $id3 = $fake($head . "DROP DATABASE classyar_test;\n-- end classyar-backup\n");
    $r3 = Backup::restore($id3, 1);
    T::ok(!$r3['ok'] && Migrator::tableExists('users'), 'دستور غیرمجاز اجرا نشد');
});

T::section('پشتیبان‌ها: حذف و پاک‌سازی');
T::run('حذف', function () {
    $r = Backup::create('manual', 1, 'برای حذف');
    $row = Backup::find((int)$r['id']);
    $path = Backup::path($row);
    T::ok(is_file($path), 'فایل هست');
    T::ok(Backup::delete((int)$r['id'])['ok'], 'حذف موفق');
    T::ok(!is_file($path) && Backup::find((int)$r['id']) === null, 'فایل و ردیف پاک شد');
    T::ok(!Backup::delete(999999)['ok'], 'ردیف ناموجود خطا می‌دهد');
    $bad = (int)DB::insert(Backup::tableName(), ['filename' => '../../etc/passwd', 'created_at' => time()]);
    T::ok(Backup::delete($bad)['ok'], 'ردیف با نام نامعتبر فقط از فهرست پاک می‌شود');
});
T::run('پاک‌سازی: فقط ایمنی‌های قدیمی', function () use ($cleanup) {
    $cleanup();
    DB::query('DELETE FROM ' . Backup::tableName());
    $manual = Backup::create('manual', 1, 'می‌ماند');
    for ($i = 0; $i < Backup::KEEP_SAFETY + 2; $i++) { Backup::create('pre_restore', 1); }
    $safety = (int)DB::getRow("SELECT COUNT(*) c FROM " . Backup::tableName() . " WHERE kind = 'pre_restore'")['c'];
    T::eq(Backup::KEEP_SAFETY, $safety, 'فقط ' . Backup::KEEP_SAFETY . ' پشتیبان ایمنی می‌ماند');
    T::ok(Backup::find((int)$manual['id']) !== null, 'پشتیبان دستی پاک نشد');
    $files = glob(Backup::dir() . '/db-*') ?: [];
    T::eq(Backup::KEEP_SAFETY + 1, count($files), 'فایل‌های ایمنیِ قدیمی هم از دیسک پاک شدند');
});

T::section('پشتیبان روزانه (با دیتابیس)');
T::run('تنظیمات پیش‌فرض با مهاجرت ساخته می‌شود', function () {
    $d = Backup::dailySettings();
    T::eq(false, $d['enabled'], 'پیش‌فرض خاموش');
    T::eq(7, $d['keep'], 'پیش‌فرض ۷ نسخه');
    T::eq(3, $d['hour'], 'پیش‌فرض ساعت ۳');
    T::eq([false, true, true], [Setting::validate('Backup Keep Daily', '0')[0], Setting::validate('Backup Keep Daily', '60')[0], Setting::validate('Backup Daily Hour', '23')[0]], 'سقف و کف اعتبارسنجی');
    T::eq(false, Setting::validate('Backup Daily Hour', '24')[0], 'ساعت ۲۴ رد می‌شود');
    $defs = Setting::definitions();
    T::ok(!empty($defs['Backup Keep Daily']['hidden']) && !empty($defs['Backup Daily Enabled']['hidden']) && !empty($defs['Backup Daily Hour']['hidden']), 'تنظیم‌ها hidden هستند (در تب‌های تنظیمات نمی‌آیند)');
});
T::run('خاموش = اجرا نمی‌شود؛ force = اجرا می‌شود', function () use ($cleanup) {
    $cleanup();
    DB::query('DELETE FROM ' . Backup::tableName());
    $r = Backup::runDaily(false);
    T::ok($r['ok'] && !$r['ran'], 'خاموش: اجرا نشد');
    $r = Backup::runDaily(true);
    T::ok($r['ok'] && $r['ran'], 'force: اجرا شد: ' . $r['message']);
    T::eq(1, (int)DB::getRow("SELECT COUNT(*) c FROM " . Backup::tableName() . " WHERE kind = 'daily'")['c'], 'یک پشتیبان daily ثبت شد');
    T::eq(true, Backup::dailyState()['last_ok'] ?? null, 'وضعیت آخرین اجرا ذخیره شد');
});
T::run('روشن و سررسید: یک‌بار در روز', function () use ($cleanup) {
    $cleanup();
    DB::query('DELETE FROM ' . Backup::tableName());
    Setting::write('Backup Daily Enabled', '1');
    Setting::write('Backup Daily Hour', '0');
    $r1 = Backup::runDaily(false);
    T::ok($r1['ran'] && $r1['ok'], 'بار اول ساخته شد: ' . $r1['message']);
    $r2 = Backup::runDaily(false);
    T::ok(!$r2['ran'], 'بار دوم همان روز اجرا نمی‌شود');
    T::eq(1, (int)DB::getRow("SELECT COUNT(*) c FROM " . Backup::tableName() . " WHERE kind = 'daily'")['c'], 'فقط یک daily');
});
T::run('نگه‌داری N نسخه: فقط daily پاک می‌شود', function () use ($cleanup) {
    $cleanup();
    DB::query('DELETE FROM ' . Backup::tableName());
    Setting::write('Backup Keep Daily', '2');
    $manual = Backup::create('manual', 1, 'می‌ماند');
    $safety = Backup::create('pre_restore', 1);
    for ($i = 0; $i < 4; $i++) { Backup::runDaily(true); }
    $daily = DB::getAll("SELECT id, filename FROM " . Backup::tableName() . " WHERE kind = 'daily' ORDER BY id");
    T::eq(2, count($daily), 'فقط ۲ نسخهٔ روزانه مانده');
    T::ok(Backup::find((int)$manual['id']) !== null && Backup::find((int)$safety['id']) !== null, 'دستی و ایمنی دست‌نخورده');
    foreach ($daily as $d) { T::ok(is_file(Backup::dir() . '/' . $d['filename']), 'فایل نگه‌داشته‌شده روی دیسک است'); }
    T::eq(4, count(glob(Backup::dir() . '/db-*') ?: []), 'فقط ۲ فایل daily + دستی + ایمنی روی دیسک مانده');
    T::eq(0, Backup::pruneDaily(2), 'اجرای دوباره چیزی پاک نمی‌کند');
    Setting::write('Backup Daily Enabled', '0');
    Setting::write('Backup Keep Daily', '7');
    Setting::write('Backup Daily Hour', '3');
});

$cleanup();
exit(T::finish());
