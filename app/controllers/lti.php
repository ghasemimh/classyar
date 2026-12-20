<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../services/lti.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/auth.php';

/**
 * مسیرهای ورود/خروج:
 *   GET  /login        صفحه‌ی «از مودل وارد شوید»
 *   GET|POST /lti/login   شروع ورود (مودل کاربر را به اینجا می‌فرستد)
 *   POST /lti/launch      دریافت id_token از مودل و ساخت سشن
 *   GET|POST /login/emergency   ورود ادمین اضطراری محلی (فقط اگر در تنظیمات روشن باشد؛ وگرنه ۴۰۴)
 *   POST /logout          خروج از کلاسیار
 */
class Lti {

    public static function landing($request) {
        global $CFG, $LTI;

        if (Auth::isLoggedIn()) {
            header('Location: ' . $CFG->wwwroot);
            exit();
        }

        self::showLogin();
    }

    /** صفحه‌ی ورود: دکمه/راهنمای LTI و/یا فرم نام‌کاربری و رمز، بر اساس روش‌های فعال. */
    private static function showLogin(string $error = '', string $username = '', int $status = 200): void {
        global $CFG, $LTI;
        $moodleUrl = (string)($LTI->moodle_entry_url ?? '');
        $methods = Auth::methods();
        $csrfToken = in_array('password', $methods, true) ? Csrf::token() : '';
        $csrfField = Csrf::fieldName();
        $emergencyLink = LocalAdmin::linkVisible();
        if ($status !== 200) {
            http_response_code($status);
        }
        header('Cache-Control: no-store');
        View::render('auth/login', get_defined_vars());
    }

    /** صفحه‌ی ورود اضطراری مدیر. */
    private static function showEmergency(string $error = '', string $username = '', int $status = 200): void {
        global $CFG;
        $csrfToken = Csrf::token();
        $csrfField = Csrf::fieldName();
        if ($status !== 200) {
            http_response_code($status);
        }
        header('Cache-Control: no-store');
        View::render('auth/emergency', get_defined_vars());
    }

    public static function emergency($request) {
        global $CFG;
        if (LocalAdmin::mode() === 'off') {
            return Router::abort(404);   // خاموش = وجود ندارد
        }
        if (Auth::isLoggedIn()) {
            header('Location: ' . $CFG->wwwroot);
            exit();
        }
        self::showEmergency();
    }

    public static function emergencyLogin($request) {
        global $CFG;
        if (LocalAdmin::mode() === 'off') {
            return Router::abort(404);
        }
        if (Auth::isLoggedIn()) {
            header('Location: ' . $CFG->wwwroot);
            exit();
        }
        $post = $request['post'] ?? [];
        $username = is_string($post['username'] ?? null) ? $post['username'] : '';
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';

        $error = Auth::loginByLocalAdmin($username, $password);
        $password = '';
        if ($error === null) {
            header('Cache-Control: no-store');
            header('Location: ' . $CFG->wwwroot);
            exit();
        }
        if ($error === 'too_many_attempts') {
            self::showEmergency('تلاش‌های ناموفق زیاد بود؛ چند دقیقه بعد دوباره تلاش کنید.', $username, 429);
            exit();
        }
        // رمز اشتباه، حساب غیرفعال/قفل، IP غیرمجاز و «مودل قطع نیست» عمداً یک پیام دارند تا چیزی لو نرود.
        self::showEmergency('ورود انجام نشد. اطلاعات را بررسی کنید یا بعداً دوباره تلاش کنید.', $username, 401);
        exit();
    }

    public static function passwordLogin($request) {
        global $CFG;

        if (Auth::isLoggedIn()) {
            header('Location: ' . $CFG->wwwroot);
            exit();
        }
        $post = $request['post'] ?? [];
        $username = is_string($post['username'] ?? null) ? $post['username'] : '';
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';

        $error = Auth::loginByPassword($username, $password);
        $password = '';
        if ($error === null) {
            header('Cache-Control: no-store');
            header('Location: ' . $CFG->wwwroot);
            exit();
        }
        if ($error === 'invalid_credentials') {
            self::showLogin('نام کاربری یا رمز عبور اشتباه است.', $username, 401);
            exit();
        }
        if ($error === 'too_many_attempts') {
            self::showLogin('تلاش‌های ناموفق زیاد بود؛ چند دقیقه بعد دوباره تلاش کنید.', $username, 429);
            exit();
        }
        if ($error === 'moodle_timeout') {
            // کاربر در همان صفحهٔ ورود می‌ماند و نام‌کاربری‌اش پر است؛ مودل معمولاً بار دوم سریع است.
            self::showLogin('مودل دیر پاسخ داد. دوباره «ورود» را بزنید؛ معمولاً بار دوم سریع‌تر است.', $username, 503);
            exit();
        }
        Logger::error('refused: ' . $error, 'password-login');
        Auth::renderMessage($error, in_array($error, ['moodle_unavailable', 'create_failed'], true) ? 503 : 403);
    }

    public static function login($request) {
        if (!Auth::methodEnabled('lti')) {
            Auth::renderMessage('method_disabled', 403);
        }
        // مودل معمولاً POST می‌کند ولی OIDC هر دو روش را مجاز می‌داند.
        $params = array_merge($request['get'] ?? [], $request['post'] ?? []);
        $params = array_map(fn($v) => is_string($v) ? $v : '', $params);

        try {
            [$url, $binding] = LtiService::beginLogin($params);
        } catch (LtiException $e) {
            self::fail($e);
        }

        LtiService::setBindingCookie($binding);
        header('Cache-Control: no-store');
        header('Location: ' . $url);
        exit();
    }

    public static function launch($request) {
        global $CFG;
        if (!Auth::methodEnabled('lti')) {
            Auth::renderMessage('method_disabled', 403);
        }

        $post = array_map(fn($v) => is_string($v) ? $v : '', $request['post'] ?? []);

        try {
            $mdlId = LtiService::completeLaunch($post, $_COOKIE);
        } catch (LtiException $e) {
            LtiService::clearBindingCookie();
            self::fail($e);
        }
        LtiService::clearBindingCookie();

        // هر ورودی (حتی اگر در ادامه رد شود) سشن قبلیِ همین مرورگر را از بین می‌برد؛
        // وگرنه کاربر قبلی روی کامپیوتر مشترک وارد می‌ماند.
        Auth::destroySession();
        Auth::startSession();

        $error = Auth::loginByMoodleId($mdlId);
        if ($error !== null) {
            Logger::error('login refused for mdl_id=' . $mdlId . ': ' . $error, 'LTI');
            Auth::renderMessage($error, in_array($error, ['moodle_unavailable', 'create_failed'], true) ? 503 : 403);
        }

        header('Cache-Control: no-store');
        header('Location: ' . $CFG->wwwroot);
        exit();
    }

    public static function logout($request) {
        global $CFG;
        Auth::logout();
        header('Location: ' . $CFG->wwwroot . '/login');
        exit();
    }

    private static function fail(LtiException $e): void {
        // جزئیات فنی فقط در لاگ سرور؛ به کاربر فقط پیام کلی نشان داده می‌شود.
        Logger::error($e->getMessage(), 'LTI');
        $status = in_array($e->reason, ['jwks_unavailable', 'not_configured'], true) ? 503 : 400;
        Auth::renderMessage($e->reason, $status);
    }
}
