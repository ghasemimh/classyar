<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)$CFG->wwwroot, '/') . '/health';
$btn = 'px-4 py-2 rounded-2xl text-white font-semibold hover:opacity-90 transition';
$field = 'w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm';
$badge = fn(string $status) => [
    'ok'   => 'bg-emerald-100 text-emerald-800',
    'warn' => 'bg-amber-100 text-amber-800',
    'fail' => 'bg-rose-100 text-rose-800',
][$status] ?? 'bg-slate-100 text-slate-700';
$badgeText = ['ok' => 'سالم', 'warn' => 'هشدار', 'fail' => 'مشکل'];
$lineClass = ['error' => 'text-rose-700', 'warn' => 'text-amber-700', 'info' => 'text-slate-700'];
$when = fn($ts) => $ts ? date('Y/m/d H:i', (int)$ts) : '—';
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="max-w-6xl mx-auto px-4 py-10 cy-mgmt">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-bold cy-mgmt-title">سلامت سامانه</h2>
        <div class="flex flex-wrap gap-2 cy-btn-row">
            <a href="<?= $e($base) ?>" class="<?= $btn ?> cy-grad-muted">بررسی دوباره</a>
            <form method="post" action="<?= $e($base) ?>/network">
                <?= Csrf::field() ?><button class="<?= $btn ?> cy-grad-info">تست اتصال مودل و LTI</button>
            </form>
        </div>
    </div>
    <p class="text-sm text-slate-600 mb-6">
        وضعیت دیتابیس، پوشه‌ها، مجوزها، منابع PHP و پشتیبان‌ها. «تعمیر» فقط برای مشکل‌هایی است که با یک کار امن درست می‌شوند.
        تست شبکه به مودل درخواست می‌فرستد و ممکن است چند ثانیه طول بکشد.
    </p>

    <section class="grid grid-cols-3 gap-4 mb-6 cy-stats">
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('check') ?></div><div><b><?= (int)$counts['ok'] ?></b><span>سالم</span></div></div>
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('alert') ?></div><div><b><?= (int)$counts['warn'] ?></b><span>هشدار</span></div></div>
        <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon('x') ?></div><div><b><?= (int)$counts['fail'] ?></b><span>مشکل</span></div></div>
    </section>

    <div class="rounded-3xl glass-card p-6 cy-sect mb-6">
        <h3 class="text-lg font-bold mb-3">بررسی‌ها</h3>
        <?php if (empty($checks)): ?>
            <div class="cy-empty-state"><b>موردی برای بررسی وجود ندارد.</b><span>نتیجهٔ بررسی‌ها اینجا نمایش داده می‌شود.</span></div>
        <?php endif; ?>
        <ul class="divide-y divide-slate-100">
            <?php foreach ($checks as $h): ?>
                <li class="py-3 flex flex-wrap items-start gap-3">
                    <span class="shrink-0 inline-flex px-2 py-0.5 rounded-full text-xs <?= $badge($h['status']) ?>"><?= $e($badgeText[$h['status']] ?? $h['status']) ?></span>
                    <div class="flex-1 min-w-[12rem]">
                        <div class="text-sm font-semibold"><?= $e($h['label']) ?></div>
                        <?php if ($h['detail'] !== ''): ?><div class="text-xs text-slate-600 mt-0.5"><?= $e($h['detail']) ?></div><?php endif; ?>
                    </div>
                    <?php if (!empty($h['fix'])): ?>
                        <form method="post" action="<?= $e($base) ?>/fix" data-confirm="این مشکل تعمیر شود؟ (پیشنهاد: قبلش از صفحهٔ «پشتیبان‌ها» یک پشتیبان بگیر)">
                            <?= Csrf::field() ?><input type="hidden" name="fix" value="<?= $e($h['fix']) ?>">
                            <button class="px-3 py-1.5 rounded-xl cy-grad-success text-white text-xs font-semibold">تعمیر</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <?php if (!empty($network)): ?>
        <div class="rounded-3xl glass-card p-6 cy-sect mb-6">
            <h3 class="text-lg font-bold mb-3">نتیجهٔ تست اتصال</h3>
            <ul class="space-y-2 text-sm">
                <?php foreach ($network as $n): ?>
                    <li class="flex flex-wrap items-start gap-2">
                        <span class="shrink-0 inline-flex px-2 py-0.5 rounded-full text-xs <?= $badge($n['status']) ?>"><?= $e($badgeText[$n['status']] ?? $n['status']) ?></span>
                        <span><strong><?= $e($n['label']) ?>:</strong> <?= $e($n['detail']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="rounded-3xl glass-card p-6 cy-sect mb-6" id="requirements">
        <h3 class="text-lg font-bold mb-3">پیش‌نیازها</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-slate-600"><tr><th class="px-3 py-2 border">بخش</th><th class="px-3 py-2 border">مورد</th><th class="px-3 py-2 border">لازم</th><th class="px-3 py-2 border">موجود</th><th class="px-3 py-2 border">وضعیت</th></tr></thead>
                <tbody>
                <?php foreach (($requirements ?? []) as $rq): ?>
                    <tr>
                        <td class="px-3 py-2 border"><?= $e($rq['group']) ?></td>
                        <td class="px-3 py-2 border"><?= $e($rq['label']) ?></td>
                        <td class="px-3 py-2 border"><?= $e($rq['need']) ?></td>
                        <td class="px-3 py-2 border"><?= $e($rq['have']) ?></td>
                        <td class="px-3 py-2 border"><span class="inline-flex px-2 py-0.5 rounded-full text-xs <?= $badge($rq['status']) ?>"><?= $e($badgeText[$rq['status']] ?? $rq['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect mb-6">
        <h3 class="text-lg font-bold mb-3">اطلاعات محیط</h3>
        <?php foreach ($info as $k => $v): ?>
            <div class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-3 py-2 border-b border-slate-100 last:border-0">
                <span class="sm:w-56 text-sm font-semibold text-slate-700"><?= $e($k) ?></span>
                <code dir="ltr" class="flex-1 text-xs bg-slate-100 text-slate-800 rounded-lg px-2 py-1 break-all select-all"><?= (string)$v === '' ? '—' : $e($v) ?></code>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect" id="logs">
        <h3 class="text-lg font-bold mb-3">لاگ خطاها</h3>
        <form method="get" action="<?= $e($base) ?>#logs" class="grid grid-cols-1 md:grid-cols-5 gap-2 mb-4 items-end">
            <div>
                <label for="lgFile" class="block text-xs font-semibold mb-1">فایل</label>
                <select id="lgFile" name="log" class="<?= $field ?>">
                    <?php foreach (Health::logSources() as $k => $src): ?>
                        <option value="<?= $e($k) ?>" <?= $k === $logKey ? 'selected' : '' ?>><?= $e($src['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="lgLevel" class="block text-xs font-semibold mb-1">سطح</label>
                <select id="lgLevel" name="level" class="<?= $field ?>">
                    <?php foreach ($levels as $k => $label): ?>
                        <option value="<?= $e($k) ?>" <?= $k === $level ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="lgLines" class="block text-xs font-semibold mb-1">تعداد خط</label>
                <select id="lgLines" name="lines" class="<?= $field ?>">
                    <?php foreach ($lineChoices as $n): ?>
                        <option value="<?= (int)$n ?>" <?= $n === $lines ? 'selected' : '' ?>><?= (int)$n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="lgQ" class="block text-xs font-semibold mb-1">جست‌وجو</label>
                <input id="lgQ" name="q" type="text" maxlength="100" value="<?= $e($q) ?>" placeholder="متن یا مسیر" class="<?= $field ?>">
            </div>
            <button class="<?= $btn ?> cy-grad-info">نمایش</button>
        </form>

        <?php if (!$log['exists']): ?>
            <div class="cy-empty-state"><b>این لاگ هنوز وجود ندارد.</b><span>تا وقتی خطایی ثبت نشود فایل ساخته نمی‌شود؛ این یعنی خبر بدی نیست.</span></div>
        <?php else: ?>
            <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 mb-3">
                <span dir="ltr"><?= $e(Backup::humanSize((int)$log['size'])) ?></span>
                <span>آخرین تغییر: <span dir="ltr"><?= $e($when($log['mtime'])) ?></span></span>
                <span><?= (int)$log['matched'] ?> مورد مطابق<?= $log['matched'] > count($log['lines']) ? ' (' . count($log['lines']) . ' مورد آخر نمایش داده می‌شود)' : '' ?></span>
                <?php if ($log['truncated']): ?><span class="cy-note cy-note-muted">فقط ۵۱۲ کیلوبایتِ آخر فایل خوانده شد.</span><?php endif; ?>
                <form method="post" action="<?= $e($base) ?>/log/clear" class="mr-auto" data-confirm="این لاگ برای همیشه پاک شود؟">
                    <?= Csrf::field() ?><input type="hidden" name="log" value="<?= $e($logKey) ?>">
                    <button class="px-3 py-1.5 rounded-xl cy-grad-danger text-white text-xs font-semibold">پاک‌کردن لاگ</button>
                </form>
            </div>
            <?php if (!$log['lines']): ?>
                <div class="cy-empty-state"><b>موردی با این فیلتر پیدا نشد.</b><span>سطح یا عبارت جست‌وجو را تغییر بده.</span></div>
            <?php else: ?>
                <div dir="ltr" class="text-xs bg-slate-100 rounded-xl p-3 overflow-x-auto overflow-y-auto font-mono" style="max-height:28rem" aria-label="خط‌های لاگ، جدیدترین اول">
                    <?php foreach ($log['lines'] as $l): ?>
                        <div class="whitespace-pre-wrap break-all py-0.5 <?= $lineClass[$l['level']] ?? 'text-slate-700' ?>"><?= $e($l['text']) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <p class="text-xs text-slate-500 mt-3">جدیدترین خط اول است. توکن و رمزها هنگام نمایش پنهان (***) می‌شوند.</p>
    </div>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
