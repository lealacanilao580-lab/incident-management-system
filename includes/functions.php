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
        header("Location: /incident_management/login.php");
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
                header("Location: /incident_management/login.php?error=disabled");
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
        header("Location: /incident_management/response_team/change_password.php");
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
?>
