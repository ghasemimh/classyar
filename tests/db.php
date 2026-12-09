<?php
/** ابزار دیتابیس تست: پاک‌سازی کامل و ساخت دوبارهٔ ساختار با خود Migrator. */

final class TDB {
    public static function available(): bool {
        try {
            DB::query('SELECT 1');
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** همهٔ جدول‌های دیتابیس تست را پاک می‌کند و ساختار را از نو می‌سازد. */
    public static function fresh(): void {
        global $CFG;
        DB::query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (DB::getAll('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $row) {
            DB::query('DROP TABLE IF EXISTS `' . str_replace('`', '', (string)$row['t']) . '`');
        }
        DB::query('SET FOREIGN_KEY_CHECKS = 1');
        Migrator::forgetState();
        Migrator::createMissingTables();
        $result = Migrator::run();
        if ($result['error'] !== null) {
            throw new RuntimeException('migration failed: ' . $result['error']);
        }
    }

    /** ردیف‌های پایه برای تست ثبت‌نام. @return array{term:int,course:int,teacher:int,room:int} */
    public static function seedBasics(): array {
        global $CFG;
        $cat = (int)DB::insert($CFG->categoriestable, ['name' => 'تست']);
        $term = (int)DB::insert($CFG->termstable, ['name' => 'ترم تست', 'start' => '1405/01/01', 'end' => '1405/12/29']);
        $course = (int)DB::insert($CFG->coursestable, ['crsid' => 9001, 'name' => 'درس تست', 'category_id' => $cat]);
        $room = (int)DB::insert($CFG->roomstable, ['name' => 'اتاق تست']);
        $tu = (int)DB::insert($CFG->userstable, ['mdl_id' => 900001, 'role' => 'teacher']);
        $teacher = (int)DB::insert($CFG->teacherstable, ['user_id' => $tu]);
        return ['term' => $term, 'course' => $course, 'teacher' => $teacher, 'room' => $room, 'category' => $cat];
    }

    public static function makeClass(array $b, string $time, int $seats): int {
        global $CFG;
        return (int)DB::insert($CFG->classestable, [
            'term_id' => $b['term'], 'time' => $time, 'course_id' => $b['course'],
            'teacher_id' => $b['teacher'], 'room_id' => $b['room'], 'price' => 0,
            'seat7' => $seats, 'seat8' => $seats, 'seat9' => $seats,
        ]);
    }

    /** یک دانش‌آموز تازه می‌سازد و ردیف student را برمی‌گرداند. */
    public static function makeStudent(int $n): array {
        global $CFG;
        $uid = (int)DB::insert($CFG->userstable, ['mdl_id' => 800000 + $n, 'role' => 'student']);
        $cols = array_column(DB::getAll('SHOW COLUMNS FROM `' . $CFG->studentstable . '`'), 'Field');
        $data = ['user_id' => $uid];
        if (in_array('mdl_id', $cols, true)) {
            $data['mdl_id'] = 800000 + $n;
        }
        $sid = (int)DB::insert($CFG->studentstable, $data);
        return DB::getRow('SELECT * FROM `' . $CFG->studentstable . '` WHERE id = :i', [':i' => $sid]);
    }
}
