
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (!isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Export Incident Reports';

$allowedStatuses = [
    'Pending',
    'Verified',
    'Assigned',
    'Ongoing',
    'Resolved',
    'Rejected'
];

$errors = [];

$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');
$incidentType = trim($_GET['incident_type'] ?? '');
$status = trim($_GET['status'] ?? '');

function validExportDate($date)
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

// Validate filters
if (!validExportDate($startDate)) {
    $errors[] = 'Please provide a valid start date.';
}

if (!validExportDate($endDate)) {
    $errors[] = 'Please provide a valid end date.';
}

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $errors[] = 'The start date cannot be later than the end date.';
}

if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $errors[] = 'Invalid incident status selected.';
}

// Get available incident categories
$categoryStmt = $pdo->query("
    SELECT DISTINCT incident_type
    FROM incidents
    ORDER BY incident_type ASC
");

$incidentTypes = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);

// Validate selected category
if ($incidentType !== '' && !in_array($incidentType, $incidentTypes, true)) {
    $errors[] = 'Invalid incident category selected.';
}

// --------------------------------------------------
// CSV EXPORT
// --------------------------------------------------

if (isset($_GET['export']) && $_GET['export'] === '1' && empty($errors)) {

    $conditions = [];
    $params = [];

    if ($startDate !== '') {
        $conditions[] = 'i.created_at >= ?';
        $params[] = $startDate . ' 00:00:00';
    }

    if ($endDate !== '') {
        $conditions[] = 'i.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $endDate . ' 00:00:00';
    }

    if ($incidentType !== '') {
        $conditions[] = 'i.incident_type = ?';
        $params[] = $incidentType;
    }

    if ($status !== '') {
        $conditions[] = 'i.status = ?';
        $params[] = $status;
    }

    $whereSQL = '';

    if (!empty($conditions)) {
        $whereSQL = 'WHERE ' . implode(' AND ', $conditions);
    }

    $sql = "
        SELECT
            i.report_code,
            u.full_name AS reporter_name,
            u.email AS reporter_email,
            u.phone AS reporter_phone,
            i.incident_type,
            i.incident_date,
            i.incident_time,
            i.location,
            i.latitude,
            i.longitude,
            i.description,
            i.status,
            i.admin_remarks,
            i.created_at
        FROM incidents i
        INNER JOIN users u ON i.user_id = u.id
        $whereSQL
        ORDER BY i.created_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $filename = 'incident_reports_' . date('Y-m-d_H-i-s') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM helps Microsoft Excel display special characters correctly.
    fwrite($output, "\xEF\xBB\xBF");

    // Protect spreadsheet users from CSV formula injection.
    $safeCSVValue = function ($value) {
        if ($value === null) {
            return '';
        }

        $value = (string)$value;

        if (preg_match('/^[\s]*[=+\-@]/u', $value)) {
            return "'" . $value;
        }

        return $value;
    };

    // CSV column headings
    fputcsv($output, [
        'Report Code',
        'Reporter Name',
        'Reporter Email',
        'Reporter Phone',
        'Incident Category',
        'Incident Date',
        'Incident Time',
        'Location',
        'Latitude',
        'Longitude',
        'Description',
        'Status',
        'Admin Remarks',
        'Date Reported'
    ]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $csvRow = [
            $row['report_code'],
            $row['reporter_name'],
            $row['reporter_email'],
            $row['reporter_phone'],
            $row['incident_type'],
            $row['incident_date'],
            $row['incident_time'],
            $row['location'],
            $row['latitude'],
            $row['longitude'],
            $row['description'],
            $row['status'],
            $row['admin_remarks'],
            $row['created_at']
        ];

        $csvRow = array_map($safeCSVValue, $csvRow);

        fputcsv($output, $csvRow);
    }

    fclose($output);
    exit;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid py-4 export-page">

    <div class="mb-4">
        <h2 class="fw-bold mb-1">Export Incident Reports</h2>
        <p class="text-muted mb-0">
            Download incident records for documentation and administrative reporting.
        </p>
    </div>

    <div class="export-information mb-4">
        <div class="export-information-icon">
            <i class="bi bi-file-earmark-spreadsheet"></i>
        </div>

        <div>
            <h6>CSV File Export</h6>
            <p>
                Your exported file can be opened using Microsoft Excel,
                Google Sheets, or other spreadsheet applications.
            </p>
        </div>
    </div>

    <div class="export-card">

        <div class="export-card-header">
            <div>
                <h5>Export Filters</h5>
                <p>Choose which incident records you want to include.</p>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <strong>Please check the following:</strong>
                <ul class="mb-0 mt-2">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="GET" action="export_incidents.php">

            <div class="row g-3">

                <div class="col-12 col-md-6">
                    <label for="start_date" class="form-label">
                        Start Date
                    </label>

                    <input
                        type="date"
                        class="form-control"
                        id="start_date"
                        name="start_date"
                        value="<?= e($startDate) ?>">
                    <small class="text-muted">
                        Optional: beginning of the reporting period.
                    </small>
                </div>

                <div class="col-12 col-md-6">
                    <label for="end_date" class="form-label">
                        End Date
                    </label>

                    <input
                        type="date"
                        class="form-control"
                        id="end_date"
                        name="end_date"
                        value="<?= e($endDate) ?>">
                    <small class="text-muted">
                        Optional: end of the reporting period.
                    </small>
                </div>

                <div class="col-12 col-md-6">
                    <label for="incident_type" class="form-label">
                        Incident Category
                    </label>

                    <select
                        class="form-select"
                        id="incident_type"
                        name="incident_type">

                        <option value="">All Categories</option>

                        <?php foreach ($incidentTypes as $type): ?>
                            <option
                                value="<?= e($type) ?>"
                                <?= $incidentType === $type ? 'selected' : '' ?>>
                                <?= e($type) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="status" class="form-label">
                        Incident Status
                    </label>

                    <select
                        class="form-select"
                        id="status"
                        name="status">

                        <option value="">All Statuses</option>

                        <?php foreach ($allowedStatuses as $item): ?>
                            <option
                                value="<?= e($item) ?>"
                                <?= $status === $item ? 'selected' : '' ?>>
                                <?= e($item) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

            </div>

            <div class="export-filter-note mt-4">
                <i class="bi bi-info-circle me-2"></i>
                Leave the filters blank to export all incident records.
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4">

                <button
                    type="submit"
                    name="export"
                    value="1"
                    class="btn btn-success">
                    <i class="bi bi-download me-2"></i>
                    Export CSV File
                </button>

                <a
                    href="export_incidents.php"
                    class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>
                    Clear Filters
                </a>

                <a
                    href="incidents.php"
                    class="btn btn-light border ms-md-auto">
                    Back to Incident Reports
                </a>

            </div>

        </form>

    </div>

    <div class="export-card mt-4">
        <h6 class="fw-bold mb-3">Information Included in the Export</h6>

        <div class="row g-3">

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-person"></i>
                    <span>Reporter Information</span>
                    <small>Name, email, and phone number</small>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-clipboard-data"></i>
                    <span>Incident Information</span>
                    <small>Report code, category, date, and time</small>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-geo-alt"></i>
                    <span>Location Information</span>
                    <small>Address and GPS coordinates</small>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-card-text"></i>
                    <span>Incident Description</span>
                    <small>Details provided by the reporter</small>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-check2-circle"></i>
                    <span>Incident Status</span>
                    <small>Current status of each report</small>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="export-field">
                    <i class="bi bi-chat-left-text"></i>
                    <span>Admin Remarks</span>
                    <small>Administrative notes, if available</small>
                </div>
            </div>

        </div>
    </div>

</div>

<style>
.export-page {
    color: #26352d;
}

.export-page h2 {
    color: #174b35;
    font-size: 25px;
}

.export-card {
    background: #fff;
    border: 1px solid #e7eee9;
    border-radius: 13px;
    padding: 24px;
    box-shadow: 0 3px 12px rgba(25, 65, 45, 0.04);
}

.export-card-header {
    margin-bottom: 22px;
}

.export-card-header h5 {
    color: #214b35;
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 5px;
}

.export-card-header p {
    color: #89938c;
    font-size: 13px;
    margin: 0;
}

.export-information {
    display: flex;
    align-items: center;
    gap: 16px;
    background: #edf6f0;
    border: 1px solid #dcece1;
    border-radius: 12px;
    padding: 18px;
}

.export-information-icon {
    width: 48px;
    height: 48px;
    min-width: 48px;
    border-radius: 11px;
    background: #d9ecdf;
    color: #27734b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.export-information h6 {
    color: #245c3c;
    font-weight: 700;
    margin-bottom: 4px;
}

.export-information p {
    color: #63776a;
    font-size: 12px;
    margin: 0;
}

.export-page .form-label {
    color: #42564a;
    font-size: 13px;
    font-weight: 650;
}

.export-page .form-control,
.export-page .form-select {
    min-height: 44px;
    border-color: #dce5de;
    border-radius: 8px;
    font-size: 13px;
}

.export-page .form-control:focus,
.export-page .form-select:focus {
    border-color: #55936e;
    box-shadow: 0 0 0 3px rgba(39, 115, 75, 0.10);
}

.export-filter-note {
    background: #f7f9f7;
    border-radius: 8px;
    padding: 12px 14px;
    color: #68776e;
    font-size: 12px;
}

.export-field {
    height: 100%;
    min-height: 105px;
    padding: 15px;
    border: 1px solid #edf1ee;
    border-radius: 9px;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.export-field i {
    color: #27734b;
    font-size: 19px;
    margin-bottom: 3px;
}

.export-field span {
    color: #344c3c;
    font-size: 13px;
    font-weight: 700;
}

.export-field small {
    color: #89938c;
    font-size: 11px;
}

@media (max-width: 767px) {
    .export-page {
        padding-left: 12px;
        padding-right: 12px;
    }

    .export-card {
        padding: 17px;
    }

    .export-information {
        align-items: flex-start;
    }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
