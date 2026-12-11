<?php
// The link carries a secret token: keep it out of caches and out of Referer headers.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/activity_log.php';
require_once __DIR__ . '/includes/password_reset_functions.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pageTitle = "Reset Password";

// The token arrives in the link (GET) and is carried through the form (POST).
$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$account = password_reset_find($pdo, $token);

$error = "";

if ($account && $_SERVER["REQUEST_METHOD"] === "POST") {
    $password = $_POST["password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (!verify_csrf()) {
        $error = "Your session has expired. Please refresh the page and try again.";
    } elseif ($pwErrors = password_policy_errors($password)) {
        $error = $pwErrors[0];
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match. Please try again.";
    } else {
        try {
            if (password_reset_complete($pdo, $token, $password)) {
                header('Location: login.php?reset=1');
                exit;
            }
            $account = null; // The link was used or expired in the meantime.
        } catch (Throwable $e) {
            error_log('Password reset failed: ' . $e->getMessage());
            $error = "We couldn't reset your password right now. Please try again.";
        }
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

        <?php if (!$account): ?>

            <h1>Link not valid</h1>
            <div class="auth-simple-alert error" role="alert">
                This password reset link is invalid, has expired, or has already been used.
            </div>
            <div class="auth-simple-links">
                <a href="forgot_password.php">Request a new link</a>
                &nbsp;&middot;&nbsp;
                <a href="login.php">Back to sign in</a>
            </div>

        <?php else: ?>

            <h1>Choose a new password</h1>
            <p class="lead">Resetting the password for <strong><?= e($account['email']) ?></strong>.</p>

            <?php if ($error): ?>
                <div class="auth-simple-alert error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="reset_password.php" id="resetForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">

                <div class="field">
                    <label for="password">New Password</label>
                    <input type="password" id="password" name="password" minlength="<?= (int)PASSWORD_MIN_LENGTH ?>"
                           autocomplete="new-password" placeholder="At least <?= (int)PASSWORD_MIN_LENGTH ?> characters" required autofocus>
                    <span class="hint"><?= e(PASSWORD_RULES_TEXT) ?></span>
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="<?= (int)PASSWORD_MIN_LENGTH ?>"
                           autocomplete="new-password" placeholder="Re-enter your password" required>
                    <span class="hint" id="matchHint"></span>
                </div>

                <button type="submit" class="auth-simple-btn" id="resetButton">Reset Password</button>
            </form>

            <script>
            (function () {
                var form = document.getElementById('resetForm');
                var pw = document.getElementById('password');
                var confirmPw = document.getElementById('confirm_password');
                var hint = document.getElementById('matchHint');

                function check() {
                    if (confirmPw.value === '') { hint.textContent = ''; return; }
                    hint.textContent = pw.value === confirmPw.value ? 'Passwords match.' : 'Passwords do not match.';
                    hint.style.color = pw.value === confirmPw.value ? '#287a46' : '#c34242';
                }
                pw.addEventListener('input', check);
                confirmPw.addEventListener('input', check);

                form.addEventListener('submit', function (event) {
                    if (pw.value.length < <?= (int)PASSWORD_MIN_LENGTH ?> || pw.value !== confirmPw.value) {
                        event.preventDefault();
                        check();
                        return;
                    }
                    document.getElementById('resetButton').disabled = true;
                });
            })();
            </script>

        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
