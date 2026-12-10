<?php
require __DIR__ . '/bootstrap.php';
require_once $ROOT . '/app/installer/installer.php';

T::section('تنظیمات در دیتابیس: انواع و اعتبارسنجی');
T::run('تعریف‌ها سالم‌اند', function () {
    $bad = [];
    foreach (Setting::definitions() as $name => $def) {
        if (empty($def['label']) || empty($def['type']) || !array_key_exists('default', $def) || !isset($def['group'])) { $bad[] = $name; }
        if (isset($def['obj']) && !in_array($def['obj'], ['CFG', 'MDL', 'LTI'], true)) { $bad[] = $name . ':obj'; }
        if (($def['type'] ?? '') === 'secret' && (string)$def['default'] !== '') { $bad[] = $name . ':secret-default'; }
    }
    T::eq([], $bad, 'همهٔ تعریف‌ها برچسب/نوع/پیش‌فرض دارند و هیچ راز پیش‌فرضی نیست');
    $groups = array_keys(Setting::groupLabels());
    T::ok(in_array(Setting::GROUP_MOODLE, $groups, true), 'گروه «مودل و LTI» ثبت شده');
});
T::run('انواع bool/url/secret', function () {
    T::eq([true, '1'], Setting::validate('Debug Mode', 'on'), 'bool: on → 1');
    T::eq([true, '0'], Setting::validate('Debug Mode', ''), 'bool: خالی → 0');
    T::eq([true, 'https://m.test'], Setting::validate('Moodle URL', ' https://m.test/ '), 'url: فاصله و / آخر حذف می‌شود');
    T::eq([true, ''], Setting::validate('Moodle URL', ''), 'url: خالی مجاز است');
    foreach (['ftp://x.test', 'javascript:alert(1)', 'not a url', '//x.test'] as $u) {
        T::eq(false, Setting::validate('Moodle URL', $u)[0], "url نامعتبر رد می‌شود: {$u}");
    }
    T::eq(false, Setting::validate('Moodle Token', 'has space')[0], 'secret با فاصله رد می‌شود');
    T::eq(false, Setting::validate('Moodle Token', str_repeat('a', 201))[0], 'secret بلندتر از سقف رد می‌شود');
    T::eq([true, 'abc123'], Setting::validate('Moodle Token', ' abc123 '), 'secret معتبر');
});
T::run('collectGroup: اسرار', function () {
    $tok = Setting::formKey('Moodle Token');
    $url = Setting::formKey('Moodle URL');
    [$clean, $err, $old] = Setting::collectGroup(Setting::GROUP_MOODLE, [$url => 'https://m.test', $tok => ''], []);
    T::ok(!array_key_exists('Moodle Token', $clean), 'راز خالی = بدون تغییر (نوشته نمی‌شود)');
    T::eq('https://m.test', $clean['Moodle URL'] ?? null, 'بقیهٔ فیلدها نوشته می‌شود');
    [$clean] = Setting::collectGroup(Setting::GROUP_MOODLE, [$tok => ''], [$tok => '1']);
    T::eq('', $clean['Moodle Token'] ?? null, 'تیک «پاک‌کردن» راز را خالی می‌کند');
    [$clean, $err, $old] = Setting::collectGroup(Setting::GROUP_MOODLE, [$tok => 'NEWSECRET', $url => 'bad url'], []);
    T::eq('NEWSECRET', $clean['Moodle Token'] ?? null, 'راز تازه ذخیره می‌شود');
    T::ok(isset($err['Moodle URL']), 'خطای آدرس به تفکیک نام برمی‌گردد');
    T::eq('', $old['Moodle Token'], 'مقدار راز هرگز در «old» (بازنمایش فرم) نیست');
});

T::section('تشخیص آدرس سایت');
T::run('classyar_detect_wwwroot', function () {
    $keep = $_SERVER;
    $_SERVER = ['HTTP_HOST' => 'school.test', 'SCRIPT_NAME' => '/classyar/index.php'];
    T::eq('http://school.test/classyar', classyar_detect_wwwroot(), 'http و زیرپوشه');
    $_SERVER['HTTPS'] = 'on';
    T::eq('https://school.test/classyar', classyar_detect_wwwroot(), 'HTTPS');
    unset($_SERVER['HTTPS']);
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
    T::eq('https://school.test/classyar', classyar_detect_wwwroot(), 'پشت پراکسی');
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    T::eq('https://school.test', classyar_detect_wwwroot(), 'ریشهٔ دامنه');
    $_SERVER['HTTP_HOST'] = 'evil.test/<script>';
    T::eq('', classyar_detect_wwwroot(), 'هاست مشکوک رد می‌شود');
    $_SERVER = [];
    T::eq('', classyar_detect_wwwroot(), 'بدون درخواست (CLI): خالی');
    $_SERVER = $keep;
});

T::section('config.php فقط دیتابیس');
T::run('Installer::renderConfig', function () use ($ROOT) {
    $txt = Installer::renderConfig(['dbhost' => 'db.test', 'dbport' => 3307, 'dbname' => 'cy', 'dbuser' => 'u', 'dbpass' => "p'ss\\\"x", 'wwwroot' => 'https://x.test', 'mdl_url' => 'https://m.test', 'mdl_token' => 'TOKENVALUE', 'lti_client' => 'CID', 'lti_deployment' => '1', 'mdl_ssl' => 1]);
    T::ok(!preg_match('/\$MDL|\$LTI|wwwroot|TOKENVALUE|CID|m\.test|x\.test/', $txt), 'هیچ مقدار مودل/LTI/آدرس/توکنی در config.php نیست');
    $f = sys_get_temp_dir() . '/cy_cfg_' . getmypid() . '.php';
    file_put_contents($f, $txt);
    $lint = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f) . ' 2>&1');
    T::ok(str_contains($lint, 'No syntax errors'), 'فایل ساخته‌شده PHP معتبر است');
    $keys = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('define("CLASSYAR_APP",1); include "' . $f . '"; echo implode(",", array_keys(get_object_vars($CFG))), "|", $CFG->dbpass;') . ' 2>&1');
    @unlink($f);
    T::eq("dbhost,dbport,dbname,dbuser,dbpass|p'ss\\\"x", $keys, 'فقط پنج کلید دیتابیس؛ رمز با نویسه‌های خاص سالم برمی‌گردد');
    $sample = (string)file_get_contents($ROOT . '/app/config.sample.php');
    T::ok(!preg_match('/\$MDL|\$LTI|wwwroot|sms_/', $sample), 'config.sample.php فقط دیتابیس دارد');
    $idx = (string)file_get_contents($ROOT . '/index.php');
    T::ok(strpos($idx, 'CLASSYAR_LEGACY') !== false && strpos($idx, 'CLASSYAR_LEGACY') < strpos($idx, 'defaults.php'), 'index.php عکس config.php را پیش از defaults می‌گیرد');
});

if (!TDB::available()) {
    T::skip('بخش دیتابیسی', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}

T::section('انتقال خودکار از config.php قدیمی (مهاجرت ۰۰۴)');
$GLOBALS['CLASSYAR_LEGACY'] = [
    'CFG' => ['wwwroot' => 'https://x.test/cy', 'debug' => true, 'sitetitle' => 'مدرسهٔ تست', 'sms_api_key' => 'SMSKEY', 'sms_line' => 3000111, 'dbpass' => 'MUSTNOTLEAK'],
    'MDL' => ['wwwroot' => 'https://m.test', 'token' => 'TOK123', 'verify_ssl' => false, 'teacherRoleId' => 4],
    'LTI' => ['client_id' => 'CID', 'deployment_id' => '7', 'autocreate_students' => false],
];
TDB::fresh();
T::run('مقدارهای صریح قدیمی به DB رفتند', function () {
    T::eq('https://x.test/cy', Setting::get('Site URL'), 'آدرس سایت');
    T::eq('1', Setting::get('Debug Mode'), 'debug');
    T::eq('مدرسهٔ تست', Setting::get('Site Title'), 'عنوان سایت (کلید قدیمیِ قبلی هم سالم)');
    T::eq('https://m.test', Setting::get('Moodle URL'), 'آدرس مودل');
    T::eq('TOK123', Setting::get('Moodle Token'), 'توکن مودل');
    T::eq('0', Setting::get('Moodle Verify SSL'), 'SSL خاموش');
    T::eq('4', Setting::get('Moodle Teacher Role Id'), 'نقش معلم');
    T::eq('CID', Setting::get('LTI Client Id'), 'client_id');
    T::eq('0', Setting::get('LTI Auto Create Students'), 'autocreate');
    T::eq('SMSKEY', Setting::get('SMS Api Key'), 'کلید پیامک');
    T::eq('3000111', Setting::get('SMS Line'), 'خط پیامک');
});
T::run('پیش‌فرض‌ها به‌عنوان انتخاب کاربر ذخیره نمی‌شوند', function () {
    T::eq('5', Setting::get('Moodle Student Role Id'), 'نقش دانش‌آموز: پیش‌فرض (در config نبود)');
    T::eq('', Setting::get('LTI Issuer'), 'issuer خالی می‌ماند تا از آدرس مودل مشتق شود');
    T::eq('', Setting::get('LTI Auth URL'), 'auth_url خالی (مشتق)');
    T::eq('moodle_mobile_app', Setting::get('Moodle Login Service'), 'سرویس ورود پیش‌فرض');
});
T::run('رمز دیتابیس هرگز به تنظیمات نمی‌رود', function () {
    $n = (int)DB::getRow("SELECT COUNT(*) c FROM settings WHERE `value` LIKE '%MUSTNOTLEAK%'")['c'];
    T::eq(0, $n, 'dbpass در جدول settings نیست');
});
T::run('بدون عکس config مهاجرت اجرا نمی‌شود (بعداً دوباره تلاش می‌کند)', function () use ($ROOT) {
    $keep = $GLOBALS['CLASSYAR_LEGACY'];
    unset($GLOBALS['CLASSYAR_LEGACY']);
    $threw = false;
    try { (require $ROOT . '/app/migrations/004_config_to_db.php')(); } catch (RuntimeException $e) { $threw = true; }
    $GLOBALS['CLASSYAR_LEGACY'] = $keep;
    T::eq(true, $threw, 'استثنا می‌دهد و چیزی را با پیش‌فرض بازنویسی نمی‌کند');
    T::eq('TOK123', Setting::get('Moodle Token'), 'مقدار منتقل‌شده سالم ماند');
});

T::section('اعمال تنظیمات DB روی $CFG / $MDL / $LTI');
T::run('applyToConfig', function () {
    global $CFG, $MDL, $LTI;
    $MDL = new stdClass(); $LTI = new stdClass();   // $CFG دست‌نخورده می‌ماند (نام جدول‌ها را دارد)
    $CFG->wwwroot = 'http://detected.test'; $CFG->debug = false;
    $MDL->wwwroot = ''; $MDL->token = '';
    Setting::flushCache();
    Setting::applyToConfig();
    T::eq('https://x.test/cy', $CFG->wwwroot, 'آدرس سایت از DB');
    T::eq('https://x.test/cy/app/views/assets', $CFG->assets, 'assets از آدرس جدید ساخته شد');
    T::eq('/classyar', $CFG->routerbasepath, 'مسیر پایهٔ روتر از آدرس سایتِ ذخیره‌شده تغییر نمی‌کند (جلوی قفل‌شدن پنل)');
    T::eq(true, $CFG->debug, 'debug از DB');
    T::eq('https://m.test', $MDL->wwwroot, 'آدرس مودل');
    T::eq('TOK123', $MDL->token, 'توکن');
    T::eq(false, $MDL->verify_ssl, 'verify_ssl بولی');
    T::eq(4, $MDL->teacherRoleId, 'نقش معلم عددی');
    T::eq('CID', $LTI->client_id, 'client_id');
    T::eq(false, $LTI->autocreate_students, 'autocreate بولی');
    T::eq('SMSKEY', $CFG->sms_api_key, 'کلید پیامک');
    T::eq(3000111, $CFG->sms_line, 'خط پیامک عددی');
    T::eq('https://m.test', $LTI->issuer, 'issuer از آدرس مودل مشتق شد');
    T::eq('https://m.test/mod/lti/auth.php', $LTI->auth_url, 'auth_url مشتق');
    T::eq('https://m.test/mod/lti/certs.php', $LTI->jwks_url, 'jwks_url مشتق');
    T::eq('https://x.test/cy/lti/login', $LTI->login_url, 'login_url از آدرس سایت');
    T::eq('https://x.test/cy/lti/launch', $LTI->launch_url, 'launch_url');
    Setting::write('LTI Issuer', 'https://issuer.test'); Setting::flushCache();
    Setting::applyToConfig();
    T::eq('https://issuer.test', $LTI->issuer, 'مقدار دستی issuer بر مشتق برتری دارد');
    T::eq('https://m.test/mod/lti/auth.php', $LTI->auth_url, 'بقیه مشتق می‌ماند');
});
T::run('debug روشن در config.php (اضطراری) با DB خاموش هم روشن می‌ماند', function () {
    global $CFG;
    Setting::write('Debug Mode', '0'); Setting::flushCache();
    $CFG->debug = true;
    Setting::applyToConfig();
    T::eq(true, $CFG->debug, 'اضطراری برنده است');
    $CFG->debug = false;
    Setting::applyToConfig();
    T::eq(false, $CFG->debug, 'هر دو خاموش = خاموش');
});

T::section('آدرس سایتِ اشتباه نباید پنل را قفل کند');
T::run('Site URL', function () {
    $keep = $_SERVER;
    $_SERVER['HTTP_HOST'] = 'school.test:8080';
    T::eq(true, Setting::validate('Site URL', 'https://school.test/classyar')[0], 'همان دامنه (با پورت متفاوت) مجاز است');
    T::eq(false, Setting::validate('Site URL', 'https://other.test/classyar')[0], 'دامنهٔ دیگر رد می‌شود');
    T::eq(false, Setting::validate('Site URL', 'https://school.test.evil.com')[0], 'دامنهٔ شبیه‌سازی‌شده رد می‌شود');
    $_SERVER = $keep;
    T::eq(true, Setting::validate('Site URL', 'https://anything.test')[0], 'بدون درخواست وب (CLI/نصب‌کننده) بررسی دامنه نیست');
});

T::section('چک‌لیست راه‌اندازی');
T::run('setupStatus', function () {
    foreach (['Moodle URL', 'Moodle Token', 'LTI Client Id', 'LTI Deployment Id', 'SMS Api Key'] as $n) { Setting::write($n, ''); }
    Setting::flushCache();
    $m = Setting::setupStatus();
    T::eq(5, count($m), 'همه ناقص‌اند');
    T::eq(4, count(array_filter($m, fn($x) => $x['required'])), 'چهار مورد ضروری و یک اختیاری');
    foreach (['Moodle URL' => 'https://m.test', 'Moodle Token' => 'T', 'LTI Client Id' => 'c', 'LTI Deployment Id' => '1'] as $n => $v) { Setting::write($n, $v); }
    Setting::flushCache();
    T::eq(['SMS Api Key' => false], array_column(array_map(fn($x) => ['l' => 'SMS Api Key', 'r' => $x['required']], Setting::setupStatus()), 'r', 'l'), 'فقط پیامک (اختیاری) می‌ماند');
});

T::section('صفحهٔ تنظیمات: اسرار هرگز نمایش داده نمی‌شوند');
$run = function (string $method, string $path, array $post = []) {
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', $method, $path, 'admin', json_encode($post)];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
};
TDB::fresh();
TDB::seedBasics();
DB::insert('users', ['mdl_id' => 700001, 'role' => 'admin']);
Setting::write('Moodle Token', 'SECRET-TOKEN-XYZ-98765');
Setting::write('SMS Api Key', 'SECRET-SMS-KEY-55555');
Setting::flushCache();
T::run('نمایش', function () use ($run) {
    foreach (['moodle', 'finance', 'connections'] as $tab) {
        $out = $run('GET', 'settings?tab=' . $tab);
        T::ok(!str_contains($out, 'SECRET-TOKEN-XYZ-98765') && !str_contains($out, 'SECRET-SMS-KEY-55555'), "تب {$tab}: مقدار کامل راز در HTML نیست");
        T::ok(!preg_match('/Warning|Notice|Deprecated|UNCAUGHT/', $out), "تب {$tab}: بدون هشدار");
    }
    $out = $run('GET', 'settings?tab=moodle');
    T::ok(str_contains($out, 'ذخیره شده') && str_contains($out, 'type="password"'), 'فیلد راز به‌صورت password با نشانگر «ذخیره شده»');
    T::ok(str_contains($out, 'پاک کردن مقدار ذخیره‌شده'), 'گزینهٔ پاک‌کردن هست');
});
T::run('ذخیره', function () use ($run) {
    $k = fn($n) => Setting::formKey($n);
    // مثل مرورگر: همهٔ فیلدهای فرم فرستاده می‌شود (راز خالی، چک‌باکس فقط اگر روشن باشد)
    $full = function (array $over) {
        $f = [];
        foreach (Setting::namesInGroup(Setting::GROUP_MOODLE) as $n) {
            $type = Setting::definitions()[$n]['type'];
            if ($type === 'secret') { continue; }
            $v = Setting::formValue($n);
            if ($type === 'bool' && $v !== '1') { continue; }
            $f[Setting::formKey($n)] = $v;
        }
        return array_merge($f, $over);
    };
    $run('POST', 'settings', ['tab' => 'moodle', 'action' => 'save_moodle', 's' => $full([$k('Moodle URL') => 'https://new.test/', $k('Moodle Token') => '', $k('LTI Client Id') => 'NEWCID', $k('Moodle Student Role Id') => '6'])]);
    Setting::flushCache();
    T::eq('https://new.test', Setting::get('Moodle URL'), 'آدرس جدید (بدون / آخر) ذخیره شد');
    T::eq('SECRET-TOKEN-XYZ-98765', Setting::get('Moodle Token'), 'توکن خالی = بدون تغییر');
    T::eq('NEWCID', Setting::get('LTI Client Id'), 'client_id');
    T::eq('6', Setting::get('Moodle Student Role Id'), 'عدد');
    T::eq('0', Setting::get('LTI Auto Create Students'), 'چک‌باکس نزده = خاموش');
    $run('POST', 'settings', ['tab' => 'moodle', 'action' => 'save_moodle', 's' => $full([$k('Moodle URL') => 'not a url'])]);
    Setting::flushCache();
    T::eq('https://new.test', Setting::get('Moodle URL'), 'آدرس نامعتبر ذخیره نشد');
    $run('POST', 'settings', ['tab' => 'moodle', 'action' => 'save_moodle', 's' => $full([$k('Moodle URL') => 'https://new.test']), 'clear' => [$k('Moodle Token') => '1']]);
    Setting::flushCache();
    T::eq('', Setting::get('Moodle Token'), 'تیک «پاک‌کردن» توکن را پاک کرد');
});
T::run('فقط مدیر می‌تواند ذخیره کند', function () {
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/worker_route.php', 'POST', 'settings', 'student', json_encode(['tab' => 'moodle', 'action' => 'save_moodle', 's' => [Setting::formKey('Moodle URL') => 'https://hacker.test']])];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    Setting::flushCache();
    T::ok(Setting::get('Moodle URL') !== 'https://hacker.test', 'دانش‌آموز نمی‌تواند آدرس مودل را عوض کند');
});
exit(T::finish());
