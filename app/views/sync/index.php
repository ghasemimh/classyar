<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
?>

<div class="max-w-7xl mx-auto px-4 py-10 cy-mgmt">
    <?php if (!Auth::can('sync.manage')): ?>
        <style>
            #bulkSyncBtn,
            #retryFailedBtn,
            #bulkDeleteBtn,
            #bulkRemoteDeleteBtn,
            .remoteDelete,
            #checkAll,
            .rowCheck,
            .singleSync,
            .singleDelete {
                display: none !important;
            }
            /* ستون‌های انتخاب و عملیات برای حالت فقط‌مشاهده خالی‌اند */
            #syncTable th:nth-child(1),
            #syncTable td:nth-child(1):not([colspan]),
            #syncTable th:nth-child(9),
            #syncTable td:nth-child(9) {
                display: none !important;
            }
        </style>
    <?php endif; ?>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-3xl font-extrabold cy-mgmt-title">همگام‌سازی مودل</h2>
        <a class="cy-btn cy-btn-ghost cy-btn-sm" href="<?= htmlspecialchars($CFG->wwwroot . '/sync/drift', ENT_QUOTES, 'UTF-8') ?>">پیگیری اختلاف (لغو و حذف‌ها)</a>
    </div>
    <?php if (!Auth::can('sync.manage')): ?>
        <div class="mb-4 p-3 rounded-2xl bg-slate-100 text-slate-700 border border-slate-200 text-sm">حالت راهنما: فقط مشاهده</div>
    <?php endif; ?>

    <div class="mb-6 p-4 rounded-3xl glass-card cy-toolbar">
        <div class="flex flex-wrap gap-2 cy-tabs" role="tablist">
            <button data-tab="courses" class="sync-tab is-active px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-bold">دروس</button>
            <button data-tab="teachers" class="sync-tab px-4 py-2 rounded-xl bg-surface text-slate-700 border border-slate-200 text-sm font-bold">معلمان</button>
            <button data-tab="students" class="sync-tab px-4 py-2 rounded-xl bg-surface text-slate-700 border border-slate-200 text-sm font-bold">دانش‌آموزان</button>
        </div>

        <div class="mt-4 flex flex-wrap gap-2 cy-btn-row">
            <button id="bulkSyncBtn" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-bold">سینک انتخاب‌شده‌ها</button>
            <button id="retryFailedBtn" class="px-4 py-2 rounded-xl bg-amber-600 text-white text-sm font-bold">تلاش مجددِ خطادارها</button>
            <button id="bulkDeleteBtn" class="px-4 py-2 rounded-xl bg-rose-600 text-white text-sm font-bold">قطع اتصال انتخاب‌شده‌ها</button>
            <button id="bulkRemoteDeleteBtn" class="px-4 py-2 rounded-xl border border-rose-600 text-rose-700 text-sm font-bold">حذف از مودل…</button>
            <button id="refreshBtn" class="px-4 py-2 rounded-xl bg-slate-700 text-white text-sm font-bold">بروزرسانی</button>
        </div>

        <button type="button" class="cy-filter-toggle mt-4" data-cy-collapse aria-expanded="false"><span>فیلتر و جستجو</span><span class="cy-ft-badge" hidden></span></button>
        <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-2 cy-collapsible">
            <input id="syncSearch" type="text" placeholder="جستجو در عنوان / کد / شناسه"
                   class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
            <select id="statusFilter" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
                <option value="all">همه وضعیت‌ها</option>
                <option value="synced">فقط سینک‌شده</option>
                <option value="unsynced">فقط سینک‌نشده</option>
            </select>
            <label class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
                <input id="errorOnlyFilter" type="checkbox">
                فقط خطادارها
            </label>
            <div id="syncCount" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/60 text-sm text-slate-600 cy-keep"></div>
        </div>
    </div>

    <div id="syncAlert" class="hidden mb-4 p-3 rounded-2xl text-sm font-semibold" role="status" aria-live="polite"></div>

    <div class="overflow-x-auto rounded-3xl glass-card cy-rtable cy-rt-sync">
        <table class="min-w-[1200px] w-full border border-surface/60 text-sm" id="syncTable">
            <thead class="bg-surface/80 backdrop-blur sticky top-0 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-3 py-3 border text-center"><input id="checkAll" type="checkbox"></th>
                    <th class="px-3 py-3 border text-right">شناسه</th>
                    <th class="px-3 py-3 border text-right">عنوان</th>
                    <th class="px-3 py-3 border text-right">نام مختصر</th>
                    <th class="px-3 py-3 border text-right">کد درس</th>
                    <th class="px-3 py-3 border text-right">Moodle ID</th>
                    <th class="px-3 py-3 border text-right">وضعیت</th>
                    <th class="px-3 py-3 border text-right">دلیل/خطا</th>
                    <th class="px-3 py-3 border text-center">عملیات</th>
                </tr>
            </thead>
            <tbody id="syncTableBody"><tr><td colspan="9" class="px-3 py-4"><div class="cy-empty-state"><b>در حال بارگذاری…</b><span>لطفاً چند لحظه صبر کنید.</span></div></td></tr></tbody>
        </table>
    </div>
</div>

<script>
const syncState = {
    tab: 'courses',
    rows: { courses: [], teachers: [], students: [] },
    filters: {
        q: '',
        status: 'all',
        errorOnly: false,
    }
};

function showAlert(msg, ok = true) {
    const el = document.getElementById('syncAlert');
    el.classList.remove('hidden', 'bg-emerald-100', 'text-emerald-800', 'border-emerald-200', 'bg-rose-100', 'text-rose-800', 'border-rose-200');
    el.classList.add(ok ? 'bg-emerald-100' : 'bg-rose-100');
    el.classList.add(ok ? 'text-emerald-800' : 'text-rose-800');
    el.classList.add(ok ? 'border-emerald-200' : 'border-rose-200');
    el.classList.add('border');
    el.textContent = msg;
    el.setAttribute('role', ok ? 'status' : 'alert');
    if (el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function statusBadge(status) {
    if (status === 'synced') {
        return '<span class="inline-flex items-center px-2 py-1 rounded-full bg-emerald-100 text-emerald-700 text-xs font-bold"><svg class="cy-i" aria-hidden="true"><use href="#i-check"/></svg> سینک‌شده</span>';
    }
    return '<span class="inline-flex items-center px-2 py-1 rounded-full bg-rose-100 text-rose-700 text-xs font-bold"><svg class="cy-i" aria-hidden="true"><use href="#i-x"/></svg> سینک‌نشده</span>';
}

function currentRows() {
    return syncState.rows[syncState.tab] || [];
}

function filteredRows() {
    const q = (syncState.filters.q || '').trim().toLowerCase();
    return currentRows().filter((row) => {
        const statusOk = syncState.filters.status === 'all' || row.status === syncState.filters.status;
        if (!statusOk) return false;

        const reason = String(row.reason || '').trim();
        if (syncState.filters.errorOnly && !reason) return false;

        if (!q) return true;
        const hay = [
            row.id,
            row.local_course_name,
            row.course_name,
            row.shortname,
            row.idnumber,
            row.mdl_course_id,
            row.mdl_teacher_id,
            row.mdl_student_id,
            row.reason
        ].join(' ').toLowerCase();
        return hay.includes(q);
    });
}

function renderTable() {
    const body = document.getElementById('syncTableBody');
    const rows = filteredRows();
    if (rows.length === 0) {
        const noData = currentRows().length === 0;
        body.innerHTML = `<tr><td colspan="9" class="px-3 py-4"><div class="cy-empty-state"><b>${noData ? 'هنوز موردی برای این بخش ثبت نشده است.' : 'موردی با فیلتر فعلی پیدا نشد.'}</b><span>${noData ? 'پس از ثبت داده‌ها یا بروزرسانی، فهرست اینجا نمایش داده می‌شود.' : 'جستجو یا فیلترها را تغییر دهید.'}</span></div></td></tr>`;
        document.getElementById('syncCount').textContent = `نمایش 0 از ${currentRows().length}`;
        return;
    }
    body.innerHTML = rows.map((row) => {
        const personName = row.teacher_name || row.student_name || '';
        const title = personName ? `${personName} (${row.course_name || ''})` : (row.local_course_name || row.course_name || ('#' + row.id));
        const shortname = row.shortname || '-';
        const idnumber = row.idnumber || '-';
        const mdl = row.mdl_course_id || row.mdl_teacher_id || row.mdl_student_id || '-';
        const reason = row.reason || '-';
        return `
            <tr class="hover:bg-surface/60">
                <td class="px-3 py-3 border text-center"><input class="rowCheck" type="checkbox" value="${row.id}"></td>
                <td class="px-3 py-3 border">${row.id}</td>
                <td class="px-3 py-3 border">${escapeHtml(title)}</td>
                <td class="px-3 py-3 border">${escapeHtml(shortname)}</td>
                <td class="px-3 py-3 border">${escapeHtml(idnumber)}</td>
                <td class="px-3 py-3 border">${escapeHtml(String(mdl))}</td>
                <td class="px-3 py-3 border">${statusBadge(row.status)}</td>
                <td class="px-3 py-3 border text-xs ${row.reason ? 'text-rose-700' : 'text-slate-500'}">${escapeHtml(reason)}</td>
                <td class="px-3 py-3 border text-center">
                    <div class="flex flex-wrap gap-2 justify-center cy-card-actions">
                        <button class="singleSync px-3 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold" data-id="${row.id}">همگام‌سازی</button>
                        <button class="singleDelete px-3 py-1 rounded-lg bg-rose-600 text-white text-xs font-bold" data-id="${row.id}">${syncState.tab === 'courses' ? 'قطع اتصال' : 'حذف'}</button>
                        ${syncState.tab === 'courses' && row.mdl_course_id ? `<button class="remoteDelete px-3 py-1 rounded-lg border border-rose-600 text-rose-700 text-xs font-bold" data-id="${row.id}">حذف از مودل…</button>` : ''}
                    </div>
                </td>
            </tr>
        `;
    }).join('');

    document.getElementById('syncCount').textContent = `نمایش ${rows.length} از ${currentRows().length}`;
}

function escapeHtml(str) {
    return String(str)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function withSpinner(html) {
    return `<span class="inline-flex items-center gap-2"><span class="inline-block w-4 h-4 border-2 border-surface/40 border-t-white rounded-full animate-spin"></span>${html}</span>`;
}

function setBtnLoading(btn, loading, loadingLabel = 'در حال انجام...') {
    if (!btn) return;
    if (loading) {
        if (!btn.dataset.originalHtml) btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.classList.add('opacity-70', 'cursor-not-allowed');
        btn.innerHTML = withSpinner(loadingLabel);
    } else {
        btn.disabled = false;
        btn.classList.remove('opacity-70', 'cursor-not-allowed');
        if (btn.dataset.originalHtml) {
            btn.innerHTML = btn.dataset.originalHtml;
        }
    }
}

async function postForm(url, data) {
    const body = new URLSearchParams();
    if (window.CSRF_FIELD && window.CSRF_TOKEN) {
        body.append(window.CSRF_FIELD, window.CSRF_TOKEN);
    }
    Object.keys(data).forEach((k) => {
        const v = data[k];
        if (Array.isArray(v)) {
            v.forEach((item) => body.append(`${k}[]`, item));
        } else {
            body.append(k, v);
        }
    });

    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            'X-CSRF-Token': (window.CSRF_TOKEN || '')
        },
        body: body.toString()
    });
    return res.json();
}

async function loadData() {
    const url = `<?= $CFG->wwwroot ?>/sync/data`;
    let data;
    try {
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        data = await res.json();
    } catch (err) {
        showAlert('ارتباط با سرور برقرار نشد. دوباره تلاش کنید.', false);
        if (currentRows().length === 0) {
            document.getElementById('syncTableBody').innerHTML = '<tr><td colspan="9" class="px-3 py-4"><div class="cy-empty-state"><b>بارگذاری اطلاعات ناموفق بود.</b><span>با دکمه «بروزرسانی» دوباره تلاش کنید.</span></div></td></tr>';
        }
        return;
    }
    if (!data.success) {
        showAlert(data.msg || 'بارگذاری اطلاعات ناموفق بود', false);
        return;
    }
    syncState.rows = data.rows || { courses: [], teachers: [], students: [] };
    renderTable();
}

function selectedIds() {
    return Array.from(document.querySelectorAll('.rowCheck:checked')).map((el) => Number(el.value)).filter(Boolean);
}

async function runSingle(id) {
    const btn = document.querySelector(`.singleSync[data-id="${id}"]`);
    setBtnLoading(btn, true, 'در حال سینک...');
    try {
        const res = await postForm('<?= $CFG->wwwroot ?>/sync/run', {
            kind: syncState.tab.slice(0, -1),
            id
        });
        showAlert(res.msg || (res.success ? 'سینک انجام شد' : 'سینک ناموفق بود'), !!res.success);
        await loadData();
    } finally {
        setBtnLoading(btn, false);
    }
}

async function runBulk(ids = null, triggerBtn = null) {
    const runIds = Array.isArray(ids) ? ids : selectedIds();
    if (!runIds.length) {
        showAlert('حداقل یک ردیف انتخاب کنید', false);
        return;
    }
    setBtnLoading(triggerBtn, true, 'در حال سینک...');
    try {
        const res = await postForm('<?= $CFG->wwwroot ?>/sync/run_bulk', {
            kind: syncState.tab.slice(0, -1),
            ids: runIds
        });
        showAlert(res.msg || (res.success ? 'سینک گروهی انجام شد' : 'سینک گروهی ناموفق بود'), !!res.success);
        await loadData();
    } finally {
        setBtnLoading(triggerBtn, false);
    }
}

async function retryFailedOnly() {
    const failedRows = filteredRows().filter((row) => row.status === 'unsynced' && String(row.reason || '').trim() !== '');
    const ids = failedRows.map((r) => Number(r.id)).filter(Boolean);
    if (!ids.length) {
        showAlert('مورد خطادار برای Retry پیدا نشد', false);
        return;
    }
    const retryBtn = document.getElementById('retryFailedBtn');
    await runBulk(ids, retryBtn);
}

function updateDeleteButtons() {
    const isCourses = syncState.tab === 'courses';
    document.getElementById('bulkDeleteBtn').textContent = isCourses ? 'قطع اتصال انتخاب‌شده‌ها' : 'حذف انتخاب‌شده‌ها';
    document.getElementById('bulkRemoteDeleteBtn').classList.toggle('hidden', !isCourses);
}

/* مرحلهٔ دوم تأیید: کاربر باید عبارت را تایپ کند. مقدار تایپ‌شده برای بررسی سرور برمی‌گردد. */
function askPhrase(phrase) {
    return new Promise((resolve) => {
        const m = document.createElement('div');
        m.className = 'cy-modal';
        m.setAttribute('role', 'dialog');
        m.setAttribute('aria-modal', 'true');
        m.setAttribute('aria-label', 'تأیید نهایی حذف از مودل');
        m.innerHTML = `<div class="cy-modal-box sm">
            <h3 class="cy-dlg-title">تأیید نهایی (مرحلهٔ ۲ از ۲)</h3>
            <p class="cy-dlg-text">این کار برگشت ندارد. برای ادامه عبارت «${escapeHtml(phrase)}» را تایپ کنید.</p>
            <input type="text" autocomplete="off" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm" aria-label="عبارت تأیید">
            <div class="cy-dlg-actions">
                <button type="button" class="cy-btn cy-btn-ghost" data-no>انصراف</button>
                <button type="button" class="cy-btn cy-grad-danger" data-yes disabled>حذف دائمی</button>
            </div></div>`;
        document.body.appendChild(m);
        const input = m.querySelector('input');
        const yes = m.querySelector('[data-yes]');
        const done = (value) => { m.remove(); resolve(value); };
        input.addEventListener('input', () => { yes.disabled = input.value.trim() !== phrase; });
        m.addEventListener('keydown', (e) => { if (e.key === 'Escape') done(null); });
        m.addEventListener('mousedown', (e) => { if (e.target === m) done(null); });
        m.querySelector('[data-no]').onclick = () => done(null);
        yes.onclick = () => done(input.value.trim());
        input.focus();
    });
}

async function sendDelete(data, triggerBtn) {
    setBtnLoading(triggerBtn, true, 'در حال حذف...');
    try {
        const res = await postForm('<?= $CFG->wwwroot ?>/sync/delete', data);
        await loadData();
        showAlert(res.msg || (res.success ? 'انجام شد' : 'ناموفق بود'), !!res.success);
    } finally {
        setBtnLoading(triggerBtn, false);
    }
}

async function confirmRemoteDelete(ids, triggerBtn) {
    const names = currentRows().filter((r) => ids.includes(Number(r.id)))
        .map((r) => r.local_course_name || r.course_name || ('#' + r.id));
    const shown = names.slice(0, 5).join('، ') + (names.length > 5 ? ' و…' : '');
    const first = await window.classyarConfirm(
        `${ids.length} درس (${shown}) از خود مودل حذف می‌شود، همراه با نمره‌ها، فعالیت‌ها و محتوای آن. ادامه می‌دهید؟`,
        { title: 'حذف از مودل (مرحلهٔ ۱ از ۲)', tone: 'danger', okText: 'ادامه' }
    );
    if (!first) return;
    const phrase = await askPhrase(<?= json_encode(Sync::REMOTE_DELETE_PHRASE, JSON_UNESCAPED_UNICODE) ?>);
    if (phrase === null) return;
    await sendDelete({ kind: 'course', ids, remote: 1, confirm_phrase: phrase }, triggerBtn);
}

document.addEventListener('click', async (e) => {
    if (e.target.closest('.sync-tab')) {
        const btn = e.target.closest('.sync-tab');
        syncState.tab = btn.dataset.tab;
        document.querySelectorAll('.sync-tab').forEach((el) => {
            el.classList.remove('is-active', 'bg-indigo-600', 'text-white');
            el.classList.add('bg-surface', 'text-slate-700', 'border', 'border-slate-200');
        });
        btn.classList.add('is-active', 'bg-indigo-600', 'text-white');
        btn.classList.remove('bg-surface', 'text-slate-700', 'border', 'border-slate-200');
        document.getElementById('checkAll').checked = false;
        updateDeleteButtons();
        renderTable();
    }
    if (e.target.closest('.singleSync')) {
        const id = Number(e.target.closest('.singleSync').dataset.id);
        await runSingle(id);
    }
    if (e.target.closest('.singleDelete')) {
        const btn = e.target.closest('.singleDelete');
        const id = Number(btn.dataset.id);
        const isCourses = syncState.tab === 'courses';
        const ok = await window.classyarConfirm(isCourses
            ? 'اتصال این کلاس با درس مودل قطع شود؟ خود درس در مودل باقی می‌ماند.'
            : 'آیا از حذف این مورد مطمئن هستید؟');
        if (ok) {
            await sendDelete({ kind: syncState.tab.slice(0, -1), id, remote: 0 }, btn);
        }
    }
    if (e.target.closest('.remoteDelete')) {
        const btn = e.target.closest('.remoteDelete');
        await confirmRemoteDelete([Number(btn.dataset.id)], btn);
    }
});

document.getElementById('bulkSyncBtn').addEventListener('click', (e) => runBulk(null, e.currentTarget));
document.getElementById('retryFailedBtn').addEventListener('click', retryFailedOnly);
document.getElementById('bulkDeleteBtn').addEventListener('click', async () => {
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
    const ids = selectedIds();
    if (!ids.length) {
        showAlert('حداقل یک ردیف انتخاب کنید', false);
        return;
    }
    const ok = await window.classyarConfirm(syncState.tab === 'courses'
        ? 'اتصال کلاس‌های انتخاب‌شده با مودل قطع شود؟ خود درس‌ها در مودل باقی می‌مانند.'
        : 'آیا از حذف موارد انتخاب‌شده مطمئن هستید؟');
    if (!ok) return;
    await sendDelete({ kind: syncState.tab.slice(0, -1), ids, remote: 0 }, bulkDeleteBtn);
});
document.getElementById('bulkRemoteDeleteBtn').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    const linked = new Set(currentRows().filter((r) => r.mdl_course_id).map((r) => Number(r.id)));
    const ids = selectedIds().filter((id) => linked.has(id));
    if (!ids.length) {
        showAlert('حداقل یک درسِ متصل به مودل انتخاب کنید', false);
        return;
    }
    await confirmRemoteDelete(ids, btn);
});

document.getElementById('refreshBtn').addEventListener('click', loadData);
document.getElementById('syncSearch').addEventListener('input', (e) => {
    syncState.filters.q = e.target.value || '';
    renderTable();
});
document.getElementById('statusFilter').addEventListener('change', (e) => {
    syncState.filters.status = e.target.value || 'all';
    renderTable();
});
document.getElementById('errorOnlyFilter').addEventListener('change', (e) => {
    syncState.filters.errorOnly = !!e.target.checked;
    renderTable();
});

document.getElementById('checkAll').addEventListener('change', (e) => {
    const checked = e.target.checked;
    document.querySelectorAll('.rowCheck').forEach((c) => c.checked = checked);
});

loadData();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>

