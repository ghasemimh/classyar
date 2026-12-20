<?php
/**
 * کارگر تست دودی مسیرها: php worker_route.php METHOD PATH ROLE 'POST_JSON'
 * یک درخواست را بدون وب‌سرور از روتر واقعی رد می‌کند. کل خروجی (و هشدارهای PHP) چاپ می‌شود.
 */
putenv('CLASSYAR_UPDATER_ROOT=' . sys_get_temp_dir() . '/cy_no_such_root_' . getmypid());   // هیچ آپدیتی نباید پروژهٔ واقعی را عوض کند
require __DIR__ . '/bootstrap_app.php';   // دقیقاً بارگذاری index.php واقعی

[$self, $method, $path, $role, $postJson] = $argv + [null, 'GET', '', 'admin', '{}'];
$CFG->routerbasepath = '/classyar';
$CFG->sessionpath = sys_get_temp_dir() . '/cy_sess_' . getmypid();
$CFG->sessionname = 'cytest';
$CFG->debug = true;

// قطع‌بودن مودل رفتار عادی و کنترل‌شده است (در برنامهٔ واقعی صفحهٔ ۵۰۳ تمیز نشان داده می‌شود)؛
// هر استثنای دیگرِ کنترل‌نشده باید در خروجی با برچسب UNCAUGHT دیده شود.
set_exception_handler(function (Throwable $e) {
    echo get_class($e) === 'MoodleUnavailableException'
        ? "HANDLED_MOODLE_DOWN\n"
        : 'UNCAUGHT[' . get_class($e) . ']: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
});
ob_start();
Auth::startSession();

$map = ['admin' => 'admin', 'guide' => 'guide', 'teacher' => 'teacher', 'student' => 'student', 'guest' => ''];
if (($map[$role] ?? '') !== '') {
    $row = DB::getRow('SELECT * FROM users WHERE role = :r ORDER BY id LIMIT 1', [':r' => $map[$role]]);
    $u = new stdClass();
    $u->id = (int)$row['id'];
    $u->mdl_id = (int)$row['mdl_id'];
    $u->role = (string)$row['role'];
    $u->fullname = 'کاربر تست';
    $u->idnumber = '';
    $u->profileimage = '';
    $_SESSION['USER'] = $u;
}

Setting::applyToConfig();

$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = '/classyar/' . ltrim($path, '/');
$_SERVER['HTTP_HOST'] = 'localhost';
$_GET = [];
if (str_contains($path, '?')) {
    parse_str((string)substr($path, strpos($path, '?') + 1), $_GET);
}
$_POST = [];
if ($method === 'POST') {
    $_POST = json_decode($postJson, true) ?: [];
    if (!getenv('CY_NO_CSRF')) {
        $_POST[Csrf::fieldName()] = Csrf::token();
    }
}

// حالت‌های اختیاریِ تست قرارداد AJAX/CSRF (اگر تنظیم نشوند، رفتار قبلی دست‌نخورده است):
//   CY_AJAX=1|accept|xhr  → هدرهای Accept: application/json و/یا X-Requested-With، و چاپ کد وضعیت در انتها (HTTP_STATUS=)
//   CY_CSRF_MODE=bad_field|bad_header|header|field → توکن غلط در فیلد/هدر، توکن درست فقط در هدر/فقط در فیلد
$cyAjax = (string)getenv('CY_AJAX');
if ($cyAjax !== '') {
    if ($cyAjax === '1' || $cyAjax === 'accept') { $_SERVER['HTTP_ACCEPT'] = 'application/json'; }
    if ($cyAjax === '1' || $cyAjax === 'xhr') { $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest'; }
    register_shutdown_function(function () { echo "\nHTTP_STATUS=" . (int)http_response_code(); });
}
switch ((string)getenv('CY_CSRF_MODE')) {
    case 'bad_field':  $_POST[Csrf::fieldName()] = 'wrong-token'; break;
    case 'bad_header': $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong-token'; break;
    case 'header':     $_SERVER['HTTP_X_CSRF_TOKEN'] = Csrf::token(); break;
    case 'field':      $_POST[Csrf::fieldName()] = Csrf::token(); break;
}

Router::dispatch();
