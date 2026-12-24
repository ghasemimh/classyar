<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 013 — اعلان‌ها و پیام‌ها (3.12.0، مرحلهٔ ۱).
 * فقط سه جدول تازه می‌سازد؛ به جدول‌ها و داده‌های موجود دست نمی‌زند. idempotent است.
 * اعلان همگانی یک ردیف است (برای هر کاربر تکثیر نمی‌شود)؛ «خوانده‌شده» جدا در notification_reads ثبت می‌شود.
 * کلید خارجی عمداً ندارد (جدول users در بعضی نصب‌ها کلید اصلی سالم ندارد).
 */
return function (): void {
    global $CFG;
    $n = Migrator::ident((string)($CFG->notificationstable ?? 'notifications'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$n} (
            `id`             INT(11) NOT NULL AUTO_INCREMENT,
            `type`           VARCHAR(40) NOT NULL DEFAULT 'general',
            `audience`       VARCHAR(10) NOT NULL,
            `audience_value` VARCHAR(50) NOT NULL DEFAULT '',
            `sender_id`      INT(11) NULL,
            `title`          VARCHAR(190) NOT NULL,
            `body`           TEXT NULL,
            `link`           VARCHAR(255) NOT NULL DEFAULT '',
            `created_at`     INT(11) NOT NULL,
            `expires_at`     INT(11) NULL,
            PRIMARY KEY (`id`),
            KEY `idx_notif_audience` (`audience`, `audience_value`, `id`),
            KEY `idx_notif_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $r = Migrator::ident((string)($CFG->notificationreadstable ?? 'notification_reads'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$r} (
            `notification_id` INT(11) NOT NULL,
            `user_id`         INT(11) NOT NULL,
            `read_at`         INT(11) NOT NULL,
            PRIMARY KEY (`notification_id`, `user_id`),
            KEY `idx_notif_reads_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $m = Migrator::ident((string)($CFG->messagestable ?? 'messages'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$m} (
            `id`           INT(11) NOT NULL AUTO_INCREMENT,
            `sender_id`    INT(11) NOT NULL,
            `recipient_id` INT(11) NOT NULL,
            `body`         TEXT NOT NULL,
            `created_at`   INT(11) NOT NULL,
            `read_at`      INT(11) NULL,
            PRIMARY KEY (`id`),
            KEY `idx_msg_recipient` (`recipient_id`, `read_at`, `id`),
            KEY `idx_msg_pair` (`sender_id`, `recipient_id`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
