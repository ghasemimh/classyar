<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../models/notification.php';
require_once __DIR__ . '/logger.php';

/**
 * اعلان‌های مربوط به ثبت‌نام. بعد از موفق‌شدن عملیات صدا زده می‌شود و هرگز استثنا پرتاب نمی‌کند.
 */
final class EnrollNotifier {
    /** users.id دانش‌آموز؛ کلید students بسته به نصب user_id یا mdl_id است. */
    private static function userId(array $student): int {
        global $CFG;
        if (!empty($student['user_id'])) {
            return (int)$student['user_id'];
        }
        if (!empty($student['mdl_id'])) {
            return (int)(DB::getRow("SELECT id FROM {$CFG->userstable} WHERE mdl_id = :m LIMIT 1", [':m' => (int)$student['mdl_id']])['id'] ?? 0);
        }
        return 0;
    }

    private static function courseName(int $classId): string {
        global $CFG;
        $row = DB::getRow("SELECT cr.name FROM {$CFG->classestable} c JOIN {$CFG->coursestable} cr ON cr.id = c.course_id WHERE c.id = :id LIMIT 1", [':id' => $classId]);
        return (string)($row['name'] ?? ('کلاس #' . $classId));
    }

    private static function send(int $userId, string $title, string $body): void {
        Notification::notify($userId, $title, $body, [
            'type' => 'enroll', 'link' => 'enroll', 'sender' => (int)($_SESSION['USER']->id ?? 0),
        ]);
    }

    /** مدیر (یا مدیرِ واردشده به‌جای دانش‌آموز) برنامهٔ او را تغییر داده. */
    public static function programChanged(array $student, int $classId, bool $added): void {
        self::safe(function () use ($student, $classId, $added) {
            $name = self::courseName($classId);
            self::send(self::userId($student),
                $added ? 'کلاسی به برنامهٔ شما اضافه شد' : 'کلاسی از برنامهٔ شما حذف شد',
                $added ? "«{$name}» توسط مدرسه برای شما ثبت شد." : "«{$name}» توسط مدرسه از برنامهٔ شما برداشته شد.");
        });
    }

    /** کلاس تغییر کرده یا حذف شده: به همهٔ ثبت‌نام‌شده‌ها. */
    public static function classChanged(int $classId, bool $deleted = false): void {
        self::safe(function () use ($classId, $deleted) {
            global $CFG;
            $name = self::courseName($classId);
            $students = DB::getAll("SELECT s.* FROM {$CFG->enrollstable} e JOIN {$CFG->studentstable} s ON s.id = e.student_id
                WHERE e.class_id = :c AND e.deleted = 0", [':c' => $classId]);
            foreach ($students as $s) {
                self::send(self::userId($s),
                    $deleted ? 'یکی از کلاس‌های شما حذف شد' : 'یکی از کلاس‌های شما تغییر کرد',
                    $deleted ? "کلاس «{$name}» حذف شد. برنامهٔ خود را بررسی کنید." : "زنگ، مکان، معلم یا درس کلاس «{$name}» تغییر کرد. برنامهٔ خود را بررسی کنید.");
            }
        });
    }

    /** دوره/سطح/کوانتایل (موثر بر زمان و کلاس‌های ثبت‌نام) عوض شده. */
    public static function profileChanged(array $student): void {
        self::safe(function () use ($student) {
            self::send(self::userId($student), 'شرایط ثبت‌نام شما به‌روزرسانی شد', 'زمان یا کلاس‌های قابل انتخاب ممکن است تغییر کرده باشد.');
        });
    }

    private static function safe(callable $fn): void {
        try {
            $fn();
        } catch (Throwable $e) {
            Logger::warning('enroll notification failed: ' . $e->getMessage(), 'notification');
        }
    }
}
