<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** کمک‌تابع‌های قالب‌ها: آیکن (اسپرایت SVG در layouts/icons.php) و escape. */
if (!function_exists('icon')) {
    function icon(string $name, string $class = 'cy-i'): string {
        return '<svg class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"><use href="#i-' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"/></svg>';
    }
}
if (!function_exists('e')) {
    function e($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}
