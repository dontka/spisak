<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Audit;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\QrTokenService;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\Writer\PngWriter;
use PDO;

final class AttendanceController
{
    private AttendanceService $attendance;
    private QrTokenService $qrTokens;

    public function __construct(private PDO $pdo, array $config)
    {
        $this->attendance = new AttendanceService($pdo, new \DateTimeZone($config['timezone'] ?? 'Africa/Lubumbashi'));
        $this->qrTokens = new QrTokenService($pdo, (string) ($config['url'] ?? 'http://localhost'), new \DateTimeZone($config['timezone'] ?? 'Africa/Lubumbashi'));
    }

    public function mobile(): string
    {
        Auth::requirePermission('attendance.view');
        $employee = $this->attendance->employeeForUser((int) Auth::user()['id']);
        if (!$employee) return View::render('attendance/not-linked', ['title' => 'Pointage indisponible']);
        $siteAccess = $this->hasSiteAttendanceAccess($employee);
        $month = (string) ($_GET['month'] ?? date('Y-m'));
        return View::render('attendance/mobile', ['title' => 'Mon pointage', 'employee' => $employee, 'today' => $this->attendance->today((int) $employee['id']), 'history' => $this->attendance->history((int) $employee['id'], $month), 'month' => $month, 'siteAccess' => $siteAccess]);
    }

    public function clockIn(): string
    {
        return $this->clock('in');
    }

    public function clockOut(): string
    {
        return $this->clock('out');
    }

    private function clock(string $direction): string
    {
        Auth::requirePermission('attendance.create');
        Csrf::validate($_POST['_csrf'] ?? null);
        $employee = $this->attendance->employeeForUser((int) Auth::user()['id']);
        if (!$employee) throw new \InvalidArgumentException('Votre compte n’est pas encore lié à un employé.');
        $offlineSyncRequest = (string) ($_SERVER['HTTP_X_SPISAK_OFFLINE_SYNC'] ?? '') === '1';
        $errorMessage = null;
        try {
            if (!$this->hasSiteAttendanceAccess($employee)) throw new \InvalidArgumentException('Scannez d’abord le QR du site pour ouvrir votre espace de pointage.');
            $latitude = isset($_POST['latitude']) && $_POST['latitude'] !== '' ? (float) $_POST['latitude'] : null;
            $longitude = isset($_POST['longitude']) && $_POST['longitude'] !== '' ? (float) $_POST['longitude'] : null;
            $syncedOffline = (string) ($_POST['synced_offline'] ?? '') === '1';
            $clientTimestamp = $syncedOffline ? trim((string) ($_POST['client_timestamp'] ?? '')) : null;
            $source = $syncedOffline ? 'mobile' : 'mobile';
            if ($direction === 'in') $this->attendance->recordArrival((int) $employee['id'], (int) Auth::user()['id'], $source, $latitude, $longitude, $clientTimestamp, $syncedOffline);
            else $this->attendance->recordDeparture((int) $employee['id'], (int) Auth::user()['id'], $source, $latitude, $longitude, $clientTimestamp, $syncedOffline);
            Flash::add('success', $direction === 'in' ? 'Arrivée enregistrée.' : 'Départ enregistré.');
        } catch (\InvalidArgumentException $exception) {
            $errorMessage = $exception->getMessage();
            Flash::add('danger', $exception->getMessage());
        }
        if ($offlineSyncRequest) {
            http_response_code($errorMessage ? 422 : 200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($errorMessage ? ['ok' => false, 'message' => $errorMessage] : ['ok' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: /attendance');
        exit;
    }

    public function admin(): string
    {
        Auth::requirePermission('attendance.manage');
        $date = (string) ($_GET['date'] ?? date('Y-m-d'));
        $dateObject = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $date) $date = date('Y-m-d');
        $where = ['e.status = "active"']; $params = ['work_date' => $date];
        foreach (['department_id' => 'e.department_id', 'office_id' => 'e.office_id'] as $key => $column) {
            if ((int) ($_GET[$key] ?? 0) > 0) { $where[] = $column . ' = :' . $key; $params[$key] = (int) $_GET[$key]; }
        }
        if ((int) ($_GET['project_id'] ?? 0) > 0) { $where[] = 'EXISTS (SELECT 1 FROM employee_projects epf WHERE epf.employee_id=e.id AND epf.project_id=:project_id)'; $params['project_id'] = (int) $_GET['project_id']; }
        $sql = 'SELECT e.id,e.matricule,e.first_name,e.last_name,e.job_title,d.name AS department_name,o.name AS office_name,a.id AS attendance_id,a.check_in,a.check_out,a.status,a.late_minutes,a.early_leave_minutes,a.worked_minutes,a.note,a.synced_offline,a.offline_review_status FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id LEFT JOIN attendances a ON a.employee_id=e.id AND a.work_date=:work_date WHERE ' . implode(' AND ', $where) . ' ORDER BY e.last_name,e.first_name';
        $statement = $this->pdo->prepare($sql); $statement->execute($params);
        $corrections = $this->pdo->query('SELECT c.*, e.first_name, e.last_name, e.matricule, a.work_date FROM attendance_corrections c INNER JOIN employees e ON e.id=c.employee_id INNER JOIN attendances a ON a.id=c.attendance_id WHERE c.status="pending" ORDER BY c.created_at')->fetchAll();
        return View::render('attendance/admin', ['title' => 'Pointage de masse', 'employees' => $statement->fetchAll(), 'corrections' => $corrections, 'date' => $date, 'filters' => $_GET, 'departments' => $this->pdo->query('SELECT id,name FROM departments WHERE status="active" ORDER BY name')->fetchAll(), 'offices' => $this->pdo->query('SELECT id,name FROM offices WHERE status="active" ORDER BY name')->fetchAll(), 'projects' => $this->pdo->query('SELECT id,code,name FROM projects WHERE status IN ("draft","active") ORDER BY name')->fetchAll()]);
    }

    public function saveManual(): string
    {
        Auth::requirePermission('attendance.manage'); Csrf::validate($_POST['_csrf'] ?? null);
        try {
            $this->attendance->recordManual((int) $_POST['employee_id'], (int) Auth::user()['id'], (string) $_POST['work_date'], (string) $_POST['status'], trim((string) ($_POST['check_in'] ?? '')) ?: null, trim((string) ($_POST['check_out'] ?? '')) ?: null, (int) ($_POST['break_minutes'] ?? 0), trim((string) ($_POST['note'] ?? '')) ?: null);
            Flash::add('success', 'Pointage enregistré.');
        } catch (\InvalidArgumentException $exception) { Flash::add('danger', $exception->getMessage()); }
        header('Location: /admin/attendance?' . http_build_query(['date' => $_POST['work_date'] ?? date('Y-m-d')])); exit;
    }

    public function saveBulk(): string
    {
        Auth::requirePermission('attendance.manage');
        Csrf::validate($_POST['_csrf'] ?? null);
        $date = (string) ($_POST['work_date'] ?? date('Y-m-d'));
        $selected = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['selected'] ?? [])))));
        $records = (array) ($_POST['records'] ?? []);

        try {
            $dateObject = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$dateObject || $dateObject->format('Y-m-d') !== $date) throw new \InvalidArgumentException('La date de pointage est invalide.');
            if ($selected === []) throw new \InvalidArgumentException('Sélectionnez au moins un employé à enregistrer.');

            $saved = 0;
            $errors = [];
            foreach ($selected as $employeeId) {
                $record = is_array($records[$employeeId] ?? null) ? $records[$employeeId] : [];
                try {
                    $this->attendance->recordManual(
                        $employeeId,
                        (int) Auth::user()['id'],
                        $date,
                        (string) ($record['status'] ?? 'absent'),
                        trim((string) ($record['check_in'] ?? '')) ?: null,
                        trim((string) ($record['check_out'] ?? '')) ?: null,
                        max(0, (int) ($record['break_minutes'] ?? 0)),
                        trim((string) ($record['note'] ?? '')) ?: null
                    );
                    $saved++;
                } catch (\InvalidArgumentException $exception) {
                    $errors[] = 'Employé #' . $employeeId . ' : ' . $exception->getMessage();
                } catch (\Throwable) {
                    $errors[] = 'Employé #' . $employeeId . ' : erreur technique pendant l’enregistrement.';
                }
            }
            if ($saved > 0) Flash::add('success', $saved . ' pointage(s) enregistré(s).');
            if ($errors !== []) Flash::add('warning', count($errors) . ' ligne(s) n’ont pas été enregistrées : ' . implode(' ', array_slice($errors, 0, 3)));
        } catch (\InvalidArgumentException $exception) {
            Flash::add('danger', $exception->getMessage());
        }
        header('Location: /admin/attendance?' . http_build_query(['date' => $date, 'department_id' => (int) ($_POST['department_id'] ?? 0), 'office_id' => (int) ($_POST['office_id'] ?? 0), 'project_id' => (int) ($_POST['project_id'] ?? 0)]));
        exit;
    }

    public function requestCorrection(): string
    {
        Auth::requirePermission('attendance.create'); Csrf::validate($_POST['_csrf'] ?? null);
        $employee = $this->attendance->employeeForUser((int) Auth::user()['id']);
        if (!$employee) throw new \InvalidArgumentException('Votre compte n’est pas lié à un employé.');
        $attendanceId = (int) ($_POST['attendance_id'] ?? 0);
        $attendanceStatement = $this->pdo->prepare('SELECT * FROM attendances WHERE id=:id AND employee_id=:employee_id');
        $attendanceStatement->execute(['id' => $attendanceId, 'employee_id' => $employee['id']]);
        $attendance = $attendanceStatement->fetch();
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (!$attendance || $reason === '') throw new \InvalidArgumentException('Pointage ou motif invalide.');
        $toDateTime = static function (string $date, mixed $time): ?string { $time = trim((string) $time); return $time === '' ? null : $date . ' ' . (strlen($time) === 5 ? $time . ':00' : $time); };
        $requestedCheckIn = $toDateTime($attendance['work_date'], $_POST['check_in'] ?? '');
        $requestedCheckOut = $toDateTime($attendance['work_date'], $_POST['check_out'] ?? '');
        $statement = $this->pdo->prepare('INSERT INTO attendance_corrections (attendance_id,employee_id,requested_by,requested_check_in,requested_check_out,reason) VALUES (:attendance_id,:employee_id,:requested_by,:requested_check_in,:requested_check_out,:reason)');
        $statement->execute(['attendance_id' => $attendanceId, 'employee_id' => $employee['id'], 'requested_by' => Auth::user()['id'], 'requested_check_in' => $requestedCheckIn, 'requested_check_out' => $requestedCheckOut, 'reason' => $reason]);
        Audit::log($this->pdo, 'attendance.correction_requested', 'attendance_correction', (string) $this->pdo->lastInsertId(), ['attendance_id' => $attendanceId, 'employee_id' => (int) $employee['id'], 'current' => ['check_in' => $attendance['check_in'], 'check_out' => $attendance['check_out'], 'status' => $attendance['status']], 'requested' => ['check_in' => $requestedCheckIn, 'check_out' => $requestedCheckOut], 'reason' => $reason]);
        Flash::add('success', 'Demande de correction envoyée.'); header('Location: /attendance/history'); exit;
    }

    public function reviewCorrection(array $params): string
    {
        Auth::requirePermission('attendance.correct'); Csrf::validate($_POST['_csrf'] ?? null);
        try { $this->attendance->reviewCorrection((int) $params['id'], (int) Auth::user()['id'], (string) ($_POST['decision'] ?? ''), trim((string) ($_POST['reviewer_note'] ?? '')) ?: null); Flash::add('success', 'Correction traitée.'); } catch (\InvalidArgumentException $exception) { Flash::add('danger', $exception->getMessage()); }
        header('Location: /admin/attendance'); exit;
    }

    public function history(array $params): string
    {
        $employeeId = (int) ($params['id'] ?? 0);
        Auth::requirePermission($employeeId > 0 ? 'attendance.manage' : 'attendance.view');
        if ($employeeId === 0) {
            $linkedEmployee = $this->attendance->employeeForUser((int) Auth::user()['id']);
            $employeeId = (int) ($linkedEmployee['id'] ?? 0);
        }
        $employee = $this->findEmployee($employeeId);
        if (!$employee) { http_response_code(404); return View::render('errors/404', ['title' => 'Employé introuvable']); }
        $month = (string) ($_GET['month'] ?? date('Y-m'));
        return View::render('attendance/history', ['title' => 'Historique des présences', 'employee' => $employee, 'history' => $this->attendance->history($employeeId, $month), 'month' => $month]);
    }

    public function qrEmployee(array $params): string
    {
        Auth::requirePermission('attendance.manage');
        $employee = $this->findEmployee((int) ($params['id'] ?? 0));
        $token = (string) ($_GET['token'] ?? '');
        $expected = hash_hmac('sha256', 'employee:' . ($employee['id'] ?? '') . ':' . ($employee['matricule'] ?? '') . ':' . (int) ($employee['qr_token_version'] ?? 1), (string) ($_ENV['APP_KEY'] ?? 'spisak-local-badge-key-change-me'));
        if (!$employee || !hash_equals($expected, $token)) { http_response_code(403); return View::render('errors/403', ['title' => 'QR invalide']); }
        return View::render('attendance/qr', ['title' => 'Pointage QR', 'employee' => $employee, 'today' => $this->attendance->today((int) $employee['id']), 'token' => $token]);
    }

    public function qrEmployeeClock(array $params): string
    {
        Auth::requirePermission('attendance.manage'); Csrf::validate($_POST['_csrf'] ?? null);
        $employee = $this->findEmployee((int) ($params['id'] ?? 0)); $token = (string) ($_POST['token'] ?? '');
        $expected = hash_hmac('sha256', 'employee:' . ($employee['id'] ?? '') . ':' . ($employee['matricule'] ?? '') . ':' . (int) ($employee['qr_token_version'] ?? 1), (string) ($_ENV['APP_KEY'] ?? 'spisak-local-badge-key-change-me'));
        if (!$employee || !hash_equals($expected, $token)) throw new \InvalidArgumentException('QR invalide.');
        try {
            $today = $this->attendance->today((int) $employee['id']);
            if (!empty($today['attendance']['check_in']) && empty($today['attendance']['check_out'])) $this->attendance->recordDeparture((int) $employee['id'], (int) Auth::user()['id'], 'qr_employee');
            else $this->attendance->recordArrival((int) $employee['id'], (int) Auth::user()['id'], 'qr_employee');
            Flash::add('success', 'Pointage QR enregistré.');
        } catch (\InvalidArgumentException $exception) { Flash::add('danger', $exception->getMessage()); }
        header('Location: /attendance/qr/employee/' . (int) $employee['id'] . '?token=' . rawurlencode($token)); exit;
    }

    public function siteQr(): string
    {
        Auth::requirePermission('attendance.manage');
        $offices = $this->pdo->query('SELECT id,name FROM offices WHERE status="active" ORDER BY name')->fetchAll();
        $tokenData = null; $qrData = null;
        $officeSelection = trim((string) ($_GET['office_id'] ?? ''));
        $officeId = ctype_digit($officeSelection) ? (int) $officeSelection : 0;
        $durationMinutes = $this->qrSiteDuration();
        if ($officeSelection !== '') {
            $tokenData = $this->qrTokens->createSiteToken((int) Auth::user()['id'], $officeId > 0 ? $officeId : null, $durationMinutes);
            $result = (new Builder(writer: new PngWriter()))->build(data: $tokenData['url'], encoding: new Encoding('UTF-8'), errorCorrectionLevel: ErrorCorrectionLevel::High, size: 420, margin: 12);
            $qrData = 'data:image/png;base64,' . base64_encode($result->getString());
        }
        return View::render('attendance/site-qr', ['title' => 'QR du site', 'offices' => $offices, 'tokenData' => $tokenData, 'qrData' => $qrData, 'durationMinutes' => $durationMinutes]);
    }

    public function saveQrSettings(): string
    {
        Auth::requirePermission('attendance.correct');
        Csrf::validate($_POST['_csrf'] ?? null);
        $duration = filter_var($_POST['qr_site_duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($duration === false || $duration < 1 || $duration > 1440) {
            throw new \InvalidArgumentException('La durée du QR doit être comprise entre 1 et 1 440 minutes.');
        }
        $statement = $this->pdo->prepare('INSERT INTO system_settings (setting_key,setting_value,updated_by) VALUES ("qr_site_duration_minutes",:value,:updated_by) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');
        $statement->execute(['value' => (string) $duration, 'updated_by' => Auth::user()['id']]);
        Flash::add('success', 'Paramètres QR mis à jour.');
        header('Location: /admin/attendance/site-qr');
        exit;
    }

    public function siteScan(): string
    {
        Auth::requirePermission('attendance.create');
        $raw = (string) ($_GET['token'] ?? '');
        $token = $this->qrTokens->validateSiteToken($raw);
        $employee = $this->attendance->employeeForUser((int) Auth::user()['id']);
        if (!$token || !$employee || ($token['office_id'] !== null && (int) $token['office_id'] !== (int) $employee['office_id'])) {
            http_response_code(403);
            $message = !$employee
                ? 'Votre compte doit être lié à une fiche employé active avant de scanner le QR du site.'
                : (!$token ? 'Ce QR du site est expiré, déjà utilisé ou invalide. Demandez un nouveau QR au superviseur.' : 'Ce QR est réservé à un autre bureau. Demandez le QR correspondant à votre bureau.');
            return View::render('errors/403', ['title' => 'QR du site non autorisé', 'message' => $message]);
        }
        $_SESSION['attendance_site_access'] = ['user_id' => (int) Auth::user()['id'], 'employee_id' => (int) $employee['id'], 'token_id' => (int) $token['id'], 'office_id' => $token['office_id'] !== null ? (int) $token['office_id'] : null, 'expires_at' => (string) $token['expires_at']];
        Flash::add('success', 'QR validé. Votre espace de pointage est ouvert jusqu’à ' . $token['expires_at'] . '.');
        header('Location: /attendance');
        exit;
    }

    public function siteScanClock(): string
    {
        Auth::requirePermission('attendance.create'); Csrf::validate($_POST['_csrf'] ?? null);
        $raw = (string) ($_POST['token'] ?? '');
        $token = $this->qrTokens->validateSiteToken($raw);
        $employee = $this->attendance->employeeForUser((int) Auth::user()['id']);
        if (!$token || !$employee || ($token['office_id'] !== null && (int) $token['office_id'] !== (int) $employee['office_id'])) throw new \InvalidArgumentException('Le QR du site est invalide, expiré ou ne correspond pas à votre bureau.');
        $_SESSION['attendance_site_access'] = ['user_id' => (int) Auth::user()['id'], 'employee_id' => (int) $employee['id'], 'token_id' => (int) $token['id'], 'office_id' => $token['office_id'] !== null ? (int) $token['office_id'] : null, 'expires_at' => (string) $token['expires_at']];
        try {
            $today = $this->attendance->today((int) $employee['id']);
            if (!empty($today['attendance']['check_in']) && empty($today['attendance']['check_out'])) $this->attendance->recordDeparture((int) $employee['id'], (int) Auth::user()['id'], 'qr_site');
            else $this->attendance->recordArrival((int) $employee['id'], (int) Auth::user()['id'], 'qr_site');
            Flash::add('success', 'Pointage du site enregistré.');
        } catch (\InvalidArgumentException $exception) { Flash::add('danger', $exception->getMessage()); }
        header('Location: /attendance/qr/site?token=' . rawurlencode($raw)); exit;
    }

    private function findEmployee(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT e.*, d.name AS department_name, o.name AS office_name, pt.name AS type_name FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN offices o ON o.id=e.office_id INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id WHERE e.id=:id');
        $statement->execute(['id' => $id]); return $statement->fetch() ?: null;
    }

    private function qrSiteDuration(): int
    {
        $statement = $this->pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key="qr_site_duration_minutes" LIMIT 1');
        $statement->execute();
        $duration = (int) ($statement->fetchColumn() ?: 10);
        return max(1, min(1440, $duration));
    }

    private function hasSiteAttendanceAccess(array $employee): bool
    {
        $access = $_SESSION['attendance_site_access'] ?? null;
        if (!is_array($access) || (int) ($access['user_id'] ?? 0) !== (int) Auth::user()['id'] || (int) ($access['employee_id'] ?? 0) !== (int) $employee['id']) {
            return false;
        }
        $statement = $this->pdo->prepare('SELECT id,office_id,expires_at FROM qr_tokens WHERE id=:id AND scope="site" AND expires_at > NOW() AND used_at IS NULL LIMIT 1');
        $statement->execute(['id' => (int) ($access['token_id'] ?? 0)]);
        $token = $statement->fetch();
        if (!$token || ($token['office_id'] !== null && (int) $token['office_id'] !== (int) $employee['office_id'])) {
            unset($_SESSION['attendance_site_access']);
            return false;
        }
        return true;
    }
}
