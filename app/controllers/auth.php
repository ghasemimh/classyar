<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../services/lti.php';
require_once __DIR__ . '/../services/throttle.php';
require_once __DIR__ . '/../services/localAdmin.php';
require_once __DIR__ . '/../services/sessionLock.php';
require_once __DIR__ . '/../services/userCache.php';
require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/impersonation.php';
require_once __DIR__ . '/../models/user.php';      // مدل یوزر
require_once __DIR__ . '/../models/student.php';   // مدل دانش آموز


/**
 * احراز هویت
 *
 * روش‌های ورود (قابل انتخاب در تنظیمات ← ورود): «lti» (کلیک روی لینک داخل مودل) و/یا «password»
 * (نام‌کاربری و رمز مودل در صفحه‌ی /login). سشن مودل خوانده نمی‌شود،
 * پس برنامه می‌تواند روی هر سرور/دامنه‌ای باشد. نقش و تعلیق در هر درخواست از دیتابیس
 * خوانده می‌شود، پس تغییر نقش یا تعلیق فوراً اعمال می‌شود.
 */
class Auth {

    /** مسیرهایی که بدون ورود قابل دسترسی‌اند */
    private const PUBLIC_PATHS = ['login', 'login/emergency', 'lti/login', 'lti/launch'];

    /* ------------------------------------------------------------------ */
    /*  نقطه‌ی ورود: روی هر درخواست یک‌بار فراخوانی می‌شود                    */
    /* ------------------------------------------------------------------ */

    public static function auth() {
        global $CFG;

        self::startSession();
        $path = self::currentPath();

        // لوگو، آیکن و فونت سفارشی برای صفحهٔ ورود هم لازم‌اند (فقط GET).
        if (self::isPublicAsset($path, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))) {
            return;
        }

        $user = $_SESSION['USER'] ?? null;
        if (is_object($user) && !empty($user->id)) {
            if (Impersonation::active()) {
                if (!Impersonation::actorStillAllowed()) {
                    ActivityLog::record('impersonation.stop', 'user', (int)$user->id, 'پایان اجباری: مجوز مدیر از بین رفت', [], (int)$_SESSION['IMPERSONATOR']['id']);
                    self::destroySession();
                    self::startSession();
                    self::denyUnauthenticated();
                }
                if (Impersonation::expired()) {
                    self::leaveImpersonation('timeout');
                }
            }
            $status = self::refreshFromDatabase($user);
            if ($status === 'ok') {
                return;
            }
            if (Impersonation::active() && $status !== 'expired') {
                self::leaveImpersonation('target_unavailable');   // کاربر هدف حذف/غیرفعال شد؛ مدیر بیرون نیفتد
            }

            self::destroySession();
            self::startSession();

            if ($status === 'suspended') {
                self::renderMessage('account_suspended', 403);
            }
            // expired / missing: مثل کاربر وارد‌نشده رفتار می‌کنیم.
        }

        if (in_array($path, self::PUBLIC_PATHS, true)) {
            return;
        }

        self::denyUnauthenticated();
    }

    public static function isPublicAsset(string $path, string $method): bool {
        return $method === 'GET' && preg_match('#^(brand|font)/[A-Za-z0-9_]+$#D', $path) === 1;
    }

    /** پایان خودکار «ورود به‌جای کاربر»؛ درخواست جاری اجرا نمی‌شود تا با حساب مدیر انجام نشود. */
    private static function leaveImpersonation(string $reason): void {
        global $CFG;
        Impersonation::end($reason);
        if (self::wantsJson()) {
            if (ob_get_length()) {
                ob_clean();
            }
            http_response_code(409);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'msg' => 'ورود به‌جای کاربر پایان یافت؛ صفحه را تازه کنید.'], JSON_UNESCAPED_UNICODE);
            exit();
        }
        header('Location: ' . $CFG->wwwroot . '/');
        exit();
    }

    /** آبجکت سشن برای یک ردیف users (مشخصات از مودل، در قطعی از کش محلی)؛ null اگر هیچ‌کدام نشد. */
    public static function sessionUserFor(array $user): ?stdClass {
        $mdlId = (int)($user['mdl_id'] ?? 0);
        try {
            $mdlUser = Moodle::getUser('id', $mdlId);
        } catch (Throwable $e) {
            Logger::warning('impersonation: Moodle unavailable: ' . $e->getMessage(), 'auth');
            $mdlUser = null;
        }
        if (!$mdlUser) {
            $profile = UserCache::find((int)$user['id']);
            $mdlUser = $profile ? UserCache::toMoodleUser($profile) : null;
        }
        return $mdlUser ? self::buildSessionUser($user, $mdlUser) : null;
    }

    public static function currentPath(): string {
        global $CFG;
        $uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = (string)($CFG->routerbasepath ?? '/');
        $path = (strpos($uri, $base) === 0) ? substr($uri, strlen($base)) : $uri;
        return trim($path, '/');
    }

    public static function isLoggedIn(): bool {
        return is_object($_SESSION['USER'] ?? null) && !empty($_SESSION['USER']->id);
    }

    /* ------------------------------------------------------------------ */
    /*  سشن                                                                */
    /* ------------------------------------------------------------------ */

    public static function startSession(): void {
        global $CFG, $LTI;
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!is_dir($CFG->sessionpath)) {
            @mkdir($CFG->sessionpath, (int)($CFG->directorypermissions ?? 0775), true);
        }

        session_name($CFG->sessionname);
        session_save_path($CFG->sessionpath);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string)max(3600, (int)($LTI->session_absolute ?? 28800)));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => LtiService::cookiePath(),
            'secure' => LtiService::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function destroySession(): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?: 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function logout(): void {
        SessionLock::ensureReadable();
        if (self::isLoggedIn()) {
            Impersonation::end('logout');
            ActivityLog::record('auth.logout', 'user', (int)$_SESSION['USER']->id, 'خروج');
        }
        self::destroySession();
    }

    /**
     * نقش و تعلیق را از دیتابیس تازه می‌کند و زمان انقضا را چک می‌کند.
     * @return string ok | expired | missing | suspended
     */
    public static function refreshFromDatabase(object $user, ?int $now = null): string {
        global $CFG, $LTI;
        $now ??= time();

        $loginAt = (int)($_SESSION['AUTH']['login_at'] ?? 0);
        $seenAt = (int)($_SESSION['AUTH']['seen_at'] ?? 0);
        $via = (string)($_SESSION['AUTH']['via'] ?? '');
        $absolute = (int)($LTI->session_absolute ?? 28800);
        if ($via === 'local') {
            $absolute = min($absolute, LocalAdmin::sessionSeconds());   // سشن اضطراری کوتاه‌عمرتر است
        }
        if ($loginAt <= 0
            || $now - $loginAt > $absolute
            || $now - $seenAt > (int)($LTI->session_idle ?? 7200)) {
            return 'expired';
        }

        $row = DB::getRow(
            "SELECT id, mdl_id, role, suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1",
            [':id' => (int)$user->id]
        );
        if (!$row || (int)$row['mdl_id'] !== (int)($user->mdl_id ?? 0)) {
            return 'missing';
        }
        if ((int)$row['suspend'] === 1) {
            return 'suspended';
        }
        if ($via === 'local'
            && ((string)$row['role'] !== 'admin'
                || !LocalAdmin::sessionStillValid((int)($_SESSION['AUTH']['local_id'] ?? 0), (int)($_SESSION['AUTH']['pw_at'] ?? 0)))) {
            return 'expired';   // حالت خاموش، حساب غیرفعال/حذف، رمز عوض‌شده یا دیگر مدیر نبودن: سشن اضطراری باطل
        }

        $user->role = (string)$row['role'];
        $user->suspend = 0;
        if ($now - $seenAt >= 30 && !in_array(self::currentPath(), ['notifications/poll', 'notifications/list', 'messages/poll', 'messages/conversations', 'messages/read'], true)) {   // polling خودکار «فعالیت کاربر» نیست
            $_SESSION['AUTH']['seen_at'] = $now;   // نوشتن هر ۳۰ ثانیه، نه هر درخواست (با lazy_write سشن بی‌دلیل بازنویسی نمی‌شود)
        }
        return 'ok';
    }

    /* ------------------------------------------------------------------ */
    /*  روش‌های ورود                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * روش‌های فعال. اگر در config.php مقدار $CFG->authmethods_force تعیین شده باشد (مثلاً 'lti,password')
     * آن بر تنظیمات دیتابیس اولویت دارد؛ راه نجات اگر مدیر خودش را بیرون انداخت.
     * @return string[]
     */
    public static function methods(): array {
        global $CFG;
        $raw = (string)($CFG->authmethods_force ?? $CFG->authmethods ?? 'lti');
        $m = array_values(array_intersect(['lti', 'password'], array_map('trim', explode(',', strtolower($raw)))));
        return $m ?: ['lti'];
    }

    public static function methodEnabled(string $method): bool {
        return in_array($method, self::methods(), true);
    }

    /* ------------------------------------------------------------------ */
    /*  ورود با نام‌کاربری و رمز مودل                                        */
    /* ------------------------------------------------------------------ */

    /**
     * @return string|null کد خطا؛ null یعنی ورود موفق.
     *   method_disabled | invalid_credentials | too_many_attempts | moodle_unavailable | ... (کدهای loginByMoodleId)
     */
    /** مهلت انتظار برای مودل در ورود با رمز (ثانیه)؛ از تنظیمات مدیر. */
    public static function loginTimeout(): int {
        return max(5, min(120, (int)Setting::get('Login Timeout')));
    }

    public static function loginByPassword(string $username, string $password): ?string {
        global $MDL;

        if (!self::methodEnabled('password')) {
            return 'method_disabled';
        }
        $username = strtolower(trim($username));
        if ($username === '' || $password === '' || strlen($username) > 100 || strlen($password) > 256
            || preg_match('/[\x00-\x1f]/', $username)) {
            return 'invalid_credentials';
        }

        if (LoginThrottle::blockedFor($username) > 0) {
            return 'too_many_attempts';
        }

        $check = Moodle::passwordCheck((string)$MDL->wwwroot, $username, $password, (string)($MDL->login_service ?? 'moodle_mobile_app'), $MDL, self::loginTimeout());
        if (!$check['ok']) {
            if ($check['code'] === 'invalid') {
                LoginThrottle::fail($username);
                return 'invalid_credentials';
            }
            Logger::error($check['code'] . ': ' . $check['message'], 'password-login');
            LocalAdmin::noteMoodleDown();
            return $check['code'] === 'timeout' ? 'moodle_timeout' : 'moodle_unavailable';
        }

        // رمز درست است؛ هویت را با توکن مدیریتی برنامه از مودل می‌خوانیم.
        try {
            $mdlUser = Moodle::getUser('username', $username);
        } catch (Throwable $e) {
            Logger::error('Moodle API failed: ' . $e->getMessage(), 'password-login');
            return 'moodle_unavailable';
        }
        if (!$mdlUser || strtolower((string)($mdlUser['username'] ?? '')) !== $username || (int)($mdlUser['id'] ?? 0) <= 0) {
            LoginThrottle::fail($username);
            return 'invalid_credentials';
        }

        $error = self::loginByMoodleId((int)$mdlUser['id'], 'password');
        if ($error === null) {
            LoginThrottle::clear($username);
        }
        return $error;
    }

    /* ------------------------------------------------------------------ */
    /*  ورود پس از تأیید هویت (LTI یا رمز)                                   */
    /* ------------------------------------------------------------------ */

    /**
     * @return string|null کد خطا؛ null یعنی ورود موفق بود.
     */
    public static function loginByMoodleId(int $mdlId, string $via = 'lti'): ?string {
        global $CFG, $LTI;

        if ($mdlId <= 0) {
            return 'bad_user';
        }

        $fromCache = false;
        try {
            $mdlUser = Moodle::getUser('id', $mdlId);
            LocalAdmin::noteMoodleUp();
        } catch (Throwable $e) {
            Logger::error('Moodle API failed: ' . $e->getMessage(), 'LTI');
            LocalAdmin::noteMoodleDown();
            // هویت LTI پیش‌تر با JWT مودل تأیید شده؛ فقط مشخصات نمایشی را از کش محلی می‌گیریم (اگر تازه باشد).
            $mdlUser = $via === 'lti' ? UserCache::asMoodleUser($mdlId) : null;
            if ($mdlUser === null) {
                return 'moodle_unavailable';
            }
            $fromCache = true;
            Logger::warning('Moodle API unavailable; using cached profile for mdl_id=' . $mdlId, 'LTI');
        }

        if (!$mdlUser || (int)($mdlUser['id'] ?? 0) !== $mdlId) {
            return 'user_not_found';
        }
        // کاربر مهمان مودل هرگز وارد نمی‌شود.
        if ($mdlId === 1 || strtolower((string)($mdlUser['username'] ?? '')) === 'guest') {
            return 'guest_not_allowed';
        }
        if ((int)($mdlUser['suspended'] ?? 0) === 1 || (int)($mdlUser['confirmed'] ?? 1) === 0) {
            return 'account_disabled';
        }

        $user = User::getUserByMoodleId($mdlId);
        if (!$user) {
            if (empty($LTI->autocreate_students)) {
                return 'not_registered';
            }
            try {
                Student::createStudent($mdlId);
            } catch (Throwable $e) {
                // ورود هم‌زمان دو تب: کلید یکتا یکی را رد می‌کند؛ بعداً دوباره می‌خوانیم.
                Logger::error('createStudent: ' . $e->getMessage(), 'LTI');
            }
            $user = User::getUserByMoodleId($mdlId);
            if (!$user) {
                return 'create_failed';
            }
        }
        if ((int)$user['suspend'] === 1) {
            return 'account_suspended';
        }

        // شناسه‌ی صفر یعنی ستون id در جدول users مقدار AUTO_INCREMENT ندارد (ایمپورت ناقص).
        if ((int)$user['id'] <= 0) {
            Logger::error('users row for mdl_id=' . $mdlId . ' has id=0: users.id is not AUTO_INCREMENT', 'LTI');
            return 'create_failed';
        }

        // مشخصات تازه از مودل در کش محلی ذخیره می‌شود (شکستش ورود را خراب نمی‌کند).
        if (!$fromCache) {
            UserCache::store((int)$user['id'], $mdlUser);
        }

        // شناسه‌ی سشن جدید + پاک‌کردن هر چیزی که از کاربر قبلی روی این مرورگر مانده
        session_regenerate_id(true);
        $_SESSION = [];

        $_SESSION['USER'] = self::buildSessionUser($user, $mdlUser);
        $_SESSION['AUTH'] = ['login_at' => time(), 'seen_at' => time(), 'via' => $via];
        ActivityLog::record('auth.login', 'user', (int)$user['id'], 'ورود', ['via' => $via]);
        return null;
    }

    /** آبجکت کاربر سشن را از ردیف users و مشخصات مودل (یا کش) می‌سازد. */
    private static function buildSessionUser(array $user, array $mdlUser): stdClass {
        global $CFG;

        $u = new stdClass();
        $u->role         = (string)$user['role']; // student, teacher, guide, admin
        $u->id           = (int)$user['id'];
        $u->mdl_id       = (int)$user['mdl_id'];  // moodle id
        $u->suspend      = 0;
        $u->timecreated  = (int)($mdlUser['firstaccess'] ?? 0);
        $u->email        = (string)($mdlUser['email'] ?? '');
        $u->username     = (string)($mdlUser['username'] ?? '');
        $u->firstname    = (string)($mdlUser['firstname'] ?? '');
        $u->lastname     = (string)($mdlUser['lastname'] ?? '');
        $u->fullname     = (string)($mdlUser['fullname'] ?? trim(($mdlUser['firstname'] ?? '') . ' ' . ($mdlUser['lastname'] ?? '')));
        $u->idnumber     = (string)($mdlUser['idnumber'] ?? '');

        $profileImage = trim((string)($mdlUser['profileimageurl'] ?? ''));
        if ($profileImage === '') {
            $profileImage = (string)($CFG->siteiconurl ?? (($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/../views/assets/images/site-icon.png'))));
        }
        $u->profileimage = $profileImage;

        if ($user['role'] === 'student') {
            $u->mphone = $mdlUser['phone1'] ?? ''; // mother phone
            $u->fphone = $mdlUser['phone2'] ?? ''; // father phone
        }
        return $u;
    }

    /* ------------------------------------------------------------------ */
    /*  ورود ادمین اضطراری (بدون مودل)                                      */
    /* ------------------------------------------------------------------ */

    /**
     * @return string|null کد خطا؛ null یعنی ورود موفق.
     *   emergency_unavailable | too_many_attempts | invalid_credentials
     */
    public static function loginByLocalAdmin(string $username, string $password): ?string {
        $res = LocalAdmin::attempt($username, $password);
        if (!$res['ok']) {
            return $res['code'];
        }
        $user = $res['user'];
        $admin = $res['admin'];

        // نام و تصویر از کش محلی (هر قدر قدیمی)؛ اگر کش نبود نام کاربری محلی نمایش داده می‌شود. به مودل تماس نمی‌گیریم.
        $profile = UserCache::find((int)$user['id']);
        $mdlUser = $profile ? UserCache::toMoodleUser($profile) : [
            'id' => (int)$user['mdl_id'], 'username' => (string)$admin['username'], 'fullname' => 'مدیر اضطراری (' . $admin['username'] . ')',
        ];

        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['USER'] = self::buildSessionUser($user, $mdlUser);
        $_SESSION['AUTH'] = [
            'login_at' => time(), 'seen_at' => time(), 'via' => 'local',
            'local_id' => (int)$admin['id'], 'pw_at' => (int)$admin['password_changed_at'],
        ];
        ActivityLog::record('auth.login', 'user', (int)$user['id'], 'ورود اضطراری', ['via' => 'local']);
        return null;
    }

    /* ------------------------------------------------------------------ */
    /*  پاسخ به کاربر وارد‌نشده                                             */
    /* ------------------------------------------------------------------ */

    private static function wantsJson(): bool {
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        return str_contains($accept, 'application/json')
            || str_contains(strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')), 'xmlhttprequest');
    }

    private static function denyUnauthenticated(): void {
        global $CFG;

        if (self::wantsJson()) {
            if (ob_get_length()) {
                ob_clean();
            }
            http_response_code(401);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'msg' => 'نشست شما پایان یافته است. از داخل مودل دوباره وارد شوید.',
                'login_url' => $CFG->wwwroot . '/login',
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }

        header('Location: ' . $CFG->wwwroot . '/login');
        exit();
    }

    /** نمایش صفحه‌ی پیام (خطای ورود، تعلیق و ...) و پایان درخواست */
    public static function renderMessage(string $reason, int $status = 403): void {
        global $CFG, $LTI;

        $messages = [
            'account_suspended' => ['حساب شما غیرفعال است', 'دسترسی شما به کلاسیار توسط مدرسه متوقف شده است. در صورت نیاز با مدرسه تماس بگیرید.'],
            'account_disabled'  => ['حساب مودل شما غیرفعال است', 'حساب شما در مودل معلق یا تأییدنشده است. با مدرسه تماس بگیرید.'],
            'not_registered'    => ['حساب شما هنوز تأیید نشده است', 'نام شما هنوز توسط مدرسه در کلاسیار ثبت نشده است. لطفاً با مدرسه تماس بگیرید.'],
            'guest_not_allowed' => ['ورود مهمان مجاز نیست', 'ابتدا با حساب کاربری خودتان وارد مودل شوید و دوباره از داخل مودل وارد کلاسیار شوید.'],
            'bad_state'         => ['درخواست ورود منقضی یا نامعتبر است', 'لطفاً دوباره از داخل مودل روی لینک کلاسیار کلیک کنید.'],
            'bad_binding'       => ['درخواست ورود از این مرورگر معتبر نیست', 'لطفاً کوکی‌ها را فعال کنید و دوباره از داخل مودل روی لینک کلاسیار کلیک کنید. لینک باید در «پنجره‌ی جدید» باز شود.'],
            'token_expired'     => ['درخواست ورود منقضی شده است', 'لطفاً دوباره از داخل مودل روی لینک کلاسیار کلیک کنید.'],
            'jwks_unavailable'  => ['ارتباط با مودل برقرار نشد', 'لطفاً چند دقیقه بعد دوباره تلاش کنید.'],
            'moodle_unavailable'=> ['ارتباط با مودل برقرار نشد', 'لطفاً چند دقیقه بعد دوباره تلاش کنید.'],
            'moodle_timeout'    => ['مودل دیر پاسخ داد', 'مودل برای پاسخ‌دادن کند بود. چند لحظه بعد دوباره تلاش کنید؛ معمولاً بار دوم سریع‌تر است.'],
            'not_configured'    => ['ورود با مودل هنوز تنظیم نشده است', 'مدیر سامانه باید تنظیمات LTI را کامل کند.'],
            'method_disabled'   => ['این روش ورود فعال نیست', 'از روش دیگری که در صفحه‌ی ورود نمایش داده می‌شود وارد شوید.'],
            'too_many_attempts' => ['تلاش‌های ناموفق زیاد', 'به‌دلیل چند تلاش ناموفق، ورود برای چند دقیقه بسته شده است. بعداً دوباره تلاش کنید.'],
            'emergency_unavailable' => ['ورود اضطراری در دسترس نیست', 'این روش ورود اکنون فعال نیست.'],
            'create_failed'     => ['ساخت حساب انجام نشد', 'مشکلی در ثبت حساب شما پیش آمد. لطفاً با مدرسه تماس بگیرید.'],
        ];
        [$title, $text] = $messages[$reason] ?? ['ورود انجام نشد', 'مشکلی در ورود پیش آمد. لطفاً دوباره از داخل مودل وارد شوید.'];
        $code = $reason;
        $moodleUrl = (string)($LTI->moodle_entry_url ?? '');

        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        View::render('auth/message', get_defined_vars());
        exit();
    }

    /* ------------------------------------------------------------------ */
    /*  مجوزها                                                             */
    /* ------------------------------------------------------------------ */

    /** نقش کاربر فعلی (یا null برای مهمان). */
    public static function role(): ?string {
        SessionLock::ensureReadable();   // پس از آزادکردن قفل، داده‌ی $_SESSION همچنان خواندنی است
        $user = $_SESSION['USER'] ?? null;
        $r = is_object($user) ? ($user->role ?? null) : (is_array($user) ? ($user['role'] ?? null) : null);
        return is_string($r) && $r !== '' ? $r : null;
    }

    /** آیا کاربر فعلی این «قابلیت» را دارد؟ (پیش‌فرض‌ها در Permissions، تغییرها از صفحهٔ دسترسی‌ها) */
    public static function can(string $capability): bool {
        return Permissions::can(self::role(), $capability);
    }

    public static function hasPermission($role = 'guest') {
        global $CFG;

        SessionLock::ensureReadable();   // پس از آزادکردن قفل، داده‌ی $_SESSION همچنان خواندنی است

        $user = $_SESSION['USER'] ?? null;
        $userRole = $user->role ?? ($user['role'] ?? null); // هم object هم array پشتیبانی می‌کنه

        switch ($role) {
            case 'guest':
                return true;

            case 'student':
                if (!in_array($userRole, ['student', 'admin'])) {
                    return false;
                }
                break;

            case 'teacher':
                if (!in_array($userRole, ['teacher', 'admin', 'guide'])) {
                    return false;
                }
                break;

            case 'admin':
                if ($userRole !== 'admin') {
                    return false;
                }
                break;

            case 'guide':
                if (!in_array($userRole, ['guide', 'admin'])) {
                    return false;
                }
                break;

            default:
                return false;
        }

        return true;
    }

    public static function checkRole($role = NULL) {
        global $CFG;

        SessionLock::ensureReadable();   // پس از آزادکردن قفل، داده‌ی $_SESSION همچنان خواندنی است

        $user = $_SESSION['USER'] ?? null;
        $userRole = $user->role ?? ($user['role'] ?? null); // هم object هم array پشتیبانی می‌کنه

        if (!$role) {
            return $userRole;
        }

        if ($role == $userRole) {
            return true;
        }
        return false;
    }


}
