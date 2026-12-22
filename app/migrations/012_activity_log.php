<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 012 — لاگ فعالیت و گزارش خطای همگام‌سازی (3.11.0).
 * فقط دو جدول تازه می‌سازد؛ به جدول‌ها و داده‌های موجود دست نمی‌زند. idempotent است.
 * کلید خارجی عمداً ندارد: سابقه باید بعد از حذف کاربر/کلاس هم بماند.
 */
return function (): void {
    global $CFG;
    $log = Migrator::ident((string)($CFG->activitylogtable ?? 'activity_log'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$log} (
            `id`              INT(11) NOT NULL AUTO_INCREMENT,
            `created_at`      INT(11) NOT NULL,
            `actor_id`        INT(11) NULL,
            `actor_role`      VARCHAR(20) NULL,
            `impersonator_id` INT(11) NULL,
            `action`          VARCHAR(60) NOT NULL,
            `entity_type`     VARCHAR(40) NULL,
            `entity_id`       INT(11) NULL,
            `summary`         VARCHAR(255) NOT NULL DEFAULT '',
            `meta`            TEXT NULL,
            `ip`              VARCHAR(45) NULL,
            PRIMARY KEY (`id`),
            KEY `idx_activity_created` (`created_at`),
            KEY `idx_activity_actor` (`actor_id`, `created_at`),
            KEY `idx_activity_action` (`action`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $err = Migrator::ident((string)($CFG->syncerrorstable ?? 'sync_errors'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$err} (
            `id`          INT(11) NOT NULL AUTO_INCREMENT,
            `kind`        VARCHAR(20) NOT NULL,
            `operation`   VARCHAR(20) NOT NULL,
            `local_id`    INT(11) NOT NULL DEFAULT 0,
            `message`     VARCHAR(1000) NOT NULL,
            `attempts`    INT(11) NOT NULL DEFAULT 1,
            `actor_id`    INT(11) NULL,
            `first_at`    INT(11) NOT NULL,
            `last_at`     INT(11) NOT NULL,
            `resolved_at` INT(11) NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_sync_error` (`kind`, `operation`, `local_id`),
            KEY `idx_sync_open` (`resolved_at`, `last_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
