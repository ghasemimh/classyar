<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * ابزارهای خالصِ «بستهٔ انتشار» (بدون شبکه و دیتابیس؛ هم آپدیتر و هم tools/build-release.php از آن استفاده می‌کنند):
 *  - فهرست Release گیت‌هاب ← اطلاعات ایمن (فقط آدرس‌های github.com همین مخزن)
 *  - خواندن و مقایسهٔ checksum (SHA-256)
 *  - manifest فایل‌های بسته (app/release-manifest.json) و بررسی آن
 *  - بررسی سینتکس PHP بدون exec (token_get_all با گرامر همین نسخهٔ PHP)
 */
final class Release {
    public const MANIFEST = 'app/release-manifest.json';

    public static function zipName(string $version): string {
        return 'classyar-' . $version . '.zip';
    }

    /** آدرس فایل‌های Release فقط از همین مخزن و فقط https://github.com/{repo}/releases/download/… پذیرفته می‌شود. */
    public static function isAllowedAssetUrl(string $url, string $repo): bool {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port'])) {
            return false;
        }
        if (strtolower((string)($p['host'] ?? '')) !== 'github.com') {
            return false;
        }
        $path = (string)($p['path'] ?? '');
        return strpos($path, '/' . $repo . '/releases/download/') === 0 && strpos($path, '..') === false;
    }

    /**
     * پاسخ API «releases/latest» ← اطلاعات نرمال‌شده؛ برای پیش‌نویس، پیش‌انتشار و برچسب نامعتبر null.
     * @return array{version:string,tag:string,notes:string,url:string,published:string,zip_url:?string,sha_url:?string,zip_name:string,size:int,has_checksum:bool}|null
     */
    public static function fromApi($json, string $repo): ?array {
        if (!is_array($json) || !empty($json['draft']) || !empty($json['prerelease'])) {
            return null;
        }
        $tag = (string)($json['tag_name'] ?? '');
        if (!preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $m)) {
            return null;
        }
        $version = $m[1];
        $zipName = self::zipName($version);
        $zipUrl = null;
        $shaUrl = null;
        $size = 0;
        foreach ((array)($json['assets'] ?? []) as $a) {
            if (!is_array($a)) {
                continue;
            }
            $name = (string)($a['name'] ?? '');
            $url = (string)($a['browser_download_url'] ?? '');
            if (!self::isAllowedAssetUrl($url, $repo)) {
                continue;
            }
            if ($name === $zipName) {
                $zipUrl = $url;
                $size = (int)($a['size'] ?? 0);
            } elseif ($name === $zipName . '.sha256') {
                $shaUrl = $url;
            }
        }
        $html = (string)($json['html_url'] ?? '');
        return [
            'version' => $version,
            'tag' => $tag,
            'notes' => mb_substr((string)($json['body'] ?? ''), 0, 20000),
            'url' => strpos($html, 'https://github.com/' . $repo . '/') === 0 ? $html : '',
            'published' => (string)($json['published_at'] ?? ''),
            'zip_url' => $zipUrl,
            'sha_url' => $shaUrl,
            'zip_name' => $zipName,
            'size' => $size,
            'has_checksum' => $zipUrl !== null && $shaUrl !== null,
        ];
    }

    /**
     * متن فایل .sha256 ← هش (حروف کوچک). قالب‌های پذیرفته‌شده: «<hash>  <file>»، «<hash> *<file>» یا فقط «<hash>».
     * اگر هش مربوط به فایل دیگری باشد null برمی‌گردد.
     */
    public static function parseChecksum(string $text, string $filename): ?string {
        $text = trim(str_replace("\r", '', $text));
        if ($text === '' || strlen($text) > 4096) {
            return null;
        }
        $bare = null;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([A-Fa-f0-9]{64})\s+\*?(.+)$/', $line, $m)) {
                if (basename(trim($m[2])) === $filename) {
                    return strtolower($m[1]);
                }
                continue;
            }
            if (preg_match('/^[A-Fa-f0-9]{64}$/', $line)) {
                $bare = strtolower($line);
            }
        }
        return $bare;
    }

    public static function sha256File(string $path): string {
        return (string)hash_file('sha256', $path);
    }

    public static function verifyFile(string $path, string $expectedHex): bool {
        return is_file($path) && preg_match('/^[a-f0-9]{64}$/', $expectedHex) === 1
            && hash_equals($expectedHex, self::sha256File($path));
    }

    /* ------------------------------------------------------------------ */
    /*  manifest                                                           */
    /* ------------------------------------------------------------------ */

    public static function safeRel(string $rel): bool {
        return $rel !== '' && $rel[0] !== '/' && $rel[0] !== '\\' && strpos($rel, "\0") === false
            && strpos($rel, '\\') === false && !preg_match('#(^|/)\.\.(/|$)#', $rel) && !preg_match('#^[A-Za-z]:#', $rel);
    }

    /** @param array<string,string> $files مسیر ← sha256 */
    public static function buildManifest(string $version, array $files): string {
        ksort($files, SORT_STRING);
        return json_encode(['version' => $version, 'algo' => 'sha256', 'files' => $files], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    }

    /** @return array<string,string>|null فهرست مسیر ← هش، یا null اگر manifest نیست/خراب است. */
    public static function manifestFiles(string $dir): ?array {
        $f = $dir . '/' . self::MANIFEST;
        if (!is_file($f)) {
            return null;
        }
        $j = json_decode((string)file_get_contents($f), true);
        if (!is_array($j) || ($j['algo'] ?? '') !== 'sha256' || !is_array($j['files'] ?? null)) {
            return null;
        }
        return $j['files'];
    }

    /**
     * فایل‌های یک پوشهٔ استخراج‌شده را با manifest می‌سنجد؛ فایل کم، تغییرکرده یا اضافه خطاست.
     * اگر manifest نباشد (zip دستی یا «Download ZIP» گیت‌هاب) present=false و ok=true است.
     * @param string[] $ignore مسیرها/پوشه‌هایی که آپدیتر هنگام استخراج کنار می‌گذارد (مثل .git)؛ نبودنشان خطا نیست
     * @return array{present:bool,ok:bool,checked:int,errors:string[]}
     */
    public static function verifyManifest(string $dir, array $ignore = []): array {
        $mf = $dir . '/' . self::MANIFEST;
        if (!is_file($mf)) {
            return ['present' => false, 'ok' => true, 'checked' => 0, 'errors' => []];
        }
        $files = self::manifestFiles($dir);
        if ($files === null) {
            return ['present' => true, 'ok' => false, 'checked' => 0, 'errors' => ['فایل manifest خراب است.']];
        }
        $ignored = function (string $rel) use ($ignore): bool {
            foreach ($ignore as $p) {
                if ($rel === $p || strpos($rel, $p . '/') === 0) {
                    return true;
                }
            }
            return false;
        };
        $files = array_filter($files, fn($h, $rel) => !$ignored((string)$rel), ARRAY_FILTER_USE_BOTH);
        $errors = self::verifyFiles($dir, $files);
        foreach (self::listFiles($dir) as $rel) {
            if ($rel !== self::MANIFEST && !isset($files[$rel]) && !$ignored($rel)) {
                $errors[] = 'فایل اضافه: ' . $rel;
            }
        }
        return ['present' => true, 'ok' => $errors === [], 'checked' => count($files), 'errors' => $errors];
    }

    /**
     * @param array<string,string> $files مسیر ← هش
     * @param string[]|null $only فقط همین مسیرها بررسی شوند (مثلاً فایل‌های نصب‌شده)
     * @return string[] خطاها
     */
    public static function verifyFiles(string $root, array $files, ?array $only = null): array {
        $errors = [];
        $keys = $only === null ? array_keys($files) : array_values(array_filter($only, fn($r) => isset($files[$r])));
        foreach ($keys as $rel) {
            $hash = $files[$rel];
            if (!is_string($rel) || !is_string($hash) || !self::safeRel($rel) || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                $errors[] = 'ورودی نامعتبر در manifest: ' . (is_string($rel) ? $rel : '?');
                continue;
            }
            $p = $root . '/' . $rel;
            if (!is_file($p)) {
                $errors[] = 'فایل کم است: ' . $rel;
            } elseif (!hash_equals($hash, self::sha256File($p))) {
                $errors[] = 'فایل تغییر کرده: ' . $rel;
            }
        }
        return $errors;
    }

    /** @return string[] مسیرهای نسبی همهٔ فایل‌ها (مرتب‌شده) */
    public static function listFiles(string $dir, string $prefix = ''): array {
        $out = [];
        $items = scandir($dir) ?: [];
        sort($items, SORT_STRING);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $rel = $prefix === '' ? $item : $prefix . '/' . $item;
            if (is_dir($dir . '/' . $item) && !is_link($dir . '/' . $item)) {
                $out = array_merge($out, self::listFiles($dir . '/' . $item, $rel));
            } else {
                $out[] = $rel;
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  سینتکس                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * فایل‌های .php را با گرامر همین نسخهٔ PHP تجزیه می‌کند (بدون اجرای کد و بدون exec).
     * بسته‌ای که سینتکسش با PHP سرور نمی‌خواند (مثلاً نیازمند نسخهٔ جدیدتر) قبل از هر تغییری رد می‌شود.
     * @param string[] $rels
     * @return string[] خطاها به شکل «مسیر:خط پیام»
     */
    public static function lintPhp(string $dir, array $rels): array {
        $errors = [];
        foreach ($rels as $rel) {
            if (!preg_match('/\.php$/i', $rel)) {
                continue;
            }
            $code = @file_get_contents($dir . '/' . $rel);
            if ($code === false) {
                $errors[] = $rel . ': خوانده نشد';
                continue;
            }
            try {
                token_get_all($code, TOKEN_PARSE);
            } catch (ParseError $e) {
                $errors[] = $rel . ':' . $e->getLine() . ' ' . $e->getMessage();
            }
        }
        return $errors;
    }
}
