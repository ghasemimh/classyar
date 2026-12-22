<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * آزادکردن قفل سشن (3.9.0، فاز ۲).
 *
 * سشن فایلی PHP تا پایان درخواست قفل می‌ماند؛ پس درخواست‌های هم‌زمان یک کاربر (چند AJAX، چند تب) پشت هم صف می‌کشند.
 * اینجا بعد از احراز هویت و پیش از اجرای کنترلر، سشن نوشته و بسته می‌شود (session_write_close)؛ داده‌ی $_SESSION همچنان خواندنی است.
 * هر کدی که بخواهد سشن را «بنویسد» باید SessionLock::ensureWritable() را صدا بزند تا سشن دوباره باز شود
 * (Flash، Csrf، Term این کار را می‌کنند). نوشتن بدون آن بی‌صدا ذخیره نمی‌شود.
 *
 * سشن باز می‌ماند: در مسیرهای ورود/خروج (که شناسهٔ سشن را عوض می‌کنند) و وقتی پیام flash منتظر نمایش است (نمایش آن را پاک می‌کند).
 */
final class SessionLock {

    public const KEEP_OPEN = ['login', 'login/emergency', 'lti/login', 'lti/launch', 'logout', 'users/impersonate', 'impersonate/stop'];
    public const FLASH_KEY = '_flash_message';

    private static bool $released = false;

    /** تصمیم خالص: آیا برای این درخواست سشن آزاد شود؟ */
    public static function shouldRelease(string $path, bool $sessionActive, bool $flashPending, bool $cli = false): bool {
        if ($cli || !$sessionActive || $flashPending) {
            return false;
        }
        $path = trim($path, '/');
        return !in_array($path, self::KEEP_OPEN, true);
    }

    /** پیش از اجرای کنترلر صدا زده می‌شود (index.php). */
    public static function releaseForRequest(string $path): bool {
        $active = session_status() === PHP_SESSION_ACTIVE;
        $flash = $active && !empty($_SESSION[self::FLASH_KEY]);
        if (!self::shouldRelease($path, $active, $flash, PHP_SAPI === 'cli')) {
            return false;
        }
        // توکن CSRF پیش از بستن ساخته می‌شود تا برای ساختنش مجبور به بازکردن دوباره نباشیم.
        if (class_exists('Csrf', false)) {
            Csrf::token();
        }
        return self::release();
    }

    /** سشن را می‌نویسد و می‌بندد؛ $_SESSION در حافظه می‌ماند. */
    public static function release(): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        session_write_close();
        self::$released = true;
        return true;
    }

    public static function isReleased(): bool {
        return self::$released;
    }

    /** آیا داده‌ی سشن در $_SESSION قابل‌خواندن است؟ (فعال یا آزادشده) */
    public static function available(): bool {
        return self::$released || session_status() === PHP_SESSION_ACTIVE;
    }

    /** برای خواندن: اگر سشن نه فعال است نه آزادشده، مثل قبل شروعش می‌کند. */
    public static function ensureReadable(): void {
        if (!self::$released && session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * برای نوشتن: اگر آزاد شده بود دوباره باز می‌کند (داده‌ی تازه‌ی دیسک خوانده می‌شود).
     * @return bool false = نوشتن ممکن نیست (سشن وجود ندارد یا هدرها فرستاده شده‌اند).
     */
    public static function ensureWritable(): bool {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (!self::$released) {
            return false;
        }
        if (headers_sent()) {
            if (class_exists('Logger', false)) {
                Logger::warning('session reopen failed: headers already sent', 'session');
            }
            return false;
        }
        if (!@session_start()) {
            return false;
        }
        self::$released = false;
        return true;
    }

    /** فقط برای تست. */
    public static function reset(): void {
        self::$released = false;
    }
}
