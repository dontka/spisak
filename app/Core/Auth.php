<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    private static ?PDO $pdo = null;
    private static ?array $user = null;
    private const MAX_FAILURES = 5;
    private const LOCK_MINUTES = 15;

    public static function configure(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function user(): ?array
    {
        if (!isset($_SESSION['user_id']) || !(self::$pdo instanceof PDO)) {
            return null;
        }

        if (self::$user === null) {
            $statement = self::$pdo->prepare(
                'SELECT u.*, r.name AS role_name, r.slug AS role_slug
                 FROM users u INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.id = :id AND u.status = \'active\''
            );
            $statement->execute(['id' => (int) $_SESSION['user_id']]);
            self::$user = $statement->fetch() ?: null;
        }

        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function login(string $identifier, string $password): bool
    {
        if (!(self::$pdo instanceof PDO)) {
            throw new \LogicException('Auth n’est pas configuré.');
        }

        $identifier = trim($identifier);
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (self::isRateLimited($identifier, $ip)) {
            return false;
        }

        $phone = '';
        try {
            $phone = Phone::normalize($identifier) ?? '';
        } catch (\InvalidArgumentException) {
            // The identifier may be an e-mail or a matricule; phone validation
            // must not prevent those authentication methods.
        }
        $statement = self::$pdo->prepare('SELECT * FROM users WHERE email = :email OR matricule = :matricule OR phone = :phone LIMIT 1');
        $statement->execute(['email' => strtolower($identifier), 'matricule' => $identifier, 'phone' => $phone]);
        $user = $statement->fetch() ?: null;
        $valid = $user && $user['status'] === 'active' && password_verify($password, $user['password_hash']);

        $attempt = self::$pdo->prepare('INSERT INTO login_attempts (identifier, ip_address, success) VALUES (:identifier, :ip, :success)');
        $attempt->execute(['identifier' => $identifier, 'ip' => $ip, 'success' => $valid ? 1 : 0]);

        if (!$valid) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        self::$user = null;
        self::$pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')->execute(['id' => $user['id']]);
        Audit::log(self::$pdo, 'auth.login', 'user', (string) $user['id']);
        return true;
    }

    public static function logout(): void
    {
        if (self::check()) {
            Audit::log(self::$pdo, 'auth.logout', 'user', (string) self::user()['id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
        self::$user = null;
    }

    public static function loginUserId(int $userId, string $auditAction = 'auth.login_passkey'): void
    {
        if (!(self::$pdo instanceof PDO)) {
            throw new \LogicException('Auth n’est pas configuré.');
        }
        $statement = self::$pdo->prepare("SELECT id FROM users WHERE id = :id AND status = 'active' LIMIT 1");
        $statement->execute(['id' => $userId]);
        $statement->fetch() || throw new \RuntimeException('Compte utilisateur indisponible.');
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        self::$user = null;
        self::$pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')->execute(['id' => $userId]);
        Audit::log(self::$pdo, $auditAction, 'user', (string) $userId);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
            if ($requestUri !== '' && !str_starts_with($requestUri, '/login')) {
                $_SESSION['auth_intended_url'] = $requestUri;
            }
            Flash::add('warning', 'Veuillez vous connecter pour continuer.');
            header('Location: /login');
            exit;
        }
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user || !(self::$pdo instanceof PDO)) {
            return false;
        }
        if ($user['role_slug'] === 'super-admin') {
            return true;
        }
        $statement = self::$pdo->prepare(
            'SELECT COUNT(*) FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :role_id AND p.name = :permission'
        );
        $statement->execute(['role_id' => $user['role_id'], 'permission' => $permission]);
        return (int) $statement->fetchColumn() > 0;
    }

    public static function requirePermission(string $permission): void
    {
        self::requireLogin();
        if (!self::can($permission)) {
            http_response_code(403);
            echo View::render('errors/403', ['title' => 'Accès refusé']);
            exit;
        }
    }

    private static function isRateLimited(string $identifier, string $ip): bool
    {
        $statement = self::$pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
             AND (identifier = :identifier OR ip_address = :ip)'
        );
        $statement->execute(['identifier' => $identifier, 'ip' => $ip]);
        return (int) $statement->fetchColumn() >= self::MAX_FAILURES;
    }
}
