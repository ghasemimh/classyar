<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

global $CFG, $MDL, $MSG;
require_once __DIR__ . '/../../models/term.php';
require_once __DIR__ . '/../../services/flash.php';
require_once __DIR__ . '/../../services/csrf.php';
require_once __DIR__ . '/../../services/flash.php';
require_once __DIR__ . '/../../services/theme.php';
require_once __DIR__ . '/../../services/nav.php';
require_once __DIR__ . '/../../services/tourState.php';
require_once __DIR__ . '/../../core/ui.php';

$msg = $msg ?? null;
$subtitle = $subtitle ?? $CFG->sitedescription;

$userRole = $_SESSION['USER']->role ?? 'guest';
$currentUserName = $_SESSION['USER']->fullname ?? 'کاربر مهمان';
$currentUserImage = trim((string)($_SESSION['USER']->profileimage ?? ''));
if ($currentUserImage === '') {
    $currentUserImage = ($CFG->assets . '/images/site-icon.png' . '?v=' . (int)@filemtime(__DIR__ . '/../assets/images/site-icon.png'));
}
$logoLightUrl = $CFG->assets . '/images/logo-light.png';
$logoDarkUrl = $CFG->assets . '/images/logo-dark.png';
$siteIconBaseUrl = !empty($CFG->siteiconurl) ? (string)$CFG->siteiconurl : ($CFG->assets . '/images/site-icon.png');
$siteIconVersion = (string)@filemtime(__DIR__ . '/../assets/images/site-icon.png');
if ($siteIconVersion === '' || $siteIconVersion === '0') {
    $siteIconVersion = (string)time();
}
$siteIconUrl = $siteIconBaseUrl . (str_contains($siteIconBaseUrl, '?') ? '&' : '?') . 'v=' . $siteIconVersion;
$siteIconIcoVersion = (string)@filemtime(__DIR__ . '/../assets/images/favicon.ico');
if ($siteIconIcoVersion === '' || $siteIconIcoVersion === '0') {
    $siteIconIcoVersion = $siteIconVersion;
}
$siteIconIcoUrl = $CFG->assets . '/images/favicon.ico?v=' . $siteIconIcoVersion;
$termOptions = [];
$effectiveTerm = null;
$isTermOverridden = false;
$effectiveTermName = null;
$csrfToken = Csrf::token();
$csrfField = Csrf::fieldName();
try {
    $termContext = Term::getContextInfo();
    $effectiveTerm = $termContext['effective_term'] ?? null;
    $isTermOverridden = !empty($termContext['is_overridden']);
    $effectiveTermName = is_array($effectiveTerm) ? (string)($effectiveTerm['name'] ?? '') : null;
    $termOptions = $termContext['options'] ?? (Term::getTerm(mode: 'all') ?: []);
} catch (Throwable $e) {
    $termOptions = [];
    $effectiveTerm = null;
    $isTermOverridden = false;
    $effectiveTermName = null;
}

$ui = Theme::resolve();
$brand = Theme::brand();
$siteName = (string)($CFG->sitename ?? 'کلاسیار');
$navGroups = Nav::groups();
$navFlat = Nav::flat($navGroups);
$roleLabel = Nav::ROLE_LABELS[$userRole] ?? '';
$banner = Theme::banner($userRole);
$__flash = class_exists('Flash', false) ? Flash::get() : null;
$flashItems = [];
if (is_array($__flash) && !empty($__flash['message'])) {
    $__t = (string)($__flash['type'] ?? 'info');
    $flashItems[] = ['message' => (string)$__flash['message'], 'type' => $__t === 'warning' ? 'warn' : $__t];
}
$cyJs = [
    'base' => rtrim((string)$CFG->wwwroot, '/'),
    'assets' => (string)$CFG->assets,
    'csrf' => ['field' => $csrfField, 'token' => $csrfToken],
    'user' => ['id' => (int)($_SESSION['USER']->id ?? 0), 'role' => $userRole, 'name' => $currentUserName],
    'prefs' => $ui,
    'nav' => array_map(fn($n) => ['t' => $n['t'], 'u' => $n['u'], 'i' => $n['i'], 'g' => $n['g'], 'k' => $n['k']], $navFlat),
    'flash' => $flashItems,
    'tour' => TourState::shouldShow((int)($_SESSION['USER']->id ?? 0)),
];
$themeColor = (isset($ui['accent']) && preg_match('/^#[0-9a-f]{6}$/i', (string)$ui['accent'])) ? (string)$ui['accent'] : '#0d9488';
$__jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" <?= Theme::htmlAttrs($ui) ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($CFG->sitetitle . ' | ' . $subtitle) ?></title>
    <meta name="description" content="<?= e($subtitle) ?>">
    <meta name="theme-color" content="<?= e($themeColor) ?>">
    <link rel="manifest" href="<?= e($CFG->assets) ?>/manifest.webmanifest?v=<?= (int)@filemtime(__DIR__ . '/../assets/manifest.webmanifest') ?>">
    <link rel="apple-touch-icon" href="<?= e($CFG->assets) ?>/images/icon-192.png?v=<?= (int)@filemtime(__DIR__ . '/../assets/images/icon-192.png') ?>">
    <link rel="icon" href="<?= e($brand['favicon']) ?>">
    <?php include __DIR__ . '/assets_head.php'; ?>
    <?php include __DIR__ . '/theme_init.php'; ?>
    <link rel="stylesheet" href="<?= e($CFG->assets) ?>/css/jalalidatepicker.min.css">
    <script>window.CY = <?= json_encode($cyJs, $__jsonFlags) ?>;window.CSRF_FIELD = window.CY.csrf.field;window.CSRF_TOKEN = window.CY.csrf.token;</script>
    <script src="<?= e($CFG->assets) ?>/js/jquery-3.7.1.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/jquery-3.7.1.js') ?>"></script>
    <script>if (window.jQuery) { jQuery.ajaxPrefilter(function (o, orig, xhr) { var t = (o.type || o.method || 'GET').toUpperCase(); if (t !== 'GET' && t !== 'HEAD' && !o.crossDomain) { xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN); } }); }</script>
    <script src="<?= e($CFG->assets) ?>/js/jalalidatepicker.min.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/jalalidatepicker.min.js') ?>"></script>
    <script src="<?= e($CFG->assets) ?>/js/ui.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/ui.js') ?>"></script>
    <link rel="stylesheet" href="<?= e($CFG->assets) ?>/css/notifications.css?v=<?= (string)@filemtime(__DIR__ . '/../assets/css/notifications.css') ?>">
    <link rel="stylesheet" href="<?= e($CFG->assets) ?>/css/messages.css?v=<?= (string)@filemtime(__DIR__ . '/../assets/css/messages.css') ?>">
    <link rel="stylesheet" href="<?= e($CFG->assets) ?>/css/tour.css?v=<?= (string)@filemtime(__DIR__ . '/../assets/css/tour.css') ?>">
    <script defer src="<?= e($CFG->assets) ?>/js/tour.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/tour.js') ?>"></script>
    <script defer src="<?= e($CFG->assets) ?>/js/notifications.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/notifications.js') ?>"></script>
    <?php if ($userRole !== 'guest'): ?><script defer src="<?= e($CFG->assets) ?>/js/msgdock.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/msgdock.js') ?>"></script><?php endif; ?>
</head>
<body class="cy-body">
<?php include __DIR__ . '/icons.php'; ?>
<div class="cy-bg" aria-hidden="true"></div>
<div class="cy-progress" id="cyProgress" aria-hidden="true"><i></i></div>
<div class="cy-loader" id="cyLoader" hidden aria-hidden="true"><span class="cy-spin"></span></div>
<div class="cy-shell">
<?php if ($userRole !== 'guest'): ?>
    <aside class="cy-sidebar" id="cySidebar" aria-label="منوی اصلی">
        <a class="cy-brand" href="<?= e($CFG->wwwroot) ?>/">
            <img class="logo-light" src="<?= e($brand['logo']) ?>" alt="">
            <img class="logo-dark" src="<?= e($brand['logo_dark']) ?>" alt="">
            <span><?= e($siteName) ?><small><?= e($roleLabel) ?></small></span>
        </a>
        <nav class="cy-nav">
            <?php foreach ($navGroups as $__gi => $__g): $__on = (bool)array_filter($__g['items'], fn($__x) => !empty($__x['active'])); ?>
                <div class="cy-nav-group<?= $__on ? ' has-active' : '' ?>" data-group="<?= e($__g['title']) ?>">
                    <?php if ($__g['title'] !== ''): ?><button type="button" class="cy-nav-title" data-navgroup aria-expanded="true" aria-controls="cyNavG<?= (int)$__gi ?>"><span><?= e($__g['title']) ?></span><?= icon('chevron-down') ?></button><?php endif; ?>
                    <div class="cy-nav-items" id="cyNavG<?= (int)$__gi ?>">
                        <?php foreach ($__g['items'] as $__i): ?>
                            <a class="cy-nav-item<?= $__i['active'] ? ' is-active' : '' ?>" href="<?= e($__i['u']) ?>" <?= $__i['active'] ? 'aria-current="page"' : '' ?> title="<?= e($__i['t']) ?>"><?= icon($__i['i']) ?><span><?= e($__i['t']) ?></span></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="cy-side-foot">
            <img class="cy-avatar" src="<?= e($currentUserImage) ?>" alt="">
            <div class="cy-side-user"><b><?= e($currentUserName) ?></b><span><?= e($roleLabel) ?></span></div>
            <button type="button" class="cy-iconbtn" data-collapse title="جمع کردن منو (B)" aria-label="جمع کردن منو" aria-expanded="true"><?= icon('chevron-down') ?></button>
        </div>
    </aside>
    <div class="cy-scrim"></div>
<?php endif; ?>
<div class="cy-content">
    <header class="cy-topbar">
        <?php if ($userRole !== 'guest'): ?><button type="button" class="cy-iconbtn" id="cyBurger" aria-label="منو"><?= icon('menu') ?></button><?php else: ?>
        <a class="cy-brand" href="<?= e($CFG->wwwroot) ?>/"><img class="logo-light" src="<?= e($brand['logo']) ?>" alt=""><img class="logo-dark" src="<?= e($brand['logo_dark']) ?>" alt=""><span><?= e($siteName) ?></span></a>
        <?php endif; ?>
        <h1 class="cy-page-title"><?= e($subtitle) ?></h1>
        <span class="cy-spacer"></span>
        <?php if ($userRole !== 'guest'): ?>
            <button type="button" class="cy-iconbtn cy-search-btn" data-open-palette aria-label="جستجو و پالت فرمان"><span class="cy-search-in"><?= icon('search') ?><span class="cy-lbl">جستجو…</span></span><span class="cy-kbd">Ctrl K</span></button>
            <?php if (!empty($termOptions)): ?>
                <form method="post" action="<?= e($CFG->wwwroot) ?>/term/context/0" class="cy-term">
                    <input type="hidden" name="<?= e($csrfField) ?>" value="<?= e($csrfToken) ?>">
                    <select name="term_id" aria-label="ترم" onchange="this.form.action='<?= e($CFG->wwwroot) ?>/term/context/' + (this.value || 0); this.form.submit();">
                        <?php foreach ($termOptions as $__t): $__tid = (int)($__t['id'] ?? 0); ?>
                            <option value="<?= $__tid ?>" <?= $__tid === (int)($effectiveTerm['id'] ?? 0) ? 'selected' : '' ?>><?= e((string)($__t['name'] ?? ('ترم #' . $__tid))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php if ($isTermOverridden): ?>
                    <form method="post" action="<?= e($CFG->wwwroot) ?>/term/context/reset" class="cy-term">
                        <input type="hidden" name="<?= e($csrfField) ?>" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="cy-iconbtn" title="برگشت به ترم فعال"><?= icon('refresh') ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
        <button type="button" class="theme-toggle" aria-label="حالت نمایش"><?= icon('monitor') ?><span class="cy-lbl">خودکار</span></button>
        <?php if ($userRole !== 'guest'): ?>
            <a class="cy-iconbtn cy-msg-link" href="<?= e($CFG->wwwroot) ?>/messages" data-msg-open aria-label="پیام‌ها" title="پیام‌ها"><?= icon('chat') ?><span class="cy-notif-count" data-msg-count hidden></span></a>
            <div class="cy-dd cy-notif">
                <button type="button" class="cy-iconbtn" data-dd data-notif-bell aria-haspopup="true" aria-label="اعلان‌ها"><?= icon('bell') ?><span class="cy-notif-count" data-notif-count hidden></span></button>
                <div class="cy-dd-menu">
                    <div class="cy-notif-head"><h2>اعلان‌ها</h2><button type="button" data-notif-all>همه خوانده شد</button></div>
                    <div data-notif-list="menu"></div>
                    <div class="cy-notif-foot"><a href="<?= e($CFG->wwwroot) ?>/notifications">همهٔ اعلان‌ها</a></div>
                </div>
            </div>
            <div class="cy-dd">
                <button type="button" class="cy-iconbtn" data-dd aria-haspopup="true" aria-label="منوی کاربر"><img class="cy-avatar cy-avatar-sm" src="<?= e($currentUserImage) ?>" alt=""><?= icon('chevron-down') ?></button>
                <div class="cy-dd-menu" role="menu">
                    <div class="cy-dd-head"><b><?= e($currentUserName) ?></b><span><?= e($roleLabel) ?></span></div>
                    <div class="cy-dd-sep"></div>
                    <a href="<?= e($CFG->wwwroot) ?>/appearance"><?= icon('palette') ?>ظاهر من</a>
                    <?php if (Auth::can('settings.view')): ?><a href="<?= e($CFG->wwwroot) ?>/settings"><?= icon('settings') ?>تنظیمات</a><?php endif; ?>
                    <button type="button" data-open-palette><?= icon('command') ?>پالت فرمان</button>
                    <button type="button" data-tour-start><?= icon('help') ?>مشاهدهٔ دوبارهٔ راهنما</button>
                    <div class="cy-dd-sep"></div>
                    <form method="post" action="<?= e($CFG->wwwroot) ?>/logout"><input type="hidden" name="<?= e($csrfField) ?>" value="<?= e($csrfToken) ?>"><button type="submit"><?= icon('logout') ?>خروج</button></form>
                </div>
            </div>
        <?php else: ?>
            <a class="cy-btn cy-grad-success" href="<?= e($MDL->wwwroot) ?>/login">ورود</a>
        <?php endif; ?>
    </header>
    <?php if (class_exists('Impersonation', false) && Impersonation::active()): ?>
        <div class="cy-impersonate" role="alert">
            <span>شما (<?= e(Impersonation::actorName()) ?>) اکنون به‌جای <b><?= e($currentUserName) ?></b> (<?= e($roleLabel) ?>) کار می‌کنید.</span>
            <form method="post" action="<?= e($CFG->wwwroot) ?>/impersonate/stop">
                <input type="hidden" name="<?= e($csrfField) ?>" value="<?= e($csrfToken) ?>">
                <button type="submit">بازگشت به حساب مدیر</button>
            </form>
        </div>
    <?php endif; ?>
    <?php if ($banner): ?><div class="cy-banner <?= e($banner['type']) ?>" role="status"><?= icon('bell') ?><span><?= e($banner['text']) ?></span></div><?php endif; ?>
    <main class="cy-main" id="main">
