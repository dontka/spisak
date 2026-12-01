<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;

$root = dirname(__DIR__);
if (is_file($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$required = ['APP_ENV', 'APP_DEBUG', 'APP_URL', 'APP_KEY', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'WEBAUTHN_RP_ID', 'WEBAUTHN_ORIGIN', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_FROM_ADDRESS'];
$missing = array_values(array_filter($required, static fn (string $key): bool => !isset($_ENV[$key]) || trim((string) $_ENV[$key]) === ''));
$errors = [];
$publicFiles = [
    'manifest.json',
    'sw.js',
    'offline.html',
    'assets/images/pwa-icon-192.png',
    'assets/images/pwa-icon-512.png',
];
foreach ($publicFiles as $publicFile) {
    if (!is_file($root . '/public/' . $publicFile)) {
        $errors[] = 'Fichier PWA manquant : public/' . $publicFile;
    }
}
if ($missing !== []) $errors[] = 'Variables manquantes : ' . implode(', ', $missing);
if (($_ENV['APP_ENV'] ?? '') !== 'production') $errors[] = 'APP_ENV doit être production.';
if (filter_var($_ENV['APP_DEBUG'] ?? true, FILTER_VALIDATE_BOOLEAN)) $errors[] = 'APP_DEBUG doit être false.';
if (!str_starts_with((string) ($_ENV['APP_URL'] ?? ''), 'https://')) $errors[] = 'APP_URL doit utiliser HTTPS.';
if (!str_starts_with((string) ($_ENV['WEBAUTHN_ORIGIN'] ?? ''), 'https://')) $errors[] = 'WEBAUTHN_ORIGIN doit utiliser HTTPS.';
if (strlen((string) ($_ENV['APP_KEY'] ?? '')) < 32) $errors[] = 'APP_KEY doit contenir au moins 32 caractères.';
if (($_ENV['DB_USER'] ?? '') === 'root') $errors[] = 'DB_USER ne doit pas être root en production.';

if ($errors !== []) {
    fwrite(STDERR, "Contrôle production échoué :\n- " . implode("\n- ", $errors) . PHP_EOL);
    exit(1);
}

echo "Configuration production minimale valide.\n";
