<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Audit
{
    public static function log(PDO $pdo, string $action, ?string $entityType = null, ?string $entityId = null, array $details = []): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, ip_address, user_agent, details)
             VALUES (:user_id, :action, :entity_type, :entity_id, :ip_address, :user_agent, :details)'
        );
        $statement->execute([
            'user_id' => $_SESSION['user_id'] ?? null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
