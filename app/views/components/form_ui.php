<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

if (!function_exists('uiFormAlert')) {
    function uiFormAlert(?string $message, string $type = 'info'): void {
        if (empty($message)) {
            return;
        }
        $classes = ['success' => 'cy-alert-success', 'error' => 'cy-alert-error', 'warn' => 'cy-alert-warn', 'info' => 'cy-alert-info'];
        $style = $classes[$type] ?? $classes['info'];
        echo '<div class="cy-alert mb-6 ' . $style . '" role="status">';
        echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        echo '</div>';
    }
}

if (!function_exists('uiFieldLabel')) {
    function uiFieldLabel(string $for, string $label): void {
        echo '<label for="' . htmlspecialchars($for, ENT_QUOTES, 'UTF-8') . '" class="block text-sm font-semibold text-slate-700 mb-2">';
        echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        echo '</label>';
    }
}

if (!function_exists('uiInputClass')) {
    function uiInputClass(): string {
        return 'w-full rounded-2xl border border-slate-300 bg-white/85 px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-200 focus:border-sky-400';
    }
}

if (!function_exists('uiPrimaryButtonClass')) {
    function uiPrimaryButtonClass(): string {
        return 'px-6 py-2.5 rounded-2xl cy-grad-info text-white font-semibold hover:opacity-90 transition';
    }
}

if (!function_exists('uiSecondaryButtonClass')) {
    function uiSecondaryButtonClass(): string {
        return 'px-6 py-2.5 rounded-2xl bg-slate-600 text-white font-semibold hover:bg-slate-700 transition';
    }
}
