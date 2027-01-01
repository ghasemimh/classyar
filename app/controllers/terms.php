<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../services/input.php';

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';
use Morilog\Jalali\CalendarUtils;

require_once __DIR__ . '/../services/syncErrors.php';
require_once __DIR__ . '/../services/activityLog.php';

class Terms {
    private static function canSwitchTermContext(): bool {
        return Auth::hasPermission(role: 'guide') || Auth::checkRole(role: 'teacher') || Auth::checkRole(role: 'student');
    }

    private static function backOrDefault(string $defaultUrl): string {
        global $CFG;
        $ref = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($ref !== '' && str_starts_with($ref, $CFG->wwwroot)) {
            return $ref;
        }
        return $defaultUrl;
    }

    private static function hasTermMdlColumn(): bool {
        global $CFG;
        $col = DB::getRow("SHOW COLUMNS FROM {$CFG->termstable} LIKE 'mdl_id'");
        return !empty($col);
    }

    private static function createMoodleTermCategory(string $termName): int {
        global $MDL;
        $parentId = (int)($MDL->defaultParentCategoryId ?? 1);
        return Moodle::createCategory([
            'name' => $termName,
            'parent' => $parentId
        ]);
    }

    private static function ensureMoodleCategoryForTerm(array $term): int {
        global $CFG;
        $termId = (int)($term['id'] ?? 0);
        $mdlId = (int)($term['mdl_id'] ?? 0);
        $name = trim((string)($term['name'] ?? ''));

        if ($mdlId > 0) {
            Moodle::updateCategory([
                'id' => $mdlId,
                'name' => $name
            ]);
            return $mdlId;
        }

        $newMdlId = self::createMoodleTermCategory($name);
        DB::query("UPDATE {$CFG->termstable} SET mdl_id = :mdl_id WHERE id = :id", [
            ':mdl_id' => $newMdlId,
            ':id' => $termId
        ]);
        return $newMdlId;
    }

    private static function normalizeDigits($str) {
        if ($str === null) return '';
        $map = [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ];
        return strtr($str, $map);
    }

    private static function jalaliToTimestamp($str) {
        if (!$str) return null;
        $raw = self::normalizeDigits(trim($str));
        $raw = preg_replace('/[^\d\/\-\:\s]/u', ' ', $raw);
        $raw = preg_replace('/\s+/', ' ', $raw);
        $raw = trim($raw);

        if (is_numeric($raw)) {
            return intval($raw);
        }

        if (!preg_match('/(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $raw, $m)) {
            return null;
        }
        $jy = intval($m[1]);
        $jm = intval($m[2]);
        $jd = intval($m[3]);
        if (!$jy || !$jm || !$jd) return null;

        $g = CalendarUtils::toGregorian($jy, $jm, $jd);
        $hh = 0; $mm = 0; $ss = 0;
        if (preg_match('/(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/', $raw, $t)) {
            $hh = intval($t[1] ?? 0);
            $mm = intval($t[2] ?? 0);
            $ss = intval($t[3] ?? 0);
        }
        return mktime($hh, $mm, $ss, $g[1], $g[2], $g[0]);
    }

    public static function index($request) {
        global $CFG, $MSG;


        $terms = Term::getTerm(mode: 'all');
        $msg = null;
        return View::render('terms/index', get_defined_vars());
    }

    public static function store($request) {
        global $CFG, $MSG;
        if (!self::hasTermMdlColumn()) {
            return self::respond(['success' => false, 'msg' => 'فیلد terms.mdl_id وجود ندارد.'], $CFG->wwwroot . "/term");
        }

        $post = $request['post'] ?? [];
        $name = trim($post['name'] ?? '');
        $start = trim($post['start'] ?? '');
        $end = trim($post['end'] ?? '');
        $first_open_time = trim($post['first_open_time'] ?? '');
        $close_time = trim($post['close_time'] ?? '');
        $start_display = trim($post['start_display'] ?? '');
        $end_display = trim($post['end_display'] ?? '');
        $first_open_display = trim($post['first_open_time_display'] ?? '');
        $close_display = trim($post['close_time_display'] ?? '');
        $editable = isset($post['editable']) ? 1 : 0;

        if (!$name) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/term");
        }

        $startTs = is_numeric($start) ? intval($start) : self::jalaliToTimestamp($start_display);
        $endTs = is_numeric($end) ? intval($end) : self::jalaliToTimestamp($end_display);
        $firstOpenTs = is_numeric($first_open_time) ? intval($first_open_time) : self::jalaliToTimestamp($first_open_display);
        $closeTs = is_numeric($close_time) ? intval($close_time) : self::jalaliToTimestamp($close_display);

        if (!$startTs || !$endTs) {
            return self::respond(['success' => false, 'msg' => 'تاریخ شروع و پایان معتبر نیست.'], $CFG->wwwroot . "/term");
        }

        if ($startTs >= $endTs) {
            return self::respond(['success' => false, 'msg' => 'زمان شروع باید قبل از پایان باشد.'], $CFG->wwwroot . "/term");
        }

        if ($firstOpenTs && ($firstOpenTs < $startTs || $firstOpenTs > $endTs)) {
            return self::respond(['success' => false, 'msg' => 'اولین زمان باز باید داخل بازه ترم باشد.'], $CFG->wwwroot . "/term");
        }
        if ($closeTs && ($closeTs < $startTs || $closeTs > $endTs)) {
            return self::respond(['success' => false, 'msg' => 'زمان بسته‌شدن باید داخل بازه ترم باشد.'], $CFG->wwwroot . "/term");
        }
        if ($firstOpenTs && $closeTs && $firstOpenTs > $closeTs) {
            return self::respond(['success' => false, 'msg' => 'اولین زمان باز نباید بعد از زمان بسته‌شدن باشد.'], $CFG->wwwroot . "/term");
        }

        // بررسی همپوشانی و ساخت ترم (و دستهٔ مودل) زیر یک قفل
        $lock = OpLock::acquire('term-write');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . "/term");
        }

        if (Term::hasOverlap($startTs, $endTs)) {
            return self::respond(['success' => false, 'msg' => 'بازه زمانی این ترم با ترم دیگری همپوشانی دارد.'], $CFG->wwwroot . "/term");
        }

        $id = Term::create($name, $startTs, $endTs, $firstOpenTs, $closeTs, $editable);
        if ($id) {
            try {
                $mdlCategoryId = self::createMoodleTermCategory($name);
                DB::query("UPDATE {$CFG->termstable} SET mdl_id = :mdl_id WHERE id = :id", [
                    ':mdl_id' => $mdlCategoryId,
                    ':id' => (int)$id
                ]);
            } catch (Throwable $e) {
                Logger::exception($e, 'Terms::store');
                SyncErrors::record('term', 'sync', (int)$id, $e->getMessage());
                Term::softDelete($id);
                return self::respond(['success' => false, 'msg' => 'ایجاد ترم در مودل ناموفق بود: ' . $e->getMessage()], $CFG->wwwroot . "/term");
            }

            ActivityLog::record('terms.create', 'term', (int)$id, 'ایجاد ترم', ['name' => $name]);
            return self::respond(['success' => true, 'msg' => 'ترم با موفقیت ایجاد شد و دسته‌بندی مودل نیز ساخته شد.', 'id' => $id], $CFG->wwwroot . "/term");
        }

        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], $CFG->wwwroot . "/term");
    }

    public static function update($request) {
        global $CFG, $MSG;
        if (!self::hasTermMdlColumn()) {
            return self::respond(['success' => false, 'msg' => 'فیلد terms.mdl_id وجود ندارد.'], $CFG->wwwroot . "/term");
        }

        $id = $request['route'][0] ?? NULL;
        $post = $request['post'] ?? [];
        $name = trim($post['name'] ?? '');
        $start = trim($post['start'] ?? '');
        $end = trim($post['end'] ?? '');
        $first_open_time = trim($post['first_open_time'] ?? '');
        $close_time = trim($post['close_time'] ?? '');
        $start_display = trim($post['start_display'] ?? '');
        $end_display = trim($post['end_display'] ?? '');
        $first_open_display = trim($post['first_open_time_display'] ?? '');
        $close_display = trim($post['close_time_display'] ?? '');
        $editable = isset($post['editable']) ? 1 : 0;

        if (!$id || !$name) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/term");
        }

        $lock = OpLock::acquire('term-write');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . "/term");
        }

        $term = Term::getTerm(id: $id);
        if (!$term) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . "/term");
        }
        $isLocked = ((int)($term['editable'] ?? 0) !== 1);
        if ($isLocked) {
            if ($editable !== 1) {
                return self::respond(['success' => false, 'msg' => 'این ترم قفل است. برای بازکردن آن، گزینه «قابل ویرایش» را فعال کنید.'], $CFG->wwwroot . "/term");
            }

            $unlockOk = Term::update(
                $id,
                (string)($term['name'] ?? ''),
                (int)($term['start'] ?? 0),
                (int)($term['end'] ?? 0),
                (int)($term['first_open_time'] ?? 0),
                (int)($term['close_time'] ?? 0),
                1
            );
            if ($unlockOk) {
                ActivityLog::record('terms.update', 'term', (int)$id, 'بازکردن قفل ترم');
                return self::respond(['success' => true, 'msg' => 'ترم از حالت قفل خارج شد و اکنون قابل ویرایش است.'], $CFG->wwwroot . "/term");
            }
            return self::respond(['success' => false, 'msg' => $MSG->unknownerror], $CFG->wwwroot . "/term");
        }

        $startTs = is_numeric($start) ? intval($start) : self::jalaliToTimestamp($start_display);
        $endTs = is_numeric($end) ? intval($end) : self::jalaliToTimestamp($end_display);
        $firstOpenTs = is_numeric($first_open_time) ? intval($first_open_time) : self::jalaliToTimestamp($first_open_display);
        $closeTs = is_numeric($close_time) ? intval($close_time) : self::jalaliToTimestamp($close_display);

        if (!$startTs || !$endTs) {
            return self::respond(['success' => false, 'msg' => 'تاریخ شروع و پایان معتبر نیست.'], $CFG->wwwroot . "/term");
        }

        if ($startTs >= $endTs) {
            return self::respond(['success' => false, 'msg' => 'زمان شروع باید قبل از پایان باشد.'], $CFG->wwwroot . "/term");
        }

        if ($firstOpenTs && ($firstOpenTs < $startTs || $firstOpenTs > $endTs)) {
            return self::respond(['success' => false, 'msg' => 'اولین زمان باز باید داخل بازه ترم باشد.'], $CFG->wwwroot . "/term");
        }
        if ($closeTs && ($closeTs < $startTs || $closeTs > $endTs)) {
            return self::respond(['success' => false, 'msg' => 'زمان بسته‌شدن باید داخل بازه ترم باشد.'], $CFG->wwwroot . "/term");
        }
        if ($firstOpenTs && $closeTs && $firstOpenTs > $closeTs) {
            return self::respond(['success' => false, 'msg' => 'اولین زمان باز نباید بعد از زمان بسته‌شدن باشد.'], $CFG->wwwroot . "/term");
        }

        if (Term::hasOverlap($startTs, $endTs, $id)) {
            return self::respond(['success' => false, 'msg' => 'بازه زمانی این ترم با ترم دیگری همپوشانی دارد.'], $CFG->wwwroot . "/term");
        }

        $ok = Term::update($id, $name, $startTs, $endTs, $firstOpenTs, $closeTs, $editable);
        if ($ok) {
            ActivityLog::record('terms.update', 'term', (int)$id, 'ویرایش ترم', ['name' => $name, 'start' => $startTs, 'end' => $endTs, 'editable' => $editable]);
            $updatedTerm = Term::getTerm(id: $id);
            try {
                self::ensureMoodleCategoryForTerm($updatedTerm ?: ['id' => $id, 'name' => $name, 'mdl_id' => 0]);
            } catch (Throwable $e) {
                Logger::exception($e, 'Terms::update');
                SyncErrors::record('term', 'sync', (int)$id, $e->getMessage());
                return self::respond(['success' => false, 'msg' => 'ترم ذخیره شد ولی بروزرسانی دسته مودل ناموفق بود: ' . $e->getMessage()], $CFG->wwwroot . "/term");
            }
            SyncErrors::resolve('term', 'sync', (int)$id);
            return self::respond(['success' => true, 'msg' => 'ترم و دسته‌بندی مودل با موفقیت بروزرسانی شد.'], $CFG->wwwroot . "/term");
        }

        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], $CFG->wwwroot . "/term");
    }

    public static function delete($request) {
        global $CFG, $MSG;

        $id = $request['route'][0] ?? NULL;
        if (!$id) return self::respond(['success' => false, 'msg' => $MSG->idnotgiven], '');

        $term = Term::getTerm(id: $id);
        if (!$term) return self::respond(['success' => false, 'msg' => $MSG->baddata], '');

        if ((int)($term['editable'] ?? 0) !== 1) {
            return self::respond(['success' => false, 'blocked' => true, 'msg' => 'ترم قفل است؛ برای حذف، اول قفل آن را باز کنید.'], '');
        }

        $now = time();
        $start = (int)($term['start'] ?? 0);
        $end = (int)($term['end'] ?? 0);
        if ($start > 0 && $end > 0 && $now >= $start && $now <= $end) {
            return self::respond([
                'success' => false,
                'blocked' => true,
                'msg' => 'ترم فعال قابل حذف نیست.'
            ], '');
        }

        $blockers = Term::getDeleteBlockers($id);
        if (!empty($blockers['classes'])) {
            $count = (int)$blockers['classes'];
            return self::respond([
                'success' => false,
                'blocked' => true,
                'msg' => "این ترم در {$count} کلاس استفاده شده و قابل حذف نیست."
            ], '');
        }

        $ok = Term::softDelete($id);
        if ($ok) ActivityLog::record('terms.delete', 'term', (int)$id, 'حذف ترم', ['name' => (string)($term['name'] ?? '')]);
        if ($ok) return self::respond(['success' => true, 'msg' => 'ترم با موفقیت حذف شد.', 'id' => $id], '');
        return self::respond(['success' => false, 'msg' => $MSG->unknownerror], '');
    }

    public static function switchContext($request) {
        global $CFG, $MSG;
        if (!self::canSwitchTermContext()) {
            return self::respond(['success' => false, 'msg' => $MSG->notallowed], $CFG->wwwroot);
        }

        $routeTermId = (int)($request['route'][0] ?? 0);
        $postTermId = (int)($request['post']['term_id'] ?? 0);
        $termId = $routeTermId > 0 ? $routeTermId : $postTermId;
        if ($termId <= 0) {
            return self::respond(['success' => false, 'msg' => 'ترم انتخاب‌شده معتبر نیست.'], self::backOrDefault($CFG->wwwroot));
        }

        // دانش‌آموز: فقط ترم فعال یا ترم دارای ثبت‌نام؛ نتیجه در «منظومه» دیده می‌شود
        $isStudent = Auth::checkRole(role: 'student');
        if ($isStudent) {
            $allowed = array_map('intval', array_column(Term::getContextInfo()['options'] ?? [], 'id'));
            if (!in_array($termId, $allowed, true)) {
                return self::respond(['success' => false, 'msg' => $MSG->notallowed], $CFG->wwwroot . '/?home=1');
            }
        }

        if (!Term::setContextTerm($termId)) {
            return self::respond(['success' => false, 'msg' => 'ترم انتخاب‌شده یافت نشد.'], self::backOrDefault($CFG->wwwroot));
        }

        return self::respond(['success' => true, 'msg' => 'ترم کاری با موفقیت تغییر کرد.'],
            $isStudent ? $CFG->wwwroot . '/?home=1' : self::backOrDefault($CFG->wwwroot));
    }

    public static function resetContext($request) {
        global $CFG, $MSG;
        if (!self::canSwitchTermContext()) {
            return self::respond(['success' => false, 'msg' => $MSG->notallowed], $CFG->wwwroot);
        }

        Term::clearContextTerm();
        return self::respond(['success' => true, 'msg' => 'ترم کاری به حالت خودکار بازگشت.'], self::backOrDefault($CFG->wwwroot));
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
        if ($redirectUrl !== '') {
            $redirectUrl = preg_replace('/([?&])msg=[^&]*(&?)/', '$1', $redirectUrl);
            $redirectUrl = str_replace(['?&', '&&'], ['?', '&'], $redirectUrl);
            $redirectUrl = rtrim($redirectUrl, '?&');
            header("Location: $redirectUrl");
            exit();
        }
        return $data;
    }

    public static function windows($request) {
        global $CFG, $MSG;
        require_once __DIR__ . '/../models/student.php';
        require_once __DIR__ . '/../services/userCache.php';
        $term = Term::getTerm(id: (int)($request['route'][0] ?? 0));
        if (!$term) {
            return Router::abort(404);
        }
        $termId = (int)$term['id'];
        $ready = TermWindow::ready();
        $gradeWindows = TermWindow::gradeWindows($termId);
        $overrides = TermWindow::studentWindows($termId);
        $names = UserCache::displayMap();
        $students = [];
        foreach (Student::getAll() as $s) {
            $students[(int)$s['id']] = [
                'name' => (string)($names[(int)($s['mdl_id'] ?? 0)]['fullname'] ?? '') ?: ('دانش‌آموز #' . (int)$s['id']),
                'grade' => Student::getGrade($s, $term),
            ];
        }
        $subtitle = 'بازه‌های ثبت‌نام';
        return View::render('terms/windows', get_defined_vars());
    }

    /** خالی → null (ارث‌بری)؛ متن نامعتبر → false. */
    private static function parseWindowTime(string $raw) {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $ts = self::jalaliToTimestamp($raw);
        return ($ts && $ts > 0) ? (int)$ts : false;
    }

    public static function saveWindows($request) {
        global $CFG;
        require_once __DIR__ . '/../models/student.php';
        require_once __DIR__ . '/../services/flash.php';
        require_once __DIR__ . '/../services/opLock.php';
        $term = Term::getTerm(id: (int)($request['route'][0] ?? 0));
        if (!$term) {
            return Router::abort(404);
        }
        $termId = (int)$term['id'];
        $back = $CFG->wwwroot . '/term/windows/' . $termId;
        $fail = fn(string $msg) => self::respond(['success' => false, 'msg' => $msg], $back);
        if (!TermWindow::ready()) {
            return $fail('ابتدا مهاجرت‌های دیتابیس (۰۱۵ و ۰۱۶) را اجرا کنید.');
        }
        if ((int)($term['editable'] ?? 0) !== 1) {
            return $fail('این ترم قفل است.');
        }
        $lock = OpLock::acquire('term-windows');
        if (is_string($lock)) {
            return $fail($lock);
        }
        $post = $request['post'] ?? [];
        $userId = (int)($_SESSION['USER']->id ?? 0);
        $inTerm = fn($ts) => $ts === null || ($ts >= (int)$term['start'] && $ts <= (int)$term['end']);
        $action = Input::str($post['action'] ?? '');
        $opens = is_array($post['open'] ?? null) ? $post['open'] : [];
        $closes = is_array($post['close'] ?? null) ? $post['close'] : [];

        if ($action === 'grades') {
            $rows = [];
            foreach ([7, 8, 9] as $g) {
                $open = self::parseWindowTime(Input::str($opens[$g] ?? ''));
                $close = self::parseWindowTime(Input::str($closes[$g] ?? ''));
                if ($open === false || $close === false || !$inTerm($open) || !$inTerm($close)) {
                    return $fail("پایهٔ {$g}: تاریخ نامعتبر یا بیرون از بازهٔ ترم است. چیزی ذخیره نشد.");
                }
                $o = $open ?? (int)($term['first_open_time'] ?? 0);
                $c = $close ?? (int)($term['close_time'] ?? 0);
                if (($open !== null || $close !== null) && $o && $c && $c <= $o) {
                    return $fail("پایهٔ {$g}: زمان بستن باید بعد از زمان باز شدن باشد. چیزی ذخیره نشد.");
                }
                $rows[$g] = [$open, $close];
            }
            $before = TermWindow::gradeWindows($termId);
            DB::transaction(function () use ($rows, $termId, $userId) {
                foreach ($rows as $g => [$open, $close]) {
                    TermWindow::saveGradeWindow($termId, $g, $open, $close, $userId);
                }
            });
            ActivityLog::record('terms.windows_grade', 'term', $termId, 'تغییر بازهٔ ثبت‌نام پایه‌ها', ['before' => array_values($before), 'after' => $rows]);
            // اگر آخرین گروه بعد از بسته شدن باز شود، هشدار
            $late = [];
            $offset = (Student::maxQuantile() - 1) * (int)Setting::getSetting('Quantiles Duration');
            foreach ($rows as $g => [$open, $close]) {
                $o = $open ?? (int)($term['first_open_time'] ?? 0);
                $c = $close ?? (int)($term['close_time'] ?? 0);
                if ($o && $c && $o + $offset >= $c) {
                    $late[] = $g;
                }
            }
            return self::respond(['success' => true, 'msg' => 'ذخیره شد.' . ($late ? ' هشدار: در پایهٔ ' . implode('، ', $late) . ' آخرین گروه فرصت ثبت‌نام ندارد.' : '')], $back);
        }

        if ($action !== 'students' && $action !== 'delete' && $action !== 'delete_batch') {
            return $fail('درخواست نامعتبر است.');
        }

        // دانش‌آموزان هدف
        $byId = [];
        foreach (Student::getAll() as $s) {
            $byId[(int)$s['id']] = $s;
        }
        $existing = TermWindow::studentWindows($termId);
        if ($action === 'delete_batch') {
            $batch = Input::str($post['batch_id'] ?? '');
            $ids = array_keys(array_filter($existing, fn($r) => $batch !== '' && (string)$r['batch_id'] === $batch));
        } elseif ($action === 'students' && ($post['target'] ?? '') === 'grade') {
            $g = (int)Input::str($post['grade'] ?? 0);
            $ids = in_array($g, [7, 8, 9], true) ? array_keys(array_filter($byId, fn($s) => Student::getGrade($s, $term) === $g)) : [];
        } else {
            // یک رشتهٔ «۱,۲,۳» تا به max_input_vars نخورد
            $ids = Input::ids($post['ids'] ?? '');
        }
        if (!$ids) {
            return $fail('دانش‌آموزی انتخاب نشده است.');
        }

        if ($action !== 'students') {
            $removed = [];
            DB::transaction(function () use ($ids, $termId, $existing, &$removed) {
                foreach ($ids as $id) {
                    if (isset($existing[$id])) {
                        TermWindow::deleteStudentWindow((int)$id, $termId);
                        $removed[] = [(int)$id, $existing[$id]['open_time'], $existing[$id]['close_time']];
                    }
                }
            });
            foreach (array_chunk($removed, 40) as $chunk) {
                ActivityLog::record('terms.windows_override_delete', 'term', $termId, 'حذف override بازهٔ ثبت‌نام', ['rows' => $chunk]);
            }
            return self::respond(['success' => (bool)$removed, 'msg' => 'حذف شد: ' . count($removed)], $back);
        }

        $open = self::parseWindowTime(Input::str($post['open_time'] ?? ''));
        $close = self::parseWindowTime(Input::str($post['close_time'] ?? ''));
        if ($open === false || $close === false || ($open === null && $close === null) || !$inTerm($open) || !$inTerm($close)) {
            return $fail('دست‌کم یک تاریخ معتبر و داخل بازهٔ ترم وارد کنید.');
        }
        $batchId = bin2hex(random_bytes(8));
        $note = mb_substr(trim(Input::str($post['note'] ?? '')), 0, 255, 'UTF-8');
        $saved = [];
        $skipped = 0;
        DB::transaction(function () use ($ids, $byId, $term, $termId, $open, $close, $batchId, $note, $userId, &$saved, &$skipped) {
            foreach ($ids as $id) {
                if (!isset($byId[$id])) {
                    $skipped++;
                    continue;
                }
                [$baseOpen, $baseClose] = Student::baseOpenClose($byId[$id], $term);
                $o = $open ?? $baseOpen;
                $c = $close ?? $baseClose;
                if ($o && $c && $c <= $o) {
                    $skipped++;
                    continue;
                }
                TermWindow::saveStudentWindow((int)$id, $termId, $open, $close, $batchId, $note, $userId);
                $saved[] = (int)$id;
            }
        });
        foreach (array_chunk($saved, 100) as $chunk) {
            ActivityLog::record('terms.windows_override', 'term', $termId, 'override بازهٔ ثبت‌نام', ['batch_id' => $batchId, 'open' => $open, 'close' => $close, 'students' => $chunk]);
        }
        return self::respond(['success' => (bool)$saved, 'msg' => 'ثبت شد: ' . count($saved) . ' | ردشده (بازهٔ نامعتبر): ' . $skipped], $back);
    }
}
