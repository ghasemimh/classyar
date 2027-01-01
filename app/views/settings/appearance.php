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
<form method="post" action="<?= e($base . '?tab=appearance') ?>" class="space-y-5">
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

    <?php if ($canManage): $__ct = Theme::customThemes(); ?>
        <?php /* این کارت عمداً بعد از دکمهٔ «ذخیرهٔ ظاهر سایت» است: کلید Enter در فیلدها اولین دکمهٔ submit فرم (ذخیرهٔ ظاهر) را می‌زند. */ ?>
        <div class="cy-card cy-card-pad" id="theme-save">
            <h3 class="cy-section-title"><?= icon('sparkle') ?>ذخیره به‌عنوان تم</h3>
            <p class="text-xs text-slate-500 mb-3">مقدارهای فعلی کنترل‌های بالا (حتی ذخیره‌نشده) را به‌صورت تم نام‌دار نگه می‌دارد. تم‌ها در «قالب‌های آماده و تم‌های دلخواه» برای همهٔ کاربران قابل انتخاب‌اند. تنظیمات سایت با این دکمه‌ها ذخیره نمی‌شود. حداکثر <?= e((string)Theme::MAX_CUSTOM_THEMES) ?> تم دلخواه.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="text-sm font-semibold">نام تم جدید</label>
                    <input type="text" name="theme_name" maxlength="30" placeholder="مثلاً: مدرسه — شیشه‌ای" class="<?= $input ?> mt-1">
                    <?php if (count($__ct) >= Theme::MAX_CUSTOM_THEMES): ?>
                        <p class="text-sm text-slate-600 mt-2">به سقف <?= e((string)Theme::MAX_CUSTOM_THEMES) ?> تم رسیده‌اید؛ برای ساخت تم تازه، یکی را حذف کنید.</p>
                    <?php else: ?>
                        <button type="submit" name="theme_op" value="create" class="cy-btn cy-grad-info mt-2"><?= icon('plus') ?>ذخیره به‌عنوان تم جدید</button>
                    <?php endif; ?>
                </div>
                <?php if ($__ct): ?>
                <div>
                    <label class="text-sm font-semibold">یا جایگزینی یک تم موجود با مقدارهای فعلی</label>
                    <select name="theme_update_id" class="<?= $input ?> mt-1">
                        <?php foreach ($__ct as $__tid => $__tv): ?><option value="<?= e($__tid) ?>"><?= e($__tv['name']) ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" name="theme_op" value="update" class="cy-btn cy-btn-ghost mt-2"><?= icon('refresh') ?>جایگزینی با مقدارهای فعلی</button>
                </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</form>

<?php if ($canManage):
    $__dt = Theme::defaultTheme(); $__all = Theme::themes(); $__ct = Theme::customThemes(); ?>
<div class="cy-card cy-card-pad mt-5" id="themes">
    <h3 class="cy-section-title"><?= icon('palette') ?>تم‌های سایت</h3>
    <p class="text-sm mb-1">تم پیش‌فرض سایت:
        <?php if ($__dt): ?><b><?= e($__dt['name']) ?></b><?php else: ?><span class="text-slate-500">بدون تم نام‌دار (مقدارهای دستی)</span><?php endif; ?>
    </p>
    <?php if ($__dt && !$__dt['synced']): ?>
        <p class="text-xs text-amber-700 mb-2">مقدارهای سایت بعد از انتخاب این تم دستی تغییر کرده‌اند و دیگر با آن یکی نیستند؛ برای هم‌خوانی دوباره «تعیین به‌عنوان پیش‌فرض سایت» را بزنید.</p>
    <?php endif; ?>
    <form method="post" action="<?= e($base . '?tab=appearance') ?>" class="flex flex-wrap items-end gap-3 mb-1">
        <?= $csrf ?>
        <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="default_theme">
        <div><label class="text-sm font-semibold">تم</label>
            <select name="theme_ref" class="<?= $input ?> mt-1">
                <optgroup label="قالب‌های آماده">
                    <?php foreach ($__all as $__ref => $__t): if ($__t['kind'] !== 'preset') { continue; } ?><option value="<?= e($__ref) ?>" <?= $__dt && $__dt['ref'] === $__ref ? 'selected' : '' ?>><?= e($__t['name']) ?></option><?php endforeach; ?>
                </optgroup>
                <?php if ($__ct): ?><optgroup label="تم‌های دلخواه">
                    <?php foreach ($__all as $__ref => $__t): if ($__t['kind'] !== 'custom') { continue; } ?><option value="<?= e($__ref) ?>" <?= $__dt && $__dt['ref'] === $__ref ? 'selected' : '' ?>><?= e($__t['name']) ?></option><?php endforeach; ?>
                </optgroup><?php endif; ?>
            </select></div>
        <button type="submit" class="cy-btn cy-grad-success"><?= icon('check') ?>تعیین به‌عنوان پیش‌فرض سایت</button>
    </form>
    <p class="text-xs text-slate-500 mb-4">مقدارهای تم روی «ظاهر پیش‌فرض سایت» نوشته می‌شود؛ کاربرانی که انتخاب شخصی ندارند همین را می‌بینند. انتخاب شخصی کاربران دست‌نخورده می‌ماند.</p>

    <?php if ($__ct): ?>
        <ul style="list-style:none;margin:0;padding:0;display:grid;gap:.6rem">
            <?php foreach ($__ct as $__tid => $__tv): $__acc = $__tv['values']['accent'] ?? Theme::DEFAULTS['accent']; ?>
                <li style="display:flex;align-items:center;gap:.8rem;flex-wrap:wrap;padding:.55rem .8rem;border:1px solid rgb(var(--n-200));border-radius:calc(var(--r)*.7)">
                    <span aria-hidden="true" style="width:1.1rem;height:1.1rem;border-radius:50%;background:<?= e($__acc) ?>;flex:none"></span>
                    <b style="min-width:8rem"><?= e($__tv['name']) ?></b>
                    <small class="text-slate-500">
                        <?= e(Theme::MODES[$__tv['values']['mode'] ?? ''] ?? '') ?>
                        <?= !empty($__tv['values']['skin']) && $__tv['values']['skin'] === 'liquid' ? ' · ' . e(Theme::SKINS['liquid']) : '' ?>
                        <?= $__dt && $__dt['ref'] === 'custom:' . $__tid ? ' · پیش‌فرض سایت' : '' ?>
                    </small>
                    <form method="post" action="<?= e($base . '?tab=appearance') ?>" style="display:flex;gap:.4rem;margin-inline-start:auto;align-items:center">
                        <?= $csrf ?>
                        <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="rename_theme"><input type="hidden" name="theme_id" value="<?= e($__tid) ?>">
                        <input type="text" name="theme_name" maxlength="30" value="<?= e($__tv['name']) ?>" class="<?= $input ?>" style="max-width:13rem" aria-label="نام تم">
                        <button type="submit" class="cy-btn cy-btn-ghost">تغییر نام</button>
                    </form>
                    <form method="post" action="<?= e($base . '?tab=appearance') ?>" data-confirm="تم «<?= e($__tv['name']) ?>» حذف شود؟<?= $__dt && $__dt['ref'] === 'custom:' . $__tid ? ' ظاهر فعلی سایت می‌ماند، فقط نشانهٔ پیش‌فرض برداشته می‌شود.' : '' ?>">
                        <?= $csrf ?>
                        <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="delete_theme"><input type="hidden" name="theme_id" value="<?= e($__tid) ?>">
                        <button type="submit" class="cy-btn cy-grad-danger">حذف</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="text-sm text-slate-500">هنوز تم دلخواهی نساخته‌اید. کنترل‌های بالا را تنظیم کنید و از کارت «ذخیره به‌عنوان تم» نگهش دارید.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<form method="post" action="<?= e($base . '?tab=appearance') ?>" enctype="multipart/form-data" class="cy-card cy-card-pad mt-5">
    <?= $csrf ?>
    <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="upload_brand">
    <h3 class="cy-section-title"><?= icon('image') ?>برند: لوگو و آیکن سایت</h3>
    <p class="text-xs text-slate-500 mb-3">PNG، JPG یا WebP (برای آیکن سایت ICO هم)، حداکثر ۵۱۲ کیلوبایت. اگر «لوگوی تم تیره» نگذارید همان لوگوی اصلی استفاده می‌شود.</p>
    <div class="grid gap-4 md:grid-cols-3">
        <?php foreach (['logo' => ['لوگو', 'Brand Logo'], 'logo_dark' => ['لوگوی تم تیره', 'Brand Logo Dark'], 'favicon' => ['آیکن سایت', 'Brand Favicon']] as $__k => [$__lbl, $__sn]): $__cur = (string)Setting::get($__sn); ?>
            <div>
                <label class="text-sm font-semibold"><?= e($__lbl) ?></label>
                <?php if ($__cur !== ''): ?><div class="my-2"><img src="<?= e($CFG->wwwroot) ?>/brand/<?= e($__k) ?>?v=<?= e(substr(md5($__cur), 0, 8)) ?>" alt="" style="max-height:3rem;max-width:100%"></div><label class="text-xs text-slate-600 inline-flex gap-1"><input type="checkbox" name="remove[<?= e($__k) ?>]" value="1"> حذف</label><?php endif; ?>
                <input type="file" name="<?= e($__k) ?>" accept="image/png,image/jpeg,image/webp<?= $__k === 'favicon' ? ',.ico' : '' ?>" class="<?= $input ?> mt-1" data-preview="brandPrev_<?= e($__k) ?>">
                <img id="brandPrev_<?= e($__k) ?>" hidden alt="پیش‌نمایش (هنوز ذخیره نشده)" title="پیش‌نمایش (هنوز ذخیره نشده)" style="max-height:3rem;max-width:100%;margin-top:.5rem;padding:.2rem;border:1px dashed rgb(var(--n-300));border-radius:.4rem">
            </div>
        <?php endforeach; ?>
    </div>
    <button type="submit" class="cy-btn cy-grad-info mt-4"><?= icon('download') ?>ذخیرهٔ برند</button>
</form>

<?php $__fonts = Theme::customFonts(); $__fontFull = count($__fonts) >= Theme::MAX_CUSTOM_FONTS; ?>
<div class="cy-card cy-card-pad mt-5" id="fonts">
    <h3 class="cy-section-title"><?= icon('palette') ?>فونت‌ها</h3>
    <p class="text-xs text-slate-500 mb-3">فایل WOFF2 (پیشنهادی)، WOFF، TTF یا OTF؛ حداکثر ۱ مگابایت و <?= e((string)Theme::MAX_CUSTOM_FONTS) ?> فونت. فونت افزوده‌شده در کنترل «فونت» همین صفحه و «ظاهر من» (برای همهٔ کاربران) ظاهر می‌شود. هر فایل برای همهٔ وزن‌ها استفاده می‌شود؛ برای وزن‌های دقیق، فونت متغیر (variable) بگذارید. مسئولیت مجوز استفادهٔ فونت با شماست. فایل‌ها در <code>data/fonts</code> می‌مانند و در پشتیبان پایگاه‌داده نیستند.</p>
    <?php if ($__fonts): ?>
        <ul style="list-style:none;margin:0 0 1rem;padding:0;display:grid;gap:.6rem">
            <?php foreach ($__fonts as $__fid => $__ff): ?>
                <li style="display:flex;align-items:center;gap:.8rem;flex-wrap:wrap;padding:.55rem .8rem;border:1px solid rgb(var(--n-200));border-radius:calc(var(--r)*.7)">
                    <span style="font-family:'<?= e($__fid) ?>',var(--font);font-size:1.15rem;flex:1;min-width:12rem">نمونهٔ متن فارسی ۱۲۳۴۵۶۷۸۹۰ — کلاسیار</span>
                    <b><?= e($__ff['name']) ?></b>
                    <small class="text-slate-500" dir="ltr"><?= e(strtoupper($__ff['ext'])) ?> · <?= e((string)max(1, (int)round($__ff['size'] / 1024))) ?> KB</small>
                    <form method="post" action="<?= e($base . '?tab=appearance') ?>" data-confirm="فونت «<?= e($__ff['name']) ?>» حذف شود؟ هرجا که انتخاب شده به فونت پیش‌فرض برمی‌گردد.">
                        <?= $csrf ?>
                        <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="delete_font"><input type="hidden" name="font_id" value="<?= e($__fid) ?>">
                        <button type="submit" class="cy-btn cy-grad-danger">حذف</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($__fontFull): ?>
        <p class="text-sm text-slate-600">به سقف <?= e((string)Theme::MAX_CUSTOM_FONTS) ?> فونت رسیده‌اید؛ برای افزودن، یکی را حذف کنید.</p>
    <?php else: ?>
        <form method="post" action="<?= e($base . '?tab=appearance') ?>" enctype="multipart/form-data" class="grid gap-3 md:grid-cols-3">
            <?= $csrf ?>
            <input type="hidden" name="tab" value="appearance"><input type="hidden" name="action" value="upload_font">
            <div><label class="text-sm font-semibold">نام فونت</label>
                <input type="text" name="font_name" maxlength="30" placeholder="مثلاً: ایران‌سنس (اختیاری)" class="<?= $input ?> mt-1"></div>
            <div><label class="text-sm font-semibold">فایل فونت</label>
                <input type="file" name="font" required accept=".woff2,.woff,.ttf,.otf,font/woff2,font/woff,font/ttf,font/otf" class="<?= $input ?> mt-1"></div>
            <div style="align-self:end"><button type="submit" class="cy-btn cy-grad-info"><?= icon('plus') ?>افزودن فونت</button></div>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
