<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class SpreadsheetService
{
    /** @return array{headers: array<int, string>, rows: array<int, array<string, string>>} */
    public static function readEmployeeFile(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                throw new \InvalidArgumentException('Le fichier CSV est illisible.');
            }
            $rawHeaders = fgetcsv($handle, 0, ';') ?: [];
            $rawRows = [];
            while (($row = fgetcsv($handle, 0, ';')) !== false) {
                $rawRows[] = $row;
            }
            fclose($handle);
        } else {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getActiveSheet();
            $matrix = $sheet->toArray('', true, true, false);
            $rawHeaders = array_shift($matrix) ?: [];
            $rawRows = $matrix;
        }

        $headers = array_map(static fn (mixed $value): string => self::normalize((string) $value), $rawHeaders);
        $required = ['matricule', 'first_name', 'last_name', 'job_title', 'personnel_type'];
        if (array_diff($required, $headers)) {
            throw new \InvalidArgumentException('Colonnes requises : ' . implode(', ', $required));
        }

        $rows = [];
        foreach ($rawRows as $rawRow) {
            if (count(array_filter($rawRow, static fn (mixed $value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $values = array_pad($rawRow, count($headers), '');
            $rows[] = array_combine($headers, array_slice($values, 0, count($headers))) ?: [];
        }
        return ['headers' => $headers, 'rows' => $rows];
    }

    public static function exportEmployees(PDO $pdo): never
    {
        $employees = $pdo->query('SELECT e.matricule, e.first_name, e.post_name, e.last_name, e.job_title, pt.slug AS personnel_type, d.code AS department_code, o.code AS office_code, e.gender, e.contract_type, e.hire_date, e.email, e.phone, e.status FROM employees e INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id ORDER BY e.last_name, e.first_name')->fetchAll();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Personnel');
        $headers = ['matricule', 'first_name', 'post_name', 'last_name', 'job_title', 'personnel_type', 'department_code', 'office_code', 'gender', 'contract_type', 'hire_date', 'email', 'phone', 'status'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:N1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:N1');
        $rowNumber = 2;
        foreach ($employees as $employee) {
            $sheet->fromArray(array_map(static fn (string $header): mixed => $employee[$header] ?? '', $headers), null, 'A' . $rowNumber++);
        }
        foreach (range('A', 'N') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $filename = 'spisak-personnel-' . date('Y-m-d') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    private static function normalize(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        return strtolower(trim($value));
    }
}
