<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/theme.php';

/** فونت‌های افزوده‌شده از پنل (فایل‌ها در data/fonts هستند و فقط از مسیر font/{id} سرو می‌شوند). فهرست و قواعد در Theme است. */
class Fonts extends Controller {
    public const MAX_BYTES = 1048576;

    public static function dir(): string {
        return dirname(__DIR__, 2) . '/data/fonts';
    }

    /**
     * پسوند فونت را از سرایند واقعی فایل تشخیص می‌دهد (نه از نام فایل): WOFF/WOFF2 با امضا و طولِ برابر اندازهٔ فایل،
     * TTF/OTF با امضا و تعداد جدول‌های معقول. TTC و هر چیز دیگر ← null.
     */
    public static function detect(string $head, int $size): ?string {
        if (strlen($head) < 12) {
            return null;
        }
        $sig = substr($head, 0, 4);
        if ($sig === 'wOF2' || $sig === 'wOFF') {
            return (int)(unpack('N', substr($head, 8, 4))[1] ?? -1) === $size ? ($sig === 'wOF2' ? 'woff2' : 'woff') : null;
        }
        $tables = (int)(unpack('n', substr($head, 4, 2))[1] ?? 0);
        if ($tables < 1 || $tables > 128) {
            return null;
        }
        if ($sig === "\x00\x01\x00\x00" || $sig === 'true') {
            return 'ttf';
        }
        return $sig === 'OTTO' ? 'otf' : null;
    }

    public static function show($request) {
        $id = (string)($request['route'][0] ?? '');
        $f = preg_match('/^cf_[0-9a-f]{6}$/', $id) ? (Theme::customFonts()[$id] ?? null) : null;
        $path = $f ? self::dir() . '/' . $f['id'] . '.' . $f['ext'] : '';
        if (!$f || !is_file($path)) {
            return Router::abort(404);
        }
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: ' . Theme::FONT_FORMATS[$f['ext']]['mime']);
        header('X-Content-Type-Options: nosniff');
        header_remove('Pragma');    // هدرهای «کش نکن»ِ سشن
        header_remove('Expires');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit();
    }

    /**
     * آپلود امن: WOFF2/WOFF/TTF/OTF، حداکثر ۱ مگابایت، بررسی سرایند واقعی، حداکثر ۶ فونت، نام یکتا.
     * اگر نام خالی باشد از نام فایل ساخته می‌شود.
     * @return array{ok:bool,msg:string,id?:string}
     */
    public static function store(array $file, string $name): array {
        $tmp = (string)($file['tmp_name'] ?? '');
        $fromUpload = $tmp !== '' && (is_uploaded_file($tmp) || defined('CY_TESTING'));
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !$fromUpload) {
            return ['ok' => false, 'msg' => 'فایل دریافت نشد.'];
        }
        $size = (int)filesize($tmp);
        if ($size > self::MAX_BYTES || $size < 64) {
            return ['ok' => false, 'msg' => 'حجم فایل فونت باید کمتر از ۱ مگابایت باشد.'];
        }
        $ext = self::detect((string)file_get_contents($tmp, false, null, 0, 16), $size);
        if ($ext === null) {
            return ['ok' => false, 'msg' => 'فقط فونت معتبر WOFF2، WOFF، TTF یا OTF مجاز است (TTC، SVG و بقیهٔ فایل‌ها پذیرفته نمی‌شود).'];
        }
        if (trim($name) === '') {
            $name = (string)pathinfo((string)($file['name'] ?? ''), PATHINFO_FILENAME);
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return ['ok' => false, 'msg' => 'پوشهٔ data/fonts ساخته نشد؛ مجوز نوشتن را بررسی کنید.'];
        }
        $r = Theme::addFont($name, $ext, $size, substr((string)md5_file($tmp), 0, 8));
        if (!$r['ok']) {
            return $r;
        }
        $dest = $dir . '/' . $r['id'] . '.' . $ext;
        $ok = defined('CY_TESTING') ? @copy($tmp, $dest) : @move_uploaded_file($tmp, $dest);
        if (!$ok) {
            Theme::removeFont($r['id']);
            return ['ok' => false, 'msg' => 'ذخیرهٔ فایل ناموفق بود.'];
        }
        @chmod($dest, 0644);
        return ['ok' => true, 'msg' => 'فونت افزوده شد.', 'id' => $r['id']];
    }

    /** @return array{ok:bool,msg:string} */
    public static function remove(string $id): array {
        $f = Theme::removeFont($id);
        if ($f === null) {
            return ['ok' => false, 'msg' => 'فونت پیدا نشد.'];
        }
        $path = self::dir() . '/' . $f['id'] . '.' . $f['ext'];
        if (is_file($path)) {
            @unlink($path);
        }
        return ['ok' => true, 'msg' => 'فونت «' . $f['name'] . '» حذف شد.'];
    }
}
