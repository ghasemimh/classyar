<?php
/**
 * کارگر تست دودی مسیرها: php worker_route.php METHOD PATH ROLE 'POST_JSON'
 * یک درخواست را بدون وب‌سرور از روتر واقعی رد می‌کند. کل خروجی (و هشدارهای PHP) چاپ می‌شود.
 */
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/services/updater.php';
Updater::useRoot(sys_get_temp_dir() . '/cy_no_such_root_' . getmypid());   // هیچ آپدیتی نباید پروژهٔ واقعی را عوض کند

[$self, $method, $path, $role, $postJson] = $argv + [null, 'GET', '', 'admin', '{}'];
$CFG->routerbasepath = '/classyar';
$CFG->sessionpath = sys_get_temp_dir() . '/cy_sess_' . getmypid();
$CFG->sessionname = 'cytest';
$CFG->debug = true;

require_once $ROOT . '/app/services/moodleAPI.php';
// قطع‌بودن مودل رفتار عادی و کنترل‌شده است (در برنامهٔ واقعی صفحهٔ ۵۰۳ تمیز نشان داده می‌شود)؛
// هر استثنای دیگرِ کنترل‌نشده باید در خروجی با برچسب UNCAUGHT دیده شود.
set_exception_handler(function (Throwable $e) {
    echo $e instanceof MoodleUnavailableException
        ? "HANDLED_MOODLE_DOWN\n"
        : 'UNCAUGHT[' . get_class($e) . ']: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
});
ob_start();
require_once $ROOT . '/app/services/csrf.php';
require_once $ROOT . '/app/controllers/auth.php';
Auth::startSession();

$map = ['admin' => 'admin', 'teacher' => 'teacher', 'student' => 'student', 'guest' => ''];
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

require_once $ROOT . '/app/models/setting.php';
Setting::applyToConfig();

$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = '/classyar/' . ltrim($path, '/');
$_SERVER['HTTP_HOST'] = 'localhost';
$_GET = [];
$_POST = [];
if ($method === 'POST') {
    $_POST = json_decode($postJson, true) ?: [];
    $_POST[Csrf::fieldName()] = Csrf::token();
}

require_once $ROOT . '/app/core/router.php';
require_once $ROOT . '/app/core/routes.php';
Router::dispatch();
