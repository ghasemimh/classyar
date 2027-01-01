<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../services/input.php';

require_once __DIR__ . '/../services/validator.php';
require_once __DIR__ . '/../core/view.php';

require_once __DIR__ . '/../services/moodleAPI.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/userCache.php';
require_once __DIR__ . '/../models/student.php';
require_once __DIR__ . '/../models/teacher.php';
require_once __DIR__ . '/../models/user.php';
require_once __DIR__ . '/../models/activity.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../services/opLock.php';
require_once __DIR__ . '/../services/activityLog.php';

class Users {

    private static function validRole($role): bool {
        return in_array($role, ['admin', 'guide', 'teacher', 'student'], true);
    }

    private static function respond(array $data, string $redirectUrl): void {
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            if (ob_get_length()) { ob_clean(); }
            header('Content-Type: application/json');
            echo json_encode($data);
            exit();
        }

        if (!empty($data['msg'])) {
            $type = (!empty($data['success']) && $data['success']) ? 'success' : 'error';
            if (!class_exists('Flash', false)) {
                require_once __DIR__ . '/../services/flash.php';
            }
            if (class_exists('Flash', false)) {
                Flash::set((string)$data['msg'], $type);
            }
        }

        header('Location: ' . $redirectUrl);
        exit();
    }

    private static ?array $moodleMapMemo = null;

    /**
     * نگاشت mdl_id → مشخصات. اول از کش محلی (user_profiles) اگر همهٔ کاربران را با داده‌ی تازه پوشش دهد،
     * وگرنه از مودل (که خودش کش مشترک ۳ دقیقه‌ای دارد). بدون سشن؛ پس با آزادکردن قفل سشن سازگار است.
     */
    private static function moodleMap(): array {
        if (self::$moodleMapMemo !== null) {
            return self::$moodleMapMemo;
        }
        if (UserCache::coversAllUsers()) {
            $local = UserCache::displayMap();
            if ($local) {
                return self::$moodleMapMemo = $local;
            }
        }

        $map = [];
        $users = Moodle::getUser(mode: 'all');
        if (!is_array($users)) {
            return $map;
        }
        foreach ($users as $u) {
            $mid = (int)($u['id'] ?? 0);
            if ($mid <= 0) continue;
            $map[$mid] = [
                'fullname' => trim((string)($u['firstname'] ?? '') . ' ' . (string)($u['lastname'] ?? '')),
                'firstname' => (string)($u['firstname'] ?? ''),
                'lastname' => (string)($u['lastname'] ?? ''),
                'email' => (string)($u['email'] ?? ''),
                'username' => (string)($u['username'] ?? ''),
                'profileimageurl' => (string)($u['profileimageurl'] ?? ''),
            ];
        }
        return self::$moodleMapMemo = $map;
    }

    public static function index($request) {
        global $CFG, $MSG;

        $total = User::countForAdmin([]);
        $users = User::listForAdmin([], max(1, $total), 0);
        try {
            $moodleMap = self::moodleMap();
        } catch (Throwable $e) {
            Logger::warning('Moodle names unavailable: ' . $e->getMessage(), 'users');
            $moodleMap = UserCache::displayMap();
        }

        $lockMap = User::roleChangeLocksBatch($users);
        foreach ($users as &$u) {
            $uid = (int)($u['id'] ?? 0);
            $mdl = $moodleMap[(int)($u['mdl_id'] ?? 0)] ?? [];
            $u['mdl_fullname'] = $mdl['fullname'] ?? '';
            $u['mdl_email'] = $mdl['email'] ?? '';
            $u['mdl_username'] = $mdl['username'] ?? '';
            $u['mdl_profileimageurl'] = $mdl['profileimageurl'] ?? '';
            $lockInfo = $lockMap[$uid] ?? ['locked' => false, 'reason' => ''];
            $u['role_change_locked'] = !empty($lockInfo['locked']);
            $u['role_change_reason'] = (string)($lockInfo['reason'] ?? '');
        }
        unset($u);

        $roleStats = User::roleStats();
        $suspendStats = User::suspendStats();

        try {
            $newUsers = self::getUnregisteredMdlUsers(false);
        } catch (Throwable $e) {   // قطعی مودل نباید فهرست کاربران را از کار بیندازد
            Logger::warning('unregistered users unavailable: ' . $e->getMessage(), 'users');
            $newUsers = [];
        }
        $lastLogins = Activity::lastLogins();

        $subtitle = 'مدیریت کاربران';
        return View::render('users/index', get_defined_vars());
    }

    public static function showUnregisteredMdlUsers($request) {
        global $CFG, $MSG;


        $newUsers = self::getUnregisteredMdlUsers(true);
        $subtitle = 'کاربران ثبت‌نام‌نشده';
        return View::render('users/unregistered', get_defined_vars());
    }

    public static function getUnregisteredMdlUsers(bool $forceRefresh = false) {

        $mdlUsers = Moodle::getUser(mode: 'all', forceRefresh: $forceRefresh);
        $existing = User::getUser(mode: 'all');
        if (!is_array($mdlUsers)) {
            return [];
        }
        if (!is_array($existing)) {
            $existing = [];
        }
        $existingIds = array_map('intval', array_column($existing, 'mdl_id'));

        // مهمان و حذف‌شده هرگز؛ معلق‌ها با نشان نمایش داده می‌شوند ولی در عملیات جمعی نیستند.
        return array_values(array_filter($mdlUsers, function($u) use ($existingIds) {
            return !in_array((int)($u['id'] ?? 0), $existingIds, true)
                && !in_array(self::moodleBlockReason($u), ['guest', 'deleted'], true);
        }));
    }

    public const BULK_ADD_LIMIT = 100;

    /** 'guest' | 'deleted' | 'suspended' | null */
    public static function moodleBlockReason(array $u): ?string {
        if (strtolower((string)($u['username'] ?? '')) === 'guest') {
            return 'guest';
        }
        if (!empty($u['deleted'])) {
            return 'deleted';
        }
        if (!empty($u['suspended']) || (isset($u['confirmed']) && !$u['confirmed'])) {
            return 'suspended';
        }
        return null;
    }

    public static function addUsersBulk($request) {
        global $CFG, $MSG;
        $back = $CFG->wwwroot . '/users/unregistered';
        $role = Input::str($request['post']['role'] ?? '');
        if (!in_array($role, ['student', 'teacher', 'guide'], true)) {   // مدیر هرگز جمعی ساخته نمی‌شود
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $back);
        }
        $ids = Input::ids($request['post']['ids'] ?? '');
        if (!$ids || count($ids) > self::BULK_ADD_LIMIT) {
            return self::respond(['success' => false, 'msg' => 'بین ۱ تا ' . self::BULK_ADD_LIMIT . ' کاربر انتخاب کنید.'], $back);
        }
        $lock = OpLock::acquire('user-add');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $back);
        }
        @set_time_limit(180);
        try {
            $fresh = Moodle::getUsersByIds($ids);
            $listed = [];
            foreach ((Moodle::getUser(mode: 'all') ?: []) as $u) {
                $listed[(int)($u['id'] ?? 0)] = $u;
            }
        } catch (Throwable $e) {
            Logger::warning('bulk add: Moodle unavailable: ' . $e->getMessage(), 'users');
            return self::respond(['success' => false, 'msg' => 'مودل در دسترس نیست؛ کاربری ساخته نشد.'], $back);
        }

        $added = [];
        $failed = 0;
        $skipped = ['guest' => 0, 'deleted' => 0, 'suspended' => 0, 'exists' => 0];
        foreach ($ids as $mdlId) {
            $u = isset($fresh[$mdlId]) ? $fresh[$mdlId] + ($listed[$mdlId] ?? []) : null;
            $why = $u === null ? 'deleted' : self::moodleBlockReason($u);
            if ($why === null && User::getUserByMoodleId($mdlId)) {
                $why = 'exists';
            }
            if ($why !== null) {
                $skipped[$why]++;
                continue;
            }
            try {
                if ($role === 'guide') {
                    $ok = User::createUser($mdlId, $role);
                } elseif ($role === 'teacher') {
                    $ok = Teacher::createTeacher($mdlId);
                } else {
                    $ok = Student::createStudent($mdlId);
                }
                $ok ? $added[] = $mdlId : $failed++;
            } catch (Throwable $e) {
                Logger::exception($e, 'Users::addUsersBulk');
                $failed++;
            }
        }
        foreach (array_chunk($added, 50) as $chunk) {
            ActivityLog::record('users.add_bulk', 'user', null, 'افزودن جمعی کاربران', ['role' => $role, 'mdl_ids' => $chunk]);
        }
        $msg = 'ساخته شد: ' . count($added) . ' | ناموفق: ' . $failed
            . ' | ردشده: از قبل موجود ' . $skipped['exists'] . '، معلق ' . $skipped['suspended']
            . '، حذف‌شده/ناموجود ' . $skipped['deleted'] . '، مهمان ' . $skipped['guest'];
        return self::respond(['success' => $added && !$failed, 'msg' => $msg], $back);
    }

    public static function addUser($request) {
        global $CFG, $MSG;


        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'POST') {
            return self::respond(['success' => false, 'msg' => 'درخواست نامعتبر است.'], $CFG->wwwroot . '/users/unregistered');
        }

        $mdl_id = (int)($request['post']['mdl_id'] ?? ($request['route']['mdl_id'] ?? 0));
        $role = Validator::str($request['post']['role'] ?? ($request['route']['role'] ?? 'student'), 50);

        if ($mdl_id <= 0 || !self::validRole($role)) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . '/users/unregistered');
        }

        $mdlUser = Moodle::getUser('id', $mdl_id);
        if (!$mdlUser) {
            return self::respond(['success' => false, 'msg' => $MSG->usernotfound], $CFG->wwwroot . '/users/unregistered');
        }

        // وجود کاربر داخل قفل بررسی می‌شود
        $lock = OpLock::acquire('user-add');
        if (is_string($lock)) {
            return self::respond(['success' => false, 'msg' => $lock], $CFG->wwwroot . '/users/unregistered');
        }

        $user = User::getUserByMoodleId($mdl_id);
        if ($user) {
            return self::respond(['success' => false, 'msg' => $MSG->useralreadyexists], $CFG->wwwroot . '/users/unregistered');
        }

        if (($why = User::adminRuleViolation((int)($_SESSION['USER']->id ?? 0), '', $role)) !== null) {
            return self::respond(['success' => false, 'msg' => $why], $CFG->wwwroot . '/users/unregistered');
        }

        if ($role === 'admin' || $role === 'guide') {
            $created = User::createUser($mdl_id, $role);
        } elseif ($role === 'teacher') {
            $created = Teacher::createTeacher($mdl_id);
        } else {
            $created = Student::createStudent($mdl_id);
        }

        if (!$created) {
            return self::respond(['success' => false, 'msg' => $MSG->usercreateerror], $CFG->wwwroot . '/users/unregistered');
        }

        ActivityLog::record('users.add', 'user', (int)(User::getUserByMoodleId($mdl_id)['id'] ?? 0), 'افزودن کاربر', ['mdl_id' => $mdl_id, 'role' => $role]);

        return self::respond(['success' => true, 'msg' => $MSG->usercreated], $CFG->wwwroot . '/users/unregistered');
    }

    public static function changeRole($request) {
        global $CFG, $MSG;

        $userId = (int)($request['post']['user_id'] ?? 0);
        $newRole = Validator::str($request['post']['role'] ?? '', 50);
        if ($userId <= 0 || !self::validRole($newRole)) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . '/users');
        }

        $actorId = (int)($_SESSION['USER']->id ?? 0);
        $result = User::changeRoleTransactional($userId, $newRole, $actorId);

        return self::respond($result, $CFG->wwwroot . '/users');
    }

    public static function toggleSuspend($request) {
        global $CFG, $MSG;

        $userId = (int)($request['post']['user_id'] ?? 0);
        $suspend = (int)($request['post']['suspend'] ?? 0);
        if ($userId <= 0) {
            return self::respond(['success' => false, 'msg' => $MSG->baddata], $CFG->wwwroot . '/users');
        }

        $actorId = (int)($_SESSION['USER']->id ?? 0);
        $result = User::updateSuspendTransactional($userId, $suspend, $actorId);
        return self::respond($result, $CFG->wwwroot . '/users');
    }

    public static function bulkUpdate($request) {
        global $CFG, $MSG;

        $ids = $request['post']['user_ids'] ?? [];
        if (!is_array($ids)) $ids = [];
        $ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));
        if (empty($ids)) {
            return self::respond(['success' => false, 'msg' => 'هیچ کاربری انتخاب نشده است.'], $CFG->wwwroot . '/users');
        }

        $action = (string)($request['post']['bulk_action'] ?? '');
        $payload = ['role' => (string)($request['post']['bulk_role'] ?? '')];
        $actorId = (int)($_SESSION['USER']->id ?? 0);

        $res = User::bulkUpdate($ids, $action, $payload, $actorId);
        if (!empty($res['errors'])) {
            $res['msg'] .= ' | ' . implode(' ; ', array_slice($res['errors'], 0, 5));
        }
        return self::respond($res, $CFG->wwwroot . '/users');
    }
}
