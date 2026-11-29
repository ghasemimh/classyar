<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
global $CFG;
$siteName = (string)($CFG->sitename ?? 'کلاسیار');
$moodleUrl = $moodleUrl ?? '';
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
</style>
</head>
<body>
<main>
  <h1><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></h1>
  <p>ورود به این سامانه فقط از داخل مودل مدرسه انجام می‌شود.</p>
  <ol>
    <li>وارد مودل مدرسه شوید.</li>
    <li>روی لینک «<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>» کلیک کنید.</li>
  </ol>
  <?php if ($moodleUrl !== ''): ?>
    <a class="btn" href="<?= htmlspecialchars($moodleUrl, ENT_QUOTES, 'UTF-8') ?>">رفتن به مودل</a>
  <?php endif; ?>
</main>
</body>
</html>
