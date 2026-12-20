<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/sharedCache.php';

/**
 * مودل در دسترس نیست (قطع شبکه، آدرس اشتباه، وب‌سرویس خاموش).
 * هندلر سراسری برای آن صفحهٔ «ارتباط با مودل برقرار نشد» نشان می‌دهد، نه خطای داخلی.
 */
class MoodleUnavailableException extends Exception {}

class Moodle {
    private const USERS_CACHE_KEY = 'mdl_users_all_v2';
    private const USERS_CACHE_TTL = 180;
    private static ?array $usersAllMemoryCache = null;
    private static int $usersAllMemoryTs = 0;

    private static function getAllUsersCached(bool $forceRefresh = false): array {
        global $MDL;

        if (!$forceRefresh && is_array(self::$usersAllMemoryCache) && !empty(self::$usersAllMemoryCache)) {
            $age = time() - self::$usersAllMemoryTs;
            if ($age >= 0 && $age < self::USERS_CACHE_TTL) {
                return self::$usersAllMemoryCache;
            }
        }

        // کش مشترک فایلی (نه سشن): بین کاربران مشترک است و با آزادکردن قفل سشن هم کار می‌کند.
        if (!$forceRefresh) {
            $cached = SharedCache::get(self::USERS_CACHE_KEY, self::USERS_CACHE_TTL);
            if (is_array($cached) && !empty($cached)) {
                self::$usersAllMemoryCache = $cached;
                self::$usersAllMemoryTs = time();
                return $cached;
            }
        }

        $params = [
            'criteria' => [
                ['key' => 'deleted', 'value' => '0']
            ]
        ];
        $data = self::callApi($MDL->getUsers, $params);
        $users = is_array($data['users'] ?? null) ? $data['users'] : [];

        self::$usersAllMemoryCache = $users;
        self::$usersAllMemoryTs = time();

        SharedCache::put(self::USERS_CACHE_KEY, $users);

        return $users;
    }

    private static function callApi($function, $params = []) {
        global $MDL;
        return self::request((string)$MDL->wwwroot, (string)$MDL->token, (string)$function, (array)$params, $MDL);
    }

    /**
     * یک فراخوانی وب‌سرویس REST مودل. توکن در بدنه‌ی POST می‌رود (نه در URL) تا در لاگ وب‌سرور مودل نماند.
     * public است تا نصب‌کننده و «تست اتصال» پیش از ذخیره‌ی تنظیمات هم بتوانند از آن استفاده کنند.
     *
     * @param object|null $ssl شیء با verify_ssl و ca_bundle (مثل $MDL)
     * @throws Exception
     */
    public static function request(string $baseUrl, string $token, string $function, array $params = [], ?object $ssl = null) {
        $serverurl = rtrim($baseUrl, '/') . '/webservice/rest/server.php';
        $body = [
            'wstoken'            => $token,
            'wsfunction'         => $function,
            'moodlewsrestformat' => 'json',
        ];
        $verify = ($ssl->verify_ssl ?? true) !== false;

        $ch = curl_init($serverurl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body) . '&' . http_build_query($params));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        if (!empty($ssl->ca_bundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $ssl->ca_bundle);
        }

        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new MoodleUnavailableException("cURL error: " . $err);
        }
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $data = json_decode((string)$response, true);
        if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new MoodleUnavailableException("Moodle returned a non-JSON response (HTTP {$status}); web services may be disabled or the URL is wrong.");
        }

        if (isset($data['exception'])) {
            $msg = $data['message'] ?? 'unknown moodle error';
            $code = $data['errorcode'] ?? '';
            $debug = $data['debuginfo'] ?? '';
            $parts = ["Moodle API error: {$msg}"];
            if ($code !== '') $parts[] = "code={$code}";
            if ($debug !== '') $parts[] = "debug={$debug}";
            throw new Exception(implode(' | ', $parts));
        }

        return $data;
    }

    /**
     * درستی نام‌کاربری/رمز را با نقطه‌ی صدور توکن مودل (/login/token.php) می‌سنجد.
     * رمز فقط در بدنه‌ی POST ارسال می‌شود و توکن برگشتی دور ریخته می‌شود.
     * @return array{ok:bool,code:string,message:string} code: ok | invalid | service | network
     */
    public static function passwordCheck(string $baseUrl, string $username, string $password, string $service, ?object $ssl = null, int $timeout = 20): array {
        $timeout = max(5, min(120, $timeout));
        $verify = ($ssl->verify_ssl ?? true) !== false;
        $ch = curl_init(rtrim($baseUrl, '/') . '/login/token.php');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['username' => $username, 'password' => $password, 'service' => $service]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min($timeout, 15));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        if (!empty($ssl->ca_bundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $ssl->ca_bundle);
        }
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($errno === 28) {   // CURLE_OPERATION_TIMEDOUT: مودل کند/سرد است
                return ['ok' => false, 'code' => 'timeout', 'message' => "مودل در {$timeout} ثانیه پاسخ نداد (احتمالاً کند یا سرد است). «مهلت ورود با رمز» را در تنظیمات ← ورود بیشتر کنید. ({$err})"];
            }
            return ['ok' => false, 'code' => 'network', 'message' => 'ارتباط با مودل برقرار نشد: ' . $err];
        }
        curl_close($ch);

        $data = json_decode((string)$response, true);
        if (!is_array($data)) {
            return ['ok' => false, 'code' => 'service', 'message' => 'پاسخ مودل JSON نبود؛ آدرس مودل یا وب‌سرویس‌ها را بررسی کن.'];
        }
        if (!empty($data['token']) && is_string($data['token'])) {
            return ['ok' => true, 'code' => 'ok', 'message' => 'رمز درست است.'];
        }
        $code = (string)($data['errorcode'] ?? '');
        if ($code === 'invalidlogin') {
            return ['ok' => false, 'code' => 'invalid', 'message' => 'نام کاربری یا رمز عبور اشتباه است.'];
        }
        return ['ok' => false, 'code' => 'service', 'message' => 'مودل رمز را نپذیرفت (' . ($code !== '' ? $code : 'unknown') . '): ' . (string)($data['error'] ?? '')];
    }

    /**
     * تست اتصال و دسترسی توکن. اگر $baseUrl/$token داده نشود از تنظیمات فعلی استفاده می‌شود.
     *
     * @return array{ok:bool,message:string,sitename:string,release:string,missing:string[]}
     */
    public static function checkConnection(?string $baseUrl = null, ?string $token = null, ?object $ssl = null): array {
        global $MDL;
        $baseUrl = $baseUrl ?? (string)($MDL->wwwroot ?? '');
        $token   = $token ?? (string)($MDL->token ?? '');
        $ssl     = $ssl ?? $MDL;
        $out = ['ok' => false, 'message' => '', 'sitename' => '', 'release' => '', 'missing' => []];

        if ($baseUrl === '' || !preg_match('#^https?://#i', $baseUrl)) {
            $out['message'] = 'آدرس مودل معتبر نیست (باید با http:// یا https:// شروع شود).';
            return $out;
        }
        if ($token === '') {
            $out['message'] = 'توکن وب‌سرویس وارد نشده است.';
            return $out;
        }

        try {
            $info = self::request($baseUrl, $token, 'core_webservice_get_site_info', [], $ssl);
        } catch (Exception $e) {
            $out['message'] = 'اتصال به مودل ناموفق بود: ' . $e->getMessage();
            return $out;
        }

        $out['sitename'] = (string)($info['sitename'] ?? '');
        $out['release']  = (string)($info['release'] ?? '');

        $allowed = [];
        foreach ((array)($info['functions'] ?? []) as $f) {
            if (is_array($f) && isset($f['name'])) {
                $allowed[(string)$f['name']] = true;
            }
        }
        // تابع‌های وب‌سرویسی که برنامه به آن‌ها نیاز دارد ($MDL-> نام تابع‌ها در defaults.php)
        foreach (get_object_vars($MDL) as $value) {
            if (is_string($value) && preg_match('/^(core|enrol|mod|gradereport|tool)_[a-z0-9_]+$/', $value) && empty($allowed[$value])) {
                $out['missing'][] = $value;
            }
        }
        $out['missing'] = array_values(array_unique($out['missing']));

        $out['ok'] = true;
        $out['message'] = $out['missing']
            ? 'اتصال برقرار است، اما این توابع برای توکن فعال نیستند: ' . implode('، ', $out['missing'])
            : 'اتصال به مودل برقرار است و همه‌ی توابع لازم فعال‌اند.';
        return $out;
    }

    /**
     * گرفتن یوزر از مودل
     *
     * @param string|null $key
     * @param string|int|null $value
     * @param string $mode single|all
     * @param bool $forceRefresh
     * @return array|null
     */
    public static function getUser($key = null, $value = null, $mode = 'single', $forceRefresh = false) {
        global $MDL;

        if ($mode === 'all') {
            return self::getAllUsersCached((bool)$forceRefresh);
        }

        if ($mode === 'single' && $key && $value) {
            $params = ['criteria' => [['key' => $key, 'value' => $value]]];
            $data = self::callApi($MDL->getUsers, $params);
            return (!empty($data['users'])) ? $data['users'][0] : null;
        }

        return null;
    }

    /**
     * چند کاربر مودل با شناسه (برای همگام‌سازی پس‌زمینه). فقط کاربرانی که مودل برمی‌گرداند در نتیجه‌اند.
     * @param int[] $ids
     * @return array<int,array> نگاشت mdl_id → کاربر
     * @throws Exception اگر وب‌سرویس پاسخ نامعتبر بدهد
     */
    public static function getUsersByIds(array $ids): array {
        global $MDL;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if (!$ids) {
            return [];
        }
        $data = self::callApi($MDL->getUsersByField, ['field' => 'id', 'values' => $ids]);
        if (!is_array($data)) {
            throw new Exception('Moodle get users by field response is invalid.');
        }
        $out = [];
        foreach ($data as $u) {
            if (is_array($u) && (int)($u['id'] ?? 0) > 0) {
                $out[(int)$u['id']] = $u;
            }
        }
        return $out;
    }

    public static function createCourse(array $courseData) {
        global $MDL;
        $params = [
            'courses' => [$courseData]
        ];
        $data = self::callApi($MDL->createCourses, $params);
        if (!is_array($data) || empty($data[0]['id'])) {
            throw new Exception('Moodle create course response is invalid.');
        }
        return (int)$data[0]['id'];
    }

    public static function getCourseByField(string $field, string $value) {
        $data = self::getCoursesByField($field, $value);
        if (!empty($data['courses'][0])) {
            return $data['courses'][0];
        }
        return null;
    }

    public static function getCoursesByField(string $field, string $value) {
        global $MDL;
        return self::callApi($MDL->getCoursesByField, [
            'field' => $field,
            'value' => $value
        ]);
    }

    public static function updateCourse(array $courseData) {
        global $MDL;
        $params = [
            'courses' => [$courseData]
        ];
        self::callApi($MDL->updateCourses, $params);
        return true;
    }

    private static function normalizeGradeTreeResponse($data): array {
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            return [];
        }
        return is_array($data) ? $data : [];
    }

    private static function isList(array $value): bool {
        $i = 0;
        foreach ($value as $key => $unused) {
            if ($key !== $i) {
                return false;
            }
            $i++;
        }
        return true;
    }

    private static function findGradeCategoryId(array $node, string $targetName): int {
        $target = trim(mb_strtolower($targetName));

        if (isset($node['fullname']) || isset($node['name'])) {
            $candidate = (string)($node['fullname'] ?? $node['name'] ?? '');
            if ($candidate !== '' && trim(mb_strtolower($candidate)) === $target) {
                $id = (int)($node['id'] ?? $node['categoryid'] ?? 0);
                if ($id > 0) {
                    return $id;
                }
            }
        }

        foreach ($node as $value) {
            if (!is_array($value)) {
                continue;
            }
            if (self::isList($value)) {
                foreach ($value as $child) {
                    if (is_array($child)) {
                        $found = self::findGradeCategoryId($child, $targetName);
                        if ($found > 0) {
                            return $found;
                        }
                    }
                }
            } else {
                $found = self::findGradeCategoryId($value, $targetName);
                if ($found > 0) {
                    return $found;
                }
            }
        }

        return 0;
    }

    public static function getGradeTree(int $courseId): array {
        global $MDL;
        $fn = $MDL->getGradeTree ?? 'core_grades_get_grade_tree';
        $data = self::callApi($fn, ['courseid' => $courseId]);
        $normalized = self::normalizeGradeTreeResponse($data);
        if (isset($normalized['grade_tree']) && is_string($normalized['grade_tree'])) {
            $decoded = json_decode($normalized['grade_tree'], true);
            if (is_array($decoded)) {
                $normalized['grade_tree'] = $decoded;
            }
        }
        return $normalized;
    }

    public static function createGradeCategories(int $courseId, array $categories): array {
        global $MDL;
        $fn = $MDL->createGradeCategories ?? 'core_grades_create_gradecategories';
        $params = [
            'courseid' => $courseId,
            'categories' => $categories
        ];
        $data = self::callApi($fn, $params);

        if (isset($data['categoryids']) && is_array($data['categoryids'])) {
            return $data['categoryids'];
        }
        if (is_array($data)) {
            $ids = [];
            foreach ($data as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $ids[] = (int)$row['id'];
                } elseif (is_numeric($row)) {
                    $ids[] = (int)$row;
                }
            }
            if (!empty($ids)) {
                return $ids;
            }
        }
        throw new Exception('Moodle create grade category response is invalid.');
    }

    public static function ensureGradeCategory(int $courseId, string $name): int {
        $courseId = (int)$courseId;
        if ($courseId <= 0) {
            throw new Exception('Invalid course id for grade category.');
        }
        $name = trim($name);
        if ($name === '') {
            throw new Exception('Grade category name is empty.');
        }

        $tree = self::getGradeTree($courseId);
        $existingId = self::findGradeCategoryId($tree, $name);
        if ($existingId > 0) {
            return $existingId;
        }

        $created = self::createGradeCategories($courseId, [[
            'fullname' => $name,
            'options' => []
        ]]);
        if (!empty($created[0])) {
            return (int)$created[0];
        }
        throw new Exception('Unable to create grade category.');
    }

    public static function createCategory(array $categoryData): int {
        global $MDL;
        $params = [
            'categories' => [$categoryData]
        ];
        $data = self::callApi($MDL->createCategories, $params);
        if (!is_array($data) || empty($data[0]['id'])) {
            throw new Exception('Moodle create category response is invalid.');
        }
        return (int)$data[0]['id'];
    }

    public static function updateCategory(array $categoryData): bool {
        global $MDL;
        $params = [
            'categories' => [$categoryData]
        ];
        self::callApi($MDL->updateCategories, $params);
        return true;
    }

    public static function enrolUsers(array $enrolments) {
        global $MDL;
        if (empty($enrolments)) {
            return true;
        }
        return self::callApi($MDL->enrollUsers, ['enrolments' => $enrolments]);
    }

    public static function unenrolUsers(array $enrolments) {
        global $MDL;
        if (empty($enrolments)) {
            return true;
        }
        return self::callApi($MDL->unenrolUsers, ['enrolments' => $enrolments]);
    }

    public static function getEnrolledUsers(int $courseId, array $options = []) {
        global $MDL;
        $params = array_merge([
            'courseid' => $courseId
        ], $options);
        return self::callApi($MDL->getEnrolledUsers, $params);
    }

    public static function deleteCourses(array $courseIds) {
        global $MDL;
        $ids = array_values(array_filter(array_map('intval', $courseIds), fn($id) => $id > 0));
        if (empty($ids)) {
            return true;
        }
        $fn = $MDL->deleteCourses ?? 'core_course_delete_courses';
        return self::callApi($fn, ['courseids' => $ids]);
    }

    public static function assignRoles(array $assignments) {
        global $MDL;
        if (empty($assignments)) {
            return true;
        }
        return self::callApi($MDL->assignRoles, ['assignments' => $assignments]);
    }
}
