<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 016 — override بازهٔ ثبت‌نام برای دانش‌آموز در یک ترم (3.18.0). فقط جدول تازه؛ idempotent.
 */
return function (): void {
    global $CFG;
    $t = Migrator::ident((string)($CFG->studenttermwindowstable ?? 'student_term_windows'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            `id`         INT(11) NOT NULL AUTO_INCREMENT,
            `student_id` INT(11) NOT NULL,
            `term_id`    INT(11) NOT NULL,
            `open_time`  INT(11) NULL,
            `close_time` INT(11) NULL,
            `batch_id`   VARCHAR(32) NULL,
            `note`       VARCHAR(255) NOT NULL DEFAULT '',
            `created_by` INT(11) NULL,
            `created_at` INT(11) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_student_term` (`student_id`, `term_id`),
            KEY `idx_term_batch` (`term_id`, `batch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
