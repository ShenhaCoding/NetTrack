-- Remembers the newest alert each user has seen (for the bell).
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE users ADD COLUMN IF NOT EXISTS alerts_seen_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER password_hash;

-- Old alerts count as seen, so nobody starts with a pile of them
UPDATE users
SET alerts_seen_id = (SELECT COALESCE(MAX(id), 0) FROM activity_logs)
WHERE alerts_seen_id = 0;
