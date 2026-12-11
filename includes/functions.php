<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Fallbacks in case the PHP mbstring extension is not enabled.
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        return preg_match_all('/./us', (string)$string, $m) ?: strlen((string)$string);
    }
}
if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth($string, $start, $width, $trim_marker = '', $encoding = null) {
        $string = (string)$string;
        if (strlen($string) <= $width) {
            return $string;
        }
        return substr($string, $start, max(0, $width - strlen($trim_marker))) . $trim_marker;
    }
}

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function is_logged_in() {
    return isset($_SESSION['user']);
}

// Tell the browser never to store private pages, so pressing Back
// after logout cannot show someone else's information.
function send_no_cache_headers() {
    if (!headers_sent()) {
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Pragma: no-cache");
        header("Expires: 0");
    }
}

function require_login() {
    // Every protected page sends these headers, including redirects.
    send_no_cache_headers();

    if (!is_logged_in()) {
        header("Location: /login.php");
        exit;
    }

    // A disabled account is signed out immediately, even if it still has an open session.
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $activeStmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ? LIMIT 1");
            $activeStmt->execute([(int)($_SESSION['user']['id'] ?? 0)]);
            $activeValue = $activeStmt->fetchColumn();

            if ($activeValue === false || (int)$activeValue !== 1) {
                $_SESSION = [];
                session_destroy();
                header("Location: /login.php?error=disabled");
                exit;
            }
        } catch (Throwable $e) {
            error_log('Account status check failed: ' . $e->getMessage());
        }
    }

    // Keep response-team users on the password-change page until
    // they complete the required first-login password update.
    $role = $_SESSION['user']['role'] ?? '';
    $mustChangePassword = (int)($_SESSION['user']['must_change_password'] ?? 0) === 1;
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

    if ($role === 'response_team' && $mustChangePassword && $currentPage !== 'change_password.php') {
        header("Location: /response_team/change_password.php");
        exit;
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf() {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

// ------------------------------------------------------------------
// Password policy (used by register, profile, and password reset).
// Change PASSWORD_MIN_LENGTH here and every form follows.
// ------------------------------------------------------------------
if (!defined('PASSWORD_MIN_LENGTH')) {
    define('PASSWORD_MIN_LENGTH', 10);
}

const PASSWORD_RULES_TEXT = 'Use at least 10 characters with an uppercase letter, a lowercase letter, and a number. Avoid common passwords and your own name or email.';

/**
 * Returns a list of problems with the password (empty list = acceptable).
 * $context may hold 'email' and 'name' so the password cannot simply repeat them.
 */
function password_policy_errors(string $password, array $context = [], ?int $minLength = null): array
{
    $errors = [];
    $minLength = $minLength ?? PASSWORD_MIN_LENGTH;
    $length = function_exists('mb_strlen') ? mb_strlen($password) : strlen($password);

    if ($length < $minLength) {
        $errors[] = 'Password must contain at least ' . $minLength . ' characters.';
    }
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must include both an uppercase and a lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must include at least one number.';
    }

    $lower = strtolower($password);
    $common = [
        'password', 'password1', 'password12', 'password123', 'password1234', 'passw0rd', 'p@ssw0rd', 'p@ssword',
        'qwerty', 'qwerty123', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', '1q2w3e4r', '1qaz2wsx', 'iloveyou',
        'welcome', 'welcome1', 'welcome123', 'admin', 'admin123', 'administrator', 'letmein', 'monkey', 'dragon',
        'abc123', 'abcd1234', '123456', '1234567', '12345678', '123456789', '1234567890', '111111', '000000',
        'lemery', 'lemery123', 'incident', 'incident123', 'resident', 'resident123', 'philippines', 'pilipinas',
        'sunshine', 'princess', 'football', 'basketball', 'superman', 'batman', 'changeme', 'default',
    ];
    // Compare without trailing digits/symbols so "Password2026!" is caught too.
    $stripped = rtrim($lower, '0123456789!@#$%^&*._-');
    if (in_array($lower, $common, true) || in_array($stripped, $common, true)) {
        $errors[] = 'That password is too common. Please choose something less predictable.';
    }

    // Mostly one repeated character (e.g. aaaaaaaaaA1).
    if (strlen($password) >= 4) {
        $freq = count_chars($password, 1);
        if (max($freq) > strlen($password) / 2) {
            $errors[] = 'Password cannot be mostly one repeated character.';
        }
    }

    $email = strtolower(trim((string)($context['email'] ?? '')));
    if ($email !== '') {
        $local = explode('@', $email)[0];
        if ($email === $lower || (strlen($local) >= 4 && strpos($lower, $local) !== false)) {
            $errors[] = 'Password cannot contain your email address.';
        }
    }
    $name = strtolower(trim((string)($context['name'] ?? '')));
    if ($name !== '') {
        foreach (preg_split('/\s+/', $name) as $part) {
            if (strlen($part) >= 4 && strpos($lower, $part) !== false) {
                $errors[] = 'Password cannot contain your name.';
                break;
            }
        }
    }

    return array_values(array_unique($errors));
}

/** Returns an error message for a bad person name, or null when it is fine. */
function validate_person_name(string $name, int $max = 120): ?string
{
    $name = trim($name);
    if ($name === '') {
        return 'Full name is required.';
    }
    if (function_exists('mb_strlen') ? mb_strlen($name) > $max : strlen($name) > $max) {
        return 'Full name must not exceed ' . $max . ' characters.';
    }
    if (!preg_match("/^[\\p{L}\\p{M}]+\.?(?:[ '-][\\p{L}\\p{M}]+\.?)*$/u", $name)) {
        return 'Full name may only contain letters, spaces, periods, apostrophes, and hyphens.';
    }
    return null;
}

/**
 * Philippine mobile number. Empty is allowed (returns ''), invalid returns null.
 * Valid numbers come back cleaned (spaces, dashes, brackets removed).
 */
function normalize_ph_phone(string $phone): ?string
{
    $phone = trim($phone);
    if ($phone === '') {
        return '';
    }
    $clean = preg_replace('/[\s()-]/', '', $phone);
    return preg_match('/^(09\d{9}|\+639\d{9})$/', $clean) ? $clean : null;
}

?>
