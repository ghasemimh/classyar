<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
global $CFG;
$siteName = (string)($CFG->sitename ?? 'کلاسیار');
$title = $title ?? 'ورود انجام نشد';
$text = $text ?? '';
$code = $code ?? '';
$moodleUrl = $moodleUrl ?? '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></title>
<style>
  :root { --bg:#f1f5f9; --card:#ffffff; --text:#0f172a; --muted:#475569; --accent:#0d9488; --accent-h:#0f766e; --line:#e2e8f0; --warn:#b45309; }
  @media (prefers-color-scheme: dark) {
    :root { --bg:#0b1220; --card:#111a2e; --text:#e2e8f0; --muted:#94a3b8; --accent:#14b8a6; --accent-h:#2dd4bf; --line:#1e293b; --warn:#fbbf24; }
  }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px;
         background:var(--bg); color:var(--text); font-family:Tahoma, "Segoe UI", sans-serif; line-height:1.9; }
  main { width:100%; max-width:480px; background:var(--card); border:1px solid var(--line); border-radius:20px; padding:32px 28px; text-align:center; }
  h1 { margin:0 0 12px; font-size:1.3rem; color:var(--warn); }
  p { margin:0 0 20px; color:var(--muted); }
  small { display:block; margin-top:20px; color:var(--muted); font-size:.75rem; direction:ltr; }
  a.btn { display:inline-block; background:var(--accent); color:#fff; text-decoration:none; font-weight:700; padding:10px 24px; border-radius:12px; }
  a.btn:hover { background:var(--accent-h); }
</style>
</head>
<body>
<main>
  <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
  <p><?= htmlspecialchars($text, ENT_QUOTES, 'UTF-8') ?></p>
  <?php if ($moodleUrl !== ''): ?>
    <a class="btn" href="<?= htmlspecialchars($moodleUrl, ENT_QUOTES, 'UTF-8') ?>">بازگشت به مودل</a>
  <?php endif; ?>
  <?php if ($code !== ''): ?>
    <small>کد: <?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></small>
  <?php endif; ?>
</main>
</body>
</html>
