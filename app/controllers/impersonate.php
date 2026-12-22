<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/flash.php';

/** شروع و پایان «ورود به‌جای کاربر». */
class Impersonate extends Controller {
    public static function start($request) {
        $targetId = (int)(self::post($request)['user_id'] ?? 0);
        $actor = $_SESSION['USER'] ?? null;
        $target = $targetId > 0 ? User::getUser($targetId) : null;

        $why = Impersonation::denyReason((int)($actor->id ?? 0), Auth::role(), (string)($_SESSION['AUTH']['via'] ?? ''), Impersonation::active(), $target);
        if ($why !== null) {
            ActivityLog::record('impersonation.denied', 'user', $targetId, $why);
            self::back('users', $why, 'error');
        }

        $sessionUser = Auth::sessionUserFor($target);
        if ($sessionUser === null) {
            self::back('users', 'مشخصات کاربر از مودل یا کش محلی خوانده نشد.', 'error');
        }
        if (!SessionLock::ensureWritable()) {
            self::back('users', 'نشست باز نشد؛ دوباره تلاش کنید.', 'error');
        }
        Impersonation::begin($sessionUser);
        self::redirect('');
    }

    public static function stop($request) {
        if (!Impersonation::active() || !SessionLock::ensureWritable()) {
            self::redirect('');
        }
        Impersonation::end('manual');
        self::back('users', 'به حساب مدیر برگشتید.', 'success');
    }
}
