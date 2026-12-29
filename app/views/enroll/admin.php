<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';

$canEditPrograms = !empty($canEditPrograms);
$needsLanguageRows = is_array($needsLanguageRows ?? null) ? $needsLanguageRows : [];
$needsSportRows = is_array($needsSportRows ?? null) ? $needsSportRows : [];
$needsBothRows = is_array($needsBothRows ?? null) ? $needsBothRows : [];
$stats = is_array($stats ?? null) ? $stats : [];

$fmtTs = function ($ts) {
    $t = (int)$ts;
    if ($t <= 0) {
        return '-';
    }
    return date('Y-m-d H:i', $t);
};
?>

<div class="max-w-7xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <?php if (!empty($msg)): ?>
        <div class="rounded-2xl bg-amber-100 text-amber-800 border border-amber-200 px-4 py-3" role="status">
            <?= htmlspecialchars((string)$msg, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <section class="rounded-3xl glass-card p-5 flex flex-wrap items-center justify-between gap-4 cy-sect">
        <div>
            <h1 class="text-xl font-bold">داشبورد کنترلی ثبت‌نام</h1>
            <div class="text-sm text-slate-600 mt-1">
                ترم: <?= htmlspecialchars((string)($term['name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canEditPrograms): ?>
                <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">حالت ادمین: مشاهده + ویرایش</span>
            <?php else: ?>
                <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">حالت راهنما: فقط مشاهده</span>
            <?php endif; ?>
            <a
                href="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/export', ENT_QUOTES, 'UTF-8') ?>"
                data-no-loader="1"
                class="cy-export-btn inline-flex items-center justify-center px-4 py-2 rounded-xl cy-grad-info text-white text-sm font-semibold hover:opacity-90 transition"
            >
                خروجی CSV
            </a>
        </div>
    </section>

    <?php if (!empty($prereqRequests)): ?>
        <section class="rounded-3xl glass-card p-5 space-y-3" id="prereq-requests">
            <h2 class="text-lg font-bold">درخواست‌های مجوز پیش‌نیاز (<?= count($prereqRequests) ?>)</h2>
            <?php foreach ($prereqRequests as $req): ?>
                <form method="post" action="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/prerequisite/' . (int)$req['id'], ENT_QUOTES, 'UTF-8') ?>" class="flex flex-wrap items-center gap-2 border-t pt-3">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="seen" value="<?= (int)$req['requested_at'] ?>">
                    <div class="flex-1 text-sm">
                        <b><?= htmlspecialchars((string)$req['student_name'], ENT_QUOTES, 'UTF-8') ?></b>
                        — <?= htmlspecialchars((string)$req['course_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$req['term_name'], ENT_QUOTES, 'UTF-8') ?>)
                        <div class="text-slate-500">پیش‌نیاز: <?= htmlspecialchars(implode('، ', $req['missing_labels']), ENT_QUOTES, 'UTF-8') ?></div>
                        <?php if (trim((string)$req['note']) !== ''): ?><div><?= htmlspecialchars((string)$req['note'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                    </div>
                    <input type="text" name="decision_note" maxlength="500" placeholder="توضیح (اختیاری)" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm">
                    <button type="submit" name="decision" value="approve" class="px-4 py-2 rounded-xl cy-grad-success text-white text-sm font-semibold">تأیید</button>
                    <button type="submit" name="decision" value="reject" class="px-4 py-2 rounded-xl cy-grad-danger text-white text-sm font-semibold">رد</button>
                </form>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php require __DIR__ . '/feedback_window.php'; ?>

    <section class="grid grid-cols-2 lg:grid-cols-6 gap-3 cy-stats">
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">کل دانش‌آموزان</div>
            <div class="text-2xl font-bold"><?= (int)($stats['total'] ?? 0) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">برنامه کامل</div>
            <div class="text-2xl font-bold text-emerald-700"><?= (int)($stats['finished'] ?? 0) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">برنامه ناقص</div>
            <div class="text-2xl font-bold text-amber-700"><?= (int)($stats['incomplete'] ?? 0) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">نیازمند زبان</div>
            <div class="text-2xl font-bold text-rose-700"><?= (int)($stats['needs_language'] ?? 0) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">نیازمند ورزش</div>
            <div class="text-2xl font-bold text-rose-700"><?= (int)($stats['needs_sport'] ?? 0) ?></div>
        </div>
        <div class="rounded-2xl glass-card p-4">
            <div class="text-xs text-slate-500 mb-1">نیازمند زبان+ورزش</div>
            <div class="text-2xl font-bold text-rose-700"><?= (int)($stats['needs_both'] ?? 0) ?></div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="rounded-3xl glass-card p-4">
            <h2 class="font-bold mb-3 text-sm">اقدام فوری: زبان و ورزش</h2>
            <div class="space-y-2 max-h-72 overflow-auto">
                <?php if (empty($needsBothRows)): ?>
                    <div class="cy-empty-state"><b>موردی ندارد.</b><span>فعلاً اقدامی لازم نیست.</span></div>
                <?php else: ?>
                    <?php foreach ($needsBothRows as $item): ?>
                        <?php
                            $s = $item['student'];
                            $u = $item['user'];
                            $name = $u['fullname'] ?? ('دانش‌آموز #' . (int)($s['id'] ?? 0));
                        ?>
                        <a href="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/student/' . (int)($s['id'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" class="block rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 hover:bg-rose-100 transition">
                            <div class="text-sm font-semibold text-rose-800"><?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-xs text-rose-700">شناسه: <?= (int)($s['id'] ?? 0) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded-3xl glass-card p-4">
            <h2 class="font-bold mb-3 text-sm">اقدام سریع: کمبود زبان</h2>
            <div class="space-y-2 max-h-72 overflow-auto">
                <?php if (empty($needsLanguageRows)): ?>
                    <div class="cy-empty-state"><b>موردی ندارد.</b><span>فعلاً اقدامی لازم نیست.</span></div>
                <?php else: ?>
                    <?php foreach ($needsLanguageRows as $item): ?>
                        <?php
                            $s = $item['student'];
                            $u = $item['user'];
                            $name = $u['fullname'] ?? ('دانش‌آموز #' . (int)($s['id'] ?? 0));
                        ?>
                        <a href="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/student/' . (int)($s['id'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" class="block rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 hover:bg-amber-100 transition">
                            <div class="text-sm font-semibold text-amber-800"><?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-xs text-amber-700">شناسه: <?= (int)($s['id'] ?? 0) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded-3xl glass-card p-4">
            <h2 class="font-bold mb-3 text-sm">اقدام سریع: کمبود ورزش</h2>
            <div class="space-y-2 max-h-72 overflow-auto">
                <?php if (empty($needsSportRows)): ?>
                    <div class="cy-empty-state"><b>موردی ندارد.</b><span>فعلاً اقدامی لازم نیست.</span></div>
                <?php else: ?>
                    <?php foreach ($needsSportRows as $item): ?>
                        <?php
                            $s = $item['student'];
                            $u = $item['user'];
                            $name = $u['fullname'] ?? ('دانش‌آموز #' . (int)($s['id'] ?? 0));
                        ?>
                        <a href="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/student/' . (int)($s['id'] ?? 0), ENT_QUOTES, 'UTF-8') ?>" class="block rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 hover:bg-sky-100 transition">
                            <div class="text-sm font-semibold text-sky-800"><?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-xs text-sky-700">شناسه: <?= (int)($s['id'] ?? 0) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="overflow-x-auto rounded-3xl glass-card cy-rtable cy-rt-enadmin">
        <table class="w-full min-w-[1250px] text-sm">
            <thead class="bg-surface/80 text-slate-600">
                <tr>
                    <th class="px-3 py-2 border">شناسه</th>
                    <th class="px-3 py-2 border">نام</th>
                    <th class="px-3 py-2 border">شروع</th>
                    <th class="px-3 py-2 border">پایان</th>
                    <th class="px-3 py-2 border">کمبود زبان</th>
                    <th class="px-3 py-2 border">کمبود ورزش</th>
                    <th class="px-3 py-2 border">دسته اجباری ناقص</th>
                    <th class="px-3 py-2 border">زنگ خالی</th>
                    <th class="px-3 py-2 border">وضعیت</th>
                    <th class="px-3 py-2 border">عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                        $s = $r['student'];
                        $u = $r['user'];
                        $m = $r['messages'];
                        $name = $u['fullname'] ?? ('دانش‌آموز #' . (int)($s['id'] ?? 0));
                        $freeLabels = $m['free_time_labels'] ?? [];
                        if (empty($freeLabels) && !empty($m['free_times'])) {
                            $freeLabels = $m['free_times'];
                        }
                    ?>
                    <tr class="hover:bg-surface/60">
                        <td class="px-3 py-2 border"><?= (int)($s['id'] ?? 0) ?></td>
                        <td class="px-3 py-2 border font-semibold"><?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-2 border"><?= htmlspecialchars($fmtTs($r['open_time'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-2 border"><?= htmlspecialchars($fmtTs($r['close_time'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-3 py-2 border">
                            <?php if (!empty($m['needs_language'])): ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-rose-100 text-rose-700">دارد</span>
                            <?php else: ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-emerald-100 text-emerald-700">ندارد</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 border">
                            <?php if (!empty($m['needs_sport'])): ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-rose-100 text-rose-700">دارد</span>
                            <?php else: ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-emerald-100 text-emerald-700">ندارد</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 border">
                            <?php if (!empty($m['missing_categories'])): ?>
                                <span class="text-rose-700"><?= htmlspecialchars((string)implode('، ', $m['missing_categories']), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php else: ?>
                                <span class="text-emerald-700">ندارد</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 border">
                            <?php if (!empty($freeLabels)): ?>
                                <span class="text-amber-700"><?= htmlspecialchars((string)implode('، ', $freeLabels), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php else: ?>
                                <span class="text-emerald-700">ندارد</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 border">
                            <?php if (!empty($m['finished'])): ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-emerald-100 text-emerald-700">کامل</span>
                            <?php else: ?>
                                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-amber-100 text-amber-700">ناقص</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 border">
                            <a class="inline-flex px-3 py-1 rounded-lg cy-grad-info text-white hover:opacity-90 transition"
                               href="<?= htmlspecialchars($CFG->wwwroot . '/enroll/admin/student/' . (int)($s['id'] ?? 0), ENT_QUOTES, 'UTF-8') ?>">
                                <?= $canEditPrograms ? 'مشاهده / ویرایش' : 'مشاهده' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="px-3 py-4"><div class="cy-empty-state"><b>دانش‌آموزی یافت نشد.</b><span>هنوز دانش‌آموزی برای نمایش در این ترم وجود ندارد.</span></div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
