<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../core/controller.php';
require_once __DIR__ . '/../models/activity.php';
require_once __DIR__ . '/../services/syncErrors.php';
require_once __DIR__ . '/../services/paginator.php';
require_once __DIR__ . '/../services/flash.php';

/** صفحه و API لاگ فعالیت و گزارش خطای همگام‌سازی. */
class ActivityLogs extends Controller {
    private const PER_PAGE = [25, 50, 100];

    /** @return array{filters:array,rows:array,pager:array} */
    private static function query(array $get): array {
        $filters = Activity::filters($get);
        $per = (int)($get['per_page'] ?? 25);
        $per = in_array($per, self::PER_PAGE, true) ? $per : 25;
        $pager = Paginator::build(Activity::count($filters), (int)($get['page'] ?? 1), $per);
        return ['filters' => $filters, 'rows' => Activity::search($filters, $per, $pager['offset']), 'pager' => $pager];
    }

    public static function index($request) {
        global $CFG;
        ['filters' => $filters, 'rows' => $rows, 'pager' => $pager] = self::query($request['get'] ?? []);
        $actions = Activity::actions();
        $perPageChoices = self::PER_PAGE;
        $subtitle = 'لاگ فعالیت';
        return self::view('activity/index', get_defined_vars());
    }

    public static function data($request) {
        $r = self::query($request['get'] ?? []);
        self::json(['success' => true, 'rows' => $r['rows'], 'pagination' => $r['pager']]);
    }

    public static function syncErrors($request) {
        global $CFG;
        $get = $request['get'] ?? [];
        $resolved = ($get['status'] ?? '') === 'resolved';
        $kind = is_string($get['kind'] ?? null) && isset(SyncErrors::KINDS[$get['kind']]) ? $get['kind'] : '';
        $pager = Paginator::build(SyncErrors::count($resolved, $kind), (int)($get['page'] ?? 1), 50);
        $rows = SyncErrors::all($resolved, $kind, 50, $pager['offset']);
        $openCount = SyncErrors::openCount();
        $subtitle = 'خطاهای همگام‌سازی';
        return self::view('activity/sync_errors', get_defined_vars());
    }

    public static function dismissError($request) {
        $id = (int)(self::post($request)['id'] ?? 0);
        SyncErrors::dismiss($id);
        ActivityLog::record('sync.errors', 'sync_error', $id, 'خطای سینک رفع‌شده علامت خورد');
        self::back('sync/errors', 'خطا از فهرست باز برداشته شد.', 'success');
    }

    public static function clearErrors($request) {
        SyncErrors::clearResolved();
        ActivityLog::record('sync.errors', null, null, 'سابقهٔ خطاهای رفع‌شده پاک شد');
        self::back('sync/errors', 'سابقهٔ خطاهای رفع‌شده پاک شد.', 'success');
    }
}
