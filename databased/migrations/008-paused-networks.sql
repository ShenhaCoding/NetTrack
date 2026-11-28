-- "Checks paused" per network: one row for each network whose router doesn't answer
-- (backend/src/monitor.php). Before this, one pause for everything was kept in
-- monitor_state.paused_since, which isn't used any more.
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

CREATE TABLE IF NOT EXISTS paused_networks (
    network      VARCHAR(15) PRIMARY KEY,
    address      VARCHAR(45) NOT NULL,
    paused_since DATETIME    NOT NULL
) ENGINE=InnoDB;

ALTER TABLE monitor_state DROP COLUMN IF EXISTS paused_since;
