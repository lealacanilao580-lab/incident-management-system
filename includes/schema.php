<?php
/**
 * Small, safe schema upgrades for the v2 features:
 *   - users.is_active                (disable / enable resident accounts)
 *   - incidents.resident_message     (rejection / resolution message shown to the resident)
 *   - incidents.overdue_alerted_at   (when the overdue Telegram nudge was last sent)
 *   - password_resets                (forgot-password tokens)
 *
 * Everything is checked against information_schema and only added when missing,
 * so it is safe to run any number of times. The same changes are also available
 * as plain SQL in database/migration_v2.sql if you prefer to run them by hand.
 */

function schema_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function schema_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function ensure_schema_v2(PDO $pdo): void
{
    // Once everything is in place a marker file stops the check from running again.
    $marker = __DIR__ . '/../config/.schema_v2_done';
    if (is_file($marker)) {
        return;
    }

    try {
        if (!schema_column_exists($pdo, 'users', 'is_active')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
        }

        if (!schema_column_exists($pdo, 'incidents', 'resident_message')) {
            $pdo->exec("ALTER TABLE incidents ADD COLUMN resident_message VARCHAR(500) NULL");
        }

        if (!schema_column_exists($pdo, 'incidents', 'overdue_alerted_at')) {
            $pdo->exec("ALTER TABLE incidents ADD COLUMN overdue_alerted_at DATETIME NULL");
        }

        if (!schema_table_exists($pdo, 'password_resets')) {
            $pdo->exec(
                "CREATE TABLE password_resets (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    token_hash CHAR(64) NOT NULL,
                    expires_at DATETIME NOT NULL,
                    used_at DATETIME NULL,
                    requested_ip VARCHAR(45) NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_password_resets_token (token_hash),
                    KEY idx_password_resets_user (user_id, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }

        @file_put_contents($marker, date('c'));
    } catch (Throwable $e) {
        // Never take the site down because of an upgrade problem.
        error_log('Schema upgrade failed: ' . $e->getMessage());
    }
}
