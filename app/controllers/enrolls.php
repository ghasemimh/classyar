<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../models/enroll.php';
require_once __DIR__ . '/../models/student.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../models/class.php';
require_once __DIR__ . '/../models/category.php';
require_once __DIR__ . '/../models/notification.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/enrollNotifier.php';
require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/moodleDrift.php';

class Enrolls {
    private static function wantsJson($request) {
        if (($request['get']['format'] ?? '') === 'json') {
            return true;
        }
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return str_contains($accept, 'application/json');
    }

    private static function isTermActive($term) {
        if (!$term) {
            return false;
        }
        $now = time();
        $start = (int)($term['start'] ?? 0);
        $end = (int)($term['end'] ?? 0);
        return ($start > 0 && $end > 0 && $now >= $start && $now <= $end);
    }

    private static function resolveAdminTerm(&$termIsActive = false) {
        $term = Term::getTerm(mode: 'active');
        if ($term) {
            $termIsActive = self::isTermActive($term);
            return $term;
        }

        $all = Term::getTerm(mode: 'all');
        if (!empty($all)) {
            $termIsActive = false;
            return $all[0];
        }

        $termIsActive = false;
        return null;
    }

    private static function respond($data, $redirectUrl = '') {
        if (self::wantsJson(['get' => $_GET])) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode($data);
            exit();
        }
        if ($redirectUrl !== '') {
            if (!empty($data['msg'])) {
                $type = (!empty($data['success']) && $data['success']) ? 'success' : 'error';
                Flash::set($data['msg'], $type);
            }
            header("Location: $redirectUrl");
            exit();
        }
        return $data;
    }

    private static function getTeacherNamesMap() {
        $map = [];
        // اگر مودل در دسترس نباشد، صفحه بدون نام معلم‌ها بالا می‌آید (به‌جای خطای ۵۰۰ برای دانش‌آموز).
        try {
            $mdlUsers = Moodle::getUser(mode: 'all');
        } catch (Throwable $e) {
            Logger::exception($e, 'Enrolls::getTeacherNamesMap');
            return $map;
        }
        if (!is_array($mdlUsers)) {
            return $map;
        }
        foreach ($mdlUsers as $u) {
            $full = trim(($u['firstname'] ?? '') . ' ' . ($u['lastname'] ?? ''));
            $map[(int)($u['id'] ?? 0)] = $full;
        }
        return $map;
    }

    private static function filterTeacherNamesMap(array $allMap, array $classes, array $program): array {
        $ids = [];
        foreach (array_merge($classes, $program) as $row) {
            $tid = (int)($row['teacher_mdl_id'] ?? 0);
            if ($tid > 0) {
                $ids[$tid] = true;
            }
        }
        $filtered = [];
        foreach (array_keys($ids) as $tid) {
            if (isset($allMap[$tid])) {
                $filtered[$tid] = $allMap[$tid];
            }
        }
        return $filtered;
    }

    private static function resolveStudentMdlId($student) {
        if (!is_array($student)) {
            return 0;
        }

        $mdlId = (int)($student['mdl_id'] ?? 0);
        if ($mdlId > 0) {
            return $mdlId;
        }

        $userId = (int)($student['user_id'] ?? 0);
        if ($userId > 0) {
            $user = User::getUser($userId);
            $mdlId = (int)($user['mdl_id'] ?? 0);
            if ($mdlId > 0) {
                return $mdlId;
            }
        }

        return 0;
    }

    private static function getStudentDisplayName($student, $mdlNamesMap = null) {
        if (!is_array($mdlNamesMap)) {
            $mdlNamesMap = self::getTeacherNamesMap();
        }

        $mdlId = self::resolveStudentMdlId($student);
        if ($mdlId > 0) {
            $name = trim((string)($mdlNamesMap[$mdlId] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return 'دانش‌آموز #' . (int)($student['id'] ?? 0);
    }

    private static function ensureStudentAndTerm() {
        global $MSG;
        $student = Enroll::getStudentByUser($_SESSION['USER']);
        if (!$student) {
            return ['error' => $MSG->notallowed ?? 'دانش‌آموز یافت نشد.'];
        }
        $term = Term::getTerm(mode: 'real_active');
        if (!$term) {
            return ['error' => 'در حال حاضر ترم فعالی برای ثبت‌نام وجود ندارد.', 'code' => 'no_term'];
        }
        return ['student' => $student, 'term' => $term];
    }

    private static function categoriesMap() {
        $categories = Category::getCategory(mode: 'all');
        $categoriesMap = [];
        foreach ($categories as $cat) {
            $categoriesMap[(int)$cat['id']] = $cat['name'];
        }
        return $categoriesMap;
    }

    private static function requiredCategoryNames($categoriesMap) {
        $requiredCategories = Enroll::getRequiredCategoryIds();
        $requiredCategoryNames = array_map(function ($id) use ($categoriesMap) {
            return $categoriesMap[$id] ?? ('#' . $id);
        }, $requiredCategories);
        return [$requiredCategories, $requiredCategoryNames];
    }

    private static function buildPayload($student, $term, $time, $isEditable, $times, $categoriesMap, $adminMode = false, $userSession = null, $forceEditable = false) {
        $termId = (int)$term['id'];
        // forceEditable فقط برای نقش admin درست است.
        $classes = Enroll::getTermClassesForStudent($student, $termId, $time, $userSession, (bool)$forceEditable);
        $program = Enroll::getProgram((int)$student['id'], $termId);
        if (!$adminMode) {
            $classes = Enroll::withPrerequisiteState($classes, (int)$student['id'], $termId);
        }
        $enrollMessages = Enroll::getMessagesFromProgram($program, $student, $termId, $times, $categoriesMap);

        $allMdlNames = self::getTeacherNamesMap();
        $teacherNames = self::filterTeacherNamesMap($allMdlNames, $classes, $program);
        $studentName = self::getStudentDisplayName($student, $allMdlNames);

        [$requiredCategories, $requiredCategoryNames] = self::requiredCategoryNames($categoriesMap);
        [$openTime, $closeTime] = Student::getComputedOpenClose($student, $term);
        $timesMap = [];
        foreach ($times as $t) {
            $timesMap[(string)$t['id']] = $t['label'] ?? ('زنگ ' . $t['id']);
        }

        return [
            'student_id' => (int)$student['id'],
            'student_name' => $studentName,
            'term' => [
                'id' => $termId,
                'name' => $term['name'] ?? '',
                'active' => self::isTermActive($term),
            ],
            'time' => (string)$time,
            'times' => $times,
            'times_map' => $timesMap,
            'is_editable' => (bool)$isEditable,
            'force_editable' => (bool)$forceEditable,
            'admin_mode' => (bool)$adminMode,
            'classes' => $classes,
            'program' => $program,
            'messages' => $enrollMessages,
            'teacher_names' => $teacherNames,
            'required_categories' => $requiredCategories,
            'required_category_names' => $requiredCategoryNames,
            'open_time' => (int)$openTime,
            'close_time' => (int)$closeTime,
            'now' => time(),
        ];
    }

    public static function index($request) {
        global $CFG, $MSG;

        $ctx = self::ensureStudentAndTerm();
        if (!empty($ctx['error'])) {
            $msg = $ctx['error'];
            // نبود ترم فعال «ممنوع» نیست؛ دانش‌آموز به صفحهٔ خودش برمی‌گردد.
            if (($ctx['code'] ?? '') === 'no_term' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !self::wantsJson($request)) {
                require_once __DIR__ . '/../services/flash.php';
                Flash::set($msg, 'info');
                header('Location: ' . $CFG->wwwroot . '/?home=1');
                exit();
            }
            return View::render('errors/403', get_defined_vars());
        }

        $student = $ctx['student'];
        $term = $ctx['term'];
        $termId = (int)$term['id'];

        $times = Enroll::getTimes();
        $routeTime = $request['route']['time'] ?? ($request['route'][0] ?? null);
        $time = $routeTime ?? ($request['get']['time'] ?? (($times[0]['id'] ?? '1')));

        $categoriesMap = self::categoriesMap();

        [$openTime, $closeTime] = Student::getComputedOpenClose($student, $term);
        $now = time();
        $isEditable = ($openTime > 0 && $closeTime > 0 && $now >= $openTime && $now <= $closeTime);

        $message = null;
        $actionResult = null;
        if (isset($request['post']['add_class_id']) && $isEditable) {
            $result = Enroll::addClass($student, $request['post']['add_class_id'], $termId, $_SESSION['USER']);
            if (!empty($result['success']) && !empty($_SESSION['IMPERSONATOR'])) {
                EnrollNotifier::programChanged($student, (int)$request['post']['add_class_id'], true);
            }
            $message = $result['msg'];
            $actionResult = $result;
        }
        if (isset($request['post']['remove_class_id']) && $isEditable) {
            $result = Enroll::removeClass($student, $request['post']['remove_class_id'], $termId, $_SESSION['USER']);
            if (!empty($result['success']) && !empty($_SESSION['IMPERSONATOR'])) {
                EnrollNotifier::programChanged($student, (int)$request['post']['remove_class_id'], false);
            }
            $message = $result['msg'];
            $actionResult = $result;
        }
        if ((isset($request['post']['add_class_id']) || isset($request['post']['remove_class_id'])) && !$isEditable) {
            $message = 'در حال حاضر بازه ثبت‌نام شما فعال نیست.';
            $actionResult = ['success' => false, 'msg' => $message];
        }

        $payload = self::buildPayload($student, $term, $time, $isEditable, $times, $categoriesMap, false, $_SESSION['USER'], false);
        if (self::wantsJson($request)) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode([
                'success' => $actionResult['success'] ?? true,
                'msg' => $message ?? ($actionResult['msg'] ?? ''),
                'data' => $payload
            ]);
            exit();
        }

        $classes = $payload['classes'];
        $program = $payload['program'];
        $enrollMessages = $payload['messages'];
        $teacherNames = $payload['teacher_names'];
        $requiredCategories = $payload['required_categories'];
        $requiredCategoryNames = $payload['required_category_names'];
        $openTime = (int)($payload['open_time'] ?? 0);
        $closeTime = (int)($payload['close_time'] ?? 0);
        $forceEditable = false;
        $subtitle = 'ثبت‌نام';

        return View::render('enroll/index', get_defined_vars());
    }

    /** POST enroll/prerequisite/request — دانش‌آموز؛ همیشه JSON. */
    public static function requestPrerequisite($request) {
        global $CFG;
        $reply = static function (array $data) use ($CFG) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
            exit();
        };
        if (!empty($_SESSION['IMPERSONATOR'])) {
            $reply(['success' => false, 'msg' => 'در حالت «ورود به‌جای کاربر» درخواست مجوز ثبت نمی‌شود.']);
        }
        $ctx = self::ensureStudentAndTerm();
        if (!empty($ctx['error'])) {
            $reply(['success' => false, 'msg' => $ctx['error']]);
        }
        [$student, $term] = [$ctx['student'], $ctx['term']];
        [$openTime, $closeTime] = Student::getComputedOpenClose($student, $term);
        if (!($openTime > 0 && $closeTime > 0 && time() >= $openTime && time() <= $closeTime)) {
            $reply(['success' => false, 'msg' => 'در حال حاضر بازه ثبت‌نام شما فعال نیست.']);
        }
        $classId = (int)($request['post']['class_id'] ?? 0);
        $note = is_string($request['post']['note'] ?? null) ? $request['post']['note'] : '';
        $result = Enroll::requestPrerequisite($student, $classId, (int)$term['id'], $note);
        if (!empty($result['success'])) {
            $name = self::getStudentDisplayName($student);
            Notification::broadcastRole('admin', 'درخواست مجوز پیش‌نیاز', $name . ' — ' . $result['course_name'], [
                'type' => 'prerequisite',
                'link' => 'enroll/admin#prereq-requests',
                'sender' => (int)($_SESSION['USER']->id ?? 0),
                'expires_at' => time() + 14 * 86400,
            ]);
            ActivityLog::record('prerequisite.request', 'student', (int)$student['id'], 'درخواست مجوز پیش‌نیاز', [
                'request_id' => $result['request_id'], 'class_id' => $classId, 'term_id' => (int)$term['id'],
            ]);
        }
        $reply(['success' => !empty($result['success']), 'msg' => $result['msg']]);
    }

    /** POST enroll/admin/prerequisite/{id} — فقط نقش admin. بعد از تأیید ثبت‌نام خودکار انجام نمی‌شود. */
    public static function decidePrerequisite($request) {
        global $CFG;
        $back = $CFG->wwwroot . '/enroll/admin';
        $finish = static function (string $msg, string $type) use ($back) {
            Flash::set($msg, $type);
            header("Location: $back");
            exit();
        };
        if (!Auth::checkRole(role: 'admin')) {
            $finish('فقط مدیر سیستم می‌تواند درباره مجوز تصمیم بگیرد.', 'error');
        }
        $post = $request['post'] ?? [];
        $decision = (string)($post['decision'] ?? '');
        $id = (int)($request['route']['id'] ?? ($request['route'][0] ?? 0));
        if ($id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            $finish('درخواست نامعتبر است.', 'error');
        }
        $status = $decision === 'approve' ? 'approved' : 'rejected';
        $note = is_string($post['decision_note'] ?? null) ? $post['decision_note'] : '';
        $row = PrerequisiteRequest::getWithContext($id);
        if (!$row || !PrerequisiteRequest::decide($id, (int)($post['seen'] ?? 0), $status, (int)($_SESSION['USER']->id ?? 0), $note)) {
            $finish('این درخواست تغییر کرده یا قبلاً بررسی شده است.', 'error');
        }

        $title = $status === 'approved' ? 'مجوز پیش‌نیاز تأیید شد' : 'درخواست مجوز پیش‌نیاز رد شد';
        $body = 'کلاس: ' . $row['course_name']
            . ($status === 'approved' ? "\nکلاس خودکار اضافه نشده است؛ در بازهٔ ثبت‌نام آن را اضافه کنید." : '')
            . (trim($note) !== '' ? "\n" . trim($note) : '');
        $student = Student::getStudent(id: (int)$row['student_id']);
        Notification::notify((int)($student['user_id'] ?? 0), $title, $body, [
            'type' => 'prerequisite', 'link' => 'enroll', 'sender' => (int)($_SESSION['USER']->id ?? 0),
        ]);
        ActivityLog::record('prerequisite.' . ($status === 'approved' ? 'approve' : 'reject'), 'student', (int)$row['student_id'], $title, [
            'request_id' => $id, 'class_id' => (int)$row['class_id'], 'term_id' => (int)$row['term_id'],
        ]);
        $finish($title . '.', 'success');
    }

    public static function admin($request) {
        global $CFG, $MSG;

        $termIsActive = false;
        $term = self::resolveAdminTerm($termIsActive);
        if (!$term) {
            $msg = 'ترم فعال یافت نشد.';
            return View::render('errors/403', get_defined_vars());
        }
        $termId = (int)$term['id'];
        $times = Enroll::getTimes();

        $categoriesMap = self::categoriesMap();
        [$requiredCategories, $requiredCategoryNames] = self::requiredCategoryNames($categoriesMap);

        $students = Student::getAll();
        $teacherNames = self::getTeacherNamesMap();
        $programsByStudent = Enroll::getProgramsByTerm($termId);

        $rows = [];
        $stats = [
            'total' => 0,
            'finished' => 0,
            'incomplete' => 0,
            'needs_language' => 0,
            'needs_sport' => 0,
            'needs_both' => 0,
        ];
        $needsLanguageRows = [];
        $needsSportRows = [];
        $needsBothRows = [];

        foreach ($students as $s) {
            $mdlId = (int)($s['mdl_id'] ?? 0);
            $user = null;
            if ($mdlId > 0) {
                $user = ['id' => $mdlId, 'fullname' => $teacherNames[$mdlId] ?? ('Moodle#' . $mdlId)];
            }
            [$openTime, $closeTime] = Student::getComputedOpenClose($s, $term);
            $studentProgram = $programsByStudent[(int)$s['id']] ?? [];
            $messages = Enroll::getMessagesFromProgram($studentProgram, $s, $termId, $times, $categoriesMap);

            $rowItem = [
                'student' => $s,
                'user' => $user,
                'open_time' => $openTime,
                'close_time' => $closeTime,
                'messages' => $messages
            ];
            $rows[] = $rowItem;

            $stats['total']++;
            if (!empty($messages['finished'])) {
                $stats['finished']++;
            } else {
                $stats['incomplete']++;
            }

            $needsLanguage = !empty($messages['needs_language']);
            $needsSport = !empty($messages['needs_sport']);

            if ($needsLanguage) {
                $stats['needs_language']++;
                $needsLanguageRows[] = $rowItem;
            }
            if ($needsSport) {
                $stats['needs_sport']++;
                $needsSportRows[] = $rowItem;
            }
            if ($needsLanguage && $needsSport) {
                $stats['needs_both']++;
                $needsBothRows[] = $rowItem;
            }
        }

        $needsLanguageRows = array_slice($needsLanguageRows, 0, 12);
        $needsSportRows = array_slice($needsSportRows, 0, 12);
        $needsBothRows = array_slice($needsBothRows, 0, 12);
        $canEditPrograms = Auth::can('program.manage');

        // درخواست‌های مجوز پیش‌نیاز فقط برای نقش admin
        $canDecidePrereq = Auth::checkRole(role: 'admin');
        $prereqRequests = $canDecidePrereq ? PrerequisiteRequest::pending() : [];
        if ($prereqRequests) {
            $byId = array_column($students, null, 'id');
            foreach ($prereqRequests as &$req) {
                $req['student_name'] = self::getStudentDisplayName($byId[$req['student_id']] ?? ['id' => $req['student_id']], $teacherNames);
            }
            unset($req);
        }

        $subtitle = 'مدیریت ثبت‌نام';
        if (!$termIsActive) {
            $msg = 'ترم فعال یافت نشد؛ مدیریت ثبت‌نام بر اساس آخرین یا ترم انتخاب‌شده انجام می‌شود.';
        }

        return View::render('enroll/admin', get_defined_vars());
    }

    public static function adminStudent($request) {
        global $CFG, $MSG;

        $studentId = (int)($request['route']['id'] ?? 0);
        if ($studentId <= 0) {
            $msg = $MSG->idnotgiven ?? 'شناسه دانش‌آموز ارسال نشده است.';
            return View::render('errors/400', get_defined_vars());
        }

        $student = Student::getStudent(id: $studentId);
        if (!$student) {
            $msg = 'دانش‌آموز یافت نشد.';
            return View::render('errors/400', get_defined_vars());
        }

        $termIsActive = false;
        $term = self::resolveAdminTerm($termIsActive);
        if (!$term) {
            $msg = 'ترم فعال یافت نشد.';
            return View::render('errors/403', get_defined_vars());
        }

        $termId = (int)$term['id'];
        $times = Enroll::getTimes();
        $routeTime = $request['route']['time'] ?? ($request['route'][1] ?? null);
        $time = $routeTime ?? ($request['get']['time'] ?? (($times[0]['id'] ?? '1')));

        $categoriesMap = self::categoriesMap();

        [$openTime, $closeTime] = Student::getComputedOpenClose($student, $term);
        $isAdmin = Auth::hasPermission(role: 'admin');
        $isGuideReadOnly = !$isAdmin;
        $isEditable = $isAdmin ? true : false;

        $message = null;
        $actionResult = null;
        if ((isset($request['post']['add_class_id']) || isset($request['post']['remove_class_id'])) && $isGuideReadOnly) {
            $message = 'حساب راهنما فقط امکان مشاهده برنامه دانش‌آموز را دارد.';
            $actionResult = ['success' => false, 'msg' => $message];
        } elseif (isset($request['post']['add_class_id']) && $isEditable) {
            $acknowledged = array_filter(explode(',', (string)($request['post']['override_codes'] ?? '')));
            $result = Enroll::addClass($student, $request['post']['add_class_id'], $termId, null, $acknowledged);
            if (!empty($result['overridden'])) {
                ActivityLog::record('enroll.override', 'student', $studentId, 'ثبت کلاس با عبور از هشدار', [
                    'class_id' => (int)$request['post']['add_class_id'],
                    'term_id' => $termId,
                    'warnings' => $result['overridden'],
                ]);
            }
            if (!empty($result['success'])) {
                EnrollNotifier::programChanged($student, (int)$request['post']['add_class_id'], true);
            }
            $message = $result['msg'];
            $actionResult = $result;
        } elseif (isset($request['post']['remove_class_id']) && $isEditable) {
            $result = Enroll::removeClass($student, $request['post']['remove_class_id'], $termId, null);
            if (!empty($result['success'])) {
                $removed = SchoolClass::getById((int)$request['post']['remove_class_id']);
                $result['msg'] .= MoodleDrift::notice((int)($removed['mdl_id'] ?? 0));
                EnrollNotifier::programChanged($student, (int)$request['post']['remove_class_id'], false);
            }
            $message = $result['msg'];
            $actionResult = $result;
        } elseif (isset($request['post']['add_class_id']) || isset($request['post']['remove_class_id'])) {
            $message = 'امکان ثبت‌نام برای این دانش‌آموز در این بازه زمانی وجود ندارد.';
            $actionResult = ['success' => false, 'msg' => $message];
        }

        $payload = self::buildPayload($student, $term, $time, $isEditable, $times, $categoriesMap, true, null, $isAdmin);
        if (self::wantsJson($request)) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode([
                'success' => $actionResult['success'] ?? true,
                'msg' => $message ?? ($actionResult['msg'] ?? ''),
                'needs_confirm' => !empty($actionResult['needs_confirm']),
                'warnings' => $actionResult['warnings'] ?? [],
                'override_codes' => $actionResult['override_codes'] ?? [],
                'data' => $payload
            ]);
            exit();
        }

        $classes = $payload['classes'];
        $program = $payload['program'];
        $enrollMessages = $payload['messages'];
        $teacherNames = $payload['teacher_names'];
        $requiredCategories = $payload['required_categories'];
        $requiredCategoryNames = $payload['required_category_names'];
        $openTime = (int)($payload['open_time'] ?? 0);
        $closeTime = (int)($payload['close_time'] ?? 0);
        $forceEditable = (bool)($payload['force_editable'] ?? false);
        $studentDisplayName = $payload['student_name'] ?? self::getStudentDisplayName($student, $teacherNames);
        $subtitle = 'ثبت‌نام دانش‌آموز';
        $adminMode = true;
        $canEditProgram = $isAdmin;
        $backUrl = $CFG->wwwroot . '/enroll/admin';

        return View::render('enroll/index', get_defined_vars());
    }

    public static function exportAdminCsv($request) {
        global $CFG, $MSG;

        $termIsActive = false;
        $term = self::resolveAdminTerm($termIsActive);
        if (!$term) {
            $msg = 'ترمی برای خروجی گرفتن پیدا نشد.';
            return View::render('errors/403', get_defined_vars());
        }

        $termId = (int)$term['id'];
        $times = Enroll::getTimes();
        $categoriesMap = self::categoriesMap();
        $timesMap = [];
        foreach ($times as $t) {
            $timesMap[(string)($t['id'] ?? '')] = (string)($t['label'] ?? ('زنگ ' . ($t['id'] ?? '')));
        }

        $students = Student::getAll();
        $teacherNames = self::getTeacherNamesMap();
        $programsByStudent = Enroll::getProgramsByTerm($termId);
        $rows = [];
        foreach ($students as $s) {
            $mdlId = (int)($s['mdl_id'] ?? 0);
            $user = null;
            if ($mdlId > 0) {
                $user = ['id' => $mdlId, 'fullname' => $teacherNames[$mdlId] ?? ('Moodle#' . $mdlId)];
            }
            [$openTime, $closeTime] = Student::getComputedOpenClose($s, $term);
            $studentProgram = $programsByStudent[(int)$s['id']] ?? [];
            $messages = Enroll::getMessagesFromProgram($studentProgram, $s, $termId, $times, $categoriesMap);
            $rows[] = [
                'student' => $s,
                'user' => $user,
                'open_time' => $openTime,
                'close_time' => $closeTime,
                'messages' => $messages
            ];
        }

        $filename = 'enroll-admin-term-' . $termId . '-' . date('Ymd-His') . '.csv';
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
            'student_id',
            'student_name',
            'open_time',
            'close_time',
            'missing_required_categories',
            'free_times',
            'status'
        ]);

        foreach ($rows as $r) {
            $s = $r['student'];
            $u = $r['user'];
            $m = $r['messages'];
            $name = $u['fullname'] ?? ('Student #' . (int)$s['id']);
            $missing = !empty($m['missing_categories']) ? implode(' | ', array_map('strval', $m['missing_categories'])) : '';
            $freeTimeLabels = [];
            foreach (($m['free_times'] ?? []) as $timeId) {
                $freeTimeLabels[] = $timesMap[(string)$timeId] ?? (string)$timeId;
            }
            fputcsv($out, [
                (int)$s['id'],
                $name,
                (string)$r['open_time'],
                (string)$r['close_time'],
                $missing,
                implode(' | ', $freeTimeLabels),
                !empty($m['finished']) ? 'complete' : 'incomplete',
            ]);
        }

        fclose($out);
        exit();
    }
}