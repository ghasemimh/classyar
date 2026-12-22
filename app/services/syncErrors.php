<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/logger.php';

/**
 * خطاهای باز همگام‌سازی با مودل (جدول sync_errors).
 * هر (نوع، عملیات، شناسهٔ محلی) یک ردیف دارد؛ تکرار شمارنده را بالا می‌برد و موفقیت بعدی آن را «رفع‌شده» می‌کند.
 * local_id: درس/معلم = شناسهٔ کلاس، دانش‌آموز = شناسهٔ ثبت‌نام، ترم = شناسهٔ ترم، 0 = کل عملیات.
 * هیچ متدِ ثبتی استثنا پرتاب نمی‌کند.
 */
final class SyncErrors {
    public const KINDS = ['course' => 'درس', 'teacher' => 'معلم', 'student' => 'دانش‌آموز', 'term' => 'ترم', 'users' => 'کاربران'];
    public const OPERATIONS = ['sync' => 'همگام‌سازی', 'delete' => 'حذف', 'fetch' => 'دریافت'];

    public static function table(): string {
        global $CFG;
        return (string)($CFG->syncerrorstable ?? 'sync_errors');
    }

    public static function record(string $kind, string $operation, int $localId, string $message): void {
        try {
            $now = time();
            $message = mb_substr(Logger::redact(trim($message) !== '' ? $message : 'خطای نامشخص'), 0, 1000);
            $actor = (int)($_SESSION['USER']->id ?? 0) ?: null;
            DB::query('INSERT INTO `' . self::table() . '` (kind, operation, local_id, message, attempts, actor_id, first_at, last_at, resolved_at)
                VALUES (:k, :o, :l, :m, 1, :a, :f, :t, NULL)
                ON DUPLICATE KEY UPDATE first_at = IF(resolved_at IS NULL, first_at, VALUES(first_at)),
                    attempts = IF(resolved_at IS NULL, attempts + 1, 1), message = VALUES(message),
                    actor_id = VALUES(actor_id), last_at = VALUES(last_at), resolved_at = NULL',
                [':k' => $kind, ':o' => $operation, ':l' => max(0, $localId), ':m' => $message, ':a' => $actor, ':f' => $now, ':t' => $now]);
        } catch (Throwable $e) {
            Logger::warning('sync error not recorded: ' . $e->getMessage(), 'sync');
        }
    }

    /** $localId = null یعنی همهٔ خطاهای باز این نوع و عملیات. */
    public static function resolve(string $kind, string $operation, ?int $localId = null): void {
        try {
            $sql = 'UPDATE `' . self::table() . '` SET resolved_at = :t WHERE kind = :k AND operation = :o AND resolved_at IS NULL';
            $params = [':t' => time(), ':k' => $kind, ':o' => $operation];
            if ($localId !== null) {
                $sql .= ' AND local_id = :l';
                $params[':l'] = $localId;
            }
            DB::query($sql, $params);
        } catch (Throwable $e) {
            Logger::warning('sync error not resolved: ' . $e->getMessage(), 'sync');
        }
    }

    /** نتیجهٔ استاندارد ['success'=>bool,'msg'=>string] را ثبت یا رفع می‌کند. @param array<string,mixed> $result */
    public static function track(string $kind, string $operation, int $localId, array $result): void {
        if (!empty($result['success'])) {
            self::resolve($kind, $operation, $localId);
        } else {
            self::record($kind, $operation, $localId, (string)($result['msg'] ?? ''));
        }
    }

    public static function openCount(): int {
        return (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . self::table() . '` WHERE resolved_at IS NULL')['c'] ?? 0);
    }

    /** @return array<int,array<string,mixed>> جدیدترین اول */
    public static function all(bool $resolved, string $kind, int $limit, int $offset): array {
        [$where, $params] = self::where($resolved, $kind);
        return DB::getAll('SELECT * FROM `' . self::table() . "` {$where} ORDER BY last_at DESC, id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
    }

    public static function count(bool $resolved, string $kind): int {
        [$where, $params] = self::where($resolved, $kind);
        return (int)(DB::getRow('SELECT COUNT(*) AS c FROM `' . self::table() . "` {$where}", $params)['c'] ?? 0);
    }

    private static function where(bool $resolved, string $kind): array {
        $where = $resolved ? 'WHERE resolved_at IS NOT NULL' : 'WHERE resolved_at IS NULL';
        $params = [];
        if (isset(self::KINDS[$kind])) {
            $where .= ' AND kind = :k';
            $params[':k'] = $kind;
        }
        return [$where, $params];
    }

    public static function dismiss(int $id): void {
        DB::query('UPDATE `' . self::table() . '` SET resolved_at = :t WHERE id = :id AND resolved_at IS NULL', [':t' => time(), ':id' => $id]);
    }

    public static function clearResolved(): void {
        DB::query('DELETE FROM `' . self::table() . '` WHERE resolved_at IS NOT NULL');
    }
}
