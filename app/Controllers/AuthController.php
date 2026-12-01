<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use App\Services\Mailer;
use PDO;

final class AuthController
{
    public function __construct(private PDO $pdo, private array $config)
    {
    }

    public function showLogin(): string
    {
        if (Auth::check()) {
            header('Location: /dashboard');
            exit;
        }
        return View::render('auth/login', ['title' => 'Connexion']);
    }

    public function login(): string
    {
        try {
            Csrf::validate($_POST['_csrf'] ?? null);
        } catch (\RuntimeException) {
            Flash::add('warning', 'Le formulaire de connexion a expiré. Veuillez le remplir à nouveau.');
            header('Location: /login');
            exit;
        }
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            Flash::add('danger', 'Veuillez renseigner votre identifiant et votre mot de passe.');
            header('Location: /login');
            exit;
        }

        if (!Auth::login($identifier, $password)) {
            Flash::add('danger', 'Identifiants invalides ou compte temporairement verrouillé.');
            header('Location: /login');
            exit;
        }

        $redirect = (string) ($_SESSION['auth_intended_url'] ?? '/dashboard');
        unset($_SESSION['auth_intended_url']);
        if (!str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) $redirect = '/dashboard';
        header('Location: ' . $redirect);
        exit;
    }

    public function logout(): string
    {
        Csrf::validate($_POST['_csrf'] ?? null);
        Auth::logout();
        session_start();
        Flash::add('success', 'Vous êtes déconnecté.');
        header('Location: /login');
        exit;
    }

    public function showForgotPassword(): string
    {
        return View::render('auth/forgot-password', ['title' => 'Mot de passe oublié']);
    }

    public function forgotPassword(): string
    {
        Csrf::validate($_POST['_csrf'] ?? null);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $statement = $this->pdo->prepare("SELECT id, email FROM users WHERE email = :email AND status = 'active' LIMIT 1");
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $insert = $this->pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
            $insert->execute(['user_id' => $user['id'], 'token_hash' => hash('sha256', $token)]);
            $url = rtrim($this->config['url'], '/') . '/reset-password?token=' . urlencode($token);
            $sent = Mailer::send($this->config, $user['email'], 'Réinitialisation de votre mot de passe', '<p>Utilisez ce lien dans l’heure :</p><p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">Réinitialiser mon mot de passe</a></p>');
            Audit::log($this->pdo, 'auth.password_reset_requested', 'user', (string) $user['id']);
            if (!$sent) {
                error_log('Lien de réinitialisation non envoyé pour ' . $user['email'] . ' : ' . $url);
            }
        }

        Flash::add('success', 'Si cette adresse existe, un lien de réinitialisation a été envoyé.');
        header('Location: /forgot-password');
        exit;
    }

    public function showResetPassword(): string
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        if (!$this->validResetToken($token)) {
            Flash::add('danger', 'Ce lien est invalide ou expiré.');
            header('Location: /forgot-password');
            exit;
        }
        return View::render('auth/reset-password', ['title' => 'Nouveau mot de passe', 'token' => $token]);
    }

    public function resetPassword(): string
    {
        Csrf::validate($_POST['_csrf'] ?? null);
        $token = trim((string) ($_POST['token'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!$this->validResetToken($token) || strlen($password) < 10) {
            Flash::add('danger', 'Le lien est invalide ou le mot de passe doit contenir au moins 10 caractères.');
            header('Location: /forgot-password');
            exit;
        }
        $hash = hash('sha256', $token);
        $statement = $this->pdo->prepare('SELECT id, user_id FROM password_reset_tokens WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
        $statement->execute(['token_hash' => $hash]);
        $reset = $statement->fetch();
        $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :user_id')->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'user_id' => $reset['user_id']]);
        $this->pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = :id')->execute(['id' => $reset['id']]);
        Audit::log($this->pdo, 'auth.password_reset_completed', 'user', (string) $reset['user_id']);
        Flash::add('success', 'Votre mot de passe a été modifié.');
        header('Location: /login');
        exit;
    }

    private function validResetToken(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()');
        $statement->execute(['token_hash' => hash('sha256', $token)]);
        return (int) $statement->fetchColumn() === 1;
    }
}
