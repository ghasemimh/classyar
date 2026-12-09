<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
http_response_code(404);

global $CFG, $MSG;
$msg = $msg ?? $MSG->pagenotfound;
$subtitle = 404 . ' - ' . $msg;
$errCode = 404;
$errText = $msg;
?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>

<?php include __DIR__ . '/_card.php'; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
