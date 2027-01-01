<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../services/input.php';

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../models/room.php';
require_once __DIR__ . '/../models/course.php';
require_once __DIR__ . '/../models/teacher.php';
require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/setting.php';
require_once __DIR__ . '/../models/class.php';
require_once __DIR__ . '/../models/prerequisite.php';
require_once __DIR__ . '/../models/enroll.php';
require_once __DIR__ . '/../services/moodleDrift.php';
require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/syncErrors.php';
require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/moodleSync.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';
use Morilog\Jalali\CalendarUtils;

class Program {
    private static function hasColumn(string $table, string $column): bool {
        $col = DB::getRow("SHOW COLUMNS FROM {$table} LIKE :column", [':column' => $column]);
        return !empty($col);
    }

    public static function syncMoodle($request) {
        global $CFG, $MSG;

        $lock = OpLock::acquire('moodle-sync');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/program');
        }

        if (!self::hasColumn($CFG->classestable, 'mdl_id')) {
            return self::respond(['success' => false, 'msg' => 'فیلد classes.mdl_id وجود ندارد.'], $CFG->wwwroot . '/program');
        }
        if (!self::hasColumn($CFG->termstable, 'mdl_id')) {
            return self::respond(['success' => false, 'msg' => 'فیلد terms.mdl_id وجود ندارد.'], $CFG->wwwroot . '/program');
        }

        $term = Term::getTerm(mode: 'active');
        if (!$term) {
            return self::respond(['success' => false, 'msg' => 'ترم فعال برای سینک پیدا نشد.'], $CFG->wwwroot . '/program');
        }
        $termId = (int)$term['id'];
        $mdlCategoryId = (int)($term['mdl_id'] ?? 0);
        if ($mdlCategoryId <= 0) {
            return self::respond(['success' => false, 'msg' => 'برای ترم فعال mdl_id تنظیم نشده است.'], $CFG->wwwroot . '/program');
        }

        try {
            if (!MoodleSync::ready()) {
                throw new Exception('ابتدا مهاجرت دیتابیس ۰۱۷ را اجرا کنید (تنظیمات ← سلامت سامانه).');
            }
            $classes = MoodleSync::plan($term);
        } catch (Throwable $e) {
            return self::respond(['success' => false, 'msg' => $e->getMessage()], $CFG->wwwroot . '/program');
        }

        if (empty($classes)) {
            return self::respond(['success' => false, 'msg' => 'کلاسی در ترم فعال پیدا نشد.'], $CFG->wwwroot . '/program');
        }

        $currentClassId = 0;   // برای نسبت‌دادن خطا به کلاس
        try {
            $coursesByCategoryData = Moodle::getCoursesByField('category', (string)$mdlCategoryId);
            $moodleCoursesInCategory = $coursesByCategoryData['courses'] ?? [];
            $moodleById = [];
            $moodleByIdNumber = [];
            foreach ($moodleCoursesInCategory as $mc) {
                if (!empty($mc['id'])) $moodleById[(int)$mc['id']] = $mc;
                if (!empty($mc['idnumber'])) $moodleByIdNumber[(string)$mc['idnumber']] = $mc;
            }

            $createdCourses = 0;
            $updatedCourses = 0;
            $matchedByIdNumber = 0;
            $unchangedCourses = 0;
            $gradeOk = 0;
            $gradeFail = 0;
            $gradeSample = '';
            $failedCourses = 0;
            $failSample = '';
            $unreachable = 0;   // قطعی‌های پشت‌سرهم مودل
            $processed = 0;

            foreach ($classes as $classRow) {
                // اگر مودل در دسترس نیست، برای هر کلاس تا پایان مهلت منتظر نمی‌مانیم.
                if ($unreachable >= 3) {
                    break;
                }
                $processed++;
                $outage = false;
                $currentClassId = (int)$classRow['id'];
                try {
                    $resolved = MoodleSync::resolve($classRow, $moodleById, $moodleByIdNumber);
                    $existing = $resolved['existing'];
                    $payload = $resolved['payload'];
                    $payload['categoryid'] = $mdlCategoryId;
                    $payload['visible'] = 1;

                    if ($existing) {
                        if ($resolved['by_idnumber']) {
                            $matchedByIdNumber++;
                        }
                        $needsUpdate =
                            ((string)($existing['fullname'] ?? '') !== (string)$payload['fullname']) ||
                            ((int)($existing['startdate'] ?? 0) !== (int)($payload['startdate'] ?? 0)) ||
                            ((int)($existing['enddate'] ?? 0) !== (int)($payload['enddate'] ?? 0));

                        // اول قفل، بعد به‌روزرسانی
                        MoodleSync::link($classRow, (int)$existing['id'], (string)$payload['shortname'], (string)$payload['idnumber']);
                        if ($needsUpdate) {
                            Moodle::updateCourse(MoodleSync::updateFields($resolved, $mdlCategoryId));
                            $updatedCourses++;
                        } else {
                            $unchangedCourses++;
                        }
                        try {
                            Moodle::ensureGradeCategory((int)$existing['id'], 'کارنامه');
                            $gradeOk++;
                            SyncErrors::resolve('course', 'sync', $currentClassId);
                        } catch (Throwable $e) {
                            SyncErrors::record('course', 'sync', $currentClassId, 'کارنامه: ' . $e->getMessage());
                            $gradeFail++;
                            if ($gradeSample === '') {
                                $gradeSample = $e->getMessage();
                            }
                        }
                        continue;
                    }

                    MoodleSync::assertShortnameAvailable((string)$payload['shortname'], 0);
                    $newId = Moodle::createCourse($payload);
                    MoodleSync::link($classRow, (int)$newId, (string)$payload['shortname'], (string)$payload['idnumber']);
                    $createdCourses++;
                    try {
                        Moodle::ensureGradeCategory((int)$newId, 'کارنامه');
                        $gradeOk++;
                        SyncErrors::resolve('course', 'sync', $currentClassId);
                    } catch (Throwable $e) {
                        SyncErrors::record('course', 'sync', $currentClassId, 'کارنامه: ' . $e->getMessage());
                        $gradeFail++;
                        if ($gradeSample === '') {
                            $gradeSample = $e->getMessage();
                        }
                    }
                } catch (Throwable $e) {
                    $outage = $e instanceof MoodleUnavailableException;
                    Logger::exception($e, 'Program::syncMoodle class ' . $currentClassId);
                    SyncErrors::record('course', 'sync', $currentClassId, $e->getMessage());
                    $failedCourses++;
                    if ($failSample === '') {
                        $failSample = 'کلاس #' . $currentClassId . ': ' . $e->getMessage();
                    }
                } finally {
                    // finally با continue هم اجرا می‌شود.
                    $unreachable = $outage ? $unreachable + 1 : 0;
                }
            }
            $currentClassId = 0;
            SyncErrors::resolve('course', 'sync', 0);
            ActivityLog::record('sync.run', 'term', $termId, 'سینک دروس ترم', ['created' => $createdCourses, 'updated' => $updatedCourses, 'failed' => $failedCourses, 'grade_fail' => $gradeFail]);

            $msg = "سینک دروس مودل انجام شد | ایجاد: {$createdCourses} | به‌روزرسانی: {$updatedCourses} | بدون تغییر: {$unchangedCourses} | مچ با idnumber: {$matchedByIdNumber}";
            if ($gradeOk > 0 || $gradeFail > 0) {
                $msg .= " | کارنامه: موفق {$gradeOk} / ناموفق {$gradeFail}";
            }
            if ($gradeFail > 0 && $gradeSample !== '') {
                $msg .= " | نمونه خطا: {$gradeSample}";
            }
            if ($failedCourses > 0) {
                $msg .= " | ناموفق: {$failedCourses} (نمونه: {$failSample})";
            }
            $notTried = count($classes) - $processed;
            if ($notTried > 0) {
                $msg .= " | مودل در دسترس نیست؛ {$notTried} کلاس بررسی نشد";
            }
            if ($gradeFail > 0 || $failedCourses > 0) {
                return self::respond(['success' => false, 'msg' => $msg], $CFG->wwwroot . '/program');
            }
            return self::respond(['success' => true, 'msg' => $msg], $CFG->wwwroot . '/program');
        } catch (Throwable $e) {
            Logger::exception($e, 'Program::syncMoodle');
            SyncErrors::record('course', 'sync', $currentClassId, $e->getMessage());
            return self::respond(['success' => false, 'msg' => 'خطا در سینک دروس مودل: ' . $e->getMessage()], $CFG->wwwroot . '/program');
        }
    }

    public static function syncMoodleTeachers($request) {
        global $CFG, $MSG, $MDL;

        $lock = OpLock::acquire('moodle-sync');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/program');
        }

        if (!self::hasColumn($CFG->classestable, 'mdl_id')) {
            return self::respond(['success' => false, 'msg' => 'فیلد classes.mdl_id وجود ندارد.'], $CFG->wwwroot . '/program');
        }

        $term = Term::getTerm(mode: 'active');
        if (!$term) {
            return self::respond(['success' => false, 'msg' => 'ترم فعال پیدا نشد.'], $CFG->wwwroot . '/program');
        }
        $termId = (int)$term['id'];

        $rows = DB::getAll("
            SELECT c.id AS class_id, c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_teacher_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id AND t.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = t.user_id AND u.suspend = 0
            WHERE c.deleted = 0 AND c.term_id = :term_id
        ", [':term_id' => $termId]);

        if (empty($rows)) {
            return self::respond(['success' => false, 'msg' => 'کلاسی برای سینک معلمان پیدا نشد.'], $CFG->wwwroot . '/program');
        }

        try {
            $teacherRoleId = (int)($MDL->teacherRoleId ?? 3);
            $enrolments = [];
            $uniq = [];
            $skipped = 0;

            foreach ($rows as $r) {
                $courseId = (int)($r['mdl_course_id'] ?? 0);
                $teacherId = (int)($r['mdl_teacher_id'] ?? 0);
                if ($courseId <= 0 || $teacherId <= 0) {
                    $skipped++;
                    continue;
                }
                $key = $teacherId . ':' . $courseId;
                if (isset($uniq[$key])) {
                    continue;
                }
                $uniq[$key] = true;
                $enrolments[] = [
                    'roleid' => $teacherRoleId,
                    'userid' => $teacherId,
                    'courseid' => $courseId
                ];
            }

            [$sent, $failed, $sampleError] = MoodleSync::enrolmentsWithFallback($enrolments);
            $totalSkipped = $skipped + $failed;
            SyncErrors::track('teacher', 'sync', 0, ['success' => $failed === 0, 'msg' => "ناموفق: {$failed} | {$sampleError}"]);
            ActivityLog::record('sync.run', 'term', $termId, 'سینک معلمان ترم', ['ok' => $sent, 'fail' => $failed, 'skipped' => $skipped]);
            $msg = "سینک معلمان انجام شد | موفق: {$sent} | رد شده: {$totalSkipped}";
            if ($sampleError !== '') {
                $msg .= " | نمونه خطا: {$sampleError}";
            }
            return self::respond(['success' => ($sent > 0 && $failed === 0), 'msg' => $msg], $CFG->wwwroot . '/program');
        } catch (Throwable $e) {
            Logger::exception($e, 'Program::syncMoodleTeachers');
            SyncErrors::record('teacher', 'sync', 0, $e->getMessage());
            return self::respond(['success' => false, 'msg' => 'خطا در سینک معلمان مودل: ' . $e->getMessage()], $CFG->wwwroot . '/program');
        }
    }

    public static function syncMoodleStudents($request) {
        global $CFG, $MSG, $MDL;

        $lock = OpLock::acquire('moodle-sync');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/program');
        }

        if (!self::hasColumn($CFG->classestable, 'mdl_id')) {
            return self::respond(['success' => false, 'msg' => 'فیلد classes.mdl_id وجود ندارد.'], $CFG->wwwroot . '/program');
        }

        $term = Term::getTerm(mode: 'active');
        if (!$term) {
            return self::respond(['success' => false, 'msg' => 'ترم فعال پیدا نشد.'], $CFG->wwwroot . '/program');
        }
        $termId = (int)$term['id'];

        $rows = DB::getAll("
            SELECT DISTINCT c.mdl_id AS mdl_course_id, u.mdl_id AS mdl_student_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->studentstable} s ON s.id = e.student_id AND s.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = s.user_id AND u.suspend = 0
            WHERE e.deleted = 0
              AND c.term_id = :term_id
        ", [':term_id' => $termId]);

        if (empty($rows)) {
            return self::respond(['success' => false, 'msg' => 'ثبت‌نامی برای سینک دانش‌آموزان پیدا نشد.'], $CFG->wwwroot . '/program');
        }

        try {
            $studentRoleId = (int)($MDL->studentRoleId ?? 5);
            $enrolments = [];
            $uniq = [];
            $skipped = 0;

            foreach ($rows as $r) {
                $courseId = (int)($r['mdl_course_id'] ?? 0);
                $studentId = (int)($r['mdl_student_id'] ?? 0);
                if ($courseId <= 0 || $studentId <= 0) {
                    $skipped++;
                    continue;
                }
                $key = $studentId . ':' . $courseId;
                if (isset($uniq[$key])) {
                    continue;
                }
                $uniq[$key] = true;
                $enrolments[] = [
                    'roleid' => $studentRoleId,
                    'userid' => $studentId,
                    'courseid' => $courseId
                ];
            }

            [$sent, $failed, $sampleError] = MoodleSync::enrolmentsWithFallback($enrolments);
            $totalSkipped = $skipped + $failed;
            SyncErrors::track('student', 'sync', 0, ['success' => $failed === 0, 'msg' => "ناموفق: {$failed} | {$sampleError}"]);
            ActivityLog::record('sync.run', 'term', $termId, 'سینک دانش‌آموزان ترم', ['ok' => $sent, 'fail' => $failed, 'skipped' => $skipped]);
            $msg = "سینک دانش‌آموزان انجام شد | موفق: {$sent} | رد شده: {$totalSkipped}";
            if ($sampleError !== '') {
                $msg .= " | نمونه خطا: {$sampleError}";
            }
            return self::respond(['success' => ($sent > 0 && $failed === 0), 'msg' => $msg], $CFG->wwwroot . '/program');
        } catch (Throwable $e) {
            Logger::exception($e, 'Program::syncMoodleStudents');
            SyncErrors::record('student', 'sync', 0, $e->getMessage());
            return self::respond(['success' => false, 'msg' => 'خطا در سینک دانش‌آموزان مودل: ' . $e->getMessage()], $CFG->wwwroot . '/program');
        }
    }

    private static function isTermActive($term) {
        if (!$term) return false;
        $now = time();
        $start = (int)($term['start'] ?? 0);
        $end = (int)($term['end'] ?? 0);
        return ($start && $end && $now >= $start && $now <= $end);
    }
    /** چیدمان در ترم جاری و آینده مجاز است؛ ترمِ پایان‌یافته نه. */
    private static function isTermOpenForPlanning($term) {
        $start = (int)($term['start'] ?? 0);
        $end = (int)($term['end'] ?? 0);
        return ($start && $end && time() <= $end);
    }

    private static function termClassOptions(int $termId): array {
        global $CFG;
        return DB::getAll(
            "SELECT c.id, c.time, c.mdl_id, cr.name AS course_name,
                    (SELECT COUNT(*) FROM {$CFG->enrollstable} e WHERE e.class_id = c.id AND e.deleted = 0) AS enrolled
             FROM {$CFG->classestable} c
             JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
             WHERE c.term_id = :t AND c.deleted = 0
             ORDER BY cr.name, c.time, c.id",
            [':t' => $termId]
        );
    }

    private static function renderTransfer(array $request, ?array $plan = null) {
        global $CFG, $MSG;
        require_once __DIR__ . '/../services/userCache.php';
        $term = Term::getContextTerm();
        if (!$term) {
            return self::respond(['success' => false, 'msg' => 'ترمی انتخاب نشده است.'], $CFG->wwwroot . '/program');
        }
        $threshold = (int)($request['get']['threshold'] ?? 0) ?: ((int)Setting::getSetting('Low Capacity Threshold') ?: 5);
        $classes = self::termClassOptions((int)$term['id']);
        $input = ($request['post'] ?? []) + ($request['get'] ?? []);
        $srcId = (int)Input::str($input['source'] ?? 0);
        $dstId = (int)Input::str($input['target'] ?? 0);
        $names = UserCache::displayMap();
        $isAdmin = Auth::hasPermission(role: 'admin');
        $editable = (int)($term['editable'] ?? 0) === 1;
        $subtitle = 'انتقال کلاس کم‌جمعیت';
        return View::render('program/transfer', get_defined_vars());
    }

    public static function transfer($request) {
        return self::renderTransfer($request);
    }

    public static function doTransfer($request) {
        global $CFG;
        require_once __DIR__ . '/../services/flash.php';
        require_once __DIR__ . '/../services/enrollNotifier.php';
        $post = $request['post'] ?? [];
        $term = Term::getContextTerm();
        $srcId = (int)Input::str($post['source'] ?? 0);
        $dstId = (int)Input::str($post['target'] ?? 0);
        $back = $CFG->wwwroot . '/program/transfer?source=' . $srcId . '&target=' . $dstId;
        // ترم از فرم هم می‌آید تا عوض‌شدن ترمِ انتخابی در تب دیگر، جای دیگری اعمال نشود.
        if (!$term || (int)$term['id'] !== (int)($post['term_id'] ?? 0) || (int)($term['editable'] ?? 0) !== 1) {
            return self::respond(['success' => false, 'msg' => 'ترم تغییر کرده یا قفل است.'], $back);
        }
        $termId = (int)$term['id'];
        $ids = Input::ids($post['ids'] ?? []);

        if (($post['action'] ?? '') !== 'execute') {
            $plan = Enroll::transferPlan($termId, $srcId, $dstId, null);
            if (isset($plan['error'])) {
                return self::respond(['success' => false, 'msg' => $plan['error']], $back);
            }
            if ($ids) {   // پیش‌نمایش دوباره برای انتخاب‌شده‌ها (ظرفیت به ترتیب همین فهرست)
                $plan = Enroll::transferPlan($termId, $srcId, $dstId, $ids);
            }
            return self::renderTransfer($request, $plan);
        }

        if (!$ids) {
            return self::respond(['success' => false, 'msg' => 'دانش‌آموزی انتخاب نشده است.'], $back);
        }
        $lock = OpLock::acquire('class-transfer');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $back);
        }
        $confirmed = Auth::hasPermission(role: 'admin') && ($post['admin_confirm'] ?? '') === '1';
        $result = Enroll::transferStudents($termId, $srcId, $dstId, $ids, Input::str($post['signature'] ?? ''), $confirmed);
        if (!empty($result['success'])) {
            $plan = $result['plan'];
            $overrides = [];
            foreach ($plan['rows'] as $sid => $row) {
                if ($row['violations']) {
                    $overrides[$sid] = array_keys($row['violations']);
                }
            }
            foreach (array_chunk($ids, 40) as $chunk) {
                ActivityLog::record('program.transfer', 'class', $srcId, 'انتقال دانش‌آموزان بین کلاس‌ها', [
                    'term_id' => $termId, 'from' => $srcId, 'to' => $dstId, 'cross_course' => $plan['cross'],
                    'students' => $chunk, 'overrides' => array_intersect_key($overrides, array_flip($chunk)),
                ]);
            }
            foreach ($plan['rows'] as $row) {
                EnrollNotifier::programChanged($row['student'], $srcId, false);
                EnrollNotifier::programChanged($row['student'], $dstId, true);
            }
            $result['msg'] .= MoodleDrift::notice((int)($plan['src']['mdl_id'] ?? 0))
                . ' ثبت‌نام مقصد در مودل با همگام‌سازی دانش‌آموزان اعمال می‌شود.';
        }
        return self::respond($result, $back);
    }

    private static function respond($data, $redirectUrl) {
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode($data);
            exit();
        }
        if (!empty($data['msg'])) {
            $type = (!empty($data['success']) && $data['success']) ? 'success' : 'error';
            Flash::set($data['msg'], $type);
        }
        $redirectUrl = preg_replace('/([?&])msg=[^&]*(&?)/', '$1', (string)$redirectUrl);
        $redirectUrl = str_replace(['?&', '&&'], ['?', '&'], $redirectUrl);
        $redirectUrl = rtrim($redirectUrl, '?&');
        header("Location: $redirectUrl");
        exit();
    }

    public static function index($request) {
        global $CFG, $MSG;


        $terms = Term::getTerm(mode: 'all');
        $activeTerm = Term::getTerm(mode: 'active');
        $activeTermId = $activeTerm ? (int)$activeTerm['id'] : null;
        $courses = Course::getCourse(mode: 'all');
        $rooms = Room::getRoom(mode: 'all');
        $teachers = Teacher::getTeacher(mode: 'all');
        $users = User::getUser(mode: 'all');
        $Mdl_users = Moodle::getUser(mode: 'all');
        $timesInfo = Setting::timesInfo();
        $times = $timesInfo['times'] ?? [];

        $classes = SchoolClass::getAll();
        $enrollRows = DB::getAll("
            SELECT e.class_id, COUNT(*) AS cnt
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            WHERE e.deleted = 0
            GROUP BY e.class_id
        ");
        $enrollCountMap = [];
        foreach ($enrollRows as $row) {
            $enrollCountMap[(int)($row['class_id'] ?? 0)] = (int)($row['cnt'] ?? 0);
        }
        foreach ($classes as &$class) {
            $classId = (int)($class['id'] ?? 0);
            $seat7 = max(0, (int)($class['seat7'] ?? 0));
            $seat8 = max(0, (int)($class['seat8'] ?? 0));
            $seat9 = max(0, (int)($class['seat9'] ?? 0));
            $class['enrolled_count'] = (int)($enrollCountMap[$classId] ?? 0);
            $class['seat_total'] = $seat7 + $seat8 + $seat9;
        }
        unset($class);

        $lowCapacityThresholdDefault = (int)($request['get']['low_threshold'] ?? 0);
        if ($lowCapacityThresholdDefault <= 0) {
            $lowCapacityThresholdDefault = (int)Setting::getSetting('Low Capacity Threshold');
        }
        if ($lowCapacityThresholdDefault <= 0) {
            $lowCapacityThresholdDefault = 5;
        }

        $prereqs = Prerequisite::getAll();
        $subtitle = 'چیدمان';

        return View::render('program/index', get_defined_vars());
    }

    public static function store($request) {
        global $CFG, $MSG;

        $post = $request['post'] ?? [];
        $termId = (int)($post['term_id'] ?? 0);
        $courseId = (int)($post['course_id'] ?? 0);
        $teacherId = (int)($post['teacher_id'] ?? 0);
        $roomId = (int)($post['room_id'] ?? 0);
        $price = '';
        $seat7 = $post['seat7'] ?? null;
        $seat8 = $post['seat8'] ?? null;
        $seat9 = $post['seat9'] ?? null;
        $times = $post['times'] ?? [];
        $prereqsRaw = $post['prereqs'] ?? '[]';
        $prereqs = json_decode($prereqsRaw, true);
        if (!is_array($prereqs)) $prereqs = [];
        $prereqs = array_map(function ($p) {
            $type = $p['type'] ?? null;
            if ($type === 'none') return [];
            if ($type === 'text') {
                return ['alternative_text' => trim($p['text'] ?? '')];
            }
            if ($type === 'course') {
                return ['course_id' => (int)($p['course_id'] ?? 0)];
            }
            return $p;
        }, $prereqs);

        if (!$termId || !$courseId || !$teacherId || !$roomId || empty($times)) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/program");
        }

        $numbers = SchoolClass::validateNumbers($post);
        if (!empty($numbers['errors'])) {
            return self::respond(['success' => false, 'msg' => implode(' ', $numbers['errors'])], $CFG->wwwroot . "/program");
        }
        ['price' => $price, 'seat7' => $seat7, 'seat8' => $seat8, 'seat9' => $seat9] = $numbers['values'];

        $term = Term::getTerm(id: $termId);
        if (!self::isTermOpenForPlanning($term)) {
            return self::respond(['success' => false, 'msg' => 'ترم انتخاب‌شده پایان یافته یا نامعتبر است.'], $CFG->wwwroot . "/program");
        }

        // بررسی تداخل داخل قفل؛ درخواست دوم هم‌زمان کلاس تکراری نمی‌سازد
        $lock = OpLock::acquire('program-new');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . "/program");
        }

        $conflicts = SchoolClass::findConflicts($termId, $teacherId, $roomId, $times);
        if (!empty($conflicts)) {
            $teacherTimes = [];
            $roomTimes = [];
            foreach ($conflicts as $c) {
                if ($c['type'] === 'teacher') $teacherTimes = array_merge($teacherTimes, $c['times']);
                if ($c['type'] === 'room') $roomTimes = array_merge($roomTimes, $c['times']);
            }
            $teacherTimes = array_values(array_unique($teacherTimes));
            $roomTimes = array_values(array_unique($roomTimes));
            $parts = [];
            if (!empty($teacherTimes)) {
                $parts[] = 'تداخل با معلم در زنگ‌های: ' . implode(', ', $teacherTimes);
            }
            if (!empty($roomTimes)) {
                $parts[] = 'تداخل با مکان در زنگ‌های: ' . implode(', ', $roomTimes);
            }
            $msg = implode(' | ', $parts);
            return self::respond(['success' => false, 'msg' => $msg], $CFG->wwwroot . "/program");
        }

        $id = SchoolClass::create([
            'term_id' => $termId,
            'course_id' => $courseId,
            'teacher_id' => $teacherId,
            'room_id' => $roomId,
            'time' => $times,
            'price' => $price,
            'seat7' => $seat7,
            'seat8' => $seat8,
            'seat9' => $seat9
        ]);

        if ($id) {
            $prereqs = array_values(array_filter($prereqs, function ($p) use ($courseId) {
                return empty($p['course_id']) || (int)$p['course_id'] !== (int)$courseId;
            }));
            Prerequisite::createMany($id, $prereqs);
            $row = SchoolClass::getById($id);
            return self::respond(['success' => true, 'msg' => 'کلاس با موفقیت ایجاد شد.', 'data' => $row], $CFG->wwwroot . "/program");
        }

        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], $CFG->wwwroot . "/program");
    }

    public static function update($request) {
        global $CFG, $MSG;

        $id = (int)($request['route'][0] ?? 0);
        if (!$id) {
            return self::respond(['success' => false, 'msg' => $MSG->idnotgiven], $CFG->wwwroot . "/program");
        }

        $post = $request['post'] ?? [];
        $termId = (int)($post['term_id'] ?? 0);
        $courseId = (int)($post['course_id'] ?? 0);
        $teacherId = (int)($post['teacher_id'] ?? 0);
        $roomId = (int)($post['room_id'] ?? 0);
        $price = '';
        $seat7 = $post['seat7'] ?? null;
        $seat8 = $post['seat8'] ?? null;
        $seat9 = $post['seat9'] ?? null;
        $times = $post['times'] ?? [];
        $prereqsRaw = $post['prereqs'] ?? '[]';
        $prereqs = json_decode($prereqsRaw, true);
        if (!is_array($prereqs)) $prereqs = [];
        $prereqs = array_map(function ($p) {
            $type = $p['type'] ?? null;
            if ($type === 'none') return [];
            if ($type === 'text') {
                return ['alternative_text' => trim($p['text'] ?? '')];
            }
            if ($type === 'course') {
                return ['course_id' => (int)($p['course_id'] ?? 0)];
            }
            return $p;
        }, $prereqs);

        if (!$termId || !$courseId || !$teacherId || !$roomId || empty($times)) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/program");
        }

        $numbers = SchoolClass::validateNumbers($post);
        if (!empty($numbers['errors'])) {
            return self::respond(['success' => false, 'msg' => implode(' ', $numbers['errors'])], $CFG->wwwroot . "/program");
        }
        ['price' => $price, 'seat7' => $seat7, 'seat8' => $seat8, 'seat9' => $seat9] = $numbers['values'];

        $classRow = SchoolClass::getById($id);
        if (!$classRow) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/program");
        }

        $term = Term::getTerm(id: $termId);
        if (!self::isTermOpenForPlanning($term)) {
            return self::respond(['success' => false, 'msg' => 'ترم انتخاب‌شده پایان یافته یا نامعتبر است.'], $CFG->wwwroot . "/program");
        }

        $conflicts = SchoolClass::findConflicts($termId, $teacherId, $roomId, $times, $id);
        if (!empty($conflicts)) {
            $teacherTimes = [];
            $roomTimes = [];
            foreach ($conflicts as $c) {
                if ($c['type'] === 'teacher') $teacherTimes = array_merge($teacherTimes, $c['times']);
                if ($c['type'] === 'room') $roomTimes = array_merge($roomTimes, $c['times']);
            }
            $teacherTimes = array_values(array_unique($teacherTimes));
            $roomTimes = array_values(array_unique($roomTimes));
            $parts = [];
            if (!empty($teacherTimes)) {
                $parts[] = 'تداخل با معلم در زنگ‌های: ' . implode(', ', $teacherTimes);
            }
            if (!empty($roomTimes)) {
                $parts[] = 'تداخل با مکان در زنگ‌های: ' . implode(', ', $roomTimes);
            }
            $msg = implode(' | ', $parts);
            return self::respond(['success' => false, 'msg' => $msg], $CFG->wwwroot . "/program");
        }

        $data = [
            'term_id' => $termId,
            'course_id' => $courseId,
            'teacher_id' => $teacherId,
            'room_id' => $roomId,
            'time' => $times,
            'price' => $price,
            'seat7' => $seat7,
            'seat8' => $seat8,
            'seat9' => $seat9
        ];
        $isAdmin = Auth::hasPermission(role: 'admin');
        $confirmed = $isAdmin && (string)($post['confirm_capacity'] ?? '') === '1';

        // بررسی و ذخیره با قفل ردیف کلاس، تا ثبت‌نام هم‌زمان نتیجهٔ بررسی را عوض نکند.
        $outcome = DB::transaction(function () use ($id, $termId, $data, $confirmed, $MSG) {
            $current = SchoolClass::lockById($id);
            if (!$current) {
                return ['error' => $MSG->baddata];
            }
            $taken = Enroll::countBySeatColumn($id);

            if ((int)$current['term_id'] !== $termId && $taken['total'] > 0) {
                return ['error' => "این کلاس {$taken['total']} ثبت‌نام دارد و به ترم دیگری منتقل نمی‌شود. برای ترم جدید کلاس تازه بسازید."];
            }

            // فقط ظرفیتی که همین حالا تغییر کرده سنجیده می‌شود.
            $shortages = [];
            foreach (['seat7' => 'هفتم', 'seat8' => 'هشتم', 'seat9' => 'نهم'] as $key => $label) {
                $newSeats = (int)$data[$key];
                if ($newSeats !== (int)($current[$key] ?? 0) && $newSeats < $taken[$key]) {
                    $shortages[] = "{$label}: ظرفیت {$newSeats}، ثبت‌نام‌شده {$taken[$key]}";
                }
            }
            if ($shortages && !$confirmed) {
                return ['shortages' => $shortages];
            }

            return ['ok' => SchoolClass::update($id, $data), 'before' => $current, 'shortages' => $shortages];
        }, 2);

        if (!empty($outcome['error'])) {
            return self::respond(['success' => false, 'msg' => $outcome['error']], $CFG->wwwroot . "/program");
        }
        if (!array_key_exists('ok', $outcome)) {
            if (!$isAdmin) {
                return self::respond([
                    'success' => false,
                    'msg' => 'ظرفیت کمتر از تعداد ثبت‌نام‌شده است (' . implode(' | ', $outcome['shortages']) . '). فقط مدیر سیستم می‌تواند از این هشدار عبور کند.'
                ], $CFG->wwwroot . "/program");
            }
            return self::respond([
                'success' => false,
                'needs_confirm' => true,
                'msg' => 'ظرفیت کمتر از تعداد ثبت‌نام‌شده است (' . implode(' | ', $outcome['shortages']) . '). ثبت‌نام‌ها حذف نمی‌شوند. با این حال ذخیره شود؟'
            ], $CFG->wwwroot . "/program");
        }
        $ok = $outcome['ok'];
        $classRow = $outcome['before'];
        if ($ok && !empty($outcome['shortages'])) {
            ActivityLog::record('program.capacity_override', 'class', $id, 'ذخیرهٔ ظرفیت کمتر از ثبت‌نام با تأیید مدیر', ['shortages' => $outcome['shortages']]);
        }

        if ($ok) {
            $prereqs = array_values(array_filter($prereqs, function ($p) use ($courseId) {
                return empty($p['course_id']) || (int)$p['course_id'] !== (int)$courseId;
            }));
            Prerequisite::deleteByClass($id);
            Prerequisite::createMany($id, $prereqs);
            $row = SchoolClass::getById($id);
            // فقط تغییرهایی که برای دانش‌آموز مهم است (قیمت و ظرفیت اعلان ندارند)
            foreach (['course_id', 'teacher_id', 'room_id', 'time'] as $__k) {
                if ((string)($classRow[$__k] ?? '') !== (string)($row[$__k] ?? '')) {
                    require_once __DIR__ . '/../services/enrollNotifier.php';
                    EnrollNotifier::classChanged($id);
                    break;
                }
            }
            $teacherChanged = (int)($classRow['teacher_id'] ?? 0) !== (int)($row['teacher_id'] ?? 0);
            $note = $teacherChanged ? MoodleDrift::notice((int)($classRow['mdl_id'] ?? 0)) : '';
            return self::respond(['success' => true, 'msg' => 'کلاس با موفقیت بروزرسانی شد.' . $note, 'data' => $row], $CFG->wwwroot . "/program");
        }

        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], $CFG->wwwroot . "/program");
    }

    public static function exportCsv($request) {
        global $CFG, $MSG;

        $get = $request['get'] ?? [];
        $termId = (int)($get['term_id'] ?? 0);
        $teacherId = (int)($get['teacher_id'] ?? 0);
        $roomId = (int)($get['room_id'] ?? 0);
        $courseId = (int)($get['course_id'] ?? 0);
        $search = trim((string)($get['search'] ?? ''));

        $where = ["c.deleted = 0"];
        $params = [];
        if ($termId > 0) {
            $where[] = "c.term_id = :term_id";
            $params[':term_id'] = $termId;
        }
        if ($teacherId > 0) {
            $where[] = "c.teacher_id = :teacher_id";
            $params[':teacher_id'] = $teacherId;
        }
        if ($roomId > 0) {
            $where[] = "c.room_id = :room_id";
            $params[':room_id'] = $roomId;
        }
        if ($courseId > 0) {
            $where[] = "c.course_id = :course_id";
            $params[':course_id'] = $courseId;
        }
        if ($search !== '') {
            $where[] = "(cr.name LIKE :search OR COALESCE(r.name, '') LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "
            SELECT
                c.id,
                t.name AS term_name,
                c.time,
                cr.name AS course_name,
                COALESCE(r.name, '') AS room_name,
                u.mdl_id AS teacher_mdl_id,
                c.price,
                c.seat7,
                c.seat8,
                c.seat9
            FROM {$CFG->classestable} c
            LEFT JOIN {$CFG->termstable} t ON t.id = c.term_id
            LEFT JOIN {$CFG->coursestable} cr ON cr.id = c.course_id
            LEFT JOIN {$CFG->roomstable} r ON r.id = c.room_id
            LEFT JOIN {$CFG->teacherstable} te ON te.id = c.teacher_id
            LEFT JOIN {$CFG->userstable} u ON u.id = te.user_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.id DESC
        ";
        $rows = DB::getAll($sql, $params);
        $teacherNames = [];
        foreach (Moodle::getUser(mode: 'all') as $mdlUser) {
            $teacherNames[(int)($mdlUser['id'] ?? 0)] = trim(
                (string)($mdlUser['firstname'] ?? '') . ' ' . (string)($mdlUser['lastname'] ?? '')
            );
        }

        $timesInfo = Setting::timesInfo();
        $timesMap = [];
        foreach (($timesInfo['times'] ?? []) as $slot) {
            $timesMap[(string)($slot['id'] ?? '')] = (string)($slot['label'] ?? ('زنگ ' . ($slot['id'] ?? '')));
        }

        $filename = 'program-' . date('Ymd-His') . '.csv';
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'id',
            'term',
            'times',
            'teacher',
            'course',
            'room',
            'price',
            'seat7',
            'seat8',
            'seat9',
        ]);

        foreach ($rows as $row) {
            $timeLabels = [];
            foreach (array_filter(array_map('trim', explode(',', (string)($row['time'] ?? '')))) as $timeId) {
                $timeLabels[] = $timesMap[$timeId] ?? $timeId;
            }
            fputcsv($out, [
                (int)($row['id'] ?? 0),
                (string)($row['term_name'] ?? ''),
                implode(' | ', $timeLabels),
                (string)($teacherNames[(int)($row['teacher_mdl_id'] ?? 0)] ?? ''),
                (string)($row['course_name'] ?? ''),
                (string)($row['room_name'] ?? ''),
                (string)($row['price'] ?? ''),
                (string)($row['seat7'] ?? ''),
                (string)($row['seat8'] ?? ''),
                (string)($row['seat9'] ?? ''),
            ]);
        }

        fclose($out);
        exit();
    }

    public static function delete($request) {
        global $CFG, $MSG;

        $id = (int)($request['route'][0] ?? 0);
        if (!$id) {
            return self::respond(['success' => false, 'msg' => $MSG->idnotgiven], '');
        }

        $classRow = SchoolClass::getById($id);
        if (!$classRow) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], '');
        }
        $term = Term::getTerm(id: (int)$classRow['term_id']);
        if (!self::isTermOpenForPlanning($term)) {
            return self::respond(['success' => false, 'msg' => 'ترم انتخاب‌شده پایان یافته یا نامعتبر است.'], '');
        }

        $ok = SchoolClass::softDelete($id);
        if ($ok) {
            require_once __DIR__ . '/../services/enrollNotifier.php';
            EnrollNotifier::classChanged($id, true);
            return self::respond(['success' => true, 'msg' => 'کلاس حذف شد.' . MoodleDrift::notice((int)($classRow['mdl_id'] ?? 0)), 'id' => $id], '');
        }

        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], '');
    }
}



