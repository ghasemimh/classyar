<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../services/input.php';

require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../models/student.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/setting.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/auth.php';

class Students {
    private static function respond(array $data, string $redirectUrl = ''): void {
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            if (ob_get_length()) {
                ob_clean();
            }
            header('Content-Type: application/json');
            echo json_encode($data);
            exit();
        }

        if (!empty($data['msg']) && class_exists('Flash', false)) {
            $type = !empty($data['success']) ? 'success' : 'error';
            Flash::set((string)$data['msg'], $type);
        }

        if ($redirectUrl !== '') {
            header('Location: ' . $redirectUrl);
            exit();
        }
    }

    private static function hasColumn(string $table, string $column): bool {
        $cols = DB::getAll("SHOW COLUMNS FROM {$table}");
        $names = array_map(fn($c) => (string)($c['Field'] ?? ''), $cols ?: []);
        return in_array($column, $names, true);
    }

    private static function gradeLabel(int $grade): string {
        return match ($grade) {
            7 => 'هفتم',
            8 => 'هشتم',
            9 => 'نهم',
            default => 'نامشخص',
        };
    }

    public static function index($request) {
        global $CFG, $MSG, $MDL;

        $canManage = Auth::can('users.manage');
        $canEditProfilePermission = Auth::can('students.edit');
        $hasDeleted = self::hasColumn($CFG->studentstable, 'deleted');
        $hasUserId = self::hasColumn($CFG->studentstable, 'user_id');
        $hasMdlId = self::hasColumn($CFG->studentstable, 'mdl_id');

        $join = $hasUserId
            ? "LEFT JOIN {$CFG->userstable} u ON u.id = s.user_id"
            : "LEFT JOIN {$CFG->userstable} u ON u.mdl_id = s.mdl_id";

        $students = DB::getAll("
            SELECT s.*,
                   u.id AS user_id,
                   u.mdl_id AS user_mdl_id,
                   u.suspend AS user_suspend,
                   u.role AS user_role
            FROM {$CFG->studentstable} s
            {$join}
            ORDER BY s.id DESC
        ");

        $term = Term::getTerm(mode: 'active');
        $termId = (int)($term['id'] ?? 0);
        $termName = (string)($term['name'] ?? '');

        $enrolledIds = [];
        if ($termId > 0) {
            $rows = DB::getAll("
                SELECT DISTINCT e.student_id
                FROM {$CFG->enrollstable} e
                JOIN {$CFG->classestable} c ON c.id = e.class_id
                WHERE e.deleted = 0 AND c.deleted = 0 AND c.term_id = :term_id
            ", [':term_id' => $termId]);
            foreach ($rows as $r) {
                $sid = (int)($r['student_id'] ?? 0);
                if ($sid > 0) {
                    $enrolledIds[$sid] = true;
                }
            }
        }

        $moodleUsers = Moodle::getUser(mode: 'all');
        $moodleMap = [];
        if (is_array($moodleUsers)) {
            foreach ($moodleUsers as $mu) {
                $mid = (int)($mu['id'] ?? 0);
                if ($mid > 0) {
                    $moodleMap[$mid] = $mu;
                }
            }
        }

        $stats = [
            'total' => 0,
            'suspended' => 0,
            'deleted' => 0,
            'enrolled' => 0,
            'no_enroll' => 0,
        ];

        $gradeOptions = [];
        $gradeTerm = Term::getContextTerm() ?: null;
        foreach ($students as &$s) {
            $isDeleted = $hasDeleted && (int)($s['deleted'] ?? 0) === 1;
            if ($isDeleted) {
                $stats['deleted']++;
            } else {
                $stats['total']++;
                if ((int)($s['user_suspend'] ?? 0) === 1) {
                    $stats['suspended']++;
                }
            }

            $mdlId = 0;
            if ($hasUserId) {
                $mdlId = (int)($s['user_mdl_id'] ?? 0);
            } elseif ($hasMdlId) {
                $mdlId = (int)($s['mdl_id'] ?? 0);
            }
            $mdl = $moodleMap[$mdlId] ?? [];

            $first = (string)($mdl['firstname'] ?? '');
            $last = (string)($mdl['lastname'] ?? '');
            $fullName = trim($first . ' ' . $last);
            if ($fullName === '') {
                $fullName = 'دانش‌آموز #' . (int)($s['id'] ?? 0);
            }

            $idnumber = (string)($mdl['idnumber'] ?? '');
            $grade = Student::getGrade($s, $gradeTerm);
            $gradeLabel = self::gradeLabel($grade);
            if ($grade > 0) {
                $gradeOptions[$grade] = $gradeLabel;
            }

            $enrolled = !empty($enrolledIds[(int)($s['id'] ?? 0)]);
            if (!$isDeleted && $enrolled) {
                $stats['enrolled']++;
            }

            $s['mdl_id_resolved'] = $mdlId;
            $s['fullname'] = $fullName;
            $s['email'] = (string)($mdl['email'] ?? '');
            $s['username'] = (string)($mdl['username'] ?? '');
            $s['idnumber'] = $idnumber;
            $s['profileimageurl'] = (string)($mdl['profileimageurl'] ?? '');
            $s['grade'] = $grade;
            $s['grade_label'] = $gradeLabel;
            $s['enrolled_in_term'] = $enrolled;
            $s['is_deleted'] = $isDeleted;
        }
        unset($s);

        if ($termId > 0) {
            $stats['no_enroll'] = max(0, $stats['total'] - $stats['enrolled']);
        }

        ksort($gradeOptions);

        $englishLevels = [];
        $rawEnglishLevels = Setting::getSetting('English Levels');
        if (is_string($rawEnglishLevels) && $rawEnglishLevels !== '') {
            $decoded = json_decode($rawEnglishLevels, true);
            if (is_array($decoded)) {
                foreach ($decoded as $row) {
                    if (is_array($row)) {
                        $code = isset($row['code']) ? trim((string)$row['code']) : '';
                        $label = isset($row['label']) ? trim((string)$row['label']) : '';
                    } else {
                        $code = trim((string)$row);
                        $label = '';
                    }
                    if ($code !== '') {
                        $englishLevels[] = ['code' => $code, 'label' => $label];
                    }
                }
            }
        }

        if (empty($englishLevels)) {
            $englishLevels = [
                ['code' => '4110', 'label' => 'استارتر'],
                ['code' => '4113', 'label' => 'بیگینر'],
                ['code' => '4114', 'label' => 'المنتری'],
                ['code' => '4115', 'label' => 'پری اینترمدیت'],
                ['code' => '4116', 'label' => 'اینترمدیت'],
                ['code' => '4118', 'label' => 'آپِر اینترمدیت'],
                ['code' => '4119', 'label' => 'ادونسد'],
                ['code' => '4120', 'label' => 'ادونسد پلاس'],
            ];
        }

        $englishCodes = [];
        foreach ($englishLevels as $level) {
            $code = trim((string)($level['code'] ?? ''));
            if ($code !== '') {
                $englishCodes[] = $code;
            }
        }
        $englishCodes = array_values(array_unique($englishCodes));

        $courseNameByCode = [];
        if (!empty($englishCodes)) {
            $placeholders = implode(',', array_fill(0, count($englishCodes), '?'));
            $courseRows = DB::getAll("
                SELECT id, crsid, name
                FROM {$CFG->coursestable}
                WHERE deleted = 0 AND (crsid IN ({$placeholders}) OR id IN ({$placeholders}))
            ", array_merge($englishCodes, $englishCodes));

            foreach ($courseRows as $row) {
                $name = trim((string)($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $crsid = trim((string)($row['crsid'] ?? ''));
                $id = trim((string)($row['id'] ?? ''));
                if ($crsid !== '') {
                    $courseNameByCode[$crsid] = $name;
                }
                if ($id !== '') {
                    $courseNameByCode[$id] = $name;
                }
            }
        }

        foreach ($englishLevels as &$level) {
            $code = trim((string)($level['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $label = trim((string)($level['label'] ?? ''));
            $courseName = $courseNameByCode[$code] ?? '';
            if ($courseName !== '') {
                $level['label'] = $courseName;
            } elseif ($label === '') {
                $level['label'] = $code;
            }
        }
        unset($level);

        $englishMap = [];
        foreach ($englishLevels as $level) {
            $code = (string)($level['code'] ?? '');
            $label = (string)($level['label'] ?? '');
            if ($code !== '' && $label !== '') {
                $englishMap[$code] = $label;
            }
        }

        $moodleRoot = rtrim((string)($MDL->wwwroot ?? ''), '/');
        $subtitle = 'دانش‌آموزان';
        return View::render('students/index', get_defined_vars());
    }

    public static function update($request) {
        global $CFG, $MSG;

        $studentId = (int)($request['route'][0] ?? 0);
        if ($studentId <= 0) {
            self::respond(['success' => false, 'msg' => 'شناسه دانش‌آموز نامعتبر است.'], $CFG->wwwroot . '/students');
            return;
        }

        $student = Student::getStudent(id: $studentId);
        if (!$student) {
            self::respond(['success' => false, 'msg' => 'دانش‌آموز یافت نشد.'], $CFG->wwwroot . '/students');
            return;
        }

        $cohortRaw = trim((string)($request['post']['cohort'] ?? ''));
        $englishRaw = trim((string)($request['post']['english'] ?? ''));
        $quantileRaw = trim((string)($request['post']['quantile'] ?? ''));
        $msgRaw = trim((string)($request['post']['msg'] ?? ''));

        $cohort = null;
        if ($cohortRaw !== '') {
            if (!ctype_digit($cohortRaw)) {
                self::respond(['success' => false, 'msg' => 'مقدار دوره/کوهورت باید عددی باشد.'], $CFG->wwwroot . '/students');
                return;
            }
            $cohort = (int)$cohortRaw;
        }

        $quantile = null;
        if ($quantileRaw !== '') {
            if (!ctype_digit($quantileRaw)) {
                self::respond(['success' => false, 'msg' => 'مقدار کوانتایل باید عددی باشد.'], $CFG->wwwroot . '/students');
                return;
            }
            $quantile = (int)$quantileRaw;
            if ($quantile <= 0 || $quantile > Student::maxQuantile()) {
                self::respond(['success' => false, 'msg' => 'کوانتایل باید بین ۱ و ' . Student::maxQuantile() . ' باشد.'], $CFG->wwwroot . '/students');
                return;
            }
        }

        $english = ($englishRaw === '') ? null : mb_substr($englishRaw, 0, 50, 'UTF-8');
        $msg = ($msgRaw === '') ? null : mb_substr($msgRaw, 0, 2000, 'UTF-8');

        $ok = Student::updateProfileFields($studentId, $cohort, $english, $quantile, $msg);
        if (!$ok) {
            self::respond(['success' => false, 'msg' => 'ذخیره تغییرات پروفایل دانش‌آموز ناموفق بود.'], $CFG->wwwroot . '/students');
            return;
        }

        foreach (['cohort' => $cohort, 'english' => $english, 'quantile' => $quantile] as $__k => $__v) {
            if (array_key_exists($__k, $student) && (string)($student[$__k] ?? '') !== (string)($__v ?? '')) {
                require_once __DIR__ . '/../services/enrollNotifier.php';
                EnrollNotifier::profileChanged($student);
                break;
            }
        }

        self::respond(['success' => true, 'msg' => 'اطلاعات پروفایل دانش‌آموز با موفقیت ذخیره شد.'], $CFG->wwwroot . '/students');
    }

    /** @return array{0:array,1:array<int,string>,2:bool} [ردیف‌های نامطمئن، نام‌ها، مودل در دسترس بود؟] */
    private static function cohortCandidates(): array {
        require_once __DIR__ . '/../services/userCache.php';
        $names = [];
        $idNumbers = [];
        $moodleOk = true;
        try {
            foreach ((Moodle::getUser(mode: 'all') ?: []) as $u) {
                $id = (int)($u['id'] ?? 0);
                $names[$id] = (string)($u['fullname'] ?? '');
                $idNumbers[$id] = (string)($u['idnumber'] ?? '');
            }
        } catch (Throwable $e) {
            Logger::warning('cohort audit: Moodle unavailable: ' . $e->getMessage(), 'students');
            $moodleOk = false;
            foreach (UserCache::displayMap() as $id => $u) {
                $names[(int)$id] = (string)($u['fullname'] ?? '');
            }
        }
        return [Student::cohortAudit(Student::getAll(), $idNumbers), $names, $moodleOk];
    }

    public static function cohortReport($request) {
        global $CFG, $MSG;
        [$rows, $names, $moodleOk] = self::cohortCandidates();
        $currentSeventh = Student::getCurrentSeventhCohort();
        // موارد قطعی‌تر اول؛ و حداکثر ۴۰۰ ردیف تا فرم از max_input_vars (پیش‌فرض ۱۰۰۰) رد نشود.
        uasort($rows, fn($a, $b) => ($a['reason'] === 'future' ? 0 : 1) <=> ($b['reason'] === 'future' ? 0 : 1));
        $total = count($rows);
        $rows = array_slice($rows, 0, 400, true);
        $subtitle = 'بررسی سال ورودی';
        return View::render('students/cohort', get_defined_vars());
    }

    public static function cohortFix($request) {
        global $CFG;
        require_once __DIR__ . '/../services/opLock.php';
        $back = $CFG->wwwroot . '/students/cohort';
        $ids = $request['post']['ids'] ?? [];
        $seen = $request['post']['seen'] ?? [];
        if (!is_array($ids) || !is_array($seen) || !$ids || ($request['post']['confirm'] ?? '') !== '1') {
            return self::respond(['success' => false, 'msg' => 'ردیف‌ها را انتخاب و تأیید کنید.'], $back);
        }
        $lock = OpLock::acquire('cohort-fix');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $back);
        }
        [$rows] = self::cohortCandidates();   // مقدار پیشنهادی همیشه در سرور محاسبه می‌شود
        $changes = [];
        $skipped = 0;
        foreach (Input::ids($ids) as $id) {
            $row = $rows[$id] ?? null;
            // «seen» = «قدیم:جدید»ِ نمایش‌داده‌شده؛ اگر از آن زمان فرق کرده باشد تغییر نمی‌دهیم.
            if (!$row || Input::str($seen[$id] ?? '') !== $row['old'] . ':' . $row['new'] || !Student::fixCohort($id, $row['old'], $row['new'])) {
                $skipped++;
                continue;
            }
            $changes[] = [$id, $row['old'], $row['new']];
        }
        foreach (array_chunk($changes, 40) as $chunk) {   // [شناسه، قدیم، جدید] برای برگرداندن دستی
            ActivityLog::record('students.cohort_fix', 'student', null, 'اصلاح سال ورودی', ['changes' => $chunk]);
        }
        return self::respond(['success' => (bool)$changes, 'msg' => 'اصلاح شد: ' . count($changes) . ' | ردشده: ' . $skipped], $back);
    }
}
