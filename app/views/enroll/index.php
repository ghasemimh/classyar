<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../../services/jalali/CalendarUtils.php';
use Morilog\Jalali\CalendarUtils;

function ts_to_jalali($ts, $withTime = false) {
    if (!$ts) return '';
    $ts = intval($ts);
    if ($ts <= 0) return '';
    $gy = intval(date('Y', $ts));
    $gm = intval(date('n', $ts));
    $gd = intval(date('j', $ts));
    $j = CalendarUtils::toJalali($gy, $gm, $gd);
    $date = sprintf('%04d/%02d/%02d', $j[0], $j[1], $j[2]);
    if ($withTime) {
        $time = date('H:i:s', $ts);
        return $date . ' ' . $time;
    }
    return $date;
}

$timesMap = [];
foreach ($times as $t) {
    $timesMap[(string)$t['id']] = $t['label'] ?? ('زنگ ' . $t['id']);
}

$currentTimeLabel = $timesMap[(string)$time] ?? ('زنگ ' . htmlspecialchars((string)$time));
$adminMode = !empty($adminMode);
$basePath = $adminMode ? ($CFG->wwwroot . '/enroll/admin/student/' . (int)$student['id']) : ($CFG->wwwroot . '/enroll');
$timePath = function ($t) use ($basePath) {
    return $basePath . '/' . urlencode((string)$t);
};

$studentDisplay = (string)($studentDisplayName ?? ('دانش‌آموز #' . (int)($student['id'] ?? 0)));
$openTimeLabel = ts_to_jalali($openTime ?? 0, true) ?: '-';
$closeTimeLabel = ts_to_jalali($closeTime ?? 0, true) ?: '-';
$serverNow = time();
$initialPayload = [
    'student_id' => (int)($student['id'] ?? 0),
    'student_name' => $studentDisplay,
    'term' => [
        'id' => (int)($term['id'] ?? 0),
        'name' => (string)($term['name'] ?? ''),
        'active' => (bool)$isEditable,
    ],
    'time' => (string)$time,
    'times' => $times,
    'times_map' => $timesMap,
    'is_editable' => (bool)$isEditable,
    'force_editable' => (bool)($forceEditable ?? false),
    'admin_mode' => (bool)$adminMode,
    'classes' => $classes,
    'program' => $program,
    'messages' => $enrollMessages,
    'teacher_names' => $teacherNames,
    'required_category_names' => $requiredCategoryNames,
    'open_time' => (int)($openTime ?? 0),
    'close_time' => (int)($closeTime ?? 0),
    'now' => (int)$serverNow,
];
?>

<div class="max-w-7xl mx-auto px-4 py-8 cy-mgmt" id="enrollRoot"
     data-base-path="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>"
     data-admin-mode="<?= $adminMode ? '1' : '0' ?>"
     data-open-time="<?= (int)($openTime ?? 0) ?>"
     data-close-time="<?= (int)($closeTime ?? 0) ?>"
     data-open-label="<?= htmlspecialchars($openTimeLabel, ENT_QUOTES, 'UTF-8') ?>"
     data-close-label="<?= htmlspecialchars($closeTimeLabel, ENT_QUOTES, 'UTF-8') ?>"
     data-now="<?= (int)$serverNow ?>">
    <div class="mb-4 rounded-2xl glass-card p-4 cy-sect">
        <div class="flex flex-wrap items-center gap-2 text-sm cy-enroll-meta">
            <?php if (!$adminMode): ?><a href="<?= htmlspecialchars($CFG->wwwroot . '/?home=1', ENT_QUOTES, 'UTF-8') ?>" class="cy-btn cy-btn-ghost cy-btn-sm">بازگشت به منظومهٔ من</a><?php endif; ?>
            <?php if ($adminMode): ?>
                <a href="<?= htmlspecialchars($backUrl ?? ($CFG->wwwroot . '/enroll/admin')) ?>" class="px-3 py-1 rounded-lg bg-slate-700 text-white hover:bg-slate-800">بازگشت</a>
                <span class="mx-2 text-slate-400">|</span>
                <span class="font-bold">دانش‌آموز:</span>
                <span id="enrollStudentName"><?= htmlspecialchars($studentDisplay, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="mx-2 text-slate-400">|</span>
            <?php endif; ?>
            <span class="font-bold">ترم:</span>
            <span><?= htmlspecialchars((string)($term['name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="mx-2 text-slate-400">|</span>
            <span class="font-bold">وضعیت ثبت‌نام:</span>
            <span id="enrollEditableBadge" class="px-2 py-1 rounded-full <?= $isEditable ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                <?= $isEditable ? 'باز' : 'بسته' ?>
            </span>
        </div>
        <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-600" id="enrollTimeInfo">
            <div>زمان باز شدن: <span id="enrollOpenTimeLabel" class="font-semibold"><?= htmlspecialchars($openTimeLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div>زمان بسته شدن: <span id="enrollCloseTimeLabel" class="font-semibold"><?= htmlspecialchars($closeTimeLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div id="enrollCountdown" class="font-bold text-slate-700"></div>
        </div>
    </div>

    <div id="enrollActionMessage" class="mb-4 p-3 rounded-2xl border hidden" role="status" aria-live="polite"></div>
    <?php if (!empty($message)): ?>
        <script>window.__ENROLL_SERVER_MESSAGE = <?= json_encode((string)$message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
    <?php endif; ?>

    <div class="mb-6 p-4 rounded-3xl glass-card cy-sect">
        <div class="flex flex-wrap gap-2" id="enrollTimesNav">
            <?php foreach ($times as $t): ?>
                <a class="js-time-link px-4 py-2 rounded-xl border <?= ((string)$time === (string)$t['id']) ? 'is-active bg-teal-600 text-white border-teal-600' : 'bg-surface/70 text-slate-700 border-slate-200 hover:border-teal-300' ?>"
                   data-time="<?= htmlspecialchars((string)$t['id'], ENT_QUOTES, 'UTF-8') ?>"
                   href="<?= htmlspecialchars($timePath($t['id']), ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars((string)($t['label'] ?? ('زنگ ' . $t['id'])), ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <section class="rounded-3xl glass-card overflow-hidden">
            <div class="px-4 py-3 bg-sky-50 border-b border-sky-100 font-bold">کلاس‌های قابل انتخاب - <span id="enrollCurrentTimeLabel"><?= htmlspecialchars((string)$currentTimeLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="overflow-x-auto cy-rtable cy-rt-inset cy-rt-enclasses">
                <table class="w-full min-w-[900px] text-sm">
                    <thead class="bg-surface/80 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 border">دسته</th>
                            <th class="px-3 py-2 border">دوره</th>
                            <th class="px-3 py-2 border">معلم</th>
                            <th class="px-3 py-2 border">زمان</th>
                            <th class="px-3 py-2 border">پیش‌نیاز</th>
                            <th class="px-3 py-2 border">هزینه</th>
                            <th class="px-3 py-2 border">ظرفیت</th>
                            <th class="px-3 py-2 border">عملیات</th>
                        </tr>
                    </thead>
                    <tbody id="enrollClassesBody">
                        <?php foreach ($classes as $cls): ?>
                            <?php
                                $teacherName = $teacherNames[(int)($cls['teacher_mdl_id'] ?? 0)] ?? 'نامشخص';
                                $timeLabels = [];
                                foreach (explode(',', (string)$cls['time']) as $tt) {
                                    $tt = trim($tt);
                                    if ($tt === '') continue;
                                    $timeLabels[] = $timesMap[$tt] ?? ('زنگ ' . $tt);
                                }
                            ?>
                            <tr class="hover:bg-surface/60">
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($cls['category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border font-semibold"><?= htmlspecialchars((string)($cls['course_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)$teacherName, ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)implode(' ، ', $timeLabels), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border text-slate-500"><?= htmlspecialchars((string)($cls['prerequisite_text'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($cls['price'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($cls['seat_left'] ?? 0), ENT_QUOTES, 'UTF-8') ?><?php if (!empty($cls['restriction_note'])): ?><div class="text-xs text-amber-600"><?= htmlspecialchars((string)$cls['restriction_note'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?></td>
                                <td class="px-3 py-2 border">
                                    <?php
                                        $addEnabledClass = 'bg-teal-600 text-white hover:bg-teal-700';
                                        $addDisabledClass = 'bg-slate-200 text-slate-500 cursor-not-allowed opacity-60';
                                        $addBtnClass = $isEditable ? $addEnabledClass : $addDisabledClass;
                                    ?>
                                    <button class="js-enroll-btn px-3 py-1 rounded-lg <?= $addBtnClass ?>"
                                            type="button"
                                            data-action="add"
                                            data-class-id="<?= (int)$cls['id'] ?>"
                                            data-enabled-class="<?= htmlspecialchars($addEnabledClass, ENT_QUOTES, 'UTF-8') ?>"
                                            data-disabled-class="<?= htmlspecialchars($addDisabledClass, ENT_QUOTES, 'UTF-8') ?>"
                                            <?= $isEditable ? '' : 'disabled' ?>>
                                        افزودن
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($classes)): ?>
                            <tr><td colspan="8" class="px-3 py-4"><div class="cy-empty-state"><b>برای این زنگ کلاس فعالی وجود ندارد.</b><span>زنگ دیگری را از نوار بالای صفحه انتخاب کنید.</span></div></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-3xl glass-card overflow-hidden">
            <div class="px-4 py-3 bg-emerald-50 border-b border-emerald-100 font-bold">برنامه من</div>
            <div class="overflow-x-auto cy-rtable cy-rt-inset cy-rt-enprogram">
                <table class="w-full min-w-[850px] text-sm">
                    <thead class="bg-surface/80 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 border">زمان</th>
                            <th class="px-3 py-2 border">دسته</th>
                            <th class="px-3 py-2 border">دوره</th>
                            <th class="px-3 py-2 border">معلم</th>
                            <th class="px-3 py-2 border">مکان</th>
                            <th class="px-3 py-2 border">هزینه</th>
                            <th class="px-3 py-2 border">عملیات</th>
                        </tr>
                    </thead>
                    <tbody id="enrollProgramBody">
                        <?php foreach ($program as $row): ?>
                            <?php
                                $teacherName = $teacherNames[(int)($row['teacher_mdl_id'] ?? 0)] ?? 'نامشخص';
                                $timeLabels = [];
                                foreach (explode(',', (string)$row['time']) as $tt) {
                                    $tt = trim($tt);
                                    if ($tt === '') continue;
                                    $timeLabels[] = $timesMap[$tt] ?? ('زنگ ' . $tt);
                                }
                            ?>
                            <tr class="hover:bg-surface/60">
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)implode(' ، ', $timeLabels), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($row['category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border font-semibold"><?= htmlspecialchars((string)($row['course_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)$teacherName, ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($row['room_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border"><?= htmlspecialchars((string)($row['price'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="px-3 py-2 border">
                                    <?php
                                        $removeEnabledClass = 'bg-rose-600 text-white hover:bg-rose-700';
                                        $removeDisabledClass = 'bg-slate-200 text-slate-500 cursor-not-allowed opacity-60';
                                        $removeBtnClass = $isEditable ? $removeEnabledClass : $removeDisabledClass;
                                    ?>
                                    <button class="js-enroll-btn px-3 py-1 rounded-lg <?= $removeBtnClass ?>"
                                            type="button"
                                            data-action="remove"
                                            data-class-id="<?= (int)$row['class_id'] ?>"
                                            data-enabled-class="<?= htmlspecialchars($removeEnabledClass, ENT_QUOTES, 'UTF-8') ?>"
                                            data-disabled-class="<?= htmlspecialchars($removeDisabledClass, ENT_QUOTES, 'UTF-8') ?>"
                                            <?= $isEditable ? '' : 'disabled' ?>>
                                        حذف
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($program)): ?>
                            <tr><td colspan="7" class="px-3 py-4"><div class="cy-empty-state"><b>هنوز کلاسی انتخاب نشده است.</b><span>کلاس‌های انتخابی شما در این بخش نمایش داده می‌شود.</span></div></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t bg-surface/60 space-y-2 text-sm" id="enrollSummary">
                <?php if (!empty($requiredCategoryNames)): ?>
                    <div class="font-semibold">دسته‌های اجباری: <?= htmlspecialchars((string)implode('، ', $requiredCategoryNames), ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php if (!empty($enrollMessages['needs_language'])): ?>
                    <div class="cy-note cy-note-bad">هنوز کلاس زبانِ هم‌سطح انتخاب نشده است.</div>
                <?php endif; ?>

                <?php if (!empty($enrollMessages['needs_sport'])): ?>
                    <div class="cy-note cy-note-bad">هنوز کلاس ورزشی انتخاب نشده است.</div>
                <?php endif; ?>

                <?php if (!empty($enrollMessages['missing_categories'])): ?>
                    <div class="cy-note cy-note-bad">دسته‌های اجباریِ تکمیل‌نشده: <?= htmlspecialchars((string)implode('، ', $enrollMessages['missing_categories']), ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php
                    $freeTimeLabels = $enrollMessages['free_time_labels'] ?? [];
                    if (empty($freeTimeLabels) && !empty($enrollMessages['free_times'])) {
                        $freeTimeLabels = $enrollMessages['free_times'];
                    }
                ?>
                <?php if (!empty($freeTimeLabels)): ?>
                    <div class="cy-note cy-note-warn">زنگ‌های خالی: <?= htmlspecialchars((string)implode('، ', $freeTimeLabels), ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php if (!empty($enrollMessages['finished'])): ?>
                    <div class="cy-note cy-note-ok">برنامه کامل است.</div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<script>
(function() {
    const root = document.getElementById('enrollRoot');
    if (!root) return;

    const basePath = root.getAttribute('data-base-path') || '';
    const csrfField = window.CSRF_FIELD || '_csrf';
    const csrfToken = window.CSRF_TOKEN || '';
    const requiredCategoryNames = <?= json_encode(array_values($requiredCategoryNames ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    let payload = <?= json_encode($initialPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    let forceEditable = !!(payload && payload.force_editable);
    let openTime = Number(root.dataset.openTime || 0);
    let closeTime = Number(root.dataset.closeTime || 0);
    let openLabel = String(root.dataset.openLabel || '');
    let closeLabel = String(root.dataset.closeLabel || '');
    let serverOffset = 0;
    let serverNowBase = 0;
    let clientStart = 0;
    let countdownTimer = null;
    let editableTimer = null;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function toArray(value) {
        return Array.isArray(value) ? value : [];
    }

    function splitTimes(value) {
        if (Array.isArray(value)) {
            return value.map(v => String(v).trim()).filter(Boolean);
        }
        return String(value || '').split(',').map(v => v.trim()).filter(Boolean);
    }

    function timeLabel(id, map) {
        const key = String(id);
        return (map && map[key]) ? map[key] : ('زنگ ' + key);
    }

    function showMessage(text, ok = true) {
        const box = document.getElementById('enrollActionMessage');
        if (!box) return;
        const clean = String(text || '').trim();
        if (!clean) {
            box.classList.add('hidden');
            return;
        }
        box.textContent = clean;
        box.className = 'mb-4 p-3 rounded-2xl border ' + (ok ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-rose-100 text-rose-800 border-rose-200');
        box.classList.remove('hidden');
        if (box.scrollIntoView) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function setServerNow(serverNow) {
        const nowTs = Number(serverNow || 0);
        if (nowTs > 0) {
            const clientNow = Math.floor(Date.now() / 1000);
            const diff = nowTs - clientNow;
            // If server clock seems off, trust client time for countdown.
            serverOffset = Math.abs(diff) > 900 ? 0 : diff;
            serverNowBase = nowTs;
            clientStart = clientNow;
        }
    }

    function formatDuration(seconds) {
        let sec = Math.max(0, Math.floor(seconds));
        const days = Math.floor(sec / 86400); sec -= days * 86400;
        const hours = Math.floor(sec / 3600); sec -= hours * 3600;
        const minutes = Math.floor(sec / 60); sec -= minutes * 60;
        const parts = [];
        if (days > 0) parts.push(`${days} روز`);
        if (hours > 0 || parts.length) parts.push(`${hours} ساعت`);
        if (minutes > 0 || parts.length) parts.push(`${minutes} دقیقه`);
        parts.push(`${sec} ثانیه`);
        return parts.join(' ');
    }

    function updateCountdown() {
        const label = document.getElementById('enrollCountdown');
        if (!label) return;
        let now = Math.floor(Date.now() / 1000) + serverOffset;
        if (serverNowBase > 0 && clientStart > 0) {
            now = serverNowBase + (Math.floor(Date.now() / 1000) - clientStart);
        }

        if (!openTime && !closeTime) {
            label.textContent = 'زمان ثبت‌نام مشخص نیست.';
            return;
        }

        if (openTime && now < openTime) {
            label.textContent = `تا شروع ثبت‌نام: ${formatDuration(openTime - now)}`;
            return;
        }

        if (closeTime && now <= closeTime) {
            label.textContent = `تا پایان ثبت‌نام: ${formatDuration(closeTime - now)}`;
            return;
        }

        if (closeTime && now > closeTime) {
            label.textContent = `از پایان ثبت‌نام: ${formatDuration(now - closeTime)} گذشته`;
            return;
        }

        label.textContent = 'زمان ثبت‌نام مشخص نیست.';
    }

    function setButtonsEnabled(enabled) {
        document.querySelectorAll('.js-enroll-btn').forEach((btn) => {
            const enabledClass = String(btn.dataset.enabledClass || '').trim();
            const disabledClass = String(btn.dataset.disabledClass || '').trim();
            const enabledParts = enabledClass ? enabledClass.split(/\s+/) : [];
            const disabledParts = disabledClass ? disabledClass.split(/\s+/) : [];
            btn.classList.remove(...enabledParts, ...disabledParts);
            if (enabled) {
                btn.disabled = false;
                btn.classList.add(...enabledParts);
            } else {
                btn.disabled = true;
                btn.classList.add(...disabledParts);
            }
        });
    }

    function updateEditableState() {
        if (forceEditable) {
            const badge = document.getElementById('enrollEditableBadge');
            if (badge) {
                badge.textContent = 'باز';
                badge.className = 'px-2 py-1 rounded-full bg-emerald-100 text-emerald-700';
            }
            setButtonsEnabled(true);
            return;
        }
        if (!openTime || !closeTime) return;
        let now = Math.floor(Date.now() / 1000) + serverOffset;
        if (serverNowBase > 0 && clientStart > 0) {
            now = serverNowBase + (Math.floor(Date.now() / 1000) - clientStart);
        }
        const editable = (now >= openTime && now <= closeTime);
        const badge = document.getElementById('enrollEditableBadge');
        if (badge) {
            badge.textContent = editable ? 'باز' : 'بسته';
            badge.className = 'px-2 py-1 rounded-full ' + (editable ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700');
        }
        setButtonsEnabled(editable);
    }

    function renderTimeInfo(data) {
        if (data) {
            if (typeof data.open_time !== 'undefined') {
                openTime = Number(data.open_time || 0);
                root.dataset.openTime = String(openTime || 0);
            }
            if (typeof data.close_time !== 'undefined') {
                closeTime = Number(data.close_time || 0);
                root.dataset.closeTime = String(closeTime || 0);
            }
            if (data.now) {
                setServerNow(data.now);
            } else if (!serverOffset) {
                setServerNow(root.dataset.now || 0);
            }
        }

        const openEl = document.getElementById('enrollOpenTimeLabel');
        const closeEl = document.getElementById('enrollCloseTimeLabel');
        if (openEl) openEl.textContent = openLabel || (openTime ? String(openTime) : '-');
        if (closeEl) closeEl.textContent = closeLabel || (closeTime ? String(closeTime) : '-');

        updateCountdown();
        if (!countdownTimer) {
            countdownTimer = setInterval(updateCountdown, 1000);
        }
        updateEditableState();
        if (!editableTimer) {
            editableTimer = setInterval(updateEditableState, 2000);
        }
    }

    function renderTimes(data) {
        const currentTime = String(data.time || '');
        const nav = document.getElementById('enrollTimesNav');
        if (!nav) return;
        nav.querySelectorAll('.js-time-link').forEach((a) => {
            const t = String(a.getAttribute('data-time') || '');
            if (t === currentTime) {
                a.className = 'js-time-link is-active px-4 py-2 rounded-xl border bg-teal-600 text-white border-teal-600';
            } else {
                a.className = 'js-time-link px-4 py-2 rounded-xl border bg-surface/70 text-slate-700 border-slate-200 hover:border-teal-300';
            }
        });
    }

    function renderEditableBadge(data) {
        const badge = document.getElementById('enrollEditableBadge');
        if (!badge) return;
        const editable = !!data.is_editable || !!data.force_editable;
        badge.textContent = editable ? 'باز' : 'بسته';
        badge.className = 'px-2 py-1 rounded-full ' + (editable ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700');
    }

    function renderCurrentTimeLabel(data) {
        const target = document.getElementById('enrollCurrentTimeLabel');
        if (!target) return;
        target.textContent = timeLabel(data.time, data.times_map || {});
    }

    function renderClasses(data) {
        const tbody = document.getElementById('enrollClassesBody');
        if (!tbody) return;

        const rows = toArray(data.classes);
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="px-3 py-4"><div class="cy-empty-state"><b>برای این زنگ کلاس فعالی وجود ندارد.</b><span>زنگ دیگری را از نوار بالای صفحه انتخاب کنید.</span></div></td></tr>';
            return;
        }

        const editable = !!data.is_editable || !!data.force_editable;
        const teacherNames = data.teacher_names || {};
        const timesMap = data.times_map || {};

        tbody.innerHTML = rows.map((cls) => {
            const teacherName = teacherNames[Number(cls.teacher_mdl_id || 0)] || 'نامشخص';
            const labels = splitTimes(cls.time).map((id) => timeLabel(id, timesMap));
            const addEnabledClass = 'bg-teal-600 text-white hover:bg-teal-700';
            const addDisabledClass = 'bg-slate-200 text-slate-500 cursor-not-allowed opacity-60';
            const addClass = editable ? addEnabledClass : addDisabledClass;
            const addDisabled = editable ? '' : 'disabled';
            const actionHtml = `<button class="js-enroll-btn px-3 py-1 rounded-lg ${addClass}"
                type="button"
                data-action="add"
                data-class-id="${Number(cls.id || 0)}"
                data-enabled-class="${addEnabledClass}"
                data-disabled-class="${addDisabledClass}"
                ${addDisabled}>افزودن</button>`;

            // پیش‌نیاز اجباری: درخواست مجوز به‌جای دکمهٔ افزودن
            const state = cls.prereq_state || '';
            let cellHtml = actionHtml;
            if (state === 'approved') {
                cellHtml = actionHtml + '<div class="text-xs text-emerald-700">مجوز پیش‌نیاز دارید</div>';
            } else if (state === 'pending') {
                cellHtml = '<span class="text-xs text-amber-700">در انتظار تأیید مدیر</span>';
            } else if (state) {
                const rejected = state === 'rejected' ? '<div class="text-xs text-rose-700">درخواست قبلی رد شد</div>' : '';
                cellHtml = rejected + (cls.prereq_can_request
                    ? `<button class="js-prereq-btn px-3 py-1 rounded-lg ${addClass}" type="button" data-class-id="${Number(cls.id || 0)}" ${addDisabled}>درخواست مجوز</button>`
                    : '<span class="text-xs text-rose-700">پیش‌نیاز را ندارید</span>');
            }

            return `<tr class="hover:bg-surface/60">
                <td class="px-3 py-2 border">${escapeHtml(cls.category_name || '-')}</td>
                <td class="px-3 py-2 border font-semibold">${escapeHtml(cls.course_name || '-')}</td>
                <td class="px-3 py-2 border">${escapeHtml(teacherName)}</td>
                <td class="px-3 py-2 border">${escapeHtml(labels.join(' ، '))}</td>
                <td class="px-3 py-2 border text-slate-500">${escapeHtml(cls.prerequisite_text || '-')}</td>
                <td class="px-3 py-2 border">${escapeHtml(cls.price ?? 0)}</td>
                <td class="px-3 py-2 border">${escapeHtml(cls.seat_left ?? 0)}${cls.restriction_note ? `<div class="text-xs text-amber-600">${escapeHtml(cls.restriction_note)}</div>` : ''}</td>
                <td class="px-3 py-2 border">${cellHtml}</td>
            </tr>`;
        }).join('');
    }

    function renderProgram(data) {
        const tbody = document.getElementById('enrollProgramBody');
        if (!tbody) return;

        const rows = toArray(data.program);
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="px-3 py-4"><div class="cy-empty-state"><b>هنوز کلاسی انتخاب نشده است.</b><span>کلاس‌های انتخابی شما در این بخش نمایش داده می‌شود.</span></div></td></tr>';
            return;
        }

        const editable = !!data.is_editable || !!data.force_editable;
        const teacherNames = data.teacher_names || {};
        const timesMap = data.times_map || {};

        tbody.innerHTML = rows.map((row) => {
            const teacherName = teacherNames[Number(row.teacher_mdl_id || 0)] || 'نامشخص';
            const labels = splitTimes(row.time).map((id) => timeLabel(id, timesMap));
            const removeEnabledClass = 'bg-rose-600 text-white hover:bg-rose-700';
            const removeDisabledClass = 'bg-slate-200 text-slate-500 cursor-not-allowed opacity-60';
            const removeClass = editable ? removeEnabledClass : removeDisabledClass;
            const removeDisabled = editable ? '' : 'disabled';
            const actionHtml = `<button class="js-enroll-btn px-3 py-1 rounded-lg ${removeClass}"
                type="button"
                data-action="remove"
                data-class-id="${Number(row.class_id || 0)}"
                data-enabled-class="${removeEnabledClass}"
                data-disabled-class="${removeDisabledClass}"
                ${removeDisabled}>حذف</button>`;

            return `<tr class="hover:bg-surface/60">
                <td class="px-3 py-2 border">${escapeHtml(labels.join(' ، '))}</td>
                <td class="px-3 py-2 border">${escapeHtml(row.category_name || '-')}</td>
                <td class="px-3 py-2 border font-semibold">${escapeHtml(row.course_name || '-')}</td>
                <td class="px-3 py-2 border">${escapeHtml(teacherName)}</td>
                <td class="px-3 py-2 border">${escapeHtml(row.room_name || '-')}</td>
                <td class="px-3 py-2 border">${escapeHtml(row.price ?? 0)}</td>
                <td class="px-3 py-2 border">${actionHtml}</td>
            </tr>`;
        }).join('');
    }

    function renderSummary(data) {
        const box = document.getElementById('enrollSummary');
        if (!box) return;

        const messages = data.messages || {};
        const parts = [];

        if (requiredCategoryNames.length > 0) {
            parts.push(`<div class="font-semibold">دسته‌های اجباری: ${escapeHtml(requiredCategoryNames.join('، '))}</div>`);
        }
        if (messages.needs_language) {
            parts.push('<div class="cy-note cy-note-bad">هنوز کلاس زبانِ هم‌سطح انتخاب نشده است.</div>');
        }
        if (messages.needs_sport) {
            parts.push('<div class="cy-note cy-note-bad">هنوز کلاس ورزشی انتخاب نشده است.</div>');
        }
        const missing = toArray(messages.missing_categories);
        if (missing.length > 0) {
            parts.push(`<div class="cy-note cy-note-bad">دسته‌های اجباریِ تکمیل‌نشده: ${escapeHtml(missing.join('، '))}</div>`);
        }
        let freeTimes = toArray(messages.free_time_labels);
        if (freeTimes.length === 0) {
            freeTimes = toArray(messages.free_times).map((id) => timeLabel(id, data.times_map || {}));
        }
        if (freeTimes.length > 0) {
            parts.push(`<div class="cy-note cy-note-warn">زنگ‌های خالی: ${escapeHtml(freeTimes.join('، '))}</div>`);
        }
        if (messages.finished) {
            parts.push('<div class="cy-note cy-note-ok">برنامه کامل است.</div>');
        }

        box.innerHTML = parts.length > 0 ? parts.join('') : '<div class="cy-note cy-note-muted">موردی برای نمایش وجود ندارد.</div>';
    }

    function renderAll(data) {
        payload = data;
        forceEditable = !!(data && data.force_editable);
        renderTimes(data);
        renderEditableBadge(data);
        renderCurrentTimeLabel(data);
        renderClasses(data);
        renderProgram(data);
        renderSummary(data);
        renderTimeInfo(data);
    }

    function endpointForTime(time) {
        return `${basePath}/${encodeURIComponent(String(time || payload.time || ''))}`;
    }

    async function fetchPayload(targetTime) {
        const url = `${endpointForTime(targetTime)}?format=json`;
        const res = await fetch(url, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        return res.json();
    }

    async function submitAction(action, classId, overrideCodes = []) {
        const url = `${endpointForTime(payload.time)}?format=json`;
        const body = new URLSearchParams();
        body.set(csrfField, csrfToken);
        body.set(action === 'add' ? 'add_class_id' : 'remove_class_id', String(classId));
        if (overrideCodes.length) body.set('override_codes', overrideCodes.join(','));

        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: body.toString(),
            credentials: 'same-origin'
        });
        return res.json();
    }

    async function withBusy(task) {
        try {
            if (window.ClassyarLoader && typeof window.ClassyarLoader.show === 'function') {
                window.ClassyarLoader.show();
            }
            return await task();
        } finally {
            if (window.ClassyarLoader && typeof window.ClassyarLoader.hide === 'function') {
                window.ClassyarLoader.hide();
            }
        }
    }

    document.getElementById('enrollTimesNav')?.addEventListener('click', async function(ev) {
        const a = ev.target.closest('.js-time-link');
        if (!a) return;
        ev.preventDefault();
        const t = a.getAttribute('data-time') || '';
        if (!t || String(payload.time) === String(t)) return;

        try {
            const out = await withBusy(() => fetchPayload(t));
            if (out && out.data) {
                showMessage(out.msg || '', !!out.success);
                renderAll(out.data);
            }
        } catch (err) {
            showMessage('خطا در به‌روزرسانی اطلاعات ثبت‌نام.', false);
        }
    });

    root.addEventListener('click', async function(ev) {
        const btn = ev.target.closest('.js-enroll-btn');
        if (!btn) return;
        ev.preventDefault();

        const action = (btn.getAttribute('data-action') || '').toLowerCase();
        const classId = Number(btn.getAttribute('data-class-id') || 0);
        if (!['add', 'remove'].includes(action) || classId <= 0) return;

        try {
            let out = await withBusy(() => submitAction(action, classId));
            // فقط پاسخ مسیر admin تأیید می‌خواهد. اگر هشدار تازه‌ای اضافه شده باشد دوباره پرسیده می‌شود.
            while (out && out.needs_confirm) {
                renderAll(out.data);
                const ok = await window.classyarConfirm(
                    `هشدار: ${(out.warnings || []).join(' • ')} با این حال ثبت شود؟`,
                    { title: 'عبور از هشدار', tone: 'danger', okText: 'ثبت شود' }
                );
                if (!ok) return;
                const codes = out.override_codes || [];
                out = await withBusy(() => submitAction(action, classId, codes));
            }
            if (out && out.data) {
                showMessage(out.msg || '', !!out.success);
                renderAll(out.data);
            } else {
                showMessage((out && out.msg) ? out.msg : 'پاسخ نامعتبر از سرور دریافت شد.', false);
            }
        } catch (err) {
            showMessage('خطا در ثبت عملیات. لطفا دوباره تلاش کنید.', false);
        }
    });

    root.addEventListener('click', async function(ev) {
        const btn = ev.target.closest('.js-prereq-btn');
        if (!btn || btn.disabled) return;
        ev.preventDefault();
        btn.disabled = true;
        try {
            const body = new URLSearchParams();
            body.set(csrfField, csrfToken);
            body.set('class_id', btn.getAttribute('data-class-id') || '0');
            const out = await withBusy(async () => (await fetch(`${basePath}/prerequisite/request`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: body,
                credentials: 'same-origin'
            })).json());
            const fresh = await fetchPayload(payload.time);
            if (fresh && fresh.data) renderAll(fresh.data);
            showMessage((out && out.msg) || '', !!(out && out.success));
        } catch (err) {
            btn.disabled = false;
            showMessage('خطا در ثبت درخواست. لطفا دوباره تلاش کنید.', false);
        }
    });

    // اعلان لحظه‌ای ثبت‌نام: برنامه و ظرفیت‌ها بدون رفرش به‌روز می‌شوند.
    document.addEventListener('cy:notification', async function() {
        try {
            const time = payload.time;
            const out = await fetchPayload(time);
            if (out && out.data && String(payload.time) === String(time)) renderAll(out.data);
        } catch (err) { /* اعلان نمایش داده شده؛ رفرش دستی کافی است */ }
    });

    renderAll(payload);
    if (window.__ENROLL_SERVER_MESSAGE) {
        showMessage(window.__ENROLL_SERVER_MESSAGE, true);
    }
})();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
