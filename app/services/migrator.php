<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * ساخت جدول‌ها و اجرای مهاجرت‌های دیتابیس.
 *
 *   app/schema/schema.sql      ساختار پایه‌ی همه‌ی جدول‌ها (فقط جدول‌های ناموجود ساخته می‌شوند)
 *   app/migrations/NNN_*.php   مهاجرت‌های بعدی؛ تابعی که ساخته می‌شود (باید idempotent باشد)
 *   app/migrations/NNN_*.sql   مهاجرت ساده‌ی SQL (چند دستور با ; جدا شده)
 *
 * مهاجرت‌های اجراشده در جدول schema_migrations ثبت می‌شوند و فقط یک‌بار اجرا می‌شوند.
 */
class Migrator {
    public const TABLE = 'schema_migrations';

    /* ------------------------------------------------------------------ */
    /*  مسیرها                                                              */
    /* ------------------------------------------------------------------ */

    public static function migrationsDir(): string {
        return __DIR__ . '/../migrations';
    }

    public static function schemaFile(): string {
        return __DIR__ . '/../schema/schema.sql';
    }

    /** @return string[] نام فایل‌های مهاجرت، به ترتیب شماره */
    public static function files(): array {
        $names = [];
        foreach (glob(self::migrationsDir() . '/*') ?: [] as $path) {
            $base = basename($path);
            if (preg_match('/^\d{3,}_[A-Za-z0-9_\-]+\.(php|sql)$/', $base)) {
                $names[] = $base;
            }
        }
        sort($names, SORT_STRING);
        return $names;
    }

    /* ------------------------------------------------------------------ */
    /*  ابزارهای دیتابیس                                                    */
    /* ------------------------------------------------------------------ */

    public static function ident(string $name): string {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new InvalidArgumentException('Invalid identifier: ' . $name);
        }
        return '`' . $name . '`';
    }

    public static function tableExists(string $table): bool {
        return (bool)DB::getRow(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1',
            [':t' => $table]
        );
    }

    /** @return array{key:string,extra:string,type:string}|null */
    public static function columnInfo(string $table, string $column): ?array {
        $row = DB::getRow(
            'SELECT COLUMN_KEY AS ckey, EXTRA AS extra, COLUMN_TYPE AS ctype FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
            [':t' => $table, ':c' => $column]
        );
        return $row ? ['key' => (string)$row['ckey'], 'extra' => (string)$row['extra'], 'type' => (string)$row['ctype']] : null;
    }

    public static function indexExists(string $table, string $index): bool {
        return (bool)DB::getRow(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i LIMIT 1',
            [':t' => $table, ':i' => $index]
        );
    }

    /* ------------------------------------------------------------------ */
    /*  تجزیه‌ی SQL                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * متن SQL را به دستورها تقسیم می‌کند (با احترام به رشته‌ها و کامنت‌ها).
     * دستورهای تنظیمیِ دامپ phpMyAdmin (START TRANSACTION، COMMIT، SET SQL_MODE …) حذف می‌شوند.
     * @return string[]
     */
    public static function splitSql(string $sql): array {
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);
        $len = strlen($sql);
        $statements = [];
        $buf = '';
        $quote = '';

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $n = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($quote !== '') {
                $buf .= $c;
                if ($c === '\\' && $quote !== '`' && $i + 1 < $len) {   // escape داخل رشته
                    $buf .= $sql[++$i];
                } elseif ($c === $quote) {
                    if ($n === $quote) {                                  // '' داخل رشته
                        $buf .= $sql[++$i];
                    } else {
                        $quote = '';
                    }
                }
                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $buf .= $c;
            } elseif ($c === '-' && $n === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                $nl = strpos($sql, "\n", $i);
                $i = $nl === false ? $len : $nl;
                $buf .= "\n";
            } elseif ($c === '#') {
                $nl = strpos($sql, "\n", $i);
                $i = $nl === false ? $len : $nl;
                $buf .= "\n";
            } elseif ($c === '/' && $n === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
                $buf .= ' ';
            } elseif ($c === ';') {
                self::pushStatement($statements, $buf);
                $buf = '';
            } else {
                $buf .= $c;
            }
        }
        self::pushStatement($statements, $buf);
        return $statements;
    }

    private static function pushStatement(array &$list, string $stmt): void {
        $stmt = trim($stmt);
        if ($stmt === '') {
            return;
        }
        if (preg_match('/^(START\s+TRANSACTION|COMMIT|SET\s+(SQL_MODE|time_zone|NAMES|@))/i', $stmt)) {
            return;
        }
        $list[] = $stmt;
    }

    /** @return array{creates:array<string,string>,alters:array<string,string[]>} ساختار از schema.sql به تفکیک جدول */
    public static function parseSchema(?string $sql = null): array {
        $sql = $sql ?? (string)file_get_contents(self::schemaFile());
        $creates = [];
        $alters = [];
        foreach (self::splitSql($sql) as $stmt) {
            if (preg_match('/^CREATE\s+TABLE\s+`(\w+)`/i', $stmt, $m)) {
                $creates[$m[1]] = $stmt;
            } elseif (preg_match('/^ALTER\s+TABLE\s+`(\w+)`/i', $stmt, $m)) {
                $alters[$m[1]][] = $stmt;
            }
        }
        return ['creates' => $creates, 'alters' => $alters];
    }

    /* ------------------------------------------------------------------ */
    /*  ساخت جدول‌های ناموجود                                              */
    /* ------------------------------------------------------------------ */

    /** @return string[] نام جدول‌های ساخته‌شده */
    public static function missingTables(): array {
        $missing = [];
        foreach (array_keys(self::parseSchema()['creates']) as $table) {
            if (!self::tableExists(self::actualName($table))) {
                $missing[] = $table;
            }
        }
        return $missing;
    }

    /** schema.sql با نام‌های پیش‌فرض نوشته شده؛ اگر config نام دیگری داده باشد همان استفاده می‌شود. */
    private static function actualName(string $table): string {
        global $CFG;
        return (string)($CFG->{$table . 'table'} ?? $table);
    }

    /** @return string[] */
    public static function createMissingTables(): array {
        $schema = self::parseSchema();
        $missing = self::missingTables();
        if (!$missing) {
            return [];
        }

        DB::query('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($missing as $table) {
                DB::query($schema['creates'][$table]);
            }
            // اول همهٔ ایندکس‌ها و AUTO_INCREMENTها، بعد کلیدهای خارجی؛ وگرنه کلید خارجیِ یک جدول
            // ممکن است پیش از ساخته‌شدن کلید اصلیِ جدول مرجع اجرا شود (روی MariaDB خطای 1822).
            foreach ([false, true] as $foreignKeyPass) {
                foreach ($missing as $table) {
                    foreach ($schema['alters'][$table] ?? [] as $stmt) {
                        if ((bool)preg_match('/\bADD\s+CONSTRAINT\b/i', $stmt) === $foreignKeyPass) {
                            DB::query($stmt);
                        }
                    }
                }
            }
        } finally {
            DB::query('SET FOREIGN_KEY_CHECKS = 1');
        }
        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /*  مهاجرت‌ها                                                           */
    /* ------------------------------------------------------------------ */

    public static function ensureTable(): void {
        DB::query('CREATE TABLE IF NOT EXISTS ' . self::ident(self::TABLE) . ' (
            `name` VARCHAR(190) NOT NULL,
            `applied_at` INT NOT NULL,
            PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return string[] */
    public static function applied(): array {
        self::ensureTable();
        return array_map(fn($r) => (string)$r['name'], DB::getAll('SELECT `name` FROM ' . self::ident(self::TABLE)));
    }

    /** @return string[] */
    public static function pending(): array {
        return array_values(array_diff(self::files(), self::applied()));
    }

    /**
     * مهاجرت‌های اجرانشده را به ترتیب اجرا می‌کند؛ با اولین خطا می‌ایستد.
     * @return array{applied:string[],error:?string}
     */
    public static function run(): array {
        $done = [];
        foreach (self::pending() as $file) {
            try {
                self::runFile($file);
            } catch (Throwable $e) {
                return ['applied' => $done, 'error' => $file . ': ' . $e->getMessage()];
            }
            DB::query('INSERT INTO ' . self::ident(self::TABLE) . ' (`name`, `applied_at`) VALUES (:n, :t)', [':n' => $file, ':t' => time()]);
            $done[] = $file;
        }
        return ['applied' => $done, 'error' => null];
    }

    private static function runFile(string $file): void {
        $path = self::migrationsDir() . '/' . $file;
        if (substr($file, -4) === '.sql') {
            foreach (self::splitSql((string)file_get_contents($path)) as $stmt) {
                DB::query($stmt);
            }
            return;
        }
        $fn = require $path;
        if (!is_callable($fn)) {
            throw new RuntimeException('migration file must return a callable');
        }
        $fn();
    }

    /* ------------------------------------------------------------------ */
    /*  اجرای خودکار                                                        */
    /* ------------------------------------------------------------------ */

    /** امضای وضعیت کد: با آپدیت یا افزودن مهاجرت عوض می‌شود. */
    public static function signature(): string {
        $version = '0';
        $vf = __DIR__ . '/../version.json';
        if (is_file($vf)) {
            $j = json_decode((string)file_get_contents($vf), true);
            $version = (string)($j['version'] ?? '0');
        }
        $schemaHash = is_file(self::schemaFile()) ? md5_file(self::schemaFile()) : '';
        return $version . '|' . md5(implode(',', self::files()) . '|' . $schemaHash);
    }

    private static function stateFile(): string {
        global $CFG;
        return rtrim((string)$CFG->dataroot, '/\\') . '/tmp/schema_state.json';
    }

    public static function isCurrent(): bool {
        $f = self::stateFile();
        if (!is_file($f)) {
            return false;
        }
        $state = json_decode((string)@file_get_contents($f), true);
        return is_array($state) && ($state['sig'] ?? '') === self::signature();
    }

    public static function markCurrent(): void {
        $f = self::stateFile();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        @file_put_contents($f, json_encode(['sig' => self::signature(), 'time' => time()]), LOCK_EX);
    }

    public static function forgetState(): void {
        @unlink(self::stateFile());
    }

    private static function failureFile(): string {
        global $CFG;
        return rtrim((string)$CFG->dataroot, '/\\') . '/tmp/schema_failure.json';
    }

    /** آخرین شکست مهاجرت برای همین نسخه‌ی کد (برای نمایش به مدیر)، یا null. */
    public static function lastFailure(): ?array {
        $f = json_decode((string)@file_get_contents(self::failureFile()), true);
        return (is_array($f) && ($f['sig'] ?? '') === self::signature()) ? $f : null;
    }

    /**
     * اگر نسخه‌ی کد با وضعیت ثبت‌شده فرق دارد، جدول‌های ناموجود را می‌سازد و مهاجرت‌ها را اجرا می‌کند.
     * در حالت عادی فقط خواندن یک فایل کوچک است. اگر مهاجرتی شکست بخورد، سایت از کار نمی‌افتد؛
     * خطا ثبت می‌شود (و به مدیر نشان داده می‌شود) و تلاش بعدی حداقل ۵ دقیقه بعد است.
     * @throws RuntimeException اگر مهاجرتی شکست بخورد
     */
    public static function ensureCurrent(): void {
        global $CFG;
        if (empty($CFG->automigrate) || self::isCurrent()) {
            return;
        }
        $failed = self::lastFailure();
        if ($failed && (time() - (int)($failed['time'] ?? 0)) < 300) {
            return;
        }

        $lockPath = rtrim((string)$CFG->dataroot, '/\\') . '/tmp/migrate.lock';
        if (!is_dir(dirname($lockPath))) {
            @mkdir(dirname($lockPath), 0775, true);
        }
        $lock = @fopen($lockPath, 'c');
        if ($lock) {
            flock($lock, LOCK_EX);   // درخواست‌های هم‌زمان منتظر اولی می‌مانند
        }
        try {
            if (self::isCurrent()) {
                return;
            }
            try {
                self::createMissingTables();
                $result = self::run();
                if ($result['error'] !== null) {
                    throw new RuntimeException($result['error']);
                }
            } catch (Throwable $e) {
                @file_put_contents(self::failureFile(), json_encode(['sig' => self::signature(), 'time' => time(), 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE), LOCK_EX);
                throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
            }
            @unlink(self::failureFile());
            self::markCurrent();
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /*  تعمیرها (توسط مهاجرت‌ها و صفحه‌ی «سلامت سامانه»)                   */
    /* ------------------------------------------------------------------ */

    /** @return string[] جدول‌هایی که ستون id آن‌ها PRIMARY KEY + AUTO_INCREMENT نیست. */
    public static function brokenIdTables(): array {
        global $CFG;
        $broken = [];
        foreach (self::configuredTables() as $table) {
            if (!self::tableExists($table)) {
                continue;
            }
            $info = self::columnInfo($table, 'id');
            if ($info && (stripos($info['extra'], 'auto_increment') === false || $info['key'] !== 'PRI')) {
                $broken[] = $table;
            }
        }
        return $broken;
    }

    /** @return string[] نام واقعی جدول‌های برنامه (به‌جز جدول مهاجرت‌ها) */
    public static function configuredTables(): array {
        global $CFG;
        $tables = [];
        foreach (array_keys(self::parseSchema()['creates']) as $t) {
            $tables[] = self::actualName($t);
        }
        return $tables;
    }

    /**
     * ستون id را PRIMARY KEY + AUTO_INCREMENT می‌کند (مشکل ایمپورت ناقص).
     * ردیف‌هایی که id=0 گرفته‌اند شناسه‌ی تازه می‌گیرند.
     * @return string توضیح کار انجام‌شده
     */
    public static function repairAutoIncrement(string $table): string {
        $t = self::ident($table);
        $info = self::columnInfo($table, 'id');
        if (!$info) {
            return 'ستون id وجود ندارد؛ رد شد.';
        }
        $isAuto = stripos($info['extra'], 'auto_increment') !== false;
        if ($isAuto && $info['key'] === 'PRI') {
            return 'سالم است.';
        }

        // ردیف‌های id=0 → شناسه‌ی جدید
        $zero = (int)(DB::getRow("SELECT COUNT(*) AS c FROM {$t} WHERE `id` = 0")['c'] ?? 0);
        if ($zero > 0) {
            $max = (int)(DB::getRow("SELECT COALESCE(MAX(`id`), 0) AS m FROM {$t}")['m'] ?? 0);
            for ($i = 0; $i < $zero; $i++) {
                DB::query("UPDATE {$t} SET `id` = :n WHERE `id` = 0 LIMIT 1", [':n' => ++$max]);
            }
        }

        $dup = DB::getRow("SELECT `id`, COUNT(*) AS c FROM {$t} GROUP BY `id` HAVING c > 1 LIMIT 1");
        if ($dup) {
            throw new RuntimeException("جدول {$table} شناسه‌ی تکراری دارد (id={$dup['id']}) و خودکار تعمیر نمی‌شود.");
        }

        if ($info['key'] !== 'PRI') {
            $hasPrimary = (bool)DB::getRow(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = \'PRIMARY\' LIMIT 1',
                [':t' => $table]
            );
            if ($hasPrimary) {
                throw new RuntimeException("جدول {$table} کلید اصلی دیگری دارد؛ خودکار تعمیر نمی‌شود.");
            }
            DB::query("ALTER TABLE {$t} ADD PRIMARY KEY (`id`)");
        }
        DB::query("ALTER TABLE {$t} MODIFY `id` INT(11) NOT NULL AUTO_INCREMENT");
        return 'AUTO_INCREMENT برای ستون id درست شد.' . ($zero ? " ({$zero} ردیف با id=0 شناسه‌ی تازه گرفتند.)" : '');
    }

    /**
     * کلید یکتای $column روی $table را می‌سازد، مگر اینکه ردیف تکراری باشد.
     * @return string وضعیت: exists | created | skipped:<دلیل> | no_column
     */
    public static function ensureUniqueKey(string $table, string $keyName, string $column): string {
        if (!self::tableExists($table) || !self::columnInfo($table, $column)) {
            return 'no_column';
        }
        if (self::indexExists($table, $keyName)) {
            return 'exists';
        }
        $t = self::ident($table);
        $c = self::ident($column);
        $dup = DB::getRow("SELECT {$c} AS v, COUNT(*) AS n FROM {$t} GROUP BY {$c} HAVING n > 1 LIMIT 1");
        if ($dup) {
            return 'skipped:duplicate ' . $column . '=' . $dup['v'];
        }
        DB::query("ALTER TABLE {$t} ADD UNIQUE KEY " . self::ident($keyName) . " ({$c})");
        return 'created';
    }
}
