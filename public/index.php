<?php
declare(strict_types=1);

use App\Core\ErrorHandler;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Router;
use App\Core\View;
use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Controllers\UserController;
use App\Controllers\WebAuthnController;
use App\Controllers\EmployeeController;
use App\Controllers\ReferentialController;
use App\Controllers\AttendanceController;
use App\Controllers\AccessController;
use App\Controllers\DashboardController;
use App\Controllers\ReportController;

require dirname(__DIR__) . '/vendor/autoload.php';

// Le serveur PHP intégré utilise ce fichier comme routeur. Les ressources
// existantes doivent rester servies directement par le serveur.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$requestedFile = realpath(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $requestPath));
$publicRoot = realpath(__DIR__);
if ($requestPath !== '/' && $requestedFile !== false && $publicRoot !== false && is_file($requestedFile) && str_starts_with($requestedFile, $publicRoot . DIRECTORY_SEPARATOR)) {
    return false;
}

$config = require dirname(__DIR__) . '/app/config/config.php';

if (($config['force_https'] ?? false) && (($_SERVER['HTTPS'] ?? 'off') === 'off') && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https')) {
    $host = $_SERVER['HTTP_HOST'] ?? parse_url($config['url'], PHP_URL_HOST);
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(self), camera=(self), microphone=()');
if (($config['production'] ?? false) && (($config['force_https'] ?? false) || ($_SERVER['HTTPS'] ?? 'off') !== 'off')) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Les navigateurs acceptent WebAuthn sur localhost, mais peuvent refuser
// une adresse IP comme identifiant RP. En local, conserver une URL stable.
$requestHost = $_SERVER['HTTP_HOST'] ?? '';
$configuredRpId = trim((string) ($_ENV['WEBAUTHN_RP_ID'] ?? ''));
if (($config['env'] ?? 'local') === 'local' && $configuredRpId === '' && preg_match('/^(?:127\.0\.0\.1|\[::1\]|::1)(?::(\d+))?$/', $requestHost, $matches) === 1) {
    $port = isset($matches[1]) ? ':' . $matches[1] : '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    header('Location: ' . $scheme . '://localhost' . $port . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
    exit;
}
ErrorHandler::register($config);

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Isoler Spisak des autres applications Laragon qui utilisent PHPSESSID.
    session_name('SPISAKSESSID');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    // Conserver la session après la fermeture du navigateur ou de la PWA.
    // La durée est configurable en secondes et vaut dix ans par défaut.
    $sessionLifetime = max(86400, (int) ($_ENV['SESSION_LIFETIME'] ?? 315360000));
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $requestIsHttps = ($_SERVER['HTTPS'] ?? 'off') !== 'off' || $forwardedProto === 'https';
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'httponly' => true,
        'secure' => ($config['force_https'] ?? false) || $requestIsHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$pdo = Database::connection($config);
Auth::configure($pdo);
$authController = new AuthController($pdo, $config);
$userController = new UserController($pdo);
$profileController = new ProfileController($pdo);
$webAuthnController = new WebAuthnController($pdo, $config);
$employeeController = new EmployeeController($pdo);
$referentialController = new ReferentialController($pdo);
$attendanceController = new AttendanceController($pdo, $config);
$accessController = new AccessController($pdo);
$dashboardController = new DashboardController($pdo);
$reportController = new ReportController($pdo);
$router = new Router();
$router->get('/', static fn (): string => View::render('home', [
    'title' => 'Accueil',
    'flash' => Flash::consume(),
]));
$router->get('/guide', static function (): string {
    Auth::requirePermission('guide.view');
    return View::render('guide', ['title' => 'Guide utilisateur']);
});
$router->get('/health', static fn (): string => json_encode([
    'app' => $config['name'],
    'status' => 'ok',
    'timestamp' => date(DATE_ATOM),
], JSON_THROW_ON_ERROR));
$router->get('/login', [$authController, 'showLogin']);
$router->post('/login', [$authController, 'login']);
$router->post('/passkeys/options', [$webAuthnController, 'loginOptions']);
$router->post('/passkeys/login', [$webAuthnController, 'login']);
$router->post('/logout', [$authController, 'logout']);
$router->get('/forgot-password', [$authController, 'showForgotPassword']);
$router->post('/forgot-password', [$authController, 'forgotPassword']);
$router->get('/reset-password', [$authController, 'showResetPassword']);
$router->post('/reset-password', [$authController, 'resetPassword']);
$router->get('/dashboard', [$dashboardController, 'index']);
$router->get('/admin/reports', [$reportController, 'index']);
$router->get('/admin/reports/export', [$reportController, 'export']);
$router->get('/attendance', [$attendanceController, 'mobile']);
$router->get('/attendance/history', [$attendanceController, 'history']);
$router->post('/attendance/corrections', [$attendanceController, 'requestCorrection']);
$router->post('/attendance/clock-in', [$attendanceController, 'clockIn']);
$router->post('/attendance/clock-out', [$attendanceController, 'clockOut']);
$router->get('/attendance/qr/employee/{id}', [$attendanceController, 'qrEmployee']);
$router->post('/attendance/qr/employee/{id}/clock', [$attendanceController, 'qrEmployeeClock']);
$router->get('/attendance/qr/site', [$attendanceController, 'siteScan']);
$router->post('/attendance/qr/site/clock', [$attendanceController, 'siteScanClock']);
$router->get('/profile', [$profileController, 'show']);
$router->get('/profile/photo', [$profileController, 'photo']);
$router->post('/profile/photo', [$profileController, 'photoUpload']);
$router->post('/profile/password', [$profileController, 'password']);
$router->post('/profile/passkeys/options', [$webAuthnController, 'registrationOptions']);
$router->post('/profile/passkeys/register', [$webAuthnController, 'register']);
$router->post('/profile/passkeys/{id}/delete', [$webAuthnController, 'remove']);
$router->get('/admin/users', [$userController, 'index']);
$router->get('/admin/users/create', [$userController, 'create']);
$router->post('/admin/users/store', [$userController, 'store']);
$router->get('/admin/users/bulk-link', [$userController, 'bulkCreate']);
$router->post('/admin/users/bulk-link', [$userController, 'bulkStore']);
$router->get('/admin/users/{id}/edit', [$userController, 'edit']);
$router->post('/admin/users/{id}/update', [$userController, 'update']);
$router->post('/admin/users/{id}/toggle', [$userController, 'toggle']);
$router->post('/admin/users/{id}/delete', [$userController, 'delete']);
$router->post('/admin/users/bulk-delete', [$userController, 'bulkDelete']);
$router->get('/admin/access', [$accessController, 'index']);
$router->post('/admin/access/roles/save', [$accessController, 'saveRole']);
$router->post('/admin/access/roles/{id}/delete', [$accessController, 'deleteRole']);
$router->post('/admin/access/permissions/save', [$accessController, 'savePermission']);
$router->post('/admin/access/permissions/{id}/delete', [$accessController, 'deletePermission']);
$router->post('/admin/access/role-permissions/save', [$accessController, 'saveRolePermissions']);
$router->post('/admin/access/types/save', [$accessController, 'saveType']);
$router->post('/admin/access/types/{id}/delete', [$accessController, 'deleteType']);
$router->get('/admin/referentials', [$referentialController, 'index']);
$router->post('/admin/referentials/save', [$referentialController, 'save']);
$router->get('/admin/referentials/{kind}/{id}/edit', [$referentialController, 'edit']);
$router->post('/admin/referentials/{kind}/{id}/delete', [$referentialController, 'delete']);
$router->get('/admin/employees', [$employeeController, 'index']);
$router->get('/admin/employees/create', [$employeeController, 'create']);
$router->post('/admin/employees/store', [$employeeController, 'store']);
$router->post('/admin/employees/import', [$employeeController, 'import']);
$router->get('/admin/employees/export', [$employeeController, 'export']);
$router->get('/admin/projects/{id}/assignments', [$employeeController, 'projectAssignments']);
$router->get('/admin/employees/{id}/show', [$employeeController, 'show']);
$router->get('/admin/employees/{id}/attendance', [$attendanceController, 'history']);
$router->get('/admin/employees/{id}/photo', [$employeeController, 'photo']);
$router->get('/admin/employees/{id}/badge.png', [$employeeController, 'badgePng']);
$router->get('/admin/employees/{id}/badge.pdf', [$employeeController, 'badgePdf']);
$router->post('/admin/employees/{id}/qr/rotate', [$employeeController, 'rotateQr']);
$router->get('/admin/employees/{id}/edit', [$employeeController, 'edit']);
$router->post('/admin/employees/{id}/update', [$employeeController, 'update']);
$router->post('/admin/employees/{id}/delete', [$employeeController, 'delete']);
$router->post('/admin/employees/bulk-delete', [$employeeController, 'bulkDelete']);
$router->post('/admin/employees/{id}/assign', [$employeeController, 'assign']);
$router->post('/admin/employees/{id}/assignments/{assignment_id}/delete', [$employeeController, 'unassign']);
$router->get('/admin/attendance', [$attendanceController, 'admin']);
$router->post('/admin/attendance/save', [$attendanceController, 'saveManual']);
$router->post('/admin/attendance/save-bulk', [$attendanceController, 'saveBulk']);
$router->get('/admin/attendance/site-qr', [$attendanceController, 'siteQr']);
$router->post('/admin/attendance/site-qr/settings', [$attendanceController, 'saveQrSettings']);
$router->post('/admin/attendance/corrections/{id}', [$attendanceController, 'reviewCorrection']);

echo $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
