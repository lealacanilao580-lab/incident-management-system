<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/activity_log.php';
require_once __DIR__ . '/includes/password_reset_functions.php';

// Signed-in users have no reason to be here.
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pageTitle = "Forgot Password";

$error = "";
$submitted = false;
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = strtolower(trim($_POST["email"] ?? ""));

    if (!verify_csrf()) {
        $error = "Your session has expired. Please refresh the page and try again.";
    } elseif ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        try {
            password_reset_request($pdo, $email);
        } catch (Throwable $e) {
            error_log('Password reset request failed: ' . $e->getMessage());
        }

        // Same answer whether or not the email is registered.
        $submitted = true;
    }
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/auth_page_style.php';
?>

<div class="auth-simple-wrap">
    <div class="auth-simple-card">

        <div class="auth-simple-brand">
            <img src="assets/images/lemery-seal.png" alt="Municipality of Lemery Seal">
            <strong>LEMERY</strong>
        </div>

        <h1>Forgot your password?</h1>

        <?php if ($submitted): ?>

            <div class="auth-simple-alert success" role="status">
                If a resident account exists for that email, we have sent a password reset link.
                The link works once and expires in <?= (int)password_reset_minutes() ?> minutes.
                It is sent by email, and also to your Telegram if you have connected it.
            </div>

            <div class="auth-simple-links">
                <a href="login.php">&larr; Back to sign in</a>
            </div>

        <?php else: ?>

            <p class="lead">Enter the email address of your resident account and we will send you a link to choose a new password.</p>

            <?php if ($error): ?>
                <div class="auth-simple-alert error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="field">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>"
                           placeholder="Enter your email address" maxlength="254"
                           autocomplete="username" required autofocus>
                </div>

                <button type="submit" class="auth-simple-btn">Send Reset Link</button>
            </form>

            <div class="auth-simple-links">
                <a href="login.php">&larr; Back to sign in</a>
            </div>

        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
