<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/moodleSync.php';
require_once __DIR__ . '/../services/moodleDrift.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/syncErrors.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';

use Morilog\Jalali\CalendarUtils;

class Sync {
    /** عبارتی که برای حذف واقعی درس از مودل باید عیناً تایپ شود (تأیید مرحلهٔ دوم). */
    public const REMOTE_DELETE_PHRASE = 'حذف از مودل';

    private static function respond(array $data, string $redirectUrl = ''): void {
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: application/json');
            echo json_encode($data);
            exit();
        }

        if (!empty($data['msg'])) {
            Flash::set($data['msg'], !empty($data['success']) ? 'success' : 'error');
        }
        header('Location: ' . ($redirectUrl ?: '/'));
        exit();
    }

    private static function mustBeAdmin(): void {
        global $CFG, $MSG;
        if (!Auth::can('sync.manage')) {
            self::respond(['success' => false, 'msg' => $MSG->notallowed], $CFG->wwwroot . '/program');
        }
    }

    private static function mustBeGuide(): void {
        global $CFG, $MSG;
        if (!Auth::can('sync.view')) {
            self::respond(['success' => false, 'msg' => $MSG->notallowed], $CFG->wwwroot . '/program');
        }
    }

    private static function hasColumn(string $table, string $column): bool {
        $row = DB::getRow("SHOW COLUMNS FROM {$table} LIKE :column", [':column' => $column]);
        return !empty($row);
    }

    private static function getSelectedTerm(): ?array {
        $active = Term::getTerm(mode: 'active');
        if ($active) return $active;
        $all = Term::getTerm(mode: 'all');
        if (empty($all)) return null;
        return $all[0];
    }

    private static function ensureReportCategory(int $courseId): void {
        Moodle::ensureGradeCategory($courseId, 'کارنامه');
    }

    private static function buildTeacherRows(int $termId): array {
        global $CFG;
        return DB::getAll("
            SELECT
                c.id AS class_id,
                c.mdl_id AS mdl_course_id,
                cr.name AS course_name,
                t.id AS teacher_id,
                u.id AS user_id,
                u.mdl_id AS mdl_teacher_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id AND t.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = t.user_id AND u.suspend = 0
            WHERE c.deleted = 0 AND c.term_id = :term_id
            ORDER BY c.id ASC
        ", [':term_id' => $termId]);
    }

    private static function buildStudentRows(int $termId): array {
        global $CFG;
        return DB::getAll("
            SELECT
                e.id AS enroll_id,
                e.class_id AS class_id,
                c.mdl_id AS mdl_course_id,
                cr.name AS course_name,
                s.id AS student_id,
                u.id AS user_id,
                u.mdl_id AS mdl_student_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            JOIN {$CFG->studentstable} s ON s.id = e.student_id AND s.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = s.user_id AND u.suspend = 0
            WHERE e.deleted = 0 AND c.term_id = :term_id
            ORDER BY e.class_id ASC, s.id ASC
        ", [':term_id' => $termId]);
    }

    private static function buildRemoteEnrolMap(array $courseIds): array {
        $map = [];
        foreach ($courseIds as $courseId) {
            $courseId = (int)$courseId;
            if ($courseId <= 0) continue;
            try {
                $users = Moodle::getEnrolledUsers($courseId);
                foreach ($users as $u) {
                    $uid = (int)($u['id'] ?? 0);
                    if ($uid > 0) {
                        $map[$courseId][$uid] = true;
                    }
                }
            } catch (Throwable $e) {
                // keep empty map for this course
            }
        }
        return $map;
    }

    private static function syncCourseByClassId(int $classId, array $term): array {
        global $CFG;
        $classes = MoodleSync::getDecoratedClasses((int)$term['id']);
        $classRow = null;
        foreach ($classes as $row) {
            if ((int)$row['id'] === $classId) {
                $classRow = $row;
                break;
            }
        }
        if (!$classRow) {
            return ['success' => false, 'msg' => 'کلاس پیدا نشد'];
        }

        $mdlCategoryId = (int)($term['mdl_id'] ?? 0);
        if ($mdlCategoryId <= 0) {
            return ['success' => false, 'msg' => 'شناسه دسته‌بندی مودل برای ترم تنظیم نشده است'];
        }

        $payload = MoodleSync::buildMoodleCoursePayload($classRow, $term);
        $payload['categoryid'] = $mdlCategoryId;
        $payload['visible'] = 1;

        $byCategory = Moodle::getCoursesByField('category', (string)$mdlCategoryId);
        $courses = $byCategory['courses'] ?? [];
        $moodleById = [];
        $moodleByIdNumber = [];
        foreach ($courses as $mc) {
            if (!empty($mc['id'])) $moodleById[(int)$mc['id']] = $mc;
            if (!empty($mc['idnumber'])) $moodleByIdNumber[(string)$mc['idnumber']] = $mc;
        }

        $existing = null;
        $classMdlId = (int)($classRow['mdl_id'] ?? 0);
        if ($classMdlId > 0 && isset($moodleById[$classMdlId])) {
            $existing = $moodleById[$classMdlId];
        } elseif (!empty($payload['idnumber']) && isset($moodleByIdNumber[$payload['idnumber']])) {
            $existing = $moodleByIdNumber[$payload['idnumber']];
        }

        if ($existing) {
            MoodleSync::assertShortnameAvailable((string)$payload['shortname'], (int)$existing['id']);
            Moodle::updateCourse([
                'id' => (int)$existing['id'],
                'fullname' => $payload['fullname'],
                'shortname' => $payload['shortname'],
                'idnumber' => $payload['idnumber'],
                'startdate' => (int)$payload['startdate'],
                'enddate' => (int)$payload['enddate'],
                'categoryid' => (int)$payload['categoryid'],
                'visible' => 1
            ]);
            DB::query("UPDATE {$CFG->classestable} SET mdl_id = :mdl_id WHERE id = :id", [
                ':mdl_id' => (int)$existing['id'],
                ':id' => $classId
            ]);
            try {
                self::ensureReportCategory((int)$existing['id']);
            } catch (Throwable $e) {
                Logger::exception($e, 'Sync::syncCourseByClassId');
                return [
                    'success' => false,
                    'msg' => 'درس در مودل بروزرسانی شد اما ساخت کارنامه ناموفق بود: ' . $e->getMessage(),
                    'mdl_id' => (int)$existing['id']
                ];
            }
            return ['success' => true, 'msg' => 'درس در مودل بروزرسانی شد', 'mdl_id' => (int)$existing['id']];
        }

        MoodleSync::assertShortnameAvailable((string)$payload['shortname'], 0);
        $newId = Moodle::createCourse($payload);
        DB::query("UPDATE {$CFG->classestable} SET mdl_id = :mdl_id WHERE id = :id", [
            ':mdl_id' => (int)$newId,
            ':id' => $classId
        ]);
        try {
            self::ensureReportCategory((int)$newId);
        } catch (Throwable $e) {
            Logger::exception($e, 'Sync::syncCourseByClassId');
            return [
                'success' => false,
                'msg' => 'درس در مودل ایجاد شد اما ساخت کارنامه ناموفق بود: ' . $e->getMessage(),
                'mdl_id' => (int)$newId
            ];
        }
        return ['success' => true, 'msg' => 'درس در مودل ایجاد شد', 'mdl_id' => (int)$newId];
    }

    private static function syncTeacherByClassId(int $classId): array {
        global $CFG, $MDL;
        $row = DB::getRow("
            SELECT c.id AS class_id, c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_teacher_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id AND t.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = t.user_id AND u.suspend = 0
            WHERE c.id = :class_id AND c.deleted = 0
            LIMIT 1
        ", [':class_id' => $classId]);

        if (!$row) return ['success' => false, 'msg' => 'رابطه معلم/کلاس پیدا نشد'];
        $courseId = (int)($row['mdl_course_id'] ?? 0);
        $teacherId = (int)($row['mdl_teacher_id'] ?? 0);
        if ($courseId <= 0 || $teacherId <= 0) return ['success' => false, 'msg' => 'شناسه مودل درس یا معلم ناقص است'];

        $teacherRoleId = (int)($MDL->teacherRoleId ?? 3);
        [$sent, $failed, $sampleError] = MoodleSync::enrolmentsWithFallback([[
            'roleid' => $teacherRoleId,
            'userid' => $teacherId,
            'courseid' => $courseId
        ]]);

        if ($sent > 0) return ['success' => true, 'msg' => 'معلم با مودل سینک شد'];
        return ['success' => false, 'msg' => $sampleError ?: 'سینک معلم ناموفق بود'];
    }

    private static function syncStudentByEnrollId(int $enrollId): array {
        global $CFG, $MDL;
        $row = DB::getRow("
            SELECT e.id AS enroll_id, c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_student_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->studentstable} s ON s.id = e.student_id AND s.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = s.user_id AND u.suspend = 0
            WHERE e.id = :enroll_id AND e.deleted = 0
            LIMIT 1
        ", [':enroll_id' => $enrollId]);

        if (!$row) return ['success' => false, 'msg' => 'ثبت‌نام پیدا نشد'];
        $courseId = (int)($row['mdl_course_id'] ?? 0);
        $studentId = (int)($row['mdl_student_id'] ?? 0);
        if ($courseId <= 0 || $studentId <= 0) return ['success' => false, 'msg' => 'شناسه مودل درس یا دانش‌آموز ناقص است'];

        $studentRoleId = (int)($MDL->studentRoleId ?? 5);
        [$sent, $failed, $sampleError] = MoodleSync::enrolmentsWithFallback([[
            'roleid' => $studentRoleId,
            'userid' => $studentId,
            'courseid' => $courseId
        ]]);

        if ($sent > 0) return ['success' => true, 'msg' => 'دانش‌آموز با مودل سینک شد'];
        return ['success' => false, 'msg' => $sampleError ?: 'سینک دانش‌آموز ناموفق بود'];
    }

    private static function deleteCourseLink(int $classId, bool $remoteDelete = false): array {
        global $CFG;
        $row = DB::getRow("SELECT id, mdl_id FROM {$CFG->classestable} WHERE id = :id AND deleted = 0 LIMIT 1", [':id' => $classId]);
        if (!$row) return ['success' => false, 'msg' => 'کلاس پیدا نشد'];

        $mdlId = (int)($row['mdl_id'] ?? 0);
        if ($remoteDelete) {
            if ($mdlId <= 0) {
                return ['success' => false, 'msg' => 'این کلاس به درسی در مودل متصل نیست'];
            }
            $result = Moodle::deleteCourses([$mdlId]);
            // مودل شکست حذف را به‌صورت warnings برمی‌گرداند، نه خطا؛ در این حالت اتصال حفظ می‌شود.
            if (!empty($result['warnings'])) {
                $warning = (string)($result['warnings'][0]['message'] ?? 'خطای نامشخص');
                return ['success' => false, 'msg' => 'مودل درس را حذف نکرد: ' . $warning];
            }
        }
        DB::query("UPDATE {$CFG->classestable} SET mdl_id = NULL WHERE id = :id", [':id' => $classId]);
        return ['success' => true, 'msg' => $remoteDelete
            ? 'درس از مودل حذف و اتصال آن قطع شد'
            : 'اتصال درس با کلاسیار قطع شد؛ خود درس در مودل باقی است'];
    }

    private static function deleteTeacherEnroll(int $classId): array {
        global $CFG;
        $row = DB::getRow("
            SELECT c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_teacher_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id AND t.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = t.user_id AND u.suspend = 0
            WHERE c.id = :class_id AND c.deleted = 0
            LIMIT 1
        ", [':class_id' => $classId]);

        if (!$row) return ['success' => false, 'msg' => 'رابطه معلم/کلاس پیدا نشد'];
        $courseId = (int)($row['mdl_course_id'] ?? 0);
        $teacherId = (int)($row['mdl_teacher_id'] ?? 0);
        if ($courseId <= 0 || $teacherId <= 0) return ['success' => false, 'msg' => 'شناسه مودل درس یا معلم ناقص است'];

        Moodle::unenrolUsers([[
            'userid' => $teacherId,
            'courseid' => $courseId
        ]]);
        return ['success' => true, 'msg' => 'معلم از درس مودل حذف شد'];
    }

    private static function deleteStudentEnroll(int $enrollId): array {
        global $CFG;
        $row = DB::getRow("
            SELECT c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_student_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->studentstable} s ON s.id = e.student_id AND s.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = s.user_id AND u.suspend = 0
            WHERE e.id = :enroll_id AND e.deleted = 0
            LIMIT 1
        ", [':enroll_id' => $enrollId]);

        if (!$row) return ['success' => false, 'msg' => 'ثبت‌نام پیدا نشد'];
        $courseId = (int)($row['mdl_course_id'] ?? 0);
        $studentId = (int)($row['mdl_student_id'] ?? 0);
        if ($courseId <= 0 || $studentId <= 0) return ['success' => false, 'msg' => 'شناسه مودل درس یا دانش‌آموز ناقص است'];

        Moodle::unenrolUsers([[
            'userid' => $studentId,
            'courseid' => $courseId
        ]]);
        return ['success' => true, 'msg' => 'دانش‌آموز از درس مودل حذف شد'];
    }

    private const DRIFT_PER_PAGE = 20;

    public static function drift($request) {
        global $CFG;
        self::mustBeGuide();

        $term = self::getSelectedTerm();
        $courses = $term ? MoodleDrift::linkedCourses((int)$term['id']) : [];
        $pages = max(1, (int)ceil(count($courses) / self::DRIFT_PER_PAGE));
        $page = min($pages, max(1, (int)($request['get']['page'] ?? 1)));
        $slice = array_slice($courses, ($page - 1) * self::DRIFT_PER_PAGE, self::DRIFT_PER_PAGE);

        $items = [];
        $unreachable = 0;
        $checked = 0;
        foreach ($slice as $course) {
            // با قطع مودل، برای هر درس تا پایان مهلت منتظر نمی‌مانیم.
            if ($unreachable >= 3) {
                break;
            }
            $checked++;
            $users = [];
            $error = '';
            try {
                $users = MoodleDrift::inspect((int)$course['mdl_course_id']);
                $unreachable = 0;
            } catch (Throwable $e) {
                Logger::exception($e, 'Sync::drift');
                $unreachable = $e instanceof MoodleUnavailableException ? $unreachable + 1 : 0;
                $error = $e->getMessage();
            }
            $deleted = (int)$course['active_classes'] === 0;
            if ($users || $error !== '' || $deleted) {
                $items[] = [
                    'course_id' => (int)$course['mdl_course_id'],
                    'name' => (string)($course['course_name'] ?? ''),
                    'deleted' => $deleted,
                    'users' => $users,
                    'error' => $error,
                ];
            }
        }
        $notChecked = count($slice) - $checked;
        $subtitle = 'پیگیری اختلاف با مودل';
        return View::render('sync/drift', get_defined_vars());
    }

    public static function driftUnenrol($request) {
        global $CFG;
        self::mustBeAdmin();

        $courseId = (int)($request['post']['course_id'] ?? 0);
        $userId = (int)($request['post']['user_id'] ?? 0);
        $back = $CFG->wwwroot . '/sync/drift?page=' . max(1, (int)($request['post']['page'] ?? 1));

        // فقط درسِ کلاسیار و فقط کاربری که همین حالا هم «اضافه» است.
        $linked = DB::getRow("SELECT id FROM {$CFG->classestable} WHERE mdl_id = :course LIMIT 1", [':course' => $courseId]);
        if ($courseId <= 0 || $userId <= 0 || !$linked) {
            self::respond(['success' => false, 'msg' => 'درخواست نامعتبر است.'], $back);
        }

        try {
            $match = array_filter(MoodleDrift::inspect($courseId), fn($u) => $u['user_id'] === $userId && $u['removable']);
            if (!$match) {
                self::respond(['success' => false, 'msg' => 'این کاربر دیگر جزو موارد قابل حذف نیست.'], $back);
            }
            Moodle::unenrolUsers([['userid' => $userId, 'courseid' => $courseId]]);
            // حذف دستی، عضویت‌های خودثبت‌نامی یا گروهی مودل را برنمی‌دارد؛ نتیجه را دوباره می‌خوانیم.
            $still = array_filter((array)Moodle::getEnrolledUsers($courseId), fn($m) => (int)($m['id'] ?? 0) === $userId);
        } catch (Throwable $e) {
            Logger::exception($e, 'Sync::driftUnenrol');
            self::respond(['success' => false, 'msg' => 'حذف عضویت تأیید نشد: ' . $e->getMessage()], $back);
        }

        if ($still) {
            self::respond(['success' => false, 'msg' => 'کاربر هنوز در درس است (روش عضویت دیگری دارد)؛ در مودل بررسی کنید.'], $back);
        }
        ActivityLog::record('sync.drift_unenrol', 'mdl_course', $courseId, 'حذف عضویت اضافه در مودل', ['mdl_user_id' => $userId]);
        self::respond(['success' => true, 'msg' => 'عضویت در مودل حذف شد.'], $back);
    }

    public static function index($request) {
        global $CFG;
        self::mustBeGuide();
        $subtitle = 'همگام‌سازی مودل';
        return View::render('sync/index', get_defined_vars());
    }

    public static function data($request) {
        global $CFG;
        self::mustBeGuide();

        if (!self::hasColumn($CFG->classestable, 'mdl_id') || !self::hasColumn($CFG->termstable, 'mdl_id')) {
            self::respond(['success' => false, 'msg' => 'فیلد mdl_id در جداول لازم موجود نیست'], $CFG->wwwroot . '/sync');
        }

        $term = self::getSelectedTerm();
        if (!$term) {
            self::respond(['success' => false, 'msg' => 'ترم پیدا نشد'], $CFG->wwwroot . '/sync');
        }
        $termId = (int)$term['id'];
        $categoryId = (int)($term['mdl_id'] ?? 0);

        $classes = MoodleSync::getDecoratedClasses($termId);
        $moodleById = [];
        if ($categoryId > 0) {
            try {
                $catData = Moodle::getCoursesByField('category', (string)$categoryId);
                foreach (($catData['courses'] ?? []) as $mc) {
                    if (!empty($mc['id'])) {
                        $moodleById[(int)$mc['id']] = $mc;
                    }
                }
                SyncErrors::resolve('course', 'fetch', 0);
            } catch (Throwable $e) {
                // keep empty
                SyncErrors::record('course', 'fetch', 0, $e->getMessage());
            }
        }

        $courseRows = [];
        foreach ($classes as $row) {
            $payload = MoodleSync::buildMoodleCoursePayload($row, $term);
            $mdlCourseId = (int)($row['mdl_id'] ?? 0);
            $isSynced = $mdlCourseId > 0 && isset($moodleById[$mdlCourseId]);
            $reason = '';
            if (!$isSynced) {
                if ($categoryId <= 0) $reason = 'شناسه دسته‌بندی مودل برای ترم تنظیم نشده است';
                elseif ($mdlCourseId <= 0) $reason = 'هنوز به مودل متصل نشده';
                else $reason = 'شناسه مودل در دسته‌بندی ترم پیدا نشد';
            }
            $courseRows[] = [
                'id' => (int)$row['id'],
                'course_name' => (string)($payload['fullname'] ?? ''),
                'local_course_name' => (string)($row['course_name'] ?? ''),
                'shortname' => (string)($payload['shortname'] ?? ''),
                'idnumber' => (string)($payload['idnumber'] ?? ''),
                'mdl_course_id' => $mdlCourseId,
                'status' => $isSynced ? 'synced' : 'unsynced',
                'reason' => $reason,
                'time' => (string)($row['time'] ?? '')
            ];
        }

        $mdlNameMap = [];
        foreach ((Moodle::getUser(mode: 'all') ?: []) as $mu) {
            $mid = (int)($mu['id'] ?? 0);
            if ($mid > 0) {
                $mdlNameMap[$mid] = trim((string)($mu['firstname'] ?? '') . ' ' . (string)($mu['lastname'] ?? ''));
            }
        }

        $teacherRowsRaw = self::buildTeacherRows($termId);
        $studentRowsRaw = self::buildStudentRows($termId);
        $allCourseIds = array_values(array_unique(array_map(fn($r) => (int)($r['mdl_course_id'] ?? 0), array_merge($teacherRowsRaw, $studentRowsRaw))));
        $enrolMap = self::buildRemoteEnrolMap($allCourseIds);

        $teacherRows = [];
        foreach ($teacherRowsRaw as $row) {
            $courseId = (int)($row['mdl_course_id'] ?? 0);
            $userId = (int)($row['mdl_teacher_id'] ?? 0);
            $isSynced = ($courseId > 0 && $userId > 0 && !empty($enrolMap[$courseId][$userId]));
            $reason = '';
            if (!$isSynced) {
                $reason = ($courseId <= 0 || $userId <= 0) ? 'شناسه مودل ناقص است' : 'در درس مودل ثبت نشده';
            }
            $teacherRows[] = [
                'id' => (int)$row['class_id'],
                'class_id' => (int)$row['class_id'],
                'teacher_id' => (int)$row['teacher_id'],
                'mdl_teacher_id' => $userId,
                'teacher_name' => $mdlNameMap[$userId] ?? ('معلم #' . $userId),
                'mdl_course_id' => $courseId,
                'course_name' => (string)($row['course_name'] ?? ''),
                'status' => $isSynced ? 'synced' : 'unsynced',
                'reason' => $reason
            ];
        }

        $studentRows = [];
        foreach ($studentRowsRaw as $row) {
            $courseId = (int)($row['mdl_course_id'] ?? 0);
            $userId = (int)($row['mdl_student_id'] ?? 0);
            $isSynced = ($courseId > 0 && $userId > 0 && !empty($enrolMap[$courseId][$userId]));
            $reason = '';
            if (!$isSynced) {
                $reason = ($courseId <= 0 || $userId <= 0) ? 'شناسه مودل ناقص است' : 'در درس مودل ثبت نشده';
            }
            $studentRows[] = [
                'id' => (int)$row['enroll_id'],
                'enroll_id' => (int)$row['enroll_id'],
                'class_id' => (int)$row['class_id'],
                'student_id' => (int)$row['student_id'],
                'mdl_student_id' => $userId,
                'student_name' => $mdlNameMap[$userId] ?? ('دانش‌آموز #' . $userId),
                'mdl_course_id' => $courseId,
                'course_name' => (string)($row['course_name'] ?? ''),
                'status' => $isSynced ? 'synced' : 'unsynced',
                'reason' => $reason
            ];
        }

        self::respond([
            'success' => true,
            'term' => [
                'id' => $termId,
                'name' => (string)($term['name'] ?? ''),
                'mdl_id' => $categoryId
            ],
            'rows' => [
                'courses' => $courseRows,
                'teachers' => $teacherRows,
                'students' => $studentRows
            ]
        ], $CFG->wwwroot . '/sync');
    }

    public static function run($request) {
        global $CFG;
        self::mustBeAdmin();
        $kind = trim((string)($request['post']['kind'] ?? ''));
        $id = (int)($request['post']['id'] ?? 0);
        $term = self::getSelectedTerm();

        if (!$kind || $id <= 0) {
            self::respond(['success' => false, 'msg' => 'پارامترهای ورودی نامعتبر است'], $CFG->wwwroot . '/sync');
        }

        $lock = OpLock::acquire('moodle-sync');
        if (is_string($lock)) {
            self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/sync');
        }

        try {
            if ($kind === 'course') {
                if (!$term) throw new Exception('ترم پیدا نشد');
                $res = self::syncCourseByClassId($id, $term);
            } elseif ($kind === 'teacher') {
                $res = self::syncTeacherByClassId($id);
            } elseif ($kind === 'student') {
                $res = self::syncStudentByEnrollId($id);
            } else {
                throw new Exception('نوع عملیات نامعتبر است');
            }
            SyncErrors::track($kind, 'sync', $id, $res);
            ActivityLog::record('sync.run', $kind, $id, (string)($res['msg'] ?? ''), ['ok' => !empty($res['success'])]);
            self::respond($res, $CFG->wwwroot . '/sync');
        } catch (Throwable $e) {
            Logger::exception($e, 'Sync::run');
            if (isset(SyncErrors::KINDS[$kind])) {
                SyncErrors::record($kind, 'sync', $id, $e->getMessage());
            }
            self::respond(['success' => false, 'msg' => $e->getMessage()], $CFG->wwwroot . '/sync');
        }
    }

    public static function runBulk($request) {
        global $CFG;
        self::mustBeAdmin();
        $kind = trim((string)($request['post']['kind'] ?? ''));
        $ids = $request['post']['ids'] ?? [];
        if (!is_array($ids)) $ids = [$ids];
        $ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));

        if (!$kind || empty($ids)) {
            self::respond(['success' => false, 'msg' => 'پارامترهای ورودی نامعتبر است'], $CFG->wwwroot . '/sync');
        }

        $lock = OpLock::acquire('moodle-sync');
        if (is_string($lock)) {
            self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/sync');
        }

        $ok = 0;
        $fail = 0;
        $sample = '';
        $term = self::getSelectedTerm();

        foreach ($ids as $id) {
            try {
                if ($kind === 'course') {
                    if (!$term) throw new Exception('ترم پیدا نشد');
                    $res = self::syncCourseByClassId($id, $term);
                } elseif ($kind === 'teacher') {
                    $res = self::syncTeacherByClassId($id);
                } elseif ($kind === 'student') {
                    $res = self::syncStudentByEnrollId($id);
                } else {
                    throw new Exception('نوع عملیات نامعتبر است');
                }
                SyncErrors::track($kind, 'sync', $id, $res);
                if (!empty($res['success'])) $ok++;
                else {
                    $fail++;
                    if ($sample === '') $sample = (string)($res['msg'] ?? 'ناموفق');
                }
            } catch (Throwable $e) {
                $fail++;
                if ($sample === '') $sample = $e->getMessage();
                if (isset(SyncErrors::KINDS[$kind])) SyncErrors::record($kind, 'sync', $id, $e->getMessage());
            }
        }

        ActivityLog::record('sync.run', null, null, 'همگام‌سازی گروهی', ['kind' => $kind, 'ok' => $ok, 'fail' => $fail]);
        $kindTitle = $kind === 'course' ? 'دروس' : ($kind === 'teacher' ? 'معلمان' : 'دانش‌آموزان');
        $msg = "سینک {$kindTitle} انجام شد | موفق: {$ok} | ناموفق: {$fail}";
        if ($sample !== '') $msg .= " | نمونه خطا: {$sample}";
        self::respond(['success' => ($ok > 0 && $fail === 0), 'msg' => $msg], $CFG->wwwroot . '/sync');
    }

    public static function delete($request) {
        global $CFG;
        self::mustBeAdmin();
        $kind = trim((string)($request['post']['kind'] ?? ''));
        $ids = $request['post']['ids'] ?? [];
        if (!is_array($ids)) $ids = [$ids];
        $singleId = (int)($request['post']['id'] ?? 0);
        if ($singleId > 0) $ids[] = $singleId;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        $remote = (int)($request['post']['remote'] ?? 0) === 1;

        if (!$kind || empty($ids)) {
            self::respond(['success' => false, 'msg' => 'پارامترهای ورودی نامعتبر است'], $CFG->wwwroot . '/sync');
        }

        if ($kind === 'course' && $remote
            && trim((string)($request['post']['confirm_phrase'] ?? '')) !== self::REMOTE_DELETE_PHRASE) {
            self::respond(['success' => false, 'msg' => 'حذف درس از مودل تأیید نشد؛ چیزی حذف نشد.'], $CFG->wwwroot . '/sync');
        }

        $ok = 0;
        $fail = 0;
        $lastMsg = '';

        foreach ($ids as $id) {
            try {
                if ($kind === 'course') {
                    $res = self::deleteCourseLink($id, $remote);
                } elseif ($kind === 'teacher') {
                    $res = self::deleteTeacherEnroll($id);
                } elseif ($kind === 'student') {
                    $res = self::deleteStudentEnroll($id);
                } else {
                    throw new Exception('نوع عملیات نامعتبر است');
                }
                SyncErrors::track($kind, 'delete', $id, $res);
                if (!empty($res['success'])) {
                    SyncErrors::resolve($kind, 'sync', $id);
                    $ok++;
                    $lastMsg = (string)($res['msg'] ?? 'حذف انجام شد');
                } else {
                    $fail++;
                    $lastMsg = (string)($res['msg'] ?? 'حذف ناموفق بود');
                }
            } catch (Throwable $e) {
                $fail++;
                $lastMsg = $e->getMessage();
                if (isset(SyncErrors::KINDS[$kind])) SyncErrors::record($kind, 'delete', $id, $e->getMessage());
            }
        }

        ActivityLog::record('sync.delete', null, null, 'حذف اتصال مودل', ['kind' => $kind, 'ids' => array_slice($ids, 0, 50), 'remote' => ($kind !== 'course' || $remote), 'ok' => $ok, 'fail' => $fail]);

        if (count($ids) === 1) {
            self::respond(['success' => $fail === 0, 'msg' => $lastMsg], $CFG->wwwroot . '/sync');
        }
        $msg = "حذف گروهی انجام شد | موفق: {$ok} | ناموفق: {$fail}";
        if ($fail > 0 && $lastMsg !== '') $msg .= " | نمونه خطا: {$lastMsg}";
        self::respond(['success' => ($ok > 0 && $fail === 0), 'msg' => $msg], $CFG->wwwroot . '/sync');
    }
}
