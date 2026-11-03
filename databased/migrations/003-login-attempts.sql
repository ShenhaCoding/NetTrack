-- Adds the wrong-password log used to lock the login (November 2026).
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login        VARCHAR(120) NOT NULL,
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts (login, attempted_at)
) ENGINE=InnoDB;
