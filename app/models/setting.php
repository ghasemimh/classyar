<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * تنظیمات قابل ویرایش توسط مدیر (جدول settings).
 *
 * قاعده‌ی جدا کردن تنظیمات:
 *   - app/config.php  : فقط مقدارهای مخصوص هر نصب و اسرار (دیتابیس، آدرس‌ها، توکن، کلیدهای LTI)
 *   - app/defaults.php: ثابت‌های برنامه (نام جدول‌ها، پیام‌ها، نام وب‌سرویس‌ها)
 *   - جدول settings   : هرچه مدیر باید بتواند از داخل برنامه تغییر دهد (این کلاس)
 */
class Setting {
    /** @var array<string,string>|null کش درخواست جاری */
    private static ?array $cache = null;

    public const GROUP_GENERAL  = 'general';
    public const GROUP_ACADEMIC = 'academic';
    public const GROUP_AUTH     = 'auth';
    public const GROUP_FINANCE  = 'finance';

    private const DEFAULT_TIMES = [
        'times' => [
            ['id' => 1, 'label' => 'زنگ اول دوشنبه'],
            ['id' => 2, 'label' => 'زنگ دوم دوشنبه'],
            ['id' => 3, 'label' => 'زنگ سوم دوشنبه'],
            ['id' => 4, 'label' => 'زنگ چهارم دوشنبه'],
            ['id' => 5, 'label' => 'زنگ اول پنجشنبه'],
            ['id' => 6, 'label' => 'زنگ دوم پنجشنبه'],
            ['id' => 7, 'label' => 'زنگ سوم پنجشنبه'],
            ['id' => 8, 'label' => 'زنگ چهارم پنجشنبه'],
        ],
    ];

    private const DEFAULT_ENGLISH_LEVELS = [
        ['code' => '4110', 'label' => 'استارتر'],
        ['code' => '4113', 'label' => 'بیگینر'],
        ['code' => '4114', 'label' => 'المنتری'],
        ['code' => '4115', 'label' => 'پری اینترمدیت'],
        ['code' => '4116', 'label' => 'اینترمدیت'],
        ['code' => '4118', 'label' => 'آپِر اینترمدیت'],
        ['code' => '4119', 'label' => 'ادونسد'],
        ['code' => '4120', 'label' => 'ادونسد پلاس'],
    ];

    /* ------------------------------------------------------------------ */
    /*  تعریف تنظیمات                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * کلید = نام ردیف در جدول settings (برای سازگاری با دیتابیس‌های موجود تغییر نکرده).
     * type: text | int | times | intlist | levels
     * cfg : اگر پر باشد، مقدار بعد از بارگذاری روی $CFG-><cfg> اعمال می‌شود.
     */
    public static function definitions(): array {
        return [
            'Site Title' => [
                'group' => self::GROUP_GENERAL, 'type' => 'text', 'max' => 80, 'required' => true,
                'default' => 'کلاسیار', 'cfg' => 'sitetitle',
                'label' => 'عنوان سایت', 'help' => 'در عنوان تب مرورگر نمایش داده می‌شود.',
            ],
            'Site Name' => [
                'group' => self::GROUP_GENERAL, 'type' => 'text', 'max' => 60, 'required' => true,
                'default' => 'کلاسیار', 'cfg' => 'sitename',
                'label' => 'نام سایت', 'help' => 'کنار آرم، در پایین صفحه و در صفحه‌ی ورود نمایش داده می‌شود.',
            ],
            'Site Description' => [
                'group' => self::GROUP_GENERAL, 'type' => 'text', 'max' => 160, 'required' => false,
                'default' => 'سامانه مدیریت پویش', 'cfg' => 'sitedescription',
                'label' => 'توضیح کوتاه سایت', 'help' => 'زیرعنوان پیش‌فرض صفحه‌ها.',
            ],
            'Establishment Year Iran' => [
                'group' => self::GROUP_GENERAL, 'type' => 'int', 'min' => 1200, 'max' => 1600,
                'default' => 1334, 'cfg' => 'yearofestablishmentiran',
                'label' => 'سال تأسیس مدرسه (شمسی)', 'help' => 'برای محاسبه‌ی سال گروه (cohort) دانش‌آموزان.',
            ],
            'Establishment Year Gregorian' => [
                'group' => self::GROUP_GENERAL, 'type' => 'int', 'min' => 1800, 'max' => 2200,
                'default' => 1955, 'cfg' => 'yearofestablishmentgregorian',
                'label' => 'سال تأسیس مدرسه (میلادی)', 'help' => 'برای ساخت دانش‌آموز جدید.',
            ],
            'Default English Course' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 1, 'max' => 99999999,
                'default' => 4110, 'cfg' => 'defaultenglish',
                'label' => 'کد درس زبان پیش‌فرض', 'help' => 'سطح زبان دانش‌آموز تازه‌ساخته‌شده.',
            ],
            'English Levels' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'levels',
                'default' => json_encode(self::DEFAULT_ENGLISH_LEVELS, JSON_UNESCAPED_UNICODE),
                'label' => 'سطوح زبان', 'help' => 'هر خط یک سطح: «کد|عنوان»، مثل 4110|استارتر',
            ],
            'Necessary Categories' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'intlist',
                'default' => '7,8',
                'label' => 'دسته‌های الزامی', 'help' => 'شناسه‌ی دسته‌بندی‌هایی که هر دانش‌آموز باید در برنامه‌اش داشته باشد؛ با ویرگول جدا کنید.',
            ],
            'Quantiles Count' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 1, 'max' => 50,
                'default' => 4,
                'label' => 'تعداد گروه‌های زمان ثبت‌نام', 'help' => 'ثبت‌نام در چند نوبت پشت‌سرهم باز می‌شود.',
            ],
            'Quantiles Duration' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 60, 'max' => 604800,
                'default' => 900,
                'label' => 'فاصله‌ی بین نوبت‌ها (ثانیه)', 'help' => 'مثلاً 900 = پانزده دقیقه.',
            ],
            'Academic Years Count' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 1, 'max' => 20,
                'default' => 3,
                'label' => 'تعداد پایه‌های تحصیلی', 'help' => 'مثلاً 3 برای هفتم تا نهم.',
            ],
            'Low Capacity Threshold' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 1, 'max' => 500,
                'default' => 5,
                'label' => 'آستانه‌ی کلاس کم‌جمعیت', 'help' => 'کلاسی که کمتر از این تعداد دانش‌آموز دارد در گزارش برنامه علامت می‌خورد.',
            ],
            'Auth Methods' => [
                'group' => self::GROUP_AUTH, 'type' => 'authmethods',
                'default' => 'lti', 'cfg' => 'authmethods',
                'label' => 'روش‌های ورود', 'help' => 'حداقل یک روش باید فعال باشد.',
            ],
            'Login Timeout' => [
                'group' => self::GROUP_AUTH, 'type' => 'int', 'min' => 5, 'max' => 120,
                'default' => 30,
                'label' => 'مهلت ورود با رمز (ثانیه)',
                'help' => 'چند ثانیه منتظر پاسخ مودل بمانیم. اگر مودل سرد/کند است و بار اول خطا می‌دهد، عدد را بیشتر کنید (مثلاً 60). حداکثر 120؛ زمان وب‌سرور شما هم باید بیشتر از این باشد.',
            ],
            'Price Multiplier' => [
                'group' => self::GROUP_FINANCE, 'type' => 'int', 'min' => 1, 'max' => 1000000,
                'default' => 1000,
                'label' => 'ضریب تبدیل قیمت کلاس به تومان',
                'help' => 'قیمت کلاس‌ها در این ضریب ضرب می‌شود. اگر قیمت‌ها را به «هزار تومان» وارد کرده‌اید (مثل app8) 1000؛ اگر به تومان کامل وارد کرده‌اید 1.',
            ],
            'Invoice Intro' => [
                'group' => self::GROUP_FINANCE, 'type' => 'longtext', 'max' => 1000,
                'default' => 'با اهدای سلام و احترام، لیست هزینه‌ها و ملزومات کلاس‌های انتخابی فرزندتان به شرح زیر به اطلاع می‌رسد:',
                'label' => 'متن ابتدای نامهٔ مالی', 'help' => 'بالای جدول فاکتور چاپ می‌شود. بالای آن «ولیّ گرامی دانش‌آموز: …» خودکار نوشته می‌شود.',
            ],
            'Invoice Payment Info' => [
                'group' => self::GROUP_FINANCE, 'type' => 'longtext', 'max' => 1500,
                'default' => "لطفاً وجه را به حساب مدرسه واریز کنید و رسید پرداخت را به امور مالی ارسال کنید.\nشمارهٔ کارت: —\nشمارهٔ شبا: —",
                'label' => 'راهنمای پرداخت (مهلت، شماره کارت و شبا، …)', 'help' => 'هر خط یک پاراگراف؛ زیر جدول فاکتور چاپ می‌شود. اطلاعات حساب مدرسه را اینجا بنویس (در کد ذخیره نمی‌شود).',
            ],
            'Invoice Signature' => [
                'group' => self::GROUP_FINANCE, 'type' => 'longtext', 'max' => 500,
                'default' => "از اقدام به موقع جنابعالی سپاسگزاریم\nبا تقدیم احترام\n{school}",
                'label' => 'امضای پایین نامه', 'help' => '{school} با عنوان سایت جایگزین می‌شود.',
            ],
            'Invoice Extras' => [
                'group' => self::GROUP_FINANCE, 'type' => 'extras',
                'default' => '{}',
                'label' => 'ملزومات و هزینه‌های ثابت هر پایه (JSON)',
                'help' => 'مثال: {"7":[{"name":"جزوه هندسه","price":40}],"8":[],"9":[]} — کلیدها شمارهٔ پایه (7 تا 9) و قیمت‌ها هم‌واحد قیمت کلاس‌ها (قبل از ضریب).',
            ],
            'SMS Template' => [
                'group' => self::GROUP_FINANCE, 'type' => 'longtext', 'max' => 300,
                'default' => '{name} عزیز، مجموع هزینهٔ کلاس‌های انتخابی شما {total} تومان است.',
                'label' => 'متن پیش‌فرض پیامک مالی', 'help' => 'جایگزین‌ها: {name} نام دانش‌آموز، {total} جمع (تومان). کلید و خط پیامک sms.ir در app/config.php تنظیم می‌شود.',
            ],
            'Times Information' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'times',
                'default' => json_encode(self::DEFAULT_TIMES, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                'label' => 'زنگ‌های هفته', 'help' => 'JSON با کلید times؛ هر زنگ یک id یکتا و یک label دارد. id زنگ‌هایی که کلاس دارند را تغییر نده.',
            ],
        ];
    }

    public static function groupLabels(): array {
        return [
            self::GROUP_GENERAL  => 'عمومی',
            self::GROUP_ACADEMIC => 'آموزشی',
            self::GROUP_AUTH     => 'ورود',
            self::GROUP_FINANCE  => 'مالی',
        ];
    }

    public static function namesInGroup(string $group): array {
        return array_keys(array_filter(self::definitions(), fn($d) => $d['group'] === $group));
    }

    /* ------------------------------------------------------------------ */
    /*  خواندن                                                             */
    /* ------------------------------------------------------------------ */

    private static function load(): array {
        if (self::$cache === null) {
            global $CFG;
            self::$cache = [];
            foreach (DB::getAll("SELECT `name`, `value` FROM {$CFG->settingstable}") as $row) {
                self::$cache[(string)$row['name']] = (string)($row['value'] ?? '');
            }
        }
        return self::$cache;
    }

    public static function flushCache(): void {
        self::$cache = null;
    }

    /** مقدار خام ذخیره‌شده؛ اگر ردیف وجود نداشته باشد null (رفتار قدیمی). */
    public static function getSetting($name) {
        $all = self::load();
        return array_key_exists($name, $all) ? $all[$name] : null;
    }

    /** مقدار ذخیره‌شده یا پیش‌فرض تعریف‌شده. */
    public static function get(string $name) {
        $raw = self::getSetting($name);
        if ($raw !== null && trim($raw) !== '') {
            return $raw;
        }
        $def = self::definitions()[$name] ?? null;
        return $def ? (string)$def['default'] : null;
    }

    /** برای فرم: مقدار قابل‌ویرایش (مثلاً «سطح‌های زبان» به شکل خط‌به‌خط). */
    public static function formValue(string $name): string {
        $value = (string)self::get($name);
        $def = self::definitions()[$name] ?? null;
        if ($def && $def['type'] === 'levels') {
            $lines = [];
            foreach ((array)json_decode($value, true) as $row) {
                if (is_array($row) && isset($row['code'])) {
                    $lines[] = trim((string)$row['code']) . '|' . trim((string)($row['label'] ?? ''));
                } elseif (is_scalar($row)) {
                    $lines[] = trim((string)$row);
                }
            }
            return implode("\n", $lines);
        }
        return $value;
    }

    /** مقدارهای ذخیره‌شده را روی $CFG اعمال می‌کند (بعد از آماده شدن دیتابیس). */
    public static function applyToConfig(): void {
        global $CFG;
        foreach (self::definitions() as $name => $def) {
            if (empty($def['cfg'])) {
                continue;
            }
            $raw = self::getSetting($name);
            if ($raw === null || trim($raw) === '') {
                continue;
            }
            $CFG->{$def['cfg']} = $def['type'] === 'int' ? (int)$raw : $raw;
        }
        $CFG->siteiconurl = $CFG->siteiconurl ?? ($CFG->assets . '/images/site-icon.png');
    }

    /* ------------------------------------------------------------------ */
    /*  اعتبارسنجی و نوشتن                                                  */
    /* ------------------------------------------------------------------ */

    /** @return array{0:bool,1:string} [موفق؟، مقدار نرمال‌شده یا پیام خطا] */
    public static function validate(string $name, string $raw): array {
        $def = self::definitions()[$name] ?? null;
        if (!$def) {
            return [false, 'تنظیم ناشناخته است.'];
        }
        $label = $def['label'];
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        switch ($def['type']) {
            case 'text':
                $value = trim(preg_replace('/\s+/u', ' ', $raw));
                if (!empty($def['required']) && $value === '') {
                    return [false, "«{$label}» نمی‌تواند خالی باشد."];
                }
                if (mb_strlen($value, 'UTF-8') > $def['max']) {
                    return [false, "«{$label}» حداکثر {$def['max']} نویسه می‌تواند باشد."];
                }
                return [true, $value];

            case 'longtext':
                $value = trim($raw);
                if (mb_strlen($value, 'UTF-8') > $def['max']) {
                    return [false, "«{$label}» حداکثر {$def['max']} نویسه می‌تواند باشد."];
                }
                return [true, $value];

            case 'extras':
                $value = trim($raw);
                if ($value === '') {
                    return [true, '{}'];
                }
                $data = json_decode($value, true);
                if (!is_array($data)) {
                    return [false, "«{$label}»: JSON معتبر نیست."];
                }
                $clean = [];
                foreach ($data as $grade => $items) {
                    $g = (string)$grade;
                    if (!preg_match('/^\d{1,2}$/', $g) || !is_array($items)) {
                        return [false, "«{$label}»: کلید پایه باید عدد باشد و مقدارش فهرست."];
                    }
                    foreach ($items as $item) {
                        $name = is_array($item) ? trim((string)($item['name'] ?? '')) : '';
                        $price = is_array($item) ? ($item['price'] ?? null) : null;
                        if ($name === '' || mb_strlen($name, 'UTF-8') > 100 || !is_numeric($price) || (float)$price < 0) {
                            return [false, "«{$label}»: هر مورد به «name» (حداکثر ۱۰۰ نویسه) و «price» عددی نیاز دارد."];
                        }
                        $clean[$g][] = ['name' => $name, 'price' => $price + 0];
                    }
                }
                return [true, json_encode($clean, JSON_UNESCAPED_UNICODE)];

            case 'int':
                $value = trim(strtr($raw, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
                if (!preg_match('/^\d{1,9}$/', $value)) {
                    return [false, "«{$label}» باید یک عدد صحیح باشد."];
                }
                $n = (int)$value;
                if ($n < $def['min'] || $n > $def['max']) {
                    return [false, "«{$label}» باید بین {$def['min']} و {$def['max']} باشد."];
                }
                return [true, (string)$n];

            case 'intlist':
                $ids = [];
                foreach (preg_split('/[\s,،]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                    if (!preg_match('/^\d{1,9}$/', $part) || (int)$part <= 0) {
                        return [false, "«{$label}»: فقط عدد مثبت و جداشده با ویرگول بنویس."];
                    }
                    $ids[] = (int)$part;
                }
                return [true, implode(',', array_values(array_unique($ids)))];

            case 'authmethods':
                $allowed = ['lti', 'password'];
                $picked = [];
                foreach (preg_split('/[\s,]+/', strtolower(trim($raw)), -1, PREG_SPLIT_NO_EMPTY) as $m) {
                    if (!in_array($m, $allowed, true)) {
                        return [false, "«{$label}»: روش ناشناخته ({$m})."];
                    }
                    $picked[$m] = true;
                }
                if (!$picked) {
                    return [false, 'حداقل یک روش ورود باید فعال باشد.'];
                }
                return [true, implode(',', array_filter($allowed, fn($m) => isset($picked[$m])))];

            case 'levels':
                $out = [];
                $seen = [];
                foreach (explode("\n", $raw) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    [$code, $title] = array_pad(explode('|', $line, 2), 2, '');
                    $code = trim($code);
                    if (!preg_match('/^\d{1,9}$/', $code)) {
                        return [false, "«{$label}»: کد هر سطح باید عدد باشد (خط: {$line})."];
                    }
                    if (isset($seen[$code])) {
                        return [false, "«{$label}»: کد {$code} تکراری است."];
                    }
                    $seen[$code] = true;
                    $out[] = ['code' => $code, 'label' => trim($title)];
                }
                if (!$out) {
                    return [false, "«{$label}» باید حداقل یک سطح داشته باشد."];
                }
                return [true, json_encode($out, JSON_UNESCAPED_UNICODE)];

            case 'times':
                $data = json_decode($raw, true);
                if (!is_array($data) || !isset($data['times']) || !is_array($data['times']) || !$data['times']) {
                    return [false, "«{$label}» باید JSON معتبر با کلید times و حداقل یک زنگ باشد."];
                }
                $ids = [];
                $times = [];
                foreach ($data['times'] as $t) {
                    $id = is_array($t) && isset($t['id']) && is_numeric($t['id']) ? (int)$t['id'] : 0;
                    $title = is_array($t) ? trim((string)($t['label'] ?? '')) : '';
                    if ($id <= 0 || $title === '' || mb_strlen($title, 'UTF-8') > 60) {
                        return [false, "«{$label}»: هر زنگ باید id عددی مثبت و label غیرخالی (حداکثر ۶۰ نویسه) داشته باشد."];
                    }
                    if (isset($ids[$id])) {
                        return [false, "«{$label}»: id شماره {$id} تکراری است."];
                    }
                    $ids[$id] = true;
                    $times[] = ['id' => $id, 'label' => $title];
                }
                return [true, json_encode(['times' => $times], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
        }
        return [false, 'نوع تنظیم پشتیبانی نمی‌شود.'];
    }

    /** مقدار را (پس از اعتبارسنجی) ذخیره می‌کند. @return array{0:bool,1:string} */
    public static function set(string $name, string $raw): array {
        [$ok, $value] = self::validate($name, $raw);
        if (!$ok) {
            return [false, $value];
        }
        self::write($name, $value);
        return [true, $value];
    }

    /** بدون اعتبارسنجی؛ فقط برای مقداردهی اولیه‌ی مطمئن (مهاجرت/نصب). */
    public static function write(string $name, string $value): void {
        global $CFG;
        $table = $CFG->settingstable;
        $row = DB::getRow("SELECT `id` FROM {$table} WHERE `name` = :n LIMIT 1", [':n' => $name]);
        if ($row) {
            DB::query("UPDATE {$table} SET `value` = :v WHERE `id` = :id", [':v' => $value, ':id' => (int)$row['id']]);
        } else {
            DB::query("INSERT INTO {$table} (`name`, `value`) VALUES (:n, :v)", [':n' => $name, ':v' => $value]);
        }
        self::flushCache();
    }

    /** ردیف‌های ناموجود را با پیش‌فرض (یا مقدار فعلی $CFG برای نصب‌های قدیمی) می‌سازد. @return string[] نام‌های ساخته‌شده */
    public static function seedMissing(): array {
        global $CFG;
        $created = [];
        foreach (self::definitions() as $name => $def) {
            if (self::getSetting($name) !== null) {
                continue;
            }
            $value = (string)$def['default'];
            // نصب‌های قدیمی: مقدار فعلی config.php حفظ شود.
            if (!empty($def['cfg']) && isset($CFG->{$def['cfg']})) {
                $value = (string)$CFG->{$def['cfg']};
            }
            self::write($name, $value);
            $created[] = $name;
        }
        return $created;
    }
}
