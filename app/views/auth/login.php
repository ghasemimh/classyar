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
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>ورود | <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></title>
<style>
  :root { --bg:#f1f5f9; --card:#ffffff; --text:#0f172a; --muted:#475569; --accent:#0d9488; --accent-h:#0f766e; --line:#e2e8f0; }
  @media (prefers-color-scheme: dark) {
    :root { --bg:#0b1220; --card:#111a2e; --text:#e2e8f0; --muted:#94a3b8; --accent:#14b8a6; --accent-h:#2dd4bf; --line:#1e293b; }
  }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px;
         background:var(--bg); color:var(--text); font-family:Tahoma, "Segoe UI", sans-serif; line-height:1.9; }
  main { width:100%; max-width:440px; background:var(--card); border:1px solid var(--line); border-radius:20px; padding:32px 28px; text-align:center; }
  h1 { margin:0 0 8px; font-size:1.5rem; }
  p { margin:0 0 16px; color:var(--muted); }
  ol { text-align:right; color:var(--muted); padding-inline-start:22px; margin:0 0 24px; }
  a.btn { display:inline-block; background:var(--accent); color:#fff; text-decoration:none; font-weight:700; padding:10px 24px; border-radius:12px; }
  a.btn:hover { background:var(--accent-h); }
  form { text-align:right; margin:0 0 8px; }
  label { display:block; font-size:.9rem; margin:12px 0 4px; }
  input[type=text], input[type=password] { width:100%; padding:10px 12px; border:1px solid var(--line); border-radius:10px;
         background:var(--bg); color:var(--text); font-size:1rem; font-family:inherit; }
  button.btn { width:100%; margin-top:18px; border:0; cursor:pointer; background:var(--accent); color:#fff; font-weight:700;
         padding:11px 24px; border-radius:12px; font-size:1rem; font-family:inherit; }
  button.btn:hover { background:var(--accent-h); }
  .err { background:#fee2e2; color:#991b1b; border-radius:10px; padding:8px 12px; margin:0 0 12px; text-align:right; }
  .sep { margin:22px 0 14px; color:var(--muted); font-size:.85rem; }
</style>
</head>
<body>
<main>
  <h1><?= $e($siteName) ?></h1>
  <?php if ($error !== ''): ?><div class="err" role="alert"><?= $e($error) ?></div><?php endif; ?>

<?php if ($showPassword): ?>
  <p>با نام کاربری و رمز عبور مودل وارد شوید.</p>
  <form method="post" action="<?= $e($CFG->wwwroot . '/login') ?>" autocomplete="on">
    <input type="hidden" name="<?= $e($csrfField ?? '_csrf') ?>" value="<?= $e($csrfToken ?? '') ?>">
    <label for="u">نام کاربری</label>
    <input id="u" name="username" type="text" dir="ltr" value="<?= $e($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    <label for="p">رمز عبور</label>
    <input id="p" name="password" type="password" dir="ltr" autocomplete="current-password" required>
    <button class="btn" type="submit">ورود</button>
  </form>
<?php endif; ?>

<?php if ($showPassword && $showLti): ?>
  <div class="sep">یا</div>
<?php endif; ?>

<?php if ($showLti): ?>
  <?php if (!$showPassword): ?>
    <p>ورود به این سامانه فقط از داخل مودل مدرسه انجام می‌شود.</p>
    <ol>
      <li>وارد مودل مدرسه شوید.</li>
      <li>روی لینک «<?= $e($siteName) ?>» کلیک کنید.</li>
    </ol>
  <?php else: ?>
    <p>یا از داخل مودل روی لینک «<?= $e($siteName) ?>» کلیک کنید.</p>
  <?php endif; ?>
  <?php if ($moodleUrl !== ''): ?>
    <a class="btn" href="<?= $e($moodleUrl) ?>">رفتن به مودل</a>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
