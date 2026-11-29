<?php
declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__, 2);

if (class_exists(Dotenv::class) && is_file($root . DIRECTORY_SEPARATOR . '.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Africa/Lubumbashi');

$requestHost = $_SERVER['HTTP_HOST'] ?? null;
$requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$requestRpId = $requestHost ? (parse_url($requestScheme . '://' . $requestHost, PHP_URL_HOST) ?: $requestHost) : null;
$defaultUrl = rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/');
$webauthnRpId = trim((string) ($_ENV['WEBAUTHN_RP_ID'] ?? '')) ?: ($requestRpId ?: (parse_url($defaultUrl, PHP_URL_HOST) ?: 'localhost'));
$webauthnOrigin = trim((string) ($_ENV['WEBAUTHN_ORIGIN'] ?? '')) ?: ($requestHost ? $requestScheme . '://' . $requestHost : $defaultUrl);

return [
    'name' => $_ENV['APP_NAME'] ?? 'Spisak',
    'env' => $_ENV['APP_ENV'] ?? 'local',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/'),
    'webauthn' => [
        'rp_id' => $webauthnRpId,
        'rp_name' => $_ENV['WEBAUTHN_RP_NAME'] ?? 'Spisak',
        'origin' => rtrim($webauthnOrigin, '/'),
    ],
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Africa/Lubumbashi',
    'root' => $root,
    'database' => [
        'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
        'port' => $_ENV['DB_PORT'] ?? '3306',
        'name' => $_ENV['DB_NAME'] ?? 'spisak',
        'user' => $_ENV['DB_USER'] ?? 'root',
        'pass' => $_ENV['DB_PASS'] ?? '',
    ],
];
