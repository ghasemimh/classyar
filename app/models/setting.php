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
    public const GROUP_MOODLE   = 'moodle';
    public const GROUP_APPEARANCE = 'appearance';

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
                'default' => '7,8', 'allow_empty' => true,
                'label' => 'دسته‌های الزامی', 'help' => 'شناسه‌ی دسته‌بندی‌هایی که هر دانش‌آموز باید در برنامه‌اش داشته باشد؛ با ویرگول جدا کنید.',
            ],
            'Language Categories' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'intlist', 'default' => '',
                'label' => 'دسته‌های زبان', 'help' => 'شناسهٔ دسته‌ها با ویرگول. خالی = تشخیص خودکار از نام دسته.',
            ],
            'Sport Categories' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'intlist', 'default' => '',
                'label' => 'دسته‌های ورزشی', 'help' => 'شناسهٔ دسته‌ها با ویرگول. خالی = تشخیص خودکار از نام دسته.',
            ],
            'Sport Prefixes' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'text', 'max' => 200, 'default' => '',
                'label' => 'پیشوند کد درس‌های ورزشی', 'help' => 'با ویرگول انگلیسی (,) جدا کنید. خالی = بدون پیشوند.',
            ],
            'Prerequisite Enforcement' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'bool', 'default' => 0,
                'label' => 'پیش‌نیاز برای دانش‌آموز اجباری باشد', 'help' => 'پیش از روشن‌کردن، پیش‌نیاز کلاس‌ها را بازبینی کنید.',
            ],
            'Prerequisite Requests Enabled' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'bool', 'default' => 1,
                'label' => 'دانش‌آموز بتواند مجوز پیش‌نیاز درخواست کند', 'help' => 'فقط وقتی اجبار پیش‌نیاز روشن است.',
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
            'Require Known Grade' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'bool', 'default' => '0',
                'label' => 'ثبت‌نام خودِ دانش‌آموز فقط با پایهٔ مشخص',
                'help' => 'اگر روشن باشد، دانش‌آموزِ بدون سال ورودی یا خارج از پایه‌های ۷ تا ۹ خودش ثبت‌نام نمی‌کند. اگر خاموش باشد با ظرفیت پایهٔ هفتم حساب می‌شود.',
            ],
            'Academic Years Count' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'int', 'min' => 1, 'max' => 20,
                'default' => 3, 'hidden' => true,   // مصرف‌کننده ندارد؛ پایه‌ها فعلاً ۷ تا ۹ ثابت‌اند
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
            'User Sync Enabled' => [
                'group' => self::GROUP_AUTH, 'type' => 'bool', 'default' => 1, 'hidden' => true,
                'label' => 'همگام‌سازی پس‌زمینه‌ی کاربران با مودل', 'help' => 'مشخصات کاربران را دسته‌ای و بعد از ارسال پاسخ به کش محلی می‌آورد؛ صفحه‌ها منتظرش نمی‌مانند.',
            ],
            'User Sync Interval' => [
                'group' => self::GROUP_AUTH, 'type' => 'int', 'min' => 5, 'max' => 1440, 'default' => 15, 'hidden' => true,
                'label' => 'فاصله‌ی اجرای همگام‌سازی کاربران (دقیقه)', 'help' => 'حداقل فاصله‌ی دو اجرا.',
            ],
            'User Sync Batch' => [
                'group' => self::GROUP_AUTH, 'type' => 'int', 'min' => 10, 'max' => 100, 'default' => 50, 'hidden' => true,
                'label' => 'اندازه‌ی هر دسته‌ی همگام‌سازی کاربران', 'help' => 'تعداد کاربر در هر فراخوانی مودل.',
            ],
            'Emergency Login Mode' => [
                'group' => self::GROUP_AUTH, 'type' => 'select', 'default' => 'off', 'hidden' => true,
                'options' => ['off' => 'خاموش', 'outage' => 'فقط هنگام قطعی مودل', 'always' => 'همیشه'],
                'label' => 'ورود اضطراری مدیر', 'help' => 'با tools/local-admin.php تنظیم می‌شود. خاموش = مسیر /login/emergency وجود ندارد.',
            ],
            'Emergency Allowed IPs' => [
                'group' => self::GROUP_AUTH, 'type' => 'text', 'max' => 400, 'ltr' => true, 'default' => '', 'hidden' => true,
                'label' => 'IPهای مجاز ورود اضطراری', 'help' => 'IP یا CIDR با فاصله/ویرگول جدا شود؛ خالی = هر IP.',
            ],
            'Emergency Session Minutes' => [
                'group' => self::GROUP_AUTH, 'type' => 'int', 'min' => 10, 'max' => 480, 'default' => 60, 'hidden' => true,
                'label' => 'حداکثر عمر سشن اضطراری (دقیقه)', 'help' => 'کوتاه‌تر از ورود عادی است.',
            ],
            'Profile Cache Max Age' => [
                'group' => self::GROUP_AUTH, 'type' => 'int', 'min' => 1, 'max' => 365, 'default' => 30, 'hidden' => true,
                'label' => 'حداکثر سن کش مشخصات کاربر (روز)', 'help' => 'اگر مودل در دسترس نباشد، ورود LTI با کشی که از این قدیمی‌تر نباشد انجام می‌شود.',
            ],
            'Site URL' => [
                'group' => self::GROUP_GENERAL, 'type' => 'url', 'ltr' => true,
                'default' => '', 'cfg' => 'wwwroot',
                'label' => 'آدرس سایت کلاسیار', 'help' => 'مثال: https://school.example/classyar — خالی = تشخیص خودکار. آدرس‌های LTI از همین ساخته می‌شود.',
            ],
            'Debug Mode' => [
                'group' => self::GROUP_GENERAL, 'type' => 'bool',
                'default' => 0, 'cfg' => 'debug',
                'label' => 'حالت اشکال‌زدایی', 'help' => 'جزئیات خطا را روی صفحه نشان می‌دهد. فقط موقت و هنگام رفع مشکل روشن کنید؛ در سایت واقعی خاموش بماند.',
            ],
            'Moodle URL' => [
                'group' => self::GROUP_MOODLE, 'type' => 'url', 'ltr' => true,
                'default' => '', 'cfg' => 'wwwroot', 'obj' => 'MDL',
                'label' => 'آدرس مودل', 'help' => 'بدون «/» آخر. مثال: https://lms.school.example',
            ],
            'Moodle Token' => [
                'group' => self::GROUP_MOODLE, 'type' => 'secret', 'ltr' => true, 'max' => 200,
                'default' => '', 'cfg' => 'token', 'obj' => 'MDL',
                'label' => 'توکن وب‌سرویس مودل', 'help' => 'مدیریت سایت مودل ← سرور ← وب‌سرویس‌ها ← مدیریت توکن‌ها. پس از ذخیره دیگر نمایش داده نمی‌شود.',
            ],
            'Moodle Login Service' => [
                'group' => self::GROUP_MOODLE, 'type' => 'text', 'ltr' => true, 'max' => 60,
                'default' => 'moodle_mobile_app', 'cfg' => 'login_service', 'obj' => 'MDL',
                'label' => 'سرویس صدور توکن برای ورود با رمز', 'help' => 'نام کوتاه سرویس مودل (پیش‌فرض moodle_mobile_app).',
            ],
            'Moodle Verify SSL' => [
                'group' => self::GROUP_MOODLE, 'type' => 'bool',
                'default' => 1, 'cfg' => 'verify_ssl', 'obj' => 'MDL',
                'label' => 'بررسی گواهی SSL مودل', 'help' => 'فقط برای مودل آزمایشی با گواهی خودامضا خاموش کنید.',
            ],
            'Moodle CA Bundle' => [
                'group' => self::GROUP_MOODLE, 'type' => 'text', 'ltr' => true, 'max' => 255,
                'default' => '', 'cfg' => 'ca_bundle', 'obj' => 'MDL',
                'label' => 'مسیر بستهٔ CA (اختیاری)', 'help' => 'مسیر فایل cacert.pem روی سرور؛ خالی = پیش‌فرض سرور.',
            ],
            'Moodle Teacher Role Id' => [
                'group' => self::GROUP_MOODLE, 'type' => 'int', 'min' => 1, 'max' => 999,
                'default' => 3, 'cfg' => 'teacherRoleId', 'obj' => 'MDL',
                'label' => 'شناسهٔ نقش معلم در مودل', 'help' => 'معمولاً 3.',
            ],
            'Moodle Student Role Id' => [
                'group' => self::GROUP_MOODLE, 'type' => 'int', 'min' => 1, 'max' => 999,
                'default' => 5, 'cfg' => 'studentRoleId', 'obj' => 'MDL',
                'label' => 'شناسهٔ نقش دانش‌آموز در مودل', 'help' => 'معمولاً 5.',
            ],
            'Moodle Parent Category Id' => [
                'group' => self::GROUP_MOODLE, 'type' => 'int', 'min' => 0, 'max' => 99999,
                'default' => 1, 'cfg' => 'defaultParentCategoryId', 'obj' => 'MDL',
                'label' => 'شناسهٔ دستهٔ والد دوره‌ها در مودل', 'help' => 'دوره‌های ساخته‌شده در این دسته قرار می‌گیرند.',
            ],
            'LTI Client Id' => [
                'group' => self::GROUP_MOODLE, 'type' => 'text', 'ltr' => true, 'max' => 120,
                'default' => '', 'cfg' => 'client_id', 'obj' => 'LTI',
                'label' => 'LTI: Client ID', 'help' => 'از تنظیمات ابزار خارجی در مودل.',
            ],
            'LTI Deployment Id' => [
                'group' => self::GROUP_MOODLE, 'type' => 'text', 'ltr' => true, 'max' => 120,
                'default' => '', 'cfg' => 'deployment_id', 'obj' => 'LTI',
                'label' => 'LTI: Deployment ID', 'help' => 'از همان صفحهٔ مودل.',
            ],
            'LTI Issuer' => [
                'group' => self::GROUP_MOODLE, 'type' => 'url', 'ltr' => true,
                'default' => '', 'cfg' => 'issuer', 'obj' => 'LTI',
                'label' => 'LTI: Issuer (اختیاری)', 'help' => 'خالی = آدرس مودل.',
            ],
            'LTI Auth URL' => [
                'group' => self::GROUP_MOODLE, 'type' => 'url', 'ltr' => true,
                'default' => '', 'cfg' => 'auth_url', 'obj' => 'LTI',
                'label' => 'LTI: آدرس احراز هویت (اختیاری)', 'help' => 'خالی = {مودل}/mod/lti/auth.php',
            ],
            'LTI Jwks URL' => [
                'group' => self::GROUP_MOODLE, 'type' => 'url', 'ltr' => true,
                'default' => '', 'cfg' => 'jwks_url', 'obj' => 'LTI',
                'label' => 'LTI: آدرس کلیدهای عمومی (اختیاری)', 'help' => 'خالی = {مودل}/mod/lti/certs.php',
            ],
            'LTI Auto Create Students' => [
                'group' => self::GROUP_MOODLE, 'type' => 'bool',
                'default' => 1, 'cfg' => 'autocreate_students', 'obj' => 'LTI',
                'label' => 'ساخت خودکار دانش‌آموز در اولین ورود', 'help' => 'اگر خاموش باشد فقط کاربرانِ از قبل تعریف‌شده وارد می‌شوند.',
            ],
            'LTI Require Binding' => [
                'group' => self::GROUP_MOODLE, 'type' => 'bool',
                'default' => 1, 'cfg' => 'require_binding', 'obj' => 'LTI',
                'label' => 'اتصال هر حساب به یک کاربر مودل', 'help' => 'امنیت بیشتر؛ پیشنهاد می‌شود روشن بماند.',
            ],
            'SMS Api Key' => [
                'group' => self::GROUP_FINANCE, 'type' => 'secret', 'ltr' => true, 'max' => 200,
                'default' => '', 'cfg' => 'sms_api_key',
                'label' => 'پیامک sms.ir: کلید API', 'help' => 'پنل sms.ir ← کلیدهای API. پس از ذخیره نمایش داده نمی‌شود.',
            ],
            'SMS Line' => [
                'group' => self::GROUP_FINANCE, 'type' => 'int', 'min' => 0, 'max' => 99999999999999,
                'default' => 0, 'cfg' => 'sms_line',
                'label' => 'پیامک sms.ir: شمارهٔ خط', 'help' => 'شمارهٔ خط ارسال (فقط ارقام). صفر = پیامک غیرفعال.',
            ],
            'UI Mode' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['auto' => 'خودکار', 'light' => 'روشن', 'dark' => 'تیره'], 'default' => 'auto', 'label' => 'حالت نمایش پیش‌فرض', 'help' => 'کاربران می‌توانند برای خودشان عوض کنند.'],
            'UI Accent' => ['group' => self::GROUP_APPEARANCE, 'type' => 'color', 'default' => '#0d9488', 'label' => 'رنگ اصلی', 'help' => 'دکمه‌ها، منو و پیوندها از این رنگ ساخته می‌شوند؛ کنتراست خودکار رعایت می‌شود.'],
            'UI Radius' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['sharp' => 'تیز', 'normal' => 'نرم', 'round' => 'گرد'], 'default' => 'normal', 'label' => 'گوشه‌ها', 'help' => ''],
            'UI Density' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['compact' => 'فشرده', 'normal' => 'معمولی', 'comfortable' => 'راحت'], 'default' => 'normal', 'label' => 'تراکم', 'help' => ''],
            'UI Scale' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['90' => 'کوچک', '100' => 'معمولی', '110' => 'بزرگ', '120' => 'بزرگ‌تر'], 'default' => '100', 'label' => 'اندازهٔ متن', 'help' => ''],
            'UI Font' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['alibaba' => 'علی‌بابا', 'vazir' => 'وزیرمتن', 'system' => 'فونت سیستم'], 'default' => 'alibaba', 'label' => 'فونت', 'help' => ''],
            'UI Background' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['aurora' => 'شفق (متحرک)', 'mesh' => 'مش (ثابت)', 'dots' => 'نقطه‌ای', 'plain' => 'ساده'], 'default' => 'aurora', 'label' => 'پس‌زمینه', 'help' => ''],
            'UI Glass' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['off' => 'بدون شیشه', 'low' => 'کم', 'medium' => 'متوسط', 'high' => 'زیاد'], 'default' => 'medium', 'label' => 'شیشه و بلور', 'help' => ''],
            'UI Layout' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['sidebar' => 'منوی کناری', 'topbar' => 'نوار بالا'], 'default' => 'sidebar', 'label' => 'چیدمان منو', 'help' => ''],
            'UI Motion' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['full' => 'کامل', 'reduced' => 'کم‌حرکت'], 'default' => 'full', 'label' => 'حرکت و انیمیشن', 'help' => ''],
            'UI Allow User Prefs' => ['group' => self::GROUP_APPEARANCE, 'type' => 'bool', 'default' => 1, 'label' => 'کاربران بتوانند ظاهر را شخصی‌سازی کنند', 'help' => 'اگر خاموش شود همه ظاهر پیش‌فرض سایت را می‌بینند.'],
            'Login Title' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 80, 'default' => '', 'label' => 'عنوان صفحهٔ ورود', 'help' => 'خالی = «ورود».'],
            'Login Subtitle' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 160, 'default' => '', 'label' => 'متن زیر عنوان ورود', 'help' => ''],
            'Footer Text' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 160, 'default' => '', 'label' => 'متن پایین صفحه', 'help' => 'خالی = حقوق محفوظ و نام سایت.'],
            'Banner Text' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 200, 'default' => '', 'label' => 'نوار اطلاعیهٔ بالای صفحه', 'help' => 'خالی = بدون اطلاعیه.'],
            'Banner Type' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['info' => 'اطلاعات', 'warn' => 'هشدار', 'success' => 'موفقیت', 'error' => 'مهم'], 'default' => 'info', 'label' => 'نوع اطلاعیه', 'help' => ''],
            'Banner Audience' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['all' => 'همه', 'student' => 'دانش‌آموزان', 'teacher' => 'معلم‌ها', 'staff' => 'مدیر و راهنما'], 'default' => 'all', 'label' => 'مخاطب اطلاعیه', 'help' => ''],
            'Custom CSS' => ['group' => self::GROUP_APPEARANCE, 'type' => 'css', 'max' => 8000, 'default' => '', 'label' => 'CSS سفارشی (پیشرفته)', 'help' => 'فقط برای مدیر. @import، آدرس بیرونی و تگ‌ها رد می‌شوند.'],
            'Backup Daily Enabled' => ['group' => self::GROUP_GENERAL, 'type' => 'bool', 'default' => 0, 'hidden' => true, 'label' => 'پشتیبان‌گیری روزانهٔ خودکار', 'help' => 'از صفحهٔ «پشتیبان‌ها» تنظیم می‌شود.'],
            'Backup Keep Daily' => ['group' => self::GROUP_GENERAL, 'type' => 'int', 'min' => 1, 'max' => 60, 'default' => 7, 'hidden' => true, 'label' => 'تعداد پشتیبان روزانهٔ نگه‌داشته‌شده', 'help' => 'قدیمی‌ترها خودکار پاک می‌شوند.'],
            'Backup Daily Hour' => ['group' => self::GROUP_GENERAL, 'type' => 'int', 'min' => 0, 'max' => 23, 'default' => 3, 'hidden' => true, 'label' => 'ساعت پشتیبان روزانه', 'help' => 'ترجیحاً ساعت کم‌تردد.'],
            'Brand Logo' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 80, 'default' => '', 'hidden' => true, 'label' => 'لوگو', 'help' => ''],
            'Brand Logo Dark' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 80, 'default' => '', 'hidden' => true, 'label' => 'لوگوی تم تیره', 'help' => ''],
            'Brand Favicon' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 80, 'default' => '', 'hidden' => true, 'label' => 'آیکن سایت', 'help' => ''],
            'UI Skin' => ['group' => self::GROUP_APPEARANCE, 'type' => 'select', 'options' => ['standard' => 'استاندارد', 'liquid' => 'شیشه‌ای'], 'default' => 'standard', 'label' => 'سبک ظاهری', 'help' => 'ترکیب‌پذیر با حالت روشن/تیره و رنگ اصلی.'],
            'UI Custom Themes' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 20000, 'default' => '[]', 'hidden' => true, 'label' => 'تم‌های دلخواه', 'help' => 'از صفحهٔ ظاهر مدیریت می‌شود.'],
            'UI Custom Fonts' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 4000, 'default' => '[]', 'hidden' => true, 'label' => 'فونت‌های افزوده‌شده', 'help' => 'از بخش «فونت‌ها» در تب ظاهر مدیریت می‌شود.'],
            'UI Default Theme' => ['group' => self::GROUP_APPEARANCE, 'type' => 'text', 'max' => 40, 'default' => '', 'hidden' => true, 'label' => 'تم پیش‌فرض سایت', 'help' => 'preset:… یا custom:…'],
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
                'label' => 'متن پیش‌فرض پیامک مالی', 'help' => 'جایگزین‌ها: {name} نام دانش‌آموز، {total} جمع (تومان). کلید و خط پیامک در همین تب (بالا) تنظیم می‌شود.',
            ],
            'Times Information' => [
                'group' => self::GROUP_ACADEMIC, 'type' => 'times',
                'default' => json_encode(self::DEFAULT_TIMES, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                'label' => 'زنگ‌های هفته', 'help' => 'JSON با کلید times؛ هر زنگ یک id یکتا و یک label دارد. id زنگ‌هایی که کلاس دارند را تغییر نده.',
            ],
        ];
    }

    /**
     * خوانندهٔ مشترک «Times Information»: مقدار ذخیره‌شده، و اگر نبود یا JSON خراب بود پیش‌فرض.
     * @return array{times:array} به‌همراه بقیهٔ کلیدهای ذخیره‌شده
     */
    public static function timesInfo(): array {
        $data = json_decode((string)self::getSetting('Times Information'), true);
        if (!is_array($data)) {
            $data = json_decode((string)self::definitions()['Times Information']['default'], true) ?: [];
        }
        $data['times'] = is_array($data['times'] ?? null) ? $data['times'] : [];
        return $data;
    }

    public static function groupLabels(): array {
        return [
            self::GROUP_GENERAL  => 'عمومی',
            self::GROUP_ACADEMIC => 'آموزشی',
            self::GROUP_AUTH     => 'ورود',
            self::GROUP_MOODLE   => 'مودل و LTI',
            self::GROUP_APPEARANCE => 'ظاهر',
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
        $def = self::definitions()[$name] ?? null;
        if ($raw !== null && (trim($raw) !== '' || !empty($def['allow_empty']))) {
            return $raw;
        }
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

    /** مقدارهای ذخیره‌شده را روی $CFG / $MDL / $LTI اعمال می‌کند (بعد از آماده شدن دیتابیس). */
    public static function applyToConfig(): void {
        global $CFG, $MDL, $LTI;
        $targets = ['CFG' => $CFG, 'MDL' => $MDL, 'LTI' => $LTI];
        foreach (self::definitions() as $name => $def) {
            if (empty($def['cfg'])) {
                continue;
            }
            $raw = self::getSetting($name);
            if ($raw === null || trim($raw) === '') {
                continue;
            }
            $target = $targets[$def['obj'] ?? 'CFG'] ?? null;
            if (!is_object($target)) {
                continue;
            }
            $value = match ($def['type']) {
                'int' => (int)$raw,
                'bool' => $raw === '1',
                default => $raw,
            };
            if ($def['cfg'] === 'debug' && ($def['obj'] ?? 'CFG') === 'CFG') {
                $value = !empty($CFG->debug) || $value;   // debug روشن در config.php (اضطراری) همیشه برنده است
            }
            $target->{$def['cfg']} = $value;
        }
        self::deriveUrls();
    }

    /**
     * آدرس‌های وابسته را از آدرس سایت و آدرس مودل دوباره می‌سازد (بعد از اعمال DB).
     * فیلدهای اختیاری LTI اگر در DB خالی باشند از آدرس مودل مشتق می‌شوند.
     */
    public static function deriveUrls(): void {
        global $CFG, $MDL, $LTI;
        $CFG->wwwroot = rtrim((string)($CFG->wwwroot ?? ''), '/');
        $CFG->assets = $CFG->wwwroot . '/app/views/assets';
        $CFG->siteiconurl = ($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/../views/assets/images/site-icon.png'));
        $MDL->wwwroot = rtrim((string)($MDL->wwwroot ?? ''), '/');
        $m = $MDL->wwwroot;
        foreach (['issuer' => ['LTI Issuer', $m], 'auth_url' => ['LTI Auth URL', $m . '/mod/lti/auth.php'], 'jwks_url' => ['LTI Jwks URL', $m . '/mod/lti/certs.php']] as $prop => [$name, $derived]) {
            $custom = trim((string)self::getSetting($name));
            $LTI->{$prop} = $custom !== '' ? $custom : ($m !== '' ? $derived : '');
        }
        $LTI->moodle_entry_url = $m;
        $LTI->login_url = $CFG->wwwroot . '/lti/login';
        $LTI->launch_url = $CFG->wwwroot . '/lti/launch';
    }

    /**
     * فرم یک گروه را به مقدارهای تمیز تبدیل می‌کند.
     * فیلد «secret» خالی یعنی «بدون تغییر»؛ فقط با تیک «پاک‌کردن» خالی می‌شود.
     * @param array<string,mixed> $input ورودی فرم (کلید فرم ← مقدار)
     * @param array<string,mixed> $clear کلیدهایی که تیک «پاک‌کردن» خورده
     * @return array{0:array<string,string>,1:array<string,string>,2:array<string,string>} [مقدار معتبر برای نوشتن، خطا (به تفکیک نام)، مقدار خام فرم]
     */
    public static function collectGroup(string $group, array $input, array $clear = []): array {
        $clean = [];
        $errors = [];
        $old = [];
        foreach (self::definitions() as $name => $def) {
            if (($def['group'] ?? '') !== $group || !empty($def['hidden'])) {
                continue;
            }
            $key = self::formKey($name);
            $raw = $input[$key] ?? '';
            $raw = is_string($raw) ? $raw : '';
            $old[$name] = ($def['type'] ?? '') === 'secret' ? '' : $raw;
            if (($def['type'] ?? '') === 'secret') {
                if (!empty($clear[$key])) {
                    $clean[$name] = '';
                    continue;
                }
                if (trim($raw) === '') {
                    continue;   // بدون تغییر
                }
            }
            [$ok, $value] = self::validate($name, $raw);
            if ($ok) {
                $clean[$name] = $value;
            } else {
                $errors[$name] = $value;
            }
        }
        return [$clean, $errors, $old];
    }

    /** نام فیلد فرم برای یک تنظیم (همان کلیدی که قالب‌ها می‌سازند). */
    public static function formKey(string $name): string {
        return md5($name);
    }

    /**
     * چک‌لیست راه‌اندازی: چه چیزهایی هنوز تنظیم نشده است.
     * @return array<int,array{label:string,tab:string,required:bool}>
     */
    public static function setupStatus(): array {
        $items = [
            ['Moodle URL', 'آدرس مودل', 'moodle', true],
            ['Moodle Token', 'توکن وب‌سرویس مودل', 'moodle', true],
            ['LTI Client Id', 'LTI: Client ID', 'moodle', true],
            ['LTI Deployment Id', 'LTI: Deployment ID', 'moodle', true],
            ['SMS Api Key', 'کلید پیامک (فقط اگر پیامک می‌خواهید)', 'finance', false],
        ];
        $missing = [];
        foreach ($items as [$name, $label, $tab, $required]) {
            if (trim((string)self::get($name)) === '') {
                $missing[] = ['label' => $label, 'tab' => $tab, 'required' => $required];
            }
        }
        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /*  اعتبارسنجی و نوشتن                                                  */
    /* ------------------------------------------------------------------ */

    /** رقم‌های فارسی و عربی → لاتین. */
    public static function latinDigits(string $s): string {
        static $map = null;
        $map ??= array_combine(
            array_merge(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY)),
            array_merge(range('0', '9'), range('0', '9'))
        );
        return strtr($s, $map);
    }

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

            case 'select':
                $value = trim($raw);
                $options = $name === 'UI Font' ? Theme::fonts() : $def['options'];   // فونت‌های افزوده‌شدهٔ مدیر هم مجازند
                if (!isset($options[$value])) {
                    return [false, "«{$label}»: گزینهٔ نامعتبر."];
                }
                return [true, $value];

            case 'color':
                $value = strtolower(trim($raw));
                if (!preg_match('/^#[0-9a-f]{6}$/', $value)) {
                    return [false, "«{$label}»: رنگ باید مثل #0d9488 باشد."];
                }
                return [true, $value];

            case 'css':
                $value = trim($raw);
                if (mb_strlen($value, 'UTF-8') > (int)($def['max'] ?? 8000)) {
                    return [false, "«{$label}» بیش از حد بلند است."];
                }
                if ($value !== '' && Theme::safeCss($value) === null) {
                    return [false, "«{$label}»: @import، آدرس بیرونی، تگ یا عبارت‌های خطرناک مجاز نیست."];
                }
                return [true, $value];

            case 'bool':
                return [true, in_array(strtolower(trim($raw)), ['1', 'on', 'true', 'yes'], true) ? '1' : '0'];

            case 'url':
                $value = rtrim(trim($raw), '/');
                if ($value === '') {
                    return [true, ''];
                }
                $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
                if (!in_array($scheme, ['http', 'https'], true) || !filter_var($value, FILTER_VALIDATE_URL) || mb_strlen($value, 'UTF-8') > 255) {
                    return [false, "«{$label}»: آدرس معتبر http/https وارد کنید."];
                }
                if ($name === 'Site URL' && !empty($_SERVER['HTTP_HOST'])) {
                    $now = strtolower((string)preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']));
                    $new = strtolower((string)parse_url($value, PHP_URL_HOST));
                    if ($new !== $now) {
                        return [false, "«{$label}»: دامنه باید همان دامنه‌ای باشد که الان با آن وارد شده‌اید ({$now}) وگرنه دسترسی به پنل قطع می‌شود."];
                    }
                }
                return [true, $value];

            case 'secret':
                $value = trim($raw);
                if (mb_strlen($value, 'UTF-8') > (int)($def['max'] ?? 200) || preg_match('/\s/', $value)) {
                    return [false, "«{$label}» نباید فاصله داشته باشد و باید کوتاه‌تر از " . (int)($def['max'] ?? 200) . ' نویسه باشد.'];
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
                $value = trim(self::latinDigits($raw));
                if (!preg_match('/^\d{1,18}$/D', $value)) {   // شمارهٔ خط پیامک تا ۱۴ رقم است؛ بازه پایین‌تر بررسی می‌شود
                    return [false, "«{$label}» باید یک عدد صحیح باشد."];
                }
                $n = (int)$value;
                if ($n < $def['min'] || $n > $def['max']) {
                    return [false, "«{$label}» باید بین {$def['min']} و {$def['max']} باشد."];
                }
                return [true, (string)$n];

            case 'intlist':
                $ids = [];
                foreach (preg_split('/[\s,،]+/u', trim(self::latinDigits($raw)), -1, PREG_SPLIT_NO_EMPTY) as $part) {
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
                    $code = trim(self::latinDigits($code));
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

    /**
     * ردیف‌های ناموجود را می‌سازد: مقدار صریحِ config.php قدیمی (اگر بود)، وگرنه پیش‌فرض.
     * «قدیمی» همان عکسِ گرفته‌شده در index.php پیش از اعمال پیش‌فرض‌هاست؛ پس پیش‌فرض‌ها به‌اشتباه به‌عنوان انتخاب کاربر ذخیره نمی‌شوند.
     * @return string[] نام‌های ساخته‌شده
     */
    public static function seedMissing(): array {
        $legacy = $GLOBALS['CLASSYAR_LEGACY'] ?? [];
        $created = [];
        foreach (self::definitions() as $name => $def) {
            if (self::getSetting($name) !== null) {
                continue;
            }
            $value = (string)$def['default'];
            if (!empty($def['cfg'])) {
                $old = $legacy[$def['obj'] ?? 'CFG'][$def['cfg']] ?? null;
                if ($old !== null && $old !== '' && !is_array($old) && !is_object($old)) {
                    $value = is_bool($old) ? ($old ? '1' : '0') : (string)$old;
                }
            }
            self::write($name, $value);
            $created[] = $name;
        }
        return $created;
    }
}
