<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** 006 — ترجیحات ظاهری هر کاربر (حالت، رنگ، فونت، چیدمان، …) به‌صورت جفت کلید/مقدار. */
return function (): void {
    DB::query("
        CREATE TABLE IF NOT EXISTS `user_prefs` (
            `user_id` INT(11) NOT NULL,
            `pref` VARCHAR(32) NOT NULL,
            `value` VARCHAR(64) NOT NULL,
            PRIMARY KEY (`user_id`, `pref`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
