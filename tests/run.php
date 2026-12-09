<?php
/**
 * اجرای همهٔ تست‌ها:  php tests/run.php
 * هر فایل test_*.php در پردازش جدا اجرا می‌شود. تست‌های دیتابیسی بدون دیتابیس تست «skip» می‌شوند.
 * دیتابیس تست: CY_TEST_DB_HOST / CY_TEST_DB_NAME / CY_TEST_DB_USER / CY_TEST_DB_PASS (جدول‌های آن پاک می‌شوند!)
 */
$files = glob(__DIR__ . '/test_*.php');
sort($files);
$failed = [];
$totals = ['pass' => 0, 'fail' => 0, 'skip' => 0];
foreach ($files as $f) {
    $name = basename($f);
    echo "\n######## {$name}\n";
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    $text = implode("\n", $out);
    echo $text . "\n";
    if (preg_match('/pass=(\d+) fail=(\d+) skip=(\d+)/', $text, $m)) {
        $totals['pass'] += (int)$m[1];
        $totals['fail'] += (int)$m[2];
        $totals['skip'] += (int)$m[3];
    }
    if ($code !== 0) {
        $failed[] = $name;
    }
}
echo "\n========================================\n";
echo "جمع: pass={$totals['pass']} fail={$totals['fail']} skip={$totals['skip']}\n";
if ($failed) {
    echo 'ناموفق: ' . implode(', ', $failed) . "\n";
    exit(1);
}
echo "همه‌چیز سالم است.\n";
exit(0);
