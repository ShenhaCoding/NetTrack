-- "Someone else changed this device": devices.edit_version goes up by one every time someone saves
-- the device. The Edit form sends the number it opened with; if the device was saved since then,
-- NetTrack says who changed it instead of overwriting their change (backend/api/devices.php).
-- (updated_at can't be used for this: the automatic checks change it every minute.)
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE devices ADD COLUMN IF NOT EXISTS edit_version INT UNSIGNED NOT NULL DEFAULT 0 AFTER response_ms;
