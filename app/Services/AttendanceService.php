<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;

final class AttendanceService
{
    public function __construct(private PDO $pdo, private \DateTimeZone $timezone)
    {
    }

    public function employeeForUser(int $userId): ?array
    {
        $statement = $this->pdo->prepare('SELECT e.*, o.name AS office_name, o.latitude AS office_latitude, o.longitude AS office_longitude, o.geofence_radius, o.gps_mode, pt.name AS type_name FROM users u INNER JOIN employees e ON e.id = u.employee_id LEFT JOIN offices o ON o.id = e.office_id INNER JOIN personnel_types pt ON pt.id = e.personnel_type_id WHERE u.id = :user_id AND e.status = "active"');
        $statement->execute(['user_id' => $userId]);
        return $statement->fetch() ?: null;
    }

    public function today(int $employeeId, ?string $date = null): array
    {
        $workDate = $date ?: (new \DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $employee = $this->employee($employeeId);
        if (!$employee) {
            throw new \InvalidArgumentException('Employé introuvable.');
        }
        $attendance = $this->find($employeeId, $workDate);
        $day = $this->dayContext($employee, $workDate);
        $metrics = $this->calculateMetrics($workDate, $attendance['check_in'] ?? null, $attendance['check_out'] ?? null, $day['schedule'], $attendance['break_minutes'] ?? null);
        if ($attendance) {
            $attendance['computed_status'] = $attendance['status'];
            return ['attendance' => $attendance, 'day' => $day, 'metrics' => $metrics];
        }
        return ['attendance' => null, 'day' => $day, 'metrics' => $metrics];
    }

    public function history(int $employeeId, string $month): array
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = (new \DateTimeImmutable('now', $this->timezone))->format('Y-m');
        }
        $start = $month . '-01';
        $end = (new \DateTimeImmutable($start, $this->timezone))->modify('last day of this month')->format('Y-m-d');
        $statement = $this->pdo->prepare('SELECT * FROM attendances WHERE employee_id = :employee_id AND work_date BETWEEN :start_date AND :end_date ORDER BY work_date DESC');
        $statement->execute(['employee_id' => $employeeId, 'start_date' => $start, 'end_date' => $end]);
        return $statement->fetchAll();
    }

    public function closeMissing(string $date): array
    {
        $employees = $this->pdo->query('SELECT id FROM employees WHERE status = "active"')->fetchAll(PDO::FETCH_COLUMN);
        $absent = 0;
        $openDepartures = 0;
        foreach ($employees as $employeeId) {
            $employee = $this->employee((int) $employeeId);
            if (!$employee) continue;
            $context = $this->dayContext($employee, $date);
            $attendance = $this->find((int) $employeeId, $date);
            if ($context['status'] === 'working' && !$attendance) {
                $statement = $this->pdo->prepare('INSERT INTO attendances (employee_id,work_date,status,source,geo_status) VALUES (:employee_id,:work_date,"absent","cron","not_checked")');
                $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
                $absent++;
            } elseif ($attendance && $attendance['check_in'] && !$attendance['check_out']) {
                $openDepartures++;
            }
        }
        return ['absent' => $absent, 'open_departures' => $openDepartures];
    }

    public function reviewCorrection(int $correctionId, int $reviewerId, string $decision, ?string $note = null): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) throw new \InvalidArgumentException('Décision de correction invalide.');
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('SELECT * FROM attendance_corrections WHERE id=:id AND status="pending" FOR UPDATE');
            $statement->execute(['id' => $correctionId]);
            $correction = $statement->fetch();
            if (!$correction) throw new \InvalidArgumentException('Correction introuvable ou déjà traitée.');

            $date = $this->attendanceDate((int) $correction['attendance_id']);
            $before = $this->find((int) $correction['employee_id'], $date);
            $update = $this->pdo->prepare('UPDATE attendance_corrections SET status=:status,reviewed_by=:reviewed_by,reviewed_at=NOW(),reviewer_note=:note WHERE id=:id');
            $update->execute(['status' => $decision, 'reviewed_by' => $reviewerId, 'note' => $note, 'id' => $correctionId]);

            $after = $before;
            if ($decision === 'approved' && $before) {
                $apply = $this->pdo->prepare('UPDATE attendances SET check_in=:check_in,check_out=:check_out,source="manual",recorded_by=:recorded_by WHERE id=:id');
                $apply->execute(['check_in' => $correction['requested_check_in'], 'check_out' => $correction['requested_check_out'], 'recorded_by' => $reviewerId, 'id' => $before['id']]);
                $this->recalculate((int) $correction['employee_id'], $date);
                $after = $this->find((int) $correction['employee_id'], $date);
            }

            Audit::log($this->pdo, 'attendance.correction_reviewed', 'attendance_correction', (string) $correctionId, [
                'decision' => $decision,
                'attendance_id' => (int) $correction['attendance_id'],
                'employee_id' => (int) $correction['employee_id'],
                'reason' => $correction['reason'],
                'reviewer_note' => $note,
                'before' => $before ? ['check_in' => $before['check_in'], 'check_out' => $before['check_out'], 'status' => $before['status']] : null,
                'requested' => ['check_in' => $correction['requested_check_in'], 'check_out' => $correction['requested_check_out']],
                'after' => $after ? ['check_in' => $after['check_in'], 'check_out' => $after['check_out'], 'status' => $after['status']] : null,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function recordArrival(int $employeeId, int $userId, string $source = 'mobile', ?float $latitude = null, ?float $longitude = null, ?string $clientTimestamp = null, bool $syncedOffline = false): array
    {
        $eventTime = $this->eventTime($clientTimestamp, $syncedOffline);
        $date = $eventTime->format('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $context = $this->today($employeeId, $date);
            if (in_array($context['day']['status'], ['holiday', 'rest'], true)) {
                throw new \InvalidArgumentException('Aucun pointage n’est attendu aujourd’hui : ' . $context['day']['label'] . '.');
            }
            if ($context['attendance'] && $context['attendance']['check_in']) {
                throw new \InvalidArgumentException('L’arrivée est déjà enregistrée pour aujourd’hui.');
            }
            $geo = $this->geoStatus($context['day']['employee'], $latitude, $longitude);
            $now = $eventTime->format('Y-m-d H:i:s');
            try {
                $this->save($employeeId, $date, $now, null, $source, $userId, $latitude, $longitude, $geo, null, 0, null, $syncedOffline, $syncedOffline ? $now : null);
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw new \InvalidArgumentException('L’arrivée vient d’être enregistrée par une autre action.');
                }
                throw $exception;
            }
            $this->recalculate($employeeId, $date);
            Audit::log($this->pdo, 'attendance.arrival', 'attendance', $employeeId . ':' . $date, ['source' => $source, 'geo_status' => $geo]);
            $attendance = $this->find($employeeId, $date) ?? [];
            $this->pdo->commit();
            return $attendance;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function recordDeparture(int $employeeId, int $userId, string $source = 'mobile', ?float $latitude = null, ?float $longitude = null, ?string $clientTimestamp = null, bool $syncedOffline = false): array
    {
        $eventTime = $this->eventTime($clientTimestamp, $syncedOffline);
        $date = $eventTime->format('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $attendance = $this->findForUpdate($employeeId, $date);
            if (!$attendance || !$attendance['check_in']) {
                throw new \InvalidArgumentException('Enregistrez d’abord votre arrivée.');
            }
            if ($attendance['check_out']) {
                throw new \InvalidArgumentException('Le départ est déjà enregistré pour aujourd’hui.');
            }
            $employee = $this->employee($employeeId);
            $geo = $this->geoStatus($employee ?: [], $latitude, $longitude);
            $now = $eventTime->format('Y-m-d H:i:s');
            $statement = $this->pdo->prepare('UPDATE attendances SET check_out = :check_out, source = :source, recorded_by = :recorded_by, latitude = COALESCE(:latitude, latitude), longitude = COALESCE(:longitude, longitude), geo_status = :geo_status, synced_offline = :synced_offline, client_timestamp = COALESCE(:client_timestamp, client_timestamp), offline_review_status = :offline_review_status WHERE id = :id');
            $statement->execute(['check_out' => $now, 'source' => $source, 'recorded_by' => $userId, 'latitude' => $latitude, 'longitude' => $longitude, 'geo_status' => $geo, 'synced_offline' => $syncedOffline ? 1 : 0, 'client_timestamp' => $syncedOffline ? $now : null, 'offline_review_status' => $syncedOffline ? 'pending' : 'reviewed', 'id' => $attendance['id']]);
            $this->recalculate($employeeId, $date);
            Audit::log($this->pdo, 'attendance.departure', 'attendance', $employeeId . ':' . $date, ['source' => $source, 'geo_status' => $geo]);
            $updated = $this->find($employeeId, $date) ?? [];
            $this->pdo->commit();
            return $updated;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function recordManual(int $employeeId, int $userId, string $date, string $status, ?string $checkIn, ?string $checkOut, ?int $breakMinutes, ?string $note): array
    {
        if (!in_array($status, ['present', 'late', 'absent'], true)) {
            throw new \InvalidArgumentException('Statut de pointage invalide.');
        }
        $this->validDate($date);
        $checkInDateTime = $this->combineDateTime($date, $checkIn);
        $checkOutDateTime = $this->combineDateTime($date, $checkOut);
        if ($checkInDateTime && $checkOutDateTime && $checkOutDateTime < $checkInDateTime) {
            $checkOutDateTime = $checkOutDateTime->modify('+1 day');
        }
        $this->save($employeeId, $date, $checkInDateTime?->format('Y-m-d H:i:s'), $checkOutDateTime?->format('Y-m-d H:i:s'), 'manual', $userId, null, null, 'not_checked', $note, $breakMinutes ?? 0, $status);
        $this->recalculate($employeeId, $date, $status);
        Audit::log($this->pdo, 'attendance.manual', 'attendance', $employeeId . ':' . $date, ['status' => $status]);
        return $this->find($employeeId, $date) ?? [];
    }

    public static function calculateMetrics(string $workDate, ?string $checkIn, ?string $checkOut, ?array $schedule, ?int $breakMinutes = null, \DateTimeZone|string $timezone = 'Africa/Lubumbashi'): array
    {
        if (!$schedule || empty($schedule['is_working_day'])) {
            return ['status' => 'rest', 'late_minutes' => 0, 'early_leave_minutes' => 0, 'worked_minutes' => 0];
        }
        if (!$checkIn) {
            return ['status' => 'absent', 'late_minutes' => 0, 'early_leave_minutes' => 0, 'worked_minutes' => 0];
        }
        $zone = $timezone instanceof \DateTimeZone ? $timezone : new \DateTimeZone($timezone);
        $in = new \DateTimeImmutable($checkIn, $zone);
        $start = new \DateTimeImmutable($workDate . ' ' . $schedule['start_time'], $zone);
        $end = new \DateTimeImmutable($workDate . ' ' . $schedule['end_time'], $zone);
        if ($end <= $start) $end = $end->modify('+1 day');
        $tolerance = (int) ($schedule['tolerance_minutes'] ?? 0);
        $late = max(0, (int) floor(($in->getTimestamp() - $start->modify('+' . $tolerance . ' minutes')->getTimestamp()) / 60));
        $early = 0;
        $worked = 0;
        if ($checkOut) {
            $out = new \DateTimeImmutable($checkOut, $zone);
            if ($out < $in) $out = $out->modify('+1 day');
            $early = max(0, (int) floor(($end->modify('-' . $tolerance . ' minutes')->getTimestamp() - $out->getTimestamp()) / 60));
            $worked = max(0, (int) floor(($out->getTimestamp() - $in->getTimestamp()) / 60) - (int) ($breakMinutes ?? $schedule['break_minutes'] ?? 0));
        }
        return ['status' => $late > 0 ? 'late' : 'present', 'late_minutes' => $late, 'early_leave_minutes' => $early, 'worked_minutes' => $worked];
    }

    private function recalculate(int $employeeId, string $date, ?string $forcedStatus = null): void
    {
        $attendance = $this->find($employeeId, $date);
        $employee = $this->employee($employeeId);
        if (!$attendance || !$employee) return;
        $context = $this->dayContext($employee, $date);
        $metrics = self::calculateMetrics($date, $attendance['check_in'], $attendance['check_out'], $context['schedule'], (int) $attendance['break_minutes'], $this->timezone);
        $status = $forcedStatus ?: ($context['status'] === 'holiday' ? 'holiday' : ($context['status'] === 'rest' ? 'rest' : $metrics['status']));
        $statement = $this->pdo->prepare('UPDATE attendances SET status=:status,worked_minutes=:worked_minutes,late_minutes=:late_minutes,early_leave_minutes=:early_leave_minutes WHERE id=:id');
        $statement->execute(['status' => $status, 'worked_minutes' => $metrics['worked_minutes'], 'late_minutes' => $metrics['late_minutes'], 'early_leave_minutes' => $metrics['early_leave_minutes'], 'id' => $attendance['id']]);
    }

    private function save(int $employeeId, string $date, ?string $checkIn, ?string $checkOut, string $source, int $userId, ?float $latitude, ?float $longitude, string $geoStatus, ?string $note, int $breakMinutes = 0, ?string $status = null, bool $syncedOffline = false, ?string $clientTimestamp = null): void
    {
        $existing = $this->find($employeeId, $date);
        if ($existing) {
            $statement = $this->pdo->prepare('UPDATE attendances SET check_in=:check_in,check_out=:check_out,break_minutes=:break_minutes,source=:source,recorded_by=:recorded_by,latitude=:latitude,longitude=:longitude,geo_status=:geo_status,note=:note,synced_offline=:synced_offline,client_timestamp=:client_timestamp,offline_review_status=:offline_review_status' . ($status ? ',status=:status' : '') . ' WHERE id=:id');
            $data = compact('checkIn', 'checkOut', 'breakMinutes', 'source', 'userId', 'latitude', 'longitude', 'geoStatus', 'note');
            $data = ['check_in' => $checkIn, 'check_out' => $checkOut, 'break_minutes' => $breakMinutes, 'source' => $source, 'recorded_by' => $userId, 'latitude' => $latitude, 'longitude' => $longitude, 'geo_status' => $geoStatus, 'note' => $note, 'synced_offline' => $syncedOffline ? 1 : 0, 'client_timestamp' => $clientTimestamp, 'offline_review_status' => $syncedOffline ? 'pending' : 'reviewed', 'id' => $existing['id']];
            if ($status) $data['status'] = $status;
            $statement->execute($data);
            return;
        }
        $statement = $this->pdo->prepare('INSERT INTO attendances (employee_id,work_date,check_in,check_out,break_minutes,status,source,recorded_by,synced_offline,client_timestamp,offline_review_status,latitude,longitude,geo_status,note) VALUES (:employee_id,:work_date,:check_in,:check_out,:break_minutes,:status,:source,:recorded_by,:synced_offline,:client_timestamp,:offline_review_status,:latitude,:longitude,:geo_status,:note)');
        $statement->execute(['employee_id' => $employeeId, 'work_date' => $date, 'check_in' => $checkIn, 'check_out' => $checkOut, 'break_minutes' => $breakMinutes, 'status' => $status ?: 'absent', 'source' => $source, 'recorded_by' => $userId, 'synced_offline' => $syncedOffline ? 1 : 0, 'client_timestamp' => $clientTimestamp, 'offline_review_status' => $syncedOffline ? 'pending' : 'reviewed', 'latitude' => $latitude, 'longitude' => $longitude, 'geo_status' => $geoStatus, 'note' => $note]);
    }

    private function eventTime(?string $clientTimestamp, bool $syncedOffline): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable('now', $this->timezone);
        if (!$syncedOffline) return $now;
        if (!$clientTimestamp) throw new \InvalidArgumentException('Horodatage hors ligne manquant.');
        try { $event = new \DateTimeImmutable($clientTimestamp); } catch (\Exception) { throw new \InvalidArgumentException('Horodatage hors ligne invalide.'); }
        $event = $event->setTimezone($this->timezone);
        $drift = $event->getTimestamp() - $now->getTimestamp();
        if ($drift > 300 || $drift < -86400) throw new \InvalidArgumentException('Le pointage hors ligne doit dater des dernières 24 heures et ne peut pas être futur.');
        return $event;
    }

    private function dayContext(array $employee, string $date): array
    {
        $holiday = $this->pdo->prepare('SELECT h.id, h.name FROM holidays h WHERE h.holiday_date=:date AND h.status="active" AND (h.office_id IS NULL OR h.office_id=:office_id) ORDER BY h.office_id DESC LIMIT 1');
        $holiday->execute(['date' => $date, 'office_id' => $employee['office_id']]);
        if ($item = $holiday->fetch()) return ['status' => 'holiday', 'label' => 'jour férié : ' . $item['name'], 'schedule' => null, 'employee' => $employee];
        $schedule = $this->schedule($employee, $date);
        if (!$schedule) return ['status' => 'rest', 'label' => 'jour de repos', 'schedule' => null, 'employee' => $employee];
        return ['status' => 'working', 'label' => 'jour travaillé', 'schedule' => $schedule, 'employee' => $employee];
    }

    private function schedule(array $employee, string $date): ?array
    {
        $day = (int) (new \DateTimeImmutable($date, $this->timezone))->format('N');
        $statement = $this->pdo->prepare('SELECT s.*, JSON_CONTAINS(s.work_days, :day, "$" ) AS is_working_day FROM work_schedules s WHERE s.status="active" AND (s.office_id IS NULL OR s.office_id=:office_id) AND (s.personnel_type_id IS NULL OR s.personnel_type_id=:personnel_type_id) ORDER BY (s.office_id IS NOT NULL) DESC, (s.personnel_type_id IS NOT NULL) DESC, s.id DESC LIMIT 1');
        $statement->execute(['day' => (string) $day, 'office_id' => $employee['office_id'], 'personnel_type_id' => $employee['personnel_type_id']]);
        $schedule = $statement->fetch();
        return $schedule && (int) $schedule['is_working_day'] === 1 ? $schedule : null;
    }

    private function employee(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT e.*, o.name AS office_name, o.latitude AS office_latitude, o.longitude AS office_longitude, o.geofence_radius, o.gps_mode, pt.name AS type_name FROM employees e LEFT JOIN offices o ON o.id=e.office_id INNER JOIN personnel_types pt ON pt.id=e.personnel_type_id WHERE e.id=:id');
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    private function find(int $employeeId, string $date): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM attendances WHERE employee_id=:employee_id AND work_date=:work_date');
        $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
        return $statement->fetch() ?: null;
    }

    private function findForUpdate(int $employeeId, string $date): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM attendances WHERE employee_id=:employee_id AND work_date=:work_date FOR UPDATE');
        $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
        return $statement->fetch() ?: null;
    }

    private function attendanceDate(int $attendanceId): string
    {
        $statement = $this->pdo->prepare('SELECT work_date FROM attendances WHERE id=:id');
        $statement->execute(['id' => $attendanceId]);
        return (string) ($statement->fetchColumn() ?: '');
    }

    private function geoStatus(array $employee, ?float $latitude, ?float $longitude): string
    {
        $mode = $employee['gps_mode'] ?? 'disabled';
        if ($mode === 'disabled') return 'not_checked';
        if ($latitude === null || $longitude === null) {
            if ($mode === 'required') throw new \InvalidArgumentException('La position GPS est obligatoire pour ce bureau.');
            return 'unavailable';
        }
        if ($employee['office_latitude'] === null || $employee['office_longitude'] === null) {
            if ($mode === 'required') throw new \InvalidArgumentException('Le bureau ne possède pas encore de coordonnées GPS.');
            return 'unavailable';
        }
        $distance = $this->distance((float) $employee['office_latitude'], (float) $employee['office_longitude'], $latitude, $longitude);
        if ($distance > (float) ($employee['geofence_radius'] ?? 100)) throw new \InvalidArgumentException('Vous êtes hors de la zone autorisée pour ce bureau.');
        return 'within_zone';
    }

    private function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earth = 6371000.0; $dLat = deg2rad($lat2 - $lat1); $dLon = deg2rad($lon2 - $lon1); $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function validDate(string $date): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) throw new \InvalidArgumentException('Date de présence invalide.');
    }

    private function combineDateTime(string $date, ?string $time): ?\DateTimeImmutable
    {
        if (!$time) return null;
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) throw new \InvalidArgumentException('Heure de pointage invalide.');
        return new \DateTimeImmutable($date . ' ' . (strlen($time) === 5 ? $time . ':00' : $time), $this->timezone);
    }
}
