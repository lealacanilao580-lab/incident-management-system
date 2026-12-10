-- Migration for: account disable/enable, resident messages, overdue reminder, forgot password.
-- The site also applies these automatically (includes/schema.php), so running this is optional.
-- Run each statement only if the column/table does not exist yet.

ALTER TABLE users     ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE incidents ADD COLUMN resident_message VARCHAR(500) NULL;
ALTER TABLE incidents ADD COLUMN overdue_alerted_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    requested_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
