<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * ظاهر و شخصی‌سازی: مقدارهای پیش‌فرض سایت (تنظیمات ← ظاهر) + انتخاب هر کاربر (جدول user_prefs).
 * رنگ اصلی با یک الگوریتم واحد به پالت ۵۰ تا ۹۵۰ تبدیل می‌شود (نسخهٔ JS در ui.js دقیقاً همین است و تست خودکار برابری را می‌سنجد).
 */
final class Theme {
    public const MODES = ['auto' => 'خودکار', 'light' => 'روشن', 'dark' => 'تیره'];
    public const RADII = ['sharp' => 'تیز', 'normal' => 'نرم', 'round' => 'گرد'];
    public const DENSITIES = ['compact' => 'فشرده', 'normal' => 'معمولی', 'comfortable' => 'راحت'];
    public const SCALES = ['90' => 'کوچک', '100' => 'معمولی', '110' => 'بزرگ', '120' => 'بزرگ‌تر'];
    public const FONTS = ['alibaba' => 'علی‌بابا', 'vazir' => 'وزیرمتن', 'system' => 'فونت سیستم'];
    public const BACKGROUNDS = ['aurora' => 'شفق (متحرک)', 'mesh' => 'مش (ثابت)', 'dots' => 'نقطه‌ای', 'plain' => 'ساده'];
    public const GLASS = ['off' => 'بدون شیشه', 'low' => 'کم', 'medium' => 'متوسط', 'high' => 'زیاد'];
    public const LAYOUTS = ['sidebar' => 'منوی کناری', 'topbar' => 'نوار بالا'];
    public const MOTION = ['full' => 'کامل', 'reduced' => 'کم‌حرکت'];
    public const ACCENTS = ['#0d9488' => 'فیروزه‌ای', '#4f46e5' => 'نیلی', '#2563eb' => 'آبی', '#7c3aed' => 'بنفش', '#db2777' => 'صورتی', '#e11d48' => 'سرخ', '#ea580c' => 'نارنجی', '#d97706' => 'کهربایی', '#16a34a' => 'سبز', '#0891b2' => 'آبی‌سبز', '#475569' => 'گرافیتی'];
    /** نام تنظیم سایت برای هر کلید ظاهری. */
    public const SITE_SETTINGS = ['mode' => 'UI Mode', 'accent' => 'UI Accent', 'radius' => 'UI Radius', 'density' => 'UI Density', 'scale' => 'UI Scale', 'font' => 'UI Font', 'bg' => 'UI Background', 'glass' => 'UI Glass', 'layout' => 'UI Layout', 'motion' => 'UI Motion'];
    public const DEFAULTS = ['mode' => 'auto', 'accent' => '#0d9488', 'radius' => 'normal', 'density' => 'normal', 'scale' => '100', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium', 'layout' => 'sidebar', 'motion' => 'full'];

    /** قالب‌های آمادهٔ ظاهر. */
    public const PRESETS = [
        'classic'  => ['name' => 'کلاسیک', 'mode' => 'auto', 'accent' => '#0d9488', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium'],
        'ocean'    => ['name' => 'اقیانوس', 'mode' => 'light', 'accent' => '#2563eb', 'radius' => 'round', 'density' => 'normal', 'font' => 'vazir', 'bg' => 'mesh', 'glass' => 'high'],
        'aurora'   => ['name' => 'شفق', 'mode' => 'dark', 'accent' => '#7c3aed', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'high'],
        'sunset'   => ['name' => 'غروب', 'mode' => 'light', 'accent' => '#ea580c', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'mesh', 'glass' => 'medium'],
        'rose'     => ['name' => 'گل‌سرخ', 'mode' => 'light', 'accent' => '#db2777', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium'],
        'forest'   => ['name' => 'جنگل', 'mode' => 'dark', 'accent' => '#16a34a', 'radius' => 'normal', 'density' => 'normal', 'font' => 'vazir', 'bg' => 'mesh', 'glass' => 'low'],
        'graphite' => ['name' => 'گرافیت', 'mode' => 'dark', 'accent' => '#475569', 'radius' => 'sharp', 'density' => 'compact', 'font' => 'vazir', 'bg' => 'plain', 'glass' => 'off'],
        'paper'    => ['name' => 'کاغذ', 'mode' => 'light', 'accent' => '#d97706', 'radius' => 'sharp', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'dots', 'glass' => 'off'],
        'indigo'   => ['name' => 'نیلی', 'mode' => 'auto', 'accent' => '#4f46e5', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium'],
    ];

    private static ?array $cache = null;

    /** @return array<string,array<string,string>> گزینه‌های هر کلید (برای اعتبارسنجی و ساخت فرم) */
    public static function options(): array {
        return ['mode' => self::MODES, 'radius' => self::RADII, 'density' => self::DENSITIES, 'scale' => self::SCALES, 'font' => self::FONTS, 'bg' => self::BACKGROUNDS, 'glass' => self::GLASS, 'layout' => self::LAYOUTS, 'motion' => self::MOTION];
    }

    /** فقط کلیدها و مقدارهای معتبر را نگه می‌دارد. @return array<string,string> */
    public static function clean(array $in): array {
        $out = [];
        $opt = self::options();
        foreach (array_keys(self::DEFAULTS) as $k) {
            if (!isset($in[$k]) || !is_scalar($in[$k])) {
                continue;
            }
            $v = trim((string)$in[$k]);
            if ($k === 'accent') {
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                    $out[$k] = strtolower($v);
                }
            } elseif (isset($opt[$k][$v])) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /** پیش‌فرض‌های سایت (تنظیمات ظاهر) با بازگشت به پیش‌فرض کد. @return array<string,string> */
    public static function site(): array {
        $raw = [];
        foreach (self::SITE_SETTINGS as $k => $name) {
            $raw[$k] = self::s($name);
        }
        return array_merge(self::DEFAULTS, self::clean($raw));
    }

    private static function userId(): int {
        $u = $_SESSION['USER'] ?? null;
        return is_object($u) ? (int)($u->id ?? 0) : 0;
    }

    /** خواندن امن یک تنظیم؛ اگر دیتابیس در دسترس نباشد (صفحهٔ خطا) رشتهٔ خالی برمی‌گرداند. */
    private static function s(string $name): string {
        try {
            return (string)Setting::get($name);
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function userAllowed(): bool {
        return self::s('UI Allow User Prefs') !== '0';
    }

    /** @return array<string,string> */
    public static function userPrefs(int $uid): array {
        try {
            $map = [];
            foreach (DB::getAll('SELECT pref, value FROM user_prefs WHERE user_id = :u', [':u' => $uid]) as $r) {
                $map[(string)$r['pref']] = (string)$r['value'];
            }
            return self::clean($map);
        } catch (Throwable $e) {
            return [];   // جدول هنوز ساخته نشده
        }
    }

    /** @return array<string,string> مقدارهای ذخیره‌شده */
    public static function saveUser(int $uid, array $in): array {
        $c = self::clean($in);
        if ($c) {
            $site = self::site();
            DB::transaction(function () use ($uid, $c, $site) {
                foreach ($c as $k => $v) {
                    if ($v === $site[$k]) {   // برابر پیش‌فرض سایت = «انتخاب شخصی» نیست
                        DB::query('DELETE FROM user_prefs WHERE user_id = :u AND pref = :p', [':u' => $uid, ':p' => $k]);
                        continue;
                    }
                    DB::query('INSERT INTO user_prefs (user_id, pref, value) VALUES (:u, :p, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)', [':u' => $uid, ':p' => $k, ':v' => $v]);
                }
            });
        }
        self::flush();
        return $c;
    }

    public static function resetUser(int $uid): void {
        DB::query('DELETE FROM user_prefs WHERE user_id = :u', [':u' => $uid]);
        self::flush();
    }

    public static function flush(): void {
        self::$cache = null;
    }

    /** ظاهر نهایی این درخواست: پیش‌فرض سایت ← (کوکی حالت) ← انتخاب کاربر. @return array<string,string> */
    public static function resolve(): array {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $e = self::site();
        if (self::userAllowed()) {
            $cookie = (string)($_COOKIE['cy_mode'] ?? ($_COOKIE['classyar_theme_mode'] ?? ''));
            if (isset(self::MODES[$cookie])) {
                $e['mode'] = $cookie;
            }
            $uid = self::userId();
            if ($uid > 0) {
                $e = array_merge($e, self::userPrefs($uid));
            }
        }
        return self::$cache = $e;
    }

    public static function htmlAttrs(array $e): string {
        $theme = $e['mode'] === 'dark' ? 'dark' : 'light';
        return 'data-theme="' . $theme . '" data-theme-mode="' . e($e['mode']) . '" data-layout="' . e($e['layout']) . '" data-radius="' . e($e['radius'])
            . '" data-density="' . e($e['density']) . '" data-scale="' . e($e['scale']) . '" data-font="' . e($e['font']) . '" data-bg="' . e($e['bg'])
            . '" data-glass="' . e($e['glass']) . '" data-motion="' . e($e['motion']) . '"';
    }

    /** @return array{logo:string,logo_dark:string,favicon:string} آدرس‌های برند (سفارشی یا پیش‌فرض) */
    public static function brand(): array {
        global $CFG;
        $url = function (string $kind, string $setting, string $default) use ($CFG): string {
            $f = self::s($setting);
            return $f !== '' ? $CFG->wwwroot . '/brand/' . $kind . '?v=' . substr(md5($f), 0, 8) : $default;
        };
        return [
            'logo' => $url('logo', 'Brand Logo', $CFG->assets . '/images/logo-light.png'),
            'logo_dark' => $url('logo_dark', 'Brand Logo Dark', self::s('Brand Logo') !== '' && self::s('Brand Logo Dark') === '' ? $CFG->wwwroot . '/brand/logo?v=' . substr(md5(self::s('Brand Logo')), 0, 8) : $CFG->assets . '/images/logo-dark.png'),
            'favicon' => $url('favicon', 'Brand Favicon', $CFG->assets . '/images/favicon.ico'),
        ];
    }

    /** نوار اطلاعیهٔ سراسری برای این نقش (یا null). @return array{text:string,type:string}|null */
    public static function banner(string $role): ?array {
        $text = trim(self::s('Banner Text'));
        if ($text === '') {
            return null;
        }
        $aud = self::s('Banner Audience');
        $ok = $aud === 'all' || $aud === '' || ($aud === $role) || ($aud === 'staff' && in_array($role, ['admin', 'guide'], true));
        if (!$ok) {
            return null;
        }
        $type = self::s('Banner Type');
        return ['text' => $text, 'type' => in_array($type, ['info', 'warn', 'success', 'error'], true) ? $type : 'info'];
    }

    /** CSS سفارشی مدیر (بعد از پاک‌سازی). */
    public static function customCss(): string {
        $css = self::s('Custom CSS');
        return self::safeCss($css) ?? '';
    }

    /** null = خطرناک؛ در غیر این صورت همان متن. */
    public static function safeCss(string $css): ?string {
        if (preg_match('/<\s*\/?\s*(style|script)|@import|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding|url\s*\(\s*[\'"]?\s*(?:https?:|\/\/|data:text)/i', $css)) {
            return null;
        }
        return $css;
    }

    /* ----------------------------- پالت رنگ ----------------------------- */
    private const LT = [50 => .965, 100 => .93, 200 => .86, 300 => .76, 400 => .65, 500 => .55, 600 => .47, 700 => .39, 800 => .32, 900 => .26, 950 => .16];
    private const SF = [50 => .75, 100 => .75, 200 => .8, 300 => .88, 400 => 1, 500 => 1, 600 => 1, 700 => 1, 800 => .95, 900 => .9, 950 => .85];

    private static function round(float $x): int {
        return (int)floor($x + .5);   // همان Math.round جاوااسکریپت
    }

    /** @return array{0:float,1:float,2:float} */
    private static function hexToHsl(string $hex): array {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2)) / 255; $g = hexdec(substr($hex, 2, 2)) / 255; $b = hexdec(substr($hex, 4, 2)) / 255;
        $mx = max($r, $g, $b); $mn = min($r, $g, $b); $l = ($mx + $mn) / 2; $h = 0.0; $s = 0.0; $d = $mx - $mn;
        if ($d != 0.0) {
            $s = $l > .5 ? $d / (2 - $mx - $mn) : $d / ($mx + $mn);
            if ($mx == $r) { $h = ($g - $b) / $d + ($g < $b ? 6 : 0); } elseif ($mx == $g) { $h = ($b - $r) / $d + 2; } else { $h = ($r - $g) / $d + 4; }
            $h *= 60;
        }
        return [$h, $s, $l];
    }

    /** @return int[] */
    private static function hslToRgb(float $h, float $s, float $l): array {
        $h = fmod(fmod($h, 360) + 360, 360) / 360;
        $q = $l < .5 ? $l * (1 + $s) : $l + $s - $l * $s; $p = 2 * $l - $q;
        $f = function (float $t) use ($p, $q): float {
            if ($t < 0) { $t += 1; } if ($t > 1) { $t -= 1; }
            if ($t < 1 / 6) { return $p + ($q - $p) * 6 * $t; }
            if ($t < 1 / 2) { return $q; }
            if ($t < 2 / 3) { return $p + ($q - $p) * (2 / 3 - $t) * 6; }
            return $p;
        };
        return [self::round($f($h + 1 / 3) * 255), self::round($f($h) * 255), self::round($f($h - 1 / 3) * 255)];
    }

    private static function whiteContrast(array $c): float {
        $a = array_map(function ($v) { $v /= 255; return $v <= .03928 ? $v / 12.92 : pow(($v + .055) / 1.055, 2.4); }, $c);
        return 1.05 / (.2126 * $a[0] + .7152 * $a[1] + .0722 * $a[2] + .05);
    }

    /** CSS متغیرهای رنگ اصلی (روشن + تیره) برای یک رنگ پایه. */
    public static function paletteCss(string $hex): string {
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            $hex = self::DEFAULTS['accent'];
        }
        [$h, $s] = self::hexToHsl($hex);
        $d = 0.0;
        for ($i = 0; $i < 30; $i++) {
            if (self::whiteContrast(self::hslToRgb($h, min(1, $s * self::SF[600]), self::LT[600] - $d)) >= 4.5) { break; }
            $d += .01;
        }
        $L = ':root{'; $D = '[data-theme="dark"]{';
        foreach (self::LT as $k => $lt) {
            $l = $k >= 400 ? max(.08, $lt - $d) : $lt;
            $v = implode(' ', self::hslToRgb($h, min(1, $s * self::SF[$k]), $l));
            $L .= "--p-{$k}:{$v};--p-t{$k}:{$v};";
        }
        $as = min(1, max(.55, $s * .9));
        $L .= '--a-400:' . implode(' ', self::hslToRgb($h + 40, $as, .6)) . ';--a-500:' . implode(' ', self::hslToRgb($h + 40, $as, .5)) . ';}';
        foreach ([[50, .12], [100, .16], [200, .22], [300, .32]] as [$k, $l]) {
            $D .= "--p-{$k}:" . implode(' ', self::hslToRgb($h, min(1, $s * .55), $l)) . ';';
        }
        foreach ([[500, .66], [600, .72], [700, .8], [800, .87], [900, .93]] as [$k, $l]) {
            $D .= "--p-t{$k}:" . implode(' ', self::hslToRgb($h, min(1, $s * .85), $l)) . ';';
        }
        return $L . $D . '}';
    }
}
