<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * 017 — شناسهٔ پایدار درس مودل روی کلاس (3.18.0). فقط دو ستون و ایندکس؛ idempotent.
 * مقدارها اینجا پر نمی‌شوند؛ هنگام اولین سینک از خود مودل خوانده و قفل می‌شوند.
 */
return function (): void {
    global $CFG;
    $name = (string)($CFG->classestable ?? 'classes');
    $t = Migrator::ident($name);
    foreach (['mdl_shortname' => 'idx_classes_mdl_shortname', 'mdl_idnumber' => 'idx_classes_mdl_idnumber'] as $column => $index) {
        if (!Migrator::columnInfo($name, $column)) {
            DB::query("ALTER TABLE {$t} ADD COLUMN `{$column}` VARCHAR(100) NULL");
        }
        if (!Migrator::indexExists($name, $index)) {
            DB::query("ALTER TABLE {$t} ADD KEY `{$index}` (`{$column}`)");
        }
    }
};
