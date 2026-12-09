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
include __DIR__ . '/../layouts/plain_head.php';
?>
  <h1 class="cy-plain-title"><?= $e($siteName) ?></h1>
  <?php if ($error !== ''): ?><div class="cy-alert cy-alert-error" role="alert" style="text-align:right;margin-bottom:12px"><?= $e($error) ?></div><?php endif; ?>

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
  <div class="cy-plain-text" style="margin:22px 0 14px;font-size:.85rem">یا</div>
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
<?php include __DIR__ . '/../layouts/plain_foot.php'; ?>
