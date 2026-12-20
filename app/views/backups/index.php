<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)$CFG->wwwroot, '/') . '/backups';
$when = fn($ts) => $ts ? date('Y/m/d H:i', (int)$ts) : '—';
$btn = 'px-4 py-2 rounded-2xl text-white font-semibold hover:opacity-90 transition';
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="max-w-6xl mx-auto px-4 py-10 cy-mgmt">
    <h2 class="text-2xl font-bold mb-2 cy-mgmt-title">پشتیبان‌ها</h2>
    <p class="text-sm text-slate-600 mb-6">
        از دیتابیس برنامه (کاربران، ترم‌ها، ثبت‌نام‌ها، تنظیمات و …) یک نسخهٔ کامل بگیر و هر وقت لازم شد به همان وضعیت برگرد.
        فایل‌ها در <code>data/backups</code> نگه داشته می‌شوند و از وب قابل دانلود نیستند؛ فقط مدیر از همین صفحه می‌تواند دانلودشان کند.
    </p>

    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6 cy-stats">
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('database') ?></div><div><b><?= (int)$summary['count'] ?></b><span>پشتیبان ثبت‌شده</span></div></div>
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('layers') ?></div><div><b dir="ltr"><?= $e(Backup::humanSize((int)$summary['total_bytes'])) ?></b><span>حجم کل</span></div></div>
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('clock') ?></div><div><b dir="ltr" class="text-base"><?= $e($when($summary['last_at'])) ?></b><span>آخرین پشتیبان</span></div></div>
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('download') ?></div><div><b dir="ltr"><?= $summary['free_bytes'] === null ? '—' : $e(Backup::humanSize((int)$summary['free_bytes'])) ?></b><span>فضای آزاد دیسک</span></div></div>
    </section>

    <?php if (!$summary['writable']): ?>
        <p class="cy-note cy-note-bad mb-4" role="alert">پوشهٔ <code>data/backups</code> وجود ندارد یا قابل‌نوشتن نیست؛ مجوز آن را در هاست روی 775 بگذار.</p>
    <?php endif; ?>
    <?php if (!$summary['zlib']): ?>
        <p class="cy-note cy-note-warn mb-4" role="status">افزونهٔ zlib در PHP فعال نیست؛ پشتیبان‌ها بدون فشرده‌سازی (حجم بیشتر) ذخیره می‌شوند.</p>
    <?php endif; ?>

    <form method="post" action="<?= $e($base) ?>/create" class="mb-6 p-4 rounded-3xl glass-card cy-sect flex flex-wrap items-end gap-3">
        <?= Csrf::field() ?>
        <div class="grow min-w-[12rem]">
            <label for="bkNote" class="block text-sm font-semibold mb-1">یادداشت (اختیاری)</label>
            <input id="bkNote" name="note" type="text" maxlength="200" placeholder="مثلاً قبل از شروع ثبت‌نام ترم جدید"
                   class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
        </div>
        <button type="submit" class="<?= $btn ?> cy-grad-success" <?= $summary['writable'] ? '' : 'disabled' ?>>ساخت پشتیبان</button>
    </form>

    <form method="post" action="<?= $e($base) ?>/settings" class="mb-6 p-4 rounded-3xl glass-card cy-sect">
        <?= Csrf::field() ?>
        <h3 class="font-bold mb-3 flex items-center gap-2"><?= icon('clock') ?>پشتیبان روزانهٔ خودکار</h3>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <label class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
                <input type="checkbox" name="daily_enabled" value="1" <?= $daily['enabled'] ? 'checked' : '' ?>>
                روشن
            </label>
            <div>
                <label for="bkHour" class="block text-sm font-semibold mb-1">ساعت ساخت (۰ تا ۲۳)</label>
                <input id="bkHour" name="hour" type="number" min="0" max="23" value="<?= (int)$daily['hour'] ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm" dir="ltr">
            </div>
            <div>
                <label for="bkKeep" class="block text-sm font-semibold mb-1">تعداد نسخهٔ نگه‌داشته‌شده (۱ تا ۶۰)</label>
                <input id="bkKeep" name="keep" type="number" min="1" max="60" value="<?= (int)$daily['keep'] ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm" dir="ltr">
            </div>
            <button type="submit" class="<?= $btn ?> cy-grad-success">ذخیرهٔ تنظیمات</button>
        </div>
        <p class="text-xs text-slate-500 mt-3">
            هر روز بعد از ساعت انتخاب‌شده، اولین رفت‌وآمد سایت یک پشتیبان می‌سازد (بعد از ارسال پاسخ به کاربر؛ روی سرورهای بدون PHP-FPM ممکن است همان درخواست کمی کند شود).
            فقط پشتیبان‌های «روزانه» به تعداد بالا نگه داشته می‌شوند؛ دستی‌ها و «پیش از بازیابی» دست‌نمی‌خورند.
        </p>
        <?php if (array_key_exists('last_ok', $dailyState)): ?>
            <p class="cy-note <?= $dailyState['last_ok'] ? 'cy-note-ok' : 'cy-note-bad' ?> mt-3" role="status" dir="auto">
                آخرین اجرای خودکار (<span dir="ltr"><?= $e($when($dailyState['last_run'] ?? 0)) ?></span>): <?= $e($dailyState['last_message'] ?? '') ?>
            </p>
        <?php endif; ?>
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-semibold">اجرا با cron (مطمئن‌تر از اجرای تنبل)</summary>
            <p class="text-xs text-slate-500 mt-2">در cpanel/هاست یک cron ساعتی بساز؛ فقط یک‌بار در روز واقعاً پشتیبان ساخته می‌شود:</p>
            <code dir="ltr" class="block text-xs bg-slate-100 text-slate-800 rounded-lg px-2 py-1 mt-1 break-all select-all">0 * * * * <?= $e($cronCommand) ?></code>
        </details>
    </form>

    <div class="rounded-3xl glass-card p-4 cy-sect">
        <div class="overflow-x-auto cy-rtable cy-rt-inset cy-rt-dl">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-right border-b border-slate-200">
                        <th class="px-3 py-2">تاریخ</th>
                        <th class="px-3 py-2">نوع</th>
                        <th class="px-3 py-2">حجم</th>
                        <th class="px-3 py-2">محتوا</th>
                        <th class="px-3 py-2">نسخهٔ برنامه</th>
                        <th class="px-3 py-2">یادداشت</th>
                        <th class="px-3 py-2">عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="px-3 py-4"><div class="cy-empty-state"><b>هنوز پشتیبانی ساخته نشده است.</b><span>با «ساخت پشتیبان» اولین نسخه را بگیر؛ پیش از کارهای حساس مثل آپدیت یا شروع ترم توصیه می‌شود.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr class="border-b border-slate-100">
                        <td class="px-3 py-2" dir="ltr" data-label="تاریخ">
                            <?= $e($when($r['created_at'])) ?>
                            <?php if (!empty($r['restored_at'])): ?><div class="text-xs text-slate-500">بازیابی: <?= $e($when($r['restored_at'])) ?></div><?php endif; ?>
                        </td>
                        <td class="px-3 py-2" data-label="نوع"><span class="cy-badge"><?= $e($kinds[$r['kind']] ?? $r['kind']) ?></span></td>
                        <td class="px-3 py-2" dir="ltr" data-label="حجم"><?= $e(Backup::humanSize((int)$r['size_bytes'])) ?></td>
                        <td class="px-3 py-2" data-label="محتوا"><?= (int)$r['table_count'] ?> جدول، <?= (int)$r['row_count'] ?> ردیف</td>
                        <td class="px-3 py-2" dir="ltr" data-label="نسخهٔ برنامه"><?= $e($r['app_version'] !== '' ? $r['app_version'] : '—') ?></td>
                        <td class="px-3 py-2" data-label="یادداشت"><?= $e(($r['note'] ?? '') !== '' ? $r['note'] : '—') ?></td>
                        <td class="px-3 py-2" data-label="عملیات">
                            <?php if (!$r['exists']): ?>
                                <span class="cy-note cy-note-bad" role="status">فایل روی دیسک نیست</span>
                                <form method="post" action="<?= $e($base) ?>/delete/<?= (int)$r['id'] ?>" class="inline-block mt-1" data-confirm="ردیف این پشتیبان از فهرست پاک شود؟">
                                    <?= Csrf::field() ?><button class="px-3 py-1.5 rounded-xl cy-grad-danger text-white text-xs font-semibold">حذف ردیف</button>
                                </form>
                            <?php else: ?>
                                <div class="flex flex-wrap gap-2 cy-btn-row">
                                    <a href="<?= $e($base) ?>/download/<?= (int)$r['id'] ?>" data-export class="px-3 py-1.5 rounded-xl cy-grad-info text-white text-xs font-semibold">دانلود</a>
                                    <form method="post" action="<?= $e($base) ?>/restore/<?= (int)$r['id'] ?>"
                                          data-confirm="دیتابیس به وضعیت این پشتیبان (<?= $e($when($r['created_at'])) ?>) برگردد؟ تغییرهای بعد از آن از بین می‌روند؛ پیش از شروع، یک پشتیبان ایمنی از وضعیت فعلی ساخته می‌شود. ممکن است لازم شود دوباره وارد شوی.">
                                        <?= Csrf::field() ?><input type="hidden" name="confirm_restore" value="1">
                                        <button class="px-3 py-1.5 rounded-xl cy-grad-warn text-white text-xs font-semibold">بازیابی</button>
                                    </form>
                                    <form method="post" action="<?= $e($base) ?>/delete/<?= (int)$r['id'] ?>" data-confirm="این پشتیبان برای همیشه حذف شود؟">
                                        <?= Csrf::field() ?><button class="px-3 py-1.5 rounded-xl cy-grad-danger text-white text-xs font-semibold">حذف</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="text-xs text-slate-500 mt-3">
            پشتیبان‌های «پیش از بازیابی» خودکار ساخته می‌شوند و فقط <?= (int)$keepSafety ?> مورد آخر نگه داشته می‌شود؛ پشتیبان‌های دستی تا وقتی حذف نکنی می‌مانند و «روزانه»ها طبق تعداد بالا.
            فایل پشتیبان شامل تنظیمات و توکن‌های اتصال هم هست؛ آن را در جای امن نگه دار.
        </p>
    </div>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
