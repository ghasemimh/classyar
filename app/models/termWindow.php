<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** بازه‌های ثبت‌نام: پایه (term_grade_windows) و override دانش‌آموز (student_term_windows). */
require_once __DIR__ . '/../services/migrator.php';

class TermWindow {
    private static array $grade = [];
    private static array $student = [];
    private static ?bool $ready = null;

    private static function gradeTable(): string {
        global $CFG;
        return (string)($CFG->termgradewindowstable ?? 'term_grade_windows');
    }

    private static function studentTable(): string {
        global $CFG;
        return (string)($CFG->studenttermwindowstable ?? 'student_term_windows');
    }

    /** تا مهاجرت‌های 015/016 اجرا نشده‌اند، رفتار قبلی (فقط ترم) برقرار می‌ماند. */
    public static function ready(): bool {
        return self::$ready ??= Migrator::tableExists(self::gradeTable()) && Migrator::tableExists(self::studentTable());
    }

    /** @return array<int,array> کلید = پایه */
    public static function gradeWindows(int $termId): array {
        if (!self::ready()) {
            return [];
        }
        if (!isset(self::$grade[$termId])) {
            self::$grade[$termId] = [];
            foreach (DB::getAll('SELECT * FROM ' . self::gradeTable() . ' WHERE term_id = :t', [':t' => $termId]) as $r) {
                self::$grade[$termId][(int)$r['grade']] = $r;
            }
        }
        return self::$grade[$termId];
    }

    /** @return array<int,array> کلید = شناسهٔ دانش‌آموز */
    public static function studentWindows(int $termId): array {
        if (!self::ready()) {
            return [];
        }
        if (!isset(self::$student[$termId])) {
            self::$student[$termId] = [];
            foreach (DB::getAll('SELECT * FROM ' . self::studentTable() . ' WHERE term_id = :t', [':t' => $termId]) as $r) {
                self::$student[$termId][(int)$r['student_id']] = $r;
            }
        }
        return self::$student[$termId];
    }

    private static function flush(): void {
        self::$grade = [];
        self::$student = [];
    }

    /** هر دو NULL یعنی حذف ردیف (ارث‌بری از ترم). */
    public static function saveGradeWindow(int $termId, int $grade, ?int $open, ?int $close, int $userId): void {
        DB::query('DELETE FROM ' . self::gradeTable() . ' WHERE term_id = :t AND grade = :g', [':t' => $termId, ':g' => $grade]);
        if ($open !== null || $close !== null) {
            DB::query(
                'INSERT INTO ' . self::gradeTable() . ' (term_id, grade, open_time, close_time, updated_by, updated_at) VALUES (:t, :g, :o, :c, :u, :a)',
                [':t' => $termId, ':g' => $grade, ':o' => $open, ':c' => $close, ':u' => $userId, ':a' => time()]
            );
        }
        self::flush();
    }

    public static function saveStudentWindow(int $studentId, int $termId, ?int $open, ?int $close, string $batchId, string $note, int $userId): void {
        self::deleteStudentWindow($studentId, $termId);
        DB::query(
            'INSERT INTO ' . self::studentTable() . ' (student_id, term_id, open_time, close_time, batch_id, note, created_by, created_at)
             VALUES (:s, :t, :o, :c, :b, :n, :u, :a)',
            [':s' => $studentId, ':t' => $termId, ':o' => $open, ':c' => $close, ':b' => $batchId, ':n' => $note, ':u' => $userId, ':a' => time()]
        );
        self::flush();
    }

    public static function deleteStudentWindow(int $studentId, int $termId): void {
        DB::query('DELETE FROM ' . self::studentTable() . ' WHERE student_id = :s AND term_id = :t', [':s' => $studentId, ':t' => $termId]);
        self::flush();
    }
}
