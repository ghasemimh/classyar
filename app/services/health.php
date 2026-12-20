<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/updater.php';

/**
 * بررسی سلامت سامانه و تعمیرهای امن.
 *
 * هر بررسی: ['id','label','status'=>ok|warn|fail,'detail','fix'=>شناسه‌ی تعمیر یا null]
 * بررسی‌های «سریع» فقط دیسک و دیتابیس را می‌بینند؛ تست مودل/LTI (شبکه) جداگانه و به درخواست مدیر است.
 */
class Health {
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    private static function item(string $id, string $label, string $status, string $detail = '', ?string $fix = null): array {
        return ['id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail, 'fix' => $fix];
    }

    /** پوشه‌هایی که برنامه باید در آن‌ها بنویسد. @return array<string,string> نام => مسیر */
    public static function writableDirs(): array {
        global $CFG;
        return [
            'data/sessions' => (string)$CFG->sessionpath,
            'data/tmp'      => rtrim((string)$CFG->dataroot, '/\\') . '/tmp',
            'data/logs'     => (string)$CFG->logpath,
            'data/backups'  => (string)$CFG->backuppath,
        ];
    }

    public static function requiredExtensions(): array {
        return ['curl', 'openssl', 'pdo_mysql', 'mbstring', 'json'];
    }

    /** @return array[] */
    public static function quick(): array {
        global $CFG;
        $r = [];

        // --- محیط
        $r[] = version_compare(PHP_VERSION, '8.0.0', '>=')
            ? self::item('php', 'نسخه‌ی PHP', self::OK, PHP_VERSION)
            : self::item('php', 'نسخه‌ی PHP', self::FAIL, PHP_VERSION . ' — حداقل ۸٫۰ لازم است.');

        $missingExt = array_values(array_filter(self::requiredExtensions(), fn($e) => !extension_loaded($e)));
        $r[] = $missingExt
            ? self::item('ext', 'افزونه‌های PHP', self::FAIL, 'نصب نیست: ' . implode('، ', $missingExt))
            : self::item('ext', 'افزونه‌های PHP', self::OK, implode('، ', self::requiredExtensions()));
        $r[] = extension_loaded('zip')
            ? self::item('zip', 'افزونه‌ی zip (برای آپدیت)', self::OK)
            : self::item('zip', 'افزونه‌ی zip (برای آپدیت)', self::WARN, 'بدون آن آپدیت خودکار فقط با git ممکن است.');

        $badDirs = [];
        foreach (self::writableDirs() as $name => $path) {
            if (!is_dir($path) || !is_writable($path)) {
                $badDirs[] = $name;
            }
        }
        $r[] = $badDirs
            ? self::item('dirs', 'پوشه‌های قابل‌نوشتن', self::FAIL, 'مشکل دارد: ' . implode('، ', $badDirs), 'create_dirs')
            : self::item('dirs', 'پوشه‌های قابل‌نوشتن', self::OK, 'sessions, tmp, logs, backups');

        $r[] = !empty($CFG->debug)
            ? self::item('debug', 'حالت اشکال‌زدایی', self::WARN, 'خطاها روی صفحه نمایش داده می‌شوند؛ روی سرور واقعی خاموش کنید ($CFG->debug = false).')
            : self::item('debug', 'حالت اشکال‌زدایی', self::OK, 'خاموش؛ خطاها در data/logs/php-error.log ثبت می‌شوند.');

        $https = stripos((string)$CFG->wwwroot, 'https://') === 0;
        $r[] = $https
            ? self::item('https', 'HTTPS', self::OK)
            : self::item('https', 'HTTPS', self::WARN, 'آدرس سایت با http است؛ برای امنیت ورود (کوکی امن) HTTPS توصیه می‌شود.');

        // --- منابع و مجوزها
        $free = self::diskFree();
        if ($free !== null) {
            $r[] = $free < 100 * 1048576
                ? self::item('disk', 'فضای خالی دیسک', self::FAIL, Backup::humanSize($free) . ' — پشتیبان‌گیری و لاگ‌ها ممکن است شکست بخورند.')
                : ($free < 500 * 1048576
                    ? self::item('disk', 'فضای خالی دیسک', self::WARN, Backup::humanSize($free) . ' — کم است.')
                    : self::item('disk', 'فضای خالی دیسک', self::OK, Backup::humanSize($free)));
        }
        $mem = self::bytes((string)ini_get('memory_limit'));
        $r[] = ($mem !== -1 && $mem < 128 * 1048576)
            ? self::item('memory', 'حافظهٔ PHP (memory_limit)', self::WARN, (string)ini_get('memory_limit') . ' — برای آپدیت و پشتیبان‌گیری دست‌کم 128M توصیه می‌شود.')
            : self::item('memory', 'حافظهٔ PHP (memory_limit)', self::OK, (string)ini_get('memory_limit'));

        $cfgFile = dirname(__DIR__) . '/config.php';
        if (is_file($cfgFile) && (@fileperms($cfgFile) & 0002)) {
            $r[] = self::item('perm_config', 'مجوز app/config.php', self::WARN, 'برای همه قابل‌نوشتن است (حاوی رمز دیتابیس)؛ مجوز را روی 640 یا 644 بگذار.');
        } else {
            $r[] = self::item('perm_config', 'مجوز app/config.php', self::OK, is_file($cfgFile) ? '' : 'فایل وجود ندارد.');
        }
        $dataHt = rtrim((string)$CFG->dataroot, '/\\') . '/.htaccess';
        $r[] = is_file($dataHt)
            ? self::item('perm_data', 'محافظت پوشهٔ data از وب', self::OK, 'فایل .htaccess موجود است.')
            : self::item('perm_data', 'محافظت پوشهٔ data از وب', self::WARN, 'data/.htaccess نیست؛ اگر وب‌سرور Apache نیست، دسترسی وب به data/ (سشن‌ها، لاگ‌ها، پشتیبان‌ها) را در تنظیمات سرور ببند.');

        // --- حالت تعمیر و بازگشت خودکار آپدیت
        $maint = Maintenance::status();
        if ($maint !== null) {
            $r[] = self::item('maintenance', 'حالت تعمیر', self::WARN,
                'روشن است (' . ($maint['kind'] === 'update' ? 'هنگام آپدیت' : 'دستی') . ') تا ساعت ' . date('H:i', $maint['until']) . ' — کاربران عادی صفحهٔ ۵۰۳ می‌بینند.', 'maintenance_off');
        }
        $auto = Updater::autoRollbackNotice();
        if ($auto !== null) {
            $r[] = self::item('auto_rollback', 'بازگشت خودکار آپدیت', self::WARN,
                "نسخهٔ {$auto['to']} به‌خاطر خطاهای بحرانی خودکار به {$auto['from']} برگشت" . ($auto['reason'] !== '' ? ': ' . $auto['reason'] : '') . '. لاگ آپدیت را ببین و بعد از رفع علت دوباره آپدیت کن.', 'dismiss_rollback');
        }

        // --- دیتابیس
        try {
            $t0 = microtime(true);
            DB::query('SELECT 1');
            $ms = (int)round((microtime(true) - $t0) * 1000);
            $r[] = $ms > 1000
                ? self::item('db_latency', 'سرعت پاسخ دیتابیس', self::WARN, $ms . ' میلی‌ثانیه — کند است.')
                : self::item('db_latency', 'سرعت پاسخ دیتابیس', self::OK, $ms . ' میلی‌ثانیه');
        } catch (Throwable $e) {
            // خطای اتصال در بررسی‌های بعدی (بلوک زیر) گزارش می‌شود.
        }
        try {
            $missing = Migrator::missingTables();
            $r[] = $missing
                ? self::item('tables', 'جدول‌های دیتابیس', self::FAIL, 'ناموجود: ' . implode('، ', $missing), 'create_tables')
                : self::item('tables', 'جدول‌های دیتابیس', self::OK, 'همه‌ی ' . count(Migrator::configuredTables()) . ' جدول موجود است.');

            $broken = $missing ? [] : Migrator::brokenIdTables();
            $r[] = $broken
                ? self::item('ids', 'شناسه‌ی خودکار (AUTO_INCREMENT)', self::FAIL, 'جدول‌های دارای مشکل: ' . implode('، ', $broken) . ' — کاربر/ردیف تازه با id=0 ساخته می‌شود.', 'fix_ids')
                : self::item('ids', 'شناسه‌ی خودکار (AUTO_INCREMENT)', self::OK);

            $pending = Migrator::pending();
            $failure = Migrator::lastFailure();
            $r[] = $pending
                ? self::item('migrations', 'مهاجرت‌های دیتابیس', $failure ? self::FAIL : self::WARN,
                    'اجرانشده: ' . implode('، ', $pending) . ($failure ? ' — آخرین خطا: ' . $failure['error'] : ''), 'run_migrations')
                : self::item('migrations', 'مهاجرت‌های دیتابیس', self::OK, count(Migrator::files()) . ' مهاجرت اجرا شده است.');

            $dupe = [];
            foreach ([[$CFG->userstable, 'uniq_users_mdl_id', 'mdl_id'], [$CFG->studentstable, 'uniq_students_user_id', 'user_id']] as [$t, $k, $c]) {
                if (Migrator::tableExists($t) && Migrator::columnInfo($t, $c) && !Migrator::indexExists($t, $k)) {
                    $dupe[] = "{$t}.{$c}";
                }
            }
            $r[] = $dupe
                ? self::item('unique', 'یکتایی کاربران', self::WARN, 'کلید یکتا ساخته نشده (احتمالاً ردیف تکراری): ' . implode('، ', $dupe) . ' — تکراری‌ها را پاک کن و تعمیر بزن.', 'fix_unique')
                : self::item('unique', 'یکتایی کاربران', self::OK);

            $absent = array_values(array_filter(array_keys(Setting::definitions()), fn($n) => Setting::getSetting($n) === null));
            $r[] = $absent
                ? self::item('settings', 'تنظیمات پیش‌فرض', self::WARN, count($absent) . ' تنظیم هنوز در دیتابیس ثبت نشده (پیش‌فرض اعمال می‌شود).', 'seed_settings')
                : self::item('settings', 'تنظیمات پیش‌فرض', self::OK);

            $r[] = self::backupCheck();
            $r[] = self::userSyncCheck();

            $admins = (int)(DB::getRow("SELECT COUNT(*) AS c FROM {$CFG->userstable} WHERE role = 'admin' AND suspend = 0")['c'] ?? 0);
            $r[] = $admins > 0
                ? self::item('admin', 'مدیر سامانه', self::OK, $admins . ' مدیر فعال')
                : self::item('admin', 'مدیر سامانه', self::FAIL, 'هیچ مدیر فعالی وجود ندارد.');
        } catch (Throwable $e) {
            $r[] = self::item('db', 'دیتابیس', self::FAIL, $e->getMessage());
        }

        return $r;
    }

    /** @return int|null بایت آزاد دیسکِ محل data، یا null اگر خوانده نشود. */
    private static function diskFree(): ?int {
        global $CFG;
        $dir = rtrim((string)$CFG->dataroot, '/\\');
        $f = is_dir($dir) ? @disk_free_space($dir) : false;
        return $f === false ? null : (int)$f;
    }

    /** مقدار ini مثل 256M یا -1 را به بایت تبدیل می‌کند (-1 = نامحدود). */
    public static function bytes(string $v): int {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return -1;
        }
        $n = (float)$v;
        switch (strtoupper(substr($v, -1))) {
            case 'G': $n *= 1024;
            // no break
            case 'M': $n *= 1024;
            // no break
            case 'K': $n *= 1024;
        }
        return (int)$n;
    }

    /** وضعیت پشتیبان‌ها: وجود، تازگی، و نتیجهٔ آخرین پشتیبان خودکار. */
    private static function backupCheck(): array {
        if (!Migrator::tableExists(Backup::tableName())) {
            return self::item('backup', 'پشتیبان دیتابیس', self::WARN, 'جدول پشتیبان‌ها هنوز ساخته نشده (مهاجرت‌ها را اجرا کن).', 'run_migrations');
        }
        $sum = Backup::summary();
        $set = Backup::dailySettings();
        $st = Backup::dailyState();
        $last = $sum['last_at'];
        $auto = $set['enabled'] ? 'روزانهٔ خودکار: روشن' : 'روزانهٔ خودکار: خاموش';
        if ($last === null) {
            return self::item('backup', 'پشتیبان دیتابیس', self::WARN, 'هنوز هیچ پشتیبانی ساخته نشده است. (' . $auto . ')');
        }
        $days = (int)floor((time() - $last) / 86400);
        $detail = 'آخرین پشتیبان: ' . date('Y/m/d H:i', $last) . ($days > 0 ? " ({$days} روز پیش)" : ' (امروز)') . ' — ' . $auto;
        if ($set['enabled']) {
            if (array_key_exists('last_ok', $st) && $st['last_ok'] === false) {
                return self::item('backup', 'پشتیبان دیتابیس', self::WARN, 'آخرین پشتیبان خودکار ناموفق بود: ' . (string)($st['last_message'] ?? '') . ' — ' . $detail);
            }
            $lastDaily = Backup::lastDailyAt();
            if ($lastDaily !== null && time() - $lastDaily > 2 * 86400) {
                return self::item('backup', 'پشتیبان دیتابیس', self::WARN, 'بیش از ۲ روز است پشتیبان خودکار ساخته نشده؛ cron یا رفت‌وآمد سایت را بررسی کن. — ' . $detail);
            }
        } elseif ($days > 7) {
            return self::item('backup', 'پشتیبان دیتابیس', self::WARN, 'آخرین پشتیبان قدیمی است؛ پشتیبان روزانه را روشن کن. — ' . $detail);
        }
        return self::item('backup', 'پشتیبان دیتابیس', self::OK, $detail);
    }

    /** وضعیت همگام‌سازی پس‌زمینه‌ی کاربران و کش محلی. */
    private static function userSyncCheck(): array {
        require_once __DIR__ . '/userSync.php';
        $label = 'همگام‌سازی کاربران با مودل';
        if (!Migrator::tableExists(UserCache::table())) {
            return self::item('usersync', $label, self::WARN, 'جدول کش کاربران هنوز ساخته نشده (مهاجرت‌ها را اجرا کن).', 'run_migrations');
        }
        $set = UserSync::settings();
        if (!$set['enabled']) {
            return self::item('usersync', $label, self::OK, 'خاموش است.');
        }
        if (!UserSync::moodleConfigured()) {
            return self::item('usersync', $label, self::WARN, 'آدرس یا توکن مودل تنظیم نشده.');
        }
        $st = UserSync::state();
        $left = UserSync::pendingCount();
        $last = isset($st['last_run']) ? date('Y/m/d H:i', (int)$st['last_run']) : 'هنوز اجرا نشده';
        $detail = "آخرین اجرا: {$last} — مانده: {$left} کاربر";
        if (array_key_exists('last_ok', $st) && $st['last_ok'] === false) {
            return self::item('usersync', $label, self::WARN, 'آخرین اجرا ناموفق بود: ' . (string)($st['last_message'] ?? '') . ' — ' . $detail);
        }
        if (!UserSync::canRunAfterResponse() && (!isset($st['last_run']) || time() - (int)$st['last_run'] > 3 * 3600)) {
            return self::item('usersync', $label, self::WARN, 'این سرور اجرای پس‌زمینه ندارد؛ cron بگذار: php tools/user-sync-cron.php — ' . $detail);
        }
        return self::item('usersync', $label, self::OK, $detail);
    }

    /** @param array[] $checks @return array{ok:int,warn:int,fail:int} */
    public static function counts(array $checks): array {
        $c = [self::OK => 0, self::WARN => 0, self::FAIL => 0];
        foreach ($checks as $h) {
            if (isset($c[$h['status']])) {
                $c[$h['status']]++;
            }
        }
        return $c;
    }

    /** اطلاعات محیط برای نمایش (برچسب ← مقدار). @return array<string,string> */
    public static function environment(): array {
        global $CFG;
        $info = [
            'نسخهٔ کلاسیار' => Backup::appVersion(),
            'نسخهٔ PHP' => PHP_VERSION . ' (' . PHP_SAPI . ')',
            'وب‌سرور' => (string)($_SERVER['SERVER_SOFTWARE'] ?? '-'),
            'آدرس سایت' => (string)$CFG->wwwroot,
            'منطقهٔ زمانی' => date_default_timezone_get(),
            'memory_limit' => (string)ini_get('memory_limit'),
            'max_execution_time' => (string)ini_get('max_execution_time') . ' ثانیه',
            'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
            'post_max_size' => (string)ini_get('post_max_size'),
        ];
        $free = self::diskFree();
        $total = @disk_total_space(rtrim((string)$CFG->dataroot, '/\\'));
        if ($free !== null) {
            $info['فضای دیسک (آزاد / کل)'] = Backup::humanSize($free) . ($total ? ' / ' . Backup::humanSize((int)$total) : '');
        }
        try {
            $info['نسخهٔ دیتابیس'] = (string)(DB::getRow('SELECT VERSION() AS v')['v'] ?? '-');
            $size = (int)(DB::getRow('SELECT COALESCE(SUM(data_length + index_length), 0) AS s FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')['s'] ?? 0);
            $info['حجم دیتابیس'] = Backup::humanSize($size);
        } catch (Throwable $e) {
            $info['دیتابیس'] = 'خوانده نشد';
        }
        $ext = [];
        foreach (array_merge(self::requiredExtensions(), ['zip', 'zlib']) as $x) {
            $ext[] = $x . ':' . (extension_loaded($x) ? '✓' : '✗');
        }
        $info['افزونه‌های PHP'] = implode('  ', $ext);
        return $info;
    }

    /* ------------------------------------------------------------------ */
    /*  لاگ‌ها                                                              */
    /* ------------------------------------------------------------------ */

    /** @return array<string,array{label:string,path:string}> */
    public static function logSources(): array {
        global $CFG;
        $dir = rtrim((string)$CFG->logpath, '/\\');
        return [
            'app'    => ['label' => 'خطاهای برنامه (app.log)', 'path' => $dir . '/app.log'],
            'php'    => ['label' => 'خطاهای PHP (php-error.log)', 'path' => $dir . '/php-error.log'],
            'update' => ['label' => 'آپدیت (update.log)', 'path' => $dir . '/update.log'],
            'cron'   => ['label' => 'cron (cron.log)', 'path' => $dir . '/cron.log'],
        ];
    }

    /** @return string error | warn | info */
    public static function classify(string $line): string {
        if (preg_match('/\]\s+ERROR\b|\bPHP (?:Fatal error|Parse error)|\bUncaught\b/', $line)) {
            return 'error';
        }
        if (preg_match('/\]\s+WARN\b|\bPHP (?:Warning|Notice|Deprecated)\b/', $line)) {
            return 'warn';
        }
        return 'info';
    }

    /**
     * آخرین خط‌های یک لاگ (جدیدترین اول)، با فیلتر سطح و جست‌وجو. فقط ۵۱۲ کیلوبایتِ آخر فایل خوانده می‌شود.
     * level: all | warn (هشدار و خطا) | error
     * @return array{exists:bool,size:int,mtime:?int,lines:array<int,array{level:string,text:string}>,matched:int,truncated:bool}
     */
    public static function readLog(string $key, int $lines = 100, string $level = 'all', string $query = ''): array {
        $out = ['exists' => false, 'size' => 0, 'mtime' => null, 'lines' => [], 'matched' => 0, 'truncated' => false];
        $src = self::logSources()[$key] ?? null;
        if (!$src || !is_file($src['path']) || !is_readable($src['path'])) {
            return $out;
        }
        $lines = max(10, min(1000, $lines));
        $size = (int)filesize($src['path']);
        $out['exists'] = true;
        $out['size'] = $size;
        $out['mtime'] = (int)filemtime($src['path']);

        $max = 524288;
        $fh = @fopen($src['path'], 'rb');
        if (!$fh) {
            return $out;
        }
        $partial = $size > $max;
        fseek($fh, $partial ? $size - $max : 0);
        $chunk = (string)stream_get_contents($fh);
        fclose($fh);
        $all = explode("\n", str_replace("\r", '', $chunk));
        if ($partial) {
            array_shift($all);   // خط اول احتمالاً نیمه است
        }
        $out['truncated'] = $partial;

        $query = mb_substr(trim($query), 0, 100);
        $items = [];
        foreach ($all as $raw) {
            if (trim($raw) === '') {
                continue;
            }
            $text = mb_substr(Logger::redact($raw), 0, 2000);
            $lv = self::classify($text);
            if ($level === 'error' && $lv !== 'error') {
                continue;
            }
            if ($level === 'warn' && $lv === 'info') {
                continue;
            }
            if ($query !== '' && mb_stripos($text, $query) === false) {
                continue;
            }
            $items[] = ['level' => $lv, 'text' => $text];
        }
        $out['matched'] = count($items);
        $out['lines'] = array_reverse(array_slice($items, -$lines));
        return $out;
    }

    /** @return array{0:bool,1:string} */
    public static function clearLog(string $key): array {
        $src = self::logSources()[$key] ?? null;
        if (!$src) {
            return [false, 'لاگ نامعتبر است.'];
        }
        if (!is_file($src['path'])) {
            return [true, 'این لاگ از قبل خالی است.'];
        }
        if (@file_put_contents($src['path'], '', LOCK_EX) === false) {
            return [false, 'پاک‌کردن لاگ ممکن نشد (مجوز فایل را بررسی کن).'];
        }
        if ($key === 'app') {
            @unlink($src['path'] . '.1');
        }
        Logger::warning('لاگ «' . $key . '» توسط مدیر پاک شد.', 'Health::clearLog');
        return [true, 'لاگ پاک شد.'];
    }

    /** تست شبکه: وب‌سرویس مودل و کلیدهای LTI. @return array[] */
    public static function network(): array {
        global $MDL, $LTI;
        $r = [];

        $c = Moodle::checkConnection();
        if (!$c['ok']) {
            $r[] = self::item('moodle', 'وب‌سرویس مودل', self::FAIL, $c['message']);
        } else {
            $r[] = self::item('moodle', 'وب‌سرویس مودل', $c['missing'] ? self::WARN : self::OK,
                trim($c['message'] . ($c['sitename'] !== '' ? " (سایت: {$c['sitename']}" . ($c['release'] !== '' ? "، مودل {$c['release']}" : '') . ')' : '')));
        }

        $configured = trim((string)($LTI->client_id ?? '')) !== '' && trim((string)($LTI->deployment_id ?? '')) !== '';
        $r[] = $configured
            ? self::item('lti_cfg', 'تنظیم LTI', self::OK, 'Client ID و Deployment ID ثبت شده است.')
            : self::item('lti_cfg', 'تنظیم LTI', self::WARN, 'client_id یا deployment_id در app/config.php خالی است؛ ورود با LTI کار نخواهد کرد.');

        try {
            require_once __DIR__ . '/lti.php';
            $jwks = LtiService::fetchJwks(true);
            $count = is_array($jwks['keys'] ?? null) ? count($jwks['keys']) : 0;
            $r[] = $count > 0
                ? self::item('lti_jwks', 'کلید عمومی مودل (JWKS)', self::OK, $count . ' کلید دریافت شد.')
                : self::item('lti_jwks', 'کلید عمومی مودل (JWKS)', self::FAIL, 'مودل کلیدی برنگرداند (openssl.cnf مودل را بررسی کن).');
        } catch (Throwable $e) {
            $r[] = self::item('lti_jwks', 'کلید عمومی مودل (JWKS)', self::FAIL, $e->getMessage());
        }
        return $r;
    }

    /** @return array{0:bool,1:string} */
    public static function fix(string $id): array {
        global $CFG;
        try {
            switch ($id) {
                case 'create_dirs':
                    $made = [];
                    foreach (self::writableDirs() as $name => $path) {
                        if (!is_dir($path) && @mkdir($path, (int)$CFG->directorypermissions, true)) {
                            $made[] = $name;
                        }
                        if (is_dir($path) && !is_writable($path)) {
                            @chmod($path, (int)$CFG->directorypermissions);
                        }
                    }
                    foreach (self::writableDirs() as $path) {
                        if (!is_dir($path) || !is_writable($path)) {
                            return [false, 'ساخت یا نوشتن در ' . $path . ' ممکن نشد؛ مجوز پوشه را در هاست روی 775 بگذار.'];
                        }
                    }
                    return [true, $made ? 'پوشه‌ها ساخته شد: ' . implode('، ', $made) : 'مجوز پوشه‌ها درست شد.'];

                case 'maintenance_off':
                    Maintenance::disable();
                    return [true, 'حالت تعمیر خاموش شد.'];

                case 'dismiss_rollback':
                    Updater::dismissAutoRollbackNotice();
                    return [true, 'هشدار بازگشت خودکار پنهان شد.'];

                case 'create_tables':
                    $created = Migrator::createMissingTables();
                    return [true, $created ? 'جدول‌ها ساخته شد: ' . implode('، ', $created) : 'جدول ناموجودی نبود.'];

                case 'fix_ids':
                    $notes = [];
                    foreach (Migrator::brokenIdTables() as $table) {
                        $notes[] = $table . ': ' . Migrator::repairAutoIncrement($table);
                    }
                    return [true, $notes ? implode(' | ', $notes) : 'مشکلی پیدا نشد.'];

                case 'run_migrations':
                    Migrator::createMissingTables();
                    $res = Migrator::run();
                    if ($res['error'] !== null) {
                        return [false, 'مهاجرت ناموفق: ' . $res['error']];
                    }
                    Migrator::markCurrent();
                    return [true, $res['applied'] ? 'اجرا شد: ' . implode('، ', $res['applied']) : 'مهاجرت اجرانشده‌ای نبود.'];

                case 'fix_unique':
                    $out = [];
                    foreach ([[$CFG->userstable, 'uniq_users_mdl_id', 'mdl_id'], [$CFG->studentstable, 'uniq_students_user_id', 'user_id']] as [$t, $k, $c]) {
                        $out[] = "{$t}.{$c}: " . Migrator::ensureUniqueKey($t, $k, $c);
                    }
                    $bad = array_filter($out, fn($s) => strpos($s, 'skipped') !== false);
                    return [!$bad, implode(' | ', $out)];

                case 'seed_settings':
                    Setting::flushCache();
                    $created = Setting::seedMissing();
                    return [true, $created ? 'تنظیم‌های پیش‌فرض ثبت شد (' . count($created) . ').' : 'همه‌ی تنظیم‌ها موجود بود.'];
            }
        } catch (Throwable $e) {
            return [false, $e->getMessage()];
        }
        return [false, 'تعمیر ناشناخته است.'];
    }

    /** آخرین خط‌های لاگ خطا (برای نمایش به مدیر). @return string[] */
    public static function logTail(int $lines = 15): array {
        global $CFG;
        $file = rtrim((string)$CFG->logpath, '/\\') . '/php-error.log';
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        $size = filesize($file);
        $fh = fopen($file, 'rb');
        if (!$fh) {
            return [];
        }
        fseek($fh, max(0, $size - 16384));
        $chunk = (string)stream_get_contents($fh);
        fclose($fh);
        $all = array_values(array_filter(explode("\n", str_replace("\r", '', $chunk)), fn($l) => trim($l) !== ''));
        $tail = array_slice($all, -$lines);
        // اسرار را در نمایش مخفی کن
        return array_map(fn($l) => preg_replace('/(wstoken|token|password|pass)=([^&\s]+)/i', '$1=***', $l), $tail);
    }
}
