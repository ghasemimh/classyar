<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/view.php';

/** ابزارهای مشترک کنترلرهای تازه (کنترلرهای قدیمی به‌تدریج به آن می‌پیوندند). */
abstract class Controller {
    protected static function view(string $name, array $vars = []) {
        return View::render($name, $vars);
    }

    protected static function url(string $path = ''): string {
        global $CFG;
        return rtrim((string)$CFG->wwwroot, '/') . '/' . ltrim($path, '/');
    }

    protected static function redirect(string $path): never {
        header('Location: ' . (preg_match('#^https?://#', $path) ? $path : self::url($path)));
        exit();
    }

    protected static function flash(string $message, string $type = 'info'): void {
        Flash::set($message, $type);
    }

    /** پیام فلش و برگشت به مسیر داده‌شده. */
    protected static function back(string $path, string $message, string $type = 'info'): never {
        self::flash($message, $type);
        self::redirect($path);
    }

    protected static function json(array $data, int $status = 200): never {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit();
    }

    /** @return array<string,mixed> */
    protected static function post(array $request): array {
        return is_array($request['post'] ?? null) ? $request['post'] : [];
    }
}
