<?php
/**
 * Front Controller
 * All requests go through this file
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

// Load Composer autoloader for vendor dependencies
require_once __DIR__ . '/../vendor/autoload.php';

// Set up autoloading for app classes
spl_autoload_register(function ($class) {
    // Only autoload classes in the App namespace
    $prefix = 'App\\';
    $base_dir = __DIR__ . '/../src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Load required classes
require_once __DIR__ . '/../src/Services/AuthService.php';
require_once __DIR__ . '/../src/Controllers/BaseController.php';
require_once __DIR__ . '/../src/Controllers/AuthController.php';
require_once __DIR__ . '/../src/Controllers/ApiController.php';
require_once __DIR__ . '/../src/Controllers/OAuthController.php';
require_once __DIR__ . '/../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../src/Utils/Router.php';

// Load environment variables using Dotenv
use Dotenv\Dotenv;

if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

// Load configuration
$config = require __DIR__ . '/../config/app.php';
$appConfig = $config;
ini_set('display_errors', !empty($config['debug']) ? '1' : '0');

// Initialize database (class file has no connect-on-include side effects)
require_once __DIR__ . '/../secure/database.php';
$dashboardDB = new SecureDashboardDB();
$dashboardDB->cleanupExpiredSessions();

// Set up secure session
$isSecureRequest = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
session_set_cookie_params([
    'lifetime' => $config['session_lifetime'],
    'path' => '/',
    'domain' => '',
    'secure' => $isSecureRequest,
    'httponly' => true,
    'samesite' => 'Lax' // Lax allows cookies on OAuth redirects
]);

// CRITICAL: For widget API requests, use read-only session mode to prevent blocking
// This allows multiple widget requests to run in parallel
$isWidgetRequest = strpos($_SERVER['REQUEST_URI'] ?? '', '/api/services/widgets/') !== false;
if ($isWidgetRequest) {
    // Read-only session: reads data and closes immediately, no locking
    session_start(['read_and_close' => true]);
} else {
    // Normal session for other requests (login, etc.)
    ini_set('session.lazy_write', '1'); // Only write if session data changed
    session_start();
}

// Initialize services
$authService = new AuthService($dashboardDB);
$authMiddleware = new AuthMiddleware($authService);

// Initialize controllers
$authController = new AuthController($authService, $config);
$apiController = new ApiController($dashboardDB, $authService);
$oauthController = new App\Controllers\OAuthController();

// Initialize router
$router = new Router();

// Define routes
$router->get('/', function() {
    // Serve the main dashboard page
    include __DIR__ . '/../templates/dashboard.php';
});

$router->post('/login', function() use ($authController) {
    $authController->login();
});
$router->post('/logout', function() use ($authController) {
    $authController->logout();
});
$router->get('/currentUser', function() use ($authController) {
    $authController->currentUser();
});

// API routes for authentication
$router->post('/api/login', function() use ($authController) {
    $authController->login();
});
$router->post('/api/logout', function() use ($authController) {
    $authController->logout();
});
$router->get('/api/currentUser', function() use ($authController) {
    $authController->currentUser();
});
$router->post('/api/changePassword', function() use ($authController) {
    $authController->changePassword();
});
$router->post('/changePassword', function() use ($authController) {
    $authController->changePassword();
});

// OAuth routes
$router->get('/oauth/basecamp/authorize', function() use ($oauthController) {
    $oauthController->basecampAuthorize();
});
$router->get('/oauth/basecamp/callback', function() use ($oauthController) {
    $oauthController->basecampCallback();
});
$router->post('/oauth/basecamp/disconnect', function() use ($oauthController) {
    $oauthController->basecampDisconnect();
});

// API routes
$router->get('/api/readWidgetData', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->readWidgetData();
});
$router->post('/api/writeWidgetData', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->writeWidgetData();
});
$router->get('/api/readAppSettings', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->readAppSettings();
});
$router->post('/api/writeAppSettings', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->writeAppSettings();
});
$router->get('/api/readWidgetConfigs', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->readWidgetConfigs();
});
$router->post('/api/writeWidgetConfigs', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->writeWidgetConfigs();
});
$router->get('/api/testAuth', function() use ($apiController) {
    $apiController->testAuth();
});
$router->get('/api/sessionTest', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->sessionTest();
});

// Dynamic widget data routes
$router->get('/api/services/widgets', function() use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $apiController->listServiceWidgets();
});

$router->get('/api/services/widgets/{widgetName}', function($widgetName) use ($apiController, $authMiddleware) {
    $authMiddleware->handle();
    $_GET['widget'] = $widgetName;
    $apiController->handleWidgetRequest();
});

// Widget refresh endpoint (forces cache refresh)
$router->post('/api/services/widgets/{widgetName}/refresh', function($widgetName) use ($apiController, $authMiddleware) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start(['read_and_close' => true]);
    }
    $authMiddleware->handle();
    $_GET['widget'] = $widgetName;
    $_GET['refresh'] = 'true';
    $apiController->handleWidgetRequest();
});

// Dispatch router for non-action requests
$method = Router::getMethod();
$uri = Router::getUri();
$router->dispatch($method, $uri);
