<?php
require __DIR__ . '/bootstrap.php';

T::section('نصب‌کننده: نصب واقعی روی کپی پروژه');
if (!TDB::available()) { T::skip('نصب', 'دیتابیس تست در دسترس نیست'); exit(T::finish()); }

// کپی پروژه (بدون config.php و بدون داده‌ها) تا نصب‌کننده در ریشهٔ کپی بنویسد، نه در پروژهٔ واقعی
$copy = sys_get_temp_dir() . '/cy_inst_' . getmypid();
exec('rm -rf ' . escapeshellarg($copy) . ' && mkdir -p ' . escapeshellarg($copy . '/data/logs') . ' ' . escapeshellarg($copy . '/data/tmp') . ' && cp -r ' . escapeshellarg($ROOT . '/app') . ' ' . escapeshellarg($copy . '/app') . ' && rm -f ' . escapeshellarg($copy . '/app/config.php') . ' && cp ' . escapeshellarg($ROOT . '/index.php') . ' ' . escapeshellarg($copy . '/'));
@copy($ROOT . '/lti-public-key.pem', $copy . '/lti-public-key.pem');

// دیتابیس کاملاً خالی
$pdo = new PDO("mysql:host={$CFG->dbhost};dbname={$CFG->dbname};charset=utf8mb4", $CFG->dbuser, $CFG->dbpass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');

$script = <<<'PHP'
<?php
define('CLASSYAR_APP', true);
$_SERVER['HTTP_HOST'] = 'school.test'; $_SERVER['SCRIPT_NAME'] = '/c/index.php'; $_SERVER['REQUEST_URI'] = '/c/index.php';
$_POST = ['site_name' => 'مدرسهٔ نصب‌شده'];
require getenv('COPY') . '/app/installer/installer.php';
$s = [
    'wwwroot' => 'https://school.test/c',
    'dbhost' => getenv('DBH'), 'dbport' => 3306, 'dbname' => getenv('DBN'), 'dbuser' => getenv('DBU'), 'dbpass' => getenv('DBP'),
    'mdl_url' => 'https://lms.school.test', 'mdl_token' => 'INSTALL-TOKEN', 'mdl_ssl' => 1, 'mdl_skip' => false,
    'lti_client' => 'ICID', 'lti_deployment' => '3', 'admin_mdl_id' => 4242,
];
$m = new ReflectionMethod('Installer', 'handleInstall');
$m->setAccessible(true);
try { $r = $m->invokeArgs(null, [&$s]); echo json_encode(['ok' => true, 'step' => $r[0], 'msg' => $r[1]], JSON_UNESCAPED_UNICODE); }
catch (Throwable $e) { echo json_encode(['ok' => false, 'err' => get_class($e) . ': ' . $e->getMessage()], JSON_UNESCAPED_UNICODE); }
PHP;
file_put_contents($copy . '/run_install.php', $script);
$out = (string)shell_exec('COPY=' . escapeshellarg($copy) . ' DBH=' . escapeshellarg($CFG->dbhost) . ' DBN=' . escapeshellarg($CFG->dbname) . ' DBU=' . escapeshellarg($CFG->dbuser) . ' DBP=' . escapeshellarg($CFG->dbpass) . ' ' . escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($copy . '/run_install.php') . ' 2>&1');
$res = json_decode(substr($out, (int)strrpos($out, '{')), true) ?: [];

T::run('نصب بدون خطا', function () use ($res, $out) {
    T::ok(($res['ok'] ?? false) === true, 'handleInstall بدون استثنا اجرا شد' . (($res['ok'] ?? false) ? '' : ' → ' . ($res['err'] ?? substr($out, 0, 300))));
    T::ok(!preg_match('/Fatal|Warning|Notice|Deprecated/', $out), 'بدون هشدار و خطای PHP');
});
T::run('config.php ساخته شد و فقط دیتابیس دارد', function () use ($copy, $CFG) {
    $f = $copy . '/app/config.php';
    T::ok(is_file($f), 'app/config.php نوشته شد');
    $txt = (string)@file_get_contents($f);
    T::ok(str_contains($txt, "'" . $CFG->dbname . "'") && !preg_match('/\$MDL|\$LTI|wwwroot|INSTALL-TOKEN|ICID/', $txt), 'فقط اطلاعات دیتابیس (بدون مودل/توکن/آدرس)');
    T::eq([], glob($copy . '/app/config.php.tmp*') ?: [], 'فایل موقت باقی نماند');
    T::eq(true, is_readable($f), 'فایل برای وب‌سرور خواندنی است');
});
T::run('تنظیمات و ادمین در دیتابیس', function () use ($pdo, $CFG) {
    $get = fn($n) => $pdo->query('SELECT value FROM settings WHERE name = ' . $pdo->quote($n))->fetchColumn();
    T::eq('https://school.test/c', $get('Site URL'), 'آدرس سایت');
    T::eq('https://lms.school.test', $get('Moodle URL'), 'آدرس مودل');
    T::eq('INSTALL-TOKEN', $get('Moodle Token'), 'توکن مودل');
    T::eq('ICID', $get('LTI Client Id'), 'client_id');
    T::eq('3', $get('LTI Deployment Id'), 'deployment_id');
    T::eq('مدرسهٔ نصب‌شده', $get('Site Name'), 'نام مدرسه');
    T::eq('admin', $pdo->query('SELECT role FROM users WHERE mdl_id = 4242')->fetchColumn(), 'کاربر ادمین ساخته شد');
});
T::run('برنامهٔ نصب‌شده با همان config بالا می‌آید (بدون نصب‌کننده)', function () use ($copy) {
    $s = <<<'PHP'
<?php
$_SERVER = ['HTTP_HOST' => 'school.test', 'SCRIPT_NAME' => '/c/index.php', 'REQUEST_URI' => '/c/login', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1'];
chdir(getenv('COPY')); ob_start(); include getenv('COPY') . '/index.php'; $o = ob_get_clean();
echo 'LOGIN=', (int)str_contains($o, 'cy-plain-card'), ' INSTALLER=', (int)str_contains($o, 'نصب'), ' WARN=', preg_match_all('/Warning|Notice|Fatal/', $o);
PHP;
    file_put_contents($copy . '/boot.php', $s);
    $o = (string)shell_exec('COPY=' . escapeshellarg($copy) . ' ' . escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($copy . '/boot.php') . ' 2>&1');
    T::ok(str_contains($o, 'LOGIN=1') && str_contains($o, 'WARN=0'), 'صفحهٔ ورود بالا آمد بدون هشدار (' . trim(substr($o, -120)) . ')');
});
exec('rm -rf ' . escapeshellarg($copy));
exit(T::finish());
