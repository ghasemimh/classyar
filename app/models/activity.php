<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';

use Morilog\Jalali\CalendarUtils;

/** خواندن لاگ فعالیت با فیلتر و صفحه‌بندی. */
final class Activity {
    public const LABELS = [
        'auth.login' => 'ورود', 'auth.logout' => 'خروج',
        'impersonation.start' => 'ورود به‌جای کاربر', 'impersonation.stop' => 'پایان ورود به‌جای کاربر',
        'impersonation.request' => 'اقدام به‌جای کاربر', 'impersonation.denied' => 'ورود به‌جای کاربرِ ردشده',
        'sync.run' => 'اجرای همگام‌سازی', 'sync.delete' => 'حذف همگام‌سازی', 'sync.errors' => 'مدیریت خطاهای سینک',
        'users.add' => 'افزودن کاربر', 'users.role' => 'تغییر نقش', 'users.suspend' => 'تغییر وضعیت کاربر',
        'terms.create' => 'ایجاد ترم', 'terms.update' => 'ویرایش ترم', 'terms.delete' => 'حذف ترم',
        'permissions.save' => 'تغییر دسترسی‌ها',
        'notifications.send' => 'ارسال اعلان',
        'prerequisite.request' => 'درخواست مجوز پیش‌نیاز', 'prerequisite.approve' => 'تأیید مجوز پیش‌نیاز', 'prerequisite.reject' => 'رد مجوز پیش‌نیاز',
    ];

    /** تاریخ شمسی «۱۴۰۵/۰۹/۳۰» → ابتدای همان روز (timestamp)؛ نامعتبر = null. */
    public static function dayStart(string $jalali): ?int {
        $s = strtr(trim($jalali), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        if (!preg_match('#^(1[34]\d\d)[/\-](\d{1,2})[/\-](\d{1,2})$#', $s, $m)
            || !CalendarUtils::checkDate((int)$m[1], (int)$m[2], (int)$m[3], true)) {
            return null;
        }
        $g = CalendarUtils::toGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
        return mktime(0, 0, 0, $g[1], $g[2], $g[0]) ?: null;
    }

    public static function formatTime(int $ts): string {
        $j = CalendarUtils::toJalali((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
        return sprintf('%04d/%02d/%02d %s', $j[0], $j[1], $j[2], date('H:i:s', $ts));
    }

    /** @param array<string,mixed> $in @return array{q:string,action:string,user:int,from:string,to:string} */
    public static function filters(array $in): array {
        $str = static fn(string $k, int $max) => is_string($in[$k] ?? null) ? mb_substr(trim($in[$k]), 0, $max) : '';
        $action = $str('action', 60);
        return [
            'q' => $str('q', 100),
            'action' => preg_match('/^[a-z_.]*$/', $action) ? $action : '',
            'user' => max(0, (int)$str('user', 12)),
            'from' => $str('from', 10),
            'to' => $str('to', 10),
        ];
    }

    /** @param array{q:string,action:string,user:int,from:string,to:string} $f @return array{0:string,1:array<string,mixed>} */
    private static function where(array $f): array {
        global $CFG;
        $where = [];
        $p = [];
        if ($f['action'] !== '') {
            $where[] = 'a.action = :action';
            $p[':action'] = $f['action'];
        }
        if ($f['user'] > 0) {
            $where[] = '(a.actor_id = :u1 OR a.impersonator_id = :u2)';
            $p[':u1'] = $p[':u2'] = $f['user'];
        }
        if (($from = self::dayStart($f['from'])) !== null) {
            $where[] = 'a.created_at >= :from';
            $p[':from'] = $from;
        }
        if (($to = self::dayStart($f['to'])) !== null) {
            $where[] = 'a.created_at < :to';
            $p[':to'] = $to + 86400;
        }
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
            $where[] = "(a.summary LIKE :q1 OR a.action LIKE :q2 OR a.meta LIKE :q3 OR a.ip LIKE :q4
                OR a.actor_id IN (SELECT user_id FROM `{$profiles}` WHERE fullname LIKE :q5 OR username LIKE :q6))";
            foreach (range(1, 6) as $i) {
                $p[':q' . $i] = $like;
            }
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $p];
    }

    public static function count(array $f): int {
        [$where, $p] = self::where($f);
        return (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . ActivityLog::table() . "` a {$where}", $p)['c'] ?? 0);
    }

    /** @return array<int,array<string,mixed>> */
    public static function search(array $f, int $limit, int $offset): array {
        global $CFG;
        [$where, $p] = self::where($f);
        $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
        $rows = DB::getAll('SELECT a.*, pa.fullname AS actor_name, pi.fullname AS impersonator_name
            FROM `' . ActivityLog::table() . "` a
            LEFT JOIN `{$profiles}` pa ON pa.user_id = a.actor_id
            LEFT JOIN `{$profiles}` pi ON pi.user_id = a.impersonator_id
            {$where} ORDER BY a.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $p);
        foreach ($rows as &$r) {
            $r['time'] = self::formatTime((int)$r['created_at']);
            $r['label'] = self::LABELS[$r['action']] ?? $r['action'];
        }
        unset($r);
        return $rows;
    }

    /** آخرین ورود واقعی هر کاربر (ورود به‌جای کاربر حساب نمی‌شود). @return array<int,string> */
    public static function lastLogins(): array {
        $out = [];
        foreach (DB::getAll('SELECT actor_id, MAX(created_at) AS t FROM `' . ActivityLog::table() . "` WHERE action = 'auth.login' GROUP BY actor_id") as $r) {
            $out[(int)$r['actor_id']] = self::formatTime((int)$r['t']);
        }
        return $out;
    }

    /** @return string[] */
    public static function actions(): array {
        return array_column(DB::getAll('SELECT DISTINCT action FROM `' . ActivityLog::table() . '` ORDER BY action'), 'action');
    }
}
