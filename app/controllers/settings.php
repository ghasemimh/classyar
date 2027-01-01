<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/view.php';
require_once __DIR__ . '/../services/updater.php';
require_once __DIR__ . '/../services/health.php';
require_once __DIR__ . '/../services/sms.php';
require_once __DIR__ . '/../services/theme.php';
require_once __DIR__ . '/brand.php';
require_once __DIR__ . '/fonts.php';

/**
 * تنظیمات سامانه — تب‌ها: عمومی | آموزشی | اتصال‌ها | آپدیت | سلامت سامانه
 *
 * قاعده: چیزی که مدیر باید بتواند عوض کند اینجاست (جدول settings)؛ اسرار و مقدارهای مخصوص هر نصب
 * (دیتابیس، توکن مودل، کلیدهای LTI) در app/config.php می‌مانند و اینجا فقط وضعیت‌شان دیده می‌شود.
 */
class Settings {
    private const TABS = [
        'general'     => 'عمومی',
        'academic'    => 'آموزشی',
        'auth'        => 'ورود',
        'appearance'  => 'ظاهر',
        'moodle'      => 'مودل و LTI',
        'finance'     => 'مالی',
        'connections' => 'اتصال‌ها',
        'updates'     => 'آپدیت',
        'system'      => 'سلامت سامانه',
    ];

    public static function index($request) {
        global $CFG, $MSG;

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $tab = (string)($request['post']['tab'] ?? $request['get']['tab'] ?? 'general');
        if (!isset(self::TABS[$tab])) {
            $tab = 'general';
        }

        $view = ['errors' => [], 'old' => [], 'message' => null, 'messageType' => 'info'];

        if ($method === 'POST') {
            $view = array_merge($view, self::handlePost($request, $tab));
        } else {
            $view = array_merge($view, self::pullFormState($tab));
        }

        return self::render($tab, $view);
    }

    /* ------------------------------------------------------------------ */
    /*  اعمال درخواست‌های POST                                              */
    /* ------------------------------------------------------------------ */

    private static function handlePost(array $request, string $tab): array {
        $post = $request['post'] ?? [];
        $action = (string)($post['action'] ?? '');

        switch ($action) {
            case 'save_general':
            case 'save_academic':
            case 'save_finance':
            case 'save_moodle':
            case 'save_appearance':
                if ($action === 'save_appearance' && isset($post['theme_op'])) {   // دکمه‌های «ذخیره/به‌روزرسانی تم» همان فرم را می‌فرستند؛ فرم خودش ذخیره نمی‌شود
                    return self::themeFromForm($post);
                }
                $groups = ['save_appearance' => Setting::GROUP_APPEARANCE, 'save_general' => Setting::GROUP_GENERAL, 'save_academic' => Setting::GROUP_ACADEMIC, 'save_finance' => Setting::GROUP_FINANCE, 'save_moodle' => Setting::GROUP_MOODLE];
                return self::saveGroup($groups[$action], $post, $tab);

            case 'upload_brand':
                $notes = [];
                foreach (array_keys(Brand::KINDS) as $kind) {
                    if (!empty($_POST['remove'][$kind])) { Brand::remove($kind); $notes[] = 'حذف شد'; }
                    if (!empty($_FILES[$kind]) && ($_FILES[$kind]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $r = Brand::store($kind, $_FILES[$kind]);
                        if (!$r['ok']) { return ['message' => $r['msg'], 'messageType' => 'error']; }
                        $notes[] = 'آپلود شد';
                    }
                }
                Theme::flush();
                return ['message' => $notes ? 'برند ذخیره شد.' : 'فایلی انتخاب نشده بود.', 'messageType' => $notes ? 'success' : 'info'];

            case 'rename_theme':
                $r = Theme::updateTheme((string)($post['theme_id'] ?? ''), (string)($post['theme_name'] ?? ''), null);
                return ['message' => $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'default_theme':
                $r = Theme::setDefault((string)($post['theme_ref'] ?? ''));
                return ['message' => $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'delete_theme':
                $r = Theme::deleteTheme((string)($post['theme_id'] ?? ''));
                return ['message' => $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'upload_font':
                $r = Fonts::store((array)($_FILES['font'] ?? []), (string)($post['font_name'] ?? ''));
                return ['message' => $r['ok'] ? 'فونت «' . (Theme::customFonts()[$r['id']]['name'] ?? '') . '» افزوده شد؛ از کنترل «فونت» قابل انتخاب است.' : $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'delete_font':
                $r = Fonts::remove((string)($post['font_id'] ?? ''));
                return ['message' => $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'test_sms':
                $r = Sms::credit();
                return ['message' => $r['message'], 'messageType' => $r['ok'] ? 'success' : 'error'];

            case 'save_auth':
                return self::saveAuth($post);

            case 'test_password':
                $u = is_string($post['test_user'] ?? null) ? strtolower(trim($post['test_user'])) : '';
                $p = is_string($post['test_pass'] ?? null) ? $post['test_pass'] : '';
                if ($u === '' || $p === '') {
                    return ['message' => 'نام کاربری و رمز را برای تست وارد کن.', 'messageType' => 'error'];
                }
                global $MDL;
                $c = Moodle::passwordCheck((string)$MDL->wwwroot, $u, $p, (string)($MDL->login_service ?? 'moodle_mobile_app'), $MDL, Auth::loginTimeout());
                return ['message' => $c['message'] . ($c['ok'] ? ' (ورود با رمز برای این کاربر کار می‌کند.)' : ''), 'messageType' => $c['ok'] ? 'success' : 'error'];

            case 'test_moodle':
                $c = Moodle::checkConnection();
                return ['message' => $c['message'], 'messageType' => !$c['ok'] ? 'error' : ($c['missing'] ? 'warning' : 'success')];

            case 'test_network':
                return ['network' => Health::network()];

            case 'check_update':
                $r = Updater::check(true);
                return ['message' => $r['message'], 'messageType' => $r['ok'] ? ($r['has_update'] ? 'warning' : 'success') : 'error'];

            case 'install_update':
                $r = Updater::install(null, false, null, self::currentUserId());
                return self::flashAndRedirect($r['message'], $r['ok'] ? 'success' : 'error', 'updates');

            case 'maintenance_on':
                $ok = Maintenance::enable('روشن‌شده توسط مدیر', 3600, 'manual', self::currentUserId());
                return self::flashAndRedirect($ok ? 'حالت تعمیر تا یک ساعت روشن شد؛ فقط مدیر می‌تواند وارد شود.' : 'روشن‌کردن حالت تعمیر ممکن نشد (مجوز پوشهٔ data/tmp).', $ok ? 'success' : 'error', 'updates');

            case 'maintenance_off':
                Maintenance::disable();
                return self::flashAndRedirect('حالت تعمیر خاموش شد.', 'success', 'updates');

            case 'upload_update':
                return self::uploadUpdate();

            case 'rollback_update':
                $r = Updater::rollbackLast();
                return self::flashAndRedirect($r['message'], $r['ok'] ? 'success' : 'error', 'updates');

            case 'health_fix':
                [$ok, $msg] = Health::fix((string)($post['fix'] ?? ''));
                return self::flashAndRedirect($msg, $ok ? 'success' : 'error', 'system');
        }
        return ['message' => 'درخواست نامعتبر است.', 'messageType' => 'error'];
    }

    /**
     * «ذخیره به‌عنوان تم جدید» (create) و «جایگزینی تم موجود با مقدارهای فعلی» (update): مقدارهای کنترل‌های ظاهر را از همان فرم
     * می‌خواند (Theme فقط مقدارهای معتبر را نگه می‌دارد). خودِ تنظیمات سایت با این دکمه‌ها ذخیره نمی‌شود.
     * @return array{message:string,messageType:string}
     */
    private static function themeFromForm(array $post): array {
        $input = is_array($post['s'] ?? null) ? $post['s'] : [];
        $values = [];
        foreach (Theme::SITE_SETTINGS as $key => $setting) {
            $raw = $input[md5($setting)] ?? '';
            $values[$key] = is_scalar($raw) ? (string)$raw : '';
        }
        $op = (string)$post['theme_op'];
        if ($op === 'create') {
            $r = Theme::createTheme((string)($post['theme_name'] ?? ''), $values);
        } elseif ($op === 'update') {
            $r = Theme::updateTheme((string)($post['theme_update_id'] ?? ''), null, $values);
        } else {
            $r = ['ok' => false, 'msg' => 'عملیات نامعتبر است.'];
        }
        return ['message' => $r['msg'], 'messageType' => $r['ok'] ? 'success' : 'error'];
    }

    private static function saveGroup(string $group, array $post, string $tab): array {
        $input = is_array($post['s'] ?? null) ? $post['s'] : [];
        $clear = is_array($post['clear'] ?? null) ? $post['clear'] : [];
        [$clean, $errors, $old] = Setting::collectGroup($group, $input, $clear);
        foreach (self::unknownCategoryErrors($clean) as $name => $error) {
            $errors[$name] = $error;
            unset($clean[$name]);
        }
        // فیلدهای آموزشی مستقل‌اند: خطای یکی جلوی ذخیرهٔ بقیه را نمی‌گیرد. گروه‌های دیگر (اتصال و اسرار) همه‌یاهیچ می‌مانند.
        $partial = $group === Setting::GROUP_ACADEMIC;
        if (!$errors || $partial) {
            foreach ($clean as $name => $value) {
                Setting::write($name, $value);
            }
        }
        if (!$errors) {
            return self::flashAndRedirect('تنظیمات ذخیره شد.', 'success', $tab);
        }
        return self::redirectWithErrors($tab, $errors, $old, $partial && $clean
            ? 'فیلدهای بدون خطا ذخیره شدند؛ فیلدهای دارای خطا تغییر نکردند.'
            : 'چیزی ذخیره نشد؛ خطاهای پایین را اصلاح کن.');
    }

    /** @return array<string,string> نام تنظیم → خطا، برای شناسهٔ دسته‌ای که وجود ندارد یا حذف شده است. */
    private static function unknownCategoryErrors(array $clean): array {
        global $CFG;
        $errors = [];
        $known = null;
        foreach (['Necessary Categories', 'Language Categories', 'Sport Categories'] as $name) {
            if (($clean[$name] ?? '') === '') {
                continue;
            }
            $known ??= array_map('intval', array_column(DB::getAll("SELECT id FROM {$CFG->categoriestable} WHERE deleted = 0"), 'id'));
            $missing = array_diff(array_map('intval', explode(',', $clean[$name])), $known);
            if ($missing) {
                $errors[$name] = 'این شناسهٔ دسته وجود ندارد: ' . implode('، ', $missing);
            }
        }
        return $errors;
    }

    /** خطا هم POST ← Redirect ← GET است تا ?tab در آدرس بماند. */
    private static function redirectWithErrors(string $tab, array $errors, array $old, string $message): array {
        global $CFG;
        SessionLock::ensureReadable();
        if (!SessionLock::ensureWritable()) {
            return ['errors' => $errors, 'old' => $old, 'message' => $message, 'messageType' => 'error'];
        }
        $_SESSION['_settings_form'] = ['tab' => $tab, 'errors' => $errors, 'old' => $old, 'message' => $message, 'messageType' => 'error'];
        header('Location: ' . $CFG->wwwroot . '/settings?tab=' . rawurlencode($tab));
        exit();
    }

    private static function pullFormState(string $tab): array {
        SessionLock::ensureReadable();
        $state = $_SESSION['_settings_form'] ?? null;
        if (!is_array($state) || ($state['tab'] ?? '') !== $tab) {
            return [];
        }
        SessionLock::ensureWritable();
        unset($_SESSION['_settings_form'], $state['tab']);
        return $state;
    }

    private static function saveAuth(array $post): array {
        $picked = is_array($post['m'] ?? null) ? array_filter($post['m'], 'is_string') : [];
        [$ok, $value] = Setting::validate('Auth Methods', implode(',', $picked));
        if (!$ok) {
            return self::flashAndRedirect($value, 'error', 'auth');
        }
        if (isset($post['login_timeout'])) {
            [$okT, $timeout] = Setting::validate('Login Timeout', is_string($post['login_timeout']) ? $post['login_timeout'] : '');
            if (!$okT) {
                return self::flashAndRedirect($timeout, 'error', 'auth');
            }
            Setting::write('Login Timeout', $timeout);
        }
        Setting::write('Auth Methods', $value);
        return self::flashAndRedirect('روش‌های ورود ذخیره شد.', 'success', 'auth');
    }

    private static function uploadUpdate(): array {
        $f = $_FILES['package'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
            $code = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
            $hint = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? ' (حجم فایل بیشتر از upload_max_filesize سرور است: ' . ini_get('upload_max_filesize') . ')' : '';
            return ['message' => 'فایل zip دریافت نشد' . $hint . '.', 'messageType' => 'error'];
        }
        if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') {
            return ['message' => 'فقط فایل zip پذیرفته می‌شود.', 'messageType' => 'error'];
        }
        $sha = is_string($_POST['expected_sha256'] ?? null) ? trim($_POST['expected_sha256']) : '';
        $r = Updater::install((string)$f['tmp_name'], true, $sha, self::currentUserId());
        return self::flashAndRedirect($r['message'], $r['ok'] ? 'success' : 'error', 'updates');
    }

    private static function currentUserId(): ?int {
        $u = $_SESSION['USER'] ?? null;
        $id = is_object($u) ? ($u->id ?? null) : (is_array($u) ? ($u['id'] ?? null) : null);
        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }

    /** الگوی POST ← Redirect ← GET تا با رفرش دوباره ارسال نشود. */
    private static function flashAndRedirect(string $message, string $type, string $tab): array {
        global $CFG;
        Flash::set($message, $type);
        header('Location: ' . $CFG->wwwroot . '/settings?tab=' . rawurlencode($tab));
        exit();
    }

    /* ------------------------------------------------------------------ */
    /*  نمایش                                                              */
    /* ------------------------------------------------------------------ */

    private static function render(string $tab, array $view) {
        global $CFG, $MDL, $LTI;

        $subtitle = 'تنظیمات';
        $tabs = self::TABS;
        $canManage = Auth::can('settings.manage');
        $errors = $view['errors'];
        $old = $view['old'];
        $message = $view['message'];
        $messageType = $view['messageType'];
        $network = $view['network'] ?? null;
        $data = [];

        $setup = $canManage ? Setting::setupStatus() : [];

        switch ($tab) {
            case 'appearance':
                $data = [];
                break;

            case 'general':
            case 'academic':
            case 'moodle':
            case 'finance':
                $group = ['general' => Setting::GROUP_GENERAL, 'academic' => Setting::GROUP_ACADEMIC, 'moodle' => Setting::GROUP_MOODLE, 'finance' => Setting::GROUP_FINANCE][$tab];
                $fields = [];
                foreach (Setting::namesInGroup($group) as $name) {
                    $def = Setting::definitions()[$name];
                    if (!empty($def['hidden'])) {
                        continue;
                    }
                    $isSecret = ($def['type'] ?? '') === 'secret';
                    $fields[] = $def + [
                        'name' => $name, 'key' => md5($name),
                        'value' => $isSecret ? '' : ($old[$name] ?? Setting::formValue($name)),   // اسرار هرگز دوباره نمایش داده نمی‌شوند
                        'isSet' => $isSecret && trim((string)Setting::get($name)) !== '',
                        'error' => $errors[$name] ?? null,
                    ];
                }
                $data = ['fields' => $fields, 'action' => 'save_' . $tab, 'smsReady' => Sms::configured()];
                break;

            case 'auth':
                $ltiReady = trim((string)($LTI->client_id ?? '')) !== '' && trim((string)($LTI->deployment_id ?? '')) !== '';
                $data = [
                    'methods' => Auth::methods(),
                    'forced' => isset($CFG->authmethods_force) && (string)$CFG->authmethods_force !== '',
                    'ltiReady' => $ltiReady,
                    'tokenSet' => trim((string)($MDL->token ?? '')) !== '',
                    'service' => (string)($MDL->login_service ?? 'moodle_mobile_app'),
                    'loginTimeout' => Auth::loginTimeout(),
                    'loginTimeoutHelp' => (string)(Setting::definitions()['Login Timeout']['help'] ?? ''),
                    'https' => LtiService::isHttps(),
                    'loginUrl' => $CFG->wwwroot . '/login',
                ];
                break;

            case 'connections':
                $token = (string)($MDL->token ?? '');
                $keyFile = __DIR__ . '/../../lti-public-key.pem';
                $data = [
                    'moodleUrl' => (string)($MDL->wwwroot ?? ''),
                    'tokenMasked' => $token === '' ? '— تنظیم نشده —' : str_repeat('•', 8) . substr($token, -4),
                    'sslVerify' => ($MDL->verify_ssl ?? true) !== false,
                    'clientId' => (string)($LTI->client_id ?? ''),
                    'deploymentId' => (string)($LTI->deployment_id ?? ''),
                    'toolUrl' => $CFG->wwwroot . '/',
                    'loginUrl' => (string)$LTI->login_url,
                    'launchUrl' => (string)$LTI->launch_url,
                    'publicKey' => is_file($keyFile) ? trim((string)file_get_contents($keyFile)) : '',
                    'autocreate' => !empty($LTI->autocreate_students),
                ];
                break;

            case 'updates':
                $check = Updater::check(false);
                $localVersion = $check['local'];
                $remoteVersion = $check['remote'];
                $hasUpdate = !empty($check['has_update']);
                $pre = Updater::preflight(true);
                $data = [
                    'check' => $check, 'localVersion' => $localVersion, 'remoteVersion' => $remoteVersion, 'hasUpdate' => $hasUpdate,
                    'preflight' => $pre, 'backup' => Updater::lastBackup(),
                    'repo' => implode(' @ ', Updater::repo()),
                    'uploadMax' => (string)ini_get('upload_max_filesize'),
                    'updateLog' => self::tailFile(rtrim((string)$CFG->logpath, '/\\') . '/update.log', 8),
                    'release' => $check['release'] ?? null, 'source' => (string)($check['source'] ?? 'none'),
                    'maintenance' => Maintenance::status(), 'probation' => Updater::probation(), 'autoRollback' => Updater::autoRollbackNotice(),
                    'changelogPending' => $hasUpdate ? Updater::remoteChangelog($check) : [],
                    'changelogCurrent' => Updater::localChangelog(1),
                ];
                break;

            case 'system':
                $data = [
                    'health' => Health::quick(),
                    'logTail' => Health::logTail(15),
                    'info' => [
                        'نسخه‌ی کلاسیار' => Updater::getLocalVersion()['version'],
                        'PHP' => PHP_VERSION . ' (' . PHP_SAPI . ')',
                        'وب‌سرور' => (string)($_SERVER['SERVER_SOFTWARE'] ?? '-'),
                        'آدرس سایت' => (string)$CFG->wwwroot,
                        'منطقه‌ی زمانی' => date_default_timezone_get(),
                        'حداکثر آپلود' => (string)ini_get('upload_max_filesize'),
                    ],
                ];
                break;
        }

        return View::render('settings/index', get_defined_vars());
    }

    private static function tailFile(string $file, int $lines): array {
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        $all = array_values(array_filter(array_map('rtrim', (array)file($file)), fn($l) => $l !== ''));
        return array_slice($all, -$lines);
    }
}
