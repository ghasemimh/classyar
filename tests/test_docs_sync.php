<?php
require __DIR__ . '/bootstrap.php';

/** نسخه در version.json، بالاترین ورودی CHANGELOG و جدول ROADMAP باید همگام باشد. */
T::section('همگامی مستندات نسخه');
T::run('version.json ↔ CHANGELOG.md ↔ ROADMAP.md', function () use ($ROOT) {
    $v = json_decode((string)file_get_contents($ROOT . '/app/version.json'), true);
    T::ok(is_array($v) && preg_match('/^\d+\.\d+\.\d+$/', (string)($v['version'] ?? '')), 'version.json نسخهٔ معتبر دارد');
    $ver = (string)$v['version'];

    $cl = (string)file_get_contents($ROOT . '/CHANGELOG.md');
    T::ok((bool)preg_match('/^## \[(\d+\.\d+\.\d+)\] — (\d{4}-\d{2}-\d{2})/m', $cl, $m), 'CHANGELOG ورودی نسخه دارد');
    T::eq($ver, $m[1] ?? '', 'بالاترین ورودی CHANGELOG همان نسخهٔ version.json است');
    T::eq((string)($v['release_date'] ?? ''), $m[2] ?? '', 'تاریخ انتشار با CHANGELOG یکی است');
    T::ok(str_starts_with((string)($v['build'] ?? ''), str_replace('-', '.', (string)($v['release_date'] ?? ''))), 'build با تاریخ انتشار می‌خواند');

    $rm = (string)file_get_contents($ROOT . '/ROADMAP.md');
    T::ok(str_contains($rm, '| **' . $ver . '**'), 'ROADMAP ردیف این نسخه را دارد');
    $versions = [];
    preg_match_all('/^\| \*\*(\d+\.\d+\.\d+)\*\*/m', $rm, $mm);
    foreach ($mm[1] as $x) { $versions[$x] = true; }
    foreach (['3.4.0', '3.7.0', '3.7.1', '3.8.0', '3.12.0', '3.13.0', '3.14.0', '3.15.0'] as $must) {
        T::ok(isset($versions[$must]), "ROADMAP شامل {$must} است");
    }
});
exit(T::finish());
