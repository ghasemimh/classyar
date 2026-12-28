<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/../models/enroll.php';
require_once __DIR__ . '/../models/setting.php';
require_once __DIR__ . '/impersonation.php';

/**
 * مرجع واحد سمت سرور برای بازخورد دانش‌آموز: باز/بسته بودن، بازهٔ اختیاری و مجوز.
 * داده‌ها در ستون‌های feedback_* جدول enrolls می‌مانند؛ تنظیمات سه ردیف در جدول settings است.
 * پیش‌فرض: بسته.
 */
final class FeedbackPolicy {
    public const KEY_ENABLED = 'Feedback Enabled';
    public const KEY_START   = 'Feedback Start';
    public const KEY_END     = 'Feedback End';

    public const STATE_OPEN      = 'open';
    public const STATE_DISABLED  = 'disabled';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_ENDED     = 'ended';
    public const STATE_INVALID   = 'invalid';

    private const MESSAGES = [
        self::STATE_OPEN      => 'ثبت بازخورد باز است.',
        self::STATE_DISABLED  => 'ثبت بازخورد بسته است.',
        self::STATE_SCHEDULED => 'زمان ثبت بازخورد هنوز شروع نشده است.',
        self::STATE_ENDED     => 'مهلت ثبت بازخورد تمام شده است.',
        self::STATE_INVALID   => 'تنظیم بازهٔ بازخورد نامعتبر است.',
    ];

    /**
     * محاسبهٔ خالص وضعیت (بدون دیتابیس). شروع و پایان: timestamp یا null؛ هر دو سرِ بازه شامل است.
     */
    public static function stateFor(bool $enabled, ?int $start, ?int $end, int $now): string {
        if (!$enabled) {
            return self::STATE_DISABLED;
        }
        if ($start !== null && $end !== null && $end < $start) {
            return self::STATE_INVALID;
        }
        if ($start !== null && $now < $start) {
            return self::STATE_SCHEDULED;
        }
        if ($end !== null && $now > $end) {
            return self::STATE_ENDED;
        }
        return self::STATE_OPEN;
    }

    /** @return array{state:string,open:bool,enabled:bool,start:?int,end:?int,msg:string} */
    public static function status(?int $now = null): array {
        $enabled = trim((string)Setting::getSetting(self::KEY_ENABLED)) === '1';
        [$startOk, $start] = self::readTime(self::KEY_START);
        [$endOk, $end] = self::readTime(self::KEY_END);

        $state = self::stateFor($enabled, $start, $end, $now ?? time());
        // مقدار خراب در دیتابیس نباید بازه را «بدون محدودیت» کند.
        if ($enabled && (!$startOk || !$endOk)) {
            $state = self::STATE_INVALID;
        }

        return [
            'state'   => $state,
            'open'    => $state === self::STATE_OPEN,
            'enabled' => $enabled,
            'start'   => $start,
            'end'     => $end,
            'msg'     => self::MESSAGES[$state],
        ];
    }

    public static function canManage(): bool {
        return Auth::can('settings.manage');
    }

    /**
     * ذخیرهٔ وضعیت توسط مدیر. CSRF را Router برای درخواست‌های POST بررسی می‌کند.
     * @return array{success:bool,msg:string}
     */
    public static function saveWindow(bool $enabled, ?int $start, ?int $end): array {
        if (!self::canManage()) {
            return ['success' => false, 'msg' => 'اجازهٔ تغییر تنظیمات بازخورد را ندارید.'];
        }
        if (($start !== null && $start <= 0) || ($end !== null && $end <= 0)) {
            return ['success' => false, 'msg' => 'تاریخ نامعتبر است.'];
        }
        if ($start !== null && $end !== null && $end < $start) {
            return ['success' => false, 'msg' => 'پایان بازه نباید قبل از شروع آن باشد.'];
        }

        try {
            DB::transaction(function () use ($enabled, $start, $end) {
                Setting::write(self::KEY_ENABLED, $enabled ? '1' : '0');
                Setting::write(self::KEY_START, $start === null ? '' : (string)$start);
                Setting::write(self::KEY_END, $end === null ? '' : (string)$end);
            });
        } catch (Throwable $e) {
            Setting::flushCache();
            Logger::exception($e, 'FeedbackPolicy::saveWindow');
            return ['success' => false, 'msg' => 'ذخیرهٔ تنظیمات بازخورد انجام نشد.'];
        }

        return ['success' => true, 'msg' => 'تنظیمات بازخورد ذخیره شد.'];
    }

    /**
     * آیا کاربرِ واردشده می‌تواند برای این کلاس بازخورد ثبت یا ویرایش کند؟
     * دانش‌آموز فقط از سشن خوانده می‌شود؛ شناسهٔ دانش‌آموز هرگز از ورودی گرفته نمی‌شود.
     *
     * @return array{allowed:bool,reason:string,msg:string,enroll_id:?int,submitted:bool}
     */
    public static function check(int $classId): array {
        global $CFG;

        if (!Auth::checkRole('student')) {
            return self::denied('role', 'فقط دانش‌آموز می‌تواند بازخورد ثبت کند.');
        }
        if (Impersonation::active()) {
            return self::denied('impersonation', 'در حالت «ورود به‌جای کاربر» ثبت بازخورد ممکن نیست.');
        }

        $user = (object)($_SESSION['USER'] ?? []);
        $student = Enroll::getStudentByUser($user);
        if (!$student || (int)($student['deleted'] ?? 0) === 1) {
            return self::denied('student', 'پروندهٔ دانش‌آموزی فعال پیدا نشد.');
        }
        // همان قاعدهٔ ثبت‌نام: students.suspend یا users.suspend
        if (Enroll::isStudentSuspended($student)) {
            return self::denied('suspended', 'حساب شما معلق است.');
        }

        $status = self::status();
        if (!$status['open']) {
            return self::denied($status['state'], $status['msg']);
        }

        $row = $classId > 0 ? DB::getRow("
            SELECT e.id, e.feedback_time
            FROM {$CFG->enrollstable} e
            JOIN {$CFG->classestable} c ON c.id = e.class_id AND c.deleted = 0
            JOIN {$CFG->coursestable} cr ON cr.id = c.course_id AND cr.deleted = 0
            JOIN {$CFG->termstable} t ON t.id = c.term_id AND t.deleted = 0
            WHERE e.deleted = 0
              AND e.student_id = :student_id
              AND e.class_id = :class_id
              AND t.`start` <= :now
            LIMIT 1
        ", [
            ':student_id' => (int)$student['id'],
            ':class_id'   => $classId,
            ':now'        => time(),
        ]) : null;

        if (!$row) {
            return self::denied('enrollment', 'برای این کلاس نمی‌توانید بازخورد ثبت کنید.');
        }

        return [
            'allowed'   => true,
            'reason'    => self::STATE_OPEN,
            'msg'       => self::MESSAGES[self::STATE_OPEN],
            'enroll_id' => (int)$row['id'],
            'submitted' => !empty($row['feedback_time']),
        ];
    }

    /** @return array{0:bool,1:?int} [مقدار سالم است؟، timestamp یا null] */
    private static function readTime(string $key): array {
        $raw = trim((string)Setting::getSetting($key));
        if ($raw === '') {
            return [true, null];
        }
        if (!preg_match('/^[1-9]\d{0,9}$/', $raw)) {
            return [false, null];
        }
        return [true, (int)$raw];
    }

    private static function denied(string $reason, string $msg): array {
        return ['allowed' => false, 'reason' => $reason, 'msg' => $msg, 'enroll_id' => null, 'submitted' => false];
    }
}
