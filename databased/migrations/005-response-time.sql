-- Saves how fast each device answered its last ping (response time in ms).
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE devices ADD COLUMN IF NOT EXISTS response_ms DECIMAL(7,1) NULL AFTER last_checked_at;
