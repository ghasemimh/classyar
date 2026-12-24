<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * پیام کاربر به کاربر.
 *
 * قانون ارسال: مدیر، راهنما و معلم به هر کاربر فعال؛ دانش‌آموز فقط به مدیر، راهنما و معلم.
 * فرستنده همیشه باید از سشن گرفته شود، نه از ورودی فرم. body متن ساده است (هنگام نمایش escape شود).
 */
final class Message {
    private const STAFF = ['admin', 'guide', 'teacher'];
    private const MAX_LENGTH = 2000;
    private const PER_MINUTE = 20;

    public static function table(): string {
        global $CFG;
        return (string)($CFG->messagestable ?? 'messages');
    }

    private static function userRow(int $id): ?array {
        global $CFG;
        $row = DB::getRow("SELECT id, role, suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1", [':id' => $id]);
        return $row ?: null;
    }

    public static function canSend(int $senderId, int $recipientId): bool {
        if ($senderId <= 0 || $recipientId <= 0 || $senderId === $recipientId) {
            return false;
        }
        $from = self::userRow($senderId);
        $to = self::userRow($recipientId);
        if (!$from || !$to || (int)$from['suspend'] !== 0 || (int)$to['suspend'] !== 0) {
            return false;
        }
        return in_array($from['role'], self::STAFF, true) || in_array($to['role'], self::STAFF, true);
    }

    /** کسانی که این کاربر می‌تواند به آن‌ها پیام بدهد (همان قانون canSend). @return array<int,array<string,mixed>> */
    public static function contacts(int $userId): array {
        global $CFG;
        $me = self::userRow($userId);
        if (!$me || (int)$me['suspend'] !== 0) {
            return [];
        }
        $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
        $only = in_array($me['role'], self::STAFF, true) ? '' : " AND u.role IN ('" . implode("','", self::STAFF) . "')";
        return DB::getAll("SELECT u.id, u.role, p.fullname FROM {$CFG->userstable} u
            LEFT JOIN `{$profiles}` p ON p.user_id = u.id
            WHERE u.suspend = 0 AND u.id <> :me{$only} ORDER BY p.fullname LIMIT 3000", [':me' => $userId]);
    }

    public static function displayName(int $userId): string {
        global $CFG;
        $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
        $row = DB::getRow("SELECT fullname FROM `{$profiles}` WHERE user_id = :u LIMIT 1", [':u' => $userId]);
        return (string)(($row['fullname'] ?? '') ?: 'کاربر #' . $userId);
    }

    /** id آخرین پیامِ $userId به $otherId که خوانده شده (۰ = هیچ). */
    public static function readUpTo(int $userId, int $otherId): int {
        return (int)(DB::getRow('SELECT MAX(id) AS m FROM `' . self::table() . '` WHERE sender_id = :s AND recipient_id = :r AND read_at IS NOT NULL',
            [':s' => $userId, ':r' => $otherId])['m'] ?? 0);
    }

    /** id تازه‌ترین پیام دریافتی (برای خبر دادن لحظه‌ای). */
    public static function latestIncoming(int $userId): int {
        return (int)(DB::getRow('SELECT MAX(id) AS m FROM `' . self::table() . '` WHERE recipient_id = :u', [':u' => $userId])['m'] ?? 0);
    }

    /** @return int شناسهٔ پیام. @throws RuleViolation با پیام قابل نمایش به کاربر */
    public static function send(int $senderId, int $recipientId, string $body): int {
        if (!empty($_SESSION['IMPERSONATOR']['id'])) {
            throw new RuleViolation('در حالت «ورود به‌جای کاربر» نمی‌توان پیام فرستاد.');
        }
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw new RuleViolation('متن پیام خالی یا بیش از حد بلند است.');
        }
        if (!self::canSend($senderId, $recipientId)) {
            throw new RuleViolation('ارسال پیام به این کاربر مجاز نیست.');
        }
        $recent = (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . self::table() . '` WHERE sender_id = :s AND created_at > :t',
            [':s' => $senderId, ':t' => time() - 60])['c'] ?? 0);
        if ($recent >= self::PER_MINUTE) {
            throw new RuleViolation('تعداد پیام‌ها زیاد است؛ کمی صبر کنید.');
        }
        return (int)DB::insert(self::table(), [
            'sender_id'    => $senderId,
            'recipient_id' => $recipientId,
            'body'         => $body,
            'created_at'   => time(),
        ]);
    }

    /** فهرست گفتگوها، تازه‌ترین اول. @return array<int,array<string,mixed>> */
    public static function conversations(int $userId, int $limit = 30): array {
        global $CFG;
        $t = self::table();
        $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
        return DB::getAll("SELECT c.other_id, c.unread, m.id AS last_id, m.sender_id, m.body, m.created_at, p.fullname AS other_name
            FROM (
                SELECT CASE WHEN sender_id = :a THEN recipient_id ELSE sender_id END AS other_id,
                       MAX(id) AS last_id,
                       SUM(recipient_id = :b AND read_at IS NULL) AS unread
                FROM `{$t}` WHERE sender_id = :c OR recipient_id = :d
                GROUP BY other_id
            ) c
            JOIN `{$t}` m ON m.id = c.last_id
            LEFT JOIN `{$profiles}` p ON p.user_id = c.other_id
            ORDER BY c.last_id DESC LIMIT " . max(1, min(100, $limit)),
            [':a' => $userId, ':b' => $userId, ':c' => $userId, ':d' => $userId]);
    }

    /**
     * پیام‌های یک گفتگو به ترتیب زمان (قدیمی ← جدید).
     * $beforeId: پیام‌های قدیمی‌تر؛ $afterId: فقط پیام‌های تازه (برای نمایش لحظه‌ای).
     * @return array<int,array<string,mixed>>
     */
    public static function thread(int $userId, int $otherId, int $limit = 30, int $beforeId = 0, int $afterId = 0): array {
        $where = '((sender_id = :a AND recipient_id = :b) OR (sender_id = :c AND recipient_id = :d))';
        $p = [':a' => $userId, ':b' => $otherId, ':c' => $otherId, ':d' => $userId];
        if ($beforeId > 0) {
            $where .= ' AND id < :before';
            $p[':before'] = $beforeId;
        }
        if ($afterId > 0) {
            $where .= ' AND id > :after';
            $p[':after'] = $afterId;
        }
        // با afterId از قدیمی‌ترینِ تازه‌ها شروع می‌کنیم تا چیزی جا نیفتد.
        $rows = DB::getAll('SELECT id, sender_id, recipient_id, body, created_at, read_at FROM `' . self::table() . "`
            WHERE {$where} ORDER BY id " . ($afterId > 0 ? 'ASC' : 'DESC') . ' LIMIT ' . max(1, min(100, $limit)), $p);
        return $afterId > 0 ? $rows : array_reverse($rows);
    }

    public static function unreadCount(int $userId): int {
        return (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . self::table() . '` WHERE recipient_id = :u AND read_at IS NULL',
            [':u' => $userId])['c'] ?? 0);
    }

    /**
     * پیام‌های دریافتی از $otherId را خوانده‌شده می‌کند.
     * $upToId: آخرین پیامی که واقعاً نمایش داده شده (۰ = همه).
     * @return int تعداد
     */
    public static function markThreadRead(int $userId, int $otherId, int $upToId = 0): int {
        if (!empty($_SESSION['IMPERSONATOR']['id'])) {
            return 0;
        }
        $sql = 'UPDATE `' . self::table() . '` SET read_at = :at WHERE recipient_id = :u AND sender_id = :o AND read_at IS NULL';
        $p = [':at' => time(), ':u' => $userId, ':o' => $otherId];
        if ($upToId > 0) {
            $sql .= ' AND id <= :up';
            $p[':up'] = $upToId;
        }
        return DB::query($sql, $p)->rowCount();
    }
}
