<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * کش فایلی مشترک بین همه‌ی کاربران (3.9.0، فاز ۲) در data/tmp/cache.
 * جایگزین ذخیره‌ی فهرست کامل کاربران مودل در «سشن هر کاربر»: آن روش هر سشن را سنگین می‌کرد و با آزادکردن قفل سشن هم سازگار نبود.
 * data/ از وب بسته است (data/.htaccess). نوشتن اتمیک (tmp + rename)؛ هیچ متدی استثنا نمی‌دهد.
 */
final class SharedCache {

    private static function dir(): string {
        global $CFG;
        $d = rtrim((string)($CFG->dataroot ?? sys_get_temp_dir()), '/\\') . '/tmp/cache';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    private static function path(string $key): string {
        return self::dir() . '/' . preg_replace('/[^a-z0-9_]/i', '_', $key) . '.cache';
    }

    /** @return mixed|null null اگر نبود یا از $ttl کهنه‌تر بود */
    public static function get(string $key, int $ttl, ?int $now = null) {
        try {
            $f = self::path($key);
            if (!is_file($f)) {
                return null;
            }
            $raw = @file_get_contents($f);
            $j = $raw === false ? null : json_decode($raw, true);
            if (!is_array($j) || !array_key_exists('v', $j)) {
                return null;
            }
            $age = ($now ?? time()) - (int)($j['t'] ?? 0);
            return ($age >= 0 && $age < $ttl) ? $j['v'] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function put(string $key, $value, ?int $now = null): bool {
        try {
            $f = self::path($key);
            $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, json_encode(['t' => $now ?? time(), 'v' => $value], JSON_UNESCAPED_UNICODE)) === false) {
                return false;
            }
            @chmod($tmp, 0640);
            if (!@rename($tmp, $f)) {
                @unlink($tmp);
                return false;
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function forget(string $key): void {
        $f = self::path($key);
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
