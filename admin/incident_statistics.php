
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (!isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Incident Statistics and Analytics';

// --------------------------------------------------
// 1. SUMMARY COUNTS
// --------------------------------------------------

$summaryQuery = $pdo->query("
    SELECT
        COUNT(*) AS total_incidents,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) AS verified,
        SUM(CASE WHEN status = 'Assigned' THEN 1 ELSE 0 END) AS assigned,
        SUM(CASE WHEN status = 'Ongoing' THEN 1 ELSE 0 END) AS ongoing,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected
    FROM incidents
");

$summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

$totalIncidents = (int)($summary['total_incidents'] ?? 0);
$pendingCount = (int)($summary['pending'] ?? 0);
$ongoingCount = (int)($summary['ongoing'] ?? 0);
$resolvedCount = (int)($summary['resolved'] ?? 0);

// --------------------------------------------------
// 2. MONTHLY INCIDENT REPORTS - LAST 12 MONTHS
// --------------------------------------------------

$monthlyLabels = [];
$monthlyValues = [];
$monthlyData = [];

$startDate = new DateTime('first day of this month');
$startDate->modify('-11 months');

$endDate = new DateTime('first day of next month');

$monthlyStmt = $pdo->prepare("
    SELECT
        YEAR(created_at) AS report_year,
        MONTH(created_at) AS report_month,
        COUNT(*) AS total
    FROM incidents
    WHERE created_at >= ?
      AND created_at < ?
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY report_year ASC, report_month ASC
");

$monthlyStmt->execute([
    $startDate->format('Y-m-d 00:00:00'),
    $endDate->format('Y-m-d 00:00:00')
]);

foreach ($monthlyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $key = $row['report_year'] . '-' . str_pad(
        $row['report_month'], 2, '0', STR_PAD_LEFT
    );

    $monthlyData[$key] = (int)$row['total'];
}

$monthCursor = clone $startDate;

for ($i = 0; $i < 12; $i++) {
    $key = $monthCursor->format('Y-m');

    $monthlyLabels[] = $monthCursor->format('M Y');
    $monthlyValues[] = $monthlyData[$key] ?? 0;

    $monthCursor->modify('+1 month');
}

// --------------------------------------------------
// 3. INCIDENT CATEGORY BREAKDOWN
// --------------------------------------------------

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

// --------------------------------------------------
// 4. INCIDENT STATUS BREAKDOWN
// --------------------------------------------------

$statusLabels = [
    'Pending',
    'Verified',
    'Assigned',
    'Ongoing',
    'Resolved',
    'Rejected'
];

$statusValues = [
    (int)($summary['pending'] ?? 0),
    (int)($summary['verified'] ?? 0),
    (int)($summary['assigned'] ?? 0),
    (int)($summary['ongoing'] ?? 0),
    (int)($summary['resolved'] ?? 0),
    (int)($summary['rejected'] ?? 0)
];

// --------------------------------------------------
// 5. LATEST INCIDENT REPORTS
// --------------------------------------------------

$recentStmt = $pdo->query("
    SELECT
        i.id,
        i.report_code,
        i.incident_type,
        i.location,
        i.status,
        i.created_at,
        u.full_name
    FROM incidents i
    INNER JOIN users u ON i.user_id = u.id
    ORDER BY i.created_at DESC
    LIMIT 8
");

$recentIncidents = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>


<div class="container-fluid py-3 incident-statistics-page">

    <div class="statistics-print-header">
        <div class="statistics-print-brand">
            <img src="../assets/images/lemery-seal.png" alt="Municipality of Lemery Seal">
            <div>
                <h2>MUNICIPALITY OF LEMERY</h2>
                <p>Batangas, Philippines</p>
                <p>Incident Monitoring and Response Management System</p>
            </div>
        </div>
        <div class="statistics-print-title">
            <h1>INCIDENT STATISTICS AND ANALYTICS REPORT</h1>
            <p>Official summary of reported incidents and response status</p>
        </div>
        <div class="statistics-print-meta">
            <span>Report Generated: <?= date('F d, Y h:i A') ?></span>
            <span>Prepared by: <?= e($_SESSION['user']['full_name'] ?? 'Administrator') ?></span>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h2 class="fw-bold mb-1">Incident Statistics and Analytics</h2>
            <p class="text-muted mb-0">
                Overview of reported incidents and system activity.
            </p>
        </div>

        <button class="btn btn-outline-success" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Statistics
        </button>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="row g-3 mb-4">

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon total-icon">
                    <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                    <p>Total Incidents</p>
                    <h3><?= number_format($totalIncidents) ?></h3>
                    <small>All recorded reports</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon pending-icon">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <p>Pending</p>
                    <h3><?= number_format($pendingCount) ?></h3>
                    <small>Awaiting review</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon ongoing-icon">
                    <i class="bi bi-arrow-repeat"></i>
                </div>
                <div>
                    <p>Ongoing</p>
                    <h3><?= number_format($ongoingCount) ?></h3>
                    <small>Currently in progress</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon resolved-icon">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <p>Resolved</p>
                    <h3><?= number_format($resolvedCount) ?></h3>
                    <small>Successfully resolved</small>
                </div>
            </div>
        </div>

    </div>

    <!-- MONTHLY TREND -->
    <div class="analytics-card mb-4">
        <div class="analytics-card-header">
            <div>
                <h5>Monthly Incident Reports</h5>
                <p>Number of incidents reported during the past 12 months.</p>
            </div>
        </div>

        <div class="chart-container monthly-chart">
            <canvas id="monthlyChart"></canvas>
        </div>
    </div>

    <!-- CATEGORY AND STATUS CHARTS -->
    <div class="row g-4 mb-4">

        <div class="col-12 col-xl-6">
            <div class="analytics-card h-100">
                <div class="analytics-card-header">
                    <div>
                        <h5>Incidents by Category</h5>
                        <p>Distribution of reported incident types.</p>
                    </div>
                </div>

                <div class="chart-container">
                    <canvas id="categoryChart"></canvas>
                </div>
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

                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

    </div>

    <!-- STATUS SUMMARY -->
    <div class="analytics-card mb-4">
        <div class="analytics-card-header">
            <div>
                <h5>Detailed Status Summary</h5>
                <p>Number of incidents under each status.</p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Incident Status</th>
                        <th>Total Reports</th>
                        <th>Percentage</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($statusLabels as $index => $status): ?>
                        <?php
                        $count = $statusValues[$index];
                        $percentage = $totalIncidents > 0
                            ? ($count / $totalIncidents) * 100
                            : 0;
                        ?>
                        <tr>
                            <td>
                                <span class="status-dot status-<?= strtolower($status) ?>"></span>
                                <?= e($status) ?>
                            </td>
                            <td class="fw-semibold"><?= number_format($count) ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1">
                                        <div
                                            class="progress-bar"
                                            role="progressbar"
                                            style="width: <?= number_format($percentage, 2, '.', '') ?>%;"
                                            aria-valuenow="<?= number_format($percentage, 2, '.', '') ?>"
                                            aria-valuemin="0"
                                            aria-valuemax="100">
                                        </div>
                                    </div>
                                    <small class="text-muted">
                                        <?= number_format($percentage, 1) ?>%
                                    </small>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- RECENT INCIDENTS -->
    <div class="analytics-card">
        <div class="analytics-card-header">
            <div>
                <h5>Recent Incident Reports</h5>
                <p>The latest eight reports submitted to the system.</p>
            </div>

            <a href="incidents.php" class="btn btn-sm btn-outline-success">
                View All Reports
            </a>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Report Code</th>
                        <th>Incident Type</th>
                        <th>Reporter</th>
                        <th>Location</th>
                        <th>Date Reported</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($recentIncidents)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                No incident reports available.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentIncidents as $incident): ?>
                            <tr>
                                <td class="fw-semibold">
                                    <?= e($incident['report_code']) ?>
                                </td>

                                <td><?= e($incident['incident_type']) ?></td>

                                <td><?= e($incident['full_name']) ?></td>

                                <td>
                                    <span class="location-cell">
                                        <?= e($incident['location']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= date(
                                        'M d, Y',
                                        strtotime($incident['created_at'])
                                    ) ?>
                                </td>

                                <td>
                                    <span class="incident-status-badge status-badge-<?= strtolower($incident['status']) ?>">
                                        <?= e($incident['status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="incident_details.php?id=<?= (int)$incident['id'] ?>"
                                        class="btn btn-sm btn-outline-success">
                                        View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<style>
.incident-statistics-page {
    color: #26352d;
}

.incident-statistics-page h2 {
    color: #174b35;
    font-size: 25px;
}

.stat-card {
    background: #fff;
    border: 1px solid #e7eee9;
    border-radius: 13px;
    padding: 17px 18px;
    display: flex;
    align-items: center;
    gap: 15px;
    height: 100%;
    box-shadow: 0 3px 12px rgba(25, 65, 45, 0.04);
}

.stat-icon {
    width: 50px;
    height: 50px;
    min-width: 50px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.total-icon {
    background: #e8f1ec;
    color: #236644;
}

.pending-icon {
    background: #fff4df;
    color: #bd8218;
}

.ongoing-icon {
    background: #e8f0ff;
    color: #3867b2;
}

.resolved-icon {
    background: #e5f5eb;
    color: #24834b;
}

.stat-card p {
    color: #748078;
    font-size: 13px;
    margin: 0 0 4px;
}

.stat-card h3 {
    color: #203c2d;
    font-size: 27px;
    font-weight: 750;
    margin: 0 0 3px;
}

.stat-card small {
    color: #89938c;
    font-size: 11px;
}

.analytics-card {
    background: #fff;
    border: 1px solid #e7eee9;
    border-radius: 13px;
    padding: 18px 20px;
    box-shadow: 0 3px 12px rgba(25, 65, 45, 0.04);
}

.analytics-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 14px;
}

.analytics-card-header h5 {
    color: #214b35;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 5px;
}

.analytics-card-header p {
    color: #89938c;
    font-size: 12px;
    margin: 0;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 300px;
}

.monthly-chart {
    height: 320px;
}

.incident-statistics-page .table thead th {
    background: #f5f8f6;
    color: #64736a;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    white-space: nowrap;
    padding: 13px 12px;
    border-bottom: 1px solid #e8eee9;
}

.incident-statistics-page .table tbody td {
    color: #48574e;
    font-size: 12px;
    padding: 13px 12px;
    border-color: #edf1ee;
}

.location-cell {
    display: inline-block;
    max-width: 180px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
}

.incident-statistics-page .progress {
    height: 7px;
    min-width: 70px;
    background: #edf2ee;
    border-radius: 20px;
}

.incident-statistics-page .progress-bar {
    background: #27734b;
    border-radius: 20px;
}

.status-dot {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    margin-right: 7px;
}

.status-pending {
    background: #e5a52c;
}

.status-verified {
    background: #3983c7;
}

.status-assigned {
    background: #8064bd;
}

.status-ongoing {
    background: #2697a5;
}

.status-resolved {
    background: #29965a;
}

.status-rejected {
    background: #d65353;
}

.incident-status-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-badge-pending {
    background: #fff3d9;
    color: #9b6a12;
}

.status-badge-verified {
    background: #e8f2ff;
    color: #2864a3;
}

.status-badge-assigned {
    background: #f0eaff;
    color: #6949a4;
}

.status-badge-ongoing {
    background: #e3f5f6;
    color: #167783;
}

.status-badge-resolved {
    background: #e5f5eb;
    color: #237b45;
}

.status-badge-rejected {
    background: #fdeaea;
    color: #b83d3d;
}

@media (max-width: 767px) {
    .incident-statistics-page {
        padding-left: 12px;
        padding-right: 12px;
    }

    .analytics-card {
        padding: 16px;
    }

    .analytics-card-header {
        align-items: flex-start;
    }

    .chart-container {
        height: 260px;
    }

    .monthly-chart {
        height: 280px;
    }

    .stat-card {
        padding: 15px;
    }
}

@media (max-width: 767px) {
    .incident-statistics-page { padding: 16px 12px !important; }
    .analytics-card { padding: 15px; }
    .analytics-card-header { align-items: flex-start; }
    .chart-container { height: 250px; }
    .monthly-chart { height: 270px; }
    .stat-card { padding: 15px; }
}


/* ADMIN DASHBOARD-MATCHED SCREEN DESIGN */
.incident-statistics-page {
    width: 100%;
    max-width: 1480px;
    margin: 0 auto;
    padding: 20px 26px 30px !important;
    color: #26352d;
    background: #f6f8f6;
}

/* Main page title and action */
.incident-statistics-page > .d-flex.flex-wrap.justify-content-between {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 16px !important;
    margin: 0 0 17px !important;
    padding: 0 0 17px !important;
    border-bottom: 1px solid #e5ece7;
}

.incident-statistics-page > .d-flex.flex-wrap.justify-content-between h2 {
    color: #174b35 !important;
    font-size: 32px !important;
    line-height: 1.18 !important;
    font-weight: 750 !important;
    letter-spacing: -.45px !important;
    margin: 0 0 6px !important;
}

.incident-statistics-page > .d-flex.flex-wrap.justify-content-between p {
    color: #748078 !important;
    font-size: 13px !important;
    line-height: 1.5 !important;
    margin: 0 !important;
}

.incident-statistics-page > .d-flex.flex-wrap.justify-content-between > button {
    min-height: 40px;
    padding: 9px 15px !important;
    border: 1px solid #287248 !important;
    border-radius: 8px !important;
    color: #287248 !important;
    background: transparent !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    box-shadow: none !important;
    white-space: nowrap;
}

.incident-statistics-page > .d-flex.flex-wrap.justify-content-between > button:hover {
    color: #fff !important;
    background: #287248 !important;
}

/* Four summary cards */
.incident-statistics-page > .row.g-3.mb-4 {
    --bs-gutter-x: 14px;
    --bs-gutter-y: 14px;
    margin: 0 0 16px !important;
}

.incident-statistics-page .stat-card {
    display: flex;
    align-items: center;
    min-height: 112px;
    height: 100%;
    gap: 13px;
    padding: 16px 18px !important;
    background: #fff !important;
    border: 1px solid #e5ece7 !important;
    border-radius: 12px !important;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035) !important;
}

.incident-statistics-page .stat-icon {
    width: 46px;
    height: 46px;
    min-width: 46px;
    border-radius: 10px;
    font-size: 19px;
}

.incident-statistics-page .stat-card p {
    color: #68776e !important;
    font-size: 12px !important;
    font-weight: 650 !important;
    margin: 0 0 4px !important;
}

.incident-statistics-page .stat-card h3 {
    color: #203c2d !important;
    font-size: 26px !important;
    line-height: 1.12 !important;
    font-weight: 750 !important;
    margin: 0 0 3px !important;
}

.incident-statistics-page .stat-card small {
    color: #89938c !important;
    font-size: 10.5px !important;
}

/* Analytics panels and chart headings */
.incident-statistics-page .analytics-card {
    margin: 0 0 16px !important;
    padding: 17px 19px !important;
    background: #fff !important;
    border: 1px solid #e5ece7 !important;
    border-radius: 12px !important;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035) !important;
}

.incident-statistics-page .analytics-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin: 0 0 11px !important;
}

.incident-statistics-page .analytics-card-header h5 {
    color: #174b35 !important;
    font-size: 17px !important;
    line-height: 1.3 !important;
    font-weight: 750 !important;
    margin: 0 0 4px !important;
}

.incident-statistics-page .analytics-card-header p {
    color: #748078 !important;
    font-size: 12px !important;
    line-height: 1.45 !important;
    margin: 0 !important;
}

.incident-statistics-page .chart-container {
    position: relative;
    width: 100%;
    height: 250px !important;
}

.incident-statistics-page .monthly-chart {
    height: 265px !important;
}

.incident-statistics-page > .row.g-4.mb-4 {
    --bs-gutter-x: 14px;
    --bs-gutter-y: 14px;
    margin: 0 0 16px !important;
}

/* Tables and status summary */
.incident-statistics-page .table-responsive {
    border-radius: 8px;
}

.incident-statistics-page .table {
    margin: 0 !important;
}

.incident-statistics-page .table thead th {
    padding: 9px 11px !important;
    color: #64736a !important;
    background: #f5f8f6 !important;
    font-size: 10px !important;
    font-weight: 700 !important;
    letter-spacing: .35px;
    border-bottom: 1px solid #e5ece7 !important;
}

.incident-statistics-page .table tbody td {
    padding: 9px 11px !important;
    color: #48574e !important;
    font-size: 11.5px !important;
    vertical-align: middle;
    border-color: #edf1ee !important;
}

.incident-statistics-page .table tbody tr:last-child td {
    border-bottom: 0;
}

.incident-statistics-page .progress {
    height: 6px !important;
    min-width: 60px;
    background: #edf2ee;
    border-radius: 20px;
}

.incident-statistics-page .progress-bar {
    background: #27734b;
    border-radius: 20px;
}

.incident-statistics-page .incident-status-badge {
    padding: 4px 8px !important;
    font-size: 10px !important;
}

.incident-statistics-page .btn.btn-sm {
    padding: 5px 10px !important;
    border-radius: 7px;
    font-size: 11px !important;
    font-weight: 650;
}

/* Avoid excessive empty space on smaller screens */
@media (max-width: 991px) {
    .incident-statistics-page {
        padding: 18px 18px 26px !important;
    }
    .incident-statistics-page > .d-flex.flex-wrap.justify-content-between h2 {
        font-size: 28px !important;
    }
    .incident-statistics-page .monthly-chart {
        height: 245px !important;
    }
}

@media (max-width: 767px) {
    .incident-statistics-page {
        padding: 16px 12px 22px !important;
    }
    .incident-statistics-page > .d-flex.flex-wrap.justify-content-between {
        align-items: flex-start !important;
        flex-direction: column;
        padding-bottom: 13px !important;
    }
    .incident-statistics-page > .d-flex.flex-wrap.justify-content-between h2 {
        font-size: 25px !important;
    }
    .incident-statistics-page .stat-card {
        min-height: 96px;
    }
    .incident-statistics-page .analytics-card {
        padding: 14px !important;
    }
    .incident-statistics-page .chart-container {
        height: 225px !important;
    }
    .incident-statistics-page .monthly-chart {
        height: 240px !important;
    }
}

.statistics-print-header { display: none; }

@page {
    size: A4 landscape;
    margin: 11mm 12mm;
}

@media print {
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        background: #fff !important;
        color: #26352d !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .admin-sidebar, .admin-topbar, .site-header, .site-footer,
    .incident-statistics-page > .d-flex button,
    .incident-statistics-page .analytics-card-header .btn {
        display: none !important;
    }

    .admin-main, .admin-content, main,
    .incident-statistics-page {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
        background: #fff !important;
    }

    .statistics-print-header {
        display: block !important;
        margin: 0 0 12px !important;
        padding: 0 0 9px !important;
        border-bottom: 2px solid #176b45 !important;
        break-after: avoid !important;
        page-break-after: avoid !important;
    }

    .statistics-print-brand {
        display: flex !important;
        align-items: center !important;
        gap: 12px !important;
    }

    .statistics-print-brand img {
        display: block !important;
        width: 47px !important;
        height: 47px !important;
        object-fit: contain !important;
    }

    .statistics-print-brand h2 {
        margin: 0 0 3px !important;
        color: #176b45 !important;
        font-size: 16px !important;
        line-height: 1.2 !important;
        font-weight: 800 !important;
    }

    .statistics-print-brand p {
        margin: 1px 0 !important;
        color: #53645a !important;
        font-size: 8px !important;
        line-height: 1.3 !important;
    }

    .statistics-print-title {
        text-align: center !important;
        margin: 9px 0 7px !important;
    }

    .statistics-print-title h1 {
        margin: 0 0 3px !important;
        color: #176b45 !important;
        font-size: 16px !important;
        font-weight: 800 !important;
        letter-spacing: .8px !important;
    }

    .statistics-print-title p {
        margin: 0 !important;
        color: #66756c !important;
        font-size: 8px !important;
    }

    .statistics-print-meta {
        display: flex !important;
        justify-content: space-between !important;
        gap: 10px !important;
        color: #68766e !important;
        font-size: 7.5px !important;
    }

    .incident-statistics-page > .d-flex { display: none !important; }

    .incident-statistics-page > .row.g-3.mb-4 {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 8px !important;
        margin: 0 0 9px !important;
    }

    .incident-statistics-page > .row.g-3.mb-4 > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
    }

    .stat-card {
        min-height: 65px !important;
        padding: 8px 10px !important;
        border: 1px solid #dce8df !important;
        border-radius: 5px !important;
        box-shadow: none !important;
        gap: 9px !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .stat-icon {
        width: 32px !important;
        height: 32px !important;
        min-width: 32px !important;
        font-size: 15px !important;
        border-radius: 7px !important;
    }

    .stat-card p { font-size: 7.5px !important; margin: 0 0 2px !important; }
    .stat-card h3 { font-size: 17px !important; margin: 0 0 1px !important; }
    .stat-card small { font-size: 6.5px !important; }

    .analytics-card {
        margin: 0 0 8px !important;
        padding: 9px 11px !important;
        border: 1px solid #dce8df !important;
        border-radius: 5px !important;
        box-shadow: none !important;
        overflow: visible !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .analytics-card-header {
        margin: 0 0 5px !important;
        gap: 8px !important;
    }

    .analytics-card-header h5 {
        color: #174b35 !important;
        font-size: 9px !important;
        margin: 0 0 2px !important;
    }

    .analytics-card-header p {
        color: #748078 !important;
        font-size: 7px !important;
        margin: 0 !important;
    }

    .chart-container {
        position: relative !important;
        width: 100% !important;
        height: 145px !important;
        min-height: 145px !important;
        max-height: 145px !important;
        overflow: hidden !important;
    }

    .monthly-chart {
        height: 155px !important;
        min-height: 155px !important;
        max-height: 155px !important;
    }

    .chart-container canvas {
        display: block !important;
        width: 100% !important;
        height: 100% !important;
        max-width: 100% !important;
        max-height: 100% !important;
    }

    .incident-statistics-page > .row.g-4.mb-4 {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px !important;
        margin: 0 0 8px !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .incident-statistics-page > .row.g-4.mb-4 > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
    }

    .incident-statistics-page .table-responsive { overflow: visible !important; }
    .incident-statistics-page .table { width: 100% !important; margin: 0 !important; }
    .incident-statistics-page .table thead th,
    .incident-statistics-page .table tbody td {
        padding: 5px 6px !important;
        font-size: 7px !important;
        line-height: 1.25 !important;
        vertical-align: middle !important;
    }

    .incident-statistics-page .table thead th {
        background: #f1f6f2 !important;
        color: #53645a !important;
    }

    .incident-statistics-page .progress { height: 4px !important; min-width: 45px !important; }
    .location-cell {
        max-width: 145px !important;
        overflow: visible !important;
        white-space: normal !important;
        text-overflow: clip !important;
    }

    .incident-status-badge { padding: 2px 5px !important; font-size: 6.5px !important; }

    /* Let long tables continue naturally without splitting chart cards. */
    .analytics-card:has(.table-responsive) {
        break-inside: auto !important;
        page-break-inside: auto !important;
    }
}</style>

<!-- CHART.JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const monthlyLabels = <?= json_encode(
        $monthlyLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const monthlyValues = <?= json_encode($monthlyValues) ?>;

    const categoryLabels = <?= json_encode(
        $categoryLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const categoryValues = <?= json_encode($categoryValues) ?>;

    const statusLabels = <?= json_encode($statusLabels) ?>;
    const statusValues = <?= json_encode($statusValues) ?>;

    const chartTextColor = '#68776e';
    const chartGridColor = '#edf1ee';

    // MONTHLY INCIDENT CHART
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
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            color: chartTextColor
                        },
                        grid: {
                            color: chartGridColor
                        }
                    },
                    x: {
                        ticks: {
                            color: chartTextColor
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    // INCIDENT CATEGORY CHART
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
                        '#27734b',
                        '#d5a43b',
                        '#4c85bd',
                        '#8c72b5',
                        '#d17b55',
                        '#6c9b8b',
                        '#a2a9a4'
                    ],
                    borderRadius: 6,
                    maxBarThickness: 45
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            color: chartTextColor
                        },
                        grid: {
                            color: chartGridColor
                        }
                    },
                    y: {
                        ticks: {
                            color: chartTextColor
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    // INCIDENT STATUS CHART
    const statusCanvas = document.getElementById('statusChart');

    if (statusCanvas) {
        new Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels: statusLabels,
                datasets: [{
                    data: statusValues,
                    backgroundColor: [
                        '#e5a52c',
                        '#3983c7',
                        '#8064bd',
                        '#2697a5',
                        '#29965a',
                        '#d65353'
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
                            color: chartTextColor,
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
