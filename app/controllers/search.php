<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../models/term.php';

/** جستجوی پالت فرمان (Ctrl+K). هر دسته فقط با «قابلیت» خودش برمی‌گردد. */
class Search extends Controller {
    private const LIMIT = 8;
    /** تب‌های تنظیمات: کلید => [عنوان، کلیدواژه] */
    private const SETTINGS = [
        'general' => ['عمومی', 'نام سایت عنوان لوگو پانویس'], 'academic' => ['آموزشی', 'زنگ ساعت دسته زبان ورزش'],
        'auth' => ['ورود', 'رمز lti ورود اضطراری'], 'appearance' => ['ظاهر', 'تم رنگ فونت برند'],
        'moodle' => ['مودل و LTI', 'moodle وب‌سرویس توکن'], 'finance' => ['مالی', 'پیامک هزینه فاکتور'],
        'connections' => ['اتصال‌ها', 'اتصال تست'], 'updates' => ['آپدیت', 'بروزرسانی نسخه تغییرات'],
        'system' => ['سلامت سامانه', 'خطا لاگ بررسی'],
    ];

    private static function norm(string $s): string {
        $s = strtr(mb_strtolower(trim($s)), ['ي' => 'ی', 'ك' => 'ک', "\u{200c}" => '',
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
        return $s;
    }

    public static function index($request) {
        $q = $request['get']['q'] ?? '';
        $q = is_string($q) ? self::norm(mb_substr($q, 0, 60)) : '';
        $items = [];
        if (mb_strlen($q) >= 2) {
            foreach (['users' => 'users.view', 'terms' => 'terms.view', 'settings' => 'settings.view'] as $fn => $cap) {
                if (!Auth::can($cap)) {
                    continue;
                }
                try {
                    array_push($items, ...self::$fn($q));
                } catch (Throwable $e) {
                    Logger::exception($e, 'Search::' . $fn);
                }
            }
        }
        self::json(['success' => true, 'items' => $items]);
    }

    /** @return array<int,array{t:string,g:string,i:string,u:string}> */
    private static function users(string $q): array {
        global $CFG;
        $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $col = static fn(string $c) => "REPLACE(REPLACE(REPLACE({$c}, 'ي', 'ی'), 'ك', 'ک'), '\u{200c}', '') LIKE ";
        $rows = DB::getAll("SELECT u.id, u.role, p.fullname, p.username FROM {$CFG->userstable} u
            JOIN `{$profiles}` p ON p.user_id = u.id
            WHERE " . $col('p.fullname') . ":a OR p.username LIKE :b OR p.idnumber LIKE :c OR p.email LIKE :d
            ORDER BY p.fullname LIMIT " . self::LIMIT, [':a' => $like, ':b' => $like, ':c' => $like, ':d' => $like]);
        return array_map(static fn(array $r) => [
            't' => ($r['fullname'] ?: $r['username']) . ' — ' . (Permissions::ROLE_LABELS[$r['role']] ?? $r['role']),
            'g' => 'کاربران', 'i' => 'users',
            'u' => self::url('users') . '?q=' . rawurlencode((string)($r['username'] ?: $r['fullname'])),
        ], $rows);
    }

    private static function terms(string $q): array {
        $out = [];
        foreach (Term::getTerm(mode: 'all') ?: [] as $t) {
            if (str_contains(self::norm('ترم ' . ($t['name'] ?? '')), $q)) {
                $out[] = ['t' => (string)$t['name'], 'g' => 'ترم‌ها', 'i' => 'calendar', 'u' => self::url('term') . '?focus=' . (int)$t['id']];
                if (count($out) >= self::LIMIT) {
                    break;
                }
            }
        }
        return $out;
    }

    private static function settings(string $q): array {
        $out = [];
        foreach (self::SETTINGS as $tab => [$label, $words]) {
            if (str_contains(self::norm("تنظیمات {$label} {$words}"), $q)) {
                $out[] = ['t' => 'تنظیمات: ' . $label, 'g' => 'تنظیمات', 'i' => 'settings', 'u' => self::url('settings?tab=' . $tab)];
            }
        }
        return $out;
    }
}
