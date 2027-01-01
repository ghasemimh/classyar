<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/setting.php';
require_once __DIR__ . '/term.php';
require_once __DIR__ . '/student.php';
require_once __DIR__ . '/prerequisiteRequest.php';

class Enroll {
    private static ?array $categoryRowsCache = null;
    private static ?array $languageCategoryIdsCache = null;
    private static ?array $sportCategoryIdsCache = null;
    private static array $termRequirementsCache = [];

    private static function parseSettingList(string $settingName): array {
        $raw = Setting::getSetting($settingName);
        $out = [];

        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                if (is_array($row)) {
                    $candidates = ['id', 'code', 'value', 'name', 'label'];
                    $picked = '';
                    foreach ($candidates as $key) {
                        if (isset($row[$key])) {
                            $picked = trim((string)$row[$key]);
                            if ($picked !== '') {
                                break;
                            }
                        }
                    }
                    if ($picked !== '') {
                        $out[] = $picked;
                    }
                    continue;
                }
                $value = trim((string)$row);
                if ($value !== '') {
                    $out[] = $value;
                }
            }
        } else {
            foreach (preg_split('/\s*,\s*/', trim($raw)) as $part) {
                $value = trim((string)$part);
                if ($value !== '') {
                    $out[] = $value;
                }
            }
        }

        return array_values(array_unique($out));
    }

    private static function parseSettingIntList(string $settingName): array {
        $ids = [];
        foreach (self::parseSettingList($settingName) as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    private static function getCategoryRows(): array {
        if (is_array(self::$categoryRowsCache)) {
            return self::$categoryRowsCache;
        }
        global $CFG;
        self::$categoryRowsCache = DB::getAll("
            SELECT id, name
            FROM {$CFG->categoriestable}
            WHERE deleted = 0
        ");
        return self::$categoryRowsCache;
    }

    /** نام دسته به‌صورت واژه‌های جدا، با فاصلهٔ ابتدا و انتها برای تطبیق «واژهٔ کامل». */
    private static function categoryWords(string $name): string {
        $name = mb_strtolower(strtr($name, ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ']));
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        return ' ' . implode(' ', $words ?: []) . ' ';
    }

    /**
     * حدس دسته وقتی تنظیم مربوط خالی است. تطبیق فقط با واژه یا عبارت کامل است
     * (مثلاً sport با Transport تطبیق ندارد).
     */
    private static function inferCategoryIds(array $phrases, array $exactNames = []): array {
        $ids = [];
        foreach (self::getCategoryRows() as $row) {
            $id = (int)($row['id'] ?? 0);
            $words = self::categoryWords((string)($row['name'] ?? ''));
            $match = in_array(trim($words), $exactNames, true);
            foreach ($phrases as $phrase) {
                $match = $match || str_contains($words, ' ' . $phrase . ' ');
            }
            if ($match && $id > 0) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    private static function getEnglishLevelCodes(): array {
        $codes = [];
        $rows = self::parseSettingList('English Levels');
        foreach ($rows as $value) {
            $code = trim((string)$value);
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        if (empty($codes)) {
            $codes = ['4110', '4113', '4114', '4115', '4116', '4118', '4119', '4120'];
        }

        return array_values(array_unique($codes));
    }

    private static function getLanguageCategoryIds(): array {
        if (is_array(self::$languageCategoryIdsCache)) {
            return self::$languageCategoryIdsCache;
        }

        $ids = self::parseSettingIntList('Language Categories');
        if (empty($ids)) {
            // «زبان» به‌تنهایی کافی نیست؛ «زبان فارسی» یا «زبان عربی» نباید سطح‌بندی شوند.
            $ids = self::inferCategoryIds(
                ['انگلیسی', 'english'],
                ['زبان', 'language', 'زبان خارجی', 'زبان خارجه', 'زبان های خارجی']
            );
        }

        self::$languageCategoryIdsCache = array_values(array_unique($ids));
        return self::$languageCategoryIdsCache;
    }

    private static function getSportCategoryIds(): array {
        if (is_array(self::$sportCategoryIdsCache)) {
            return self::$sportCategoryIdsCache;
        }

        $ids = self::parseSettingIntList('Sport Categories');
        if (empty($ids)) {
            $ids = self::inferCategoryIds(
                ['ورزش', 'ورزشی', 'ورزشها', 'ورزشهای', 'تربیت بدنی', 'sport', 'sports', 'physical education']
            );
        }

        self::$sportCategoryIdsCache = array_values(array_unique($ids));
        return self::$sportCategoryIdsCache;
    }

    private static function getSportPrefixes(): array {
        $prefixes = [];
        foreach (self::parseSettingList('Sport Prefixes') as $value) {
            $prefix = trim((string)$value);
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
        }
        return array_values(array_unique($prefixes));
    }

    private static function getStudentEnglishCode($student): string {
        return trim((string)($student['english'] ?? ''));
    }

    private static function getLanguageFilterMeta($student): array {
        $codes = self::getEnglishLevelCodes();
        $categoryIds = self::getLanguageCategoryIds();
        return [
            'enabled' => !empty($codes) || !empty($categoryIds),
            'codes' => $codes,
            'category_ids' => $categoryIds,
            'student_code' => self::getStudentEnglishCode($student),
        ];
    }

    private static function getSportFilterMeta(): array {
        $categoryIds = self::getSportCategoryIds();
        $prefixes = self::getSportPrefixes();
        return [
            'enabled' => true,
            'category_ids' => $categoryIds,
            'prefixes' => $prefixes,
        ];
    }

    private static function startsWithAnyPrefix(string $value, array $prefixes): bool {
        $value = trim($value);
        if ($value === '' || empty($prefixes)) {
            return false;
        }
        foreach ($prefixes as $prefix) {
            $prefix = trim((string)$prefix);
            if ($prefix === '') {
                continue;
            }
            if (str_starts_with($value, $prefix)) {
                return true;
            }
        }
        return false;
    }

    private static function isLanguageCourseCode($courseCrsid, $courseId, array $meta, $courseCategoryId = null): bool {
        if (empty($meta['enabled'])) {
            return false;
        }

        $categoryId = (int)$courseCategoryId;
        if ($categoryId > 0 && in_array($categoryId, (array)($meta['category_ids'] ?? []), true)) {
            return true;
        }

        $code = trim((string)$courseCrsid);
        $idCode = trim((string)$courseId);
        $set = (array)($meta['codes'] ?? []);
        return ($code !== '' && in_array($code, $set, true))
            || ($idCode !== '' && in_array($idCode, $set, true));
    }

    private static function isSportCourse(array $row, array $sportMeta): bool {
        if (empty($sportMeta['enabled'])) {
            return false;
        }

        $categoryId = (int)($row['category_id'] ?? 0);
        if ($categoryId > 0 && in_array($categoryId, (array)($sportMeta['category_ids'] ?? []), true)) {
            return true;
        }

        $courseCrsid = trim((string)($row['course_crsid'] ?? ''));
        if (self::startsWithAnyPrefix($courseCrsid, (array)($sportMeta['prefixes'] ?? []))) {
            return true;
        }

        // نام درس عمداً بررسی نمی‌شود؛ ملاک فقط دسته (تنظیم‌شده یا حدسی) و پیشوند کد است.
        return false;
    }

    private static function studentCanTakeCourse($student, $courseCrsid, $courseId = null, $courseCategoryId = null): bool {
        $meta = self::getLanguageFilterMeta($student);
        if (!self::isLanguageCourseCode($courseCrsid, $courseId, $meta, $courseCategoryId)) {
            return true;
        }

        $studentCode = trim((string)($meta['student_code'] ?? ''));
        if ($studentCode === '') {
            return false;
        }

        return trim((string)$courseCrsid) === $studentCode || trim((string)$courseId) === $studentCode;
    }

    private static function buildLanguageSql(array &$params, array $langMeta): string {
        $markerParts = [];

        $codePlaceholders = [];
        foreach ((array)($langMeta['codes'] ?? []) as $i => $code) {
            $ph = ':lang_code_' . $i;
            $params[$ph] = (string)$code;
            $codePlaceholders[] = $ph;
        }
        if (!empty($codePlaceholders)) {
            $markerParts[] = "(cr.crsid IN (" . implode(', ', $codePlaceholders) . ") OR CAST(cr.id AS CHAR) IN (" . implode(', ', $codePlaceholders) . "))";
        }

        $categoryPlaceholders = [];
        foreach ((array)($langMeta['category_ids'] ?? []) as $i => $categoryId) {
            $ph = ':lang_category_' . $i;
            $params[$ph] = (int)$categoryId;
            $categoryPlaceholders[] = $ph;
        }
        if (!empty($categoryPlaceholders)) {
            $markerParts[] = "COALESCE(cr.category_id, 0) IN (" . implode(', ', $categoryPlaceholders) . ")";
        }

        if (empty($markerParts)) {
            return '';
        }

        $languageMarker = '(' . implode(' OR ', $markerParts) . ')';
        $studentCode = trim((string)($langMeta['student_code'] ?? ''));

        if ($studentCode !== '') {
            $params[':student_english_code'] = $studentCode;
            return " AND ((NOT {$languageMarker}) OR cr.crsid = :student_english_code OR CAST(cr.id AS CHAR) = :student_english_code) ";
        }

        return " AND (NOT {$languageMarker}) ";
    }

    private static function lockStudentRow(int $studentId): void {
        global $CFG;
        DB::getRow("
            SELECT id
            FROM {$CFG->studentstable}
            WHERE id = :id
            LIMIT 1
            FOR UPDATE
        ", [':id' => $studentId]);
    }

    /** قفل ردیف کلاس؛ هر ثبت‌نامِ هم‌زمان در همین کلاس منتظر می‌ماند تا این تراکنش تمام شود. */
    private static function lockClassRow(int $classId, int $termId): void {
        global $CFG;
        DB::getRow("
            SELECT id
            FROM {$CFG->classestable}
            WHERE id = :id AND term_id = :term_id AND deleted = 0
            LIMIT 1
            FOR UPDATE
        ", [':id' => $classId, ':term_id' => $termId]);
    }

    /**
     * وضعیت تعلیق واقعی در جدول users است (ستون suspend در students فقط روی بعضی نصب‌ها هست؛
     * هر کدام که معلق باشد دانش‌آموز نباید ثبت‌نام کند).
     */
    public static function isStudentSuspended($student): bool {
        global $CFG;
        if ((int)($student['suspend'] ?? 0) === 1) {
            return true;
        }
        $userId = (int)($student['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }
        $row = DB::getRow("SELECT suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1", [':id' => $userId]);
        return (int)($row['suspend'] ?? 0) === 1;
    }

    private static function getProgramForUpdate(int $studentId, int $termId): array {
        global $CFG;
        return DB::getAll("
            SELECT
                e.class_id,
                c.time,
                cr.id AS course_id,
                cr.category_id,
                cr.crsid AS course_crsid,
                cr.name AS course_name,
                cat.name AS category_name
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            WHERE e.deleted = 0
              AND e.student_id = :student_id
              AND c.term_id = :term_id
            FOR UPDATE
        ", [
            ':student_id' => $studentId,
            ':term_id' => $termId
        ]);
    }

    /**
     * همهٔ تخلف‌های برنامه به ترتیب اهمیت: [کد => پیام].
     * کد «duplicate_class» خطای قطعی است؛ بقیه برای admin قابل عبورند.
     */
    private static function programViolations(array $program, array $cls, array $requiredCats, array $sportMeta): array {
        $classId = (int)($cls['id'] ?? 0);
        $courseId = (int)($cls['course_id'] ?? 0);
        $categoryId = (int)($cls['category_id'] ?? 0);
        $isSportClass = self::isSportCourse($cls, $sportMeta);
        $out = [];

        foreach ($program as $row) {
            $otherId = (int)($row['class_id'] ?? 0);
            if ($otherId === $classId) {
                return ['duplicate_class' => 'این کلاس را قبلا انتخاب کرده‌اید.'];
            }
            if ((int)($row['course_id'] ?? 0) === $courseId) {
                $out["duplicate_course:{$otherId}"] = 'این دوره را قبلا انتخاب کرده‌اید.';
            }
            if (!empty($requiredCats) && $categoryId > 0 && in_array($categoryId, $requiredCats, true)
                && (int)($row['category_id'] ?? 0) === $categoryId) {
                $out["required_category:{$otherId}"] = 'از این دسته اجباری فقط یک کلاس مجاز است.';
            }
            if ($isSportClass && self::isSportCourse($row, $sportMeta)) {
                $out["single_sport:{$otherId}"] = 'فقط یک کلاس ورزشی قابل انتخاب است.';
            }
        }

        $newTimes = self::splitTimes((string)($cls['time'] ?? ''));
        foreach ($program as $row) {
            $oldTimes = self::splitTimes((string)($row['time'] ?? ''));
            if (count(array_intersect($newTimes, $oldTimes)) > 0) {
                $otherId = (int)($row['class_id'] ?? 0);
                $out["time_conflict:{$otherId}"] = 'این کلاس با یکی از کلاس‌های شما هم‌زمان است.';
            }
        }

        return $out;
    }

    public static function prerequisiteEnforced(): bool {
        return (string)Setting::get('Prerequisite Enforcement') === '1';
    }

    public static function prerequisiteRequestsEnabled(): bool {
        return self::prerequisiteEnforced() && (string)Setting::get('Prerequisite Requests Enabled') === '1';
    }

    /**
     * پیش‌نیازهای برآورده‌نشده: کلید پایدار («c:شناسهٔ درس» یا «t:sha1 متن») ← پیام.
     * سابقهٔ قبولی ذخیره نمی‌شود؛ ملاک، ثبت‌نام فعال همان درس در ترمی است که زودتر شروع شده.
     */
    public static function missingPrerequisites(int $studentId, int $classId, int $termId): array {
        global $CFG;
        $rows = DB::getAll("
            SELECT p.course_id, p.alternative_text, cr.name AS course_name
            FROM {$CFG->prerequisitestable} p
            LEFT JOIN {$CFG->coursestable} cr ON cr.id = p.course_id AND cr.deleted = 0
            WHERE p.class_id = :class_id AND p.deleted = 0
        ", [':class_id' => $classId]);

        $out = [];
        foreach ($rows as $row) {
            $courseId = (int)($row['course_id'] ?? 0);
            if ($courseId <= 0) {
                $text = trim((string)($row['alternative_text'] ?? ''));
                if ($text !== '') {
                    $out['t:' . sha1($text)] = "پیش‌نیاز «{$text}» باید دستی بررسی شود.";
                }
                continue;
            }
            $passed = DB::getRow("
                SELECT e.id
                FROM {$CFG->enrollstable} e
                JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
                JOIN {$CFG->termstable} t ON t.id = c.term_id
                WHERE e.student_id = :student_id AND e.deleted = 0 AND c.course_id = :course_id
                  AND CAST(t.`start` AS UNSIGNED) <
                      (SELECT CAST(cur.`start` AS UNSIGNED) FROM {$CFG->termstable} cur WHERE cur.id = :term_id)
                LIMIT 1
            ", [':student_id' => $studentId, ':course_id' => $courseId, ':term_id' => $termId]);
            if (!$passed) {
                $name = (string)($row['course_name'] ?? ('#' . $courseId));
                $out['c:' . $courseId] = "سابقهٔ ثبت‌نام قبلی در پیش‌نیاز «{$name}» پیدا نشد.";
            }
        }
        return $out;
    }

    /** وضعیت مجوز هر کلاس برای نمایش به دانش‌آموز. */
    public static function withPrerequisiteState(array $classes, int $studentId, int $termId): array {
        if (!self::prerequisiteEnforced()) {
            return $classes;
        }
        $requests = PrerequisiteRequest::forStudent($studentId, $termId);
        $canRequest = self::prerequisiteRequestsEnabled();
        foreach ($classes as &$cls) {
            $classId = (int)($cls['id'] ?? 0);
            $missing = self::missingPrerequisites($studentId, $classId, $termId);
            if (!$missing) {
                continue;
            }
            $request = $requests[$classId] ?? null;
            $status = (string)($request['status'] ?? 'none');
            if ($status === 'approved' && array_diff(array_keys($missing), PrerequisiteRequest::keys($request))) {
                $status = 'none';   // پیش‌نیاز تازه اضافه شده؛ مجوز قبلی کافی نیست
            }
            $cls['prereq_state'] = $status;
            $cls['prereq_can_request'] = $canRequest;
        }
        unset($cls);
        return $classes;
    }

    /** درخواست مجوز دانش‌آموز. بازهٔ ثبت‌نام را کنترلر بررسی می‌کند. */
    public static function requestPrerequisite($student, int $classId, int $termId, string $note = ''): array {
        $fail = static fn(string $msg) => ['success' => false, 'msg' => $msg];
        if (!self::prerequisiteRequestsEnabled()) {
            return $fail('درخواست مجوز پیش‌نیاز فعال نیست.');
        }
        $studentId = (int)($student['id'] ?? 0);
        if ($studentId <= 0 || (int)($student['deleted'] ?? 0) === 1 || self::isStudentSuspended($student)) {
            return $fail('امکان ثبت درخواست برای این حساب وجود ندارد.');
        }
        $cls = self::getClassById($classId, $termId);
        if (!$cls) {
            return $fail('کلاس یافت نشد.');
        }
        if (!self::studentCanTakeCourse($student, $cls['course_crsid'] ?? '', $cls['course_id'] ?? null, $cls['category_id'] ?? null)) {
            return $fail('فقط کلاس زبان هم‌سطح دانش‌آموز قابل انتخاب است.');
        }
        foreach (self::getProgram($studentId, $termId) as $row) {
            if ((int)$row['class_id'] === $classId) {
                return $fail('این کلاس را قبلا انتخاب کرده‌اید.');
            }
        }
        $missing = self::missingPrerequisites($studentId, $classId, $termId);
        if (!$missing) {
            return $fail('این کلاس برای شما نیاز به مجوز ندارد.');
        }

        $lock = OpLock::acquire('prereq-request-' . $studentId);
        if (is_string($lock)) {
            return $fail($lock);
        }
        $row = PrerequisiteRequest::find($studentId, $classId);
        if ($row && (int)$row['term_id'] === $termId) {
            $covered = !array_diff(array_keys($missing), PrerequisiteRequest::keys($row));
            if ($covered && $row['status'] === 'pending') {
                return $fail('درخواست شما ثبت شده و در انتظار تأیید مدیر است.');
            }
            if ($covered && $row['status'] === 'approved') {
                return $fail('مجوز صادر شده است؛ کلاس را اضافه کنید.');
            }
            if ($covered && $row['status'] === 'rejected' && time() - (int)$row['decided_at'] < 3600) {
                return $fail('این درخواست رد شده است؛ تا یک ساعت بعد از آن درخواست تازه ثبت نمی‌شود.');
            }
        }
        $id = PrerequisiteRequest::submit($studentId, $classId, $termId, array_keys($missing), $note);
        return ['success' => true, 'msg' => 'درخواست مجوز برای مدیر فرستاده شد.', 'request_id' => $id,
            'course_name' => (string)($cls['course_name'] ?? '')];
    }

    /** هشدارهای پیش‌نیاز برای مسیر admin. */
    private static function prerequisiteViolations(int $studentId, int $classId, int $termId): array {
        $out = [];
        foreach (self::missingPrerequisites($studentId, $classId, $termId) as $key => $msg) {
            $out["prerequisite:{$key}"] = $msg;
        }
        return $out;
    }

    private static function getTermRequirementMeta(int $termId, array $languageMeta, array $sportMeta): array {
        $cacheKey = $termId . ':' . md5(json_encode([
            'lang_codes' => array_values($languageMeta['codes'] ?? []),
            'lang_categories' => array_values($languageMeta['category_ids'] ?? []),
            'sport_categories' => array_values($sportMeta['category_ids'] ?? []),
            'sport_prefixes' => array_values($sportMeta['prefixes'] ?? []),
        ]));

        if (isset(self::$termRequirementsCache[$cacheKey])) {
            return self::$termRequirementsCache[$cacheKey];
        }

        global $CFG;
        $rows = DB::getAll("
            SELECT
                cr.id AS course_id,
                cr.crsid AS course_crsid,
                cr.category_id,
                cr.name AS course_name,
                cat.name AS category_name
            FROM {$CFG->classestable} c
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            WHERE c.deleted = 0 AND c.term_id = :term_id
        ", [':term_id' => $termId]);

        $hasLanguageClass = false;
        $hasSportClass = false;
        foreach ($rows as $row) {
            if (!$hasLanguageClass && self::isLanguageCourseCode($row['course_crsid'] ?? '', $row['course_id'] ?? null, $languageMeta, $row['category_id'] ?? null)) {
                $hasLanguageClass = true;
            }
            if (!$hasSportClass && self::isSportCourse($row, $sportMeta)) {
                $hasSportClass = true;
            }
            if ($hasLanguageClass && $hasSportClass) {
                break;
            }
        }

        self::$termRequirementsCache[$cacheKey] = [
            'requires_language' => $hasLanguageClass,
            'requires_sport' => $hasSportClass,
        ];
        return self::$termRequirementsCache[$cacheKey];
    }

    public static function getRequiredCategoryIds() {
        return self::parseSettingIntList('Necessary Categories');
    }

    public static function getTimes() {
        $timesInfo = Setting::timesInfo();
        if (!empty($timesInfo['times']) && is_array($timesInfo['times'])) {
            return $timesInfo['times'];
        }

        global $CFG;
        $rows = DB::getAll("SELECT `time` FROM {$CFG->classestable} WHERE `deleted` = 0");
        $ids = [];
        foreach ($rows as $r) {
            foreach (self::splitTimes($r['time'] ?? '') as $t) {
                $ids[$t] = true;
            }
        }
        $out = [];
        $keys = array_keys($ids);
        sort($keys, SORT_NUMERIC);
        foreach ($keys as $k) {
            $out[] = ['id' => (string)$k, 'label' => 'زنگ ' . $k];
        }
        return $out;
    }

    public static function splitTimes($timeStr) {
        $timeStr = trim((string)$timeStr);
        if ($timeStr === '') {
            return [];
        }
        $parts = array_map('trim', explode(',', $timeStr));
        $parts = array_filter($parts, fn($v) => $v !== '');
        return array_values(array_unique($parts));
    }

    public static function getStudentByUser($userSession) {
        $student = null;
        if (!empty($userSession->id)) {
            $student = Student::getStudent(user_id: (int)$userSession->id);
        }
        if (!$student && !empty($userSession->mdl_id)) {
            $student = Student::getStudent(mdl_id: (int)$userSession->mdl_id);
        }
        return $student;
    }

    /** ترم مرجعِ پایه (برای محاسبهٔ پایه در همان سال تحصیلی). */
    private static function termRef(int $termId): ?array {
        static $cache = [];
        if ($termId <= 0) {
            return null;
        }
        return $cache[$termId] ??= (Term::getTerm(id: $termId) ?: null);
    }

    /** پایهٔ نامشخص → seat7 (فقط برای نمایش و ثبت‌نام تأییدشدهٔ مدیر؛ خود دانش‌آموز منع می‌شود). */
    public static function getSeatColumnForStudent($student, int $termId = 0) {
        return Student::getSeatColumn($student, self::termRef($termId));
    }

    private static function buildGradeCountSubquery(string $seatCol, array &$params, int $termId): string {
        global $CFG;
        $term = self::termRef($termId);
        $c8 = Student::getCohortForGrade(8, $term);
        $c9 = Student::getCohortForGrade(9, $term);

        if ($c8 <= 0 || $c9 <= 0) {
            return "
                SELECT e.class_id, COUNT(*) AS taken
                FROM {$CFG->enrollstable} e
                WHERE e.deleted = 0
                GROUP BY e.class_id
            ";
        }

        if ($seatCol === 'seat8') {
            $params[':seat_c8'] = $c8;
            $gradeWhere = "AND st_cnt.cohort = :seat_c8";
        } elseif ($seatCol === 'seat9') {
            $params[':seat_c9'] = $c9;
            $gradeWhere = "AND st_cnt.cohort = :seat_c9";
        } else {
            $params[':seat_c8'] = $c8;
            $params[':seat_c9'] = $c9;
            $gradeWhere = "AND (st_cnt.cohort IS NULL OR st_cnt.cohort NOT IN (:seat_c8, :seat_c9))";
        }

        return "
            SELECT e.class_id, COUNT(*) AS taken
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->studentstable} st_cnt ON st_cnt.id = e.student_id AND st_cnt.deleted = 0
            WHERE e.deleted = 0
              {$gradeWhere}
            GROUP BY e.class_id
        ";
    }

    /**
     * تعداد ثبت‌نام‌های فعال کلاس: کل، و به تفکیک ستون ظرفیت (همان منطق شمارش هنگام ثبت‌نام).
     * @return array{total:int,seat7:int,seat8:int,seat9:int}
     */
    public static function countBySeatColumn(int $classId): array {
        global $CFG;
        $total = DB::getRow("
            SELECT COUNT(*) AS c FROM {$CFG->enrollstable}
            WHERE class_id = :id AND deleted = 0
        ", [':id' => $classId]);
        $out = ['total' => (int)($total['c'] ?? 0)];
        $owner = DB::getRow("SELECT term_id FROM {$CFG->classestable} WHERE id = :id", [':id' => $classId]);
        foreach (['seat7', 'seat8', 'seat9'] as $seatCol) {
            $params = [':class_id' => $classId];
            $subquery = self::buildGradeCountSubquery($seatCol, $params, (int)($owner['term_id'] ?? 0));
            $row = DB::getRow("SELECT ec.taken FROM ({$subquery}) ec WHERE ec.class_id = :class_id", $params);
            $out[$seatCol] = (int)($row['taken'] ?? 0);
        }
        return $out;
    }

    public static function getTermClassesForStudent($student, $termId, $timeId = null, $userSession = null, bool $includeRestricted = false) {
        global $CFG;
        $seatCol = self::getSeatColumnForStudent($student, (int)$termId);
        $langMeta = self::getLanguageFilterMeta($student);
        $params = [':term_id' => (int)$termId];
        $timeSql = '';
        if ($timeId !== null && $timeId !== '') {
            $timeSql = " AND FIND_IN_SET(:time_id, c.`time`) > 0 ";
            $params[':time_id'] = (string)$timeId;
        }

        // admin کلاس‌های تکمیل و ناهم‌سطح را هم می‌بیند تا بتواند با تأیید عبور کند.
        $langSql = $includeRestricted ? '' : self::buildLanguageSql($params, $langMeta);
        $ecSubquery = self::buildGradeCountSubquery($seatCol, $params, (int)$termId);

        $sql = "
            SELECT
                c.*,
                (COALESCE(c.$seatCol, 0) - COALESCE(ec.taken, 0)) AS seat_left,
                cr.name AS course_name,
                cr.crsid AS course_crsid,
                cr.category_id,
                cat.name AS category_name,
                r.name AS room_name,
                pr.req_text AS prerequisite_text,
                t.user_id AS teacher_user_id,
                u.mdl_id AS teacher_mdl_id
            FROM {$CFG->classestable} c
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            LEFT JOIN {$CFG->roomstable} r ON r.id = c.room_id AND r.deleted = 0
            LEFT JOIN (
                SELECT p.class_id, GROUP_CONCAT(COALESCE(pc.name, p.alternative_text) SEPARATOR ' | ') AS req_text
                FROM {$CFG->prerequisitestable} p
                LEFT JOIN {$CFG->coursestable} pc ON pc.id = p.course_id AND pc.deleted = 0
                WHERE p.deleted = 0
                GROUP BY p.class_id
            ) pr ON pr.class_id = c.id
            LEFT JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id
            LEFT JOIN {$CFG->userstable} u ON u.id = t.user_id
            LEFT JOIN (
                {$ecSubquery}
            ) ec ON ec.class_id = c.id
            WHERE c.deleted = 0
              AND c.term_id = :term_id
              $timeSql
              $langSql
              " . ($includeRestricted ? '' : "AND (COALESCE(c.$seatCol, 0) - COALESCE(ec.taken, 0)) > 0") . "
            ORDER BY cr.name ASC
        ";
        $rows = DB::getAll($sql, $params);
        if ($includeRestricted) {
            foreach ($rows as &$row) {
                $notes = [];
                if ((int)$row['seat_left'] <= 0) {
                    $notes[] = 'ظرفیت تکمیل';
                }
                if (!self::studentCanTakeCourse($student, $row['course_crsid'] ?? '', $row['course_id'] ?? null, $row['category_id'] ?? null)) {
                    $notes[] = 'سطح زبان نامتناسب';
                }
                $row['restriction_note'] = implode('، ', $notes);
            }
            unset($row);
        }
        return $rows;
    }

    private static function getClassRemainingSeat($classId, $termId, $seatCol, $forUpdate = false) {
        global $CFG;
        $lock = $forUpdate ? " FOR UPDATE" : "";
        $params = [
            ':class_id' => (int)$classId,
            ':term_id' => (int)$termId
        ];
        $ecSubquery = self::buildGradeCountSubquery($seatCol, $params, (int)$termId);
        $row = DB::getRow("
            SELECT (COALESCE(c.$seatCol, 0) - COALESCE(ec.taken, 0)) AS seat_left
            FROM {$CFG->classestable} c
            LEFT JOIN (
                {$ecSubquery}
            ) ec ON ec.class_id = c.id
            WHERE c.id = :class_id
              AND c.term_id = :term_id
              AND c.deleted = 0
            LIMIT 1
            $lock
        ", $params);

        return (int)($row['seat_left'] ?? 0);
    }

    public static function getProgram($studentId, $termId) {
        global $CFG;
        return DB::getAll("
            SELECT
                e.id AS enroll_id,
                e.class_id,
                e.timestamp,
                c.time,
                c.price,
                cr.id AS course_id,
                cr.name AS course_name,
                cr.crsid AS course_crsid,
                cr.category_id,
                cat.name AS category_name,
                r.name AS room_name,
                t.user_id AS teacher_user_id,
                u.mdl_id AS teacher_mdl_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            LEFT JOIN {$CFG->roomstable} r ON r.id = c.room_id AND r.deleted = 0
            LEFT JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id
            LEFT JOIN {$CFG->userstable} u ON u.id = t.user_id
            WHERE e.deleted = 0
              AND e.student_id = :student_id
              AND c.term_id = :term_id
            ORDER BY cr.name ASC
        ", [
            ':student_id' => (int)$studentId,
            ':term_id' => (int)$termId
        ]);
    }

    private static function getClassById($classId, $termId) {
        global $CFG;
        return DB::getRow("
            SELECT
                c.*,
                cr.id AS course_id,
                cr.category_id,
                cr.crsid AS course_crsid,
                cr.name AS course_name,
                cat.name AS category_name
            FROM {$CFG->classestable} c
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            WHERE c.deleted = 0 AND c.id = :id AND c.term_id = :term_id
            LIMIT 1
        ", [
            ':id' => (int)$classId,
            ':term_id' => (int)$termId
        ]);
    }

    /**
     * @param array|null $override null یعنی قوانین سخت (دانش‌آموز). آرایه فقط برای admin است و
     *                             کد هشدارهایی را دارد که دیده و تأیید کرده است.
     */
    public static function addClass($student, $classId, $termId, $userSession = null, ?array $override = null) {
        global $CFG;
        $classId = (int)$classId;
        $termId = (int)$termId;

        if ($classId <= 0 || $termId <= 0) {
            return ['success' => false, 'msg' => 'کلاس نامعتبر است.'];
        }

        $studentId = (int)($student['id'] ?? 0);
        if ($studentId <= 0) {
            return ['success' => false, 'msg' => 'دانش‌آموز نامعتبر است.'];
        }
        if ((int)($student['deleted'] ?? 0) === 1) {
            return ['success' => false, 'msg' => 'این دانش‌آموز غیرفعال است و امکان ثبت‌نام ندارد.'];
        }
        if (self::isStudentSuspended($student)) {
            return ['success' => false, 'msg' => 'حساب این دانش‌آموز معلق است و امکان ثبت‌نام ندارد.'];
        }

        $cls = self::getClassById($classId, $termId);
        if (!$cls) {
            return ['success' => false, 'msg' => 'کلاس یافت نشد.'];
        }

        $languageError = self::studentCanTakeCourse(
            $student,
            $cls['course_crsid'] ?? '',
            $cls['course_id'] ?? null,
            $cls['category_id'] ?? null
        ) ? null : 'فقط کلاس زبان هم‌سطح دانش‌آموز قابل انتخاب است.';
        if ($override === null && $languageError !== null) {
            return ['success' => false, 'msg' => $languageError];
        }

        $requiredCats = self::getRequiredCategoryIds();
        $sportMeta = self::getSportFilterMeta();
        $seatCol = self::getSeatColumnForStudent($student, (int)$termId);
        $gradeError = Student::getGrade($student, self::termRef($termId)) ? null
            : 'پایهٔ دانش‌آموز در این ترم مشخص نیست (سال ورودی ثبت نشده یا خارج از پایه‌های ۷ تا ۹). با مدیر سامانه تماس بگیرید.';
        // پیش‌فرض خاموش (رفتار 3.17: ظرفیت پایهٔ هفتم)؛ مدرسه می‌تواند سخت‌گیرانه‌اش کند.
        if ($override === null && $gradeError !== null && (string)Setting::get('Require Known Grade') === '1') {
            return ['success' => false, 'msg' => $gradeError];
        }

        if ($override === null) {
            $violations = self::programViolations(self::getProgram($studentId, $termId), $cls, $requiredCats, $sportMeta);
            if ($violations) {
                return ['success' => false, 'msg' => reset($violations)];
            }
        }

        try {
            return DB::transaction(function () use ($studentId, $classId, $termId, $cls, $requiredCats, $sportMeta, $seatCol, $override, $languageError, $gradeError) {
                global $CFG;
                // ترتیب قفل‌ها همیشه یکی است (دانش‌آموز ← کلاس)؛ پس ثبت‌نام‌های هم‌زمان در یک کلاس
                // پشت‌سرهم اجرا می‌شوند و شمارش ظرفیت بعد از commit قبلی خوانده می‌شود.
                self::lockStudentRow($studentId);
                self::lockClassRow($classId, $termId);

                $lockedProgram = self::getProgramForUpdate($studentId, $termId);
                $violations = self::programViolations($lockedProgram, $cls, $requiredCats, $sportMeta);
                if (isset($violations['duplicate_class'])) {
                    throw new RuleViolation($violations['duplicate_class']);
                }
                if ($override === null && $violations) {
                    throw new RuleViolation(reset($violations));
                }

                if (self::getClassRemainingSeat($classId, $termId, $seatCol, true) <= 0) {
                    if ($override === null) {
                        throw new RuleViolation('ظرفیت این کلاس تکمیل است.');
                    }
                    $violations['capacity'] = 'ظرفیت این کلاس تکمیل است.';
                }

                // دانش‌آموز: پیش‌نیاز اجباری، مگر مجوز تأییدشده همهٔ کم‌بودها را پوشش دهد.
                if ($override === null && self::prerequisiteEnforced()) {
                    $missing = self::missingPrerequisites($studentId, $classId, $termId);
                    if ($missing) {
                        $left = array_diff_key($missing, array_flip(PrerequisiteRequest::approvedKeys($studentId, $classId, $termId)));
                        if ($left) {
                            throw new RuleViolation(reset($left));
                        }
                    }
                }

                if ($override !== null) {
                    if ($gradeError !== null) {
                        $violations['unknown_grade'] = $gradeError;
                    }
                    if ($languageError !== null) {
                        $violations['language_level'] = $languageError;
                    }
                    $violations += self::prerequisiteViolations($studentId, $classId, $termId);

                    // هر هشداری که admin هنوز ندیده، دوباره تأیید می‌خواهد. چیزی ذخیره نمی‌شود.
                    if (array_diff(array_keys($violations), $override)) {
                        return [
                            'success' => false,
                            'needs_confirm' => true,
                            'warnings' => array_values(array_unique($violations)),
                            'override_codes' => array_keys($violations),
                            'msg' => 'ثبت این کلاس نیاز به تأیید دارد.',
                        ];
                    }
                }

                $exists = DB::getRow("
                    SELECT id, deleted
                    FROM {$CFG->enrollstable}
                    WHERE student_id = :student_id AND class_id = :class_id
                    LIMIT 1
                    FOR UPDATE
                ", [
                    ':student_id' => $studentId,
                    ':class_id' => $classId
                ]);

                if ($exists) {
                    if ((int)($exists['deleted'] ?? 0) === 0) {
                        throw new RuleViolation('این کلاس را قبلا انتخاب کرده‌اید.');
                    }
                    DB::query("
                        UPDATE {$CFG->enrollstable}
                        SET deleted = 0, `timestamp` = :ts
                        WHERE id = :id
                    ", [
                        ':ts' => time(),
                        ':id' => (int)$exists['id']
                    ]);
                } else {
                    DB::insert($CFG->enrollstable, [
                        'student_id' => $studentId,
                        'class_id' => $classId,
                        'timestamp' => time(),
                        'deleted' => 0
                    ]);
                }

                return ['success' => true, 'msg' => 'کلاس افزوده شد.', 'overridden' => $override === null ? [] : $violations];
            }, 2);
        } catch (RuleViolation $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                return ['success' => false, 'msg' => 'این کلاس را قبلا انتخاب کرده‌اید.'];
            }
            Logger::exception($e, 'Enroll::addClass');
            return ['success' => false, 'msg' => 'خطا در افزودن کلاس. لطفاً دوباره تلاش کنید.'];
        }
    }

    /**
     * بررسی انتقال دانش‌آموزان از یک کلاس به کلاس دیگرِ همان ترم. پیش‌نمایش و اجرا هر دو از همین استفاده می‌کنند.
     * @param int[]|null $studentIds null = همهٔ ثبت‌نام‌شده‌های مبدأ
     * @return array{error?:string,src?:array,dst?:array,cross?:bool,rows?:array,signature?:string}
     */
    public static function transferPlan(int $termId, int $srcId, int $dstId, ?array $studentIds = null, bool $forUpdate = false): array {
        global $CFG;
        $src = self::getClassById($srcId, $termId);
        $dst = self::getClassById($dstId, $termId);
        if (!$src || !$dst || $srcId === $dstId) {
            return ['error' => 'مبدأ و مقصد باید دو کلاس فعالِ متفاوت در همین ترم باشند.'];
        }
        $students = DB::getAll(
            "SELECT s.* FROM {$CFG->enrollstable} e JOIN {$CFG->studentstable} s ON s.id = e.student_id
             WHERE e.class_id = :c AND e.deleted = 0 ORDER BY s.id",
            [':c' => $srcId]
        );
        $requiredCats = self::getRequiredCategoryIds();
        $sportMeta = self::getSportFilterMeta();
        $planned = [];
        $rows = [];
        $codes = [];
        foreach ($students as $student) {
            $sid = (int)$student['id'];
            if ($studentIds !== null && !in_array($sid, $studentIds, true)) {
                continue;
            }
            $program = $forUpdate ? self::getProgramForUpdate($sid, $termId) : self::getProgram($sid, $termId);
            $program = array_values(array_filter($program, fn($r) => (int)$r['class_id'] !== $srcId));   // از مبدأ می‌رود

            $blocked = null;
            if ((int)($student['deleted'] ?? 0) === 1 || self::isStudentSuspended($student)) {
                $blocked = 'حساب غیرفعال یا معلق است.';
            } elseif (in_array($dstId, array_map(fn($r) => (int)$r['class_id'], $program), true)) {
                $blocked = 'از قبل در کلاس مقصد ثبت‌نام است.';
            }

            $violations = [];
            if ($blocked === null) {
                $violations = self::programViolations($program, $dst, $requiredCats, $sportMeta);
                if (!self::studentCanTakeCourse($student, $dst['course_crsid'] ?? '', $dst['course_id'] ?? null, $dst['category_id'] ?? null)) {
                    $violations['language_level'] = 'سطح زبان دانش‌آموز با کلاس مقصد هم‌خوان نیست.';
                }
                if (!Student::getGrade($student, self::termRef($termId))) {
                    $violations['unknown_grade'] = 'پایهٔ دانش‌آموز مشخص نیست.';
                }
                $seatCol = self::getSeatColumnForStudent($student, $termId);
                $taken = $planned[$seatCol] ?? 0;
                if (self::getClassRemainingSeat($dstId, $termId, $seatCol, $forUpdate) - $taken <= 0) {
                    $violations['capacity'] = 'ظرفیت پایه در کلاس مقصد پر است.';
                }
                $planned[$seatCol] = $taken + 1;
                $approved = array_map(fn($k) => "prerequisite:{$k}", PrerequisiteRequest::approvedKeys($sid, $dstId, $termId));
                $violations += array_diff_key(self::prerequisiteViolations($sid, $dstId, $termId), array_flip($approved));
                $codes[$sid] = array_keys($violations);
                sort($codes[$sid]);
            }
            $rows[$sid] = ['student' => $student, 'blocked' => $blocked, 'violations' => $violations];
        }
        return [
            'src' => $src, 'dst' => $dst,
            'cross' => (int)$src['course_id'] !== (int)$dst['course_id'],
            'rows' => $rows,
            'signature' => sha1(json_encode([$termId, $srcId, $dstId, $codes])),
        ];
    }

    /**
     * انتقال همه‌یاهیچ. $signature از پیش‌نمایش است؛ اگر وضعیت عوض شده باشد چیزی تغییر نمی‌کند.
     * @param bool $adminConfirmed فقط برای admin: عبور از قواعد سخت و انتقال به درس دیگر
     */
    public static function transferStudents(int $termId, int $srcId, int $dstId, array $studentIds, string $signature, bool $adminConfirmed): array {
        sort($studentIds);
        try {
            return DB::transaction(function () use ($termId, $srcId, $dstId, $studentIds, $signature, $adminConfirmed) {
                global $CFG;
                // همان ترتیب addClass: دانش‌آموز، بعد کلاس
                foreach ($studentIds as $sid) {
                    self::lockStudentRow($sid);
                }
                self::lockClassRow(min($srcId, $dstId), $termId);
                self::lockClassRow(max($srcId, $dstId), $termId);

                $plan = self::transferPlan($termId, $srcId, $dstId, $studentIds, true);
                if (isset($plan['error'])) {
                    throw new RuleViolation($plan['error']);
                }
                if (count($plan['rows']) !== count($studentIds) || !hash_equals($plan['signature'], $signature)
                    || array_filter($plan['rows'], fn($r) => $r['blocked'] !== null)) {
                    throw new RuleViolation('وضعیت کلاس‌ها تغییر کرده است؛ دوباره پیش‌نمایش بگیرید.');
                }
                $needsAdmin = $plan['cross'] || array_filter($plan['rows'], fn($r) => $r['violations']);
                if ($needsAdmin && !$adminConfirmed) {
                    throw new RuleViolation('این انتقال (درس دیگر یا عبور از قواعد) تأیید مدیر می‌خواهد.');
                }

                foreach ($studentIds as $sid) {
                    // بازخورد ثبت‌شده روی ردیف مبدأ می‌ماند (فقط deleted=1).
                    DB::query("UPDATE {$CFG->enrollstable} SET deleted = 1 WHERE student_id = :s AND class_id = :c AND deleted = 0",
                        [':s' => $sid, ':c' => $srcId]);
                    $old = DB::getRow("SELECT id FROM {$CFG->enrollstable} WHERE student_id = :s AND class_id = :c LIMIT 1 FOR UPDATE",
                        [':s' => $sid, ':c' => $dstId]);
                    if ($old) {   // احیای ردیف حذف‌شده (کلید یکتا)، با بازخورد قبلی خودش
                        DB::query("UPDATE {$CFG->enrollstable} SET deleted = 0, `timestamp` = :t WHERE id = :id",
                            [':t' => time(), ':id' => (int)$old['id']]);
                    } else {
                        DB::insert($CFG->enrollstable, ['student_id' => $sid, 'class_id' => $dstId, 'timestamp' => time(), 'deleted' => 0]);
                    }
                }
                return ['success' => true, 'msg' => 'منتقل شد: ' . count($studentIds) . ' دانش‌آموز.', 'plan' => $plan];
            }, 2);
        } catch (RuleViolation $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::exception($e, 'Enroll::transferStudents');
            return ['success' => false, 'msg' => 'انتقال انجام نشد؛ هیچ تغییری ذخیره نشد.'];
        }
    }

    public static function removeClass($student, $classId, $termId, $userSession = null) {
        global $CFG;
        $classId = (int)$classId;
        $termId = (int)$termId;
        if ($classId <= 0 || $termId <= 0) {
            return ['success' => false, 'msg' => 'کلاس نامعتبر است.'];
        }

        $cls = self::getClassById($classId, $termId);
        if (!$cls) {
            return ['success' => false, 'msg' => 'کلاس یافت نشد.'];
        }

        $studentId = (int)($student['id'] ?? 0);
        if ($studentId <= 0) {
            return ['success' => false, 'msg' => 'دانش‌آموز نامعتبر است.'];
        }

        try {
            return DB::transaction(function () use ($studentId, $classId) {
                global $CFG;
                self::lockStudentRow($studentId);

                $affected = DB::query("
                    UPDATE {$CFG->enrollstable}
                    SET deleted = 1
                    WHERE student_id = :student_id AND class_id = :class_id AND deleted = 0
                ", [
                    ':student_id' => $studentId,
                    ':class_id' => $classId
                ])->rowCount();

                if ($affected <= 0) {
                    throw new RuleViolation('این کلاس برای حذف یافت نشد.');
                }
                return ['success' => true, 'msg' => 'کلاس حذف شد.'];
            }, 2);
        } catch (RuleViolation $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::exception($e, 'Enroll::removeClass');
            return ['success' => false, 'msg' => 'خطا در حذف کلاس. لطفاً دوباره تلاش کنید.'];
        }
    }

    public static function getProgramsByTerm(int $termId): array {
        global $CFG;
        $rows = DB::getAll("
            SELECT
                e.student_id,
                e.id AS enroll_id,
                e.class_id,
                e.timestamp,
                c.time,
                c.price,
                cr.id AS course_id,
                cr.name AS course_name,
                cr.crsid AS course_crsid,
                cr.category_id,
                cat.name AS category_name,
                r.name AS room_name,
                t.user_id AS teacher_user_id,
                u.mdl_id AS teacher_mdl_id
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            LEFT JOIN {$CFG->categoriestable} cat ON cat.id = cr.category_id AND cat.deleted = 0
            LEFT JOIN {$CFG->roomstable} r ON r.id = c.room_id AND r.deleted = 0
            LEFT JOIN {$CFG->teacherstable} t ON t.id = c.teacher_id
            LEFT JOIN {$CFG->userstable} u ON u.id = t.user_id
            WHERE e.deleted = 0
              AND c.term_id = :term_id
            ORDER BY e.student_id ASC, cr.name ASC
        ", [':term_id' => $termId]);

        $grouped = [];
        foreach ($rows as $row) {
            $sid = (int)($row['student_id'] ?? 0);
            if ($sid > 0) {
                $grouped[$sid][] = $row;
            }
        }
        return $grouped;
    }

    public static function getMessages($student, $termId, $times, $categoriesMap = []) {
        $program = self::getProgram((int)$student['id'], (int)$termId);
        return self::getMessagesFromProgram($program, $student, (int)$termId, (array)$times, (array)$categoriesMap);
    }

    public static function getMessagesFromProgram(array $program, $student, int $termId, array $times, array $categoriesMap = []): array {
        $requiredCats = self::getRequiredCategoryIds();
        $languageMeta = self::getLanguageFilterMeta($student);
        $sportMeta = self::getSportFilterMeta();
        $requirements = self::getTermRequirementMeta($termId, $languageMeta, $sportMeta);

        $takenCats = [];
        $takenTimes = [];
        $hasLanguage = false;
        $hasSport = false;

        foreach ($program as $p) {
            $takenCats[(int)($p['category_id'] ?? 0)] = true;
            foreach (self::splitTimes((string)($p['time'] ?? '')) as $t) {
                $takenTimes[(string)$t] = true;
            }
            if (!$hasLanguage && self::isLanguageCourseCode(
                $p['course_crsid'] ?? '',
                $p['course_id'] ?? null,
                $languageMeta,
                $p['category_id'] ?? null
            )) {
                $hasLanguage = true;
            }
            if (!$hasSport && self::isSportCourse($p, $sportMeta)) {
                $hasSport = true;
            }
        }

        $missingCategoryNames = [];
        foreach ($requiredCats as $catId) {
            if (empty($takenCats[$catId])) {
                $missingCategoryNames[] = $categoriesMap[$catId] ?? ('دسته #' . $catId);
            }
        }

        $allTimes = [];
        $timeLabels = [];
        foreach ($times as $t) {
            $id = (string)($t['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $allTimes[$id] = true;
            $timeLabels[$id] = (string)($t['label'] ?? ('زنگ ' . $id));
        }
        $freeTimes = array_values(array_diff(array_keys($allTimes), array_keys($takenTimes)));
        sort($freeTimes, SORT_NUMERIC);
        $freeTimeLabels = [];
        foreach ($freeTimes as $timeId) {
            $freeTimeLabels[] = $timeLabels[(string)$timeId] ?? ('زنگ ' . $timeId);
        }

        $requiresLanguage = !empty($requirements['requires_language']);
        $requiresSport = !empty($requirements['requires_sport']);
        $needsLanguage = $requiresLanguage && !$hasLanguage;
        $needsSport = $requiresSport && !$hasSport;

        return [
            'missing_categories' => $missingCategoryNames,
            'free_times' => $freeTimes,
            'free_time_labels' => $freeTimeLabels,
            'needs_language' => $needsLanguage,
            'needs_sport' => $needsSport,
            'finished' => (
                empty($missingCategoryNames)
                && empty($freeTimes)
                && !$needsLanguage
                && !$needsSport
            )
        ];
    }
}
