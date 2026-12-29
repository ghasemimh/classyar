<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../controllers/users.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../models/enroll.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../models/category.php';

class My {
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
            $solar = self::buildStudentSolarData($student);
            $subtitle = 'منظومه دروس من';
            return View::render('my/student', get_defined_vars());
        }

        if (Auth::checkRole(role: 'teacher')) {
            header('Location: ' . $CFG->wwwroot . '/panel');
            exit();
        }

        if (Auth::checkRole(role: 'guide')) {
            header('Location: ' . $CFG->wwwroot . '/enroll/admin');
            exit();
        }

        header('Location: ' . $CFG->wwwroot . '/dashboard');
        exit();
    }
}
