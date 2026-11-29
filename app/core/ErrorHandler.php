<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(array $config): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', $config['debug'] ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $config['root'] . '/storage/logs/php-error.log');

        set_exception_handler(static function (Throwable $exception) use ($config): void {
            error_log((string) $exception);
            http_response_code(500);

            if ($config['debug']) {
                echo '<pre>' . htmlspecialchars((string) $exception, ENT_QUOTES, 'UTF-8') . '</pre>';
                return;
            }

            echo View::render('errors/500', ['title' => 'Erreur serveur']);
        });
    }
}
