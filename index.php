<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Controllers\RequestController;
use App\Core\Router;

require __DIR__ . '/app/config/config.php';
require __DIR__ . '/app/helpers.php';

// Forward /api/* to the self-contained JSON API.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($basePath !== '' && $basePath !== '/' && strpos($requestPath, $basePath) === 0) {
    $requestPath = substr($requestPath, strlen($basePath));
}
$requestPath = '/' . trim($requestPath, '/');
if ($requestPath === '/api' || strpos($requestPath, '/api/') === 0) {
    require __DIR__ . '/app/views/api/index.php';
    exit;
}

$router = new Router();

// The login screen is the default display at /.
$router->get('/', [AuthController::class, 'showLogin']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);

$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);

$router->get('/logout', [AuthController::class, 'logout']);

// Placeholder destination after authentication is implemented.
$router->get('/dashboard', [HomeController::class, 'index']);
$router->get('/profile', [HomeController::class, 'profile']);

$router->get('/admin', [AdminController::class, 'index']);
$router->post('/admin/action', [AdminController::class, 'action']);

$router->get('/request', [RequestController::class, 'create']);
$router->post('/request', [RequestController::class, 'store']);
$router->get('/requests', [RequestController::class, 'index']);
$router->get('/request-details', [RequestController::class, 'show']);
$router->get('/documents', [RequestController::class, 'documents']);
$router->get('/attachment', [RequestController::class, 'attachment']);

$router->dispatch();
