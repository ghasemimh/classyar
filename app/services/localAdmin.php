<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/throttle.php';

/**
 * ادمین اضطراری محلی (3.9.0، فاز ۱): ورود مدیر در زمان قطعی یا خاموشی مودل.
 *
 * طراحی امنیتی:
 *  - پیش‌فرض خاموش است؛ در حالت «off» مسیر /login/emergency اصلاً وجود ندارد (۴۰۴).
 *  - رمز محلیِ یک «مدیر موجود» است (users.id با نقش admin)، نه حساب جدا؛ نقش و تعلیق در هر ورود و هر درخواست از دیتابیس خوانده می‌شود.
 *  - ساخت/تغییر رمز و روشن/خاموش‌کردن فقط از خط فرمان (tools/local-admin.php) است؛ پس یک سشن لو رفتهٔ وب نمی‌تواند در پشتی بسازد.
 *  - رمز با bcrypt (cost 12) ذخیره می‌شود؛ حداقل ۱۲ نویسه و حداکثر ۷۲ بایت (محدودیت bcrypt، تا رمز بی‌صدا بریده نشود).
 *  - کاربر ناموجود هم همان هزینهٔ یک password_verify را می‌پردازد (جلوگیری از تشخیص نام‌کاربری با زمان)؛ همهٔ شکست‌ها یک پیام کلی دارند.
 *  - هر نام‌کاربری با LoginThrottle (۵ تلاش برای هر جفت کاربر+IP، سقف IP و سقف کاربر) و قفل ۱۵ دقیقه‌ای حساب بعد از ۱۰ رمز غلط محدود است.
 *  - فهرست اختیاری IP/CIDR مجاز؛ حالت «outage» فقط هنگام قطعی مودل (نشانهٔ تازهٔ شکست ورود یا نرسیدن به پورت مودل) کار می‌کند.
 *  - سشن اضطراری عمر کوتاه‌تری دارد و با خاموش‌شدن حالت، غیرفعال‌شدن، حذف یا تغییر رمز همان لحظه باطل می‌شود (Auth::refreshFromDatabase).
 *  - ورود موفق و ناموفق در لاگ (سطح هشدار) ثبت می‌شود.
 */
final class LocalAdmin {

    public const MODES = ['off', 'outage', 'always'];
    public const MIN_PASSWORD = 12;
    public const MAX_PASSWORD_BYTES = 72;
    public const MAX_FAILS = 10;
    public const LOCK_SECONDS = 900;
    public const DOWN_TTL = 600;
    private const BCRYPT_COST = 12;

    /** هشِ ساختگی (bcrypt با cost 12) برای کاربرِ ناموجود؛ فقط برای هم‌زمان‌کردن زمان پاسخ. */
    private const DUMMY_HASH = '$2y$12$l7HvWndtWDhkxTgD26bD0uMpcRJNZchoeC2kvl6fJHxEvXngwGoWS';

    /** رمزهای بدیهی که حتی با طول کافی رد می‌شوند. */
    private const WEAK = ['password1234', 'passw0rd1234', '123456789012', '1234567890123', 'qwertyuiop12', 'qwerty123456',
        'admin1234567', 'administrator', 'classyar1234', 'classyar12345', 'iloveyou1234', 'abcdefghijkl', 'abcd12345678'];

    /* ------------------------------------------------------------------ */
    /*  تنظیم‌ها                                                           */
    /* ------------------------------------------------------------------ */

    public static function table(): string {
        global $CFG;
        return Migrator::ident((string)($CFG->localadminstable ?? 'local_admins'));
    }

    public static function mode(): string {
        try {
            $m = (string)Setting::get('Emergency Login Mode');
        } catch (Throwable $e) {
            return 'off';
        }
        return in_array($m, self::MODES, true) ? $m : 'off';
    }

    /** @return array{0:bool,1:string} */
    public static function setMode(string $mode): array {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, self::MODES, true)) {
            return [false, 'حالت نامعتبر است؛ یکی از: ' . implode('، ', self::MODES)];
        }
        Setting::write('Emergency Login Mode', $mode);
        return [true, $mode];
    }

    /** @return int ثانیه */
    public static function sessionSeconds(): int {
        try {
            $min = (int)Setting::get('Emergency Session Minutes');
        } catch (Throwable $e) {
            $min = 60;
        }
        return max(10, min(480, $min > 0 ? $min : 60)) * 60;
    }

    /**
     * فهرست IP/CIDR را تجزیه می‌کند. تابع خالص.
     * @return array{0:string[],1:string[]} [معتبرها، نامعتبرها]
     */
    public static function parseRules(string $raw): array {
        $ok = [];
        $bad = [];
        foreach (preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $r) {
            if (self::ruleValid($r)) {
                $ok[] = strtolower($r);
            } else {
                $bad[] = $r;
            }
        }
        return [array_values(array_unique($ok)), $bad];
    }

    private static function ruleValid(string $rule): bool {
        if (strpos($rule, '/') === false) {
            return filter_var($rule, FILTER_VALIDATE_IP) !== false;
        }
        [$net, $bits] = explode('/', $rule, 2);
        $bin = @inet_pton($net);
        return $bin !== false && ctype_digit($bits) && (int)$bits <= strlen($bin) * 8;
    }

    /** @return string[] */
    public static function allowedIps(): array {
        try {
            return self::parseRules((string)Setting::get('Emergency Allowed IPs'))[0];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array{0:bool,1:string} */
    public static function setAllowedIps(string $raw): array {
        [$ok, $bad] = self::parseRules($raw);
        if ($bad) {
            return [false, 'نامعتبر: ' . implode('، ', $bad)];
        }
        $value = implode(', ', $ok);
        if (strlen($value) > 400) {
            return [false, 'فهرست بیش از حد بلند است (حداکثر ۴۰۰ نویسه).'];
        }
        Setting::write('Emergency Allowed IPs', $value);
        return [true, $value];
    }

    /** آیا $ip با یکی از قاعده‌ها می‌خواند؟ فهرست خالی = همه مجازند. تابع خالص. */
    public static function ipAllowed(string $ip, array $rules): bool {
        if (!$rules) {
            return true;
        }
        foreach ($rules as $rule) {
            if (self::ipMatches($ip, (string)$rule)) {
                return true;
            }
        }
        return false;
    }

    public static function ipMatches(string $ip, string $rule): bool {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        if (strpos($rule, '/') === false) {
            $r = @inet_pton($rule);
            return $r !== false && $r === $ipBin;
        }
        [$net, $bits] = explode('/', $rule, 2);
        $n = @inet_pton($net);
        if ($n === false || !ctype_digit($bits) || strlen($n) !== strlen($ipBin)) {
            return false;
        }
        $bits = (int)$bits;
        if ($bits > strlen($n) * 8) {
            return false;
        }
        $full = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($full > 0 && substr($n, 0, $full) !== substr($ipBin, 0, $full)) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($n[$full]) & $mask) === (ord($ipBin[$full]) & $mask);
    }

    /* ------------------------------------------------------------------ */
    /*  اعتبارسنجی رمز و نام‌کاربری                                        */
    /* ------------------------------------------------------------------ */

    public static function validUsername(string $username): bool {
        return (bool)preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/', $username);
    }

    /** null = رمز قابل قبول؛ وگرنه پیام فارسی. تابع خالص. */
    public static function passwordProblem(string $password, string $username = ''): ?string {
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return 'رمز حداکثر ۷۲ بایت (حدود ۳۶ حرف فارسی) می‌تواند باشد.';
        }
        if (mb_strlen($password, 'UTF-8') < self::MIN_PASSWORD) {
            return 'رمز باید دست‌کم ' . self::MIN_PASSWORD . ' نویسه باشد.';
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $password)) {
            return 'رمز نباید نویسهٔ کنترلی داشته باشد.';
        }
        if ($password !== trim($password)) {
            return 'رمز نباید با فاصله شروع یا تمام شود.';
        }
        $chars = preg_split('//u', $password, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count(array_unique($chars)) < 6) {
            return 'رمز بیش از حد ساده یا تکراری است (دست‌کم ۶ نویسهٔ متفاوت).';
        }
        $classes = (preg_match('/\p{L}/u', $password) ? 1 : 0) + (preg_match('/\p{N}/u', $password) ? 1 : 0)
            + (preg_match('/[^\p{L}\p{N}]/u', $password) ? 1 : 0);
        if ($classes < 2) {
            return 'رمز باید دست‌کم ترکیبی از دو نوع نویسه (حرف، عدد، نماد/فاصله) باشد.';
        }
        if ($username !== '' && stripos($password, $username) !== false) {
            return 'رمز نباید شامل نام کاربری باشد.';
        }
        if (in_array(strtolower($password), self::WEAK, true)) {
            return 'این رمز بسیار رایج است؛ رمز دیگری انتخاب کنید.';
        }
        return null;
    }

    public static function hash(string $password): string {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
    }

    /* ------------------------------------------------------------------ */
    /*  مدیریت حساب‌ها (از خط فرمان)                                       */
    /* ------------------------------------------------------------------ */

    /** @return array{0:bool,1:string} */
    public static function create(int $userId, string $username, string $password, ?int $by = null, ?int $now = null): array {
        global $CFG;
        $username = strtolower(trim($username));
        if (!self::validUsername($username)) {
            return [false, 'نام کاربری محلی باید ۳ تا ۳۲ نویسهٔ a-z، 0-9، نقطه، خط تیره یا زیرخط باشد و با حرف/عدد شروع شود.'];
        }
        if (($problem = self::passwordProblem($password, $username)) !== null) {
            return [false, $problem];
        }
        $u = $userId > 0 ? DB::getRow("SELECT id, role, suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1", [':id' => $userId]) : null;
        if (!$u) {
            return [false, 'کاربری با این شناسه در کلاسیار نیست.'];
        }
        if ((string)$u['role'] !== 'admin') {
            return [false, 'فقط برای کاربر با نقش «مدیر» می‌شود ورود اضطراری ساخت.'];
        }
        if ((int)$u['suspend'] === 1) {
            return [false, 'این مدیر معلق است.'];
        }
        $now ??= time();
        try {
            DB::query(
                'INSERT INTO ' . self::table() . ' (user_id, username, password_hash, enabled, password_changed_at, created_by, created_at)
                 VALUES (:u, :n, :h, 1, :t, :by, :t2)',
                [':u' => $userId, ':n' => $username, ':h' => self::hash($password), ':t' => $now, ':by' => $by, ':t2' => $now]
            );
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                return [false, 'برای این مدیر حساب اضطراری وجود دارد یا این نام کاربری قبلاً گرفته شده است.'];
            }
            throw $e;
        }
        Logger::warning("emergency account created username={$username} user_id={$userId}", 'emergency');
        return [true, 'حساب اضطراری ساخته شد.'];
    }

    public static function find(string $username): ?array {
        $row = DB::getRow('SELECT * FROM ' . self::table() . ' WHERE username = :u LIMIT 1', [':u' => strtolower(trim($username))]);
        return $row ?: null;
    }

    /** @return array{0:bool,1:string} */
    public static function setPassword(string $username, string $password, ?int $now = null): array {
        $row = self::find($username);
        if (!$row) {
            return [false, 'حساب اضطراری پیدا نشد.'];
        }
        if (($problem = self::passwordProblem($password, (string)$row['username'])) !== null) {
            return [false, $problem];
        }
        $now ??= time();
        DB::query(
            'UPDATE ' . self::table() . ' SET password_hash = :h, password_changed_at = :t, failed_count = 0, locked_until = 0 WHERE id = :id',
            [':h' => self::hash($password), ':t' => $now, ':id' => (int)$row['id']]
        );
        Logger::warning('emergency password changed username=' . $row['username'], 'emergency');
        return [true, 'رمز تغییر کرد؛ سشن‌های اضطراریِ باز باطل شدند.'];
    }

    /** @return array{0:bool,1:string} */
    public static function setEnabled(string $username, bool $enabled): array {
        $row = self::find($username);
        if (!$row) {
            return [false, 'حساب اضطراری پیدا نشد.'];
        }
        DB::query('UPDATE ' . self::table() . ' SET enabled = :e WHERE id = :id', [':e' => $enabled ? 1 : 0, ':id' => (int)$row['id']]);
        Logger::warning('emergency account ' . ($enabled ? 'enabled' : 'disabled') . ' username=' . $row['username'], 'emergency');
        return [true, $enabled ? 'فعال شد.' : 'غیرفعال شد؛ سشن‌های باز باطل می‌شوند.'];
    }

    /** @return array{0:bool,1:string} */
    public static function unlock(string $username): array {
        $row = self::find($username);
        if (!$row) {
            return [false, 'حساب اضطراری پیدا نشد.'];
        }
        DB::query('UPDATE ' . self::table() . ' SET failed_count = 0, locked_until = 0 WHERE id = :id', [':id' => (int)$row['id']]);
        return [true, 'قفل باز شد.'];
    }

    /** @return array{0:bool,1:string} */
    public static function remove(string $username): array {
        $row = self::find($username);
        if (!$row) {
            return [false, 'حساب اضطراری پیدا نشد.'];
        }
        DB::query('DELETE FROM ' . self::table() . ' WHERE id = :id', [':id' => (int)$row['id']]);
        Logger::warning('emergency account removed username=' . $row['username'], 'emergency');
        return [true, 'حذف شد.'];
    }

    /** فهرست حساب‌ها (بدون هش). @return array<int,array<string,mixed>> */
    public static function all(): array {
        global $CFG;
        $p = Migrator::ident((string)($CFG->userprofilestable ?? 'user_profiles'));
        return DB::getAll(
            'SELECT l.id, l.user_id, l.username, l.enabled, l.failed_count, l.locked_until, l.password_changed_at,
                    l.last_login_at, l.last_login_ip, l.created_at, u.role, u.suspend, p.fullname
             FROM ' . self::table() . " l
             LEFT JOIN {$CFG->userstable} u ON u.id = l.user_id
             LEFT JOIN {$p} p ON p.user_id = l.user_id
             ORDER BY l.id"
        );
    }

    /* ------------------------------------------------------------------ */
    /*  وضعیت مودل (برای حالت «outage»)                                    */
    /* ------------------------------------------------------------------ */

    private static function downFile(): string {
        global $CFG;
        $dir = rtrim((string)($CFG->dataroot ?? sys_get_temp_dir()), '/\\') . '/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, (int)($CFG->directorypermissions ?? 0775), true);
        }
        return $dir . '/moodle_down.json';
    }

    /** ثبت شکست ارتباط با مودل. هرگز استثنا نمی‌دهد. */
    public static function noteMoodleDown(?int $now = null): void {
        try {
            @file_put_contents(self::downFile(), json_encode(['t' => $now ?? time()]), LOCK_EX);
        } catch (Throwable $e) {
            // نشانهٔ کمکی است؛ شکستش نباید ورود را خراب کند.
        }
    }

    /** ارتباط موفق با مودل: نشانهٔ قطعی پاک می‌شود. هرگز استثنا نمی‌دهد. */
    public static function noteMoodleUp(): void {
        try {
            $f = self::downFile();
            if (is_file($f)) {
                @unlink($f);
            }
        } catch (Throwable $e) {
        }
    }

    public static function recentlyDown(?int $now = null): bool {
        try {
            $f = self::downFile();
            $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        } catch (Throwable $e) {
            return false;
        }
        return is_array($j) && (($now ?? time()) - (int)($j['t'] ?? 0)) <= self::DOWN_TTL;
    }

    /** آیا به پورت وب مودل می‌شود وصل شد؟ (بررسی سبک TCP؛ بدون توکن) */
    public static function moodleReachable(float $timeout = 3.0): bool {
        global $MDL;
        $p = parse_url((string)($MDL->wwwroot ?? ''));
        $host = (string)($p['host'] ?? '');
        if ($host === '') {
            return false;
        }
        $scheme = strtolower((string)($p['scheme'] ?? 'https'));
        $port = (int)($p['port'] ?? ($scheme === 'http' ? 80 : 443));
        $errno = 0;
        $errstr = '';
        $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, $timeout);
        if (!$s) {
            return false;
        }
        fclose($s);
        return true;
    }

    public static function outageNow(): bool {
        return self::recentlyDown() || !self::moodleReachable();
    }

    /** آیا لینک ورود اضطراری در صفحهٔ ورود نشان داده شود؟ (بدون تماس شبکه) */
    public static function linkVisible(): bool {
        $m = self::mode();
        return $m === 'always' || ($m === 'outage' && self::recentlyDown());
    }

    /** @return string ok | disabled | ip_denied | not_outage */
    public static function availability(string $ip): string {
        $mode = self::mode();
        if ($mode === 'off') {
            return 'disabled';
        }
        if (!self::ipAllowed($ip, self::allowedIps())) {
            return 'ip_denied';
        }
        if ($mode === 'outage' && !self::outageNow()) {
            return 'not_outage';
        }
        return 'ok';
    }

    /* ------------------------------------------------------------------ */
    /*  ورود                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * بررسی نام‌کاربری و رمز محلی. سشن نمی‌سازد؛ Auth::loginByLocalAdmin این کار را می‌کند.
     * @return array{ok:bool,code:string,user:?array,admin:?array}
     *   code: '' | emergency_unavailable | too_many_attempts | invalid_credentials
     */
    public static function attempt(string $username, string $password, ?string $ip = null, ?int $now = null): array {
        global $CFG;
        $ip ??= LoginThrottle::ip();
        $now ??= time();
        $fail = static fn(string $code): array => ['ok' => false, 'code' => $code, 'user' => null, 'admin' => null];
        $username = strtolower(trim($username));

        $avail = self::availability($ip);
        if ($avail !== 'ok') {
            Logger::warning("emergency login refused ({$avail}) ip={$ip}", 'emergency');
            return $fail('emergency_unavailable');
        }

        $key = 'local:' . substr($username, 0, 64);
        if (LoginThrottle::blockedFor($key, $ip, $now) > 0) {
            return $fail('too_many_attempts');
        }
        if (!self::validUsername($username) || $password === '' || strlen($password) > self::MAX_PASSWORD_BYTES) {
            LoginThrottle::fail($key, $ip, $now);
            return $fail('invalid_credentials');
        }

        $row = self::find($username);
        $hash = $row ? (string)$row['password_hash'] : self::DUMMY_HASH;
        $match = password_verify($password, $hash);
        $usable = $row && (int)$row['enabled'] === 1 && (int)$row['locked_until'] <= $now;

        $user = null;
        if ($match && $usable) {
            $user = DB::getRow("SELECT id, mdl_id, role, suspend FROM {$CFG->userstable} WHERE id = :id LIMIT 1", [':id' => (int)$row['user_id']]) ?: null;
            if (!$user || (int)$user['id'] <= 0 || (string)$user['role'] !== 'admin' || (int)$user['suspend'] === 1) {
                $user = null;
            }
        }

        if (!$match || !$usable || !$user) {
            LoginThrottle::fail($key, $ip, $now);
            if ($row && !$match && (int)$row['enabled'] === 1) {
                self::registerFailure((int)$row['id'], $now);
            }
            Logger::warning('emergency login failed username=' . $username . ' ip=' . $ip . ($row ? '' : ' (unknown)'), 'emergency');
            return $fail('invalid_credentials');
        }

        if (password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST])) {
            DB::query('UPDATE ' . self::table() . ' SET password_hash = :h WHERE id = :id', [':h' => self::hash($password), ':id' => (int)$row['id']]);
        }
        DB::query(
            'UPDATE ' . self::table() . ' SET failed_count = 0, locked_until = 0, last_login_at = :t, last_login_ip = :ip WHERE id = :id',
            [':t' => $now, ':ip' => substr($ip, 0, 45), ':id' => (int)$row['id']]
        );
        LoginThrottle::clear($key, $ip);
        Logger::warning('emergency login OK username=' . $username . ' user_id=' . (int)$user['id'] . ' ip=' . $ip, 'emergency');
        return ['ok' => true, 'code' => '', 'user' => $user, 'admin' => $row];
    }

    private static function registerFailure(int $id, int $now): void {
        $t = self::table();
        DB::query("UPDATE {$t} SET failed_count = failed_count + 1 WHERE id = :id", [':id' => $id]);
        DB::query(
            "UPDATE {$t} SET locked_until = :until, failed_count = 0 WHERE id = :id AND failed_count >= :max",
            [':until' => $now + self::LOCK_SECONDS, ':id' => $id, ':max' => self::MAX_FAILS]
        );
    }

    /**
     * آیا سشن اضطراریِ باز هنوز معتبر است؟ (حالت روشن، حساب فعال، رمز عوض‌نشده)
     * فقط برای سشن‌های via=local صدا زده می‌شود.
     */
    public static function sessionStillValid(int $localId, int $passwordChangedAt): bool {
        if (self::mode() === 'off') {
            return false;
        }
        $row = DB::getRow('SELECT enabled, password_changed_at FROM ' . self::table() . ' WHERE id = :id LIMIT 1', [':id' => $localId]);
        return $row && (int)$row['enabled'] === 1 && (int)$row['password_changed_at'] === $passwordChangedAt;
    }
}
