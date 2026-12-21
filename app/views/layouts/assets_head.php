<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** لینک CSSها (فونت ← پالت ← Tailwind ← سیستم طراحی) + رنگ اصلی انتخابی + CSS سفارشی مدیر. */
global $CFG;
require_once __DIR__ . '/../../core/ui.php';
require_once __DIR__ . '/../../services/theme.php';
$__ui = $__ui ?? Theme::resolve();
foreach (['fonts.css', 'palette.css', 'tailwind.css', 'ui.css'] as $__f): ?>
<link rel="stylesheet" href="<?= e($CFG->assets) ?>/css/<?= $__f ?>?v=<?= (string)@filemtime(__DIR__ . '/../assets/css/' . $__f) ?>">
<?php endforeach; ?>
<?php $__fcss = Theme::fontCss(); if ($__fcss !== ''): ?><style id="cy-fonts"><?= $__fcss ?></style><?php endif; ?>
<style id="cy-accent"><?= Theme::paletteCss($__ui['accent']) ?></style>
<?php $__css = Theme::customCss(); if ($__css !== ''): ?><style id="cy-custom"><?= $__css ?></style><?php endif; ?>
