<?php

require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/../includes/functions.php';

require_once __DIR__ . '/../includes/overdue_functions.php';



require_login();



if (($_SESSION['user']['role'] ?? '') !== 'admin') {

    http_response_code(403);

    exit("Access denied.");

}



$pageTitle = "Admin Dashboard";

/* Overdue reminder: flag long-pending reports and nudge the Telegram group (sent after the page loads). */
$overdueHours = overdue_settings()['hours'];
$overdueTotal = overdue_count($pdo);
$overdueReports = $overdueTotal > 0 ? overdue_get_reports($pdo, 5) : [];

if ($overdueTotal > 0) {
    try {
        overdue_send_nudge($pdo);
    } catch (Throwable $e) {
        error_log('Overdue nudge failed: ' . $e->getMessage());
    }
}



/* Incident counts */

$summary = $pdo->query("

    SELECT

        COUNT(*) AS total,

        SUM(status = 'Pending') AS pending,

        SUM(status = 'Verified') AS verified,

        SUM(status = 'Assigned') AS assigned,

        SUM(status = 'Ongoing') AS ongoing,

        SUM(status = 'Resolved') AS resolved,

        SUM(status = 'Rejected') AS rejected

    FROM incidents

")->fetch(PDO::FETCH_ASSOC);



$total = (int)($summary['total'] ?? 0);

$pending = (int)($summary['pending'] ?? 0);

$verified = (int)($summary['verified'] ?? 0);

$assigned = (int)($summary['assigned'] ?? 0);

$ongoing = (int)($summary['ongoing'] ?? 0);

$resolved = (int)($summary['resolved'] ?? 0);

$rejected = (int)($summary['rejected'] ?? 0);



/* Delayed reports awaiting review */

$delayedPending = 0;

try {

    $delayedPending = (int)$pdo->query("

        SELECT COUNT(*) FROM incidents

        WHERE reporting_type = 'delayed'

          AND review_status = 'pending_review'

    ")->fetchColumn();

} catch (PDOException $e) {

    error_log('Delayed report count unavailable: ' . $e->getMessage());

}



/* Monthly reports for the last 12 months */

$monthlyLabels = [];

$monthlyValues = [];

$monthlyData = [];



$startDate = new DateTime('first day of this month');

$startDate->modify('-11 months');

$endDate = new DateTime('first day of next month');



$monthlyStmt = $pdo->prepare("

    SELECT YEAR(created_at) AS report_year,

           MONTH(created_at) AS report_month,

           COUNT(*) AS total

    FROM incidents

    WHERE created_at >= ? AND created_at < ?

    GROUP BY YEAR(created_at), MONTH(created_at)

    ORDER BY report_year, report_month

");

$monthlyStmt->execute([

    $startDate->format('Y-m-d 00:00:00'),

    $endDate->format('Y-m-d 00:00:00')

]);



foreach ($monthlyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

    $key = $row['report_year'] . '-' . str_pad($row['report_month'], 2, '0', STR_PAD_LEFT);

    $monthlyData[$key] = (int)$row['total'];

}



$monthCursor = clone $startDate;

for ($i = 0; $i < 12; $i++) {

    $key = $monthCursor->format('Y-m');

    $monthlyLabels[] = $monthCursor->format('M Y');

    $monthlyValues[] = $monthlyData[$key] ?? 0;

    $monthCursor->modify('+1 month');

}



/* Incident categories */

$categoryStmt = $pdo->query("

    SELECT incident_type, COUNT(*) AS total

    FROM incidents

    GROUP BY incident_type

    ORDER BY total DESC

");

$categoryLabels = [];

$categoryValues = [];

foreach ($categoryStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

    $categoryLabels[] = $row['incident_type'];

    $categoryValues[] = (int)$row['total'];

}



/* Incident statuses */

$statusLabels = ['Pending', 'Verified', 'Assigned', 'Ongoing', 'Resolved', 'Rejected'];

$statusValues = [$pending, $verified, $assigned, $ongoing, $resolved, $rejected];



/* Recent reports */

$recentStmt = $pdo->query("

    SELECT i.*, u.full_name

    FROM incidents i

    INNER JOIN users u ON i.user_id = u.id

    ORDER BY i.created_at DESC

    LIMIT 8

");

$recentReports = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

/* Mapped incident locations for the dashboard overview map */
$dashboardMapStmt = $pdo->query("
    SELECT id, report_code, incident_type, location, latitude, longitude, status
    FROM incidents
    WHERE latitude IS NOT NULL
      AND longitude IS NOT NULL
      AND latitude BETWEEN -90 AND 90
      AND longitude BETWEEN -180 AND 180
    ORDER BY created_at DESC
");
$dashboardMapIncidents = $dashboardMapStmt->fetchAll(PDO::FETCH_ASSOC);




require_once __DIR__ . '/../includes/header.php';

?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">




<section class="admin-dashboard section-pad">

    <div class="container">



        <div class="dashboard-print-header">
            <div class="dashboard-print-brand">
                <img src="../assets/images/lemery-seal.png" alt="Municipality of Lemery Seal">
                <div>
                    <h2>MUNICIPALITY OF LEMERY</h2>
                    <p>Batangas, Philippines</p>
                    <p>Incident Monitoring and Response Management System</p>
                </div>
            </div>
            <div class="dashboard-print-title">
                <h1>ADMIN DASHBOARD REPORT</h1>
                <p>Official summary of incident monitoring and response activities</p>
            </div>
            <div class="dashboard-print-meta">
                <span>Report Generated: <?= date('F d, Y h:i A') ?></span>
                <span>Prepared by: <?= e($_SESSION['user']['full_name']) ?></span>
            </div>
        </div>

        <div class="admin-heading">

            <div>

                <span class="eyebrow">ADMINISTRATION PORTAL</span>

                <h1>Dashboard Overview</h1>

                <p>

                    Welcome back, <?= e($_SESSION['user']['full_name']) ?>.

                    Here's the current incident monitoring overview.

                </p>

            </div>

            <div class="dashboard-heading-actions">

                <button type="button" class="btn btn-outline-success" onclick="window.print()">

                    <i class="bi bi-printer me-1"></i> Print Dashboard

                </button>

                <a href="incidents.php" class="btn btn-green">View All Incidents →</a>

            </div>

        </div>



        <?php if ($overdueTotal > 0): ?>
        <!-- OVERDUE REPORTS -->
        <div class="overdue-alert" role="alert">
            <div class="overdue-alert-head">
                <strong>&#9200; <?= number_format($overdueTotal) ?> report(s) overdue</strong>
                <span>Waiting in Pending for more than <?= (int)$overdueHours ?> hours</span>
                <a href="incidents.php?status=Pending" class="overdue-alert-link">View pending reports &rarr;</a>
            </div>
            <ul class="overdue-alert-list">
                <?php foreach ($overdueReports as $overdue): ?>
                    <li>
                        <a href="incidents.php?search=<?= urlencode($overdue['report_code']) ?>">
                            <strong><?= e($overdue['report_code']) ?></strong>
                        </a>
                        <?= e($overdue['incident_type']) ?>
                        <span class="overdue-alert-wait"><?= e(overdue_format_waiting((int)$overdue['hours_waiting'])) ?> waiting</span>
                    </li>
                <?php endforeach; ?>
                <?php if ($overdueTotal > count($overdueReports)): ?>
                    <li class="overdue-alert-more">and <?= number_format($overdueTotal - count($overdueReports)) ?> more</li>
                <?php endif; ?>
            </ul>
        </div>
        <style>
        .overdue-alert { margin: 18px 0 4px; padding: 14px 18px; border: 1px solid #f0c9a8; border-left: 5px solid #d9822b; border-radius: 12px; background: #fff7ee; color: #6b3d0f; }
        .overdue-alert-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; font-size: 14px; }
        .overdue-alert-head span { color: #8a5a2b; font-size: 13px; }
        .overdue-alert-link { margin-left: auto; font-weight: 700; font-size: 13px; color: #a5560f; text-decoration: none; }
        .overdue-alert-link:hover { text-decoration: underline; }
        .overdue-alert-list { list-style: none; margin: 10px 0 0; padding: 0; display: grid; gap: 4px; font-size: 13px; }
        .overdue-alert-list a { color: #6b3d0f; text-decoration: none; }
        .overdue-alert-list a:hover { text-decoration: underline; }
        .overdue-alert-wait { margin-left: 6px; padding: 2px 8px; border-radius: 12px; background: #fde6cc; font-size: 11px; font-weight: 700; }
        .overdue-alert-more { color: #8a5a2b; }
        @media print { .overdue-alert { display: none; } }
        </style>
        <?php endif; ?>

        <!-- OVERVIEW CARDS -->

        <div class="row g-4 mt-2">

            <div class="col-md-6 col-xl-3">

                <div class="admin-stat-card">

                    <div class="stat-top"><span>Total Incidents</span><span class="admin-stat-icon">▤</span></div>

                    <h2 data-live-count="total"><?= number_format($total) ?></h2>

                    <p>All submitted reports</p>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="admin-stat-card pending-stat">

                    <div class="stat-top"><span>Pending</span><span class="admin-stat-icon">◷</span></div>

                    <h2 data-live-count="pending"><?= number_format($pending) ?></h2>

                    <p>Waiting for verification</p>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="admin-stat-card ongoing-stat">

                    <div class="stat-top"><span>Ongoing</span><span class="admin-stat-icon">↻</span></div>

                    <h2 data-live-count="ongoing"><?= number_format($ongoing) ?></h2>

                    <p>Currently being handled</p>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="admin-stat-card resolved-stat">

                    <div class="stat-top"><span>Resolved</span><span class="admin-stat-icon">✓</span></div>

                    <h2 data-live-count="resolved"><?= number_format($resolved) ?></h2>

                    <p>Completed incidents</p>

                </div>

            </div>



            <?php if ($delayedPending > 0): ?>

                <div class="col-12">

                    <a href="incidents.php" class="delayed-review-notice">

                        <span>

                            <strong><?= number_format($delayedPending) ?> delayed report<?= $delayedPending === 1 ? '' : 's' ?> awaiting review</strong>

                            <small>Review these reports before they can proceed.</small>

                        </span>

                        <span class="notice-action">Review Reports →</span>

                    </a>

                </div>

            <?php endif; ?>

        </div>



        <!-- INCIDENT LOCATION MAP -->
        <div class="dashboard-map-card">
            <div class="dashboard-map-heading">
                <div>
                    <span class="eyebrow">LIVE INCIDENT MONITORING</span>
                    <h2>Reported Incident Locations</h2>
                    <p>View the geographical locations of incidents reported in Lemery, Batangas.</p>
                </div>
                <a href="incident_map.php" class="btn btn-green-outline">Open Full Incident Map →</a>
            </div>
            <?php if ($dashboardMapIncidents): ?>
                <div id="dashboardIncidentMap" aria-label="Map showing reported incident locations"></div>
            <?php else: ?>
                <div class="dashboard-map-empty">No incidents with valid map coordinates are currently available.</div>
            <?php endif; ?>
            <div class="dashboard-map-footer">
                <span><strong><?= count($dashboardMapIncidents) ?></strong> mapped incident(s)</span>
                <a href="incident_map.php">View map details</a>
            </div>
        </div>

        <!-- ANALYTICS -->

        <div class="dashboard-section-heading">

            <div>

                <span class="eyebrow">SYSTEM INSIGHTS</span>

                <h2>Incident Statistics and Analytics</h2>

                <p>Monitor incident patterns, categories, and current report statuses.</p>

            </div>

        </div>



        <div class="analytics-card mb-4">

            <div class="analytics-card-header">

                <div>

                    <h5>Monthly Incident Reports</h5>

                    <p>Number of incidents reported during the past 12 months.</p>

                </div>

            </div>

            <div class="chart-container monthly-chart"><canvas id="monthlyChart"></canvas></div>

        </div>



        <div class="row g-4 mb-4">

            <div class="col-12 col-xl-6">

                <div class="analytics-card h-100">

                    <div class="analytics-card-header">

                        <div>

                            <h5>Incidents by Category</h5>

                            <p>Distribution of reported incident types.</p>

                        </div>

                    </div>

                    <div class="chart-container"><canvas id="categoryChart"></canvas></div>

                </div>

            </div>

            <div class="col-12 col-xl-6">

                <div class="analytics-card h-100">

                    <div class="analytics-card-header">

                        <div>

                            <h5>Incident Status Distribution</h5>

                            <p>Current status of all recorded incidents.</p>

                        </div>

                    </div>

                    <div class="chart-container"><canvas id="statusChart"></canvas></div>

                </div>

            </div>

        </div>



        <div class="analytics-card mb-4">

            <div class="analytics-card-header">

                <div>

                    <h5>Detailed Status Summary</h5>

                    <p>Number and percentage of incidents under each status.</p>

                </div>

            </div>

            <div class="table-responsive">

                <table class="table align-middle mb-0 dashboard-analytics-table">

                    <thead>

                        <tr><th>Incident Status</th><th>Total Reports</th><th>Percentage</th></tr>

                    </thead>

                    <tbody>

                        <?php foreach ($statusLabels as $index => $status): ?>

                            <?php

                            $count = $statusValues[$index];

                            $percentage = $total > 0 ? ($count / $total) * 100 : 0;

                            ?>

                            <tr>

                                <td>

                                    <span class="status-dot status-<?= e(strtolower($status)) ?>"></span>

                                    <?= e($status) ?>

                                </td>

                                <td class="fw-semibold"><?= number_format($count) ?></td>

                                <td>

                                    <div class="d-flex align-items-center gap-2">

                                        <div class="progress flex-grow-1">

                                            <div class="progress-bar"

                                                 role="progressbar"

                                                 style="width: <?= number_format($percentage, 2, '.', '') ?>%;"

                                                 aria-valuenow="<?= number_format($percentage, 2, '.', '') ?>"

                                                 aria-valuemin="0" aria-valuemax="100"></div>

                                        </div>

                                        <small class="text-muted"><?= number_format($percentage, 1) ?>%</small>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </div>



        <!-- RECENT INCIDENTS -->

        <div class="admin-table-card">

            <div class="table-heading">

                <div>

                    <h2>Recent Incident Reports</h2>

                    <p>Latest submissions from residents.</p>

                </div>

                <a href="incidents.php" class="view-all-link">View All Reports →</a>

            </div>



            <?php if ($recentReports): ?>

                <div class="table-responsive">

                    <table class="table admin-table">

                        <thead>

                            <tr>

                                <th>REFERENCE NO.</th><th>REPORTER</th><th>INCIDENT TYPE</th>

                                <th>DATE SUBMITTED</th><th>STATUS</th><th>ACTION</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($recentReports as $report): ?>

                                <?php

                                $statusClass = [

                                    'Pending' => 'status-pending',

                                    'Verified' => 'status-verified',

                                    'Assigned' => 'status-assigned',

                                    'Ongoing' => 'status-ongoing',

                                    'Resolved' => 'status-resolved',

                                    'Rejected' => 'status-rejected'

                                ][$report['status']] ?? 'status-pending';

                                ?>

                                <tr>

                                    <td><strong><?= e($report['report_code']) ?></strong></td>

                                    <td><?= e($report['full_name']) ?></td>

                                    <td><?= e($report['incident_type']) ?></td>

                                    <td><?= e(date('M d, Y', strtotime($report['created_at']))) ?></td>

                                    <td><span class="<?= e($statusClass) ?>"><?= e($report['status']) ?></span></td>

                                    <td>

                                        <a href="incident_details.php?id=<?= (int)$report['id'] ?>" class="action-link">

                                            View Details

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="admin-empty">

                    <h3>No Incident Reports Yet</h3>

                    <p>Submitted resident reports will appear here.</p>

                </div>

            <?php endif; ?>

        </div>

    </div>

</section>



<style>

/* ==================================================

   ADMIN DASHBOARD - CLEAN, BALANCED LAYOUT

\================================================== */

.admin-dashboard {

    padding: 30px 0 46px;

    background: #f6f8f6;

    min-height: calc(100vh - 120px);

}



.admin-dashboard > .container {

    max-width: 1420px;

}



/* Header */

.admin-dashboard .admin-heading {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 24px;

    padding: 4px 0 22px;

    border-bottom: 1px solid #e5ece7;

}



.admin-dashboard .admin-heading h1 {

    color: #174b35;

    font-size: clamp(25px, 3vw, 31px);

    font-weight: 750;

    letter-spacing: -0.5px;

    margin: 6px 0 7px;

}



.admin-dashboard .admin-heading p {

    color: #748078;

    font-size: 13px;

    margin: 0;

    line-height: 1.6;

}



.admin-dashboard .eyebrow {

    color: #43815d;

    font-size: 10px;

    font-weight: 800;

    letter-spacing: 1.35px;

}



.admin-dashboard .dashboard-heading-actions {

    display: flex;

    flex-wrap: wrap;

    gap: 9px;

    flex-shrink: 0;

}



.admin-dashboard .dashboard-heading-actions .btn {

    min-height: 40px;

    display: inline-flex;

    align-items: center;

    justify-content: center;

    border-radius: 8px;

    padding: 9px 14px;

    font-size: 12px;

    font-weight: 650;

}



/* Top summary cards */

.admin-dashboard .row\.g-4.mt-2 {

    --bs-gutter-x: 16px;

    --bs-gutter-y: 16px;

    margin-top: 16px !important;

}



.admin-dashboard .admin-stat-card {

    position: relative;

    height: 100%;

    min-height: 136px;

    padding: 19px 20px;

    border: 1px solid #e7eee9;

    border-radius: 12px;

    background: #fff;

    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);

    transition: transform .18s ease, box-shadow .18s ease;

}



.admin-dashboard .admin-stat-card:hover {

    transform: translateY(-2px);

    box-shadow: 0 7px 18px rgba(25, 65, 45, .07);

}



.admin-dashboard .stat-top {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    color: #68776e;

    font-size: 12px;

    font-weight: 650;

}



.admin-dashboard .admin-stat-icon {

    width: 34px;

    height: 34px;

    display: inline-flex;

    align-items: center;

    justify-content: center;

    border-radius: 9px;

    background: #edf5ef;

    color: #287248;

    font-size: 17px;

}



.admin-dashboard .admin-stat-card h2 {

    color: #203c2d;

    font-size: 29px;

    line-height: 1.1;

    font-weight: 780;

    margin: 14px 0 4px;

}



.admin-dashboard .admin-stat-card p {

    color: #89938c;

    font-size: 11px;

    margin: 0;

}



.admin-dashboard .admin-stat-card.pending-stat .admin-stat-icon {

    color: #a97818;

    background: #fff5df;

}

.admin-dashboard .admin-stat-card.ongoing-stat .admin-stat-icon {

    color: #356fae;

    background: #edf3ff;

}

.admin-dashboard .admin-stat-card.resolved-stat .admin-stat-icon {

    color: #23804a;

    background: #eaf6ee;

}



/* Delayed report notice */

.admin-dashboard .delayed-review-notice {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 16px;

    padding: 14px 17px;

    border: 1px solid #f0d79f;

    border-radius: 10px;

    background: #fffaf0;

    color: #755315;

    text-decoration: none;

    transition: background .18s ease;

}

.admin-dashboard .delayed-review-notice:hover {

    background: #fff5df;

}

.admin-dashboard .delayed-review-notice strong,

.admin-dashboard .delayed-review-notice small {

    display: block;

}

.admin-dashboard .delayed-review-notice strong {

    font-size: 13px;

}

.admin-dashboard .delayed-review-notice small {

    margin-top: 3px;

    color: #8b7449;

    font-size: 11px;

}

.admin-dashboard .delayed-review-notice .notice-action {

    font-size: 12px;

    font-weight: 750;

    white-space: nowrap;

}



/* Analytics section heading */

.admin-dashboard .dashboard-section-heading {

    margin: 34px 0 17px;

}

.admin-dashboard .dashboard-section-heading h2 {

    color: #174b35;

    font-size: 21px;

    font-weight: 750;

    letter-spacing: -.2px;

    margin: 5px 0 4px;

}

.admin-dashboard .dashboard-section-heading p {

    color: #89938c;

    font-size: 12px;

    margin: 0;

}



/* Chart and summary panels */

.admin-dashboard .analytics-card,

.admin-dashboard .admin-table-card {

    background: #fff;

    border: 1px solid #e7eee9;

    border-radius: 12px;

    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);

}



.admin-dashboard .analytics-card {

    padding: 20px 21px;

}



.admin-dashboard .analytics-card-header {

    display: flex;

    justify-content: space-between;

    align-items: flex-start;

    gap: 14px;

    margin-bottom: 15px;

}



.admin-dashboard .analytics-card-header h5 {

    color: #214b35;

    font-size: 14px;

    font-weight: 750;

    margin: 0 0 4px;

}

.admin-dashboard .analytics-card-header p {

    color: #89938c;

    font-size: 11px;

    line-height: 1.5;

    margin: 0;

}



.admin-dashboard .chart-container {

    position: relative;

    width: 100%;

    height: 270px;

}

.admin-dashboard .monthly-chart {

    height: 285px;

}



/* Chart row spacing */

.admin-dashboard .row\.g-4.mb-4 {

    --bs-gutter-x: 16px;

    --bs-gutter-y: 16px;

}



/* Status summary table */

.admin-dashboard .dashboard-analytics-table {

    margin: 0;

}

.admin-dashboard .dashboard-analytics-table thead th {

    background: #f6f9f7;

    color: #68776e;

    font-size: 10px;

    font-weight: 750;

    letter-spacing: .45px;

    text-transform: uppercase;

    white-space: nowrap;

    padding: 11px 12px;

    border-bottom: 1px solid #e8eee9;

}

.admin-dashboard .dashboard-analytics-table tbody td {

    color: #48574e;

    font-size: 12px;

    padding: 11px 12px;

    border-color: #edf1ee;

    vertical-align: middle;

}

.admin-dashboard .dashboard-analytics-table tbody tr:last-child td {

    border-bottom: 0;

}

.admin-dashboard .dashboard-analytics-table .progress {

    height: 7px;

    min-width: 80px;

    background: #edf2ee;

    border-radius: 20px;

}

.admin-dashboard .dashboard-analytics-table .progress-bar {

    background: #27734b;

    border-radius: 20px;

}

.admin-dashboard .status-dot {

    display: inline-block;

    width: 8px;

    height: 8px;

    border-radius: 50%;

    margin-right: 7px;

}

.admin-dashboard .status-pending { background: #e5a52c; }

.admin-dashboard .status-verified { background: #3983c7; }

.admin-dashboard .status-assigned { background: #8064bd; }

.admin-dashboard .status-ongoing { background: #2697a5; }

.admin-dashboard .status-resolved { background: #29965a; }

.admin-dashboard .status-rejected { background: #d65353; }



/* Recent reports table */

.admin-dashboard .admin-table-card {

    overflow: hidden;

    margin-top: 0;

}

.admin-dashboard .table-heading {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 14px;

    padding: 19px 21px 14px;

    border-bottom: 1px solid #edf1ee;

}

.admin-dashboard .table-heading h2 {

    color: #214b35;

    font-size: 15px;

    font-weight: 750;

    margin: 0 0 4px;

}

.admin-dashboard .table-heading p {

    color: #89938c;

    font-size: 11px;

    margin: 0;

}

.admin-dashboard .view-all-link {

    color: #287248;

    font-size: 11px;

    font-weight: 750;

    text-decoration: none;

    white-space: nowrap;

}

.admin-dashboard .view-all-link:hover {

    color: #174b35;

    text-decoration: underline;

}

.admin-dashboard .admin-table {

    margin: 0;

}

.admin-dashboard .admin-table thead th {

    background: #f6f9f7;

    color: #68776e;

    font-size: 10px;

    font-weight: 750;

    letter-spacing: .4px;

    white-space: nowrap;

    padding: 12px 13px;

    border-bottom: 1px solid #e8eee9;

}

.admin-dashboard .admin-table tbody td {

    color: #48574e;

    font-size: 11px;

    padding: 13px;

    border-color: #edf1ee;

    vertical-align: middle;

}

.admin-dashboard .admin-table tbody tr:last-child td {

    border-bottom: 0;

}

.admin-dashboard .admin-table tbody tr:hover {

    background: #fbfdfb;

}

.admin-dashboard .admin-table .action-link {

    color: #287248;

    font-size: 11px;

    font-weight: 700;

    text-decoration: none;

    white-space: nowrap;

}

.admin-dashboard .admin-table .action-link:hover {

    text-decoration: underline;

}

.admin-dashboard .admin-empty {

    padding: 35px 18px;

    text-align: center;

}

.admin-dashboard .admin-empty h3 {

    color: #355443;

    font-size: 15px;

    font-weight: 700;

}

.admin-dashboard .admin-empty p {

    color: #89938c;

    font-size: 12px;

    margin: 5px 0 0;

}



/* Responsive adjustments */

@media (max-width: 991px) {

    .admin-dashboard .admin-heading {

        align-items: flex-start;

    }

}

@media (max-width: 767px) {

    .admin-dashboard {

        padding: 22px 0 32px;

    }

    .admin-dashboard .admin-heading {

        flex-direction: column;

        gap: 15px;

    }

    .admin-dashboard .dashboard-heading-actions {

        width: 100%;

    }

    .admin-dashboard .dashboard-heading-actions .btn {

        flex: 1 1 auto;

    }

    .admin-dashboard .admin-stat-card {

        min-height: 125px;

        padding: 16px;

    }

    .admin-dashboard .admin-stat-card h2 {

        font-size: 26px;

        margin-top: 11px;

    }

    .admin-dashboard .dashboard-section-heading {

        margin-top: 27px;

    }

    .admin-dashboard .analytics-card {

        padding: 16px;

    }

    .admin-dashboard .chart-container {

        height: 245px;

    }

    .admin-dashboard .monthly-chart {

        height: 260px;

    }

    .admin-dashboard .delayed-review-notice {

        align-items: flex-start;

        flex-direction: column;

    }

    .admin-dashboard .table-heading {

        align-items: flex-start;

        padding: 16px;

    }

}

@media (max-width: 420px) {

    .admin-dashboard .dashboard-heading-actions {

        flex-direction: column;

    }

    .admin-dashboard .dashboard-heading-actions .btn {

        width: 100%;

    }

    .admin-dashboard .analytics-card {

        padding: 14px;

    }

}



/* Print */





/* Final dashboard refinements: compact spacing and readable status labels */

.admin-dashboard.section-pad {

    padding-top: 20px !important;

    padding-bottom: 30px !important;

}



.admin-dashboard .admin-heading {

    margin-bottom: 4px;

    padding-bottom: 16px;

}



.admin-dashboard .row\.g-4.mt-2 {

    margin-top: 10px !important;

}



.admin-dashboard .dashboard-section-heading {

    margin: 25px 0 13px;

}



.admin-dashboard .analytics-card {

    padding: 17px 19px;

}



.admin-dashboard .analytics-card-header {

    margin-bottom: 12px;

}



.admin-dashboard .chart-container {

    height: 245px;

}



.admin-dashboard .monthly-chart {

    height: 260px;

}



.admin-dashboard .admin-table-card {

    padding: 0 !important;

    margin-bottom: 0;

}



.admin-dashboard .table-heading {

    padding: 15px 18px 12px;

}



.admin-dashboard .admin-table thead th {

    padding: 10px 12px;

}



.admin-dashboard .admin-table tbody td {

    padding: 10px 12px;

}



/* Keep status-dot colors confined to the small dots in the summary table. */

.admin-dashboard .dashboard-analytics-table .status-pending { background: #e5a52c; }

.admin-dashboard .dashboard-analytics-table .status-verified { background: #3983c7; }

.admin-dashboard .dashboard-analytics-table .status-assigned { background: #8064bd; }

.admin-dashboard .dashboard-analytics-table .status-ongoing { background: #2697a5; }

.admin-dashboard .dashboard-analytics-table .status-resolved { background: #29965a; }

.admin-dashboard .dashboard-analytics-table .status-rejected { background: #d65353; }



/* High-contrast status pills in the Recent Incident Reports table. */

.admin-dashboard .admin-table span.status-pending,

.admin-dashboard .admin-table span.status-verified,

.admin-dashboard .admin-table span.status-assigned,

.admin-dashboard .admin-table span.status-ongoing,

.admin-dashboard .admin-table span.status-resolved,

.admin-dashboard .admin-table span.status-rejected {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    min-width: 76px;

    padding: 6px 11px;

    border: 1px solid transparent;

    border-radius: 999px;

    font-size: 11px;

    line-height: 1.2;

    font-weight: 750;

    white-space: nowrap;

}



.admin-dashboard .admin-table span.status-pending {

    color: #79500a;

    background: #fff1cc;

    border-color: #f3d995;

}

.admin-dashboard .admin-table span.status-verified {

    color: #174f83;

    background: #e6f1ff;

    border-color: #c9def8;

}

.admin-dashboard .admin-table span.status-assigned {

    color: #4d347e;

    background: #eee7ff;

    border-color: #d9caf8;

}

.admin-dashboard .admin-table span.status-ongoing {

    color: #125d66;

    background: #def3f4;

    border-color: #bce4e7;

}

.admin-dashboard .admin-table span.status-resolved {

    color: #17643a;

    background: #e1f4e8;

    border-color: #bee5cb;

}

.admin-dashboard .admin-table span.status-rejected {

    color: #8a2525;

    background: #fde7e7;

    border-color: #f4caca;

}



@media (max-width: 767px) {

    .admin-dashboard.section-pad {

        padding-top: 15px !important;

        padding-bottom: 22px !important;

    }

    .admin-dashboard .dashboard-section-heading {

        margin-top: 22px;

    }

    .admin-dashboard .analytics-card {

        padding: 14px;

    }

    .admin-dashboard .chart-container {

        height: 225px;

    }

    .admin-dashboard .monthly-chart {

        height: 240px;

    }

}







/* PRINT REPORT LAYOUT */
@page {
    size: A4 landscape;
    margin: 10mm 12mm;
}

.dashboard-print-header { display: none; }

@media print {
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        background: #fff !important;
        color: #202a24 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .admin-sidebar, .admin-topbar, .site-header, .site-footer,
    .dashboard-heading-actions, .dashboard-map-card,
    .admin-dashboard .view-all-link, .admin-dashboard .action-link {
        display: none !important;
    }

    .admin-main, .admin-content, main,
    .admin-dashboard, .admin-dashboard.section-pad,
    .admin-dashboard > .container {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
        background: #fff !important;
    }

    .dashboard-print-header {
        display: block !important;
        margin: 0 0 12px !important;
        padding: 0 0 10px !important;
        border-bottom: 2px solid #176b45 !important;
        page-break-after: avoid !important;
        break-after: avoid !important;
    }

    .dashboard-print-brand {
        display: flex !important;
        align-items: center !important;
        gap: 13px !important;
        min-height: 54px !important;
    }

    .dashboard-print-brand img {
        display: block !important;
        width: 48px !important;
        height: 48px !important;
        object-fit: contain !important;
    }

    .dashboard-print-brand h2 {
        margin: 0 0 3px !important;
        color: #176b45 !important;
        font-size: 17px !important;
        line-height: 1.2 !important;
        font-weight: 800 !important;
        letter-spacing: .2px !important;
    }

    .dashboard-print-brand p {
        margin: 1px 0 !important;
        color: #53645a !important;
        font-size: 8.5px !important;
        line-height: 1.35 !important;
    }

    .dashboard-print-title {
        text-align: center !important;
        margin: 10px 0 8px !important;
    }

    .dashboard-print-title h1 {
        margin: 0 0 3px !important;
        color: #176b45 !important;
        font-size: 17px !important;
        font-weight: 800 !important;
        letter-spacing: 1px !important;
    }

    .dashboard-print-title p {
        margin: 0 !important;
        color: #66756c !important;
        font-size: 8.5px !important;
    }

    .dashboard-print-meta {
        display: flex !important;
        justify-content: space-between !important;
        gap: 12px !important;
        color: #68766e !important;
        font-size: 7.5px !important;
        padding-top: 5px !important;
    }

    /* Hide the screen heading; the formal report heading above replaces it. */
    .admin-dashboard .admin-heading { display: none !important; }

    .admin-dashboard .row.g-4.mt-2 {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 8px !important;
        margin: 0 0 10px !important;
    }

    .admin-dashboard .row.g-4.mt-2 > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
    }

    .admin-dashboard .admin-stat-card {
        min-height: 0 !important;
        height: 76px !important;
        padding: 9px 11px !important;
        margin: 0 !important;
        border: 1px solid #dce8df !important;
        border-radius: 5px !important;
        box-shadow: none !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .admin-dashboard .stat-top,
    .admin-dashboard .admin-stat-card p {
        font-size: 8px !important;
        line-height: 1.25 !important;
        margin: 0 !important;
    }

    .admin-dashboard .admin-stat-card h2 {
        color: #174b35 !important;
        font-size: 19px !important;
        line-height: 1.1 !important;
        margin: 5px 0 2px !important;
    }

    .admin-dashboard .dashboard-section-heading {
        margin: 7px 0 7px !important;
        padding: 0 0 5px !important;
        border-bottom: 1px solid #dce8df !important;
        break-after: avoid !important;
        page-break-after: avoid !important;
    }

    .admin-dashboard .dashboard-section-heading .eyebrow {
        font-size: 7px !important;
        letter-spacing: 1px !important;
    }

    .admin-dashboard .dashboard-section-heading h2 {
        color: #174b35 !important;
        font-size: 13px !important;
        margin: 2px 0 !important;
    }

    .admin-dashboard .dashboard-section-heading p {
        color: #66756c !important;
        font-size: 8px !important;
        margin: 0 !important;
    }

    .admin-dashboard .analytics-card,
    .admin-dashboard .admin-table-card {
        margin: 0 0 8px !important;
        padding: 8px 10px !important;
        border: 1px solid #dce8df !important;
        border-radius: 5px !important;
        box-shadow: none !important;
        overflow: visible !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .admin-dashboard .analytics-card-header {
        margin: 0 0 5px !important;
        padding: 0 !important;
    }

    .admin-dashboard .analytics-card-header h5 {
        color: #174b35 !important;
        font-size: 9px !important;
        margin: 0 0 2px !important;
    }

    .admin-dashboard .analytics-card-header p {
        color: #748078 !important;
        font-size: 7px !important;
        margin: 0 !important;
    }

    .admin-dashboard .chart-container,
    .admin-dashboard .monthly-chart {
        position: relative !important;
        display: block !important;
        width: 100% !important;
        height: 145px !important;
        min-height: 145px !important;
        max-height: 145px !important;
        overflow: hidden !important;
    }

    .admin-dashboard .monthly-chart {
        height: 155px !important;
        min-height: 155px !important;
        max-height: 155px !important;
    }

    .admin-dashboard .chart-container canvas {
        display: block !important;
        width: 100% !important;
        height: 100% !important;
        max-width: 100% !important;
        max-height: 100% !important;
    }

    .admin-dashboard .row.g-4.mb-4 {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px !important;
        margin: 0 0 8px !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .admin-dashboard .row.g-4.mb-4 > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        min-width: 0 !important;
        padding: 0 !important;
    }

    .admin-dashboard .dashboard-analytics-table,
    .admin-dashboard .admin-table {
        width: 100% !important;
        margin: 0 !important;
        table-layout: auto !important;
    }

    .admin-dashboard .dashboard-analytics-table th,
    .admin-dashboard .dashboard-analytics-table td,
    .admin-dashboard .admin-table th,
    .admin-dashboard .admin-table td {
        padding: 5px 6px !important;
        font-size: 7.5px !important;
        line-height: 1.25 !important;
        vertical-align: middle !important;
    }

    .admin-dashboard .dashboard-analytics-table .progress {
        height: 4px !important;
    }

    .admin-dashboard .admin-table-card .table-heading {
        padding: 5px 7px !important;
    }

    .admin-dashboard .admin-table-card .table-heading h2 {
        color: #174b35 !important;
        font-size: 10px !important;
        margin: 0 0 2px !important;
    }

    .admin-dashboard .admin-table-card .table-heading p {
        font-size: 7px !important;
        margin: 0 !important;
    }

    .admin-dashboard .admin-table span.status-pending,
    .admin-dashboard .admin-table span.status-verified,
    .admin-dashboard .admin-table span.status-assigned,
    .admin-dashboard .admin-table span.status-ongoing,
    .admin-dashboard .admin-table span.status-resolved,
    .admin-dashboard .admin-table span.status-rejected {
        min-width: 0 !important;
        padding: 2px 4px !important;
        font-size: 7px !important;
    }

    .admin-dashboard .delayed-review-notice {
        padding: 6px 8px !important;
        margin: 0 0 8px !important;
        font-size: 8px !important;
        break-inside: avoid !important;
    }

    /* Keep the report's ending sections together when possible. */
    .admin-dashboard .admin-table-card {
        break-inside: auto !important;
        page-break-inside: auto !important;
    }
}


/* Dashboard incident map */
.admin-dashboard .dashboard-map-card {
    margin: 18px 0 24px; padding: 18px 20px 13px;
    background: #fff; border: 1px solid #e7eee9; border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);
}
.admin-dashboard .dashboard-map-heading {
    display:flex; align-items:center; justify-content:space-between;
    gap:16px; margin-bottom:13px;
}
.admin-dashboard .dashboard-map-heading h2 {
    color:#174b35; font-size:18px; font-weight:750; margin:4px 0;
}
.admin-dashboard .dashboard-map-heading p {
    color:#748078; font-size:12px; margin:0;
}
.admin-dashboard .dashboard-map-heading .btn {
    flex-shrink:0; min-height:38px; padding:8px 13px; font-size:12px;
}
#dashboardIncidentMap {
    width:100%; height:340px; border-radius:9px; z-index:1; background:#eef3ef;
}
.admin-dashboard .dashboard-map-footer {
    display:flex; justify-content:space-between; align-items:center;
    gap:12px; padding-top:10px; color:#748078; font-size:11px;
}
.admin-dashboard .dashboard-map-footer strong { color:#174b35; }
.admin-dashboard .dashboard-map-footer a {
    color:#287248; font-weight:700; text-decoration:none;
}
.admin-dashboard .dashboard-map-empty {
    padding:38px 15px; text-align:center; color:#748078;
    background:#f6f9f7; border:1px dashed #d8e3dc; border-radius:9px; font-size:12px;
}
@media (max-width:767px) {
    .admin-dashboard .dashboard-map-card { padding:15px; }
    .admin-dashboard .dashboard-map-heading { align-items:flex-start; flex-direction:column; }
    #dashboardIncidentMap { height:290px; }
}
@media print { .admin-dashboard .dashboard-map-card { display:none !important; } }

</style>



<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>

document.addEventListener('DOMContentLoaded', function () {
    const mapElement = document.getElementById('dashboardIncidentMap');
    if (mapElement && typeof L !== 'undefined') {
        const incidents = <?= json_encode(array_map(static function ($incident) {
            return [
                'id' => (int)$incident['id'],
                'report_code' => $incident['report_code'],
                'incident_type' => $incident['incident_type'],
                'location' => $incident['location'],
                'latitude' => (float)$incident['latitude'],
                'longitude' => (float)$incident['longitude'],
                'status' => $incident['status']
            ];
        }, $dashboardMapIncidents), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const map = L.map('dashboardIncidentMap').setView([13.88, 120.91], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        const colors = {
            'Pending':'#e0a800','Verified':'#2878c7','Assigned':'#7652b5',
            'Ongoing':'#e56b27','Resolved':'#268b4b','Rejected':'#c93636'
        };
        const markers = [];
        incidents.forEach(function (incident) {
            const color = colors[incident.status] || '#555';
            const icon = L.divIcon({
                className: '',
                html: '<span style="display:block;width:18px;height:18px;border:3px solid #fff;border-radius:50%;background:' +
                    color + ';box-shadow:0 2px 6px rgba(0,0,0,.35)"></span>',
                iconSize:[18,18], iconAnchor:[9,9]
            });
            const marker = L.marker([incident.latitude,incident.longitude],{icon:icon}).addTo(map);
            const popup = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = incident.report_code;
            popup.appendChild(title);
            [['Incident',incident.incident_type],['Location',incident.location],['Status',incident.status]]
                .forEach(function (item) {
                    const line = document.createElement('p');
                    line.textContent = item[0] + ': ' + (item[1] || 'Not provided');
                    popup.appendChild(line);
                });
            const link = document.createElement('a');
            link.href = 'incident_details.php?id=' + encodeURIComponent(incident.id);
            link.textContent = 'View Incident Details';
            link.className = 'map-popup-link';
            popup.appendChild(link);
            marker.bindPopup(popup);
            markers.push(marker);
        });
        if (markers.length) {
            map.fitBounds(L.featureGroup(markers).getBounds(),{padding:[25,25],maxZoom:14});
        }
        setTimeout(function(){ map.invalidateSize(); },150);
    }


    const monthlyLabels = <?= json_encode($monthlyLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const monthlyValues = <?= json_encode($monthlyValues) ?>;

    const categoryLabels = <?= json_encode($categoryLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const categoryValues = <?= json_encode($categoryValues) ?>;

    const statusLabels = <?= json_encode($statusLabels) ?>;

    const statusValues = <?= json_encode($statusValues) ?>;



    const textColor = '#68776e';

    const gridColor = '#edf1ee';



    const monthlyCanvas = document.getElementById('monthlyChart');

    if (monthlyCanvas) {

        new Chart(monthlyCanvas, {

            type: 'line',

            data: {

                labels: monthlyLabels,

                datasets: [{

                    label: 'Incident Reports',

                    data: monthlyValues,

                    borderColor: '#27734b',

                    backgroundColor: 'rgba(39, 115, 75, 0.10)',

                    borderWidth: 3,

                    fill: true,

                    tension: 0.35,

                    pointRadius: 4,

                    pointHoverRadius: 6,

                    pointBackgroundColor: '#27734b'

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: { legend: { display: false } },

                scales: {

                    y: {

                        beginAtZero: true,

                        ticks: { precision: 0, color: textColor },

                        grid: { color: gridColor }

                    },

                    x: {

                        ticks: { color: textColor },

                        grid: { display: false }

                    }

                }

            }

        });

    }



    const categoryCanvas = document.getElementById('categoryChart');

    if (categoryCanvas) {

        new Chart(categoryCanvas, {

            type: 'bar',

            data: {

                labels: categoryLabels,

                datasets: [{

                    label: 'Number of Reports',

                    data: categoryValues,

                    backgroundColor: [

                        '#27734b', '#d5a43b', '#4c85bd', '#8c72b5',

                        '#d17b55', '#6c9b8b', '#a2a9a4', '#3b8f91',

                        '#b56d91', '#7d8b43'

                    ],

                    borderRadius: 6,

                    maxBarThickness: 45

                }]

            },

            options: {

                indexAxis: 'y',

                responsive: true,

                maintainAspectRatio: false,

                plugins: { legend: { display: false } },

                scales: {

                    x: {

                        beginAtZero: true,

                        ticks: { precision: 0, color: textColor },

                        grid: { color: gridColor }

                    },

                    y: {

                        ticks: { color: textColor },

                        grid: { display: false }

                    }

                }

            }

        });

    }



    const statusCanvas = document.getElementById('statusChart');

    if (statusCanvas) {

        new Chart(statusCanvas, {

            type: 'doughnut',

            data: {

                labels: statusLabels,

                datasets: [{

                    data: statusValues,

                    backgroundColor: [

                        '#e5a52c', '#3983c7', '#8064bd',

                        '#2697a5', '#29965a', '#d65353'

                    ],

                    borderWidth: 2,

                    borderColor: '#ffffff',

                    hoverOffset: 7

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                cutout: '62%',

                plugins: {

                    legend: {

                        position: 'bottom',

                        labels: {

                            color: textColor,

                            padding: 17,

                            usePointStyle: true,

                            pointStyle: 'circle'

                        }

                    }

                }

            }

        });

    }

});

</script>



<?php require_once __DIR__ . '/../includes/footer.php'; ?>
