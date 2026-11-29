<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Services\ReportService;
use PDO;

final class ReportController
{
    private ReportService $reports;

    public function __construct(private PDO $pdo)
    {
        $this->reports = new ReportService($pdo);
    }

    public function index(): string
    {
        Auth::requirePermission('reports.view');
        $user = Auth::user() ?? [];
        $type = $this->validType((string) ($_GET['type'] ?? 'daily'));
        $filters = $this->filters($_GET);
        $report = $this->reports->build($type, $filters, $user);
        return View::render('reports/index', [
            'title' => 'Rapports et exports',
            'catalog' => $this->allowedCatalog(),
            'type' => $type,
            'filters' => $filters,
            'report' => $report,
            'employees' => $this->reports->employees($user),
            'offices' => $this->pdo->query('SELECT id,name FROM offices WHERE status="active" ORDER BY name')->fetchAll(),
            'departments' => $this->pdo->query('SELECT id,name FROM departments WHERE status="active" ORDER BY name')->fetchAll(),
            'projects' => $this->pdo->query('SELECT id,code,name FROM projects WHERE status IN ("draft","active") ORDER BY name')->fetchAll(),
        ]);
    }

    public function export(): never
    {
        Auth::requirePermission('reports.export');
        Csrf::validate($_GET['_csrf'] ?? $_POST['_csrf'] ?? null);
        $type = $this->validType((string) ($_GET['type'] ?? $_POST['type'] ?? 'daily'));
        $format = strtolower((string) ($_GET['format'] ?? $_POST['format'] ?? 'csv'));
        if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) throw new \InvalidArgumentException('Format d’export invalide.');
        $report = $this->reports->build($type, $this->filters(array_merge($_GET, $_POST)), Auth::user() ?? []);
        Audit::log($this->pdo, 'report.exported', 'report', $type, ['format' => $format, 'start_date' => $report['start'], 'end_date' => $report['end'], 'rows' => count($report['rows'])]);
        if ($format === 'xlsx') $this->reports->exportXlsx($report);
        if ($format === 'pdf') $this->reports->exportPdf($report);
        $this->reports->exportCsv($report);
    }

    private function validType(string $type): string
    {
        $catalog = $this->allowedCatalog();
        if ($catalog === []) {
            http_response_code(403);
            throw new \RuntimeException('Aucun type de rapport ne vous est attribue.');
        }
        return array_key_exists($type, $catalog) ? $type : (string) array_key_first($catalog);
    }

    private function allowedCatalog(): array
    {
        return array_filter(
            $this->reports->catalog(),
            static fn (array $report): bool => Auth::can((string) ($report['permission'] ?? ''))
        );
    }

    private function filters(array $input): array
    {
        return [
            'start_date' => (string) ($input['start_date'] ?? ''),
            'end_date' => (string) ($input['end_date'] ?? ''),
            'office_id' => max(0, (int) ($input['office_id'] ?? 0)),
            'department_id' => max(0, (int) ($input['department_id'] ?? 0)),
            'project_id' => max(0, (int) ($input['project_id'] ?? 0)),
            'employee_id' => max(0, (int) ($input['employee_id'] ?? 0)),
        ];
    }
}
