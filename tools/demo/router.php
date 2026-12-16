<?php
// php -S 127.0.0.1:8099 -t . tools/demo/router.php  — سرور نمایشی با index.php واقعی
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$f = dirname(__DIR__, 2) . $p;
if ($p !== '/' && is_file($f) && !str_ends_with($p, '.php')) { return false; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__, 2) . '/index.php';
