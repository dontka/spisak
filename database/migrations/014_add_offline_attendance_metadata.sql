ALTER TABLE attendances
    ADD COLUMN client_timestamp DATETIME NULL AFTER synced_offline,
    ADD COLUMN offline_review_status ENUM('pending','reviewed','rejected') NOT NULL DEFAULT 'pending' AFTER client_timestamp,
    ADD INDEX idx_attendances_offline_review (synced_offline, offline_review_status, work_date);
