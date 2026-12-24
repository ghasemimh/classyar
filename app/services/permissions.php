<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * دسترسی‌ها بر اساس «قابلیت» و «نقش».
 * پیش‌فرض هر قابلیت اینجا در کد است (برابر رفتار قبلی برنامه)؛ مدیر از صفحهٔ «دسترسی‌ها» فقط تفاوت‌ها را در
 * جدول permissions ذخیره می‌کند. مدیر (admin) همیشه همه‌چیز را دارد و قابلیت‌های «قفل‌شده» قابل تغییر نیستند.
 */
final class Permissions {
    /** نقش‌هایی که از صفحهٔ دسترسی‌ها قابل ویرایش‌اند. */
    public const EDITABLE_ROLES = ['guide', 'teacher', 'student'];
    public const ROLE_LABELS = ['admin' => 'مدیر', 'guide' => 'راهنما', 'teacher' => 'معلم', 'student' => 'دانش‌آموز'];

    /** @var array<string,array<string,bool>>|null */
    private static ?array $overrides = null;

    /**
     * @return array<string,array{label:string,group:string,roles:string[],locked?:bool}>
     */
    public static function registry(): array {
        $g = ['admin', 'guide'];          // راهنما و مدیر
        $t = ['admin', 'guide', 'teacher'];
        return [
            'dashboard.view'     => ['label' => 'مشاهدهٔ داشبورد', 'group' => 'عمومی', 'roles' => $g],
            'catalog.view'       => ['label' => 'مشاهدهٔ دسته‌بندی، مکان و درس', 'group' => 'کاتالوگ', 'roles' => $g],
            'catalog.manage'     => ['label' => 'ویرایش دسته‌بندی، مکان و درس', 'group' => 'کاتالوگ', 'roles' => ['admin']],
            'teachers.view'      => ['label' => 'مشاهدهٔ معلم‌ها', 'group' => 'معلم‌ها', 'roles' => $g],
            'teachers.manage'    => ['label' => 'ویرایش معلم‌ها و زمان‌ها', 'group' => 'معلم‌ها', 'roles' => ['admin']],
            'teacher.panel'      => ['label' => 'پنل معلم، کلاس و چاپ لیست‌ها', 'group' => 'معلم‌ها', 'roles' => $t],
            'terms.view'         => ['label' => 'مشاهدهٔ ترم‌ها', 'group' => 'ترم و برنامه', 'roles' => $g],
            'terms.manage'       => ['label' => 'ویرایش ترم‌ها', 'group' => 'ترم و برنامه', 'roles' => ['admin']],
            'program.view'       => ['label' => 'مشاهدهٔ برنامه', 'group' => 'ترم و برنامه', 'roles' => $g],
            'program.manage'     => ['label' => 'ویرایش برنامه، خروجی و همگام‌سازی', 'group' => 'ترم و برنامه', 'roles' => ['admin']],
            'sync.view'          => ['label' => 'مشاهدهٔ همگام‌سازی با مودل', 'group' => 'ترم و برنامه', 'roles' => $g],
            'sync.manage'        => ['label' => 'اجرای همگام‌سازی با مودل', 'group' => 'ترم و برنامه', 'roles' => ['admin']],
            'enroll.student'     => ['label' => 'ثبت‌نام کلاس (دانش‌آموز)', 'group' => 'ثبت‌نام', 'roles' => ['admin', 'student']],
            'enroll.admin'       => ['label' => 'مدیریت ثبت‌نام دانش‌آموزان', 'group' => 'ثبت‌نام', 'roles' => $g],
            'users.view'         => ['label' => 'مشاهدهٔ کاربران', 'group' => 'کاربران', 'roles' => $g],
            'users.manage'       => ['label' => 'مدیریت کاربران (نقش، تعلیق، افزودن)', 'group' => 'کاربران', 'roles' => ['admin']],
            'users.impersonate'  => ['label' => 'ورود به‌جای کاربر', 'group' => 'کاربران', 'roles' => ['admin'], 'locked' => true],
            'students.view'      => ['label' => 'مشاهدهٔ دانش‌آموزان', 'group' => 'کاربران', 'roles' => $g],
            'students.edit'      => ['label' => 'ویرایش دانش‌آموزان', 'group' => 'کاربران', 'roles' => $g],
            'finance.view'       => ['label' => 'مشاهدهٔ مالی، فاکتور و CSV', 'group' => 'مالی', 'roles' => $g],
            'finance.sms'        => ['label' => 'ارسال پیامک مالی', 'group' => 'مالی', 'roles' => ['admin']],
            'notifications.send' => ['label' => 'ارسال اعلان (همگانی، نقشی، شخصی)', 'group' => 'سامانه', 'roles' => ['admin']],
            'settings.view'      => ['label' => 'مشاهدهٔ تنظیمات', 'group' => 'سامانه', 'roles' => $g],
            'settings.manage'    => ['label' => 'ویرایش تنظیمات', 'group' => 'سامانه', 'roles' => ['admin']],
            'permissions.manage' => ['label' => 'مدیریت دسترسی‌ها', 'group' => 'سامانه', 'roles' => ['admin'], 'locked' => true],
            'health.view'        => ['label' => 'سلامت سامانه، تعمیرهای امن و لاگ خطاها', 'group' => 'سامانه', 'roles' => ['admin'], 'locked' => true],
            'activity.view'      => ['label' => 'لاگ فعالیت کاربران', 'group' => 'سامانه', 'roles' => ['admin'], 'locked' => true],
            'backups.manage'     => ['label' => 'پشتیبان دیتابیس (ساخت، دانلود، بازیابی)', 'group' => 'سامانه', 'roles' => ['admin'], 'locked' => true],
        ];
    }

    public static function can(?string $role, string $capability): bool {
        $reg = self::registry();
        if ($role === null || $role === '' || !isset($reg[$capability])) {
            return false;
        }
        if ($role === 'admin') {
            return true;
        }
        $def = $reg[$capability];
        if (!empty($def['locked'])) {
            return in_array($role, $def['roles'], true);
        }
        $ov = self::overrides();
        if (isset($ov[$role][$capability])) {
            return $ov[$role][$capability];
        }
        return in_array($role, $def['roles'], true);
    }

    /** @return array<string,array<string,bool>> نقش ← قابلیت ← مجاز؟ */
    public static function overrides(): array {
        global $CFG;
        if (self::$overrides !== null) {
            return self::$overrides;
        }
        self::$overrides = [];
        try {
            foreach (DB::getAll('SELECT role, capability, allowed FROM `' . ($CFG->permissionstable ?? 'permissions') . '`') as $r) {
                self::$overrides[(string)$r['role']][(string)$r['capability']] = (int)$r['allowed'] === 1;
            }
        } catch (Throwable $e) {
            // جدول هنوز ساخته نشده (قبل از مهاجرت): پیش‌فرض‌ها اعمال می‌شود.
        }
        return self::$overrides;
    }

    public static function flush(): void {
        self::$overrides = null;
    }

    /**
     * ماتریس تیک‌خورده‌ها را ذخیره می‌کند؛ فقط تفاوت با پیش‌فرض‌ها در دیتابیس می‌ماند.
     * @param array<string,array<string,mixed>> $matrix نقش ← قابلیت ← (هر مقدار = تیک خورده)
     * @return int تعداد استثناهای ذخیره‌شده
     */
    public static function save(array $matrix): int {
        global $CFG;
        $table = '`' . ($CFG->permissionstable ?? 'permissions') . '`';
        $reg = self::registry();
        $rows = [];
        foreach (self::EDITABLE_ROLES as $role) {
            foreach ($reg as $cap => $def) {
                if (!empty($def['locked'])) {
                    continue;
                }
                $want = isset($matrix[$role][$cap]);
                if ($want !== in_array($role, $def['roles'], true)) {
                    $rows[] = [$role, $cap, $want ? 1 : 0];
                }
            }
        }
        DB::transaction(function () use ($table, $rows) {
            DB::query("DELETE FROM {$table}");
            foreach ($rows as [$role, $cap, $allowed]) {
                DB::query("INSERT INTO {$table} (role, capability, allowed) VALUES (:r, :c, :a)", [':r' => $role, ':c' => $cap, ':a' => $allowed]);
            }
        });
        self::flush();
        return count($rows);
    }

    public static function reset(): void {
        global $CFG;
        DB::query('DELETE FROM `' . ($CFG->permissionstable ?? 'permissions') . '`');
        self::flush();
    }
}
