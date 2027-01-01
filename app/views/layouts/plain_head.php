<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** ابتدای صفحه‌های مستقل (ورود، پیام، خطای بحرانی): بدون دیتابیس/هدر، با همان تم و برند. */
global $CFG;
require_once __DIR__ . '/../../core/ui.php';
require_once __DIR__ . '/../../services/theme.php';
$plainTitle = (string)($plainTitle ?? '');
$__ui = Theme::resolve();
$__brand = Theme::brand();
$__site = (string)($CFG->sitename ?? 'کلاسیار');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" <?= Theme::htmlAttrs($__ui) ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($plainTitle . ($plainTitle !== '' ? ' | ' : '') . $__site) ?></title>
<link rel="icon" href="<?= e($__brand['favicon']) ?>">
<link rel="manifest" href="<?= e($CFG->assets) ?>/manifest.webmanifest?v=<?= (int)@filemtime(__DIR__ . '/../assets/manifest.webmanifest') ?>">
<link rel="apple-touch-icon" href="<?= e($CFG->assets) ?>/images/icon-192.png">
<?php include __DIR__ . '/assets_head.php'; ?>
<?php include __DIR__ . '/theme_init.php'; ?>
</head>
<body class="cy-body">
<div class="cy-bg" aria-hidden="true"></div>
<main class="cy-plain"><div class="cy-plain-wrap">
<div class="cy-plain-brand">
    <img class="logo-light" src="<?= e($__brand['logo']) ?>" alt=""><img class="logo-dark" src="<?= e($__brand['logo_dark']) ?>" alt="">
    <h1><?= e($__site) ?></h1>
    <?php if (!empty($CFG->sitedescription)): ?><p><?= e((string)$CFG->sitedescription) ?></p><?php endif; ?>
</div>
<div class="cy-plain-card glass-card">
