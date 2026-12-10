
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$pageTitle = 'System Activity Logs';

$search = trim($_GET['search'] ?? '');
$actionFilter = trim($_GET['action'] ?? '');

$allowedActions = [
    'LOGIN',
    'LOGOUT',
    'INCIDENT_SUBMITTED',
    'INCIDENT_VERIFIED',
    'INCIDENT_REJECTED',
    'INCIDENT_ASSIGNED',
    'ASSIGNMENT_UPDATED',
    'USER_REGISTERED',
    'PROFILE_UPDATED',
    'PASSWORD_CHANGED'
];

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = "(
        u.full_name LIKE ?
        OR u.email LIKE ?
        OR al.description LIKE ?
        OR al.entity_type LIKE ?
        OR CAST(al.entity_id AS CHAR) LIKE ?
    )";

    $searchTerm = '%' . $search . '%';

    for ($i = 0; $i < 5; $i++) {
        $params[] = $searchTerm;
    }
}

if ($actionFilter !== '' && in_array($actionFilter, $allowedActions, true)) {
    // Match action names even if older log entries use prefixes/suffixes
    // or slightly different casing (for example, USER_LOGIN / LOGIN).
    $conditions[] = "UPPER(TRIM(al.action)) LIKE ?";
    $params[] = '%' . strtoupper($actionFilter) . '%';
}

$whereSQL = $conditions
    ? 'WHERE ' . implode(' AND ', $conditions)
    : '';

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    $whereSQL
");

$countStmt->execute($params);
$totalLogs = (int)$countStmt->fetchColumn();

$perPage = 20;
$totalPages = max(1, (int)ceil($totalLogs / $perPage));

$currentPageNumber = max(1, (int)($_GET['page'] ?? 1));
$currentPageNumber = min($currentPageNumber, $totalPages);

$offset = ($currentPageNumber - 1) * $perPage;

$logsStmt = $pdo->prepare("
    SELECT
        al.id,
        al.user_id,
        al.action,
        al.description,
        al.entity_type,
        al.entity_id,
        al.ip_address,
        al.created_at,
        u.full_name,
        u.email
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    $whereSQL
    ORDER BY al.created_at DESC, al.id DESC
    LIMIT $perPage OFFSET $offset
");

$logsStmt->execute($params);

$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);

// Return filtered records as JSON for real-time search without a full page reload.
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();

    if (!$logs) {
        echo '<tr><td colspan="6" class="activity-empty">No activity records found.</td></tr>';
    } else {
        foreach ($logs as $log) {
            $badgeClass = activityBadgeClass($log['action']);
            ?>
            <tr>
                <td>
                    <div class="activity-user"><?= e($log['full_name'] ?? 'Deleted User') ?></div>
                    <div class="activity-email"><?= e($log['email'] ?? 'Account unavailable') ?></div>
                </td>
                <td><span class="activity-badge <?= e($badgeClass) ?>"><?= e(str_replace('_', ' ', $log['action'])) ?></span></td>
                <td><div class="activity-description"><?= e($log['description']) ?></div></td>
                <td>
                    <?php if ($log['entity_type']): ?>
                        <?= e($log['entity_type']) ?>
                        <?php if ($log['entity_id'] !== null): ?>#<?= (int)$log['entity_id'] ?><?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td><?= e($log['ip_address'] ?? 'Unavailable') ?></td>
                <td class="activity-date"><?= e(date('M d, Y h:i A', strtotime($log['created_at']))) ?></td>
            </tr>
            <?php
        }
    }

    $rowsHtml = ob_get_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'rows' => $rowsHtml,
        'total' => $totalLogs,
        'from' => $totalLogs > 0 ? $offset + 1 : 0,
        'to' => min($offset + $perPage, $totalLogs),
        'page' => $currentPageNumber,
        'pages' => $totalPages,
        'previousUrl' => activityPageUrl(max(1, $currentPageNumber - 1)),
        'nextUrl' => activityPageUrl(min($totalPages, $currentPageNumber + 1)),
        'hasPrevious' => $currentPageNumber > 1,
        'hasNext' => $currentPageNumber < $totalPages
    ]);
    exit;
}


// Activity summary
$summary = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COUNT(DISTINCT user_id) AS active_users,
        SUM(CASE WHEN DATE(created_at) = CURDATE()
            THEN 1 ELSE 0 END) AS today
    FROM activity_logs
")->fetch(PDO::FETCH_ASSOC);

function activityBadgeClass(string $action): string
{
    if (str_contains($action, 'REJECTED') || str_contains($action, 'LOGOUT')) {
        return 'activity-neutral';
    }

    if (str_contains($action, 'VERIFIED') || str_contains($action, 'UPDATED')) {
        return 'activity-blue';
    }

    if (str_contains($action, 'ASSIGNED')) {
        return 'activity-purple';
    }

    if (str_contains($action, 'SUBMITTED') || str_contains($action, 'REGISTERED')) {
        return 'activity-gold';
    }

    return 'activity-green';
}

function activityPageUrl(int $page): string
{
    $query = $_GET;
    $query['page'] = $page;

    return '?' . http_build_query($query);
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.activity-page {
    max-width: 1500px;
    margin: 0 auto;
    padding: 20px 0 30px;
}
.activity-heading {
    margin-bottom: 17px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e5ece7;
}
.activity-heading .eyebrow {
    display: block;
    color: #287248;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1.7px;
    margin-bottom: 5px;
}
.activity-heading h1 {
    color: #174b35;
    font-size: 30px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.35px;
    margin: 0 0 5px;
}
.activity-heading p {
    color: #748078;
    font-size: 13px;
    line-height: 1.5;
    margin: 0;
}
.activity-summary-card,
.activity-filter-card,
.activity-table-card {
    background: #fff;
    border: 1px solid #e5ece7;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25,65,45,.035);
}
.activity-summary-card {
    padding: 16px 18px;
    min-height: 105px;
    height: 100%;
}
.activity-summary-label {
    color: #68776e;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}
.activity-summary-number {
    color: #203c2d;
    font-size: 27px;
    line-height: 1.15;
    font-weight: 750;
    margin: 0;
}
.activity-filter-card {
    padding: 15px 17px;
    margin-bottom: 15px;
}
.activity-filter-card label {
    display: block;
    margin-bottom: 5px;
    color: #64736a;
    font-size: 11px;
    font-weight: 700;
}
.activity-filter-card .form-control,
.activity-filter-card .form-select {
    min-height: 39px;
    padding: 8px 11px;
    border: 1px solid #dfe8e1;
    border-radius: 8px;
    color: #34483b;
    font-size: 12px;
    box-shadow: none;
}
.activity-filter-card .form-control:focus,
.activity-filter-card .form-select:focus {
    border-color: #78a88a;
    box-shadow: 0 0 0 3px rgba(40,114,72,.09);
}
.activity-filter-card .btn {
    min-height: 39px;
    padding: 8px 13px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.activity-table-card { overflow: hidden; }
.activity-table-header {
    padding: 16px 19px;
    border-bottom: 1px solid #e8eee9;
}
.activity-table-header h5 {
    margin: 0;
    color: #174b35;
    font-size: 18px;
    font-weight: 750;
}
.activity-table {
    margin: 0;
    min-width: 850px;
}
.activity-table thead th {
    padding: 10px 12px;
    background: #f5f8f6;
    color: #64736a;
    border-bottom: 1px solid #e5ece7;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .35px;
    text-transform: uppercase;
    white-space: nowrap;
}
.activity-table tbody td {
    padding: 10px 12px;
    vertical-align: middle;
    color: #48574e;
    border-color: #edf1ee;
    font-size: 11px;
    line-height: 1.4;
}
.activity-table tbody tr:hover { background: #fafcf9; }
.activity-user { color: #294535; font-size: 11px; font-weight: 700; }
.activity-email { color: #849087; font-size: 10px; margin-top: 2px; }
.activity-description { max-width: 390px; line-height: 1.45; }
.activity-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}
.activity-green { color: #28633c; background: #e7f1e8; }
.activity-blue { color: #2d6191; background: #e8f1fa; }
.activity-purple { color: #684a91; background: #f0eaf7; }
.activity-gold { color: #80651e; background: #f7f0d9; }
.activity-neutral { color: #647067; background: #edf0ed; }
.activity-date { white-space: nowrap; color: #657166; }
.activity-pagination {
    padding: 13px 18px;
    border-top: 1px solid #e8eee9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.activity-pagination a {
    display: inline-block;
    padding: 6px 11px;
    border: 1px solid #dfe8e1;
    border-radius: 7px;
    color: #245c3a;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
}
.activity-pagination a:hover { background: #edf3ed; }
.activity-pagination .disabled { opacity: .4; pointer-events: none; }
.activity-empty {
    padding: 30px 15px !important;
    text-align: center;
    color: #748078 !important;
    font-size: 12px !important;
}
.activity-live-status {
    padding: 0 18px 9px;
    color: #748078;
    font-size: 11px;
}
.activity-live-status strong { color: #174b35; }
@media (max-width: 767px) {
    .activity-page { padding: 16px 0 24px; }
    .activity-heading h1 { font-size: 25px; }
    .activity-summary-card { padding: 14px; min-height: 90px; }
    .activity-summary-number { font-size: 24px; }
    .activity-filter-card { padding: 13px; }
    .activity-table-header { padding: 14px; }
    .activity-pagination { padding: 12px 14px; }
}
</style>

<div class="activity-page">

    <div class="activity-heading">
        <span class="eyebrow">SYSTEM MONITORING</span>
        <h1>System Activity Logs</h1>
        <p>Review important actions and activities performed within the system.</p>
    </div>

    <!-- SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-12 col-md-4">
            <div class="activity-summary-card">
                <div class="activity-summary-label">Total Activity Records</div>
                <p class="activity-summary-number">
                    <?= number_format((int)($summary['total'] ?? 0)) ?>
                </p>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="activity-summary-card">
                <div class="activity-summary-label">Activities Today</div>
                <p class="activity-summary-number">
                    <?= number_format((int)($summary['today'] ?? 0)) ?>
                </p>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="activity-summary-card">
                <div class="activity-summary-label">Users with Recorded Activity</div>
                <p class="activity-summary-number">
                    <?= number_format((int)($summary['active_users'] ?? 0)) ?>
                </p>
            </div>
        </div>

    </div>

    <!-- FILTERS -->
    <div class="activity-filter-card">

        <form method="GET" id="activityFilterForm" class="row g-2 align-items-end">

            <div class="col-12 col-md-6">
                <label for="search">Search Activity</label>
                <input
                    type="text"
                    name="search"
                    id="search"
                    autocomplete="off"
                    class="form-control"
                    value="<?= e($search) ?>"
                    placeholder="Search user, description, or record ID..."
                >
            </div>

            <div class="col-12 col-md-4">
                <label for="action">Filter by Action</label>
                <select name="action" id="action" class="form-select">

                    <option value="">All Activities</option>

                    <?php foreach ($allowedActions as $action): ?>
                        <option
                            value="<?= e($action) ?>"
                            <?= $actionFilter === $action ? 'selected' : '' ?>
                        >
                            <?= e(str_replace('_', ' ', $action)) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-green w-100">
                    Filter
                </button>

                <a href="activity_logs.php" class="btn btn-light-outline">
                    Reset
                </a>
            </div>

        </form>

    </div>

    <div class="activity-live-status" id="activityLiveStatus" aria-live="polite"></div>

    <!-- ACTIVITY TABLE -->
    <div class="activity-table-card">

        <div class="activity-table-header">
            <h5>Activity Records</h5>
        </div>

        <div class="table-responsive">

            <table class="table activity-table">

                <thead>
                    <tr>
                        <th>Administrator / User</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Related Record</th>
                        <th>IP Address</th>
                        <th>Date and Time</th>
                    </tr>
                </thead>

                <tbody id="activityTableBody">

                    <?php if (!$logs): ?>

                        <tr>
                            <td colspan="6" class="activity-empty">
                                No activity records found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($logs as $log): ?>

                            <tr>

                                <td>
                                    <div class="activity-user">
                                        <?= e($log['full_name'] ?? 'Deleted User') ?>
                                    </div>

                                    <div class="activity-email">
                                        <?= e($log['email'] ?? 'Account unavailable') ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="activity-badge <?= activityBadgeClass($log['action']) ?>">
                                        <?= e(str_replace('_', ' ', $log['action'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="activity-description">
                                        <?= e($log['description']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if ($log['entity_type']): ?>
                                        <?= e($log['entity_type']) ?>

                                        <?php if ($log['entity_id'] !== null): ?>
                                            #<?= (int)$log['entity_id'] ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= e($log['ip_address'] ?? 'Unavailable') ?>
                                </td>

                                <td class="activity-date">
                                    <?= e(date('M d, Y h:i A', strtotime($log['created_at']))) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINATION -->
        <div class="activity-pagination" id="activityPagination">

            <span class="text-muted small">
                Showing
                <?= $totalLogs > 0 ? $offset + 1 : 0 ?>
                to
                <?= min($offset + $perPage, $totalLogs) ?>
                of
                <?= number_format($totalLogs) ?> records
            </span>

            <div class="d-flex gap-2">

                <a
                    href="<?= e(activityPageUrl(max(1, $currentPageNumber - 1))) ?>"
                    class="<?= $currentPageNumber <= 1 ? 'disabled' : '' ?>"
                >
                    Previous
                </a>

                <a
                    href="<?= e(activityPageUrl(min($totalPages, $currentPageNumber + 1))) ?>"
                    class="<?= $currentPageNumber >= $totalPages ? 'disabled' : '' ?>"
                >
                    Next
                </a>

            </div>

        </div>

    </div>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('activityFilterForm');
    const searchInput = document.getElementById('search');
    const actionFilter = document.getElementById('action');
    const tableBody = document.getElementById('activityTableBody');
    const liveStatus = document.getElementById('activityLiveStatus');
    const pagination = document.getElementById('activityPagination');
    if (!form || !searchInput || !actionFilter || !tableBody || !liveStatus || !pagination) return;

    let debounceTimer = null;
    let activeRequest = null;

    function updatePagination(data) {
        const summary = pagination.querySelector('span');
        if (summary) {
            summary.innerHTML = 'Showing ' + data.from + ' to ' + data.to +
                ' of ' + Number(data.total).toLocaleString() + ' records';
        }

        const links = pagination.querySelectorAll('a');
        if (links.length >= 2) {
            links[0].href = data.previousUrl;
            links[0].classList.toggle('disabled', !data.hasPrevious);
            links[1].href = data.nextUrl;
            links[1].classList.toggle('disabled', !data.hasNext);
        }
    }

    async function loadActivities(page = 1, updateAddress = true) {
        if (activeRequest) activeRequest.abort();
        activeRequest = new AbortController();

        const params = new URLSearchParams();
        params.set('ajax', '1');
        params.set('search', searchInput.value.trim());
        params.set('action', actionFilter.value);
        params.set('page', String(page));

        liveStatus.textContent = 'Searching activity records...';
        try {
            const endpoint = window.location.pathname + '?' + params.toString();
            const response = await fetch(endpoint, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: activeRequest.signal
            });
            if (!response.ok) throw new Error('Unable to load activity records (HTTP ' + response.status + ').');
            const data = await response.json();

            tableBody.innerHTML = data.rows;
            updatePagination(data);
            liveStatus.innerHTML = '<strong>' + Number(data.total).toLocaleString() +
                '</strong> matching activity record(s)';
            if (updateAddress) {
                const address = new URL(window.location.href);
                address.search = '';
                if (searchInput.value.trim()) address.searchParams.set('search', searchInput.value.trim());
                if (actionFilter.value) address.searchParams.set('action', actionFilter.value);
                if (data.page > 1) address.searchParams.set('page', data.page);
                window.history.replaceState({}, '', address);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                liveStatus.textContent = 'Could not refresh activity records. Please try again.';
            }
        }
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () { loadActivities(1); }, 250);
    });
    actionFilter.addEventListener('change', function () { loadActivities(1); });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        loadActivities(1);
    });

    pagination.addEventListener('click', function (event) {
        const link = event.target.closest('a');
        if (!link || link.classList.contains('disabled')) return;
        event.preventDefault();
        const url = new URL(link.href, window.location.href);
        loadActivities(Number(url.searchParams.get('page') || 1));
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
