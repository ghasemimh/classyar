<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../services/permissions.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/activityLog.php';

/** صفحهٔ «دسترسی‌ها»: هر نقش چه قابلیت‌هایی دارد (فقط مدیر). گارد در routes.php است. */
class Access extends Controller {
    public static function index($request) {
        global $CFG;
        $registry = Permissions::registry();
        $groups = [];
        foreach ($registry as $cap => $def) {
            $groups[$def['group']][$cap] = $def;
        }
        $roles = Permissions::EDITABLE_ROLES;
        $labels = Permissions::ROLE_LABELS;
        $subtitle = 'دسترسی‌ها';
        return self::view('permissions/index', get_defined_vars());
    }

    public static function save($request) {
        $post = self::post($request);
        if (($post['action'] ?? '') === 'reset') {
            Permissions::reset();
            ActivityLog::record('permissions.save', null, null, 'بازگشت دسترسی‌ها به پیش‌فرض');
            self::back('permissions', 'دسترسی‌ها به پیش‌فرض برگشت.', 'success');
        }
        $matrix = is_array($post['allow'] ?? null) ? $post['allow'] : [];
        $n = Permissions::save($matrix);
        ActivityLog::record('permissions.save', null, null, 'ذخیرهٔ دسترسی‌ها', ['overrides' => $n]);
        self::back('permissions', $n === 0 ? 'دسترسی‌ها ذخیره شد (همه پیش‌فرض هستند).' : "دسترسی‌ها ذخیره شد ({$n} تفاوت با پیش‌فرض).", 'success');
    }
}
