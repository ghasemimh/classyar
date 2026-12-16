<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
global $CFG;
$__ft = trim((string)Setting::get('Footer Text'));
$__bot = [];
foreach (($navFlat ?? []) as $__n) {
    if (count($__bot) < 4) { $__bot[] = $__n; }
}
?>
    </main>
    <footer class="cy-footer"><?= $__ft !== '' ? e($__ft) : 'تمامی حقوق محفوظ است © ' . date('Y') . ' | ' . e((string)$CFG->sitename) ?></footer>
</div>
</div>
<?php if (($userRole ?? 'guest') !== 'guest' && $__bot): ?>
<nav class="cy-bottombar" aria-label="دسترسی سریع">
    <?php foreach ($__bot as $__n): ?><a class="<?= !empty($__n['active']) ? 'is-active' : '' ?>" href="<?= e($__n['u']) ?>"><?= icon($__n['i']) ?><span><?= e(mb_strimwidth($__n['t'], 0, 14, '…')) ?></span></a><?php endforeach; ?>
    <button type="button" data-drawer><?= icon('menu') ?><span>منو</span></button>
</nav>
<?php endif; ?>
<div class="cy-toasts" id="cyToasts" aria-live="polite"></div>

</body>
</html>
