<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 009 — کش محلی مشخصات کاربران (3.9.0، فاز ۱).
 * هر بار که کاربر با موفقیت وارد می‌شود، مشخصاتش از مودل اینجا ذخیره می‌شود تا برنامه در زمان کندی یا قطعی مودل
 * (و در فازهای بعد برای همگام‌سازی پس‌زمینه) به مودل وابسته نباشد.
 * فقط داده‌ی لازم برای نمایش و ساخت سشن نگه داشته می‌شود؛ شماره‌ی تلفن و رمز عمداً ذخیره نمی‌شوند.
 * کلید اصلی همان users.id است (یک ردیف برای هر کاربر)؛ mdl_id یکتا است.
 * idempotent است.
 */
return function (): void {
    global $CFG;
    $t = Migrator::ident((string)($CFG->userprofilestable ?? 'user_profiles'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            `user_id`       INT(11) NOT NULL,
            `mdl_id`        INT(11) NOT NULL,
            `username`      VARCHAR(100) NOT NULL DEFAULT '',
            `firstname`     VARCHAR(100) NOT NULL DEFAULT '',
            `lastname`      VARCHAR(100) NOT NULL DEFAULT '',
            `fullname`      VARCHAR(255) NOT NULL DEFAULT '',
            `email`         VARCHAR(255) NOT NULL DEFAULT '',
            `idnumber`      VARCHAR(100) NOT NULL DEFAULT '',
            `profileimage`  VARCHAR(500) NOT NULL DEFAULT '',
            `mdl_suspended` TINYINT(1) NOT NULL DEFAULT 0,
            `firstaccess`   INT(11) NOT NULL DEFAULT 0,
            `source`        VARCHAR(12) NOT NULL DEFAULT 'login',
            `synced_at`     INT(11) NOT NULL,
            PRIMARY KEY (`user_id`),
            UNIQUE KEY `uniq_user_profiles_mdl` (`mdl_id`),
            KEY `idx_user_profiles_username` (`username`),
            KEY `idx_user_profiles_synced` (`synced_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    Setting::flushCache();
    Setting::seedMissing();
};
