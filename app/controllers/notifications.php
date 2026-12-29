<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../models/notification.php';
require_once __DIR__ . '/../models/activity.php';
require_once __DIR__ . '/../services/flash.php';

/** صفحه و API اعلان‌ها. شناسه و نقش کاربر همیشه از سشن خوانده می‌شود. */
class Notifications extends Controller {
    private const PAGE = 15;

    /** @return array{0:int,1:string} */
    private static function me(): array {
        return [(int)($_SESSION['USER']->id ?? 0), (string)($_SESSION['USER']->role ?? '')];
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private static function present(array $rows): array {
        return array_map(static fn(array $r) => [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'body' => (string)$r['body'],
            'link' => Notification::cleanLink((string)$r['link']),
            'broadcast' => $r['audience'] !== 'user',
            'read' => $r['read_at'] !== null,
            'time' => Activity::formatTime((int)$r['created_at']),
        ], $rows);
    }

    private static function api(callable $fn): never {
        try {
            $data = $fn();
        } catch (Throwable $e) {
            Logger::exception($e, 'Notifications');
            self::json(['success' => false, 'msg' => 'اعلان‌ها در دسترس نیستند.'], 500);
        }
        self::json(['success' => true] + $data);
    }

    public static function index($request) {
        global $CFG;
        [$uid] = self::me();
        $canSend = Auth::can('notifications.send') && empty($_SESSION['IMPERSONATOR']);
        $recipients = [];
        if ($canSend) {
            $profiles = (string)($CFG->userprofilestable ?? 'user_profiles');
            $recipients = DB::getAll("SELECT u.id, u.role, p.fullname FROM {$CFG->userstable} u
                LEFT JOIN `{$profiles}` p ON p.user_id = u.id WHERE u.suspend = 0 ORDER BY p.fullname LIMIT 3000");
        }
        $subtitle = 'اعلان‌ها';
        return self::view('notifications/index', get_defined_vars());
    }

    /** ?after=-1 بار اول (فقط شمارنده)؛ بعد از آن id آخرین اعلان دیده‌شده. */
    public static function poll($request) {
        self::api(function () use ($request) {
            [$uid, $role] = self::me();
            $after = (int)($request['get']['after'] ?? -1);
            $newest = Notification::listFor($uid, $role, 1);
            $latest = $newest ? (int)$newest[0]['id'] : 0;
            $items = ($after >= 0 && $latest > $after) ? Notification::listFor($uid, $role, 5, 0, true, $after) : [];
            $out = ['unread' => Notification::unreadCount($uid, $role), 'latest' => $latest, 'items' => self::present($items)];
            // خبر پیام تازه با همین درخواست می‌آید تا polling جداگانه لازم نباشد.
            if (empty($_SESSION['IMPERSONATOR'])) {
                require_once __DIR__ . '/../models/message.php';
                $out['messages'] = ['unread' => Message::unreadCount($uid), 'latest' => Message::latestIncoming($uid)];
            }
            return $out;
        });
    }

    public static function data($request) {
        self::api(function () use ($request) {
            [$uid, $role] = self::me();
            $before = max(0, (int)($request['get']['before'] ?? 0));
            $rows = Notification::listFor($uid, $role, self::PAGE + 1, $before);
            return [
                'more' => count($rows) > self::PAGE,
                'unread' => Notification::unreadCount($uid, $role),
                'items' => self::present(array_slice($rows, 0, self::PAGE)),
            ];
        });
    }

    public static function read($request) {
        self::api(function () use ($request) {
            [$uid, $role] = self::me();
            Notification::markRead($uid, $role, (int)(self::post($request)['id'] ?? 0));
            return ['unread' => Notification::unreadCount($uid, $role)];
        });
    }

    public static function readAll($request) {
        self::api(function () {
            [$uid, $role] = self::me();
            Notification::markAllRead($uid, $role);
            return ['unread' => Notification::unreadCount($uid, $role)];
        });
    }

    public static function send($request) {
        if (!empty($_SESSION['IMPERSONATOR'])) {
            self::back('notifications', 'در حالت «ورود به‌جای کاربر» نمی‌توان اعلان فرستاد.', 'error');
        }
        $post = self::post($request);
        $str = static fn(string $k) => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
        $title = $str('title');
        $link = $str('link');
        if ($title === '' || mb_strlen($title) > 190) {
            self::back('notifications', 'عنوان اعلان لازم است (حداکثر ۱۹۰ نویسه).', 'error');
        }
        if ($link !== '' && Notification::cleanLink($link) === '') {
            self::back('notifications', 'پیوند باید مسیر داخلی باشد، مثل enroll.', 'error');
        }
        [$uid] = self::me();
        $days = max(0, min(365, (int)$str('days')));
        $opts = ['sender' => $uid, 'link' => $link, 'type' => 'announcement', 'expires_at' => $days ? time() + $days * 86400 : 0];
        $audience = $str('audience');
        $lock = OpLock::acquire('notify', [$audience, $str('role'), $str('user'), $title, $str('body'), $link], 60);
        if (is_string($lock)) {
            self::back('notifications', $lock, 'error');
        }
        $id = null;
        if ($audience === 'all') {
            $id = Notification::broadcastAll($title, $str('body'), $opts);
        } elseif ($audience === 'role') {
            $id = Notification::broadcastRole($str('role'), $title, $str('body'), $opts);
        } elseif ($audience === 'user' && preg_match('/#(\d+)\s*$/', $str('user'), $m)) {
            global $CFG;
            if (DB::getRow("SELECT id FROM {$CFG->userstable} WHERE id = :id AND suspend = 0", [':id' => (int)$m[1]])) {
                $id = Notification::notify((int)$m[1], $title, $str('body'), $opts);
            }
        }
        if ($id === null) {
            self::back('notifications', 'ارسال نشد؛ گیرنده را بررسی کنید.', 'error');
        }
        $lock->mark();
        ActivityLog::record('notifications.send', 'notification', $id, 'ارسال اعلان: ' . $title, ['audience' => $audience]);
        self::back('notifications', 'اعلان ارسال شد.', 'success');
    }
}
