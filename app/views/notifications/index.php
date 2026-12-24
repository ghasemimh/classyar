<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
$action = rtrim((string)$CFG->wwwroot, '/') . '/notifications/send';
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="cy-notif-page cy-mgmt">
    <?php if ($canSend): ?>
    <form method="post" action="<?= e($action) ?>" class="cy-card cy-card-pad cy-notif-form" data-confirm="این اعلان ارسال شود؟">
        <?= Csrf::field() ?>
        <h2>ارسال اعلان</h2>
        <label class="cy-label">گیرنده
            <select name="audience" class="cy-input" data-audience>
                <option value="all">همه</option>
                <option value="role">یک نقش</option>
                <option value="user">یک کاربر</option>
            </select>
        </label>
        <label class="cy-label" data-for="role" hidden>نقش
            <select name="role" class="cy-input">
                <?php foreach (Permissions::ROLE_LABELS as $r => $label): ?><option value="<?= e($r) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="cy-label" data-for="user" hidden>کاربر
            <input name="user" class="cy-input" list="cyRecipients" autocomplete="off" placeholder="نام را بنویسید و انتخاب کنید">
        </label>
        <datalist id="cyRecipients">
            <?php foreach ($recipients as $u): ?><option value="<?= e((($u['fullname'] ?? '') ?: 'کاربر') . ' — ' . (Permissions::ROLE_LABELS[$u['role']] ?? $u['role']) . ' #' . (int)$u['id']) ?>"></option><?php endforeach; ?>
        </datalist>
        <label class="cy-label">عنوان<input name="title" class="cy-input" maxlength="190" required></label>
        <label class="cy-label">متن<textarea name="body" class="cy-input" rows="3" maxlength="4000"></textarea></label>
        <label class="cy-label">پیوند داخلی (اختیاری)<input name="link" class="cy-input" dir="ltr" maxlength="255" placeholder="enroll"></label>
        <label class="cy-label">اعتبار به روز (خالی = بدون انقضا)<input name="days" type="number" min="1" max="365" class="cy-input"></label>
        <button type="submit" class="cy-btn cy-grad-success">ارسال</button>
    </form>
    <?php endif; ?>
    <section class="cy-card cy-card-pad">
        <div class="cy-notif-head"><h2>اعلان‌های من</h2><button type="button" class="cy-btn cy-btn-ghost" data-notif-all>همه خوانده شد</button></div>
        <div data-notif-list="page"></div>
        <button type="button" class="cy-btn cy-btn-ghost cy-btn-block" data-notif-more hidden>بیشتر</button>
    </section>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
