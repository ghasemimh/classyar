<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/logger.php';

/**
 * ثبت مرکزی رویدادها در جدول activity_log.
 *
 *   ActivityLog::record('users.role', 'user', 12, 'تغییر نقش', ['from' => 'student', 'to' => 'guide']);
 *
 * هرگز استثنا پرتاب نمی‌کند: شکست ثبت لاگ نباید عملیات اصلی را خراب کند.
 */
final class ActivityLog {
    /** کلیدهایی که مقدارشان هرگز ذخیره نمی‌شود. */
    private const SECRET_KEYS = '/pass|pwd|token|secret|csrf|cookie|api[_-]?key|authorization|id_token/i';
    private const KEEP_DAYS = 365;
    private const MAX_META = 4000;

    public static function table(): string {
        global $CFG;
        return (string)($CFG->activitylogtable ?? 'activity_log');
    }

    /**
     * @param array<string,mixed> $meta
     * @param int|null $actorId فقط وقتی کاربر سشن فاعل نیست (مثلاً هنگام ورود)
     */
    public static function record(string $action, ?string $entityType = null, ?int $entityId = null, string $summary = '', array $meta = [], ?int $actorId = null, ?string $actorRole = null): bool {
        try {
            $user = $_SESSION['USER'] ?? null;
            if ($actorId === null && is_object($user) && !empty($user->id)) {
                $actorId = (int)$user->id;
                $actorRole = (string)($user->role ?? '');
            }
            $impersonator = (int)($_SESSION['IMPERSONATOR']['id'] ?? 0);

            $json = null;
            if ($meta) {
                $json = json_encode(self::sanitize($meta), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if ($json === false || strlen($json) > self::MAX_META) {
                    $json = '{"truncated":true}';
                }
            }

            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            DB::insert(self::table(), [
                'created_at'      => time(),
                'actor_id'        => $actorId ?: null,
                'actor_role'      => $actorRole !== null && $actorRole !== '' ? substr($actorRole, 0, 20) : null,
                'impersonator_id' => $impersonator ?: null,
                'action'          => substr($action, 0, 60),
                'entity_type'     => $entityType !== null ? substr($entityType, 0, 40) : null,
                'entity_id'       => $entityId ?: null,
                'summary'         => mb_substr(Logger::redact($summary), 0, 255),
                'meta'            => $json,
                'ip'              => $ip !== '' ? substr($ip, 0, 45) : null,
            ]);

            if (random_int(1, 500) === 1) {
                self::prune();
            }
            return true;
        } catch (Throwable $e) {
            Logger::warning('activity log failed (' . $action . '): ' . $e->getMessage(), 'activity');
            return false;
        }
    }

    /** @param array<mixed> $data @return array<mixed> */
    public static function sanitize(array $data, int $depth = 0): array {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SECRET_KEYS, $k)) {
                $out[$k] = '***';
            } elseif (is_array($v)) {
                $out[$k] = $depth < 3 ? self::sanitize($v, $depth + 1) : '…';
            } elseif (is_string($v)) {
                $out[$k] = mb_substr(Logger::redact($v), 0, 500);
            } elseif (is_scalar($v) || $v === null) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /** رویدادهای قدیمی‌تر از یک سال پاک می‌شوند. */
    public static function prune(?int $now = null): void {
        DB::query('DELETE FROM `' . self::table() . '` WHERE created_at < :t', [':t' => ($now ?? time()) - self::KEEP_DAYS * 86400]);
    }
}
