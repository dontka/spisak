<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class QrTokenService
{
    public function __construct(private PDO $pdo, private string $baseUrl, private \DateTimeZone $timezone)
    {
    }

    public function createSiteToken(int $userId, ?int $officeId = null, int $minutes = 10): array
    {
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $hash = hash('sha256', $raw);
        $expires = (new \DateTimeImmutable('now', $this->timezone))->modify('+' . max(1, $minutes) . ' minutes')->format('Y-m-d H:i:s');
        $statement = $this->pdo->prepare('INSERT INTO qr_tokens (token_hash,scope,office_id,expires_at,created_by) VALUES (:token_hash,"site",:office_id,:expires_at,:created_by)');
        $statement->execute(['token_hash' => $hash, 'office_id' => $officeId, 'expires_at' => $expires, 'created_by' => $userId]);
        return ['token' => $raw, 'expires_at' => $expires, 'url' => rtrim($this->baseUrl, '/') . '/attendance/qr/site?token=' . rawurlencode($raw)];
    }

    public function validateSiteToken(string $raw): ?array
    {
        if ($raw === '') return null;
        $statement = $this->pdo->prepare('SELECT * FROM qr_tokens WHERE token_hash=:token_hash AND scope="site" AND expires_at > NOW() AND used_at IS NULL LIMIT 1');
        $statement->execute(['token_hash' => hash('sha256', $raw)]);
        return $statement->fetch() ?: null;
    }
}
