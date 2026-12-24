<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../components/form_ui.php';
require_once __DIR__ . '/../../services/feedbackPolicy.php';
require_once __DIR__ . '/../../services/feedbackSummary.php';

// فقط در زمان باز بودن چیزی نمایش داده می‌شود.
$fbStatus = FeedbackPolicy::status();
if (!$fbStatus['open']) {
    return;
}

$fbClasses = [];
foreach (($solar['items'] ?? []) as $fbGroup) {
    foreach (($fbGroup['classes'] ?? []) as $fbClass) {
        $fbAccess = FeedbackPolicy::check((int)$fbClass['class_id']);
        if ($fbAccess['allowed']) {
            $fbClasses[] = $fbClass + ['submitted' => $fbAccess['submitted']]
                + FeedbackSummary::ownEntry((int)$fbAccess['enroll_id']);
        }
    }
}
if (!$fbClasses) {
    return;
}
$fbEsc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="max-w-7xl mx-auto px-4 py-4 cy-mgmt">
    <section class="rounded-3xl glass-card p-5 space-y-3">
        <h3 class="text-lg font-extrabold">بازخورد من از کلاس‌ها</h3>
        <?php foreach ($fbClasses as $fbClass): ?>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-surface/70 px-3 py-3">
                <span class="font-bold text-slate-700"><?= $fbEsc($fbClass['course_name']) ?></span>
                <button type="button" class="cy-btn cy-btn-ghost cy-btn-sm" data-feedback
                        data-class="<?= (int)$fbClass['class_id'] ?>"
                        data-name="<?= $fbEsc($fbClass['course_name']) ?>"
                        data-score="<?= (int)$fbClass['score'] ?>"
                        data-description="<?= $fbEsc($fbClass['description']) ?>">
                    <?= $fbClass['submitted'] ? 'ویرایش بازخورد' : 'ثبت بازخورد' ?>
                </button>
            </div>
        <?php endforeach; ?>
    </section>
</div>

<div id="feedbackModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full">
        <div class="rounded-3xl p-6 w-full max-w-md relative z-10 glass-card">
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="text-lg font-bold" id="feedbackTitle">ثبت بازخورد</h2>
                <button type="button" id="closeFeedbackModal" class="cy-btn cy-btn-ghost cy-btn-sm">&times;</button>
            </div>
            <form id="feedbackForm" class="space-y-3">
                <input type="hidden" name="class_id">
                <fieldset>
                    <legend class="cy-label">امتیاز (۱ کمترین، ۵ بیشترین)</legend>
                    <div class="flex flex-wrap items-center gap-4">
                        <?php for ($fbScore = 1; $fbScore <= 5; $fbScore++): ?>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="score" value="<?= $fbScore ?>" required>
                                <span><?= $fbScore ?></span>
                            </label>
                        <?php endfor; ?>
                    </div>
                </fieldset>
                <div>
                    <?php uiFieldLabel('feedbackDescription', 'توضیح (اختیاری)'); ?>
                    <textarea id="feedbackDescription" name="description" rows="4" maxlength="1000" class="<?= uiInputClass() ?>"></textarea>
                </div>
                <div id="feedbackError" class="cy-alert cy-alert-error hidden" role="alert"></div>
                <button type="submit" class="cy-btn cy-btn-block cy-grad-success">ذخیره</button>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('feedbackModal');
    var form = document.getElementById('feedbackForm');
    var error = document.getElementById('feedbackError');
    var submit = form.querySelector('[type=submit]');
    var current = null;

    function close() { modal.classList.add('hidden'); }

    document.querySelectorAll('[data-feedback]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            current = btn;
            form.reset();
            error.classList.add('hidden');
            form.elements.class_id.value = btn.dataset.class;
            form.elements.description.value = btn.dataset.description;
            form.querySelectorAll('[name=score]').forEach(function (r) { r.checked = r.value === btn.dataset.score; });
            document.getElementById('feedbackTitle').textContent = 'بازخورد: ' + btn.dataset.name;
            modal.classList.remove('hidden');
        });
    });
    document.getElementById('closeFeedbackModal').addEventListener('click', close);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var target = current;
        var body = new FormData(form);
        error.classList.add('hidden');
        submit.disabled = true;
        fetch(<?= json_encode($CFG->wwwroot . '/feedback/submit', JSON_HEX_TAG | JSON_HEX_AMP) ?>, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN }
        }).then(function (res) { return res.json(); }).then(function (data) {
            if (!data.success) { throw new Error(data.msg || ''); }
            target.dataset.score = body.get('score');
            target.dataset.description = body.get('description').trim();
            target.textContent = 'ویرایش بازخورد';
            close();
            if (window.ClassyarUI) { window.ClassyarUI.toast(data.msg, 'success'); }
        }).catch(function (err) {
            // خطای شبکه یا پاسخ غیر JSON پیام فارسی ندارد.
            error.textContent = /[\u0600-\u06FF]/.test(err.message) ? err.message : 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.';
            error.classList.remove('hidden');
        }).finally(function () { submit.disabled = false; });
    });
})();
</script>
