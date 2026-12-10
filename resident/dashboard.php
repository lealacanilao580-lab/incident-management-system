<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'resident') {
    header("Location: /incident_management/admin/dashboard.php");
    exit;
}

$userId = (int) $_SESSION['user']['id'];
$pageTitle = "Resident Dashboard";

// DASHBOARD COUNTS (one query instead of three)
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'Pending'), 0)  AS pending,
        COALESCE(SUM(status = 'Resolved'), 0) AS resolved
    FROM incidents
    WHERE user_id = ?
");
$stmt->execute([$userId]);
$counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$totalReports    = (int) ($counts['total'] ?? 0);
$pendingReports  = (int) ($counts['pending'] ?? 0);
$resolvedReports = (int) ($counts['resolved'] ?? 0);

// MOST RECENT REPORT (shown as a progress tracker)
$stmt = $pdo->prepare("
    SELECT id, report_code, incident_type, status, created_at
    FROM incidents
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 1
");
$stmt->execute([$userId]);
$latestReport = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

// REPORT SEARCH AND STATUS FILTER
$search = trim($_GET['search'] ?? '');
$selectedStatus = trim($_GET['status'] ?? '');
$viewAll = (($_GET['view_all'] ?? '') === '1');

$allowedStatuses = [
    'Pending',
    'Verified',
    'Assigned',
    'Ongoing',
    'Resolved',
    'Rejected'
];

if (!in_array($selectedStatus, $allowedStatuses, true)) {
    $selectedStatus = '';
}

$where = ['user_id = :user_id'];
$params = [':user_id' => $userId];

if ($search !== '') {
    $where[] = "(
        report_code LIKE :search_code
        OR incident_type LIKE :search_type
        OR location LIKE :search_location
    )";

    $searchTerm = '%' . $search . '%';
    $params[':search_code'] = $searchTerm;
    $params[':search_type'] = $searchTerm;
    $params[':search_location'] = $searchTerm;
}

if ($selectedStatus !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $selectedStatus;
}

$sql = "
    SELECT *
    FROM incidents
    WHERE " . implode(' AND ', $where) . "
    ORDER BY created_at DESC
";

if (!$viewAll) {
    $sql .= " LIMIT 10";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count matching records so the resident can see whether more results exist.
$countSql = "
    SELECT COUNT(*)
    FROM incidents
    WHERE " . implode(' AND ', $where);

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$matchingReports = (int) $countStmt->fetchColumn();


/* ---------------------------------------------------------
   Helpers
--------------------------------------------------------- */

// Small status pill (colour comes from the .rd-pill.is-* classes).
function rd_status_class(string $status): string
{
    return [
        'Pending'  => 'is-pending',
        'Verified' => 'is-verified',
        'Assigned' => 'is-assigned',
        'Ongoing'  => 'is-ongoing',
        'Resolved' => 'is-resolved',
        'Rejected' => 'is-rejected',
    ][$status] ?? 'is-pending';
}

// Friendly "2 days ago" text for a date.
function rd_time_ago(string $datetime): string
{
    $time = strtotime($datetime);
    if (!$time) {
        return '';
    }

    $diff = time() - $time;

    if ($diff < 60)       return 'Just now';
    if ($diff < 3600)     return (int) floor($diff / 60) . ' min ago';
    if ($diff < 86400)    return (int) floor($diff / 3600) . ' hr ago';
    if ($diff < 86400 * 7) {
        $days = (int) floor($diff / 86400);
        return $days . ($days === 1 ? ' day ago' : ' days ago');
    }

    return date('M d, Y', $time);
}

// Prints the results note + table (or empty state). Used for the first page
// load and for the live search response so both always look identical.
function rd_render_results(array $reports, int $matchingReports, string $search, string $selectedStatus): void
{
    $hasFilter = ($search !== '' || $selectedStatus !== '');
    ?>
    <p class="rd-results-note">
        <?php if ($matchingReports > 0): ?>
            Showing <strong><?= count($reports) ?></strong> of <strong><?= $matchingReports ?></strong> matching report(s)
        <?php else: ?>
            No reports match your search or selected filter.
        <?php endif; ?>
    </p>

    <?php if ($reports): ?>
        <div class="rd-table-wrap">
            <table class="rd-table">
                <thead>
                    <tr>
                        <th>Reference no.</th>
                        <th>Incident type</th>
                        <th>Location</th>
                        <th>Submitted</th>
                        <th>Status</th>
                        <th><span class="visually-hidden">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $i => $report): ?>
                        <tr style="--i:<?= (int) min($i, 12) ?>">
                            <td data-label="Reference no.">
                                <span class="rd-code"><?= e($report['report_code']) ?></span>
                            </td>
                            <td data-label="Incident type"><?= e($report['incident_type']) ?></td>
                            <td data-label="Location" class="rd-loc"><?= e($report['location']) ?></td>
                            <td data-label="Submitted" title="<?= e(date('M d, Y g:i A', strtotime($report['created_at']))) ?>">
                                <?= e(date('M d, Y', strtotime($report['created_at']))) ?>
                            </td>
                            <td data-label="Status">
                                <span class="rd-pill <?= e(rd_status_class($report['status'])) ?>">
                                    <?= e($report['status']) ?>
                                </span>
                            </td>
                            <td class="rd-action">
                                <a href="track_incident.php?id=<?= (int) $report['id'] ?>"
                                   data-track-incident
                                   class="rd-track-btn">
                                    Track
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="rd-empty">
            <div class="rd-empty-icon">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <?php if ($hasFilter): ?>
                        <circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>
                    <?php else: ?>
                        <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 11v6M9 14h6"/>
                    <?php endif; ?>
                </svg>
            </div>
            <h3><?= $hasFilter ? 'No matching reports' : 'No incident reports yet' ?></h3>
            <p>
                <?= $hasFilter
                    ? 'Try a different search term or status filter.'
                    : "You haven't submitted any incident reports. Start by creating your first report." ?>
            </p>
            <?php if (!$hasFilter): ?>
                <button type="button" class="rd-btn rd-btn-primary" data-open-report-modal>
                    Submit your first report
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php
}


// LIVE SEARCH RESPONSE: returns only the report results, without reloading the page.
if (($_GET['ajax'] ?? '') === '1') {
    ob_start();
    rd_render_results($reports, $matchingReports, $search, $selectedStatus);
    $html = ob_get_clean();

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'html'  => $html,
        'count' => $matchingReports,
        'shown' => count($reports)
    ]);
    exit;
}


/* ---------------------------------------------------------
   Page data for the welcome area
--------------------------------------------------------- */

$fullName  = (string) ($_SESSION['user']['full_name'] ?? 'Resident');
$firstName = trim(explode(' ', trim($fullName))[0] ?? '') ?: 'there';

// Greeting follows Philippine time regardless of the server setting.
try {
    $hour = (int) (new DateTime('now', new DateTimeZone('Asia/Manila')))->format('G');
} catch (Exception $ex) {
    $hour = (int) date('G');
}

if ($hour < 12) {
    $greeting = 'Good morning';
} elseif ($hour < 18) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}

// Progress tracker for the latest report.
$journeySteps = [
    ['Submitted',        'Report received'],
    ['Verified',         'Reviewed by staff'],
    ['Team responding',  'Response team assigned'],
    ['Resolved',         'Incident closed'],
];

$latestStatus = $latestReport['status'] ?? '';
$latestIsRejected = ($latestStatus === 'Rejected');
$latestStep = [
    'Pending'  => 0,
    'Verified' => 1,
    'Assigned' => 2,
    'Ongoing'  => 2,
    'Resolved' => 3,
][$latestStatus] ?? 0;

require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* =========================================================
   RESIDENT DASHBOARD
   Scoped to .rd-* so it never clashes with older styles.
========================================================= */

body:has(.rd-page) .site-footer { display: none !important; }

.rd-page {
    --rd-green: #245C35;
    --rd-green-mid: #347A45;
    --rd-green-deep: #173F29;
    --rd-green-soft: #EDF5EE;
    --rd-gold: #E8C94A;
    --rd-ink: #243229;
    --rd-muted: #6B7A70;
    --rd-line: #E2EAE3;
    --rd-ease: cubic-bezier(0.22, 1, 0.36, 1);

    padding: 30px 0 48px;
    color: var(--rd-ink);
    font-family: 'DM Sans', Arial, sans-serif;
}

.rd-page .container { max-width: 1180px; }

/* ---------- Welcome ---------- */

.rd-hero {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 30px 34px;
    border: 1px solid #DCE8DE;
    border-radius: 18px;
    background:
        radial-gradient(circle at 92% 0%, rgba(232, 201, 74, 0.20), transparent 38%),
        linear-gradient(115deg, #FFFFFF 0%, #F7FBF7 62%, #EAF3EB 100%);
    box-shadow: 0 8px 26px rgba(28, 65, 39, 0.05);
}

/* soft rings in the corner, a quiet nod to the home page */
.rd-hero::before,
.rd-hero::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    border: 1px solid rgba(52, 122, 69, 0.14);
    pointer-events: none;
}
.rd-hero::before { width: 260px; height: 260px; right: -60px; top: -110px; }
.rd-hero::after  { width: 400px; height: 400px; right: -130px; top: -170px; }

.rd-hero-text { position: relative; z-index: 1; min-width: 0; }

.rd-hello {
    display: block;
    margin-bottom: 6px;
    color: #4E7C5B;
    font-size: 14px;
    font-weight: 600;
}

.rd-hero h1 {
    margin: 0 0 8px;
    color: var(--rd-green-deep);
    font-family: 'Manrope', sans-serif;
    font-size: clamp(26px, 3.2vw, 36px);
    font-weight: 800;
    line-height: 1.15;
    overflow-wrap: anywhere;
}

.rd-hero p {
    max-width: 520px;
    margin: 0;
    color: var(--rd-muted);
    font-size: 14px;
    line-height: 1.65;
}

.rd-hero-actions { position: relative; z-index: 1; display: flex; gap: 10px; flex-shrink: 0; }

/* ---------- Buttons ---------- */

.rd-btn {
    position: relative;
    overflow: hidden;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 46px;
    padding: 0 20px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: transform .25s var(--rd-ease), box-shadow .25s ease, background .2s ease;
}

.rd-btn svg { width: 17px; height: 17px; fill: none; stroke: currentColor; stroke-width: 2.4; stroke-linecap: round; stroke-linejoin: round; transition: transform .3s var(--rd-ease); }

.rd-btn-primary {
    color: #fff;
    background: var(--rd-green);
    box-shadow: 0 6px 16px rgba(36, 92, 53, 0.22);
}

/* light sweep on hover */
.rd-btn-primary::before {
    content: "";
    position: absolute;
    top: 0; left: -80%;
    width: 50%; height: 100%;
    background: linear-gradient(120deg, transparent, rgba(255,255,255,.28), transparent);
    transform: skewX(-20deg);
    transition: left .7s var(--rd-ease);
}

.rd-btn-primary:hover { color: #fff; background: #19472B; transform: translateY(-2px); box-shadow: 0 10px 22px rgba(36,92,53,.3); }
.rd-btn-primary:hover::before { left: 130%; }
.rd-btn-primary:hover svg { transform: rotate(90deg); }
.rd-btn-primary:active { transform: translateY(0) scale(.98); }

.rd-btn:focus-visible,
.rd-stat:focus-visible,
.rd-track-btn:focus-visible,
.rd-link:focus-visible {
    outline: 3px solid rgba(40, 122, 70, 0.4);
    outline-offset: 2px;
}

/* ---------- Stat cards ---------- */

.rd-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-top: 20px;
}

.rd-stat {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 22px 24px;
    width: 100%;
    border: 1px solid var(--rd-line);
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(28, 65, 39, 0.04);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition: transform .3s var(--rd-ease), box-shadow .3s ease, border-color .3s ease;
}

.rd-stat:hover {
    transform: translateY(-4px);
    border-color: var(--tone, #BFD5C3);
    box-shadow: 0 14px 30px rgba(28, 65, 39, 0.10);
}

.rd-stat:active { transform: translateY(-1px) scale(.99); }

/* thin colour bar that grows on hover */
.rd-stat::after {
    content: "";
    position: absolute;
    left: 0; bottom: 0;
    height: 3px; width: 100%;
    background: var(--tone, var(--rd-green-mid));
    transform: scaleX(0);
    transform-origin: left;
    transition: transform .45s var(--rd-ease);
}
.rd-stat:hover::after { transform: scaleX(1); }

.rd-stat-icon {
    flex: 0 0 52px;
    width: 52px; height: 52px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    color: var(--tone, var(--rd-green-mid));
    background: var(--tone-soft, var(--rd-green-soft));
    transition: transform .4s var(--rd-ease);
}
.rd-stat:hover .rd-stat-icon { transform: scale(1.08) rotate(-5deg); }
.rd-stat-icon svg { width: 25px; height: 25px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

.rd-stat-body { min-width: 0; }
.rd-stat-label { display: block; color: #66756B; font-size: 12px; font-weight: 700; }
.rd-stat-value {
    display: block;
    margin: 3px 0 2px;
    color: var(--rd-green-deep);
    font-family: 'Manrope', sans-serif;
    font-size: 34px;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}
.rd-stat-hint { display: block; color: #8A968E; font-size: 12px; }

.rd-stat.tone-pending  { --tone: #C98A10; --tone-soft: #FFF4DB; }
.rd-stat.tone-resolved { --tone: #2E8A4F; --tone-soft: #E3F4E9; }

/* ---------- Latest report tracker ---------- */

.rd-latest {
    margin-top: 20px;
    padding: 24px 28px 26px;
    border: 1px solid var(--rd-line);
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 6px 22px rgba(28, 65, 39, 0.04);
}

.rd-latest-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 26px;
}

.rd-latest-title { margin: 0 0 4px; color: var(--rd-green-deep); font-family: 'Manrope', sans-serif; font-size: 17px; font-weight: 800; }
.rd-latest-sub { margin: 0; color: var(--rd-muted); font-size: 13px; }
.rd-latest-sub strong { color: var(--rd-green); }

.rd-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border: 1px solid #DCE7DD;
    border-radius: 9px;
    color: var(--rd-green-mid);
    background: #F7FAF7;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: background .2s ease, border-color .2s ease, transform .25s var(--rd-ease);
}
.rd-link:hover { color: var(--rd-green); background: var(--rd-green-soft); border-color: #BFD5C3; transform: translateX(2px); }
.rd-link svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-width: 2.4; stroke-linecap: round; stroke-linejoin: round; }

.rd-steps {
    --p: 0;
    position: relative;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    margin: 0; padding: 0; list-style: none;
}

/* track line behind the dots, and the green fill on top of it */
.rd-steps::before,
.rd-steps::after {
    content: "";
    position: absolute;
    top: 15px;
    left: 12.5%;
    height: 4px;
    border-radius: 4px;
}
.rd-steps::before { width: 75%; background: #E6EDE7; }
.rd-steps::after {
    width: calc(75% * var(--p) / 3);
    background: linear-gradient(90deg, var(--rd-green-mid), #7CC38F);
    transform-origin: left;
    animation: rdFill 1.2s var(--rd-ease) .6s backwards;
}

.rd-step { position: relative; z-index: 1; text-align: center; padding: 0 6px; }

.rd-step-dot {
    width: 34px; height: 34px;
    margin: 0 auto 11px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    color: #9AA79F;
    background: #fff;
    border: 3px solid #E0E8E1;
    font-size: 12px;
    font-weight: 800;
    transition: all .4s var(--rd-ease);
}
.rd-step-dot svg { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 3.2; stroke-linecap: round; stroke-linejoin: round; }

.rd-step.is-done .rd-step-dot { color: #fff; background: var(--rd-green-mid); border-color: var(--rd-green-mid); animation: rdPop .5s var(--rd-ease) backwards; animation-delay: calc(var(--n) * .22s + .5s); }

.rd-step.is-current .rd-step-dot {
    color: #fff;
    background: var(--rd-green);
    border-color: var(--rd-gold);
    animation: rdPop .5s var(--rd-ease) backwards, rdPulse 2.2s ease-out 1.6s infinite;
    animation-delay: calc(var(--n) * .22s + .5s), 1.6s;
}

.rd-step-name { display: block; color: #3C4C41; font-size: 13px; font-weight: 700; }
.rd-step-desc { display: block; margin-top: 2px; color: #8A968E; font-size: 11px; }
.rd-step:not(.is-done):not(.is-current) .rd-step-name { color: #98A39C; }

.rd-rejected {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid #F1D3D3;
    border-radius: 11px;
    color: #8F3030;
    background: #FFF4F4;
    font-size: 13px;
    line-height: 1.6;
}
.rd-rejected svg { flex: 0 0 20px; width: 20px; height: 20px; margin-top: 1px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

/* ---------- Reports card ---------- */

.rd-history {
    margin-top: 20px;
    padding: 26px 28px 28px;
    border: 1px solid var(--rd-line);
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 6px 22px rgba(28, 65, 39, 0.04);
    scroll-margin-top: 96px;
}

.rd-history-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.rd-history-head h2 { margin: 0 0 4px; color: var(--rd-green-deep); font-family: 'Manrope', sans-serif; font-size: 20px; font-weight: 800; }
.rd-history-head p { margin: 0; color: var(--rd-muted); font-size: 13px; }

.rd-tools {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin: 22px 0 16px;
}

.rd-search-form { display: flex; align-items: center; flex: 1 1 620px; flex-wrap: wrap; gap: 10px; }

.rd-search-field { position: relative; flex: 1 1 240px; min-width: 190px; }
.rd-search-field svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); width: 17px; height: 17px; fill: none; stroke: #8FA095; stroke-width: 2.2; stroke-linecap: round; pointer-events: none; transition: stroke .2s ease; }
.rd-search-field:focus-within svg { stroke: var(--rd-green-mid); }

.rd-input,
.rd-select {
    width: 100%;
    min-height: 46px;
    border: 1px solid #DCE7DD;
    border-radius: 10px;
    color: #26372B;
    background-color: #FBFCFB;
    font-family: inherit;
    font-size: 13px;
    transition: border-color .25s ease, box-shadow .25s ease, background-color .25s ease;
}
.rd-input { padding: 0 14px 0 41px; }
.rd-select { flex: 0 1 180px; min-width: 150px; padding: 0 14px; width: auto; }

.rd-input:focus,
.rd-select:focus {
    outline: none;
    background-color: #fff;
    border-color: var(--rd-green-mid);
    box-shadow: 0 0 0 4px rgba(52, 122, 69, 0.12);
}

.rd-clear { padding: 0 8px; min-height: 44px; display: inline-flex; align-items: center; color: #52715B; font-size: 13px; font-weight: 600; text-decoration: none; }
.rd-clear:hover { color: var(--rd-green); text-decoration: underline; }

.rd-viewtoggle {
    min-height: 42px;
    padding: 0 15px;
    display: inline-flex;
    align-items: center;
    border: 1px solid #DCE7DD;
    border-radius: 10px;
    color: var(--rd-green-mid);
    background: #F7FAF7;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: background .2s ease, border-color .2s ease;
}
.rd-viewtoggle:hover { color: var(--rd-green); background: var(--rd-green-soft); border-color: #BFD5C3; }

.rd-results-note { margin: 0 0 10px; color: #7A887F; font-size: 12px; }
.rd-results-note strong { color: #4B5D50; }

#reportResults { transition: opacity .2s ease; }
#reportResults.is-loading { opacity: .5; pointer-events: none; }

/* ---------- Table ---------- */

.rd-table-wrap { overflow-x: auto; border: 1px solid #EAF0EB; border-radius: 12px; }

.rd-table { width: 100%; margin: 0; border-collapse: collapse; font-size: 13px; }

.rd-table thead th {
    padding: 13px 16px;
    color: #6A796E;
    background: #F4F8F4;
    border-bottom: 1px solid #E3EBE4;
    font-size: 12px;
    font-weight: 700;
    text-align: left;
    white-space: nowrap;
}

.rd-table tbody td {
    padding: 15px 16px;
    color: #46554A;
    border-bottom: 1px solid #EEF2EE;
    vertical-align: middle;
}
.rd-table tbody tr:last-child td { border-bottom: 0; }

.rd-table tbody tr {
    transition: background .2s ease;
    animation: rdRow .55s var(--rd-ease) backwards;
    animation-delay: calc(var(--i, 0) * 45ms);
}
.rd-table tbody tr:hover { background: #F8FBF8; }

.rd-code { color: var(--rd-green); font-weight: 800; letter-spacing: .2px; }
.rd-loc { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rd-action { text-align: right; width: 1%; white-space: nowrap; }

/* status pill */
.rd-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 5px 12px 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    color: var(--c);
    background: var(--bg);
}
.rd-pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.rd-pill.is-pending  { --c: #A56A00; --bg: #FFF4DB; }
.rd-pill.is-verified { --c: #1F6F8B; --bg: #E1F2F8; }
.rd-pill.is-assigned { --c: #4B4FAE; --bg: #E8E9FA; }
.rd-pill.is-ongoing  { --c: #B25A12; --bg: #FDEBDC; }
.rd-pill.is-resolved { --c: #217A44; --bg: #E3F4E9; }
.rd-pill.is-rejected { --c: #B03A3A; --bg: #FCE8E8; }
.rd-pill.is-pending::before,
.rd-pill.is-ongoing::before { animation: rdBlink 1.8s ease-in-out infinite; }

.rd-track-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 14px;
    border: 1px solid var(--rd-green-mid);
    border-radius: 9px;
    color: var(--rd-green-mid);
    background: #fff;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: all .25s var(--rd-ease);
}
.rd-track-btn svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-width: 2.4; stroke-linecap: round; stroke-linejoin: round; transition: transform .3s var(--rd-ease); }
.rd-track-btn:hover { color: #fff; background: var(--rd-green-mid); }
.rd-track-btn:hover svg { transform: translateX(3px); }

/* empty state */
.rd-empty {
    padding: 46px 22px;
    text-align: center;
    border: 1px dashed #C9DACC;
    border-radius: 13px;
    background: #FBFDFB;
}
.rd-empty-icon { width: 56px; height: 56px; margin: 0 auto 14px; display: grid; place-items: center; border-radius: 16px; color: #287342; background: #EAF3EB; }
.rd-empty-icon svg { width: 27px; height: 27px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.rd-empty h3 { margin: 0 0 6px; color: #244B30; font-size: 17px; font-weight: 800; }
.rd-empty p { max-width: 380px; margin: 0 auto 18px; color: #758178; font-size: 13px; }

/* success alert */
.rd-success {
    display: flex;
    gap: 14px;
    align-items: flex-start;
    margin-top: 18px;
    padding: 16px 20px;
    border: 1px solid #CFE6D5;
    border-radius: 13px;
    color: #1F5C37;
    background: #EDF8F0;
    font-size: 13px;
    line-height: 1.6;
}
.rd-success-icon { flex: 0 0 30px; width: 30px; height: 30px; display: grid; place-items: center; border-radius: 50%; color: #fff; background: #2E8A4F; }
.rd-success-icon svg { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 3.2; stroke-linecap: round; stroke-linejoin: round; }
.rd-success strong { color: #174A2C; }
.rd-success .rd-success-title { display: block; font-size: 14px; margin-bottom: 2px; }

/* ---------- Entrance: one orchestrated sequence ---------- */

.rd-in { animation: rdRise .8s var(--rd-ease) backwards; animation-delay: calc(var(--d, 0) * 90ms + 80ms); }

@keyframes rdRise { from { opacity: 0; transform: translateY(22px); } to { opacity: 1; transform: translateY(0); } }
@keyframes rdRow  { from { opacity: 0; transform: translateX(-12px); } to { opacity: 1; transform: translateX(0); } }
@keyframes rdPop  { from { transform: scale(.4); opacity: 0; } to { transform: scale(1); opacity: 1; } }
@keyframes rdFill { from { transform: scaleX(0); } to { transform: scaleX(1); } }
@keyframes rdBlink { 50% { opacity: .35; } }
@keyframes rdPulse {
    0%   { box-shadow: 0 0 0 0 rgba(232, 201, 74, 0.55); }
    70%  { box-shadow: 0 0 0 12px rgba(232, 201, 74, 0); }
    100% { box-shadow: 0 0 0 0 rgba(232, 201, 74, 0); }
}

/* ---------- Responsive ---------- */

@media (max-width: 991px) {
    .rd-stats { grid-template-columns: 1fr; gap: 12px; }
}

@media (max-width: 767px) {
    .rd-page { padding: 20px 0 32px; }
    .rd-hero { flex-direction: column; align-items: flex-start; padding: 24px 22px; }
    .rd-hero-actions, .rd-hero-actions .rd-btn { width: 100%; }
    .rd-latest, .rd-history { padding: 20px 16px; }

    .rd-search-form { flex-direction: column; align-items: stretch; flex-basis: 100%; }
    .rd-search-field, .rd-select { flex: 1 1 auto; width: 100%; min-width: 0; }
    .rd-viewtoggle { width: 100%; justify-content: center; }

    /* steps stack vertically on phones */
    .rd-steps { grid-template-columns: 1fr; gap: 16px; }
    .rd-steps::before { top: 17px; bottom: 17px; left: 16px; width: 4px; height: auto; }
    .rd-steps::after  { display: none; }
    .rd-step { display: flex; align-items: center; gap: 14px; text-align: left; padding: 0; }
    .rd-step-dot { margin: 0; flex: 0 0 34px; }

    /* table rows become cards */
    .rd-table-wrap { border: 0; overflow: visible; }
    .rd-table thead { display: none; }
    .rd-table, .rd-table tbody, .rd-table tr, .rd-table td { display: block; width: 100%; }
    .rd-table tbody tr { margin-bottom: 12px; padding: 6px 14px; border: 1px solid #E6EDE7; border-radius: 12px; background: #fff; }
    .rd-table tbody td { display: flex; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid #F0F4F0; text-align: right; }
    .rd-table tbody td:last-child { border-bottom: 0; }
    .rd-table tbody td[data-label]::before { content: attr(data-label); flex: 0 0 auto; color: #7F8D83; font-size: 12px; font-weight: 600; text-align: left; }
    .rd-loc { max-width: none; white-space: normal; }
    .rd-action { width: 100%; text-align: right; }
    .rd-track-btn { width: 100%; justify-content: center; }
}

@media (prefers-reduced-motion: reduce) {
    .rd-page *, .rd-page *::before, .rd-page *::after {
        animation-duration: .01ms !important;
        animation-delay: 0s !important;
        transition-duration: .01ms !important;
    }
}
</style>

<section class="rd-page">
    <div class="container">

        <!-- WELCOME -->
        <div class="rd-hero rd-in" style="--d:0">
            <div class="rd-hero-text">
                <span class="rd-hello"><?= e($greeting) ?>,</span>
                <h1><?= e($firstName) ?> <span aria-hidden="true">&#128075;</span></h1>
                <p>
                    Report incidents in your community and follow the progress
                    of every report you have submitted.
                </p>
            </div>

            <div class="rd-hero-actions">
                <button type="button" class="rd-btn rd-btn-primary" data-open-report-modal>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Report an incident
                </button>
            </div>
        </div>

        <!-- SUCCESS MESSAGE -->
        <?php if (isset($_GET['submitted']) && $_GET['submitted'] === '1'): ?>
            <div class="rd-success rd-in" style="--d:1" role="status">
                <span class="rd-success-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>
                </span>
                <div>
                    <strong class="rd-success-title">Report submitted successfully</strong>
                    Your reference number is <strong><?= e($_GET['code'] ?? '') ?></strong>.
                    Your report is now waiting for review.
                </div>
            </div>
        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="rd-stats">
            <button type="button" class="rd-stat rd-in" style="--d:1" data-filter-status="" aria-label="Show all reports">
                <span class="rd-stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>
                </span>
                <span class="rd-stat-body">
                    <span class="rd-stat-label">Total reports</span>
                    <span class="rd-stat-value" data-count="<?= $totalReports ?>"><?= $totalReports ?></span>
                    <span class="rd-stat-hint">All submitted reports</span>
                </span>
            </button>

            <button type="button" class="rd-stat tone-pending rd-in" style="--d:2" data-filter-status="Pending" aria-label="Show pending reports">
                <span class="rd-stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <span class="rd-stat-body">
                    <span class="rd-stat-label">Pending</span>
                    <span class="rd-stat-value" data-count="<?= $pendingReports ?>"><?= $pendingReports ?></span>
                    <span class="rd-stat-hint">Awaiting review</span>
                </span>
            </button>

            <button type="button" class="rd-stat tone-resolved rd-in" style="--d:3" data-filter-status="Resolved" aria-label="Show resolved reports">
                <span class="rd-stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                </span>
                <span class="rd-stat-body">
                    <span class="rd-stat-label">Resolved</span>
                    <span class="rd-stat-value" data-count="<?= $resolvedReports ?>"><?= $resolvedReports ?></span>
                    <span class="rd-stat-hint">Marked as resolved</span>
                </span>
            </button>
        </div>

        <!-- LATEST REPORT PROGRESS -->
        <?php if ($latestReport): ?>
            <div class="rd-latest rd-in" style="--d:4">
                <div class="rd-latest-head">
                    <div>
                        <h2 class="rd-latest-title">Your latest report</h2>
                        <p class="rd-latest-sub">
                            <strong><?= e($latestReport['report_code']) ?></strong>
                            &middot; <?= e($latestReport['incident_type']) ?>
                            &middot; <?= e(rd_time_ago($latestReport['created_at'])) ?>
                        </p>
                    </div>

                    <a href="track_incident.php?id=<?= (int) $latestReport['id'] ?>" data-track-incident class="rd-link">
                        View details
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </div>

                <?php if ($latestIsRejected): ?>
                    <div class="rd-rejected" role="status">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5h.01"/></svg>
                        <div>
                            This report was not accepted. Open the details to read the reason
                            from the reviewer, then submit a new report if needed.
                        </div>
                    </div>
                <?php else: ?>
                    <ol class="rd-steps" style="--p:<?= (int) $latestStep ?>">
                        <?php foreach ($journeySteps as $n => [$stepName, $stepDesc]): ?>
                            <?php
                            $stateClass = $n < $latestStep ? 'is-done' : ($n === $latestStep ? 'is-current' : '');
                            // A resolved report finishes the last step too.
                            if ($latestStatus === 'Resolved' && $n === 3) {
                                $stateClass = 'is-done';
                            }
                            ?>
                            <li class="rd-step <?= $stateClass ?>" style="--n:<?= (int) $n ?>"
                                <?= $stateClass === 'is-current' ? 'aria-current="step"' : '' ?>>
                                <span class="rd-step-dot">
                                    <?php if ($stateClass === 'is-done'): ?>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>
                                    <?php else: ?>
                                        <?= (int) ($n + 1) ?>
                                    <?php endif; ?>
                                </span>
                                <span>
                                    <span class="rd-step-name"><?= e($stepName) ?></span>
                                    <span class="rd-step-desc"><?= e($stepDesc) ?></span>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- REPORT HISTORY -->
        <div class="rd-history rd-in" style="--d:5" id="reportHistory">
            <div class="rd-history-head">
                <div>
                    <h2>My incident reports</h2>
                    <p>View and track the reports you have submitted.</p>
                </div>

                <button type="button" class="rd-btn rd-btn-primary" data-open-report-modal>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    New report
                </button>
            </div>

            <!-- SEARCH AND FILTER -->
            <div class="rd-tools">
                <form method="GET" action="dashboard.php" class="rd-search-form" id="reportSearchForm">
                    <label class="rd-search-field">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                        <input
                            type="search"
                            name="search"
                            class="rd-input"
                            placeholder="Search by reference number, type, or location"
                            value="<?= e($search) ?>"
                            aria-label="Search incident reports"
                            id="reportSearchInput"
                            autocomplete="off"
                        >
                    </label>

                    <select name="status" class="rd-select" aria-label="Filter reports by status" id="reportStatusFilter">
                        <option value="">All statuses</option>
                        <?php foreach ($allowedStatuses as $statusOption): ?>
                            <option
                                value="<?= e($statusOption) ?>"
                                <?= $selectedStatus === $statusOption ? 'selected' : '' ?>
                            >
                                <?= e($statusOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <?php if ($viewAll): ?>
                        <input type="hidden" name="view_all" value="1">
                    <?php endif; ?>

                    <button type="submit" class="rd-btn rd-btn-primary" style="min-height:46px">Search</button>

                    <?php if ($search !== '' || $selectedStatus !== ''): ?>
                        <a href="dashboard.php<?= $viewAll ? '?view_all=1' : '' ?>" class="rd-clear">Clear</a>
                    <?php endif; ?>
                </form>

                <?php if ($matchingReports > 10 || $viewAll): ?>
                    <?php if ($viewAll): ?>
                        <a
                            class="rd-viewtoggle"
                            href="dashboard.php?<?= http_build_query(array_filter([
                                'search' => $search,
                                'status' => $selectedStatus
                            ], static fn($value) => $value !== '')) ?>"
                        >
                            Show recent 10
                        </a>
                    <?php else: ?>
                        <a
                            class="rd-viewtoggle"
                            href="dashboard.php?<?= http_build_query(array_filter([
                                'search' => $search,
                                'status' => $selectedStatus,
                                'view_all' => '1'
                            ], static fn($value) => $value !== '')) ?>"
                        >
                            View all reports (<?= $matchingReports ?>)
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div id="reportResults" aria-live="polite" aria-busy="false">
                <?php rd_render_results($reports, $matchingReports, $search, $selectedStatus); ?>
            </div>

        </div>
    </div>
</section>

<!-- REPORT INCIDENT MODAL -->
<div class="report-modal" id="reportIncidentModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="reportModalTitle">
    <div class="report-modal-backdrop" data-close-report-modal></div>
    <div class="report-modal-dialog">
        <div class="report-modal-header">
            <div>
                <span class="report-modal-eyebrow">RESIDENT PORTAL</span>
                <h2 id="reportModalTitle">Report an Incident</h2>
                <p>Complete the form below to submit your incident report.</p>
            </div>
            <button type="button" class="report-modal-close" aria-label="Close report form" data-close-report-modal>&times;</button>
        </div>
        <iframe
            id="reportIncidentFrame"
            title="Report an Incident Form"
            src="about:blank"
            loading="lazy"
        ></iframe>
    </div>
</div>

<style>
.report-modal { display:none; position:fixed; inset:0; z-index:2000; }
.report-modal.is-open { display:flex; align-items:center; justify-content:center; padding:18px; }
.report-modal.is-open .report-modal-backdrop { animation: rdFadeIn .3s ease both; }
.report-modal.is-open .report-modal-dialog { animation: rdModalIn .45s cubic-bezier(.22,1,.36,1) both; }
@keyframes rdFadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes rdModalIn { from { opacity: 0; transform: translateY(26px) scale(.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
.report-modal-backdrop { position:absolute; inset:0; background:rgba(15,32,21,.68); backdrop-filter:blur(3px); }
.report-modal-dialog { position:relative; z-index:1; display:flex; flex-direction:column; width:min(920px,96vw); height:min(92vh,900px); background:#F6F9F6; border:1px solid #DCE7DD; border-radius:16px; overflow:hidden; box-shadow:0 24px 80px rgba(0,0,0,.25); }
.report-modal-dialog > .report-modal-header { display:flex !important; flex:0 0 auto; min-height:86px; align-items:center; justify-content:space-between; gap:16px; padding:17px 24px; background:#218443 !important; background-image:linear-gradient(135deg,#176B35 0%,#2E9B55 100%) !important; border-bottom:1px solid #145B2D; box-sizing:border-box; }
.report-modal-dialog > .report-modal-header .report-modal-eyebrow { color:#D6F2DE !important; font-size:10px; font-weight:800; letter-spacing:1.5px; }
.report-modal-dialog > .report-modal-header h2 { margin:3px 0 2px; color:#fff !important; font-size:21px; font-weight:800; }
.report-modal-dialog > .report-modal-header p { margin:0; color:#E4F3E8 !important; font-size:12px; }
.report-modal-close { flex:0 0 38px; width:38px; height:38px; border:1px solid rgba(255,255,255,.35); border-radius:50%; color:#fff; background:rgba(255,255,255,.14); font-size:27px; line-height:1; transition: background .2s ease, transform .3s cubic-bezier(.22,1,.36,1); }
.report-modal-close:hover { background:rgba(255,255,255,.26); transform: rotate(90deg); }
#reportIncidentFrame { display:block; flex:1 1 auto; width:100%; min-height:0; border:0; background:#F6F9F6; }
body.report-modal-open { overflow:hidden; }
@media(max-width:650px) { .report-modal.is-open { padding:0; } .report-modal-dialog { width:100%; height:100%; border-radius:0; } .report-modal-header { padding:13px 16px; } .report-modal-header h2 { font-size:18px; } }
@media (prefers-reduced-motion: reduce) { .report-modal.is-open .report-modal-backdrop, .report-modal.is-open .report-modal-dialog { animation: none; } }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('reportIncidentModal');
    const frame = document.getElementById('reportIncidentFrame');
    if (!modal || !frame) return;

    // The buttons are re-created when search results refresh, so listen on the document.
    function openReportModal() {
        if (!frame.src || frame.src === 'about:blank') {
            frame.src = 'report_incident.php?embedded=1';
        }
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('report-modal-open');
    }

    function closeReportModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('report-modal-open');
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-open-report-modal]')) {
            openReportModal();
        }
    });

    modal.querySelectorAll('[data-close-report-modal]').forEach(button => {
        button.addEventListener('click', closeReportModal);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) closeReportModal();
    });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('reportSearchForm');
    const searchInput = document.getElementById('reportSearchInput');
    const statusFilter = document.getElementById('reportStatusFilter');
    const results = document.getElementById('reportResults');

    if (!form || !searchInput || !statusFilter || !results) return;

    let debounceTimer;
    let activeRequest = null;

    async function updateReports() {
        if (activeRequest) activeRequest.abort();
        activeRequest = new AbortController();

        const params = new URLSearchParams();
        params.set('ajax', '1');
        params.set('search', searchInput.value.trim());
        params.set('status', statusFilter.value);

        const viewAllInput = form.querySelector('input[name="view_all"]');
        if (viewAllInput && viewAllInput.value === '1') {
            params.set('view_all', '1');
        }

        results.setAttribute('aria-busy', 'true');
        results.classList.add('is-loading');

        try {
            const response = await fetch('dashboard.php?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeRequest.signal
            });

            if (!response.ok) throw new Error('Unable to load reports.');

            const data = await response.json();
            results.innerHTML = data.html;

            const cleanParams = new URLSearchParams();
            if (searchInput.value.trim()) cleanParams.set('search', searchInput.value.trim());
            if (statusFilter.value) cleanParams.set('status', statusFilter.value);
            if (viewAllInput && viewAllInput.value === '1') cleanParams.set('view_all', '1');

            const newUrl = 'dashboard.php' + (cleanParams.toString() ? '?' + cleanParams.toString() : '');
            window.history.replaceState({}, '', newUrl);
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error(error);
                results.insertAdjacentHTML(
                    'afterbegin',
                    '<p class="text-danger small">Could not refresh reports. Please try again.</p>'
                );
            }
        } finally {
            results.setAttribute('aria-busy', 'false');
            results.classList.remove('is-loading');
        }
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(updateReports, 300);
    });

    statusFilter.addEventListener('change', updateReports);

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        updateReports();
    });

    // Clicking a number card filters the list below it.
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-filter-status]').forEach(function (card) {
        card.addEventListener('click', function () {
            statusFilter.value = card.getAttribute('data-filter-status');
            if (card.getAttribute('data-filter-status') === '') {
                searchInput.value = '';
            }
            updateReports();

            const target = document.getElementById('reportHistory');
            if (target) {
                target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            }
        });
    });
});
</script>

<script>
/* Numbers count up once when the page opens. */
document.addEventListener('DOMContentLoaded', function () {
    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) return;

    document.querySelectorAll('[data-count]').forEach(function (el) {
        const target = parseInt(el.getAttribute('data-count'), 10) || 0;
        if (target === 0) return;

        const duration = 900;
        const delay = 450;
        let start = null;

        el.textContent = '0';

        function tick(now) {
            if (start === null) start = now;
            const t = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - t, 3);
            el.textContent = Math.round(target * eased);
            if (t < 1) requestAnimationFrame(tick);
        }

        setTimeout(function () { requestAnimationFrame(tick); }, delay);
    });
});
</script>

<!-- TRACK INCIDENT MODAL -->
<div class="report-modal" id="trackIncidentModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="trackModalTitle">
    <div class="report-modal-backdrop" data-close-track-modal></div>
    <div class="report-modal-dialog">
        <div class="report-modal-header">
            <div>
                <span class="report-modal-eyebrow">RESIDENT PORTAL</span>
                <h2 id="trackModalTitle">Incident Tracking</h2>
                <p>Monitor the status and response progress of your incident report.</p>
            </div>
            <button type="button" class="report-modal-close" aria-label="Close incident tracking" data-close-track-modal>&times;</button>
        </div>
        <iframe id="trackIncidentFrame" title="Incident Tracking" src="about:blank"></iframe>
    </div>
</div>

<style>
#trackIncidentFrame { display:block; flex:1 1 auto; width:100%; min-height:0; border:0; background:#F6F9F6; }
</style>

<script>
/* Track Incident opens in a popup instead of a new page.
   Listens on the document so it also works for rows that are
   re-drawn by the search / filter box. */
(function () {
    const modal = document.getElementById('trackIncidentModal');
    const frame = document.getElementById('trackIncidentFrame');
    if (!modal || !frame) return;

    function openTrackModal(url) {
        frame.src = url + (url.indexOf('?') > -1 ? '&' : '?') + 'embedded=1';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('report-modal-open');
    }

    function closeTrackModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('report-modal-open');
        frame.src = 'about:blank';
    }

    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-track-incident]');
        if (!link) return;
        // let "open in new tab" shortcuts behave normally
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        openTrackModal(link.getAttribute('href'));
    });

    modal.querySelectorAll('[data-close-track-modal]').forEach(function (el) {
        el.addEventListener('click', closeTrackModal);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) closeTrackModal();
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
