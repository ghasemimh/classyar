<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../../services/jalali/CalendarUtils.php';
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$jdt = function ($ts) {
    $ts = (int)$ts;
    if ($ts <= 0) return '';
    $j = \Morilog\Jalali\CalendarUtils::toJalali((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
    return sprintf('%04d/%02d/%02d %s', $j[0], $j[1], $j[2], date('H:i:s', $ts));
};
$action = $CFG->wwwroot . '/term/windows/' . (int)$termId;
$inp = 'w-full rounded-lg border border-slate-300 bg-surface/90 px-2 py-1 text-sm';
$btn = 'px-4 py-2 rounded-xl text-white text-sm cy-grad-success';
$batches = [];
foreach ($overrides as $r) { $b = (string)$r['batch_id']; $batches[$b] = ($batches[$b] ?? 0) + 1; }
?>
<div class="max-w-5xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-5 cy-sect">
        <h1 class="text-2xl font-extrabold">بازه‌های ثبت‌نام، ترم <?= $e($term['name']) ?></h1>
        <p class="text-sm text-slate-600 mt-1">اولویت: دانش‌آموز، سپس پایه، سپس ترم (<?= $e($jdt($term['first_open_time']) ?: '-') ?> تا <?= $e($jdt($term['close_time']) ?: '-') ?>).
            فاصلهٔ گروه‌ها فقط روی پایه و ترم اعمال می‌شود. خانهٔ خالی یعنی ارث‌بری.</p>
        <?php if (!$ready): ?><p class="text-sm text-amber-700 mt-2">مهاجرت‌های ۰۱۵ و ۰۱۶ هنوز اجرا نشده‌اند.</p><?php endif; ?>
    </div>

    <form method="post" action="<?= $e($action) ?>" class="rounded-3xl glass-card p-5 space-y-3 cy-sect">
        <?= Csrf::field() ?><input type="hidden" name="action" value="grades">
        <h2 class="font-bold">بازهٔ پایه‌ها</h2>
        <?php foreach ([7, 8, 9] as $g): ?>
            <div class="grid gap-2 md:grid-cols-3 items-center">
                <span>پایهٔ <?= $g ?></span>
                <input data-jdp name="open[<?= $g ?>]" placeholder="باز شدن" class="<?= $inp ?>" value="<?= $e($jdt($gradeWindows[$g]['open_time'] ?? 0)) ?>">
                <input data-jdp name="close[<?= $g ?>]" placeholder="بسته شدن" class="<?= $inp ?>" value="<?= $e($jdt($gradeWindows[$g]['close_time'] ?? 0)) ?>">
            </div>
        <?php endforeach; ?>
        <button type="submit" class="<?= $btn ?>">ذخیرهٔ بازهٔ پایه‌ها</button>
    </form>

    <form method="post" action="<?= $e($action) ?>" id="ovForm" class="rounded-3xl glass-card p-5 space-y-3 cy-sect">
        <?= Csrf::field() ?><input type="hidden" name="ids" id="ovIds">
        <h2 class="font-bold">override دانش‌آموز (تکی یا گروهی)</h2>
        <div class="grid gap-2 md:grid-cols-3">
            <input data-jdp name="open_time" placeholder="باز شدن" class="<?= $inp ?>">
            <input data-jdp name="close_time" placeholder="بسته شدن" class="<?= $inp ?>">
            <input name="note" maxlength="255" placeholder="یادداشت" class="<?= $inp ?>">
        </div>
        <div class="flex flex-wrap gap-3 items-center text-sm">
            <label><input type="radio" name="target" value="list" checked> انتخاب‌شده‌های فهرست</label>
            <label><input type="radio" name="target" value="grade"> همهٔ دانش‌آموزان پایهٔ</label>
            <select name="grade" class="rounded-lg border border-slate-300 px-2 py-1"><option>7</option><option>8</option><option>9</option></select>
        </div>
        <div class="flex flex-wrap gap-2 items-center text-sm">
            <input id="ovSearch" placeholder="جست‌وجوی نام" class="rounded-lg border border-slate-300 px-2 py-1">
            <button type="button" id="ovAll" class="underline">انتخاب/لغو همهٔ نمایان</button>
        </div>
        <div class="max-h-80 overflow-y-auto border border-slate-200 rounded-xl p-2">
            <?php foreach ($students as $id => $s): $ov = $overrides[$id] ?? null; ?>
                <label class="ov-row flex flex-wrap gap-2 py-1 text-sm">
                    <input type="checkbox" value="<?= (int)$id ?>">
                    <span class="ov-name"><?= $e($s['name']) ?></span>
                    <span class="text-slate-500">پایه: <?= $s['grade'] ?: 'نامشخص' ?></span>
                    <?php if ($ov): ?><span class="text-amber-700">override: <?= $e($jdt($ov['open_time']) ?: '—') ?> تا <?= $e($jdt($ov['close_time']) ?: '—') ?><?= $ov['note'] !== '' ? ' (' . $e($ov['note']) . ')' : '' ?></span><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap gap-3">
            <button type="submit" name="action" value="students" class="<?= $btn ?>">ثبت override</button>
            <button type="submit" name="action" value="delete" class="px-4 py-2 rounded-xl text-sm border border-slate-300">حذف override انتخاب‌شده‌ها</button>
        </div>
    </form>

    <?php if ($batches): ?>
        <div class="rounded-3xl glass-card p-5 space-y-2 cy-sect">
            <h2 class="font-bold">دسته‌های ثبت‌شده</h2>
            <?php foreach ($batches as $b => $count): ?>
                <form method="post" action="<?= $e($action) ?>" data-confirm="این دسته حذف شود؟" class="flex gap-3 items-center text-sm">
                    <?= Csrf::field() ?><input type="hidden" name="action" value="delete_batch"><input type="hidden" name="batch_id" value="<?= $e($b) ?>">
                    <code><?= $e($b) ?></code><span><?= (int)$count ?> دانش‌آموز</span><button type="submit" class="underline text-rose-700">حذف دسته</button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<script>
(function () {
    if (window.jalaliDatepicker) jalaliDatepicker.startWatch({ time: true, hasSecond: true, autoHide: true, zIndex: 9999 });
    var form = document.getElementById('ovForm');
    var rows = Array.prototype.slice.call(form.querySelectorAll('.ov-row'));
    var visible = function () { return rows.filter(function (r) { return !r.hidden; }); };
    document.getElementById('ovSearch').addEventListener('input', function (ev) {
        var q = ev.target.value.trim();
        rows.forEach(function (r) { r.hidden = q !== '' && r.querySelector('.ov-name').textContent.indexOf(q) < 0; r.style.display = r.hidden ? 'none' : ''; });
    });
    document.getElementById('ovAll').addEventListener('click', function () {
        var list = visible(), on = list.some(function (r) { return !r.querySelector('input').checked; });
        list.forEach(function (r) { r.querySelector('input').checked = on; });
    });
    form.addEventListener('submit', function () {
        document.getElementById('ovIds').value = rows.map(function (r) { return r.querySelector('input'); })
            .filter(function (c) { return c.checked; }).map(function (c) { return c.value; }).join(',');
    });
})();
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
