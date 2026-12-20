<?php
/**
 * مدیریت ادمین اضطراری محلی (3.9.0). فقط از خط فرمان؛ از وب بسته است.
 *
 *   php tools/local-admin.php status                       وضعیت حالت، IPها، و حساب‌ها
 *   php tools/local-admin.php admins                       فهرست مدیرهای کلاسیار (برای پیداکردن --user-id)
 *   php tools/local-admin.php create <username> --user-id=N   ساخت حساب (رمز را بدون نمایش می‌پرسد)
 *   php tools/local-admin.php password <username>          تغییر رمز (سشن‌های اضطراریِ باز باطل می‌شوند)
 *   php tools/local-admin.php enable|disable|unlock|remove <username>
 *   php tools/local-admin.php mode off|outage|always       off = خاموش، outage = فقط هنگام قطعی مودل، always = همیشه
 *   php tools/local-admin.php ips "203.0.113.5, 10.0.0.0/24"   IPهای مجاز (رشتهٔ خالی "" = هر IP)
 *
 * رمز عمداً از آرگومان خوانده نمی‌شود (در تاریخچهٔ شل و فهرست پردازش‌ها دیده می‌شود). در ترمینال بدون نمایش
 * پرسیده می‌شود؛ برای اسکریپت می‌توان آن را از ورودی استاندارد (pipe) داد.
 * خروجی: ۰ موفق، ۱ خطا (ورودی/قانون)، ۲ برنامه آماده نیست.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLASSYAR_APP', true);
date_default_timezone_set('Asia/Tehran');
$root = dirname(__DIR__);

if (!is_file($root . '/app/config.php')) {
    fwrite(STDERR, "برنامه هنوز نصب نشده است (app/config.php وجود ندارد).\n");
    exit(2);
}

require_once $root . '/app/config.php';
$GLOBALS['CLASSYAR_LEGACY'] = [
    'CFG' => isset($CFG) && is_object($CFG) ? get_object_vars($CFG) : [],
    'MDL' => isset($MDL) && is_object($MDL) ? get_object_vars($MDL) : [],
    'LTI' => isset($LTI) && is_object($LTI) ? get_object_vars($LTI) : [],
];
require_once $root . '/app/defaults.php';
require_once $root . '/app/services/bootstrap.php';
require_once $root . '/app/models/db.php';
require_once $root . '/app/services/migrator.php';
require_once $root . '/app/models/setting.php';
require_once $root . '/app/services/localAdmin.php';

function la_out(string $s): void { echo $s . "\n"; }
function la_fail(string $s, int $code = 1): void { fwrite(STDERR, $s . "\n"); exit($code); }

/** رمز را بدون نمایش می‌پرسد (ترمینال) یا یک خط از stdin می‌خواند (pipe). */
function la_password(string $prompt): string {
    $tty = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($tty) {
        fwrite(STDERR, $prompt);
        @shell_exec('stty -echo');
        $line = fgets(STDIN);
        @shell_exec('stty echo');
        fwrite(STDERR, "\n");
    } else {
        $line = fgets(STDIN);
    }
    return $line === false ? '' : rtrim($line, "\r\n");
}

function la_confirmed_password(): string {
    $a = la_password('رمز اضطراری (حداقل ' . LocalAdmin::MIN_PASSWORD . ' نویسه): ');
    $tty = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($tty) {
        $b = la_password('تکرار رمز: ');
        if ($a !== $b) {
            la_fail('دو رمز یکی نیستند.');
        }
    }
    return $a;
}

function la_time(?int $t): string { return $t ? date('Y-m-d H:i', $t) : '—'; }

try {
    Migrator::ensureCurrent();
    Setting::applyToConfig();
} catch (Throwable $e) {
    Logger::exception($e, 'local-admin');
    la_fail('آماده‌سازی دیتابیس ناموفق بود: ' . Logger::redact($e->getMessage()), 2);
}

$args = array_slice($argv ?? [], 1);
$cmd = strtolower((string)array_shift($args));
$opts = [];
$pos = [];
foreach ($args as $a) {
    if (preg_match('/^--([a-z\-]+)=(.*)$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } else {
        $pos[] = $a;
    }
}

try {
    switch ($cmd) {
        case 'status':
            la_out('حالت ورود اضطراری: ' . LocalAdmin::mode());
            la_out('IPهای مجاز: ' . (LocalAdmin::allowedIps() ? implode(', ', LocalAdmin::allowedIps()) : '(هر IP)'));
            la_out('عمر سشن اضطراری: ' . (LocalAdmin::sessionSeconds() / 60) . ' دقیقه');
            if (LocalAdmin::mode() === 'outage') {
                la_out('نشانهٔ قطعی مودل: ' . (LocalAdmin::recentlyDown() ? 'هست (ورود اضطراری مجاز)' : 'نیست'));
            }
            $rows = LocalAdmin::all();
            la_out('حساب‌ها: ' . count($rows));
            foreach ($rows as $r) {
                $flags = [];
                if (!(int)$r['enabled']) { $flags[] = 'غیرفعال'; }
                if ((int)$r['locked_until'] > time()) { $flags[] = 'قفل تا ' . la_time((int)$r['locked_until']); }
                if ((string)($r['role'] ?? '') !== 'admin') { $flags[] = 'دیگر مدیر نیست'; }
                if ((int)($r['suspend'] ?? 0) === 1) { $flags[] = 'معلق'; }
                la_out(sprintf('  #%d %s → user_id=%d %s | آخرین ورود: %s %s | رمز: %s%s',
                    $r['id'], $r['username'], $r['user_id'], (string)($r['fullname'] ?? ''),
                    la_time($r['last_login_at'] !== null ? (int)$r['last_login_at'] : null), (string)($r['last_login_ip'] ?? ''),
                    la_time((int)$r['password_changed_at']), $flags ? ' [' . implode('، ', $flags) . ']' : ''));
            }
            if (LocalAdmin::mode() !== 'off' && !$rows) {
                la_out('هشدار: حالت روشن است ولی هیچ حساب اضطراری ساخته نشده.');
            }
            exit(0);

        case 'admins':
            $rows = DB::getAll("SELECT u.id, u.mdl_id, u.suspend, p.username, p.fullname FROM {$CFG->userstable} u
                                LEFT JOIN " . Migrator::ident((string)$CFG->userprofilestable) . " p ON p.user_id = u.id
                                WHERE u.role = 'admin' ORDER BY u.id");
            foreach ($rows as $r) {
                la_out(sprintf('user_id=%d mdl_id=%d %s %s%s', $r['id'], $r['mdl_id'], (string)($r['username'] ?? ''), (string)($r['fullname'] ?? ''), (int)$r['suspend'] ? ' [معلق]' : ''));
            }
            if (!$rows) { la_out('هیچ مدیری پیدا نشد.'); }
            exit(0);

        case 'create':
            $username = (string)($pos[0] ?? '');
            $userId = (int)($opts['user-id'] ?? 0);
            if ($username === '' || $userId <= 0) {
                la_fail('استفاده: create <username> --user-id=N   (فهرست مدیرها: admins)');
            }
            [$ok, $msg] = LocalAdmin::create($userId, $username, la_confirmed_password());
            if (!$ok) { la_fail($msg); }
            la_out($msg);
            if (LocalAdmin::mode() === 'off') {
                la_out('یادآوری: ورود اضطراری هنوز خاموش است. برای روشن‌کردن: php tools/local-admin.php mode outage');
            }
            exit(0);

        case 'password':
            if (($pos[0] ?? '') === '') { la_fail('استفاده: password <username>'); }
            [$ok, $msg] = LocalAdmin::setPassword((string)$pos[0], la_confirmed_password());
            if (!$ok) { la_fail($msg); }
            la_out($msg);
            exit(0);

        case 'enable':
        case 'disable':
            if (($pos[0] ?? '') === '') { la_fail("استفاده: {$cmd} <username>"); }
            [$ok, $msg] = LocalAdmin::setEnabled((string)$pos[0], $cmd === 'enable');
            if (!$ok) { la_fail($msg); }
            la_out($msg);
            exit(0);

        case 'unlock':
            if (($pos[0] ?? '') === '') { la_fail('استفاده: unlock <username>'); }
            [$ok, $msg] = LocalAdmin::unlock((string)$pos[0]);
            if (!$ok) { la_fail($msg); }
            la_out($msg);
            exit(0);

        case 'remove':
            if (($pos[0] ?? '') === '') { la_fail('استفاده: remove <username>'); }
            [$ok, $msg] = LocalAdmin::remove((string)$pos[0]);
            if (!$ok) { la_fail($msg); }
            la_out($msg);
            exit(0);

        case 'mode':
            if (($pos[0] ?? '') === '') { la_fail('استفاده: mode off|outage|always'); }
            [$ok, $msg] = LocalAdmin::setMode((string)$pos[0]);
            if (!$ok) { la_fail($msg); }
            la_out('حالت ورود اضطراری: ' . $msg);
            if ($msg === 'always') {
                la_out('هشدار: «always» مسیر ورود اضطراری را همیشه باز می‌گذارد؛ بهتر است IPهای مجاز را هم تنظیم کنید (ips) یا از «outage» استفاده کنید.');
            }
            exit(0);

        case 'ips':
            [$ok, $msg] = LocalAdmin::setAllowedIps((string)($pos[0] ?? ''));
            if (!$ok) { la_fail($msg); }
            la_out('IPهای مجاز: ' . ($msg === '' ? '(هر IP)' : $msg));
            exit(0);

        default:
            la_out('دستورها: status | admins | create | password | enable | disable | unlock | remove | mode | ips');
            la_out('راهنمای کامل: بالای فایل tools/local-admin.php');
            exit($cmd === '' ? 0 : 1);
    }
} catch (Throwable $e) {
    Logger::exception($e, 'local-admin');
    la_fail('خطا: ' . Logger::redact($e->getMessage()), 2);
}
