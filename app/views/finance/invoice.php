<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** نامهٔ مالی چاپی (A4). ورودی: $students، $intro، $payment، $signature */
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$para = fn($text) => nl2br($e($text));
$mult = Billing::multiplier();
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>فاکتور | <?= $e($CFG->sitename ?? '') ?></title>
<style>
    @page { size: A4; margin: 15mm; }
    body { margin: 0; font-family: "Vazirmatn", Tahoma, "Segoe UI", sans-serif; line-height: 2; color: #111; background: #fff; }
    .page { page-break-after: always; padding: 8mm 4mm; }
    .page:last-child { page-break-after: auto; }
    .center { text-align: center; }
    table { width: 100%; border-collapse: collapse; margin: 14px 0; }
    th, td { border: 1px solid #444; padding: 4px 10px; }
    th { background: #eee; }
    .num { text-align: center; white-space: nowrap; }
    .sign { float: left; text-align: center; margin-top: 16px; }
    @media screen { .page { max-width: 190mm; margin: 12px auto; border: 1px solid #ddd; } }
    @media screen and (max-width: 600px) { .page { margin: 0; border: 0; border-bottom: 1px solid #ddd; padding: 6mm 3mm; } th, td { padding: 4px 6px; font-size: 14px; } .sign { float: none; text-align: left; } }
    .empty { text-align: center; padding: 40px 12px; color: #555; }
</style>
</head>
<body>
<?php if (empty($students)): ?>
<p class="empty">فاکتوری برای چاپ وجود ندارد.</p>
<?php endif; ?>
<?php foreach ($students as $s): ?>
<section class="page">
    <div class="center">باسمه تعالی</div>
    <h3>ولیّ گرامی دانش‌آموز: <?= $e($s['name']) ?></h3>
    <p><?= $para($intro) ?></p>
    <table>
        <thead><tr><th class="num">#</th><th>شرح هزینه‌ها</th><th class="num">بها (تومان)</th></tr></thead>
        <tbody>
        <?php $n = 0; $sum = 0; foreach ($s['items'] as $it): if ($it['price'] <= 0) { continue; } $sum += $it['price']; ?>
            <tr><td class="num"><?= $e(Billing::fa(++$n)) ?></td><td><?= $e($it['name']) ?></td><td class="num"><?= $e(Billing::fa($it['price'] * $mult)) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th></th><th>جمع</th><th class="num"><?= $e(Billing::fa($sum * $mult)) ?></th></tr></tfoot>
    </table>
    <p><?= $para($payment) ?></p>
    <div class="sign"><?= $para($signature) ?></div>
    <div style="clear:both"></div>
</section>
<?php endforeach; ?>
<?php if (!empty($students)): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
