<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * لاگ مرکزی برنامه: data/logs/app.log
 *
 * هر خطای غیرمنتظره با «زمینه» (نام متد) ثبت می‌شود تا هم کاربر پیام تمیز ببیند و هم مدیر بتواند علت را پیدا کند.
 * توکن‌ها و رمزها قبل از نوشتن پنهان می‌شوند. این کلاس هرگز استثنا پرتاب نمی‌کند.
 */
final class Logger {
    private const FILE = 'app.log';
    private const MAX_BYTES = 2097152;   // ۲ مگابایت؛ بعد از آن فایل قدیمی به app.log.1 می‌رود
    private const MAX_LINE = 2000;

    public static function exception(Throwable $e, string $context = ''): void {
        self::write('ERROR', $context, get_class($e) . ': ' . $e->getMessage() . ' @ ' . self::shortPath($e->getFile()) . ':' . $e->getLine());
    }

    public static function error(string $message, string $context = ''): void {
        self::write('ERROR', $context, $message);
    }

    public static function warning(string $message, string $context = ''): void {
        self::write('WARN', $context, $message);
    }

    public static function path(): string {
        return self::dir() . '/' . self::FILE;
    }

    /** مقدارهای حساس (توکن، رمز، کلید) را با *** عوض می‌کند. */
    public static function redact(string $text): string {
        $text = preg_replace('/\b(wstoken|token|access_token|password|passwd|pwd|secret|client_secret|api[_-]?key)(["\']?\s*[=:]\s*["\']?)[^&\s"\',;]+/i', '$1$2***', $text) ?? $text;
        return preg_replace('/\bBearer\s+[A-Za-z0-9._\-]+/i', 'Bearer ***', $text) ?? $text;
    }

    private static function write(string $level, string $context, string $message): void {
        try {
            $dir = self::dir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (!is_dir($dir) || !is_writable($dir)) {
                error_log("[classyar][{$level}] " . ($context !== '' ? $context . ': ' : '') . self::redact($message));
                return;
            }
            $file = $dir . '/' . self::FILE;
            if (is_file($file) && (int)@filesize($file) > self::MAX_BYTES) {
                @rename($file, $file . '.1');
            }
            $message = preg_replace('/\s+/u', ' ', self::redact($message)) ?? $message;
            if (strlen($message) > self::MAX_LINE) {
                $message = substr($message, 0, self::MAX_LINE) . '…';
            }
            $uri = (string)($_SERVER['REQUEST_URI'] ?? 'cli');
            $uri = preg_replace('/[?#].*$/', '', $uri) ?? $uri;   // رشتهٔ query ممکن است توکن داشته باشد
            $line = '[' . date('Y-m-d H:i:s') . "] {$level}" . ($context !== '' ? " {$context}" : '') . " | {$message} | {$uri}\n";
            @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable $ignored) {
            // لاگ نباید خودش مشکل بسازد.
        }
    }

    private static function dir(): string {
        global $CFG;
        if (!empty($CFG->logpath)) {
            return rtrim((string)$CFG->logpath, '/\\');
        }
        if (!empty($CFG->dataroot)) {
            return rtrim((string)$CFG->dataroot, '/\\') . '/logs';
        }
        return dirname(__DIR__, 2) . '/data/logs';
    }

    private static function shortPath(string $path): string {
        $root = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';
        $path = str_replace('\\', '/', $path);
        return strpos($path, $root) === 0 ? substr($path, strlen($root)) : basename($path);
    }
}
