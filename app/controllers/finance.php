<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../models/billing.php';
require_once __DIR__ . '/../models/term.php';
require_once __DIR__ . '/../services/sms.php';
require_once __DIR__ . '/../services/flash.php';
require_once __DIR__ . '/../services/validator.php';
require_once __DIR__ . '/../services/moodleAPI.php';

/** صفحهٔ مالی: صورت‌حساب دانش‌آموزان، چاپ فاکتور، خروجی CSV و پیامک. */
class Finance {
    public static function index($request) {
        global $CFG, $MSG;
        if (!Auth::hasPermission(role: 'guide')) {
            $msg = $MSG->notallowed;
            return include_once __DIR__ . '/../views/errors/403.php';
        }
        $term = Term::getContextTerm(0);
        $termId = (int)($term['id'] ?? 0);
        $rows = $termId > 0 ? Billing::rows($termId) : [];
        $multiplier = Billing::multiplier();
        $grand = array_sum(array_column($rows, 'total'));
        $smsReady = Sms::configured();
        $canSend = Auth::hasPermission(role: 'admin');
        $smsTemplate = (string)Setting::get('SMS Template');
        $subtitle = 'مالی';
        return include_once __DIR__ . '/../views/finance/index.php';
    }

    /** فاکتور یک دانش‌آموز (چاپ). */
    public static function invoice($request) {
        global $MSG;
        if (!Auth::hasPermission(role: 'guide')) {
            $msg = $MSG->notallowed;
            return include_once __DIR__ . '/../views/errors/403.php';
        }
        $sid = Validator::positiveInt($request['route'][0] ?? null);
        $termId = (int)(Term::getContextTerm(0)['id'] ?? 0);
        $students = ($sid && $termId > 0) ? Billing::rows($termId, $sid) : [];
        if (!$students) {
            return Router::abort(404);
        }
        return self::renderInvoices($students);
    }

    /** فاکتور همهٔ دانش‌آموزان (چاپ). */
    public static function invoices($request) {
        global $MSG;
        if (!Auth::hasPermission(role: 'guide')) {
            $msg = $MSG->notallowed;
            return include_once __DIR__ . '/../views/errors/403.php';
        }
        $termId = (int)(Term::getContextTerm(0)['id'] ?? 0);
        $students = $termId > 0 ? Billing::rows($termId) : [];
        if (!$students) {
            return Router::abort(404);
        }
        return self::renderInvoices($students);
    }

    public static function csv($request) {
        global $MSG;
        if (!Auth::hasPermission(role: 'guide')) {
            $msg = $MSG->notallowed;
            return include_once __DIR__ . '/../views/errors/403.php';
        }
        $termId = (int)(Term::getContextTerm(0)['id'] ?? 0);
        $rows = $termId > 0 ? Billing::rows($termId) : [];
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="finance-term-' . $termId . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // BOM برای باز شدن درست فارسی در اکسل
        fputcsv($out, ['شناسه', 'نام', 'نام کاربری', 'پایه', 'اقلام', 'جمع (واحد قیمت)', 'جمع (تومان)']);
        foreach ($rows as $r) {
            $items = implode(' + ', array_map(fn($i) => $i['name'] . ' (' . $i['price'] . ')', $r['items']));
            fputcsv($out, [self::csvSafe($r['student_id']), self::csvSafe($r['name']), self::csvSafe($r['username']), $r['grade'], self::csvSafe($items), $r['sum'], $r['total']]);
        }
        fclose($out);
        exit();
    }

    public static function sms($request) {
        global $CFG, $MSG;
        $back = $CFG->wwwroot . '/finance';
        if (!Auth::hasPermission(role: 'admin')) {
            Flash::set($MSG->notallowed, 'error');
            header('Location: ' . $back);
            exit();
        }
        $post = $request['post'] ?? [];
        $template = Validator::str($post['message'] ?? '', 300);
        if ($template === '') {
            $template = (string)Setting::get('SMS Template');
        }
        $termId = (int)(Term::getContextTerm(0)['id'] ?? 0);
        $mode = ($post['mode'] ?? '') === 'one' ? 'one' : 'all';
        $sid = $mode === 'one' ? Validator::positiveInt($post['student_id'] ?? null) : null;
        if ($mode === 'one' && !$sid) {
            Flash::set('دانش‌آموز نامعتبر است.', 'error');
            header('Location: ' . $back);
            exit();
        }
        if ($mode === 'all' && empty($post['confirm'])) {
            Flash::set('برای ارسال به همه، تیک تأیید را بزن.', 'error');
            header('Location: ' . $back);
            exit();
        }
        $rows = $termId > 0 ? Billing::rows($termId, $sid) : [];
        $pairs = [];
        $noMobile = 0;
        foreach ($rows as $r) {
            if ($r['total'] <= 0 || $r['suspended']) {
                continue;
            }
            $mobile = Sms::normalize($r['mobile']);
            if ($mobile === null) {
                $noMobile++;
                continue;
            }
            $pairs[] = ['mobile' => $mobile, 'text' => self::fill($template, $r)];
        }
        if (!$pairs) {
            Flash::set('گیرندهٔ دارای شمارهٔ معتبر پیدا نشد' . ($noMobile ? " ({$noMobile} نفر شمارهٔ معتبر ندارند)" : '') . '.', 'error');
            header('Location: ' . $back);
            exit();
        }
        $res = Sms::send($pairs);
        Flash::set($res['message'] . ($noMobile ? " — {$noMobile} نفر شمارهٔ معتبر نداشتند." : ''), $res['ok'] ? 'success' : 'error');
        header('Location: ' . $back);
        exit();
    }

    /** {name} و {total} را در متن پیامک جایگزین می‌کند. */
    public static function fill(string $template, array $row): string {
        return strtr($template, ['{name}' => $row['name'], '{total}' => Billing::fa($row['total'])]);
    }

    /** جلوگیری از تزریق فرمول در اکسل (=، +، -، @ در ابتدای سلول). */
    private static function csvSafe($v): string {
        $s = (string)$v;
        return ($s !== '' && strpos('=+-@', $s[0]) !== false) ? "'" . $s : $s;
    }

    private static function renderInvoices(array $students) {
        global $CFG;
        $intro = (string)Setting::get('Invoice Intro');
        $payment = (string)Setting::get('Invoice Payment Info');
        $signature = strtr((string)Setting::get('Invoice Signature'), ['{school}' => (string)($CFG->sitename ?? '')]);
        return include_once __DIR__ . '/../views/finance/invoice.php';
    }
}
