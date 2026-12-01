<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function catalog(): array
    {
        $catalog = [
            'daily' => ['label' => 'Rapport journalier', 'description' => 'Présents, absents et retards pour une journée.'],
            'weekly' => ['label' => 'Rapport hebdomadaire', 'description' => 'Évolution des présences sur les sept derniers jours.'],
            'monthly' => ['label' => 'Rapport mensuel', 'description' => 'Statistiques consolidées sur la période choisie.'],
            'individual' => ['label' => 'Rapport individuel', 'description' => 'Historique détaillé d’un employé.'],
            'project' => ['label' => 'Rapport par projet', 'description' => 'Effectif et présence par projet.'],
            'department' => ['label' => 'Rapport par département', 'description' => 'Effectif et présence par département.'],
            'absenteeism' => ['label' => 'Rapport d’absentéisme', 'description' => 'Taux, volumes et tendances d’absence.'],
            'missions' => ['label' => 'Rapport des missions', 'description' => 'Personnes enregistrées en mission sur la période.'],
            'training' => ['label' => 'Rapport des formations', 'description' => 'Emplacement réservé aux participations de formation.'],
        ];
        foreach ([
            'daily' => 'reports.attendance', 'weekly' => 'reports.attendance', 'monthly' => 'reports.attendance',
            'individual' => 'reports.individual', 'project' => 'reports.project', 'department' => 'reports.department',
            'absenteeism' => 'reports.absenteeism', 'missions' => 'reports.missions', 'training' => 'reports.training',
        ] as $type => $permission) {
            $catalog[$type]['permission'] = $permission;
        }
        return $catalog;
    }

    public function build(string $type, array $filters, array $user): array
    {
        $catalog = $this->catalog();
        if (!isset($catalog[$type])) throw new \InvalidArgumentException('Type de rapport inconnu.');
        [$start, $end] = $this->period($filters, $type);
        [$scope, $scopeParams] = $this->scope($user);
        [$filterSql, $filterParams] = $this->filters($filters);
        $params = array_merge($scopeParams, $filterParams, ['start_date' => $start, 'end_date' => $end]);

        return match ($type) {
            'daily' => $this->daily($scope . $filterSql, $params, $start),
            'weekly', 'monthly' => $this->attendanceSummary($type, $scope . $filterSql, $params, $start, $end),
            'individual' => $this->individual($scope . $filterSql, $params, $start, $end),
            'project' => $this->groupByProject($scope . $filterSql, $params, $start, $end),
            'department' => $this->groupByDepartment($scope . $filterSql, $params, $start, $end),
            'absenteeism' => $this->absenteeism($scope . $filterSql, $params, $start, $end),
            'missions' => $this->missions($scope . $filterSql, $params, $start, $end),
            'training' => ['title' => $catalog[$type]['label'], 'columns' => ['N°', 'Information'], 'rows' => [[1, 'Le module formations sera alimenté lorsque les sessions et participations seront disponibles.']], 'summary' => 'Aucune donnée de formation n’est encore enregistrée.', 'start' => $start, 'end' => $end],
        };
    }

    public function employees(array $user): array
    {
        [$scope, $params] = $this->scope($user);
        $statement = $this->pdo->prepare('SELECT e.id, e.matricule, CONCAT(e.first_name, " ", e.last_name) AS name FROM employees e WHERE e.status = "active" ' . $scope . ' ORDER BY e.last_name, e.first_name');
        $statement->execute($params);
        return $statement->fetchAll() ?: [];
    }

    public function exportCsv(array $report): never
    {
        $filename = $this->filename((string) $report['title'], 'csv');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'wb');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, $report['columns'], ';', '"', '\\');
        foreach ($report['rows'] as $row) fputcsv($output, $row, ';', '"', '\\');
        fclose($output);
        exit;
    }

    public function exportXlsx(array $report): never
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rapport');
        $lastColumn = $this->columnName(count($report['columns']));
        $sheet->mergeCells('A1:' . $lastColumn . '1');
        $sheet->mergeCells('A2:' . $lastColumn . '2');
        $sheet->mergeCells('A3:' . $lastColumn . '3');
        $sheet->setCellValue('A1', 'CAAP-TUJITEGEMEE ASBL');
        $sheet->setCellValue('A2', (string) $report['title']);
        $sheet->setCellValue('A3', 'Periode : ' . $report['start'] . ' au ' . $report['end']);
        $sheet->getStyle('A1:' . $lastColumn . '3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('17324D');
        $sheet->getStyle('A2:' . $lastColumn . '2')->getFont()->setBold(true)->setSize(12)->getColor()->setARGB('17324D');
        $sheet->getStyle('A3:' . $lastColumn . '3')->getFont()->setSize(9)->getColor()->setARGB('687789');
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(18);
        $sheet->fromArray([$report['columns']], null, 'A5');
        if ($report['rows'] !== []) $sheet->fromArray($report['rows'], null, 'A6');
        $sheet->getStyle('A5:' . $lastColumn . '5')->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '17324D']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $sheet->freezePane('A6');
        $leftLogoPath = dirname(__DIR__, 2) . '/public/assets/images/logo2.png';
        $rightLogoPath = dirname(__DIR__, 2) . '/public/assets/images/logo1.png';
        if (is_file($leftLogoPath)) {
            $drawing = new Drawing(); $drawing->setPath($leftLogoPath); $drawing->setHeight(45); $drawing->setCoordinates('A1'); $drawing->setOffsetX(8); $drawing->setOffsetY(4); $drawing->setWorksheet($sheet);
        }
        if (is_file($rightLogoPath)) {
            $drawing = new Drawing(); $drawing->setPath($rightLogoPath); $drawing->setHeight(45); $drawing->setCoordinates($lastColumn . '1'); $drawing->setOffsetX(-55); $drawing->setOffsetY(4); $drawing->setWorksheet($sheet);
        }
        foreach (range(1, count($report['columns'])) as $column) $sheet->getColumnDimension($this->columnName($column))->setAutoSize(true);
        $sheet->getHeaderFooter()->setOddHeader('&BSpisak&B · ' . $report['title']);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $this->filename((string) $report['title'], 'xlsx') . '"');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    private function exportPdfLegacy(array $report): never
    {
        $logoPath = dirname(__DIR__, 2) . '/public/assets/images/logo.png';
        $logo = is_file($logoPath) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)) : '';
        $head = ''; foreach ($report['columns'] as $column) $head .= '<th>' . htmlspecialchars((string) $column, ENT_QUOTES, 'UTF-8') . '</th>';
        $body = ''; foreach ($report['rows'] as $row) { $body .= '<tr>'; foreach ($row as $cell) $body .= '<td>' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</td>'; $body .= '</tr>'; }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:32px 28px}body{font-family:DejaVu Sans, sans-serif;color:#203246;font-size:9px}header{display:flex;align-items:center;border-bottom:2px solid #17324d;padding-bottom:12px;margin-bottom:18px}header img{width:170px;height:auto;margin-right:16px}h1{font-size:17px;color:#17324d;margin:0 0 5px}p{color:#687789;margin:0 0 10px}.meta{font-size:9px;color:#687789}table{width:100%;border-collapse:collapse;margin-top:14px}th{background:#17324d;color:#fff;text-align:left;font-size:8px;padding:7px 5px}td{border-bottom:1px solid #dce3e9;padding:6px 5px;vertical-align:top}tr:nth-child(even) td{background:#f5f7f9}.summary{margin-top:14px;padding:9px;background:#edf3f6;color:#687789}</style></head><body><header>' . ($logo ? '<img src="' . $logo . '" alt="Spisak">' : '') . '<div><h1>' . htmlspecialchars((string) $report['title'], ENT_QUOTES, 'UTF-8') . '</h1><div class="meta">Période : ' . htmlspecialchars((string) $report['start'], ENT_QUOTES, 'UTF-8') . ' au ' . htmlspecialchars((string) $report['end'], ENT_QUOTES, 'UTF-8') . '</div></div></header><table><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table><div class="summary">' . htmlspecialchars((string) $report['summary'], ENT_QUOTES, 'UTF-8') . '</div></body></html>';
        $options = new Options(); $options->set('isRemoteEnabled', false); $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options); $dompdf->loadHtml($html, 'UTF-8'); $dompdf->setPaper('A4', 'landscape'); $dompdf->render();
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . $this->filename((string) $report['title'], 'pdf') . '"'); echo $dompdf->output(); exit;
    }

    public function exportPdf(array $report): never
    {
        $logoLeftPath = dirname(__DIR__, 2) . '/public/assets/images/logo2.png';
        $logoRightPath = dirname(__DIR__, 2) . '/public/assets/images/logo1.png';
        $logoLeft = is_file($logoLeftPath) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoLeftPath)) : '';
        $logoRight = is_file($logoRightPath) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoRightPath)) : '';
        $head = ''; foreach ($report['columns'] as $column) $head .= '<th>' . htmlspecialchars((string) $column, ENT_QUOTES, 'UTF-8') . '</th>';
        $body = ''; foreach ($report['rows'] as $row) { $body .= '<tr>'; foreach ($row as $cell) $body .= '<td>' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</td>'; $body .= '</tr>'; }
        $leftImage = $logoLeft ? '<img src="' . $logoLeft . '" alt="Logo gauche">' : '';
        $rightImage = $logoRight ? '<img src="' . $logoRight . '" alt="Logo droit">' : '';
        $title = htmlspecialchars((string) $report['title'], ENT_QUOTES, 'UTF-8');
        $start = htmlspecialchars((string) $report['start'], ENT_QUOTES, 'UTF-8');
        $end = htmlspecialchars((string) $report['end'], ENT_QUOTES, 'UTF-8');
        $summary = htmlspecialchars((string) $report['summary'], ENT_QUOTES, 'UTF-8');
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:28px 28px}body{font-family:DejaVu Sans,sans-serif;color:#203246;font-size:9px}.report-header{width:100%;border-bottom:2px solid #17324d;padding-bottom:12px;margin-bottom:18px;border-collapse:collapse}.report-header td{width:25%;vertical-align:middle}.report-header td.center{width:50%;text-align:center}.report-header td.left{text-align:left}.report-header td.right{text-align:right}.report-header img{display:inline-block;max-width:145px;max-height:58px;width:auto;height:auto}.report-header .right img{max-width:82px;max-height:58px}.org-name{color:#17324d;font-size:14px;font-weight:bold;letter-spacing:.2px;margin-bottom:7px}.report-title{color:#17324d;font-size:16px;font-weight:bold;margin-bottom:5px}.meta{font-size:9px;color:#687789}table.data{width:100%;border-collapse:collapse;margin-top:14px}table.data th{background:#17324d;color:#fff;text-align:left;font-size:8px;padding:7px 5px}table.data td{border-bottom:1px solid #dce3e9;padding:6px 5px;vertical-align:top}table.data tr:nth-child(even) td{background:#f5f7f9}.summary{margin-top:14px;padding:9px;background:#edf3f6;color:#687789}</style></head><body><table class="report-header"><tr><td class="left">' . $leftImage . '</td><td class="center"><div class="org-name">CAAP-TUJITEGEMEE ASBL</div><div class="report-title">' . $title . '</div><div class="meta">Période : ' . $start . ' au ' . $end . '</div></td><td class="right">' . $rightImage . '</td></tr></table><table class="data"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table><div class="summary">' . $summary . '</div></body></html>';
        $options = new Options(); $options->set('isRemoteEnabled', false); $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options); $dompdf->loadHtml($html, 'UTF-8'); $dompdf->setPaper('A4', 'landscape'); $dompdf->render();
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . $this->filename((string) $report['title'], 'pdf') . '"'); echo $dompdf->output(); exit;
    }

    private function daily(string $where, array $params, string $date): array
    {
        $statement = $this->pdo->prepare('SELECT e.matricule, CONCAT_WS(" ", NULLIF(e.last_name, ""), NULLIF(e.first_name, ""), NULLIF(e.post_name, "")) AS employee, e.gender, e.phone, e.job_title, COALESCE(d.name, "Non affecté") AS department, COALESCE(o.name, "Non affecté") AS office, COALESCE(a.status, "absent") AS status, COALESCE(DATE_FORMAT(a.check_in, "%H:%i"), "—") AS check_in, COALESCE(DATE_FORMAT(a.check_out, "%H:%i"), "—") AS check_out, COALESCE(a.late_minutes, 0) AS late_minutes FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id LEFT JOIN attendances a ON a.employee_id=e.id AND a.work_date=:report_date WHERE e.status="active" ' . $where . ' ORDER BY e.last_name,e.first_name');
        unset($params['start_date'], $params['end_date'], $params['report_employee_id']);
        $statement->execute(array_merge($params, ['report_date' => $date]));
        $rows = [];
        $number = 1;
        foreach ($statement->fetchAll() as $row) {
            $rows[] = [$number++, $row['employee'], $this->genderLabel((string) ($row['gender'] ?? '')), $row['phone'] ?? '', $row['office'], $row['job_title'], $row['check_in'], $row['check_out'], $row['matricule'], $row['department'], $row['status'], $row['late_minutes']];
        }
        return ['title' => 'Rapport journalier · ' . $date, 'columns' => ['N°', 'Noms', 'Sexe', 'N° Téléphone', 'Bureau', 'Rôle', 'Arrivée', 'Départ', 'Matricule', 'Département', 'Statut', 'Retard (min)'], 'rows' => $rows, 'summary' => count($rows) . ' employé(s) actif(s) dans le périmètre.', 'start' => $date, 'end' => $date];
    }

    private function genderLabel(string $gender): string
    {
        return match ($gender) {
            'female' => 'Femme',
            'male' => 'Homme',
            'other' => 'Autre',
            default => 'Non renseigné',
        };
    }

    private function attendanceSummary(string $type, string $where, array $params, string $start, string $end): array
    {
        $statement = $this->pdo->prepare('SELECT a.work_date, COUNT(*) AS recorded, SUM(a.status IN ("present","late")) AS present, SUM(a.status="absent") AS absent, SUM(a.status="late") AS late, ROUND((SUM(a.status IN ("present","late")) / NULLIF(COUNT(*),0))*100,1) AS presence_rate FROM attendances a INNER JOIN employees e ON e.id=a.employee_id WHERE e.status="active" AND a.work_date BETWEEN :start_date AND :end_date ' . $where . ' GROUP BY a.work_date ORDER BY a.work_date');
        $statement->execute($params);
        $rows = [];
        $number = 1;
        foreach ($statement->fetchAll() as $row) $rows[] = [$number++, $row['work_date'], $row['recorded'], $row['present'], $row['absent'], $row['late'], ($row['presence_rate'] ?? 0) . '%'];
        return ['title' => $type === 'weekly' ? 'Rapport hebdomadaire' : 'Rapport mensuel', 'columns' => ['N°', 'Date', 'Pointages', 'Présents', 'Absents', 'Retards', 'Taux de présence'], 'rows' => $rows, 'summary' => count($rows) . ' journée(s) analysée(s), du ' . $start . ' au ' . $end . '.', 'start' => $start, 'end' => $end];
    }

    private function individual(string $where, array $params, string $start, string $end): array
    {
        if ((int) ($params['report_employee'] ?? 0) <= 0) return ['title' => 'Rapport individuel', 'columns' => ['N°', 'Information'], 'rows' => [[1, 'Sélectionnez un employé pour générer ce rapport.']], 'summary' => 'Employé non sélectionné.', 'start' => $start, 'end' => $end];
        $statement = $this->pdo->prepare('SELECT a.work_date, CONCAT_WS(" ", NULLIF(e.last_name, ""), NULLIF(e.first_name, ""), NULLIF(e.post_name, "")) AS employee, e.gender, e.phone, e.job_title, COALESCE(o.name, "Non affecté") AS office, a.status, COALESCE(DATE_FORMAT(a.check_in, "%H:%i"), "—") AS check_in, COALESCE(DATE_FORMAT(a.check_out, "%H:%i"), "—") AS check_out, a.worked_minutes, a.late_minutes FROM attendances a INNER JOIN employees e ON e.id=a.employee_id LEFT JOIN offices o ON o.id=e.office_id WHERE e.status="active" AND a.work_date BETWEEN :start_date AND :end_date ' . $where . ' ORDER BY a.work_date DESC');
        $statement->execute($params);
        $rows = [];
        $name = '';
        $number = 1;
        foreach ($statement->fetchAll() as $row) { $name = $row['employee']; $rows[] = [$number++, $row['employee'], $this->genderLabel((string) ($row['gender'] ?? '')), $row['phone'] ?? '', $row['office'], $row['job_title'], $row['work_date'], $row['status'], $row['check_in'], $row['check_out'], $row['worked_minutes'], $row['late_minutes']]; }
        return ['title' => 'Rapport individuel' . ($name ? ' · ' . $name : ''), 'columns' => ['N°', 'Noms', 'Sexe', 'N° Téléphone', 'Bureau', 'Rôle', 'Date', 'Statut', 'Arrivée', 'Départ', 'Minutes travaillées', 'Retard (min)'], 'rows' => $rows, 'summary' => count($rows) . ' journée(s) trouvée(s).', 'start' => $start, 'end' => $end];
    }

    private function groupByProject(string $where, array $params, string $start, string $end): array
    {
        $statement = $this->pdo->prepare('SELECT p.code, p.name, COUNT(DISTINCT ep.employee_id) AS employees, COUNT(DISTINCT CASE WHEN a.status IN ("present","late") THEN ep.employee_id END) AS present, COUNT(DISTINCT CASE WHEN a.status="absent" THEN ep.employee_id END) AS absent FROM employee_projects ep INNER JOIN projects p ON p.id=ep.project_id INNER JOIN employees e ON e.id=ep.employee_id LEFT JOIN attendances a ON a.employee_id=e.id AND a.work_date BETWEEN :project_attendance_start AND :project_attendance_end WHERE e.status="active" AND (ep.start_date IS NULL OR ep.start_date <= :project_assignment_end) AND (ep.end_date IS NULL OR ep.end_date >= :project_assignment_start) ' . $where . ' GROUP BY p.id,p.code,p.name ORDER BY p.name');
        $projectParams = $params; unset($projectParams['start_date'], $projectParams['end_date']);
        $statement->execute(array_merge($projectParams, ['project_attendance_start' => $start, 'project_attendance_end' => $end, 'project_assignment_start' => $start, 'project_assignment_end' => $end]));
        $number = 1; $rows = []; foreach ($statement->fetchAll() as $row) $rows[] = [$number++, $row['code'], $row['name'], $row['employees'], $row['present'], $row['absent']];
        return ['title' => 'Rapport par projet', 'columns' => ['N°', 'Code', 'Projet', 'Effectif affecté', 'Présents', 'Absents'], 'rows' => $rows, 'summary' => count($rows) . ' projet(s) dans le périmètre.', 'start' => $start, 'end' => $end];
    }

    private function groupByDepartment(string $where, array $params, string $start, string $end): array
    {
        $statement = $this->pdo->prepare('SELECT COALESCE(d.name,"Non affecté") AS department, COUNT(DISTINCT e.id) AS employees, COUNT(DISTINCT CASE WHEN a.status IN ("present","late") THEN e.id END) AS present, COUNT(DISTINCT CASE WHEN a.status="absent" THEN e.id END) AS absent FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN attendances a ON a.employee_id=e.id AND a.work_date BETWEEN :start_date AND :end_date WHERE e.status="active" ' . $where . ' GROUP BY d.id,d.name ORDER BY department');
        $statement->execute($params);
        $number = 1; $rows = []; foreach ($statement->fetchAll() as $row) $rows[] = [$number++, $row['department'], $row['employees'], $row['present'], $row['absent']];
        return ['title' => 'Rapport par département', 'columns' => ['N°', 'Département', 'Effectif', 'Présents', 'Absents'], 'rows' => $rows, 'summary' => count($rows) . ' département(s) dans le périmètre.', 'start' => $start, 'end' => $end];
    }

    private function absenteeism(string $where, array $params, string $start, string $end): array
    {
        $statement = $this->pdo->prepare('SELECT e.matricule, CONCAT_WS(" ", NULLIF(e.last_name, ""), NULLIF(e.first_name, ""), NULLIF(e.post_name, "")) AS employee, e.gender, e.phone, e.job_title, COALESCE(o.name, "Non affecté") AS office, COUNT(a.id) AS recorded, SUM(a.status="absent") AS absent, ROUND((SUM(a.status="absent") / NULLIF(COUNT(a.id),0))*100,1) AS absence_rate FROM employees e LEFT JOIN offices o ON o.id=e.office_id LEFT JOIN attendances a ON a.employee_id=e.id AND a.work_date BETWEEN :start_date AND :end_date WHERE e.status="active" ' . $where . ' GROUP BY e.id,e.matricule,e.first_name,e.post_name,e.last_name,e.gender,e.phone,e.job_title,o.name ORDER BY absence_rate DESC, employee');
        $statement->execute($params);
        $number = 1; $rows = []; foreach ($statement->fetchAll() as $row) $rows[] = [$number++, $row['employee'], $this->genderLabel((string) ($row['gender'] ?? '')), $row['phone'] ?? '', $row['office'], $row['job_title'], $row['recorded'], $row['absent'], ($row['absence_rate'] ?? 0) . '%', $row['matricule']];
        return ['title' => 'Rapport d’absentéisme', 'columns' => ['N°', 'Noms', 'Sexe', 'N° Téléphone', 'Bureau', 'Rôle', 'Pointages', 'Absences', 'Taux d’absentéisme', 'Matricule'], 'rows' => $rows, 'summary' => 'Classement des absences du ' . $start . ' au ' . $end . '.', 'start' => $start, 'end' => $end];
    }

    private function missions(string $where, array $params, string $start, string $end): array
    {
        $statement = $this->pdo->prepare('SELECT e.matricule, CONCAT_WS(" ", NULLIF(e.last_name, ""), NULLIF(e.first_name, ""), NULLIF(e.post_name, "")) AS employee, e.gender, e.phone, e.job_title, COALESCE(o.name, "Non affecté") AS office, COUNT(*) AS mission_days, MIN(a.work_date) AS first_day, MAX(a.work_date) AS last_day FROM attendances a INNER JOIN employees e ON e.id=a.employee_id LEFT JOIN offices o ON o.id=e.office_id WHERE e.status="active" AND a.status="mission" AND a.work_date BETWEEN :start_date AND :end_date ' . $where . ' GROUP BY e.id,e.matricule,e.first_name,e.post_name,e.last_name,e.gender,e.phone,e.job_title,o.name ORDER BY mission_days DESC');
        $statement->execute($params);
        $number = 1; $rows = []; foreach ($statement->fetchAll() as $row) $rows[] = [$number++, $row['employee'], $this->genderLabel((string) ($row['gender'] ?? '')), $row['phone'] ?? '', $row['office'], $row['job_title'], $row['mission_days'], $row['first_day'], $row['last_day'], $row['matricule']];
        return ['title' => 'Rapport des missions', 'columns' => ['N°', 'Noms', 'Sexe', 'N° Téléphone', 'Bureau', 'Rôle', 'Jours en mission', 'Première date', 'Dernière date', 'Matricule'], 'rows' => $rows, 'summary' => count($rows) . ' personne(s) avec un statut mission.', 'start' => $start, 'end' => $end];
    }

    private function period(array $filters, string $type): array
    {
        $today = date('Y-m-d');
        $defaultStart = $type === 'daily' ? $today : ($type === 'weekly' ? date('Y-m-d', strtotime('-6 days')) : date('Y-m-01'));
        $start = $this->validDate((string) ($filters['start_date'] ?? ''), $defaultStart);
        $end = $this->validDate((string) ($filters['end_date'] ?? ''), $today);
        if ($start > $end) [$start, $end] = [$end, $start];
        return [$start, $end];
    }

    private function validDate(string $value, string $fallback): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
    }

    private function scope(array $user): array
    {
        $role = (string) ($user['role_slug'] ?? ''); $employeeId = (int) ($user['employee_id'] ?? 0);
        if ($employeeId <= 0 || in_array($role, ['super-admin', 'rh', 'coordinateur', 'auditeur'], true)) return ['', []];
        if ($role === 'employe') return ['AND e.id = :report_scope_employee', ['report_scope_employee' => $employeeId]];
        return ['AND (e.id = :report_scope_employee OR e.supervisor_id = :report_scope_supervisor)', ['report_scope_employee' => $employeeId, 'report_scope_supervisor' => $employeeId]];
    }

    private function filters(array $filters): array
    {
        $where = []; $params = [];
        if ((int) ($filters['office_id'] ?? 0) > 0) { $where[] = 'AND e.office_id = :report_office'; $params['report_office'] = (int) $filters['office_id']; }
        if ((int) ($filters['department_id'] ?? 0) > 0) { $where[] = 'AND e.department_id = :report_department'; $params['report_department'] = (int) $filters['department_id']; }
        if ((int) ($filters['project_id'] ?? 0) > 0) { $where[] = 'AND EXISTS (SELECT 1 FROM employee_projects epf WHERE epf.employee_id=e.id AND epf.project_id=:report_project)'; $params['report_project'] = (int) $filters['project_id']; }
        if ((int) ($filters['employee_id'] ?? 0) > 0) { $where[] = 'AND e.id = :report_employee'; $params['report_employee'] = (int) $filters['employee_id']; }
        return [implode(' ', $where), $params];
    }

    private function filename(string $title, string $extension): string
    {
        $name = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($title)) ?: 'rapport';
        return trim($name, '-') . '.' . $extension;
    }

    private function columnName(int $number): string
    {
        $name = ''; while ($number > 0) { $remainder = ($number - 1) % 26; $name = chr(65 + $remainder) . $name; $number = intdiv($number - 1, 26); } return $name;
    }
}
