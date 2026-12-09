<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/**
 * ابتدای صفحه‌های مستقل (ورود، پیام، خطای بحرانی) با همان رنگ و تم هدر برنامه.
 * ورودی‌ها: $plainTitle (عنوان تب)، $plainNarrow (اختیاری: کارت باریک‌تر).
 * این قالب عمداً به دیتابیس و هدر وابسته نیست تا حتی هنگام خرابی بالا بیاید.
 */
global $CFG;
$plainTitle = (string)($plainTitle ?? '');
$plainSite = (string)($CFG->sitename ?? 'کلاسیار');
$plainAssets = (string)($CFG->assets ?? '');
$plainCssV = (string)@filemtime(__DIR__ . '/../assets/css/style.css');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= htmlspecialchars($plainTitle . ($plainTitle !== '' ? ' | ' : '') . $plainSite, ENT_QUOTES, 'UTF-8') ?></title>
<?php include __DIR__ . '/theme_init.php'; ?>
<link rel="stylesheet" href="<?= htmlspecialchars($plainAssets, ENT_QUOTES, 'UTF-8') ?>/css/style.css?v=<?= htmlspecialchars($plainCssV, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="cy-plain">
<main class="cy-plain-card glass-card<?= !empty($plainNarrow) ? ' cy-narrow' : '' ?>">
