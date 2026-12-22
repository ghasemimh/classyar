<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/userCache.php';
require_once __DIR__ . '/sessionLock.php';
require_once __DIR__ . '/moodleAPI.php';

/**
 * همگام‌سازی پس‌زمینه‌ی مشخصات کاربران با مودل (3.9.0، فاز ۲).
 *
 * هر اجرا به‌ترتیب قدیمی‌ترین کش (و کاربران بدون کش) را دسته‌ای (پیش‌فرض ۵۰ نفر) از مودل می‌گیرد و در user_profiles می‌نویسد.
 * هیچ صفحه‌ای منتظرش نمی‌ماند:
 *  - «تنبل»: درخواست عادی فقط یک فایل حالت کوچک را می‌خواند؛ اگر سررسید بود، کار «بعد از ارسال پاسخ» (fastcgi_finish_request)
 *    انجام می‌شود. روی سرورهایی که این تابع را ندارند (mod_php) اجرای تنبل غیرفعال است و باید cron بگذارید (tools/user-sync-cron.php)،
 *    چون وگرنه کاربر منتظر مودل می‌ماند.
 *  - هم‌زمانی با flock قفل می‌شود؛ شکست مودل کش قبلی را خراب نمی‌کند و فاصلهٔ تلاش بعدی بیشتر می‌شود.
 *  - پاسخ کاملاً خالی مودل «حذف همه» تعبیر نمی‌شود؛ فقط کاربرانی که در پاسخِ غیرخالی نیامده‌اند «missing» می‌شوند.
 */
final class UserSync {

    public const REFRESH_AFTER = 86400;      // کش قدیمی‌تر از یک روز دوباره گرفته می‌شود
    public const RETRY_AFTER_FAIL = 1800;    // بعد از شکست، ۳۰ دقیقه صبر
    public const TIME_BUDGET = 20;           // حداکثر ثانیه‌ی یک اجرا (چند دسته پشت هم)

    /* ------------------------------ تنظیم‌ها ------------------------------ */

    /** @return array{enabled:bool,interval:int,batch:int} interval دقیقه */
    public static function settings(): array {
        try {
            return [
                'enabled'  => (int)Setting::get('User Sync Enabled') === 1,
                'interval' => max(5, min(1440, (int)Setting::get('User Sync Interval'))),
                'batch'    => max(10, min(100, (int)Setting::get('User Sync Batch'))),
            ];
        } catch (Throwable $e) {
            return ['enabled' => false, 'interval' => 15, 'batch' => 50];
        }
    }

    public static function moodleConfigured(): bool {
        global $MDL;
        return trim((string)($MDL->wwwroot ?? '')) !== '' && trim((string)($MDL->token ?? '')) !== '';
    }

    /** آیا این سرور می‌تواند کار را بعد از بستن اتصال انجام دهد؟ */
    public static function canRunAfterResponse(): bool {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /* ------------------------------ حالت ------------------------------ */

    private static function dir(): string {
        global $CFG;
        $d = rtrim((string)($CFG->dataroot ?? sys_get_temp_dir()), '/\\') . '/tmp';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function state(): array {
        $f = self::dir() . '/user_sync.json';
        $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        return is_array($j) ? $j : [];
    }

    public static function saveState(array $patch): void {
        $st = array_merge(self::state(), $patch);
        @file_put_contents(self::dir() . '/user_sync.json', json_encode($st, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /* ------------------------------ انتخاب و اجرا ------------------------------ */

    /**
     * کاربرانی که کش‌شان نیست یا کهنه است، قدیمی‌ترین اول. @return array<int,array{id:int,mdl_id:int}>
     */
    public static function pending(int $limit, ?int $now = null): array {
        global $CFG;
        $cut = ($now ?? time()) - self::REFRESH_AFTER;
        $limit = max(1, min(100, $limit));
        $rows = DB::getAll(
            "SELECT u.id, u.mdl_id FROM {$CFG->userstable} u
             LEFT JOIN " . UserCache::table() . " p ON p.user_id = u.id
             WHERE u.mdl_id > 0 AND (p.user_id IS NULL OR p.synced_at < :cut)
             ORDER BY COALESCE(p.synced_at, 0) ASC, u.id ASC LIMIT {$limit}",
            [':cut' => $cut]
        );
        return array_map(fn($r) => ['id' => (int)$r['id'], 'mdl_id' => (int)$r['mdl_id']], $rows);
    }

    public static function pendingCount(?int $now = null): int {
        global $CFG;
        try {
            $row = DB::getRow(
                "SELECT COUNT(*) AS c FROM {$CFG->userstable} u LEFT JOIN " . UserCache::table() . " p ON p.user_id = u.id
                 WHERE u.mdl_id > 0 AND (p.user_id IS NULL OR p.synced_at < :cut)",
                [':cut' => ($now ?? time()) - self::REFRESH_AFTER]
            );
            return (int)($row['c'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * یک دسته. کاربران ناموجود در پاسخ «missing» می‌شوند، مگر پاسخ کاملاً خالی باشد (خطا حساب می‌شود).
     * @return array{ok:bool,fetched:int,updated:int,missing:int,message:string}
     */
    public static function runBatch(int $batch, ?callable $fetch = null, ?int $now = null): array {
        $fetch ??= static fn(array $ids): array => Moodle::getUsersByIds($ids);
        $rows = self::pending($batch, $now);
        if (!$rows) {
            return ['ok' => true, 'fetched' => 0, 'updated' => 0, 'missing' => 0, 'message' => 'نیازی به همگام‌سازی نیست.'];
        }
        try {
            $remote = $fetch(array_column($rows, 'mdl_id'));
        } catch (Throwable $e) {
            return ['ok' => false, 'fetched' => 0, 'updated' => 0, 'missing' => 0, 'message' => Logger::redact($e->getMessage())];
        }
        if (!$remote) {
            return ['ok' => false, 'fetched' => 0, 'updated' => 0, 'missing' => 0, 'message' => 'مودل پاسخ خالی داد؛ چیزی تغییر نکرد.'];
        }
        $updated = 0;
        $missing = 0;
        foreach ($rows as $r) {
            if (isset($remote[$r['mdl_id']])) {
                UserCache::store($r['id'], $remote[$r['mdl_id']], UserCache::SOURCE_SYNC, $now) && $updated++;
            } else {
                UserCache::markMissing($r['id'], $r['mdl_id'], $now) && $missing++;
            }
        }
        return ['ok' => true, 'fetched' => count($remote), 'updated' => $updated, 'missing' => $missing, 'message' => "{$updated} به‌روز، {$missing} ناموجود در مودل"];
    }

    /**
     * چند دسته پشت هم تا پایان بودجهٔ زمانی یا تمام‌شدن کار. با قفل فایل؛ اگر اجرای دیگری فعال است برمی‌گردد.
     * @return array{ran:bool,ok:bool,updated:int,missing:int,remaining:int,message:string}
     */
    public static function run(bool $all = false, ?int $budget = null): array {
        $set = self::settings();
        $fh = @fopen(self::dir() . '/user_sync.lock', 'c');
        if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
            return ['ran' => false, 'ok' => true, 'updated' => 0, 'missing' => 0, 'remaining' => 0, 'message' => 'اجرای دیگری در حال انجام است.'];
        }
        $t0 = time();
        $deadline = $t0 + ($budget ?? ($all ? 3600 : self::TIME_BUDGET));
        $updated = $missing = 0;
        $ok = true;
        $msg = '';
        try {
            do {
                $res = self::runBatch($set['batch']);
                $ok = $res['ok'];
                $msg = $res['message'];
                $updated += $res['updated'];
                $missing += $res['missing'];
                if (!$ok || ($res['updated'] + $res['missing']) === 0) {
                    break;
                }
            } while (time() < $deadline);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        $remaining = self::pendingCount();
        $now = time();
        self::saveState([
            'last_run' => $now, 'last_ok' => $ok, 'last_message' => $msg, 'last_updated' => $updated, 'last_missing' => $missing,
            'next_check' => $now + ($ok ? $set['interval'] * 60 : self::RETRY_AFTER_FAIL),
        ] + ($ok ? ['last_success' => $now] : []));
        require_once __DIR__ . '/syncErrors.php';
        if (!$ok) {
            Logger::error('user sync failed: ' . $msg, 'user-sync');
            SyncErrors::record('users', 'fetch', 0, $msg);
        } else {
            SyncErrors::resolve('users', 'fetch', 0);
        }
        return ['ran' => true, 'ok' => $ok, 'updated' => $updated, 'missing' => $missing, 'remaining' => $remaining, 'message' => $msg];
    }

    /* ------------------------------ اجرای تنبل ------------------------------ */

    /** آیا الان باید اجرای تنبل ثبت شود؟ تابع خالص. */
    public static function lazyDue(array $settings, array $state, bool $moodleOk, bool $afterResponse, bool $cli, int $now): bool {
        return !$cli && $afterResponse && $moodleOk && $settings['enabled'] && (int)($state['next_check'] ?? 0) <= $now;
    }

    public static function scheduleLazy(): void {
        if (!self::lazyDue(self::settings(), self::state(), self::moodleConfigured(), self::canRunAfterResponse(), PHP_SAPI === 'cli', time())) {
            return;
        }
        // اول زمان بررسی بعدی را ثبت می‌کنیم تا درخواست‌های هم‌زمان همین کار را تکرار نکنند.
        self::saveState(['next_check' => time() + 300]);
        register_shutdown_function(static function (): void {
            try {
                SessionLock::release();   // کار پس‌زمینه نباید قفل سشن کاربر را نگه دارد
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    @litespeed_finish_request();
                }
                @ignore_user_abort(true);
                self::run(false);
            } catch (Throwable $e) {
                Logger::exception($e, 'UserSync::lazy');
            }
        });
    }
}
