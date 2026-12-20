<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/backup.php';
require_once __DIR__ . '/../services/validator.php';
require_once __DIR__ . '/../services/csrf.php';
require_once __DIR__ . '/../services/flash.php';

/**
 * صفحهٔ «پشتیبان‌ها» (فقط مدیر؛ گارد backups.manage در routes.php).
 * ساخت پشتیبان دستی، دانلود، بازیابی و حذف. منطق در سرویس Backup است.
 */
class Backups extends Controller {
    public static function index($request) {
        global $CFG;
        $rows = Backup::all();
        $summary = Backup::summary();
        $kinds = Backup::KINDS;
        $keepSafety = Backup::KEEP_SAFETY;
        $daily = Backup::dailySettings();
        $dailyState = Backup::dailyState();
        $cronCommand = 'php ' . dirname(__DIR__, 2) . '/tools/backup-cron.php';
        $subtitle = 'پشتیبان‌ها';
        return self::view('backups/index', get_defined_vars());
    }

    public static function create($request) {
        $note = Validator::str(self::post($request)['note'] ?? '', 200);
        $res = Backup::create('manual', self::currentUserId(), $note);
        self::back('backups', $res['message'], $res['ok'] ? 'success' : 'error');
    }

    /** تنظیمات پشتیبان روزانه: روشن/خاموش، تعداد نگه‌داری، ساعت. */
    public static function settings($request) {
        $post = self::post($request);
        $errors = [];
        $clean = [];
        foreach ([
            ['Backup Daily Enabled', !empty($post['daily_enabled']) ? '1' : '0'],
            ['Backup Keep Daily', (string)($post['keep'] ?? '')],
            ['Backup Daily Hour', (string)($post['hour'] ?? '')],
        ] as [$name, $raw]) {
            [$ok, $val] = Setting::validate($name, $raw);
            if (!$ok) {
                $errors[] = $val;
            } else {
                $clean[$name] = $val;
            }
        }
        if ($errors) {
            self::back('backups', implode(' ', $errors), 'error');
        }
        foreach ($clean as $name => $val) {
            Setting::write($name, $val);
        }
        self::back('backups', $clean['Backup Daily Enabled'] === '1'
            ? 'پشتیبان روزانه روشن شد؛ ساعت ' . $clean['Backup Daily Hour'] . '، نگه‌داری ' . $clean['Backup Keep Daily'] . ' نسخه.'
            : 'تنظیمات ذخیره شد؛ پشتیبان روزانه خاموش است.', 'success');
    }

    public static function restore($request) {
        $id = Validator::positiveInt($request['route'][0] ?? null);
        if ($id === null) {
            self::back('backups', 'پشتیبان نامعتبر است.', 'error');
        }
        // تأیید صریح؛ بدون آن (مثلاً درخواست ناقص) هیچ‌چیز بازیابی نمی‌شود.
        if ((string)(self::post($request)['confirm_restore'] ?? '') !== '1') {
            self::back('backups', 'بازیابی تأیید نشد؛ دوباره از همین صفحه تلاش کن.', 'error');
        }
        $res = Backup::restore($id, self::currentUserId());
        self::back('backups', $res['message'], $res['ok'] ? 'success' : 'error');
    }

    public static function delete($request) {
        $id = Validator::positiveInt($request['route'][0] ?? null);
        $res = $id === null ? ['ok' => false, 'message' => 'پشتیبان نامعتبر است.'] : Backup::delete($id);
        self::back('backups', $res['message'], $res['ok'] ? 'success' : 'error');
    }

    public static function download($request) {
        $id = Validator::positiveInt($request['route'][0] ?? null);
        $row = $id === null ? null : Backup::find($id);
        if (!$row) {
            self::back('backups', 'این پشتیبان پیدا نشد.', 'error');
        }
        $check = Backup::verify($row);
        if (!$check['ok']) {
            self::back('backups', $check['message'], 'error');
        }
        $path = Backup::path($row);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . (str_ends_with($path, '.gz') ? 'application/gzip' : 'application/sql'));
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . (string)filesize($path));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit();
    }

    private static function currentUserId(): ?int {
        $u = $_SESSION['USER'] ?? null;
        $id = is_object($u) ? ($u->id ?? null) : (is_array($u) ? ($u['id'] ?? null) : null);
        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }
}
