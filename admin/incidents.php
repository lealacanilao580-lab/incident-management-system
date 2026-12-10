<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Access denied.");
}


$pageTitle = "Incident Reports";

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');
$type = trim($_GET['type'] ?? '');
$review = trim($_GET['review'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$allowedStatuses = [
    'Pending', 'Verified', 'Assigned',
    'Ongoing', 'Resolved', 'Rejected'
];

$allowedTypes = [
    'Road / Traffic Accident',
    'Fire Incident',
    'Medical Emergency',
    'Theft / Robbery',
    'Physical Assault / Violence',
    'Public Disturbance',
    'Property Damage / Vandalism',
    'Missing Person',
    'Electrical / Utility Emergency'
];

$allowedReviewStatuses = ['pending_review', 'approved', 'rejected'];

$validDate = static function (string $value): bool {
    if ($value === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
if (!$validDate($dateFrom)) $dateFrom = '';
if (!$validDate($dateTo)) $dateTo = '';
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}


$sql = "
    SELECT incidents.*, users.full_name,
           (SELECT GROUP_CONCAT(rt.team_name ORDER BY ia.assigned_at DESC SEPARATOR ', ')
            FROM incident_assignments ia
            INNER JOIN response_teams rt ON rt.id = ia.team_id
            WHERE ia.incident_id = incidents.id
              AND ia.assignment_status <> 'Cancelled'
           ) AS assigned_team_names
    FROM incidents
    INNER JOIN users ON incidents.user_id = users.id
    WHERE 1=1
";
$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            incidents.report_code LIKE ?
            OR users.full_name LIKE ?
            OR incidents.location LIKE ?
        )
    ";
    $keyword = "%$search%";
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($status, $allowedStatuses, true)) {
    $sql .= " AND incidents.status = ?";
    $params[] = $status;
}

if (in_array($type, $allowedTypes, true)) {
    $sql .= " AND incidents.incident_type = ?";
    $params[] = $type;
}

if (in_array($review, $allowedReviewStatuses, true)) {
    $sql .= " AND incidents.review_status = ?";
    $params[] = $review;
}

if ($dateFrom !== '') {
    $sql .= " AND DATE(incidents.incident_date) >= ?";
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $sql .= " AND DATE(incidents.incident_date) <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY
    CASE WHEN incidents.review_status = 'pending_review' THEN 0 ELSE 1 END,
    incidents.created_at DESC
";

$isPrintMode = isset($_GET['print']) && $_GET['print'] === '1';

// Pagination: the screen loads one page at a time. Print mode still gets every matching report.
$settings = is_file(__DIR__ . '/../config/settings.php') ? (require __DIR__ . '/../config/settings.php') : [];
$perPage = max(5, min(100, (int)($settings['admin_incidents_per_page'] ?? 15)));

$countSql = "
    SELECT COUNT(*)
    FROM incidents
    INNER JOIN users ON incidents.user_id = users.id
    WHERE 1=1
" . substr($sql, strpos($sql, 'WHERE 1=1') + strlen('WHERE 1=1'));
$countSql = substr($countSql, 0, strpos($countSql, 'ORDER BY'));

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalReports = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalReports / $perPage));
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
$page = min((int)$page, $totalPages);

if (!$isPrintMode) {
    $sql .= " LIMIT " . (int)$perPage . " OFFSET " . (int)(($page - 1) * $perPage);
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$firstShown = $totalReports === 0 ? 0 : (($page - 1) * $perPage) + 1;
$lastShown = $totalReports === 0 ? 0 : $firstShown + count($reports) - 1;

// Query string for pagination links (keeps the current filters).
$pageLinkParams = array_filter([
    'search' => $search,
    'status' => in_array($status, $allowedStatuses, true) ? $status : '',
    'type' => in_array($type, $allowedTypes, true) ? $type : '',
    'review' => in_array($review, $allowedReviewStatuses, true) ? $review : '',
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
], static fn($v) => $v !== '');
$buildPageUrl = static function (int $targetPage) use ($pageLinkParams): string {
    return '?' . http_build_query($pageLinkParams + ['page' => $targetPage]);
};

$pendingDelayedCount = (int)$pdo->query("
    SELECT COUNT(*) FROM incidents
    WHERE reporting_type = 'delayed' AND review_status = 'pending_review'
")->fetchColumn();

/*
 * Print mode uses this same file (incidents.php?print=1).
 * No second PHP file is needed.
 */
if ($isPrintMode) {
    $statusCounts = [
        'Pending' => 0, 'Verified' => 0, 'Assigned' => 0,
        'Ongoing' => 0, 'Resolved' => 0, 'Rejected' => 0
    ];
    foreach ($reports as $row) {
        if (isset($statusCounts[$row['status']])) {
            $statusCounts[$row['status']]++;
        }
    }

    $rangeLabel = ($dateFrom || $dateTo)
        ? (($dateFrom ? date('M d, Y', strtotime($dateFrom)) : 'Beginning') . ' – ' .
           ($dateTo ? date('M d, Y', strtotime($dateTo)) : 'Present'))
        : 'All dates';
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Incident Reports - Print</title>
        <style>
            * { box-sizing: border-box; }
            body { margin: 0; padding: 28px; color: #263b30; font: 12px/1.45 Arial, sans-serif; }
            .print-actions { display:flex; justify-content:flex-end; gap:8px; margin-bottom:18px; }
            .print-actions button { border:0; border-radius:5px; padding:9px 14px; background:#236b45; color:#fff; font-weight:700; cursor:pointer; }
            .print-actions .secondary { background:#68756d; }
            .report-header { display:flex; justify-content:space-between; gap:20px; align-items:flex-start; border-bottom:2px solid #236b45; padding-bottom:14px; margin-bottom:16px; }
            h1 { margin:0 0 4px; font-size:21px; color:#174b35; }
            .subtitle, .muted { color:#68776e; }
            .meta { text-align:right; white-space:nowrap; }
            .summary { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin:14px 0 18px; }
            .summary div { padding:9px 11px; border:1px solid #dce7df; border-radius:6px; background:#f7faf8; }
            .summary strong { display:block; font-size:17px; color:#174b35; }
            .summary span { font-size:10px; color:#68776e; }
            table { width:100%; border-collapse:collapse; table-layout:fixed; }
            th, td { padding:7px 8px; border:1px solid #dce4de; text-align:left; vertical-align:top; overflow-wrap:anywhere; }
            th { background:#eef4ef; color:#345543; font-size:10px; text-transform:uppercase; }
            td { font-size:10px; }
            th:nth-child(1) { width:13%; } th:nth-child(2) { width:13%; }
            th:nth-child(3) { width:13%; } th:nth-child(4) { width:23%; }
            th:nth-child(5) { width:10%; } th:nth-child(6) { width:9%; } th:nth-child(7) { width:14%; } th:nth-child(8) { width:14%; }
            .empty { padding:24px; text-align:center; border:1px solid #dce4de; }
            @page { size:landscape; margin:12mm; }
            @media print { body { padding:0; } .print-actions { display:none; } thead { display:table-header-group; } tr { page-break-inside:avoid; } }
            @media screen and (max-width:700px) { body { padding:14px; } .summary { grid-template-columns:repeat(2,1fr); } .report-header { flex-direction:column; } .meta { text-align:left; } }
        
/* Date range + print controls, aligned with the search/filter row */
.incident-reports-page .incident-filter-form {
    grid-template-columns: minmax(210px, 1.5fr) repeat(3, minmax(130px, 1fr)) repeat(2, minmax(130px, .9fr));
    align-items: end;
    gap: 12px;
}
.incident-reports-page .incident-filter-form .form-control {
    min-height: 40px;
    font-size: 12px;
}
.incident-reports-page .filter-buttons {
    grid-column: 1 / -1;
    justify-content: flex-end;
    padding-top: 2px;
}
.incident-reports-page .filter-buttons .btn-print-reports {
    border: 1px solid #1f6743;
    background: #fff;
    color: #1f6743;
}
.incident-reports-page .filter-buttons .btn-print-reports:hover { background: #edf6f0; }
@media (max-width: 1200px) {
    .incident-reports-page .incident-filter-form { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .incident-reports-page .filter-buttons { grid-column: 1 / -1; }
}
@media (max-width: 700px) {
    .incident-reports-page .incident-filter-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .incident-reports-page .filter-search,
    .incident-reports-page .filter-buttons { grid-column: 1 / -1; }
    .incident-reports-page .filter-buttons { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); }
    .incident-reports-page .filter-buttons .btn { padding:8px 7px; }
}


/* Final alignment: keep date range and print control grouped at the left. */
.incident-reports-page .filter-bottom-row {
    display: flex !important;
    justify-content: flex-start !important;
    align-items: flex-end !important;
    gap: 12px !important;
    width: 100%;
}
.incident-reports-page .filter-bottom-row .date-range-group {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(160px, 190px)) !important;
    gap: 10px !important;
    margin: 0 !important;
}
.incident-reports-page .filter-bottom-row > .btn-print-reports {
    flex: 0 0 auto;
    margin: 0 !important;
}
@media (max-width: 650px) {
    .incident-reports-page .filter-bottom-row {
        align-items: stretch !important;
        flex-direction: column !important;
    }
    .incident-reports-page .filter-bottom-row .date-range-group {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        width: 100%;
    }
    .incident-reports-page .filter-bottom-row > .btn-print-reports {
        width: 100%;
    }
}

</style>
    </head>
    <body>
        <div class="print-actions">
            <button type="button" onclick="window.print()">Print Reports</button>
            <button type="button" class="secondary" onclick="window.close()">Close</button>
        </div>
        <header class="report-header">
            <div>
                <h1>Municipality of Lemery</h1>
                <strong>Incident Monitoring System — Incident Report Summary</strong>
                <div class="subtitle">Report period: <?= e($rangeLabel) ?></div>
            </div>
            <div class="meta">
                <strong>Generated:</strong> <?= e(date('M d, Y h:i A')) ?><br>
                <strong>Records found:</strong> <?= number_format(count($reports)) ?>
            </div>
        </header>
        <div class="summary">
            <div><strong><?= number_format(count($reports)) ?></strong><span>Total incidents in selected results</span></div>
            <div><strong><?= number_format($statusCounts['Pending']) ?></strong><span>Pending</span></div>
            <div><strong><?= number_format($statusCounts['Verified'] + $statusCounts['Assigned'] + $statusCounts['Ongoing']) ?></strong><span>Active / Under process</span></div>
            <div><strong><?= number_format($statusCounts['Resolved']) ?></strong><span>Resolved</span></div>
        </div>
        <?php if ($reports): ?>
            <table>
                <thead><tr>
                    <th>Reference No.</th><th>Reporter</th><th>Incident Type</th>
                    <th>Location</th><th>Incident Date</th><th>Status</th><th>Report Review</th><th>Assigned Team</th>
                </tr></thead>
                <tbody>
                <?php foreach ($reports as $report):
                    $reportingType = $report['reporting_type'] ?? 'recent';
                    $reviewStatus = $report['review_status'] ?? 'not_required';
                    $reviewLabel = $reportingType !== 'delayed' ? 'Standard report' : (
                        ['pending_review' => 'Pending Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'][$reviewStatus] ?? 'Not reviewed'
                    );
                ?>
                    <tr>
                        <td><?= e($report['report_code']) ?></td>
                        <td><?= e($report['full_name']) ?></td>
                        <td><?= e($report['incident_type']) ?></td>
                        <td><?= e($report['location']) ?></td>
                        <td><?= e(date('M d, Y', strtotime($report['incident_date']))) ?></td>
                        <td><?= e($report['status']) ?></td>
                        <td><?= e($reviewLabel) ?></td>
                        <td><?= e($report['assigned_team_names'] ?: 'Not assigned') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty">No incident reports match the selected filters and date range.</div>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* Delayed-report review labels */
.review-filter-badge,
.review-pending,
.review-approved,
.review-rejected {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    line-height: 1.25;
    font-weight: 750;
    white-space: nowrap;
}
.review-filter-badge,
.review-pending { background: #fff4d8; color: #805b00; }
.review-approved { background: #eaf5ec; color: #287a46; }
.review-rejected { background: #fcebec; color: #a8323e; }

/* ==================================================
   INCIDENT REPORTS - CONSISTENT ADMIN UI
================================================== */
.incident-reports-page {
    min-height: calc(100vh - 120px);
    padding: 22px 0 32px !important;
    background: #f6f8f6;
}
.incident-reports-page > .container {
    max-width: 1440px;
}
.incident-reports-page .admin-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin: 0 0 16px;
    padding: 0 0 14px;
    border-bottom: 1px solid #e5ece7;
}
.incident-reports-page .eyebrow {
    color: #43815d;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.3px;
}
.incident-reports-page .admin-heading h1 {
    color: #174b35;
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -.4px;
    margin: 5px 0 4px;
}
.incident-reports-page .admin-heading p {
    color: #748078;
    font-size: 12px;
    margin: 0;
    line-height: 1.5;
}
.incident-reports-page .admin-heading .btn {
    min-height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 13px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* Pending delayed-report notice */
.incident-reports-page .review-notice {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin: 0 0 13px;
    padding: 11px 14px;
    border: 1px solid #f0d79f;
    border-radius: 9px;
    background: #fffaf0;
}
.incident-reports-page .review-notice strong {
    display: block;
    color: #755315;
    font-size: 12px;
}
.incident-reports-page .review-notice small {
    display: block;
    margin-top: 2px;
    color: #8b7449;
    font-size: 10px;
}

/* Search and filter panel */
.incident-reports-page .filter-card {
    margin: 0 0 15px;
    padding: 15px 16px;
    border: 1px solid #e7eee9;
    border-radius: 11px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);
}
.incident-reports-page .incident-filter-form {
    display: grid;
    grid-template-columns: minmax(220px, 1.65fr) repeat(3, minmax(140px, 1fr)) auto;
    align-items: end;
    gap: 11px;
}
.incident-reports-page .incident-filter-form > div { min-width: 0; }
.incident-reports-page .incident-filter-form label {
    display: block;
    margin: 0 0 5px;
    color: #53645a;
    font-size: 10px;
    font-weight: 750;
}
.incident-reports-page .incident-filter-form .form-control {
    width: 100%;
    min-height: 38px;
    padding: 8px 10px;
    border: 1px solid #dce6df;
    border-radius: 7px;
    background-color: #fff;
    color: #34483b;
    font-size: 11px;
    box-shadow: none;
}
.incident-reports-page .incident-filter-form .form-control:focus {
    border-color: #6da783;
    box-shadow: 0 0 0 3px rgba(39, 115, 75, .09);
}
.incident-reports-page .filter-buttons {
    display: flex;
    gap: 7px;
}
.incident-reports-page .filter-buttons .btn {
    min-height: 38px;
    padding: 8px 12px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}
.incident-reports-page .filter-buttons .btn-green {
    background: #27734b;
    border-color: #27734b;
    color: #fff;
}
.incident-reports-page .filter-buttons .btn-light-outline {
    border: 1px solid #d6e1da;
    background: #fff;
    color: #496052;
}

/* Reports table card */
.incident-reports-page .admin-table-card {
    overflow: hidden;
    margin: 0;
    border: 1px solid #e7eee9;
    border-radius: 11px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);
}
.incident-reports-page .table-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 17px 11px;
    border-bottom: 1px solid #edf1ee;
}
.incident-reports-page .table-heading h2 {
    color: #214b35;
    font-size: 14px;
    font-weight: 750;
    margin: 0 0 3px;
}
.incident-reports-page .table-heading p {
    color: #89938c;
    font-size: 10px;
    margin: 0;
}
.incident-reports-page .admin-table {
    min-width: 960px;
    margin: 0;
}
.incident-reports-page .admin-table thead th {
    padding: 10px 11px;
    border-bottom: 1px solid #e8eee9;
    background: #f6f9f7;
    color: #64736a;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .4px;
    text-transform: uppercase;
    white-space: nowrap;
}
.incident-reports-page .admin-table tbody td {
    padding: 10px 11px;
    border-color: #edf1ee;
    color: #48574e;
    font-size: 10px;
    line-height: 1.45;
    vertical-align: middle;
}
.incident-reports-page .admin-table tbody tr:last-child td { border-bottom: 0; }
.incident-reports-page .admin-table tbody tr:hover { background: #fbfdfb; }
.incident-reports-page .admin-table td:first-child strong {
    color: #294b37;
    font-size: 10px;
    white-space: nowrap;
}
.incident-reports-page .admin-table td:nth-child(4) {
    min-width: 150px;
    max-width: 210px;
    overflow-wrap: anywhere;
}

/* Status and action labels */
.incident-reports-page .admin-table span.status-pending,
.incident-reports-page .admin-table span.status-verified,
.incident-reports-page .admin-table span.status-assigned,
.incident-reports-page .admin-table span.status-ongoing,
.incident-reports-page .admin-table span.status-resolved,
.incident-reports-page .admin-table span.status-rejected {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 70px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: 20px;
    font-size: 9px;
    line-height: 1.2;
    font-weight: 750;
    white-space: nowrap;
}
.incident-reports-page .admin-table span.status-pending {
    color: #79500a; background: #fff1cc; border-color: #f3d995;
}
.incident-reports-page .admin-table span.status-verified {
    color: #174f83; background: #e6f1ff; border-color: #c9def8;
}
.incident-reports-page .admin-table span.status-assigned {
    color: #4d347e; background: #eee7ff; border-color: #d9caf8;
}
.incident-reports-page .admin-table span.status-ongoing {
    color: #125d66; background: #def3f4; border-color: #bce4e7;
}
.incident-reports-page .admin-table span.status-resolved {
    color: #17643a; background: #e1f4e8; border-color: #bee5cb;
}
.incident-reports-page .admin-table span.status-rejected {
    color: #8a2525; background: #fde7e7; border-color: #f4caca;
}
.incident-reports-page .admin-table .action-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 9px;
    border: 1px solid #d5e7da;
    border-radius: 6px;
    background: #f5faf6;
    color: #287248;
    font-size: 10px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}
.incident-reports-page .admin-table .action-link:hover {
    border-color: #287248;
    background: #eaf5ed;
}
.incident-reports-page .admin-empty {
    padding: 30px 16px;
    text-align: center;
}
.incident-reports-page .admin-empty h3 {
    color: #355443;
    font-size: 14px;
    font-weight: 750;
    margin: 0 0 4px;
}
.incident-reports-page .admin-empty p {
    color: #89938c;
    font-size: 11px;
    margin: 0;
}

/* Responsive */
@media (max-width: 1100px) {
    .incident-reports-page .incident-filter-form {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .incident-reports-page .filter-search,
    .incident-reports-page .filter-buttons {
        grid-column: 1 / -1;
    }
    .incident-reports-page .filter-buttons { justify-content: flex-end; }
}
@media (max-width: 650px) {
    .incident-reports-page { padding: 16px 0 24px !important; }
    .incident-reports-page .admin-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 10px;
        margin-bottom: 12px;
    }
    .incident-reports-page .admin-heading h1 { font-size: 23px; }
    .incident-reports-page .incident-filter-form { grid-template-columns: 1fr; gap: 10px; }
    .incident-reports-page .filter-search,
    .incident-reports-page .filter-buttons { grid-column: auto; }
    .incident-reports-page .filter-buttons { justify-content: stretch; }
    .incident-reports-page .filter-buttons .btn { flex: 1; }
    .incident-reports-page .review-notice {
        align-items: flex-start;
        flex-direction: column;
    }
    .incident-reports-page .filter-card { padding: 13px; }
    .incident-reports-page .table-heading { padding: 13px; }
}


/* ==================================================
   TYPOGRAPHY + SPACING ALIGNMENT WITH ADMIN DASHBOARD
================================================== */
.incident-reports-page,
.incident-reports-page * {
    font-family: inherit;
}

/* Use the same type scale and weight hierarchy as dashboard.php */
.incident-reports-page .eyebrow {
    font-size: 10px;
    line-height: 1.4;
    font-weight: 800;
    letter-spacing: 1.35px;
}

.incident-reports-page .admin-heading h1 {
    font-size: clamp(25px, 3vw, 31px);
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.5px;
    margin: 6px 0 7px;
}

.incident-reports-page .admin-heading p {
    font-size: 13px;
    line-height: 1.6;
    font-weight: 400;
}

.incident-reports-page .admin-heading .btn {
    font-size: 12px;
    font-weight: 650;
    line-height: 1.35;
}

.incident-reports-page .review-notice strong {
    font-size: 12px;
    line-height: 1.4;
    font-weight: 750;
}
.incident-reports-page .review-notice small {
    font-size: 11px;
    line-height: 1.5;
}
.incident-reports-page .review-filter-badge,
.incident-reports-page .review-pending,
.incident-reports-page .review-approved,
.incident-reports-page .review-rejected {
    font-size: 10px;
    line-height: 1.3;
    font-weight: 750;
}

/* Filter labels and controls */
.incident-reports-page .incident-filter-form label {
    font-size: 11px;
    line-height: 1.4;
    font-weight: 700;
    margin-bottom: 6px;
}
.incident-reports-page .incident-filter-form .form-control {
    font-family: inherit;
    font-size: 12px;
    line-height: 1.4;
    min-height: 40px;
    padding: 9px 11px;
}
.incident-reports-page .filter-buttons .btn {
    font-size: 11px;
    line-height: 1.4;
    font-weight: 700;
    min-height: 40px;
    padding: 9px 13px;
}

/* Table heading matches dashboard's Recent Incident Reports card */
.incident-reports-page .table-heading {
    padding: 16px 20px 13px;
}
.incident-reports-page .table-heading h2 {
    font-size: 15px;
    line-height: 1.35;
    font-weight: 750;
    margin: 0 0 4px;
}
.incident-reports-page .table-heading p {
    font-size: 11px;
    line-height: 1.5;
}
.incident-reports-page .admin-table thead th {
    font-size: 10px;
    line-height: 1.35;
    font-weight: 750;
    letter-spacing: .4px;
    padding: 11px 13px;
}
.incident-reports-page .admin-table tbody td {
    font-size: 11px;
    line-height: 1.5;
    padding: 12px 13px;
}
.incident-reports-page .admin-table td:first-child strong {
    font-size: 11px;
    font-weight: 700;
}
.incident-reports-page .admin-table span.status-pending,
.incident-reports-page .admin-table span.status-verified,
.incident-reports-page .admin-table span.status-assigned,
.incident-reports-page .admin-table span.status-ongoing,
.incident-reports-page .admin-table span.status-resolved,
.incident-reports-page .admin-table span.status-rejected {
    font-size: 10px;
    line-height: 1.3;
    font-weight: 750;
    padding: 5px 9px;
}
.incident-reports-page .admin-table .action-link {
    font-size: 11px;
    line-height: 1.35;
    font-weight: 700;
    padding: 7px 10px;
}
.incident-reports-page .admin-empty h3 {
    font-size: 15px;
    line-height: 1.4;
}
.incident-reports-page .admin-empty p {
    font-size: 12px;
    line-height: 1.5;
}

/* More even vertical rhythm */
.incident-reports-page {
    padding-top: 20px !important;
    padding-bottom: 30px !important;
}
.incident-reports-page .admin-heading {
    margin-bottom: 15px;
    padding-bottom: 15px;
}
.incident-reports-page .filter-card {
    padding: 16px 18px;
    margin-bottom: 16px;
}
.incident-reports-page .admin-table-card {
    margin-top: 0;
}
.incident-reports-page .admin-table tbody tr:last-child td {
    padding-bottom: 12px;
}

@media (max-width: 650px) {
    .incident-reports-page .admin-heading h1 {
        font-size: 25px;
    }
    .incident-reports-page .admin-heading p {
        font-size: 12px;
    }
    .incident-reports-page .filter-card {
        padding: 14px;
    }
    .incident-reports-page .table-heading {
        padding: 14px 15px 12px;
    }
    .incident-reports-page .admin-table thead th {
        font-size: 9px;
    }
    .incident-reports-page .admin-table tbody td {
        font-size: 10px;
        padding: 10px 11px;
    }
}



/* Stable table columns: long locations wrap; dates stay on one line. */
.incident-reports-page .table-responsive {
    width: 100%;
    overflow-x: auto;
}
.incident-reports-page .admin-table {
    width: 100%;
    min-width: 1120px;
    table-layout: fixed;
}
.incident-reports-page .admin-table th:nth-child(1),
.incident-reports-page .admin-table td:nth-child(1) { width: 17%; }
.incident-reports-page .admin-table th:nth-child(2),
.incident-reports-page .admin-table td:nth-child(2) { width: 13%; }
.incident-reports-page .admin-table th:nth-child(3),
.incident-reports-page .admin-table td:nth-child(3) { width: 13%; }
.incident-reports-page .admin-table th:nth-child(4),
.incident-reports-page .admin-table td:nth-child(4) {
    width: 20%;
    white-space: normal;
    overflow-wrap: anywhere;
    word-break: normal;
}
.incident-reports-page .admin-table th:nth-child(5),
.incident-reports-page .admin-table td:nth-child(5) {
    width: 10%;
    white-space: nowrap;
}
.incident-reports-page .admin-table th:nth-child(6),
.incident-reports-page .admin-table td:nth-child(6) { width: 9%; }
.incident-reports-page .admin-table th:nth-child(7),
.incident-reports-page .admin-table td:nth-child(7) { width: 11%; }
.incident-reports-page .admin-table th:nth-child(8),
.incident-reports-page .admin-table td:nth-child(8) { width: 7%; }
.incident-reports-page .admin-table td {
    overflow: hidden;
}
.incident-reports-page .admin-table td:nth-child(4) {
    line-height: 1.45;
}
.incident-reports-page .live-search-status {
    min-height: 16px;
    margin: 7px 1px 0;
    color: #7b8980;
    font-size: 10px;
}
.incident-reports-page .filter-search {
    position: relative;
}
.incident-reports-page .filter-search .search-hint {
    display: block;
    margin-top: 5px;
    color: #89938c;
    font-size: 10px;
}
@media (max-width: 650px) {
    .incident-reports-page .admin-table {
        min-width: 1120px;
    }
}



/* Ensure the final Action column and its button are fully visible. */
.incident-reports-page .admin-table {
    min-width: 1180px !important;
}
.incident-reports-page .admin-table th:nth-child(1),
.incident-reports-page .admin-table td:nth-child(1) { width: 16% !important; }
.incident-reports-page .admin-table th:nth-child(2),
.incident-reports-page .admin-table td:nth-child(2) { width: 12% !important; }
.incident-reports-page .admin-table th:nth-child(3),
.incident-reports-page .admin-table td:nth-child(3) { width: 12% !important; }
.incident-reports-page .admin-table th:nth-child(4),
.incident-reports-page .admin-table td:nth-child(4) { width: 18% !important; }
.incident-reports-page .admin-table th:nth-child(5),
.incident-reports-page .admin-table td:nth-child(5) { width: 10% !important; }
.incident-reports-page .admin-table th:nth-child(6),
.incident-reports-page .admin-table td:nth-child(6) { width: 9% !important; }
.incident-reports-page .admin-table th:nth-child(7),
.incident-reports-page .admin-table td:nth-child(7) { width: 10% !important; }
.incident-reports-page .admin-table th:nth-child(8),
.incident-reports-page .admin-table td:nth-child(8) {
    width: 13% !important;
    min-width: 145px;
    text-align: center;
}
.incident-reports-page .admin-table td:last-child {
    overflow: visible !important;
}
.incident-reports-page .admin-table .action-link {
    min-width: 108px;
    min-height: 34px;
    padding: 7px 12px !important;
    font-size: 11px !important;
    line-height: 1.25 !important;
    white-space: nowrap !important;
    overflow: visible !important;
}


/* Group Date From and Date To together in one compact filter control. */
.incident-reports-page .date-range-group {
    display: grid;
    grid-template-columns: repeat(2, minmax(135px, 1fr));
    gap: 10px;
    min-width: 0;
}
.incident-reports-page .filter-buttons .btn-print-reports {
    border: 1px solid #27734b !important;
    background: #27734b !important;
    color: #fff !important;
}
.incident-reports-page .filter-buttons .btn-print-reports:hover {
    border-color: #1d5d3c !important;
    background: #1d5d3c !important;
    color: #fff !important;
}
.incident-reports-page .admin-table {
    min-width: 1390px !important;
}
.incident-reports-page .admin-table th:nth-child(8),
.incident-reports-page .admin-table td:nth-child(8) {
    width: 245px !important;
    min-width: 245px !important;
}
.incident-reports-page .assign-team-cell {
    min-width: 245px;
}
.incident-reports-page .btn-assign-team {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 34px;
    padding: 7px 12px;
    border: 1px solid #27734b;
    border-radius: 6px;
    background: #27734b;
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}
.incident-reports-page .btn-assign-team:hover {
    background: #1d5d3c;
    border-color: #1d5d3c;
    color: #fff;
}
@media (max-width: 1200px) {
    .incident-reports-page .date-range-group {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 700px) {
    .incident-reports-page .date-range-group {
        grid-column: 1 / -1;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}


/* Clear two-level filter layout: search/actions first, date range/print second. */
.incident-reports-page .incident-filter-form {
    display: flex !important;
    flex-direction: column;
    gap: 14px;
}
.incident-reports-page .filter-top-row {
    display: grid;
    grid-template-columns: minmax(230px, 1.65fr) minmax(125px, .8fr) minmax(170px, 1.1fr) minmax(185px, 1.15fr) auto;
    align-items: end;
    gap: 12px;
}
.incident-reports-page .filter-bottom-row {
    display: flex;
    align-items: end;
    justify-content: flex-start;
    gap: 18px;
    padding-top: 12px;
    border-top: 1px solid #edf1ee;
}
.incident-reports-page .filter-bottom-row .date-range-group {
    display: grid;
    grid-template-columns: repeat(2, minmax(175px, 210px));
    gap: 12px;
}
.incident-reports-page .filter-main-actions {
    display: flex;
    align-items: end;
    gap: 7px;
    white-space: nowrap;
}
.incident-reports-page .filter-bottom-row > .btn-print-reports {
    min-height: 40px;
    padding: 9px 16px;
    border: 1px solid #27734b;
    border-radius: 7px;
    background: #27734b;
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}
.incident-reports-page .filter-bottom-row > .btn-print-reports:hover {
    background: #1d5d3c;
    border-color: #1d5d3c;
    color: #fff;
}
@media (max-width: 1150px) {
    .incident-reports-page .filter-top-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .incident-reports-page .filter-top-row .filter-search,
    .incident-reports-page .filter-top-row .filter-main-actions {
        grid-column: 1 / -1;
    }
    .incident-reports-page .filter-main-actions { justify-content: flex-end; }
}
@media (max-width: 650px) {
    .incident-reports-page .filter-top-row { grid-template-columns: 1fr; }
    .incident-reports-page .filter-top-row .filter-search,
    .incident-reports-page .filter-top-row .filter-main-actions { grid-column: auto; }
    .incident-reports-page .filter-main-actions .btn { flex: 1; }
    .incident-reports-page .filter-bottom-row {
        align-items: stretch;
        flex-direction: column;
    }
    .incident-reports-page .filter-bottom-row .date-range-group {
        grid-template-columns: 1fr 1fr;
    }
    .incident-reports-page .filter-bottom-row > .btn-print-reports { width: 100%; }
}



/* Final table sizing: show the assigned team as text and keep Action separate. */
.incident-reports-page .admin-table {
    min-width: 1480px !important;
    table-layout: fixed !important;
}
.incident-reports-page .admin-table thead th {
    white-space: nowrap !important;
    overflow: visible !important;
    text-overflow: clip !important;
    padding-left: 13px !important;
    padding-right: 13px !important;
}
.incident-reports-page .admin-table th:nth-child(1),
.incident-reports-page .admin-table td:nth-child(1) { width: 13% !important; }
.incident-reports-page .admin-table th:nth-child(2),
.incident-reports-page .admin-table td:nth-child(2) { width: 11% !important; }
.incident-reports-page .admin-table th:nth-child(3),
.incident-reports-page .admin-table td:nth-child(3) { width: 12% !important; }
.incident-reports-page .admin-table th:nth-child(4),
.incident-reports-page .admin-table td:nth-child(4) { width: 17% !important; }
.incident-reports-page .admin-table th:nth-child(5),
.incident-reports-page .admin-table td:nth-child(5) { width: 9% !important; }
.incident-reports-page .admin-table th:nth-child(6),
.incident-reports-page .admin-table td:nth-child(6) { width: 9% !important; }
.incident-reports-page .admin-table th:nth-child(7),
.incident-reports-page .admin-table td:nth-child(7) { width: 11% !important; }
.incident-reports-page .admin-table th:nth-child(8),
.incident-reports-page .admin-table td:nth-child(8) {
    width: 12% !important;
    min-width: 185px !important;
    text-align: left !important;
}
.incident-reports-page .admin-table th:nth-child(9),
.incident-reports-page .admin-table td:nth-child(9) {
    width: 10% !important;
    min-width: 145px !important;
    text-align: center !important;
}
.incident-reports-page .admin-table td.assign-team-cell {
    white-space: normal !important;
    overflow-wrap: anywhere !important;
    line-height: 1.4;
}
.incident-reports-page .assigned-team-name {
    display: inline-block;
    color: #245b3d;
    font-size: 11px;
    font-weight: 700;
    white-space: normal;
    overflow-wrap: anywhere;
}
.incident-reports-page .assigned-team-empty {
    color: #7a867e;
    font-size: 11px;
}
.incident-reports-page .admin-table td:last-child {
    overflow: visible !important;
    white-space: nowrap !important;
}
.incident-reports-page .admin-table .action-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 116px;
    min-height: 36px;
    padding: 8px 12px !important;
    border-radius: 7px;
    white-space: nowrap !important;
    outline-offset: 2px;
}

</style>

<section class="section-pad admin-dashboard incident-reports-page">
    <div class="container">
        <div class="admin-heading">
            <div>
                <span class="eyebrow">INCIDENT MANAGEMENT</span>
                <h1>Incident Reports</h1>
                <p>Review and monitor reports submitted by residents.</p>

            </div>
        </div>

        <?php if ($pendingDelayedCount > 0): ?>
            <div class="review-notice">
                <div>
                    <strong><?= number_format($pendingDelayedCount) ?> delayed report(s) awaiting approval</strong>
                    <small>Review these reports before they can proceed.</small>
                </div>
                <span class="review-filter-badge">Requires attention</span>
            </div>
        <?php endif; ?>

        <div class="filter-card">
            <form method="GET" class="incident-filter-form" id="incidentFilterForm">
                <div class="filter-top-row">
                    <div class="filter-search">
                        <label for="search">Search Reports</label>
                        <input type="text" id="search" name="search" class="form-control"
                               placeholder="Search reference, reporter, or location..."
                               value="<?= e($search) ?>" autocomplete="off">
                    </div>

                    <div>
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Statuses</option>
                            <?php foreach ($allowedStatuses as $item): ?>
                                <option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="type">Incident Type</label>
                        <select name="type" id="type" class="form-control">
                            <option value="">All Categories</option>
                            <?php foreach ($allowedTypes as $item): ?>
                                <option value="<?= e($item) ?>" <?= $type === $item ? 'selected' : '' ?>><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="review">Delayed Report Review</label>
                        <select name="review" id="review" class="form-control">
                            <option value="">All Review States</option>
                            <option value="pending_review" <?= $review === 'pending_review' ? 'selected' : '' ?>>Pending Approval</option>
                            <option value="approved" <?= $review === 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="rejected" <?= $review === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>

                    <div class="filter-buttons filter-main-actions">
                        <button type="submit" class="btn btn-green">Apply</button>
                        <a href="incidents.php" class="btn btn-light-outline" id="resetFilters">Reset</a>
                    </div>
                </div>

                <div class="filter-bottom-row">
                    <div class="date-range-group">
                        <div>
                            <label for="date_from">Date From</label>
                            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                        </div>
                        <div>
                            <label for="date_to">Date To</label>
                            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                        </div>
                    </div>
                    <button type="button" class="btn btn-print-reports" id="printReports">Print Reports</button>
                </div>
            </form>
        </div>

        <div class="admin-table-card" id="incidentResults" aria-live="polite">
            <div class="table-heading">
                <div>
                    <h2>All Submitted Reports</h2>
                    <p>
                        <?php if ($totalReports > 0): ?>
                            Showing <?= number_format($firstShown) ?>&ndash;<?= number_format($lastShown) ?>
                            of <?= number_format($totalReports) ?> matching incident report(s).
                        <?php else: ?>
                            No matching incident reports.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <?php if ($reports): ?>
                <div class="table-responsive">
                    <table class="table admin-table">
                        <thead>
                            <tr>
                                <th>REFERENCE NO.</th>
                                <th>REPORTER</th>
                                <th>INCIDENT TYPE</th>
                                <th>LOCATION</th>
                                <th>DATE</th>
                                <th>STATUS</th>
                                <th>REPORT REVIEW</th>
                                <th>ASSIGN TEAM</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <?php
                                $statusClass = [
                                    'Pending' => 'status-pending',
                                    'Verified' => 'status-verified',
                                    'Assigned' => 'status-assigned',
                                    'Ongoing' => 'status-ongoing',
                                    'Resolved' => 'status-resolved',
                                    'Rejected' => 'status-rejected'
                                ][$report['status']] ?? 'status-pending';

                                $reportingType = $report['reporting_type'] ?? 'recent';
                                $reviewStatus = $report['review_status'] ?? 'not_required';
                                ?>
                                <tr>
                                    <td><strong><?= e($report['report_code']) ?></strong></td>
                                    <td><?= e($report['full_name']) ?></td>
                                    <td><?= e($report['incident_type']) ?></td>
                                    <td><?= e($report['location']) ?></td>
                                    <td><?= e(date('M d, Y', strtotime($report['incident_date']))) ?></td>
                                    <td><span class="<?= e($statusClass) ?>"><?= e($report['status']) ?></span></td>
                                    <td>
                                        <?php if ($reportingType === 'delayed'): ?>
                                            <?php if ($reviewStatus === 'pending_review'): ?>
                                                <span class="review-pending">Pending Approval</span>
                                            <?php elseif ($reviewStatus === 'approved'): ?>
                                                <span class="review-approved">Approved</span>
                                            <?php elseif ($reviewStatus === 'rejected'): ?>
                                                <span class="review-rejected">Rejected</span>
                                            <?php else: ?>
                                                <span class="text-muted">Not reviewed</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">Standard report</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="assign-team-cell">
                                        <?php if (!empty($report['assigned_team_names'])): ?>
                                            <span class="assigned-team-name">
                                                <?= e($report['assigned_team_names']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="assigned-team-empty">
                                                <?= in_array($report['status'], ['Pending', 'Verified'], true)
                                                    ? 'Not yet assigned'
                                                    : 'No team assigned' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button type="button" class="action-link js-open-incident-modal"
                                                data-url="./incident_details.php?id=<?= (int)$report['id'] ?>&amp;modal=1">
                                            View Details
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1):
                    $window = 2;
                    $startPage = max(1, $page - $window);
                    $endPage = min($totalPages, $page + $window);
                ?>
                    <nav class="report-pagination" aria-label="Incident report pages">
                        <a class="page-btn js-page-link <?= $page <= 1 ? 'is-disabled' : '' ?>"
                           href="<?= e($buildPageUrl(max(1, $page - 1))) ?>"
                           <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>&lsaquo; Prev</a>

                        <?php if ($startPage > 1): ?>
                            <a class="page-btn js-page-link" href="<?= e($buildPageUrl(1)) ?>">1</a>
                            <?php if ($startPage > 2): ?><span class="page-gap">&hellip;</span><?php endif; ?>
                        <?php endif; ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                            <a class="page-btn js-page-link <?= $p === $page ? 'is-current' : '' ?>"
                               href="<?= e($buildPageUrl($p)) ?>"
                               <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                        <?php endfor; ?>

                        <?php if ($endPage < $totalPages): ?>
                            <?php if ($endPage < $totalPages - 1): ?><span class="page-gap">&hellip;</span><?php endif; ?>
                            <a class="page-btn js-page-link" href="<?= e($buildPageUrl($totalPages)) ?>"><?= $totalPages ?></a>
                        <?php endif; ?>

                        <a class="page-btn js-page-link <?= $page >= $totalPages ? 'is-disabled' : '' ?>"
                           href="<?= e($buildPageUrl(min($totalPages, $page + 1))) ?>"
                           <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Next &rsaquo;</a>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="admin-empty">
                    <h3>No Matching Reports</h3>
                    <p>Try changing your search or filter selections.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Incident details modal: the existing details page is loaded in a compact frame,
     preserving its PHP actions, CSRF checks, notifications, and assignment history. -->
<div class="incident-modal-backdrop" id="incidentDetailsModal" aria-hidden="true">
    <section class="incident-modal" role="dialog" aria-modal="true" aria-labelledby="incidentModalTitle">
        <header class="incident-modal-header">
            <div>
                <span>INCIDENT MANAGEMENT</span>
                <h2 id="incidentModalTitle">Incident Details</h2>
                <p>Review the report and manage its response.</p>
            </div>
            <button type="button" class="incident-modal-close" id="closeIncidentModal" aria-label="Close">&times;</button>
        </header>
        <iframe id="incidentDetailsFrame" title="Incident details and management" loading="lazy"></iframe>
    </section>
</div>
<style>
.action-link.js-open-incident-modal { border:0; cursor:pointer; font:inherit; }
.incident-modal-backdrop { display:none; position:fixed; inset:0; z-index:3000; padding:24px; background:rgba(12,28,19,.62); backdrop-filter:blur(4px); align-items:center; justify-content:center; }
.incident-modal-backdrop.is-open { display:flex; }
.incident-modal { width:min(1180px,96vw); height:min(900px,92vh); display:flex; flex-direction:column; overflow:hidden; border-radius:18px; background:#fff; box-shadow:0 24px 80px rgba(0,0,0,.28); border:1px solid rgba(255,255,255,.5); }
.incident-modal-header { flex:0 0 auto; display:flex; justify-content:space-between; align-items:center; gap:18px; padding:17px 22px; color:#fff; background:linear-gradient(110deg,#17663d,#279653); }
.incident-modal-header, .incident-modal-header * { box-sizing:border-box; }
.incident-modal-header { min-height:86px; padding:14px 20px; background:linear-gradient(105deg,#14532D 0%,#167342 55%,#239653 100%); }
.incident-modal-header button { flex:0 0 auto; width:42px; height:42px; border:1px solid rgba(255,255,255,.55); border-radius:50%; color:#fff !important; background:rgba(255,255,255,.12); font-size:20px; line-height:1; }
.incident-modal-header button:hover { background:rgba(255,255,255,.22); }
.incident-modal { font-family:'DM Sans',Arial,sans-serif; }
.incident-modal-header span { display:block; margin-bottom:4px; color:#E7F5EA !important; font-family:'DM Sans',Arial,sans-serif !important; font-size:10px; font-weight:800; letter-spacing:1.5px; opacity:1; }
.incident-modal-header h2 { margin:0; color:#FFFFFF !important; font-family:'Manrope','DM Sans',Arial,sans-serif !important; font-size:21px; line-height:1.25; font-weight:800; }
.incident-modal-header p { margin:3px 0 0; color:#EAF5EC !important; font-family:'DM Sans',Arial,sans-serif !important; font-size:12px; line-height:1.4; opacity:1; }
.incident-modal-close { width:40px; height:40px; border:1px solid rgba(255,255,255,.45); border-radius:50%; background:rgba(255,255,255,.14); color:#fff; font-size:27px; line-height:1; cursor:pointer; }
.incident-modal iframe { display:block; flex:1 1 auto; width:100%; min-height:0; border:0; background:#f5f8f5; }
body.incident-modal-open { overflow:hidden; }
.report-pagination { display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:6px; padding:16px 12px 6px; }
.report-pagination .page-btn { min-width:36px; padding:7px 11px; border:1px solid #dce7df; border-radius:8px; background:#fff; color:#2f5d44; font-size:12px; font-weight:700; text-align:center; text-decoration:none; }
.report-pagination .page-btn:hover { background:#edf6f0; }
.report-pagination .page-btn.is-current { background:#287a46; border-color:#287a46; color:#fff; }
.report-pagination .page-btn.is-disabled { opacity:.45; pointer-events:none; }
.report-pagination .page-gap { color:#7d8d83; padding:0 4px; }
@media(max-width:700px) { .incident-modal-backdrop { padding:8px; } .incident-modal { width:100%; height:96vh; border-radius:12px; } .incident-modal-header { padding:13px 15px; } .incident-modal-header h2 { font-size:18px; } }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const incidentModal = document.getElementById('incidentDetailsModal');
    const incidentFrame = document.getElementById('incidentDetailsFrame');
    const closeIncidentModal = document.getElementById('closeIncidentModal');
    const closeModal = () => {
        incidentModal.classList.remove('is-open');
        incidentModal.setAttribute('aria-hidden', 'true');
        incidentFrame.src = 'about:blank';
        document.body.classList.remove('incident-modal-open');
    };
    // Delegated click handling also works after the report table is refreshed by filters/search.
    document.addEventListener('click', function (event) {
        const button = event.target.closest('.js-open-incident-modal');
        if (!button) return;

        const reportUrl = button.dataset.url;
        if (!reportUrl) return;

        incidentFrame.src = reportUrl;
        incidentModal.classList.add('is-open');
        incidentModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('incident-modal-open');
        closeIncidentModal.focus();
    });
    closeIncidentModal.addEventListener('click', closeModal);
    incidentModal.addEventListener('click', event => { if (event.target === incidentModal) closeModal(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && incidentModal.classList.contains('is-open')) closeModal(); });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('incidentFilterForm');
    const searchInput = document.getElementById('search');
    const resultsCard = document.getElementById('incidentResults');

    if (!form || !resultsCard) return;

    let debounceTimer = null;
    let activeController = null;

    function buildQueryString() {
        const params = new URLSearchParams(new FormData(form));
        for (const [key, value] of [...params.entries()]) {
            if (!String(value).trim()) params.delete(key);
        }
        return params.toString();
    }

    async function refreshResults(updateAddress = true, explicitUrl = null) {
        const query = buildQueryString();
        const targetUrl = explicitUrl || (window.location.pathname + (query ? '?' + query : ''));

        if (activeController) activeController.abort();
        activeController = new AbortController();

        resultsCard.classList.add('is-loading');
        resultsCard.style.opacity = '0.55';

        try {
            const response = await fetch(targetUrl, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeController.signal
            });

            if (!response.ok) throw new Error('Unable to load incident reports.');

            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const newCard = parsed.getElementById('incidentResults');

            if (!newCard) throw new Error('Incident results were not found.');

            resultsCard.innerHTML = newCard.innerHTML;
            resultsCard.style.opacity = '1';
            resultsCard.classList.remove('is-loading');

            if (updateAddress) {
                history.replaceState({}, '', targetUrl);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                resultsCard.style.opacity = '1';
                resultsCard.classList.remove('is-loading');
                console.error(error);
            }
        }
    }

    // Pagination links reload only the results card and keep the current filters.
    resultsCard.addEventListener('click', function (event) {
        const link = event.target.closest('a.js-page-link');
        if (!link) return;
        event.preventDefault();
        if (link.classList.contains('is-disabled')) return;
        refreshResults(true, window.location.pathname + link.getAttribute('href'));
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () {
                refreshResults(true);
            }, 300);
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        refreshResults(true);
    });

    form.querySelectorAll('select, input[type="date"]').forEach(function (control) {
        control.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            refreshResults(true);
        });
    });

    const printButton = document.getElementById('printReports');
    if (printButton) {
        printButton.addEventListener('click', function () {
            const params = new URLSearchParams(new FormData(form));
            for (const [key, value] of [...params.entries()]) {
                if (!String(value).trim()) params.delete(key);
            }
            params.set('print', '1');
            window.open(window.location.pathname + '?' + params.toString(), '_blank');
        });
    }

    const resetLink = form.querySelector('a[href="incidents.php"]');
    if (resetLink) {
        resetLink.addEventListener('click', function (event) {
            event.preventDefault();
            form.reset();
            if (searchInput) searchInput.value = '';
            refreshResults(true);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
