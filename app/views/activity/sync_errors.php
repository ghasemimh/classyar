<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$base = rtrim((string)$CFG->wwwroot, '/') . '/sync/errors';
$btn = 'px-4 py-2 rounded-2xl text-white font-semibold hover:opacity-90 transition';
$canManage = Auth::can('sync.manage');
$query = ['status' => $resolved ? 'resolved' : '', 'kind' => $kind];
$link = static fn(array $extra) => $base . '?' . http_build_query(array_filter($extra + $query));
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="max-w-6xl mx-auto px-4 py-8 cy-mgmt">
    <div class="mb-4 flex flex-wrap gap-2">
        <a href="<?= e($base) ?>" class="<?= $btn ?> <?= $resolved ? 'cy-grad-muted' : 'cy-grad-info' ?>">باز (<?= (int)$openCount ?>)</a>
        <a href="<?= e($base) ?>?status=resolved" class="<?= $btn ?> <?= $resolved ? 'cy-grad-info' : 'cy-grad-muted' ?>">رفع‌شده</a>
        <a href="<?= e(rtrim((string)$CFG->wwwroot, '/')) ?>/sync" class="<?= $btn ?> cy-grad-muted">صفحهٔ همگام‌سازی</a>
        <?php if ($canManage && $resolved && $rows): ?>
            <form method="post" action="<?= e($base) ?>/clear" data-confirm="سابقهٔ خطاهای رفع‌شده پاک شود؟"><?= Csrf::field() ?><button class="<?= $btn ?> cy-grad-danger">پاک‌کردن سابقه</button></form>
        <?php endif; ?>
    </div>
    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        <a href="<?= e($link(['kind' => ''])) ?>" class="<?= $kind === '' ? 'font-bold' : '' ?>">همه</a>
        <?php foreach (SyncErrors::KINDS as $k => $label): ?><a href="<?= e($link(['kind' => $k])) ?>" class="<?= $kind === $k ? 'font-bold' : '' ?>">| <?= e($label) ?></a><?php endforeach; ?>
    </div>
    <div class="rounded-3xl glass-card p-6 cy-sect">
        <?php if (!$rows): ?>
            <div class="cy-empty-state"><b>خطایی در این فهرست نیست.</b><span>خطاهای همگام‌سازی با مودل اینجا دیده می‌شوند.</span></div>
        <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($rows as $r): ?>
                    <li class="py-3 flex flex-wrap items-start gap-3">
                        <div class="flex-1 min-w-[12rem]">
                            <div class="text-sm font-semibold">
                                <?= e(SyncErrors::OPERATIONS[$r['operation']] ?? $r['operation']) ?> <?= e(SyncErrors::KINDS[$r['kind']] ?? $r['kind']) ?>
                                <?= (int)$r['local_id'] > 0 ? '#' . (int)$r['local_id'] : '(کل عملیات)' ?>
                            </div>
                            <div class="text-xs text-rose-700 break-all mt-1"><?= e($r['message']) ?></div>
                            <div class="text-xs text-slate-500 mt-1"><?= (int)$r['attempts'] ?> بار · آخرین: <span dir="ltr"><?= e(Activity::formatTime((int)$r['last_at'])) ?></span></div>
                        </div>
                        <?php if ($canManage && !$resolved): ?>
                            <form method="post" action="<?= e($base) ?>/dismiss"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="px-3 py-1.5 rounded-xl cy-grad-success text-white text-xs font-semibold">رفع شد</button></form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="flex flex-wrap items-center gap-2 mt-4">
                <?php if ($pager['has_prev']): ?><a href="<?= e($link(['page' => $pager['page'] - 1])) ?>" class="<?= $btn ?> cy-grad-muted">قبلی</a><?php endif; ?>
                <span class="text-sm text-slate-600">صفحهٔ <?= (int)$pager['page'] ?> از <?= (int)$pager['total_pages'] ?></span>
                <?php if ($pager['has_next']): ?><a href="<?= e($link(['page' => $pager['page'] + 1])) ?>" class="<?= $btn ?> cy-grad-muted">بعدی</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
