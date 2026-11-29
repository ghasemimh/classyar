<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** @var int $step @var array $steps @var array $errors @var array $notes @var ?array $result @var array $data @var array $requirements @var string $csrf @var array $summary */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$self = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
$canContinue = true;
foreach ($requirements as $r) {
    if (!$r['ok'] && $r['fatal']) { $canContinue = false; }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>نصب کلاسیار</title>
<style>
  :root { --bg:#f1f5f9; --card:#fff; --text:#0f172a; --muted:#475569; --accent:#0d9488; --accent-h:#0f766e; --line:#e2e8f0; --ok:#047857; --warn:#b45309; --bad:#be123c; --field:#f8fafc; }
  @media (prefers-color-scheme: dark) {
    :root { --bg:#0b1220; --card:#111a2e; --text:#e2e8f0; --muted:#94a3b8; --accent:#14b8a6; --accent-h:#2dd4bf; --line:#1e293b; --ok:#34d399; --warn:#fbbf24; --bad:#fb7185; --field:#0b1220; }
  }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; padding:24px 16px; background:var(--bg); color:var(--text); font-family:Tahoma,"Segoe UI",sans-serif; line-height:1.9; }
  main { max-width:640px; margin:0 auto; background:var(--card); border:1px solid var(--line); border-radius:20px; padding:28px; }
  h1 { margin:0 0 4px; font-size:1.5rem; }
  h2 { margin:0 0 12px; font-size:1.15rem; }
  p.sub { margin:0 0 20px; color:var(--muted); }
  ol.steps { display:flex; gap:6px; list-style:none; padding:0; margin:0 0 24px; flex-wrap:wrap; }
  ol.steps li { flex:1; min-width:70px; text-align:center; font-size:.78rem; padding:6px 4px; border-radius:10px; background:var(--field); color:var(--muted); border:1px solid var(--line); }
  ol.steps li.on { background:var(--accent); color:#fff; border-color:var(--accent); font-weight:700; }
  ol.steps li.done { color:var(--ok); }
  label { display:block; font-weight:700; font-size:.9rem; margin:14px 0 4px; }
  input[type=text], input[type=password], input[type=number], input[type=url] { width:100%; padding:10px 12px; border-radius:10px; border:1px solid var(--line); background:var(--field); color:var(--text); font:inherit; }
  input:focus { outline:2px solid var(--accent); outline-offset:1px; }
  .ltr { direction:ltr; text-align:left; }
  .hint { color:var(--muted); font-size:.8rem; margin:4px 0 0; }
  .row { display:flex; gap:12px; } .row > * { flex:1; }
  .alert { border-radius:12px; padding:10px 14px; margin:0 0 14px; font-size:.9rem; border:1px solid; }
  .alert.bad { color:var(--bad); border-color:var(--bad); } .alert.ok { color:var(--ok); border-color:var(--ok); } .alert.warn { color:var(--warn); border-color:var(--warn); }
  button, a.btn { display:inline-block; background:var(--accent); color:#fff; border:0; border-radius:12px; padding:10px 26px; font:inherit; font-weight:700; cursor:pointer; text-decoration:none; }
  button:hover, a.btn:hover { background:var(--accent-h); } button[disabled] { opacity:.5; cursor:not-allowed; }
  .actions { margin-top:22px; display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
  ul.req { list-style:none; padding:0; margin:0 0 8px; } ul.req li { display:flex; gap:10px; padding:6px 0; border-bottom:1px solid var(--line); font-size:.9rem; }
  ul.req .st { width:62px; font-weight:700; } .st.ok { color:var(--ok); } .st.bad { color:var(--bad); } .st.warn { color:var(--warn); }
  code, textarea.code { direction:ltr; display:block; background:var(--field); border:1px solid var(--line); border-radius:8px; padding:6px 10px; font-size:.8rem; word-break:break-all; user-select:all; }
  textarea.code { width:100%; font-family:monospace; }
  dl { margin:0; } dt { font-weight:700; margin-top:12px; font-size:.9rem; }
  .check { display:flex; gap:8px; align-items:center; margin-top:12px; font-weight:400; } .check input { width:auto; }
</style>
</head>
<body>
<main>
  <h1>نصب کلاسیار</h1>
  <p class="sub">چند قدم ساده تا راه‌اندازی؛ بعد از پایان، این صفحه خودکار غیرفعال می‌شود.</p>

  <ol class="steps">
    <?php foreach ($steps as $n => $label): ?>
      <li class="<?= $n === $step ? 'on' : ($n < $step ? 'done' : '') ?>"><?= $n ?>. <?= $h($label) ?></li>
    <?php endforeach; ?>
  </ol>

  <?php foreach ($errors as $e): ?><div class="alert bad"><?= $h($e) ?></div><?php endforeach; ?>
  <?php foreach ($notes as $n): ?><div class="alert ok"><?= $h($n) ?></div><?php endforeach; ?>

<?php if ($step === 1): ?>
  <h2>بررسی نیازمندی‌ها</h2>
  <ul class="req">
    <?php foreach ($requirements as $r): ?>
      <li><span class="st <?= $r['ok'] ? 'ok' : ($r['fatal'] ? 'bad' : 'warn') ?>"><?= $r['ok'] ? 'سالم' : ($r['fatal'] ? 'مشکل' : 'هشدار') ?></span>
          <span><strong><?= $h($r['label']) ?></strong> — <?= $h($r['detail']) ?></span></li>
    <?php endforeach; ?>
  </ul>
  <div class="actions">
    <?php if ($canContinue): ?>
      <a class="btn" href="<?= $h($self) ?>?step=2">ادامه</a>
    <?php else: ?>
      <button disabled>ادامه</button><a class="btn" href="<?= $h($self) ?>">بررسی دوباره</a>
    <?php endif; ?>
  </div>

<?php elseif ($step === 2): ?>
  <h2>آدرس سایت و دیتابیس</h2>
  <form method="post" action="<?= $h($self) ?>" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="step" value="2">
    <label for="wwwroot">آدرس کلاسیار</label>
    <input id="wwwroot" name="wwwroot" type="url" class="ltr" required value="<?= $h($data['wwwroot']) ?>">
    <p class="hint">همان آدرسی که در مرورگر می‌بینید، بدون «/» آخر؛ مثل https://classyar.example.ir</p>
    <div class="row">
      <div><label for="dbhost">میزبان دیتابیس</label><input id="dbhost" name="dbhost" type="text" class="ltr" required value="<?= $h($data['dbhost']) ?>"></div>
      <div><label for="dbport">پورت</label><input id="dbport" name="dbport" type="number" class="ltr" required value="<?= $h($data['dbport']) ?>"></div>
    </div>
    <label for="dbname">نام دیتابیس</label>
    <input id="dbname" name="dbname" type="text" class="ltr" required value="<?= $h($data['dbname']) ?>">
    <p class="hint">دیتابیس باید از قبل در cPanel/phpMyAdmin ساخته شده باشد (کدگذاری utf8mb4_unicode_ci).</p>
    <div class="row">
      <div><label for="dbuser">کاربر دیتابیس</label><input id="dbuser" name="dbuser" type="text" class="ltr" required value="<?= $h($data['dbuser']) ?>"></div>
      <div><label for="dbpass">رمز دیتابیس</label><input id="dbpass" name="dbpass" type="password" class="ltr" value=""></div>
    </div>
    <div class="actions"><button type="submit">تست اتصال و ادامه</button><a href="<?= $h($self) ?>?step=1">بازگشت</a></div>
  </form>

<?php elseif ($step === 3): ?>
  <h2>اتصال به مودل</h2>
  <form method="post" action="<?= $h($self) ?>" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="step" value="3">
    <label for="mdl_url">آدرس مودل</label>
    <input id="mdl_url" name="mdl_url" type="url" class="ltr" required value="<?= $h($data['mdl_url']) ?>" placeholder="https://moodle.example.ir">
    <label for="mdl_token">توکن وب‌سرویس مودل</label>
    <input id="mdl_token" name="mdl_token" type="password" class="ltr" required value="<?= $h($data['mdl_token']) ?>">
    <p class="hint">مودل: Site administration ← Server ← Web services ← Manage tokens</p>
    <label class="check"><input type="checkbox" name="mdl_ssl" value="1" <?= !empty($data['mdl_ssl']) ? 'checked' : '' ?>> بررسی گواهی SSL مودل (توصیه می‌شود)</label>
    <label class="check"><input type="checkbox" name="mdl_skip" value="1"> بدون تست ادامه بده</label>

    <h2 style="margin-top:26px">ورود با LTI (می‌توانید بعداً کامل کنید)</h2>
    <p class="hint">این دو مقدار بعد از ساخت ابزار External tool در مودل به دست می‌آیند. اگر هنوز ابزار را نساخته‌اید، خالی بگذارید؛ در پایان راهنمای ساخت را می‌بینید.</p>
    <div class="row">
      <div><label for="lti_client">Client ID</label><input id="lti_client" name="lti_client" type="text" class="ltr" value="<?= $h($data['lti_client']) ?>"></div>
      <div><label for="lti_deployment">Deployment ID</label><input id="lti_deployment" name="lti_deployment" type="text" class="ltr" value="<?= $h($data['lti_deployment']) ?>"></div>
    </div>
    <div class="actions"><button type="submit">تست اتصال و ادامه</button><a href="<?= $h($self) ?>?step=2">بازگشت</a></div>
  </form>

<?php elseif ($step === 4): ?>
  <h2>مدیر اول سامانه</h2>
  <p class="sub">مدیر یکی از کاربران مودل است؛ با همان حساب از طریق مودل وارد می‌شود.</p>
  <form method="post" action="<?= $h($self) ?>" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="step" value="4">
    <label for="admin_username">نام کاربری مدیر در مودل</label>
    <input id="admin_username" name="admin_username" type="text" class="ltr" value="<?= $h($data['admin_username']) ?>">
    <p class="hint">مثلاً admin. کاربر در مودل جست‌وجو می‌شود.</p>
    <label for="admin_mdl_id">یا شناسه‌ی کاربر در مودل</label>
    <input id="admin_mdl_id" name="admin_mdl_id" type="number" class="ltr" value="<?= $h($data['admin_mdl_id_input']) ?>">
    <p class="hint">اگر هر دو را بنویسید شناسه اولویت دارد. مدیر پیش‌فرض مودل معمولاً شناسه‌ی ۲ دارد.</p>
    <div class="actions"><button type="submit">ادامه</button><a href="<?= $h($self) ?>?step=3">بازگشت</a></div>
  </form>

<?php elseif ($step === 5 && $result === null): ?>
  <h2>آماده‌ی نصب</h2>
  <dl>
    <dt>آدرس کلاسیار</dt><dd><code><?= $h($data['wwwroot']) ?></code></dd>
    <dt>دیتابیس</dt><dd><code><?= $h($data['dbuser'] . '@' . $data['dbhost'] . ' / ' . $data['dbname']) ?></code></dd>
    <dt>مودل</dt><dd><code><?= $h($data['mdl_url']) ?></code></dd>
    <dt>مدیر</dt><dd><?= $h($summary['admin']) ?></dd>
  </dl>
  <form method="post" action="<?= $h($self) ?>">
    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="step" value="5">
    <label for="site_name">نام مدرسه/سامانه (قابل تغییر در «تنظیمات»)</label>
    <input id="site_name" name="site_name" type="text" value="کلاسیار" maxlength="60">
    <div class="actions"><button type="submit">نصب</button><a href="<?= $h($self) ?>?step=4">بازگشت</a></div>
  </form>

<?php else: /* نتیجه‌ی نصب */ ?>
  <h2>نصب انجام شد 🎉</h2>
  <?php foreach ($result['log'] as $l): ?><div class="alert ok"><?= $h($l) ?></div><?php endforeach; ?>

  <?php if (!$result['config_written']): ?>
    <div class="alert warn">فایل <code style="display:inline">app/config.php</code> به‌صورت خودکار نوشته نشد (مجوز پوشه). متن زیر را با همین نام در پوشه‌ی app بسازید؛ بعد از آن نصب‌کننده غیرفعال می‌شود.</div>
    <textarea class="code" rows="16" readonly onclick="this.select()"><?= $h($result['config']) ?></textarea>
  <?php endif; ?>

  <h2 style="margin-top:22px">قدم بعدی: ابزار LTI در مودل</h2>
  <p class="sub">Site administration ← Plugins ← Activity modules ← External tool ← Manage tools ← configure a tool manually</p>
  <dl>
    <dt>Tool URL</dt><dd><code><?= $h($result['summary']['tool_url']) ?></code></dd>
    <dt>LTI version</dt><dd><code>LTI 1.3</code></dd>
    <dt>Public key type</dt><dd><code>RSA key</code></dd>
    <dt>Public key</dt><dd><textarea class="code" rows="5" readonly onclick="this.select()"><?= $h($result['summary']['public_key']) ?></textarea></dd>
    <dt>Initiate login URL</dt><dd><code><?= $h($result['summary']['login_url']) ?></code></dd>
    <dt>Redirection URI(s)</dt><dd><code><?= $h($result['summary']['launch_url']) ?></code></dd>
  </dl>
  <p class="hint">بقیه‌ی گزینه‌ها: Tool configuration usage = «Show in activity chooser and as a preconfigured tool»، Default launch container = «New window»، Services و Privacy همه بسته. بعد از ذخیره، Client ID و Deployment ID را در «تنظیمات ← اتصال‌ها» ببینید و در <code style="display:inline">app/config.php</code> (بخش $LTI) بنویسید.</p>
  <?php if (!$result['summary']['lti_ready']): ?><div class="alert warn">Client ID و Deployment ID هنوز خالی هستند؛ تا وارد نشوند ورود با LTI کار نمی‌کند.</div><?php endif; ?>
  <?php if ($result['config_written']): ?>
    <div class="actions"><a class="btn" href="<?= $h(rtrim($data['wwwroot'], '/')) ?>/login">رفتن به سامانه</a></div>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
