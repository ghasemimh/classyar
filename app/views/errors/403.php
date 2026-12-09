<?php
defined('CLASSYAR_APP') || die('Error: 403. page not found');
http_response_code(403);

global $CFG, $MSG;
$msg = $msg ?? $MSG->notallowed;
$subtitle = 403 . ' - ' . $msg;
$errCode = 403;
$errText = $msg;
?>

<?php require_once __DIR__ . '/../layouts/header.php'; ?>

<?php include __DIR__ . '/_card.php'; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
