<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';

$defaultAvatar = (string)(($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/../assets/images/site-icon.png')));
$currentUserRole = (string)($_SESSION['USER']->role ?? 'guest');
$isGuide = ($currentUserRole === 'guide');
$termLabel = $termName !== '' ? $termName : 'ترم فعال';
$moodleProfileBase = rtrim((string)($moodleRoot ?? ''), '/');
if ($moodleProfileBase === '') {
    $moodleProfileBase = rtrim((string)(preg_replace('#/app/classyar/?$#', '', (string)$CFG->wwwroot) ?: ''), '/');
}
?>

<style>
.student-row-dirty { background: rgba(245, 158, 11, .12) !important; }
</style>

<div class="max-w-7xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-5 flex flex-wrap items-center justify-between gap-3 cy-sect">
        <div>
            <h1 class="text-2xl font-extrabold">دانش‌آموزان</h1>
            <p class="text-sm text-slate-600 mt-1">نمایش وضعیت دانش‌آموزان و ثبت‌نام ترم <?= htmlspecialchars($termLabel, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <?php if (Auth::can('users.manage')): ?>
            <a class="underline text-sm font-semibold" href="<?= htmlspecialchars($CFG->wwwroot . '/students/cohort', ENT_QUOTES, 'UTF-8') ?>">بررسی سال ورودی (cohort)</a>
        <?php endif; ?>
        <?php if ($isGuide): ?>
            <div class="px-3 py-2 rounded-2xl bg-slate-100 text-slate-700 text-sm font-semibold border border-slate-200">حالت راهنما: مشاهده + ویرایش اطلاعات پایه</div>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 cy-stats">
        <div class="rounded-2xl glass-card p-4"><div class="text-sm text-slate-500">کل دانش‌آموزان فعال</div><div class="text-2xl font-bold"><?= (int)($stats['total'] ?? 0) ?></div></div>
        <div class="rounded-2xl glass-card p-4"><div class="text-sm text-slate-500">فعال در ترم فعلی</div><div class="text-2xl font-bold text-emerald-700"><?= (int)($stats['enrolled'] ?? 0) ?></div></div>
        <div class="rounded-2xl glass-card p-4"><div class="text-sm text-slate-500">تعلیق‌شده‌ها</div><div class="text-2xl font-bold text-rose-700"><?= (int)($stats['suspended'] ?? 0) ?></div></div>
        <div class="rounded-2xl glass-card p-4"><div class="text-sm text-slate-500">بدون ثبت‌نام ترم</div><div class="text-2xl font-bold"><?= (int)($stats['no_enroll'] ?? 0) ?></div></div>
    </div>

    <section class="rounded-3xl glass-card p-5 space-y-4 cy-sect">
        <button type="button" class="cy-filter-toggle" data-cy-collapse aria-expanded="false"><span>فیلتر و جستجو</span><span class="cy-ft-badge" hidden></span></button>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3 items-end cy-collapsible">
            <div class="lg:col-span-2">
                <label for="studentSearch" class="block text-sm font-semibold text-slate-700 mb-1">جست‌وجو (نام، کد، ایمیل، mdl_id، دوره، زبان، کوانتایل، پیام)</label>
                <input id="studentSearch" type="text" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm" placeholder="مثلا: علی، 1023 یا email@example.com">
            </div>
            <div>
                <label for="gradeFilter" class="block text-sm font-semibold text-slate-700 mb-1">پایه/مقطع</label>
                <select id="gradeFilter" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm">
                    <option value="">همه</option>
                    <?php foreach ($gradeOptions as $gradeVal => $gradeLabel): ?>
                        <option value="<?= (int)$gradeVal ?>"><?= htmlspecialchars($gradeLabel, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                    <option value="0">نامشخص</option>
                </select>
            </div>
            <div>
                <label for="statusFilter" class="block text-sm font-semibold text-slate-700 mb-1">وضعیت حساب</label>
                <select id="statusFilter" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm">
                    <option value="">همه</option><option value="active">فعال</option><option value="suspended">تعلیق</option><option value="deleted">حذف‌شده</option>
                </select>
            </div>
            <div>
                <label for="enrollFilter" class="block text-sm font-semibold text-slate-700 mb-1">ثبت‌نام ترم فعلی</label>
                <select id="enrollFilter" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm">
                    <option value="">همه</option><option value="yes">ثبت‌نام دارد</option><option value="no">بدون ثبت‌نام</option>
                </select>
            </div>
        </div>
        <div class="text-sm text-slate-500" id="studentFilterCount"></div>
    </section>

    <?php if (!empty($canEditProfilePermission)): ?>
    <section class="rounded-3xl glass-card p-5 space-y-3 cy-sect">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-700">عملیات گروهی روی ردیف‌های انتخاب‌شده</h2>
            <span id="bulkSelectedCount" class="text-xs px-2 py-1 rounded-full bg-slate-100 text-slate-600">0 انتخاب‌شده</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div><label for="bulkCohort" class="block text-xs font-semibold text-slate-700 mb-1">دوره</label><input id="bulkCohort" type="number" min="0" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm" placeholder="بدون تغییر"></div>
            <div>
                <label for="bulkEnglish" class="block text-xs font-semibold text-slate-700 mb-1">زبان</label>
                <select id="bulkEnglish" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm">
                    <option value="">بدون تغییر</option>
                    <?php foreach ($englishLevels as $level): ?>
                        <option value="<?= htmlspecialchars((string)$level['code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$level['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label for="bulkQuantile" class="block text-xs font-semibold text-slate-700 mb-1">کوانتایل</label><input id="bulkQuantile" type="number" min="1" class="w-full rounded-xl border border-slate-300 bg-surface/85 px-3 py-2 text-sm" placeholder="بدون تغییر"></div>
            <div class="flex flex-wrap gap-2 cy-btn-row">
                <button type="button" id="bulkApplyBtn" class="px-3 py-2 rounded-xl bg-amber-100 text-amber-800 border border-amber-300 text-xs font-bold">اعمال</button>
                <button type="button" id="bulkSaveBtn" class="px-3 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold">ذخیره گروهی</button>
                <button type="button" id="bulkResetBtn" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold">بازنشانی</button>
                <?php if (!empty($canManage)): ?>
                    <button type="button" id="bulkUpgradeEnglishBtn" class="px-3 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">ارتقای سطح زبان</button>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <div id="studentAlert" class="hidden rounded-2xl border px-4 py-3 text-sm font-semibold"></div>

    <div class="overflow-x-auto rounded-3xl glass-card cy-rtable cy-rt-students">
        <table class="min-w-[2100px] w-full border border-surface/60 text-sm">
            <thead class="bg-surface/80 backdrop-blur sticky top-0 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-3 py-3 border text-center"><?php if (!empty($canEditProfilePermission)): ?><input type="checkbox" id="bulkSelectAll" class="w-4 h-4"><?php endif; ?></th>
                    <th class="px-3 py-3 border text-right">تصویر</th><th class="px-3 py-3 border text-right">شناسه</th><th class="px-3 py-3 border text-right">نام کامل</th><th class="px-3 py-3 border text-right">پایه</th><th class="px-3 py-3 border text-right">ایمیل</th><th class="px-3 py-3 border text-right">Moodle ID</th><th class="px-3 py-3 border text-right">دوره</th><th class="px-3 py-3 border text-right">زبان</th><th class="px-3 py-3 border text-right">کوانتایل</th><th class="px-3 py-3 border text-right">پیام</th><th class="px-3 py-3 border text-right">ثبت‌نام ترم</th><th class="px-3 py-3 border text-right">وضعیت حساب</th><th class="px-3 py-3 border text-center">عملیات</th>
                </tr>
            </thead>
            <tbody id="studentsTableBody">
                <?php foreach (($students ?? []) as $student): ?>
                    <?php
                    $profile = trim((string)($student['profileimageurl'] ?? ''));
                    if ($profile === '') $profile = $defaultAvatar;
                    $statusKey = $student['is_deleted'] ? 'deleted' : (((int)($student['user_suspend'] ?? 0) === 1) ? 'suspended' : 'active');
                    $statusLabel = $statusKey === 'deleted' ? 'حذف‌شده' : ($statusKey === 'suspended' ? 'تعلیق' : 'فعال');
                    $statusClass = $statusKey === 'deleted' ? 'bg-slate-200 text-slate-700' : ($statusKey === 'suspended' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700');
                    $enrollKey = $student['enrolled_in_term'] ? 'yes' : 'no';
                    $enrollLabel = $student['enrolled_in_term'] ? 'ثبت‌نام دارد' : 'بدون ثبت‌نام';
                    $enrollClass = $student['enrolled_in_term'] ? 'bg-sky-100 text-sky-700' : 'bg-amber-100 text-amber-700';
                    $gradeVal = (int)($student['grade'] ?? 0);
                    $canEditProfile = !empty($canEditProfilePermission) && !$student['is_deleted'];
                    $studentId = (int)($student['id'] ?? 0);
                    $mdlIdResolved = (int)($student['mdl_id_resolved'] ?? 0);
                    $cohortVal = isset($student['cohort']) && $student['cohort'] !== null ? (string)$student['cohort'] : '';
                    $englishVal = isset($student['english']) && $student['english'] !== null ? (string)$student['english'] : '';
                    $englishLabel = $englishVal !== '' ? ($englishMap[$englishVal] ?? ('کد ' . $englishVal)) : '';
                    // مقدار بزرگ‌تر از تعداد گروه‌ها در محاسبه سقف می‌خورد؛ همان مقدار مؤثر نمایش داده می‌شود.
                    $quantileVal = isset($student['quantile']) && $student['quantile'] !== null ? (string)Student::clampQuantile((int)$student['quantile']) : '';
                    $msgVal = isset($student['msg']) && $student['msg'] !== null ? (string)$student['msg'] : '';
                    $searchBase = implode(' ', array_filter([(string)($student['fullname'] ?? ''),(string)($student['email'] ?? ''),(string)($student['mdl_id_resolved'] ?? ''),(string)($student['idnumber'] ?? ''),(string)($student['id'] ?? ''),(string)($student['user_id'] ?? ''),(string)($student['username'] ?? '')]));
                    $searchBlob = $searchBase . ' ' . $cohortVal . ' ' . $englishLabel . ' ' . $englishVal . ' ' . $quantileVal . ' ' . $msgVal;
                    $searchBaseLower = function_exists('mb_strtolower') ? mb_strtolower($searchBase, 'UTF-8') : strtolower($searchBase);
                    $searchBlobLower = function_exists('mb_strtolower') ? mb_strtolower($searchBlob, 'UTF-8') : strtolower($searchBlob);
                    $moodleProfileUrl = ($mdlIdResolved > 0 && $moodleProfileBase !== '') ? ($moodleProfileBase . '/user/profile.php?id=' . $mdlIdResolved) : '';
                    ?>
                    <tr class="hover:bg-surface/60 transition" data-student-row data-has-edit="<?= $canEditProfile ? '1' : '0' ?>" data-student-id="<?= $studentId ?>" data-search-base="<?= htmlspecialchars($searchBaseLower, ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchBlobLower, ENT_QUOTES, 'UTF-8') ?>" data-grade="<?= $gradeVal ?>" data-status="<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>" data-enroll="<?= htmlspecialchars($enrollKey, ENT_QUOTES, 'UTF-8') ?>">
                        <td class="px-3 py-3 border text-center"><?php if ($canEditProfile): ?><input type="checkbox" class="student-bulk-check w-4 h-4" data-student-select="1"><?php endif; ?></td>
                        <td class="px-3 py-3 border"><img src="<?= htmlspecialchars($profile, ENT_QUOTES, 'UTF-8') ?>" alt="Student" class="w-12 h-12 rounded-2xl object-cover ring-2 ring-surface/70 shadow-sm"></td>
                        <td class="px-3 py-3 border text-slate-700 font-semibold"><?= $studentId ?></td>
                        <td class="px-3 py-3 border text-slate-800 font-semibold"><?= htmlspecialchars((string)($student['fullname'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-3 border text-slate-700"><?= htmlspecialchars((string)($student['grade_label'] ?? 'نامشخص'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-3 border text-slate-700"><?= htmlspecialchars((string)($student['email'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-3 border text-slate-700"><?= $mdlIdResolved ?></td>
                        <td class="px-3 py-3 border">
                            <?php if ($canEditProfile): ?><input type="number" min="0" class="w-24 rounded-lg border border-slate-300 bg-surface/90 px-2 py-1 text-xs" data-student-profile-field="cohort" data-original="<?= htmlspecialchars($cohortVal, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($cohortVal, ENT_QUOTES, 'UTF-8') ?>"><?php else: ?><span class="text-slate-700"><?= htmlspecialchars($cohortVal !== '' ? $cohortVal : '-', ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        </td>
                        <td class="px-3 py-3 border">
                            <?php if ($canEditProfile): ?>
                                <select class="w-32 rounded-lg border border-slate-300 bg-surface/90 px-2 py-1 text-xs"
                                        data-student-profile-field="english"
                                        data-original="<?= htmlspecialchars($englishVal, ENT_QUOTES, 'UTF-8') ?>">
                                    <option value="">نامشخص</option>
                                    <?php foreach ($englishLevels as $level): ?>
                                        <?php $code = (string)$level['code']; ?>
                                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $code === $englishVal ? 'selected' : '' ?>>
                                            <?= htmlspecialchars((string)$level['label'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <?php if ($englishVal !== '' && !isset($englishMap[$englishVal])): ?>
                                        <option value="<?= htmlspecialchars($englishVal, ENT_QUOTES, 'UTF-8') ?>" selected>کد <?= htmlspecialchars($englishVal, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <span class="text-slate-700"><?= htmlspecialchars($englishLabel !== '' ? $englishLabel : '-', ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-3 border">
                            <?php if ($canEditProfile): ?><input type="number" min="1" max="<?= (int)Student::maxQuantile() ?>" class="w-20 rounded-lg border border-slate-300 bg-surface/90 px-2 py-1 text-xs" data-student-profile-field="quantile" data-original="<?= htmlspecialchars($quantileVal, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($quantileVal, ENT_QUOTES, 'UTF-8') ?>"><?php else: ?><span class="text-slate-700"><?= htmlspecialchars($quantileVal !== '' ? $quantileVal : '-', ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        </td>
                        <td class="px-3 py-3 border">
                            <?php if ($canEditProfile): ?><textarea rows="2" maxlength="2000" class="w-56 rounded-lg border border-slate-300 bg-surface/90 px-2 py-1 text-xs resize-y" data-student-profile-field="msg" data-original="<?= htmlspecialchars($msgVal, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($msgVal, ENT_QUOTES, 'UTF-8') ?></textarea><?php else: ?><span class="text-slate-700"><?= htmlspecialchars($msgVal !== '' ? $msgVal : '-', ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        </td>
                        <td class="px-3 py-3 border"><span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold <?= $enrollClass ?>"><?= $enrollLabel ?></span></td>
                        <td class="px-3 py-3 border"><span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold <?= $statusClass ?>" data-status-label><?= $statusLabel ?></span></td>
                        <td class="px-3 py-3 border text-center">
                            <div class="flex flex-wrap justify-center gap-2 cy-card-actions">
                                <a href="<?= $CFG->wwwroot ?>/enroll/admin/student/<?= $studentId ?>" class="px-3 py-1 rounded-lg bg-sky-600 text-white text-xs font-bold hover:opacity-90 transition">ثبت‌نام‌ها</a>
                                <?php if ($moodleProfileUrl !== ''): ?><a href="<?= htmlspecialchars($moodleProfileUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" data-no-loader="1" class="px-3 py-1 rounded-lg bg-slate-700 text-white text-xs font-bold hover:opacity-90 transition">پروفایل مودل</a><?php endif; ?>
                                <?php if ($canEditProfile): ?>
                                    <button type="button" class="student-profile-save-btn px-3 py-1 rounded-lg bg-indigo-600 text-white text-xs font-bold hover:opacity-90 transition" data-student-id="<?= $studentId ?>">ذخیره پروفایل</button>
                                    <button type="button" class="student-profile-reset-btn px-3 py-1 rounded-lg bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold hover:bg-slate-200 transition" data-student-id="<?= $studentId ?>">بازنشانی</button>
                                    <span class="student-dirty-badge hidden px-2 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold border border-amber-300">ذخیره‌نشده</span>
                                <?php endif; ?>
                                <?php if (!empty($canManage) && !$student['is_deleted'] && !empty($student['user_id'])): ?>
                                    <?php $nextSuspend = ((int)($student['user_suspend'] ?? 0) === 1) ? 0 : 1; $btnLabel = $nextSuspend ? 'تعلیق' : 'فعال‌سازی'; $btnClass = $nextSuspend ? 'bg-rose-600 text-white' : 'bg-emerald-600 text-white'; ?>
                                    <button type="button" class="student-suspend-btn px-3 py-1 rounded-lg text-xs font-bold hover:opacity-90 transition <?= $btnClass ?>" data-user-id="<?= (int)($student['user_id'] ?? 0) ?>" data-suspend="<?= $nextSuspend ?>"><?= $btnLabel ?></button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="studentsEmptyRow" class="<?= empty($students) ? '' : 'hidden' ?>">
                    <td colspan="14" class="px-4 py-6"><div class="cy-empty-state"><b>دانش‌آموزی یافت نشد.</b><span>فیلتر یا عبارت جستجو را تغییر دهید.</span></div></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
const ENGLISH_LEVELS = <?= json_encode($englishLevels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const ENGLISH_MAP = {};
ENGLISH_LEVELS.forEach((level, index) => {
    if (!level) return;
    const code = String(level.code ?? '').trim();
    const label = String(level.label ?? '').trim();
    if (code !== '') {
        ENGLISH_MAP[code] = { label: label, index: index };
    }
});

function normalizeValue(v){ return String(v == null ? '' : v).trim(); }
function englishLabelByCode(code){
    const key = normalizeValue(code);
    if (!key) return '';
    const meta = ENGLISH_MAP[key];
    if (meta && meta.label) return meta.label;
    return `کد ${key}`;
}
function nextEnglishCode(code){
    const key = normalizeValue(code);
    if (!key) return { changed:false, reason:'empty' };
    if (!Array.isArray(ENGLISH_LEVELS) || ENGLISH_LEVELS.length === 0) return { changed:false, reason:'list-empty' };
    const idx = ENGLISH_LEVELS.findIndex((level) => String(level.code) === key);
    if (idx < 0) return { changed:false, reason:'unknown' };
    if (idx >= ENGLISH_LEVELS.length - 1) return { changed:false, reason:'max' };
    return { changed:true, reason:'ok', code: String(ENGLISH_LEVELS[idx + 1].code ?? '') };
}
function getRowFieldValue(row, field){ const el = row.querySelector(`[data-student-profile-field="${field}"]`); return el ? normalizeValue(el.value) : ''; }
function updateRowSearch(row){
    const base = normalizeValue(row.dataset.searchBase || '');
    const cohort = getRowFieldValue(row,'cohort');
    const english = getRowFieldValue(row,'english');
    const englishLabel = englishLabelByCode(english);
    const quantile = getRowFieldValue(row,'quantile');
    const msg = getRowFieldValue(row,'msg');
    const editable = [cohort, english, englishLabel, quantile, msg].join(' ').toLowerCase();
    row.dataset.search = `${base} ${editable}`.trim();
}
function rowIsDirty(row){ if (!row || row.dataset.hasEdit !== '1') return false; let dirty = false; row.querySelectorAll('[data-student-profile-field]').forEach((el)=>{ if (normalizeValue(el.dataset.original || '') !== normalizeValue(el.value || '')) dirty = true; }); return dirty; }
function refreshRowDirtyState(row){ if (!row || row.dataset.hasEdit !== '1') return; const dirty = rowIsDirty(row); row.classList.toggle('student-row-dirty', dirty); const badge = row.querySelector('.student-dirty-badge'); if (badge) badge.classList.toggle('hidden', !dirty); updateRowSearch(row); }
function markRowSaved(row){ if (!row || row.dataset.hasEdit !== '1') return; row.querySelectorAll('[data-student-profile-field]').forEach((el)=>{ el.dataset.original = normalizeValue(el.value || ''); }); refreshRowDirtyState(row); }
function resetRowToOriginal(row){ if (!row || row.dataset.hasEdit !== '1') return; row.querySelectorAll('[data-student-profile-field]').forEach((el)=>{ el.value = normalizeValue(el.dataset.original || ''); }); refreshRowDirtyState(row); }
function editableRows(){ return Array.from(document.querySelectorAll('[data-student-row][data-has-edit="1"]')); }
function selectedRows(){ return editableRows().filter((row)=>row.querySelector('.student-bulk-check')?.checked); }
function updateBulkSelectedCount(){ const el = document.getElementById('bulkSelectedCount'); if (!el) return; el.textContent = `${selectedRows().length} انتخاب‌شده`; }

function updateStudentCount(){
    const rows = Array.from(document.querySelectorAll('[data-student-row]'));
    const visible = rows.filter((r)=>!r.classList.contains('hidden'));
    const el = document.getElementById('studentFilterCount');
    if (el) el.textContent = `نمایش ${visible.length} از ${rows.length}`;
    const emptyRow = document.getElementById('studentsEmptyRow');
    if (emptyRow) emptyRow.classList.toggle('hidden', visible.length > 0);
}

function applyStudentFilters(){
    const q = (document.getElementById('studentSearch')?.value || '').trim().toLowerCase();
    const grade = (document.getElementById('gradeFilter')?.value || '').trim();
    const status = (document.getElementById('statusFilter')?.value || '').trim();
    const enroll = (document.getElementById('enrollFilter')?.value || '').trim();

    document.querySelectorAll('[data-student-row]').forEach((row)=>{
        const hay = String(row.dataset.search || '');
        const rowGrade = String(row.dataset.grade || '');
        const rowStatus = String(row.dataset.status || '');
        const rowEnroll = String(row.dataset.enroll || '');
        if (q && !hay.includes(q)) return row.classList.add('hidden');
        if (grade && rowGrade !== grade) return row.classList.add('hidden');
        if (status && rowStatus !== status) return row.classList.add('hidden');
        if (enroll && rowEnroll !== enroll) return row.classList.add('hidden');
        row.classList.remove('hidden');
    });
    updateStudentCount();
}

async function postForm(url, data){
    const body = new URLSearchParams();
    if (window.CSRF_FIELD && window.CSRF_TOKEN) body.append(window.CSRF_FIELD, window.CSRF_TOKEN);
    Object.keys(data).forEach((k)=>body.append(k, data[k]));
    const res = await fetch(url, { method:'POST', headers:{ Accept:'application/json', 'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token':(window.CSRF_TOKEN || '') }, body: body.toString() });
    return res.json();
}

function showStudentAlert(msg, ok = true){
    const el = document.getElementById('studentAlert');
    if (!el) return;
    el.classList.remove('hidden','bg-emerald-100','text-emerald-800','border-emerald-200','bg-rose-100','text-rose-800','border-rose-200');
    el.classList.add(ok ? 'bg-emerald-100' : 'bg-rose-100');
    el.classList.add(ok ? 'text-emerald-800' : 'text-rose-800');
    el.classList.add(ok ? 'border-emerald-200' : 'border-rose-200');
    el.textContent = msg;
}

function collectRowPayload(row){ return { cohort:getRowFieldValue(row,'cohort'), english:getRowFieldValue(row,'english'), quantile:getRowFieldValue(row,'quantile'), msg:getRowFieldValue(row,'msg') }; }

async function saveRowProfile(row, triggerBtn = null){
    const studentId = Number(row.dataset.studentId || 0);
    if (!studentId) return { success:false, msg:'شناسه دانش‌آموز نامعتبر است.' };
    const payload = collectRowPayload(row);
    if (triggerBtn){ triggerBtn.disabled = true; triggerBtn.classList.add('opacity-70'); }
    try{
        const res = await postForm(`<?= $CFG->wwwroot ?>/students/edit/${studentId}`, payload);
        if (res.success) markRowSaved(row);
        return res;
    } catch (err){
        return { success:false, msg:'خطا در ارتباط با سرور' };
    } finally {
        if (triggerBtn){ triggerBtn.disabled = false; triggerBtn.classList.remove('opacity-70'); }
    }
}

function applyBulkValuesToRows(rows){
    const cohortVal = normalizeValue(document.getElementById('bulkCohort')?.value || '');
    const englishVal = normalizeValue(document.getElementById('bulkEnglish')?.value || '');
    const quantileVal = normalizeValue(document.getElementById('bulkQuantile')?.value || '');
    let changed = 0;
    rows.forEach((row)=>{
        const setIfProvided = (field, value) => { if (value === '') return; const el = row.querySelector(`[data-student-profile-field="${field}"]`); if (!el) return; el.value = value; changed += 1; };
        setIfProvided('cohort', cohortVal); setIfProvided('english', englishVal); setIfProvided('quantile', quantileVal);
        refreshRowDirtyState(row);
    });
    return changed;
}

document.getElementById('studentSearch')?.addEventListener('input', applyStudentFilters);
document.getElementById('gradeFilter')?.addEventListener('change', applyStudentFilters);
document.getElementById('statusFilter')?.addEventListener('change', applyStudentFilters);
document.getElementById('enrollFilter')?.addEventListener('change', applyStudentFilters);

document.getElementById('bulkSelectAll')?.addEventListener('change', (e)=>{ const checked = !!e.target.checked; editableRows().forEach((row)=>{ const ch = row.querySelector('.student-bulk-check'); if (ch) ch.checked = checked; }); updateBulkSelectedCount(); });

document.addEventListener('input', (e)=>{ const field = e.target.closest('[data-student-profile-field]'); if (!field) return; const row = field.closest('[data-student-row]'); refreshRowDirtyState(row); applyStudentFilters(); });
document.addEventListener('change', (e)=>{ const ch = e.target.closest('.student-bulk-check'); if (ch) updateBulkSelectedCount(); });

document.addEventListener('click', async (e)=>{
    const bulkApplyBtn = e.target.closest('#bulkApplyBtn');
    if (bulkApplyBtn){
        const rows = selectedRows();
        if (rows.length === 0) return showStudentAlert('ابتدا حداقل یک ردیف را انتخاب کنید.', false);
        const changed = applyBulkValuesToRows(rows);
        if (changed === 0) return showStudentAlert('مقداری برای اعمال گروهی وارد نشده است.', false);
        return showStudentAlert('مقادیر روی ردیف‌های انتخاب‌شده اعمال شد. برای ثبت نهایی، ذخیره گروهی را بزنید.', true);
    }

    const bulkResetBtn = e.target.closest('#bulkResetBtn');
    if (bulkResetBtn){
        const rows = selectedRows();
        if (rows.length === 0) return showStudentAlert('ابتدا حداقل یک ردیف را انتخاب کنید.', false);
        rows.forEach((row)=>resetRowToOriginal(row));
        return showStudentAlert('ریست ردیف‌های انتخاب‌شده انجام شد.', true);
    }

    const bulkSaveBtn = e.target.closest('#bulkSaveBtn');
    if (bulkSaveBtn){
        const rows = selectedRows();
        if (rows.length === 0) return showStudentAlert('ابتدا حداقل یک ردیف را انتخاب کنید.', false);
        applyBulkValuesToRows(rows);
        bulkSaveBtn.disabled = true; bulkSaveBtn.classList.add('opacity-70');
        let success = 0; let failed = 0;
        for (const row of rows){
            if (!rowIsDirty(row)) continue;
            const res = await saveRowProfile(row);
            if (res.success) success += 1; else failed += 1;
        }
        bulkSaveBtn.disabled = false; bulkSaveBtn.classList.remove('opacity-70');
        showStudentAlert(failed > 0 ? `ذخیره گروهی انجام شد: ${success} موفق، ${failed} ناموفق` : `ذخیره گروهی با موفقیت انجام شد (${success} ردیف).`, failed === 0);
        return applyStudentFilters();
    }

    const bulkUpgradeBtn = e.target.closest('#bulkUpgradeEnglishBtn');
    if (bulkUpgradeBtn){
        const rows = selectedRows();
        if (rows.length === 0) return showStudentAlert('ابتدا حداقل یک ردیف را انتخاب کنید.', false);
        if (!Array.isArray(ENGLISH_LEVELS) || ENGLISH_LEVELS.length === 0) {
            return showStudentAlert('لیست سطح‌های زبان تعریف نشده است.', false);
        }
        const ok = await window.classyarConfirm('آیا از ارتقای سطح زبان برای دانش‌آموزان انتخاب‌شده مطمئن هستید؟');
        if (!ok) return;

        bulkUpgradeBtn.disabled = true; bulkUpgradeBtn.classList.add('opacity-70');
        let changed = 0; let saved = 0; let failed = 0; let maxed = 0; let unknown = 0;
        for (const row of rows){
            const englishEl = row.querySelector('[data-student-profile-field="english"]');
            if (!englishEl){ unknown += 1; continue; }
            const current = normalizeValue(englishEl.value || englishEl.dataset.original || '');
            const next = nextEnglishCode(current);
            if (!next.changed){
                if (next.reason === 'max') maxed += 1; else unknown += 1;
                continue;
            }
            if (!next.code){ unknown += 1; continue; }
            englishEl.value = next.code;
            refreshRowDirtyState(row);
            changed += 1;
            const res = await saveRowProfile(row);
            if (res.success) saved += 1; else failed += 1;
        }
        bulkUpgradeBtn.disabled = false; bulkUpgradeBtn.classList.remove('opacity-70');

        if (changed === 0) {
            return showStudentAlert('موردی برای ارتقا یافت نشد.', false);
        }

        let msg = `ارتقای سطح زبان انجام شد: ${saved} موفق`;
        if (failed > 0) msg += `، ${failed} ناموفق`;
        if (maxed > 0) msg += `، ${maxed} نفر در بالاترین سطح`;
        if (unknown > 0) msg += `، ${unknown} نفر بدون سطح معتبر`;
        showStudentAlert(msg, failed === 0);
        return applyStudentFilters();
    }

    const resetBtn = e.target.closest('.student-profile-reset-btn');
    if (resetBtn){
        const row = resetBtn.closest('[data-student-row]');
        if (!row) return;
        resetRowToOriginal(row);
        return showStudentAlert('مقادیر ردیف به آخرین حالت ذخیره‌شده بازگشت.', true);
    }

    const saveBtn = e.target.closest('.student-profile-save-btn');
    if (saveBtn){
        const row = saveBtn.closest('[data-student-row]');
        if (!row) return;
        const res = await saveRowProfile(row, saveBtn);
        if (!res.success) return showStudentAlert(res.msg || 'خطا در ذخیره اطلاعات دانش‌آموز', false);
        showStudentAlert(res.msg || 'اطلاعات دانش‌آموز با موفقیت ذخیره شد', true);
        return applyStudentFilters();
    }

    const btn = e.target.closest('.student-suspend-btn');
    if (!btn) return;
    const userId = Number(btn.dataset.userId || 0);
    const suspend = Number(btn.dataset.suspend || 0);
    if (!userId) return;

    const ok = await window.classyarConfirm(suspend ? 'آیا از تعلیق این دانش‌آموز مطمئن هستید؟' : 'فعال‌سازی این دانش‌آموز انجام شود؟');
    if (!ok) return;

    btn.disabled = true; btn.classList.add('opacity-70');
    try {
        const res = await postForm('<?= $CFG->wwwroot ?>/users/suspend', { user_id: userId, suspend: suspend });
        if (!res.success) return showStudentAlert(res.msg || 'خطا در تغییر وضعیت', false);
        const row = btn.closest('[data-student-row]');
        const statusBadge = row?.querySelector('[data-status-label]');
        if (row && statusBadge){
            if (suspend === 1){
                row.dataset.status = 'suspended'; statusBadge.textContent = 'تعلیق'; statusBadge.className = 'inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold bg-rose-100 text-rose-700';
                btn.dataset.suspend = '0'; btn.textContent = 'فعال‌سازی'; btn.classList.remove('bg-rose-600'); btn.classList.add('bg-emerald-600');
            } else {
                row.dataset.status = 'active'; statusBadge.textContent = 'فعال'; statusBadge.className = 'inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700';
                btn.dataset.suspend = '1'; btn.textContent = 'تعلیق'; btn.classList.remove('bg-emerald-600'); btn.classList.add('bg-rose-600');
            }
            applyStudentFilters();
        }
        showStudentAlert(res.msg || 'وضعیت کاربر بروزرسانی شد', true);
    } finally {
        btn.disabled = false; btn.classList.remove('opacity-70');
    }
});

editableRows().forEach((row)=>refreshRowDirtyState(row));
updateBulkSelectedCount();
applyStudentFilters();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
