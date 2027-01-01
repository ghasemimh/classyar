<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** خواندن امن ورودی درخواست: مقدار آرایه‌ای یا تو در تو هیچ‌وقت به رشته تبدیل نمی‌شود. */
class Input {
    public static function str($value): string {
        return is_scalar($value) ? (string)$value : '';
    }

    /**
     * شناسه‌های مثبت و یکتا، از رشتهٔ «1,2,3» یا آرایه‌ای از مقادیر ساده.
     * @return int[]
     */
    public static function ids($value): array {
        $parts = is_array($value) ? $value : explode(',', self::str($value));
        $ids = array_map(fn($v) => (int)self::str($v), $parts);
        return array_values(array_unique(array_filter($ids, fn($i) => $i > 0)));
    }
}
