<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';

$csrf = htmlspecialchars((string)($_SESSION['_csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8');
$canManageUsers = (string)($_SESSION['USER']->role ?? 'guest') === 'admin';
$newUsers = is_array($newUsers ?? null) ? $newUsers : [];

$roleLabels = [
    'admin' => 'ادمین',
    'guide' => 'راهنما',
    'teacher' => 'معلم',
    'student' => 'دانش‌آموز',
];

$roleButtonClasses = [
    'admin' => 'bg-rose-600 hover:bg-rose-700',
    'guide' => 'bg-amber-600 hover:bg-amber-700',
    'teacher' => 'bg-emerald-600 hover:bg-emerald-700',
    'student' => 'bg-sky-600 hover:bg-sky-700',
];
?>

<div class="max-w-7xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-5 flex flex-wrap items-center justify-between gap-3 cy-sect">
        <div>
            <h1 class="text-2xl font-extrabold">کاربران ثبت‌نام‌نشده</h1>
            <p class="text-sm text-slate-600 mt-1">کاربرانی که در مودل هستند اما هنوز در کلاسیار نقش ندارند.</p>
        </div>
        <a href="<?= htmlspecialchars($CFG->wwwroot . '/users', ENT_QUOTES, 'UTF-8') ?>"
           class="cy-export-btn inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-slate-600 text-white text-sm font-semibold hover:bg-slate-700 transition">
            <span>بازگشت به مدیریت کاربران</span>
        </a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="rounded-2xl glass-card p-4">
            <div class="text-sm text-slate-500">تعداد کاربران ثبت‌نام‌نشده</div>
            <div class="text-2xl font-bold"><?= count($newUsers) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-sm text-slate-500">وضعیت دسترسی</div>
            <div class="text-sm font-bold mt-1 <?= $canManageUsers ? 'text-emerald-700' : 'text-slate-700' ?>">
                <?= $canManageUsers ? 'ادمین: امکان ثبت کاربر با نقش' : 'راهنما: فقط مشاهده' ?>
            </div>
        </div>
    </div>

    <?php if (count($newUsers) === 0): ?>
        <div class="cy-empty-state"><b>همه کاربران Moodle در سیستم ثبت شده‌اند.</b><span>کاربر جدیدی که در مودل ساخته شود، اینجا نمایش داده می‌شود.</span></div>
    <?php else: ?>
        <section class="rounded-3xl glass-card p-5 space-y-4 cy-sect">
            <?php if ($canManageUsers): ?>
                <form method="post" id="bulkAdd" action="<?= htmlspecialchars($CFG->wwwroot . '/users/add_bulk', ENT_QUOTES, 'UTF-8') ?>" class="flex flex-wrap items-center gap-3 text-sm">
                    <?= Csrf::field() ?><input type="hidden" name="ids" id="bulkIds">
                    <input id="unregSearch" placeholder="جست‌وجو" class="rounded-lg border border-slate-300 px-2 py-1">
                    <label><input type="checkbox" id="hideSuspended"> پنهان‌کردن معلق‌ها</label>
                    <button type="button" id="bulkPick" class="underline">انتخاب نمایان‌ها (تا <?= (int)Users::BULK_ADD_LIMIT ?>)</button>
                    <select name="role" class="rounded-lg border border-slate-300 px-2 py-1">
                        <?php foreach ($roleLabels as $role => $label): if ($role === 'admin') continue; ?>
                            <option value="<?= $role ?>" <?= $role === 'student' ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl text-white cy-grad-success">ثبت جمعی انتخاب‌شده‌ها</button>
                </form>
            <?php endif; ?>
            <div class="overflow-x-auto rounded-2xl border border-surface/70 cy-rtable cy-rt-unreg">
                <table class="min-w-[1100px] w-full text-sm">
                    <thead class="bg-surface/80 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 border">شناسه مودل</th>
                            <th class="px-3 py-2 border">مشخصات</th>
                            <th class="px-3 py-2 border">ثبت با نقش</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($newUsers as $u): ?>
                        <?php
                            $mdlId = (int)($u['id'] ?? 0);
                            $fullname = (string)($u['fullname'] ?? trim((string)($u['firstname'] ?? '') . ' ' . (string)($u['lastname'] ?? '')));
                            $email = (string)($u['email'] ?? '-');
                            $username = (string)($u['username'] ?? '-');
                            $avatarUrl = trim((string)($u['profileimageurl'] ?? ''));
                            if ($avatarUrl === '') {
                                $avatarUrl = (string)(($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/../assets/images/site-icon.png')));
                            }
                        ?>
                        <?php $suspended = Users::moodleBlockReason($u) === 'suspended'; ?>
                        <tr class="unreg-row hover:bg-surface/60 transition" data-suspended="<?= $suspended ? 1 : 0 ?>">
                            <td class="px-3 py-2 border font-mono">
                                <?php if ($canManageUsers): ?><input type="checkbox" class="unreg-pick" value="<?= $mdlId ?>" <?= $suspended ? 'disabled' : '' ?>><?php endif; ?>
                                <?= $mdlId ?><?php if ($suspended): ?> <span class="text-rose-700 text-xs">معلق</span><?php endif; ?>
                            </td>
                            <td class="px-3 py-2 border">
                                <div class="flex items-center gap-3">
                                    <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>"
                                         class="w-10 h-10 rounded-xl object-cover ring-1 ring-surface/70"
                                         alt="تصویر کاربر">
                                    <div>
                                        <div class="font-semibold text-slate-800"><?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-xs text-slate-500"><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-xs text-slate-500"><?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2 border">
                                <?php if ($canManageUsers): ?>
                                    <div class="flex flex-wrap gap-2 cy-role-btns">
                                        <?php foreach ($roleLabels as $role => $label): ?>
                                            <form method="post" action="<?= htmlspecialchars($CFG->wwwroot . '/users/add', ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                                                <input type="hidden" name="role" value="<?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="mdl_id" value="<?= $mdlId ?>">
                                                <button type="submit"
                                                        class="px-3 py-2 rounded-xl text-white text-xs font-semibold transition <?= htmlspecialchars($roleButtonClasses[$role], ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                                </button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-500">حالت راهنما: فقط مشاهده</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>

<script>
(function () {
    var form = document.getElementById('bulkAdd');
    if (!form) return;
    var rows = Array.prototype.slice.call(document.querySelectorAll('.unreg-row'));
    var search = document.getElementById('unregSearch'), hide = document.getElementById('hideSuspended');
    function filter() {
        var q = search.value.trim().toLowerCase();
        rows.forEach(function (r) {
            var off = (q !== '' && r.textContent.toLowerCase().indexOf(q) < 0) || (hide.checked && r.dataset.suspended === '1');
            r.hidden = off; r.style.display = off ? 'none' : '';
        });
    }
    search.addEventListener('input', filter);
    hide.addEventListener('change', filter);
    document.getElementById('bulkPick').addEventListener('click', function () {
        var n = 0;
        rows.forEach(function (r) {
            var box = r.querySelector('.unreg-pick');
            if (box) box.checked = !r.hidden && !box.disabled && n++ < <?= (int)Users::BULK_ADD_LIMIT ?>;
        });
    });
    form.addEventListener('submit', function () {
        document.getElementById('bulkIds').value = Array.prototype.map.call(document.querySelectorAll('.unreg-pick:checked'), function (c) { return c.value; }).join(',');
    });
})();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
