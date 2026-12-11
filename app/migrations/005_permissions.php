<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** 005 — جدول استثناهای دسترسی (نقش × قابلیت). پیش‌فرض‌ها در کد هستند؛ این جدول فقط تفاوت‌ها را نگه می‌دارد. */
return function (): void {
    global $CFG;
    $t = '`' . ($CFG->permissionstable ?? 'permissions') . '`';
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            id INT(11) NOT NULL AUTO_INCREMENT,
            role VARCHAR(20) NOT NULL,
            capability VARCHAR(60) NOT NULL,
            allowed TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY role_capability (role, capability)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
