<?php
defined('CLASSYAR_APP') || die('Error: 400. page not found');
http_response_code(400);

global $CFG, $MSG;
$msg = $msg ?? $MSG->badrequest;
$subtitle = 400 . ' - ' . $msg;
$errCode = 400;
$errText = $msg;
?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>

<?php include __DIR__ . '/_card.php'; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
