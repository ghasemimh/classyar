<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
$__tiles = array_values(array_filter($navFlat, fn($n) => !in_array($n['p'], ['', 'dashboard'], true)));
$__setup = Auth::can('settings.manage') ? Setting::setupStatus() : [];
$__cards = [['students', 'دانش‌آموزان', 'cap'], ['classes', 'کلاس‌ها', 'grid'], ['enrolls', 'ثبت‌نام‌ها', 'clipboard'], ['teachers', 'معلمان', 'teacher'], ['courses', 'دوره‌ها', 'layers']];
?>
<div class="max-w-7xl mx-auto px-4 py-4 space-y-5 cy-mgmt">
    <section class="cy-hero">
        <h1 style="font-size:1.5rem">سلام <?= e($currentUserName) ?> 👋</h1>
        <?php if (is_array($activeTerm ?? null) && !empty($activeTerm['name'])): ?>
            <p>ترم فعال: <b><?= e($activeTerm['name']) ?></b> — نمای کلی سامانه را در زیر ببینید.</p>
        <?php else: ?>
            <p>ترم فعالی تنظیم نشده است. از بخش «ترم‌ها» بازهٔ زمانی را مشخص کنید.</p>
        <?php endif; ?>
        <div class="flex flex-wrap gap-2 mt-4 cy-btn-row">
            <?php if (Auth::can('enroll.admin')): ?><a class="cy-btn cy-btn-ghost" href="<?= e($CFG->wwwroot) ?>/enroll/admin"><?= icon('clipboard') ?>مدیریت ثبت‌نام</a><?php endif; ?>
            <?php if (Auth::can('finance.view')): ?><a class="cy-btn cy-btn-ghost" href="<?= e($CFG->wwwroot) ?>/finance"><?= icon('wallet') ?>مالی</a><?php endif; ?>
            <a class="cy-btn cy-btn-ghost" href="<?= e($CFG->wwwroot) ?>/appearance"><?= icon('palette') ?>ظاهر من</a>
        </div>
    </section>

    <?php if ($__setup): ?>
        <div class="cy-alert cy-alert-warn" role="status"><?= icon('alert') ?> <b>راه‌اندازی کامل نیست:</b>
            <?php foreach ($__setup as $m): ?><a class="underline mx-1" href="<?= e($CFG->wwwroot) ?>/settings?tab=<?= e($m['tab']) ?>"><?= e($m['label']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>

    <section class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <?php foreach ($__cards as [$k, $label, $ic]): ?>
            <div class="cy-card cy-stat"><div class="cy-stat-ic"><?= icon($ic) ?></div><div><b><?= (int)($stats[$k] ?? 0) ?></b><span><?= e($label) ?></span></div></div>
        <?php endforeach; ?>
    </section>

    <section class="cy-card cy-card-pad">
        <h2 class="cy-section-title"><?= icon('clock') ?>آمار سریع ترم فعال</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <?php foreach ([['کلاس‌های ترم', $stats['term']['classes'] ?? 0], ['ثبت‌نام‌های ترم', $stats['term']['enrolls'] ?? 0], ['دانش‌آموزان فعال', $stats['term']['active_students'] ?? 0], ['میانگین ثبت‌نام هر دانش‌آموز', $stats['term']['avg_enroll_per_student'] ?? 0]] as [$l, $v]): ?>
                <div class="rounded-2xl bg-slate-100/70 p-4"><div class="text-xs text-slate-500"><?= e($l) ?></div><div class="text-xl font-bold mt-1"><?= e($v) ?></div></div>
            <?php endforeach; ?>
        </div>
    </section>

    <section>
        <h2 class="cy-section-title"><?= icon('command') ?>دسترسی سریع</h2>
        <?php if (empty($__tiles)): ?>
            <div class="cy-empty-state"><b>بخشی برای نمایش وجود ندارد.</b><span>دسترسی شما به بخشی تعریف نشده است؛ با مدیر سامانه هماهنگ کنید.</span></div>
        <?php endif; ?>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
            <?php foreach ($__tiles as $t): ?>
                <a class="cy-card cy-tile is-hover" href="<?= e($t['u']) ?>"><span class="cy-stat-ic"><?= icon($t['i']) ?></span><?= e($t['t']) ?></a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
