<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * قفل سبک عملیات پرریسک (3.16.0) با flock؛ بدون دیتابیس، برای نصب تک‌سرور.
 *
 * acquire() منتظر نمی‌ماند: اگر همان scope در حال اجرا باشد پیام خطا برمی‌گرداند.
 * بررسی‌های «آیا از قبل هست؟» باید بعد از acquire() انجام شوند تا داخل قفل باشند.
 * قفل با release()، از بین رفتن شیء یا پایان درخواست (از جمله exit) آزاد می‌شود.
 *
 * ضدتکرار: اگر window > 0 باشد، همان payload تا window ثانیه بعد از mark() رد می‌شود.
 * فایل قفل فقط هش محتوا و زمان را نگه می‌دارد.
 */
final class OpLock {

    public const BUSY      = 'همین عملیات در حال اجراست. چند لحظه صبر کنید و نتیجه را بررسی کنید.';
    public const DUPLICATE = 'همین درخواست چند لحظه پیش ثبت شده است و دوباره اجرا نشد.';
    public const UNAVAILABLE = 'قفل عملیات ساخته نشد؛ مجوز نوشتن پوشهٔ data/locks را بررسی کنید.';

    /** @var resource|null */
    private $fh;
    private string $fingerprint;
    private int $window;

    private function __construct($fh, string $fingerprint, int $window) {
        $this->fh = $fh;
        $this->fingerprint = $fingerprint;
        $this->window = $window;
    }

    /** @return self|string شیء قفل، یا پیام خطا برای نمایش به کاربر. */
    public static function acquire(string $scope, array $payload = [], int $window = 0) {
        global $CFG;
        $dir = rtrim((string)$CFG->dataroot, '/\\') . '/locks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = preg_replace('/[^a-z0-9_-]/i', '_', $scope);
        $fh = @fopen($dir . '/op-' . $name . '.lock', 'c+');
        if (!$fh) {
            Logger::warning('operation lock unavailable: ' . $scope, 'oplock');
            return self::UNAVAILABLE;
        }
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return self::BUSY;
        }
        $lock = new self($fh, hash('sha256', serialize($payload)), max(0, $window));
        if ($lock->window > 0 && ($lock->marks()[$lock->fingerprint] ?? 0) > time()) {
            $lock->release();
            return self::DUPLICATE;
        }
        return $lock;
    }

    /** این payload تا پایان پنجره تکراری حساب شود. */
    public function mark(): void {
        if ($this->window <= 0) {
            return;
        }
        $marks = $this->marks();
        $marks[$this->fingerprint] = time() + $this->window;
        $this->save($marks);
    }

    /** لغو mark()؛ وقتی ارسال کاملاً ناموفق بوده و تلاش دوباره باید آزاد باشد. */
    public function forget(): void {
        $marks = $this->marks();
        unset($marks[$this->fingerprint]);
        $this->save($marks);
    }

    public function release(): void {
        if (is_resource($this->fh)) {
            flock($this->fh, LOCK_UN);
            fclose($this->fh);
        }
        $this->fh = null;
    }

    /** @return array<string,int> هش ← زمان انقضا؛ منقضی‌ها حذف می‌شوند. */
    private function marks(): array {
        if (!is_resource($this->fh)) {
            return [];
        }
        rewind($this->fh);
        $data = json_decode((string)stream_get_contents($this->fh), true);
        $now = time();
        return is_array($data) ? array_filter($data, static fn($until) => (int)$until > $now) : [];
    }

    private function save(array $marks): void {
        if (!is_resource($this->fh)) {
            return;
        }
        ftruncate($this->fh, 0);
        rewind($this->fh);
        fwrite($this->fh, (string)json_encode($marks));
        fflush($this->fh);
    }
}
