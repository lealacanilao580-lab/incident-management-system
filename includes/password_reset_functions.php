<?php
/**
 * Forgot password for resident accounts.
 *
 * A single-use link is created and sent through whatever channels the resident has:
 *   - Telegram (if the account is linked)
 *   - Email (PHP mail(), needs a working mail setup on the server)
 * Only a SHA-256 hash of the token is stored. Links expire after
 * "password_reset_minutes" (config/settings.php, default 30).
 */

require_once __DIR__ . '/telegram_functions.php';

function password_reset_minutes(): int
{
    $file = __DIR__ . '/../config/settings.php';
    $loaded = is_file($file) ? require $file : [];
    return max(5, (int)(is_array($loaded) ? ($loaded['password_reset_minutes'] ?? 30) : 30));
}

/**
 * Base address used in reset links. Uses site_url from config/telegram.php when set
 * (recommended for a live server), otherwise the address of the current request.
 */
function password_reset_base_url(): string
{
    $configured = telegram_config()['site_url'];
    if ($configured !== '') {
        return $configured;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/**
 * Create a reset link for the account with this email and send it.
 * Always returns normally, whether or not the email exists, so the page
 * cannot be used to find out which emails are registered.
 */
function password_reset_request(PDO $pdo, string $email): void
{
    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, telegram_chat_id
         FROM users
         WHERE email = ? AND role = 'resident' AND is_active = 1
         LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        return;
    }

    // At most 3 requests per account per hour.
    $recent = $pdo->prepare(
        "SELECT COUNT(*) FROM password_resets
         WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
    );
    $recent->execute([(int)$user['id']]);
    if ((int)$recent->fetchColumn() >= 3) {
        return;
    }

    $minutes = password_reset_minutes();
    $token = bin2hex(random_bytes(32));

    // Older unused links stop working.
    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
        ->execute([(int)$user['id']]);

    $pdo->prepare(
        "INSERT INTO password_resets (user_id, token_hash, expires_at, requested_ip)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL {$minutes} MINUTE), ?)"
    )->execute([(int)$user['id'], hash('sha256', $token), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);

    $link = password_reset_base_url() . '/reset_password.php?token=' . $token;
    $delivered = false;

    // Telegram
    if (!empty($user['telegram_chat_id']) && telegram_is_configured()) {
        $result = telegram_send(
            (string)$user['telegram_chat_id'],
            "🔑 <b>Password reset</b>\n"
            . "Use this link to choose a new password. It works once and expires in {$minutes} minutes.\n\n"
            . '<a href="' . telegram_h($link) . '">Reset my password</a>'
            . "\n\nIf you did not ask for this, you can ignore this message."
        );
        $delivered = $delivered || !empty($result['ok']);
    }

    // Email
    if (function_exists('mail')) {
        $host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        $body = "Hello " . $user['full_name'] . ",\r\n\r\n"
            . "We received a request to reset your password for the Lemery Incident Monitoring System.\r\n"
            . "Open this link to choose a new password (it works once and expires in {$minutes} minutes):\r\n\r\n"
            . $link . "\r\n\r\n"
            . "If you did not ask for this, you can ignore this email.\r\n";
        $sent = @mail(
            $user['email'],
            'Reset your password - Lemery Incident Monitoring System',
            $body,
            "From: Lemery Incident Monitoring <no-reply@{$host}>\r\nContent-Type: text/plain; charset=UTF-8"
        );
        $delivered = $delivered || $sent;
    }

    // Local development only: no mail server or Telegram, so write the link to the PHP error log.
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!$delivered && in_array($remote, ['127.0.0.1', '::1'], true)) {
        error_log("Password reset link for {$user['email']} (local testing): {$link}");
    }

    logActivity(
        $pdo,
        (int)$user['id'],
        'Password Reset Requested',
        'A password reset link was requested for this account.',
        'User',
        (int)$user['id']
    );
}

/**
 * Look up a valid (unused, unexpired) token. Returns the account or null.
 */
function password_reset_find(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT pr.id AS reset_id, u.id AS user_id, u.full_name, u.email
         FROM password_resets pr
         INNER JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ?
           AND pr.used_at IS NULL
           AND pr.expires_at > NOW()
           AND u.role = 'resident'
           AND u.is_active = 1
         LIMIT 1"
    );
    $stmt->execute([hash('sha256', $token)]);

    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Set the new password and use up the token. Returns false if the link is no longer valid.
 */
function password_reset_complete(PDO $pdo, string $token, string $newPassword): bool
{
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            "SELECT pr.id AS reset_id, pr.user_id
             FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = ?
               AND pr.used_at IS NULL
               AND pr.expires_at > NOW()
               AND u.role = 'resident'
               AND u.is_active = 1
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $pdo->rollBack();
            return false;
        }

        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$row['user_id']]);

        // Use up this link and any other open ones for the account.
        $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
            ->execute([(int)$row['user_id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    logActivity(
        $pdo,
        (int)$row['user_id'],
        'Password Reset Completed',
        'The account password was reset using a reset link.',
        'User',
        (int)$row['user_id']
    );

    return true;
}
