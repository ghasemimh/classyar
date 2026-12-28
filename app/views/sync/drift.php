<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$canManage = Auth::can('sync.manage');
?>
<div class="max-w-7xl mx-auto px-4 py-10 cy-mgmt space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-3xl font-extrabold cy-mgmt-title">پیگیری اختلاف با مودل</h2>
        <a class="cy-btn cy-btn-ghost cy-btn-sm" href="<?= $esc($CFG->wwwroot . '/sync') ?>">بازگشت به همگام‌سازی</a>
    </div>
    <p class="text-sm text-slate-600">ترم: <?= $esc($term['name'] ?? '-') ?>. لغو ثبت‌نام، حذف کلاس و تعویض معلم خودکار به مودل نمی‌رود. درس‌هایی که قطع اتصال شده‌اند این‌جا دیده نمی‌شوند.</p>

    <?php foreach ($items as $item): ?>
        <section class="rounded-3xl glass-card p-4 space-y-2">
            <h3 class="font-extrabold"><?= $esc($item['name']) ?> <span class="text-xs text-slate-500">(درس مودل <?= (int)$item['course_id'] ?>)</span></h3>
            <?php if ($item['deleted']): ?>
                <div class="cy-note cy-note-warn">کلاس در کلاسیار حذف شده، ولی درس مودل ممکن است باقی باشد.</div>
            <?php endif; ?>
            <?php if ($item['error'] !== ''): ?>
                <div class="cy-note cy-note-bad">وضعیت نامشخص: <?= $esc($item['error']) ?></div>
            <?php endif; ?>
            <?php foreach ($item['users'] as $u): ?>
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-surface/70 px-3 py-2">
                    <span><?= $esc($u['name']) ?>: <?= $u['kind'] === 'teacher' ? 'معلمِ این کلاس نیست' : 'ثبت‌نام فعال ندارد' ?></span>
                    <?php if ($u['removable'] && $canManage): ?>
                        <form method="post" action="<?= $esc($CFG->wwwroot . '/sync/drift/unenrol') ?>" class="js-drift-form">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="course_id" value="<?= (int)$item['course_id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <input type="hidden" name="page" value="<?= (int)$page ?>">
                            <button type="submit" class="cy-btn cy-btn-ghost cy-btn-sm">حذف عضویت در مودل</button>
                        </form>
                    <?php elseif (!$u['removable']): ?>
                        <span class="text-xs text-amber-600">در نقش دیگری عضو معتبر است؛ دستی در مودل بررسی شود.</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <?php if (!$items): ?>
        <div class="cy-empty-state"><b>در این صفحه اختلافی پیدا نشد.</b></div>
    <?php endif; ?>
    <?php if ($notChecked > 0): ?>
        <div class="cy-note cy-note-bad">مودل در دسترس نیست؛ <?= (int)$notChecked ?> درس بررسی نشد.</div>
    <?php endif; ?>

    <div class="flex items-center gap-3 text-sm">
        <?php if ($page > 1): ?><a class="cy-btn cy-btn-ghost cy-btn-sm" href="<?= $esc($CFG->wwwroot . '/sync/drift?page=' . ($page - 1)) ?>">قبلی</a><?php endif; ?>
        <span>صفحهٔ <?= (int)$page ?> از <?= (int)$pages ?></span>
        <?php if ($page < $pages): ?><a class="cy-btn cy-btn-ghost cy-btn-sm" href="<?= $esc($CFG->wwwroot . '/sync/drift?page=' . ($page + 1)) ?>">بعدی</a><?php endif; ?>
    </div>
</div>
<script>
document.querySelectorAll('.js-drift-form').forEach((form) => {
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        window.classyarConfirm(
            'عضویت دستی این کاربر در درس مودل حذف شود؟ نمره‌های او دیگر در گزارش نمرهٔ درس دیده نمی‌شود.',
            { title: 'حذف عضویت در مودل', tone: 'danger', okText: 'حذف شود' }
        ).then((ok) => { if (ok) form.submit(); });
    });
});
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
