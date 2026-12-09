<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * خطای قابل‌نمایش در جریان LTI. reason یک کد کوتاه است که به کاربر پیام فارسی نشان می‌دهد؛
 * جزئیات فقط در لاگ سرور نوشته می‌شود.
 */
class LtiException extends RuntimeException {
    public string $reason;

    public function __construct(string $reason, string $detail = '') {
        $this->reason = $reason;
        parent::__construct($detail !== '' ? "{$reason}: {$detail}" : $reason);
    }
}

/**
 * LTI 1.3 (OIDC launch) — سمت Tool. مودل نقش Platform را دارد.
 *
 * جریان:
 *   1) beginLogin()    ← مودل کاربر را به lti/login می‌فرستد؛ ما state/nonce می‌سازیم و به مودل برمی‌گردانیم.
 *   2) completeLaunch() ← مودل id_token (JWT امضاشده) را به lti/launch می‌فرستد؛ ما اعتبارسنجی می‌کنیم
 *                         و شناسه‌ی کاربر مودل (claim: sub) را برمی‌گردانیم.
 */
class LtiService {
    public const BINDING_COOKIE = 'classyar_lti';
    private const CLAIM = 'https://purl.imsglobal.org/spec/lti/claim/';
    private const JWKS_TTL = 3600;          // مدت اعتبار کش کلیدها
    private const JWKS_MIN_REFETCH = 60;    // حداقل فاصله‌ی دو دریافت اجباری کلید

    /* ------------------------------------------------------------------ */
    /*  مرحله ۱: شروع ورود (OIDC third-party initiated login)               */
    /* ------------------------------------------------------------------ */

    /**
     * @return array [string $redirectUrl, string $bindingCookieValue]
     */
    public static function beginLogin(array $params, ?int $now = null): array {
        global $CFG, $LTI;
        $now ??= time();
        self::assertConfigured();

        $iss = (string)($params['iss'] ?? '');
        if (!hash_equals((string)$LTI->issuer, $iss)) {
            throw new LtiException('bad_issuer', substr($iss, 0, 200));
        }

        $clientId = (string)($params['client_id'] ?? '');
        if ($clientId !== '' && !hash_equals((string)$LTI->client_id, $clientId)) {
            throw new LtiException('bad_client');
        }

        $deployment = (string)($params['lti_deployment_id'] ?? '');
        if ($deployment !== '' && !hash_equals((string)$LTI->deployment_id, $deployment)) {
            throw new LtiException('bad_deployment');
        }

        $loginHint = (string)($params['login_hint'] ?? '');
        $messageHint = (string)($params['lti_message_hint'] ?? '');
        if ($loginHint === '' || strlen($loginHint) > 4096 || strlen($messageHint) > 4096) {
            throw new LtiException('bad_request', 'login_hint');
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $binding = bin2hex(random_bytes(32));

        self::purgeStates($now);
        DB::query(
            "INSERT INTO {$CFG->ltistatestable} (state, nonce, bind_hash, created_at)
             VALUES (:state, :nonce, :bind_hash, :created_at)",
            [
                ':state' => $state,
                ':nonce' => $nonce,
                ':bind_hash' => hash('sha256', $binding),
                ':created_at' => $now,
            ]
        );

        $query = [
            'scope' => 'openid',
            'response_type' => 'id_token',
            'client_id' => (string)$LTI->client_id,
            'redirect_uri' => (string)$LTI->launch_url,
            'login_hint' => $loginHint,
            'state' => $state,
            'response_mode' => 'form_post',
            'nonce' => $nonce,
            'prompt' => 'none',
        ];
        if ($messageHint !== '') {
            $query['lti_message_hint'] = $messageHint;
        }

        $base = (string)$LTI->auth_url;
        $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return [$url, $binding];
    }

    /* ------------------------------------------------------------------ */
    /*  مرحله ۲: دریافت و اعتبارسنجی id_token                               */
    /* ------------------------------------------------------------------ */

    /**
     * @return int شناسه‌ی کاربر در مودل (mdl_id)
     */
    public static function completeLaunch(array $post, array $cookies, ?int $now = null): int {
        global $LTI;
        $now ??= time();
        self::assertConfigured();

        $idToken = (string)($post['id_token'] ?? '');
        $state = (string)($post['state'] ?? '');
        if ($idToken === '' || strlen($idToken) > 20000 || !preg_match('/^[a-f0-9]{64}$/', $state)) {
            throw new LtiException('bad_request', 'id_token/state');
        }

        // state یک‌بارمصرف است و قبل از هر کار دیگری مصرف می‌شود.
        $row = self::consumeState($state, $now);
        if (!$row) {
            throw new LtiException('bad_state');
        }

        // اتصال state به همان مرورگری که ورود را شروع کرده (جلوگیری از login CSRF).
        $binding = (string)($cookies[self::BINDING_COOKIE] ?? '');
        if ($binding !== '') {
            if (!preg_match('/^[a-f0-9]{64}$/', $binding) || !hash_equals((string)$row['bind_hash'], hash('sha256', $binding))) {
                throw new LtiException('bad_binding');
            }
        } elseif (!empty($LTI->require_binding)) {
            throw new LtiException('bad_binding', 'cookie missing');
        }

        try {
            [, $claims] = self::verifyJwt($idToken, self::fetchJwks(false, $now));
        } catch (LtiException $e) {
            if ($e->reason !== 'unknown_key') {
                throw $e;
            }
            // شاید مودل کلیدش را عوض کرده؛ یک‌بار (با محدودیت زمانی) دوباره می‌گیریم.
            [, $claims] = self::verifyJwt($idToken, self::fetchJwks(true, $now));
        }

        return self::validateClaims($claims, (string)$row['nonce'], $now);
    }

    /* ------------------------------------------------------------------ */
    /*  اعتبارسنجی ادعاها (بدون وابستگی به دیتابیس)                           */
    /* ------------------------------------------------------------------ */

    /**
     * @return int شناسه‌ی کاربر مودل
     */
    public static function validateClaims(array $claims, string $expectedNonce, int $now): int {
        global $LTI;
        $leeway = max(0, (int)($LTI->leeway ?? 60));

        if (!hash_equals((string)$LTI->issuer, (string)($claims['iss'] ?? ''))) {
            throw new LtiException('bad_issuer', 'token');
        }

        $aud = $claims['aud'] ?? null;
        $auds = is_array($aud) ? $aud : [$aud];
        if (!in_array((string)$LTI->client_id, array_map('strval', array_filter($auds, 'is_scalar')), true)) {
            throw new LtiException('bad_audience');
        }
        if (count($auds) > 1 && (string)($claims['azp'] ?? '') !== (string)$LTI->client_id) {
            throw new LtiException('bad_audience', 'azp');
        }

        $exp = $claims['exp'] ?? null;
        if (!is_int($exp) && !(is_string($exp) && ctype_digit($exp))) {
            throw new LtiException('bad_token', 'exp');
        }
        if ((int)$exp + $leeway < $now) {
            throw new LtiException('token_expired');
        }
        $iat = $claims['iat'] ?? null;
        if (!is_int($iat) && !(is_string($iat) && ctype_digit($iat))) {
            throw new LtiException('bad_token', 'iat');
        }
        if ((int)$iat - $leeway > $now) {
            throw new LtiException('bad_token', 'iat in future');
        }
        if (isset($claims['nbf']) && (int)$claims['nbf'] - $leeway > $now) {
            throw new LtiException('bad_token', 'nbf');
        }

        $nonce = $claims['nonce'] ?? '';
        if (!is_string($nonce) || $expectedNonce === '' || !hash_equals($expectedNonce, $nonce)) {
            throw new LtiException('bad_nonce');
        }

        $deployment = $claims[self::CLAIM . 'deployment_id'] ?? '';
        if (!is_scalar($deployment) || !hash_equals((string)$LTI->deployment_id, (string)$deployment)) {
            throw new LtiException('bad_deployment', 'token');
        }

        if (($claims[self::CLAIM . 'message_type'] ?? '') !== 'LtiResourceLinkRequest') {
            throw new LtiException('bad_message_type', (string)($claims[self::CLAIM . 'message_type'] ?? ''));
        }
        if (($claims[self::CLAIM . 'version'] ?? '') !== '1.3.0') {
            throw new LtiException('bad_version');
        }

        $sub = $claims['sub'] ?? '';
        if (!is_string($sub) || !ctype_digit($sub) || (int)$sub <= 0 || strlen($sub) > 10) {
            throw new LtiException('bad_subject', is_scalar($sub) ? substr((string)$sub, 0, 50) : '');
        }
        return (int)$sub;
    }

    /* ------------------------------------------------------------------ */
    /*  JWT (فقط RS256)                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * @return array [array $header, array $claims]
     */
    public static function verifyJwt(string $jwt, array $jwks): array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new LtiException('bad_token', 'parts');
        }
        [$h64, $p64, $s64] = $parts;

        $header = json_decode(self::b64urlDecode($h64), true);
        $claims = json_decode(self::b64urlDecode($p64), true);
        $signature = self::b64urlDecode($s64);
        if (!is_array($header) || !is_array($claims) || $signature === '') {
            throw new LtiException('bad_token', 'decode');
        }

        // فقط RS256؛ هر الگوریتم دیگر (none، HS256 و ...) رد می‌شود.
        if (($header['alg'] ?? '') !== 'RS256') {
            throw new LtiException('bad_alg', (string)($header['alg'] ?? ''));
        }

        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : null;
        $candidates = [];
        foreach (($jwks['keys'] ?? []) as $key) {
            if (!is_array($key) || ($key['kty'] ?? '') !== 'RSA') continue;
            if (isset($key['use']) && $key['use'] !== 'sig') continue;
            if (isset($key['alg']) && $key['alg'] !== 'RS256') continue;
            if ($kid !== null && ($key['kid'] ?? null) !== $kid) continue;
            $candidates[] = $key;
        }
        if (!$candidates) {
            throw new LtiException('unknown_key', (string)$kid);
        }

        $signedData = $h64 . '.' . $p64;
        foreach ($candidates as $key) {
            $pem = self::jwkToPem($key);
            $public = $pem ? openssl_pkey_get_public($pem) : false;
            if ($public === false) continue;
            if (openssl_verify($signedData, $signature, $public, OPENSSL_ALGO_SHA256) === 1) {
                return [$header, $claims];
            }
        }
        throw new LtiException('bad_signature');
    }

    public static function jwkToPem(array $jwk): ?string {
        if (empty($jwk['n']) || empty($jwk['e'])) {
            return null;
        }
        $n = self::b64urlDecode((string)$jwk['n']);
        $e = self::b64urlDecode((string)$jwk['e']);
        if ($n === '' || $e === '') {
            return null;
        }

        $rsaPublicKey = self::derSeq(self::derInt($n) . self::derInt($e));
        $bitString = "\x03" . self::derLen(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        // AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) + NULL
        $algorithm = self::derSeq("\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01" . "\x05\x00");
        $spki = self::derSeq($algorithm . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($spki), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private static function derLen(int $length): string {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\0");
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derInt(string $binary): string {
        $binary = ltrim($binary, "\0");
        if ($binary === '') {
            $binary = "\0";
        }
        if (ord($binary[0]) > 0x7F) {
            $binary = "\0" . $binary;
        }
        return "\x02" . self::derLen(strlen($binary)) . $binary;
    }

    private static function derSeq(string $content): string {
        return "\x30" . self::derLen(strlen($content)) . $content;
    }

    public static function b64urlDecode(string $data): string {
        $data = strtr($data, '-_', '+/');
        $pad = strlen($data) % 4;
        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $out = base64_decode($data, true);
        return $out === false ? '' : $out;
    }

    public static function b64urlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /* ------------------------------------------------------------------ */
    /*  کلیدهای عمومی مودل (JWKS)                                           */
    /* ------------------------------------------------------------------ */

    public static function fetchJwks(bool $force = false, ?int $now = null): array {
        global $CFG, $LTI;
        $now ??= time();
        $file = (string)($LTI->jwks_cache_file ?? ($CFG->dataroot . '/tmp/lti_jwks.json'));

        $cache = null;
        if (is_file($file)) {
            $decoded = json_decode((string)@file_get_contents($file), true);
            if (is_array($decoded) && isset($decoded['fetched_at'], $decoded['jwks']['keys'])) {
                $cache = $decoded;
            }
        }

        if ($cache) {
            $age = $now - (int)$cache['fetched_at'];
            if (!$force && $age >= 0 && $age < self::JWKS_TTL) {
                return $cache['jwks'];
            }
            if ($force && $age >= 0 && $age < self::JWKS_MIN_REFETCH) {
                return $cache['jwks'];
            }
        }

        try {
            $jwks = self::httpGetJson((string)$LTI->jwks_url);
        } catch (LtiException $e) {
            if ($cache) {
                Logger::error('JWKS fetch failed, using stale cache: ' . $e->getMessage(), 'LTI');
                return $cache['jwks'];
            }
            throw $e;
        }

        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, (int)($CFG->directorypermissions ?? 0775), true);
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode(['fetched_at' => $now, 'jwks' => $jwks])) !== false) {
            @rename($tmp, $file);
        }
        return $jwks;
    }

    private static function httpGetJson(string $url): array {
        global $MDL;
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => ($MDL->verify_ssl ?? true) !== false,
            CURLOPT_SSL_VERIFYHOST => (($MDL->verify_ssl ?? true) !== false) ? 2 : 0,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if (!empty($MDL->ca_bundle)) {
            $options[CURLOPT_CAINFO] = (string)$MDL->ca_bundle;
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status !== 200) {
            throw new LtiException('jwks_unavailable', "HTTP {$status} {$error}");
        }
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['keys']) || !is_array($data['keys'])) {
            throw new LtiException('jwks_unavailable', 'invalid JSON');
        }
        return $data;
    }

    /* ------------------------------------------------------------------ */
    /*  ذخیره‌ی state / nonce                                               */
    /* ------------------------------------------------------------------ */

    private static function consumeState(string $state, int $now): ?array {
        global $CFG, $LTI;
        $row = DB::getRow(
            "SELECT state, nonce, bind_hash, created_at FROM {$CFG->ltistatestable} WHERE state = :state LIMIT 1",
            [':state' => $state]
        );
        if (!$row) {
            return null;
        }
        // حذف اتمیک: اگر درخواست هم‌زمان دیگری همین state را مصرف کرده باشد، rowCount صفر است.
        $deleted = DB::query("DELETE FROM {$CFG->ltistatestable} WHERE state = :state", [':state' => $state]);
        if ($deleted->rowCount() !== 1) {
            return null;
        }
        $ttl = max(30, (int)($LTI->state_ttl ?? 300));
        if ($now - (int)$row['created_at'] > $ttl) {
            return null;
        }
        return $row;
    }

    private static function purgeStates(int $now): void {
        global $CFG, $LTI;
        $ttl = max(30, (int)($LTI->state_ttl ?? 300));
        DB::query("DELETE FROM {$CFG->ltistatestable} WHERE created_at < :limit", [':limit' => $now - ($ttl * 2)]);
    }

    /* ------------------------------------------------------------------ */
    /*  کوکی اتصال state به مرورگر                                          */
    /* ------------------------------------------------------------------ */

    public static function isHttps(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function cookiePath(): string {
        global $CFG;
        $path = (string)($CFG->routerbasepath ?? '/');
        return $path !== '' ? $path : '/';
    }

    public static function setBindingCookie(string $value): void {
        global $LTI;
        $https = self::isHttps();
        setcookie(self::BINDING_COOKIE, $value, [
            'expires' => time() + max(30, (int)($LTI->state_ttl ?? 300)),
            'path' => self::cookiePath(),
            'secure' => $https,
            'httponly' => true,
            // درخواست نهایی مودل یک POST بین‌سایتی است؛ فقط SameSite=None کوکی را همراهش می‌فرستد.
            'samesite' => $https ? 'None' : 'Lax',
        ]);
    }

    public static function clearBindingCookie(): void {
        $https = self::isHttps();
        setcookie(self::BINDING_COOKIE, '', [
            'expires' => time() - 3600,
            'path' => self::cookiePath(),
            'secure' => $https,
            'httponly' => true,
            'samesite' => $https ? 'None' : 'Lax',
        ]);
    }

    /* ------------------------------------------------------------------ */

    private static function assertConfigured(): void {
        global $LTI;
        foreach (['issuer', 'client_id', 'deployment_id', 'auth_url', 'jwks_url', 'launch_url'] as $field) {
            if (!isset($LTI->$field) || trim((string)$LTI->$field) === '') {
                throw new LtiException('not_configured', $field);
            }
        }
    }
}
