<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

class User {
    private static $tableColumns = [];

    private static function tableColumns(string $table): array {
        if (isset(self::$tableColumns[$table])) {
            return self::$tableColumns[$table];
        }
        $cols = DB::getAll("SHOW COLUMNS FROM {$table}");
        self::$tableColumns[$table] = array_map(fn($c) => (string)$c['Field'], $cols ?: []);
        return self::$tableColumns[$table];
    }

    private static function hasColumn(string $table, string $column): bool {
        return in_array($column, self::tableColumns($table), true);
    }

    private static function studentLinkColumn(): ?string {
        global $CFG;
        $cols = self::tableColumns($CFG->studentstable);
        if (in_array('user_id', $cols, true)) return 'user_id';
        if (in_array('mdl_id', $cols, true)) return 'mdl_id';
        return null;
    }

    private static function activeCondition(string $table): string {
        return self::hasColumn($table, 'deleted') ? ' AND deleted = 0 ' : '';
    }

    public static function getUserByMoodleId($mdlId) {
        global $CFG;
        return DB::getRow(
            "SELECT id, mdl_id, suspend, role FROM {$CFG->userstable} WHERE mdl_id = :mdl_id LIMIT 1",
            [':mdl_id' => (int)$mdlId]
        ) ?: null;
    }

    public static function createUser($mdlId, $role = 'student', $suspend = 0) {
        global $CFG;
        $user = self::getUserByMoodleId($mdlId);
        if ($user) {
            return false;
        }

        $id = (int)DB::insert($CFG->userstable, [
            'mdl_id' => (int)$mdlId,
            'role' => (string)$role,
            'suspend' => (int)$suspend
        ]);
        if ($id <= 0) {
            // ستون id مقدار خودکار نگرفته (AUTO_INCREMENT ندارد)؛ ردیف نیمه‌کاره‌ی id=0 را برمی‌داریم.
            Logger::error('insert returned id=0 for mdl_id=' . (int)$mdlId . ': users.id is not AUTO_INCREMENT', 'users');
            DB::query("DELETE FROM {$CFG->userstable} WHERE id = 0 AND mdl_id = :m", [':m' => (int)$mdlId]);
            return false;
        }
        return $id;
    }

    /**
     * اگر ستون id جدول‌های کاربران خودکار نباشد، یک‌بار تعمیرش می‌کند (باید بیرون از تراکنش صدا زده شود،
     * چون ALTER TABLE در MySQL تراکنش را خودکار تأیید می‌کند).
     */
    public static function ensureAutoIncrement(): void {
        global $CFG;
        static $done = false;
        if ($done || DB::inTransaction()) {
            return;
        }
        $done = true;
        try {
            require_once __DIR__ . '/../services/migrator.php';
            foreach ([$CFG->userstable, $CFG->studentstable, $CFG->teacherstable] as $table) {
                $info = Migrator::tableExists($table) ? Migrator::columnInfo($table, 'id') : null;
                if ($info && (stripos($info['extra'], 'auto_increment') === false || $info['key'] !== 'PRI')) {
                    Logger::error('repairing AUTO_INCREMENT on ' . $table . ': ' . Migrator::repairAutoIncrement($table), 'users');
                }
            }
        } catch (Throwable $e) {
            Logger::error('AUTO_INCREMENT check failed: ' . $e->getMessage(), 'users');
        }
    }

    public static function getUser($id = null, $role = null, $mode = 'auto', $suspend = 0) {
        global $CFG;

        if ($id !== null) {
            $id = (int)$id;
            if ($id <= 0) return null;
            return DB::getRow("SELECT * FROM {$CFG->userstable} WHERE id = :id LIMIT 1", [':id' => $id]) ?: null;
        }

        if ($mode === 'all') {
            return DB::getAll("SELECT * FROM {$CFG->userstable} ORDER BY id DESC");
        }

        return null;
    }

    public static function countForAdmin(array $filters): int {
        global $CFG;
        [$where, $params] = self::buildAdminWhere($filters);
        $row = DB::getRow("SELECT COUNT(*) AS c FROM {$CFG->userstable} u {$where}", $params);
        return (int)($row['c'] ?? 0);
    }

    public static function listForAdmin(array $filters, int $limit, int $offset): array {
        global $CFG;
        [$where, $params] = self::buildAdminWhere($filters);
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        $rows = DB::getAll(
            "SELECT u.*
             FROM {$CFG->userstable} u
             {$where}
             ORDER BY u.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        if (empty($rows)) {
            return [];
        }

        $teacherMap = [];
        $teacherRows = DB::getAll("SELECT id, user_id" . (self::hasColumn($CFG->teacherstable, 'deleted') ? ', deleted' : '') . " FROM {$CFG->teacherstable}");
        foreach ($teacherRows as $t) {
            $uid = (int)($t['user_id'] ?? 0);
            if ($uid <= 0) continue;
            $isActive = !self::hasColumn($CFG->teacherstable, 'deleted') || (int)($t['deleted'] ?? 0) === 0;
            $teacherMap[$uid] = ['id' => (int)$t['id'], 'active' => $isActive];
        }

        $studentMap = [];
        $studentLink = self::studentLinkColumn();
        if ($studentLink !== null) {
            $studentRows = DB::getAll("SELECT id, {$studentLink}" . (self::hasColumn($CFG->studentstable, 'deleted') ? ', deleted' : '') . " FROM {$CFG->studentstable}");
            foreach ($studentRows as $s) {
                $key = (int)($s[$studentLink] ?? 0);
                if ($key <= 0) continue;
                $isActive = !self::hasColumn($CFG->studentstable, 'deleted') || (int)($s['deleted'] ?? 0) === 0;
                $studentMap[$key] = ['id' => (int)$s['id'], 'active' => $isActive];
            }
        }

        foreach ($rows as &$row) {
            $uid = (int)$row['id'];
            $mdlId = (int)($row['mdl_id'] ?? 0);

            $teacher = $teacherMap[$uid] ?? null;
            $student = null;
            if ($studentLink === 'user_id') {
                $student = $studentMap[$uid] ?? null;
            } elseif ($studentLink === 'mdl_id') {
                $student = $studentMap[$mdlId] ?? null;
            }

            $row['teacher_profile_id'] = $teacher['id'] ?? null;
            $row['teacher_profile_active'] = $teacher['active'] ?? false;
            $row['student_profile_id'] = $student['id'] ?? null;
            $row['student_profile_active'] = $student['active'] ?? false;
        }
        unset($row);

        return $rows;
    }

    public static function roleStats(): array {
        global $CFG;
        $rows = DB::getAll("SELECT role, COUNT(*) AS c FROM {$CFG->userstable} GROUP BY role");
        $out = ['admin' => 0, 'guide' => 0, 'teacher' => 0, 'student' => 0];
        foreach ($rows as $r) {
            $role = (string)($r['role'] ?? '');
            $out[$role] = (int)($r['c'] ?? 0);
        }
        return $out;
    }

    public static function suspendStats(): array {
        global $CFG;
        $rows = DB::getAll("SELECT suspend, COUNT(*) AS c FROM {$CFG->userstable} GROUP BY suspend");
        $out = ['active' => 0, 'suspended' => 0];
        foreach ($rows as $r) {
            if ((int)($r['suspend'] ?? 0) === 1) {
                $out['suspended'] = (int)$r['c'];
            } else {
                $out['active'] += (int)$r['c'];
            }
        }
        return $out;
    }

    private static function buildAdminWhere(array $filters): array {
        $where = [];
        $params = [];

        $moodleMatchedIds = [];
        if (!empty($filters['moodle_match_ids']) && is_array($filters['moodle_match_ids'])) {
            $moodleMatchedIds = array_values(array_unique(array_filter(
                array_map('intval', $filters['moodle_match_ids']),
                fn($v) => $v > 0
            )));
        }

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            if (ctype_digit($search)) {
                $where[] = '(u.id = :search_id OR u.mdl_id = :search_mdl OR u.role LIKE :search_role)';
                $params[':search_id'] = (int)$search;
                $params[':search_mdl'] = (int)$search;
                $params[':search_role'] = '%' . $search . '%';
            } else {
                $orParts = ['u.role LIKE :search_role'];
                $params[':search_role'] = '%' . $search . '%';

                if (!empty($moodleMatchedIds)) {
                    $inParts = [];
                    foreach ($moodleMatchedIds as $idx => $mid) {
                        $ph = ':mdl_match_' . $idx;
                        $inParts[] = $ph;
                        $params[$ph] = $mid;
                    }
                    $orParts[] = 'u.mdl_id IN (' . implode(',', $inParts) . ')';
                }

                $where[] = '(' . implode(' OR ', $orParts) . ')';
            }
        }

        $role = trim((string)($filters['role'] ?? ''));
        if ($role !== '' && in_array($role, ['admin', 'guide', 'teacher', 'student'], true)) {
            $where[] = 'u.role = :role';
            $params[':role'] = $role;
        }

        $status = trim((string)($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'u.suspend = 0';
        } elseif ($status === 'suspended') {
            $where[] = 'u.suspend = 1';
        }

        $sql = empty($where) ? '' : ('WHERE ' . implode(' AND ', $where));
        return [$sql, $params];
    }

    private static function teacherRowByUser(int $userId): ?array {
        global $CFG;
        $sql = "SELECT * FROM {$CFG->teacherstable} WHERE user_id = :uid";
        if (self::hasColumn($CFG->teacherstable, 'deleted')) {
            $sql .= ' ORDER BY deleted ASC, id DESC';
        } else {
            $sql .= ' ORDER BY id DESC';
        }
        $sql .= ' LIMIT 1';
        return DB::getRow($sql, [':uid' => $userId]) ?: null;
    }

    private static function studentRowByUser(int $userId, int $mdlId): ?array {
        global $CFG;
        $link = self::studentLinkColumn();
        if ($link === null) return null;
        $value = ($link === 'user_id') ? $userId : $mdlId;
        $sql = "SELECT * FROM {$CFG->studentstable} WHERE {$link} = :k";
        if (self::hasColumn($CFG->studentstable, 'deleted')) {
            $sql .= ' ORDER BY deleted ASC, id DESC';
        } else {
            $sql .= ' ORDER BY id DESC';
        }
        $sql .= ' LIMIT 1';
        return DB::getRow($sql, [':k' => $value]) ?: null;
    }

    private static function userHasTeacherClasses(int $teacherId, ?int $termId = null): bool {
        global $CFG;
        $params = [':tid' => $teacherId];
        $termSql = '';
        if (!empty($termId) && $termId > 0) {
            $termSql = ' AND term_id = :term_id';
            $params[':term_id'] = (int)$termId;
        }
        $row = DB::getRow(
            "SELECT id FROM {$CFG->classestable} WHERE deleted = 0 AND teacher_id = :tid {$termSql} LIMIT 1",
            $params
        );
        return !empty($row);
    }

    private static function studentHasEnrollments(int $studentId, ?int $termId = null): bool {
        global $CFG;
        $params = [':sid' => $studentId];
        $termSql = '';
        if (!empty($termId) && $termId > 0) {
            $termSql = ' AND c.term_id = :term_id';
            $params[':term_id'] = (int)$termId;
        }
        $row = DB::getRow(
            "SELECT e.id
             FROM {$CFG->enrollstable} e
             JOIN {$CFG->classestable} c ON c.id = e.class_id
             WHERE e.deleted = 0 AND c.deleted = 0 AND e.student_id = :sid {$termSql}
             LIMIT 1",
            $params
        );
        return !empty($row);
    }

    private static function effectiveTermIdForRoleChecks(): int {
        require_once __DIR__ . '/term.php';
        $term = Term::getTerm(mode: 'real_active');
        return (int)($term['id'] ?? 0);
    }

    private static function activeAdminCount(): int {
        global $CFG;
        $row = DB::getRow(
            "SELECT COUNT(*) AS c FROM {$CFG->userstable} WHERE role = 'admin' AND suspend = 0"
        );
        return (int)($row['c'] ?? 0);
    }

    private static function activateTeacherProfile(int $userId): bool {
        global $CFG;
        $row = self::teacherRowByUser($userId);
        if ($row) {
            if (self::hasColumn($CFG->teacherstable, 'deleted') && (int)($row['deleted'] ?? 0) !== 0) {
                DB::query("UPDATE {$CFG->teacherstable} SET deleted = 0 WHERE id = :id", [':id' => (int)$row['id']]);
            }
            return true;
        }

        $data = ['user_id' => $userId];
        if (self::hasColumn($CFG->teacherstable, 'times')) {
            $data['times'] = '';
        }
        if (self::hasColumn($CFG->teacherstable, 'deleted')) {
            $data['deleted'] = 0;
        }
        return (bool)DB::insert($CFG->teacherstable, $data);
    }

    private static function deactivateTeacherProfile(int $userId): bool {
        global $CFG;
        if (!self::hasColumn($CFG->teacherstable, 'deleted')) {
            return true;
        }
        DB::query("UPDATE {$CFG->teacherstable} SET deleted = 1 WHERE user_id = :uid", [':uid' => $userId]);
        return true;
    }

    private static function activateStudentProfile(int $userId, int $mdlId): bool {
        require_once __DIR__ . '/student.php';
        return Student::ensureProfileForUser($userId, $mdlId);
    }

    private static function deactivateStudentProfile(int $userId, int $mdlId): bool {
        global $CFG;
        $row = self::studentRowByUser($userId, $mdlId);
        if (!$row) {
            return true;
        }
        $id = (int)$row['id'];
        if (self::hasColumn($CFG->studentstable, 'deleted')) {
            DB::query("UPDATE {$CFG->studentstable} SET deleted = 1 WHERE id = :id", [':id' => $id]);
        }
        return true;
    }

    /**
     * «مدیر» را فقط مدیر می‌دهد و حساب مدیر را فقط مدیر تغییر می‌دهد (حتی اگر users.manage به نقش دیگری داده شده باشد).
     * actorUserId = 0 یعنی فراخوانی داخلی (بدون کاربر).
     */
    public static function adminRuleViolation(int $actorUserId, string $targetRole, ?string $newRole = null): ?string {
        if ($actorUserId <= 0 || ($targetRole !== 'admin' && $newRole !== 'admin')) {
            return null;
        }
        $actor = self::getUser($actorUserId);
        return ($actor && $actor['role'] === 'admin') ? null : 'فقط مدیر می‌تواند نقش مدیر بدهد یا حساب مدیر را تغییر دهد.';
    }

    private static function logEvent(string $action, int $userId, string $summary, array $meta = []): void {
        require_once __DIR__ . '/../services/activityLog.php';
        ActivityLog::record($action, 'user', $userId, $summary, $meta);
    }

    public static function changeRoleTransactional(int $userId, string $newRole, int $actorUserId = 0): array {
        global $CFG;
        $newRole = trim($newRole);
        if (!in_array($newRole, ['admin', 'guide', 'teacher', 'student'], true)) {
            return ['success' => false, 'msg' => 'نقش نامعتبر است.'];
        }

        $user = self::getUser($userId);
        if (!$user) {
            return ['success' => false, 'msg' => 'کاربر یافت نشد.'];
        }

        $oldRole = (string)($user['role'] ?? 'student');
        $mdlId = (int)($user['mdl_id'] ?? 0);
        if ($oldRole === $newRole) {
            return ['success' => true, 'msg' => 'نقش کاربر تغییری نکرد.', 'no_change' => true];
        }

        if ($actorUserId > 0 && $actorUserId === $userId) {
            return ['success' => false, 'msg' => 'تغییر نقش کاربر جاری مجاز نیست.'];
        }

        if (($why = self::adminRuleViolation($actorUserId, $oldRole, $newRole)) !== null) {
            return ['success' => false, 'msg' => $why];
        }

        if ($oldRole === 'admin' && $newRole !== 'admin' && self::activeAdminCount() <= 1) {
            return ['success' => false, 'msg' => 'آخرین ادمین فعال را نمی‌توانید تغییر نقش دهید.'];
        }

        $effectiveTermId = self::effectiveTermIdForRoleChecks();

        try {
            $result = DB::transaction(function () use ($CFG, $userId, $mdlId, $oldRole, $newRole, $effectiveTermId) {
                if ($oldRole === 'teacher' && $newRole !== 'teacher') {
                    $t = self::teacherRowByUser($userId);
                    if ($t && self::userHasTeacherClasses((int)$t['id'], $effectiveTermId > 0 ? $effectiveTermId : null)) {
                        throw new RuleViolation('این معلم کلاس فعال دارد و تغییر نقش ممکن نیست.');
                    }
                    if (!in_array($newRole, ['admin', 'guide'], true)) {
                        self::deactivateTeacherProfile($userId);
                    }
                }

                if ($oldRole === 'student' && $newRole !== 'student') {
                    $s = self::studentRowByUser($userId, $mdlId);
                    if ($s && self::studentHasEnrollments((int)$s['id'], $effectiveTermId > 0 ? $effectiveTermId : null)) {
                        throw new RuleViolation('این دانش‌آموز ثبت‌نام فعال دارد و تغییر نقش ممکن نیست.');
                    }
                    self::deactivateStudentProfile($userId, $mdlId);
                }

                if ($newRole === 'teacher' && !self::activateTeacherProfile($userId)) {
                    throw new RuleViolation('تعریف پروفایل معلم انجام نشد.');
                }

                if ($newRole === 'student' && !self::activateStudentProfile($userId, $mdlId)) {
                    throw new RuleViolation('تعریف پروفایل دانش‌آموز انجام نشد.');
                }

                DB::query("UPDATE {$CFG->userstable} SET role = :role WHERE id = :id", [':role' => $newRole, ':id' => $userId]);

                return ['success' => true, 'msg' => 'نقش کاربر با موفقیت تغییر کرد.'];
            }, 2);
            self::logEvent('users.role', $userId, 'تغییر نقش کاربر', ['from' => $oldRole, 'to' => $newRole]);
            return $result;
        } catch (RuleViolation $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::exception($e, 'User::changeRoleTransactional');
            return ['success' => false, 'msg' => 'تغییر نقش انجام نشد. لطفاً دوباره تلاش کنید؛ اگر تکرار شد جزئیات در لاگ سامانه ثبت شده است.'];
        }
    }

    public static function updateSuspendTransactional(int $userId, int $suspend, int $actorUserId = 0): array {
        global $CFG;
        $user = self::getUser($userId);
        if (!$user) {
            return ['success' => false, 'msg' => 'کاربر یافت نشد.'];
        }

        $suspend = $suspend ? 1 : 0;
        $oldSuspend = (int)($user['suspend'] ?? 0);
        if ($oldSuspend === $suspend) {
            return ['success' => true, 'msg' => 'وضعیت کاربر تغییری نکرد.', 'no_change' => true];
        }

        if ($actorUserId > 0 && $actorUserId === $userId && $suspend === 1) {
            return ['success' => false, 'msg' => 'تعلیق حساب کاربر جاری مجاز نیست.'];
        }

        if (($why = self::adminRuleViolation($actorUserId, (string)($user['role'] ?? ''))) !== null) {
            return ['success' => false, 'msg' => $why];
        }

        if ((string)($user['role'] ?? '') === 'admin' && $suspend === 1 && self::activeAdminCount() <= 1) {
            return ['success' => false, 'msg' => 'آخرین ادمین فعال را نمی‌توانید غیرفعال کنید.'];
        }

        try {
            $result = DB::transaction(function () use ($CFG, $userId, $suspend, $user) {
                DB::query("UPDATE {$CFG->userstable} SET suspend = :suspend WHERE id = :id", [':suspend' => $suspend, ':id' => $userId]);

                $mdlId = (int)($user['mdl_id'] ?? 0);
                $studentRow = self::studentRowByUser($userId, $mdlId);
                if ($studentRow && self::hasColumn($CFG->studentstable, 'suspend')) {
                    DB::query("UPDATE {$CFG->studentstable} SET suspend = :suspend WHERE id = :id", [':suspend' => $suspend, ':id' => (int)$studentRow['id']]);
                }

                return ['success' => true, 'msg' => 'وضعیت کاربر با موفقیت تغییر کرد.'];
            }, 2);
            self::logEvent('users.suspend', $userId, $suspend ? 'غیرفعال‌سازی کاربر' : 'فعال‌سازی کاربر');
            return $result;
        } catch (Throwable $e) {
            Logger::exception($e, 'User::updateSuspendTransactional');
            return ['success' => false, 'msg' => 'تغییر وضعیت انجام نشد. لطفاً دوباره تلاش کنید؛ اگر تکرار شد جزئیات در لاگ سامانه ثبت شده است.'];
        }
    }

    public static function roleChangeLocksBatch(array $users): array {
        global $CFG;
        $out = [];
        $termId = self::effectiveTermIdForRoleChecks();
        $termSqlTeacher = $termId > 0 ? ' AND term_id = :term_id' : '';
        $termSqlStudent = $termId > 0 ? ' AND c.term_id = :term_id' : '';

        $teacherProfileToUser = [];
        $studentProfileToUser = [];

        foreach ($users as $u) {
            $uid = (int)($u['id'] ?? 0);
            if ($uid <= 0) continue;
            $out[$uid] = ['locked' => false, 'reason' => ''];
            $role = (string)($u['role'] ?? '');

            if ($role === 'teacher' && !empty($u['teacher_profile_id'])) {
                $teacherProfileToUser[(int)$u['teacher_profile_id']] = $uid;
            } elseif ($role === 'student' && !empty($u['student_profile_id'])) {
                $studentProfileToUser[(int)$u['student_profile_id']] = $uid;
            }
        }

        if (!empty($teacherProfileToUser)) {
            $tIds = implode(',', array_map('intval', array_keys($teacherProfileToUser)));
            $params = $termId > 0 ? [':term_id' => $termId] : [];
            $rows = DB::getAll("
                SELECT DISTINCT teacher_id
                FROM {$CFG->classestable}
                WHERE deleted = 0 AND teacher_id IN ({$tIds}) {$termSqlTeacher}
            ", $params);
            foreach ($rows as $r) {
                $uid = $teacherProfileToUser[(int)$r['teacher_id']] ?? 0;
                if ($uid > 0) {
                    $out[$uid] = ['locked' => true, 'reason' => 'در ترم جاری کلاس دارد'];
                }
            }
        }

        if (!empty($studentProfileToUser)) {
            $sIds = implode(',', array_map('intval', array_keys($studentProfileToUser)));
            $params = $termId > 0 ? [':term_id' => $termId] : [];
            $rows = DB::getAll("
                SELECT DISTINCT e.student_id
                FROM {$CFG->enrollstable} e
                JOIN {$CFG->classestable} c ON c.id = e.class_id
                WHERE e.deleted = 0 AND c.deleted = 0 AND e.student_id IN ({$sIds}) {$termSqlStudent}
            ", $params);
            foreach ($rows as $r) {
                $uid = $studentProfileToUser[(int)$r['student_id']] ?? 0;
                if ($uid > 0) {
                    $out[$uid] = ['locked' => true, 'reason' => 'در ترم جاری ثبت‌نام دارد'];
                }
            }
        }

        return $out;
    }

    public static function roleChangeLockInfo(int $userId): array {
        $user = self::getUser($userId);
        if (!$user) {
            return ['locked' => false, 'reason' => ''];
        }

        $role = (string)($user['role'] ?? '');
        if (!in_array($role, ['teacher', 'student'], true)) {
            return ['locked' => false, 'reason' => ''];
        }

        $termId = self::effectiveTermIdForRoleChecks();
        $termFilterId = $termId > 0 ? $termId : null;
        $mdlId = (int)($user['mdl_id'] ?? 0);

        if ($role === 'teacher') {
            $teacher = self::teacherRowByUser($userId);
            if ($teacher && self::userHasTeacherClasses((int)$teacher['id'], $termFilterId)) {
                return ['locked' => true, 'reason' => 'در ترم جاری کلاس دارد'];
            }
        }

        if ($role === 'student') {
            $student = self::studentRowByUser($userId, $mdlId);
            if ($student && self::studentHasEnrollments((int)$student['id'], $termFilterId)) {
                return ['locked' => true, 'reason' => 'در ترم جاری ثبت‌نام دارد'];
            }
        }

        return ['locked' => false, 'reason' => ''];
    }

    public static function bulkUpdate(array $userIds, string $action, array $payload, int $actorUserId = 0): array {
        $success = 0;
        $fail = 0;
        $errors = [];

        foreach ($userIds as $id) {
            $uid = (int)$id;
            if ($uid <= 0) continue;

            // مدیر در عملیات جمعی نیست: نه نقش مدیر داده می‌شود و نه حساب مدیر تغییر می‌کند.
            $target = self::getUser($uid);
            if (($target['role'] ?? '') === 'admin' || ($action === 'role' && (string)($payload['role'] ?? '') === 'admin')) {
                $res = ['success' => false, 'msg' => 'حساب و نقش مدیر فقط تکی تغییر می‌کند.'];
            } elseif ($action === 'role') {
                $newRole = (string)($payload['role'] ?? '');
                $res = self::changeRoleTransactional($uid, $newRole, $actorUserId);
            } elseif ($action === 'suspend') {
                $res = self::updateSuspendTransactional($uid, 1, $actorUserId);
            } elseif ($action === 'activate') {
                $res = self::updateSuspendTransactional($uid, 0, $actorUserId);
            } else {
                $res = ['success' => false, 'msg' => 'عملیات نامعتبر'];
            }

            if (!empty($res['success'])) {
                $success++;
            } else {
                $fail++;
                $errors[] = "ID {$uid}: " . ($res['msg'] ?? 'خطا');
            }
        }

        return [
            'success' => $fail === 0,
            'msg' => "موفق: {$success} | ناموفق: {$fail}",
            'errors' => $errors,
        ];
    }

}
