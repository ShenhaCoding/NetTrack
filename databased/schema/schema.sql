-- ============================================================
--  NetTrack database
--
--  Import this file first, then sample-data.sql (optional).
--  phpMyAdmin: Import tab -> choose this file -> Go
--
--  WARNING: importing this again deletes all NetTrack data.
-- ============================================================

CREATE DATABASE IF NOT EXISTS nettrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nettrack;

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
    alerts_seen_id INT UNSIGNED NOT NULL DEFAULT 0,             -- newest alert (activity_logs id) this user has seen
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Every network device NetTrack keeps track of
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
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_devices_status (status),
    INDEX idx_devices_type (type)
) ENGINE=InnoDB;

-- "Recent Activity" on the dashboard
CREATE TABLE activity_logs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,                       -- NULL = done automatically by NetTrack
    user_name  VARCHAR(50)  NULL,                       -- who did it, kept when that account is deleted
    device_id  INT UNSIGNED NULL,
    action     VARCHAR(20)  NOT NULL,                   -- added, updated, deleted, online, offline, maintenance
                                                        -- (online/offline with no user = an alert, see backend/src/activity.php)
    message    VARCHAR(255) NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_created (created_at),
    CONSTRAINT fk_activity_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE SET NULL,
    CONSTRAINT fk_activity_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Every status change of every device: "Online for 3 hrs", the uptime % and the
-- latest changes in the View popup. Each row is the status the device changed TO.
-- (An existing database gets this table from databased/migrations/001-status-history.sql.)
CREATE TABLE status_changes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id  INT UNSIGNED NOT NULL,
    status     ENUM('online', 'offline', 'maintenance') NOT NULL,
    changed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_changes_device (device_id, changed_at),
    CONSTRAINT fk_status_change_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Wrong passwords on the login page, so the login can be locked after too many
-- (see "Login protection" in backend/src/auth.php)
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login        VARCHAR(120) NOT NULL,   -- the account's username, or what was typed when no account matches
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts (login, attempted_at)
) ENGINE=InnoDB;

-- Device counts for each day, used by the "Device status over time" chart
CREATE TABLE status_snapshots (
    snapshot_date DATE PRIMARY KEY,
    total         INT UNSIGNED NOT NULL,
    online        INT UNSIGNED NOT NULL,
    offline       INT UNSIGNED NOT NULL,
    maintenance   INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- Default administrator. The password is in README.md; change it in Settings -> Accounts.
INSERT INTO users (username, email, role, password_hash) VALUES
    ('admin', 'admin@nettrack.local', 'Administrator', '$2y$10$sBH5/atFkfVdoQovZTo2G.PKbiG9gc7y5QceO7Yfx7eVN9M5S8DR6');
