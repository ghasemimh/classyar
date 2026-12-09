<?php
require __DIR__ . '/bootstrap.php';

T::section('ثبت‌نام: ظرفیت و هم‌زمانی');
if (!TDB::available()) {
    T::skip('همهٔ تست‌های دیتابیسی', 'دیتابیس تست در دسترس نیست');
    exit(T::finish());
}
TDB::fresh();
$b = TDB::seedBasics();

T::run('ثبت‌نام ساده و پر شدن ظرفیت', function () use ($b) {
    $cls = TDB::makeClass($b, '1', 1);
    $s1 = TDB::makeStudent(1);
    $s2 = TDB::makeStudent(2);
    T::eq(true, Enroll::addClass($s1, $cls, $b['term'])['success'], 'اولین دانش‌آموز ثبت‌نام می‌شود');
    $r = Enroll::addClass($s2, $cls, $b['term']);
    T::eq(false, $r['success'], 'دومی روی ظرفیت یک‌نفره رد می‌شود');
    T::ok(str_contains($r['msg'], 'ظرفیت'), 'پیام ظرفیت درست است');
    $again = Enroll::addClass($s1, $cls, $b['term']);
    T::eq(false, $again['success'], 'ثبت‌نام تکراری رد می‌شود');
});

T::run('حذف و ثبت‌نام دوباره', function () use ($b) {
    $cls = TDB::makeClass($b, '2', 1);
    $s = TDB::makeStudent(3);
    Enroll::addClass($s, $cls, $b['term']);
    T::eq(true, Enroll::removeClass($s, $cls, $b['term'])['success'], 'حذف انجام می‌شود');
    T::eq(true, Enroll::addClass($s, $cls, $b['term'])['success'], 'بعد از حذف دوباره ثبت‌نام می‌شود');
    $n = (int)DB::getRow('SELECT COUNT(*) c FROM enrolls WHERE student_id = :s AND class_id = :c', [':s' => $s['id'], ':c' => $cls])['c'];
    T::eq(1, $n, 'فقط یک ردیف enroll وجود دارد (ردیف قبلی بازیابی شد)');
});

T::run('دانش‌آموز معلق ثبت‌نام نمی‌شود', function () use ($b) {
    $cls = TDB::makeClass($b, '3', 5);
    $s = TDB::makeStudent(4);
    DB::query('UPDATE users SET suspend = 1 WHERE id = :u', [':u' => $s['user_id']]);
    $r = Enroll::addClass($s, $cls, $b['term']);
    T::eq(false, $r['success'], 'حساب معلق رد می‌شود');
    $n = (int)DB::getRow('SELECT COUNT(*) c FROM enrolls WHERE student_id = :s', [':s' => $s['id']])['c'];
    T::eq(0, $n, 'هیچ ردیفی ساخته نشد');
});

T::run('ورودی نامعتبر', function () use ($b) {
    $s = TDB::makeStudent(5);
    T::eq(false, Enroll::addClass($s, 0, $b['term'])['success'], 'کلاس صفر');
    T::eq(false, Enroll::addClass($s, 999999, $b['term'])['success'], 'کلاس ناموجود');
    T::eq(false, Enroll::addClass([], 1, $b['term'])['success'], 'دانش‌آموز خالی');
});

// ---- هم‌زمانی واقعی: چند پردازش جدا، یک صندلی
T::run('ثبت‌نام هم‌زمان در کلاس تک‌صندلی', function () use ($b, $ROOT) {
    $rounds = 6;
    $workers = 8;
    $phpBin = PHP_BINARY;
    $overbooked = 0;
    $errors = 0;
    for ($r = 0; $r < $rounds; $r++) {
        $cls = TDB::makeClass($b, 'c' . $r, 1);
        $students = [];
        for ($i = 0; $i < $workers; $i++) {
            $students[] = TDB::makeStudent(1000 + $r * 100 + $i);
        }
        $start = microtime(true) + 1.2;
        $procs = [];
        foreach ($students as $s) {
            $cmd = [$phpBin, __DIR__ . '/worker_enroll.php', (string)$s['id'], (string)$cls, (string)$b['term'], sprintf('%.6f', $start)];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $procs[] = [$p, $pipes];
        }
        $success = 0;
        foreach ($procs as [$p, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($p);
            $j = json_decode($out, true);
            if (!is_array($j)) {
                $errors++;
                echo "    worker output: " . substr($out . $err, 0, 200) . "\n";
                continue;
            }
            if (!empty($j['success'])) {
                $success++;
            }
        }
        $active = (int)DB::getRow('SELECT COUNT(*) c FROM enrolls WHERE class_id = :c AND deleted = 0', [':c' => $cls])['c'];
        if ($active > 1 || $success > 1) {
            $overbooked++;
        }
        echo "    دور " . ($r + 1) . ": موفق={$success} فعال={$active}\n";
    }
    T::eq(0, $errors, 'هیچ کارگری خطای اجرا نداد');
    T::eq(0, $overbooked, 'در هیچ دوری بیش از ظرفیت ثبت‌نام نشد');
});

exit(T::finish());
