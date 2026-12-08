<?php
declare(strict_types=1);

/**
 * Self-contained JSON API for login, register, and document requests.
 * Lives under app/views/api and reuses the app's bootstrap + session auth.
 */

if (!defined('APP_PATH')) {
    require __DIR__ . '/../../config/config.php';
}

require __DIR__ . '/AuthController.php';
require __DIR__ . '/RequestController.php';

header('Content-Type: application/json; charset=utf-8');

if (!function_exists('apiJson')) {
    function apiJson(int $code, array $data): void
    {
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

if (!function_exists('apiBody')) {
    function apiBody(): array
    {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        return is_array($data) ? $data : [];
    }
}

if (!function_exists('apiRequireAuth')) {
    function apiRequireAuth(): array
    {
        $user = auth_user();
        if ($user === null) {
            apiJson(401, ['ok' => false, 'error' => 'Unauthenticated']);
        }
        return $user;
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = is_string($uri) ? $uri : '/';

// Strip the subdirectory prefix when the app is not the document root.
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($base !== '' && $base !== '/' && strpos($uri, $base) === 0) {
    $uri = substr($uri, strlen($base));
}
$uri = '/' . trim($uri, '/');

// Remove the /api entry prefix so routes read as /login, /register, /request, /requests.
if (str_starts_with($uri, '/api')) {
    $uri = '/api' === $uri ? '/' : substr($uri, 4);
}
$uri = '/' . trim($uri, '/');

$route = $method . ' ' . $uri;

switch ($route) {
    case 'POST /login':
        (new \App\Controllers\Api\AuthController())->login();
        break;
    case 'POST /register':
        (new \App\Controllers\Api\AuthController())->register();
        break;
    case 'POST /logout':
        (new \App\Controllers\Api\AuthController())->logout();
        break;
    case 'POST /request':
        apiRequireAuth();
        (new \App\Controllers\Api\RequestController())->store();
        break;
    case 'GET /requests':
        apiRequireAuth();
        (new \App\Controllers\Api\RequestController())->index();
        break;
    case 'GET /request':
    case 'GET /request-details':
        apiRequireAuth();
        (new \App\Controllers\Api\RequestController())->show();
        break;
    default:
        apiJson(404, ['ok' => false, 'error' => 'Not found']);
}
