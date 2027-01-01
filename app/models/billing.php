<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/setting.php';
require_once __DIR__ . '/student.php';

/** محاسبهٔ صورت‌حساب دانش‌آموزان از کلاس‌های انتخابی (جایگزین prnInvoice/invoices در app8). */
class Billing {
    /** عدد را از متن (با رقم فارسی/عربی و جداکننده) می‌خواند؛ نامعتبر = 0. */
    public static function toNumber($value): float {
        if (is_int($value) || is_float($value)) {
            return max(0.0, (float)$value);
        }
        if (!is_string($value)) {
            return 0.0;
        }
        $v = strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        $v = preg_replace('/[^0-9.]/', '', $v) ?? '';
        return is_numeric($v) ? max(0.0, (float)$v) : 0.0;
    }

    /** عدد با جداکنندهٔ هزارگان و رقم فارسی. */
    public static function fa($number): string {
        return strtr(number_format((float)$number), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬']);
    }

    public static function multiplier(): int {
        return max(1, (int)Setting::get('Price Multiplier'));
    }

    /** @return array<int,array<int,array{name:string,price:float}>> ملزومات هر پایه */
    public static function extras(): array {
        $data = json_decode((string)Setting::get('Invoice Extras'), true);
        $out = [];
        foreach (is_array($data) ? $data : [] as $grade => $items) {
            foreach (is_array($items) ? $items : [] as $item) {
                if (is_array($item) && trim((string)($item['name'] ?? '')) !== '') {
                    $out[(int)$grade][] = ['name' => trim((string)$item['name']), 'price' => self::toNumber($item['price'] ?? 0)];
                }
            }
        }
        return $out;
    }

    /**
     * @return array<int,array<string,mixed>> یک ردیف برای هر دانش‌آموزی که در این ترم کلاس دارد
     *   (student_id, mdl_id, name, username, grade, mobile, items[{name,price}], sum, total, suspended)
     */
    public static function rows(int $termId, ?int $onlyStudentId = null): array {
        global $CFG;
        $params = [':term' => $termId];
        $filter = '';
        if ($onlyStudentId !== null) {
            $filter = ' AND s.id = :sid';
            $params[':sid'] = $onlyStudentId;
        }
        $data = DB::getAll("
            SELECT s.id AS student_id, s.cohort, u.mdl_id, u.suspend, co.name AS course_name, c.price
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0 AND c.term_id = :term
            JOIN {$CFG->coursestable} co ON co.id = c.course_id
            JOIN {$CFG->studentstable} s ON s.id = e.student_id AND s.deleted = 0
            JOIN {$CFG->userstable} u ON u.id = s.user_id
            WHERE e.deleted = 0{$filter}
            ORDER BY s.id, c.time, c.id
        ", $params);

        $extras = self::extras();
        $mult = self::multiplier();
        $names = self::moodleMap();
        require_once __DIR__ . '/term.php';
        $gradeTerm = Term::getTerm(id: $termId) ?: null;
        $byStudent = [];
        foreach ($data as $r) {
            $sid = (int)$r['student_id'];
            if (!isset($byStudent[$sid])) {
                $grade = (int)Student::getGrade(['cohort' => $r['cohort']], $gradeTerm);
                $m = $names[(int)$r['mdl_id']] ?? null;
                $byStudent[$sid] = [
                    'student_id' => $sid,
                    'mdl_id' => (int)$r['mdl_id'],
                    'name' => $m ? trim($m['firstname'] . ' ' . $m['lastname']) : ('دانش‌آموز #' . $sid),
                    'lastname' => $m['lastname'] ?? '',
                    'username' => $m['username'] ?? '',
                    'grade' => $grade,
                    'mobile' => $m['mobile'] ?? '',
                    'suspended' => (int)$r['suspend'] === 1,
                    'items' => [],
                ];
                foreach ($extras[$grade] ?? [] as $x) {
                    $byStudent[$sid]['items'][] = ['name' => $x['name'], 'price' => $x['price']];
                }
            }
            $byStudent[$sid]['items'][] = ['name' => (string)$r['course_name'], 'price' => self::toNumber($r['price'])];
        }
        foreach ($byStudent as &$row) {
            $row['sum'] = array_sum(array_column($row['items'], 'price'));
            $row['total'] = $row['sum'] * $mult;
        }
        unset($row);
        $rows = array_values($byStudent);
        usort($rows, fn($a, $b) => strcmp($a['lastname'] . ' ' . $a['name'], $b['lastname'] . ' ' . $b['name']));
        return $rows;
    }

    /** نام و موبایل از مودل؛ اگر مودل در دسترس نبود صورت‌حساب بدون نام ساخته می‌شود. @return array<int,array<string,string>> */
    private static function moodleMap(): array {
        try {
            $users = Moodle::getUser(mode: 'all');
        } catch (Throwable $e) {
            Logger::exception($e, 'Billing::moodleMap');
            return [];
        }
        $map = [];
        foreach (is_array($users) ? $users : [] as $u) {
            $id = (int)($u['id'] ?? 0);
            if ($id > 0) {
                $map[$id] = [
                    'firstname' => (string)($u['firstname'] ?? ''),
                    'lastname' => (string)($u['lastname'] ?? ''),
                    'username' => (string)($u['username'] ?? ''),
                    'mobile' => (string)(($u['phone2'] ?? '') !== '' ? $u['phone2'] : ($u['phone1'] ?? '')),
                ];
            }
        }
        return $map;
    }
}
