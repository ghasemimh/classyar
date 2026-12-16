<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/theme.php';
require_once __DIR__ . '/../services/flash.php';

/** «ظاهر من»: هر کاربر ظاهر خودش را (در محدودهٔ اجازهٔ مدیر) شخصی‌سازی می‌کند. */
class Appearance extends Controller {
    private static function uid(): int {
        $u = $_SESSION['USER'] ?? null;
        return is_object($u) ? (int)($u->id ?? 0) : 0;
    }

    private static function wantsJson(): bool {
        return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** گارد مسیر فقط «auth» است؛ این کنترلر خودش هم مهمان را رد می‌کند (ترجیحات به کاربر واردشده وابسته است). */
    private static function deny() {
        if (self::wantsJson()) { self::json(['ok' => false, 'msg' => 'ابتدا وارد شوید.'], 403); }
        return Router::abort(403);
    }

    public static function index($request) {
        global $CFG;
        if (self::uid() <= 0) { return self::deny(); }
        $allowed = Theme::userAllowed();
        $vals = Theme::resolve();
        $mine = self::uid() > 0 ? Theme::userPrefs(self::uid()) : [];
        $subtitle = 'ظاهر من';
        return self::view('appearance/index', get_defined_vars());
    }

    public static function save($request) {
        $post = self::post($request);
        $uid = self::uid();
        if ($uid <= 0) { return self::deny(); }
        if (!Theme::userAllowed()) {
            if (self::wantsJson()) { self::json(['ok' => false, 'msg' => 'مدیر شخصی‌سازی ظاهر را غیرفعال کرده است.'], 403); }
            self::back('appearance', 'مدیر شخصی‌سازی ظاهر را غیرفعال کرده است.', 'error');
        }
        $saved = Theme::saveUser($uid, is_array($post['prefs'] ?? null) ? $post['prefs'] : []);
        if (self::wantsJson()) { self::json(['ok' => true, 'prefs' => $saved]); }
        self::back('appearance', $saved ? 'ظاهر شما ذخیره شد.' : 'تغییری برای ذخیره نبود.', $saved ? 'success' : 'info');
    }

    public static function reset($request) {
        if (self::uid() <= 0) { return self::deny(); }
        Theme::resetUser(self::uid());
        try { setcookie('cy_mode', '', time() - 3600, '/'); } catch (Throwable $e) { /* بی‌اهمیت */ }
        if (self::wantsJson()) { self::json(['ok' => true]); }
        self::back('appearance', 'ظاهر به پیش‌فرض سایت برگشت.', 'success');
    }
}
