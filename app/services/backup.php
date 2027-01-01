<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/migrator.php';
require_once __DIR__ . '/../models/setting.php';

/**
 * پشتیبان‌گیری و بازیابی دیتابیس (3.8.0، فاز ۱: دستی).
 *
 * - دامپ با خود PHP ساخته می‌شود (بدون mysqldump) و اگر zlib باشد فشرده می‌شود: data/backups/db-YYYYmmdd-HHMMSS-xxxxxx.sql[.gz]
 * - فراداده (نوع، اندازه، checksum، نسخهٔ برنامه) در جدول backups است؛ خود این جدول در دامپ نیست.
 * - بازیابی: اعتبارسنجی checksum ← پشتیبان ایمنی (pre_restore) ← اجرای دستورها ← در صورت خطا برگشت خودکار به پشتیبان ایمنی.
 *   (DDL در MySQL تراکنشی نیست؛ برای همین برگشت خودکار به‌جای تراکنش استفاده شده است.)
 * - فقط جدول‌های خود برنامه در دامپ و بازیابی شرکت می‌کنند (نه جدول‌های دیگرِ همان دیتابیس).
 */
final class Backup {
    public const KINDS = [
        'manual'      => 'دستی',
        'daily'       => 'روزانه',
        'pre_restore' => 'پیش از بازیابی',
        'pre_update'  => 'پیش از آپدیت',
    ];
    /** از پشتیبان‌های خودکار «پیش از بازیابی» فقط همین تعداد آخر نگه داشته می‌شود. */
    public const KEEP_SAFETY = 5;

    private const MAGIC = '-- classyar-backup v1';
    private const END = '-- end classyar-backup';
    private const ROWS_PER_QUERY = 500;
    private const MAX_STATEMENT_BYTES = 200000;
    private const NAME_PATTERN = '/^db-\d{8}-\d{6}-[a-f0-9]{6}\.sql(\.gz)?$/';

    /* ------------------------------------------------------------------ */
    /*  مسیرها و نام‌ها                                                    */
    /* ------------------------------------------------------------------ */

    public static function tableName(): string {
        global $CFG;
        return (string)($CFG->backupstable ?? 'backups');
    }

    private static function tbl(): string {
        return Migrator::ident(self::tableName());
    }

    public static function dir(): string {
        global $CFG;
        return rtrim((string)($CFG->backuppath ?? (rtrim((string)$CFG->dataroot, '/\\') . '/backups')), '/\\');
    }

    public static function hasZlib(): bool {
        return function_exists('gzopen') && function_exists('gzgets');
    }

    public static function appVersion(): string {
        $f = __DIR__ . '/../version.json';
        $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($j) ? (string)($j['version'] ?? '0') : '0';
    }

    public static function validName(string $name): bool {
        return (bool)preg_match(self::NAME_PATTERN, $name);
    }

    /** مسیر فایل یک ردیف؛ نام نامعتبر (مثل ../) هرگز به مسیر تبدیل نمی‌شود. */
    public static function path(array $row): string {
        $name = (string)($row['filename'] ?? '');
        if (!self::validName($name)) {
            throw new RuntimeException('نام فایل پشتیبان نامعتبر است.');
        }
        return self::dir() . '/' . $name;
    }

    /**
     * جدول‌هایی که در پشتیبان می‌آیند: جدول‌های schema.sql + جدول‌های ساخته‌شده با مهاجرت، بدون جدول‌های «نادیده» (backups و lti_states).
     * جدول تازهٔ مهاجرت‌ها را اینجا اضافه کن (تست test_backup همهٔ جدول‌های دیتابیس را با این فهرست می‌سنجد).
     * @return string[]
     */
    public static function tables(): array {
        global $CFG;
        $names = Migrator::configuredTables();
        $names[] = (string)($CFG->permissionstable ?? 'permissions');
        $names[] = 'user_prefs';
        $names[] = (string)($CFG->userprofilestable ?? 'user_profiles');
        $names[] = (string)($CFG->localadminstable ?? 'local_admins');
        $names[] = (string)($CFG->activitylogtable ?? 'activity_log');
        $names[] = (string)($CFG->syncerrorstable ?? 'sync_errors');
        $names[] = (string)($CFG->notificationstable ?? 'notifications');
        $names[] = (string)($CFG->notificationreadstable ?? 'notification_reads');
        $names[] = (string)($CFG->messagestable ?? 'messages');
        $names[] = (string)($CFG->prerequisiterequeststable ?? 'prerequisite_requests');
        $names[] = (string)($CFG->termgradewindowstable ?? 'term_grade_windows');
        $names[] = (string)($CFG->studenttermwindowstable ?? 'student_term_windows');
        $names[] = Migrator::TABLE;
        // جدول‌هایی که عمداً در پشتیبان نمی‌آیند: خود backups و lti_states (state/nonce یک‌بارمصرف ورود LTI؛ ارزش بازیابی ندارد).
        $skip = [self::tableName(), (string)($CFG->ltistatestable ?? 'lti_states')];
        $out = [];
        foreach (array_unique($names) as $t) {
            if (!in_array($t, $skip, true) && preg_match('/^[A-Za-z0-9_]+$/', $t) && Migrator::tableExists($t)) {
                $out[] = $t;
            }
        }
        sort($out, SORT_STRING);
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  فهرست و جست‌وجو                                                    */
    /* ------------------------------------------------------------------ */

    /** @return array<int,array<string,mixed>> جدیدترین اول؛ کلید exists = فایل روی دیسک هست؟ */
    public static function all(int $limit = 200): array {
        $rows = DB::getAll('SELECT * FROM ' . self::tbl() . ' ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit)));
        foreach ($rows as &$r) {
            $r['exists'] = self::validName((string)$r['filename']) && is_file(self::dir() . '/' . $r['filename']);
        }
        unset($r);
        return $rows;
    }

    public static function find(int $id): ?array {
        if ($id <= 0) {
            return null;
        }
        $row = DB::getRow('SELECT * FROM ' . self::tbl() . ' WHERE id = :id', [':id' => $id]);
        return $row ?: null;
    }

    /** @return array{count:int,total_bytes:int,last_at:?int,free_bytes:?int,zlib:bool,writable:bool,tables:int} */
    public static function summary(): array {
        $s = DB::getRow('SELECT COUNT(*) AS c, COALESCE(SUM(size_bytes),0) AS b, MAX(created_at) AS l FROM ' . self::tbl()) ?: [];
        $dir = self::dir();
        $free = is_dir($dir) ? @disk_free_space($dir) : false;
        return [
            'count' => (int)($s['c'] ?? 0),
            'total_bytes' => (int)($s['b'] ?? 0),
            'last_at' => isset($s['l']) ? (int)$s['l'] : null,
            'free_bytes' => $free === false ? null : (int)$free,
            'zlib' => self::hasZlib(),
            'writable' => is_dir($dir) && is_writable($dir),
            'tables' => count(self::tables()),
        ];
    }

    public static function humanSize(int $bytes): string {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB'];
        $v = $bytes / 1024;
        $i = 0;
        while ($v >= 1024 && $i < count($units) - 1) {
            $v /= 1024;
            $i++;
        }
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . ' ' . $units[$i];
    }

    /* ------------------------------------------------------------------ */
    /*  قفل عملیات                                                         */
    /* ------------------------------------------------------------------ */

    /** @return resource|null */
    private static function lock() {
        global $CFG;
        $path = rtrim((string)$CFG->dataroot, '/\\') . '/tmp/backup.lock';
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }
        $fh = @fopen($path, 'c');
        if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) {
            if ($fh) {
                fclose($fh);
            }
            return null;
        }
        return $fh;
    }

    /** @param resource|null $fh */
    private static function unlock($fh): void {
        if ($fh) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /** @return array{ok:bool,message:string} */
    private static function fail(string $message): array {
        return ['ok' => false, 'message' => $message];
    }

    /* ------------------------------------------------------------------ */
    /*  ساخت پشتیبان                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * @return array{ok:bool,message:string,id?:int,file?:string,size?:int}
     */
    public static function create(string $kind = 'manual', ?int $userId = null, string $note = ''): array {
        global $CFG;
        if (!isset(self::KINDS[$kind])) {
            $kind = 'manual';
        }
        @set_time_limit(0);

        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, (int)($CFG->directorypermissions ?? 0775), true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return self::fail('پوشهٔ پشتیبان‌ها (data/backups) وجود ندارد یا قابل‌نوشتن نیست.');
        }
        $lock = self::lock();
        if (!$lock) {
            return self::fail('پشتیبان‌گیری یا بازیابی دیگری در حال اجراست؛ کمی بعد دوباره تلاش کن.');
        }

        $handle = null;
        $gz = false;
        $tmp = '';
        try {
            $need = max(5 * 1048576, intdiv(self::estimateBytes(), 2));
            $free = @disk_free_space($dir);
            if ($free !== false && $free < $need) {
                throw new RuntimeException('فضای خالی دیسک کم است (' . self::humanSize((int)$free) . ')؛ دست‌کم ' . self::humanSize($need) . ' لازم است.');
            }

            $gz = self::hasZlib();
            $name = 'db-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . ($gz ? '.sql.gz' : '.sql');
            $final = $dir . '/' . $name;
            $tmp = $final . '.part';
            $handle = $gz ? @gzopen($tmp, 'wb6') : @fopen($tmp, 'wb');
            if (!$handle) {
                throw new RuntimeException('ساخت فایل پشتیبان ممکن نشد.');
            }
            $write = static function (string $s) use ($handle, $gz): void {
                $n = $gz ? gzwrite($handle, $s) : fwrite($handle, $s);
                if ($n === false || ($n === 0 && $s !== '')) {
                    throw new RuntimeException('نوشتن روی دیسک ناموفق بود (فضای دیسک؟).');
                }
            };

            $stats = self::withSnapshot(fn() => self::withSqlMode(fn() => self::dump($write)));

            $gz ? gzclose($handle) : fclose($handle);
            $handle = null;
            if (!@rename($tmp, $final)) {
                throw new RuntimeException('نهایی‌کردن فایل پشتیبان ممکن نشد.');
            }
            @chmod($final, 0640);
            $size = (int)filesize($final);

            $id = (int)DB::insert(self::tableName(), [
                'filename' => $name,
                'kind' => $kind,
                'size_bytes' => $size,
                'sha256' => (string)hash_file('sha256', $final),
                'table_count' => $stats['tables'],
                'row_count' => $stats['rows'],
                'app_version' => self::appVersion(),
                'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
                'created_by' => $userId,
                'created_at' => time(),
            ]);
            self::prune();
            return ['ok' => true, 'message' => 'پشتیبان ساخته شد (' . $stats['tables'] . ' جدول، ' . $stats['rows'] . ' ردیف، ' . self::humanSize($size) . ').', 'id' => $id, 'file' => $name, 'size' => $size];
        } catch (Throwable $e) {
            if ($handle) {
                $gz ? @gzclose($handle) : @fclose($handle);
            }
            if ($tmp !== '') {
                @unlink($tmp);
            }
            Logger::exception($e, 'Backup::create');
            return self::fail('پشتیبان‌گیری ناموفق بود: ' . $e->getMessage());
        } finally {
            self::unlock($lock);
        }
    }

    /** برآورد حجم داده‌ها (برای بررسی فضای دیسک). */
    private static function estimateBytes(): int {
        $sum = 0;
        foreach (self::tables() as $t) {
            $r = DB::getRow('SELECT COALESCE(data_length + index_length, 0) AS b FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t', [':t' => $t]);
            $sum += (int)($r['b'] ?? 0);
        }
        return $sum;
    }

    /** دامپ را درون یک اسنپ‌شات یکدست (تراکنش) می‌خواند تا ردیف‌ها با هم ناسازگار نشوند. */
    private static function withSnapshot(callable $fn) {
        if (DB::inTransaction()) {
            return $fn();
        }
        DB::query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            return $fn();
        } finally {
            try {
                DB::query('ROLLBACK');
            } catch (Throwable $ignored) {
                // اتصال قطع شده؛ چیزی برای برگرداندن نیست.
            }
        }
    }

    /** NO_BACKSLASH_ESCAPES رشته‌ها را متفاوت escape می‌کند؛ هنگام ساخت دامپ موقتاً خاموشش می‌کنیم. */
    private static function withSqlMode(callable $fn) {
        $old = (string)(DB::getRow('SELECT @@SESSION.sql_mode AS m')['m'] ?? '');
        $changed = false;
        if (stripos($old, 'NO_BACKSLASH_ESCAPES') !== false) {
            $new = implode(',', array_filter(explode(',', $old), fn($m) => strcasecmp(trim($m), 'NO_BACKSLASH_ESCAPES') !== 0));
            DB::query('SET SESSION sql_mode = ' . DB::quote($new));
            $changed = true;
        }
        try {
            return $fn();
        } finally {
            if ($changed) {
                DB::query('SET SESSION sql_mode = ' . DB::quote($old));
            }
        }
    }

    /** @return array{tables:int,rows:int} */
    private static function dump(callable $write): array {
        $tables = self::tables();
        $write(self::MAGIC . "\n");
        $write('-- app: ' . self::appVersion() . "\n");
        $write('-- created: ' . date('Y-m-d H:i:s') . "\n");
        $write('-- tables: ' . implode(',', $tables) . "\n\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $rows = 0;
        foreach ($tables as $t) {
            $q = Migrator::ident($t);
            $create = DB::getRow("SHOW CREATE TABLE {$q}") ?: [];
            $sql = (string)($create['Create Table'] ?? (array_values($create)[1] ?? ''));
            if ($sql === '') {
                throw new RuntimeException("ساختار جدول {$t} خوانده نشد.");
            }
            $write("DROP TABLE IF EXISTS {$q};\n{$sql};\n\n");
            $rows += self::dumpRows($t, $write);
            $write("\n");
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n" . self::END . "\n");
        return ['tables' => count($tables), 'rows' => $rows];
    }

    /** @return string[] ستون‌های کلید اصلی به ترتیب */
    private static function primaryKey(string $table): array {
        $rows = DB::getAll(
            "SELECT COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = 'PRIMARY' ORDER BY SEQ_IN_INDEX",
            [':t' => $table]
        );
        return array_map(fn($r) => (string)$r['c'], $rows);
    }

    private static function dumpRows(string $table, callable $write): int {
        $q = Migrator::ident($table);
        $pk = self::primaryKey($table);
        $keyset = false;
        $order = '';
        if ($pk) {
            $order = ' ORDER BY ' . implode(', ', array_map([Migrator::class, 'ident'], $pk));
            $info = count($pk) === 1 ? Migrator::columnInfo($table, $pk[0]) : null;
            $keyset = $info !== null && stripos($info['type'], 'int') !== false;
        }

        $count = 0;
        $offset = 0;
        $last = null;
        while (true) {
            if ($keyset) {
                $kq = Migrator::ident($pk[0]);
                $sql = "SELECT * FROM {$q}" . ($last !== null ? " WHERE {$kq} > " . (int)$last : '') . " ORDER BY {$kq} LIMIT " . self::ROWS_PER_QUERY;
            } else {
                $sql = "SELECT * FROM {$q}{$order} LIMIT " . self::ROWS_PER_QUERY . " OFFSET {$offset}";
            }
            $rows = DB::getAll($sql);
            if (!$rows) {
                break;
            }
            $head = "INSERT INTO {$q} (" . implode(', ', array_map([Migrator::class, 'ident'], array_keys($rows[0]))) . ") VALUES\n";
            $vals = [];
            $size = 0;
            foreach ($rows as $r) {
                $v = '(' . implode(', ', array_map(fn($x) => self::literal($x), array_values($r))) . ')';
                $vals[] = $v;
                $size += strlen($v);
                if ($size > self::MAX_STATEMENT_BYTES) {   // دستور از max_allowed_packet بزرگ‌تر نشود
                    $write($head . implode(",\n", $vals) . ";\n");
                    $vals = [];
                    $size = 0;
                }
            }
            if ($vals) {
                $write($head . implode(",\n", $vals) . ";\n");
            }
            $count += count($rows);
            if ($keyset) {
                $last = end($rows)[$pk[0]];
            } else {
                $offset += self::ROWS_PER_QUERY;
            }
            if (count($rows) < self::ROWS_PER_QUERY) {
                break;
            }
        }
        return $count;
    }

    /** مقدار PHP ← لیترال SQL (رشته‌های غیر UTF-8 به‌صورت hex). */
    private static function literal($v): string {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_int($v)) {
            return (string)$v;
        }
        if (is_float($v)) {
            return is_finite($v) ? (string)$v : 'NULL';
        }
        $s = (string)$v;
        if ($s === '') {
            return "''";
        }
        if (!mb_check_encoding($s, 'UTF-8')) {
            return '0x' . bin2hex($s);
        }
        return DB::quote($s);
    }

    /* ------------------------------------------------------------------ */
    /*  پشتیبان روزانهٔ خودکار (cron یا اجرای تنبل)                          */
    /* ------------------------------------------------------------------ */

    /** هر چند ثانیه یک‌بار (حداکثر) در درخواست‌های عادی «سررسید» بررسی می‌شود. */
    private const LAZY_CHECK_INTERVAL = 600;
    /** بعد از شکست، تا این مدت دوباره تلاش نمی‌شود (پشت‌سرهم شکست نخورد). */
    private const LAZY_RETRY_AFTER_FAIL = 3600;

    /** @return array{enabled:bool,keep:int,hour:int} */
    public static function dailySettings(): array {
        return [
            'enabled' => (string)Setting::get('Backup Daily Enabled') === '1',
            'keep' => max(1, min(60, (int)Setting::get('Backup Keep Daily'))),
            'hour' => max(0, min(23, (int)Setting::get('Backup Daily Hour'))),
        ];
    }

    /** آغاز «بازهٔ امروز» (امروز ساعت $hour). */
    public static function slotStart(int $now, int $hour): int {
        return (int)mktime($hour, 0, 0, (int)date('n', $now), (int)date('j', $now), (int)date('Y', $now));
    }

    /** پشتیبان روزانه سررسید دارد؟ ساعت امروز رسیده و از آن ساعت هنوز پشتیبان روزانه‌ای ساخته نشده. */
    public static function isDue(int $now, int $hour, ?int $lastDailyAt): bool {
        $slot = self::slotStart($now, $hour);
        return $now >= $slot && ($lastDailyAt === null || $lastDailyAt < $slot);
    }

    public static function lastDailyAt(): ?int {
        $r = DB::getRow("SELECT MAX(created_at) AS t FROM " . self::tbl() . " WHERE kind = 'daily'");
        return isset($r['t']) ? (int)$r['t'] : null;
    }

    private static function stateFile(): string {
        global $CFG;
        return rtrim((string)$CFG->dataroot, '/\\') . '/tmp/backup_daily.json';
    }

    /** @return array{next_check?:int,last_run?:int,last_ok?:bool,last_message?:string} */
    public static function dailyState(): array {
        $j = json_decode((string)@file_get_contents(self::stateFile()), true);
        return is_array($j) ? $j : [];
    }

    private static function saveDailyState(array $patch): void {
        $f = self::stateFile();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        @file_put_contents($f, json_encode($patch + self::dailyState(), JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * ساخت پشتیبان روزانه و پاک‌سازی نسخه‌های قدیمی (فقط نوع daily) به تعداد «نگه‌داری».
     * @param bool $force اگر true باشد، خاموش‌بودن یا سررسید‌نبودن نادیده گرفته می‌شود (cron --force).
     * @return array{ok:bool,ran:bool,message:string}
     */
    public static function runDaily(bool $force = false, ?int $now = null): array {
        $now ??= time();
        $set = self::dailySettings();
        if (!$force) {
            if (!$set['enabled']) {
                return ['ok' => true, 'ran' => false, 'message' => 'پشتیبان روزانه خاموش است.'];
            }
            if (!self::isDue($now, $set['hour'], self::lastDailyAt())) {
                return ['ok' => true, 'ran' => false, 'message' => 'پشتیبان امروز ساخته شده یا هنوز ساعتش نرسیده است.'];
            }
        }
        $res = self::create('daily', null, 'پشتیبان روزانهٔ خودکار');
        if ($res['ok']) {
            $removed = self::pruneDaily($set['keep']);
            $res['message'] .= $removed > 0 ? " ({$removed} پشتیبان روزانهٔ قدیمی پاک شد.)" : '';
        }
        self::saveDailyState(['last_run' => $now, 'last_ok' => $res['ok'], 'last_message' => $res['message']]);
        if (!$res['ok']) {
            Logger::error('پشتیبان روزانه ناموفق: ' . $res['message'], 'Backup::runDaily');
        }
        return ['ok' => $res['ok'], 'ran' => true, 'message' => $res['message']];
    }

    /** از پشتیبان‌های daily فقط $keep مورد آخر می‌ماند. @return int تعداد پاک‌شده */
    public static function pruneDaily(int $keep): int {
        $keep = max(1, $keep);
        $old = DB::getAll("SELECT id FROM " . self::tbl() . " WHERE kind = 'daily' ORDER BY created_at DESC, id DESC LIMIT 1000 OFFSET " . $keep);
        $n = 0;
        foreach ($old as $r) {
            if (self::delete((int)$r['id'])['ok']) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * اجرای تنبل: در هر درخواست فقط خواندن یک فایل کوچک؛ اگر سررسید رسیده باشد، ساخت پشتیبان «بعد از ارسال پاسخ»
     * (با fastcgi_finish_request اگر موجود باشد) تا کاربر منتظر نماند. cron مطمئن‌تر است و می‌تواند هم‌زمان فعال باشد.
     */
    public static function scheduleLazy(): void {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $st = self::dailyState();
        if ((int)($st['next_check'] ?? 0) > time()) {
            return;
        }
        register_shutdown_function(static function (): void {
            try {
                self::lazyRun();
            } catch (Throwable $e) {
                Logger::exception($e, 'Backup::lazy');
            }
        });
    }

    private static function lazyRun(): void {
        $now = time();
        // اول زمان بررسی بعدی را ثبت می‌کنیم تا درخواست‌های هم‌زمان همین کار را تکرار نکنند.
        self::saveDailyState(['next_check' => $now + self::LAZY_CHECK_INTERVAL]);
        $set = self::dailySettings();
        if (!$set['enabled'] || !self::isDue($now, $set['hour'], self::lastDailyAt())) {
            return;
        }
        if (class_exists('SessionLock', false)) {
            SessionLock::release();   // پشتیبان‌گیری نباید قفل سشن کاربر را نگه دارد
        }
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        @ignore_user_abort(true);
        $res = self::runDaily();
        if ($res['ran'] && !$res['ok']) {
            self::saveDailyState(['next_check' => time() + self::LAZY_RETRY_AFTER_FAIL]);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  اعتبارسنجی، حذف، پاک‌سازی                                          */
    /* ------------------------------------------------------------------ */

    /** @return array{ok:bool,message:string} فایل هست، اندازه و checksum با ثبت‌شده می‌خواند؟ */
    public static function verify(array $row): array {
        try {
            $path = self::path($row);
        } catch (RuntimeException $e) {
            return self::fail($e->getMessage());
        }
        clearstatcache(true, $path);   // اندازهٔ تازه، نه مقدار کش‌شدهٔ همین درخواست
        if (!is_file($path) || !is_readable($path)) {
            return self::fail('فایل پشتیبان روی دیسک پیدا نشد.');
        }
        if ((int)filesize($path) !== (int)$row['size_bytes']) {
            return self::fail('اندازهٔ فایل پشتیبان با مقدار ثبت‌شده فرق دارد (ناقص یا دست‌خورده).');
        }
        if (!hash_equals((string)$row['sha256'], (string)hash_file('sha256', $path))) {
            return self::fail('checksum فایل پشتیبان نمی‌خواند (فایل خراب یا دست‌خورده است).');
        }
        return ['ok' => true, 'message' => 'فایل پشتیبان سالم است.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function delete(int $id): array {
        $row = self::find($id);
        if (!$row) {
            return self::fail('این پشتیبان پیدا نشد.');
        }
        try {
            $path = self::path($row);
            if (is_file($path) && !@unlink($path)) {
                return self::fail('حذف فایل پشتیبان از دیسک ممکن نشد (مجوز پوشه را بررسی کن).');
            }
        } catch (RuntimeException $e) {
            // نام نامعتبر: فقط ردیف را پاک می‌کنیم، به هیچ فایلی دست نمی‌زنیم.
        }
        DB::query('DELETE FROM ' . self::tbl() . ' WHERE id = :id', [':id' => $id]);
        return ['ok' => true, 'message' => 'پشتیبان حذف شد.'];
    }

    /** فقط پشتیبان‌های خودکارِ «پیش از بازیابی» و «پیش از آپدیت» قدیمی را پاک می‌کند (هر نوع جدا)؛ به پشتیبان دستی و روزانه دست نمی‌زند. */
    public static function prune(): int {
        $n = 0;
        foreach (['pre_restore', 'pre_update'] as $kind) {
            $old = DB::getAll(
                "SELECT id FROM " . self::tbl() . " WHERE kind = '" . $kind . "' ORDER BY id DESC LIMIT 1000 OFFSET " . self::KEEP_SAFETY
            );
            foreach ($old as $r) {
                if (self::delete((int)$r['id'])['ok']) {
                    $n++;
                }
            }
        }
        return $n;
    }

    /* ------------------------------------------------------------------ */
    /*  بازیابی                                                            */
    /* ------------------------------------------------------------------ */

    /** @return array{ok:bool,message:string} */
    public static function restore(int $id, ?int $userId = null): array {
        $row = self::find($id);
        if (!$row) {
            return self::fail('این پشتیبان پیدا نشد.');
        }
        $check = self::verify($row);
        if (!$check['ok']) {
            return self::fail('بازیابی انجام نشد: ' . $check['message']);
        }
        $current = self::appVersion();
        if ($row['app_version'] !== '' && version_compare((string)$row['app_version'], $current, '>')) {
            return self::fail("این پشتیبان با نسخهٔ {$row['app_version']} ساخته شده و از نسخهٔ فعلی ({$current}) جدیدتر است؛ ابتدا برنامه را به‌روز کن.");
        }
        @set_time_limit(0);
        @ignore_user_abort(true);

        // پشتیبان ایمنی از وضعیت فعلی؛ اگر ساخته نشود بازیابی شروع نمی‌شود.
        $safety = self::create('pre_restore', $userId, 'پیش از بازیابی پشتیبان #' . $id);
        if (!$safety['ok']) {
            return self::fail('بازیابی انجام نشد چون پشتیبان ایمنیِ پیش از آن ساخته نشد: ' . $safety['message']);
        }

        $lock = self::lock();
        if (!$lock) {
            return self::fail('پشتیبان‌گیری یا بازیابی دیگری در حال اجراست؛ کمی بعد دوباره تلاش کن.');
        }
        try {
            $statements = self::applyFile($row);
        } catch (Throwable $e) {
            Logger::exception($e, 'Backup::restore');
            $rolledBack = false;
            try {
                $srow = self::find((int)$safety['id']);
                if ($srow) {
                    self::applyFile($srow);
                    $rolledBack = true;
                }
            } catch (Throwable $e2) {
                Logger::exception($e2, 'Backup::restore rollback');
            }
            self::refreshAfterRestore();
            return self::fail('بازیابی ناموفق بود: ' . $e->getMessage() . ' — ' . ($rolledBack
                ? 'دیتابیس به وضعیت پیش از بازیابی برگشت.'
                : 'برگشت خودکار هم کامل نشد؛ پشتیبان «' . ($safety['file'] ?? '') . '» را دستی بازیابی کن.'));
        } finally {
            self::unlock($lock);
        }

        DB::query('UPDATE ' . self::tbl() . ' SET restored_at = :t WHERE id = :id', [':t' => time(), ':id' => $id]);
        self::refreshAfterRestore();
        Logger::warning('پشتیبان #' . $id . ' (' . $row['filename'] . ') بازیابی شد؛ کاربر ' . ($userId ?? 0) . '؛ ' . $statements . ' دستور.', 'Backup::restore');
        return ['ok' => true, 'message' => 'پشتیبان بازیابی شد (' . $statements . ' دستور). نسخهٔ ایمنیِ وضعیت قبلی هم نگه داشته شد.'];
    }

    /** بعد از بازیابی: مهاجرت‌های نسخهٔ فعلی را روی داده‌های برگشته اجرا می‌کند و کش‌ها را پاک می‌کند. */
    private static function refreshAfterRestore(): void {
        try {
            Migrator::forgetState();
            Migrator::createMissingTables();
            $res = Migrator::run();
            if ($res['error'] === null) {
                Migrator::markCurrent();
            } else {
                Logger::error($res['error'], 'Backup::refreshAfterRestore');
            }
        } catch (Throwable $e) {
            Logger::exception($e, 'Backup::refreshAfterRestore');
        }
        if (class_exists('Setting')) {
            Setting::flushCache();
        }
        if (class_exists('Permissions')) {
            Permissions::flush();
        }
    }

    /** @return int تعداد دستورهای اجراشده */
    private static function applyFile(array $row): int {
        $path = self::path($row);
        $gz = str_ends_with($path, '.gz');
        $h = $gz ? @gzopen($path, 'rb') : @fopen($path, 'rb');
        if (!$h) {
            throw new RuntimeException('فایل پشتیبان باز نشد.');
        }
        $oldMode = (string)(DB::getRow('SELECT @@SESSION.sql_mode AS m')['m'] ?? '');
        DB::query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
        DB::query('SET FOREIGN_KEY_CHECKS = 0');
        try {
            return self::import($h, $gz);
        } finally {
            $gz ? @gzclose($h) : @fclose($h);
            try {
                DB::query('SET FOREIGN_KEY_CHECKS = 1');
                DB::query('SET SESSION sql_mode = ' . DB::quote($oldMode));
            } catch (Throwable $ignored) {
                // اتصال قطع شده؛ تنظیم نشستِ بسته‌شده اهمیتی ندارد.
            }
        }
    }

    /**
     * دستورها را یکی‌یکی از فایل می‌خواند (بدون بارگذاری کل فایل در حافظه) و فقط دستورهای شناخته‌شده را اجرا می‌کند.
     * @param resource $h
     */
    private static function import($h, bool $gz): int {
        $gets = $gz ? 'gzgets' : 'fgets';
        $buf = '';
        $quote = '';
        $first = true;
        $sawEnd = false;
        $allowed = null;
        $n = 0;

        while (($line = $gets($h)) !== false) {
            if ($buf === '' && $quote === '') {
                $t = trim($line);
                if ($t === '') {
                    continue;
                }
                if ($first) {
                    if ($t !== self::MAGIC) {
                        throw new RuntimeException('این فایل، پشتیبان کلاسیار نیست.');
                    }
                    $first = false;
                    continue;
                }
                if (str_starts_with($t, '--')) {
                    if (str_starts_with($t, '-- tables: ')) {
                        $allowed = array_filter(explode(',', substr($t, 11)), fn($x) => $x !== '');
                        foreach ($allowed as $a) {
                            if (!preg_match('/^[A-Za-z0-9_]+$/', $a) || $a === self::tableName()) {
                                throw new RuntimeException('فهرست جدول‌های پشتیبان نامعتبر است.');
                            }
                        }
                    } elseif ($t === self::END) {
                        $sawEnd = true;
                    }
                    continue;
                }
            }
            $buf .= $line;
            $len = strlen($line);
            for ($i = 0; $i < $len; $i++) {
                $c = $line[$i];
                if ($quote !== '') {
                    if ($c === '\\' && $quote !== '`') {
                        $i++;
                    } elseif ($c === $quote) {
                        if (($line[$i + 1] ?? '') === $quote) {
                            $i++;
                        } else {
                            $quote = '';
                        }
                    }
                } elseif ($c === "'" || $c === '"' || $c === '`') {
                    $quote = $c;
                }
            }
            if ($quote === '' && substr(rtrim($buf), -1) === ';') {
                self::execute(rtrim(rtrim($buf), ';'), $allowed);
                $buf = '';
                $n++;
            }
        }
        if ($first) {
            throw new RuntimeException('فایل پشتیبان خالی است.');
        }
        if (!$sawEnd || trim($buf) !== '') {
            throw new RuntimeException('فایل پشتیبان ناقص است (پایان فایل پیدا نشد).');
        }
        return $n;
    }

    /** فقط SET های امن و DROP/CREATE/INSERT روی جدول‌های اعلام‌شده در سرفایل. */
    private static function execute(string $stmt, ?array $allowed): void {
        $stmt = trim($stmt);
        if (preg_match('/^SET (?:NAMES utf8mb4|FOREIGN_KEY_CHECKS=[01]|SQL_MODE=\'NO_AUTO_VALUE_ON_ZERO\')$/i', $stmt)) {
            DB::query($stmt);
            return;
        }
        if (!preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([A-Za-z0-9_]+)`/', $stmt, $m)
            || $allowed === null || !in_array($m[2], $allowed, true)) {
            throw new RuntimeException('فایل پشتیبان دستور غیرمجاز دارد؛ اجرا نشد.');
        }
        try {
            DB::query($stmt);
        } catch (PDOException $e) {
            throw new RuntimeException("خطای دیتابیس هنگام اجرای {$m[1]} روی {$m[2]}: " . $e->getMessage(), 0, $e);
        }
    }
}
