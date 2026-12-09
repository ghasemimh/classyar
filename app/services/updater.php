<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * آپدیتر برنامه.
 *
 * منبع آپدیت (به ترتیب):
 *   1. فایل zip که مدیر دستی آپلود می‌کند (وقتی سرور به گیت‌هاب دسترسی ندارد)
 *   2. git (اگر پوشه‌ی .git و دستور git در دسترس باشد)
 *   3. دانلود zip شاخه‌ی main از گیت‌هاب
 *
 * ایمنی: قفل، پیش‌بررسی، اعتبارسنجی zip (مسیرهای خطرناک، حجم، ساختار)، پشتیبان از فایل‌هایی که
 * بازنویسی می‌شوند، نوشتن اتمیک هر فایل، و بازگشت خودکار اگر وسط کار خطا شد.
 * فایل‌های مخصوص هر نصب (config.php، پوشه‌ی data، …) هرگز لمس نمی‌شوند.
 */
class Updater {
    private const DEFAULT_REPO = 'ghasemimh/classyar';
    private const DEFAULT_BRANCH = 'main';
    private const CHECK_TTL = 21600;          // ۶ ساعت
    private const MAX_FILES = 8000;
    private const MAX_UNPACKED_BYTES = 209715200; // 200MB
    private const KEEP_BACKUPS = 3;

    /** مسیرهایی که آپدیت نه می‌نویسد و نه پاک می‌کند. */
    private const PROTECTED = [
        '.git',
        'data',
        'app/config.php',
        'app/config.local.php',
        '.htaccess.local',
        '.user.ini',
        'php.ini',
        'error_log',
        'cgi-bin',
        '.well-known',
    ];

    /** مسیرهایی که از بسته‌ی دانلودی کپی نمی‌شوند. */
    private const SKIPPED = ['.git', '.github', '.gitattributes'];

    /**
     * فهرست فایل‌های منسوخ: بسته‌ی هر نسخه می‌تواند در این فایل بنویسد کدام فایل‌ها حذف شوند.
     * قالب: {"remove": ["gupdate.php", "app/old/", ...]}؛ مسیر با «/» آخر یعنی پوشه (با همهٔ محتوایش).
     * فقط مسیرهای صریح حذف می‌شوند، نه «هرچه در بسته نیست»؛ پس فایل‌های مخصوص نصب (config، app8، …) امن‌اند.
     */
    private const OBSOLETE_MANIFEST = 'app/obsolete.json';

    /** این مسیرها حتی اگر در فهرست منسوخ‌ها باشند هرگز حذف نمی‌شوند. */
    private const NEVER_REMOVE = [
        'index.php', 'app', 'app/version.json', 'app/obsolete.json', 'app/defaults.php',
        'app/controllers', 'app/models', 'app/services', 'app/views', 'app/core',
        'app/migrations', 'app/schema', 'app/services/updater.php', 'app/services/migrator.php',
    ];

    /** فقط برای تست: ریشهٔ پروژه را عوض می‌کند. */
    private static ?string $rootOverride = null;

    public static function useRoot(?string $root): void {
        self::$rootOverride = $root === null ? null : rtrim(str_replace('\\', '/', $root), '/');
    }

    /* ------------------------------------------------------------------ */
    /*  نسخه                                                               */
    /* ------------------------------------------------------------------ */

    public static function getLocalVersion(): array {
        return self::parseVersion(@file_get_contents(self::projectRoot() . '/app/version.json') ?: '', 'unknown');
    }

    private static function parseVersion(string $raw, string $defaultBuild): array {
        $json = self::decodeJsonObject($raw);
        if (!is_array($json)) {
            return ['version' => '0.0.0', 'build' => 'invalid', 'channel' => 'stable', 'note' => '', 'min_php' => ''];
        }
        return [
            'version' => (string)($json['version'] ?? '0.0.0'),
            'build'   => (string)($json['build'] ?? $defaultBuild),
            'channel' => (string)($json['channel'] ?? 'stable'),
            'note'    => (string)($json['note'] ?? ''),
            'min_php' => (string)($json['min_php'] ?? ''),
        ];
    }

    private static function isRemoteNewer(array $local, array $remote): bool {
        $cmp = version_compare((string)$remote['version'], (string)$local['version']);
        if ($cmp > 0) {
            return true;
        }
        return $cmp === 0 && (string)$remote['build'] !== (string)$local['build'];
    }

    /* ------------------------------------------------------------------ */
    /*  بررسی نسخه‌ی جدید                                                   */
    /* ------------------------------------------------------------------ */

    /** اسم مخزن و شاخه (برای فورک‌ها در config.php با $CFG->updater_repo و $CFG->updater_branch قابل تغییر است). */
    public static function repo(): array {
        global $CFG;
        $repo = trim((string)($CFG->updater_repo ?? self::DEFAULT_REPO));
        if (!preg_match('#^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$#', $repo)) {
            $repo = self::DEFAULT_REPO;
        }
        $branch = trim((string)($CFG->updater_branch ?? self::DEFAULT_BRANCH));
        if (!preg_match('#^[A-Za-z0-9_.\-/]+$#', $branch)) {
            $branch = self::DEFAULT_BRANCH;
        }
        return [$repo, $branch];
    }

    /**
     * @param bool $force true = کش را نادیده بگیر و از گیت‌هاب بپرس
     * @return array{ok:bool,message:string,local:array,remote:?array,has_update:bool,cached:bool}
     */
    public static function check(bool $force = false): array {
        $local = self::getLocalVersion();
        $cacheFile = self::tmpRoot() . '/remote.json';

        if (!$force && is_file($cacheFile)) {
            $c = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($c) && !empty($c['ok']) && (time() - (int)($c['time'] ?? 0)) < self::CHECK_TTL && is_array($c['version'] ?? null)) {
                $has = self::isRemoteNewer($local, $c['version']);
                return ['ok' => true, 'message' => $has ? 'نسخه‌ی جدید موجود است.' : 'برنامه به‌روز است.',
                        'local' => $local, 'remote' => $c['version'], 'has_update' => $has, 'cached' => true];
            }
        }

        $remote = self::fetchRemoteVersion();
        if (!$remote['ok']) {
            return ['ok' => false, 'message' => $remote['message'], 'local' => $local, 'remote' => null, 'has_update' => false, 'cached' => false];
        }
        self::ensureDir(dirname($cacheFile));
        @file_put_contents($cacheFile, json_encode(['ok' => true, 'time' => time(), 'version' => $remote['version']]), LOCK_EX);

        $has = self::isRemoteNewer($local, $remote['version']);
        return ['ok' => true, 'message' => $has ? 'نسخه‌ی جدید موجود است.' : 'برنامه به‌روز است.',
                'local' => $local, 'remote' => $remote['version'], 'has_update' => $has, 'cached' => false];
    }

    /** سازگاری با کد قدیمی. */
    public static function checkForUpdate(): array {
        return self::check(false);
    }

    private static function fetchRemoteVersion(): array {
        [$repo, $branch] = self::repo();
        $branches = array_values(array_unique([$branch, 'main', 'master']));
        foreach ($branches as $b) {
            $raw = self::httpGet("https://raw.githubusercontent.com/{$repo}/{$b}/app/version.json", 15);
            if ($raw === false) {
                continue;
            }
            $json = self::decodeJsonObject($raw);
            if (is_array($json) && isset($json['version'])) {
                return ['ok' => true, 'version' => self::parseVersion($raw, 'unknown')];
            }
        }
        return ['ok' => false, 'message' => 'نسخه‌ی مخزن قابل خواندن نیست. اگر سرور به گیت‌هاب دسترسی ندارد، فایل zip نسخه را دستی آپلود کنید.'];
    }

    /* ------------------------------------------------------------------ */
    /*  پیش‌بررسی                                                          */
    /* ------------------------------------------------------------------ */

    /** @return array{errors:string[],warnings:string[]} */
    public static function preflight(bool $needsNetwork = true): array {
        $root = self::projectRoot();
        $errors = [];
        $warnings = [];

        if (!class_exists('ZipArchive')) {
            $errors[] = 'افزونه‌ی PHP به نام zip نصب نیست.';
        }
        foreach (['app', 'app/views', 'app/controllers', 'app/services'] as $d) {
            if (!is_dir("{$root}/{$d}") || !is_writable("{$root}/{$d}")) {
                $errors[] = "پوشه‌ی {$d} قابل نوشتن نیست (مجوز پوشه‌ها را روی 755 یا 775 بگذار).";
                break;
            }
        }
        if (!is_writable($root)) {
            $warnings[] = 'ریشه‌ی برنامه قابل نوشتن نیست؛ فایل‌های ریشه (مثل index.php) آپدیت نمی‌شوند.';
        }
        foreach ([self::tmpRoot(), self::backupRoot()] as $d) {
            self::ensureDir($d);
            if (!is_dir($d) || !is_writable($d)) {
                $errors[] = 'پوشه‌ی ' . self::relative($d) . ' قابل نوشتن نیست.';
            }
        }
        $free = @disk_free_space($root);
        if ($free !== false && $free < 100 * 1024 * 1024) {
            $warnings[] = 'فضای خالی دیسک کمتر از ۱۰۰ مگابایت است.';
        }
        if ($needsNetwork && !function_exists('curl_init') && !ini_get('allow_url_fopen')) {
            $errors[] = 'نه curl فعال است و نه allow_url_fopen؛ دانلود از گیت‌هاب ممکن نیست (می‌توانی zip را دستی آپلود کنی).';
        }
        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /* ------------------------------------------------------------------ */
    /*  نصب                                                                */
    /* ------------------------------------------------------------------ */

    /** نصب از گیت‌هاب (git یا zip). */
    public static function installUpdate(): array {
        return self::install(null);
    }

    /**
     * @param string|null $zipPath مسیر zip آپلودشده؛ null = دانلود از گیت‌هاب
     */
    public static function install(?string $zipPath, bool $allowSameVersion = false): array {
        $log = [];
        $lock = self::acquireLock();
        if (!$lock) {
            return self::result(false, 'آپدیت دیگری در حال اجراست؛ چند دقیقه بعد دوباره تلاش کن.');
        }

        $tmpFiles = [];
        try {
            $pre = self::preflight($zipPath === null);
            if ($pre['errors']) {
                return self::result(false, implode(' ', $pre['errors']));
            }

            $local = self::getLocalVersion();

            // ۱) منبع
            if ($zipPath === null) {
                $check = self::check(true);
                if (!$check['ok']) {
                    return self::result(false, $check['message']);
                }
                if (!$check['has_update'] && !$allowSameVersion) {
                    return self::result(true, 'آپدیتی برای نصب وجود ندارد.');
                }
                if (self::canUseGit()) {
                    $git = self::installWithGit();
                    $log[] = $git['message'];
                    if ($git['ok']) {
                        $gone = self::removeObsoleteInPlace();
                        if ($gone) {
                            $log[] = count($gone) . ' فایل منسوخ حذف شد.';
                        }
                        self::afterInstall($local, self::getLocalVersion(), 'git', $log);
                        return self::result(true, 'آپدیت با git نصب شد.', ['from' => $local['version'], 'to' => self::getLocalVersion()['version'], 'removed_files' => count($gone)]);
                    }
                    // شکست git → ادامه با zip
                }
                $download = self::downloadRelease();
                if (!$download['ok']) {
                    return self::result(false, $download['message']);
                }
                $zipPath = $download['path'];
                $tmpFiles[] = $zipPath;
            }

            // ۲) بررسی و استخراج
            $extract = self::extract($zipPath);
            if (!$extract['ok']) {
                return self::result(false, $extract['message']);
            }
            $tmpDirs = [$extract['dir']];
            $newVersion = $extract['version'];

            if ($newVersion['min_php'] !== '' && version_compare(PHP_VERSION, $newVersion['min_php'], '<')) {
                self::deleteDir($extract['dir']);
                return self::result(false, "این نسخه به PHP {$newVersion['min_php']} یا بالاتر نیاز دارد (فعلی: " . PHP_VERSION . ').');
            }
            if (!$allowSameVersion && version_compare($newVersion['version'], $local['version'], '<')) {
                self::deleteDir($extract['dir']);
                return self::result(false, "نسخه‌ی بسته ({$newVersion['version']}) از نسخه‌ی فعلی ({$local['version']}) قدیمی‌تر است؛ نصب نشد.");
            }

            // ۳) برنامه‌ی تغییرات
            $plan = self::plan($extract['dir']);
            $log[] = count($plan['changed']) . ' فایل تغییر کرده، ' . count($plan['created']) . ' فایل جدید، ' . count($plan['removed']) . ' فایل منسوخ.';

            // ۴) پشتیبان
            $backup = self::backup($plan, $local, $newVersion);
            if (!$backup['ok']) {
                self::deleteDir($extract['dir']);
                return self::result(false, $backup['message']);
            }

            // ۵) اعمال (اتمیک برای هر فایل؛ با بازگشت اگر خطا شد)
            $apply = self::apply($plan, $extract['dir']);
            self::deleteDir($extract['dir']);
            if (!$apply['ok']) {
                $restored = self::restoreFromBackup($backup['dir']);
                self::writeLog('update FAILED ' . $local['version'] . ' → ' . $newVersion['version'] . ': ' . $apply['message'] . ' | rollback=' . ($restored['ok'] ? 'ok' : 'failed'));
                return self::result(false, 'آپدیت ناموفق بود و فایل‌ها به حالت قبل برگشتند: ' . $apply['message'] . ($restored['ok'] ? '' : ' (بازگردانی کامل نشد؛ پشتیبان: ' . self::relative($backup['dir']) . ')'));
            }

            self::afterInstall($local, $newVersion, 'zip', $log);
            return self::result(true, 'آپدیت به نسخه‌ی ' . $newVersion['version'] . ' نصب شد. ساختار دیتابیس در اولین بازدید بعدی خودکار به‌روز می‌شود.', [
                'from' => $local['version'], 'to' => $newVersion['version'],
                'updated_files' => count($plan['changed']) + count($plan['created']), 'removed_files' => $apply['removed'] ?? 0,
                'backup' => self::relative($backup['dir']),
            ]);
        } finally {
            foreach ($tmpFiles as $f) {
                @unlink($f);
            }
            self::releaseLock($lock);
        }
    }

    private static function result(bool $ok, string $message, array $extra = []): array {
        return array_merge(['ok' => $ok, 'message' => $message], $extra);
    }

    private static function afterInstall(array $from, array $to, string $via, array $log): void {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        @unlink(self::tmpRoot() . '/remote.json');
        if (class_exists('Migrator', false)) {
            Migrator::forgetState();
        }
        self::writeLog("update OK via {$via}: {$from['version']} → " . ($to['version'] ?? '?') . ' | ' . implode(' | ', $log));
    }

    /* ------------------------------------------------------------------ */
    /*  git                                                                */
    /* ------------------------------------------------------------------ */

    private static function canUseGit(): bool {
        if (!function_exists('exec') || !is_dir(self::projectRoot() . '/.git')) {
            return false;
        }
        return self::runShell('git --version')['code'] === 0;
    }

    private static function installWithGit(): array {
        $root = self::projectRoot();
        [, $branch] = self::repo();
        $cfgBackup = self::backupConfigFile();

        $dirty = self::runShell('git -C ' . escapeshellarg($root) . ' status --porcelain --untracked-files=no');
        if ($dirty['code'] === 0 && trim($dirty['output']) !== '') {
            self::restoreConfigFile($cfgBackup);
            return ['ok' => false, 'message' => 'git: فایل‌های برنامه تغییر محلی دارند؛ از zip استفاده می‌شود.'];
        }

        foreach ([
            'git -C ' . escapeshellarg($root) . ' fetch origin ' . escapeshellarg($branch),
            'git -C ' . escapeshellarg($root) . ' merge --ff-only ' . escapeshellarg('origin/' . $branch),
        ] as $cmd) {
            $out = self::runShell($cmd);
            if ($out['code'] !== 0) {
                self::restoreConfigFile($cfgBackup);
                return ['ok' => false, 'message' => 'git: ' . ($out['output'] ?: $cmd)];
            }
        }
        self::restoreConfigFile($cfgBackup);
        return ['ok' => true, 'message' => 'git: انجام شد.'];
    }

    private static function runShell(string $command): array {
        $output = [];
        $code = 1;
        @exec($command . ' 2>&1', $output, $code);
        return ['code' => (int)$code, 'output' => trim(implode("\n", $output))];
    }

    private static function backupConfigFile(): ?string {
        $cfg = self::projectRoot() . '/app/config.php';
        if (!is_file($cfg)) {
            return null;
        }
        self::ensureDir(self::tmpRoot());
        $bak = self::tmpRoot() . '/config.php.bak';
        return @copy($cfg, $bak) ? $bak : null;
    }

    private static function restoreConfigFile(?string $bak): void {
        if ($bak && is_file($bak)) {
            @copy($bak, self::projectRoot() . '/app/config.php');
            @unlink($bak);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  دانلود و استخراج                                                    */
    /* ------------------------------------------------------------------ */

    private static function downloadRelease(): array {
        [$repo, $branch] = self::repo();
        self::ensureDir(self::tmpRoot());
        $path = self::tmpRoot() . '/update_' . bin2hex(random_bytes(4)) . '.zip';
        $ok = self::httpDownload("https://codeload.github.com/{$repo}/zip/refs/heads/{$branch}", $path, 120);
        if (!$ok || !is_file($path) || filesize($path) < 1024) {
            @unlink($path);
            return ['ok' => false, 'message' => 'دانلود zip از گیت‌هاب ناموفق بود. اگر سرور به گیت‌هاب دسترسی ندارد، zip نسخه را دستی آپلود کنید.'];
        }
        return ['ok' => true, 'path' => $path];
    }

    /**
     * zip را اعتبارسنجی و در پوشه‌ی موقت (بدون پیشوند ریشه) استخراج می‌کند.
     * @return array{ok:bool,message:string,dir?:string,version?:array}
     */
    public static function extract(string $zipPath): array {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'message' => 'فایل zip باز نشد یا خراب است.'];
        }

        // ریشه‌ی بسته: «پوشه/app/version.json» یا «app/version.json»
        $prefix = null;
        $count = $zip->numFiles;
        if ($count < 1 || $count > self::MAX_FILES) {
            $zip->close();
            return ['ok' => false, 'message' => 'تعداد فایل‌های بسته نامعتبر است.'];
        }
        $unpacked = 0;
        for ($i = 0; $i < $count; $i++) {
            $st = $zip->statIndex($i);
            $name = (string)($st['name'] ?? '');
            if (!self::safeEntryName($name)) {
                $zip->close();
                return ['ok' => false, 'message' => 'بسته شامل مسیر نامعتبر است؛ نصب نشد.'];
            }
            $unpacked += (int)($st['size'] ?? 0);
            if (preg_match('#^(?:([^/]+)/)?app/version\.json$#', $name, $m)) {
                $prefix = $m[1] ?? '';
            }
        }
        if ($unpacked > self::MAX_UNPACKED_BYTES) {
            $zip->close();
            return ['ok' => false, 'message' => 'حجم بسته بیش از حد مجاز است.'];
        }
        if ($prefix === null) {
            $zip->close();
            return ['ok' => false, 'message' => 'این فایل zip بسته‌ی کلاسیار نیست (app/version.json پیدا نشد).'];
        }
        $base = $prefix === '' ? '' : $prefix . '/';
        if ($zip->locateName($base . 'index.php') === false) {
            $zip->close();
            return ['ok' => false, 'message' => 'بسته ناقص است (index.php پیدا نشد).'];
        }

        $version = self::parseVersion((string)$zip->getFromName($base . 'app/version.json'), 'unknown');
        if ($version['version'] === '0.0.0') {
            $zip->close();
            return ['ok' => false, 'message' => 'نسخه‌ی داخل بسته خوانده نشد.'];
        }

        $dir = self::tmpRoot() . '/extract_' . bin2hex(random_bytes(4));
        self::ensureDir($dir);
        for ($i = 0; $i < $count; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if ($base !== '' && strpos($name, $base) !== 0) {
                continue;
            }
            $rel = substr($name, strlen($base));
            if ($rel === '' || substr($rel, -1) === '/') {
                continue;
            }
            $rel = str_replace('\\', '/', $rel);
            if (self::isSkipped($rel)) {
                continue;
            }
            $dst = $dir . '/' . $rel;
            self::ensureDir(dirname($dst));
            $in = $zip->getStream($name);
            $out = $in ? @fopen($dst, 'wb') : false;
            if (!$in || !$out) {
                if ($in) {
                    fclose($in);
                }
                $zip->close();
                self::deleteDir($dir);
                return ['ok' => false, 'message' => 'استخراج فایل ناموفق بود: ' . $rel];
            }
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
        }
        $zip->close();
        return ['ok' => true, 'message' => 'ok', 'dir' => $dir, 'version' => $version];
    }

    private static function safeEntryName(string $name): bool {
        if ($name === '' || $name[0] === '/' || $name[0] === '\\' || strpos($name, "\0") !== false) {
            return false;
        }
        if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name) || preg_match('#^[A-Za-z]:#', $name)) {
            return false;
        }
        return true;
    }

    /* ------------------------------------------------------------------ */
    /*  برنامه‌ی تغییر، پشتیبان، اعمال، بازگشت                                */
    /* ------------------------------------------------------------------ */

    /** @return array{changed:string[],created:string[],removed:string[]} */
    private static function plan(string $srcDir): array {
        $root = self::projectRoot();
        $changed = [];
        $created = [];
        $inPackage = [];
        foreach (self::listFiles($srcDir) as $rel) {
            $inPackage[$rel] = true;
            if (self::isProtected($rel)) {
                continue;
            }
            $dst = $root . '/' . $rel;
            if (!is_file($dst)) {
                $created[] = $rel;
            } elseif (filesize($dst) !== filesize($srcDir . '/' . $rel) || md5_file($dst) !== md5_file($srcDir . '/' . $rel)) {
                $changed[] = $rel;
            }
        }
        $removed = self::resolveObsolete((string)@file_get_contents($srcDir . '/' . self::OBSOLETE_MANIFEST), $inPackage);
        return ['changed' => $changed, 'created' => $created, 'removed' => $removed];
    }

    /**
     * فهرست منسوخ‌ها را به فایل‌های واقعاً موجود روی دیسک تبدیل می‌کند.
     * هر مسیر مشکوک (خارج از پروژه، «..»، محافظت‌شده، لینک نمادین، یا فایلی که بسته خودش دارد) نادیده گرفته می‌شود.
     * @param array<string,bool> $inPackage فایل‌هایی که بستهٔ جدید دارد (هرگز حذف نمی‌شوند)
     * @return string[] مسیرهای نسبی فایل‌هایی که باید حذف شوند
     */
    public static function resolveObsolete(string $manifestJson, array $inPackage = []): array {
        $json = self::decodeJsonObject($manifestJson);
        $entries = is_array($json) ? ($json['remove'] ?? []) : [];
        if (!is_array($entries)) {
            return [];
        }
        $root = self::projectRoot();
        $out = [];
        foreach ($entries as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $isDir = substr($entry, -1) === '/';
            $rel = trim(str_replace('\\', '/', $entry), '/');
            if ($rel === '' || !self::safeEntryName($rel) || self::isProtected($rel) || self::isNeverRemoved($rel)) {
                continue;
            }
            $abs = $root . '/' . $rel;
            if (is_link($abs)) {
                continue;
            }
            if ($isDir && is_dir($abs)) {
                foreach (self::listFiles($abs, $rel) as $f) {
                    if (!isset($inPackage[$f]) && !is_link($root . '/' . $f)) {
                        $out[$f] = true;
                    }
                }
            } elseif (!$isDir && is_file($abs) && !isset($inPackage[$rel])) {
                $out[$rel] = true;
            }
        }
        return array_keys($out);
    }

    private static function isNeverRemoved(string $rel): bool {
        return in_array($rel, self::NEVER_REMOVE, true);
    }

    /** پوشه‌های خالی‌شده بعد از حذف فایل‌ها را (تا ریشه، بدون لمس پوشه‌های اصلی) پاک می‌کند. */
    private static function pruneEmptyDirs(array $removedFiles): void {
        $root = self::projectRoot();
        foreach ($removedFiles as $rel) {
            $dir = dirname($rel);
            while ($dir !== '.' && $dir !== '' && !self::isNeverRemoved($dir) && !self::isProtected($dir)) {
                $abs = $root . '/' . $dir;
                if (!is_dir($abs) || (scandir($abs) ?: ['.', '..', 'x']) !== ['.', '..']) {
                    break;
                }
                @rmdir($abs);
                $dir = dirname($dir);
            }
        }
    }

    /** مسیر نصب‌شده با git (بدون بسته): فهرست منسوخ‌ها را از خود پروژه می‌خواند و بدون پشتیبان حذف می‌کند. @return string[] */
    private static function removeObsoleteInPlace(): array {
        $root = self::projectRoot();
        $files = self::resolveObsolete((string)@file_get_contents($root . '/' . self::OBSOLETE_MANIFEST));
        $gone = [];
        foreach ($files as $rel) {
            if (@unlink($root . '/' . $rel)) {
                $gone[] = $rel;
            }
        }
        self::pruneEmptyDirs($gone);
        if ($gone) {
            self::writeLog('removed obsolete: ' . implode(', ', $gone));
        }
        return $gone;
    }

    /** @return string[] */
    private static function listFiles(string $dir, string $prefix = ''): array {
        $out = [];
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $rel = $prefix === '' ? $item : $prefix . '/' . $item;
            if (is_dir($dir . '/' . $item)) {
                $out = array_merge($out, self::listFiles($dir . '/' . $item, $rel));
            } else {
                $out[] = $rel;
            }
        }
        return $out;
    }

    private static function backup(array $plan, array $from, array $to): array {
        $dir = self::backupRoot() . '/update-' . preg_replace('/[^0-9A-Za-z.\-]/', '', $from['version']) . '-' . date('Ymd-His');
        if (!@mkdir($dir . '/files', 0775, true) && !is_dir($dir . '/files')) {
            return ['ok' => false, 'message' => 'ساخت پوشه‌ی پشتیبان ممکن نیست.'];
        }
        $root = self::projectRoot();
        foreach (array_merge($plan['changed'], $plan['removed']) as $rel) {
            $dst = $dir . '/files/' . $rel;
            self::ensureDir(dirname($dst));
            if (!@copy($root . '/' . $rel, $dst)) {
                return ['ok' => false, 'message' => 'پشتیبان‌گیری از ' . $rel . ' ناموفق بود؛ چیزی تغییر نکرد.'];
            }
        }
        @file_put_contents($dir . '/meta.json', json_encode([
            'from' => $from['version'], 'to' => $to['version'], 'time' => time(),
            'files' => $plan['changed'], 'created' => $plan['created'], 'removed' => $plan['removed'],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        self::pruneBackups();
        return ['ok' => true, 'dir' => $dir];
    }

    private static function apply(array $plan, string $srcDir): array {
        $root = self::projectRoot();
        foreach (array_merge($plan['changed'], $plan['created']) as $rel) {
            $dst = $root . '/' . $rel;
            $tmp = $dst . '.cy-new';
            if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0775, true)) {
                return ['ok' => false, 'message' => 'ساخت پوشه برای ' . $rel . ' ممکن نیست.'];
            }
            if (!@copy($srcDir . '/' . $rel, $tmp) || !@rename($tmp, $dst)) {
                @unlink($tmp);
                return ['ok' => false, 'message' => 'نوشتن ' . $rel . ' ممکن نیست.'];
            }
        }
        // حذف فایل‌های منسوخ فقط بعد از نوشتن موفق همهٔ فایل‌های جدید؛ شکست حذف، آپدیت را خراب نمی‌کند.
        $gone = [];
        foreach ($plan['removed'] as $rel) {
            if (@unlink($root . '/' . $rel)) {
                $gone[] = $rel;
            } else {
                self::writeLog('could not remove obsolete file: ' . $rel);
            }
        }
        self::pruneEmptyDirs($gone);
        if ($gone) {
            self::writeLog('removed obsolete: ' . implode(', ', $gone));
        }
        return ['ok' => true, 'removed' => count($gone)];
    }

    /** فایل‌های یک پشتیبان را برمی‌گرداند و فایل‌های تازه‌ساخته‌شده‌ی آن آپدیت را پاک می‌کند. */
    private static function restoreFromBackup(string $dir): array {
        $meta = json_decode((string)@file_get_contents($dir . '/meta.json'), true);
        if (!is_array($meta)) {
            return ['ok' => false, 'message' => 'اطلاعات پشتیبان خوانده نشد.'];
        }
        $root = self::projectRoot();
        $ok = true;
        foreach ((array)($meta['files'] ?? []) as $rel) {
            $ok = @copy($dir . '/files/' . $rel, $root . '/' . $rel) && $ok;
        }
        foreach ((array)($meta['removed'] ?? []) as $rel) {
            if (!is_string($rel) || !self::safeEntryName($rel) || self::isProtected($rel)) {
                continue;
            }
            self::ensureDir(dirname($root . '/' . $rel));
            $ok = @copy($dir . '/files/' . $rel, $root . '/' . $rel) && $ok;
        }
        foreach ((array)($meta['created'] ?? []) as $rel) {
            if (!self::isProtected($rel)) {
                @unlink($root . '/' . $rel);
            }
        }
        return ['ok' => $ok, 'message' => $ok ? 'ok' : 'برخی فایل‌ها بازگردانی نشد.'];
    }

    /** @return array{dir:string,from:string,to:string,time:int}|null آخرین پشتیبان آپدیت */
    public static function lastBackup(): ?array {
        $dirs = glob(self::backupRoot() . '/update-*', GLOB_ONLYDIR) ?: [];
        rsort($dirs);
        foreach ($dirs as $d) {
            $meta = json_decode((string)@file_get_contents($d . '/meta.json'), true);
            if (is_array($meta)) {
                return ['dir' => $d, 'from' => (string)$meta['from'], 'to' => (string)$meta['to'], 'time' => (int)$meta['time']];
            }
        }
        return null;
    }

    /** بازگشت به نسخه‌ی قبل از آخرین آپدیت (دیتابیس برنمی‌گردد؛ مهاجرت‌ها افزایشی‌اند). */
    public static function rollbackLast(): array {
        $lock = self::acquireLock();
        if (!$lock) {
            return self::result(false, 'آپدیت دیگری در حال اجراست.');
        }
        try {
            $last = self::lastBackup();
            if (!$last) {
                return self::result(false, 'پشتیبانی برای بازگشت وجود ندارد.');
            }
            $res = self::restoreFromBackup($last['dir']);
            if (!$res['ok']) {
                return self::result(false, $res['message']);
            }
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            @unlink(self::tmpRoot() . '/remote.json');
            self::deleteDir($last['dir']);
            self::writeLog("rollback OK: {$last['to']} → {$last['from']}");
            return self::result(true, "به نسخه‌ی {$last['from']} برگشت.");
        } finally {
            self::releaseLock($lock);
        }
    }

    private static function pruneBackups(): void {
        $dirs = glob(self::backupRoot() . '/update-*', GLOB_ONLYDIR) ?: [];
        rsort($dirs);
        foreach (array_slice($dirs, self::KEEP_BACKUPS) as $old) {
            self::deleteDir($old);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  قفل، لاگ، مسیرها                                                    */
    /* ------------------------------------------------------------------ */

    /** @return resource|false */
    private static function acquireLock() {
        self::ensureDir(self::tmpRoot());
        $fh = @fopen(self::tmpRoot() . '/update.lock', 'c');
        if (!$fh) {
            return false;
        }
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return false;
        }
        return $fh;
    }

    private static function releaseLock($fh): void {
        if (is_resource($fh)) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public static function writeLog(string $line): void {
        global $CFG;
        $dir = (string)($CFG->logpath ?? self::projectRoot() . '/data/logs');
        self::ensureDir($dir);
        @file_put_contents($dir . '/update.log', '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }

    private static function isProtected(string $rel): bool {
        return self::matches($rel, self::PROTECTED);
    }

    private static function isSkipped(string $rel): bool {
        return self::matches($rel, self::SKIPPED);
    }

    private static function matches(string $rel, array $list): bool {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        foreach ($list as $p) {
            if ($rel === $p || strpos($rel, $p . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    private static function tmpRoot(): string {
        global $CFG;
        $base = isset($CFG->dataroot) ? rtrim((string)$CFG->dataroot, '/\\') : self::projectRoot() . '/data';
        return $base . '/tmp/updater';
    }

    private static function backupRoot(): string {
        global $CFG;
        return isset($CFG->backuppath) ? rtrim((string)$CFG->backuppath, '/\\') : self::projectRoot() . '/data/backups';
    }

    private static function projectRoot(): string {
        if (self::$rootOverride !== null) {
            return self::$rootOverride;
        }
        $env = getenv('CLASSYAR_UPDATER_ROOT');   // فقط برای تست خودکار: آپدیتر را در یک پوشهٔ ساختگی نگه می‌دارد
        if (is_string($env) && $env !== '') {
            return rtrim(str_replace('\\', '/', $env), '/');
        }
        return realpath(__DIR__ . '/../..') ?: dirname(__DIR__, 2);
    }

    private static function relative(string $path): string {
        $root = str_replace('\\', '/', self::projectRoot()) . '/';
        $p = str_replace('\\', '/', $path);
        return strpos($p, $root) === 0 ? substr($p, strlen($root)) : $p;
    }

    private static function ensureDir(string $dir): void {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    private static function decodeJsonObject(string $raw): ?array {
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        $json = json_decode(trim($raw), true);
        return is_array($json) ? $json : null;
    }

    private static function deleteDir(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) && !is_link($path) ? self::deleteDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /* ------------------------------------------------------------------ */
    /*  شبکه                                                               */
    /* ------------------------------------------------------------------ */

    private static function httpGet(string $url, int $timeout = 10) {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            self::curlCommon($ch, $timeout);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return ($body === false || $code >= 400 || $code === 0) ? false : $body;
        }
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'classyar-updater/2.0']]);
        $data = @file_get_contents($url, false, $ctx);
        if ($data === false) {
            return false;
        }
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', (string)$http_response_header[0], $m) && (int)$m[1] >= 400) {
            return false;
        }
        return $data;
    }

    private static function httpDownload(string $url, string $dest, int $timeout): bool {
        if (function_exists('curl_init')) {
            $fh = @fopen($dest, 'wb');
            if (!$fh) {
                return false;
            }
            $ch = curl_init($url);
            self::curlCommon($ch, $timeout);
            curl_setopt($ch, CURLOPT_FILE, $fh);
            $ok = curl_exec($ch) !== false && (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) < 400;
            curl_close($ch);
            fclose($fh);
            return $ok;
        }
        $data = self::httpGet($url, $timeout);
        return $data !== false && @file_put_contents($dest, $data) !== false;
    }

    private static function curlCommon($ch, int $timeout): void {
        global $CFG, $MDL;
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_USERAGENT, 'classyar-updater/2.0');
        $ca = (string)($CFG->ca_bundle ?? $MDL->ca_bundle ?? '');
        if ($ca !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
    }
}
