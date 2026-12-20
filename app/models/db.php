<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * شکستِ یک قانون کسب‌وکار داخل تراکنش (مثلاً «ظرفیت تکمیل است»).
 * پیامش برای نمایش به کاربر امن است؛ DB::transaction با پرتاب آن همه‌چیز را برمی‌گرداند.
 */
class RuleViolation extends RuntimeException {}

class DB {
    private static $pdo = null;

    private static function connect() {
        global $CFG;
        if (self::$pdo === null) {
            $portPart = !empty($CFG->dbport) ? ';port=' . (int)$CFG->dbport : '';
            $dsn = "{$CFG->dbtype}:host={$CFG->dbhost}{$portPart};dbname={$CFG->dbname};charset={$CFG->dbcharset}";
            self::$pdo = new PDO($dsn, $CFG->dbuser, $CFG->dbpass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
        }
        return self::$pdo;
    }

    public static function query($sql, $params = []) {
        $stmt = self::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** مقدار را برای قرار گرفتن داخل SQL امن می‌کند (با کوتیشن)؛ برای ساخت دامپ پشتیبان. */
    public static function quote(string $value): string {
        return self::connect()->quote($value);
    }

    public static function getRow($sql, $params = []) {
        return self::query($sql, $params)->fetch();
    }

    public static function getAll($sql, $params = []) {
        return self::query($sql, $params)->fetchAll();
    }

    public static function execute($sql, $params = []) {
        self::query($sql, $params);
        return self::connect()->lastInsertId();
    }

    public static function insert($table, $data) {
        $columns = implode(", ", array_keys($data));
        $placeholders = ":" . implode(", :", array_keys($data));
        $sql = "INSERT INTO $table ($columns) VALUES ($placeholders)";
        self::query($sql, $data);
        return self::connect()->lastInsertId();
    }

    /**
     * اجرای چند دستور به‌صورت «یا همه یا هیچ». اگر callback استثنا بدهد، همه برگردانده می‌شود.
     * @param int $retries چند بار دیگر تلاش شود اگر دیتابیس به‌خاطر بن‌بست (deadlock) تراکنش را رد کرد
     *                     (callback باید قابل اجرای دوباره باشد؛ پیش‌فرض ۰ = بدون تلاش مجدد)
     */
    public static function transaction(callable $fn, int $retries = 0) {
        $pdo = self::connect();
        if ($pdo->inTransaction()) {
            return $fn();   // تو در تو: تراکنش بیرونی مسئول commit/rollback است
        }
        $attempt = 0;
        while (true) {
            $pdo->beginTransaction();
            try {
                $result = $fn();
                $pdo->commit();
                return $result;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    try {
                        $pdo->rollBack();
                    } catch (Throwable $ignored) {
                        // اتصال قطع شده؛ دیتابیس خودش تراکنش را برمی‌گرداند.
                    }
                }
                if ($attempt < $retries && self::isDeadlock($e)) {
                    $attempt++;
                    usleep(random_int(20000, 80000) * $attempt);
                    continue;
                }
                throw $e;
            }
        }
    }

    /** بن‌بست (کد 1213 / SQLSTATE 40001)؛ قفل‌ماندن طولانی (1205) عمداً تلاش مجدد ندارد. */
    private static function isDeadlock(Throwable $e): bool {
        if (!$e instanceof PDOException) {
            return false;
        }
        return (string)$e->getCode() === '40001' || (int)($e->errorInfo[1] ?? 0) === 1213;
    }

    public static function inTransaction(): bool {
        return self::connect()->inTransaction();
    }

    public static function update($table, $data, $where) {
        $set = [];
        foreach ($data as $key => $value) {
            $set[] = "$key = :$key";
        }
        $set = implode(", ", $set);
        $sql = "UPDATE $table SET $set WHERE $where";
        self::query($sql, $data);
        return true;
    }
}