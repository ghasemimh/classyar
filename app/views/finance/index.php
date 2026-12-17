<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
require_once __DIR__ . '/../layouts/header.php';
?>

<div class="max-w-7xl mx-auto px-4 py-10 cy-mgmt">
    <h2 class="text-2xl font-bold mb-2 cy-mgmt-title">مالی</h2>
    <p class="text-sm text-slate-600 mb-6">
        ترم: <strong><?= $e($term['name'] ?? '—') ?></strong>
        — ضریب قیمت: <strong dir="ltr"><?= $e(Billing::fa($multiplier)) ?></strong>
        <a class="text-teal-700 underline" href="<?= $e($CFG->wwwroot) ?>/settings?tab=finance">(تنظیمات مالی)</a>
    </p>

    <?php if (!$rows): ?>
        <div class="cy-empty-state"><b>در این ترم هنوز دانش‌آموزی کلاس انتخاب نکرده است.</b><span>پس از ثبت‌نام دانش‌آموزان، صورت‌حساب‌ها اینجا نمایش داده می‌شود.</span></div>
    <?php else: ?>
        <div class="mb-6 p-4 rounded-3xl glass-card flex flex-wrap items-center gap-3 cy-sect">
            <div class="text-sm">
                <?= $e(Billing::fa(count($rows))) ?> دانش‌آموز —
                جمع کل: <strong><?= $e(Billing::fa($grand)) ?></strong> تومان
            </div>
            <div class="flex flex-wrap gap-2 mr-auto cy-btn-row">
                <a href="<?= $e($CFG->wwwroot) ?>/finance/invoices" target="_blank" class="px-4 py-2 rounded-2xl cy-grad-info text-white font-semibold hover:opacity-90 transition">چاپ همهٔ فاکتورها</a>
                <a href="<?= $e($CFG->wwwroot) ?>/finance/csv" class="px-4 py-2 rounded-2xl cy-grad-success text-white font-semibold hover:opacity-90 transition">خروجی CSV</a>
                <button type="button" id="copyTable" class="px-4 py-2 rounded-2xl cy-grad-muted text-white font-semibold hover:opacity-90 transition">کپی جدول</button>
            </div>
        </div>

        <?php if ($canSend): ?>
        <div class="mb-6 p-4 rounded-3xl glass-card cy-sect">
            <h3 class="font-bold mb-2">پیامک</h3>
            <?php if (!$smsReady): ?>
                <p class="cy-note cy-note-warn" role="status">ارسال پیامک تنظیم نشده است: کلید و خط را در <a class="underline" href="<?= $e($CFG->wwwroot) ?>/settings?tab=finance">تنظیمات ← مالی</a> وارد کن.</p>
            <?php else: ?>
                <form method="post" action="<?= $e($CFG->wwwroot) ?>/finance/sms" class="grid gap-2">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="mode" value="all">
                    <label class="text-sm" for="smsText">متن پیامک ({name} نام، {total} جمع به تومان)</label>
                    <textarea id="smsText" name="message" rows="2" maxlength="300" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80"><?= $e($smsTemplate) ?></textarea>
                    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="confirm" value="1"> مطمئنم؛ به همهٔ دانش‌آموزانِ دارای شمارهٔ معتبر و جمع بیشتر از صفر ارسال شود.</label>
                    <div class="cy-form-actions"><button class="px-4 py-2 rounded-2xl cy-grad-warn text-white font-bold hover:opacity-90 transition" type="submit">ارسال به همه</button></div>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="rounded-3xl glass-card overflow-x-auto cy-rtable cy-rt-finance">
            <table class="w-full text-sm" id="financeTable">
                <thead>
                    <tr class="text-right border-b border-slate-200">
                        <th class="px-4 py-3">#</th><th class="px-4 py-3">نام</th><th class="px-4 py-3">نام کاربری</th>
                        <th class="px-4 py-3">پایه</th><th class="px-4 py-3">اقلام</th><th class="px-4 py-3">جمع (تومان)</th><th class="px-4 py-3">اقدام</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <tr class="border-b border-slate-100 align-top">
                        <td class="px-4 py-3"><?= $e(Billing::fa($i + 1)) ?></td>
                        <td class="px-4 py-3"><?= $e($r['name']) ?><?= $r['suspended'] ? ' <span class="text-xs text-rose-600">(معلق)</span>' : '' ?></td>
                        <td class="px-4 py-3" dir="ltr"><?= $e($r['username']) ?></td>
                        <td class="px-4 py-3"><?= $r['grade'] > 0 ? $e(Billing::fa($r['grade'])) : '—' ?></td>
                        <td class="px-4 py-3">
                            <?php foreach ($r['items'] as $it): ?>
                                <div><?= $e($it['name']) ?> <span class="text-slate-500">(<?= $e(Billing::fa($it['price'])) ?>)</span></div>
                            <?php endforeach; ?>
                        </td>
                        <td class="px-4 py-3 font-semibold"><?= $e(Billing::fa($r['total'])) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-2 cy-card-actions">
                                <a href="<?= $e($CFG->wwwroot) ?>/finance/invoice/<?= (int)$r['student_id'] ?>" target="_blank" class="px-3 py-1 rounded-xl cy-grad-info text-white text-xs font-semibold hover:opacity-90 transition">فاکتور</a>
                                <?php if ($canSend && $smsReady): ?>
                                <form method="post" action="<?= $e($CFG->wwwroot) ?>/finance/sms">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="mode" value="one">
                                    <input type="hidden" name="student_id" value="<?= (int)$r['student_id'] ?>">
                                    <input type="hidden" name="message" value="<?= $e($smsTemplate) ?>">
                                    <button type="submit" class="px-3 py-1 rounded-xl cy-grad-warn text-white text-xs font-semibold hover:opacity-90 transition">پیامک</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
document.getElementById('copyTable')?.addEventListener('click', function () {
    var lines = [];
    document.querySelectorAll('#financeTable tr').forEach(function (tr) {
        var cells = [];
        tr.querySelectorAll('th,td').forEach(function (c, i, all) {
            if (i < all.length - 1) { cells.push(c.innerText.replace(/\s+/g, ' ').trim()); }
        });
        lines.push(cells.join('\t'));
    });
    navigator.clipboard.writeText(lines.join('\n')).then(function () {
        window.ClassyarUI.toast('جدول کپی شد.', 'success');
    }, function () {
        window.ClassyarUI.toast('کپی انجام نشد.', 'error');
    });
});
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
