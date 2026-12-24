<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../layouts/header.php';
?>
<div class="cy-mgmt">
<?php if ($blocked !== ''): ?>
    <div class="cy-card cy-card-pad cy-msg-blocked"><?= e($blocked) ?></div>
<?php else: ?>
    <div class="cy-msg" data-messages data-with="<?= (int)$with ?>">
        <aside class="cy-card cy-msg-side">
            <input class="cy-input" list="cyContacts" autocomplete="off" placeholder="پیام تازه: نام گیرنده…" aria-label="گیرندهٔ پیام تازه" data-msg-new>
            <datalist id="cyContacts">
                <?php foreach ($contacts as $u): ?><option value="<?= e((($u['fullname'] ?? '') ?: 'کاربر') . ' — ' . (Permissions::ROLE_LABELS[$u['role']] ?? $u['role']) . ' #' . (int)$u['id']) ?>"></option><?php endforeach; ?>
            </datalist>
            <div class="cy-msg-convs" data-msg-convs></div>
        </aside>
        <section class="cy-card cy-msg-chat">
            <div class="cy-msg-head">
                <button type="button" class="cy-iconbtn cy-msg-back" data-msg-back>بازگشت</button>
                <b data-msg-name>یک گفتگو را انتخاب کنید</b>
            </div>
            <div class="cy-msg-body" data-msg-body aria-live="polite"></div>
            <div class="cy-msg-compose" data-msg-compose hidden>
                <textarea class="cy-input" rows="2" maxlength="2000" placeholder="پیام خود را بنویسید…" aria-label="متن پیام" data-msg-text></textarea>
                <button type="button" class="cy-btn cy-grad-success" data-msg-send>ارسال</button>
            </div>
        </section>
    </div>
    <script defer src="<?= e($CFG->assets) ?>/js/messages.js?v=<?= (string)@filemtime(__DIR__ . '/../assets/js/messages.js') ?>"></script>
<?php endif; ?>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
