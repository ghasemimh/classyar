<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
$uiMode = 'user';
?>
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="cy-page-head">
        <div><h1>ظاهر من</h1><p>فقط برای حساب شما اعمال می‌شود؛ بقیه کاربران ظاهر پیش‌فرض سایت را می‌بینند.</p></div>
        <?php if (!empty($mine)): ?><span class="cy-badge"><?= icon('check') ?>ظاهر شخصی فعال است</span><?php endif; ?>
    </div>
    <?php if (!$allowed): ?>
        <div class="cy-alert cy-alert-warn"><?= icon('alert') ?> مدیر سایت شخصی‌سازی ظاهر را غیرفعال کرده است.</div>
    <?php else: ?>
        <form method="post" action="<?= e($CFG->wwwroot) ?>/appearance/save" id="appearanceForm">
            <input type="hidden" name="<?= e($csrfField) ?>" value="<?= e($csrfToken) ?>">
            <?php include __DIR__ . '/../partials/ui_controls.php'; ?>
            <div class="flex flex-wrap gap-3 mt-5">
                <button type="submit" class="cy-btn cy-grad-success"><?= icon('check') ?>ذخیرهٔ ظاهر من</button>
                <button type="submit" class="cy-btn cy-btn-ghost" formaction="<?= e($CFG->wwwroot) ?>/appearance/reset" data-confirm="ظاهر شما به پیش‌فرض سایت برگردد؟" form="appearanceForm"><?= icon('refresh') ?>برگشت به پیش‌فرض سایت</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
