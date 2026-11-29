<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * نصب‌کننده‌ی وبی کلاسیار.
 *
 * فقط وقتی اجرا می‌شود که app/config.php وجود نداشته باشد؛ بعد از نصب خودش را غیرفعال می‌کند
 * (چون config.php ساخته شده و index.php دیگر سراغ نصب‌کننده نمی‌آید).
 *
 * مراحل: ۱) نیازمندی‌ها  ۲) آدرس سایت و دیتابیس  ۳) مودل و LTI  ۴) مدیر اول  ۵) نصب و ساخت config.php
 * همه‌ی تغییرات روی دیتابیس در مرحله‌ی ۵ انجام می‌شود و config.php آخرین کار است؛ پس اگر وسط کار خطایی
 * پیش بیاید، نصب‌کننده دوباره قابل اجراست.
 */
class Installer {
    private const SESSION_NAME = 'classyar_install';
    private const STEPS = [1 => 'نیازمندی‌ها', 2 => 'دیتابیس', 3 => 'مودل', 4 => 'مدیر', 5 => 'نصب'];

    public static function root(): string {
        return realpath(__DIR__ . '/../..') ?: dirname(__DIR__, 2);
    }

    public static function configFile(): string {
        return self::root() . '/app/config.php';
    }

    /* ------------------------------------------------------------------ */
    /*  ورودی                                                              */
    /* ------------------------------------------------------------------ */

    public static function run(): void {
        if (is_file(self::configFile())) {
            http_response_code(404);
            exit('Not found');
        }

        self::startSession();
        $step = (int)($_POST['step'] ?? $_GET['step'] ?? 1);
        $step = max(1, min(5, $step));
        $s = &$_SESSION['inst'];
        $s = is_array($s ?? null) ? $s : [];
        $errors = [];
        $notes = [];
        $result = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!hash_equals((string)($_SESSION['inst_csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) {
                $errors[] = 'نشست منقضی شده است؛ صفحه را دوباره باز کنید.';
                $step = 1;
            } else {
                switch ($step) {
                    case 2: [$step, $errors, $notes] = self::handleDatabase($s); break;
                    case 3: [$step, $errors, $notes] = self::handleMoodle($s); break;
                    case 4: [$step, $errors, $notes] = self::handleAdmin($s); break;
                    case 5: [$step, $errors, $result] = self::handleInstall($s); break;
                }
            }
        }

        // مراحل بعدی بدون تکمیل مراحل قبلی ممکن نیست
        if ($step >= 3 && empty($s['db_ok']))     { $step = 2; }
        if ($step >= 4 && empty($s['moodle_ok'])) { $step = 3; }
        if ($step >= 5 && empty($s['admin_ok']))  { $step = 4; }

        $view = [
            'step' => $step,
            'steps' => self::STEPS,
            'errors' => $errors,
            'notes' => $notes,
            'result' => $result,
            'data' => self::defaults($s),
            'requirements' => $step === 1 ? self::requirements() : [],
            'csrf' => self::csrf(),
            'summary' => $step === 5 ? self::summary($s) : [],
        ];
        self::render($view);
    }

    /* ------------------------------------------------------------------ */
    /*  نیازمندی‌ها                                                         */
    /* ------------------------------------------------------------------ */

    /** @return array<int,array{label:string,ok:bool,fatal:bool,detail:string}> */
    public static function requirements(): array {
        $root = self::root();
        $r = [];
        $r[] = ['label' => 'نسخه‌ی PHP', 'ok' => version_compare(PHP_VERSION, '8.0.0', '>='), 'fatal' => true, 'detail' => PHP_VERSION . ' (حداقل ۸٫۰)'];
        foreach (['curl' => 'curl (ارتباط با مودل)', 'openssl' => 'openssl (ورود LTI)', 'pdo_mysql' => 'pdo_mysql (دیتابیس)', 'mbstring' => 'mbstring', 'json' => 'json'] as $ext => $label) {
            $r[] = ['label' => 'افزونه‌ی ' . $label, 'ok' => extension_loaded($ext), 'fatal' => true, 'detail' => extension_loaded($ext) ? 'نصب است' : 'نصب نیست'];
        }
        $r[] = ['label' => 'افزونه‌ی zip (آپدیت خودکار)', 'ok' => extension_loaded('zip'), 'fatal' => false, 'detail' => extension_loaded('zip') ? 'نصب است' : 'بدون آن آپدیت از داخل برنامه ممکن نیست'];

        foreach (['data' => 'data', 'data/sessions' => 'data/sessions', 'data/tmp' => 'data/tmp', 'data/logs' => 'data/logs', 'data/backups' => 'data/backups'] as $label => $rel) {
            $path = $root . '/' . $rel;
            if (!is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            $ok = is_dir($path) && is_writable($path);
            $r[] = ['label' => 'پوشه‌ی ' . $label, 'ok' => $ok, 'fatal' => true, 'detail' => $ok ? 'قابل نوشتن' : 'قابل نوشتن نیست؛ مجوز را روی 775 بگذارید'];
        }
        $appWritable = is_writable($root . '/app');
        $r[] = ['label' => 'نوشتن فایل تنظیمات (app/)', 'ok' => $appWritable, 'fatal' => false,
                'detail' => $appWritable ? 'قابل نوشتن' : 'قابل نوشتن نیست؛ در پایان فایل config.php را باید دستی بسازید'];
        return $r;
    }

    /* ------------------------------------------------------------------ */
    /*  مرحله‌ی ۲: آدرس و دیتابیس                                           */
    /* ------------------------------------------------------------------ */

    private static function handleDatabase(array &$s): array {
        $errors = [];
        $in = [
            'wwwroot' => rtrim(trim((string)($_POST['wwwroot'] ?? '')), '/'),
            'dbhost'  => trim((string)($_POST['dbhost'] ?? '')),
            'dbport'  => (int)($_POST['dbport'] ?? 3306),
            'dbname'  => trim((string)($_POST['dbname'] ?? '')),
            'dbuser'  => trim((string)($_POST['dbuser'] ?? '')),
            'dbpass'  => (string)($_POST['dbpass'] ?? ''),
        ];
        $s = array_merge($s, $in, ['db_ok' => false]);

        if (!preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?(/[A-Za-z0-9._~\-/]*)?$#', $in['wwwroot'])) {
            $errors[] = 'آدرس سایت معتبر نیست؛ مثل https://classyar.example.ir یا https://example.ir/classyar';
        }
        if ($in['dbhost'] === '' || !preg_match('/^[A-Za-z0-9.\-_:]+$/', $in['dbhost'])) {
            $errors[] = 'میزبان دیتابیس معتبر نیست (معمولاً localhost).';
        }
        if ($in['dbport'] < 1 || $in['dbport'] > 65535) {
            $errors[] = 'پورت دیتابیس معتبر نیست (معمولاً 3306).';
        }
        if ($in['dbname'] === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $in['dbname'])) {
            $errors[] = 'نام دیتابیس معتبر نیست.';
        }
        if ($in['dbuser'] === '') {
            $errors[] = 'نام کاربری دیتابیس وارد نشده است.';
        }
        if ($errors) {
            return [2, $errors, []];
        }

        [$ok, $msg, $tables] = self::testDb($in);
        if (!$ok) {
            return [2, [$msg], []];
        }
        $s['db_ok'] = true;
        $notes = ['اتصال به دیتابیس برقرار است.'];
        if ($tables > 0) {
            $notes[] = "این دیتابیس از قبل {$tables} جدول دارد. جدول‌های موجود دست‌نخورده می‌مانند و فقط جدول‌های ناموجود ساخته می‌شوند.";
        }
        return [3, [], $notes];
    }

    /** @return array{0:bool,1:string,2:int} [موفق، پیام، تعداد جدول‌های موجود] */
    public static function testDb(array $v): array {
        try {
            $pdo = new PDO(
                "mysql:host={$v['dbhost']};port={$v['dbport']};dbname={$v['dbname']};charset=utf8mb4",
                $v['dbuser'], $v['dbpass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 6]
            );
            $count = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn();
            return [true, 'ok', $count];
        } catch (PDOException $e) {
            $code = (int)($e->errorInfo[1] ?? 0);
            $msg = match ($code) {
                1049 => 'این دیتابیس وجود ندارد. ابتدا آن را در cPanel یا phpMyAdmin بسازید (با کدگذاری utf8mb4_unicode_ci).',
                1045 => 'نام کاربری یا رمز دیتابیس اشتباه است، یا این کاربر به این دیتابیس دسترسی ندارد.',
                2002, 2003, 2006 => 'اتصال به سرور دیتابیس برقرار نشد؛ میزبان و پورت را بررسی کنید.',
                default => 'اتصال به دیتابیس ناموفق بود: ' . $e->getMessage(),
            };
            return [false, $msg, 0];
        }
    }

    /* ------------------------------------------------------------------ */
    /*  مرحله‌ی ۳: مودل و LTI                                               */
    /* ------------------------------------------------------------------ */

    private static function handleMoodle(array &$s): array {
        $errors = [];
        $notes = [];
        $in = [
            'mdl_url'   => rtrim(trim((string)($_POST['mdl_url'] ?? '')), '/'),
            'mdl_token' => trim((string)($_POST['mdl_token'] ?? '')),
            'mdl_ssl'   => !empty($_POST['mdl_ssl']),
            'mdl_skip'  => !empty($_POST['mdl_skip']),
            'lti_client'     => trim((string)($_POST['lti_client'] ?? '')),
            'lti_deployment' => trim((string)($_POST['lti_deployment'] ?? '')),
        ];
        $s = array_merge($s, $in, ['moodle_ok' => false]);

        if (!preg_match('#^https?://#i', $in['mdl_url'])) {
            return [3, ['آدرس مودل باید با http:// یا https:// شروع شود.'], []];
        }

        if ($in['mdl_skip']) {
            $s['moodle_ok'] = true;
            $s['moodle_verified'] = false;
            return [4, [], ['اتصال به مودل تست نشد؛ بعداً در «تنظیمات ← اتصال‌ها» می‌توانید تست کنید.']];
        }

        $c = self::checkMoodle($s);
        if (!$c['ok']) {
            return [3, [$c['message'], 'اگر مطمئن هستید و فقط الان نمی‌توانید تست کنید، گزینه‌ی «بدون تست ادامه بده» را بزنید.'], []];
        }
        $s['moodle_ok'] = true;
        $s['moodle_verified'] = true;
        $s['moodle_site'] = $c['sitename'];
        $notes[] = 'اتصال به مودل برقرار است' . ($c['sitename'] !== '' ? " (سایت: {$c['sitename']})" : '') . '.';
        if ($c['missing']) {
            $notes[] = 'این توابع وب‌سرویس برای توکن فعال نیستند (در مودل: Site administration ← Server ← Web services ← External services): ' . implode('، ', $c['missing']);
        }
        return [4, [], $notes];
    }

    /** از $s اتصال مودل را می‌سازد و تست می‌کند. */
    private static function checkMoodle(array $s): array {
        self::boot($s);
        global $MDL;
        $ssl = (object)['verify_ssl' => !empty($s['mdl_ssl']), 'ca_bundle' => ''];
        return Moodle::checkConnection((string)$s['mdl_url'], (string)$s['mdl_token'], $ssl);
    }

    /* ------------------------------------------------------------------ */
    /*  مرحله‌ی ۴: مدیر اول                                                 */
    /* ------------------------------------------------------------------ */

    private static function handleAdmin(array &$s): array {
        $username = trim((string)($_POST['admin_username'] ?? ''));
        $idInput = trim((string)($_POST['admin_mdl_id'] ?? ''));
        $s['admin_username'] = $username;
        $s['admin_mdl_id_input'] = $idInput;
        $s['admin_ok'] = false;

        if ($idInput !== '') {
            if (!preg_match('/^\d{1,9}$/', $idInput) || (int)$idInput < 2) {
                return [4, ['شناسه‌ی کاربر مودل باید عدد باشد و ۱ مهمان است؛ مدیر معمولاً ۲ است.'], []];
            }
            $s['admin_mdl_id'] = (int)$idInput;
            $s['admin_name'] = '';
        } elseif ($username !== '') {
            if (empty($s['moodle_verified'])) {
                return [4, ['اتصال مودل تست نشده است؛ به‌جای نام کاربری، «شناسه‌ی کاربر در مودل» را وارد کنید.'], []];
            }
            self::boot($s);
            try {
                $data = Moodle::request((string)$s['mdl_url'], (string)$s['mdl_token'], 'core_user_get_users',
                    ['criteria' => [['key' => 'username', 'value' => mb_strtolower($username, 'UTF-8')]]],
                    (object)['verify_ssl' => !empty($s['mdl_ssl']), 'ca_bundle' => '']);
            } catch (Exception $e) {
                return [4, ['جست‌وجوی کاربر در مودل ناموفق بود: ' . $e->getMessage()], []];
            }
            $user = $data['users'][0] ?? null;
            if (!$user || empty($user['id'])) {
                return [4, ['کاربری با این نام کاربری در مودل پیدا نشد.'], []];
            }
            $s['admin_mdl_id'] = (int)$user['id'];
            $s['admin_name'] = trim((string)($user['fullname'] ?? ''));
        } else {
            return [4, ['نام کاربری مدیر در مودل یا شناسه‌ی او را وارد کنید.'], []];
        }

        $s['admin_ok'] = true;
        return [5, [], []];
    }

    /* ------------------------------------------------------------------ */
    /*  مرحله‌ی ۵: نصب                                                     */
    /* ------------------------------------------------------------------ */

    /** @return array{0:int,1:string[],2:?array} */
    private static function handleInstall(array &$s): array {
        $log = [];
        try {
            self::boot($s);
            global $CFG;

            $created = Migrator::createMissingTables();
            $log[] = $created ? 'جدول‌های ساخته‌شده: ' . implode('، ', $created) : 'همه‌ی جدول‌ها از قبل وجود داشت.';

            $res = Migrator::run();
            if ($res['error'] !== null) {
                return [5, ['مهاجرت دیتابیس ناموفق بود: ' . $res['error']], null];
            }
            $log[] = $res['applied'] ? 'مهاجرت‌ها: ' . implode('، ', $res['applied']) : 'مهاجرتی برای اجرا نبود.';

            $site = trim((string)($_POST['site_name'] ?? ''));
            if ($site !== '' && mb_strlen($site, 'UTF-8') <= 60) {
                Setting::set('Site Name', $site);
                Setting::set('Site Title', $site);
            }

            $mdlId = (int)$s['admin_mdl_id'];
            $row = DB::getRow("SELECT `id` FROM {$CFG->userstable} WHERE `mdl_id` = :m LIMIT 1", [':m' => $mdlId]);
            if ($row) {
                DB::query("UPDATE {$CFG->userstable} SET `role` = 'admin', `suspend` = 0 WHERE `id` = :id", [':id' => (int)$row['id']]);
                $adminId = (int)$row['id'];
            } else {
                $adminId = (int)DB::insert($CFG->userstable, ['mdl_id' => $mdlId, 'role' => 'admin', 'suspend' => 0]);
            }
            if ($adminId <= 0) {
                return [5, ['ساخت مدیر ناموفق بود (شناسه‌ی نامعتبر). ستون id جدول users را بررسی کنید.'], null];
            }
            $log[] = 'مدیر ساخته شد (کاربر مودل شماره‌ی ' . $mdlId . ').';

            Migrator::markCurrent();
        } catch (Throwable $e) {
            error_log('[installer] ' . $e->getMessage());
            return [5, ['نصب ناموفق بود: ' . $e->getMessage()], null];
        }

        // آخرین کار: فایل تنظیمات
        $config = self::renderConfig($s);
        $written = self::writeConfig($config);

        $result = ['log' => $log, 'config_written' => $written, 'config' => $written ? '' : $config, 'summary' => self::summary($s)];
        if ($written) {
            self::endSession();
        }
        return [5, [], $result];
    }

    /** برای نمایش در پایان: مقدارهایی که باید در مودل وارد شوند. */
    private static function summary(array $s): array {
        $root = rtrim((string)($s['wwwroot'] ?? ''), '/');
        $key = self::root() . '/lti-public-key.pem';
        return [
            'tool_url' => $root . '/',
            'login_url' => $root . '/lti/login',
            'launch_url' => $root . '/lti/launch',
            'public_key' => is_file($key) ? trim((string)file_get_contents($key)) : '',
            'admin' => (string)($s['admin_name'] ?? '') !== '' ? $s['admin_name'] : ('کاربر مودل ' . (int)($s['admin_mdl_id'] ?? 0)),
            'lti_ready' => trim((string)($s['lti_client'] ?? '')) !== '' && trim((string)($s['lti_deployment'] ?? '')) !== '',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  config.php                                                         */
    /* ------------------------------------------------------------------ */

    public static function renderConfig(array $s): string {
        $q = fn($v) => var_export((string)$v, true);
        $lines = [
            '<?php',
            "defined('CLASSYAR_APP') || die('Error: 404. page not found');",
            '',
            '/**',
            ' * تنظیمات مخصوص این نصب — ساخته‌شده توسط نصب‌کننده در ' . date('Y-m-d H:i'),
            ' * ثابت‌ها و پیش‌فرض‌ها: app/defaults.php  |  تنظیمات قابل ویرایش توسط مدیر: «تنظیمات» در خود برنامه',
            ' * آپدیتر به این فایل دست نمی‌زند. محرمانه است؛ آن را در گیت قرار ندهید.',
            ' */',
            '',
            '$CFG = new stdClass();',
            '$MDL = new stdClass();',
            '$LTI = new stdClass();',
            '',
            '// دیتابیس',
            '$CFG->dbhost = ' . $q($s['dbhost']) . ';',
            '$CFG->dbport = ' . (int)$s['dbport'] . ';',
            '$CFG->dbname = ' . $q($s['dbname']) . ';',
            '$CFG->dbuser = ' . $q($s['dbuser']) . ';',
            '$CFG->dbpass = ' . $q($s['dbpass']) . ';',
            '',
            '// آدرس کلاسیار (بدون / آخر)',
            '$CFG->wwwroot = ' . $q(rtrim((string)$s['wwwroot'], '/')) . ';',
            '// $CFG->sessionname = \'classyar\';   // اگر چند نصب روی یک دامنه دارید، برای هرکدام متفاوت بگذارید',
            '// $CFG->debug = false;               // true فقط هنگام توسعه',
            '',
            '// مودل (وب‌سرویس)',
            '$MDL->wwwroot = ' . $q(rtrim((string)$s['mdl_url'], '/')) . ';',
            '$MDL->token   = ' . $q($s['mdl_token']) . ';',
            empty($s['mdl_ssl']) ? '$MDL->verify_ssl = false;   // ⚠️ بررسی گواهی SSL خاموش است؛ بهتر است ca_bundle تنظیم شود' : '// $MDL->verify_ssl = true;',
            "// \$MDL->ca_bundle  = '';   // مثلاً C:/xampp/php/extras/ssl/cacert.pem",
            '',
            '// ورود با LTI 1.3 (از مودل: Manage tools ← View configuration details)',
            '$LTI->client_id     = ' . $q($s['lti_client'] ?? '') . ';',
            '$LTI->deployment_id = ' . $q($s['lti_deployment'] ?? '') . ';',
            '// $LTI->autocreate_students = false;   // true = هر کاربر ناشناسِ مودل خودکار دانش‌آموز شود',
            '',
        ];
        return implode("\n", $lines);
    }

    private static function writeConfig(string $content): bool {
        $file = self::configFile();
        $tmp = $file . '.tmp' . bin2hex(random_bytes(3));
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            @unlink($tmp);
            return false;
        }
        @chmod($tmp, 0640);
        if (!is_readable($tmp)) {      // وب‌سرور با کاربر دیگری اجرا می‌شود
            @chmod($tmp, 0644);
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /* ------------------------------------------------------------------ */
    /*  محیط موقت برای استفاده از کلاس‌های برنامه                             */
    /* ------------------------------------------------------------------ */

    private static function boot(array $s): void {
        static $booted = false;
        if ($booted) {
            return;
        }
        $booted = true;
        global $CFG, $MDL, $MSG, $LTI;
        $CFG = new stdClass();
        $MDL = new stdClass();
        $LTI = new stdClass();
        $CFG->wwwroot = (string)($s['wwwroot'] ?? 'http://localhost');
        $CFG->dbhost = (string)($s['dbhost'] ?? 'localhost');
        $CFG->dbport = (int)($s['dbport'] ?? 3306);
        $CFG->dbname = (string)($s['dbname'] ?? '');
        $CFG->dbuser = (string)($s['dbuser'] ?? '');
        $CFG->dbpass = (string)($s['dbpass'] ?? '');
        $MDL->wwwroot = (string)($s['mdl_url'] ?? '');
        $MDL->token = (string)($s['mdl_token'] ?? '');
        $MDL->verify_ssl = !empty($s['mdl_ssl']);

        $app = self::root() . '/app';
        require_once $app . '/defaults.php';
        require_once $app . '/models/db.php';
        require_once $app . '/services/migrator.php';
        require_once $app . '/models/setting.php';
        require_once $app . '/services/moodleAPI.php';
    }

    /* ------------------------------------------------------------------ */
    /*  نشست و CSRF                                                        */
    /* ------------------------------------------------------------------ */

    private static function startSession(): void {
        $dir = self::root() . '/data/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        session_name(self::SESSION_NAME);
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }

    private static function endSession(): void {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private static function csrf(): string {
        if (empty($_SESSION['inst_csrf'])) {
            $_SESSION['inst_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['inst_csrf'];
    }

    /* ------------------------------------------------------------------ */
    /*  نمایش                                                              */
    /* ------------------------------------------------------------------ */

    private static function defaults(array $s): array {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $path = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
        return array_merge([
            'wwwroot' => ($https ? 'https' : 'http') . '://' . $host . $path,
            'dbhost' => 'localhost', 'dbport' => 3306, 'dbname' => '', 'dbuser' => '', 'dbpass' => '',
            'mdl_url' => '', 'mdl_token' => '', 'mdl_ssl' => true, 'lti_client' => '', 'lti_deployment' => '',
            'admin_username' => '', 'admin_mdl_id_input' => '',
        ], $s);
    }

    private static function render(array $v): void {
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        extract($v);
        include __DIR__ . '/view.php';
    }
}
