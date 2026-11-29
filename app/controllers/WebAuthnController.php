<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Services\WebAuthnService;
use PDO;
use Throwable;

final class WebAuthnController
{
    private WebAuthnService $webauthn;

    public function __construct(private PDO $pdo, array $config)
    {
        $this->webauthn = new WebAuthnService($pdo, $config);
    }

    public function registrationOptions(): never
    {
        Auth::requireLogin();
        $this->validateJsonCsrf();
        $this->json($this->webauthn->registrationOptions(Auth::user()));
    }

    public function register(): never
    {
        Auth::requireLogin();
        $payload = $this->validateJsonCsrf();
        try {
            $user = Auth::user();
            $this->webauthn->register($payload, (int) $user['id'], trim((string) ($payload['name'] ?? 'Passkey')) ?: 'Passkey');
            Audit::log($this->pdo, 'auth.passkey_registered', 'user', (string) $user['id']);
            $this->json(['message' => 'Passkey enregistrée avec succès.']);
        } catch (Throwable $exception) {
            $this->json(['message' => $this->safeMessage($exception)], 422);
        }
    }

    public function loginOptions(): never
    {
        $this->validateJsonCsrf();
        $this->json($this->webauthn->loginOptions());
    }

    public function login(): never
    {
        $payload = $this->validateJsonCsrf();
        try {
            $userId = $this->webauthn->authenticate($payload);
            Auth::loginUserId($userId);
            $this->json(['redirect' => '/dashboard']);
        } catch (Throwable $exception) {
            $this->json(['message' => $this->safeMessage($exception)], 422);
        }
    }

    public function remove(array $params): never
    {
        Auth::requireLogin();
        Csrf::validate($_POST['_csrf'] ?? null);
        $this->webauthn->removeCredential((int) ($params['id'] ?? 0), (int) Auth::user()['id']);
        Flash::add('success', 'La passkey a été supprimée.');
        header('Location: /profile');
        exit;
    }

    /** @return array<string, mixed> */
    private function validateJsonCsrf(): array
    {
        $payload = json_decode(file_get_contents('php://input') ?: '{}', true);
        is_array($payload) || throw new \RuntimeException('Requête JSON invalide.');
        Csrf::validate(isset($payload['csrf']) ? (string) $payload['csrf'] : null);
        return $payload;
    }

    /** @param array<string, mixed> $payload */
    private function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_THROW_ON_ERROR);
        exit;
    }

    private function safeMessage(Throwable $exception): string
    {
        error_log('WebAuthn: ' . $exception->getMessage());
        return 'La passkey n’a pas pu être validée. Vérifiez votre appareil et réessayez.';
    }
}
