<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../services/logger.php';

/**
 * ثبت و خواندن اعلان‌ها (داخلی و همگانی).
 *
 *   Notification::notify(12, 'ثبت‌نام انجام شد', 'کلاس شما ثبت شد.', ['link' => 'my', 'type' => 'enroll']);
 *   Notification::broadcastAll('تعطیلی', 'فردا کلاس‌ها تعطیل است.', ['sender' => 1]);
 *   Notification::broadcastRole('teacher', 'جلسه', 'ساعت ۱۰');
 *
 * توابع ثبت هرگز استثنا پرتاب نمی‌کنند (شکست اعلان نباید عملیات اصلی را خراب کند)؛ خطا = null.
 * مجوزِ «چه کسی همگانی بفرستد» را کنترلر باید بررسی کند.
 * title و body متن ساده‌اند و هنگام نمایش باید escape شوند.
 */
final class Notification {
    public const ROLES = ['admin', 'guide', 'teacher', 'student'];
    private const KEEP_DAYS = 365;

    public static function table(): string {
        global $CFG;
        return (string)($CFG->notificationstable ?? 'notifications');
    }

    public static function readsTable(): string {
        global $CFG;
        return (string)($CFG->notificationreadstable ?? 'notification_reads');
    }

    /* ---------------------------------------------------------------- ثبت */

    /** @param array{type?:string,link?:string,sender?:int,expires_at?:int} $opts */
    public static function notify(int $userId, string $title, string $body = '', array $opts = []): ?int {
        return $userId > 0 ? self::create('user', (string)$userId, $title, $body, $opts) : null;
    }

    /** @param array{type?:string,link?:string,sender?:int,expires_at?:int} $opts */
    public static function broadcastAll(string $title, string $body = '', array $opts = []): ?int {
        return self::create('all', '', $title, $body, $opts);
    }

    /** @param array{type?:string,link?:string,sender?:int,expires_at?:int} $opts */
    public static function broadcastRole(string $role, string $title, string $body = '', array $opts = []): ?int {
        return in_array($role, self::ROLES, true) ? self::create('role', $role, $title, $body, $opts) : null;
    }

    /** فقط مسیر داخلی مثل «my» یا «enroll?term=3»؛ آدرس بیرونی و javascript: حذف می‌شود. */
    public static function cleanLink(string $link): string {
        $link = trim($link);
        if ($link === '' || strlen($link) > 255 || strpos($link, '..') !== false
            || !preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-./]*(\?[A-Za-z0-9_\-=&%.]*)?(\#[A-Za-z0-9_\-]*)?$#D', $link)
            || strpos($link, '//') !== false) {
            return '';
        }
        return $link;
    }

    private static function create(string $audience, string $value, string $title, string $body, array $opts): ?int {
        $title = mb_substr(trim($title), 0, 190);
        if ($title === '') {
            return null;
        }
        try {
            $id = (int)DB::insert(self::table(), [
                'type'           => substr((string)($opts['type'] ?? 'general'), 0, 40),
                'audience'       => $audience,
                'audience_value' => $value,
                'sender_id'      => !empty($opts['sender']) ? (int)$opts['sender'] : null,
                'title'          => $title,
                'body'           => mb_substr(trim($body), 0, 4000),
                'link'           => self::cleanLink((string)($opts['link'] ?? '')),
                'created_at'     => time(),
                'expires_at'     => !empty($opts['expires_at']) ? (int)$opts['expires_at'] : null,
            ]);
            if (random_int(1, 200) === 1) {
                self::prune();
            }
            return $id;
        } catch (Throwable $e) {
            Logger::warning('notification failed: ' . $e->getMessage(), 'notification');
            return null;
        }
    }

    /* ---------------------------------------------------------------- خواندن */

    /** شرط «این کاربر این اعلان را می‌بیند». @return array{0:string,1:array<string,mixed>} */
    private static function visible(int $userId, string $role): array {
        return [
            "((n.audience = 'user' AND n.audience_value = :v_uid)
              OR n.audience = 'all'
              OR (n.audience = 'role' AND n.audience_value = :v_role))
             AND (n.expires_at IS NULL OR n.expires_at > :v_now)",
            [':v_uid' => (string)$userId, ':v_role' => $role, ':v_now' => time()],
        ];
    }

    /**
     * جدیدترین‌ها اول. برای صفحهٔ بعد، id آخرین ردیف را به $beforeId بدهید.
     * $afterId فقط اعلان‌های تازه‌تر را می‌آورد (برای نمایش لحظه‌ای).
     * @return array<int,array<string,mixed>>
     */
    public static function listFor(int $userId, string $role, int $limit = 20, int $beforeId = 0, bool $unreadOnly = false, int $afterId = 0): array {
        [$where, $p] = self::visible($userId, $role);
        $p[':r_uid'] = $userId;
        if ($beforeId > 0) {
            $where .= ' AND n.id < :before';
            $p[':before'] = $beforeId;
        }
        if ($afterId > 0) {
            $where .= ' AND n.id > :after';
            $p[':after'] = $afterId;
        }
        if ($unreadOnly) {
            $where .= ' AND r.read_at IS NULL';
        }
        return DB::getAll('SELECT n.id, n.type, n.audience, n.sender_id, n.title, n.body, n.link, n.created_at, r.read_at
            FROM `' . self::table() . '` n
            LEFT JOIN `' . self::readsTable() . "` r ON r.notification_id = n.id AND r.user_id = :r_uid
            WHERE {$where} ORDER BY n.id DESC LIMIT " . max(1, min(100, $limit)), $p);
    }

    public static function unreadCount(int $userId, string $role): int {
        [$where, $p] = self::visible($userId, $role);
        $p[':r_uid'] = $userId;
        return (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . self::table() . '` n
            LEFT JOIN `' . self::readsTable() . "` r ON r.notification_id = n.id AND r.user_id = :r_uid
            WHERE {$where} AND r.read_at IS NULL", $p)['c'] ?? 0);
    }

    /* ---------------------------------------------------------------- خوانده‌شدن */

    /** مدیری که «به‌جای کاربر» وارد شده، وضعیت خوانده‌شدن او را تغییر نمی‌دهد. */
    private static function readOnlySession(): bool {
        return !empty($_SESSION['IMPERSONATOR']['id']);
    }

    /** فقط اعلانی که این کاربر می‌بیند علامت می‌خورد. true = تازه خوانده شد. */
    public static function markRead(int $userId, string $role, int $id): bool {
        return $id > 0 && self::insertReads($userId, $role, $id) > 0;
    }

    /** @return int تعداد اعلان‌هایی که تازه خوانده شدند */
    public static function markAllRead(int $userId, string $role): int {
        return self::insertReads($userId, $role, 0);
    }

    private static function insertReads(int $userId, string $role, int $id): int {
        if ($userId <= 0 || self::readOnlySession()) {
            return 0;
        }
        [$where, $p] = self::visible($userId, $role);
        $p[':uid'] = $userId;
        $p[':at'] = time();
        if ($id > 0) {
            $where .= ' AND n.id = :id';
            $p[':id'] = $id;
        }
        return DB::query('INSERT IGNORE INTO `' . self::readsTable() . '` (notification_id, user_id, read_at)
            SELECT n.id, :uid, :at FROM `' . self::table() . "` n WHERE {$where}", $p)->rowCount();
    }

    /** اعلان‌های قدیمی‌تر از یک سال و رکورد خوانده‌شدن آن‌ها پاک می‌شوند. */
    public static function prune(?int $now = null): void {
        $t = self::table();
        $r = self::readsTable();
        $p = [':t' => ($now ?? time()) - self::KEEP_DAYS * 86400];
        DB::query("DELETE FROM `{$r}` WHERE notification_id IN (SELECT id FROM `{$t}` WHERE created_at < :t)", $p);
        DB::query("DELETE FROM `{$t}` WHERE created_at < :t", $p);
    }
}
