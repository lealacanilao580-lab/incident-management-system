<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/activity_log.php';

// Never let the browser cache the login page or its form values.
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

$pageTitle = "Login";

$error = "";
$email = "";
$success = "";

if (isset($_GET["error"]) && $_GET["error"] === "account") {
    $error = "This response team account is not properly linked. Please contact the administrator.";
}

if (isset($_GET["error"]) && $_GET["error"] === "disabled") {
    $error = "This account has been disabled. Please contact the administrator.";
}

if (isset($_GET["reset"])) {
    $success = "Your password has been reset. You can now log in with your new password.";
}

if (isset($_GET["registered"])) {
    $success = "Your account has been created successfully. You can now log in.";
}

if (isset($_GET["loggedout"])) {
    $success = "You have been signed out successfully.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    if (!verify_csrf()) {

        $error = "Your session has expired. Please refresh the page and try again.";

    } elseif ($email === "" || $password === "") {

        $error = "Please enter both your email address and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        try {

            $stmt = $pdo->prepare(
                "SELECT id, full_name, email, password, role, response_team_id,
                        must_change_password, is_active
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                $user &&
                password_verify($password, $user["password"]) &&
                in_array($user["role"], ["admin", "resident", "response_team"], true)
            ) {

                // Do not allow disabled accounts to start a session.
                if ((int)($user["is_active"] ?? 1) !== 1) {
                    $error = "This account has been disabled. Please contact the administrator.";
                } else {

                    // A response-team account must be linked to a valid response team.
                    if ($user["role"] === "response_team" && empty($user["response_team_id"])) {
                        $error = "This response team account is not properly linked. Please contact the administrator.";
                    } else {

                        // Update last-login timestamp only after successful authentication.
                        $updateLogin = $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?");
                        $updateLogin->execute([(int)$user["id"]]);

                        session_regenerate_id(true);

                        $mustChangePassword = (int)($user["must_change_password"] ?? 0) === 1;
                        unset($user["password"]);
                        $user["must_change_password"] = $mustChangePassword ? 1 : 0;
                        $user["is_active"] = 1;

                        $_SESSION["user"] = $user;

                        // Record successful login.
                        logActivity(
                            $pdo,
                            (int)$user["id"],
                            'User Login',
                            $user["full_name"] . ' successfully logged into the system.',
                            'User',
                            (int)$user["id"]
                        );

                        if ($user["role"] === "response_team" && $mustChangePassword) {
                            header("Location: response_team/change_password.php");
                        } elseif ($user["role"] === "admin") {
                            header("Location: admin/dashboard.php");
                        } elseif ($user["role"] === "response_team") {
                            header("Location: response_team/dashboard.php");
                        } elseif ($user["role"] === "resident") {
                            header("Location: resident/dashboard.php");
                        } else {
                            session_destroy();
                            header("Location: login.php?error=account");
                        }

                        exit;
                    }
                }

            } else {

                $error = "Incorrect email address or password. Please try again.";

            }

        } catch (PDOException $e) {

            error_log("Login database error: " . $e->getMessage());

            $error = "We couldn't process your login right now. Please try again later.";

        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<script>
document.body.classList.add('login-page');
</script>

<style>
/* ==========================================
   LOGIN PAGE - GLOBAL
========================================== */

:root {
    --ease-out: cubic-bezier(0.22, 1, 0.36, 1);
    --ease-soft: cubic-bezier(0.4, 0, 0.2, 1);
}

body.login-page {
    margin: 0 !important;
    padding: 0 !important;
    background: #ffffff !important;
    font-family: 'DM Sans', Arial, sans-serif;
}

body.login-page > main {
    width: 100%;
    margin: 0 !important;
    padding: 0 !important;
}

body.login-page .site-nav,
body.login-page footer {
    display: none !important;
}

/* ==========================================
   MAIN SPLIT SCREEN
========================================== */

.login-wrapper {
    width: 100%;
    min-height: 100vh;
    min-height: 100svh;
    display: grid;
    grid-template-columns: 1.05fr 0.95fr;
    background: #ffffff;
    transition: opacity 0.4s var(--ease-soft), transform 0.4s var(--ease-soft);
}

/* ==========================================
   LEFT PANEL - MUNICIPAL HALL
========================================== */

.login-visual {
    position: relative;
    min-width: 0;
    min-height: 100vh;
    min-height: 100svh;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    overflow: hidden;
    padding: 35px 55px 24px;
    background: #0c3722;
}

/* Background photo lives in its own layer so it can zoom without moving the text */
.login-bg {
    position: absolute;
    inset: 0;
    z-index: 0;
    background-image:
        linear-gradient(
            135deg,
            rgba(12, 55, 34, 0.84),
            rgba(19, 82, 48, 0.65),
            rgba(8, 43, 27, 0.82)
        ),
        url('/incident_management/assets/images/lemery-municipal-hall.jpg');
    background-size: cover;
    background-position: center center;
    background-repeat: no-repeat;
    transform-origin: 60% 40%;
    animation: bgSettle 2.4s var(--ease-out) both;
    will-change: transform;
}

.login-visual::before {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 1;
    background: linear-gradient(
        180deg,
        rgba(0, 0, 0, 0.04),
        rgba(0, 0, 0, 0.20)
    );
    pointer-events: none;
}

.login-visual-content,
.login-visual-footer {
    position: relative;
    z-index: 2;
}

.login-visual-content {
    display: flex;
    flex-direction: column;
    flex: 1;
}

/* ==========================================
   MUNICIPAL BRANDING
========================================== */

.login-brand {
    display: flex;
    align-items: center;
    gap: 15px;
    text-decoration: none;
}

.login-brand img {
    width: 76px;
    height: 76px;
    flex-shrink: 0;
    object-fit: contain;
    background: #ffffff;
    padding: 5px;
    border-radius: 50%;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
}

.login-brand-text strong {
    display: block;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: 0.5px;
}

.login-brand-text span {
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

.login-hero {
    max-width: 540px;
    margin-top: clamp(75px, 11vh, 115px);
    margin-bottom: 0;
}

.login-hero-label {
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

.login-hero h1 {
    max-width: 500px;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: clamp(42px, 4vw, 54px);
    font-weight: 800;
    line-height: 1.15;
    margin-bottom: 18px;
}

/* Headline lines: each line is masked and slides up into view */
.login-hero h1 .reveal {
    display: block;
    overflow: hidden;
    padding-bottom: 0.08em;
}

.login-hero h1 .reveal > span {
    display: block;
    animation: lineUp 1s var(--ease-out) backwards;
}

.login-hero h1 .reveal:nth-child(1) > span { animation-delay: 0.45s; }
.login-hero h1 .reveal:nth-child(2) > span { animation-delay: 0.6s; }

.login-hero h1 .reveal.gold {
    color: #E8D36D;
}

.login-hero p {
    max-width: 480px;
    color: rgba(255, 255, 255, 0.88);
    font-size: 14px;
    line-height: 1.85;
    margin: 0;
}

/* ==========================================
   FEATURE CARDS
========================================== */

.login-highlights {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    max-width: 520px;
    margin-top: 48px;
}

.login-highlight {
    padding: 16px 13px;
    background: rgba(255, 255, 255, 0.10);
    border: 1px solid rgba(255, 255, 255, 0.17);
    border-radius: 10px;
    backdrop-filter: blur(5px);
    transition: transform 0.35s var(--ease-out),
                background 0.35s var(--ease-soft),
                border-color 0.35s var(--ease-soft);
}

.login-highlight:hover {
    transform: translateY(-4px);
    background: rgba(255, 255, 255, 0.16);
    border-color: rgba(232, 211, 109, 0.55);
}

.login-highlight-icon {
    display: block;
    color: #E8D36D;
    font-size: 22px;
    margin-bottom: 9px;
    transition: transform 0.35s var(--ease-out);
}

.login-highlight:hover .login-highlight-icon {
    transform: scale(1.18) rotate(-6deg);
}

.login-highlight strong {
    display: block;
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 4px;
}

.login-highlight small {
    display: block;
    color: rgba(255, 255, 255, 0.76);
    font-size: 10px;
    line-height: 1.6;
}

/* ==========================================
   LEFT FOOTER
========================================== */

.login-visual-footer {
    margin-top: 25px;
    padding-top: 14px;
    border-top: 1px solid rgba(255, 255, 255, 0.22);
    color: rgba(255, 255, 255, 0.72);
    font-size: 9px;
    line-height: 1.7;
}

/* ==========================================
   RIGHT PANEL - LOGIN FORM
========================================== */

.login-form-panel {
    min-width: 0;
    min-height: 100vh;
    min-height: 100svh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 30px clamp(30px, 5vw, 65px);
    background: #ffffff;
}

.login-form-container {
    width: 100%;
    max-width: 450px;
}

/* ==========================================
   RIGHT PANEL BRANDING
========================================== */

.login-form-brand {
    text-align: center;
    margin-bottom: 27px;
}

.login-form-brand img {
    width: 112px;
    height: 112px;
    object-fit: contain;
    margin-bottom: 10px;
}

.login-form-brand h2 {
    color: #245C35;
    font-family: 'Manrope', sans-serif;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: 3px;
    margin: 0;
}

.login-form-brand p {
    color: #8A938D;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    margin-top: 7px;
    text-transform: uppercase;
}

/* ==========================================
   WELCOME BACK HEADING
========================================== */

.login-form-heading {
    margin-bottom: 23px;
}

.login-form-heading h3 {
    color: #25352B;
    font-family: 'Manrope', sans-serif;
    font-size: 27px;
    font-weight: 800;
    margin-bottom: 8px;
}

.login-form-heading p {
    color: #89938D;
    font-size: 13px;
    margin: 0;
}

/* ==========================================
   ALERT MESSAGES
========================================== */

.login-alert {
    padding: 13px 15px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 20px;
}

.login-alert-error {
    color: #9E3434;
    background: #FFF0F0;
    border: 1px solid #F4D4D4;
}

.login-alert-success {
    color: #24643C;
    background: #EDF8F0;
    border: 1px solid #D5EADB;
}

/* ==========================================
   FORM INPUTS
========================================== */

.login-form-group {
    margin-bottom: 15px;
}

.login-form-group label {
    display: block;
    color: #34473A;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 9px;
    transition: color 0.25s var(--ease-soft), transform 0.25s var(--ease-out);
}

.login-form-group:focus-within label {
    color: #287A46;
    transform: translateX(3px);
}

.login-input-wrap {
    position: relative;
}

.login-input-wrap input {
    width: 100%;
    height: 48px;
    padding: 0 15px;
    border: 1px solid #E2E9E3;
    border-radius: 9px;
    outline: none;
    background: #F8FAF8;
    color: #26382D;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    transition: border-color 0.25s var(--ease-soft),
                background 0.25s var(--ease-soft),
                box-shadow 0.25s var(--ease-soft);
}

.login-input-wrap input::placeholder {
    color: #A5AEA8;
    transition: opacity 0.25s ease, transform 0.25s var(--ease-out);
}

.login-input-wrap input:focus::placeholder {
    opacity: 0.4;
    transform: translateX(6px);
}

.login-input-wrap input:focus {
    background: #ffffff;
    border-color: #347A45;
    box-shadow: 0 0 0 4px rgba(52, 122, 69, 0.12);
}

.login-input-wrap input.is-invalid {
    border-color: #D9534F;
    background: #FFF9F9;
    animation: shakeSmall 0.4s var(--ease-soft);
}

.login-input-wrap input.is-invalid:focus {
    box-shadow: 0 0 0 4px rgba(217, 83, 79, 0.12);
}

.login-input-wrap input.is-valid {
    border-color: #348452;
    animation: validPulse 0.7s var(--ease-out);
}

/* Animated bottom bar that draws in on focus */
.login-input-wrap::after {
    content: "";
    position: absolute;
    left: 12px;
    right: 12px;
    bottom: 0;
    height: 2px;
    border-radius: 2px;
    background: linear-gradient(90deg, #287A46, #E8D36D);
    transform: scaleX(0);
    transform-origin: left;
    transition: transform 0.45s var(--ease-out);
    pointer-events: none;
}

.login-input-wrap:focus-within::after {
    transform: scaleX(1);
}

/* EMAIL ICON */

.login-field-icon {
    position: absolute;
    right: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #89978D;
    font-size: 15px;
    transition: color 0.25s var(--ease-soft);
}

.login-input-wrap:focus-within .login-field-icon {
    color: #287A46;
}

/* ==========================================
   PASSWORD SHOW / HIDE
========================================== */

.password-toggle {
    position: absolute;
    right: 13px;
    top: 50%;
    transform: translateY(-50%);
    border: 0;
    background: transparent;
    color: #718078;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    padding: 6px;
    transition: color 0.2s ease, transform 0.15s ease;
}

.password-toggle:hover {
    color: #245C35;
}

.password-toggle:active {
    transform: translateY(-50%) scale(0.92);
}

.password-toggle:focus-visible,
.login-submit:focus-visible,
.login-forgot a:focus-visible,
.login-register a:focus-visible {
    outline: 2px solid #287A46;
    outline-offset: 2px;
    border-radius: 6px;
}

/* ==========================================
   VALIDATION MESSAGES (slide open)
========================================== */

.login-field-error {
    display: block;
    max-height: 0;
    opacity: 0;
    overflow: hidden;
    color: #C34242;
    font-size: 11px;
    margin-top: 0;
    transform: translateY(-4px);
    transition: max-height 0.35s var(--ease-out),
                opacity 0.3s ease,
                margin 0.35s var(--ease-out),
                transform 0.35s var(--ease-out);
}

.login-field-error.show {
    max-height: 30px;
    opacity: 1;
    margin-top: 6px;
    transform: translateY(0);
}

/* Caps Lock hint */

.login-caps {
    display: block;
    max-height: 0;
    opacity: 0;
    overflow: hidden;
    color: #8A6A12;
    font-size: 11px;
    font-weight: 600;
    transition: max-height 0.3s var(--ease-out), opacity 0.3s ease, margin 0.3s var(--ease-out);
}

.login-caps.show {
    max-height: 24px;
    opacity: 1;
    margin-top: 6px;
}

/* ==========================================
   SIGN IN BUTTON
========================================== */

.login-submit {
    position: relative;
    overflow: hidden;
    width: 100%;
    height: 49px;
    margin-top: 5px;
    border: none;
    border-radius: 9px;
    background: #287A46;
    color: #ffffff;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(40, 122, 70, 0.17);
    transition: background 0.25s var(--ease-soft),
                transform 0.25s var(--ease-out),
                box-shadow 0.25s var(--ease-soft);
}

/* Light sweep across the button on hover */
.login-submit::before {
    content: "";
    position: absolute;
    top: 0;
    left: -80%;
    width: 50%;
    height: 100%;
    background: linear-gradient(
        120deg,
        transparent,
        rgba(255, 255, 255, 0.28),
        transparent
    );
    transform: skewX(-20deg);
    transition: left 0.7s var(--ease-out);
    pointer-events: none;
}

.login-submit:hover::before {
    left: 130%;
}

.login-submit:hover {
    background: #1E6037;
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(40, 122, 70, 0.26);
}

.login-submit:active {
    transform: translateY(0) scale(0.985);
    box-shadow: 0 4px 10px rgba(40, 122, 70, 0.2);
}

.login-submit.is-loading {
    pointer-events: none;
    background: #1E6037;
}

.login-submit.is-loading::after {
    content: "";
    display: inline-block;
    width: 13px;
    height: 13px;
    margin-left: 11px;
    vertical-align: -2px;
    border: 2px solid rgba(255, 255, 255, 0.35);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
}

.login-submit:disabled {
    opacity: 0.7;
    cursor: not-allowed;
    transform: none;
}

.login-forgot {
    text-align: right;
    margin-top: 8px;
    font-size: 12px;
}

.login-forgot a,
.login-register a {
    position: relative;
    color: #287A46;
    font-weight: 700;
    text-decoration: none;
    transition: color 0.2s ease;
}

.login-forgot a::after,
.login-register a::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: -2px;
    height: 1px;
    background: currentColor;
    transform: scaleX(0);
    transform-origin: right;
    transition: transform 0.35s var(--ease-out);
}

.login-forgot a:hover,
.login-register a:hover {
    color: #174C2C;
}

.login-forgot a:hover::after,
.login-register a:hover::after {
    transform: scaleX(1);
    transform-origin: left;
}

/* ==========================================
   CREATE ACCOUNT LINK
========================================== */

.login-register {
    text-align: center;
    margin-top: 20px;
    color: #89938D;
    font-size: 12px;
}

.login-register a {
    font-weight: 800;
}

/* Remove security note */

.login-security-note {
    display: none !important;
}

/* ==========================================
   ANIMATIONS
========================================== */

@keyframes bgSettle {
    from { transform: scale(1.12); }
    to   { transform: scale(1); }
}

@keyframes rise {
    from { opacity: 0; transform: translateY(22px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes lineUp {
    from { transform: translateY(105%); }
    to   { transform: translateY(0); }
}

@keyframes fadeOnly {
    from { opacity: 0; }
    to   { opacity: 1; }
}

@keyframes shakeSmall {
    0%, 100% { transform: translateX(0); }
    20%, 60% { transform: translateX(-5px); }
    40%, 80% { transform: translateX(5px); }
}

@keyframes alertIn {
    from { opacity: 0; transform: translateY(-10px) scale(0.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes validPulse {
    0%   { box-shadow: 0 0 0 0 rgba(52, 132, 82, 0.35); }
    100% { box-shadow: 0 0 0 10px rgba(52, 132, 82, 0); }
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

@keyframes sealIn {
    from { opacity: 0; transform: scale(0.7) rotate(-12deg); }
    to   { opacity: 1; transform: scale(1) rotate(0); }
}

/* One orchestrated entrance. Elements with .anim use --i as their order.
   "backwards" fill keeps hover/active transforms working after the intro. */

.anim {
    animation: rise 0.85s var(--ease-out) backwards;
    animation-delay: calc(var(--i, 0) * 90ms + 150ms);
}

.anim-fade {
    animation: fadeOnly 1s ease backwards;
    animation-delay: calc(var(--i, 0) * 90ms + 150ms);
}

.login-form-brand img {
    animation: sealIn 1s var(--ease-out) 0.25s backwards;
}

.login-alert {
    animation: alertIn 0.45s var(--ease-out) backwards;
}

.login-alert-error {
    animation: alertIn 0.45s var(--ease-out) backwards,
               shakeSmall 0.5s var(--ease-soft) 0.45s;
}

/* Page leaves smoothly after pressing Sign In */
body.login-page.is-leaving .login-wrapper {
    opacity: 0;
    transform: scale(0.99);
}

/* ==========================================
   DESKTOP - FIT SCREEN
========================================== */

@media (min-width: 769px) {

    html,
    body.login-page {
        height: 100%;
        overflow: hidden;
    }

    body.login-page > main {
        height: 100vh;
        height: 100svh;
        min-height: 0;
        overflow: hidden;
    }

    .login-wrapper {
        height: 100vh;
        height: 100svh;
        min-height: 0;
        overflow: hidden;
    }

    .login-visual,
    .login-form-panel {
        height: 100%;
        min-height: 0;
    }
}

/* ==========================================
   SHORTER DESKTOP / LAPTOP SCREENS
========================================== */

@media (min-width: 769px) and (max-height: 800px) {

    .login-visual {
        padding-top: 25px;
        padding-bottom: 18px;
    }

    .login-brand img {
        width: 65px;
        height: 65px;
    }

    .login-hero {
        margin-top: clamp(45px, 8vh, 75px);
    }

    .login-hero h1 {
        font-size: clamp(36px, 3.5vw, 46px);
        margin-bottom: 13px;
    }

    .login-hero p {
        font-size: 12px;
        line-height: 1.7;
    }

    .login-hero-label {
        margin-bottom: 14px;
    }

    .login-highlights {
        margin-top: 28px;
    }

    .login-highlight {
        padding: 12px 10px;
    }

    .login-highlight-icon {
        font-size: 19px;
        margin-bottom: 6px;
    }

    .login-highlight small {
        font-size: 9px;
    }

    .login-visual-footer {
        margin-top: 15px;
        padding-top: 10px;
    }

    .login-form-panel {
        padding: 20px 35px;
    }

    .login-form-brand {
        margin-bottom: 17px;
    }

    .login-form-brand img {
        width: 95px;
        height: 95px;
    }

    .login-form-heading {
        margin-bottom: 17px;
    }

    .login-form-heading h3 {
        font-size: 24px;
    }

    .login-form-group {
        margin-bottom: 13px;
    }

    .login-input-wrap input {
        height: 45px;
    }

    .login-submit {
        height: 46px;
    }

    .login-register {
        margin-top: 15px;
    }
}

/* ==========================================
   TABLET
========================================== */

@media (max-width: 768px) {

    html,
    body.login-page {
        height: auto;
        overflow-x: hidden;
        overflow-y: auto;
    }

    body.login-page > main {
        height: auto;
        overflow: visible;
    }

    .login-wrapper {
        height: auto;
        min-height: 100vh;
        min-height: 100svh;
        grid-template-columns: 1fr;
        overflow: visible;
    }

    .login-visual {
        min-height: auto;
        height: auto;
        padding: 28px 25px;
    }

    .login-brand img {
        width: 62px;
        height: 62px;
    }

    .login-hero {
        margin-top: 55px;
        margin-bottom: 25px;
    }

    .login-hero h1 {
        font-size: 38px;
    }

    .login-hero p {
        font-size: 13px;
    }

    .login-highlights {
        margin-top: 30px;
    }

    .login-visual-footer {
        margin-top: 25px;
    }

    .login-form-panel {
        min-height: auto;
        height: auto;
        padding: 45px 25px;
    }

    .login-form-container {
        max-width: 480px;
    }

    .login-form-brand img {
        width: 95px;
        height: 95px;
    }
}

/* ==========================================
   MOBILE
========================================== */

@media (max-width: 480px) {

    .login-visual {
        padding: 23px 20px;
    }

    .login-brand img {
        width: 54px;
        height: 54px;
    }

    .login-brand-text strong {
        font-size: 12px;
    }

    .login-brand-text span {
        font-size: 8px;
    }

    .login-hero {
        margin-top: 40px;
    }

    .login-hero h1 {
        font-size: 33px;
    }

    .login-highlights {
        gap: 7px;
    }

    .login-highlight {
        padding: 11px 8px;
    }

    .login-highlight strong {
        font-size: 10px;
    }

    .login-highlight small {
        font-size: 8px;
    }

    .login-form-panel {
        padding: 38px 21px;
    }

    .login-form-brand img {
        width: 85px;
        height: 85px;
    }

    .login-form-heading h3 {
        font-size: 23px;
    }
}

/* ==========================================
   REDUCED MOTION
========================================== */

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-delay: 0s !important;
        transition-duration: 0.01ms !important;
    }
}
</style>


<!-- ==========================================
     LOGIN PAGE CONTENT
========================================== -->

<div class="login-wrapper">

    <!-- LEFT SIDE: MUNICIPAL HALL -->

    <section class="login-visual">

        <div class="login-bg" aria-hidden="true"></div>

        <div class="login-visual-content">

            <a href="index.php" class="login-brand anim" style="--i:0">

                <img
                    src="assets/images/lemery-seal.png"
                    alt="Municipality of Lemery Seal"
                >

                <span class="login-brand-text">
                    <strong>MUNICIPALITY OF LEMERY</strong>
                    <span>BATANGAS, PHILIPPINES</span>
                </span>

            </a>


            <div class="login-hero">

                <span class="login-hero-label anim" style="--i:1">
                    INCIDENT MONITORING SYSTEM
                </span>

                <h1>
                    <span class="reveal"><span>Building a Safer</span></span>
                    <span class="reveal gold"><span>Lemery.</span></span>
                </h1>

                <p class="anim" style="--i:5">
                    A centralized platform for reporting incidents,
                    coordinating response teams, and monitoring
                    community safety concerns in the Municipality of Lemery.
                </p>


                <div class="login-highlights">

                    <div class="login-highlight anim" style="--i:7">

                        <span class="login-highlight-icon">◎</span>

                        <strong>REPORT</strong>

                        <small>
                            Submit incident reports efficiently.
                        </small>

                    </div>


                    <div class="login-highlight anim" style="--i:8">

                        <span class="login-highlight-icon">↗</span>

                        <strong>RESPOND</strong>

                        <small>
                            Coordinate incident response.
                        </small>

                    </div>


                    <div class="login-highlight anim" style="--i:9">

                        <span class="login-highlight-icon">◇</span>

                        <strong>PROTECT</strong>

                        <small>
                            Help build a safer community.
                        </small>

                    </div>

                </div>

            </div>

        </div>


        <div class="login-visual-footer anim-fade" style="--i:11">

            © <?= date('Y') ?> Municipality of Lemery, Batangas.
            All rights reserved.

            <br>

            Incident Monitoring and Response Management System

        </div>

    </section>


    <!-- RIGHT SIDE: LOGIN FORM -->

    <section class="login-form-panel">

        <div class="login-form-container">


            <div class="login-form-brand anim" style="--i:2">

                <img
                    src="assets/images/lemery-seal.png"
                    alt="Municipality of Lemery Logo"
                >

                <h2>LEMERY</h2>

                <p>Incident Monitoring System</p>

            </div>


            <div class="login-form-heading anim" style="--i:4">

                <h3>Welcome Back!</h3>

                <p>Please sign in to continue to your account.</p>

            </div>


            <?php if ($success): ?>

                <div
                    class="login-alert login-alert-success"
                    role="status"
                >
                    <?= e($success) ?>
                </div>

            <?php endif; ?>


            <?php if ($error): ?>

                <div
                    class="login-alert login-alert-error"
                    role="alert"
                >
                    <?= e($error) ?>
                </div>

            <?php endif; ?>


            <form
                method="POST"
                action="login.php"
                id="loginForm"
                autocomplete="off"
                novalidate
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >


                <!-- EMAIL ADDRESS -->

                <div class="login-form-group anim" style="--i:6">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="login-input-wrap">

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value=""
                            placeholder="Enter your email address"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            maxlength="254"
                            readonly
                            data-unlock
                            required
                        >

                        <span class="login-field-icon">✉</span>

                    </div>

                    <div class="login-field-error" id="emailError">
                        Please enter a valid email address.
                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="login-form-group anim" style="--i:7">

                    <label for="password">
                        Password
                    </label>

                    <div class="login-input-wrap">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="new-password"
                            readonly
                            data-unlock
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                            aria-label="Show password"
                        >
                            SHOW
                        </button>

                    </div>

                    <div class="login-field-error" id="passwordError">
                        Please enter your password.
                    </div>

                    <div class="login-caps" id="capsHint">
                        Caps Lock is on.
                    </div>

                    <div class="login-forgot">
                        <a href="forgot_password.php">Forgot password?</a>
                    </div>

                </div>


                <!-- SUBMIT BUTTON -->

                <button
                    type="submit"
                    class="login-submit anim"
                    style="--i:8"
                    id="loginButton"
                >
                    <span id="loginButtonText">Sign In</span>
                </button>

            </form>


            <div class="login-register anim-fade" style="--i:10">

                Don't have an account?

                <a href="register.php">
                    Create an account
                </a>

            </div>

        </div>

    </section>

</div>


<!-- ==========================================
     LOGIN VALIDATION AND INTERACTIONS
========================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('loginForm');

    const email = document.getElementById('email');
    const password = document.getElementById('password');

    const emailError = document.getElementById('emailError');
    const passwordError = document.getElementById('passwordError');
    const capsHint = document.getElementById('capsHint');

    const togglePassword = document.getElementById('togglePassword');
    const loginButton = document.getElementById('loginButton');
    const loginButtonText = document.getElementById('loginButtonText');


    // PRIVACY: always start with empty fields
    // readonly blocks browser autofill until the user clicks or taps the field.
    function wipeForm() {
        email.value = '';
        password.value = '';
        password.type = 'password';
        togglePassword.textContent = 'SHOW';
        email.classList.remove('is-valid', 'is-invalid');
        password.classList.remove('is-valid', 'is-invalid');
        emailError.classList.remove('show');
        passwordError.classList.remove('show');
    }

    wipeForm();

    // Browsers sometimes autofill a moment after load, so wipe again
    // unless the person has already started typing.
    [150, 600].forEach(function (ms) {
        setTimeout(function () {
            if (document.activeElement !== email && document.activeElement !== password) {
                wipeForm();
            }
        }, ms);
    });

    document.querySelectorAll('[data-unlock]').forEach(function (field) {
        const unlock = function () { field.removeAttribute('readonly'); };
        field.addEventListener('focus', unlock);
        field.addEventListener('pointerdown', unlock);
        field.addEventListener('keydown', unlock);
    });


    // SHOW / HIDE PASSWORD

    togglePassword.addEventListener('click', function () {

        if (password.type === 'password') {

            password.type = 'text';
            togglePassword.textContent = 'HIDE';
            togglePassword.setAttribute('aria-label', 'Hide password');

        } else {

            password.type = 'password';
            togglePassword.textContent = 'SHOW';
            togglePassword.setAttribute('aria-label', 'Show password');

        }

    });


    // CAPS LOCK HINT

    function checkCaps(event) {
        if (typeof event.getModifierState === 'function') {
            capsHint.classList.toggle('show', event.getModifierState('CapsLock'));
        }
    }

    password.addEventListener('keydown', checkCaps);
    password.addEventListener('keyup', checkCaps);
    password.addEventListener('blur', function () {
        capsHint.classList.remove('show');
    });


    // Re-trigger the shake each time validation fails
    function flagInvalid(input) {
        input.classList.remove('is-invalid');
        void input.offsetWidth;
        input.classList.add('is-invalid');
        input.classList.remove('is-valid');
    }


    // EMAIL VALIDATION

    function validateEmail() {

        const value = email.value.trim();

        const validEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);

        if (value === '' || !validEmail) {

            flagInvalid(email);
            emailError.classList.add('show');

            return false;

        }

        email.classList.remove('is-invalid');
        email.classList.add('is-valid');

        emailError.classList.remove('show');

        return true;

    }


    // PASSWORD VALIDATION

    function validatePassword() {

        if (password.value === '') {

            flagInvalid(password);
            passwordError.classList.add('show');

            return false;

        }

        password.classList.remove('is-invalid');
        password.classList.add('is-valid');

        passwordError.classList.remove('show');

        return true;

    }


    // VALIDATE WHEN LEAVING A FIELD

    email.addEventListener('blur', function () {
        if (email.value !== '') validateEmail();
    });

    password.addEventListener('blur', function () {
        if (password.value !== '') validatePassword();
    });


    // CLEAR ERRORS WHILE TYPING

    email.addEventListener('input', function () {

        if (email.classList.contains('is-invalid')) {
            validateEmail();
        }

    });


    password.addEventListener('input', function () {

        if (password.classList.contains('is-invalid')) {
            validatePassword();
        }

    });


    // FORM SUBMISSION

    form.addEventListener('submit', function (event) {

        const emailValid = validateEmail();
        const passwordValid = validatePassword();

        if (!emailValid || !passwordValid) {

            event.preventDefault();

            if (!emailValid) {
                email.focus();
            } else {
                password.focus();
            }

            return;

        }

        // Visual feedback only. The form is still submitted normally.
        loginButton.classList.add('is-loading');
        loginButtonText.textContent = 'Signing in';

        setTimeout(function () {
            document.body.classList.add('is-leaving');
        }, 150);

    });


    // If the page comes back from the back/forward cache,
    // clear everything so no old email or password stays visible.
    window.addEventListener('pageshow', function (event) {

        // Runs on normal loads and on Back/Forward restores.
        {

            form.reset();
            wipeForm();

            loginButton.classList.remove('is-loading');
            loginButtonText.textContent = 'Sign In';
            document.body.classList.remove('is-leaving');

            email.classList.remove('is-valid', 'is-invalid');
            password.classList.remove('is-valid', 'is-invalid');

        }

    });

});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
