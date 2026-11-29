<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/app/config/config.php';

use App\Core\Database;

$pdo = Database::connection($config);
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL UNIQUE, executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$files = glob(dirname(__FILE__) . '/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

foreach ($files as $file) {
    $name = basename($file);
    $check = $pdo->prepare('SELECT COUNT(*) FROM migrations WHERE migration = :migration');
    $check->execute(['migration' => $name]);
    if ((int) $check->fetchColumn() > 0) {
        continue;
    }
    try {
        $pdo->exec((string) file_get_contents($file));
        $insert = $pdo->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
        $insert->execute(['migration' => $name]);
        echo "Migration exécutée : {$name}\n";
    } catch (Throwable $exception) {
        throw $exception;
    }
}
