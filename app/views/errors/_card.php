<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** کارت یکسان خطاهای داخل برنامه (۴۰۰/۴۰۳/۴۰۴). ورودی: $errCode، $errText. */
global $CFG;
?>
<div class="flex items-center justify-center px-4 py-10 min-h-[80vh]">
    <div class="rounded-3xl shadow-2xl p-10 max-w-md text-center glass-card">
        <h1 class="cy-error-code"><?= (int)$errCode ?></h1>
        <p class="text-slate-700 text-lg mb-6"><?= htmlspecialchars((string)$errText, ENT_QUOTES, 'UTF-8') ?></p>
        <a href="<?= htmlspecialchars((string)$CFG->wwwroot, ENT_QUOTES, 'UTF-8') ?>" class="inline-block px-8 py-3 rounded-2xl cy-grad-success text-white font-bold hover:opacity-90 transition">
            بازگشت به صفحه اصلی
        </a>
    </div>
</div>
