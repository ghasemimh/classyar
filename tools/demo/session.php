<?php
// php tools/demo/session.php ROLE → "نام=شناسه" کوکی سشن برای کاربر نمونهٔ آن نقش (فقط برای عکس‌گرفتن)
putenv('CY_DATAROOT=' . dirname(__DIR__, 2) . '/data');
require dirname(__DIR__, 2) . '/tests/bootstrap_app.php';
$role = $argv[1] ?? 'admin';
$row = DB::getRow('SELECT * FROM users WHERE role = :r ORDER BY id LIMIT 1', [':r' => $role]);
Auth::startSession();
$u = new stdClass(); $u->id = (int)$row['id']; $u->mdl_id = (int)$row['mdl_id']; $u->role = $role; $u->fullname = 'کاربر نمونه'; $u->idnumber = ''; $u->profileimage = '';
$_SESSION['USER'] = $u; $_SESSION['AUTH'] = ['login_at' => time(), 'seen_at' => time()];
echo session_name() . '=' . session_id();
session_write_close();
