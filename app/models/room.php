<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');



class Room {
    public static function getRoom($id = NULL, $name = NULL, $mode = 'auto', $deleted = 0) {
        global $CFG;
        $deleted = (int)$deleted;
        if ($id) {
            $id = (int)$id;
            if ($id <= 0) {
                return NULL;
            }
            return DB::getRow("
                SELECT * FROM {$CFG->roomstable} WHERE `id` = :id AND `deleted` = :deleted LIMIT 1
            ", [':id' => $id, ':deleted' => $deleted]);
        }
        if ($name) {
            $name = trim((string)$name);
            return DB::getRow("
                SELECT * FROM {$CFG->roomstable} WHERE `name` = :name AND `deleted` = :deleted LIMIT 1
            ", [':name' => $name, ':deleted' => $deleted]);
        }

        if ($mode === 'all') {
            return DB::getAll("
                SELECT * FROM {$CFG->roomstable} WHERE `deleted` = :deleted ORDER BY `id` DESC
            ", [':deleted' => $deleted]);
        }
    }

    public static function create($name = NULL) {
        global $CFG;
        if (!$name) {
            return false;
        }
        return DB::insert($CFG->roomstable, [
            'name' => $name,
            'deleted' => 0
        ]);
    }

    public static function countAll($deleted = 0): int {
        global $CFG;
        $row = DB::getRow("SELECT COUNT(*) AS c FROM {$CFG->roomstable} WHERE `deleted` = :deleted", [
            ':deleted' => (int)$deleted
        ]);
        return (int)($row['c'] ?? 0);
    }

    public static function getPaged(int $offset, int $limit, $deleted = 0): array {
        global $CFG;
        $offset = max(0, $offset);
        $limit = max(1, $limit);
        return DB::getAll("
            SELECT * FROM {$CFG->roomstable}
            WHERE `deleted` = :deleted
            ORDER BY `id` DESC
            LIMIT {$limit} OFFSET {$offset}
        ", [':deleted' => (int)$deleted]);
    }

    public static function update($id = NULL, $name = NULL) {
        global $CFG;
        if (!$id || !$name) {
            return false;
        }
        try {
            $id = (int)$id;
        } catch (Exception $e) {
            Logger::exception($e, 'Room::update');
            return false;
        }

        return DB::update($CFG->roomstable, [
            'name' => $name
        ], "`id` = $id");
    }

    public static function delete($id = NULL) {
        global $CFG;
        if (!$id) {
            return false;
        }
        try {
            $id = (int)$id;
        } catch (Exception $e) {
            Logger::exception($e, 'Room::delete');
            return false;
        }

        return DB::update($CFG->roomstable, [
            'deleted' => 1
        ], "`id` = $id");
    }

    public static function getDeleteBlockers($id): array {
        global $CFG;
        $id = (int)$id;
        if ($id <= 0) {
            return [];
        }

        $classes = DB::getRow("
            SELECT COUNT(*) AS c
            FROM {$CFG->classestable}
            WHERE room_id = :id AND deleted = 0
        ", [':id' => $id]);

        $classCount = (int)($classes['c'] ?? 0);
        if ($classCount <= 0) {
            return [];
        }

        return [
            'classes' => $classCount
        ];
    }
}
