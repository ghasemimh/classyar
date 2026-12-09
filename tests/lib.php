<?php
/** ابزار بسیار کوچک تست (بدون وابستگی خارجی). */

final class T {
    public static int $pass = 0;
    public static int $fail = 0;
    public static int $skip = 0;
    public static array $failures = [];
    private static string $current = '';

    public static function section(string $name): void {
        self::$current = $name;
        echo "\n== {$name}\n";
    }

    public static function ok(bool $cond, string $label): void {
        if ($cond) {
            self::$pass++;
            echo "  ok   {$label}\n";
        } else {
            self::$fail++;
            self::$failures[] = self::$current . ' :: ' . $label;
            echo "  FAIL {$label}\n";
        }
    }

    public static function eq($expected, $actual, string $label): void {
        $good = $expected === $actual;
        self::ok($good, $label . ($good ? '' : '  (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'));
    }

    public static function skip(string $label, string $why): void {
        self::$skip++;
        echo "  skip {$label} ({$why})\n";
    }

    /** اجرای یک بلوک و ثبت شکست در صورت پرتاب استثنا. */
    public static function run(string $label, callable $fn): void {
        try {
            $fn();
        } catch (Throwable $e) {
            self::$fail++;
            self::$failures[] = self::$current . ' :: ' . $label . ' → ' . get_class($e) . ': ' . $e->getMessage();
            echo "  FAIL {$label} → " . get_class($e) . ': ' . $e->getMessage() . "\n";
        }
    }

    public static function finish(): int {
        echo "\n----------------------------------------\n";
        echo 'pass=' . self::$pass . ' fail=' . self::$fail . ' skip=' . self::$skip . "\n";
        foreach (self::$failures as $f) {
            echo " - {$f}\n";
        }
        return self::$fail === 0 ? 0 : 1;
    }
}
