-- ============================================================
--  NetTrack database
--
--  Docker creates the database from this file the first time it starts:
--  no devices yet, and the admin account (password in README.md).
--
--  WARNING: running it again deletes all NetTrack data.
-- ============================================================

CREATE DATABASE IF NOT EXISTS nettrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nettrack;

DROP TABLE IF EXISTS paused_networks;
DROP TABLE IF EXISTS monitor_state;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS status_changes;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS status_snapshots;
DROP TABLE IF EXISTS devices;
DROP TABLE IF EXISTS users;

-- People who can sign in
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    email         VARCHAR(120) NOT NULL UNIQUE,
    role          VARCHAR(40)  NOT NULL DEFAULT 'Administrator',
    password_hash VARCHAR(255) NOT NULL,
    session_token CHAR(64)     NULL,                           -- the newest sign-in; only it works (NULL = none)
    alerts_seen_id INT UNSIGNED NOT NULL DEFAULT 0,            -- newest alert this user has seen (activity_logs id)
    email_alerts  TINYINT(1)   NOT NULL DEFAULT 0,             -- 1 = email me alerts (Settings -> Accounts)
    alerts_emailed_id INT UNSIGNED NOT NULL DEFAULT 0,          -- newest alert already emailed to this user
    alerts_emailed_at DATETIME NULL,                            -- when the last alert email went out
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Every network device NetTrack tracks
CREATE TABLE devices (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    type            VARCHAR(30)  NOT NULL,              -- Router, Switch, Access Point, Server, PC, Laptop, Phone, Printer, Other
    ip_address      VARCHAR(45)  NOT NULL UNIQUE,
    mac_address     VARCHAR(17)  NULL,
    location        VARCHAR(100) NOT NULL,
    manufacturer    VARCHAR(80)  NULL,
    notes           TEXT         NULL,
    status          ENUM('online', 'offline', 'maintenance') NOT NULL DEFAULT 'offline',
    auto_check      TINYINT(1)   NOT NULL DEFAULT 1,    -- 1 = NetTrack pings it and sets the status
    last_checked_at DATETIME     NULL,                  -- last automatic ping
    response_ms     DECIMAL(7,1) NULL,                  -- how fast it answered then (null = no answer)
    edit_version    INT UNSIGNED NOT NULL DEFAULT 0,    -- +1 at every save ("Someone else changed this device")
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_devices_status (status),
    INDEX idx_devices_type (type)
) ENGINE=InnoDB;

-- Recent Activity on the dashboard
CREATE TABLE activity_logs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,                       -- NULL = done by NetTrack itself
    user_name  VARCHAR(50)  NULL,                       -- who did it (kept after the account is deleted)
    device_id  INT UNSIGNED NULL,
    action     VARCHAR(20)  NOT NULL,                   -- added, updated, deleted, online, offline, maintenance
                                                        -- (online/offline with no user = an alert)
    message    VARCHAR(255) NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_created (created_at),
    CONSTRAINT fk_activity_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE SET NULL,
    CONSTRAINT fk_activity_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Every status change of every device, for the View popup (time, uptime %, latest changes).
-- Each row is the status the device changed TO.
-- (Older databases get this table from migration 001.)
CREATE TABLE status_changes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id  INT UNSIGNED NOT NULL,
    status     ENUM('online', 'offline', 'maintenance') NOT NULL,
    changed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_changes_device (device_id, changed_at),
    CONSTRAINT fk_status_change_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Wrong passwords, to lock the login after too many (backend/src/auth.php)
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login        VARCHAR(120) NOT NULL,   -- the account's username, or the typed text if no account matches
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts (login, attempted_at)
) ENGINE=InnoDB;

-- Device counts per day, for the "Device status over time" chart
CREATE TABLE status_snapshots (
    snapshot_date DATE PRIMARY KEY,
    total         INT UNSIGNED NOT NULL,
    online        INT UNSIGNED NOT NULL,
    offline       INT UNSIGNED NOT NULL,
    maintenance   INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- What the monitor saves about itself, for the "Checks paused" notice (backend/src/monitor.php)
CREATE TABLE monitor_state (
    id            TINYINT UNSIGNED PRIMARY KEY,  -- always 1: there is one row
    last_round_at DATETIME NULL                  -- the monitor's last round (one every minute)
) ENGINE=InnoDB;

INSERT INTO monitor_state (id) VALUES (1);

-- Networks whose router doesn't answer: their checks are paused ("Checks paused for 192.168.1.x")
CREATE TABLE paused_networks (
    network      VARCHAR(15) PRIMARY KEY,  -- the first three numbers, e.g. 192.168.1
    address      VARCHAR(45) NOT NULL,     -- the router that didn't answer, e.g. 192.168.1.1
    paused_since DATETIME    NOT NULL
) ENGINE=InnoDB;

-- Default administrator (password in README.md; change it in Settings -> Accounts).
INSERT INTO users (username, email, role, password_hash) VALUES
    ('admin', 'admin@nettrack.local', 'Administrator', '$2y$10$sBH5/atFkfVdoQovZTo2G.PKbiG9gc7y5QceO7Yfx7eVN9M5S8DR6');
