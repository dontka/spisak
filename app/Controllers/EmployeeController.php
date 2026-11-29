<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use App\Services\SpreadsheetService;
use App\Services\BadgeService;
use App\Services\PhotoService;
use PDO;

final class EmployeeController
{
    public function __construct(private PDO $pdo) {}

    public function index(): string
    {
        Auth::requirePermission('personnel.view');
        $where = ['1=1']; $params = [];
        $search = trim((string) ($_GET['q'] ?? ''));
        foreach (['department_id' => 'e.department_id', 'office_id' => 'e.office_id', 'status' => 'e.status'] as $key => $column) {
            if (($value = trim((string) ($_GET[$key] ?? ''))) !== '') { $where[] = "{$column} = :{$key}"; $params[$key] = $key === 'status' ? $value : (int) $value; }
        }
        if ($search !== '') { $where[] = '(e.first_name LIKE :q OR e.post_name LIKE :q OR e.last_name LIKE :q OR e.matricule LIKE :q OR e.email LIKE :q)'; $params['q'] = '%' . $search . '%'; }
        $project = (int) ($_GET['project_id'] ?? 0);
        if ($project > 0) { $where[] = 'EXISTS (SELECT 1 FROM employee_projects epf WHERE epf.employee_id = e.id AND epf.project_id = :project_id)'; $params['project_id'] = $project; }
        $totalStmt = $this->pdo->prepare('SELECT COUNT(*) FROM employees e WHERE ' . implode(' AND ', $where)); $totalStmt->execute($params); $total = (int) $totalStmt->fetchColumn();
        $page = max(1, (int) ($_GET['page'] ?? 1)); $perPage = 20; $pages = max(1, (int) ceil($total / $perPage)); $page = min($page, $pages); $params['limit'] = $perPage; $params['offset'] = ($page - 1) * $perPage;
        $sql = 'SELECT e.*, d.name AS department_name, o.name AS office_name, pt.name AS type_name FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id WHERE ' . implode(' AND ', $where) . ' ORDER BY e.last_name, e.first_name LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql); foreach ($params as $key => $value) { $stmt->bindValue(':' . $key, $value, in_array($key, ['limit','offset','department_id','office_id','project_id'], true) ? PDO::PARAM_INT : PDO::PARAM_STR); } $stmt->execute();
        return View::render('employees/index', ['title' => 'Personnel', 'employees' => $stmt->fetchAll(), 'departments' => $this->pdo->query('SELECT id,name FROM departments WHERE status="active" ORDER BY name')->fetchAll(), 'offices' => $this->pdo->query('SELECT id,name FROM offices WHERE status="active" ORDER BY name')->fetchAll(), 'projects' => $this->pdo->query('SELECT id,code,name FROM projects WHERE status IN ("draft","active") ORDER BY name')->fetchAll(), 'filters' => $_GET, 'page' => $page, 'pages' => $pages, 'total' => $total]);
    }

    public function projectAssignments(array $params): string
    {
        Auth::requirePermission('personnel.view');
        $projectId = (int) ($params['id'] ?? 0);
        $projectStatement = $this->pdo->prepare('SELECT id, code, name, status, start_date, end_date FROM projects WHERE id=:id');
        $projectStatement->execute(['id' => $projectId]);
        $project = $projectStatement->fetch();
        if (!$project) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Projet introuvable']);
        }

        $statement = $this->pdo->prepare('SELECT e.id, e.matricule, e.first_name, e.last_name, e.job_title, e.photo_path, e.status AS employee_status, d.name AS department_name, ep.id AS assignment_id, ep.project_id, ep.start_date, ep.end_date, ep.allocation_percent, ep.role_title FROM employees e INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN employee_projects ep ON ep.id=(SELECT ep2.id FROM employee_projects ep2 WHERE ep2.employee_id=e.id AND ep2.project_id=:project_id ORDER BY ep2.start_date DESC, ep2.id DESC LIMIT 1) ORDER BY e.last_name, e.first_name');
        $statement->execute(['project_id' => $projectId]);

        return View::render('employees/project-assignments', [
            'title' => 'Affecter du personnel',
            'project' => $project,
            'employees' => $statement->fetchAll(),
        ]);
    }

    public function create(): string
    {
        Auth::requirePermission('personnel.create');
        return View::render('employees/form', ['title' => 'Nouvel employé', 'employee' => null, 'action' => '/admin/employees/store', ...$this->lists()]);
    }

    public function store(): string
    {
        Auth::requirePermission('personnel.create'); Csrf::validate($_POST['_csrf'] ?? null); $data = $this->input(); $data['photo_path'] = PhotoService::store($_FILES['photo'] ?? null);
        $this->pdo->prepare('INSERT INTO employees (department_id,office_id,personnel_type_id,supervisor_id,matricule,first_name,post_name,last_name,photo_path,gender,job_title,contract_type,hire_date,contract_end_date,email,phone,status,notes) VALUES (:department_id,:office_id,:personnel_type_id,:supervisor_id,:matricule,:first_name,:post_name,:last_name,:photo_path,:gender,:job_title,:contract_type,:hire_date,:contract_end_date,:email,:phone,:status,:notes)')->execute($data);
        Audit::log($this->pdo, 'employee.created', 'employee', (string) $this->pdo->lastInsertId()); Flash::add('success', 'Employé créé.'); header('Location: /admin/employees'); exit;
    }

    public function edit(array $params): string
    {
        Auth::requirePermission('personnel.edit'); $employee = $this->find((int) $params['id']); if (!$employee) { http_response_code(404); return View::render('errors/404', ['title' => 'Employé introuvable']); }
        return View::render('employees/form', ['title' => 'Modifier un employé', 'employee' => $employee, 'action' => '/admin/employees/' . $employee['id'] . '/update', ...$this->lists()]);
    }

    public function update(array $params): string
    {
        Auth::requirePermission('personnel.edit'); Csrf::validate($_POST['_csrf'] ?? null); $id = (int) $params['id']; if (!$this->find($id)) { throw new \RuntimeException('Employé introuvable.'); }
        $data = $this->input(); $photo = PhotoService::store($_FILES['photo'] ?? null); if ($photo !== null) { $data['photo_path'] = $photo; } $data['id'] = $id; $keys = array_keys($data); $set = implode(', ', array_map(static fn (string $key): string => $key . '=:' . $key, array_diff($keys, ['id']))); $this->pdo->prepare("UPDATE employees SET {$set} WHERE id=:id")->execute($data); Flash::add('success', 'Employé mis à jour.'); header('Location: /admin/employees/' . $id . '/show'); exit;
    }

    public function delete(array $params): string
    {
        Auth::requirePermission('personnel.delete');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        $employee = $this->find($id);
        if (!$employee) {
            Flash::add('warning', 'Employé introuvable.');
            header('Location: /admin/employees');
            exit;
        }
        $this->pdo->prepare('DELETE FROM employees WHERE id=:id')->execute(['id' => $id]);
        Audit::log($this->pdo, 'employee.deleted', 'employee', (string) $id, ['matricule' => $employee['matricule']]);
        Flash::add('success', 'Employé supprimé. Le compte utilisateur lié, s’il existe, a été conservé sans liaison.');
        header('Location: /admin/employees');
        exit;
    }

    public function bulkDelete(): string
    {
        Auth::requirePermission('personnel.delete');
        Csrf::validate($_POST['_csrf'] ?? null);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['employee_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            Flash::add('warning', 'Sélectionnez au moins un employé.');
            header('Location: /admin/employees');
            exit;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare('DELETE FROM employees WHERE id IN (' . $placeholders . ')');
        $statement->execute($ids);
        $deleted = $statement->rowCount();
        Audit::log($this->pdo, 'employee.bulk_deleted', 'employee', null, ['ids' => $ids, 'count' => $deleted]);
        Flash::add('success', $deleted . ' employé(s) supprimé(s). Les comptes liés ont été conservés sans liaison.');
        header('Location: /admin/employees');
        exit;
    }

    public function show(array $params): string
    {
        Auth::requirePermission('personnel.view'); $employee = $this->find((int) $params['id']); if (!$employee) { http_response_code(404); return View::render('errors/404', ['title' => 'Employé introuvable']); }
        $stmt = $this->pdo->prepare('SELECT ep.*, p.code, p.name FROM employee_projects ep INNER JOIN projects p ON p.id=ep.project_id WHERE ep.employee_id=:id ORDER BY p.name, ep.start_date DESC, ep.id DESC'); $stmt->execute(['id' => $employee['id']]);
        return View::render('employees/show', ['title' => 'Dossier employé', 'employee' => $employee, 'assignments' => $stmt->fetchAll(), 'projects' => $this->pdo->query('SELECT id,code,name FROM projects WHERE status IN ("draft","active") ORDER BY name')->fetchAll()]);
    }

    public function photo(array $params): never
    {
        Auth::requirePermission('personnel.view');
        $employee = $this->find((int) $params['id']);
        $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/employees');
        $path = $employee && $employee['photo_path'] ? realpath(dirname(__DIR__, 2) . '/' . ltrim((string) $employee['photo_path'], '/')) : false;
        if (!$root || !$path || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            exit;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    public function badgePng(array $params): never
    {
        Auth::requirePermission('personnel.view');
        $employee = $this->find((int) $params['id']);
        if (!$employee) {
            http_response_code(404);
            exit;
        }
        $filename = 'badge-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $employee['matricule']) . '.png';
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo BadgeService::png($employee);
        exit;
    }

    public function badgePdf(array $params): never
    {
        Auth::requirePermission('personnel.view');
        $employee = $this->find((int) $params['id']);
        if (!$employee) {
            http_response_code(404);
            exit;
        }
        $filename = 'badge-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $employee['matricule']) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo BadgeService::pdf($employee);
        exit;
    }

    public function rotateQr(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $id = (int) ($params['id'] ?? 0);
        if (!$this->find($id)) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Employé introuvable']);
        }
        $statement = $this->pdo->prepare('UPDATE employees SET qr_token_version = qr_token_version + 1 WHERE id=:id');
        $statement->execute(['id' => $id]);
        Flash::add('success', 'QR personnel révoqué. Générez un nouveau badge pour cet employé.');
        header('Location: /admin/employees/' . $id . '/show');
        exit;
    }

    public function assign(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $employeeId = (int) $params['id'];
        if (!$this->find($employeeId)) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Employé introuvable']);
        }

        $returnTo = (string) ($_POST['return_to'] ?? '/admin/employees/' . $employeeId);
        if (!str_starts_with($returnTo, '/admin/')) {
            $returnTo = '/admin/employees/' . $employeeId;
        }

        try {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $projectStatement = $this->pdo->prepare('SELECT id, code, name, start_date, end_date FROM projects WHERE id=:id AND status IN ("draft", "active")');
        $projectStatement->execute(['id' => $projectId]);
        $project = $projectStatement->fetch();
        if (!$project) {
            throw new \InvalidArgumentException('Le projet sélectionné est inexistant ou n’est plus actif.');
        }

        $startDate = $this->assignmentDate($_POST['start_date'] ?? null, 'date de début');
        $endDate = $this->assignmentDate($_POST['end_date'] ?? null, 'date de fin');
        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            throw new \InvalidArgumentException('La date de fin doit être postérieure ou égale à la date de début.');
        }
        if ($project['start_date'] !== null && $startDate !== null && $startDate < $project['start_date']) {
            throw new \InvalidArgumentException('La date de début doit respecter la période du projet.');
        }
        if ($project['end_date'] !== null && $endDate !== null && $endDate > $project['end_date']) {
            throw new \InvalidArgumentException('La date de fin doit respecter la période du projet.');
        }

        $allocation = filter_var($_POST['allocation_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($allocation === false || $allocation <= 0 || $allocation > 100) {
            throw new \InvalidArgumentException('Le pourcentage d’affectation doit être supérieur à 0 et inférieur ou égal à 100.');
        }

        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        if ($assignmentId > 0) {
            $existingStatement = $this->pdo->prepare('SELECT id FROM employee_projects WHERE id=:id AND employee_id=:employee_id AND project_id=:project_id');
            $existingStatement->execute(['id' => $assignmentId, 'employee_id' => $employeeId, 'project_id' => $projectId]);
            if (!$existingStatement->fetchColumn()) {
                throw new \InvalidArgumentException('L’affectation sélectionnée est introuvable.');
            }
        }
        $sumSql = 'SELECT COALESCE(SUM(allocation_percent), 0) FROM employee_projects WHERE employee_id=:employee_id AND (start_date IS NULL OR :range_end_a IS NULL OR start_date <= :range_end_b) AND (end_date IS NULL OR :range_start_a IS NULL OR end_date >= :range_start_b)';
        $sumParams = ['employee_id' => $employeeId, 'range_start_a' => $startDate, 'range_start_b' => $startDate, 'range_end_a' => $endDate, 'range_end_b' => $endDate];
        if ($assignmentId > 0) {
            $sumSql .= ' AND id<>:assignment_id';
            $sumParams['assignment_id'] = $assignmentId;
        }
        $sumStatement = $this->pdo->prepare($sumSql);
        $sumStatement->execute($sumParams);
        if ((float) $sumStatement->fetchColumn() + $allocation > 100.0) {
            throw new \InvalidArgumentException('Le total des affectations de cet employé dépasserait 100 %.');
        }

        $assignmentData = [
            'employee_id' => $employeeId,
            'project_id' => $projectId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'allocation_percent' => $allocation,
            'role_title' => trim((string) ($_POST['role_title'] ?? '')) ?: null,
        ];
        if ($assignmentId > 0) {
            $assignmentData['id'] = $assignmentId;
            $this->pdo->prepare('UPDATE employee_projects SET start_date=:start_date,end_date=:end_date,allocation_percent=:allocation_percent,role_title=:role_title WHERE id=:id AND employee_id=:employee_id AND project_id=:project_id')->execute($assignmentData);
        } else {
            $this->pdo->prepare('INSERT INTO employee_projects (employee_id,project_id,start_date,end_date,allocation_percent,role_title) VALUES (:employee_id,:project_id,:start_date,:end_date,:allocation_percent,:role_title)')->execute($assignmentData);
            $assignmentId = (int) $this->pdo->lastInsertId();
        }
        Audit::log($this->pdo, 'employee.project_assigned', 'employee_project', (string) $assignmentId, ['employee_id' => $employeeId, 'project_id' => $projectId, 'allocation_percent' => $allocation, 'start_date' => $startDate, 'end_date' => $endDate]);
        Flash::add('success', 'Affectation enregistrée.');
        header('Location: ' . $returnTo);
        exit;
        } catch (\InvalidArgumentException $exception) {
            Flash::add('danger', $exception->getMessage());
            header('Location: ' . $returnTo);
            exit;
        }
    }

    public function unassign(array $params): string
    {
        Auth::requirePermission('personnel.edit');
        Csrf::validate($_POST['_csrf'] ?? null);
        $employeeId = (int) $params['id'];
        $assignmentId = (int) ($params['assignment_id'] ?? 0);
        $statement = $this->pdo->prepare('DELETE FROM employee_projects WHERE id=:assignment_id AND employee_id=:employee_id');
        $statement->execute(['assignment_id' => $assignmentId, 'employee_id' => $employeeId]);
        if ($statement->rowCount() > 0) {
            Audit::log($this->pdo, 'employee.project_unassigned', 'employee_project', (string) $assignmentId, ['employee_id' => $employeeId]);
            Flash::add('success', 'Affectation retirée.');
        }
        header('Location: /admin/employees/' . $employeeId);
        exit;
    }

    private function assignmentDate(mixed $value, string $label): ?string
    {
        $date = trim((string) $value);
        if ($date === '') {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException('La ' . $label . ' est invalide.');
        }
        return $date;
    }

    public function import(): string
    {
        Auth::requirePermission('personnel.import');
        Csrf::validate($_POST['_csrf'] ?? null);
        $file = $_FILES['spreadsheet'] ?? null;
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 10 * 1024 * 1024 || !in_array($extension, ['xlsx', 'csv'], true)) {
            throw new \InvalidArgumentException('Fichier invalide. Formats acceptés : .xlsx ou .csv, 10 Mo maximum.');
        }
        $workbook = SpreadsheetService::readEmployeeFile($file['tmp_name'], $extension);
        $inserted = 0; $errors = []; $line = 1;
        $typeMap = $this->pdo->query('SELECT slug,id FROM personnel_types')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($workbook['rows'] as $data) {
            $line++;
            if (trim($data['matricule'] ?? '') === '' || trim($data['first_name'] ?? '') === '' || trim($data['last_name'] ?? '') === '' || trim($data['job_title'] ?? '') === '' || !isset($typeMap[trim($data['personnel_type'] ?? '')])) {
                $errors[] = "Ligne {$line} : matricule, identité, poste ou type invalide.";
                continue;
            }
            try {
                $this->pdo->prepare('INSERT INTO employees (personnel_type_id,matricule,first_name,post_name,last_name,job_title,email,phone,status) VALUES (:type,:matricule,:first_name,:post_name,:last_name,:job_title,:email,:phone,"active")')->execute(['type'=>$typeMap[trim($data['personnel_type'])],'matricule'=>trim($data['matricule']),'first_name'=>trim($data['first_name']),'post_name'=>trim($data['post_name'] ?? '') ?: null,'last_name'=>trim($data['last_name']),'job_title'=>trim($data['job_title']),'email'=>filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,'phone'=>trim($data['phone'] ?? '') ?: null]);
                $inserted++;
            } catch (\Throwable) {
                $errors[] = "Ligne {$line} : matricule déjà utilisé ou données invalides.";
            }
        }
        Flash::add('success', "Import terminé : {$inserted} employé(s) créé(s)." . ($errors ? ' ' . count($errors) . ' ligne(s) à corriger.' : ''));
        if ($errors) { $_SESSION['import_errors'] = $errors; }
        header('Location: /admin/employees');
        exit;
    }

    public function export(): never
    {
        Auth::requirePermission('personnel.view');
        SpreadsheetService::exportEmployees($this->pdo);
    }

    private function find(int $id): ?array { $s=$this->pdo->prepare('SELECT e.*,d.name department_name,o.name office_name,pt.name type_name FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id WHERE e.id=:id'); $s->execute(['id'=>$id]); return $s->fetch() ?: null; }
    private function lists(): array { return ['departments'=>$this->pdo->query('SELECT id,name FROM departments WHERE status="active" ORDER BY name')->fetchAll(),'offices'=>$this->pdo->query('SELECT id,name FROM offices WHERE status="active" ORDER BY name')->fetchAll(),'types'=>$this->pdo->query('SELECT id,name,slug FROM personnel_types WHERE status="active" ORDER BY name')->fetchAll(),'supervisors'=>$this->pdo->query('SELECT id,first_name, last_name FROM employees WHERE status="active" ORDER BY last_name')->fetchAll()]; }
    private function input(): array { $required=['matricule','first_name','last_name','job_title']; foreach($required as $field){if(trim((string)($_POST[$field]??''))==='') throw new \InvalidArgumentException('Les champs matricule, prénom, nom et poste sont obligatoires.');} $hireDate=trim((string)($_POST['hire_date']??''))?:null; $contractEnd=trim((string)($_POST['contract_end_date']??''))?:null; if($hireDate&&$contractEnd&&$contractEnd<$hireDate) throw new \InvalidArgumentException('La fin de contrat doit être postérieure à la date d’embauche.'); return ['department_id'=>(int)($_POST['department_id']??0)?:null,'office_id'=>(int)($_POST['office_id']??0)?:null,'personnel_type_id'=>(int)($_POST['personnel_type_id']??0),'supervisor_id'=>(int)($_POST['supervisor_id']??0)?:null,'matricule'=>trim($_POST['matricule']),'first_name'=>trim($_POST['first_name']),'post_name'=>trim($_POST['post_name']??'')?:null,'last_name'=>trim($_POST['last_name']),'gender'=>in_array($_POST['gender']??'', ['female','male','other','unspecified'],true)?$_POST['gender']:'unspecified','job_title'=>trim($_POST['job_title']),'contract_type'=>trim($_POST['contract_type']??'')?:null,'hire_date'=>$hireDate,'contract_end_date'=>$contractEnd,'email'=>filter_var($_POST['email']??'',FILTER_VALIDATE_EMAIL)?:null,'phone'=>trim($_POST['phone']??'')?:null,'status'=>in_array($_POST['status']??'', ['active','inactive','terminated'],true)?$_POST['status']:'active','notes'=>trim($_POST['notes']??'')?:null]; }
}
