-- Email alerts: each person's on/off switch, and which alerts they were already emailed.
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE users ADD COLUMN IF NOT EXISTS email_alerts TINYINT(1) NOT NULL DEFAULT 0 AFTER alerts_seen_id;
ALTER TABLE users ADD COLUMN IF NOT EXISTS alerts_emailed_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER email_alerts;
ALTER TABLE users ADD COLUMN IF NOT EXISTS alerts_emailed_at DATETIME NULL AFTER alerts_emailed_id;
