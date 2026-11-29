<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use App\Services\WebAuthnService;
use PDO;

final class ProfileController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function show(): string
    {
        Auth::requireLogin();
        $user = Auth::user();
        $webauthn = new WebAuthnService($this->pdo, require dirname(__DIR__) . '/config/config.php');
        return View::render('profile/index', ['title' => 'Mon profil', 'user' => $user, 'passkeys' => $webauthn->credentialsForUser((int) $user['id'])]);
    }

    public function password(): string
    {
        Auth::requireLogin();
        Csrf::validate($_POST['_csrf'] ?? null);
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $user = Auth::user();
        if (!$user || !password_verify($current, $user['password_hash']) || strlen($new) < 10) {
            Flash::add('danger', 'Mot de passe actuel invalide ou nouveau mot de passe trop court.');
            header('Location: /profile');
            exit;
        }
        $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id')->execute(['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'id' => $user['id']]);
        Audit::log($this->pdo, 'profile.password_changed', 'user', (string) $user['id']);
        Flash::add('success', 'Votre mot de passe a été modifié.');
        header('Location: /profile');
        exit;
    }
}
