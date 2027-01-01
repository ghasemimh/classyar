<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 015 — بازهٔ ثبت‌نام بر اساس پایه (3.18.0). فقط جدول تازه؛ idempotent.
 * بدون ردیف (یا مقدار NULL)، بازهٔ خود ترم برقرار است.
 */
return function (): void {
    global $CFG;
    $t = Migrator::ident((string)($CFG->termgradewindowstable ?? 'term_grade_windows'));
    DB::query("
        CREATE TABLE IF NOT EXISTS {$t} (
            `id`         INT(11) NOT NULL AUTO_INCREMENT,
            `term_id`    INT(11) NOT NULL,
            `grade`      TINYINT NOT NULL,
            `open_time`  INT(11) NULL,
            `close_time` INT(11) NULL,
            `updated_by` INT(11) NULL,
            `updated_at` INT(11) NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_term_grade` (`term_id`, `grade`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
