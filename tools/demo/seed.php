<?php
/** داده‌ی نمایشی برای توسعه و عکس‌گرفتن از ظاهر: php tools/demo/seed.php  (روی دیتابیس تست CY_TEST_DB_* اجرا می‌شود و جدول‌هایش را پاک می‌کند) */
require dirname(__DIR__, 2) . '/tests/bootstrap.php';
mt_srand(7);
TDB::fresh();
$first = ['علی', 'محمد', 'رضا', 'حسین', 'امیر', 'مهدی', 'سینا', 'پارسا', 'آرین', 'کیان', 'سجاد', 'امین', 'نیما', 'بهراد', 'آرش', 'یاسین'];
$last = ['احمدی', 'رضایی', 'کریمی', 'حسینی', 'موسوی', 'نوری', 'صادقی', 'کاظمی', 'جعفری', 'رحیمی', 'اکبری', 'قاسمی'];
$moodle = [];
$mk = function (int $mdl, string $role, string $fn, string $ln) use (&$moodle) {
    $uid = (int)DB::insert('users', ['mdl_id' => $mdl, 'role' => $role]);
    $moodle[] = ['id' => $mdl, 'username' => 'u' . $mdl, 'firstname' => $fn, 'lastname' => $ln, 'fullname' => "$fn $ln", 'email' => "u$mdl@school.test", 'phone2' => '0912' . str_pad((string)$mdl, 7, '1', STR_PAD_LEFT), 'idnumber' => (string)$mdl, 'profileimageurl' => ''];
    return $uid;
};
$mk(1001, 'admin', 'مدیر', 'سامانه'); $mk(1002, 'guide', 'سارا', 'راهنما');
$teachers = [];
foreach ([1011 => ['محسن', 'ایزدی'], 1012 => ['زهرا', 'فرهمند'], 1013 => ['کامران', 'سلیمی'], 1014 => ['مینا', 'نادری'], 1015 => ['حمید', 'تقوی'], 1016 => ['الهه', 'کیانی']] as $mdl => [$f, $l]) {
    $u = $mk($mdl, 'teacher', $f, $l); $teachers[] = (int)DB::insert('teachers', ['user_id' => $u]);
}
$cat = []; foreach (['علوم', 'ریاضی', 'هنر', 'ورزش', 'زبان'] as $n) { $cat[$n] = (int)DB::insert('categories', ['name' => $n]); }
$courses = [];
foreach ([['فیزیک کاربردی', 'علوم'], ['شیمی آزمایشگاهی', 'علوم'], ['هندسه', 'ریاضی'], ['آمار', 'ریاضی'], ['نقاشی', 'هنر'], ['موسیقی', 'هنر'], ['فوتبال', 'ورزش'], ['شنا', 'ورزش'], ['انگلیسی مقدماتی', 'زبان'], ['انگلیسی پیشرفته', 'زبان'], ['رباتیک', 'علوم'], ['شطرنج', 'ریاضی']] as $i => [$n, $c]) {
    $courses[] = (int)DB::insert('courses', ['crsid' => 9000 + $i, 'name' => $n, 'category_id' => $cat[$c]]);
}
$rooms = []; foreach (['آزمایشگاه ۱', 'آزمایشگاه ۲', 'کلاس ۱۰۱', 'کلاس ۱۰۲', 'سالن ورزش', 'کارگاه هنر'] as $n) { $rooms[] = (int)DB::insert('rooms', ['name' => $n]); }
$term = (int)DB::insert('terms', ['name' => 'ترم اول ۱۴۰۵-۱۴۰۶', 'start' => '1405/07/01', 'end' => '1405/12/29']);
$classes = [];
foreach (['1', '2', '3', '4'] as $time) {
    foreach (array_rand($courses, 6) as $ci) {
        $classes[] = (int)DB::insert('classes', ['term_id' => $term, 'time' => $time, 'course_id' => $courses[$ci], 'teacher_id' => $teachers[array_rand($teachers)], 'room_id' => $rooms[array_rand($rooms)], 'price' => mt_rand(5, 30) * 10, 'seat7' => 12, 'seat8' => 12, 'seat9' => 12]);
    }
}
$grades = [7, 8, 9];
for ($i = 0; $i < 40; $i++) {
    $u = $mk(2001 + $i, 'student', $first[$i % count($first)], $last[($i * 5) % count($last)]);
    $sid = (int)DB::insert('students', ['user_id' => $u, 'cohort' => Student::getCohortForGrade($grades[$i % 3])]);
    foreach (array_rand($classes, mt_rand(2, 4)) as $ci) {
        try { DB::insert('enrolls', ['student_id' => $sid, 'class_id' => $classes[$ci], 'timestamp' => time(), 'deleted' => 0]); } catch (Throwable $e) {}
    }
}
foreach (['Moodle URL' => 'http://127.0.0.1:8090', 'Moodle Token' => 'demo', 'LTI Client Id' => 'demo', 'LTI Deployment Id' => '1', 'Site Name' => 'مدرسهٔ نمونه', 'Banner Text' => 'ثبت‌نام کلاس‌های ترم جدید تا پنجشنبه باز است.'] as $k => $v) { Setting::write($k, $v); }
file_put_contents('/tmp/demo_users.json', json_encode($moodle, JSON_UNESCAPED_UNICODE));
echo 'seeded: ' . count($moodle) . " users, " . count($classes) . " classes\n";
