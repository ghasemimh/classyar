<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$action = $CFG->wwwroot . '/program/transfer';
$label = fn($c) => $c['course_name'] . ' | زنگ ' . $c['time'] . ' | #' . $c['id'] . ' | ' . $c['enrolled'] . ' نفر';
$sel = 'w-full rounded-lg border border-slate-300 bg-surface/90 px-2 py-2 text-sm';
?>
<div class="max-w-5xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-5 cy-sect">
        <h1 class="text-2xl font-extrabold">انتقال دانش‌آموزان، ترم <?= $e($term['name']) ?></h1>
        <p class="text-sm text-slate-600 mt-1">مبدأ: کلاس‌های با کمتر از <?= (int)$threshold ?> نفر. اول پیش‌نمایش، بعد اجرا. کلاس مبدأ حذف نمی‌شود.</p>
        <?php if (!$editable): ?><p class="text-sm text-amber-700 mt-2">این ترم قفل است.</p><?php endif; ?>
    </div>

    <form method="post" action="<?= $e($action) ?>" class="rounded-3xl glass-card p-5 grid gap-3 md:grid-cols-3 cy-sect">
        <?= Csrf::field() ?><input type="hidden" name="term_id" value="<?= (int)$term['id'] ?>">
        <select name="source" class="<?= $sel ?>" required>
            <option value="">کلاس مبدأ</option>
            <?php foreach ($classes as $c): if ((int)$c['enrolled'] <= 0 || (int)$c['enrolled'] >= $threshold) continue; ?>
                <option value="<?= (int)$c['id'] ?>" <?= $srcId === (int)$c['id'] ? 'selected' : '' ?>><?= $e($label($c)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="target" class="<?= $sel ?>" required>
            <option value="">کلاس مقصد</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $dstId === (int)$c['id'] ? 'selected' : '' ?>><?= $e($label($c)) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" name="action" value="preview" class="px-4 py-2 rounded-xl text-white text-sm cy-grad-success">پیش‌نمایش</button>
    </form>

    <?php if ($plan !== null): $needsAdmin = $plan['cross'] || array_filter($plan['rows'], fn($r) => $r['violations']); ?>
        <form method="post" action="<?= $e($action) ?>" class="rounded-3xl glass-card p-5 space-y-3 cy-sect">
            <?= Csrf::field() ?>
            <input type="hidden" name="term_id" value="<?= (int)$term['id'] ?>">
            <input type="hidden" name="source" value="<?= (int)$srcId ?>">
            <input type="hidden" name="target" value="<?= (int)$dstId ?>">
            <input type="hidden" name="signature" value="<?= $e($plan['signature']) ?>">
            <?php if ($plan['cross']): ?><p class="text-sm text-amber-700 font-bold">مقصد درس دیگری است.</p><?php endif; ?>
            <p class="text-xs text-slate-500">اگر انتخاب را تغییر دادید، دوباره «پیش‌نمایش انتخاب‌شده‌ها» را بزنید.</p>
            <?php foreach ($plan['rows'] as $sid => $r): ?>
                <label class="flex flex-wrap gap-2 text-sm border-t border-slate-200 py-2">
                    <input type="checkbox" name="ids[]" value="<?= (int)$sid ?>" <?= $r['blocked'] ? 'disabled' : 'checked' ?>>
                    <span class="font-semibold"><?= $e($names[(int)($r['student']['mdl_id'] ?? 0)]['fullname'] ?? ('دانش‌آموز #' . $sid)) ?></span>
                    <?php if ($r['blocked']): ?><span class="text-rose-700"><?= $e($r['blocked']) ?></span>
                    <?php elseif ($r['violations']): ?><span class="text-amber-700"><?= $e(implode(' ', array_unique($r['violations']))) ?></span>
                    <?php else: ?><span class="text-emerald-700">بدون مانع</span><?php endif; ?>
                </label>
            <?php endforeach; ?>
            <?php if ($needsAdmin): ?>
                <?php if ($isAdmin): ?>
                    <label class="flex gap-2 text-sm font-bold"><input type="checkbox" name="admin_confirm" value="1"> به‌عنوان مدیر، هشدارها و انتقال بالا را تأیید می‌کنم.</label>
                <?php else: ?><p class="text-sm text-rose-700">این انتقال فقط با تأیید مدیر ممکن است.</p><?php endif; ?>
            <?php endif; ?>
            <div class="flex flex-wrap gap-3">
                <button type="submit" name="action" value="preview" class="px-4 py-2 rounded-xl border border-slate-300 text-sm">پیش‌نمایش انتخاب‌شده‌ها</button>
                <?php if ($editable): ?><button type="submit" name="action" value="execute" class="px-4 py-2 rounded-xl text-white text-sm cy-grad-success">اجرای انتقال</button><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
