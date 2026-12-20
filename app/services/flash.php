<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/sessionLock.php';

class Flash {
    private const KEY = '_flash_message';

    public static function set(string $message, string $type = 'info'): void {
        SessionLock::ensureReadable();
        SessionLock::ensureWritable();
        $_SESSION[self::KEY] = [
            'message' => $message,
            'type' => $type
        ];
    }

    public static function get(): ?array {
        SessionLock::ensureReadable();
        if (empty($_SESSION[self::KEY])) {
            return null;
        }
        SessionLock::ensureWritable();   // نمایش پیام آن را پاک می‌کند
        $msg = $_SESSION[self::KEY];
        unset($_SESSION[self::KEY]);
        return $msg;
    }
}
