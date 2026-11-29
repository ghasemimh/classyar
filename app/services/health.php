<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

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

        // --- دیتابیس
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

            $admins = (int)(DB::getRow("SELECT COUNT(*) AS c FROM {$CFG->userstable} WHERE role = 'admin' AND suspend = 0")['c'] ?? 0);
            $r[] = $admins > 0
                ? self::item('admin', 'مدیر سامانه', self::OK, $admins . ' مدیر فعال')
                : self::item('admin', 'مدیر سامانه', self::FAIL, 'هیچ مدیر فعالی وجود ندارد.');
        } catch (Throwable $e) {
            $r[] = self::item('db', 'دیتابیس', self::FAIL, $e->getMessage());
        }

        return $r;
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
