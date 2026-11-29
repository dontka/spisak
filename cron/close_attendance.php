<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/app/config/config.php';
$pdo = App\Core\Database::connection($config);
$service = new App\Services\AttendanceService($pdo, new DateTimeZone($config['timezone'] ?? 'Africa/Lubumbashi'));
$date = (new DateTimeImmutable('now', new DateTimeZone($config['timezone'] ?? 'Africa/Lubumbashi')))->format('Y-m-d');
$result = $service->closeMissing($date);
echo sprintf("Clôture %s : %d absent(s), %d départ(s) oublié(s).\n", $date, $result['absent'], $result['open_departures']);
