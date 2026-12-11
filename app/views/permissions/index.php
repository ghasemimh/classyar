<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="max-w-5xl mx-auto px-4 py-10">
    <h2 class="text-2xl font-bold mb-2">دسترسی‌ها</h2>
    <p class="text-sm text-slate-600 mb-6">
        هر قابلیت برای هر نقش روشن یا خاموش می‌شود. «مدیر» همیشه همه‌چیز را دارد و تغییر نمی‌کند.
        فقط تفاوت با حالت پیش‌فرض ذخیره می‌شود. با «برگشت به پیش‌فرض» همه‌چیز مثل قبل می‌شود.
    </p>
    <form method="post" action="<?= $e($CFG->wwwroot) ?>/permissions" class="rounded-3xl glass-card p-4">
        <?= Csrf::field() ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-right border-b border-slate-200">
                        <th class="px-3 py-2">قابلیت</th>
                        <th class="px-3 py-2 text-center">مدیر</th>
                        <?php foreach ($roles as $role): ?><th class="px-3 py-2 text-center"><?= $e($labels[$role]) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($groups as $group => $caps): ?>
                    <tr><td colspan="<?= 2 + count($roles) ?>" class="px-3 pt-4 pb-1 font-bold text-teal-700"><?= $e($group) ?></td></tr>
                    <?php foreach ($caps as $cap => $def): ?>
                        <tr class="border-b border-slate-100">
                            <td class="px-3 py-2"><?= $e($def['label']) ?></td>
                            <td class="px-3 py-2 text-center">✔</td>
                            <?php foreach ($roles as $role): $on = Permissions::can($role, $cap); ?>
                                <td class="px-3 py-2 text-center">
                                    <?php if (!empty($def['locked'])): ?>
                                        <span class="text-slate-400" title="قفل: فقط مدیر">—</span>
                                    <?php else: ?>
                                        <input type="checkbox" name="allow[<?= $e($role) ?>][<?= $e($cap) ?>]" value="1" <?= $on ? 'checked' : '' ?>
                                               aria-label="<?= $e($labels[$role] . ' — ' . $def['label']) ?>">
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-3 mt-4">
            <button type="submit" class="px-6 py-2.5 rounded-2xl cy-grad-success text-white font-semibold hover:opacity-90 transition">ذخیره</button>
            <button type="submit" name="action" value="reset" class="px-6 py-2.5 rounded-2xl cy-grad-muted text-white font-semibold hover:opacity-90 transition">برگشت به پیش‌فرض</button>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
