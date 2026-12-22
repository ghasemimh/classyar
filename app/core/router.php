<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
require_once __DIR__ . '/../services/csrf.php';
require_once __DIR__ . '/../services/bootstrap.php';

class Router {
    protected static $routes = [];
    protected static $basePath;
    // مسیرهایی که مودل (از دامنه‌ی دیگر) به آن POST می‌کند؛ با JWT و state محافظت می‌شوند، نه توکن CSRF سشن.
    protected static $csrfExemptPaths = ['lti/login', 'lti/launch'];

    protected static $guards = [];

    /**
     * @param array $guard ['public' => true] بدون ورود | ['auth' => true] هر کاربر واردشده | ['can' => 'قابلیت'] طبق «دسترسی‌ها».
     *                     مسیر بدون گارد صریح، به‌صورت پیش‌فرض بسته است (۴۰۳).
     */
    public static function get($route, $controller, array $guard = []) {
        self::$routes['GET'][$route] = $controller;
        self::$guards['GET'][$route] = $guard;
    }

    public static function post($route, $controller, array $guard = []) {
        self::$routes['POST'][$route] = $controller;
        self::$guards['POST'][$route] = $guard;
    }

    /** برای تست و صفحهٔ دسترسی‌ها: گارد ثبت‌شدهٔ هر مسیر. */
    public static function guards(): array {
        return self::$guards;
    }

    protected static function allowed(array $guard): bool {
        if (!empty($guard['public']) || !empty($guard['auth'])) {
            return true;
        }
        if (!empty($guard['can'])) {
            return Auth::can((string)$guard['can']);
        }
        return false;   // گارد نداشتن = بسته
    }

    protected static function deny() {
        global $MSG;
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (str_contains($accept, 'application/json') || str_contains(strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'xmlhttprequest')) {
            if (ob_get_length()) {
                ob_clean();
            }
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'msg' => $MSG->notallowed ?? 'forbidden'], JSON_UNESCAPED_UNICODE);
            exit();
        }
        return self::abort(403);
    }

    public static function dispatch() {
        global $CFG;

        $uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $method = $_SERVER['REQUEST_METHOD'];
        self::$basePath = $CFG->routerbasepath;

        // حذف base path
        if (strpos($uri, self::$basePath) === 0) {
            $path = substr($uri, strlen(self::$basePath));
        } else {
            $path = $uri;
        }
        $path = trim($path, '/');

        // حالت تعمیر (هنگام آپدیت یا دستی): فقط مدیر و صفحه‌های ورود
        require_once __DIR__ . '/../services/maintenance.php';
        Maintenance::guard($path);

        if (!isset(self::$routes[$method])) {
            return self::abort(405);
        }

        if ($method === 'POST' && !in_array($path, self::$csrfExemptPaths, true) && !Csrf::validateRequest($_POST, $_SERVER)) {
            return self::abortCsrf();
        }

        foreach (self::$routes[$method] as $route => $controller) {

            // route → regex با named params
            $routePattern = preg_replace(
                '/\{([a-zA-Z0-9_]+)\}/u',
                '(?P<$1>[^/]+)',
                trim($route, '/')
            );

            $routePattern = "#^{$routePattern}$#";

            if (preg_match($routePattern, $path, $matches)) {

                // حذف match کامل
                unset($matches[0]);

                // پارامترهای عددی (دقیقاً مثل قبل)
                $numericParams = array_values(
                    array_filter($matches, 'is_int', ARRAY_FILTER_USE_KEY)
                );

                // پارامترهای نام‌دار
                $namedParams = array_filter(
                    $matches,
                    'is_string',
                    ARRAY_FILTER_USE_KEY
                );

                // ترکیب هر دو (backward compatible)
                $routeParams = array_merge($numericParams, $namedParams);

                if (!self::allowed(self::$guards[$method][$route] ?? [])) {
                    return self::deny();
                }

                // هر درخواست تغییردهنده در «ورود به‌جای کاربر» جداگانه ثبت می‌شود.
                if ($method === 'POST' && !empty($_SESSION['IMPERSONATOR']) && $path !== 'impersonate/stop' && class_exists('ActivityLog', false)) {
                    ActivityLog::record('impersonation.request', null, null, 'درخواست در حالت ورود به‌جای کاربر', ['path' => $path]);
                }

                list($controllerName, $action) = explode('@', $controller);

                $controllerFile = __DIR__ . '/../controllers/' . strtolower($controllerName) . '.php';
                if (!file_exists($controllerFile)) {
                    return self::abort(404);
                }

                require_once $controllerFile;

                if (!class_exists($controllerName)) {
                    return self::abort(500);
                }

                $controllerInstance = new $controllerName();

                if (!method_exists($controllerInstance, $action)) {
                    return self::abort(404);
                }

                $request = [
                    'get'   => $_GET,
                    'post'  => $_POST,
                    'route' => $routeParams,
                ];

                call_user_func_array([$controllerInstance, $action], [$request]);
                return;
            }
        }

        self::abort(404);
    }

    public static function abort($code = 404) {
        http_response_code($code);
        $errorView = __DIR__ . "/../views/errors/{$code}.php";
        if (file_exists($errorView)) {
            require $errorView;
            exit();
        }
        // کدهایی که صفحهٔ اختصاصی ندارند (۴۰۵، ۵۰۰، …) از همان صفحهٔ خطای مشترک رد می‌شوند.
        $titles = [405 => 'روش درخواست نامعتبر', 500 => 'خطای داخلی'];
        Bootstrap::errorPage((int)$code, $titles[(int)$code] ?? 'خطا', 'درخواست شما انجام نشد. اگر تکرار شد، به مدیر سامانه خبر بدهید.', 'http_' . (int)$code);
    }

    private static function abortCsrf() {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isJson = str_contains($accept, 'application/json')
            || str_contains(strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'xmlhttprequest');

        if ($isJson) {
            if (ob_get_length()) {
                ob_clean();
            }
            http_response_code(419);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'msg' => 'درخواست نامعتبر است. صفحه را رفرش کنید و دوباره تلاش کنید.'
            ]);
            exit();
        }

        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code(419);
        $msg = 'درخواست نامعتبر است. صفحه را رفرش کنید و دوباره تلاش کنید.';
        $errorView = __DIR__ . '/../views/errors/400.php';
        if (file_exists($errorView)) {
            require $errorView;
        } else {
            echo '419 Invalid request';
        }
        exit();
    }
}
