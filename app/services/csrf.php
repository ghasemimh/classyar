<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

class Csrf {
    private const TOKEN_KEY = '_csrf_token';
    private const FIELD_KEY = '_csrf';
    private const HEADER_KEY = 'HTTP_X_CSRF_TOKEN';

    public static function token(): string {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION[self::TOKEN_KEY]) || !is_string($_SESSION[self::TOKEN_KEY])) {
            $_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::TOKEN_KEY];
    }

    /** فیلد مخفی آمادهٔ فرم‌های POST. */
    public static function field(): string {
        return '<input type="hidden" name="' . htmlspecialchars(self::fieldName(), ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function fieldName(): string {
        return self::FIELD_KEY;
    }

    public static function validateRequest(array $post = [], array $server = []): bool {
        $sessionToken = self::token();
        // فیلد یا هدر ممکن است آرایه باشد (مثلاً _csrf[]=x)؛ فقط رشته پذیرفته می‌شود و هشدار PHP تولید نمی‌شود.
        $postToken = is_string($post[self::FIELD_KEY] ?? null) ? $post[self::FIELD_KEY] : '';
        $headerToken = is_string($server[self::HEADER_KEY] ?? null) ? $server[self::HEADER_KEY] : '';
        $candidate = $postToken !== '' ? $postToken : $headerToken;
        if ($candidate === '') {
            return false;
        }
        return hash_equals($sessionToken, $candidate);
    }
}

