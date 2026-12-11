<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/activity_log.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'response_team' || empty($_SESSION['user']['id'])) {
    http_response_code(403);
    exit('Access denied.');
}

$userId = (int) $_SESSION['user']['id'];
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    } else {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'Please complete all password fields.';
        } elseif ($pwErrors = password_policy_errors($newPassword, ['email' => $_SESSION['user']['email'] ?? '', 'name' => $_SESSION['user']['full_name'] ?? ''], 12)) {
            $errors[] = $pwErrors[0];
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'The new password and confirmation do not match.';
        } elseif ($currentPassword === $newPassword) {
            $errors[] = 'Your new password must be different from your current password.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ? AND role = 'response_team' LIMIT 1");
                $stmt->execute([$userId]);
                $account = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$account || !password_verify($currentPassword, $account['password'])) {
                    $errors[] = 'Your current password is incorrect.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $update = $pdo->prepare("UPDATE users SET password = ?, must_change_password = 0 WHERE id = ? AND role = 'response_team'");
                    $update->execute([$newHash, $userId]);

                    $_SESSION['user']['must_change_password'] = 0;

                    logActivity(
                        $pdo,
                        $userId,
                        'Response Team Password Changed',
                        'Response team account changed its password successfully.',
                        'User',
                        $userId
                    );

                    header('Location: dashboard.php?password_changed=1');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Response team password change error: ' . $e->getMessage());
                $errors[] = 'We could not update your password right now. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Change Password | Response Team Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body{background:#f4f7f4;color:#26352c;font-family:Arial,sans-serif;min-height:100vh;display:flex;align-items:center}
        .password-card{width:100%;max-width:480px;margin:32px auto;background:#fff;border:1px solid #e1e9e2;border-radius:16px;padding:30px;box-shadow:0 10px 30px rgba(25,60,35,.07)}
        .brand{color:#245c35;font-weight:700;letter-spacing:.04em;font-size:12px}
        .btn-success{background:#28663b;border-color:#28663b}
        .hint{font-size:13px;color:#738078}
    </style>
</head>
<body>
<main class="container">
    <section class="password-card">
        <div class="brand mb-2">MUNICIPALITY OF LEMERY · RESPONSE PORTAL</div>
        <h1 class="h3 mb-2">Change your password</h1>
        <p class="text-secondary mb-4">For account security, create a new password before continuing to your team's incident assignments.</p>

        <?php foreach ($errors as $error): ?>
            <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endforeach; ?>

        <form method="POST" autocomplete="off" data-fv-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="current_password" class="form-label fw-semibold">Current password</label>
                <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password" data-fv="required">
            </div>
            <div class="mb-3">
                <label for="new_password" class="form-label fw-semibold">New password</label>
                <input type="password" class="form-control" id="new_password" name="new_password" minlength="12" required autocomplete="new-password" data-fv="required password" data-fv-min="12">
                <div class="hint mt-1">Use at least 12 characters with an uppercase letter, a lowercase letter, and a number.</div>
            </div>
            <div class="mb-4">
                <label for="confirm_password" class="form-label fw-semibold">Confirm new password</label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="12" required autocomplete="new-password" data-fv="required match:#new_password">
            </div>

            <button type="submit" class="btn btn-success w-100">Save New Password</button>
        </form>
        <div class="text-center mt-3">
            <a href="../logout.php" class="link-secondary small">Log out</a>
        </div>
    </section>
</main>
<script src="/assets/js/form-validate.js"></script>
</body>
</html>
