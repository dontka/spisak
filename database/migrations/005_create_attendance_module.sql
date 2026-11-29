CREATE TABLE IF NOT EXISTS attendances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    check_in DATETIME NULL,
    check_out DATETIME NULL,
    break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    worked_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    late_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    early_leave_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('present','late','absent','leave','mission','holiday','rest') NOT NULL DEFAULT 'absent',
    source ENUM('manual','mobile','qr_employee','qr_site','cron') NOT NULL DEFAULT 'manual',
    recorded_by INT UNSIGNED NULL,
    synced_offline TINYINT(1) NOT NULL DEFAULT 0,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    geo_status ENUM('not_checked','within_zone','outside_zone','unavailable') NOT NULL DEFAULT 'not_checked',
    note VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_employee_date (employee_id, work_date),
    INDEX idx_attendances_date (work_date),
    INDEX idx_attendances_status (status, work_date),
    CONSTRAINT fk_attendances_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_attendances_recorded_by FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_corrections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id BIGINT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    requested_check_in DATETIME NULL,
    requested_check_out DATETIME NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    reviewer_note VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_corrections_status (status, created_at),
    CONSTRAINT fk_corrections_attendance FOREIGN KEY (attendance_id) REFERENCES attendances(id) ON DELETE CASCADE,
    CONSTRAINT fk_corrections_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_corrections_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_corrections_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qr_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    scope ENUM('site') NOT NULL DEFAULT 'site',
    office_id INT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_qr_tokens_expiry (expires_at),
    CONSTRAINT fk_qr_tokens_office FOREIGN KEY (office_id) REFERENCES offices(id) ON DELETE SET NULL,
    CONSTRAINT fk_qr_tokens_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE offices ADD COLUMN gps_mode ENUM('disabled','optional','required') NOT NULL DEFAULT 'disabled';

INSERT IGNORE INTO permissions (name, description) VALUES
('attendance.view', 'Consulter les présences et historiques'),
('attendance.create', 'Enregistrer les pointages'),
('attendance.correct', 'Corriger et valider les pointages');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('super-admin','rh','coordinateur','superviseur-terrain')
  AND p.name IN ('attendance.view','attendance.create','attendance.correct');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'employe' AND p.name IN ('attendance.view','attendance.create');
