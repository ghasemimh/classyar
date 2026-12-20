<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/release.php';
require_once __DIR__ . '/changelog.php';
require_once __DIR__ . '/maintenance.php';

/**
 * آپدیتر برنامه.
 *
 * منبع آپدیت (به ترتیب):
 *   1. فایل zip که مدیر دستی آپلود می‌کند (وقتی سرور به گیت‌هاب دسترسی ندارد؛ checksum اختیاری)
 *   2. آخرین Release گیت‌هاب (classyar-X.Y.Z.zip + .sha256؛ نصب فقط با checksum درست)
 *   3. اگر Release نیست: git (پوشه‌ی .git و دستور git) یا zip شاخه‌ی main (بدون checksum، با هشدار)
 *
 * ایمنی: قفل، پیش‌بررسی، اعتبارسنجی zip (مسیرهای خطرناک، حجم، ساختار)، checksum بسته، manifest فایل‌ها،
 * بررسی سینتکس PHP پیش از هر تغییر، حالت تعمیر در زمان نصب، پشتیبان دیتابیس و فایل‌ها، نوشتن اتمیک هر فایل،
 * تأیید فایل‌های نصب‌شده، و بازگشت خودکار (هم وسط نصب، هم اگر در ۱۵ دقیقهٔ اول چند خطای بحرانی رخ دهد).
 * فایل‌های مخصوص هر نصب (config.php، پوشه‌ی data، …) هرگز لمس نمی‌شوند.
 */
class Updater {
    private const DEFAULT_REPO = 'ghasemimh/classyar';
    private const DEFAULT_BRANCH = 'main';
    private const CHECK_TTL = 21600;          // ۶ ساعت
    private const MAX_FILES = 8000;
    private const MAX_UNPACKED_BYTES = 209715200; // 200MB
    private const KEEP_BACKUPS = 3;
    /** بعد از هر نصب این‌قدر «دورهٔ آزمایشی» است؛ اگر در آن PROBATION_FATALS خطای بحرانی رخ دهد خودکار برمی‌گردیم. */
    private const PROBATION_SECONDS = 900;
    private const PROBATION_FATALS = 3;
    private const MAX_CHANGELOG_BYTES = 400000;

    /** @var callable|null برای تست: جایگزین پشتیبان دیتابیس پیش از آپدیت */
    private static $preUpdateHook = null;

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
     * @return array{ok:bool,message:string,local:array,remote:?array,has_update:bool,cached:bool,release:?array,source:string}
     *         source: release (Release گیت‌هاب با checksum) | branch (فقط version.json شاخه) | none
     */
    public static function check(bool $force = false): array {
        $local = self::getLocalVersion();
        $cacheFile = self::tmpRoot() . '/remote.json';

        if (!$force && is_file($cacheFile)) {
            $c = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($c) && !empty($c['ok']) && (time() - (int)($c['time'] ?? 0)) < self::CHECK_TTL && is_array($c['version'] ?? null)) {
                return self::checkResult($local, $c['version'], is_array($c['release'] ?? null) ? $c['release'] : null, (string)($c['source'] ?? 'branch'), true);
            }
        }

        $remote = self::fetchRemote();
        if (!$remote['ok']) {
            return ['ok' => false, 'message' => $remote['message'], 'local' => $local, 'remote' => null, 'has_update' => false, 'cached' => false, 'release' => null, 'source' => 'none'];
        }
        self::ensureDir(dirname($cacheFile));
        @file_put_contents($cacheFile, json_encode(['ok' => true, 'time' => time(), 'version' => $remote['version'], 'release' => $remote['release'], 'source' => $remote['source']], JSON_UNESCAPED_UNICODE), LOCK_EX);
        return self::checkResult($local, $remote['version'], $remote['release'], $remote['source'], false);
    }

    private static function checkResult(array $local, array $remote, ?array $release, string $source, bool $cached): array {
        // Release فقط با شمارهٔ نسخه مقایسه می‌شود (build بسته تا دانلود معلوم نیست)؛ نسخهٔ شاخه مثل قبل با build هم.
        $has = $source === 'release'
            ? version_compare((string)$remote['version'], (string)$local['version']) > 0
            : self::isRemoteNewer($local, $remote);
        return ['ok' => true, 'message' => $has ? 'نسخه‌ی جدید موجود است.' : 'برنامه به‌روز است.',
                'local' => $local, 'remote' => $remote, 'has_update' => $has, 'cached' => $cached, 'release' => $release, 'source' => $source];
    }

    /** اول آخرین Release گیت‌هاب، وگرنه version.json شاخه. @return array{ok:bool,message?:string,version?:array,release?:?array,source?:string} */
    private static function fetchRemote(): array {
        [$repo] = self::repo();
        $rel = self::fetchLatestRelease($repo);
        if ($rel !== null) {
            return ['ok' => true, 'source' => 'release', 'release' => $rel, 'version' => [
                'version' => $rel['version'],
                'build' => $rel['published'] !== '' ? substr($rel['published'], 0, 10) : '',
                'channel' => 'stable',
                'note' => self::firstTextLine($rel['notes']),
                'min_php' => '',
            ]];
        }
        $legacy = self::fetchRemoteVersion();
        if (!$legacy['ok']) {
            return $legacy;
        }
        return ['ok' => true, 'source' => 'branch', 'release' => null, 'version' => $legacy['version']];
    }

    private static function fetchLatestRelease(string $repo): ?array {
        $raw = self::httpGet("https://api.github.com/repos/{$repo}/releases/latest", 15, ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28']);
        if ($raw === false) {
            return null;
        }
        return Release::fromApi(json_decode((string)$raw, true), $repo);
    }

    private static function firstTextLine(string $md): string {
        foreach (explode("\n", $md) as $line) {
            $line = trim(preg_replace('/[*`#>]+/', '', $line));
            if ($line !== '' && !preg_match('/^[-=_]{3,}$/', $line)) {
                return mb_substr($line, 0, 160);
            }
        }
        return '';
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
     * @param string|null $zipPath مسیر zip آپلودشده؛ null = دانلود از گیت‌هاب (Release با checksum؛ در نبودنش zip شاخه)
     * @param string|null $expectedSha256 checksum اختیاری برای zip دستی؛ اگر داده شود باید دقیقاً بخواند
     * @param int|null $userId برای ثبت در حالت تعمیر و پشتیبان دیتابیس
     */
    public static function install(?string $zipPath, bool $allowSameVersion = false, ?string $expectedSha256 = null, ?int $userId = null): array {
        global $CFG;
        $log = [];
        $lock = self::acquireLock();
        if (!$lock) {
            return self::result(false, 'آپدیت دیگری در حال اجراست؛ چند دقیقه بعد دوباره تلاش کن.');
        }

        $tmpFiles = [];
        $weEnabledMaintenance = false;
        try {
            $pre = self::preflight($zipPath === null);
            if ($pre['errors']) {
                return self::result(false, implode(' ', $pre['errors']));
            }

            $local = self::getLocalVersion();
            $sha = null;          // checksum تأییدشدهٔ بسته (null = تأیید نشده)
            $source = 'upload';

            // ۱) منبع
            if ($zipPath === null) {
                $check = self::check(true);
                if (!$check['ok']) {
                    return self::result(false, $check['message']);
                }
                if (!$check['has_update'] && !$allowSameVersion) {
                    return self::result(true, 'آپدیتی برای نصب وجود ندارد.');
                }
                $release = $check['release'] ?? null;
                if ($release === null && !empty($CFG->updater_require_checksum)) {
                    return self::result(false, 'این نصب فقط آپدیت دارای checksum می‌پذیرد، ولی Release معتبری در مخزن پیدا نشد.');
                }
                if ($release === null && self::canUseGit()) {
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
                $download = $release !== null ? self::downloadVerifiedRelease($release) : self::downloadRelease();
                if (!$download['ok']) {
                    return self::result(false, $download['message']);
                }
                $zipPath = $download['path'];
                $tmpFiles[] = $zipPath;
                $sha = $download['sha256'] ?? null;
                $source = $release !== null ? 'release' : 'branch';
                $log[] = $sha !== null ? 'checksum تأیید شد.' : 'هشدار: zip شاخه بدون checksum نصب شد (Release منتشر نشده است).';
            } else {
                $expected = strtolower(trim((string)$expectedSha256));
                if ($expected !== '') {
                    if (!preg_match('/^[a-f0-9]{64}$/', $expected)) {
                        return self::result(false, 'checksum واردشده نامعتبر است (۶۴ نویسهٔ هگز لازم است).');
                    }
                    if (!Release::verifyFile($zipPath, $expected)) {
                        return self::result(false, 'checksum فایل zip با مقدار واردشده نمی‌خواند؛ نصب نشد.');
                    }
                    $sha = $expected;
                    $log[] = 'checksum فایل آپلودی تأیید شد.';
                }
            }

            // ۲) بررسی و استخراج
            $extract = self::extract($zipPath);
            if (!$extract['ok']) {
                return self::result(false, $extract['message']);
            }
            $newVersion = $extract['version'];

            if ($newVersion['min_php'] !== '' && version_compare(PHP_VERSION, $newVersion['min_php'], '<')) {
                self::deleteDir($extract['dir']);
                return self::result(false, "این نسخه به PHP {$newVersion['min_php']} یا بالاتر نیاز دارد (فعلی: " . PHP_VERSION . ').');
            }
            if (!$allowSameVersion && version_compare($newVersion['version'], $local['version'], '<')) {
                self::deleteDir($extract['dir']);
                return self::result(false, "نسخه‌ی بسته ({$newVersion['version']}) از نسخه‌ی فعلی ({$local['version']}) قدیمی‌تر است؛ نصب نشد.");
            }

            // manifest: هر فایلِ بسته باید دقیقاً همان باشد که ساخته شده (خرابی دانلود/استخراج یا دست‌کاری)
            $manifest = Release::verifyManifest($extract['dir'], self::SKIPPED);
            if (!$manifest['ok']) {
                self::deleteDir($extract['dir']);
                return self::result(false, 'بسته‌ی آپدیت سالم نیست؛ چیزی تغییر نکرد: ' . implode('؛ ', array_slice($manifest['errors'], 0, 5)));
            }
            $manifestFiles = $manifest['present'] ? Release::manifestFiles($extract['dir']) : null;
            if ($manifest['present']) {
                $log[] = 'manifest بسته تأیید شد (' . $manifest['checked'] . ' فایل).';
            }

            // ۳) برنامه‌ی تغییرات
            $plan = self::plan($extract['dir']);
            $log[] = count($plan['changed']) . ' فایل تغییر کرده، ' . count($plan['created']) . ' فایل جدید، ' . count($plan['removed']) . ' فایل منسوخ.';

            // سینتکس همهٔ فایل‌های PHP تازه با گرامر همین PHP؛ قبل از هر تغییری روی سایت
            $lint = Release::lintPhp($extract['dir'], array_merge($plan['changed'], $plan['created']));
            if ($lint) {
                self::deleteDir($extract['dir']);
                return self::result(false, 'سینتکس PHP بسته با نسخهٔ PHP این سرور (' . PHP_VERSION . ') نمی‌خواند؛ چیزی تغییر نکرد: ' . implode('؛ ', array_slice($lint, 0, 3)));
            }

            // ۴) حالت تعمیر (اگر مدیر خودش از قبل روشن نکرده باشد) و پشتیبان دیتابیس
            if (Maintenance::status() === null && Maintenance::enable('نصب نسخه‌ی ' . $newVersion['version'], 900, 'update', $userId)) {
                $weEnabledMaintenance = true;
            }
            $dbBackup = self::runPreUpdateHook($local, $newVersion, $userId);
            if (!$dbBackup['ok']) {
                self::deleteDir($extract['dir']);
                return self::result(false, $dbBackup['message']);
            }
            if ($dbBackup['message'] !== '') {
                $log[] = $dbBackup['message'];
            }

            // ۵) پشتیبان فایل‌ها
            $backup = self::backup($plan, $local, $newVersion);
            if (!$backup['ok']) {
                self::deleteDir($extract['dir']);
                return self::result(false, $backup['message']);
            }

            // ۶) اعمال (اتمیک برای هر فایل؛ با بازگشت اگر خطا شد)
            $apply = self::apply($plan, $extract['dir']);
            self::deleteDir($extract['dir']);
            if (!$apply['ok']) {
                $restored = self::restoreFromBackup($backup['dir']);
                self::writeLog('update FAILED ' . $local['version'] . ' → ' . $newVersion['version'] . ': ' . $apply['message'] . ' | rollback=' . ($restored['ok'] ? 'ok' : 'failed'));
                return self::result(false, 'آپدیت ناموفق بود و فایل‌ها به حالت قبل برگشتند: ' . $apply['message'] . ($restored['ok'] ? '' : ' (بازگردانی کامل نشد؛ پشتیبان: ' . self::relative($backup['dir']) . ')'));
            }

            // ۷) تأیید فایل‌های نصب‌شده با manifest؛ ناسازگاری = بازگشت خودکار
            if ($manifestFiles !== null) {
                $bad = Release::verifyFiles(self::projectRoot(), $manifestFiles, array_merge($plan['changed'], $plan['created']));
                if ($bad) {
                    $restored = self::restoreFromBackup($backup['dir']);
                    self::writeLog('update VERIFY FAILED ' . $local['version'] . ' → ' . $newVersion['version'] . ': ' . implode(', ', array_slice($bad, 0, 5)) . ' | rollback=' . ($restored['ok'] ? 'ok' : 'failed'));
                    return self::result(false, 'بعد از نصب، فایل‌ها با manifest نخواند و به حالت قبل برگشتند: ' . implode('؛ ', array_slice($bad, 0, 3)));
                }
            }

            self::armProbation($local, $newVersion, $backup['dir']);
            self::afterInstall($local, $newVersion, $source === 'upload' ? 'zip' : $source, $log);
            return self::result(true, 'آپدیت به نسخه‌ی ' . $newVersion['version'] . ' نصب شد' . ($sha !== null ? ' (checksum تأیید شد)' : '') . '. ساختار دیتابیس در اولین بازدید بعدی خودکار به‌روز می‌شود.', [
                'from' => $local['version'], 'to' => $newVersion['version'],
                'updated_files' => count($plan['changed']) + count($plan['created']), 'removed_files' => $apply['removed'] ?? 0,
                'backup' => self::relative($backup['dir']), 'checksum' => $sha !== null, 'sha256' => $sha, 'source' => $source,
            ]);
        } finally {
            if ($weEnabledMaintenance) {
                Maintenance::disable();
            }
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
            @unlink(self::probationFile());
            @unlink(self::autoRollbackFile());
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
    /*  دانلود Release با checksum                                          */
    /* ------------------------------------------------------------------ */

    /**
     * zip و فایل .sha256 Release را می‌گیرد و فقط اگر هش بخواند مسیر zip را برمی‌گرداند.
     * Release بدون checksum عمداً رد می‌شود (نصب بدون تأیید یکپارچگی ممکن نیست).
     * @return array{ok:bool,message:string,path?:string,sha256?:string}
     */
    private static function downloadVerifiedRelease(array $rel): array {
        if (empty($rel['zip_url'])) {
            return ['ok' => false, 'message' => 'فایل ' . ($rel['zip_name'] ?? 'zip') . ' در Release گیت‌هاب پیدا نشد.'];
        }
        if (empty($rel['sha_url'])) {
            return ['ok' => false, 'message' => 'Release فایل checksum (' . $rel['zip_name'] . '.sha256) ندارد؛ برای امنیت نصب نشد. zip را دستی آپلود کن یا Release را اصلاح کنید.'];
        }
        $txt = self::httpGet((string)$rel['sha_url'], 15);
        if ($txt === false) {
            return ['ok' => false, 'message' => 'دریافت فایل checksum از گیت‌هاب ناموفق بود.'];
        }
        $expected = Release::parseChecksum((string)$txt, (string)$rel['zip_name']);
        if ($expected === null) {
            return ['ok' => false, 'message' => 'فایل checksum Release خوانده نشد یا مربوط به این zip نیست.'];
        }
        self::ensureDir(self::tmpRoot());
        $path = self::tmpRoot() . '/update_' . bin2hex(random_bytes(4)) . '.zip';
        if (!self::httpDownload((string)$rel['zip_url'], $path, 180) || !is_file($path) || filesize($path) < 1024) {
            @unlink($path);
            return ['ok' => false, 'message' => 'دانلود zip از گیت‌هاب ناموفق بود. اگر سرور به گیت‌هاب دسترسی ندارد، zip نسخه را دستی آپلود کنید.'];
        }
        if (!Release::verifyFile($path, $expected)) {
            @unlink($path);
            return ['ok' => false, 'message' => 'checksum فایل دانلودشده نمی‌خواند (دانلود ناقص یا دست‌کاری‌شده)؛ نصب نشد.'];
        }
        return ['ok' => true, 'message' => 'ok', 'path' => $path, 'sha256' => $expected];
    }

    /* ------------------------------------------------------------------ */
    /*  پشتیبان دیتابیس پیش از آپدیت                                        */
    /* ------------------------------------------------------------------ */

    /** برای تست: تابعی که جای پشتیبان دیتابیس اجرا می‌شود و ['ok'=>bool,'message'=>string] می‌دهد. */
    public static function setPreUpdateHook(?callable $hook): void {
        self::$preUpdateHook = $hook;
    }

    /** @return array{ok:bool,message:string} شکستِ ساخت پشتیبان آپدیت را متوقف می‌کند؛ نبودن دیتابیس/جدول فقط هشدار است. */
    private static function runPreUpdateHook(array $from, array $to, ?int $userId): array {
        if (self::$preUpdateHook !== null) {
            $r = (self::$preUpdateHook)($from, $to, $userId);
            return ['ok' => !empty($r['ok']), 'message' => (string)($r['message'] ?? '')];
        }
        if (self::$rootOverride !== null || getenv('CLASSYAR_UPDATER_ROOT')) {
            return ['ok' => true, 'message' => ''];
        }
        try {
            require_once __DIR__ . '/backup.php';
            if (!Migrator::tableExists(Backup::tableName())) {
                return ['ok' => true, 'message' => 'پشتیبان دیتابیس انجام نشد (جدول پشتیبان‌ها هنوز ساخته نشده).'];
            }
            $r = Backup::create('pre_update', $userId, 'پیش از آپدیت از ' . $from['version'] . ' به ' . $to['version']);
        } catch (Throwable $e) {
            return ['ok' => true, 'message' => 'پشتیبان دیتابیس انجام نشد (دیتابیس در دسترس نبود).'];
        }
        return $r['ok']
            ? ['ok' => true, 'message' => 'پشتیبان دیتابیس پیش از آپدیت ساخته شد.']
            : ['ok' => false, 'message' => 'آپدیت انجام نشد چون پشتیبان دیتابیسِ پیش از آن ساخته نشد: ' . $r['message']];
    }

    /* ------------------------------------------------------------------ */
    /*  دورهٔ آزمایشی و بازگشت خودکار                                       */
    /* ------------------------------------------------------------------ */

    private static function probationFile(): string {
        return self::tmpRoot() . '/probation.json';
    }

    private static function autoRollbackFile(): string {
        return self::tmpRoot() . '/auto_rollback.json';
    }

    private static function armProbation(array $from, array $to, string $backupDir): void {
        self::ensureDir(self::tmpRoot());
        @unlink(self::autoRollbackFile());
        @file_put_contents(self::probationFile(), json_encode([
            'from' => $from['version'], 'to' => $to['version'], 'backup' => $backupDir, 'time' => time(), 'fatals' => 0,
        ], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @return array{from:string,to:string,backup:string,time:int,fatals:int,left:int}|null دورهٔ آزمایشیِ فعال (و باقی‌ماندهٔ ثانیه‌ها) */
    public static function probation(?int $now = null): ?array {
        $f = self::probationFile();
        $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (!is_array($j) || empty($j['backup'])) {
            return null;
        }
        $now ??= time();
        $left = (int)$j['time'] + self::PROBATION_SECONDS - $now;
        if ($left <= 0) {
            @unlink($f);
            return null;
        }
        return ['from' => (string)$j['from'], 'to' => (string)$j['to'], 'backup' => (string)$j['backup'], 'time' => (int)$j['time'], 'fatals' => (int)($j['fatals'] ?? 0), 'left' => $left];
    }

    /**
     * از هندلر خطای بحرانیِ برنامه صدا زده می‌شود. در دورهٔ آزمایشیِ بعد از آپدیت، به تعداد PROBATION_FATALS خطا
     * فایل‌ها را خودکار به نسخهٔ قبل برمی‌گرداند. @return array|null نتیجهٔ بازگشت، یا null اگر کاری نشد.
     */
    public static function reportFatal(string $message, ?int $now = null): ?array {
        if (self::probation($now) === null) {
            return null;
        }
        $f = self::probationFile();
        $fh = @fopen($f, 'c+');
        if (!$fh) {
            return null;
        }
        flock($fh, LOCK_EX);
        $j = json_decode((string)stream_get_contents($fh), true);
        if (!is_array($j)) {
            flock($fh, LOCK_UN);
            fclose($fh);
            return null;
        }
        $j['fatals'] = (int)($j['fatals'] ?? 0) + 1;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($j, JSON_UNESCAPED_UNICODE));
        flock($fh, LOCK_UN);
        fclose($fh);
        if ($j['fatals'] < self::PROBATION_FATALS) {
            return null;
        }
        return self::autoRollback($j, $message);
    }

    private static function autoRollback(array $p, string $why): array {
        $dir = (string)($p['backup'] ?? '');
        $inBackupRoot = $dir !== '' && dirname(str_replace('\\', '/', $dir)) === str_replace('\\', '/', self::backupRoot()) && strpos(basename($dir), 'update-') === 0;
        if (!$inBackupRoot) {
            @unlink(self::probationFile());
            return self::result(false, 'مسیر پشتیبان آپدیت معتبر نیست.');
        }
        $lock = self::acquireLock();
        if (!$lock) {
            return self::result(false, 'آپدیت دیگری در حال اجراست.');
        }
        try {
            $res = self::restoreFromBackup($dir);
            @unlink(self::probationFile());
            if (!$res['ok']) {
                self::writeLog("AUTO-ROLLBACK FAILED {$p['to']} → {$p['from']}: {$res['message']} | reason: " . mb_substr($why, 0, 200));
                return self::result(false, $res['message']);
            }
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            @unlink(self::tmpRoot() . '/remote.json');
            self::deleteDir($dir);
            @file_put_contents(self::autoRollbackFile(), json_encode(['time' => time(), 'from' => $p['from'], 'to' => $p['to'], 'reason' => mb_substr($why, 0, 300)], JSON_UNESCAPED_UNICODE), LOCK_EX);
            self::writeLog("AUTO-ROLLBACK OK: {$p['to']} → {$p['from']} | reason: " . mb_substr($why, 0, 200));
            return self::result(true, "به‌صورت خودکار به نسخه‌ی {$p['from']} برگشت.");
        } finally {
            self::releaseLock($lock);
        }
    }

    public static function dismissAutoRollbackNotice(): void {
        @unlink(self::autoRollbackFile());
    }

    /** @return array{time:int,from:string,to:string,reason:string}|null آخرین بازگشت خودکار (تا نصب یا بازگشت بعدی) */
    public static function autoRollbackNotice(): ?array {
        $j = json_decode((string)@file_get_contents(self::autoRollbackFile()), true);
        return is_array($j) && isset($j['from'], $j['to']) ? ['time' => (int)($j['time'] ?? 0), 'from' => (string)$j['from'], 'to' => (string)$j['to'], 'reason' => (string)($j['reason'] ?? '')] : null;
    }

    /* ------------------------------------------------------------------ */
    /*  چنج‌لاگ                                                            */
    /* ------------------------------------------------------------------ */

    /** @return array<int,array{version:string,date:?string,body:string}> n نسخهٔ آخرِ CHANGELOG.md نصب‌شده */
    public static function localChangelog(int $n = 1): array {
        $f = self::projectRoot() . '/CHANGELOG.md';
        return is_file($f) ? Changelog::latest((string)file_get_contents($f), $n) : [];
    }

    /**
     * تغییرات نسخه‌های بین نسخهٔ نصب‌شده و نسخهٔ جدید؛ از CHANGELOG.md همان برچسب/شاخه در گیت‌هاب
     * (کش ۶ ساعته)، و اگر در دسترس نبود از متن Release.
     * @return array<int,array{version:string,date:?string,body:string}>
     */
    public static function remoteChangelog(array $check): array {
        if (empty($check['has_update']) || empty($check['remote']['version'])) {
            return [];
        }
        $local = (string)$check['local']['version'];
        $remote = (string)$check['remote']['version'];
        $rel = $check['release'] ?? null;
        [$repo, $branch] = self::repo();
        $cache = self::tmpRoot() . '/changelog.json';

        $md = null;
        $c = is_file($cache) ? json_decode((string)@file_get_contents($cache), true) : null;
        if (is_array($c) && ($c['version'] ?? '') === $remote && (time() - (int)($c['time'] ?? 0)) < self::CHECK_TTL && is_string($c['md'] ?? null)) {
            $md = $c['md'];
        } else {
            $refs = $rel !== null ? [$rel['tag'], $branch] : [$branch];
            foreach ($refs as $ref) {
                $raw = self::httpGet("https://raw.githubusercontent.com/{$repo}/{$ref}/CHANGELOG.md", 15);
                if ($raw !== false && strlen((string)$raw) <= self::MAX_CHANGELOG_BYTES) {
                    $md = (string)$raw;
                    self::ensureDir(dirname($cache));
                    @file_put_contents($cache, json_encode(['time' => time(), 'version' => $remote, 'md' => $md], JSON_UNESCAPED_UNICODE), LOCK_EX);
                    break;
                }
            }
        }
        $sections = $md !== null ? Changelog::between($md, $local, $remote) : [];
        if (!$sections && $rel !== null && trim((string)$rel['notes']) !== '') {
            $sections = [['version' => $rel['version'], 'date' => $rel['published'] !== '' ? substr($rel['published'], 0, 10) : null, 'body' => trim((string)$rel['notes'])]];
        }
        return $sections;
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

    private static function httpGet(string $url, int $timeout = 10, array $headers = []) {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            self::curlCommon($ch, $timeout);
            if ($headers) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return ($body === false || $code >= 400 || $code === 0) ? false : $body;
        }
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'classyar-updater/2.0', 'header' => implode("\r\n", $headers)]]);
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
        if (defined('CURLPROTO_HTTPS')) {   // هیچ‌وقت به http یا پروتکل دیگر ریدایرکت نشود
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        $ca = (string)($CFG->ca_bundle ?? $MDL->ca_bundle ?? '');
        if ($ca !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
    }
}
