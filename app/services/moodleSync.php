<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/moodleAPI.php';
require_once __DIR__ . '/migrator.php';
require_once __DIR__ . '/jalali/CalendarUtils.php';

use Morilog\Jalali\CalendarUtils;

class MoodleSync {
    public static function toEnglishDigits(string $input): string {
        $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        $ar = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
        return str_replace(array_merge($fa, $ar), ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'], $input);
    }

    public static function jalaliStartYear(array $term): string {
        $termName = self::toEnglishDigits((string)($term['name'] ?? ''));
        if (preg_match('/(13|14)\d{2}/', $termName, $m)) {
            return $m[0];
        }

        $startTs = (int)($term['start'] ?? 0);
        if ($startTs > 0) {
            $gy = (int)date('Y', $startTs);
            $gm = (int)date('n', $startTs);
            $gd = (int)date('j', $startTs);
            $j = CalendarUtils::toJalali($gy, $gm, $gd);
            return str_pad((string)($j[0] ?? '9999'), 4, '9', STR_PAD_LEFT);
        }
        return '9999';
    }

    public static function termDigit(string $termName): string {
        if (mb_strpos($termName, 'تابستان') !== false) return '0';
        if (mb_strpos($termName, 'پاییز') !== false) return '1';
        if (mb_strpos($termName, 'بهار') !== false) return '2';
        return '9';
    }

    /**
     * کد فصل و سال تقویمی آن فصل: b05 بهار ۱۴۰۵، t04 تابستان ۱۴۰۴، p04 پاییز ۱۴۰۴.
     * فصل از نام ترم و اگر نبود از ماه شروع؛ سال از تاریخ شروع (ترم بهاری که از دی تا اسفند شروع شود، سال بعد است).
     */
    public static function seasonCode(array $term): string {
        $name = str_replace('ي', 'ی', (string)($term['name'] ?? ''));
        $startTs = (int)($term['start'] ?? 0);
        $jy = 0;
        $jm = 0;
        if ($startTs > 0) {
            $j = CalendarUtils::toJalali((int)date('Y', $startTs), (int)date('n', $startTs), (int)date('j', $startTs));
            $jy = (int)($j[0] ?? 0);
            $jm = (int)($j[1] ?? 0);
        }
        if (mb_strpos($name, 'تابستان') !== false) {
            $season = 't';
        } elseif (mb_strpos($name, 'پاییز') !== false) {
            $season = 'p';
        } elseif (mb_strpos($name, 'بهار') !== false) {
            $season = 'b';
        } elseif ($jm >= 4 && $jm <= 6) {
            $season = 't';
        } elseif ($jm >= 7 && $jm <= 10) {
            $season = 'p';
        } elseif ($jm > 0) {
            $season = 'b';
        } else {
            throw new Exception('فصل ترم مشخص نیست؛ نام ترم یا تاریخ شروع را اصلاح کنید.');
        }
        if ($jy <= 0) {
            $jy = (int)self::jalaliStartYear($term);
        } elseif ($season === 'b' && $jm >= 10) {
            $jy++;
        }
        return $season . str_pad((string)($jy % 100), 2, '0', STR_PAD_LEFT);
    }

    /** الگوریتم پایهٔ شماره: زنگ اول + رتبهٔ دو رقمی در آن زنگ. */
    private static function shortName(string $seasonCode, int $firstTime, int $rank): string {
        return $seasonCode . '-' . $firstTime . str_pad((string)$rank, 2, '0', STR_PAD_LEFT);
    }

    public static function courseTypeMeta(string $categoryName): array {
        $name = trim($categoryName);
        $name = str_replace(['ي', 'ك', '‌', ' '], ['ی', 'ک', '', ''], $name);
        $name = mb_strtolower($name);

        if (mb_strpos($name, 'انضباط') !== false) return ['digit' => '0', 'prefix' => 'n'];
        if (mb_strpos($name, 'دولتی') !== false) return ['digit' => '1', 'prefix' => 'd'];
        if (mb_strpos($name, 'پویش') !== false || mb_strpos($name, 'پویشی') !== false) return ['digit' => '2', 'prefix' => 'p'];
        if (mb_strpos($name, 'پیشرفت') !== false) return ['digit' => '3', 'prefix' => 'r'];
        return ['digit' => '9', 'prefix' => 'x'];
    }

    public static function groupLetter(int $index): string {
        $index = max(1, $index);
        $letters = '';
        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)) . $letters;
            $index = (int)floor($index / 26);
        }
        return $letters;
    }

    public static function firstTimeId(string $timeCsv): int {
        $items = array_filter(array_map('trim', explode(',', $timeCsv)), fn($x) => $x !== '');
        $nums = array_map('intval', $items);
        if (empty($nums)) return 0;
        sort($nums, SORT_NUMERIC);
        return (int)$nums[0];
    }

    public static function getDecoratedClasses(int $termId): array {
        global $CFG;
        $rows = DB::getAll("
            SELECT c.*, cr.name AS course_name, cr.crsid AS course_crsid, cat.name AS category_name
            FROM {$CFG->classestable} c
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id
            WHERE c.deleted = 0 AND c.term_id = :term_id
            ORDER BY c.course_id ASC, c.time ASC, c.id ASC
        ", [':term_id' => $termId]);

        usort($rows, function ($a, $b) {
            $courseCmp = ((int)$a['course_id']) <=> ((int)$b['course_id']);
            if ($courseCmp !== 0) return $courseCmp;
            $timeCmp = self::firstTimeId((string)($a['time'] ?? '')) <=> self::firstTimeId((string)($b['time'] ?? ''));
            if ($timeCmp !== 0) return $timeCmp;
            return ((int)$a['id']) <=> ((int)$b['id']);
        });

        $groupCounter = [];
        $groupCountByCourse = [];
        foreach ($rows as $row) {
            $cid = (int)$row['course_id'];
            $groupCountByCourse[$cid] = ($groupCountByCourse[$cid] ?? 0) + 1;
        }
        foreach ($rows as &$row) {
            $cid = (int)$row['course_id'];
            $groupCounter[$cid] = ($groupCounter[$cid] ?? 0) + 1;
            $row['course_rank'] = $groupCounter[$cid];
            $row['course_group_count'] = $groupCountByCourse[$cid] ?? 1;
        }
        unset($row);

        $slotCounter = [];
        foreach ($rows as &$row) {
            $firstTime = self::firstTimeId((string)($row['time'] ?? ''));
            $slotCounter[$firstTime] = ($slotCounter[$firstTime] ?? 0) + 1;
            $row['slot_rank'] = $slotCounter[$firstTime];
        }
        unset($row);

        return $rows;
    }

    public static function buildMoodleCoursePayload(array $classRow, array $term): array {
        $termName = (string)($term['name'] ?? '');
        $type = self::courseTypeMeta((string)($classRow['category_name'] ?? ''));
        if (($type['digit'] ?? '9') === '9') {
            $type = ['digit' => '2', 'prefix' => 'p'];
        }

        $groupIndex = (int)($classRow['course_rank'] ?? 1);
        $groupLetter = self::groupLetter($groupIndex);
        $groupDigit = (string)min(9, max(1, $groupIndex));

        $baseName = trim((string)($classRow['course_name'] ?? 'کلاس'));
        $fullName = $baseName;
        if ((int)($classRow['course_group_count'] ?? 1) > 1) {
            $fullName .= ' - ' . $groupLetter;
        }

        $firstTime = self::firstTimeId((string)($classRow['time'] ?? '0'));
        $slotRank = (int)($classRow['slot_rank'] ?? 1);

        $jalaliYear = self::jalaliStartYear($term);
        $termDigit = self::termDigit($termName);
        $shortName = self::shortName(self::seasonCode($term), $firstTime, $slotRank);

        $courseCrsidRaw = preg_replace('/\D+/', '', (string)($classRow['course_crsid'] ?? ''));
        $courseCode4 = str_pad(substr($courseCrsidRaw, -4), 4, '0', STR_PAD_LEFT);

        $idNumber = $jalaliYear
            . $termDigit
            . $type['digit']
            . $courseCode4
            . $groupDigit
            . '0';

        $startDate = (int)($term['start'] ?? 0);
        $endDate = (int)($term['end'] ?? 0);
        if ($endDate > 0 && $startDate > 0 && $endDate < $startDate) {
            $endDate = $startDate;
        }

        return [
            'fullname' => $fullName,
            'shortname' => $shortName,
            'idnumber' => $idNumber,
            'startdate' => $startDate,
            'enddate' => $endDate,
        ];
    }

    /** آیا مهاجرت 017 اجرا شده است؟ */
    public static function ready(): bool {
        global $CFG;
        static $ready = null;
        return $ready ??= (bool)Migrator::columnInfo((string)$CFG->classestable, 'mdl_shortname')
            && (bool)Migrator::columnInfo((string)$CFG->classestable, 'mdl_idnumber');
    }

    /**
     * کلاس‌های ترم به‌همراه payload نهایی: شناسهٔ قفل‌شده اگر هست، وگرنه اولین شمارهٔ آزاد از الگوریتم پایه.
     * کلاس‌های متصل‌نشده زودتر شماره می‌گیرند. فقط می‌خواند.
     */
    public static function plan(array $term): array {
        global $CFG;
        $rows = self::getDecoratedClasses((int)$term['id']);
        $takenShort = [];
        $takenId = [];
        if (self::ready()) {
            // کلاس‌های حذف‌شده هم: درسشان ممکن است هنوز در مودل باشد.
            foreach (DB::getAll("SELECT mdl_shortname, mdl_idnumber FROM {$CFG->classestable} WHERE mdl_shortname IS NOT NULL OR mdl_idnumber IS NOT NULL") as $r) {
                if ((string)$r['mdl_shortname'] !== '') $takenShort[mb_strtolower((string)$r['mdl_shortname'])] = true;
                if ((string)$r['mdl_idnumber'] !== '') $takenId[(string)$r['mdl_idnumber']] = true;
            }
        }
        $order = array_keys($rows);
        usort($order, fn($a, $b) => [(int)($rows[$a]['mdl_id'] ?? 0) > 0, $a] <=> [(int)($rows[$b]['mdl_id'] ?? 0) > 0, $b]);
        foreach ($order as $i) {
            $row = $rows[$i];
            $payload = self::buildMoodleCoursePayload($row, $term);

            $short = (string)($row['mdl_shortname'] ?? '');
            if ($short === '') {
                $season = self::seasonCode($term);
                $firstTime = self::firstTimeId((string)($row['time'] ?? '0'));
                $rank = (int)($row['slot_rank'] ?? 1);
                while (isset($takenShort[$short = self::shortName($season, $firstTime, $rank)])) {
                    $rank++;
                }
                $takenShort[$short] = true;
            }
            $payload['shortname'] = $short;

            $idNumber = (string)($row['mdl_idnumber'] ?? '');
            if ($idNumber === '') {
                $idNumber = self::freeIdNumber((string)$payload['idnumber'], (int)$row['id'], $takenId);
                $takenId[$idNumber] = true;
            }
            $payload['idnumber'] = $idNumber;
            $rows[$i]['payload'] = $payload;
        }
        return $rows;
    }

    /** رقم آخر idnumber برای رفع تکرار؛ اگر هر ده پر بود شناسهٔ کلاس افزوده می‌شود. */
    private static function freeIdNumber(string $base, int $classId, array $taken): string {
        for ($d = 0; $d <= 9; $d++) {
            $candidate = substr($base, 0, -1) . $d;
            if (!isset($taken[$candidate])) {
                return $candidate;
            }
        }
        return $base . '-' . $classId;
    }

    private static function ownedByOtherClass(int $mdlCourseId, int $classId): bool {
        global $CFG;
        return (bool)DB::getRow("SELECT id FROM {$CFG->classestable} WHERE mdl_id = :m AND id <> :c LIMIT 1", [':m' => $mdlCourseId, ':c' => $classId]);
    }

    /**
     * درس مودلِ متناظر با یک ردیف plan(). برای درس موجود، shortname و idnumber هرگز تغییر نمی‌کنند.
     * خطاهای مودل بالا می‌روند (هیچ‌وقت «آزاد» یا «پیدا نشد» فرض نمی‌شوند).
     * @return array{existing:?array,payload:array,by_idnumber:bool,in_category:bool}
     */
    public static function resolve(array $row, array $moodleById, array $moodleByIdNumber): array {
        if (!self::ready()) {
            throw new Exception('ابتدا مهاجرت دیتابیس ۰۱۷ را اجرا کنید (تنظیمات ← سلامت سامانه).');
        }
        $classId = (int)$row['id'];
        $mdlId = (int)($row['mdl_id'] ?? 0);
        $payload = $row['payload'];
        $out = ['existing' => null, 'payload' => $payload, 'by_idnumber' => false, 'in_category' => true];

        if ($mdlId > 0) {
            if (isset($moodleById[$mdlId])) {
                $out['existing'] = $moodleById[$mdlId];
            } elseif ($found = Moodle::getCourseByField('id', (string)$mdlId)) {
                // به دستهٔ دیگری منتقل شده: درس تازه نساز و جابه‌جایش هم نکن.
                $out['existing'] = $found;
                $out['in_category'] = false;
            }
        }
        if (!$out['existing']) {
            $match = $moodleByIdNumber[(string)$payload['idnumber']] ?? null;
            if ($match && !self::ownedByOtherClass((int)$match['id'], $classId)) {
                $out['existing'] = $match;
                $out['by_idnumber'] = true;
            }
        }
        if (!$out['existing'] && (string)($row['mdl_shortname'] ?? '') !== '') {
            $match = Moodle::getCourseByField('shortname', (string)$row['mdl_shortname']);
            if ($match && !self::ownedByOtherClass((int)$match['id'], $classId)) {
                $out['existing'] = $match;
                $out['in_category'] = false;
            }
        }
        if ($out['existing']) {
            $out['payload']['shortname'] = (string)($out['existing']['shortname'] ?? '');
            $out['payload']['idnumber'] = (string)($out['existing']['idnumber'] ?? '');
        }
        return $out;
    }

    /** فیلدهایی که روی درس موجود به‌روز می‌شوند (بدون shortname و idnumber). */
    public static function updateFields(array $resolved, int $categoryId): array {
        $p = $resolved['payload'];
        $fields = [
            'id' => (int)$resolved['existing']['id'],
            'fullname' => $p['fullname'],
            'startdate' => (int)$p['startdate'],
            'enddate' => (int)$p['enddate'],
            'visible' => 1,
        ];
        if ($resolved['in_category']) {
            $fields['categoryid'] = $categoryId;
        }
        return $fields;
    }

    /** اتصال و قفل شناسه. تا وقتی درس همان است، مقدار قفل‌شده بازنویسی نمی‌شود. */
    public static function link(array $row, int $mdlCourseId, string $shortname, string $idNumber): void {
        global $CFG;
        $same = (int)($row['mdl_id'] ?? 0) === $mdlCourseId;
        $short = $same ? 'COALESCE(mdl_shortname, :s)' : ':s';
        $idn = $same ? 'COALESCE(mdl_idnumber, :i)' : ':i';
        DB::query(
            "UPDATE {$CFG->classestable} SET mdl_id = :m, mdl_shortname = {$short}, mdl_idnumber = {$idn} WHERE id = :c",
            [':m' => $mdlCourseId, ':s' => $shortname !== '' ? $shortname : null, ':i' => $idNumber !== '' ? $idNumber : null, ':c' => (int)$row['id']]
        );
    }

    /** خطای مودل را نمی‌بلعد. */
    public static function assertShortnameAvailable(string $shortname, int $currentMoodleCourseId = 0): void {
        $existing = Moodle::getCourseByField('shortname', $shortname);
        if (!empty($existing) && (int)($existing['id'] ?? 0) !== $currentMoodleCourseId) {
            throw new Exception("Shortname already exists: {$shortname}");
        }
    }

    public static function enrolmentsWithFallback(array $enrolments): array {
        $success = 0;
        $failed = 0;
        $sampleError = '';

        if (empty($enrolments)) {
            return [0, 0, ''];
        }

        foreach (array_chunk($enrolments, 100) as $chunk) {
            try {
                Moodle::enrolUsers($chunk);
                $success += count($chunk);
                continue;
            } catch (Throwable $batchError) {
                // fallback per row
            }

            foreach ($chunk as $e) {
                try {
                    Moodle::enrolUsers([$e]);
                    $success++;
                } catch (Throwable $singleError) {
                    $errMsg = (string)$singleError->getMessage();
                    $isMessageFailure = stripos($errMsg, 'Message was not sent') !== false;
                    if ($isMessageFailure) {
                        try {
                            Moodle::assignRoles([[
                                'roleid' => (int)($e['roleid'] ?? 0),
                                'userid' => (int)($e['userid'] ?? 0),
                                'contextlevel' => 'course',
                                'instanceid' => (int)($e['courseid'] ?? 0),
                            ]]);
                            $success++;
                            continue;
                        } catch (Throwable $assignError) {
                            $errMsg = (string)$assignError->getMessage();
                        }
                    }

                    $failed++;
                    if ($sampleError === '') {
                        $sampleError = $errMsg;
                    }
                }
            }
        }

        return [$success, $failed, $sampleError];
    }
}