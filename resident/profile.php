<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/telegram_functions.php';
require_once __DIR__ . '/../includes/resident_ui.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'resident') {
    header("Location: ../index.php");
    exit;
}

$pageTitle = "My Profile";
$userId = (int)$_SESSION['user']['id'];

$errors = [];
$success = "";

// Get resident information.
$stmt = $pdo->prepare("
    SELECT id, full_name, email, phone, role
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

// Process profile and password updates.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $errors[] = "Session expired. Please refresh the page and try again.";
    } else {

        $action = $_POST['action'] ?? '';

        // UPDATE PROFILE
        if ($action === 'update_profile') {

            $fullName = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');

            if ($nameError = validate_person_name($fullName)) {
                $errors[] = $nameError;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Please enter a valid email address.";
            }

            if (strlen($email) > 150) {
                $errors[] = "Email address is too long.";
            }

            $cleanPhone = normalize_ph_phone($phone);
            if ($cleanPhone === null) {
                $errors[] = "Enter a valid Philippine mobile number (09XXXXXXXXX or +639XXXXXXXXX).";
            } else {
                $phone = $cleanPhone;
            }

            // Check duplicate email.
            if (!$errors) {
                $check = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                      AND id <> ?
                    LIMIT 1
                ");

                $check->execute([$email, $userId]);

                if ($check->fetch()) {
                    $errors[] = "This email address is already being used by another account.";
                }
            }

            // Save profile.
            if (!$errors) {
                try {
                    $update = $pdo->prepare("
                        UPDATE users
                        SET full_name = ?,
                            email = ?,
                            phone = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $fullName,
                        $email,
                        $phone,
                        $userId
                    ]);

                    // Update session.
                    $_SESSION['user']['full_name'] = $fullName;
                    $_SESSION['user']['email'] = $email;
                    $_SESSION['user']['phone'] = $phone;

                    // Record activity after successful update.
                    logActivity(
                        $pdo,
                        $userId,
                        'Profile Updated',
                        'Resident updated their profile information.',
                        'User',
                        $userId
                    );

                    $success = "Your profile has been updated successfully.";

                    // Refresh displayed information.
                    $user['full_name'] = $fullName;
                    $user['email'] = $email;
                    $user['phone'] = $phone;

                } catch (PDOException $e) {
                    error_log("Profile update error: " . $e->getMessage());
                    $errors[] = "Unable to update your profile. Please try again.";
                }
            }

        // CHANGE PASSWORD
        } elseif ($action === 'change_password') {

            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if ($currentPassword === '') {
                $errors[] = "Please enter your current password.";
            }

            foreach (password_policy_errors($newPassword, [
                'email' => $_SESSION['user']['email'] ?? '',
                'name'  => $_SESSION['user']['full_name'] ?? ($_SESSION['user']['name'] ?? ''),
            ]) as $pwError) {
                $errors[] = $pwError;
            }

            if ($newPassword !== $confirmPassword) {
                $errors[] = "New password and confirmation password do not match.";
            }

            if ($currentPassword !== '' && !$errors) {

                $passwordStmt = $pdo->prepare("
                    SELECT password
                    FROM users
                    WHERE id = ?
                    LIMIT 1
                ");

                $passwordStmt->execute([$userId]);
                $passwordData = $passwordStmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$passwordData ||
                    !password_verify(
                        $currentPassword,
                        $passwordData['password']
                    )
                ) {
                    $errors[] = "Your current password is incorrect.";
                }
            }

            // Save new password.
            if (!$errors) {
                try {
                    $hashedPassword = password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );

                    $updatePassword = $pdo->prepare("
                        UPDATE users
                        SET password = ?
                        WHERE id = ?
                    ");

                    $updatePassword->execute([
                        $hashedPassword,
                        $userId
                    ]);

                    // Record activity after successful password change.
                    logActivity(
                        $pdo,
                        $userId,
                        'Password Changed',
                        'Resident successfully changed their account password.',
                        'User',
                        $userId
                    );

                    $success = "Your password has been changed successfully.";

                } catch (PDOException $e) {
                    error_log("Password update error: " . $e->getMessage());
                    $errors[] = "Unable to change your password. Please try again.";
                }
            }

        } else {
            $errors[] = "Invalid request.";
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="/assets/css/resident-portal.css">

<?php
// Small facts shown at the top of the page
$reportCount = 0;
try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM incidents WHERE user_id = ?");
    $countStmt->execute([$userId]);
    $reportCount = (int) $countStmt->fetchColumn();
} catch (Throwable $e) {
    $reportCount = 0;
}

$memberSince = '';
try {
    $sinceStmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%b %Y') FROM users WHERE id = ?");
    $sinceStmt->execute([$userId]);
    $memberSince = (string) $sinceStmt->fetchColumn();
} catch (Throwable $e) {
    $memberSince = '';
}

// Telegram connection state
$tgReady = telegram_is_configured();
$tgLinked = false;
$tgLinkedAt = null;
$tgSchemaOk = true;
try {
    $tgStatus = telegram_get_link_status($pdo, $userId);
    $tgLinked = $tgStatus['linked'];
    $tgLinkedAt = $tgStatus['linked_at'];
} catch (Throwable $tgError) {
    $tgSchemaOk = false;
}

$firstLetter = strtoupper(mb_substr(trim($user['full_name']), 0, 1, 'UTF-8'));
?>

<div class="rp">
    <div class="container">

        <header class="rp-head">
            <div class="rp-me">
                <span class="rp-avatar hp-keep-colors" aria-hidden="true"><?= e($firstLetter) ?></span>

                <div>
                    <h1><?= e($user['full_name']) ?></h1>
                    <p><?= e($user['email']) ?></p>
                </div>

                <div class="rp-me-stats">
                    <div>
                        <strong><?= $reportCount ?></strong>
                        <span>Report<?= $reportCount === 1 ? '' : 's' ?> submitted</span>
                    </div>
                    <?php if ($memberSince !== ''): ?>
                        <div>
                            <strong><?= e($memberSince) ?></strong>
                            <span>Member since</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <div class="rp-settings">

            <nav class="rp-snav" aria-label="Profile sections">
                <a href="#personal" class="is-active"><?= rp_icon('user', 18) ?> <span class="rp-long">Personal information</span><span class="rp-short">Personal</span></a>
                <a href="#telegram"><?= rp_icon('send', 18) ?> <span class="rp-long">Telegram alerts</span><span class="rp-short">Telegram</span></a>
                <a href="#security"><?= rp_icon('lock', 18) ?> Password</a>
            </nav>

            <div class="rp-sections">

                <?php if ($success): ?>
                    <div class="rp-alert rp-alert-success" role="status" id="formResult">
                        <?= rp_icon('check') ?>
                        <div><?= e($success) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="rp-alert rp-alert-error" role="alert" id="formResult">
                        <?= rp_icon('x') ?>
                        <div>
                            <strong>Please fix the following:</strong>
                            <?php foreach ($errors as $error): ?>
                                <div><?= e($error) ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- PERSONAL INFORMATION -->
                <section id="personal">
                    <div class="rp-panel rp-pad">
                        <h2>Personal information</h2>
                        <p class="rp-desc">This is the contact information on your account.</p>

                        <form method="POST" data-fv-form>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_profile">

                            <div class="rp-fields">
                                <div class="rp-field is-wide">
                                    <label for="full_name">Full name</label>
                                    <input type="text" name="full_name" id="full_name" class="rp-input"
                                           value="<?= e($user['full_name']) ?>" maxlength="120"
                                           autocomplete="name" required data-fv="required name">
                                </div>

                                <div class="rp-field">
                                    <label for="email">Email address</label>
                                    <input type="email" name="email" id="email" class="rp-input"
                                           value="<?= e($user['email']) ?>" maxlength="150"
                                           autocomplete="email" required data-fv="required email">
                                </div>

                                <div class="rp-field">
                                    <label for="phone">Mobile number <span class="rp-hint">(optional)</span></label>
                                    <input type="tel" name="phone" id="phone" class="rp-input"
                                           value="<?= e($user['phone'] ?? '') ?>" maxlength="30"
                                           autocomplete="tel" placeholder="09XXXXXXXXX" data-fv="phone">
                                </div>
                            </div>

                            <div class="rp-formfoot">
                                <button type="submit" class="rp-btn rp-btn-primary">Save changes</button>
                            </div>
                        </form>
                    </div>
                </section>

                <!-- TELEGRAM ALERTS -->
                <section id="telegram">
                    <div class="rp-panel rp-pad" id="telegramCard"
                         data-endpoint="/resident/telegram_link.php"
                         data-csrf="<?= e(csrf_token()) ?>">

                        <h2>Telegram alerts</h2>
                        <p class="rp-desc">
                            Get a message on Telegram when one of your reports is received, verified,
                            assigned, or resolved, even when you are not on this website.
                        </p>

                        <?php if (!$tgReady || !$tgSchemaOk): ?>

                            <div class="rp-tg-state">
                                <span class="rp-tg-badge hp-keep-colors"><?= rp_icon('send', 20) ?></span>
                                <div>
                                    <strong>Not available yet</strong>
                                    <span>Telegram alerts have not been set up. Please contact the administrator.</span>
                                </div>
                            </div>

                        <?php elseif ($tgLinked): ?>

                            <div class="rp-tg-state is-on">
                                <span class="rp-tg-badge hp-keep-colors"><?= rp_icon('check', 20) ?></span>
                                <div>
                                    <strong>Connected</strong>
                                    <span>
                                        <?php if ($tgLinkedAt): ?>
                                            Since <?= e(date('M j, Y g:i A', strtotime($tgLinkedAt))) ?>.
                                        <?php else: ?>
                                            You will receive report updates on Telegram.
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>

                            <div class="rp-tg-actions">
                                <button type="button" class="rp-btn rp-btn-ghost" id="tgTestBtn">Send a test message</button>
                                <button type="button" class="rp-btn rp-btn-danger" id="tgUnlinkBtn">Disconnect</button>
                            </div>

                        <?php else: ?>

                            <div class="rp-tg-state">
                                <span class="rp-tg-badge hp-keep-colors"><?= rp_icon('send', 20) ?></span>
                                <div>
                                    <strong>Not connected</strong>
                                    <span>Connect once and your updates will arrive in Telegram.</span>
                                </div>
                            </div>

                            <div class="rp-tg-actions">
                                <button type="button" class="rp-btn rp-btn-primary" id="tgConnectBtn">Connect Telegram</button>
                            </div>

                            <div id="tgPending" hidden>
                                <ol class="rp-tg-steps">
                                    <li>Tap <strong>Open Telegram</strong> below.</li>
                                    <li>Press <strong>Start</strong> in the chat with the bot.</li>
                                    <li>Come back here. This page connects automatically.</li>
                                </ol>
                                <a id="tgOpenLink" class="rp-btn rp-btn-ghost" href="#" target="_blank" rel="noopener">Open Telegram</a>
                                <p class="rp-tg-code">
                                    Link not opening? Send this to the bot instead:
                                    <code id="tgCodeText"></code> (valid for 15 minutes)
                                </p>
                            </div>

                        <?php endif; ?>

                        <div id="tgMessage" class="tg-message" role="status" aria-live="polite"></div>
                    </div>
                </section>

                <!-- PASSWORD -->
                <section id="security">
                    <div class="rp-panel rp-pad">
                        <h2>Password</h2>
                        <p class="rp-desc"><?= e(PASSWORD_RULES_TEXT) ?> You will need your current password to change it.</p>

                        <form method="POST" data-fv-form>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="change_password">

                            <div class="rp-fields">
                                <div class="rp-field is-wide">
                                    <label for="current_password">Current password</label>
                                    <div class="rp-pw">
                                        <input type="password" name="current_password" id="current_password"
                                               class="rp-input" autocomplete="current-password" required data-fv="required">
                                        <button type="button" class="toggle-password" data-target="current_password"
                                                aria-label="Show current password">Show</button>
                                    </div>
                                </div>

                                <div class="rp-field">
                                    <label for="new_password">New password</label>
                                    <div class="rp-pw">
                                        <input type="password" name="new_password" id="new_password"
                                               class="rp-input" minlength="<?= (int)PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required data-fv="required password">
                                        <button type="button" class="toggle-password" data-target="new_password"
                                                aria-label="Show new password">Show</button>
                                    </div>
                                </div>

                                <div class="rp-field">
                                    <label for="confirm_password">Confirm new password</label>
                                    <div class="rp-pw">
                                        <input type="password" name="confirm_password" id="confirm_password"
                                               class="rp-input" minlength="<?= (int)PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required data-fv="required match:#new_password">
                                        <button type="button" class="toggle-password" data-target="confirm_password"
                                                aria-label="Show confirmation password">Show</button>
                                    </div>
                                    <span class="rp-hint" id="matchHint" aria-live="polite"></span>
                                </div>
                            </div>

                            <div class="rp-formfoot">
                                <button type="submit" class="rp-btn rp-btn-primary">Change password</button>
                            </div>
                        </form>
                    </div>
                </section>

            </div>
        </div>

    </div>
</div>

<script src="/assets/js/telegram-link.js"></script>
<script src="/assets/js/form-validate.js"></script>
<script>
(function () {
    // Show / hide password
    document.querySelectorAll('.toggle-password').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(this.dataset.target);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            this.textContent = show ? 'Hide' : 'Show';
            this.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + this.getAttribute('aria-label').replace(/^(Show|Hide) /, ''));
        });
    });

    // Tell the person right away if the two new passwords differ
    var pw = document.getElementById('new_password');
    var confirmPw = document.getElementById('confirm_password');
    var hint = document.getElementById('matchHint');
    function checkMatch() {
        if (!confirmPw.value) { hint.textContent = ''; return; }
        var same = pw.value === confirmPw.value;
        hint.textContent = same ? 'Passwords match.' : 'Passwords do not match yet.';
        hint.style.color = same ? '#1F6339' : '#B4423A';
    }
    if (pw && confirmPw && hint) {
        pw.addEventListener('input', checkMatch);
        confirmPw.addEventListener('input', checkMatch);
    }

    // If the page reloaded with a result message, bring it into view
    var result = document.getElementById('formResult');
    if (result && result.scrollIntoView) {
        result.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    // Highlight the section being read in the side menu
    var links = Array.prototype.slice.call(document.querySelectorAll('.rp-snav a'));
    var sections = links.map(function (a) { return document.querySelector(a.getAttribute('href')); });

    function setActive(hash) {
        links.forEach(function (a) {
            a.classList.toggle('is-active', a.getAttribute('href') === hash);
        });
    }

    function updateActive() {
        var atBottom = window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 4;
        var current = links[0].getAttribute('href');

        if (atBottom) {
            current = links[links.length - 1].getAttribute('href');
        } else {
            sections.forEach(function (s, i) {
                if (s && s.getBoundingClientRect().top <= window.innerHeight * 0.35) {
                    current = links[i].getAttribute('href');
                }
            });
        }
        setActive(current);
    }

    var ticking = false;
    window.addEventListener('scroll', function () {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(function () { updateActive(); ticking = false; });
        }
    }, { passive: true });

    links.forEach(function (a) {
        a.addEventListener('click', function () { setActive(a.getAttribute('href')); });
    });

    updateActive();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
