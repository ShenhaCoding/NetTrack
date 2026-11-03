-- Keeps who did each change in Recent Activity after their account is deleted (November 2026).
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE activity_logs ADD COLUMN IF NOT EXISTS user_name VARCHAR(50) NULL AFTER user_id;

-- Fill it in for the changes made so far
UPDATE activity_logs a
JOIN users u ON u.id = a.user_id
SET a.user_name = u.username
WHERE a.user_name IS NULL;
