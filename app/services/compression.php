<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * فشرده‌سازی gzip پاسخ‌های HTML/JSON (3.9.0، فاز ۲) با ob_gzhandler.
 * فقط وقتی فعال می‌شود که: zlib هست، مرورگر gzip می‌پذیرد، zlib.output_compression خودِ PHP روشن نیست و در config.php
 * `$CFG->compress = false` نگذاشته‌اند. دانلودها (پشتیبان، لوگو) همهٔ بافرها را برمی‌دارند (ob_end_clean) و فشرده نمی‌شوند.
 * فایل‌های ایستا (css/js/font) را وب‌سرور فشرده می‌کند: .htaccess.
 */
final class Compression {

    private static bool $started = false;

    /** تصمیم خالص. */
    public static function shouldStart(string $acceptEncoding, bool $cli, bool $zlibLoaded, bool $iniCompression, bool $enabled = true): bool {
        if (!$enabled || $cli || !$zlibLoaded || $iniCompression) {
            return false;
        }
        foreach (explode(',', $acceptEncoding) as $part) {
            $bits = array_map('trim', explode(';', strtolower($part)));
            if (!in_array($bits[0], ['gzip', 'x-gzip'], true)) {
                continue;
            }
            $q = 1.0;
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^q=([0-9.]+)$/', $param, $m)) {
                    $q = (float)$m[1];
                }
            }
            return $q > 0;
        }
        return false;
    }

    public static function start(?bool $enabled = null): bool {
        global $CFG;
        if (self::$started) {
            return false;
        }
        $enabled ??= !isset($CFG->compress) || (bool)$CFG->compress;
        $ini = filter_var((string)ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN) || (int)ini_get('zlib.output_compression') > 0;
        if (!self::shouldStart((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), PHP_SAPI === 'cli', function_exists('ob_gzhandler'), $ini, $enabled)) {
            return false;
        }
        self::$started = ob_start('ob_gzhandler');
        return self::$started;
    }

    public static function active(): bool {
        return self::$started;
    }
}
