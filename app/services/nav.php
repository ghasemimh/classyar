<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** منوی نقش‌محور: هر مورد فقط اگر کاربر آن «قابلیت» را داشته باشد نمایش داده می‌شود. */
final class Nav {
    public const ROLE_LABELS = ['admin' => 'مدیر', 'guide' => 'معلم راهنما', 'teacher' => 'معلم', 'student' => 'دانش‌آموز', 'guest' => 'مهمان'];

    /** مسیر فعلی نسبت به آدرس پایه (بدون query). */
    public static function path(): string {
        global $CFG;
        $uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $base = rtrim((string)($CFG->routerbasepath ?? ''), '/');
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        return trim($uri, '/');
    }

    /** @return array<int,array{title:string,items:array<int,array{t:string,p:string,i:string,k:string}>}> */
    public static function definition(?string $role): array {
        $isStudent = $role === 'student';
        $home = match ($role) {
            'student' => ['منظومهٔ من', '', 'home', 'خانه برنامه'],
            'teacher' => ['پنل من', '', 'teacher', 'خانه کلاس‌ها'],
            default => ['داشبورد', 'dashboard', 'dashboard', 'خانه آمار'],
        };
        $g = [];
        $g[] = ['', [[$home[0], $home[1], $home[2], $home[3], null]]];
        if ($isStudent) {
            $g[0][1][] = ['ثبت‌نام کلاس‌ها', 'enroll', 'calendar', 'انتخاب کلاس', 'enroll.student'];
        }
        $g[] = ['آموزش', [
            ['ثبت‌نام دانش‌آموزان', 'enroll/admin', 'clipboard', 'ثبت نام مدیریت', 'enroll.admin'],
            ['چیدمان برنامه', 'program', 'grid', 'برنامه کلاس زنگ', 'program.view'],
            ['ترم‌ها', 'term', 'calendar', 'ترم سال تحصیلی', 'terms.view'],
            ['پنل برگزاری', 'panel', 'teacher', 'کلاس معلم حضور', 'teacher.panel'],
            ['چاپ لیست‌ها', 'prints', 'printer', 'پرینت لیست کلاس', 'teacher.panel'],
        ]];
        $g[] = ['افراد', [
            ['کاربران', 'users', 'users', 'نقش تعلیق مودل', 'users.view'],
            ['دانش‌آموزان', 'students', 'cap', 'دانش آموز', 'students.view'],
            ['معلم‌ها', 'teacher', 'user-check', 'معلم زمان', 'teachers.view'],
        ]];
        $g[] = ['کاتالوگ', [
            ['دوره‌ها', 'course', 'layers', 'درس', 'catalog.view'],
            ['دسته‌بندی‌ها', 'category', 'tag', 'گروه', 'catalog.view'],
            ['مکان‌ها', 'room', 'building', 'اتاق کلاس', 'catalog.view'],
        ]];
        $g[] = ['مالی و مودل', [
            ['مالی', 'finance', 'wallet', 'فاکتور پیامک هزینه', 'finance.view'],
            ['همگام‌سازی مودل', 'sync', 'refresh', 'سینک', 'sync.view'],
            ['خطاهای سینک', 'sync/errors', 'alert', 'خطا سینک مودل', 'sync.view'],
        ]];
        $g[] = ['سامانه', [
            ['تنظیمات', 'settings', 'settings', 'پیکربندی', 'settings.view'],
            ['دسترسی‌ها', 'permissions', 'shield', 'نقش مجوز', 'permissions.manage'],
            ['پشتیبان‌ها', 'backups', 'database', 'پشتیبان بکاپ دیتابیس بازیابی', 'backups.manage'],
            ['سلامت سامانه', 'health', 'activity', 'سلامت لاگ خطا تشخیص تعمیر', 'health.view'],
            ['لاگ فعالیت', 'activity', 'clock', 'رویداد تاریخچه ممیزی', 'activity.view'],
        ]];
        return $g;
    }

    /**
     * منوی قابل‌نمایش برای کاربر فعلی (با علامت active روی بلندترین تطابق).
     * @return array<int,array{title:string,items:array<int,array<string,mixed>>}>
     */
    public static function groups(): array {
        global $CFG;
        $role = Auth::role();
        $cur = self::path();
        $best = -1; $bestLen = -1; $flatIdx = 0;
        $out = [];
        foreach (self::definition($role) as [$title, $items]) {
            $vis = [];
            foreach ($items as $it) {
                [$label, $path, $icon, $kw, $cap] = $it;
                if ($cap !== null && !Auth::can($cap)) { continue; }
                if ($role === 'student' && in_array($path, ['panel', 'prints'], true)) { continue; }
                $match = ($path === '' ? $cur === '' : ($cur === $path || str_starts_with($cur . '/', $path . '/')));
                if ($match && strlen($path) >= $bestLen) { $bestLen = strlen($path); $best = $flatIdx; }
                $vis[] = ['t' => $label, 'p' => $path, 'u' => rtrim((string)$CFG->wwwroot, '/') . ($path === '' ? '/' : '/' . $path), 'i' => $icon, 'k' => $kw, 'active' => false, '_n' => $flatIdx];
                $flatIdx++;
            }
            if ($vis) { $out[] = ['title' => $title, 'items' => $vis]; }
        }
        foreach ($out as &$gr) {
            foreach ($gr['items'] as &$it) { $it['active'] = $it['_n'] === $best; unset($it['_n']); }
            unset($it);
        }
        unset($gr);
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public static function flat(array $groups): array {
        $f = [];
        foreach ($groups as $gr) {
            foreach ($gr['items'] as $it) { $f[] = $it + ['g' => $gr['title'] !== '' ? $gr['title'] : 'صفحه‌ها']; }
        }
        return $f;
    }
}
