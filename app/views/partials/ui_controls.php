<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/**
 * کنترل‌های شخصی‌سازی ظاهر (مشترک بین «ظاهر من» و «تنظیمات ← ظاهر»).
 * ورودی: $uiMode ('user'|'site')، $vals (مقدارهای فعلی).
 * نام فیلد: user → prefs[key]  |  site → s[md5(نام تنظیم)] (همان قالب فرم‌های تنظیمات).
 */
$__name = function (string $key) use ($uiMode) {
    return $uiMode === 'site' ? 's[' . md5(Theme::SITE_SETTINGS[$key]) . ']' : 'prefs[' . $key . ']';
};
$__seg = function (string $key, array $opts, string $label, string $help = '') use ($vals, $__name) {
    echo '<div class="cy-control"><b>' . e($label) . '</b><div class="cy-seg">';
    foreach ($opts as $v => $t) {
        echo '<label><input type="radio" data-pref="' . e($key) . '" name="' . e($__name($key)) . '" value="' . e((string)$v) . '"' . ((string)($vals[$key] ?? '') === (string)$v ? ' checked' : '') . '>' . e($t) . '</label>';
    }
    echo '</div>' . ($help !== '' ? '<small>' . e($help) . '</small>' : '') . '</div>';
};
?>
<div class="cy-two" data-appearance>
<div>
    <div class="cy-card cy-card-pad" style="margin-bottom:1.2rem">
        <h3 class="cy-section-title"><?= icon('sparkle') ?>قالب‌های آماده</h3>
        <div class="cy-presets">
            <?php foreach (Theme::PRESETS as $__k => $__p): $__payload = array_diff_key($__p, ['name' => 1]); ?>
                <button type="button" class="cy-preset" data-name="<?= e($__p['name']) ?>" data-preset="<?= e(json_encode($__payload, JSON_UNESCAPED_UNICODE)) ?>" style="--pc:<?= e($__p['accent']) ?>">
                    <i style="background:linear-gradient(135deg,<?= e($__p['accent']) ?>,<?= e($__p['accent']) ?>66),<?= $__p['mode'] === 'dark' ? '#0f172a' : '#f1f5f9' ?>"></i><?= e($__p['name']) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="cy-card cy-card-pad">
        <h3 class="cy-section-title"><?= icon('palette') ?>رنگ و حالت</h3>
        <?php $__seg('mode', Theme::MODES, 'حالت نمایش'); ?>
        <div class="cy-control"><b>رنگ اصلی</b>
            <div class="cy-swatches">
                <?php foreach (Theme::ACCENTS as $__hex => $__t): ?>
                    <button type="button" class="cy-swatch<?= strtolower((string)($vals['accent'] ?? '')) === $__hex ? ' is-on' : '' ?>" data-swatch="<?= e($__hex) ?>" style="background:<?= e($__hex) ?>" title="<?= e($__t) ?>" aria-label="<?= e($__t) ?>"></button>
                <?php endforeach; ?>
                <input type="color" data-pref="accent" name="<?= e($__name('accent')) ?>" value="<?= e((string)($vals['accent'] ?? '#0d9488')) ?>" aria-label="رنگ دلخواه" style="width:2.6rem;height:2.2rem;padding:0;border:0;background:none;cursor:pointer">
            </div>
            <small>هر رنگی انتخاب کنید، سایه‌ها و کنتراستِ دکمه‌ها خودکار تنظیم می‌شود.</small>
        </div>
        <?php $__seg('bg', Theme::BACKGROUNDS, 'پس‌زمینه'); $__seg('glass', Theme::GLASS, 'شیشه و بلور', 'شدت محوشدگیِ کارت‌ها و منو. روی «بدون شیشه» همه‌چیز مات می‌شود.'); ?>
    </div>

    <div class="cy-card cy-card-pad" style="margin-top:1.2rem">
        <h3 class="cy-section-title"><?= icon('sliders' === 'x' ? 'x' : 'settings') ?>چیدمان و خوانایی</h3>
        <?php
        $__seg('layout', Theme::LAYOUTS, 'چیدمان منو (دسکتاپ)');
        $__seg('radius', Theme::RADII, 'گوشه‌ها');
        $__seg('density', Theme::DENSITIES, 'تراکم', 'فاصلهٔ داخل کارت‌ها و جدول‌ها.');
        $__seg('scale', Theme::SCALES, 'اندازهٔ متن');
        $__seg('font', Theme::FONTS, 'فونت');
        $__seg('motion', Theme::MOTION, 'حرکت و انیمیشن', 'برای کاهش حرکت و راحتی چشم.');
        ?>
    </div>
</div>

<div class="cy-sticky">
    <div class="cy-card cy-preview">
        <h3 class="cy-section-title" style="margin:0"><?= icon('eye' === 'x' ? 'x' : 'sparkle') ?>پیش‌نمایش زنده</h3>
        <div class="cy-hero" style="padding:1rem"><h2 style="font-size:1.1rem">سلام، به کلاسیار خوش آمدید</h2><p>این یک نمونه از ظاهر انتخاب‌شده است.</p></div>
        <div class="cy-prev-row">
            <button type="button" class="cy-btn cy-grad-success">ذخیره</button>
            <button type="button" class="cy-btn cy-grad-info">اطلاعات</button>
            <button type="button" class="cy-btn cy-grad-warn">هشدار</button>
            <button type="button" class="cy-btn cy-grad-danger">حذف</button>
            <button type="button" class="cy-btn cy-btn-ghost">ثانویه</button>
        </div>
        <div class="cy-prev-row"><input type="text" value="نمونه فیلد متنی" style="flex:1;min-width:8rem"><select><option>گزینه</option></select><span class="cy-badge">نشان</span></div>
        <div class="cy-alert cy-alert-success">پیام موفقیت</div>
        <div class="cy-alert cy-alert-warn">پیام هشدار</div>
        <table class="w-full text-sm"><thead><tr><th class="px-3 text-right">نام</th><th class="px-3 text-right">وضعیت</th></tr></thead><tbody><tr><td class="px-3">کلاس نمونه</td><td class="px-3"><span class="cy-badge">فعال</span></td></tr><tr><td class="px-3">کلاس دوم</td><td class="px-3">—</td></tr></tbody></table>
    </div>
</div>
</div>
