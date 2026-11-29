<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use PDO;

final class AccessController
{
    public function __construct(private PDO $pdo) {}

    public function index(): string
    {
        Auth::requirePermission('users.view');
        return $this->render();
    }

    public function saveRole(): string
    {
        $id = (int) ($_POST['id'] ?? 0);
        Auth::requirePermission($id > 0 ? 'users.edit' : 'users.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $description = trim((string) ($_POST['description'] ?? '')) ?: null;
        if ($name === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            throw new \InvalidArgumentException('Le nom et le slug du rôle sont obligatoires. Le slug doit utiliser des lettres minuscules, chiffres et tirets.');
        }
        if ($id > 0) {
            $current = $this->find('roles', $id);
            if (!$current) throw new \InvalidArgumentException('Rôle introuvable.');
            if ($current['slug'] === 'super-admin' && $slug !== 'super-admin') throw new \InvalidArgumentException('Le slug du rôle super-administrateur ne peut pas être modifié.');
            $statement = $this->pdo->prepare('UPDATE roles SET name=:name,slug=:slug,description=:description WHERE id=:id');
            $statement->execute(compact('name', 'slug', 'description', 'id'));
            $action = 'access.role_updated';
        } else {
            $statement = $this->pdo->prepare('INSERT INTO roles (name,slug,description) VALUES (:name,:slug,:description)');
            $statement->execute(compact('name', 'slug', 'description'));
            $id = (int) $this->pdo->lastInsertId();
            $action = 'access.role_created';
        }
        Audit::log($this->pdo, $action, 'role', (string) $id);
        Flash::add('success', 'Rôle enregistré.');
        header('Location: /admin/access');
        exit;
    }

    public function deleteRole(array $params): string
    {
        Auth::requirePermission('users.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        $role = $this->find('roles', $id);
        if (!$role) throw new \InvalidArgumentException('Rôle introuvable.');
        if ($role['slug'] === 'super-admin' || $id === (int) (Auth::user()['role_id'] ?? 0)) throw new \InvalidArgumentException('Ce rôle système ne peut pas être supprimé.');
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE role_id=:id');
        $check->execute(['id' => $id]);
        if ((int) $check->fetchColumn() > 0) throw new \InvalidArgumentException('Ce rôle est encore utilisé par des comptes utilisateurs.');
        $this->pdo->prepare('DELETE FROM roles WHERE id=:id')->execute(['id' => $id]);
        Audit::log($this->pdo, 'access.role_deleted', 'role', (string) $id);
        Flash::add('success', 'Rôle supprimé.');
        header('Location: /admin/access');
        exit;
    }

    public function savePermission(): string
    {
        $id = (int) ($_POST['id'] ?? 0);
        Auth::requirePermission($id > 0 ? 'users.edit' : 'users.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $name = strtolower(trim((string) ($_POST['name'] ?? '')));
        $description = trim((string) ($_POST['description'] ?? '')) ?: null;
        if (!preg_match('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/', $name)) throw new \InvalidArgumentException('Le nom de permission est invalide.');
        if ($id > 0) {
            $statement = $this->pdo->prepare('UPDATE permissions SET name=:name,description=:description WHERE id=:id');
            $statement->execute(compact('name', 'description', 'id'));
            $action = 'access.permission_updated';
        } else {
            $statement = $this->pdo->prepare('INSERT INTO permissions (name,description) VALUES (:name,:description)');
            $statement->execute(compact('name', 'description'));
            $id = (int) $this->pdo->lastInsertId();
            $action = 'access.permission_created';
        }
        Audit::log($this->pdo, $action, 'permission', (string) $id);
        Flash::add('success', 'Permission enregistrée.');
        header('Location: /admin/access');
        exit;
    }

    public function deletePermission(array $params): string
    {
        Auth::requirePermission('users.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        if (!$this->find('permissions', $id)) throw new \InvalidArgumentException('Permission introuvable.');
        $this->pdo->prepare('DELETE FROM permissions WHERE id=:id')->execute(['id' => $id]);
        Audit::log($this->pdo, 'access.permission_deleted', 'permission', (string) $id);
        Flash::add('success', 'Permission supprimée.');
        header('Location: /admin/access');
        exit;
    }

    public function saveRolePermissions(): string
    {
        Auth::requirePermission('users.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $roleId = (int) ($_POST['role_id'] ?? 0);
        $permissions = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['permission_ids'] ?? [])))));
        if (!$this->find('roles', $roleId)) throw new \InvalidArgumentException('Rôle introuvable.');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM role_permissions WHERE role_id=:role_id')->execute(['role_id' => $roleId]);
            $insert = $this->pdo->prepare('INSERT INTO role_permissions (role_id,permission_id) SELECT :role_id,id FROM permissions WHERE id=:permission_id');
            foreach ($permissions as $permissionId) $insert->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
        Audit::log($this->pdo, 'access.role_permissions_updated', 'role', (string) $roleId, ['permission_ids' => $permissions]);
        Flash::add('success', 'Autorisations du rôle mises à jour.');
        header('Location: /admin/access?role_id=' . $roleId);
        exit;
    }

    public function saveType(): string
    {
        $id = (int) ($_POST['id'] ?? 0);
        Auth::requirePermission($id > 0 ? 'personnel.edit' : 'personnel.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
        if ($name === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) throw new \InvalidArgumentException('Le nom et le slug du type sont obligatoires.');
        if ($id > 0) {
            $statement = $this->pdo->prepare('UPDATE personnel_types SET name=:name,slug=:slug,status=:status WHERE id=:id');
            $statement->execute(compact('name', 'slug', 'status', 'id'));
        } else {
            $statement = $this->pdo->prepare('INSERT INTO personnel_types (name,slug,status) VALUES (:name,:slug,:status)');
            $statement->execute(compact('name', 'slug', 'status'));
            $id = (int) $this->pdo->lastInsertId();
        }
        Audit::log($this->pdo, 'access.personnel_type_saved', 'personnel_type', (string) $id);
        Flash::add('success', 'Type de personnel enregistré.');
        header('Location: /admin/access');
        exit;
    }

    public function deleteType(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        if (!$this->find('personnel_types', $id)) throw new \InvalidArgumentException('Type de personnel introuvable.');
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM employees WHERE personnel_type_id=:id');
        $check->execute(['id' => $id]);
        if ((int) $check->fetchColumn() > 0) throw new \InvalidArgumentException('Ce type est encore utilisé par des employés.');
        $this->pdo->prepare('DELETE FROM personnel_types WHERE id=:id')->execute(['id' => $id]);
        Audit::log($this->pdo, 'access.personnel_type_deleted', 'personnel_type', (string) $id);
        Flash::add('success', 'Type de personnel supprimé.');
        header('Location: /admin/access');
        exit;
    }

    private function render(): string
    {
        $roles = $this->paginate('roles', 'SELECT * FROM roles ORDER BY name');
        $permissions = $this->paginate('permissions', 'SELECT * FROM permissions ORDER BY name');
        $types = $this->paginate('types', 'SELECT * FROM personnel_types ORDER BY name');
        $roleId = (int) ($_GET['role_id'] ?? 0);
        if ($roleId < 1 && $roles['items'] !== []) $roleId = (int) $roles['items'][0]['id'];
        $selectedPermissions = [];
        if ($roleId > 0) {
            $statement = $this->pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id=:role_id');
            $statement->execute(['role_id' => $roleId]);
            $selectedPermissions = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        $editRole = $this->find('roles', (int) ($_GET['edit_role'] ?? 0));
        $editPermission = $this->find('permissions', (int) ($_GET['edit_permission'] ?? 0));
        $editType = $this->find('personnel_types', (int) ($_GET['edit_type'] ?? 0));
        return View::render('access/index', ['title' => 'Rôles et autorisations', 'roles' => $roles['items'], 'permissions' => $permissions['items'], 'types' => $types['items'], 'pagination' => ['roles' => $roles['meta'], 'permissions' => $permissions['meta'], 'types' => $types['meta']], 'allRoles' => $this->pdo->query('SELECT id,name FROM roles ORDER BY name')->fetchAll(), 'allPermissions' => $this->pdo->query('SELECT id,name,description FROM permissions ORDER BY name')->fetchAll(), 'selectedRoleId' => $roleId, 'selectedPermissions' => $selectedPermissions, 'editRole' => $editRole ?: [], 'editPermission' => $editPermission ?: [], 'editType' => $editType ?: []]);
    }

    private function paginate(string $key, string $query, int $perPage = 10): array
    {
        $table = ['roles' => 'roles', 'permissions' => 'permissions', 'types' => 'personnel_types'][$key];
        $page = max(1, (int) ($_GET[$key . '_page'] ?? 1));
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $statement = $this->pdo->prepare($query . ' LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();
        return ['items' => $statement->fetchAll(), 'meta' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'param' => $key . '_page']];
    }

    private function find(string $table, int $id): ?array
    {
        $allowed = ['roles', 'permissions', 'personnel_types'];
        if (!in_array($table, $allowed, true) || $id < 1) return null;
        $statement = $this->pdo->prepare("SELECT * FROM {$table} WHERE id=:id");
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }
}
