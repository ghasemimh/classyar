<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/moodleAPI.php';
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
        $shortNum = (string)$firstTime . str_pad((string)$slotRank, 2, '0', STR_PAD_LEFT);

        $jalaliYear = self::jalaliStartYear($term);
        $termDigit = self::termDigit($termName);
        $shortName = $type['prefix'] . '-' . substr($jalaliYear, -2) . $termDigit . '-' . $shortNum;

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

    public static function assertShortnameAvailable(string $shortname, int $currentMoodleCourseId = 0): void {
        try {
            $existing = Moodle::getCourseByField('shortname', $shortname);
        } catch (Throwable $e) {
            $existing = null;
        }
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