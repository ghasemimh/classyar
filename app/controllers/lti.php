<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../services/lti.php';
require_once __DIR__ . '/auth.php';

/**
 * مسیرهای ورود/خروج:
 *   GET  /login        صفحه‌ی «از مودل وارد شوید»
 *   GET|POST /lti/login   شروع ورود (مودل کاربر را به اینجا می‌فرستد)
 *   POST /lti/launch      دریافت id_token از مودل و ساخت سشن
 *   POST /logout          خروج از کلاسیار
 */
class Lti {

    public static function landing($request) {
        global $CFG, $LTI;

        if (Auth::isLoggedIn()) {
            header('Location: ' . $CFG->wwwroot);
            exit();
        }

        $moodleUrl = (string)($LTI->moodle_entry_url ?? '');
        include __DIR__ . '/../views/auth/login.php';
    }

    public static function login($request) {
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
            error_log('[LTI] login refused for mdl_id=' . $mdlId . ': ' . $error);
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
        error_log('[LTI] ' . $e->getMessage());
        $status = in_array($e->reason, ['jwks_unavailable', 'not_configured'], true) ? 503 : 400;
        Auth::renderMessage($e->reason, $status);
    }
}
