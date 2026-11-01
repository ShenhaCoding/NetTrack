-- Remembers the newest alert each user has seen, for the bell in the page header.
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE users ADD COLUMN IF NOT EXISTS alerts_seen_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER password_hash;

-- Alerts from before this update count as seen, so nobody starts with a pile of old ones
UPDATE users
SET alerts_seen_id = (SELECT COALESCE(MAX(id), 0) FROM activity_logs)
WHERE alerts_seen_id = 0;
