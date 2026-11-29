<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use PDO;
use Symfony\Component\Uid\Uuid;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\EmptyTrustPath;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;

final class WebAuthnService
{
    private const REGISTRATION_SESSION_KEY = 'webauthn_registration_options';
    private const LOGIN_SESSION_KEY = 'webauthn_login_options';

    private readonly \Symfony\Component\Serializer\SerializerInterface $serializer;
    private readonly CeremonyStepManagerFactory $ceremonyFactory;
    private readonly string $rpId;
    private readonly string $origin;
    private readonly string $rpName;

    public function __construct(private PDO $pdo, array $config)
    {
        $this->rpId = (string) ($config['webauthn']['rp_id'] ?? parse_url($config['url'], PHP_URL_HOST) ?? 'localhost');
        $this->origin = (string) ($config['webauthn']['origin'] ?? $config['url']);
        $this->rpName = (string) ($config['webauthn']['rp_name'] ?? 'Spisak');

        $attestationManager = new AttestationStatementSupportManager();
        $this->serializer = (new WebauthnSerializerFactory($attestationManager))->create();
        $this->ceremonyFactory = new CeremonyStepManagerFactory();
        $this->ceremonyFactory->setAllowedOrigins([$this->origin]);
    }

    /** @return array<string, mixed> */
    public function registrationOptions(array $user): array
    {
        $exclude = [];
        $query = $this->pdo->prepare('SELECT credential_id, transports FROM webauthn_credentials WHERE user_id = :user_id');
        $query->execute(['user_id' => $user['id']]);
        foreach ($query->fetchAll() as $credential) {
            $exclude[] = PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                (string) $credential['credential_id'],
                $this->decodeTransports($credential['transports'])
            );
        }

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create($this->rpName, $this->rpId),
            PublicKeyCredentialUserEntity::create(
                (string) $user['email'],
                $this->userHandle((int) $user['id']),
                (string) $user['full_name']
            ),
            random_bytes(32),
            [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257),
            ],
            AuthenticatorSelectionCriteria::create(
                null,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $exclude,
            60000,
            null,
            [PublicKeyCredentialCreationOptions::HINT_CLIENT_DEVICE, PublicKeyCredentialCreationOptions::HINT_HYBRID]
        );

        $_SESSION[self::REGISTRATION_SESSION_KEY] = serialize($options);
        return $this->serializer->normalize($options);
    }

    /** @return array<string, mixed> */
    public function loginOptions(): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            random_bytes(32),
            $this->rpId,
            [],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            60000,
            null,
            [PublicKeyCredentialRequestOptions::HINT_CLIENT_DEVICE, PublicKeyCredentialRequestOptions::HINT_HYBRID]
        );

        $_SESSION[self::LOGIN_SESSION_KEY] = serialize($options);
        return $this->serializer->normalize($options);
    }

    public function register(array $payload, int $userId, string $name = 'Passkey'): void
    {
        $options = $this->consumeOptions(self::REGISTRATION_SESSION_KEY, PublicKeyCredentialCreationOptions::class);
        $credential = $this->deserializeCredential($payload);
        $response = $credential->response;
        $response instanceof \Webauthn\AuthenticatorAttestationResponse || throw new \RuntimeException('Réponse WebAuthn d’inscription invalide.');

        $record = AuthenticatorAttestationResponseValidator::create(
            $this->ceremonyFactory->creationCeremony()
        )->check($response, $options, $this->rpId);

        if (!hash_equals($this->userHandle($userId), $record->userHandle)) {
            throw new \RuntimeException('La passkey ne correspond pas à cet utilisateur.');
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO webauthn_credentials
             (user_id, credential_id, public_key, user_handle, aaguid, attestation_type, sign_count, transports, backup_eligible, backup_status, uv_initialized)
             VALUES (:user_id, :credential_id, :public_key, :user_handle, :aaguid, :attestation_type, :sign_count, :transports, :backup_eligible, :backup_status, :uv_initialized)'
        );
        $insert->execute([
            'user_id' => $userId,
            'credential_id' => $record->publicKeyCredentialId,
            'public_key' => $record->credentialPublicKey,
            'user_handle' => $record->userHandle,
            'aaguid' => $record->aaguid->toRfc4122(),
            'attestation_type' => $record->attestationType,
            'sign_count' => $record->counter,
            'transports' => json_encode($record->transports, JSON_THROW_ON_ERROR),
            'backup_eligible' => $record->backupEligible,
            'backup_status' => $record->backupStatus,
            'uv_initialized' => $record->uvInitialized,
        ]);
    }

    public function authenticate(array $payload): int
    {
        $options = $this->consumeOptions(self::LOGIN_SESSION_KEY, PublicKeyCredentialRequestOptions::class);
        $credential = $this->deserializeCredential($payload);
        $credentialId = $credential->rawId;
        $query = $this->pdo->prepare('SELECT * FROM webauthn_credentials WHERE credential_id = :credential_id LIMIT 1');
        $query->execute(['credential_id' => $credentialId]);
        $stored = $query->fetch();
        $stored || throw new \RuntimeException('Passkey inconnue.');

        $record = $this->recordFromDatabase($stored);
        $response = $credential->response;
        $response instanceof \Webauthn\AuthenticatorAssertionResponse || throw new \RuntimeException('Réponse WebAuthn de connexion invalide.');
        $updated = AuthenticatorAssertionResponseValidator::create($this->ceremonyFactory->requestCeremony())
            ->check($record, $response, $options, $this->rpId, $response->userHandle ?? $record->userHandle);

        $update = $this->pdo->prepare(
            'UPDATE webauthn_credentials SET sign_count = :sign_count, backup_eligible = :backup_eligible, backup_status = :backup_status, uv_initialized = :uv_initialized, last_used_at = NOW() WHERE id = :id'
        );
        $update->execute([
            'sign_count' => $updated->counter,
            'backup_eligible' => $updated->backupEligible,
            'backup_status' => $updated->backupStatus,
            'uv_initialized' => $updated->uvInitialized,
            'id' => $stored['id'],
        ]);

        return (int) $stored['user_id'];
    }

    /** @return array<int, array<string, mixed>> */
    public function credentialsForUser(int $userId): array
    {
        $query = $this->pdo->prepare('SELECT id, name, transports, last_used_at, created_at FROM webauthn_credentials WHERE user_id = :user_id ORDER BY created_at DESC');
        $query->execute(['user_id' => $userId]);
        return $query->fetchAll();
    }

    public function removeCredential(int $id, int $userId): void
    {
        $query = $this->pdo->prepare('DELETE FROM webauthn_credentials WHERE id = :id AND user_id = :user_id');
        $query->execute(['id' => $id, 'user_id' => $userId]);
    }

    public function userHandle(int $userId): string
    {
        return hash('sha256', 'spisak:webauthn:user:' . $userId, true);
    }

    /** @return array<string, mixed> */
    private function consumeOptions(string $key, string $class): object
    {
        $serialized = $_SESSION[$key] ?? null;
        unset($_SESSION[$key]);
        if (!is_string($serialized)) {
            throw new \RuntimeException('La cérémonie WebAuthn a expiré. Veuillez recommencer.');
        }
        $options = unserialize($serialized, ['allowed_classes' => true]);
        if (!$options instanceof $class) {
            throw new \RuntimeException('Options WebAuthn invalides.');
        }
        return $options;
    }

    private function deserializeCredential(array $payload): PublicKeyCredential
    {
        $credential = $payload['credential'] ?? null;
        is_array($credential) || throw new \RuntimeException('Données WebAuthn manquantes.');
        $decoded = $this->serializer->denormalize($credential, PublicKeyCredential::class, 'json');
        $decoded instanceof PublicKeyCredential || throw new \RuntimeException('Identifiant WebAuthn invalide.');
        return $decoded;
    }

    private function recordFromDatabase(array $stored): CredentialRecord
    {
        return CredentialRecord::create(
            (string) $stored['credential_id'],
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            $this->decodeTransports($stored['transports']),
            (string) $stored['attestation_type'],
            EmptyTrustPath::create(),
            Uuid::fromString((string) $stored['aaguid']),
            (string) $stored['public_key'],
            (string) $stored['user_handle'],
            (int) $stored['sign_count'],
            null,
            $stored['backup_eligible'] === null ? null : (bool) $stored['backup_eligible'],
            $stored['backup_status'] === null ? null : (bool) $stored['backup_status'],
            $stored['uv_initialized'] === null ? null : (bool) $stored['uv_initialized'],
        );
    }

    /** @return string[] */
    private function decodeTransports(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_string'));
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }
}
