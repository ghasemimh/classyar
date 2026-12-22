<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/health.php';
require_once __DIR__ . '/../services/requirements.php';
require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/validator.php';
require_once __DIR__ . '/../services/csrf.php';
require_once __DIR__ . '/../services/flash.php';

/**
 * صفحهٔ «سلامت سامانه» (فقط مدیر؛ گارد health.view در routes.php): بررسی‌ها، اطلاعات محیط، تعمیرهای امن و نمایش لاگ‌ها.
 * منطق در سرویس Health است. (نام کلاس Diagnostics است چون Health نام سرویس است.)
 */
class Diagnostics extends Controller {
    private const LINE_CHOICES = [50, 100, 200, 500];
    private const LEVELS = ['all' => 'همه', 'warn' => 'هشدار و خطا', 'error' => 'فقط خطا'];

    public static function index($request) {
        return self::render($request['get'] ?? []);
    }

    /** تست شبکه (مودل و LTI)؛ کند است و فقط به درخواست مدیر اجرا می‌شود. */
    public static function network($request) {
        return self::render([], Health::network());
    }

    public static function fix($request) {
        [$ok, $msg] = Health::fix(Validator::str(self::post($request)['fix'] ?? '', 40));
        self::back('health', $msg, $ok ? 'success' : 'error');
    }

    public static function clearLog($request) {
        $key = Validator::str(self::post($request)['log'] ?? '', 20);
        [$ok, $msg] = Health::clearLog($key);
        self::back('health' . ($ok && isset(Health::logSources()[$key]) ? '?log=' . $key : ''), $msg, $ok ? 'success' : 'error');
    }

    /** @param array<string,mixed> $get */
    private static function render(array $get, ?array $network = null) {
        global $CFG;
        $sources = Health::logSources();
        $logKey = Validator::str($get['log'] ?? '', 20);
        if (!isset($sources[$logKey])) {
            $logKey = 'app';
        }
        $lines = (int)Validator::int($get['lines'] ?? null, 10, 1000);
        if (!in_array($lines, self::LINE_CHOICES, true)) {
            $lines = 100;
        }
        $level = Validator::str($get['level'] ?? '', 10);
        if (!isset(self::LEVELS[$level])) {
            $level = 'all';
        }
        $q = Validator::str($get['q'] ?? '', 100);

        $checks = Health::quick();
        $requirements = Requirements::all();
        $counts = Health::counts($checks);
        $info = Health::environment();
        $log = Health::readLog($logKey, $lines, $level, $q);
        $lineChoices = self::LINE_CHOICES;
        $levels = self::LEVELS;
        $subtitle = 'سلامت سامانه';
        return self::view('health/index', get_defined_vars());
    }
}
