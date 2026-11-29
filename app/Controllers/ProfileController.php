<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use App\Services\PhotoService;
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

    public function photo(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $relative = trim((string) ($user['photo_path'] ?? ''));
        $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/profiles');
        $path = $relative !== '' ? realpath(dirname(__DIR__, 2) . '/' . ltrim($relative, '/')) : false;
        if (!$root || !$path || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            exit;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public function photoUpload(): string
    {
        Auth::requireLogin();
        Csrf::validate($_POST['_csrf'] ?? null);
        $user = Auth::user();
        $newPath = PhotoService::store($_FILES['photo'] ?? null, 'profiles');
        if ($newPath === null) {
            Flash::add('warning', 'Sélectionnez une image avant de l’envoyer.');
            header('Location: /profile');
            exit;
        }
        $this->pdo->prepare('UPDATE users SET photo_path = :photo_path WHERE id = :id')->execute(['photo_path' => $newPath, 'id' => $user['id']]);
        $this->removeOldPhoto((string) ($user['photo_path'] ?? ''));
        Audit::log($this->pdo, 'profile.photo_updated', 'user', (string) $user['id']);
        Flash::add('success', 'Votre image de profil a été mise à jour.');
        header('Location: /profile');
        exit;
    }

    private function removeOldPhoto(string $relative): void
    {
        $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/profiles');
        $path = $relative !== '' ? realpath(dirname(__DIR__, 2) . '/' . ltrim($relative, '/')) : false;
        if ($root && $path && is_file($path) && str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            @unlink($path);
        }
    }
}
