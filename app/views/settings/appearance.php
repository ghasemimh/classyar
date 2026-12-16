<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** تب «ظاهر» در تنظیمات: پیش‌فرض ظاهر برای همهٔ کاربران + برند + ورود + اطلاعیه + CSS. */
$uiMode = 'site';
$vals = Theme::site();
$__f = fn(string $n) => 's[' . md5($n) . ']';
$__v = fn(string $n) => Setting::formValue($n);
$__sel = function (string $n) use ($__f, $__v, $input) {
    $def = Setting::definitions()[$n];
    echo '<select name="' . e($__f($n)) . '" class="' . $input . '">';
    foreach ($def['options'] as $k => $t) { echo '<option value="' . e((string)$k) . '"' . ((string)$__v($n) === (string)$k ? ' selected' : '') . '>' . e($t) . '</option>'; }
    echo '</select>';
};
?>
<form method="post" action="<?= e($base) ?>" class="space-y-5">
    <?= $csrf ?>
    <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="save_appearance">
    <?php include __DIR__ . '/../partials/ui_controls.php'; ?>

    <div class="cy-card cy-card-pad">
        <h3 class="cy-section-title"><?= icon('users') ?>دسترسی کاربران و اطلاعیه</h3>
        <label class="inline-flex items-center gap-2 text-sm mb-4"><input type="checkbox" name="<?= e($__f('UI Allow User Prefs')) ?>" value="1" <?= $__v('UI Allow User Prefs') === '1' ? 'checked' : '' ?>> کاربران بتوانند ظاهر خودشان را شخصی‌سازی کنند (صفحهٔ «ظاهر من»)</label>
        <div class="grid gap-3 md:grid-cols-2">
            <div><label class="text-sm font-semibold">متن نوار اطلاعیه (خالی = بدون اطلاعیه)</label><input class="<?= $input ?>" name="<?= e($__f('Banner Text')) ?>" value="<?= e($__v('Banner Text')) ?>" maxlength="200"></div>
            <div class="grid grid-cols-2 gap-3"><div><label class="text-sm font-semibold">نوع</label><?php $__sel('Banner Type'); ?></div><div><label class="text-sm font-semibold">مخاطب</label><?php $__sel('Banner Audience'); ?></div></div>
        </div>
    </div>

    <div class="cy-card cy-card-pad">
        <h3 class="cy-section-title"><?= icon('home') ?>متن‌ها</h3>
        <div class="grid gap-3 md:grid-cols-2">
            <div><label class="text-sm font-semibold">عنوان صفحهٔ ورود</label><input class="<?= $input ?>" name="<?= e($__f('Login Title')) ?>" value="<?= e($__v('Login Title')) ?>" maxlength="80" placeholder="ورود"></div>
            <div><label class="text-sm font-semibold">متن زیر عنوان ورود</label><input class="<?= $input ?>" name="<?= e($__f('Login Subtitle')) ?>" value="<?= e($__v('Login Subtitle')) ?>" maxlength="160"></div>
            <div class="md:col-span-2"><label class="text-sm font-semibold">متن پایین صفحه (خالی = حقوق محفوظ + نام سایت)</label><input class="<?= $input ?>" name="<?= e($__f('Footer Text')) ?>" value="<?= e($__v('Footer Text')) ?>" maxlength="160"></div>
        </div>
    </div>

    <div class="cy-card cy-card-pad">
        <h3 class="cy-section-title"><?= icon('settings') ?>CSS سفارشی (پیشرفته)</h3>
        <textarea name="<?= e($__f('Custom CSS')) ?>" rows="6" dir="ltr" class="<?= $input ?> font-mono text-xs" placeholder=":root { --r: 20px; }"><?= e($__v('Custom CSS')) ?></textarea>
        <p class="text-xs text-slate-500 mt-1">فقط برای مدیر. <code>@import</code>، آدرس بیرونی و تگ‌ها رد می‌شوند. می‌توانید متغیرهای <code>--p-500</code> (رنگ اصلی)، <code>--r</code> (گوشه‌ها) و … را بازنویسی کنید.</p>
    </div>

    <?php if ($canManage): ?><button type="submit" class="cy-btn cy-grad-success"><?= icon('check') ?>ذخیرهٔ ظاهر سایت</button><?php endif; ?>
</form>

<?php if ($canManage): ?>
<form method="post" action="<?= e($base) ?>" enctype="multipart/form-data" class="cy-card cy-card-pad mt-5">
    <?= $csrf ?>
    <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="upload_brand">
    <h3 class="cy-section-title"><?= icon('image') ?>برند: لوگو و آیکن سایت</h3>
    <p class="text-xs text-slate-500 mb-3">PNG، JPG یا WebP (برای آیکن سایت ICO هم)، حداکثر ۵۱۲ کیلوبایت. اگر «لوگوی تم تیره» نگذارید همان لوگوی اصلی استفاده می‌شود.</p>
    <div class="grid gap-4 md:grid-cols-3">
        <?php foreach (['logo' => ['لوگو', 'Brand Logo'], 'logo_dark' => ['لوگوی تم تیره', 'Brand Logo Dark'], 'favicon' => ['آیکن سایت', 'Brand Favicon']] as $__k => [$__lbl, $__sn]): $__cur = (string)Setting::get($__sn); ?>
            <div>
                <label class="text-sm font-semibold"><?= e($__lbl) ?></label>
                <?php if ($__cur !== ''): ?><div class="my-2"><img src="<?= e($CFG->wwwroot) ?>/brand/<?= e($__k) ?>?v=<?= e(substr(md5($__cur), 0, 8)) ?>" alt="" style="max-height:3rem;max-width:100%"></div><label class="text-xs text-slate-600 inline-flex gap-1"><input type="checkbox" name="remove[<?= e($__k) ?>]" value="1"> حذف</label><?php endif; ?>
                <input type="file" name="<?= e($__k) ?>" accept="image/png,image/jpeg,image/webp<?= $__k === 'favicon' ? ',.ico' : '' ?>" class="<?= $input ?> mt-1">
            </div>
        <?php endforeach; ?>
    </div>
    <button type="submit" class="cy-btn cy-grad-info mt-4"><?= icon('download') ?>ذخیرهٔ برند</button>
</form>
<?php endif; ?>
