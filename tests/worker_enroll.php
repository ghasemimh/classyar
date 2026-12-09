<?php
/** کارگر تست هم‌زمانی: php worker_enroll.php STUDENT_ID CLASS_ID TERM_ID START_MICROTIME */
require __DIR__ . '/bootstrap.php';
[$self, $sid, $cid, $tid, $start] = $argv + [null, 0, 0, 0, 0];
$student = Student::getStudent(id: (int)$sid);
while (microtime(true) < (float)$start) {
    usleep(200);
}
$res = Enroll::addClass($student, (int)$cid, (int)$tid);
echo json_encode($res, JSON_UNESCAPED_UNICODE);
