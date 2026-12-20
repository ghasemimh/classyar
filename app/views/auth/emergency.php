<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
global $CFG;
$siteName = (string)($CFG->sitename ?? 'کلاسیار');
$error = $error ?? '';
$username = $username ?? '';
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$plainTitle = 'ورود اضطراری مدیر';
$plainNarrow = true;
$__ft = trim((string)Setting::get('Footer Text'));
$plainFooter = $__ft !== '' ? $__ft : 'تمامی حقوق محفوظ است © ' . date('Y') . ' | ' . $siteName;
include __DIR__ . '/../layouts/plain_head.php';
?>
  <h2 class="cy-plain-title">ورود اضطراری مدیر</h2>
  <p class="cy-plain-text">این ورود فقط برای زمان قطعی یا خاموشی مودل است و با رمز محلیِ مخصوص مدیر انجام می‌شود (نه رمز مودل).</p>
  <?php if ($error !== ''): ?><div class="cy-alert cy-alert-error cy-plain-alert" role="alert"><?= $e($error) ?></div><?php endif; ?>

  <form class="cy-form" method="post" action="<?= $e($CFG->wwwroot . '/login/emergency') ?>" autocomplete="off">
    <input type="hidden" name="<?= $e($csrfField ?? '_csrf') ?>" value="<?= $e($csrfToken ?? '') ?>">
    <label for="u">نام کاربری اضطراری</label>
    <input id="u" name="username" type="text" dir="ltr" value="<?= $e($username) ?>" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="32" required autofocus>
    <label for="p">رمز اضطراری</label>
    <input id="p" name="password" type="password" dir="ltr" autocomplete="off" maxlength="72" required>
    <button class="cy-btn cy-btn-block cy-grad-success" type="submit">ورود</button>
  </form>
  <p class="cy-plain-text"><a href="<?= $e($CFG->wwwroot . '/login') ?>">بازگشت به ورود عادی</a></p>
<?php include __DIR__ . '/../layouts/plain_foot.php'; ?>
