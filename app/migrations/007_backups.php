<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 007 — فهرست پشتیبان‌های دیتابیس (3.8.0).
 * خود فایل‌ها در data/backups هستند؛ این جدول فقط فراداده (نوع، اندازه، checksum، نسخهٔ برنامه، سازنده) را نگه می‌دارد.
 * این جدول عمداً در پشتیبان‌گیری و بازیابی شرکت نمی‌کند تا فهرست پشتیبان‌ها با بازیابی یک پشتیبان قدیمی پاک نشود.
 */
return function (): void {
    global $CFG;
    $t = '`' . ($CFG->backupstable ?? 'backups') . '`';
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            id INT(11) NOT NULL AUTO_INCREMENT,
            filename VARCHAR(120) NOT NULL,
            kind VARCHAR(20) NOT NULL DEFAULT 'manual',
            size_bytes BIGINT NOT NULL DEFAULT 0,
            sha256 CHAR(64) NOT NULL DEFAULT '',
            table_count INT(11) NOT NULL DEFAULT 0,
            row_count INT(11) NOT NULL DEFAULT 0,
            app_version VARCHAR(20) NOT NULL DEFAULT '',
            note VARCHAR(255) NULL,
            created_by INT(11) NULL,
            created_at INT(11) NOT NULL,
            restored_at INT(11) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_backups_filename (filename),
            KEY idx_backups_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
