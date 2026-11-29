<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 001 — ورود با LTI 1.3
 *  - جدول lti_states (state/nonce یک‌بارمصرف)
 *  - تعمیر ستون id جدول‌ها اگر AUTO_INCREMENT ندارد (ایمپورت ناقص)
 *  - کلید یکتا برای users.mdl_id و students.user_id (اگر ردیف تکراری نباشد)
 *
 * idempotent است؛ اجرای دوباره آسیبی نمی‌زند.
 */
return function (): void {
    global $CFG;

    DB::query('CREATE TABLE IF NOT EXISTS ' . Migrator::ident($CFG->ltistatestable) . ' (
        `state`      CHAR(64) NOT NULL,
        `nonce`      CHAR(64) NOT NULL,
        `bind_hash`  CHAR(64) NOT NULL,
        `created_at` INT NOT NULL,
        PRIMARY KEY (`state`),
        KEY `idx_lti_states_created` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    // تعمیرِ بی‌خطر: اگر جدولی مشکل داشت و تعمیرش ممکن نبود، فقط لاگ می‌شود (در «سلامت سامانه» دیده می‌شود).
    foreach (Migrator::brokenIdTables() as $table) {
        try {
            Migrator::repairAutoIncrement($table);
        } catch (Throwable $e) {
            error_log('[migrate 001] ' . $table . ': ' . $e->getMessage());
        }
    }

    foreach ([
        [$CFG->userstable,    'uniq_users_mdl_id',     'mdl_id'],
        [$CFG->studentstable, 'uniq_students_user_id', 'user_id'],
    ] as [$table, $key, $column]) {
        $state = Migrator::ensureUniqueKey($table, $key, $column);
        if (strpos($state, 'skipped') === 0) {
            error_log("[migrate 001] unique key {$key} not created ({$state}); fix duplicates then run repair");
        }
    }
};
