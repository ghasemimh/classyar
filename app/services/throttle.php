<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * محدودیت تلاش ناموفق ورود (جلوگیری از حدس‌زدن رمز).
 * شمارنده‌ها در فایل‌های کوچک زیر data/tmp/throttle نگه داشته می‌شوند (نیازی به جدول دیتابیس نیست).
 *
 * سه شمارنده:  (نام‌کاربری + IP) · IP · نام‌کاربری (از هر IP)
 * IP فقط از REMOTE_ADDR خوانده می‌شود؛ هدرهای X-Forwarded-For قابل جعل‌اند.
 */
class LoginThrottle {
    public const WINDOW = 900;          // ثانیه (۱۵ دقیقه)
    private const LIMIT_PAIR = 5;       // همین کاربر از همین IP
    private const LIMIT_IP = 30;        // همه‌ی کاربرها از یک IP
    private const LIMIT_USER = 40;      // همین کاربر از هر IP (حمله‌ی توزیع‌شده)

    private static function dir(): string {
        global $CFG;
        $d = rtrim((string)($CFG->dataroot ?? sys_get_temp_dir()), '/\\') . '/tmp/throttle';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function ip(): string {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /** @return array<string,array{0:string,1:int}> نام شمارنده => [کلید، سقف] */
    private static function counters(string $username, string $ip): array {
        $u = strtolower($username);
        return [
            'pair' => ['pair-' . sha1($u . '|' . $ip), self::LIMIT_PAIR],
            'ip'   => ['ip-' . sha1($ip), self::LIMIT_IP],
            'user' => ['user-' . sha1($u), self::LIMIT_USER],
        ];
    }

    private static function read(string $key, int $now): array {
        $file = self::dir() . '/' . $key . '.json';
        $d = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        if (!is_array($d) || $now - (int)($d['t'] ?? 0) >= self::WINDOW) {
            return ['t' => $now, 'n' => 0];
        }
        return ['t' => (int)$d['t'], 'n' => (int)($d['n'] ?? 0)];
    }

    /** @return int 0 = مجاز؛ در غیر این صورت ثانیه‌های باقی‌مانده تا آزادشدن */
    public static function blockedFor(string $username, ?string $ip = null, ?int $now = null): int {
        $ip ??= self::ip();
        $now ??= time();
        $wait = 0;
        foreach (self::counters($username, $ip) as [$key, $limit]) {
            $d = self::read($key, $now);
            if ($d['n'] >= $limit) {
                $wait = max($wait, self::WINDOW - ($now - $d['t']));
            }
        }
        return $wait;
    }

    public static function fail(string $username, ?string $ip = null, ?int $now = null): void {
        $ip ??= self::ip();
        $now ??= time();
        foreach (self::counters($username, $ip) as [$key]) {
            $file = self::dir() . '/' . $key . '.json';
            $fh = @fopen($file, 'c+');
            if (!$fh) {
                continue;
            }
            if (flock($fh, LOCK_EX)) {
                $raw = stream_get_contents($fh);
                $d = json_decode((string)$raw, true);
                if (!is_array($d) || $now - (int)($d['t'] ?? 0) >= self::WINDOW) {
                    $d = ['t' => $now, 'n' => 0];
                }
                $d['n'] = (int)$d['n'] + 1;
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, json_encode($d));
                fflush($fh);
                flock($fh, LOCK_UN);
            }
            fclose($fh);
        }
    }

    /** بعد از ورود موفق، شمارنده‌ی همین کاربر+IP صفر می‌شود. */
    public static function clear(string $username, ?string $ip = null): void {
        $ip ??= self::ip();
        @unlink(self::dir() . '/' . self::counters($username, $ip)['pair'][0] . '.json');
    }

    /** فایل‌های منقضی را پاک می‌کند (گاهی صدا زده شود). */
    public static function purge(?int $now = null): void {
        $now ??= time();
        foreach (glob(self::dir() . '/*.json') ?: [] as $f) {
            if ($now - (int)@filemtime($f) > self::WINDOW * 2) {
                @unlink($f);
            }
        }
    }
}
