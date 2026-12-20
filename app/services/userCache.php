<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * کش محلی مشخصات کاربران (3.9.0، فاز ۱).
 *
 * مشخصات هر کاربر پس از هر ورود موفق از مودل در جدول user_profiles ذخیره می‌شود. کاربردها:
 *  - ورود LTI وقتی وب‌سرویس مودل در دسترس نیست (فقط اگر کش از «حداکثر سن کش» قدیمی‌تر نباشد)؛
 *  - نمایش نام و تصویر برای ادمین اضطراری؛
 *  - پایهٔ همگام‌سازی پس‌زمینه در فاز بعد.
 * شماره‌ی تلفن و رمز ذخیره نمی‌شوند. هیچ‌یک از متدهای نوشتن استثنا نمی‌دهند تا کش هرگز ورود را خراب نکند.
 */
final class UserCache {

    public const SOURCE_LOGIN = 'login';
    public const SOURCE_SYNC  = 'sync';

    /** حداکثر طول هر ستون (باید با مهاجرت ۰۰۹ بخواند). */
    private const LIMITS = [
        'username' => 100, 'firstname' => 100, 'lastname' => 100, 'fullname' => 255,
        'email' => 255, 'idnumber' => 100, 'profileimage' => 500,
    ];

    public static function table(): string {
        global $CFG;
        $name = (string)($CFG->userprofilestable ?? 'user_profiles');
        return Migrator::ident($name);
    }

    private static function cut(string $value, int $max): string {
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '');
        return mb_strlen($value, 'UTF-8') > $max ? mb_substr($value, 0, $max, 'UTF-8') : $value;
    }

    /**
     * پاسخ مودل (core_user_get_users) را به ستون‌های جدول تبدیل می‌کند. تابع خالص؛ بدون دیتابیس.
     * @return array{mdl_id:int,username:string,firstname:string,lastname:string,fullname:string,email:string,idnumber:string,profileimage:string,mdl_suspended:int,firstaccess:int}
     */
    public static function normalize(array $mdlUser): array {
        $first = self::cut((string)($mdlUser['firstname'] ?? ''), self::LIMITS['firstname']);
        $last  = self::cut((string)($mdlUser['lastname'] ?? ''), self::LIMITS['lastname']);
        $full  = self::cut((string)($mdlUser['fullname'] ?? ''), self::LIMITS['fullname']);
        if ($full === '') {
            $full = self::cut(trim($first . ' ' . $last), self::LIMITS['fullname']);
        }
        return [
            'mdl_id'        => (int)($mdlUser['id'] ?? 0),
            'username'      => strtolower(self::cut((string)($mdlUser['username'] ?? ''), self::LIMITS['username'])),
            'firstname'     => $first,
            'lastname'      => $last,
            'fullname'      => $full,
            'email'         => self::cut((string)($mdlUser['email'] ?? ''), self::LIMITS['email']),
            'idnumber'      => self::cut((string)($mdlUser['idnumber'] ?? ''), self::LIMITS['idnumber']),
            'profileimage'  => self::cut((string)($mdlUser['profileimageurl'] ?? ''), self::LIMITS['profileimage']),
            'mdl_suspended' => ((int)($mdlUser['suspended'] ?? 0) === 1 || (int)($mdlUser['confirmed'] ?? 1) === 0) ? 1 : 0,
            'firstaccess'   => max(0, (int)($mdlUser['firstaccess'] ?? 0)),
        ];
    }

    /** ردیف کش را به همان شکلی برمی‌گرداند که Moodle::getUser می‌دهد (تا مسیر ورود تغییری نکند). تابع خالص. */
    public static function toMoodleUser(array $row): array {
        return [
            'id'              => (int)($row['mdl_id'] ?? 0),
            'username'        => (string)($row['username'] ?? ''),
            'firstname'       => (string)($row['firstname'] ?? ''),
            'lastname'        => (string)($row['lastname'] ?? ''),
            'fullname'        => (string)($row['fullname'] ?? ''),
            'email'           => (string)($row['email'] ?? ''),
            'idnumber'        => (string)($row['idnumber'] ?? ''),
            'profileimageurl' => (string)($row['profileimage'] ?? ''),
            'firstaccess'     => (int)($row['firstaccess'] ?? 0),
            'suspended'       => (int)($row['mdl_suspended'] ?? 0),
            'confirmed'       => 1,
        ];
    }

    /** حداکثر سن مجاز کش (ثانیه)؛ از تنظیم «Profile Cache Max Age» (روز). */
    public static function maxAgeSeconds(): int {
        try {
            $days = (int)Setting::get('Profile Cache Max Age');
        } catch (Throwable $e) {
            $days = 30;
        }
        return max(1, min(365, $days > 0 ? $days : 30)) * 86400;
    }

    /** ذخیره یا به‌روزرسانی. اگر ذخیره نشد false (و فقط لاگ)؛ هرگز استثنا نمی‌دهد. */
    public static function store(int $userId, array $mdlUser, string $source = self::SOURCE_LOGIN, ?int $now = null): bool {
        try {
            $d = self::normalize($mdlUser);
            if ($userId <= 0 || $d['mdl_id'] <= 0) {
                return false;
            }
            $now ??= time();
            $t = self::table();

            // اگر mdl_id قبلاً به شناسهٔ دیگری بسته شده (ردیف users دوباره ساخته شده)، ردیف کهنه برداشته می‌شود تا کلید یکتا نشکند.
            DB::query("DELETE FROM {$t} WHERE mdl_id = :m AND user_id <> :u", [':m' => $d['mdl_id'], ':u' => $userId]);
            DB::query(
                "INSERT INTO {$t}
                    (user_id, mdl_id, username, firstname, lastname, fullname, email, idnumber, profileimage, mdl_suspended, firstaccess, source, synced_at)
                 VALUES
                    (:user_id, :mdl_id, :username, :firstname, :lastname, :fullname, :email, :idnumber, :profileimage, :mdl_suspended, :firstaccess, :source, :synced_at)
                 ON DUPLICATE KEY UPDATE
                    mdl_id = VALUES(mdl_id), username = VALUES(username), firstname = VALUES(firstname), lastname = VALUES(lastname),
                    fullname = VALUES(fullname), email = VALUES(email), idnumber = VALUES(idnumber), profileimage = VALUES(profileimage),
                    mdl_suspended = VALUES(mdl_suspended), firstaccess = VALUES(firstaccess), source = VALUES(source), synced_at = VALUES(synced_at)",
                [
                    ':user_id' => $userId, ':mdl_id' => $d['mdl_id'], ':username' => $d['username'], ':firstname' => $d['firstname'],
                    ':lastname' => $d['lastname'], ':fullname' => $d['fullname'], ':email' => $d['email'], ':idnumber' => $d['idnumber'],
                    ':profileimage' => $d['profileimage'], ':mdl_suspended' => $d['mdl_suspended'], ':firstaccess' => $d['firstaccess'],
                    ':source' => substr($source, 0, 12), ':synced_at' => $now,
                ]
            );
            return true;
        } catch (Throwable $e) {
            Logger::error('profile cache store failed: ' . $e->getMessage(), 'user-cache');
            return false;
        }
    }

    public static function find(int $userId): ?array {
        try {
            $row = DB::getRow('SELECT * FROM ' . self::table() . ' WHERE user_id = :u LIMIT 1', [':u' => $userId]);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function findByMdlId(int $mdlId): ?array {
        try {
            $row = DB::getRow('SELECT * FROM ' . self::table() . ' WHERE mdl_id = :m LIMIT 1', [':m' => $mdlId]);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** ردیف را «در مودل پیدا نشد» علامت می‌زند (کاربر حذف‌شده در مودل). ردیف کامل نیست؛ asMoodleUser آن را برنمی‌گرداند. */
    public static function markMissing(int $userId, int $mdlId, ?int $now = null): bool {
        try {
            if ($userId <= 0 || $mdlId <= 0) {
                return false;
            }
            $t = self::table();
            $now ??= time();
            DB::query("DELETE FROM {$t} WHERE mdl_id = :m AND user_id <> :u", [':m' => $mdlId, ':u' => $userId]);
            DB::query(
                "INSERT INTO {$t} (user_id, mdl_id, mdl_suspended, source, synced_at) VALUES (:u, :m, 1, 'missing', :t)
                 ON DUPLICATE KEY UPDATE mdl_suspended = 1, source = 'missing', synced_at = VALUES(synced_at)",
                [':u' => $userId, ':m' => $mdlId, ':t' => $now]
            );
            return true;
        } catch (Throwable $e) {
            Logger::error('profile cache markMissing failed: ' . $e->getMessage(), 'user-cache');
            return false;
        }
    }

    /**
     * آیا کش همهٔ کاربران کلاسیار را با داده‌ی تازه (و غیر «missing») پوشش می‌دهد؟
     * اگر بله، صفحه‌ها می‌توانند بدون تماس با مودل از کش محلی بخوانند.
     */
    public static function coversAllUsers(?int $now = null): bool {
        global $CFG;
        try {
            $cut = ($now ?? time()) - self::maxAgeSeconds();
            $row = DB::getRow(
                "SELECT COUNT(*) AS c FROM {$CFG->userstable} u
                 LEFT JOIN " . self::table() . " p ON p.user_id = u.id AND p.source <> 'missing' AND p.synced_at >= :cut
                 WHERE p.user_id IS NULL",
                [':cut' => $cut]
            );
            return $row !== null && (int)$row['c'] === 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * نگاشت mdl_id → مشخصات نمایشی از کش محلی (شکل نگاشت صفحهٔ کاربران). @return array<int,array<string,string>>
     */
    public static function displayMap(): array {
        $map = [];
        try {
            foreach (DB::getAll('SELECT mdl_id, username, firstname, lastname, email, profileimage FROM ' . self::table() . " WHERE source <> 'missing'") as $r) {
                $map[(int)$r['mdl_id']] = [
                    'fullname' => trim((string)$r['firstname'] . ' ' . (string)$r['lastname']),
                    'firstname' => (string)$r['firstname'],
                    'lastname' => (string)$r['lastname'],
                    'email' => (string)$r['email'],
                    'username' => (string)$r['username'],
                    'profileimageurl' => (string)$r['profileimage'],
                ];
            }
        } catch (Throwable $e) {
            return [];
        }
        return $map;
    }

    /** آیا ردیف کش هنوز در حد مجاز تازه است؟ تابع خالص. */
    public static function isFresh(array $row, ?int $now = null, ?int $maxAge = null): bool {
        $now ??= time();
        $maxAge ??= self::maxAgeSeconds();
        $at = (int)($row['synced_at'] ?? 0);
        return $at > 0 && $now - $at <= $maxAge;
    }

    /** کاربر با شکل پاسخ مودل از روی کش (فقط اگر کش تازه باشد) یا null. */
    public static function asMoodleUser(int $mdlId, ?int $now = null): ?array {
        $row = self::findByMdlId($mdlId);
        if (!$row || (string)($row['source'] ?? '') === 'missing' || !self::isFresh($row, $now)) {
            return null;
        }
        return self::toMoodleUser($row);
    }
}
