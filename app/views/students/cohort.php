<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$reasons = ['future' => 'جلوتر از پایهٔ هفتم امسال', 'idnumber' => 'مشکوک: با idnumber مودل فرق دارد', 'missing' => 'سال ورودی ندارد (پیشنهاد از idnumber)'];
?>
<div class="max-w-5xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-5 cy-sect">
        <h1 class="text-2xl font-extrabold">بررسی سال ورودی (cohort)</h1>
        <p class="text-sm text-slate-600 mt-1">ورودی پایهٔ هفتم امسال: <?= (int)$currentSeventh ?>. چیزی خودکار تغییر نمی‌کند؛ پیش از تأیید پشتیبان بگیرید.
            ردیف‌هایی که با idnumber قابل تشخیص نباشند در این فهرست نمی‌آیند.</p>
        <?php if (!$moodleOk): ?><p class="text-sm text-amber-700 mt-2">مودل در دسترس نیست؛ فقط موارد «جلوتر» بررسی شدند و پیشنهاد آن‌ها بدون idnumber است.</p><?php endif; ?>
    </div>

    <?php if ($total > count($rows)): ?>
        <p class="text-sm text-amber-700">از <?= (int)$total ?> ردیف، <?= count($rows) ?> ردیف اول نمایش داده شده است.</p>
    <?php endif; ?>

    <?php if (!$rows): ?>
        <div class="cy-empty-state"><b>ردیف مشکوکی پیدا نشد.</b></div>
    <?php else: ?>
        <form method="post" action="<?= $e($CFG->wwwroot . '/students/cohort') ?>" class="rounded-3xl glass-card p-5 space-y-4 cy-sect">
            <?= Csrf::field() ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr><th class="p-2">انتخاب</th><th class="p-2">دانش‌آموز</th><th class="p-2">فعلی</th><th class="p-2">پیشنهادی</th><th class="p-2">دلیل</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $id => $r): ?>
                        <tr class="border-t border-slate-200">
                            <td class="p-2 text-center">
                                <input type="checkbox" name="ids[]" value="<?= (int)$id ?>">
                                <input type="hidden" name="seen[<?= (int)$id ?>]" value="<?= (int)$r['old'] ?>:<?= (int)$r['new'] ?>">
                            </td>
                            <td class="p-2"><?= $e($names[$r['mdl_id']] ?? ('Moodle#' . $r['mdl_id'])) ?></td>
                            <td class="p-2 text-center"><?= (int)$r['old'] ?></td>
                            <td class="p-2 text-center font-bold"><?= (int)$r['new'] ?></td>
                            <td class="p-2"><?= $e($reasons[$r['reason']]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> مقدارهای انتخاب‌شده را بررسی کرده‌ام و تأیید می‌کنم.</label>
            <button type="submit" class="px-4 py-2 rounded-xl text-white text-sm cy-grad-success">اصلاح ردیف‌های انتخاب‌شده</button>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
