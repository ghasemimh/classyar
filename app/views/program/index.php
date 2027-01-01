<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';

$timesMap = [];
if (!empty($times) && is_array($times)) {
    foreach ($times as $t) {
        $timesMap[$t['id']] = $t['label'];
    }
}

$coursesMap = [];
if (!empty($courses) && is_array($courses)) {
    foreach ($courses as $course) {
        $coursesMap[$course['id']] = ['name' => $course['name'], 'crsid' => $course['crsid']];
    }
}

$roomsMap = [];
if (!empty($rooms) && is_array($rooms)) {
    foreach ($rooms as $room) {
        $roomsMap[$room['id']] = $room['name'];
    }
}

$termsMap = [];
if (!empty($terms) && is_array($terms)) {
    foreach ($terms as $term) {
        $termsMap[$term['id']] = [
            'name' => $term['name'],
            'start' => $term['start'],
            'end' => $term['end']
        ];
    }
}

$usersMap = [];
if (!empty($users) && is_array($users)) {
    foreach ($users as $user) {
        $usersMap[$user['id']] = ['mdl_id' => $user['mdl_id'], 'role' => $user['role']];
    }
}

$MdlUsersMap = [];
if (!empty($Mdl_users) && is_array($Mdl_users)) {
    foreach ($Mdl_users as $Mdl_user) {
        $MdlUsersMap[$Mdl_user['id']] = ['firstname' => $Mdl_user['firstname'], 'lastname' => $Mdl_user['lastname']];
    }
}

$classesData = [];
if (!empty($classes) && is_array($classes)) {
    foreach ($classes as $c) {
        $classesData[] = [
            'id' => $c['id'],
            'term_id' => $c['term_id'],
            'teacher_id' => $c['teacher_id'],
            'room_id' => $c['room_id'],
            'course_id' => $c['course_id'],
            'course_name' => $coursesMap[$c['course_id']]['name'] ?? '-',
            'room_name' => $roomsMap[$c['room_id']] ?? '-',
            'enrolled_count' => (int)($c['enrolled_count'] ?? 0),
            'seat_total' => (int)($c['seat_total'] ?? 0),
            'times' => $c['time_list'] ?? []
        ];
    }
}

$prereqMap = [];
if (!empty($prereqs) && is_array($prereqs)) {
    foreach ($prereqs as $p) {
        $cid = $p['class_id'];
        if (!isset($prereqMap[$cid])) $prereqMap[$cid] = [];
        $prereqMap[$cid][] = [
            'course_id' => $p['course_id'],
            'alternative_text' => $p['alternative_text']
        ];
    }
}
?>

<div class="max-w-7xl mx-auto px-4 py-10 cy-mgmt">
    <h2 class="text-3xl font-extrabold mb-6 cy-mgmt-title">چیدمان</h2>

    <div class="mb-6 flex items-center justify-end">
        <a
            id="programExportBtn"
            href="<?= htmlspecialchars($CFG->wwwroot . '/program/export', ENT_QUOTES, 'UTF-8') ?>"
            data-no-loader="1"
            class="cy-export-btn inline-flex items-center justify-center px-4 py-2 rounded-xl cy-grad-info text-white text-sm font-semibold hover:opacity-90 transition"
        >
            خروجی CSV
        </a>
    </div>

    <div class="mb-6 p-5 rounded-3xl glass-card cy-toolbar">
        <button type="button" class="cy-filter-toggle" data-cy-collapse aria-expanded="false"><span>فیلتر و جستجو</span><span class="cy-ft-badge" hidden></span></button>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 items-end cy-collapsible">
            <div>
                <label class="block text-base font-semibold text-gray-700 mb-1">ترم</label>
                <select id="termFilter" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
                    <?php foreach ($terms as $term): ?>
                        <option value="<?= htmlspecialchars((string)($term['id'] ?? '')) ?>" <?= (isset($activeTermId) && $activeTermId == $term['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)($term['name'] ?? '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-base font-semibold text-gray-700 mb-1">جستجو</label>
                <input type="text" id="programSearch" placeholder="نام معلم یا نام کلاس..."
                       class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
            </div>
            <div>
                <label class="block text-base font-semibold text-gray-700 mb-1">فیلتر معلم</label>
                <select id="teacherFilter" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
                    <option value="">همه</option>
                    <?php foreach ($teachers as $teacher): ?>
                        <?php
                            $teacherUser = $usersMap[$teacher['user_id']] ?? [];
                            $mdlUser = $MdlUsersMap[$teacherUser['mdl_id'] ?? 0] ?? [];
                            $fullName = trim(($mdlUser['firstname'] ?? '') . ' ' . ($mdlUser['lastname'] ?? ''));
                        ?>
                        <option value="<?= htmlspecialchars((string)($teacher['id'] ?? '')) ?>"><?= htmlspecialchars($fullName ?: 'نامشخص') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-base font-semibold text-gray-700 mb-1">فیلتر مکان</label>
                <select id="roomFilter" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
                    <option value="">همه</option>
                    <?php foreach ($rooms as $room): ?>
                        <option value="<?= htmlspecialchars((string)($room['id'] ?? '')) ?>"><?= htmlspecialchars((string)($room['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-base font-semibold text-gray-700 mb-1">فیلتر دوره</label>
                <select id="courseFilter" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
                    <option value="">همه</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= htmlspecialchars((string)($course['id'] ?? '')) ?>"><?= htmlspecialchars((string)($course['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="text-sm text-gray-500 cy-keep" id="programFilterCount"></div>
        </div>
    </div>

    <div class="mb-6 p-5 rounded-3xl glass-card cy-toolbar">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
            <div>
                <h3 class="text-lg font-bold text-slate-800">گزارش کلاس‌های کم‌جمعیت</h3>
                <?php if (Auth::can('program.manage')): ?><a class="underline text-sm font-semibold" href="<?= htmlspecialchars($CFG->wwwroot . '/program/transfer', ENT_QUOTES, 'UTF-8') ?>">انتقال دانش‌آموزان کلاس کم‌جمعیت (ترم انتخابی)</a><?php endif; ?>
                <p class="text-xs text-slate-500 mt-1">بر اساس فیلترهای همین صفحه محاسبه می‌شود.</p>
            </div>
            <div class="flex items-center gap-2">
                <label for="lowCapacityThreshold" class="text-sm font-semibold text-slate-700">آستانه</label>
                <input
                    id="lowCapacityThreshold"
                    type="number"
                    min="1"
                    step="1"
                    value="<?= (int)($lowCapacityThresholdDefault ?? 5) ?>"
                    class="w-24 rounded-xl border border-slate-200 px-3 py-2 text-sm bg-surface/80"
                >
                <span id="lowCapacityCount" class="px-3 py-2 rounded-xl bg-amber-100 text-amber-700 text-xs font-bold">0 مورد</span>
            </div>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-surface/60 cy-rtable cy-rt-lowcap">
            <table class="min-w-[980px] w-full text-sm">
                <thead class="bg-surface/80 text-slate-600">
                    <tr>
                        <th class="px-3 py-2 border text-right">ترم</th>
                        <th class="px-3 py-2 border text-right">زمان‌ها</th>
                        <th class="px-3 py-2 border text-right">معلم</th>
                        <th class="px-3 py-2 border text-right">کلاس</th>
                        <th class="px-3 py-2 border text-right">ثبت‌نام</th>
                        <th class="px-3 py-2 border text-right">ظرفیت کل</th>
                        <th class="px-3 py-2 border text-right">باقی‌مانده</th>
                        <th class="px-3 py-2 border text-center">اقدام</th>
                    </tr>
                </thead>
                <tbody id="lowCapacityBody">
                    <tr>
                        <td colspan="8" class="px-3 py-4 text-center text-slate-500">در حال محاسبه...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mb-6 p-4 rounded-3xl glass-card cy-toolbar cy-drop-bar">
        <div class="flex flex-wrap gap-2">
            <?php foreach ($times as $t): ?>
                <button type="button"
                        class="time-btn px-4 py-2 rounded-xl cy-grad-info text-white text-sm font-bold hover:opacity-90 transition"
                        data-time="<?= htmlspecialchars((string)($t['id'] ?? '')) ?>">
                    <?= htmlspecialchars((string)($t['label'] ?? '')) ?>
                </button>
            <?php endforeach; ?>
        </div>
        <p class="mt-3 text-xs text-slate-500">برای نمایش کلاس‌های یک زنگ، روی دکمه همان زنگ کلیک کنید.<?php if (Auth::can('program.manage')): ?> برای جابه‌جایی کلاس، دستگیرهٔ کنار ردیف را روی زنگ دیگر بکشید.<?php endif; ?></p>
    </div>

    <?php if (Auth::can('program.manage')): ?>
    <div class="mb-6 p-5 rounded-3xl glass-card cy-toolbar">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div class="md:col-span-2">
                <label class="block text-base font-semibold text-gray-700 mb-1">انتخاب معلم برای افزودن کلاس</label>
                <select id="addTeacherSelect" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-base bg-surface/80">
                    <option value="">ابتدا یک معلم انتخاب کنید...</option>
                </select>
            </div>
            <div class="text-xs text-slate-500" id="addTermHint"></div>
        </div>
    </div>
    <?php endif; ?>

    <div class="overflow-x-auto rounded-3xl glass-card cy-rtable cy-rt-program">
        <table class="min-w-[1200px] w-full border border-surface/60 text-sm sm:text-base" id="programTable">
            <thead class="bg-surface/80 backdrop-blur sticky top-0 text-sm uppercase tracking-wide text-slate-600">
                <tr>
                    <th class="px-5 py-4 border text-right">ترم</th>
                    <th class="px-5 py-4 border text-right">زمان‌ها</th>
                    <th class="px-5 py-4 border text-right">معلم</th>
                    <th class="px-5 py-4 border text-right">کلاس</th>
                    <th class="px-5 py-4 border text-right">مکان</th>
                    <th class="px-5 py-4 border text-right">هزینه</th>
                    <th class="px-5 py-4 border text-right">پیش‌نیازها</th>
                    <th class="px-5 py-4 border text-right">ظرفیت ۷</th>
                    <th class="px-5 py-4 border text-right">ظرفیت ۸</th>
                    <th class="px-5 py-4 border text-right">ظرفیت ۹</th>
                    <th class="px-5 py-4 border text-center">تنظیمات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $class): ?>
                    <?php
                        $teacher = $teachers[array_search($class['teacher_id'], array_column($teachers, 'id'))] ?? null;
                        $teacherUser = $teacher ? ($usersMap[$teacher['user_id']] ?? []) : [];
                        $mdlUser = $teacherUser ? ($MdlUsersMap[$teacherUser['mdl_id']] ?? []) : [];
                        $teacherName = trim(($mdlUser['firstname'] ?? '') . ' ' . ($mdlUser['lastname'] ?? ''));
                        $timeList = $class['time_list'] ?? [];
                        $timeLabels = array_map(function($id) use ($timesMap) {
                            return $timesMap[$id] ?? $id;
                        }, $timeList);
                        $termInfo = $termsMap[$class['term_id']] ?? null;
                        $termActive = false;
                        if ($termInfo && !empty($termInfo['start']) && !empty($termInfo['end'])) {
                            $nowTs = time();
                            $termActive = ($nowTs <= (int)$termInfo['end']); // جاری یا آینده
                        }
                        $prereqList = [];
                        $prereqsForClass = $prereqMap[$class['id']] ?? [];
                        foreach ($prereqsForClass as $p) {
                            if (!empty($p['course_id'])) {
                                $prereqList[] = $coursesMap[$p['course_id']]['name'] ?? 'دوره نامشخص';
                            } elseif (!empty($p['alternative_text'])) {
                                $prereqList[] = $p['alternative_text'];
                            }
                        }
                    ?>
                    <tr class="hover:bg-surface/60 transition program-row"
                        data-id="<?= htmlspecialchars((string)($class['id'] ?? '')) ?>"
                        data-term_id="<?= htmlspecialchars((string)($class['term_id'] ?? '')) ?>"
                        data-term_active="<?= $termActive ? '1' : '0' ?>"
                        data-teacher_id="<?= htmlspecialchars((string)($class['teacher_id'] ?? '')) ?>"
                        data-course_id="<?= htmlspecialchars((string)($class['course_id'] ?? '')) ?>"
                        data-room_id="<?= htmlspecialchars((string)($class['room_id'] ?? '')) ?>"
                        data-price="<?= htmlspecialchars($class['price'] ?? '') ?>"
                        data-seat7="<?= htmlspecialchars($class['seat7'] ?? '') ?>"
                        data-seat8="<?= htmlspecialchars($class['seat8'] ?? '') ?>"
                        data-seat9="<?= htmlspecialchars($class['seat9'] ?? '') ?>"
                        data-times="<?= htmlspecialchars(implode(',', $timeList)) ?>">
                        <td class="px-5 py-4 border"><?php if (Auth::can('program.manage') && $termActive): ?><button type="button" class="cy-drag-handle" aria-label="جابه‌جایی به زنگ دیگر" title="بکشید و روی یک زنگ رها کنید"></button><?php endif; ?><?= htmlspecialchars($termsMap[$class['term_id']]['name'] ?? '-') ?></td>
                        <td class="px-5 py-4 border">
                            <div class="flex flex-wrap gap-1">
                                <?php foreach ($timeLabels as $label): ?>
                                    <span class="px-2 py-1 text-xs rounded-full bg-sky-100 text-sky-700"><?= htmlspecialchars((string)($label ?? '')) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="px-5 py-4 border"><?= htmlspecialchars($teacherName ?: '-') ?></td>
                        <td class="px-5 py-4 border"><?= htmlspecialchars($coursesMap[$class['course_id']]['name'] ?? '-') ?></td>
                        <td class="px-5 py-4 border"><?= htmlspecialchars($roomsMap[$class['room_id']] ?? '-') ?></td>
                        <td class="px-5 py-4 border"><?= htmlspecialchars($class['price'] ?? '-') ?></td>
                        <td class="px-5 py-4 border text-xs text-slate-600">
                            <?= !empty($prereqList) ? htmlspecialchars(implode('، ', $prereqList)) : '-' ?>
                        </td>
                        <td class="px-5 py-4 border text-xs text-slate-600"><?= htmlspecialchars($class['seat7'] ?? '-') ?></td>
                        <td class="px-5 py-4 border text-xs text-slate-600"><?= htmlspecialchars($class['seat8'] ?? '-') ?></td>
                        <td class="px-5 py-4 border text-xs text-slate-600"><?= htmlspecialchars($class['seat9'] ?? '-') ?></td>
                        <td class="px-5 py-4 border text-center">
                            <?php if (Auth::can('program.manage')): ?>
                                <div class="flex flex-wrap gap-2 justify-center cy-card-actions">
                                    <button class="editProgramBtn px-4 py-2 rounded-xl cy-grad-warn text-white text-sm font-bold hover:opacity-90 transition shadow <?= $termActive ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $termActive ? '' : 'disabled' ?>>
                                        ویرایش
                                    </button>
                                    <button class="deleteProgramBtn px-4 py-2 rounded-xl cy-grad-danger text-white text-sm font-bold hover:opacity-90 transition shadow <?= $termActive ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $termActive ? '' : 'disabled' ?>>
                                        حذف
                                    </button>
                                </div>
                            <?php else: ?>
                                <span class="text-xs text-slate-400">فقط مشاهده</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="floatingMsg"
     class="fixed top-4 left-1/2 transform -translate-x-1/2 px-6 py-3 rounded-2xl text-white font-bold shadow-lg hidden z-[9999]">
</div>

<div id="editProgramModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full w-full">
        <div class="rounded-3xl p-6 w-full max-w-lg relative z-10 overflow-y-auto max-h-[95vh] glass-card">
            <button id="closeEditProgramModal"
                    class="absolute top-4 right-4 text-white bg-red-500 hover:bg-red-600 w-7 h-7 text-2xl rounded-full flex items-center justify-center font-bold">&times;</button>
            <h2 class="text-xl font-bold mb-4 text-center">ویرایش کلاس</h2>
            <form id="editProgramForm" class="grid gap-3">
                <input type="hidden" id="editProgramId" name="id">
                <input type="hidden" id="editPrereqs" name="prereqs">
                <select name="term_id" id="editTermId" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <?php foreach ($terms as $term): ?>
                        <?php
                            $nowTs = time();
                            $termActiveOpt = (!empty($term['start']) && !empty($term['end']) && $nowTs <= (int)$term['end']);
                        ?>
                        <option value="<?= htmlspecialchars((string)($term['id'] ?? '')) ?>" <?= $termActiveOpt ? '' : 'disabled' ?>><?= htmlspecialchars((string)($term['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="teacher_id" id="editTeacherId" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <?php foreach ($teachers as $teacher): ?>
                        <?php
                            $teacherUser = $usersMap[$teacher['user_id']] ?? [];
                            $mdlUser = $MdlUsersMap[$teacherUser['mdl_id'] ?? 0] ?? [];
                            $fullName = trim(($mdlUser['firstname'] ?? '') . ' ' . ($mdlUser['lastname'] ?? ''));
                        ?>
                        <option value="<?= htmlspecialchars((string)($teacher['id'] ?? '')) ?>"><?= htmlspecialchars($fullName ?: 'نامشخص') ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="course_id" id="editCourseId" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= htmlspecialchars((string)($course['id'] ?? '')) ?>"><?= htmlspecialchars((string)($course['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="room_id" id="editRoomId" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <?php foreach ($rooms as $room): ?>
                        <option value="<?= htmlspecialchars((string)($room['id'] ?? '')) ?>"><?= htmlspecialchars((string)($room['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="price" id="editPrice" placeholder="هزینه" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                <div class="grid grid-cols-3 gap-2">
                    <input type="number" min="0" step="1" name="seat7" id="editSeat7" placeholder="هفتم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <input type="number" min="0" step="1" name="seat8" id="editSeat8" placeholder="هشتم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <input type="number" min="0" step="1" name="seat9" id="editSeat9" placeholder="نهم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                </div>
                <div>
                    <p class="text-sm font-semibold text-gray-700 mb-2">زمان‌ها</p>
                    <div class="flex flex-wrap gap-3" id="editTimesWrap">
                        <?php foreach ($times as $t): ?>
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="times[]" value="<?= htmlspecialchars((string)($t['id'] ?? '')) ?>" class="edit-time-checkbox w-5 h-5 text-teal-600">
                                <span class="text-sm"><?= htmlspecialchars((string)($t['label'] ?? '')) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2" id="editTimesPreview"></div>
                </div>
                <details class="rounded-2xl border border-slate-200 bg-surface/70 p-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">پیش‌نیازها</summary>
                    <div class="mt-3 grid gap-3">
                        <div class="flex items-center gap-4 text-sm">
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="editPrereqType" value="none" checked class="text-teal-600">
                                بدون پیش‌نیاز
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="editPrereqType" value="course" class="text-teal-600">
                                دوره
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="editPrereqType" value="text" class="text-teal-600">
                                متن
                            </label>
                        </div>
                        <select id="editPrereqCourse" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                            <option value="">انتخاب دوره...</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?= htmlspecialchars((string)($course['id'] ?? '')) ?>"><?= htmlspecialchars((string)($course['name'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="editPrereqText" placeholder="متن پیش‌نیاز (مثلاً داشتن لپتاپ)" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 hidden">
                        <button type="button" id="editPrereqBtn" class="px-3 py-2 rounded-xl cy-grad-muted text-white text-sm">افزودن پیش‌نیاز</button>
                        <div id="editPrereqList" class="flex flex-wrap gap-2"></div>
                    </div>
                </details>
                <button type="submit" class="w-full px-6 py-3 rounded-2xl cy-grad-warn text-white font-bold shadow-md hover:shadow-lg transition">
                    ذخیره تغییرات
                </button>
            </form>
        </div>
    </div>
</div>

<div id="addProgramModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full w-full">
        <div class="rounded-3xl p-6 w-full max-w-lg relative z-10 overflow-y-auto max-h-[95vh] glass-card">
            <button id="closeAddProgramModal"
                    class="absolute top-4 right-4 text-white bg-red-500 hover:bg-red-600 w-7 h-7 text-2xl rounded-full flex items-center justify-center font-bold">&times;</button>
            <h2 class="text-xl font-bold mb-4 text-center">افزودن کلاس</h2>
            <form id="addProgramForm" class="grid gap-3">
                <input type="hidden" id="addTermId" name="term_id">
                <input type="hidden" id="addTeacherId" name="teacher_id">
                <input type="hidden" id="addPrereqs" name="prereqs">
                <div class="text-sm text-slate-600">
                    <span class="font-semibold">ترم:</span> <span id="addTermLabel"></span>
                </div>
                <div class="text-sm text-slate-600">
                    <span class="font-semibold">معلم:</span> <span id="addTeacherLabel"></span>
                </div>
                <select name="course_id" id="addCourseId" required class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80"></select>
                <select name="room_id" id="addRoomId" required class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80"></select>
                <input type="text" name="price" id="addPrice" placeholder="هزینه" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                <div class="grid grid-cols-3 gap-2">
                    <input type="number" min="0" step="1" name="seat7" placeholder="هفتم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <input type="number" min="0" step="1" name="seat8" placeholder="هشتم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                    <input type="number" min="0" step="1" name="seat9" placeholder="نهم" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                </div>
                <div>
                    <p class="text-sm font-semibold text-gray-700 mb-2">زمان‌ها</p>
                    <div class="flex flex-wrap gap-3" id="addTimesWrap">
                        <?php foreach ($times as $t): ?>
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="times[]" value="<?= htmlspecialchars((string)($t['id'] ?? '')) ?>" class="add-time-checkbox w-5 h-5 text-teal-600">
                                <span class="text-sm"><?= htmlspecialchars((string)($t['label'] ?? '')) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2" id="addTimesPreview"></div>
                </div>
                <details class="rounded-2xl border border-slate-200 bg-surface/70 p-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">پیش‌نیازها</summary>
                    <div class="mt-3 grid gap-3">
                        <div class="flex items-center gap-4 text-sm">
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="addPrereqType" value="none" checked class="text-teal-600">
                                بدون پیش‌نیاز
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="addPrereqType" value="course" class="text-teal-600">
                                دوره
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="addPrereqType" value="text" class="text-teal-600">
                                متن
                            </label>
                        </div>
                        <select id="addPrereqCourse" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80">
                            <option value="">انتخاب دوره...</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?= htmlspecialchars((string)($course['id'] ?? '')) ?>"><?= htmlspecialchars((string)($course['name'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="addPrereqText" placeholder="متن پیش‌نیاز (مثلاً داشتن لپتاپ)" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 hidden">
                        <button type="button" id="addPrereqBtn" class="px-3 py-2 rounded-xl cy-grad-muted text-white text-sm">افزودن پیش‌نیاز</button>
                        <div id="addPrereqList" class="flex flex-wrap gap-2"></div>
                    </div>
                </details>
                <button type="submit" id="addProgramSubmit" class="w-full px-6 py-3 rounded-2xl cy-grad-success text-white font-bold shadow-md hover:opacity-90 transition">
                    ثبت کلاس
                </button>
            </form>
        </div>
    </div>
</div>

<script>
const programState = {
    activeTime: null,
    activeTerm: $('#termFilter').val() || ''
};

const termsMap = <?= json_encode($termsMap) ?>;
const coursesMap = <?= json_encode($coursesMap) ?>;
const roomsMap = <?= json_encode($roomsMap) ?>;
const timesMap = <?= json_encode($timesMap) ?>;
let classesData = <?= json_encode($classesData) ?>;
const prereqMap = <?= json_encode($prereqMap) ?>;
const teachersMap = (function(){
    const map = {};
    <?php foreach ($teachers as $teacher): ?>
        map["<?= $teacher['id'] ?>"] = <?= json_encode($teacher['courses'] ?? []) ?>;
    <?php endforeach; ?>
    return map;
})();
const teacherTimesMap = (function(){
    const map = {};
    <?php foreach ($teachers as $teacher): ?>
        map["<?= $teacher['id'] ?>"] = <?= json_encode(array_values(array_map('strval', $teacher['times'] ?? []))) ?>;
    <?php endforeach; ?>
    return map;
})();
const teacherNameMap = (function(){
    const map = {};
    <?php foreach ($teachers as $teacher): ?>
        <?php
            $teacherUser = $usersMap[$teacher['user_id']] ?? [];
            $mdlUser = $MdlUsersMap[$teacherUser['mdl_id'] ?? 0] ?? [];
            $fullName = trim(($mdlUser['firstname'] ?? '') . ' ' . ($mdlUser['lastname'] ?? ''));
        ?>
        map["<?= $teacher['id'] ?>"] = <?= json_encode($fullName ?: 'نامشخص') ?>;
    <?php endforeach; ?>
    return map;
})();

const serverTimeAtLoad = <?= time() ?>;
const clientTimeAtLoad = Math.floor(Date.now() / 1000);
function currentServerTs() {
    return serverTimeAtLoad + (Math.floor(Date.now() / 1000) - clientTimeAtLoad);
}
function escapeHtml(value) {
    return window.ClassyarUI ? window.ClassyarUI.escapeHtml(value) : String(value ?? '').replace(/[&<>"']/g, function(ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
}

function isTermActive(termId) {
    const term = termsMap[termId];
    if (!term) return false;
    const now = currentServerTs();
    const start = parseInt(term.start || 0, 10);
    const end = parseInt(term.end || 0, 10);
    return start && end && now <= end; // ترم جاری یا آینده
}

function getBusyTeachers(termId, timeId) {
    const busy = new Set();
    classesData.forEach(c => {
        if (c.term_id.toString() === termId.toString() && (c.times || []).map(String).includes(timeId.toString())) {
            busy.add(c.teacher_id.toString());
        }
    });
    return busy;
}

function getBusyRooms(termId, timeId) {
    const busy = new Set();
    classesData.forEach(c => {
        if (c.term_id.toString() === termId.toString() && (c.times || []).map(String).includes(timeId.toString())) {
            busy.add(c.room_id.toString());
        }
    });
    return busy;
}

function getRequiredAddTimes() {
    const selected = $('#addTimesWrap input[type="checkbox"]:checked').map(function() {
        return $(this).val().toString();
    }).get();
    const required = selected.length > 0 ? selected : [String(programState.activeTime || '')];
    return Array.from(new Set(required.filter(Boolean)));
}

function teacherIsAvailableForTimes(teacherId, requiredTimes) {
    const available = (teacherTimesMap[teacherId] || []).map(String);
    if (requiredTimes.length === 0) {
        return true;
    }
    return requiredTimes.every(t => available.includes(String(t)));
}

function updateAddTeacherOptions() {
    const termId = programState.activeTerm;
    const timeId = programState.activeTime;
    const select = $('#addTeacherSelect');
    const previousValue = (select.val() || '').toString();
    const requiredTimes = getRequiredAddTimes();
    select.empty();
    select.append('<option value="">ابتدا یک معلم انتخاب کنید...</option>');

    if (!termId || !timeId || !isTermActive(termId)) {
        select.prop('disabled', true);
        return;
    }

    select.prop('disabled', false);
    const busyTeachers = getBusyTeachers(termId, timeId);
    let availableCount = 0;
    Object.keys(teacherNameMap).forEach(id => {
        if (!busyTeachers.has(id.toString()) && teacherIsAvailableForTimes(id, requiredTimes)) {
            select.append(`<option value="${escapeHtml(id)}">${escapeHtml(teacherNameMap[id])}</option>`);
            availableCount += 1;
        }
    });

    if (availableCount === 0) {
        select.html('<option value="">در این زنگ، معلم آزادِ دارای زمان اعلام‌شده وجود ندارد</option>');
        return;
    }
    if (previousValue && select.find(`option[value="${previousValue}"]`).length > 0) {
        select.val(previousValue);
    }
}

function updateAvailableRooms(termId, timeId) {
    const select = $('#addRoomId');
    const busyRooms = getBusyRooms(termId, timeId);
    let options = '';
    Object.keys(roomsMap).forEach(id => {
        if (!busyRooms.has(id.toString())) {
            options += `<option value="${escapeHtml(id)}">${escapeHtml(roomsMap[id])}</option>`;
        }
    });
    if (!options) {
        options = '<option value="">مکان خالی وجود ندارد</option>';
    }
    select.html(options);
}

function showFloatingMsg(text, type='success') {
    let msgDiv = $('#floatingMsg');
    msgDiv.text(text)
          .removeClass('bg-green-600 bg-red-600 bg-blue-600')
          .addClass(type === 'success' ? 'bg-green-600' : (type === 'error' ? 'bg-red-600' : 'bg-blue-600'))
          .fadeIn(200);
    setTimeout(() => { msgDiv.fadeOut(500); }, Math.max(3000, String(text || '').length * 80)); // هشدارهای بلند بیشتر بمانند
}

function applyProgramFilters() {
    const search = ($('#programSearch').val() || '').toLowerCase().trim();
    const termFilter = (programState.activeTerm || '').toString();
    const timeFilter = (programState.activeTime || '').toString();
    const teacherFilter = ($('#teacherFilter').val() || '').toString();
    const roomFilter = ($('#roomFilter').val() || '').toString();
    const courseFilter = ($('#courseFilter').val() || '').toString();
    let visibleCount = 0;

    $('.program-row').each(function() {
        const row = $(this);
        const termId = row.data('term_id').toString();
        const times = (row.data('times') || '').toString().split(',').filter(Boolean);
        const teacherId = row.data('teacher_id').toString();
        const roomId = row.data('room_id').toString();
        const courseId = row.data('course_id').toString();
        const text = row.text().toLowerCase();

        const matchesSearch = !search || text.includes(search);
        const matchesTerm = !termFilter || termId === termFilter;
        const matchesTime = !timeFilter || times.includes(timeFilter);
        const matchesTeacher = !teacherFilter || teacherId === teacherFilter;
        const matchesRoom = !roomFilter || roomId === roomFilter;
        const matchesCourse = !courseFilter || courseId === courseFilter;

        const shouldShow = matchesSearch && matchesTerm && matchesTime && matchesTeacher && matchesRoom && matchesCourse;
        row.toggle(shouldShow);
        if (shouldShow) visibleCount += 1;
    });

    $('#programFilterCount').text(`نمایش ${visibleCount} کلاس`);
    renderLowCapacityReport();
}

function updateProgramExportLink() {
    const params = new URLSearchParams();
    const termId = (programState.activeTerm || '').toString();
    const teacherId = ($('#teacherFilter').val() || '').toString();
    const roomId = ($('#roomFilter').val() || '').toString();
    const courseId = ($('#courseFilter').val() || '').toString();
    const search = ($('#programSearch').val() || '').toString().trim();

    if (termId) params.set('term_id', termId);
    if (teacherId) params.set('teacher_id', teacherId);
    if (roomId) params.set('room_id', roomId);
    if (courseId) params.set('course_id', courseId);
    if (search) params.set('search', search);

    const query = params.toString();
    const href = '<?= $CFG->wwwroot ?>/program/export' + (query ? ('?' + query) : '');
    $('#programExportBtn').attr('href', href);
}

function setDefaultTimeCheckboxes(wrapperSelector) {
    const activeTime = programState.activeTime;
    if (!activeTime) return;
    const wrapper = $(wrapperSelector);
    if (wrapper.find('input[type="checkbox"]:checked').length === 0) {
        wrapper.find(`input[type="checkbox"][value="${activeTime}"]`).prop('checked', true);
    }
}

function updateTimesPreview(wrapperSelector, previewSelector) {
    const selected = [];
    $(wrapperSelector).find('input[type="checkbox"]:checked').each(function() {
        const id = $(this).val();
        selected.push(timesMap[id] || id);
    });
    const html = selected.length
        ? selected.map(t => `<span class="px-2 py-1 text-xs rounded-full bg-sky-100 text-sky-700">${escapeHtml(t)}</span>`).join('')
        : '<span class="text-xs text-slate-400">زمانی انتخاب نشده است.</span>';
    $(previewSelector).html(html);
}

let addPrereqItems = [];
let editPrereqItems = [];

function renderPrereqList(items, containerSelector) {
    const container = $(containerSelector);
    if (!items.length) {
        container.html('<span class="text-xs text-slate-400">پیش‌نیازی ثبت نشده است.</span>');
        return;
    }
    const html = items.map((item, idx) => {
        const label = item.type === 'course'
            ? (coursesMap[item.course_id]?.name || 'دوره نامشخص')
            : item.text;
        return `
            <span class="inline-flex items-center gap-2 bg-slate-100 text-slate-700 px-2 py-1 rounded-full text-xs">
                ${escapeHtml(label)}
                <button type="button" data-idx="${idx}" class="removePrereq text-rose-600">×</button>
            </span>
        `;
    }).join('');
    container.html(html);
}

function syncPrereqHidden(items, hiddenSelector) {
    $(hiddenSelector).val(JSON.stringify(items));
}

function togglePrereqInputs(prefix) {
    const type = $(`input[name="${prefix}PrereqType"]:checked`).val();
    if (type === 'course') {
        $(`#${prefix}PrereqCourse`).removeClass('hidden');
        $(`#${prefix}PrereqText`).addClass('hidden');
        $(`#${prefix}PrereqBtn`).prop('disabled', false).removeClass('opacity-50');
    } else if (type === 'text') {
        $(`#${prefix}PrereqCourse`).addClass('hidden');
        $(`#${prefix}PrereqText`).removeClass('hidden');
        $(`#${prefix}PrereqBtn`).prop('disabled', false).removeClass('opacity-50');
    } else {
        $(`#${prefix}PrereqCourse`).addClass('hidden');
        $(`#${prefix}PrereqText`).addClass('hidden');
        $(`#${prefix}PrereqBtn`).prop('disabled', true).addClass('opacity-50');
        if (prefix === 'add') {
            addPrereqItems = [];
            renderPrereqList(addPrereqItems, '#addPrereqList');
            syncPrereqHidden(addPrereqItems, '#addPrereqs');
        } else {
            editPrereqItems = [];
            renderPrereqList(editPrereqItems, '#editPrereqList');
            syncPrereqHidden(editPrereqItems, '#editPrereqs');
        }
    }
}
function renderTimeBadges(times) {
    const labels = times.map(id => timesMap[id] || id);
    return labels.map(l => `<span class="px-2 py-1 text-xs rounded-full bg-sky-100 text-sky-700">${escapeHtml(l)}</span>`).join('');
}

function renderProgramRow(data) {
    const times = (data.time_list || data.time || '').toString().split(',').filter(Boolean);
    const termName = termsMap[data.term_id]?.name || '-';
    const termActive = isTermActive(data.term_id);
    const teacherName = teacherNameMap[data.teacher_id] || '-';
    const courseName = coursesMap[data.course_id]?.name || '-';
    const roomName = roomsMap[data.room_id] || '-';
    const prereqItems = prereqMap[data.id] || [];
    const prereqLabels = prereqItems.map(p => {
        if (p.course_id) return coursesMap[p.course_id]?.name || 'دوره نامشخص';
        return p.alternative_text || p.text || '';
    }).filter(Boolean);
    return `
        <tr class="hover:bg-surface/60 transition program-row"
            data-id="${data.id}"
            data-term_id="${data.term_id}"
            data-term_active="${termActive ? '1' : '0'}"
            data-teacher_id="${data.teacher_id}"
            data-course_id="${data.course_id}"
            data-room_id="${data.room_id}"
            data-price="${data.price || ''}"
            data-seat7="${data.seat7 || ''}"
            data-seat8="${data.seat8 || ''}"
            data-seat9="${data.seat9 || ''}"
            data-times="${times.join(',')}">
            <td class="px-5 py-4 border">${termActive ? '<button type="button" class="cy-drag-handle" aria-label="جابه‌جایی به زنگ دیگر" title="بکشید و روی یک زنگ رها کنید"></button>' : ''}${escapeHtml(termName)}</td>
            <td class="px-5 py-4 border"><div class="flex flex-wrap gap-1">${renderTimeBadges(times)}</div></td>
            <td class="px-5 py-4 border">${escapeHtml(teacherName)}</td>
            <td class="px-5 py-4 border">${escapeHtml(courseName)}</td>
            <td class="px-5 py-4 border">${escapeHtml(roomName)}</td>
            <td class="px-5 py-4 border">${escapeHtml(data.price || '-')}</td>
            <td class="px-5 py-4 border text-xs text-slate-600">${prereqLabels.length ? escapeHtml(prereqLabels.join('، ')) : '-'}</td>
            <td class="px-5 py-4 border text-xs text-slate-600">${escapeHtml(data.seat7 || '-')}</td>
            <td class="px-5 py-4 border text-xs text-slate-600">${escapeHtml(data.seat8 || '-')}</td>
            <td class="px-5 py-4 border text-xs text-slate-600">${escapeHtml(data.seat9 || '-')}</td>
            <td class="px-5 py-4 border text-center">
                <div class="flex flex-wrap gap-2 justify-center cy-card-actions">
                    <button class="editProgramBtn px-4 py-2 rounded-xl cy-grad-warn text-white text-sm font-bold hover:opacity-90 transition shadow ${termActive ? '' : 'opacity-50 cursor-not-allowed'}" ${termActive ? '' : 'disabled'}>
                        ویرایش
                    </button>
                    <button class="deleteProgramBtn px-4 py-2 rounded-xl cy-grad-danger text-white text-sm font-bold hover:opacity-90 transition shadow ${termActive ? '' : 'opacity-50 cursor-not-allowed'}" ${termActive ? '' : 'disabled'}>
                        حذف
                    </button>
                </div>
            </td>
        </tr>
    `;
}

function refreshCourseOptions(teacherId, selectId) {
    const courses = teachersMap[teacherId] || [];
    const select = $('#' + selectId);
    let options = courses.map(id => {
        const name = coursesMap[id]?.name || 'نامشخص';
        return `<option value="${escapeHtml(id)}">${escapeHtml(name)}</option>`;
    }).join('');
    if (!options) {
        options = '<option value="">دوره‌ای یافت نشد</option>';
    }
    select.html(options);
    const hasValid = courses.length > 0;
    if (selectId === 'addCourseId') {
        $('#addProgramSubmit').prop('disabled', !hasValid).toggleClass('opacity-50', !hasValid);
    }
}

function updatePrereqCourseOptions(prefix, selectedCourseId) {
    const select = $(`#${prefix}PrereqCourse`);
    let options = '<option value="">انتخاب دوره...</option>';
    Object.keys(coursesMap).forEach(id => {
        if (selectedCourseId && id.toString() === selectedCourseId.toString()) return;
        options += `<option value="${escapeHtml(id)}">${escapeHtml(coursesMap[id].name)}</option>`;
    });
    select.html(options);
}

function updateAddTermState() {
    const termId = $('#addTermId').val();
    const active = isTermActive(termId);
    $('#addProgramSubmit').prop('disabled', !active).toggleClass('opacity-50', !active);
    $('#addTermHint').text(active ? '' : 'این ترم پایان یافته است و امکان افزودن کلاس وجود ندارد.');
}

function setActiveTimeButton(timeId) {
    $('.time-btn')
        .removeClass('cy-grad-info-active ring-2 ring-surface/80')
        .addClass('cy-grad-info');
    const btn = $(`.time-btn[data-time="${timeId}"]`);
    btn.removeClass('cy-grad-info')
       .addClass('cy-grad-info-active ring-2 ring-surface/80');
}

/* درگ‌ودراپ: کلاس را روی زنگ دیگر رها کنید؛ فرم ویرایش موجود (همان API و CSRF) پر می‌شود و با «ذخیره» ثبت می‌شود */
$(function() {
    if (!window.cyDrag) return;
    const rowTimes = row => String($(row).attr('data-times') || '').split(',').filter(Boolean);
    window.cyDrag({
        handle: '#programTable .cy-drag-handle',
        item: '.program-row',
        targets: '.time-btn',
        label: row => row.cells[3].textContent.trim() + ' — ' + row.cells[2].textContent.trim(),
        canDrop: (btn, row) => !rowTimes(row).includes(String($(btn).data('time'))),
        onDrop: (btn, row) => {
            const to = String($(btn).data('time'));
            const from = String(programState.activeTime);
            $(row).find('.editProgramBtn').trigger('click');
            const boxes = $('#editTimesWrap input[type="checkbox"]');
            boxes.filter((i, b) => b.value === from).prop('checked', false);
            boxes.filter((i, b) => b.value === to).prop('checked', true);
            boxes.filter((i, b) => b.value === to || b.value === from).trigger('change');
            showFloatingMsg('زنگ جدید انتخاب شد؛ پس از بررسی، «ذخیره» را بزنید.', 'success');
        },
        onClick: row => $(row).find('.editProgramBtn').trigger('click')
    });
});

$(function() {
    const firstTimeBtn = $('.time-btn').first();
    if (firstTimeBtn.length) {
        programState.activeTime = firstTimeBtn.data('time').toString();
        setActiveTimeButton(programState.activeTime);
        setDefaultTimeCheckboxes('#addTimesWrap');
    }

    $('.time-btn').on('click', function() {
        programState.activeTime = $(this).data('time').toString();
        setActiveTimeButton(programState.activeTime);
        $('#addTimesWrap input[type="checkbox"]').prop('checked', false);
        $('#addTimesWrap input[type="checkbox"][value="' + programState.activeTime + '"]').prop('checked', true);
        updateTimesPreview('#addTimesWrap', '#addTimesPreview');
        setDefaultTimeCheckboxes('#editTimesWrap');
        updateAddTeacherOptions();
        applyProgramFilters();
        updateProgramExportLink();
    });

    $('#termFilter').on('change', function() {
        programState.activeTerm = $(this).val();
        $('#addTermId').val(programState.activeTerm);
        updateAddTermState();
        updateAddTeacherOptions();
        applyProgramFilters();
        updateProgramExportLink();
    });

    $('#programSearch').on('input', function() {
        applyProgramFilters();
        updateProgramExportLink();
    });
    $('#teacherFilter, #roomFilter, #courseFilter').on('change', function() {
        applyProgramFilters();
        updateProgramExportLink();
    });
    applyProgramFilters();
    updateProgramExportLink();

    $('#addTermId').val(programState.activeTerm);
    updateAddTermState();
    updateAddTeacherOptions();

    $('#addTeacherSelect').on('change', function() {
        const teacherId = $(this).val();
        if (!teacherId) return;
        if (!programState.activeTerm || !programState.activeTime) return;
        if (!isTermActive(programState.activeTerm)) {
            showFloatingMsg('این ترم پایان یافته است و امکان افزودن کلاس ندارد.', 'error');
            $(this).val('');
            return;
        }

        $('#addTermId').val(programState.activeTerm);
        $('#addTeacherId').val(teacherId);
        $('#addTermLabel').text(termsMap[programState.activeTerm]?.name || '-');
        $('#addTeacherLabel').text(teacherNameMap[teacherId] || '-');
        refreshCourseOptions(teacherId, 'addCourseId');
        updatePrereqCourseOptions('add', $('#addCourseId').val());
        updateAvailableRooms(programState.activeTerm, programState.activeTime);
        $('#addTimesWrap input[type="checkbox"]').prop('checked', false);
        $('#addTimesWrap input[type="checkbox"][value="' + programState.activeTime + '"]').prop('checked', true);
        updateTimesPreview('#addTimesWrap', '#addTimesPreview');
        addPrereqItems = [];
        renderPrereqList(addPrereqItems, '#addPrereqList');
        syncPrereqHidden(addPrereqItems, '#addPrereqs');
        $('input[name="addPrereqType"][value="none"]').prop('checked', true);
        togglePrereqInputs('add');

        $('#addProgramModal').fadeIn(200);
        $(this).val('');
    });

    $('#addTimesWrap').on('change', 'input[type="checkbox"]', function() {
        updateTimesPreview('#addTimesWrap', '#addTimesPreview');
        updateAddTeacherOptions();
    });
    updateTimesPreview('#addTimesWrap', '#addTimesPreview');

    togglePrereqInputs('add');
    $('input[name="addPrereqType"]').on('change', function() {
        togglePrereqInputs('add');
    });
    $('#addPrereqBtn').on('click', function() {
        const type = $('input[name="addPrereqType"]:checked').val();
        if (type === 'course') {
            const courseId = $('#addPrereqCourse').val();
            if (courseId && courseId.toString() === ($('#addCourseId').val() || '').toString()) return;
            if (!courseId) return;
            addPrereqItems.push({type: 'course', course_id: courseId});
        } else {
            const text = $('#addPrereqText').val().trim();
            if (!text) return;
            addPrereqItems.push({type: 'text', text});
        }
        renderPrereqList(addPrereqItems, '#addPrereqList');
        syncPrereqHidden(addPrereqItems, '#addPrereqs');
        $('#addPrereqText').val('');
        $('#addPrereqCourse').val('');
    });
    $('#addPrereqList').on('click', '.removePrereq', function() {
        const idx = parseInt($(this).data('idx'), 10);
        addPrereqItems.splice(idx, 1);
        renderPrereqList(addPrereqItems, '#addPrereqList');
        syncPrereqHidden(addPrereqItems, '#addPrereqs');
    });

    $('#addCourseId').on('change', function() {
        updatePrereqCourseOptions('add', $(this).val());
    });

    $('#addTermId').on('change', function() {
        updateAddTermState();
    });

    $('#addProgramForm').on('submit', function(e) {
        e.preventDefault();
        syncPrereqHidden(addPrereqItems, '#addPrereqs');
        const done = window.ClassyarBusy(this, e.originalEvent && e.originalEvent.submitter);
        $.ajax({
            complete: done,
            url: '<?= $CFG->wwwroot ?>/program/new',
            method: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    showFloatingMsg(res.msg, 'success');
                    const rowHtml = renderProgramRow(res.data);
                    $('#programTable tbody').prepend(rowHtml);
                    classesData.push({
                        id: res.data.id,
                        term_id: res.data.term_id,
                        teacher_id: res.data.teacher_id,
                        room_id: res.data.room_id,
                        course_id: res.data.course_id,
                        course_name: coursesMap[res.data.course_id]?.name || '-',
                        room_name: roomsMap[res.data.room_id] || '-',
                        enrolled_count: 0,
                        seat_total: (parseInt(res.data.seat7 || 0, 10) || 0) + (parseInt(res.data.seat8 || 0, 10) || 0) + (parseInt(res.data.seat9 || 0, 10) || 0),
                        times: res.data.time_list || (res.data.time ? res.data.time.toString().split(',') : [])
                    });
                    prereqMap[res.data.id] = addPrereqItems.slice();
                    updateAddTeacherOptions();
                    applyProgramFilters();
                    $('#addProgramModal').fadeOut(200);
                } else {
                    showFloatingMsg(res.msg, 'error');
                }
            },
            error: function() { showFloatingMsg('خطای ارتباط با سرور', 'error'); }
        });
    });

    $(document).on('click', '.editProgramBtn', function() {
        const row = $(this).closest('.program-row');
        if (!isTermActive(row.data('term_id'))) {
            showFloatingMsg('این ترم پایان یافته است و امکان ویرایش ندارد.', 'error');
            return;
        }
        $('#editProgramId').val(row.data('id'));
        $('#editTermId').val(row.data('term_id'));
        $('#editTeacherId').val(row.data('teacher_id'));
        refreshCourseOptions(row.data('teacher_id'), 'editCourseId');
        $('#editCourseId').val(row.data('course_id'));
        updatePrereqCourseOptions('edit', $('#editCourseId').val());
        $('#editRoomId').val(row.data('room_id'));
        $('#editPrice').val(row.data('price') || '');
        $('#editSeat7').val(row.data('seat7') || '');
        $('#editSeat8').val(row.data('seat8') || '');
        $('#editSeat9').val(row.data('seat9') || '');

        const times = (row.data('times') || '').toString().split(',').filter(Boolean);
        $('#editTimesWrap input[type="checkbox"]').prop('checked', false);
        times.forEach(t => {
            $('#editTimesWrap input[type="checkbox"][value="' + t + '"]').prop('checked', true);
        });
        setDefaultTimeCheckboxes('#editTimesWrap');
        updateTimesPreview('#editTimesWrap', '#editTimesPreview');
        editPrereqItems = (prereqMap[row.data('id')] || []).map(p => {
            if (p.course_id) return {type: 'course', course_id: p.course_id.toString()};
            return {type: 'text', text: p.alternative_text || p.text || ''};
        });
        renderPrereqList(editPrereqItems, '#editPrereqList');
        syncPrereqHidden(editPrereqItems, '#editPrereqs');
        const hasCourse = editPrereqItems.some(p => p.type === 'course');
        const hasText = editPrereqItems.some(p => p.type === 'text');
        if (hasCourse) {
            $('input[name="editPrereqType"][value="course"]').prop('checked', true);
        } else if (hasText) {
            $('input[name="editPrereqType"][value="text"]').prop('checked', true);
        } else {
            $('input[name="editPrereqType"][value="none"]').prop('checked', true);
        }
        togglePrereqInputs('edit');
        $('#editProgramModal').fadeIn(200);
    });

    $('#editTeacherId').on('change', function() {
        refreshCourseOptions($(this).val(), 'editCourseId');
    });
    $('#editTimesWrap').on('change', 'input[type="checkbox"]', function() {
        updateTimesPreview('#editTimesWrap', '#editTimesPreview');
    });

    togglePrereqInputs('edit');
    $('input[name="editPrereqType"]').on('change', function() {
        togglePrereqInputs('edit');
    });
    $('#editPrereqBtn').on('click', function() {
        const type = $('input[name="editPrereqType"]:checked').val();
        if (type === 'course') {
            const courseId = $('#editPrereqCourse').val();
            if (courseId && courseId.toString() === ($('#editCourseId').val() || '').toString()) return;
            if (!courseId) return;
            editPrereqItems.push({type: 'course', course_id: courseId});
        } else {
            const text = $('#editPrereqText').val().trim();
            if (!text) return;
            editPrereqItems.push({type: 'text', text});
        }
        renderPrereqList(editPrereqItems, '#editPrereqList');
        syncPrereqHidden(editPrereqItems, '#editPrereqs');
        $('#editPrereqText').val('');
        $('#editPrereqCourse').val('');
    });
    $('#editPrereqList').on('click', '.removePrereq', function() {
        const idx = parseInt($(this).data('idx'), 10);
        editPrereqItems.splice(idx, 1);
        renderPrereqList(editPrereqItems, '#editPrereqList');
        syncPrereqHidden(editPrereqItems, '#editPrereqs');
    });

    $('#editCourseId').on('change', function() {
        updatePrereqCourseOptions('edit', $(this).val());
    });

    $('#closeEditProgramModal').on('click', function() {
        $('#editProgramModal').fadeOut(200);
    });
    $('#editProgramModal').on('click', function(e) {
        if (e.target === this) $(this).fadeOut(200);
    });

    $('#closeAddProgramModal').on('click', function() {
        $('#addProgramModal').fadeOut(200);
    });
    $('#addProgramModal').on('click', function(e) {
        if (e.target === this) $(this).fadeOut(200);
    });

    $('#editProgramForm').on('submit', function(e) {
        e.preventDefault();
        const id = $('#editProgramId').val();
        syncPrereqHidden(editPrereqItems, '#editPrereqs');
        const formData = $(this).serialize();
        const prereqSnapshot = editPrereqItems.slice();
        const send = function(confirmed) {
        $.ajax({
            url: '<?= $CFG->wwwroot ?>/program/edit/' + id,
            method: 'POST',
            data: confirmed ? formData + '&confirm_capacity=1' : formData,
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    showFloatingMsg(res.msg, 'success');
                    const row = $(`.program-row[data-id="${id}"]`);
                    row.replaceWith(renderProgramRow(res.data));
                    classesData = classesData.map(c => {
                        if (c.id == id) {
                            return {
                                id: res.data.id,
                                term_id: res.data.term_id,
                                teacher_id: res.data.teacher_id,
                                room_id: res.data.room_id,
                                course_id: res.data.course_id,
                                course_name: coursesMap[res.data.course_id]?.name || '-',
                                room_name: roomsMap[res.data.room_id] || '-',
                                enrolled_count: Number(c.enrolled_count || 0),
                                seat_total: (parseInt(res.data.seat7 || 0, 10) || 0) + (parseInt(res.data.seat8 || 0, 10) || 0) + (parseInt(res.data.seat9 || 0, 10) || 0),
                                times: res.data.time_list || (res.data.time ? res.data.time.toString().split(',') : [])
                            };
                        }
                        return c;
                    });
                    prereqMap[id] = prereqSnapshot;
                    updateAddTeacherOptions();
                    applyProgramFilters();
                    $('#editProgramModal').fadeOut(200);
                } else if (res.needs_confirm && !confirmed) {
                    window.classyarConfirm(res.msg, { title: 'ظرفیت کمتر از ثبت‌نام', tone: 'danger', okText: 'ذخیره شود' })
                        .then(function(ok) { if (ok) send(true); });
                } else {
                    showFloatingMsg(res.msg, 'error');
                }
            },
            error: function() { showFloatingMsg('خطای ارتباط با سرور', 'error'); }
        });
        };
        send(false);
    });

    $(document).on('click', '.deleteProgramBtn', function() {
        const row = $(this).closest('.program-row');
        window.classyarConfirm('آیا از حذف این کلاس مطمئن هستید؟').then(function(ok) {
            if (!ok) return;
            if (!isTermActive(row.data('term_id'))) {
                showFloatingMsg('این ترم پایان یافته است و امکان حذف ندارد.', 'error');
                return;
            }
            const id = row.data('id');
            $.ajax({
                url: '<?= $CFG->wwwroot ?>/program/delete/' + id,
                method: 'POST',
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        showFloatingMsg(res.msg, 'success');
                        row.remove();
                        classesData = classesData.filter(c => c.id != id);
                        delete prereqMap[id];
                        updateAddTeacherOptions();
                        applyProgramFilters();
                    } else {
                        showFloatingMsg(res.msg, 'error');
                    }
                },
                error: function() { showFloatingMsg('خطای ارتباط با سرور', 'error'); }
            });
        });
    });
});
function renderLowCapacityReport() {
    const tbody = $('#lowCapacityBody');
    const countEl = $('#lowCapacityCount');
    if (!tbody.length) return;

    const rawThreshold = parseInt($('#lowCapacityThreshold').val(), 10);
    const threshold = (Number.isFinite(rawThreshold) && rawThreshold > 0) ? rawThreshold : 5;

    const search = ($('#programSearch').val() || '').toLowerCase().trim();
    const termFilter = (programState.activeTerm || '').toString();
    const teacherFilter = ($('#teacherFilter').val() || '').toString();
    const roomFilter = ($('#roomFilter').val() || '').toString();
    const courseFilter = ($('#courseFilter').val() || '').toString();

    const lowRows = classesData.filter(c => {
        if (termFilter && String(c.term_id) !== termFilter) return false;
        if (teacherFilter && String(c.teacher_id) !== teacherFilter) return false;
        if (roomFilter && String(c.room_id) !== roomFilter) return false;
        if (courseFilter && String(c.course_id) !== courseFilter) return false;

        const enrolled = Number(c.enrolled_count || 0);
        if (enrolled >= threshold) return false;

        if (search) {
            const hay = [
                termsMap[c.term_id]?.name || '',
                teacherNameMap[c.teacher_id] || '',
                c.course_name || coursesMap[c.course_id]?.name || '',
                c.room_name || roomsMap[c.room_id] || ''
            ].join(' ').toLowerCase();
            if (!hay.includes(search)) return false;
        }
        return true;
    });

    countEl.text(`${lowRows.length} مورد`);
    if (!lowRows.length) {
        tbody.html('<tr><td colspan="8" class="px-3 py-4"><div class="cy-empty-state"><b>کلاس کم‌جمعیتی یافت نشد.</b><span>فیلترها را تغییر دهید.</span></div></td></tr>');
        return;
    }

    tbody.html(lowRows.map(c => {
        const termName = escapeHtml(termsMap[c.term_id]?.name || '-');
        const teacherName = escapeHtml(teacherNameMap[c.teacher_id] || '-');
        const courseName = escapeHtml(c.course_name || coursesMap[c.course_id]?.name || '-');
        const timesHtml = (c.times || []).map(t => `<span class="px-2 py-0.5 text-xs rounded-full bg-sky-100 text-sky-700">${escapeHtml(timesMap[t] || t)}</span>`).join(' ');
        const enrolled = Number(c.enrolled_count || 0);
        const total = Number(c.seat_total || 0);
        const left = Math.max(0, total - enrolled);
        const active = isTermActive(c.term_id);

        return `
            <tr class="hover:bg-surface/60">
                <td class="px-3 py-2 border">${termName}</td>
                <td class="px-3 py-2 border"><div class="flex flex-wrap gap-1">${timesHtml || '-'}</div></td>
                <td class="px-3 py-2 border">${teacherName}</td>
                <td class="px-3 py-2 border font-semibold">${courseName}</td>
                <td class="px-3 py-2 border font-bold text-amber-700">${enrolled}</td>
                <td class="px-3 py-2 border">${total}</td>
                <td class="px-3 py-2 border">${left}</td>
                <td class="px-3 py-2 border text-center">
                    <button type="button" class="lowCapEditBtn px-3 py-1 rounded-lg cy-grad-warn text-white text-xs font-bold ${active ? '' : 'opacity-50 cursor-not-allowed'}" data-id="${Number(c.id)}" ${active ? '' : 'disabled'}>ویرایش</button>
                </td>
            </tr>
        `;
    }).join(''));
}

$(function() {
    $('#lowCapacityThreshold').on('input change', renderLowCapacityReport);
    $(document).on('click', '.lowCapEditBtn', function() {
        const id = $(this).data('id');
        $(`.program-row[data-id="${id}"] .editProgramBtn`).trigger('click');
    });
    renderLowCapacityReport();
});
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
