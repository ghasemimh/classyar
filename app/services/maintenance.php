<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * حالت تعمیر: وقتی روشن است فقط مدیر (و صفحه‌های ورود) کار می‌کنند و بقیه صفحهٔ ۵۰۳ می‌بینند.
 * پرچم در data/tmp/maintenance.json است و حتماً تاریخ انقضا دارد تا اگر آپدیت وسط کار قطع شد سایت برای همیشه بسته نماند.
 * آپدیتر هنگام نصب خودش آن را روشن و خاموش می‌کند؛ مدیر هم می‌تواند دستی روشنش کند.
 */
final class Maintenance {
    /** مسیرهایی که همیشه باز می‌مانند تا مدیر بتواند وارد شود. */
    private const ALWAYS_ALLOWED = ['login', 'login/emergency', 'lti/login', 'lti/launch', 'logout', 'impersonate/stop'];

    public static function file(): string {
        global $CFG;
        return rtrim((string)$CFG->dataroot, '/\\') . '/tmp/maintenance.json';
    }

    /** @return array{since:int,until:int,reason:string,kind:string,by:?int}|null فقط اگر فعال و منقضی‌نشده باشد. */
    public static function status(?int $now = null): ?array {
        $f = self::file();
        if (!is_file($f)) {
            return null;
        }
        $j = json_decode((string)@file_get_contents($f), true);
        if (!is_array($j)) {
            return null;
        }
        $now ??= time();
        $until = (int)($j['until'] ?? 0);
        if ($until <= $now) {
            @unlink($f);
            return null;
        }
        return [
            'since' => (int)($j['since'] ?? 0),
            'until' => $until,
            'reason' => (string)($j['reason'] ?? ''),
            'kind' => (string)($j['kind'] ?? 'manual'),
            'by' => isset($j['by']) ? (int)$j['by'] : null,
        ];
    }

    /** @param int $ttl ثانیه (۶۰ تا ۸۶۴۰۰) */
    public static function enable(string $reason, int $ttl = 900, string $kind = 'manual', ?int $userId = null): bool {
        $f = self::file();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        $now = time();
        $data = ['since' => $now, 'until' => $now + max(60, min(86400, $ttl)), 'reason' => mb_substr($reason, 0, 200), 'kind' => $kind === 'update' ? 'update' : 'manual', 'by' => $userId];
        return @file_put_contents($f, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
    }

    public static function disable(): void {
        @unlink(self::file());
    }

    /** تصمیم خالص: این درخواست در حالت تعمیر اجازه دارد؟ */
    public static function allows(string $path, bool $isAdmin): bool {
        return $isAdmin || in_array(trim($path, '/'), self::ALWAYS_ALLOWED, true);
    }

    /** از روتر صدا زده می‌شود؛ درخواست غیرمجاز را با ۵۰۳ و Retry-After پایان می‌دهد. */
    public static function guard(string $path): void {
        $st = self::status();
        if ($st === null || self::allows($path, Auth::can('settings.manage'))) {
            return;
        }
        header('Retry-After: ' . max(60, $st['until'] - time()));
        Bootstrap::errorPage(503, 'سامانه در حال به‌روزرسانی است', 'سامانه موقتاً برای به‌روزرسانی یا تعمیر بسته است. چند دقیقه بعد دوباره تلاش کنید.', 'maintenance');
    }
}
