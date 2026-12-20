<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * راه‌اندازی برنامه: مدیریت خطا و لاگ، آماده‌سازی دیتابیس و تنظیمات.
 */
require_once __DIR__ . '/logger.php';

class Bootstrap {

    /** خطاها فقط در لاگ؛ نمایش روی صفحه فقط وقتی $CFG->debug روشن باشد. */
    public static function errors(): void {
        global $CFG;
        $debug = !empty($CFG->debug);

        $logDir = (string)$CFG->logpath;
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        if (is_dir($logDir) && is_writable($logDir)) {
            ini_set('error_log', $logDir . '/php-error.log');
        }
        error_reporting(E_ALL);

        set_exception_handler(function (Throwable $e) {
            $debug = !empty($GLOBALS['CFG']->debug);   // مقدار نهایی (DB یا config.php)، نه مقدار لحظهٔ راه‌اندازی
            Logger::exception($e, 'uncaught');
            if ($e instanceof Error) {   // TypeError، کلاس/تابع ناموجود، … = احتمالاً کد خراب؛ در دورهٔ آزمایشیِ آپدیت شمرده می‌شود
                self::notifyUpdater($e->getMessage());
            }
            if ($e instanceof MoodleUnavailableException) {
                self::errorPage(503, 'ارتباط با مودل برقرار نشد', 'سامانه نتوانست با مودل ارتباط بگیرد. چند دقیقه بعد دوباره تلاش کنید؛ اگر ادامه داشت به مدیر سامانه خبر بدهید.', $debug ? Logger::redact($e->getMessage()) : 'moodle_unavailable');
            }
            self::errorPage(500, 'خطای داخلی', 'مشکلی در سامانه پیش آمد. اگر تکرار شد، به مدیر سامانه خبر بدهید.', $debug ? Logger::redact($e->getMessage()) : 'internal_error');
        });

        // خطای بحرانی PHP (حافظه، خطای کامپایل، …) استثنا نیست و هندلر بالا آن را نمی‌گیرد؛
        // بدون این بخش کاربر صفحهٔ سفید می‌دیده است.
        register_shutdown_function(function () {
            $debug = !empty($GLOBALS['CFG']->debug);
            $err = error_get_last();
            $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
            if (!$err || !in_array($err['type'], $fatal, true)) {
                return;
            }
            Logger::error('fatal: ' . $err['message'] . ' @ ' . basename((string)$err['file']) . ':' . $err['line'], 'shutdown');
            self::notifyUpdater((string)$err['message']);
            if (!headers_sent()) {
                self::errorPage(500, 'خطای داخلی', 'مشکلی در سامانه پیش آمد. اگر تکرار شد، به مدیر سامانه خبر بدهید.', $debug ? Logger::redact((string)$err['message']) : 'internal_error');
            }
        });
    }

    /** خطای بحرانی در «دورهٔ آزمایشیِ» بعد از آپدیت: آپدیتر در صورت تکرار، فایل‌ها را خودکار برمی‌گرداند. هرگز استثنا نمی‌دهد. */
    private static function notifyUpdater(string $message): void {
        try {
            $dir = (string)($GLOBALS['CFG']->dataroot ?? '');
            if ($dir === '' || !is_file(rtrim($dir, '/\\') . '/tmp/updater/probation.json')) {
                return;
            }
            require_once __DIR__ . '/updater.php';
            Updater::reportFatal($message);
        } catch (Throwable $ignored) {
            // خودِ بازگشت خودکار نباید خطای تازه بسازد.
        }
    }

    /**
     * مهاجرت خودکار و اعمال تنظیمات دیتابیس روی $CFG.
     * شکست مهاجرت سایت را از کار نمی‌اندازد (در «تنظیمات ← سلامت سامانه» به مدیر نشان داده می‌شود)؛
     * فقط اگر خود دیتابیس در دسترس نباشد صفحه‌ی «در حال آماده‌سازی» نمایش داده می‌شود.
     */
    public static function database(): void {
        try {
            Migrator::ensureCurrent();
        } catch (Throwable $e) {
            Logger::exception($e, 'migrate');
        }

        try {
            Setting::applyToConfig();
            self::refreshDebug();
        } catch (Throwable $e) {
            Logger::exception($e, 'bootstrap.database');
            self::errorPage(
                503,
                'سامانه در دسترس نیست',
                'اتصال به پایگاه داده برقرار نشد. لطفاً چند دقیقه بعد دوباره تلاش کنید؛ اگر ادامه داشت به مدیر سامانه خبر بدهید.',
                !empty($GLOBALS['CFG']->debug) ? Logger::redact($e->getMessage()) : 'database_unavailable'
            );
        }

        // پشتیبان روزانهٔ خودکار؛ شکستش هرگز نباید سایت را از کار بیندازد.
        try {
            require_once __DIR__ . '/backup.php';
            Backup::scheduleLazy();
        } catch (Throwable $e) {
            Logger::exception($e, 'bootstrap.backup');
        }

        // همگام‌سازی پس‌زمینه‌ی کاربران با مودل؛ بعد از ارسال پاسخ اجرا می‌شود و شکستش سایت را نمی‌اندازد.
        try {
            require_once __DIR__ . '/userSync.php';
            UserSync::scheduleLazy();
        } catch (Throwable $e) {
            Logger::exception($e, 'bootstrap.usersync');
        }
    }

    /** بعد از خواندن تنظیمات از دیتابیس، نمایش خطا را با مقدار نهایی debug هماهنگ می‌کند. */
    public static function refreshDebug(): void {
        $debug = !empty($GLOBALS['CFG']->debug);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
    }

    /** سازگاری با نام قدیمی. */
    public static function fatalPage(int $status, string $title, string $text, string $code = ''): void {
        self::errorPage($status, $title, $text, $code);
    }

    /**
     * صفحهٔ خطای مستقل (بدون وابستگی به دیتابیس/هدر) برای هر خطای بحرانی؛ برای درخواست‌های AJAX پاسخ JSON می‌دهد.
     * همهٔ مسیرهای خطا (کنترلر، روتر، هندلرها) از همین‌جا رد می‌شوند تا ظاهر و رفتارشان یکی باشد.
     */
    public static function errorPage(int $status, string $title, string $text, string $code = ''): void {
        global $CFG, $LTI;
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($status);
        if (str_contains($accept, 'application/json')
            || str_contains(strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')), 'xmlhttprequest')) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => $text, 'code' => $code], JSON_UNESCAPED_UNICODE);
            exit();
        }
        header('Content-Type: text/html; charset=UTF-8');
        $moodleUrl = '';
        $homeUrl = (string)($CFG->wwwroot ?? '');
        foreach (['core/ui.php', 'services/theme.php'] as $__f) { require_once __DIR__ . '/../' . $__f; }
        include __DIR__ . '/../views/auth/message.php';
        exit();
    }
}
