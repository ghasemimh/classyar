<?php
// مودل ساختگی برای توسعه: php -S 127.0.0.1:8090 tools/demo/fake-moodle.php
header('Content-Type: application/json; charset=utf-8');
$fn = $_REQUEST['wsfunction'] ?? '';
$users = json_decode((string)@file_get_contents('/tmp/demo_users.json'), true) ?: [];
if ($fn === 'core_user_get_users') { echo json_encode(['users' => $users, 'warnings' => []], JSON_UNESCAPED_UNICODE); }
elseif ($fn === 'core_webservice_get_site_info') { echo json_encode(['sitename' => 'مودل نمونه', 'release' => '4.4', 'version' => '2024042200']); }
else { echo '[]'; }
