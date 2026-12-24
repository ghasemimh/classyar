<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** خلاصهٔ بی‌نام بازخوردها (فقط تعداد و میانگین). کنترل دسترسی بر عهدهٔ صفحهٔ فراخواننده است. */
final class FeedbackSummary {
    private const VALID = 'e.deleted = 0 AND e.feedback_time IS NOT NULL AND e.feedback_score BETWEEN 1 AND 5';

    /** @return array{count:int,average:?float} */
    public static function forClass(int $classId): array {
        global $CFG;
        $valid = self::VALID;
        $row = DB::getRow("
            SELECT COUNT(*) AS total, AVG(e.feedback_score) AS average
            FROM {$CFG->enrollstable} e
            WHERE e.class_id = :class_id AND {$valid}
        ", [':class_id' => $classId]);
        $count = (int)($row['total'] ?? 0);
        return ['count' => $count, 'average' => $count > 0 ? round((float)$row['average'], 1) : null];
    }

    /** فقط کلاس‌هایی که حداقل یک بازخورد دارند. */
    public static function forTerm(int $termId): array {
        global $CFG;
        $valid = self::VALID;
        return DB::getAll("
            SELECT c.id AS class_id, cr.name AS course_name, u.mdl_id AS teacher_mdl_id,
                   COUNT(*) AS total, AVG(e.feedback_score) AS average
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id
            LEFT JOIN {$CFG->userstable} u ON u.id = t.user_id
            WHERE c.term_id = :term_id AND {$valid}
            GROUP BY c.id, cr.name, u.mdl_id
            ORDER BY cr.name ASC
        ", [':term_id' => $termId]);
    }

    /** مقدارهای ثبت‌شدهٔ خود دانش‌آموز برای پر کردن فرم. */
    public static function ownEntry(int $enrollId): array {
        global $CFG;
        $row = DB::getRow("
            SELECT feedback_score, feedback_description
            FROM {$CFG->enrollstable}
            WHERE id = :id AND deleted = 0
            LIMIT 1
        ", [':id' => $enrollId]);
        return [
            'score'       => (int)($row['feedback_score'] ?? 0),
            'description' => (string)($row['feedback_description'] ?? ''),
        ];
    }
}
