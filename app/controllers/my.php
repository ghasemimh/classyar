<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../controllers/users.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../models/enroll.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../models/category.php';
require_once __DIR__ . '/../models/student.php';
require_once __DIR__ . '/../services/flash.php';

class My {
    /** فاصلهٔ «نزدیک بودن» پیش از باز شدن پنجرهٔ ثبت‌نام (ساعت)؛ با $CFG->enrollredirecthours قابل تغییر است. */
    private const ENROLL_SOON_HOURS = 24;

    /**
     * پس از ورود، دانش‌آموز اگر پنجرهٔ ثبت‌نامش باز یا نزدیک است یک‌بار به صفحهٔ ثبت‌نام می‌رود.
     * هر ورود فقط یک‌بار بررسی می‌شود (بدون حلقه) و ?home=1 همیشه داشبورد را نشان می‌دهد.
     */
    private static function redirectToEnrollOnce(array $request, $student): void {
        global $CFG;
        if (!$student || !empty($_SESSION['IMPERSONATOR']) || isset($request['get']['home'])
            || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }
        $loginAt = (int)($_SESSION['AUTH']['login_at'] ?? 0);
        if ($loginAt <= 0 || (int)($_SESSION['AUTH']['enroll_checked'] ?? 0) === $loginAt) {
            return;
        }
        // اگر نشانه در سشن ذخیره نشود هدایت نمی‌کنیم.
        if (!SessionLock::ensureWritable()) {
            return;
        }
        $_SESSION['AUTH']['enroll_checked'] = $loginAt;

        try {
            if (!Auth::can('enroll.student') || Enroll::isStudentSuspended($student)) {
                return;
            }
            $term = Term::getRealActiveTerm();
            if (!$term) {
                return;
            }
            [$openTime, $closeTime] = Student::getComputedOpenClose($student, $term);
            $now = time();
            $soon = max(0, (int)($CFG->enrollredirecthours ?? self::ENROLL_SOON_HOURS)) * 3600;
            if ($openTime <= 0 || $closeTime <= 0 || $now > $closeTime || $now < $openTime - $soon) {
                return;
            }
        } catch (Throwable $e) {
            Logger::exception($e, 'My::redirectToEnrollOnce');
            return;
        }

        Flash::set($now >= $openTime ? 'پنجرهٔ ثبت‌نام شما باز است.' : 'پنجرهٔ ثبت‌نام شما به‌زودی باز می‌شود.', 'info');
        header('Location: ' . $CFG->wwwroot . '/enroll');
        exit();
    }

    private static function buildStudentSolarData($student): array {
        if (!$student) {
            return ['items' => [], 'total' => 0, 'term' => null, 'messages' => []];
        }

        // ترم مجاز دانش‌آموز (مدل Term)؛ به آخرین ترم تعریف‌شده برنمی‌گردد
        $context = Term::getContextInfo();
        $term = $context['effective_term'] ?? null;
        $termOptions = $context['options'] ?? [];
        if (!$term) {
            return ['items' => [], 'total' => 0, 'term' => null, 'messages' => []];
        }
        $readOnly = (int)$term['id'] !== (int)($context['real_active_term']['id'] ?? 0);

        $program = Enroll::getProgram((int)$student['id'], (int)$term['id']);

        $times = Enroll::getTimes();
        $timesMap = [];
        foreach ($times as $t) {
            if (!empty($t['id'])) {
                $timesMap[(string)$t['id']] = (string)($t['label'] ?? ('زنگ ' . $t['id']));
            }
        }

        $categories = Category::getCategory(mode: 'all');
        $categoriesMap = [];
        foreach ($categories as $c) {
            $categoriesMap[(int)$c['id']] = (string)($c['name'] ?? '');
        }
        // کمبود کلاس فقط برای ترم فعال معنا دارد
        $messages = $readOnly ? [] : Enroll::getMessages($student, (int)$term['id'], $times, $categoriesMap);

        $groups = [];
        $total = 0;
        foreach ($program as $row) {
            $catName = trim((string)($row['category_name'] ?? ''));
            if ($catName === '') {
                $catName = 'بدون دسته‌بندی';
            }
            if (!isset($groups[$catName])) {
                $groups[$catName] = [
                    'category' => $catName,
                    'count' => 0,
                    'classes' => []
                ];
            }

            $groups[$catName]['count']++;
            $groups[$catName]['classes'][] = [
                'class_id' => (int)($row['class_id'] ?? 0),
                'course_name' => (string)($row['course_name'] ?? ''),
                'time' => (string)($row['time'] ?? ''),
                'time_label' => self::buildTimeLabel((string)($row['time'] ?? ''), $timesMap)
            ];
            $total++;
        }

        $items = array_values($groups);
        usort($items, function ($a, $b) {
            $cmp = ((int)$b['count']) <=> ((int)$a['count']);
            if ($cmp !== 0) return $cmp;
            return strcmp((string)$a['category'], (string)$b['category']);
        });

        return [
            'items' => $items,
            'total' => $total,
            'term' => [
                'id' => (int)$term['id'],
                'name' => (string)($term['name'] ?? '')
            ],
            'term_options' => $termOptions,
            'read_only' => $readOnly,
            'messages' => $messages
        ];
    }

    private static function buildTimeLabel(string $timeCsv, array $timesMap): string {
        $parts = array_filter(array_map('trim', explode(',', $timeCsv)), fn($x) => $x !== '');
        if (empty($parts)) return '-';

        $labels = [];
        foreach ($parts as $p) {
            $labels[] = $timesMap[$p] ?? ('زنگ ' . $p);
        }
        return implode('، ', $labels);
    }

    public static function index($request) {
        global $CFG, $MSG;

        if (Auth::checkRole(role: 'admin')) {
            header('Location: ' . $CFG->wwwroot . '/dashboard');
            exit();
        }

        if (Auth::checkRole(role: 'student')) {
            $sessionUser = $_SESSION['USER'] ?? (object)[];
            $student = Enroll::getStudentByUser($sessionUser);
            self::redirectToEnrollOnce((array)$request, $student);
            $solar = self::buildStudentSolarData($student);
            $subtitle = 'منظومه دروس من';
            return View::render('my/student', get_defined_vars());
        }

        if (Auth::checkRole(role: 'teacher')) {
            header('Location: ' . $CFG->wwwroot . (Auth::can('teacher.panel') ? '/panel' : '/messages'));
            exit();
        }

        if (Auth::checkRole(role: 'guide')) {
            header('Location: ' . $CFG->wwwroot . (Auth::can('enroll.admin') ? '/enroll/admin' : '/messages'));
            exit();
        }

        header('Location: ' . $CFG->wwwroot . (Auth::can('dashboard.view') ? '/dashboard' : '/messages'));
        exit();
    }
}
