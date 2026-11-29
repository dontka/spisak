<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use PDO;

final class ReferentialController
{
    public function __construct(private PDO $pdo) {}

    public function index(): string
    {
        Auth::requirePermission('personnel.view');
        return $this->renderIndex();
    }

    public function save(): string
    {
        $isUpdate = (int) ($_POST['id'] ?? 0) > 0;
        Auth::requirePermission($isUpdate ? 'personnel.edit' : 'personnel.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $kind = (string) ($_POST['kind'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $supported = ['department', 'office', 'donor', 'project', 'schedule', 'holiday'];
        if (!in_array($kind, $supported, true) || $name === '' || (in_array($kind, ['department', 'office', 'donor', 'project'], true) && $code === '')) {
            throw new \InvalidArgumentException('Le type, le nom et le code sont obligatoires.');
        }
        if ($kind === 'department') {
            $this->upsert('departments', $id, ['code' => $code, 'name' => $name, 'description' => trim((string) ($_POST['description'] ?? '')) ?: null]);
        } elseif ($kind === 'office') {
            $this->upsert('offices', $id, ['code' => $code, 'name' => $name, 'address' => trim((string) ($_POST['address'] ?? '')) ?: null, 'city' => trim((string) ($_POST['city'] ?? '')) ?: null, 'latitude' => $this->nullableNumber($_POST['latitude'] ?? null), 'longitude' => $this->nullableNumber($_POST['longitude'] ?? null), 'geofence_radius' => max(1, (int) ($_POST['geofence_radius'] ?? 100))]);
        } elseif ($kind === 'donor') {
            $this->upsert('donors', $id, ['code' => $code, 'name' => $name, 'contact_email' => filter_var($_POST['contact_email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null]);
        } elseif ($kind === 'schedule') {
            $start = trim((string) ($_POST['start_time'] ?? ''));
            $end = trim((string) ($_POST['end_time'] ?? ''));
            $days = array_values(array_intersect(array_map('intval', (array) ($_POST['work_days'] ?? [])), [1, 2, 3, 4, 5, 6, 7]));
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end) || $end <= $start || !$days) {
                throw new \InvalidArgumentException('Un horaire valide et au moins un jour travaillé sont obligatoires.');
            }
            $this->upsert('work_schedules', $id, ['name' => $name, 'office_id' => (int) ($_POST['office_id'] ?? 0) ?: null, 'personnel_type_id' => (int) ($_POST['personnel_type_id'] ?? 0) ?: null, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'break_minutes' => max(0, min(1440, (int) ($_POST['break_minutes'] ?? 60))), 'work_days' => json_encode($days, JSON_THROW_ON_ERROR), 'tolerance_minutes' => max(0, min(240, (int) ($_POST['tolerance_minutes'] ?? 15))), 'status' => in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active']);
        } elseif ($kind === 'holiday') {
            $date = trim((string) ($_POST['holiday_date'] ?? ''));
            $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
                throw new \InvalidArgumentException('La date du jour férié est invalide.');
            }
            $this->upsert('holidays', $id, ['name' => $name, 'holiday_date' => $date, 'office_id' => (int) ($_POST['office_id'] ?? 0) ?: null, 'status' => in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active']);
        } else {
            $this->upsert('projects', $id, ['code' => $code, 'name' => $name, 'donor_id' => (int) ($_POST['donor_id'] ?? 0) ?: null, 'description' => trim((string) ($_POST['description'] ?? '')) ?: null, 'start_date' => $_POST['start_date'] ?: null, 'end_date' => $_POST['end_date'] ?: null, 'hour_budget' => $this->nullableNumber($_POST['hour_budget'] ?? null), 'status' => in_array($_POST['status'] ?? 'draft', ['draft','active','closed','archived'], true) ? $_POST['status'] : 'draft']);
        }
        Flash::add('success', 'Référentiel enregistré.');
        header('Location: /admin/referentials');
        exit;
    }

    public function edit(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        $kind = (string) ($params['kind'] ?? '');
        $table = $this->tableFor($kind);
        $statement = $this->pdo->prepare("SELECT * FROM {$table} WHERE id = :id");
        $statement->execute(['id' => (int) $params['id']]);
        $item = $statement->fetch();
        if (!$item) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Référentiel introuvable']);
        }
        return $this->renderIndex($kind, $item);
    }

    public function delete(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $kind = (string) ($params['kind'] ?? '');
        $table = $this->tableFor($kind);
        $statement = $this->pdo->prepare("DELETE FROM {$table} WHERE id = :id");
        $statement->execute(['id' => (int) $params['id']]);
        Flash::add('success', 'Référentiel supprimé.');
        header('Location: /admin/referentials');
        exit;
    }

    private function renderIndex(?string $editKind = null, ?array $editItem = null): string
    {
        $perPage = 10;
        $departmentsPage = $this->paginate('departments', 'SELECT * FROM departments ORDER BY name', $perPage);
        $officesPage = $this->paginate('offices', 'SELECT * FROM offices ORDER BY name', $perPage);
        $donorsPage = $this->paginate('donors', 'SELECT * FROM donors ORDER BY name', $perPage);
        $projectsPage = $this->paginate('projects', 'SELECT p.*, d.name AS donor_name, (SELECT COUNT(*) FROM employee_projects ep WHERE ep.project_id = p.id) AS assigned_employee_count FROM projects p LEFT JOIN donors d ON d.id = p.donor_id ORDER BY p.status, p.name', $perPage);
        $schedulesPage = $this->paginate('work_schedules', 'SELECT s.*, o.name AS office_name, pt.name AS type_name FROM work_schedules s LEFT JOIN offices o ON o.id = s.office_id LEFT JOIN personnel_types pt ON pt.id = s.personnel_type_id ORDER BY s.name', $perPage);
        $holidaysPage = $this->paginate('holidays', 'SELECT h.*, o.name AS office_name FROM holidays h LEFT JOIN offices o ON o.id = h.office_id ORDER BY h.holiday_date', $perPage);
        return View::render('referentials/index', [
            'title' => 'Référentiels',
            'editKind' => $editKind,
            'editItem' => $editItem,
            'departments' => $departmentsPage['items'],
            'offices' => $officesPage['items'],
            'donors' => $donorsPage['items'],
            'projects' => $projectsPage['items'],
            'types' => $this->pdo->query('SELECT id, name FROM personnel_types WHERE status = "active" ORDER BY name')->fetchAll(),
            'schedules' => $schedulesPage['items'],
            'holidays' => $holidaysPage['items'],
            'pagination' => [
                'departments' => $departmentsPage['meta'],
                'offices' => $officesPage['meta'],
                'donors' => $donorsPage['meta'],
                'projects' => $projectsPage['meta'],
                'schedules' => $schedulesPage['meta'],
                'holidays' => $holidaysPage['meta'],
            ],
        ]);
    }

    private function paginate(string $key, string $query, int $perPage): array
    {
        $tables = ['departments' => 'departments', 'offices' => 'offices', 'donors' => 'donors', 'projects' => 'projects', 'work_schedules' => 'work_schedules', 'holidays' => 'holidays'];
        $page = max(1, (int) ($_GET[$key . '_page'] ?? 1));
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM ' . $tables[$key])->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $statement = $this->pdo->prepare($query . ' LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();
        return ['items' => $statement->fetchAll(), 'meta' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'param' => $key . '_page']];
    }

    private function tableFor(string $kind): string
    {
        return match ($kind) {
            'department' => 'departments',
            'office' => 'offices',
            'donor' => 'donors',
            'project' => 'projects',
            'schedule' => 'work_schedules',
            'holiday' => 'holidays',
            default => throw new \InvalidArgumentException('Type de référentiel invalide.'),
        };
    }

    private function upsert(string $table, int $id, array $data): void
    {
        if ($id > 0) {
            $set = implode(', ', array_map(static fn (string $key): string => $key . ' = :' . $key, array_keys($data)));
            $data['id'] = $id;
            $this->pdo->prepare("UPDATE {$table} SET {$set} WHERE id = :id")->execute($data);
            return;
        }
        $columns = implode(', ', array_keys($data));
        $values = implode(', ', array_map(static fn (string $key): string => ':' . $key, array_keys($data)));
        $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$values})")->execute($data);
    }

    private function nullableNumber(mixed $value): ?float
    {
        return ($value === null || trim((string) $value) === '') ? null : (float) $value;
    }
}
