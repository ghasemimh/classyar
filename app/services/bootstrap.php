<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * راه‌اندازی برنامه: مدیریت خطا و لاگ، آماده‌سازی دیتابیس و تنظیمات.
 */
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

        set_exception_handler(function (Throwable $e) use ($debug) {
            error_log('[uncaught] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            self::fatalPage(500, 'خطای داخلی', 'مشکلی در سامانه پیش آمد. اگر تکرار شد، به مدیر سامانه خبر بدهید.', $debug ? $e->getMessage() : 'internal_error');
        });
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
            error_log('[migrate] ' . $e->getMessage());
        }

        try {
            Setting::applyToConfig();
        } catch (Throwable $e) {
            error_log('[bootstrap] database unavailable: ' . $e->getMessage());
            self::fatalPage(
                503,
                'سامانه در دسترس نیست',
                'اتصال به پایگاه داده برقرار نشد. لطفاً چند دقیقه بعد دوباره تلاش کنید؛ اگر ادامه داشت به مدیر سامانه خبر بدهید.',
                !empty($GLOBALS['CFG']->debug) ? $e->getMessage() : 'database_unavailable'
            );
        }
    }

    public static function fatalPage(int $status, string $title, string $text, string $code = ''): void {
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
        include __DIR__ . '/../views/auth/message.php';
        exit();
    }
}
