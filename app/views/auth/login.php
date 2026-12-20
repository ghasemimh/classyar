<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
global $CFG;
$siteName = (string)($CFG->sitename ?? 'کلاسیار');
$moodleUrl = $moodleUrl ?? '';
$methods = $methods ?? ['lti'];
$error = $error ?? '';
$username = $username ?? '';
$showPassword = in_array('password', $methods, true);
$showLti = in_array('lti', $methods, true);
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$plainTitle = 'ورود';
$plainNarrow = true;
$__ft = trim((string)Setting::get('Footer Text'));
$plainFooter = $__ft !== '' ? $__ft : 'تمامی حقوق محفوظ است © ' . date('Y') . ' | ' . $siteName;
include __DIR__ . '/../layouts/plain_head.php';
?>
  <?php $loginTitle = trim((string)Setting::get('Login Title')) ?: 'ورود'; $loginSub = trim((string)Setting::get('Login Subtitle')); ?>
  <h2 class="cy-plain-title"><?= $e($loginTitle) ?></h2>
  <?php if ($loginSub !== ''): ?><p class="cy-plain-text"><?= $e($loginSub) ?></p><?php endif; ?>
  <?php if ($error !== ''): ?><div class="cy-alert cy-alert-error cy-plain-alert" role="alert"><?= $e($error) ?></div><?php endif; ?>

<?php if ($showPassword): ?>
  <p class="cy-plain-text">با نام کاربری و رمز عبور مودل وارد شوید.</p>
  <form class="cy-form" method="post" action="<?= $e($CFG->wwwroot . '/login') ?>" autocomplete="on">
    <input type="hidden" name="<?= $e($csrfField ?? '_csrf') ?>" value="<?= $e($csrfToken ?? '') ?>">
    <label for="u">نام کاربری</label>
    <input id="u" name="username" type="text" dir="ltr" value="<?= $e($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    <label for="p">رمز عبور</label>
    <input id="p" name="password" type="password" dir="ltr" autocomplete="current-password" required>
    <button class="cy-btn cy-btn-block cy-grad-success" type="submit">ورود</button>
  </form>
<?php endif; ?>

<?php if ($showPassword && $showLti): ?>
  <div class="cy-plain-or" role="separator">یا</div>
<?php endif; ?>

<?php if ($showLti): ?>
  <?php if (!$showPassword): ?>
    <p class="cy-plain-text">ورود به این سامانه فقط از داخل مودل مدرسه انجام می‌شود.</p>
    <ol class="cy-plain-list">
      <li>وارد مودل مدرسه شوید.</li>
      <li>روی لینک «<?= $e($siteName) ?>» کلیک کنید.</li>
    </ol>
  <?php else: ?>
    <p class="cy-plain-text">یا از داخل مودل روی لینک «<?= $e($siteName) ?>» کلیک کنید.</p>
  <?php endif; ?>
  <?php if ($moodleUrl !== ''): ?>
    <a class="cy-btn cy-grad-success" href="<?= $e($moodleUrl) ?>">رفتن به مودل</a>
  <?php endif; ?>
<?php endif; ?>
<?php if (!empty($emergencyLink)): ?>
  <p class="cy-plain-text"><a href="<?= $e($CFG->wwwroot . '/login/emergency') ?>">ورود اضطراری مدیر</a></p>
<?php endif; ?>
<?php include __DIR__ . '/../layouts/plain_foot.php'; ?>
