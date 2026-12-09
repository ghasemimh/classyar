<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/**
 * صفحهٔ پیام مستقل: خطای ورود، تعلیق حساب، خطای بحرانی (۵۰۰/۵۰۳) و …
 * ورودی‌ها: $title، $text، $code (اختیاری)، $moodleUrl (اختیاری)، $homeUrl (اختیاری).
 */
$title = (string)($title ?? 'ورود انجام نشد');
$text = (string)($text ?? '');
$code = (string)($code ?? '');
$moodleUrl = (string)($moodleUrl ?? '');
$homeUrl = (string)($homeUrl ?? '');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$plainTitle = $title;
include __DIR__ . '/../layouts/plain_head.php';
?>
  <h1 class="cy-plain-title cy-warn"><?= $e($title) ?></h1>
  <p class="cy-plain-text"><?= $e($text) ?></p>
  <?php if ($moodleUrl !== ''): ?>
    <a class="cy-btn cy-grad-success" href="<?= $e($moodleUrl) ?>">بازگشت به مودل</a>
  <?php elseif ($homeUrl !== ''): ?>
    <a class="cy-btn cy-grad-success" href="<?= $e($homeUrl) ?>">بازگشت به صفحه اصلی</a>
  <?php endif; ?>
  <?php if ($code !== ''): ?>
    <small class="cy-plain-code">کد: <?= $e($code) ?></small>
  <?php endif; ?>
<?php include __DIR__ . '/../layouts/plain_foot.php'; ?>
