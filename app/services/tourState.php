<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** وضعیت «تور دیده شده» در user_prefs. با بالا بردن VERSION تور دوباره برای همه نمایش داده می‌شود. */
final class TourState {
    public const PREF = 'tour_seen';
    public const VERSION = '1';

    public static function shouldShow(int $userId): bool {
        if ($userId <= 0 || !empty($_SESSION['IMPERSONATOR'])) {
            return false;
        }
        try {
            $row = DB::getRow('SELECT value FROM user_prefs WHERE user_id = :u AND pref = :p', [':u' => $userId, ':p' => self::PREF]);
            return !$row || (string)$row['value'] !== self::VERSION;
        } catch (Throwable $e) {
            return false;   // جدول آماده نیست: تور را نشان نده
        }
    }

    public static function markSeen(int $userId): void {
        if ($userId <= 0 || !empty($_SESSION['IMPERSONATOR'])) {
            return;
        }
        DB::query('INSERT INTO user_prefs (user_id, pref, value) VALUES (:u, :p, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [':u' => $userId, ':p' => self::PREF, ':v' => self::VERSION]);
    }
}
