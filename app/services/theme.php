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
    /** سبک ظاهری؛ با حالت روشن/تیره و رنگ اصلی ترکیب می‌شود. */
    public const SKINS = ['standard' => 'استاندارد', 'liquid' => 'شیشه‌ای'];
    public const ACCENTS = ['#0d9488' => 'فیروزه‌ای', '#4f46e5' => 'نیلی', '#2563eb' => 'آبی', '#7c3aed' => 'بنفش', '#db2777' => 'صورتی', '#e11d48' => 'سرخ', '#ea580c' => 'نارنجی', '#d97706' => 'کهربایی', '#16a34a' => 'سبز', '#0891b2' => 'آبی‌سبز', '#475569' => 'گرافیتی'];
    /** نام تنظیم سایت برای هر کلید ظاهری. */
    public const SITE_SETTINGS = ['mode' => 'UI Mode', 'accent' => 'UI Accent', 'radius' => 'UI Radius', 'density' => 'UI Density', 'scale' => 'UI Scale', 'font' => 'UI Font', 'bg' => 'UI Background', 'glass' => 'UI Glass', 'layout' => 'UI Layout', 'motion' => 'UI Motion', 'skin' => 'UI Skin'];
    public const DEFAULTS = ['mode' => 'auto', 'accent' => '#0d9488', 'radius' => 'normal', 'density' => 'normal', 'scale' => '100', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium', 'layout' => 'sidebar', 'motion' => 'full', 'skin' => 'standard'];

    /** قالب‌های آمادهٔ ظاهر. */
    public const PRESETS = [
        'classic'  => ['name' => 'کلاسیک', 'mode' => 'auto', 'accent' => '#0d9488', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium', 'skin' => 'standard'],
        'ocean'    => ['name' => 'اقیانوس', 'mode' => 'light', 'accent' => '#2563eb', 'radius' => 'round', 'density' => 'normal', 'font' => 'vazir', 'bg' => 'mesh', 'glass' => 'high', 'skin' => 'standard'],
        'aurora'   => ['name' => 'شفق', 'mode' => 'dark', 'accent' => '#7c3aed', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'high', 'skin' => 'standard'],
        'sunset'   => ['name' => 'غروب', 'mode' => 'light', 'accent' => '#ea580c', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'mesh', 'glass' => 'medium', 'skin' => 'standard'],
        'rose'     => ['name' => 'گل‌سرخ', 'mode' => 'light', 'accent' => '#db2777', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium', 'skin' => 'standard'],
        'forest'   => ['name' => 'جنگل', 'mode' => 'dark', 'accent' => '#16a34a', 'radius' => 'normal', 'density' => 'normal', 'font' => 'vazir', 'bg' => 'mesh', 'glass' => 'low', 'skin' => 'standard'],
        'graphite' => ['name' => 'گرافیت', 'mode' => 'dark', 'accent' => '#475569', 'radius' => 'sharp', 'density' => 'compact', 'font' => 'vazir', 'bg' => 'plain', 'glass' => 'off', 'skin' => 'standard'],
        'paper'    => ['name' => 'کاغذ', 'mode' => 'light', 'accent' => '#d97706', 'radius' => 'sharp', 'density' => 'comfortable', 'font' => 'alibaba', 'bg' => 'dots', 'glass' => 'off', 'skin' => 'standard'],
        'indigo'   => ['name' => 'نیلی', 'mode' => 'auto', 'accent' => '#4f46e5', 'radius' => 'normal', 'density' => 'normal', 'font' => 'alibaba', 'bg' => 'aurora', 'glass' => 'medium', 'skin' => 'standard'],
        'liquid_light' => ['name' => 'شیشه‌ای روشن', 'mode' => 'light', 'accent' => '#0ea5e9', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'vazir', 'bg' => 'mesh', 'glass' => 'high', 'skin' => 'liquid'],
        'liquid_dark'  => ['name' => 'شیشه‌ای تیره', 'mode' => 'dark', 'accent' => '#8b5cf6', 'radius' => 'round', 'density' => 'comfortable', 'font' => 'vazir', 'bg' => 'aurora', 'glass' => 'high', 'skin' => 'liquid'],
    ];

    private static ?array $cache = null;
    private static ?array $fontCache = null;

    /** @return array<string,array<string,string>> گزینه‌های هر کلید (برای اعتبارسنجی و ساخت فرم) */
    public static function options(): array {
        return ['mode' => self::MODES, 'radius' => self::RADII, 'density' => self::DENSITIES, 'scale' => self::SCALES, 'font' => self::fonts(), 'bg' => self::BACKGROUNDS, 'glass' => self::GLASS, 'layout' => self::LAYOUTS, 'motion' => self::MOTION, 'skin' => self::SKINS];
    }

    /** فونت‌های قابل انتخاب (id => عنوان): داخلی + فونت‌هایی که مدیر افزوده است. @return array<string,string> */
    public static function fonts(): array {
        $out = self::FONTS;
        foreach (self::customFonts() as $id => $f) {
            $out[$id] = $f['name'];
        }
        return $out;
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
        DB::query("DELETE FROM user_prefs WHERE user_id = :u AND pref <> 'tour_seen'", [':u' => $uid]);   // بازنشانی ظاهر، تور را برنمی‌گرداند
        self::flush();
    }

    public static function flush(): void {
        self::$cache = null;
        self::$fontCache = null;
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
            . '" data-glass="' . e($e['glass']) . '" data-motion="' . e($e['motion']) . '" data-skin="' . e($e['skin'] ?? self::DEFAULTS['skin']) . '"';
    }

    /** @return array{logo:string,logo_dark:string,favicon:string} آدرس‌های برند (سفارشی یا پیش‌فرض) */
    public static function brand(): array {
        global $CFG;
        $url = function (string $kind, string $setting, string $default) use ($CFG): string {
            $f = self::s($setting);
            return $f !== '' ? $CFG->wwwroot . '/brand/' . $kind . '?v=' . substr(md5($f), 0, 8) : $default;
        };
        $asset = fn(string $file): string => $CFG->assets . '/images/' . $file . '?v=' . (int)@filemtime(__DIR__ . '/../views/assets/images/' . $file);
        return [
            'logo' => $url('logo', 'Brand Logo', $asset('logo-light.png')),
            'logo_dark' => $url('logo_dark', 'Brand Logo Dark', self::s('Brand Logo') !== '' && self::s('Brand Logo Dark') === '' ? $CFG->wwwroot . '/brand/logo?v=' . substr(md5(self::s('Brand Logo')), 0, 8) : $asset('logo-dark.png')),
            'favicon' => $url('favicon', 'Brand Favicon', $asset('favicon.ico')),
        ];
    }

    /* ------------------------ فونت‌های افزوده‌شده از پنل ------------------------ */
    public const MAX_CUSTOM_FONTS = 6;
    /** فرمت‌های مجاز فونت: پسوند ← نوع MIME و مقدار format() در CSS. */
    public const FONT_FORMATS = [
        'woff2' => ['mime' => 'font/woff2', 'css' => 'woff2'],
        'woff'  => ['mime' => 'font/woff', 'css' => 'woff'],
        'ttf'   => ['mime' => 'font/ttf', 'css' => 'truetype'],
        'otf'   => ['mime' => 'font/otf', 'css' => 'opentype'],
    ];

    /** @return array<string,array{id:string,name:string,ext:string,v:string,size:int}> فونت‌های معتبرِ افزوده‌شده؛ کلید = id (مثل cf_1a2b3c) */
    public static function customFonts(): array {
        if (self::$fontCache !== null) {
            return self::$fontCache;
        }
        $rows = json_decode(self::s('UI Custom Fonts'), true);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            if (!is_array($r) || count($out) >= self::MAX_CUSTOM_FONTS) {
                continue;
            }
            $id = (string)($r['id'] ?? '');
            $ext = (string)($r['ext'] ?? '');
            $v = (string)($r['v'] ?? '');
            $name = self::cleanName((string)($r['name'] ?? ''));
            if (!preg_match('/^cf_[0-9a-f]{6}$/', $id) || isset($out[$id]) || !isset(self::FONT_FORMATS[$ext]) || !preg_match('/^[0-9a-f]{8}$/', $v) || $name === null) {
                continue;
            }
            $out[$id] = ['id' => $id, 'name' => $name, 'ext' => $ext, 'v' => $v, 'size' => max(0, (int)($r['size'] ?? 0))];
        }
        return self::$fontCache = $out;
    }

    private static function fontNameTaken(string $name): bool {
        $n = mb_strtolower($name, 'UTF-8');
        foreach (array_merge(array_values(self::FONTS), array_column(self::customFonts(), 'name')) as $t) {
            if (mb_strtolower((string)$t, 'UTF-8') === $n) {
                return true;
            }
        }
        return false;
    }

    /** فونت را در فهرست ثبت می‌کند (خودِ فایل را Fonts::store جابه‌جا می‌کند). @return array{ok:bool,msg:string,id?:string} */
    public static function addFont(string $name, string $ext, int $size, string $v): array {
        $clean = self::cleanName($name);
        if ($clean === null) {
            return ['ok' => false, 'msg' => 'نام فونت باید بین ' . self::THEME_NAME_MIN . ' تا ' . self::THEME_NAME_MAX . ' نویسه باشد.'];
        }
        if (!isset(self::FONT_FORMATS[$ext]) || !preg_match('/^[0-9a-f]{8}$/', $v)) {
            return ['ok' => false, 'msg' => 'فرمت فونت نامعتبر است.'];
        }
        $all = self::customFonts();
        if (count($all) >= self::MAX_CUSTOM_FONTS) {
            return ['ok' => false, 'msg' => 'حداکثر ' . self::MAX_CUSTOM_FONTS . ' فونت مجاز است؛ یکی را حذف کنید.'];
        }
        if (self::fontNameTaken($clean)) {
            return ['ok' => false, 'msg' => 'این نام قبلاً برای یک فونت استفاده شده است.'];
        }
        do {
            $id = 'cf_' . bin2hex(random_bytes(3));
        } while (isset($all[$id]));
        $all[$id] = ['id' => $id, 'name' => $clean, 'ext' => $ext, 'v' => $v, 'size' => max(0, $size)];
        Setting::write('UI Custom Fonts', (string)json_encode(array_values($all), JSON_UNESCAPED_UNICODE));
        self::flush();
        return ['ok' => true, 'msg' => 'فونت افزوده شد.', 'id' => $id];
    }

    /**
     * فونت را از فهرست برمی‌دارد و ارجاع‌ها را پاک می‌کند: اگر فونت پیش‌فرض سایت بود به پیش‌فرض برمی‌گردد و انتخاب شخصی کاربران حذف می‌شود.
     * (تم‌های دلخواهی که این فونت را داشتند هنگام خواندن بدون فونت می‌شوند.) فایل را Fonts::remove پاک می‌کند.
     * @return array{id:string,name:string,ext:string,v:string,size:int}|null فونت حذف‌شده یا null
     */
    public static function removeFont(string $id): ?array {
        $all = self::customFonts();
        if (!isset($all[$id])) {
            return null;
        }
        $gone = $all[$id];
        unset($all[$id]);
        Setting::write('UI Custom Fonts', (string)json_encode(array_values($all), JSON_UNESCAPED_UNICODE));
        if (self::s('UI Font') === $id) {
            Setting::write('UI Font', self::DEFAULTS['font']);
        }
        try {
            DB::query("DELETE FROM user_prefs WHERE pref = 'font' AND value = :v", [':v' => $id]);
        } catch (Throwable $e) {
        }
        self::flush();
        return $gone;
    }

    /** @font-face و قاعدهٔ data-font برای هر فونت افزوده‌شده (فقط توکن‌های اعتبارسنجی‌شده؛ فونت تا وقتی استفاده نشود دانلود نمی‌شود). */
    public static function fontCss(): string {
        global $CFG;
        $fonts = self::customFonts();
        if (!$fonts) {
            return '';
        }
        $base = preg_replace('/["\'\\\\<>\s]/', '', rtrim((string)($CFG->wwwroot ?? ''), '/'));
        $css = '';
        foreach ($fonts as $id => $f) {
            $css .= '@font-face{font-family:"' . $id . '";font-weight:100 900;font-style:normal;font-display:swap;src:url("' . $base . '/font/' . $id . '?v=' . $f['v'] . '") format("' . self::FONT_FORMATS[$f['ext']]['css'] . '")}'
                . '[data-font="' . $id . '"]{--font:"' . $id . '","Vazirmatn",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif}' . "\n";
        }
        return $css;
    }

    /* ------------------------ تم‌های نام‌دار (آماده + دلخواه) ------------------------ */
    public const MAX_CUSTOM_THEMES = 12;
    private const THEME_NAME_MIN = 2;
    private const THEME_NAME_MAX = 30;
    private const REF_RE = '/^(preset|custom):([a-z0-9_]{1,16})$/';

    /**
     * نام تم/فونت را پاک‌سازی می‌کند: فاصله‌ها یکی، بدون < >، نویسهٔ کنترلی، فاصلهٔ صفرعرض، BOM و علامت‌های تغییر جهت متن (قابل جعل).
     * نیم‌فاصلهٔ فارسی (ZWNJ) حفظ می‌شود. نامعتبر = null.
     */
    private static function cleanName(string $name): ?string {
        $name = trim((string)preg_replace('/[\p{Cc}\x{200B}\x{FEFF}\x{202A}-\x{202E}\x{2066}-\x{2069}\s]+/u', ' ', str_replace(['<', '>'], '', $name)));
        $len = mb_strlen($name, 'UTF-8');
        return ($len >= self::THEME_NAME_MIN && $len <= self::THEME_NAME_MAX) ? $name : null;
    }

    /** @return array<string,array{id:string,name:string,values:array<string,string>}> تم‌های دلخواهِ معتبر؛ کلید = id */
    public static function customThemes(): array {
        $rows = json_decode(self::s('UI Custom Themes'), true);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row) || count($out) >= self::MAX_CUSTOM_THEMES) {
                continue;
            }
            $id = (string)($row['id'] ?? '');
            $name = self::cleanName((string)($row['name'] ?? ''));
            $values = self::clean(is_array($row['values'] ?? null) ? $row['values'] : []);
            if (!preg_match('/^[a-z0-9_]{1,16}$/', $id) || isset($out[$id]) || $name === null || !$values) {
                continue;
            }
            $out[$id] = ['id' => $id, 'name' => $name, 'values' => $values];
        }
        return $out;
    }

    /**
     * فهرست یکپارچهٔ تم‌ها: ابتدا قالب‌های آماده، سپس تم‌های دلخواه.
     * @return array<string,array{ref:string,kind:string,id:string,name:string,values:array<string,string>}> کلید = ref (مثل preset:ocean یا custom:c1a2b3)
     */
    public static function themes(): array {
        $out = [];
        foreach (self::PRESETS as $id => $p) {
            $out['preset:' . $id] = ['ref' => 'preset:' . $id, 'kind' => 'preset', 'id' => (string)$id, 'name' => (string)$p['name'], 'values' => self::clean(array_diff_key($p, ['name' => 1]))];
        }
        foreach (self::customThemes() as $id => $t) {
            $out['custom:' . $id] = ['ref' => 'custom:' . $id, 'kind' => 'custom', 'id' => $id, 'name' => $t['name'], 'values' => $t['values']];
        }
        return $out;
    }

    /** @return array{ref:string,kind:string,id:string,name:string,values:array<string,string>}|null */
    public static function theme(string $ref): ?array {
        return preg_match(self::REF_RE, $ref) ? (self::themes()[$ref] ?? null) : null;
    }

    private static function nameTaken(string $name, string $exceptId = ''): bool {
        $n = mb_strtolower($name, 'UTF-8');
        foreach (self::themes() as $t) {
            if (!($t['kind'] === 'custom' && $t['id'] === $exceptId) && mb_strtolower($t['name'], 'UTF-8') === $n) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,array{id:string,name:string,values:array<string,string>}> $all */
    private static function storeCustom(array $all): void {
        Setting::write('UI Custom Themes', (string)json_encode(array_values($all), JSON_UNESCAPED_UNICODE));
        self::flush();
    }

    /** @return array{ok:bool,msg:string,id?:string} */
    public static function createTheme(string $name, array $values): array {
        $clean = self::cleanName($name);
        if ($clean === null) {
            return ['ok' => false, 'msg' => 'نام تم باید بین ' . self::THEME_NAME_MIN . ' تا ' . self::THEME_NAME_MAX . ' نویسه باشد.'];
        }
        $v = self::clean($values);
        if (!$v) {
            return ['ok' => false, 'msg' => 'مقدار معتبری برای تم نیست.'];
        }
        $all = self::customThemes();
        if (count($all) >= self::MAX_CUSTOM_THEMES) {
            return ['ok' => false, 'msg' => 'حداکثر ' . self::MAX_CUSTOM_THEMES . ' تم دلخواه مجاز است؛ یکی را حذف کنید.'];
        }
        if (self::nameTaken($clean)) {
            return ['ok' => false, 'msg' => 'این نام قبلاً برای یک تم استفاده شده است.'];
        }
        do {
            $id = 'c' . bin2hex(random_bytes(3));
        } while (isset($all[$id]));
        $all[$id] = ['id' => $id, 'name' => $clean, 'values' => $v];
        self::storeCustom($all);
        return ['ok' => true, 'msg' => 'تم ساخته شد.', 'id' => $id];
    }

    /** نام و/یا مقدارها را ویرایش می‌کند (null = بدون تغییر). اگر این تم، تم پیش‌فرض سایت باشد دوباره روی سایت اعمال می‌شود. @return array{ok:bool,msg:string} */
    public static function updateTheme(string $id, ?string $name, ?array $values): array {
        $all = self::customThemes();
        if (!isset($all[$id])) {
            return ['ok' => false, 'msg' => 'تم پیدا نشد.'];
        }
        if ($name !== null) {
            $clean = self::cleanName($name);
            if ($clean === null) {
                return ['ok' => false, 'msg' => 'نام تم باید بین ' . self::THEME_NAME_MIN . ' تا ' . self::THEME_NAME_MAX . ' نویسه باشد.'];
            }
            if (self::nameTaken($clean, $id)) {
                return ['ok' => false, 'msg' => 'این نام قبلاً برای یک تم استفاده شده است.'];
            }
            $all[$id]['name'] = $clean;
        }
        if ($values !== null) {
            $v = self::clean($values);
            if (!$v) {
                return ['ok' => false, 'msg' => 'مقدار معتبری برای تم نیست.'];
            }
            $all[$id]['values'] = $v;
        }
        self::storeCustom($all);
        if (self::s('UI Default Theme') === 'custom:' . $id) {
            self::setDefault('custom:' . $id);
        }
        return ['ok' => true, 'msg' => 'تم ذخیره شد.'];
    }

    /** حذف تم دلخواه. اگر تم پیش‌فرض بود، فقط نشانهٔ «پیش‌فرض» پاک می‌شود و مقدارهای فعلی سایت می‌مانند. @return array{ok:bool,msg:string} */
    public static function deleteTheme(string $id): array {
        $all = self::customThemes();
        if (!isset($all[$id])) {
            return ['ok' => false, 'msg' => 'تم پیدا نشد.'];
        }
        unset($all[$id]);
        self::storeCustom($all);
        if (self::s('UI Default Theme') === 'custom:' . $id) {
            Setting::write('UI Default Theme', '');
            self::flush();
        }
        return ['ok' => true, 'msg' => 'تم حذف شد.'];
    }

    /** مقدارهای تم را (روی پیش‌فرض‌های کد) به‌عنوان ظاهر پیش‌فرض سایت می‌نویسد و نشانهٔ تم پیش‌فرض را ثبت می‌کند. @return array{ok:bool,msg:string} */
    public static function setDefault(string $ref): array {
        $t = self::theme($ref);
        if ($t === null) {
            return ['ok' => false, 'msg' => 'تم پیدا نشد.'];
        }
        $vals = array_merge(self::DEFAULTS, $t['values']);
        DB::transaction(function () use ($vals, $ref) {
            foreach (self::SITE_SETTINGS as $k => $setting) {
                Setting::write($setting, $vals[$k]);
            }
            Setting::write('UI Default Theme', $ref);
        });
        self::flush();
        return ['ok' => true, 'msg' => 'تم «' . $t['name'] . '» پیش‌فرض سایت شد.'];
    }

    /**
     * تم پیش‌فرض نام‌دار؛ synced=false یعنی بعد از انتخاب، مقدارهای سایت دستی عوض شده‌اند و دیگر با تم یکی نیستند.
     * @return array{ref:string,name:string,synced:bool}|null
     */
    public static function defaultTheme(): ?array {
        $ref = self::s('UI Default Theme');
        $t = self::theme($ref);
        if ($t === null) {
            return null;
        }
        $want = array_merge(self::DEFAULTS, $t['values']);
        $have = self::site();
        ksort($want);
        ksort($have);
        return ['ref' => $ref, 'name' => $t['name'], 'synced' => $want === $have];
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
