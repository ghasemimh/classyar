<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/** هدرهای امنیتی پاسخ‌ها. کلاسیار داخل مودل (iframe) باز می‌شود، پس فقط مودل اجازهٔ قاب‌گرفتن دارد. */
final class Security {
    /** @return string[] */
    public static function build(?string $moodleUrl, bool $https): array {
        $ancestors = "'self'";
        if ($moodleUrl !== null && $moodleUrl !== '') {
            $p = parse_url($moodleUrl);
            $host = (string)($p['host'] ?? '');
            $scheme = strtolower((string)($p['scheme'] ?? ''));
            if (in_array($scheme, ['http', 'https'], true) && preg_match('/^[A-Za-z0-9.\-]+$/', $host)) {
                $ancestors .= ' ' . $scheme . '://' . $host . (isset($p['port']) ? ':' . (int)$p['port'] : '');
            }
        }
        $h = [
            'X-Content-Type-Options: nosniff',
            'Referrer-Policy: strict-origin-when-cross-origin',
            'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()',
            "Content-Security-Policy: frame-ancestors {$ancestors}",
        ];
        if ($https) {
            $h[] = 'Strict-Transport-Security: max-age=15552000';
        }
        return $h;
    }

    public static function headers(): void {
        global $MDL;
        if (headers_sent() || PHP_SAPI === 'cli') {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        foreach (self::build((string)($MDL->wwwroot ?? ''), $https) as $line) {
            header($line);
        }
        header_remove('X-Powered-By');
    }
}
