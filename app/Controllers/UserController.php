<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Phone;
use App\Core\View;
use PDO;

final class UserController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): string
    {
        Auth::requirePermission('users.view');
        $users = $this->pdo->query('SELECT u.id, u.full_name, u.email, u.matricule, u.employee_id, u.status, u.last_login_at, r.name AS role_name, e.matricule AS employee_matricule, CONCAT(e.first_name, " ", e.last_name) AS employee_name FROM users u INNER JOIN roles r ON r.id = u.role_id LEFT JOIN employees e ON e.id = u.employee_id ORDER BY u.full_name')->fetchAll();
        return View::render('users/index', ['title' => 'Utilisateurs', 'users' => $users]);
    }

    public function create(): string
    {
        Auth::requirePermission('users.create');
        return View::render('users/form', ['title' => 'Nouvel utilisateur', 'user' => null, 'roles' => $this->roles(), 'employees' => $this->employees(), 'action' => '/admin/users/store']);
    }

    public function bulkCreate(): string
    {
        Auth::requirePermission('users.create');
        return View::render('users/bulk', ['title' => 'Liaison en masse', 'employees' => $this->unlinkedEmployees(), 'roles' => $this->roles()]);
    }

    public function bulkStore(): string
    {
        Auth::requirePermission('users.create');
        Csrf::validate($_POST['_csrf'] ?? null);

        $employeeIds = array_values(array_unique(array_map('intval', (array) ($_POST['employee_ids'] ?? []))));
        $roleId = (int) ($_POST['role_id'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        if ($employeeIds === [] || $roleId < 1 || strlen($password) < 10) {
            throw new \InvalidArgumentException('Sélectionnez au moins un employé, un rôle et un mot de passe d’au moins 10 caractères.');
        }

        $roleCheck = $this->pdo->prepare('SELECT COUNT(*) FROM roles WHERE id = :id');
        $roleCheck->execute(['id' => $roleId]);
        if ((int) $roleCheck->fetchColumn() !== 1) {
            throw new \InvalidArgumentException('Le rôle sélectionné est introuvable.');
        }

        $placeholders = implode(',', array_fill(0, count($employeeIds), '?'));
        $statement = $this->pdo->prepare('SELECT e.id, e.matricule, e.first_name, e.post_name, e.last_name, e.email, e.phone FROM employees e LEFT JOIN users u ON u.employee_id = e.id WHERE e.id IN (' . $placeholders . ') AND e.status = "active" AND u.id IS NULL ORDER BY e.last_name, e.first_name');
        $statement->execute($employeeIds);
        $employees = $statement->fetchAll();

        $created = 0;
        $skipped = [];
        $emails = [];
        $phones = [];
        $insert = $this->pdo->prepare('INSERT INTO users (role_id, employee_id, matricule, email, phone, full_name, password_hash, status) VALUES (:role_id, :employee_id, :matricule, :email, :phone, :full_name, :password_hash, "active")');
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            foreach ($employees as $employee) {
                $email = strtolower(trim((string) ($employee['email'] ?? '')));
                $fullName = trim(implode(' ', array_filter([$employee['first_name'], $employee['post_name'], $employee['last_name']])));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skipped[] = $fullName . ' : e-mail manquant ou invalide';
                    continue;
                }
                if (isset($emails[$email])) {
                    $skipped[] = $fullName . ' : e-mail identique à un autre employé sélectionné';
                    continue;
                }
                $emailCheck = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
                $emailCheck->execute(['email' => $email]);
                if ((int) $emailCheck->fetchColumn() > 0) {
                    $skipped[] = $fullName . ' : un compte utilise déjà cet e-mail';
                    continue;
                }
                $phone = $this->normalizePhone($employee['phone'] ?? null);
                if ($phone !== null) {
                    if (isset($phones[$phone])) {
                        $skipped[] = $fullName . ' : numéro de téléphone identique à un autre employé sélectionné';
                        continue;
                    }
                    $phoneCheck = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE phone = :phone');
                    $phoneCheck->execute(['phone' => $phone]);
                    if ((int) $phoneCheck->fetchColumn() > 0) {
                        $skipped[] = $fullName . ' : numéro de téléphone déjà utilisé';
                        continue;
                    }
                }
                $insert->execute(['role_id' => $roleId, 'employee_id' => $employee['id'], 'matricule' => $employee['matricule'], 'email' => $email, 'phone' => $phone, 'full_name' => $fullName, 'password_hash' => $passwordHash]);
                $emails[$email] = true;
                if ($phone !== null) $phones[$phone] = true;
                $created++;
                Audit::log($this->pdo, 'user.created_from_employee', 'user', (string) $this->pdo->lastInsertId(), ['employee_id' => $employee['id'], 'email' => $email]);
            }
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }

        $message = $created . ' compte(s) créé(s) et lié(s) automatiquement aux fiches employé(s).';
        if ($skipped !== []) $message .= ' Ignoré(s) : ' . implode(' | ', $skipped);
        Flash::add($created > 0 ? 'success' : 'warning', $message);
        header('Location: /admin/users');
        exit;
    }

    public function store(): string
    {
        Auth::requirePermission('users.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $data = $this->validatedInput(true);
        $statement = $this->pdo->prepare('INSERT INTO users (role_id, employee_id, matricule, email, phone, full_name, password_hash, status) VALUES (:role_id, :employee_id, :matricule, :email, :phone, :full_name, :password_hash, :status)');
        $statement->execute($data);
        $id = (string) $this->pdo->lastInsertId();
        Audit::log($this->pdo, 'user.created', 'user', $id, ['email' => $data['email'], 'role_id' => $data['role_id']]);
        Flash::add('success', 'Utilisateur créé.');
        header('Location: /admin/users');
        exit;
    }

    public function edit(array $params): string
    {
        Auth::requirePermission('users.edit');
        $user = $this->find((int) $params['id']);
        if (!$user) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Utilisateur introuvable']);
        }
        return View::render('users/form', ['title' => 'Modifier un utilisateur', 'user' => $user, 'roles' => $this->roles(), 'employees' => $this->employees((int) $user['id']), 'action' => '/admin/users/' . $user['id'] . '/update']);
    }

    public function update(array $params): string
    {
        Auth::requirePermission('users.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $user = $this->find((int) $params['id']);
        if (!$user) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Utilisateur introuvable']);
        }
        $data = $this->validatedInput(false, (int) $user['id']);
        $sql = 'UPDATE users SET role_id = :role_id, employee_id = :employee_id, matricule = :matricule, email = :email, phone = :phone, full_name = :full_name, status = :status';
        if ($data['password_hash'] !== null) {
            $sql .= ', password_hash = :password_hash';
        } else {
            unset($data['password_hash']);
        }
        $sql .= ' WHERE id = :id';
        $data['id'] = $user['id'];
        $statement = $this->pdo->prepare($sql);
        $statement->execute($data);
        Audit::log($this->pdo, 'user.updated', 'user', (string) $user['id']);
        Flash::add('success', 'Utilisateur mis à jour.');
        header('Location: /admin/users');
        exit;
    }

    public function toggle(array $params): string
    {
        Auth::requirePermission('users.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $user = $this->find((int) $params['id']);
        if ($user && (int) $user['id'] !== (int) Auth::user()['id']) {
            $status = $user['status'] === 'active' ? 'inactive' : 'active';
            $this->pdo->prepare('UPDATE users SET status = :status WHERE id = :id')->execute(['status' => $status, 'id' => $user['id']]);
            Audit::log($this->pdo, 'user.status_changed', 'user', (string) $user['id'], ['status' => $status]);
        }
        header('Location: /admin/users');
        exit;
    }

    public function delete(array $params): string
    {
        Auth::requirePermission('users.delete');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        if ($id === (int) (Auth::user()['id'] ?? 0)) {
            throw new \InvalidArgumentException('Vous ne pouvez pas supprimer votre propre compte.');
        }
        $user = $this->find($id);
        if ($user) {
            $this->pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id' => $id]);
            Audit::log($this->pdo, 'user.deleted', 'user', (string) $id, ['email' => $user['email']]);
            Flash::add('success', 'Utilisateur supprimé.');
        }
        header('Location: /admin/users');
        exit;
    }

    public function bulkDelete(): string
    {
        Auth::requirePermission('users.delete');
        Csrf::validate($_POST['_csrf'] ?? null);
        $currentId = (int) (Auth::user()['id'] ?? 0);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['user_ids'] ?? [])), static fn (int $id): bool => $id > 0 && $id !== $currentId)));
        if ($ids === []) {
            Flash::add('warning', 'Sélectionnez au moins un utilisateur différent de votre compte.');
            header('Location: /admin/users');
            exit;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare('DELETE FROM users WHERE id IN (' . $placeholders . ')');
        $statement->execute($ids);
        $deleted = $statement->rowCount();
        Audit::log($this->pdo, 'user.bulk_deleted', 'user', null, ['ids' => $ids, 'count' => $deleted]);
        Flash::add('success', $deleted . ' utilisateur(s) supprimé(s).');
        header('Location: /admin/users');
        exit;
    }

    private function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    private function roles(): array
    {
        return $this->pdo->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();
    }

    private function employees(?int $userId = null): array
    {
        $statement = $this->pdo->prepare('SELECT e.id, e.matricule, e.first_name, e.last_name FROM employees e LEFT JOIN users linked ON linked.employee_id = e.id AND linked.id <> :user_id WHERE linked.id IS NULL ORDER BY e.last_name, e.first_name');
        $statement->execute(['user_id' => $userId ?? 0]);
        return $statement->fetchAll();
    }

    private function unlinkedEmployees(): array
    {
        return $this->pdo->query('SELECT e.id, e.matricule, e.first_name, e.post_name, e.last_name, e.email, e.job_title, d.name AS department_name, o.name AS office_name FROM employees e LEFT JOIN users u ON u.employee_id = e.id LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN offices o ON o.id = e.office_id WHERE u.id IS NULL AND e.status = "active" ORDER BY e.last_name, e.first_name')->fetchAll();
    }

    private function validatedInput(bool $passwordRequired, ?int $userId = null): array
    {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = $this->normalizePhone($_POST['phone'] ?? null);
        $password = (string) ($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim((string) ($_POST['full_name'] ?? '')) === '' || (int) ($_POST['role_id'] ?? 0) < 1 || ($passwordRequired && strlen($password) < 10) || (!$passwordRequired && $password !== '' && strlen($password) < 10)) {
            throw new \InvalidArgumentException('Données utilisateur invalides. Le mot de passe doit contenir au moins 10 caractères.');
        }
        $employeeId = (int) ($_POST['employee_id'] ?? 0) ?: null;
        if ($employeeId !== null) {
            $employeeStatement = $this->pdo->prepare('SELECT COUNT(*) FROM employees WHERE id = :id');
            $employeeStatement->execute(['id' => $employeeId]);
            if ((int) $employeeStatement->fetchColumn() !== 1) {
                throw new \InvalidArgumentException('L’employé sélectionné est introuvable.');
            }
            $employeePhoneStatement = $this->pdo->prepare('SELECT phone FROM employees WHERE id = :id');
            $employeePhoneStatement->execute(['id' => $employeeId]);
            if ($phone === null) $phone = $this->normalizePhone($employeePhoneStatement->fetchColumn());
            $linkedStatement = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE employee_id = :employee_id AND id <> :user_id');
            $linkedStatement->execute(['employee_id' => $employeeId, 'user_id' => $userId ?? 0]);
            if ((int) $linkedStatement->fetchColumn() > 0) {
                throw new \InvalidArgumentException('Cet employé est déjà lié à un autre compte.');
            }
        }
        if ($phone !== null) {
            $phoneStatement = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE phone = :phone AND id <> :user_id');
            $phoneStatement->execute(['phone' => $phone, 'user_id' => $userId ?? 0]);
            if ((int) $phoneStatement->fetchColumn() > 0) {
                throw new \InvalidArgumentException('Ce numéro de téléphone est déjà utilisé par un autre compte.');
            }
        }
        return [
            'role_id' => (int) $_POST['role_id'],
            'employee_id' => $employeeId,
            'matricule' => trim((string) ($_POST['matricule'] ?? '')) ?: null,
            'email' => $email,
            'phone' => $phone,
            'full_name' => trim((string) $_POST['full_name']),
            'password_hash' => $password === '' ? null : password_hash($password, PASSWORD_DEFAULT),
            'status' => in_array($_POST['status'] ?? 'active', ['active', 'inactive', 'locked'], true) ? $_POST['status'] : 'active',
        ];
    }

    private function normalizePhone(mixed $value): ?string
    {
        return Phone::normalize($value);
    }
}
