<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = $CFG->wwwroot . '/settings';
$csrf = '<input type="hidden" name="' . $e($csrfField) . '" value="' . $e($csrfToken) . '">';

$badge = fn(string $status) => [
    'ok'   => 'bg-emerald-100 text-emerald-800',
    'warn' => 'bg-amber-100 text-amber-800',
    'fail' => 'bg-rose-100 text-rose-800',
][$status] ?? 'bg-slate-100 text-slate-700';
$badgeText = ['ok' => 'سالم', 'warn' => 'هشدار', 'fail' => 'مشکل'];

$btn = 'cy-set-btn px-4 py-2 rounded-xl text-white text-sm transition hover:opacity-90';
$input = 'w-full rounded-xl border border-slate-200 bg-surface/80 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-400';

$msgClass = [
    'success' => 'bg-emerald-100 border-emerald-200 text-emerald-800',
    'warning' => 'bg-amber-100 border-amber-200 text-amber-800',
    'error'   => 'bg-rose-100 border-rose-200 text-rose-800',
][$messageType] ?? 'bg-slate-100 border-slate-200 text-slate-800';

/** جدول «مقدار برای کپی» */
$copyRow = function (string $label, string $value) use ($e) {
    echo '<div class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-3 py-2 border-b border-slate-100 last:border-0">';
    echo '<span class="sm:w-56 text-sm font-semibold text-slate-700">' . $e($label) . '</span>';
    echo '<code dir="ltr" class="flex-1 text-xs bg-slate-100 text-slate-800 rounded-lg px-2 py-1 break-all select-all">' . ($value === '' ? '—' : $e($value)) . '</code>';
    echo '</div>';
};
?>

<div class="max-w-5xl mx-auto px-4 py-8 space-y-6 cy-mgmt">
    <div class="rounded-3xl glass-card p-6 cy-sect">
        <h1 class="text-2xl font-bold mb-1">تنظیمات سامانه</h1>
        <p class="text-slate-600 text-sm">اسرار و مقدارهای مخصوص هر نصب (دیتابیس، توکن مودل، کلیدهای LTI) در <code>app/config.php</code> می‌مانند؛ بقیه‌ی تنظیمات از همین‌جا قابل تغییرند.</p>
    </div>

    <nav class="flex flex-wrap gap-2 cy-subnav" aria-label="بخش‌های تنظیمات">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= $e($base . '?tab=' . $key) ?>"
               class="px-4 py-2 rounded-xl text-sm<?= $key === $tab ? ' is-active' : ' bg-surface/70 text-slate-700 hover:bg-teal-50' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= $e($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($message)): ?>
        <div class="rounded-2xl border p-3 text-sm <?= $msgClass ?>" role="<?= ($messageType ?? '') === 'error' ? 'alert' : 'status' ?>"><?= $e($message) ?></div>
    <?php endif; ?>

    <?php if (!$canManage): ?>
        <div class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm">حالت راهنما: فقط مشاهده</div>
    <?php endif; ?>

<?php /* ---------------------------------------------------------------- عمومی / آموزشی */ ?>
<?php if ($tab === 'appearance') { require __DIR__ . '/appearance.php'; } ?>

<?php if (!empty($setup)): ?>
    <div class="cy-alert cy-alert-warn mb-4" role="status">
        <strong>راه‌اندازی کامل نیست.</strong> این موارد را در تنظیمات پر کنید:
        <?php foreach ($setup as $m): ?>
            <a class="underline mx-1" href="<?= $e($base) ?>?tab=<?= $e($m['tab']) ?>"><?= $e($m['label']) ?><?= $m['required'] ? '' : ' (اختیاری)' ?></a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($tab === 'general' || $tab === 'academic' || $tab === 'moodle' || $tab === 'finance'): ?>
    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" class="rounded-3xl glass-card p-6 cy-sect space-y-5">
        <?= $csrf ?>
        <input type="hidden" name="tab" value="<?= $e($tab) ?>">
        <input type="hidden" name="action" value="<?= $e($data['action']) ?>">

        <?php foreach ($data['fields'] as $f): ?>
            <div>
                <label class="block text-sm font-semibold mb-1" for="f-<?= $e($f['key']) ?>"><?= $e($f['label']) ?></label>
                <?php if (in_array($f['type'], ['levels', 'times', 'longtext', 'extras'], true)): ?>
                    <textarea id="f-<?= $e($f['key']) ?>" name="s[<?= $e($f['key']) ?>]" rows="<?= $f['type'] === 'times' ? 12 : ($f['type'] === 'levels' ? 8 : 4) ?>"
                              dir="<?= in_array($f['type'], ['times', 'extras'], true) ? 'ltr' : 'auto' ?>" class="<?= $input ?> <?= in_array($f['type'], ['longtext'], true) ? '' : 'font-mono' ?>"
                              <?= $canManage ? '' : 'readonly' ?>><?= $e($f['value']) ?></textarea>
                <?php elseif ($f['type'] === 'bool'): ?>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input id="f-<?= $e($f['key']) ?>" type="checkbox" name="s[<?= $e($f['key']) ?>]" value="1" <?= $f['value'] === '1' ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?>>
                        فعال
                    </label>
                <?php elseif ($f['type'] === 'secret'): ?>
                    <input id="f-<?= $e($f['key']) ?>" type="password" name="s[<?= $e($f['key']) ?>]" value="" dir="ltr" autocomplete="new-password"
                           placeholder="<?= $f['isSet'] ? '•••••••• (ذخیره شده؛ برای تغییر مقدار جدید وارد کنید)' : 'تنظیم نشده' ?>" class="<?= $input ?>" <?= $canManage ? '' : 'readonly' ?>>
                    <?php if ($f['isSet'] && $canManage): ?>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-600 mt-1"><input type="checkbox" name="clear[<?= $e($f['key']) ?>]" value="1"> پاک کردن مقدار ذخیره‌شده</label>
                    <?php endif; ?>
                <?php else: ?>
                    <input id="f-<?= $e($f['key']) ?>" name="s[<?= $e($f['key']) ?>]" value="<?= $e($f['value']) ?>"
                           <?= ($f['type'] === 'int' || !empty($f['ltr'])) ? 'dir="ltr"' : '' ?> <?= $f['type'] === 'int' ? 'inputmode="numeric"' : '' ?> class="<?= $input ?>"
                           <?= $canManage ? '' : 'readonly' ?>>
                <?php endif; ?>
                <?php if (!empty($f['help'])): ?><p class="text-xs text-slate-500 mt-1"><?= $e($f['help']) ?></p><?php endif; ?>
                <?php if (!empty($f['error'])): ?><p class="text-xs text-rose-700 mt-1"><?= $e($f['error']) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($canManage): ?>
            <button type="submit" class="<?= $btn ?> cy-grad-success">ذخیره‌ی تنظیمات</button>
        <?php endif; ?>
    </form>

    <?php if ($tab === 'moodle' && $canManage): ?>
        <div class="mt-6 p-4 rounded-2xl bg-surface/60">
            <h3 class="font-bold mb-1">تست اتصال</h3>
            <p class="text-sm text-slate-600 mb-2">بعد از ذخیره، اتصال وب‌سرویس مودل را بررسی کنید (در تب «اتصال‌ها» هم هست).</p>
            <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>">
                <?= $csrf ?>
                <input type="hidden" name="tab" value="moodle">
                <input type="hidden" name="action" value="test_moodle">
                <button type="submit" class="<?= $btn ?> cy-grad-info">تست اتصال به مودل</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'finance'): ?>
        <div class="mt-6 p-4 rounded-2xl bg-surface/60">
            <h3 class="font-bold mb-1">پیامک (sms.ir)</h3>
            <?php if ($data['smsReady']): ?>
                <p class="text-sm text-emerald-700 mb-2">کلید و خط پیامک تنظیم شده است.</p>
                <?php if ($canManage): ?>
                <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="tab" value="finance">
                    <input type="hidden" name="action" value="test_sms">
                    <button type="submit" class="<?= $btn ?> cy-grad-info">تست اتصال و اعتبار</button>
                </form>
                <?php endif; ?>
            <?php else: ?>
                <p class="text-sm text-amber-700">تنظیم نشده. «کلید API» و «شمارهٔ خط» را در فیلدهای بالا وارد و ذخیره کنید.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php /* ---------------------------------------------------------------- ورود */ ?>
<?php elseif ($tab === 'auth'): ?>
    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" class="rounded-3xl glass-card p-6 cy-sect space-y-4">
        <?= $csrf ?>
        <input type="hidden" name="tab" value="auth">
        <input type="hidden" name="action" value="save_auth">
        <h2 class="text-lg font-bold">روش‌های ورود</h2>
        <p class="text-sm text-slate-600">هر دو روش را می‌توان هم‌زمان فعال کرد. صفحه‌ی ورود: <code dir="ltr"><?= $e($data['loginUrl']) ?></code></p>

        <?php if ($data['forced']): ?>
            <div class="rounded-2xl border p-3 text-sm bg-amber-100 border-amber-200 text-amber-800">
                در <code>config.php</code> مقدار <code>$CFG-&gt;authmethods_force</code> تعیین شده و بر این انتخاب اولویت دارد؛ روش‌های فعال فعلی: <strong><?= $e(implode('، ', $data['methods'])) ?></strong>.
            </div>
        <?php endif; ?>

        <label class="flex items-start gap-3 p-3 rounded-2xl bg-surface/60">
            <input type="checkbox" name="m[]" value="lti" class="mt-1" <?= in_array('lti', $data['methods'], true) ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?>>
            <span>
                <span class="font-semibold">LTI 1.3 (کلیک روی لینک داخل مودل)</span>
                <span class="inline-block ml-2 px-2 py-0.5 rounded-lg text-xs <?= $data['ltiReady'] ? $badge('ok') : $badge('fail') ?>"><?= $data['ltiReady'] ? 'تنظیم‌شده' : 'Client ID / Deployment ID خالی است' ?></span>
                <span class="block text-sm text-slate-600">کاربری که داخل مودل وارد شده با یک کلیک وارد می‌شود؛ رمز به کلاسیار نمی‌رسد.</span>
            </span>
        </label>

        <label class="flex items-start gap-3 p-3 rounded-2xl bg-surface/60">
            <input type="checkbox" name="m[]" value="password" class="mt-1" <?= in_array('password', $data['methods'], true) ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?>>
            <span>
                <span class="font-semibold">نام کاربری و رمز مودل</span>
                <span class="inline-block ml-2 px-2 py-0.5 rounded-lg text-xs <?= $data['tokenSet'] ? $badge('ok') : $badge('fail') ?>"><?= $data['tokenSet'] ? 'توکن وب‌سرویس هست' : 'توکن وب‌سرویس تنظیم نشده' ?></span>
                <span class="block text-sm text-slate-600">همه‌ی کاربران مودل (بدون نیاز به ثبت‌نام در درس) می‌توانند از صفحه‌ی ورود وارد شوند. رمز فقط برای تأیید به مودل فرستاده می‌شود و ذخیره نمی‌شود. تلاش‌های ناموفق محدود می‌شود.</span>
                <?php if (!$data['https']): ?><span class="block text-sm text-rose-700"><?= icon('alert') ?> سایت روی HTTPS نیست؛ رمز بدون رمزگذاری ارسال می‌شود. حتماً HTTPS فعال کن.</span><?php endif; ?>
            </span>
        </label>

        <div class="p-3 rounded-2xl bg-surface/60">
            <label class="block font-semibold mb-1" for="login-timeout">مهلت ورود با رمز (ثانیه)</label>
            <input id="login-timeout" name="login_timeout" value="<?= $e($data['loginTimeout']) ?>" inputmode="numeric" dir="ltr" class="<?= $input ?> max-w-[8rem]" <?= $canManage ? '' : 'readonly' ?>>
            <p class="text-xs text-slate-500 mt-1"><?= $e($data['loginTimeoutHelp']) ?></p>
        </div>

        <?php if ($canManage): ?>
            <button type="submit" class="<?= $btn ?> cy-grad-success">ذخیره‌ی روش‌های ورود</button>
        <?php endif; ?>
        <p class="text-xs text-slate-500">اگر مدیر خودش را بیرون انداخت: در <code>app/config.php</code> بنویس <code dir="ltr">$CFG-&gt;authmethods_force = 'lti,password';</code> تا دوباره وارد شود؛ بعد خط را بردار.</p>
    </form>

    <?php if ($canManage): ?>
    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" autocomplete="off" class="rounded-3xl glass-card p-6 cy-sect space-y-3">
        <?= $csrf ?>
        <input type="hidden" name="tab" value="auth">
        <input type="hidden" name="action" value="test_password">
        <h2 class="text-lg font-bold">تست ورود با رمز</h2>
        <p class="text-sm text-slate-600">فقط می‌سنجد مودل رمز را می‌پذیرد یا نه (سرویس: <code dir="ltr"><?= $e($data['service']) ?></code>)؛ ورودی ساخته نمی‌شود و رمز ذخیره نمی‌شود. بهتر است با یک حساب آزمایشی تست کنی.</p>
        <div class="grid sm:grid-cols-2 gap-3">
            <input class="<?= $input ?>" name="test_user" placeholder="نام کاربری" dir="ltr" autocomplete="off">
            <input class="<?= $input ?>" name="test_pass" type="password" placeholder="رمز" dir="ltr" autocomplete="new-password">
        </div>
        <button class="<?= $btn ?> cy-grad-muted">تست</button>
    </form>
    <?php endif; ?>

<?php /* ---------------------------------------------------------------- اتصال‌ها */ ?>
<?php elseif ($tab === 'connections'): ?>
    <div class="rounded-3xl glass-card p-6 cy-sect">
        <h2 class="text-lg font-bold mb-3">وب‌سرویس مودل</h2>
        <?php $copyRow('آدرس مودل', $data['moodleUrl']); ?>
        <?php $copyRow('توکن وب‌سرویس', $data['tokenMasked']); ?>
        <?php $copyRow('بررسی گواهی SSL', $data['sslVerify'] ? 'روشن' : 'خاموش'); ?>
        <p class="text-xs text-slate-500 mt-3">این مقدارها در <code>app/config.php</code> (بخش <code>$MDL</code>) تغییر می‌کنند.</p>
        <?php if ($canManage): ?>
            <div class="mt-4 flex flex-wrap gap-3 cy-set-actions">
                <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>"><?= $csrf ?><input type="hidden" name="tab" value="connections"><input type="hidden" name="action" value="test_moodle">
                    <button class="<?= $btn ?> cy-grad-muted">تست اتصال مودل</button></form>
                <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>"><?= $csrf ?><input type="hidden" name="tab" value="connections"><input type="hidden" name="action" value="test_network">
                    <button class="<?= $btn ?> cy-grad-muted">تست کامل (مودل + LTI)</button></form>
            </div>
        <?php endif; ?>
        <?php if (!empty($network)): ?>
            <ul class="mt-4 space-y-2">
                <?php foreach ($network as $n): ?>
                    <li class="flex items-start gap-2 text-sm">
                        <span class="shrink-0 inline-flex px-2 py-0.5 rounded-full text-xs <?= $badge($n['status']) ?>"><?= $e($badgeText[$n['status']]) ?></span>
                        <span><strong><?= $e($n['label']) ?>:</strong> <?= $e($n['detail']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect">
        <h2 class="text-lg font-bold mb-1">ورود با LTI 1.3</h2>
        <p class="text-sm text-slate-600 mb-3">این مقدارها را در مودل وارد کنید: Site administration ← Plugins ← Activity modules ← External tool ← Manage tools.</p>
        <?php $copyRow('Tool URL', $data['toolUrl']); ?>
        <?php $copyRow('Initiate login URL', $data['loginUrl']); ?>
        <?php $copyRow('Redirection URI(s)', $data['launchUrl']); ?>
        <?php $copyRow('LTI version / Public key type', 'LTI 1.3 / RSA key'); ?>
        <div class="py-2">
            <span class="text-sm font-semibold text-slate-700">Public key</span>
            <textarea readonly rows="6" dir="ltr" class="<?= $input ?> font-mono text-xs mt-1" onclick="this.select()"><?= $e($data['publicKey']) ?></textarea>
        </div>
        <h3 class="text-sm font-bold mt-4 mb-1">مقدارهایی که مودل می‌دهد (در <code>app/config.php</code>، بخش <code>$LTI</code>)</h3>
        <?php $copyRow('Client ID', $data['clientId']); ?>
        <?php $copyRow('Deployment ID', $data['deploymentId']); ?>
        <?php $copyRow('ساخت خودکار دانش‌آموز', $data['autocreate'] ? 'روشن (هر کاربر مودل خودکار دانش‌آموز می‌شود)' : 'خاموش (فقط کاربران ثبت‌شده توسط مدیر)'); ?>
    </div>

<?php /* ---------------------------------------------------------------- آپدیت */ ?>
<?php elseif ($tab === 'updates'): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="rounded-3xl glass-card p-6 cy-sect">
            <h2 class="text-lg font-bold mb-3">نسخه‌ی نصب‌شده</h2>
            <div class="space-y-1 text-sm">
                <div><span class="font-semibold">نسخه:</span> <?= $e($data['localVersion']['version']) ?></div>
                <div><span class="font-semibold">بیلد:</span> <?= $e($data['localVersion']['build']) ?></div>
                <div><span class="font-semibold">توضیح:</span> <?= $e($data['localVersion']['note'] ?: '-') ?></div>
            </div>
        </div>
        <div class="rounded-3xl glass-card p-6 cy-sect">
            <h2 class="text-lg font-bold mb-3">نسخه‌ی مخزن</h2>
            <?php if (!empty($data['remoteVersion'])): ?>
                <div class="space-y-1 text-sm">
                    <div><span class="font-semibold">نسخه:</span> <?= $e($data['remoteVersion']['version']) ?></div>
                    <div><span class="font-semibold">بیلد:</span> <?= $e($data['remoteVersion']['build']) ?></div>
                    <div><span class="font-semibold">توضیح:</span> <?= $e($data['remoteVersion']['note'] ?: '-') ?></div>
                </div>
            <?php else: ?>
                <div class="text-sm text-slate-600"><?= $e($data['check']['message']) ?></div>
            <?php endif; ?>
            <p class="text-xs text-slate-500 mt-3">منبع: <code dir="ltr"><?= $e($data['repo']) ?></code></p>
            <?php if ($data['source'] === 'release' && $data['release']): ?>
                <p class="text-xs mt-2 flex flex-wrap items-center gap-2">
                    <span class="inline-flex px-2 py-0.5 rounded-full <?= $data['release']['has_checksum'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                        <?= $data['release']['has_checksum'] ? 'Release با checksum (SHA-256)' : 'Release بدون checksum؛ نصب رد می‌شود' ?>
                    </span>
                    <?php if ($data['release']['url'] !== ''): ?><a class="underline text-teal-700" dir="ltr" href="<?= $e($data['release']['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($data['release']['tag']) ?></a><?php endif; ?>
                </p>
            <?php elseif ($data['source'] === 'branch'): ?>
                <p class="text-xs mt-2"><span class="inline-flex px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Release منتشر نشده؛ نسخهٔ شاخه بدون checksum نصب می‌شود</span></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect space-y-4">
        <div>
            <span class="font-semibold text-sm">وضعیت:</span>
            <?php if (!$data['check']['ok']): ?>
                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-rose-100 text-rose-800">بررسی نشد</span>
            <?php elseif ($data['hasUpdate']): ?>
                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-amber-100 text-amber-800">نسخه‌ی جدید موجود است</span>
            <?php else: ?>
                <span class="inline-flex px-2 py-1 rounded-full text-xs bg-emerald-100 text-emerald-800">به‌روز است</span>
            <?php endif; ?>
        </div>

        <?php foreach ($data['preflight']['errors'] as $m): ?>
            <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm p-3"><?= $e($m) ?></div>
        <?php endforeach; ?>
        <?php foreach ($data['preflight']['warnings'] as $m): ?>
            <div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm p-3"><?= $e($m) ?></div>
        <?php endforeach; ?>

        <?php if ($data['maintenance']): ?>
            <div class="cy-note cy-note-warn" role="status">
                حالت تعمیر روشن است (<?= $data['maintenance']['kind'] === 'update' ? 'هنگام آپدیت' : 'دستی' ?>) تا ساعت <span dir="ltr"><?= $e(date('H:i', (int)$data['maintenance']['until'])) ?></span>؛ کاربران عادی صفحهٔ ۵۰۳ می‌بینند.
            </div>
        <?php endif; ?>
        <?php if ($data['probation']): ?>
            <div class="cy-note cy-note-ok" role="status">
                دورهٔ آزمایشیِ نسخهٔ <span dir="ltr"><?= $e($data['probation']['to']) ?></span>: تا <?= (int)ceil($data['probation']['left'] / 60) ?> دقیقهٔ دیگر، اگر ۳ خطای بحرانی رخ دهد فایل‌ها خودکار به نسخهٔ <span dir="ltr"><?= $e($data['probation']['from']) ?></span> برمی‌گردند.
            </div>
        <?php endif; ?>
        <?php if ($data['autoRollback']): ?>
            <div class="cy-note cy-note-bad" role="alert">
                نسخهٔ <span dir="ltr"><?= $e($data['autoRollback']['to']) ?></span> به‌خاطر خطاهای بحرانی خودکار به <span dir="ltr"><?= $e($data['autoRollback']['from']) ?></span> برگشت<?= $data['autoRollback']['reason'] !== '' ? ': ' : '' ?><span dir="auto"><?= $e($data['autoRollback']['reason']) ?></span>.
                لاگ آپدیت را ببین؛ دیتابیس برنگشته است (پشتیبان «پیش از آپدیت» در صفحهٔ «پشتیبان‌ها» هست).
            </div>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <div class="flex flex-wrap gap-3 cy-set-actions">
                <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>"><?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="check_update">
                    <button class="<?= $btn ?> cy-grad-muted">بررسی آپدیت</button></form>
                <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" data-confirm="آپدیت نصب شود؟ سایت چند لحظه در حالت تعمیر می‌رود؛ از دیتابیس و فایل‌های تغییرکرده پشتیبان گرفته می‌شود و اگر چیزی خراب شود خودکار برمی‌گردد.">
                    <?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="install_update">
                    <button class="<?= $btn ?> cy-grad-success disabled:opacity-50" <?= ($data['hasUpdate'] && !$data['preflight']['errors']) ? '' : 'disabled' ?>>نصب آپدیت</button></form>
                <?php if ($data['backup']): ?>
                    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" data-confirm="به نسخه‌ی <?= $e($data['backup']['from']) ?> برگردد؟ (دیتابیس برنمی‌گردد)">
                        <?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="rollback_update">
                        <button class="<?= $btn ?> cy-grad-danger">بازگشت به نسخه‌ی <?= $e($data['backup']['from']) ?></button></form>
                <?php endif; ?>
                <?php if ($data['maintenance']): ?>
                    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>"><?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="maintenance_off">
                        <button class="<?= $btn ?> cy-grad-info">خاموش‌کردن حالت تعمیر</button></form>
                <?php else: ?>
                    <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" data-confirm="حالت تعمیر برای یک ساعت روشن شود؟ فقط مدیر می‌تواند وارد سایت شود و بقیه صفحهٔ ۵۰۳ می‌بینند.">
                        <?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="maintenance_on">
                        <button class="<?= $btn ?> cy-grad-muted">روشن‌کردن حالت تعمیر</button></form>
                <?php endif; ?>
            </div>

            <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" enctype="multipart/form-data" class="pt-4 border-t border-slate-200 space-y-2"
                  data-confirm="نسخه‌ی داخل این فایل نصب شود؟">
                <?= $csrf ?><input type="hidden" name="tab" value="updates"><input type="hidden" name="action" value="upload_update">
                <label class="block text-sm font-semibold">آپدیت دستی با فایل zip</label>
                <p class="text-xs text-slate-500">اگر سرور به گیت‌هاب دسترسی ندارد: zip نسخه را از گیت‌هاب (Code ← Download ZIP) بگیر و اینجا آپلود کن (حداکثر <?= $e($data['uploadMax']) ?>).</p>
                <div class="flex flex-wrap gap-3 items-center">
                    <input type="file" name="package" accept=".zip" class="text-sm" required>
                    <input type="text" name="expected_sha256" dir="ltr" maxlength="64" placeholder="SHA-256 (اختیاری)" class="rounded-xl border border-slate-200 px-3 py-2 bg-surface/80 text-xs w-72" autocomplete="off">
                    <button class="<?= $btn ?> cy-grad-muted">آپلود و نصب</button>
                </div>
                <p class="text-xs text-slate-500">اگر مقدار SHA-256 فایل (از صفحهٔ Release یا فایل <code>.sha256</code>) را وارد کنی، فقط در صورت یکی‌بودن نصب می‌شود.</p>
            </form>
        <?php endif; ?>

        <div class="text-xs text-slate-500 pt-2 border-t border-slate-200">
            هنگام آپدیت دست‌نخورده می‌مانند: <code>app/config.php</code> و پوشه‌ی <code>data/</code>.
            ساختار دیتابیس بعد از آپدیت خودکار به‌روز می‌شود.
        </div>
        <?php if ($canManage && $data['updateLog']): ?>
            <pre dir="ltr" class="text-xs bg-slate-100 rounded-xl p-3 overflow-x-auto"><?= $e(implode("\n", $data['updateLog'])) ?></pre>
        <?php endif; ?>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect mt-6">
        <h2 class="text-lg font-bold mb-3">تغییرات نسخه‌ها</h2>
        <?php if ($data['hasUpdate']): ?>
            <h3 class="text-sm font-semibold mb-2">در نسخهٔ جدید (<span dir="ltr"><?= $e($data['remoteVersion']['version'] ?? '') ?></span>)</h3>
            <?php if ($data['changelogPending']): ?>
                <?php foreach ($data['changelogPending'] as $i => $sec): ?>
                    <details class="mb-2" <?= $i === 0 ? 'open' : '' ?>>
                        <summary class="cursor-pointer font-semibold text-sm"><span dir="ltr"><?= $e($sec['version']) ?></span><?= $sec['date'] ? ' — <span dir="ltr">' . $e($sec['date']) . '</span>' : '' ?></summary>
                        <div class="cy-changelog mt-1"><?= Changelog::html($sec['body']) ?></div>
                    </details>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="text-xs text-slate-500 mb-2">فهرست تغییرات این نسخه در دسترس نبود (گیت‌هاب پاسخ نداد).</p>
            <?php endif; ?>
        <?php endif; ?>
        <h3 class="text-sm font-semibold mb-2 mt-3">در نسخهٔ نصب‌شده (<span dir="ltr"><?= $e($data['localVersion']['version']) ?></span>)</h3>
        <?php if ($data['changelogCurrent']): ?>
            <?php foreach ($data['changelogCurrent'] as $sec): ?>
                <details>
                    <summary class="cursor-pointer font-semibold text-sm"><span dir="ltr"><?= $e($sec['version']) ?></span><?= $sec['date'] ? ' — <span dir="ltr">' . $e($sec['date']) . '</span>' : '' ?></summary>
                    <div class="cy-changelog mt-1"><?= Changelog::html($sec['body']) ?></div>
                </details>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="text-xs text-slate-500">فایل CHANGELOG.md پیدا نشد.</p>
        <?php endif; ?>
    </div>

<?php /* ---------------------------------------------------------------- سلامت سامانه */ ?>
<?php elseif ($tab === 'system'): ?>
    <div class="rounded-3xl glass-card p-6 cy-sect">
        <h2 class="text-lg font-bold mb-3">بررسی سلامت</h2>
        <?php if (Auth::can('health.view')): ?>
            <p class="text-xs text-slate-500 mb-3">نسخهٔ کامل (مجوزها، منابع، پشتیبان‌ها و فیلتر لاگ‌ها) در <a class="underline text-teal-700" href="<?= $e($CFG->wwwroot) ?>/health">صفحهٔ «سلامت سامانه»</a> است.</p>
        <?php endif; ?>
        <?php if (empty($data['health'])): ?>
            <div class="cy-empty-state"><b>موردی برای بررسی وجود ندارد.</b><span>نتیجه بررسی‌ها اینجا نمایش داده می‌شود.</span></div>
        <?php endif; ?>
        <ul class="divide-y divide-slate-100">
            <?php foreach ($data['health'] as $h): ?>
                <li class="py-3 flex flex-wrap items-start gap-3">
                    <span class="shrink-0 inline-flex px-2 py-0.5 rounded-full text-xs <?= $badge($h['status']) ?>"><?= $e($badgeText[$h['status']]) ?></span>
                    <div class="flex-1 min-w-[12rem]">
                        <div class="text-sm font-semibold"><?= $e($h['label']) ?></div>
                        <?php if ($h['detail'] !== ''): ?><div class="text-xs text-slate-600 mt-0.5"><?= $e($h['detail']) ?></div><?php endif; ?>
                    </div>
                    <?php if ($canManage && !empty($h['fix'])): ?>
                        <form method="post" action="<?= $e($base . '?tab=' . $tab) ?>" data-confirm="این مشکل تعمیر شود؟ (پیشنهاد: قبلش از دیتابیس بکاپ بگیر)">
                            <?= $csrf ?><input type="hidden" name="tab" value="system"><input type="hidden" name="action" value="health_fix"><input type="hidden" name="fix" value="<?= $e($h['fix']) ?>">
                            <button class="<?= $btn ?> cy-grad-success">تعمیر</button></form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="rounded-3xl glass-card p-6 cy-sect">
        <h2 class="text-lg font-bold mb-3">اطلاعات سامانه</h2>
        <?php foreach ($data['info'] as $k => $v) { $copyRow($k, (string)$v); } ?>
    </div>

    <?php if ($canManage): ?>
        <div class="rounded-3xl glass-card p-6 cy-sect">
            <h2 class="text-lg font-bold mb-3">آخرین خطاهای سرور</h2>
            <?php if ($data['logTail']): ?>
                <pre dir="ltr" class="text-xs bg-slate-100 rounded-xl p-3 overflow-x-auto whitespace-pre-wrap"><?= $e(implode("\n", $data['logTail'])) ?></pre>
            <?php else: ?>
                <div class="cy-empty-state"><b>خطایی ثبت نشده است.</b><span>خطاهای جدید سرور اینجا نمایش داده می‌شود.</span></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
