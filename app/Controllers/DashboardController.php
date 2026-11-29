<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use PDO;

final class DashboardController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): string
    {
        Auth::requirePermission('dashboard.view');

        $user = Auth::user() ?? [];
        $today = date('Y-m-d');
        $requestedPeriod = (string) ($_GET['period'] ?? '7');
        $requestedDate = trim((string) ($_GET['date'] ?? ''));
        $specificDate = '';
        $parsedDate = $requestedDate !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDate) : false;
        if ($parsedDate instanceof \DateTimeImmutable && $parsedDate->format('Y-m-d') === $requestedDate && $requestedDate <= $today) {
            $specificDate = $requestedDate;
        }
        $period = $specificDate !== '' ? 'specific' : (in_array($requestedPeriod, ['7', '30'], true) ? $requestedPeriod : '7');
        $startDate = $specificDate !== '' ? $specificDate : ($period === '30' ? date('Y-m-d', strtotime('-29 days')) : date('Y-m-d', strtotime('-6 days')));
        $endDate = $specificDate !== '' ? $specificDate : $today;
        $analysisDate = $specificDate !== '' ? $specificDate : $today;
        $filters = [
            'office_id' => max(0, (int) ($_GET['office_id'] ?? 0)),
            'department_id' => max(0, (int) ($_GET['department_id'] ?? 0)),
            'project_id' => max(0, (int) ($_GET['project_id'] ?? 0)),
        ];

        [$scopeSql, $scopeParams] = $this->scopeFor($user);
        [$filterSql, $filterParams] = $this->filtersFor($filters);
        $where = trim($scopeSql . ' ' . $filterSql);
        $params = array_merge($scopeParams, $filterParams);

        $totalEmployees = $this->countEmployees($where, $params);
        $todayMetrics = $this->todayMetrics($where, $params, $analysisDate);
        $periodMetrics = $this->periodMetrics($where, $params, $startDate, $endDate);
        $todayRoster = $this->todayRoster($where, $params, $analysisDate);
        $operational = $this->operationalMetrics($where, $params);
        $userOverview = $this->userOverview();

        return View::render('dashboard', [
            'title' => 'Tableau de bord',
            'user' => $user,
            'roleLabel' => $this->roleLabel((string) ($user['role_slug'] ?? '')),
            'filters' => $filters,
            'period' => $period,
            'specificDate' => $specificDate,
            'analysisDate' => $analysisDate,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'offices' => $this->pdo->query('SELECT id, name FROM offices WHERE status = "active" ORDER BY name')->fetchAll(),
            'departments' => $this->pdo->query('SELECT id, name FROM departments WHERE status = "active" ORDER BY name')->fetchAll(),
            'projects' => $this->pdo->query('SELECT id, code, name FROM projects WHERE status IN ("draft", "active") ORDER BY name')->fetchAll(),
            'metrics' => array_merge(['total' => $totalEmployees], $todayMetrics, $periodMetrics),
            'trend' => $this->attendanceTrend($where, $params, $startDate, $endDate),
            'departmentsChart' => $this->departmentBreakdown($where, $params, $analysisDate),
            'projectsChart' => $this->projectBreakdown($where, $params, $analysisDate),
            'alerts' => $this->alerts($where, $params, $startDate, $endDate),
            'todayRoster' => $todayRoster,
            'operational' => $operational,
            'userOverview' => $userOverview,
        ]);
    }

    private function scopeFor(array $user): array
    {
        $role = (string) ($user['role_slug'] ?? '');
        $employeeId = (int) ($user['employee_id'] ?? 0);
        if ($employeeId <= 0 || $role === 'super-admin' || in_array($role, ['rh', 'coordinateur', 'auditeur'], true)) {
            return ['', []];
        }
        if ($role === 'employe') {
            return ['AND e.id = :scope_employee_id', ['scope_employee_id' => $employeeId]];
        }
        if (in_array($role, ['chef-projet', 'superviseur-terrain'], true)) {
            return ['AND (e.id = :scope_employee_id OR e.supervisor_id = :scope_supervisor_id)', ['scope_employee_id' => $employeeId, 'scope_supervisor_id' => $employeeId]];
        }
        return ['', []];
    }

    private function filtersFor(array $filters): array
    {
        $where = [];
        $params = [];
        if ($filters['office_id'] > 0) { $where[] = 'e.office_id = :dashboard_office_id'; $params['dashboard_office_id'] = $filters['office_id']; }
        if ($filters['department_id'] > 0) { $where[] = 'e.department_id = :dashboard_department_id'; $params['dashboard_department_id'] = $filters['department_id']; }
        if ($filters['project_id'] > 0) { $where[] = 'EXISTS (SELECT 1 FROM employee_projects epf WHERE epf.employee_id = e.id AND epf.project_id = :dashboard_project_id)'; $params['dashboard_project_id'] = $filters['project_id']; }
        return [$where === [] ? '' : 'AND ' . implode(' AND ', $where), $params];
    }

    private function countEmployees(string $where, array $params): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM employees e WHERE e.status = "active" ' . $where);
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    private function todayMetrics(string $where, array $params, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                SUM(CASE WHEN a.status IN ("present", "late") THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN a.status = "absent" OR a.id IS NULL THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN a.status = "late" THEN 1 ELSE 0 END) AS late_count,
                SUM(CASE WHEN a.status = "leave" THEN 1 ELSE 0 END) AS leave_count,
                SUM(CASE WHEN a.status = "mission" THEN 1 ELSE 0 END) AS mission_count
             FROM employees e
             LEFT JOIN attendances a ON a.employee_id = e.id AND a.work_date = :today
             WHERE e.status = "active" ' . $where
        );
        $statement->execute(array_merge($params, ['today' => $today]));
        $row = $statement->fetch() ?: [];
        return [
            'present' => (int) ($row['present_count'] ?? 0),
            'absent' => (int) ($row['absent_count'] ?? 0),
            'late' => (int) ($row['late_count'] ?? 0),
            'leave' => (int) ($row['leave_count'] ?? 0),
            'mission' => (int) ($row['mission_count'] ?? 0),
        ];
    }

    private function periodMetrics(string $where, array $params, string $startDate, string $endDate): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS recorded_count,
                SUM(a.status IN ("present", "late")) AS present_count,
                SUM(a.status = "absent") AS absent_count
             FROM attendances a
             INNER JOIN employees e ON e.id = a.employee_id
             WHERE e.status = "active" AND a.work_date BETWEEN :period_start AND :period_end ' . $where
        );
        $statement->execute(array_merge($params, ['period_start' => $startDate, 'period_end' => $endDate]));
        $row = $statement->fetch() ?: [];
        $recorded = (int) ($row['recorded_count'] ?? 0);
        $present = (int) ($row['present_count'] ?? 0);
        $absent = (int) ($row['absent_count'] ?? 0);
        return [
            'recorded' => $recorded,
            'periodPresent' => $present,
            'periodAbsent' => $absent,
            'presenceRate' => $recorded > 0 ? round(($present / $recorded) * 100, 1) : 0,
            'absenceRate' => $recorded > 0 ? round(($absent / $recorded) * 100, 1) : 0,
        ];
    }

    private function todayRoster(string $where, array $params, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.id, e.matricule, CONCAT(e.first_name, " ", e.last_name) AS employee_name,
                COALESCE(d.name, "Non affecté") AS department_name, COALESCE(o.name, "Non affecté") AS office_name,
                COALESCE(a.status, "absent") AS attendance_status, a.check_in, a.check_out, a.late_minutes
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id
             LEFT JOIN offices o ON o.id = e.office_id
             LEFT JOIN attendances a ON a.employee_id = e.id AND a.work_date = :roster_date
             WHERE e.status = "active" ' . $where . '
             ORDER BY CASE WHEN a.status IS NULL OR a.status = "absent" THEN 0 ELSE 1 END, e.last_name, e.first_name
             LIMIT 20'
        );
        $statement->execute(array_merge($params, ['roster_date' => $today]));
        return $statement->fetchAll() ?: [];
    }

    private function operationalMetrics(string $where, array $params): array
    {
        $metrics = ['activeProjects' => 0, 'unlinkedEmployees' => 0, 'pendingCorrections' => 0, 'contractsSoon' => 0];
        if (Auth::can('personnel.view')) {
            $projects = $this->pdo->prepare('SELECT COUNT(DISTINCT p.id) FROM projects p INNER JOIN employee_projects ep ON ep.project_id = p.id INNER JOIN employees e ON e.id = ep.employee_id WHERE p.status IN ("draft", "active") AND e.status = "active" ' . $where);
            $projects->execute($params);
            $metrics['activeProjects'] = (int) $projects->fetchColumn();
            $unlinked = $this->pdo->prepare('SELECT COUNT(*) FROM employees e LEFT JOIN users u ON u.employee_id = e.id WHERE e.status = "active" AND u.id IS NULL ' . $where);
            $unlinked->execute($params);
            $metrics['unlinkedEmployees'] = (int) $unlinked->fetchColumn();
            $contracts = $this->pdo->prepare('SELECT COUNT(*) FROM employees e WHERE e.status = "active" AND e.contract_end_date BETWEEN CURRENT_DATE() AND DATE_ADD(CURRENT_DATE(), INTERVAL 30 DAY) ' . $where);
            $contracts->execute($params);
            $metrics['contractsSoon'] = (int) $contracts->fetchColumn();
        }
        if (Auth::can('attendance.correct')) {
            $metrics['pendingCorrections'] = $this->pendingCorrectionsCount($where, $params);
        }
        return $metrics;
    }

    private function pendingCorrectionsCount(string $where, array $params): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM attendance_corrections c
             INNER JOIN employees e ON e.id = c.employee_id
             WHERE c.status = "pending" AND e.status = "active" ' . $where
        );
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    private function userOverview(): array
    {
        $overview = [
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
            'locked' => 0,
            'linked' => 0,
            'unlinked' => 0,
            'roles' => [],
            'recent' => [],
        ];
        if (!Auth::can('users.view')) {
            return $overview;
        }

        $summary = $this->pdo->query(
            'SELECT COUNT(*) AS total,
                SUM(status = "active") AS active,
                SUM(status = "inactive") AS inactive,
                SUM(status = "locked") AS locked,
                SUM(employee_id IS NOT NULL) AS linked,
                SUM(employee_id IS NULL) AS unlinked
             FROM users'
        )->fetch() ?: [];
        $overview = array_merge($overview, [
            'total' => (int) ($summary['total'] ?? 0),
            'active' => (int) ($summary['active'] ?? 0),
            'inactive' => (int) ($summary['inactive'] ?? 0),
            'locked' => (int) ($summary['locked'] ?? 0),
            'linked' => (int) ($summary['linked'] ?? 0),
            'unlinked' => (int) ($summary['unlinked'] ?? 0),
        ]);

        $overview['roles'] = $this->pdo->query(
            'SELECT r.name AS role_name, COUNT(u.id) AS user_count
             FROM roles r LEFT JOIN users u ON u.role_id = r.id
             GROUP BY r.id, r.name ORDER BY user_count DESC, r.name LIMIT 8'
        )->fetchAll() ?: [];
        $overview['recent'] = $this->pdo->query(
            'SELECT u.id, u.full_name, u.email, u.status, u.last_login_at,
                r.name AS role_name, e.matricule AS employee_matricule
             FROM users u INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN employees e ON e.id = u.employee_id
             ORDER BY u.created_at DESC, u.id DESC LIMIT 6'
        )->fetchAll() ?: [];
        return $overview;
    }

    private function attendanceTrend(string $where, array $params, string $startDate, string $endDate): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.work_date,
                SUM(a.status IN ("present", "late")) AS present_count,
                SUM(a.status = "absent") AS absent_count,
                SUM(a.status = "late") AS late_count
             FROM attendances a INNER JOIN employees e ON e.id = a.employee_id
             WHERE e.status = "active" AND a.work_date BETWEEN :trend_start AND :trend_end ' . $where .
            ' GROUP BY a.work_date ORDER BY a.work_date'
        );
        $statement->execute(array_merge($params, ['trend_start' => $startDate, 'trend_end' => $endDate]));
        return $statement->fetchAll() ?: [];
    }

    private function departmentBreakdown(string $where, array $params, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(d.name, "Non affecté") AS label,
                COUNT(DISTINCT e.id) AS total,
                COUNT(DISTINCT CASE WHEN a.status IN ("present", "late") THEN e.id END) AS present,
                COUNT(DISTINCT CASE WHEN a.status = "late" THEN e.id END) AS late
             FROM employees e LEFT JOIN departments d ON d.id = e.department_id
             LEFT JOIN attendances a ON a.employee_id = e.id AND a.work_date = :department_date
             WHERE e.status = "active" ' . $where .
            ' GROUP BY d.id, d.name ORDER BY total DESC, label'
        );
        $statement->execute(array_merge($params, ['department_date' => $today]));
        return $statement->fetchAll() ?: [];
    }

    private function projectBreakdown(string $where, array $params, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.code, p.name AS label, COUNT(DISTINCT ep.employee_id) AS total,
                COUNT(DISTINCT CASE WHEN a.status IN ("present", "late") THEN ep.employee_id END) AS present
             FROM employee_projects ep INNER JOIN projects p ON p.id = ep.project_id
             INNER JOIN employees e ON e.id = ep.employee_id
             LEFT JOIN attendances a ON a.employee_id = e.id AND a.work_date = :project_date
             WHERE e.status = "active" AND (ep.start_date IS NULL OR ep.start_date <= :project_date_start)
               AND (ep.end_date IS NULL OR ep.end_date >= :project_date_end) ' . $where .
            ' GROUP BY p.id, p.code, p.name ORDER BY total DESC, p.name LIMIT 10'
        );
        $statement->execute(array_merge($params, ['project_date' => $today, 'project_date_start' => $today, 'project_date_end' => $today]));
        return $statement->fetchAll() ?: [];
    }

    private function alerts(string $where, array $params, string $startDate, string $endDate): array
    {
        $alerts = [];
        $lateStatement = $this->pdo->prepare(
            'SELECT e.id, CONCAT(e.first_name, " ", e.last_name) AS employee_name, COUNT(*) AS late_count
             FROM attendances a INNER JOIN employees e ON e.id = a.employee_id
             WHERE e.status = "active" AND a.status = "late" AND a.work_date BETWEEN :alert_start AND :alert_end ' . $where .
            ' GROUP BY e.id, e.first_name, e.last_name HAVING COUNT(*) >= 3 ORDER BY late_count DESC LIMIT 5'
        );
        $lateStatement->execute(array_merge($params, ['alert_start' => $startDate, 'alert_end' => $endDate]));
        foreach ($lateStatement->fetchAll() as $row) {
            $alerts[] = ['type' => 'warning', 'title' => 'Retards répétés', 'text' => $row['employee_name'] . ' · ' . $row['late_count'] . ' retards sur la période.'];
        }

        $contractStatement = $this->pdo->prepare(
            'SELECT CONCAT(e.first_name, " ", e.last_name) AS employee_name, DATEDIFF(e.contract_end_date, CURRENT_DATE()) AS days_left
             FROM employees e WHERE e.status = "active" AND e.contract_end_date BETWEEN CURRENT_DATE() AND DATE_ADD(CURRENT_DATE(), INTERVAL 30 DAY) ' . $where .
            ' ORDER BY e.contract_end_date LIMIT 5'
        );
        $contractStatement->execute($params);
        foreach ($contractStatement->fetchAll() as $row) {
            $days = (int) $row['days_left'];
            $alerts[] = ['type' => 'warning', 'title' => 'Fin de contrat proche', 'text' => $row['employee_name'] . ' · échéance dans ' . $days . ' jour(s).'];
        }

        if (Auth::can('attendance.correct')) {
            $correction = $this->pendingCorrectionsCount($where, $params);
            if ((int) $correction > 0) $alerts[] = ['type' => 'info', 'title' => 'Demandes à valider', 'text' => $correction . ' demande(s) de correction de pointage en attente.'];
        }
        return $alerts;
    }

    private function roleLabel(string $role): string
    {
        return ['super-admin' => 'Administration générale', 'rh' => 'Ressources humaines', 'coordinateur' => 'Coordination', 'chef-projet' => 'Chef de projet', 'superviseur-terrain' => 'Supervision terrain', 'employe' => 'Espace personnel', 'auditeur' => 'Audit et contrôle'][$role] ?? 'Espace de travail';
    }
}
