<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/activity_log.php';

$pageTitle = "Create Account";

$errors = [];

$fullName = "";
$email = "";
$phone = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = preg_replace('/\s+/u', ' ', trim($_POST["full_name"] ?? ""));
    $email = strtolower(trim($_POST["email"] ?? ""));
    $phone = trim($_POST["phone"] ?? "");

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // ==========================================
    // SERVER-SIDE VALIDATION
    // ==========================================

    if (!verify_csrf()) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    // FULL NAME
    if ($fullName === "") {

        $errors[] = "Full name is required.";

    } elseif (strlen($fullName) > 120) {

        $errors[] = "Full name must not exceed 120 characters.";

    } elseif (!preg_match("/^[\p{L}\p{M}]+\.?(?:[ '-][\p{L}\p{M}]+\.?)*$/u", $fullName)) {

        $errors[] = "Full name may only contain letters, spaces, periods, apostrophes, and hyphens.";

    }

    // EMAIL
    if ($email === "") {

        $errors[] = "Email address is required.";

    } elseif (strlen($email) > 150) {

        $errors[] = "Email address must not exceed 150 characters.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $errors[] = "Please enter a valid email address.";

    }

    // PHILIPPINE MOBILE NUMBER
    if ($phone !== "") {

        $cleanPhone = preg_replace('/[\s()-]/', '', $phone);

        if (!preg_match('/^(09\d{9}|\+639\d{9})$/', $cleanPhone)) {

            $errors[] = "Enter a valid Philippine mobile number (09XXXXXXXXX or +639XXXXXXXXX).";

        } else {

            $phone = $cleanPhone;

        }

    }

    // PASSWORD
    if ($password === "") {

        $errors[] = "Password is required.";

    } else {

        foreach (password_policy_errors($password, ['email' => $email, 'name' => $fullName]) as $pwError) {
            $errors[] = $pwError;
        }

    }

    // CONFIRM PASSWORD
    if ($confirmPassword === "") {

        $errors[] = "Please confirm your password.";

    } elseif ($password !== $confirmPassword) {

        $errors[] = "Passwords do not match. Please try again.";

    }


    // ==========================================
    // CHECK EMAIL AND CREATE ACCOUNT
    // ==========================================

    if (!$errors) {

        try {

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );

            $check->execute([$email]);

            if ($check->fetch()) {

                $errors[] = "This email address is already registered. Please use another email.";

            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, email, phone, password, role)
                    VALUES (?, ?, ?, ?, 'resident')"
                );

                $stmt->execute([
                    $fullName,
                    $email,
                    $phone,
                    $hashedPassword
                ]);

                // Get newly created resident ID.
                $newUserId = (int)$pdo->lastInsertId();

                // Record successful registration.
                logActivity(
                    $pdo,
                    $newUserId,
                    'User Registration',
                    $fullName . ' created a new resident account.',
                    'User',
                    $newUserId
                );

                header("Location: login.php?registered=1");
                exit;

            }

        } catch (PDOException $e) {

            error_log("Registration error: " . $e->getMessage());

            // Handle a possible duplicate-email database constraint.
            if ($e->getCode() === '23000') {

                $errors[] = "This email address may already be registered. Please check your details.";

            } else {

                $errors[] = "Unable to create your account right now. Please try again.";

            }

        }

    }
}

require_once __DIR__ . '/includes/header.php';
?>

<script>
document.body.classList.add('register-page');
</script>


<style>

/* ==========================================
   GLOBAL REGISTRATION PAGE
========================================== */

body.register-page {
    margin: 0 !important;
    padding: 0 !important;
    background: #ffffff !important;
    font-family: 'DM Sans', Arial, sans-serif;
}

body.register-page > main {
    width: 100%;
    margin: 0 !important;
    padding: 0 !important;
}

body.register-page .site-nav,
body.register-page footer {
    display: none !important;
}

/* ==========================================
   MAIN SPLIT SCREEN
========================================== */

.register-wrapper {
    width: 100%;
    min-height: 100vh;
    min-height: 100svh;
    display: grid;
    grid-template-columns: 1.05fr 0.95fr;
    background: #ffffff;
}

/* ==========================================
   LEFT PANEL - MUNICIPAL HALL
========================================== */

.register-visual {
    position: relative;
    min-width: 0;
    min-height: 100vh;
    min-height: 100svh;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    overflow: hidden;

    padding: 35px 55px 24px;

    background-image:
        linear-gradient(
            135deg,
            rgba(12, 55, 34, 0.84),
            rgba(19, 82, 48, 0.65),
            rgba(8, 43, 27, 0.82)
        ),
        url('/assets/images/lemery-municipal-hall.jpg');

    background-size: cover;
    background-position: center center;
    background-repeat: no-repeat;
}

.register-visual::before {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(0, 0, 0, 0.04),
        rgba(0, 0, 0, 0.20)
    );
    pointer-events: none;
}

.register-visual-content,
.register-visual-footer {
    position: relative;
    z-index: 1;
}

.register-visual-content {
    display: flex;
    flex-direction: column;
    flex: 1;
}

/* ==========================================
   MUNICIPAL BRANDING
========================================== */

.register-brand {
    display: flex;
    align-items: center;
    gap: 15px;
    text-decoration: none;
}

.register-brand img {
    width: 76px;
    height: 76px;
    flex-shrink: 0;
    object-fit: contain;
    background: #ffffff;
    padding: 5px;
    border-radius: 50%;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
}

.register-brand-text strong {
    display: block;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: 0.5px;
}

.register-brand-text span {
    display: block;
    margin-top: 5px;
    color: rgba(255, 255, 255, 0.78);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
}

/* ==========================================
   LEFT INTRODUCTION
========================================== */

.register-hero {
    max-width: 540px;
    margin-top: clamp(75px, 11vh, 115px);
}

.register-hero-label {
    display: inline-block;
    padding: 8px 13px;
    margin-bottom: 20px;
    border: 1px solid rgba(255, 255, 255, 0.32);
    border-radius: 50px;
    color: #E7D88A;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.register-hero h1 {
    max-width: 500px;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: clamp(42px, 4vw, 54px);
    font-weight: 800;
    line-height: 1.15;
    margin-bottom: 18px;
}

.register-hero h1 span {
    display: block;
    color: #E8D36D;
}

.register-hero p {
    max-width: 480px;
    color: rgba(255, 255, 255, 0.88);
    font-size: 14px;
    line-height: 1.85;
    margin: 0;
}

/* ==========================================
   FEATURE CARDS
========================================== */

.register-highlights {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    max-width: 520px;
    margin-top: 48px;
}

.register-highlight {
    padding: 16px 13px;
    background: rgba(255, 255, 255, 0.10);
    border: 1px solid rgba(255, 255, 255, 0.17);
    border-radius: 10px;
    backdrop-filter: blur(5px);
}

.register-highlight-icon {
    display: block;
    color: #E8D36D;
    font-size: 22px;
    margin-bottom: 9px;
}

.register-highlight strong {
    display: block;
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 4px;
}

.register-highlight small {
    display: block;
    color: rgba(255, 255, 255, 0.76);
    font-size: 10px;
    line-height: 1.6;
}

/* ==========================================
   LEFT FOOTER
========================================== */

.register-visual-footer {
    margin-top: 25px;
    padding-top: 14px;
    border-top: 1px solid rgba(255, 255, 255, 0.22);
    color: rgba(255, 255, 255, 0.72);
    font-size: 9px;
    line-height: 1.7;
}

/* ==========================================
   RIGHT PANEL - REGISTRATION FORM
========================================== */

.register-form-panel {
    min-width: 0;
    min-height: 100vh;
    min-height: 100svh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px clamp(30px, 5vw, 65px);
    background: #ffffff;
}

.register-form-container {
    width: 100%;
    max-width: 450px;
}

/* ==========================================
   FORM BRANDING
========================================== */

.register-form-brand {
    text-align: center;
    margin-bottom: 15px;
}

.register-form-brand img {
    width: 92px;
    height: 92px;
    object-fit: contain;
    margin-bottom: 5px;
}

.register-form-brand h2 {
    color: #245C35;
    font-family: 'Manrope', sans-serif;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: 3px;
    margin: 0;
}

.register-form-brand p {
    color: #8A938D;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    margin-top: 6px;
    text-transform: uppercase;
}

/* ==========================================
   FORM HEADING
========================================== */

.register-form-heading {
    margin-bottom: 17px;
}

.register-form-heading h3 {
    color: #25352B;
    font-family: 'Manrope', sans-serif;
    font-size: 25px;
    font-weight: 800;
    margin-bottom: 6px;
}

.register-form-heading p {
    color: #89938D;
    font-size: 12px;
    margin: 0;
}

/* ==========================================
   ERROR MESSAGES
========================================== */

.register-alert {
    padding: 11px 14px;
    border-radius: 9px;
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 14px;
}

.register-alert-error {
    color: #9E3434;
    background: #FFF0F0;
    border: 1px solid #F4D4D4;
}

.register-alert-error div + div {
    margin-top: 4px;
}

/* ==========================================
   FORM FIELDS
========================================== */

.register-form-group {
    margin-bottom: 12px;
}

.register-form-group label {
    display: block;
    color: #34473A;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 6px;
}

.register-input-wrap {
    position: relative;
}

.register-input-wrap input {
    width: 100%;
    height: 43px;
    padding: 0 14px;
    border: 1px solid #E2E9E3;
    border-radius: 8px;
    outline: none;
    background: #F8FAF8;
    color: #26382D;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    transition: 0.2s ease;
}

.register-input-wrap input::placeholder {
    color: #A5AEA8;
}

.register-input-wrap input:focus {
    background: #ffffff;
    border-color: #347A45;
    box-shadow: 0 0 0 3px rgba(52, 122, 69, 0.10);
}

.register-input-wrap input.is-invalid {
    border-color: #D9534F;
    background: #FFF9F9;
}

.register-input-wrap input.is-valid {
    border-color: #348452;
}

/* ==========================================
   PASSWORD VISIBILITY
========================================== */

.register-password-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    border: 0;
    background: transparent;
    color: #718078;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    padding: 6px;
}

.register-password-toggle:hover {
    color: #245C35;
}

/* ==========================================
   PASSWORD REQUIREMENT
========================================== */

.register-password-hint {
    display: block;
    color: #89938D;
    font-size: 10px;
    margin-top: 5px;
}

/* ==========================================
   INLINE VALIDATION
========================================== */

.register-field-error {
    display: none;
    color: #C34242;
    font-size: 10px;
    margin-top: 5px;
    line-height: 1.5;
}

.register-form-group:has(.register-field-error.show) .register-password-hint {
    display: none;
}

.register-field-error.show {
    display: block;
}

/* ==========================================
   PASSWORD MATCH INDICATOR
========================================== */

.password-match-message {
    display: none;
    font-size: 10px;
    margin-top: 5px;
}

.password-match-message.match {
    display: block;
    color: #287A46;
}

.password-match-message.no-match {
    display: block;
    color: #C34242;
}

/* ==========================================
   CREATE ACCOUNT BUTTON
========================================== */

.register-submit {
    width: 100%;
    height: 46px;
    margin-top: 5px;
    border: none;
    border-radius: 9px;
    background: #287A46;
    color: #ffffff;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1.8px;
    text-transform: uppercase;
    box-shadow: 0 6px 16px rgba(40, 122, 70, 0.17);
    transition: 0.2s ease;
}

.register-submit:hover {
    background: #1E6037;
    transform: translateY(-1px);
    box-shadow: 0 9px 20px rgba(40, 122, 70, 0.23);
}

.register-submit:disabled {
    opacity: 0.7;
    cursor: not-allowed;
    transform: none;
}

/* ==========================================
   LOGIN LINK
========================================== */

.register-login-link {
    text-align: center;
    margin-top: 17px;
    color: #89938D;
    font-size: 11px;
}

.register-login-link a {
    color: #287A46;
    font-weight: 800;
    text-decoration: none;
}

.register-login-link a:hover {
    color: #174C2C;
    text-decoration: underline;
}

/* ==========================================
   DESKTOP - FIT SCREEN
========================================== */

@media (min-width: 769px) {

    html,
    body.register-page {
        height: 100%;
        overflow: hidden;
    }

    body.register-page > main {
        height: 100vh;
        height: 100svh;
        min-height: 0;
        overflow: hidden;
    }

    .register-wrapper {
        height: 100vh;
        height: 100svh;
        min-height: 0;
        overflow: hidden;
    }

    .register-visual,
    .register-form-panel {
        height: 100%;
        min-height: 0;
    }

    .register-form-panel {
        overflow-y: auto;
    }
}

/* ==========================================
   SHORTER DESKTOP / LAPTOP SCREENS
========================================== */

@media (min-width: 769px) and (max-height: 800px) {

    .register-visual {
        padding-top: 25px;
        padding-bottom: 18px;
    }

    .register-brand img {
        width: 65px;
        height: 65px;
    }

    .register-hero {
        margin-top: clamp(45px, 8vh, 75px);
    }

    .register-hero h1 {
        font-size: clamp(36px, 3.5vw, 46px);
    }

    .register-hero p {
        font-size: 12px;
        line-height: 1.7;
    }

    .register-highlights {
        margin-top: 28px;
    }

    .register-highlight {
        padding: 12px 10px;
    }

    .register-visual-footer {
        margin-top: 15px;
        padding-top: 10px;
    }

    .register-form-panel {
        padding: 15px 35px;
    }

    .register-form-brand {
        margin-bottom: 9px;
    }

    .register-form-brand img {
        width: 72px;
        height: 72px;
    }

    .register-form-heading {
        margin-bottom: 11px;
    }

    .register-form-heading h3 {
        font-size: 22px;
    }

    .register-form-group {
        margin-bottom: 9px;
    }

    .register-input-wrap input {
        height: 39px;
    }

    .register-submit {
        height: 42px;
    }

    .register-login-link {
        margin-top: 11px;
    }
}

/* ==========================================
   TABLET
========================================== */

@media (max-width: 768px) {

    html,
    body.register-page {
        height: auto;
        overflow-x: hidden;
        overflow-y: auto;
    }

    body.register-page > main {
        height: auto;
        overflow: visible;
    }

    .register-wrapper {
        height: auto;
        min-height: 100vh;
        min-height: 100svh;
        grid-template-columns: 1fr;
        overflow: visible;
    }

    .register-visual {
        min-height: auto;
        height: auto;
        padding: 28px 25px;
        background-position: center;
    }

    .register-brand img {
        width: 62px;
        height: 62px;
    }

    .register-hero {
        margin-top: 55px;
        margin-bottom: 25px;
    }

    .register-hero h1 {
        font-size: 38px;
    }

    .register-highlights {
        margin-top: 30px;
    }

    .register-visual-footer {
        margin-top: 25px;
    }

    .register-form-panel {
        min-height: auto;
        height: auto;
        padding: 40px 25px;
    }

    .register-form-container {
        max-width: 480px;
    }

    .register-form-brand img {
        width: 85px;
        height: 85px;
    }
}

/* ==========================================
   MOBILE
========================================== */

@media (max-width: 480px) {

    .register-visual {
        padding: 23px 20px;
    }

    .register-brand img {
        width: 54px;
        height: 54px;
    }

    .register-brand-text strong {
        font-size: 12px;
    }

    .register-brand-text span {
        font-size: 8px;
    }

    .register-hero {
        margin-top: 40px;
    }

    .register-hero h1 {
        font-size: 33px;
    }

    .register-highlights {
        gap: 7px;
    }

    .register-highlight {
        padding: 11px 8px;
    }

    .register-highlight strong {
        font-size: 10px;
    }

    .register-highlight small {
        font-size: 8px;
    }

    .register-form-panel {
        padding: 35px 21px;
    }

    .register-form-brand img {
        width: 78px;
        height: 78px;
    }

    .register-form-heading h3 {
        font-size: 23px;
    }
}

</style>


<!-- ==========================================
     REGISTRATION PAGE CONTENT
========================================== -->

<div class="register-wrapper">

    <!-- LEFT PANEL -->

    <section class="register-visual">

        <div class="register-visual-content">

            <a href="index.php" class="register-brand">

                <img
                    src="assets/images/lemery-seal.png"
                    alt="Municipality of Lemery Seal"
                >

                <span class="register-brand-text">
                    <strong>MUNICIPALITY OF LEMERY</strong>
                    <span>BATANGAS, PHILIPPINES</span>
                </span>

            </a>


            <div class="register-hero">

                <span class="register-hero-label">
                    JOIN THE COMMUNITY
                </span>

                <h1>
                    Be Part of a Safer
                    <span>Lemery.</span>
                </h1>

                <p>
                    Create your account to report incidents,
                    monitor the progress of your submissions,
                    and stay informed about important updates
                    from the Municipality of Lemery.
                </p>


                <div class="register-highlights">

                    <div class="register-highlight">

                        <span class="register-highlight-icon">◎</span>

                        <strong>REPORT</strong>

                        <small>
                            Share incident information with ease.
                        </small>

                    </div>


                    <div class="register-highlight">

                        <span class="register-highlight-icon">↗</span>

                        <strong>MONITOR</strong>

                        <small>
                            Follow your submitted reports.
                        </small>

                    </div>


                    <div class="register-highlight">

                        <span class="register-highlight-icon">◇</span>

                        <strong>PARTICIPATE</strong>

                        <small>
                            Help build a safer community.
                        </small>

                    </div>

                </div>

            </div>

        </div>


        <div class="register-visual-footer">

            © <?= date('Y') ?> Municipality of Lemery, Batangas.
            All rights reserved.

            <br>

            Incident Monitoring and Response Management System

        </div>

    </section>


    <!-- RIGHT PANEL -->

    <section class="register-form-panel">

        <div class="register-form-container">


            <div class="register-form-brand">

                <img
                    src="assets/images/lemery-seal.png"
                    alt="Municipality of Lemery Logo"
                >

                <h2>LEMERY</h2>

                <p>Incident Monitoring System</p>

            </div>


            <div class="register-form-heading">

                <h3>Create Your Account</h3>

                <p>Enter your details to get started.</p>

            </div>


            <!-- SERVER-SIDE ERRORS -->

            <?php if ($errors): ?>

                <div class="register-alert register-alert-error" role="alert">

                    <?php foreach ($errors as $error): ?>

                        <div><?= e($error) ?></div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>


            <form
                method="POST"
                action="register.php"
                id="registerForm"
                autocomplete="on"
                novalidate
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >


                <!-- FULL NAME -->

                <div class="register-form-group">

                    <label for="full_name">
                        Full Name
                    </label>

                    <div class="register-input-wrap">

                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            value="<?= e($fullName) ?>"
                            placeholder="Enter your complete name"
                            maxlength="120"
                            autocomplete="name"
                            required
                        >

                    </div>

                    <div class="register-field-error" id="fullNameError">
                        Enter a valid name using letters, spaces, periods,
                        apostrophes, or hyphens.
                    </div>

                </div>


                <!-- EMAIL -->

                <div class="register-form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="register-input-wrap">

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= e($email) ?>"
                            placeholder="Enter your email address"
                            maxlength="150"
                            autocomplete="email"
                            required
                        >

                    </div>

                    <div class="register-field-error" id="emailError">
                        Please enter a valid email address.
                    </div>

                </div>


                <!-- PHONE -->

                <div class="register-form-group">

                    <label for="phone">
                        Mobile Number <span style="color:#89938D;font-weight:400;">(Optional)</span>
                    </label>

                    <div class="register-input-wrap">

                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?= e($phone) ?>"
                            placeholder="09XXXXXXXXX or +639XXXXXXXXX"
                            maxlength="30"
                            autocomplete="tel"
                        >

                    </div>

                    <div class="register-field-error" id="phoneError">
                        Enter a valid Philippine mobile number.
                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="register-form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="register-input-wrap">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Create your password"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="register-password-toggle"
                            data-target="password"
                            aria-label="Show password"
                        >
                            SHOW
                        </button>

                    </div>

                    <small class="register-password-hint">
                        <?= e(PASSWORD_RULES_TEXT) ?>
                    </small>

                    <div class="register-field-error" id="passwordError">
                        <?= e(PASSWORD_RULES_TEXT) ?>
                    </div>

                </div>


                <!-- CONFIRM PASSWORD -->

                <div class="register-form-group">

                    <label for="confirm_password">
                        Confirm Password
                    </label>

                    <div class="register-input-wrap">

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Re-enter your password"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="register-password-toggle"
                            data-target="confirm_password"
                            aria-label="Show confirm password"
                        >
                            SHOW
                        </button>

                    </div>

                    <div class="register-field-error" id="confirmPasswordError">
                        Passwords do not match.
                    </div>

                    <div class="password-match-message" id="passwordMatchMessage"></div>

                </div>


                <!-- SUBMIT -->

                <button
                    type="submit"
                    class="register-submit"
                    id="registerButton"
                >
                    Create Account
                </button>

            </form>


            <div class="register-login-link">

                Already have an account?

                <a href="login.php">
                    Log in here
                </a>

            </div>

        </div>

    </section>

</div>


<!-- ==========================================
     REGISTRATION JAVASCRIPT VALIDATION
========================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('registerForm');

    const fullName = document.getElementById('full_name');
    const email = document.getElementById('email');
    const phone = document.getElementById('phone');

    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');

    const registerButton = document.getElementById('registerButton');

    const passwordMatchMessage = document.getElementById('passwordMatchMessage');


    // ======================================
    // SHOW / HIDE PASSWORD
    // ======================================

    document.querySelectorAll('.register-password-toggle').forEach(function (button) {

        button.addEventListener('click', function () {

            const target = document.getElementById(button.dataset.target);

            if (target.type === 'password') {

                target.type = 'text';
                button.textContent = 'HIDE';
                button.setAttribute('aria-label', 'Hide password');

            } else {

                target.type = 'password';
                button.textContent = 'SHOW';
                button.setAttribute('aria-label', 'Show password');

            }

        });

    });


    // ======================================
    // DISPLAY FIELD ERROR
    // ======================================

    function setFieldError(field, errorId, message) {

        field.classList.add('is-invalid');
        field.classList.remove('is-valid');

        const errorElement = document.getElementById(errorId);

        errorElement.textContent = message;
        errorElement.classList.add('show');

    }


    // ======================================
    // CLEAR FIELD ERROR
    // ======================================

    function setFieldValid(field, errorId) {

        field.classList.remove('is-invalid');
        field.classList.add('is-valid');

        document.getElementById(errorId).classList.remove('show');

    }


    // ======================================
    // FULL NAME VALIDATION
    // ======================================

    function validateFullName() {

        const value = fullName.value.trim();

        const namePattern = /^[\p{L}\p{M}]+\.?(?:[ '-][\p{L}\p{M}]+\.?)*$/u;

        if (value === '') {

            setFieldError(fullName, 'fullNameError', 'Full name is required.');
            return false;

        }

        if (value.length > 120) {

            setFieldError(fullName, 'fullNameError', 'Full name must not exceed 120 characters.');
            return false;

        }

        if (!namePattern.test(value)) {

            setFieldError(
                fullName,
                'fullNameError',
                'Use letters, spaces, periods, apostrophes, or hyphens only.'
            );

            return false;

        }

        setFieldValid(fullName, 'fullNameError');

        return true;

    }


    // ======================================
    // EMAIL VALIDATION
    // ======================================

    function validateEmail() {

        const value = email.value.trim();

        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (value === '') {

            setFieldError(email, 'emailError', 'Email address is required.');
            return false;

        }

        if (value.length > 150 || !emailPattern.test(value)) {

            setFieldError(email, 'emailError', 'Please enter a valid email address.');
            return false;

        }

        setFieldValid(email, 'emailError');

        return true;

    }


    // ======================================
    // PHONE VALIDATION
    // ======================================

    function validatePhone() {

        const value = phone.value.trim();

        if (value === '') {

            phone.classList.remove('is-invalid', 'is-valid');
            document.getElementById('phoneError').classList.remove('show');

            return true;

        }

        const cleaned = value.replace(/[\s()-]/g, '');

        const phonePattern = /^(09\d{9}|\+639\d{9})$/;

        if (!phonePattern.test(cleaned)) {

            setFieldError(
                phone,
                'phoneError',
                'Enter 09XXXXXXXXX or +639XXXXXXXXX.'
            );

            return false;

        }

        setFieldValid(phone, 'phoneError');

        return true;

    }


    // ======================================
    // PASSWORD VALIDATION
    // ======================================

    function validatePassword() {

        const value = password.value;

        if (value === '') {

            setFieldError(password, 'passwordError', 'Password is required.');
            return false;

        }

        var pwProblem = '';
        if (value.length < <?= (int)PASSWORD_MIN_LENGTH ?>) {
            pwProblem = 'Password must contain at least <?= (int)PASSWORD_MIN_LENGTH ?> characters.';
        } else if (!/[a-z]/.test(value) || !/[A-Z]/.test(value)) {
            pwProblem = 'Password must include both an uppercase and a lowercase letter.';
        } else if (!/[0-9]/.test(value)) {
            pwProblem = 'Password must include at least one number.';
        }

        if (pwProblem !== '') {

            setFieldError(password, 'passwordError', pwProblem);

            return false;

        }

        setFieldValid(password, 'passwordError');

        return true;

    }


    // ======================================
    // CONFIRM PASSWORD VALIDATION
    // ======================================

    function validateConfirmPassword() {

        const value = confirmPassword.value;

        if (value === '') {

            setFieldError(
                confirmPassword,
                'confirmPasswordError',
                'Please confirm your password.'
            );

            passwordMatchMessage.className = 'password-match-message';

            return false;

        }

        if (value !== password.value) {

            setFieldError(
                confirmPassword,
                'confirmPasswordError',
                'Passwords do not match.'
            );

            // The red field error above already says this, so keep the second line empty.
            passwordMatchMessage.textContent = '';
            passwordMatchMessage.className = 'password-match-message';

            return false;

        }

        setFieldValid(confirmPassword, 'confirmPasswordError');

        passwordMatchMessage.textContent = 'Passwords match.';
        passwordMatchMessage.className = 'password-match-message match';

        return true;

    }


    // ======================================
    // FIELD EVENTS
    // ======================================

    fullName.addEventListener('blur', validateFullName);
    email.addEventListener('blur', validateEmail);
    phone.addEventListener('blur', validatePhone);

    password.addEventListener('blur', validatePassword);
    confirmPassword.addEventListener('blur', validateConfirmPassword);


    fullName.addEventListener('input', function () {

        if (fullName.classList.contains('is-invalid')) {
            validateFullName();
        }

    });


    email.addEventListener('input', function () {

        if (email.classList.contains('is-invalid')) {
            validateEmail();
        }

    });


    phone.addEventListener('input', function () {

        if (phone.classList.contains('is-invalid')) {
            validatePhone();
        }

    });


    password.addEventListener('input', function () {

        if (password.classList.contains('is-invalid')) {
            validatePassword();
        }

        if (confirmPassword.value !== '') {
            validateConfirmPassword();
        }

    });


    confirmPassword.addEventListener('input', function () {

        if (confirmPassword.value !== '') {
            validateConfirmPassword();
        }

    });


    // ======================================
    // FORM SUBMISSION
    // ======================================

    form.addEventListener('submit', function (event) {

        const fullNameValid = validateFullName();
        const emailValid = validateEmail();
        const phoneValid = validatePhone();
        const passwordValid = validatePassword();
        const confirmPasswordValid = validateConfirmPassword();

        if (
            !fullNameValid ||
            !emailValid ||
            !phoneValid ||
            !passwordValid ||
            !confirmPasswordValid
        ) {

            event.preventDefault();

            const fields = [
                [fullName, fullNameValid],
                [email, emailValid],
                [phone, phoneValid],
                [password, passwordValid],
                [confirmPassword, confirmPasswordValid]
            ];

            for (const [field, valid] of fields) {

                if (!valid) {
                    field.focus();
                    break;
                }

            }

            return;

        }

        registerButton.disabled = true;
        registerButton.textContent = 'CREATING ACCOUNT...';

    });

});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
