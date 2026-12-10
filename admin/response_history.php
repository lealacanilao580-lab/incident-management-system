
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$pageTitle = "Incident Response History";

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$validStatuses = [
    'Assigned',
    'On the Way',
    'Responding',
    'Completed',
    'Cancelled'
];

$sql = "
    SELECT
        h.id,
        h.previous_status,
        h.new_status,
        h.remarks,
        h.changed_at,

        a.id AS assignment_id,

        i.report_code,
        i.incident_type,
        i.location,

        t.team_name,

        u.full_name AS changed_by_name

    FROM assignment_status_history h

    INNER JOIN incident_assignments a
        ON h.assignment_id = a.id

    INNER JOIN incidents i
        ON a.incident_id = i.id

    INNER JOIN response_teams t
        ON a.team_id = t.id

    INNER JOIN users u
        ON h.changed_by = u.id

    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            i.report_code LIKE ?
            OR i.incident_type LIKE ?
            OR i.location LIKE ?
            OR t.team_name LIKE ?
            OR u.full_name LIKE ?
        )
    ";

    $keyword = "%{$search}%";

    $params = [
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    ];
}

if (
    $statusFilter !== '' &&
    in_array($statusFilter, $validStatuses, true)
) {
    $sql .= " AND h.new_status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY h.changed_at DESC, h.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$historyRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary counts
$totalHistory = (int)$pdo->query("
    SELECT COUNT(*)
    FROM assignment_status_history
")->fetchColumn();

$totalCompleted = (int)$pdo->query("
    SELECT COUNT(*)
    FROM assignment_status_history
    WHERE new_status = 'Completed'
")->fetchColumn();

$totalResponding = (int)$pdo->query("
    SELECT COUNT(*)
    FROM assignment_status_history
    WHERE new_status = 'Responding'
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.response-history-page {
    padding: 20px 0 30px;
    background: #f6f8f6;
    min-height: calc(100vh - 120px);
}
.response-history-page > .container { max-width: 1420px; }

.history-page-heading {
    margin: 0 0 17px;
    padding: 0 0 15px;
    border-bottom: 1px solid #e5ece7;
}
.history-page-heading .eyebrow {
    display: block;
    color: #287248;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1.7px;
    margin-bottom: 5px;
}
.history-page-heading h1 {
    color: #174b35;
    font-size: 30px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.35px;
    margin: 0 0 5px;
}
.history-page-heading p {
    color: #748078;
    font-size: 13px;
    line-height: 1.5;
    margin: 0;
}

.history-summary-row {
    --bs-gutter-x: 14px;
    --bs-gutter-y: 14px;
    margin-bottom: 16px;
}
.history-card {
    height: 100%;
    min-height: 105px;
    padding: 16px 18px;
    background: #fff;
    border: 1px solid #e5ece7;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25,65,45,.035);
}
.history-label {
    color: #68776e;
    font-size: 12px;
    font-weight: 600;
}
.history-number {
    color: #203c2d;
    font-size: 27px;
    line-height: 1.15;
    font-weight: 750;
    margin-top: 7px;
}

.history-table-card {
    margin-top: 0;
    padding: 18px 20px;
    background: #fff;
    border: 1px solid #e5ece7;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25,65,45,.035);
}
.history-table-heading { margin-bottom: 13px; }
.history-table-heading h2 {
    color: #174b35;
    font-size: 19px;
    line-height: 1.3;
    font-weight: 750;
    margin: 0 0 4px;
}
.history-table-heading p {
    color: #748078;
    font-size: 12px;
    margin: 0;
}

.history-filters {
    display: grid;
    grid-template-columns: minmax(220px, 1.3fr) minmax(170px, .8fr) auto auto;
    gap: 9px;
    margin-bottom: 13px;
}
.history-filters .form-control {
    width: 100%;
    max-width: none;
    min-height: 39px;
    padding: 8px 11px;
    border: 1px solid #dfe8e1;
    border-radius: 8px;
    color: #34483b;
    background-color: #fff;
    font-size: 12px;
    box-shadow: none;
}
.history-filters .form-control:focus {
    border-color: #78a88a;
    box-shadow: 0 0 0 3px rgba(40,114,72,.09);
}
.history-filters .btn {
    min-height: 39px;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.history-table-card .table-responsive {
    width: 100%;
    border-radius: 8px;
}
.history-table-card table {
    min-width: 1050px;
    margin: 0;
}
.history-table-card th {
    padding: 10px 9px;
    color: #64736a;
    background: #f5f8f6;
    border-bottom: 1px solid #e5ece7;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .3px;
    white-space: nowrap;
}
.history-table-card td {
    padding: 10px 9px;
    color: #48574e;
    border-color: #edf1ee;
    font-size: 11px;
    line-height: 1.4;
    vertical-align: middle;
}
.history-table-card tbody tr:last-child td { border-bottom: 0; }
.history-status {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}
.history-status.assigned { background: #e8efff; color: #315caa; }
.history-status.on-the-way { background: #fff1d6; color: #95620b; }
.history-status.responding { background: #e9e0ff; color: #6942a5; }
.history-status.completed { background: #e3f5e9; color: #237642; }
.history-status.cancelled { background: #fce8e8; color: #a83232; }

.history-live-count {
    color: #748078;
    font-size: 11px;
    margin: 0 0 8px;
}
.history-live-count strong { color: #174b35; }
.history-no-results td {
    padding: 28px 12px !important;
    color: #748078 !important;
    text-align: center;
    font-size: 12px;
}

@media (max-width: 767px) {
    .response-history-page { padding: 16px 0 24px; }
    .history-page-heading h1 { font-size: 25px; }
    .history-table-card { padding: 14px; }
    .history-filters { grid-template-columns: 1fr; }
    .history-filters .btn { width: 100%; }
    .history-summary-row { --bs-gutter-x: 10px; --bs-gutter-y: 10px; }
    .history-card { min-height: 90px; padding: 14px; }
}
</style>

<section class="response-history-page">
    <div class="container">

        <div class="history-page-heading">
            <span class="eyebrow">INCIDENT MANAGEMENT</span>
            <h1>Incident Response History</h1>
            <p>Review recorded assignment activities and response status updates for reported incidents.</p>
        </div>

        <!-- SUMMARY -->
        <div class="row g-3 history-summary-row">

            <div class="col-md-4">
                <div class="history-card">
                    <div class="history-label">Total History Records</div>
                    <div class="history-number">
                        <?= $totalHistory ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="history-card">
                    <div class="history-label">Completed Status Updates</div>
                    <div class="history-number">
                        <?= $totalCompleted ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="history-card">
                    <div class="history-label">Responding Status Updates</div>
                    <div class="history-number">
                        <?= $totalResponding ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- HISTORY TABLE -->
        <div class="history-table-card">

            <div class="history-table-heading">
                <h2>Response Activity Records</h2>
                <p class="text-muted">
                    Every recorded status change appears here.
                </p>
            </div>

            <form method="GET" class="history-filters" id="historyFilterForm">

                <input type="text"
                       name="search"
                       id="historySearchInput"
                       class="form-control"
                       placeholder="Search report, location, or team..."
                       value="<?= e($search) ?>">

                <select name="status" id="historyStatusFilter" class="form-control">

                    <option value="">All Statuses</option>

                    <?php foreach ($validStatuses as $status): ?>
                        <option value="<?= e($status) ?>"
                            <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <button type="submit" class="btn btn-green">
                    Search
                </button>

                <a href="response_history.php"
                   class="btn btn-light-outline">
                    Clear
                </a>

            </form>

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>Date and Time</th>
                            <th>Report Code</th>
                            <th>Incident Type</th>
                            <th>Location</th>
                            <th>Response Team</th>
                            <th>Previous Status</th>
                            <th>New Status</th>
                            <th>Updated By</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>

                    <tbody id="historyTableBody">

                    <?php if ($historyRecords): ?>

                        <?php foreach ($historyRecords as $record): ?>

                            <?php
                            $statusClass = strtolower(
                                str_replace(' ', '-', $record['new_status'])
                            );
                            ?>

                            <tr>

                                <td>
                                    <?= e(date(
                                        'M d, Y h:i A',
                                        strtotime($record['changed_at'])
                                    )) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($record['report_code']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($record['incident_type']) ?>
                                </td>

                                <td>
                                    <?= e($record['location']) ?>
                                </td>

                                <td>
                                    <?= e($record['team_name']) ?>
                                </td>

                                <td>
                                    <?= $record['previous_status']
                                        ? e($record['previous_status'])
                                        : 'Initial Assignment' ?>
                                </td>

                                <td>
                                    <span class="history-status <?= e($statusClass) ?>">
                                        <?= e($record['new_status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($record['changed_by_name']) ?>
                                </td>

                                <td>
                                    <?= e($record['remarks'] ?? '—') ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>
</section>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('historyFilterForm');
    const searchInput = document.getElementById('historySearchInput');
    const statusFilter = document.getElementById('historyStatusFilter');
    const tableBody = document.getElementById('historyTableBody');
    if (!form || !searchInput || !statusFilter || !tableBody) return;

    const rows = Array.from(tableBody.querySelectorAll('tr'));
    const count = document.createElement('p');
    count.className = 'history-live-count';
    count.setAttribute('aria-live', 'polite');
    form.insertAdjacentElement('afterend', count);

    const emptyRow = document.createElement('tr');
    emptyRow.className = 'history-no-results';
    emptyRow.innerHTML = '<td colspan="9">No response history records match your search.</td>';
    emptyRow.hidden = true;
    tableBody.appendChild(emptyRow);

    function filterHistory() {
        const keyword = searchInput.value.trim().toLocaleLowerCase();
        const selectedStatus = statusFilter.value.toLocaleLowerCase();
        let visible = 0;

        rows.forEach(function (row) {
            const rowText = row.textContent.toLocaleLowerCase();
            const statusElement = row.querySelector('.history-status');
            const rowStatus = statusElement
                ? statusElement.textContent.trim().toLocaleLowerCase()
                : '';
            const matchesText = !keyword || rowText.includes(keyword);
            const matchesStatus = !selectedStatus || rowStatus === selectedStatus;
            const show = matchesText && matchesStatus;
            row.hidden = !show;
            if (show) visible++;
        });

        emptyRow.hidden = visible !== 0;
        count.innerHTML = '<strong>' + visible + '</strong> of <strong>' +
            rows.length + '</strong> response history record(s) shown';
    }

    searchInput.addEventListener('input', filterHistory);
    statusFilter.addEventListener('change', filterHistory);
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        filterHistory();
    });

    filterHistory();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
