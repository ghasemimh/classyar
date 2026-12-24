<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/tourState.php';

class Tour extends Controller {
    /** «رد کردن» و «پایان» هر دو تور را دیده‌شده ثبت می‌کنند. */
    public static function seen($request) {
        try {
            TourState::markSeen((int)($_SESSION['USER']->id ?? 0));
        } catch (Throwable $e) {
            Logger::exception($e, 'Tour::seen');
            self::json(['success' => false], 500);
        }
        self::json(['success' => true]);
    }
}
