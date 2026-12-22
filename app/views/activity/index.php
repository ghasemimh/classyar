<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$base = rtrim((string)$CFG->wwwroot, '/') . '/activity';
$field = 'w-full rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-sm';
$btn = 'px-4 py-2 rounded-2xl text-white font-semibold hover:opacity-90 transition';
$link = static fn(int $page) => $base . '?' . http_build_query(array_filter($filters) + ['page' => $page, 'per_page' => $pager['per_page']]);
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="max-w-7xl mx-auto px-4 py-8 cy-mgmt">
    <div class="rounded-3xl glass-card p-6 cy-sect mb-6">
        <form method="get" action="<?= e($base) ?>" class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
            <label class="block text-xs font-semibold">جست‌وجو<input name="q" maxlength="100" value="<?= e($filters['q']) ?>" placeholder="نام، شرح، IP" class="<?= $field ?>"></label>
            <label class="block text-xs font-semibold">رویداد
                <select name="action" class="<?= $field ?>">
                    <option value="">همه</option>
                    <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $a === $filters['action'] ? 'selected' : '' ?>><?= e(Activity::LABELS[$a] ?? $a) ?></option><?php endforeach; ?>
                </select></label>
            <label class="block text-xs font-semibold">شناسهٔ کاربر<input name="user" type="number" min="1" value="<?= $filters['user'] ?: '' ?>" class="<?= $field ?>"></label>
            <label class="block text-xs font-semibold">از تاریخ<input name="from" maxlength="10" dir="ltr" value="<?= e($filters['from']) ?>" placeholder="1405/09/01" class="<?= $field ?>"></label>
            <label class="block text-xs font-semibold">تا تاریخ<input name="to" maxlength="10" dir="ltr" value="<?= e($filters['to']) ?>" placeholder="1405/09/30" class="<?= $field ?>"></label>
            <label class="block text-xs font-semibold">در هر صفحه
                <select name="per_page" class="<?= $field ?>">
                    <?php foreach ($perPageChoices as $n): ?><option value="<?= $n ?>" <?= $n === $pager['per_page'] ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
                </select></label>
            <button class="<?= $btn ?> cy-grad-info">اعمال فیلتر</button>
            <a href="<?= e($base) ?>" class="<?= $btn ?> cy-grad-muted">حذف فیلتر</a>
        </form>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect">
        <p class="text-xs text-slate-600 mb-3"><?= (int)$pager['total'] ?> رویداد</p>
        <?php if (!$rows): ?>
            <div class="cy-empty-state"><b>رویدادی پیدا نشد.</b><span>فیلتر را تغییر بده.</span></div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-slate-600"><tr>
                        <th class="px-3 py-2 border">زمان</th><th class="px-3 py-2 border">کاربر</th><th class="px-3 py-2 border">رویداد</th><th class="px-3 py-2 border">شرح و جزئیات</th><th class="px-3 py-2 border">IP</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="px-3 py-2 border font-mono text-xs" dir="ltr"><?= e($r['time']) ?></td>
                            <td class="px-3 py-2 border">
                                <?= e($r['actor_name'] ?: ($r['actor_id'] ? 'کاربر #' . $r['actor_id'] : 'سامانه')) ?>
                                <?php if ($r['impersonator_id']): ?><div class="text-xs text-amber-700">توسط <?= e($r['impersonator_name'] ?: 'کاربر #' . $r['impersonator_id']) ?></div><?php endif; ?>
                            </td>
                            <td class="px-3 py-2 border"><?= e($r['label']) ?></td>
                            <td class="px-3 py-2 border">
                                <?= e($r['summary']) ?>
                                <?php if ($r['entity_type']): ?><span class="text-xs text-slate-500">(<?= e($r['entity_type']) ?> #<?= (int)$r['entity_id'] ?>)</span><?php endif; ?>
                                <?php if ($r['meta']): ?><div class="text-xs text-slate-500 break-all" dir="ltr"><?= e($r['meta']) ?></div><?php endif; ?>
                            </td>
                            <td class="px-3 py-2 border font-mono text-xs" dir="ltr"><?= e($r['ip'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div class="flex flex-wrap items-center gap-2 mt-4">
            <?php if ($pager['has_prev']): ?><a href="<?= e($link($pager['page'] - 1)) ?>" class="<?= $btn ?> cy-grad-muted">قبلی</a><?php endif; ?>
            <span class="text-sm text-slate-600">صفحهٔ <?= (int)$pager['page'] ?> از <?= (int)$pager['total_pages'] ?></span>
            <?php if ($pager['has_next']): ?><a href="<?= e($link($pager['page'] + 1)) ?>" class="<?= $btn ?> cy-grad-muted">بعدی</a><?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
