-- Adds the status history (status_changes) to a database made before November 2026.
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

CREATE TABLE IF NOT EXISTS status_changes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id  INT UNSIGNED NOT NULL,
    status     ENUM('online', 'offline', 'maintenance') NOT NULL,
    changed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_changes_device (device_id, changed_at),
    CONSTRAINT fk_status_change_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The history starts now: every device that has none yet gets its current status
INSERT INTO status_changes (device_id, status, changed_at)
SELECT d.id, d.status, NOW()
FROM devices d
WHERE NOT EXISTS (SELECT 1 FROM status_changes s WHERE s.device_id = d.id);
