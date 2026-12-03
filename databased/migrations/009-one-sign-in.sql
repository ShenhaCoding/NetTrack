-- One sign-in per account: users.session_token is the account's newest sign-in, and only a
-- browser with that token stays signed in (backend/src/auth.php). Signing in somewhere else
-- replaces it, which signs the older browser out. NULL = signed in nowhere.
-- Safe to run more than once. backend/scripts/migrate.php runs it for you.

ALTER TABLE users ADD COLUMN IF NOT EXISTS session_token CHAR(64) NULL AFTER password_hash;
