<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 014 — درخواست مجوز پیش‌نیاز (3.16.0، مرحلهٔ ۳).
 * فقط یک جدول تازه می‌سازد؛ به جدول‌ها و داده‌های موجود دست نمی‌زند. idempotent است.
 * missing فهرست JSON کلیدهاست: «c:شناسهٔ درس» یا «t:sha1 متن»؛ چون id ردیف‌های پیش‌نیاز با ویرایش کلاس عوض می‌شود.
 */
return function (): void {
    global $CFG;
    $t = Migrator::ident((string)($CFG->prerequisiterequeststable ?? 'prerequisite_requests'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            `id`            INT(11) NOT NULL AUTO_INCREMENT,
            `student_id`    INT(11) NOT NULL,
            `class_id`      INT(11) NOT NULL,
            `term_id`       INT(11) NOT NULL,
            `status`        VARCHAR(10) NOT NULL DEFAULT 'pending',
            `missing`       TEXT NOT NULL,
            `note`          VARCHAR(500) NOT NULL DEFAULT '',
            `requested_at`  INT(11) NOT NULL,
            `decided_by`    INT(11) NULL,
            `decided_at`    INT(11) NULL,
            `decision_note` VARCHAR(500) NOT NULL DEFAULT '',
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_prereq_req` (`student_id`, `class_id`),
            KEY `idx_prereq_status` (`status`, `requested_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
