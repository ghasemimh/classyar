<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** درخواست مجوز پیش‌نیاز: برای هر (دانش‌آموز، کلاس) یک ردیف. */
class PrerequisiteRequest {
    private static function table(): string {
        global $CFG;
        return (string)($CFG->prerequisiterequeststable ?? 'prerequisite_requests');
    }

    /** @return string[] کلیدهای ذخیره‌شده در ردیف */
    public static function keys(?array $row): array {
        $keys = json_decode((string)($row['missing'] ?? ''), true);
        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }

    public static function find(int $studentId, int $classId): ?array {
        $row = DB::getRow('SELECT * FROM ' . self::table() . ' WHERE student_id = :s AND class_id = :c LIMIT 1',
            [':s' => $studentId, ':c' => $classId]);
        return is_array($row) ? $row : null;
    }

    /** کلیدهای مجازشده؛ اگر جدول در دسترس نباشد هیچ مجوزی فرض نمی‌شود. @return string[] */
    public static function approvedKeys(int $studentId, int $classId, int $termId): array {
        try {
            $row = self::find($studentId, $classId);
        } catch (Throwable $e) {
            Logger::exception($e, 'PrerequisiteRequest::approvedKeys');
            return [];
        }
        if (!$row || $row['status'] !== 'approved' || (int)$row['term_id'] !== $termId) {
            return [];
        }
        return self::keys($row);
    }

    /** @return array<int,array> شناسهٔ کلاس ← ردیف */
    public static function forStudent(int $studentId, int $termId): array {
        try {
            $rows = DB::getAll('SELECT * FROM ' . self::table() . ' WHERE student_id = :s AND term_id = :t',
                [':s' => $studentId, ':t' => $termId]);
        } catch (Throwable $e) {
            Logger::exception($e, 'PrerequisiteRequest::forStudent');
            return [];
        }
        return array_column($rows, null, 'class_id');
    }

    /** ساخت یا بازنشانی ردیف به «در انتظار». */
    public static function submit(int $studentId, int $classId, int $termId, array $keys, string $note): int {
        $data = [
            'term_id' => $termId,
            'status' => 'pending',
            'missing' => json_encode(array_values($keys)),
            'note' => mb_substr(trim($note), 0, 500),
            'requested_at' => time(),
            'decided_by' => null,
            'decided_at' => null,
            'decision_note' => '',
        ];
        $row = self::find($studentId, $classId);
        if ($row) {
            DB::update(self::table(), $data, '`id` = ' . (int)$row['id']);
            return (int)$row['id'];
        }
        return (int)DB::insert(self::table(), ['student_id' => $studentId, 'class_id' => $classId] + $data);
    }

    /** اتمی: فقط همان درخواستی که مدیر دیده و هنوز در انتظار است. */
    public static function decide(int $id, int $seenRequestedAt, string $status, int $adminId, string $note): bool {
        return DB::query('UPDATE ' . self::table() . "
            SET status = :st, decided_by = :by, decided_at = :at, decision_note = :note
            WHERE id = :id AND status = 'pending' AND requested_at = :seen", [
            ':st' => $status === 'approved' ? 'approved' : 'rejected',
            ':by' => $adminId,
            ':at' => time(),
            ':note' => mb_substr(trim($note), 0, 500),
            ':id' => $id,
            ':seen' => $seenRequestedAt,
        ])->rowCount() === 1;
    }

    public static function getWithContext(int $id): ?array {
        $rows = self::query('r.id = :id', [':id' => $id]);
        return $rows[0] ?? null;
    }

    /** درخواست‌های در انتظار، قدیمی‌ترین اول. */
    public static function pending(int $limit = 100): array {
        try {
            return self::query("r.status = 'pending'", [], $limit);
        } catch (Throwable $e) {
            Logger::exception($e, 'PrerequisiteRequest::pending');
            return [];
        }
    }

    private static function query(string $where, array $params, int $limit = 1): array {
        global $CFG;
        $rows = DB::getAll('SELECT r.*, cr.name AS course_name, t.name AS term_name
            FROM ' . self::table() . " r
            JOIN {$CFG->classestable} c ON c.id = r.class_id AND c.deleted = 0 AND c.term_id = r.term_id
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            JOIN {$CFG->termstable} t ON t.id = r.term_id AND t.deleted = 0
            WHERE {$where}
            ORDER BY r.requested_at ASC
            LIMIT " . max(1, $limit), $params);
        foreach ($rows as &$row) {
            $row['missing_labels'] = self::labels((int)$row['class_id'], self::keys($row));
        }
        unset($row);
        return $rows;
    }

    /** نام خوانای کلیدهای ذخیره‌شده. @return string[] */
    private static function labels(int $classId, array $keys): array {
        global $CFG;
        $texts = [];
        foreach (DB::getAll("SELECT alternative_text FROM {$CFG->prerequisitestable} WHERE class_id = :c AND deleted = 0",
            [':c' => $classId]) as $p) {
            $text = trim((string)($p['alternative_text'] ?? ''));
            $texts['t:' . sha1($text)] = $text;
        }
        $out = [];
        foreach ($keys as $key) {
            if (str_starts_with($key, 'c:')) {
                $course = DB::getRow("SELECT name FROM {$CFG->coursestable} WHERE id = :id", [':id' => (int)substr($key, 2)]);
                $out[] = (string)($course['name'] ?? ('#' . substr($key, 2)));
            } else {
                $out[] = $texts[$key] ?? 'پیش‌نیاز حذف‌شده';
            }
        }
        return $out;
    }
}
