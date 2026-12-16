<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/**
 * اجزای مشترک فرم (کلاس‌های cy-* از assets/css/ui.css؛ بدون وابستگی به Tailwind).
 * استفاده: require_once __DIR__ . '/../components/form_ui.php';
 *   <?php uiFieldLabel('name', 'نام'); ?> <input id="name" class="<?= uiInputClass() ?>">
 *   <button class="<?= uiButtonClass('success') ?>">ذخیره</button>
 */
if (!function_exists('uiFormAlert')) {
    function uiFormAlert(?string $message, string $type = 'info'): void {
        if (empty($message)) {
            return;
        }
        $classes = ['success' => 'cy-alert-success', 'error' => 'cy-alert-error', 'warn' => 'cy-alert-warn', 'info' => 'cy-alert-info'];
        $style = $classes[$type] ?? $classes['info'];
        echo '<div class="cy-alert cy-form-alert ' . $style . '" role="status">';
        echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        echo '</div>';
    }
}

if (!function_exists('uiFieldLabel')) {
    function uiFieldLabel(string $for, string $label): void {
        echo '<label for="' . htmlspecialchars($for, ENT_QUOTES, 'UTF-8') . '" class="cy-label">';
        echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        echo '</label>';
    }
}

/** کلاس ورودی متن/تاریخ/لیست کشویی/متن چندخطی. */
if (!function_exists('uiInputClass')) {
    function uiInputClass(): string {
        return 'cy-input';
    }
}
if (!function_exists('uiSelectClass')) {
    function uiSelectClass(): string {
        return 'cy-input';
    }
}
if (!function_exists('uiTextareaClass')) {
    function uiTextareaClass(): string {
        return 'cy-input';
    }
}

/** کلاس چک‌باکس + برچسبش (در <label> بگذارید). */
if (!function_exists('uiCheckLabelClass')) {
    function uiCheckLabelClass(): string {
        return 'cy-check';
    }
}

/**
 * کلاس دکمه. $variant یکی از: success (رنگ اصلی) | info | warn | danger | muted | ghost.
 */
if (!function_exists('uiButtonClass')) {
    function uiButtonClass(string $variant = 'success', bool $block = false): string {
        $variant = in_array($variant, ['success', 'info', 'warn', 'danger', 'muted'], true) ? $variant : ($variant === 'ghost' ? 'ghost' : 'success');
        $cls = $variant === 'ghost' ? 'cy-btn cy-btn-ghost' : 'cy-btn cy-grad-' . $variant;
        return $block ? $cls . ' cy-btn-block' : $cls;
    }
}
if (!function_exists('uiPrimaryButtonClass')) {
    function uiPrimaryButtonClass(): string {
        return uiButtonClass('success');
    }
}
if (!function_exists('uiSecondaryButtonClass')) {
    function uiSecondaryButtonClass(): string {
        return uiButtonClass('muted');
    }
}
