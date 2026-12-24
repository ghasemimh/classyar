<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/feedbackPolicy.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/activityLog.php';
require_once __DIR__ . '/../services/jalali/CalendarUtils.php';

use Morilog\Jalali\CalendarUtils;

/** بازخورد دانش‌آموز از کلاس‌ها: کنترل بازه (مدیر) و ثبت/ویرایش (دانش‌آموز). */
class ClassFeedback {
    private const SCORE_MIN = 1;
    private const SCORE_MAX = 5;
    private const DESCRIPTION_MAX = 1000;

    /** POST feedback/window — CSRF را Router بررسی می‌کند. */
    public static function window($request) {
        global $CFG;

        if (!FeedbackPolicy::canManage()) {
            self::finishWindow(['success' => false, 'msg' => 'اجازهٔ تغییر تنظیمات بازخورد را ندارید.'], 403, $CFG->wwwroot);
        }

        $post = $request['post'];
        $enabled = ($post['enabled'] ?? '') === '1';

        [$startOk, $start] = self::parseJalali($post['start'] ?? '', false);
        if (!$startOk) {
            self::finishWindow(['success' => false, 'msg' => 'تاریخ شروع نامعتبر است (نمونه: 1405/10/05 08:00).'], 422, $CFG->wwwroot);
        }
        [$endOk, $end] = self::parseJalali($post['end'] ?? '', true);
        if (!$endOk) {
            self::finishWindow(['success' => false, 'msg' => 'تاریخ پایان نامعتبر است (نمونه: 1405/10/20 23:59).'], 422, $CFG->wwwroot);
        }

        $result = FeedbackPolicy::saveWindow($enabled, $start, $end);
        if ($result['success']) {
            ActivityLog::record('feedback.window', 'setting', null, 'تغییر وضعیت بازخورد', [
                'enabled' => $enabled,
                'start'   => $start,
                'end'     => $end,
            ]);
        }
        self::finishWindow($result, $result['success'] ? 200 : 422, $CFG->wwwroot);
    }

    /**
     * POST feedback/submit — پارامترها: class_id، score، description (اختیاری).
     * همیشه JSON برمی‌گرداند. CSRF: فیلد _csrf یا هدر X-CSRF-Token.
     */
    public static function submit($request) {
        global $CFG;
        $post = $request['post'];

        $classId = self::parseInt($post['class_id'] ?? null);
        if ($classId === null || $classId <= 0) {
            self::json(['success' => false, 'msg' => 'کلاس نامعتبر است.'], 422);
        }

        // مجوز پیش از اعتبارسنجی محتوا: بازه، نقش و مالکیت ثبت‌نام.
        $access = FeedbackPolicy::check($classId);
        if (!$access['allowed']) {
            self::json(['success' => false, 'reason' => $access['reason'], 'msg' => $access['msg']], 403);
        }

        $score = self::parseInt($post['score'] ?? null);
        if ($score === null || $score < self::SCORE_MIN || $score > self::SCORE_MAX) {
            self::json(['success' => false, 'msg' => 'امتیاز باید عددی از ۱ تا ۵ باشد.'], 422);
        }

        $raw = $post['description'] ?? '';
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
            self::json(['success' => false, 'msg' => 'متن بازخورد نامعتبر است.'], 422);
        }
        $description = str_replace(["\r\n", "\r"], "\n", $raw);
        $description = trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $description));
        if (mb_strlen($description, 'UTF-8') > self::DESCRIPTION_MAX) {
            self::json(['success' => false, 'msg' => 'متن بازخورد حداکثر ۱۰۰۰ نویسه می‌تواند باشد.'], 422);
        }

        $enrollId = (int)$access['enroll_id'];
        try {
            $saved = DB::transaction(function () use ($CFG, $enrollId, $score, $description) {
                // اگر هم‌زمان کلاس حذف شده باشد، چیزی نوشته نمی‌شود.
                $row = DB::getRow(
                    "SELECT id FROM {$CFG->enrollstable} WHERE id = :id AND deleted = 0 LIMIT 1 FOR UPDATE",
                    [':id' => $enrollId]
                );
                if (!$row) {
                    return false;
                }
                DB::query("
                    UPDATE {$CFG->enrollstable}
                    SET feedback_score = :score, feedback_description = :description, feedback_time = :time
                    WHERE id = :id
                ", [
                    ':score'       => $score,
                    ':description' => $description === '' ? null : $description,
                    ':time'        => time(),
                    ':id'          => $enrollId,
                ]);
                return true;
            }, 2);
        } catch (Throwable $e) {
            Logger::exception($e, 'ClassFeedback::submit');
            self::json(['success' => false, 'msg' => 'ثبت بازخورد انجام نشد. لطفاً دوباره تلاش کنید.'], 500);
        }

        if (!$saved) {
            self::json(['success' => false, 'msg' => 'این کلاس دیگر در برنامهٔ شما نیست.'], 409);
        }

        self::json([
            'success' => true,
            'msg'     => $access['submitted'] ? 'بازخورد شما ویرایش شد.' : 'بازخورد شما ثبت شد.',
        ]);
    }

    private static function json(array $data, int $code = 200): void {
        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit();
    }

    private static function finishWindow(array $result, int $code, string $wwwroot): void {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            self::json($result, $code);
        }
        Flash::set($result['msg'], $result['success'] ? 'success' : 'error');
        header('Location: ' . $wwwroot . '/enroll/admin');
        exit();
    }

    private static function digits(string $value): string {
        return strtr($value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
    }

    private static function parseInt($value): ?int {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim(self::digits((string)$value));
        return preg_match('/^\d{1,9}$/', $value) ? (int)$value : null;
    }

    /**
     * «1405/10/05 08:00[:00]» → timestamp. خالی = بدون محدودیت.
     * پایانِ بدون ساعت تا آخر همان روز، و بدون ثانیه تا آخر همان دقیقه حساب می‌شود.
     *
     * @return array{0:bool,1:?int}
     */
    private static function parseJalali($value, bool $isEnd): array {
        if (!is_string($value)) {
            return [false, null];
        }
        $value = trim(self::digits($value));
        if ($value === '') {
            return [true, null];
        }
        if (!preg_match('#^(1[34]\d{2})[/-](\d{1,2})[/-](\d{1,2})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?$#', $value, $m)) {
            return [false, null];
        }
        [$jy, $jm, $jd] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        if (!CalendarUtils::checkDate($jy, $jm, $jd, true)) {
            return [false, null];
        }
        $hasTime = isset($m[4]) && $m[4] !== '';
        $h = $hasTime ? (int)$m[4] : ($isEnd ? 23 : 0);
        $i = $hasTime ? (int)$m[5] : ($isEnd ? 59 : 0);
        $s = isset($m[6]) ? (int)$m[6] : ($isEnd ? 59 : 0);
        if ($h > 23 || $i > 59 || $s > 59) {
            return [false, null];
        }
        [$gy, $gm, $gd] = CalendarUtils::toGregorian($jy, $jm, $jd);
        return [true, mktime($h, $i, $s, $gm, $gd, $gy)];
    }
}
