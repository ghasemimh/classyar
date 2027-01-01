<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../core/controller.php';

/** نمایش لوگو/آیکن آپلودشده (فایل‌ها در data/brand هستند و مستقیم از وب در دسترس نیستند). */
class Brand extends Controller {
    public const KINDS = ['logo' => 'Brand Logo', 'logo_dark' => 'Brand Logo Dark', 'favicon' => 'Brand Favicon'];
    private const MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon'];

    public static function dir(): string {
        return dirname(__DIR__, 2) . '/data/brand';
    }

    public static function show($request) {
        $kind = (string)($request['route'][0] ?? '');
        $name = self::KINDS[$kind] ?? null;
        $file = $name ? basename((string)Setting::get($name)) : '';
        $path = self::dir() . '/' . $file;
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($file === '' || !isset(self::MIME[$ext]) || !is_file($path)) {
            return Router::abort(404);
        }
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: ' . self::MIME[$ext]);
        header('X-Content-Type-Options: nosniff');
        header_remove('Pragma');    // هدرهای «کش نکن»ِ سشن
        header_remove('Expires');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit();
    }

    /**
     * آپلود امن: فقط png/jpg/webp (و ico برای favicon)، حداکثر ۵۱۲ کیلوبایت، با بررسی محتوای واقعی تصویر.
     * @return array{ok:bool,msg:string}
     */
    public static function store(string $kind, array $file): array {
        $setting = self::KINDS[$kind] ?? null;
        if (!$setting || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? '')) && !defined('CY_TESTING')) {
            return ['ok' => false, 'msg' => 'فایل دریافت نشد.'];
        }
        $tmp = (string)$file['tmp_name'];
        if ((int)filesize($tmp) > 524288 || (int)filesize($tmp) < 16) {
            return ['ok' => false, 'msg' => 'حجم فایل باید کمتر از ۵۱۲ کیلوبایت باشد.'];
        }
        $head = (string)file_get_contents($tmp, false, null, 0, 16);
        $ext = null;
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) { $ext = 'png'; }
        elseif (str_starts_with($head, "\xFF\xD8\xFF")) { $ext = 'jpg'; }
        elseif (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') { $ext = 'webp'; }
        elseif ($kind === 'favicon' && str_starts_with($head, "\x00\x00\x01\x00")) { $ext = 'ico'; }
        if ($ext === null || ($ext !== 'ico' && @getimagesize($tmp) === false)) {
            return ['ok' => false, 'msg' => 'فقط تصویر PNG، JPG یا WebP (برای آیکن سایت ICO هم) مجاز است.'];
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return ['ok' => false, 'msg' => 'پوشهٔ data/brand ساخته نشد؛ مجوز نوشتن را بررسی کنید.'];
        }
        $name = $kind . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $ok = defined('CY_TESTING') ? @copy($tmp, $dir . '/' . $name) : @move_uploaded_file($tmp, $dir . '/' . $name);
        if (!$ok) {
            return ['ok' => false, 'msg' => 'ذخیرهٔ فایل ناموفق بود.'];
        }
        @chmod($dir . '/' . $name, 0644);
        self::remove($kind);
        Setting::write($setting, $name);
        return ['ok' => true, 'msg' => 'آپلود شد.'];
    }

    public static function remove(string $kind): void {
        $setting = self::KINDS[$kind] ?? null;
        if (!$setting) { return; }
        $old = basename((string)Setting::get($setting));
        if ($old !== '' && is_file(self::dir() . '/' . $old)) { @unlink(self::dir() . '/' . $old); }
        Setting::write($setting, '');
    }
}
