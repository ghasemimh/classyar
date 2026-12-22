<?php
/**
 * ساخت بستهٔ انتشار کلاسیار (محلی یا در GitHub Actions):
 *
 *   php tools/build-release.php                      → dist/classyar-X.Y.Z.zip + .sha256 + release-notes.md
 *   php tools/build-release.php --tag=v3.8.0         → مثل بالا، ولی اگر برچسب با version.json نخواند خطا می‌دهد
 *   php tools/build-release.php --out=/tmp/out       → پوشهٔ خروجی دیگر (پیش‌فرض: dist)
 *   php tools/build-release.php --full               → کل پروژه (با tests و .github؛ بدون manifest) به‌صورت classyar-X.Y.Z-full.zip
 *   php tools/build-release.php --skip-lint          → بدون بررسی سینتکس (فقط برای عیب‌یابی)
 *
 * مراحل (هر کدام شکست بخورد، چیزی ساخته نمی‌شود): همگامی version.json ↔ CHANGELOG ↔ ROADMAP، بررسی سینتکس همهٔ
 * فایل‌های PHP با گرامر همین PHP، ساخت app/release-manifest.json (SHA-256 هر فایل)، zip قطعی (ترتیب و زمان ثابت؛
 * ساخت دوباره = همان بایت‌ها)، فایل .sha256 و متن یادداشت انتشار از CHANGELOG، و بازبینی بسته‌ی ساخته‌شده با manifest.
 *
 * بستهٔ انتشار tests/، .github/، tasks.md و ابزارهای توسعه (tools/ui، tools/demo) را ندارد؛ آپدیتر هرگز فایل‌ها را
 * فقط به‌خاطر نبودن در بسته حذف نمی‌کند، پس نصب‌های قدیمی چیزی از دست نمی‌دهند.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "افزونهٔ PHP به نام zip نصب نیست.\n");
    exit(2);
}

define('CLASSYAR_APP', true);
$root = str_replace('\\', '/', dirname(__DIR__));
require_once $root . '/app/services/release.php';
require_once $root . '/app/services/changelog.php';

function bail(string $message, int $code = 1): void {
    fwrite(STDERR, "✗ {$message}\n");
    exit($code);
}

function excluded(string $rel, bool $full, bool $isDir = false): bool {
    foreach (['.git', 'dist', 'app8', 'node_modules', 'app/config.php', 'app/config.local.php'] as $p) {
        if ($rel === $p || strpos($rel, $p . '/') === 0) {
            return true;
        }
    }
    if (!$full && $rel === 'app/release-manifest.json') {   // manifest همیشه تازه ساخته می‌شود
        return true;
    }
    $base = basename($rel);
    if (in_array($base, ['.DS_Store', 'Thumbs.db', 'error_log'], true) || preg_match('/\.(log|csv)$/i', $rel)) {
        return true;
    }
    if (strpos($rel, 'data/') === 0) {                       // فقط اسکلت data: .htaccess، .gitkeep ها و دامپ خالی (پوشه‌ها همیشه بررسی می‌شوند)
        return !$isDir && !($rel === 'data/.htaccess' || $rel === 'data/classyar_empty.sql' || $base === '.gitkeep');
    }
    if (!$full) {   // آپدیتر .git*/.github را هنگام استخراج کنار می‌گذارد؛ .gitignore روی هاست بی‌فایده است
        foreach (['.github', '.gitattributes', '.gitignore', 'tests', 'tasks.md', 'tools/ui', 'tools/demo'] as $p) {
            if ($rel === $p || strpos($rel, $p . '/') === 0) {
                return true;
            }
        }
    }
    return false;
}

/** @return string[] */
function collect(string $dir, string $root, bool $full, string $prefix = ''): array {
    $out = [];
    $items = scandir($dir) ?: [];
    sort($items, SORT_STRING);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $rel = $prefix === '' ? $item : $prefix . '/' . $item;
        $path = $dir . '/' . $item;
        if (is_link($path) || excluded($rel, $full, is_dir($path))) {
            continue;
        }
        if (is_dir($path)) {
            $out = array_merge($out, collect($path, $root, $full, $rel));
        } else {
            $out[] = $rel;
        }
    }
    return $out;
}

/** @return string[] خطاهای همگامی مستندات */
function checkDocs(string $root, array $vj): array {
    $errors = [];
    $ver = (string)($vj['version'] ?? '');
    $date = (string)($vj['release_date'] ?? '');
    if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) {
        return ['version.json نسخهٔ معتبر ندارد.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $errors[] = 'release_date در version.json معتبر نیست.';
    }
    if (strpos((string)($vj['build'] ?? ''), str_replace('-', '.', $date)) !== 0) {
        $errors[] = 'build در version.json با release_date نمی‌خواند.';
    }
    $cl = (string)@file_get_contents($root . '/CHANGELOG.md');
    if (!preg_match('/^## \[(\d+\.\d+\.\d+)\] — (\d{4}-\d{2}-\d{2})/m', $cl, $m)) {
        $errors[] = 'CHANGELOG.md ورودی نسخه ندارد.';
    } else {
        if ($m[1] !== $ver) {
            $errors[] = "بالاترین ورودی CHANGELOG ({$m[1]}) با version.json ({$ver}) فرق دارد.";
        }
        if ($m[2] !== $date) {
            $errors[] = "تاریخ CHANGELOG ({$m[2]}) با release_date ({$date}) فرق دارد.";
        }
    }
    $rm = (string)@file_get_contents($root . '/ROADMAP.md');
    if (!preg_match('/^\| \*\*' . preg_quote($ver, '/') . '\*\*.*✅/mu', $rm)) {
        $errors[] = "ROADMAP.md ردیف نسخهٔ {$ver} را با ✅ ندارد.";
    }
    return $errors;
}

function rrmdir(string $d): void {
    if (!is_dir($d)) {
        return;
    }
    foreach (scandir($d) ?: [] as $i) {
        if ($i !== '.' && $i !== '..') {
            $p = $d . '/' . $i;
            is_dir($p) && !is_link($p) ? rrmdir($p) : @unlink($p);
        }
    }
    @rmdir($d);
}

function addEntry(ZipArchive $zip, string $name, int $mtime): void {
    $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 9);
    $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    if (method_exists($zip, 'setMtimeName')) {
        $zip->setMtimeName($name, $mtime);
    }
}

// ------------------------------------------------------------------ ورودی‌ها
$opts = getopt('', ['out::', 'tag::', 'full', 'skip-lint', 'help']);
if (isset($opts['help'])) {
    echo "php tools/build-release.php [--out=پوشه] [--tag=vX.Y.Z] [--full] [--skip-lint]\n";
    exit(0);
}
$full = isset($opts['full']);
$out = isset($opts['out']) && is_string($opts['out']) && $opts['out'] !== '' ? $opts['out'] : $root . '/dist';
if (!preg_match('#^(/|[A-Za-z]:[\\\\/])#', $out)) {
    $out = getcwd() . '/' . $out;
}
$out = rtrim(str_replace('\\', '/', $out), '/');

$vj = json_decode((string)@file_get_contents($root . '/app/version.json'), true);
if (!is_array($vj)) {
    bail('app/version.json خوانده نشد.');
}
$version = (string)($vj['version'] ?? '');
if (isset($opts['tag']) && is_string($opts['tag'])) {
    if (!preg_match('/^v?(\d+\.\d+\.\d+)$/', $opts['tag'], $tm) || $tm[1] !== $version) {
        bail("برچسب «{$opts['tag']}» با نسخهٔ version.json ({$version}) نمی‌خواند.");
    }
}

// ------------------------------------------------------------------ بررسی‌ها
$docErrors = checkDocs($root, $vj);
if ($docErrors) {
    bail("مستندات نسخه همگام نیست:\n  - " . implode("\n  - ", $docErrors));
}
echo "✓ version.json ↔ CHANGELOG.md ↔ ROADMAP.md همگام است ({$version})\n";

$files = collect($root, $root, $full);
if (!$files || !in_array('app/version.json', $files, true) || !in_array('index.php', $files, true)) {
    bail('فهرست فایل‌ها ناقص است (index.php یا app/version.json پیدا نشد).');
}
echo '✓ ' . count($files) . " فایل برای بسته انتخاب شد\n";

if (!isset($opts['skip-lint'])) {
    $lint = Release::lintPhp($root, $files);
    if ($lint) {
        bail("خطای سینتکس PHP (با PHP " . PHP_VERSION . "):\n  - " . implode("\n  - ", array_slice($lint, 0, 20)));
    }
    echo "✓ سینتکس همهٔ فایل‌های PHP سالم است (PHP " . PHP_VERSION . ")\n";
}

// ------------------------------------------------------------------ zip
if (!is_dir($out) && !@mkdir($out, 0775, true)) {
    bail("ساخت پوشهٔ خروجی ممکن نشد: {$out}");
}
$baseName = 'classyar-' . $version . ($full ? '-full' : '');
$prefix = $full ? '' : 'classyar-' . $version . '/';
$zipPath = $out . '/' . $baseName . '.zip';
@unlink($zipPath);
$mtime = (int)strtotime((string)$vj['release_date'] . ' 00:00:00 UTC');

$manifestJson = null;
if (!$full) {
    $hashes = [];
    foreach ($files as $rel) {
        $hashes[$rel] = hash_file('sha256', $root . '/' . $rel);
    }
    $manifestJson = Release::buildManifest($version, $hashes);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    bail("ساخت zip ممکن نشد: {$zipPath}");
}
foreach ($files as $rel) {
    $zip->addFile($root . '/' . $rel, $prefix . $rel);
    addEntry($zip, $prefix . $rel, $mtime);
}
if ($manifestJson !== null) {
    $zip->addFromString($prefix . Release::MANIFEST, $manifestJson);
    addEntry($zip, $prefix . Release::MANIFEST, $mtime);
}
if (!$zip->close()) {
    bail('بستن zip ناموفق بود (فضای دیسک؟).');
}
$sha = Release::sha256File($zipPath);
$size = (int)filesize($zipPath);

// ------------------------------------------------------------------ بازبینی بستهٔ ساخته‌شده
if (!$full) {
    $tmp = sys_get_temp_dir() . '/cy_release_check_' . bin2hex(random_bytes(4));
    $chk = new ZipArchive();
    if ($chk->open($zipPath) !== true || !$chk->extractTo($tmp)) {
        rrmdir($tmp);
        bail('بازبینی: zip ساخته‌شده باز نشد.');
    }
    $chk->close();
    $v = Release::verifyManifest($tmp . '/' . rtrim($prefix, '/'));
    $leak = array_values(array_filter(Release::listFiles($tmp), fn($r) => preg_match('#/(tests|\.github|\.git)/#', '/' . $r)));
    rrmdir($tmp);
    if (!$v['present'] || !$v['ok'] || $leak) {
        @unlink($zipPath);
        bail('بازبینی بسته ناموفق بود: ' . implode('؛ ', array_slice(array_merge($v['errors'], $leak), 0, 5)));
    }
    echo "✓ بازبینی: همهٔ {$v['checked']} فایل با manifest می‌خواند\n";
}

// ------------------------------------------------------------------ checksum و یادداشت انتشار
if (!$full) {
    file_put_contents($zipPath . '.sha256', $sha . '  ' . basename($zipPath) . "\n");
    $section = Changelog::section((string)file_get_contents($root . '/CHANGELOG.md'), $version);
    $notes = "## کلاسیار {$version}" . ($section && $section['date'] ? " — {$section['date']}" : '') . "\n\n"
        . ($section ? $section['body'] : '') . "\n\n---\n\n"
        . "**نصب/آپدیت:** از «تنظیمات ← آپدیت» در پنل (checksum خودکار بررسی می‌شود) یا zip را دستی آپلود کنید.\n\n"
        . "**SHA-256** (`" . basename($zipPath) . "`):\n\n```\n{$sha}\n```\n";
    file_put_contents($out . '/release-notes.md', $notes);
}

printf("✓ %s  (%s بایت)\n  sha256: %s\n", $zipPath, number_format($size), $sha);
exit(0);
