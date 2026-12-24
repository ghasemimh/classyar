<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../components/form_ui.php';
require_once __DIR__ . '/../../services/feedbackPolicy.php';
require_once __DIR__ . '/../../services/jalali/CalendarUtils.php';

$fbStatus = FeedbackPolicy::status();
$fbFormat = static function (?int $ts): string {
    if ($ts === null) {
        return '';
    }
    [$y, $m, $d] = \Morilog\Jalali\CalendarUtils::toJalali((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
    return sprintf('%04d/%02d/%02d %s', $y, $m, $d, date('H:i:s', $ts));
};
?>
<section class="rounded-3xl glass-card p-5 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold">بازخورد دانش‌آموزان از کلاس‌ها</h2>
        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold <?= $fbStatus['open'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
            <?= htmlspecialchars($fbStatus['msg'], ENT_QUOTES, 'UTF-8') ?>
        </span>
    </div>

    <?php if (FeedbackPolicy::canManage()): ?>
        <form method="post" action="<?= htmlspecialchars($CFG->wwwroot . '/feedback/window', ENT_QUOTES, 'UTF-8') ?>" class="flex flex-wrap items-end gap-3">
            <?= Csrf::field() ?>
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" name="enabled" value="1" <?= $fbStatus['enabled'] ? 'checked' : '' ?>>
                <span>ثبت بازخورد فعال باشد</span>
            </label>
            <div>
                <?php uiFieldLabel('feedback_start', 'شروع (اختیاری، به وقت تهران)'); ?>
                <input type="text" id="feedback_start" name="start" data-jdp class="<?= uiInputClass() ?>" value="<?= htmlspecialchars($fbFormat($fbStatus['start']), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <?php uiFieldLabel('feedback_end', 'پایان (اختیاری، به وقت تهران)'); ?>
                <input type="text" id="feedback_end" name="end" data-jdp class="<?= uiInputClass() ?>" value="<?= htmlspecialchars($fbFormat($fbStatus['end']), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <button type="submit" class="inline-flex items-center justify-center px-4 py-2 rounded-xl cy-grad-success text-white text-sm font-semibold">ذخیره</button>
        </form>
        <script>
            if (window.jalaliDatepicker) {
                jalaliDatepicker.startWatch({
                    zIndex: 9999, autoHide: true, autoShow: true, showTodayBtn: true, showCloseBtn: true,
                    date: true, time: true, hasSecond: true, minDate: { year: 1300, month: 1, day: 1 }
                });
            }
        </script>
    <?php endif; ?>

    <?php if (FeedbackPolicy::canManage()): ?>
        <?php
        require_once __DIR__ . '/../../services/feedbackSummary.php';
        $fbRows = FeedbackSummary::forTerm((int)($term['id'] ?? 0));
        ?>
        <h3 class="font-bold text-sm">خلاصهٔ امتیازهای این ترم</h3>
        <?php if (!$fbRows): ?>
            <div class="cy-empty-state"><b>هنوز بازخوردی ثبت نشده است.</b></div>
        <?php else: ?>
            <div class="overflow-x-auto max-h-72 overflow-auto">
                <table class="w-full text-sm">
                    <thead class="bg-surface/70 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 text-right">درس</th>
                            <th class="px-3 py-2 text-right">استاد</th>
                            <th class="px-3 py-2 text-right">میانگین از ۵</th>
                            <th class="px-3 py-2 text-right">تعداد</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fbRows as $fbRow): ?>
                            <tr class="border-t border-slate-200/60">
                                <td class="px-3 py-2"><?= htmlspecialchars((string)$fbRow['course_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2"><?= htmlspecialchars((string)($teacherNames[(int)($fbRow['teacher_mdl_id'] ?? 0)] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2"><?= number_format((float)$fbRow['average'], 1) ?></td>
                                <td class="px-3 py-2"><?= (int)$fbRow['total'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
