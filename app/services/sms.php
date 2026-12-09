<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * ارسال پیامک با API نسخهٔ ۱ سرویس sms.ir (جایگزین کتابخانهٔ قدیمی app8).
 *
 * کلید و خط فقط در app/config.php نگهداری می‌شوند (نه در دیتابیس و نه در گیت):
 *   $CFG->sms_api_key = '...';   // پنل sms.ir ← کلیدهای API
 *   $CFG->sms_line    = 3000...; // شمارهٔ خط ارسال
 * $CFG->sms_base_url فقط برای تست خودکار است.
 */
final class Sms {
    private const DEFAULT_BASE = 'https://api.sms.ir/v1';
    private const CHUNK = 100;

    public static function configured(): bool {
        global $CFG;
        return trim((string)($CFG->sms_api_key ?? '')) !== '' && (int)($CFG->sms_line ?? 0) > 0;
    }

    /** شمارهٔ موبایل ایران را به شکل 9xxxxxxxxx درمی‌آورد؛ نامعتبر = null. */
    public static function normalize($mobile): ?string {
        if (!is_scalar($mobile)) {
            return null;
        }
        $d = strtr((string)$mobile, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $d = preg_replace('/\D+/', '', $d) ?? '';
        if (strpos($d, '0098') === 0) {
            $d = substr($d, 4);
        } elseif (strpos($d, '98') === 0 && strlen($d) === 12) {
            $d = substr($d, 2);
        } elseif (strpos($d, '0') === 0 && strlen($d) === 11) {
            $d = substr($d, 1);
        }
        return preg_match('/^9\d{9}$/', $d) ? $d : null;
    }

    /** @return array{ok:bool,message:string} */
    public static function credit(): array {
        if (!self::configured()) {
            return ['ok' => false, 'message' => 'کلید و خط پیامک در app/config.php تنظیم نشده است (sms_api_key و sms_line).'];
        }
        $r = self::call('GET', 'credit', null);
        if (!$r['ok']) {
            return ['ok' => false, 'message' => 'اتصال به sms.ir ناموفق بود: ' . $r['error']];
        }
        $credit = $r['data']['data'] ?? null;
        return ['ok' => true, 'message' => 'اتصال به sms.ir برقرار است' . (is_numeric($credit) ? ' (اعتبار: ' . $credit . ')' : '') . '.'];
    }

    /**
     * ارسال یک‌به‌یک (هر گیرنده متن خودش را می‌گیرد).
     * @param array<int,array{mobile:string,text:string}> $pairs موبایل‌ها باید normalize شده باشند
     * @return array{ok:bool,sent:int,failed:int,message:string}
     */
    public static function send(array $pairs): array {
        global $CFG;
        if (!self::configured()) {
            return ['ok' => false, 'sent' => 0, 'failed' => count($pairs), 'message' => 'پیامک تنظیم نشده است.'];
        }
        $sent = 0;
        $failed = 0;
        $lastError = '';
        foreach (array_chunk(array_values($pairs), self::CHUNK) as $chunk) {
            $r = self::call('POST', 'send/liketolike', [
                'lineNumber' => (int)$CFG->sms_line,
                'messageTexts' => array_column($chunk, 'text'),
                'mobiles' => array_column($chunk, 'mobile'),
                'sendDateTime' => null,
            ]);
            if ($r['ok']) {
                $sent += count($chunk);
            } else {
                $failed += count($chunk);
                $lastError = $r['error'];
            }
        }
        $msg = $failed === 0 ? "{$sent} پیامک ارسال شد." : "{$sent} پیامک ارسال شد و {$failed} مورد ناموفق بود ({$lastError}).";
        return ['ok' => $failed === 0 && $sent > 0, 'sent' => $sent, 'failed' => $failed, 'message' => $msg];
    }

    /** @return array{ok:bool,data:?array,error:string} */
    private static function call(string $method, string $path, ?array $body): array {
        global $CFG;
        $base = rtrim((string)($CFG->sms_base_url ?? self::DEFAULT_BASE), '/');
        $ch = curl_init($base . '/' . $path);
        $headers = ['X-API-KEY: ' . trim((string)$CFG->sms_api_key), 'Accept: application/json'];
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            $err = curl_error($ch);
            curl_close($ch);
            Logger::error('network: ' . $err, 'sms');
            return ['ok' => false, 'data' => null, 'error' => $err];
        }
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string)$response, true);
        if (!is_array($data)) {
            Logger::error("non-JSON response (HTTP {$http})", 'sms');
            return ['ok' => false, 'data' => null, 'error' => "پاسخ نامعتبر (HTTP {$http})"];
        }
        if ($http >= 400 || (int)($data['status'] ?? 0) !== 1) {
            $why = (string)($data['message'] ?? ('HTTP ' . $http));
            Logger::error('rejected: ' . $why, 'sms');
            return ['ok' => false, 'data' => $data, 'error' => $why];
        }
        return ['ok' => true, 'data' => $data, 'error' => ''];
    }
}
