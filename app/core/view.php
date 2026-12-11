<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** رندر قالب‌ها در یک دامنهٔ ایزوله؛ جایگزین الگوی قدیمی «return include_once view». */
final class View {
    /** @param array<string,mixed> $vars متغیرهایی که قالب لازم دارد (معمولاً get_defined_vars() کنترلر) */
    public static function render(string $name, array $vars = []) {
        $file = __DIR__ . '/../views/' . $name . '.php';
        if (!preg_match('#^[A-Za-z0-9_/]+$#', $name) || !is_file($file)) {
            throw new RuntimeException("View not found: {$name}");
        }
        return self::isolated($file, $vars);
    }

    /** نام پارامترها عمداً عجیب است تا با متغیرهای قالب‌ها برخورد نکند. */
    private static function isolated(string $__file, array $__vars) {
        extract($__vars, EXTR_SKIP);
        return include $__file;
    }
}
