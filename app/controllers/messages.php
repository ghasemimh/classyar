<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../models/message.php';
require_once __DIR__ . '/../models/activity.php';

/**
 * صفحه و API پیام‌ها. «من» همیشه از سشن خوانده می‌شود؛ هر کاربر فقط گفتگوهای خودش را می‌بیند.
 * گفتگوها خصوصی‌اند: در حالت «ورود به‌جای کاربر» خواندن و ارسال بسته است.
 */
class Messages extends Controller {
    private const PAGE = 30;
    private const PRIVATE_MSG = 'پیام‌ها خصوصی‌اند و در حالت «ورود به‌جای کاربر» نمایش داده نمی‌شوند.';

    private static function me(): int {
        return (int)($_SESSION['USER']->id ?? 0);
    }

    private static function api(callable $fn): never {
        if (!empty($_SESSION['IMPERSONATOR'])) {
            self::json(['success' => false, 'msg' => self::PRIVATE_MSG], 403);
        }
        try {
            $data = $fn(self::me());
        } catch (RuleViolation $e) {
            self::json(['success' => false, 'msg' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Logger::exception($e, 'Messages');
            self::json(['success' => false, 'msg' => 'پیام‌ها در دسترس نیستند.'], 500);
        }
        self::json(['success' => true] + $data);
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private static function present(array $rows, int $me): array {
        return array_map(static fn(array $r) => [
            'id' => (int)$r['id'],
            'mine' => (int)$r['sender_id'] === $me,
            'body' => (string)$r['body'],
            'read' => $r['read_at'] !== null,
            'time' => Activity::formatTime((int)$r['created_at']),
        ], $rows);
    }

    public static function index($request) {
        global $CFG;
        $blocked = !empty($_SESSION['IMPERSONATOR']) ? self::PRIVATE_MSG : '';
        $contacts = $blocked === '' ? Message::contacts(self::me()) : [];
        $with = max(0, (int)($request['get']['with'] ?? 0));
        $subtitle = 'پیام‌ها';
        return self::view('messages/index', get_defined_vars());
    }

    public static function conversations($request) {
        self::api(static fn(int $me) => ['items' => array_map(static fn(array $r) => [
            'id' => (int)$r['other_id'],
            'name' => (string)($r['other_name'] ?: 'کاربر #' . (int)$r['other_id']),
            'preview' => ((int)$r['sender_id'] === $me ? 'شما: ' : '') . mb_substr((string)$r['body'], 0, 60),
            'unread' => (int)$r['unread'],
            'time' => Activity::formatTime((int)$r['created_at']),
        ], Message::conversations($me, 100))]);
    }

    public static function thread($request) {
        self::api(static function (int $me) use ($request) {
            $with = (int)($request['get']['with'] ?? 0);
            $before = max(0, (int)($request['get']['before'] ?? 0));
            $rows = Message::thread($me, $with, self::PAGE + 1, $before);
            $canSend = Message::canSend($me, $with);
            // نام فقط برای کسی که گفتگو دارد یا می‌توان به او پیام داد (جلوگیری از فهرست‌کردن کاربران)
            if (!$rows && !$canSend) {
                throw new RuleViolation('این گفتگو در دسترس نیست.');
            }
            $more = count($rows) > self::PAGE;
            if ($more) {
                array_shift($rows);   // ردیف اضافه، قدیمی‌ترین است
            }
            return ['name' => Message::displayName($with), 'canSend' => $canSend, 'more' => $more, 'items' => self::present($rows, $me)];
        });
    }

    /** پیام‌های تازهٔ گفتگوی باز + آخرین پیامِ من که خوانده شده. */
    public static function poll($request) {
        self::api(static function (int $me) use ($request) {
            $with = (int)($request['get']['with'] ?? 0);
            $after = max(0, (int)($request['get']['after'] ?? 0));
            return [
                'items' => self::present(Message::thread($me, $with, 50, 0, $after), $me),
                'readUpTo' => Message::readUpTo($me, $with),
            ];
        });
    }

    public static function send($request) {
        self::api(static function (int $me) use ($request) {
            $post = self::post($request);
            $body = is_string($post['body'] ?? null) ? $post['body'] : '';
            $to = (int)($post['to'] ?? 0);
            // قفل جدا برای هر فرستنده؛ سقف پیام در دقیقه هم داخل همین قفل بررسی می‌شود
            $lock = OpLock::acquire('message-' . $me, [$to, trim($body)], 5);
            if (is_string($lock)) {
                throw new RuleViolation($lock);
            }
            $id = Message::send($me, $to, $body);
            $lock->mark();
            return ['item' => ['id' => $id, 'mine' => true, 'body' => trim($body), 'read' => false, 'time' => Activity::formatTime(time())]];
        });
    }

    public static function read($request) {
        self::api(static function (int $me) use ($request) {
            $post = self::post($request);
            $upTo = (int)($post['upto'] ?? 0);
            if ($upTo > 0) {
                Message::markThreadRead($me, (int)($post['with'] ?? 0), $upTo);
            }
            return ['unread' => Message::unreadCount($me)];
        });
    }
}
