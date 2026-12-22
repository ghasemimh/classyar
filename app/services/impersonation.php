<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/activityLog.php';
require_once __DIR__ . '/permissions.php';

/**
 * «ورود به‌جای کاربر» (3.11.0).
 *
 * فقط مدیر (قابلیت قفل‌شدهٔ users.impersonate). قواعد: نه خودش، نه مدیر دیگر، نه کاربر غیرفعال، نه تو در تو،
 * و نه از سشن ورود اضطراری. حداکثر ۶۰ دقیقه؛ نقش و تعلیق مدیر در هر درخواست دوباره بررسی می‌شود.
 * مشخصات مدیر در $_SESSION['IMPERSONATOR'] (سمت سرور) نگه داشته می‌شود.
 */
final class Impersonation {
    public const MAX_SECONDS = 3600;

    public static function active(): bool {
        return !empty($_SESSION['IMPERSONATOR']['id']);
    }

    /** نام مدیری که وارد شده (برای نوار هشدار). */
    public static function actorName(): string {
        return (string)($_SESSION['IMPERSONATOR']['user']->fullname ?? '');
    }

    /**
     * تصمیم خالص: چرا شروع مجاز نیست؟ null = مجاز.
     * @param array<string,mixed>|null $target ردیف users
     */
    public static function denyReason(int $actorId, ?string $actorRole, string $via, bool $already, ?array $target): ?string {
        if ($already) {
            return 'اول از حالت «ورود به‌جای کاربر» خارج شوید.';
        }
        if ($actorId <= 0 || !Permissions::can($actorRole, 'users.impersonate')) {
            return 'اجازهٔ ورود به‌جای کاربر را ندارید.';
        }
        if ($via === 'local') {
            return 'در ورود اضطراری این امکان غیرفعال است.';
        }
        if (!$target) {
            return 'کاربر یافت نشد.';
        }
        if ((int)$target['id'] === $actorId) {
            return 'این حساب خود شماست.';
        }
        if ((string)$target['role'] === 'admin') {
            return 'ورود به‌جای یک مدیر دیگر مجاز نیست.';
        }
        if ((int)($target['suspend'] ?? 0) === 1) {
            return 'این کاربر غیرفعال است.';
        }
        return null;
    }

    /** سشن فعلی (مدیر) را کنار می‌گذارد و سشن کاربر هدف را می‌سازد. مجوز باید قبلاً بررسی شده باشد. */
    public static function begin(object $targetUser): void {
        $admin = $_SESSION['USER'];
        $auth = $_SESSION['AUTH'] ?? [];
        self::regenerate();
        $_SESSION = [];
        $_SESSION['USER'] = $targetUser;
        $_SESSION['AUTH'] = ['seen_at' => time()] + $auth;
        $_SESSION['IMPERSONATOR'] = ['id' => (int)$admin->id, 'user' => $admin, 'auth' => $auth, 'started_at' => time()];
        ActivityLog::record('impersonation.start', 'user', (int)$targetUser->id, 'ورود به‌جای کاربر',
            ['target_role' => (string)$targetUser->role], (int)$admin->id, (string)$admin->role);
    }

    /** به حساب مدیر برمی‌گردد. @return bool false اگر در این حالت نبود. */
    public static function end(string $reason = 'manual'): bool {
        if (!self::active()) {
            return false;
        }
        $saved = $_SESSION['IMPERSONATOR'];
        $targetId = (int)($_SESSION['USER']->id ?? 0);
        self::regenerate();
        $_SESSION = [];
        $_SESSION['USER'] = $saved['user'];
        $_SESSION['AUTH'] = ['seen_at' => time()] + (array)$saved['auth'];
        ActivityLog::record('impersonation.stop', 'user', $targetId, 'بازگشت به حساب مدیر', [
            'reason' => $reason,
            'seconds' => time() - (int)$saved['started_at'],
        ], (int)$saved['id'], (string)($saved['user']->role ?? ''));
        return true;
    }

    public static function expired(?int $now = null): bool {
        return self::active() && (($now ?? time()) - (int)$_SESSION['IMPERSONATOR']['started_at']) > self::MAX_SECONDS;
    }

    /** مدیر هنوز مدیرِ فعال است؟ (هر درخواست، از دیتابیس) */
    public static function actorStillAllowed(): bool {
        global $CFG;
        $row = DB::getRow("SELECT role, suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1",
            [':id' => (int)($_SESSION['IMPERSONATOR']['id'] ?? 0)]);
        return $row && (int)$row['suspend'] === 0 && Permissions::can((string)$row['role'], 'users.impersonate');
    }

    private static function regenerate(): void {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }
}
