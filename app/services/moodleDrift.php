<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/moodleAPI.php';

/**
 * اختلاف عضویت مودل با کلاسیار (لغو ثبت‌نام، حذف کلاس، تعویض معلم).
 * چیزی ذخیره نمی‌شود؛ هر بار از داده‌های موجود و پاسخ زندهٔ مودل محاسبه می‌شود.
 */
final class MoodleDrift {
    /** متن هشدار برای عملیاتی که به مودل منتقل نمی‌شود؛ اگر کلاس به مودل وصل نباشد خالی است. */
    public static function notice(int $mdlCourseId): string {
        if ($mdlCourseId <= 0) {
            return '';
        }
        return ' توجه: مودل خودکار تغییر نمی‌کند؛ از «همگام‌سازی مودل ← پیگیری اختلاف» بررسی کنید.';
    }

    /** درس‌های مودلِ کلاس‌های ترم، شامل کلاس‌های حذف‌شده. */
    public static function linkedCourses(int $termId): array {
        global $CFG;
        return DB::getAll("
            SELECT c.mdl_id AS mdl_course_id,
                   GROUP_CONCAT(DISTINCT cr.name SEPARATOR '، ') AS course_name,
                   SUM(CASE WHEN c.deleted = 0 THEN 1 ELSE 0 END) AS active_classes
            FROM {$CFG->classestable} c
            LEFT JOIN {$CFG->coursestable} cr ON cr.id = c.course_id
            WHERE c.term_id = :term_id AND c.mdl_id > 0
            GROUP BY c.mdl_id
            ORDER BY c.mdl_id
        ", [':term_id' => $termId]);
    }

    private static function idSet(string $sql, array $params = []): array {
        $set = [];
        foreach (DB::getAll($sql, $params) as $row) {
            $set[(int)$row['mdl_id']] = true;
        }
        return $set;
    }

    /**
     * اعضای اضافهٔ یک درس. removable یعنی کاربر در هیچ نقشی در این درس انتظار نمی‌رود.
     * خطای مودل به فراخواننده می‌رسد تا «نامشخص» از «بدون اختلاف» جدا بماند.
     * @return array<int,array{user_id:int,name:string,kind:string,removable:bool}>
     */
    public static function inspect(int $mdlCourseId): array {
        global $CFG, $MDL;
        $params = [':course' => $mdlCourseId];

        // انتظار و سابقه روی همهٔ کلاس‌های متصل به همین درس (در هر ترم) جمع می‌شود.
        $studentJoin = "
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id
            JOIN {$CFG->studentstable} s ON s.id = e.student_id
            JOIN {$CFG->userstable} u ON u.id = s.user_id
            WHERE c.mdl_id = :course AND u.mdl_id > 0";
        $expectedStudents = self::idSet("SELECT u.mdl_id {$studentJoin} AND e.deleted = 0 AND c.deleted = 0 AND s.deleted = 0", $params);
        // فقط کسی که در کلاسیار سابقهٔ ثبت‌نام دارد؛ عضوهای دستیِ مودل گزارش نمی‌شوند.
        $knownStudents = self::idSet("SELECT u.mdl_id {$studentJoin}", $params);

        $expectedTeachers = self::idSet("
            SELECT u.mdl_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id AND t.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = t.user_id
            WHERE c.mdl_id = :course AND c.deleted = 0 AND u.mdl_id > 0
        ", $params);
        $knownTeachers = self::idSet("
            SELECT u.mdl_id
            FROM {$CFG->teacherstable} t
            JOIN {$CFG->userstable} u ON u.id = t.user_id
            WHERE u.mdl_id > 0
        ");

        $members = Moodle::getEnrolledUsers($mdlCourseId);
        if (!is_array($members)) {
            throw new RuntimeException('پاسخ نامعتبر از مودل');
        }

        $studentRole = (int)($MDL->studentRoleId ?? 5);
        $teacherRole = (int)($MDL->teacherRoleId ?? 3);
        $out = [];
        $sawRoles = false;
        foreach ($members as $member) {
            $id = (int)($member['id'] ?? 0);
            $roles = array_map(fn($r) => (int)($r['roleid'] ?? 0), (array)($member['roles'] ?? []));
            $sawRoles = $sawRoles || !empty($roles);

            $kinds = [];
            if (in_array($studentRole, $roles, true) && isset($knownStudents[$id]) && !isset($expectedStudents[$id])) {
                $kinds[] = 'student';
            }
            if (in_array($teacherRole, $roles, true) && isset($knownTeachers[$id]) && !isset($expectedTeachers[$id])) {
                $kinds[] = 'teacher';
            }
            foreach ($kinds as $kind) {
                $out[] = [
                    'user_id' => $id,
                    'name' => trim((string)($member['fullname'] ?? '')) ?: ('Moodle#' . $id),
                    'kind' => $kind,
                    'removable' => !isset($expectedStudents[$id]) && !isset($expectedTeachers[$id]),
                ];
            }
        }
        if (!empty($members) && !$sawRoles) {
            throw new RuntimeException('مودل نقش اعضا را برنگرداند؛ دسترسی وب‌سرویس را بررسی کنید.');
        }
        return $out;
    }
}
