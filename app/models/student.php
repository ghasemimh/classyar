<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/setting.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/termWindow.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';

use Morilog\Jalali\CalendarUtils;

class Student {
    private static $columns = null;
    private static $keyColumn = null;

    private static function getColumns() {
        if (self::$columns !== null) {
            return self::$columns;
        }
        global $CFG;
        $cols = DB::getAll("SHOW COLUMNS FROM {$CFG->studentstable}");
        self::$columns = array_map(fn($c) => $c['Field'], $cols ?: []);
        return self::$columns;
    }

    private static function getKeyColumn() {
        if (self::$keyColumn !== null) {
            return self::$keyColumn;
        }
        $cols = self::getColumns();
        self::$keyColumn = in_array('user_id', $cols, true) ? 'user_id' : 'mdl_id';
        return self::$keyColumn;
    }

    public static function createStudent($mdl_id, $cohort = null, $english = null, $quantile = null, $msg = null, $suspend = 0) {
        global $CFG;

        $keyColumn = self::getKeyColumn();
        $columns = self::getColumns();

        User::ensureAutoIncrement();
        return DB::transaction(function () use ($mdl_id, $cohort, $english, $quantile, $msg, $suspend, $keyColumn, $columns) {
        global $CFG;
        $user_id = User::createUser($mdl_id, suspend: $suspend) ?: null;
        if (!$user_id && $keyColumn === 'user_id') {
            return false;
        }

        if (!$cohort) {
            $cohort = self::getCurrentSeventhCohort();   // سال تحصیلی شمسی، نه سال میلادی
        }
        if (!$english) {
            $english = $CFG->defaultenglish;
        }
        $quantile = self::clampQuantile((int)($quantile ?: self::maxQuantile()));

        $data = [];
        if ($keyColumn === 'user_id') {
            $data['user_id'] = $user_id;
        } else {
            $data['mdl_id'] = $mdl_id;
        }
        if (in_array('cohort', $columns, true)) {
            $data['cohort'] = $cohort;
        }
        if (in_array('english', $columns, true)) {
            $data['english'] = $english;
        }
        if (in_array('quantile', $columns, true)) {
            $data['quantile'] = $quantile;
        }
        if (in_array('msg', $columns, true)) {
            $data['msg'] = $msg;
        }
        if (in_array('suspend', $columns, true)) {
            $data['suspend'] = $suspend;
        }
        if (in_array('deleted', $columns, true)) {
            $data['deleted'] = 0;
        }

        if (empty($data)) {
            return false;
        }

        $id = (int)DB::insert($CFG->studentstable, $data);
        if ($id <= 0) {
            throw new RuntimeException('students.id is not AUTO_INCREMENT');
        }
        return $id;
        });
    }

    public static function getStudent($id = NULL, $mdl_id = NULL, $user_id = NULL) {
        global $CFG;
        $keyColumn = self::getKeyColumn();

        if ($id) {
            $id = (int)$id;
            return DB::getRow("
                SELECT * FROM {$CFG->studentstable}
                WHERE `id` = :id
                LIMIT 1
            ", [':id' => $id]);
        }

        if ($keyColumn === 'user_id' && $user_id) {
            $user_id = (int)$user_id;
            return DB::getRow("
                SELECT * FROM {$CFG->studentstable}
                WHERE `user_id` = :user_id
                LIMIT 1
            ", [':user_id' => $user_id]);
        }

        if ($keyColumn === 'mdl_id' && $mdl_id) {
            $mdl_id = (int)$mdl_id;
            return DB::getRow("
                SELECT * FROM {$CFG->studentstable}
                WHERE `mdl_id` = :mdl_id
                LIMIT 1
            ", [':mdl_id' => $mdl_id]);
        }

        return null;
    }

    public static function getAll($deleted = 0) {
        global $CFG;
        $columns = self::getColumns();
        $keyColumn = self::getKeyColumn();
        $where = [];
        if (in_array('deleted', $columns, true)) {
            $where[] = "`deleted` = " . (int)$deleted;
        }
        if (in_array('suspend', $columns, true)) {
            $where[] = "`suspend` = 0";
        }
        $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

        $students = DB::getAll("
            SELECT * FROM {$CFG->studentstable}
            $whereSql
            ORDER BY `id` DESC
        ");

        if ($keyColumn === 'user_id') {
            $userIds = array_values(array_filter(array_column($students, 'user_id')));
            if ($userIds) {
                $in = implode(',', array_map('intval', $userIds));
                $users = DB::getAll("SELECT id, mdl_id FROM {$CFG->userstable} WHERE id IN ($in)");
                $map = [];
                foreach ($users as $u) {
                    $map[$u['id']] = $u['mdl_id'];
                }
                foreach ($students as &$s) {
                    $s['mdl_id'] = $map[$s['user_id']] ?? null;
                }
                unset($s);
            }
        }

        return $students;
    }

    public static function updateQuantile($studentId, $quantile) {
        global $CFG;
        $columns = self::getColumns();
        if (!in_array('quantile', $columns, true)) {
            return false;
        }
        $studentId = (int)$studentId;
        $quantile = self::clampQuantile((int)$quantile);
        return DB::update($CFG->studentstable, [
            'quantile' => $quantile
        ], "`id` = $studentId");
    }

    public static function updateOpenClose($studentId, $openTime, $closeTime) {
        global $CFG;
        $columns = self::getColumns();
        if (!in_array('opentime', $columns, true) || !in_array('closetime', $columns, true)) {
            return false;
        }
        $studentId = (int)$studentId;
        return DB::update($CFG->studentstable, [
            'opentime' => $openTime,
            'closetime' => $closeTime
        ], "`id` = $studentId");
    }

    public static function updateProfileFields(int $studentId, ?int $cohort, ?string $english, ?int $quantile, ?string $msg): bool {
        global $CFG;
        $studentId = (int)$studentId;
        if ($studentId <= 0) {
            return false;
        }

        $columns = self::getColumns();
        $sets = [];
        $params = [':id' => $studentId];

        if (in_array('cohort', $columns, true)) {
            $sets[] = "cohort = :cohort";
            $params[':cohort'] = $cohort;
        }
        if (in_array('english', $columns, true)) {
            $sets[] = "english = :english";
            $params[':english'] = $english;
        }
        if (in_array('quantile', $columns, true)) {
            $sets[] = "quantile = :quantile";
            $params[':quantile'] = $quantile;
        }
        if (in_array('msg', $columns, true)) {
            $sets[] = "msg = :msg";
            $params[':msg'] = $msg;
        }

        if (empty($sets)) {
            return false;
        }

        DB::query(
            "UPDATE {$CFG->studentstable} SET " . implode(', ', $sets) . " WHERE id = :id",
            $params
        );
        return true;
    }

    /**
     * اولویت: override دانش‌آموز > بازهٔ پایه > بازهٔ ترم. فاصلهٔ گروه (quantile) فقط روی پایه/ترم اعمال می‌شود.
     * @return array{0:int,1:int} [باز شدن، بسته شدن]؛ صفر = تعیین نشده
     */
    public static function getComputedOpenClose($student, $term) {
        $termId = (int)($term['id'] ?? 0);
        $studentId = (int)($student['id'] ?? 0);
        [$openTime, $closeTime] = self::baseOpenClose($student, $term);

        // ستون‌های قدیمی (فقط در بعضی نصب‌های قدیمی وجود دارند)
        $columns = self::getColumns();
        if (in_array('opentime', $columns, true) && in_array('closetime', $columns, true)) {
            $openTime = (int)($student['opentime'] ?? 0) ?: $openTime;
            $closeTime = (int)($student['closetime'] ?? 0) ?: $closeTime;
        }

        $own = TermWindow::studentWindows($termId)[$studentId] ?? null;
        if ($own) {
            $openTime = (int)($own['open_time'] ?? 0) ?: $openTime;
            $closeTime = (int)($own['close_time'] ?? 0) ?: $closeTime;
        }

        return [$openTime, $closeTime];
    }

    /** بازه بدون override: پایه (اگر تعیین شده) وگرنه ترم، به‌اضافهٔ فاصلهٔ گروه. */
    public static function baseOpenClose($student, $term): array {
        $firstOpen = (int)($term['first_open_time'] ?? 0);
        $closeTime = (int)($term['close_time'] ?? 0);

        $grade = self::getGrade($student, $term);
        $window = $grade ? (TermWindow::gradeWindows((int)($term['id'] ?? 0))[$grade] ?? null) : null;
        if ($window) {
            $firstOpen = (int)($window['open_time'] ?? 0) ?: $firstOpen;
            $closeTime = (int)($window['close_time'] ?? 0) ?: $closeTime;
        }

        $quantile = self::clampQuantile((int)($student['quantile'] ?? 1));
        $duration = (int)Setting::getSetting('Quantiles Duration');
        return [$firstOpen ? $firstOpen + ($quantile - 1) * $duration : 0, $closeTime];
    }

    /** گروه ثبت‌نام همیشه بین ۱ و «تعداد گروه‌ها». */
    public static function clampQuantile(int $quantile): int {
        return max(1, min(self::maxQuantile(), $quantile));
    }

    public static function maxQuantile(): int {
        return max(1, (int)Setting::get('Quantiles Count'));
    }

    /**
     * پایه در ترمِ داده‌شده (سال تحصیلیِ شروع ترم)؛ بدون ترم، امروز.
     * فقط از cohort ذخیره‌شده؛ بدون cohort یا خارج از ۷ تا ۹ → 0 (نامشخص).
     */
    public static function getGrade($student, ?array $term = null) {
        $cohort = (int)($student['cohort'] ?? 0);
        $seventh = self::getCurrentSeventhCohort(self::termStart($term));
        if ($cohort <= 0 || $seventh <= 0) {
            return 0;
        }
        $grade = 7 + ($seventh - $cohort);
        return ($grade >= 7 && $grade <= 9) ? $grade : 0;
    }

    public static function getSeatColumn($student, ?array $term = null) {
        $grade = self::getGrade($student, $term);
        if (!in_array($grade, [7, 8, 9], true)) {
            return 'seat7';
        }
        return 'seat' . $grade;
    }

    /**
     * ردیف‌هایی که cohort آن‌ها درست به نظر نمی‌رسد (فقط گزارش؛ چیزی نمی‌نویسد).
     * future: cohort از پایهٔ هفتمِ امسال جلوتر است. idnumber: دو رقم اول idnumber مودل با مقدار ذخیره‌شده فرق دارد
     * (idnumber ممکن است الگوی دیگری داشته باشد؛ پس این فقط «مشکوک» است).
     * @param array<int,array> $students ردیف‌های Student::getAll()
     * @param array<int,string> $idNumbers نگاشت mdl_id → idnumber
     * @return array<int,array{id:int,mdl_id:int,old:int,new:int,reason:string}> کلید = شناسهٔ دانش‌آموز
     */
    public static function cohortAudit(array $students, array $idNumbers): array {
        $c7 = self::getCurrentSeventhCohort();
        if ($c7 <= 0) {
            return [];
        }
        $out = [];
        foreach ($students as $s) {
            $old = (int)($s['cohort'] ?? 0);
            $mdlId = (int)($s['mdl_id'] ?? 0);
            $fromId = self::extractCohortFromIdNumber($idNumbers[$mdlId] ?? '');
            $plausible = $fromId >= $c7 - 5 && $fromId <= $c7;
            if ($old > $c7) {
                $reason = 'future';
                $new = $plausible ? $fromId : $c7;
            } elseif ($old > 0 && $plausible && $fromId !== $old) {
                $reason = 'idnumber';
                $new = $fromId;
            } elseif ($old <= 0 && $plausible) {
                $reason = 'missing';
                $new = $fromId;
            } else {
                continue;
            }
            $out[(int)$s['id']] = ['id' => (int)$s['id'], 'mdl_id' => $mdlId, 'old' => $old, 'new' => $new, 'reason' => $reason];
        }
        return $out;
    }

    /** فقط وقتی مقدار فعلی هنوز همان مقدارِ دیده‌شده است تغییر می‌دهد. */
    public static function fixCohort(int $studentId, int $old, int $new): bool {
        global $CFG;
        return DB::query(
            "UPDATE {$CFG->studentstable} SET cohort = :new WHERE id = :id AND COALESCE(cohort, 0) = :old",
            [':new' => $new, ':id' => $studentId, ':old' => $old]
        )->rowCount() === 1;
    }

    private static function extractCohortFromIdNumber($idnumber) {
        $idnumber = (string)$idnumber;
        if ($idnumber === '') {
            return 0;
        }
        if (preg_match('/(\d{2})/', $idnumber, $m)) {
            return (int)$m[1];
        }
        return 0;
    }

    /** زمان شروع ترم، فقط اگر timestamp معتبر باشد (ستون VARCHAR است)؛ وگرنه null = امروز. */
    private static function termStart(?array $term): ?int {
        $start = (int)($term['start'] ?? 0);
        return $start >= 946684800 ? $start : null;   // ۲۰۰۰-۰۱-۰۱
    }

    public static function getCurrentSeventhCohort(?int $at = null) {
        global $CFG;
        $now = $at ?? time();
        $gy = (int)date('Y', $now);
        $gm = (int)date('n', $now);
        $gd = (int)date('j', $now);
        $j = CalendarUtils::toJalali($gy, $gm, $gd);
        $jYear = (int)($j[0] ?? 0);
        $jMonth = (int)($j[1] ?? 0);
        if ($jYear <= 0) {
            return 0;
        }

        $cohort = $jYear - (int)$CFG->yearofestablishmentiran;
        if ($jMonth > 0 && $jMonth < 4) {
            $cohort -= 1;
        }
        return $cohort > 0 ? $cohort : 0;
    }

    public static function getCohortForGrade(int $grade, ?array $term = null): int {
        if (!in_array($grade, [7, 8, 9], true)) {
            return 0;
        }
        $c7 = self::getCurrentSeventhCohort(self::termStart($term));
        if ($c7 <= 0) {
            return 0;
        }
        $cohort = $c7 - ($grade - 7);
        return $cohort > 0 ? $cohort : 0;
    }

    public static function ensureProfileForUser(int $userId, int $mdlId, $cohort = null, $english = null, $quantile = null, $msg = null, $suspend = 0): bool {
        global $CFG;
        $keyColumn = self::getKeyColumn();
        $columns = self::getColumns();

        if ($keyColumn === 'user_id' && $userId <= 0) {
            return false;
        }
        if ($keyColumn === 'mdl_id' && $mdlId <= 0) {
            return false;
        }

        $lookupVal = ($keyColumn === 'user_id') ? $userId : $mdlId;
        $existing = DB::getRow("
            SELECT id
            FROM {$CFG->studentstable}
            WHERE {$keyColumn} = :k
            ORDER BY id DESC
            LIMIT 1
        ", [':k' => $lookupVal]);

        if ($existing) {
            $sets = [];
            $params = [':id' => (int)$existing['id']];
            if (in_array('deleted', $columns, true)) {
                $sets[] = 'deleted = 0';
            }
            if (in_array('suspend', $columns, true)) {
                $sets[] = 'suspend = :suspend';
                $params[':suspend'] = (int)$suspend;
            }
            if (!empty($sets)) {
                DB::query("UPDATE {$CFG->studentstable} SET " . implode(', ', $sets) . " WHERE id = :id", $params);
            }
            return true;
        }

        if (!$cohort) {
            $cohort = self::getCurrentSeventhCohort();   // سال تحصیلی شمسی، نه سال میلادی
        }
        if (!$english) {
            $english = $CFG->defaultenglish;
        }
        $quantile = self::clampQuantile((int)($quantile ?: self::maxQuantile()));

        $data = [$keyColumn => $lookupVal];
        if (in_array('cohort', $columns, true)) $data['cohort'] = $cohort;
        if (in_array('english', $columns, true)) $data['english'] = $english;
        if (in_array('quantile', $columns, true)) $data['quantile'] = $quantile;
        if (in_array('msg', $columns, true)) $data['msg'] = $msg;
        if (in_array('suspend', $columns, true)) $data['suspend'] = (int)$suspend;
        if (in_array('deleted', $columns, true)) $data['deleted'] = 0;

        $id = (int)DB::insert($CFG->studentstable, $data);
        if ($id <= 0) {
            throw new RuntimeException('students.id is not AUTO_INCREMENT');
        }
        return true;
    }
}
