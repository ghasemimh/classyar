<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/health.php';

/**
 * فهرست پیش‌نیازهای سیستم (PHP، افزونه‌ها، مجوزها، دیتابیس) برای صفحهٔ «سلامت». فقط می‌خواند.
 * هر مورد: ['group','label','need','have','status'=>ok|warn|fail]
 */
final class Requirements {
    public const MIN_PHP = '8.0.0';
    public const MIN_MYSQL = '5.7';
    public const MIN_MARIADB = '10.3';
    /** نبودن این‌ها برنامه را از کار نمی‌اندازد. */
    private const OPTIONAL_EXT = ['zip' => 'آپدیت خودکار', 'zlib' => 'فشرده‌سازی پاسخ و پشتیبان'];

    private static function item(string $group, string $label, string $need, string $have, string $status): array {
        return compact('group', 'label', 'need', 'have', 'status');
    }

    /** @return array<int,array<string,string>> */
    public static function all(): array {
        $r = [self::item('PHP', 'نسخهٔ PHP', self::MIN_PHP . '+', PHP_VERSION,
            version_compare(PHP_VERSION, self::MIN_PHP, '>=') ? 'ok' : 'fail')];
        foreach (Health::requiredExtensions() as $x) {
            $has = extension_loaded($x);
            $r[] = self::item('افزونه‌ها', $x, 'الزامی', $has ? 'نصب است' : 'نصب نیست', $has ? 'ok' : 'fail');
        }
        foreach (self::OPTIONAL_EXT as $x => $why) {
            $has = extension_loaded($x);
            $r[] = self::item('افزونه‌ها', $x, 'اختیاری (' . $why . ')', $has ? 'نصب است' : 'نصب نیست', $has ? 'ok' : 'warn');
        }
        foreach (Health::writableDirs() as $name => $path) {
            $ok = is_dir($path) && is_writable($path);
            $r[] = self::item('مجوزها', $name, 'قابل نوشتن', $ok ? 'قابل نوشتن' : (is_dir($path) ? 'فقط خواندنی' : 'وجود ندارد'), $ok ? 'ok' : 'fail');
        }
        return array_merge($r, self::database());
    }

    /** @return array<int,array<string,string>> */
    private static function database(): array {
        try {
            $v = (string)(DB::getRow('SELECT VERSION() AS v')['v'] ?? '');
            [$ok, $need] = self::versionCheck($v);
            $r = [self::item('دیتابیس', 'نسخه', $need, $v, $ok ? 'ok' : 'warn')];

            $engine = DB::getRow("SELECT SUPPORT AS s FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'");
            $innodb = $engine && in_array(strtoupper((string)$engine['s']), ['YES', 'DEFAULT'], true);
            $r[] = self::item('دیتابیس', 'موتور InnoDB', 'الزامی', $innodb ? 'فعال' : 'غیرفعال', $innodb ? 'ok' : 'fail');

            $cs = (string)(DB::getRow('SELECT DEFAULT_CHARACTER_SET_NAME AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()')['c'] ?? '');
            $r[] = self::item('دیتابیس', 'کدگذاری پیش‌فرض', 'utf8mb4', $cs, $cs === 'utf8mb4' ? 'ok' : 'warn');
        } catch (Throwable $e) {
            return [self::item('دیتابیس', 'اتصال', 'برقرار', 'خطا در خواندن', 'fail')];
        }
        try {
            $grants = array_map(static fn($row) => (string)reset($row), DB::getAll('SHOW GRANTS'));
            $missing = self::missingPrivileges($grants);
            $r[] = self::item('دیتابیس', 'مجوزهای کاربر', 'CREATE، ALTER، INDEX، DROP',
                $missing ? 'دیده نشد: ' . implode(', ', $missing) : 'کافی است', $missing ? 'warn' : 'ok');
        } catch (Throwable $e) {
            $r[] = self::item('دیتابیس', 'مجوزهای کاربر', 'CREATE، ALTER، INDEX، DROP', 'قابل بررسی نیست', 'warn');
        }
        return $r;
    }

    /** @return array{0:bool,1:string} */
    public static function versionCheck(string $version): array {
        $maria = stripos($version, 'mariadb') !== false;
        $min = $maria ? self::MIN_MARIADB : self::MIN_MYSQL;
        // برخی سرورها MariaDB را با پیشوند «5.5.5-» گزارش می‌کنند.
        $clean = preg_replace('/^5\.5\.5-/', '', $version) ?? $version;
        $num = preg_match('/^\d+(\.\d+)+/', $clean, $m) ? $m[0] : '0';
        return [version_compare($num, $min, '>='), ($maria ? 'MariaDB ' : 'MySQL ') . $min . '+ (توصیه)'];
    }

    /** @param string[] $grants خروجی SHOW GRANTS @return string[] */
    public static function missingPrivileges(array $grants): array {
        $need = ['CREATE', 'ALTER', 'INDEX', 'DROP'];
        $have = [];
        foreach ($grants as $g) {
            if (!preg_match('/^GRANT\s+(.+?)\s+ON\s+(\S+)/i', $g, $m)) {
                continue;
            }
            if (stripos($m[1], 'ALL PRIVILEGES') !== false) {
                return [];
            }
            foreach (preg_split('/\s*,\s*/', strtoupper($m[1])) ?: [] as $p) {
                $have[$p] = true;
            }
        }
        return array_values(array_filter($need, static fn($p) => empty($have[$p])));
    }
}
