-- "Checks paused": what the monitor saves about itself, so every page can say when NetTrack
-- can't check devices (it can't reach your network, or the automatic checks stopped).
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

CREATE TABLE IF NOT EXISTS monitor_state (
    id            TINYINT UNSIGNED PRIMARY KEY,
    last_round_at DATETIME NULL,
    paused_since  DATETIME NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO monitor_state (id) VALUES (1);
