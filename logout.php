<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/activity_log.php';

// Capture user information before destroying the session.
$userId = isset($_SESSION['user']['id'])
    ? (int)$_SESSION['user']['id']
    : null;

$fullName = $_SESSION['user']['full_name'] ?? 'Unknown User';

// Record logout only when a user is logged in.
if ($userId !== null) {
    logActivity(
        $pdo,
        $userId,
        'User Logout',
        $fullName . ' logged out of the system.',
        'User',
        $userId
    );
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

// Stop the browser from showing cached private pages after logout.
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");
header('Clear-Site-Data: "cache"');

$redirect = 'login.php?loggedout=1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="4;url=<?= htmlspecialchars($redirect, ENT_QUOTES) ?>">
    <title>Signing out...</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --ease-out: cubic-bezier(0.22, 1, 0.36, 1);
            --gold: #E8D36D;
        }

        * { box-sizing: border-box; }

        html, body { height: 100%; }

        body {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: #0c3722;
            font-family: 'DM Sans', Arial, sans-serif;
            color: #fff;
        }

        /* Same photo as the login page so the two screens feel connected */
        .bg {
            position: fixed;
            inset: 0;
            background-image:
                linear-gradient(135deg, rgba(12,55,34,.88), rgba(19,82,48,.72), rgba(8,43,27,.88)),
                url('/incident_management/assets/images/lemery-municipal-hall.jpg');
            background-size: cover;
            background-position: center;
            animation: bgSettle 4s var(--ease-out) both;
        }

        .card {
            position: relative;
            width: min(380px, calc(100% - 40px));
            padding: 40px 36px 34px;
            text-align: center;
            background: rgba(255, 255, 255, 0.10);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 18px;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.30);
            animation: cardIn 0.9s var(--ease-out) both,
                       cardOut 0.5s ease 3.4s forwards;
        }

        /* Seal with a checkmark ring drawn around it */
        .seal-wrap {
            position: relative;
            width: 112px;
            height: 112px;
            margin: 0 auto 22px;
        }

        .seal {
            position: absolute;
            inset: 12px;
            width: calc(100% - 24px);
            height: calc(100% - 24px);
            object-fit: contain;
            background: #fff;
            padding: 5px;
            border-radius: 50%;
            animation: sealIn 0.9s var(--ease-out) 0.2s both;
        }

        .ring {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            transform: rotate(-90deg);
        }

        .ring circle {
            fill: none;
            stroke: var(--gold);
            stroke-width: 3;
            stroke-linecap: round;
            stroke-dasharray: 302;
            stroke-dashoffset: 302;
            animation: draw 1.3s var(--ease-out) 0.7s forwards;
        }

        .tick {
            position: absolute;
            right: 2px;
            bottom: 2px;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--gold);
            display: flex;
            align-items: center;
            justify-content: center;
            transform: scale(0);
            animation: pop 0.5s var(--ease-out) 1.7s forwards;
        }

        .tick svg { width: 18px; height: 18px; }

        .tick path {
            fill: none;
            stroke: #0c3722;
            stroke-width: 3.2;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-dasharray: 24;
            stroke-dashoffset: 24;
            animation: draw 0.4s ease 1.95s forwards;
        }

        h1 {
            margin: 0 0 8px;
            font-family: 'Manrope', sans-serif;
            font-size: 22px;
            font-weight: 800;
            animation: rise 0.8s var(--ease-out) 0.5s both;
        }

        p {
            margin: 0;
            font-size: 13px;
            line-height: 1.7;
            color: rgba(255, 255, 255, 0.82);
            animation: rise 0.8s var(--ease-out) 0.65s both;
        }

        .progress {
            height: 3px;
            margin: 26px 0 0;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 3px;
            overflow: hidden;
            animation: rise 0.8s var(--ease-out) 0.8s both;
        }

        .progress span {
            display: block;
            height: 100%;
            background: var(--gold);
            transform: scaleX(0);
            transform-origin: left;
            animation: fill 2.6s cubic-bezier(0.4, 0, 0.2, 1) 0.8s forwards;
        }

        .link {
            display: inline-block;
            margin-top: 16px;
            font-size: 12px;
            font-weight: 700;
            color: var(--gold);
            text-decoration: none;
            animation: rise 0.8s var(--ease-out) 1.2s both;
        }

        .link:hover { text-decoration: underline; }

        .link:focus-visible {
            outline: 2px solid var(--gold);
            outline-offset: 3px;
            border-radius: 4px;
        }

        @keyframes bgSettle { from { transform: scale(1.1); } to { transform: scale(1); } }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(28px) scale(0.96); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }

        @keyframes cardOut {
            to { opacity: 0; transform: translateY(-10px) scale(0.98); }
        }

        @keyframes sealIn {
            from { opacity: 0; transform: scale(0.7) rotate(-14deg); }
            to   { opacity: 1; transform: scale(1) rotate(0); }
        }

        @keyframes rise {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes draw { to { stroke-dashoffset: 0; } }

        @keyframes pop {
            0%   { transform: scale(0); }
            70%  { transform: scale(1.18); }
            100% { transform: scale(1); }
        }

        @keyframes fill { to { transform: scaleX(1); } }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-delay: 0s !important;
            }
            .card { animation: none !important; }
            .ring circle, .tick path { stroke-dashoffset: 0; }
            .tick { transform: scale(1); }
            .progress span { transform: scaleX(1); }
        }
    </style>
</head>
<body>

    <div class="bg" aria-hidden="true"></div>

    <main class="card" role="status" aria-live="polite">

        <div class="seal-wrap">
            <img class="seal" src="assets/images/lemery-seal.png" alt="Municipality of Lemery Seal">

            <svg class="ring" viewBox="0 0 112 112" aria-hidden="true">
                <circle cx="56" cy="56" r="48"/>
            </svg>

            <span class="tick" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M5 12.5 L10 17.5 L19 7"/></svg>
            </span>
        </div>

        <h1>You've been signed out</h1>
        <p>Your session has ended safely.<br>Taking you back to the login page.</p>

        <div class="progress" aria-hidden="true"><span></span></div>

        <a class="link" href="<?= htmlspecialchars($redirect, ENT_QUOTES) ?>">Go to login now</a>

    </main>

    <script>
        // replace() removes this page from history, so Back won't return here.
        setTimeout(function () {
            window.location.replace(<?= json_encode($redirect) ?>);
        }, 3700);
    </script>

</body>
</html>
