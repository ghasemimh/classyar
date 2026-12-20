<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 010 — ادمین اضطراری محلی (3.9.0، فاز ۱).
 * رمز محلیِ یک «مدیرِ موجود» (users.id با نقش admin) برای ورود در زمان قطعی مودل. حساب جدا با نقش جدا ساخته نمی‌شود؛
 * یعنی همهٔ دسترسی‌ها، ترجیحات و ممیزی‌ها همان کاربر واقعی‌اند و اگر نقش یا تعلیقش عوض شود ورود اضطراری هم بسته می‌شود.
 * ساخت و تغییر فقط از خط فرمان (tools/local-admin.php) است، نه از وب.
 * تنظیم‌های امنیتی (حالت، IP مجاز، عمر سشن) با پیش‌فرض‌های امن (خاموش) در settings ساخته می‌شوند.
 * idempotent است.
 */
return function (): void {
    global $CFG;
    $t = Migrator::ident((string)($CFG->localadminstable ?? 'local_admins'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            `id`                  INT(11) NOT NULL AUTO_INCREMENT,
            `user_id`             INT(11) NOT NULL,
            `username`            VARCHAR(32) NOT NULL,
            `password_hash`       VARCHAR(255) NOT NULL,
            `enabled`             TINYINT(1) NOT NULL DEFAULT 1,
            `failed_count`        INT(11) NOT NULL DEFAULT 0,
            `locked_until`        INT(11) NOT NULL DEFAULT 0,
            `password_changed_at` INT(11) NOT NULL,
            `last_login_at`       INT(11) NULL,
            `last_login_ip`       VARCHAR(45) NULL,
            `created_by`          INT(11) NULL,
            `created_at`          INT(11) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_local_admins_user` (`user_id`),
            UNIQUE KEY `uniq_local_admins_username` (`username`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    Setting::flushCache();
    Setting::seedMissing();
};
