<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/activity_log.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$pageTitle = "User Management";

// Disable / enable a resident account (AJAX POST, returns JSON).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_active') {
    header('Content-Type: application/json; charset=utf-8');

    $respond = static function (bool $ok, string $message, array $extra = []): void {
        echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra));
        exit;
    };

    if (!verify_csrf()) {
        http_response_code(419);
        $respond(false, 'Your session has expired. Please refresh the page and try again.');
    }

    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $makeActive = ($_POST['active'] ?? '') === '1' ? 1 : 0;

    if (!$targetId || $targetId <= 0) {
        http_response_code(400);
        $respond(false, 'Invalid account.');
    }

    if ($targetId === (int)$_SESSION['user']['id']) {
        $respond(false, 'You cannot disable your own account.');
    }

    $targetStmt = $pdo->prepare("SELECT id, full_name, role, is_active FROM users WHERE id = ? LIMIT 1");
    $targetStmt->execute([$targetId]);
    $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        http_response_code(404);
        $respond(false, 'Account not found.');
    }

    // Only resident accounts can be blocked here. Admin and response-team accounts are managed elsewhere.
    if ($target['role'] !== 'resident') {
        $respond(false, 'Only resident accounts can be disabled or enabled.');
    }

    $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?")->execute([$makeActive, $targetId]);

    logActivity(
        $pdo,
        (int)$_SESSION['user']['id'],
        $makeActive ? 'Account Enabled' : 'Account Disabled',
        "Resident account {$target['full_name']} (#{$targetId}) was " . ($makeActive ? 'enabled' : 'disabled') . ' by the administrator.',
        'User',
        $targetId
    );

    $respond(true, $makeActive ? 'Account enabled.' : 'Account disabled.', ['active' => $makeActive]);
}

/**
 * Render the table rows for the account list (used by the page and the live search).
 */
function render_user_rows(array $users): string
{
    ob_start();

    if (!$users) {
        echo '<tr><td colspan="7" class="text-center py-5 user-empty-state">No registered accounts match your search.</td></tr>';
    }

    foreach ($users as $account) {
        $isActive = (int)($account['is_active'] ?? 1) === 1;
        $isResident = $account['role'] === 'resident';
        $isSelf = (int)$account['id'] === (int)($_SESSION['user']['id'] ?? 0);
        ?>
        <tr class="<?= $isActive ? '' : 'user-row-disabled' ?>">
            <td>#<?= (int)$account['id'] ?></td>
            <td>
                <div class="user-name-cell">
                    <span class="user-avatar">
                        <?= e(strtoupper(substr($account['full_name'] ?? '', 0, 1))) ?>
                    </span>
                    <strong><?= e($account['full_name']) ?></strong>
                </div>
            </td>
            <td><?= e($account['email']) ?></td>
            <td><?= e($account['phone'] ?: 'Not provided') ?></td>
            <td>
                <span class="user-role <?= e($account['role']) ?>">
                    <?= e($account['role']) ?>
                </span>
            </td>
            <td>
                <span class="user-status <?= $isActive ? 'active' : 'disabled' ?>">
                    <?= $isActive ? 'Active' : 'Disabled' ?>
                </span>
            </td>
            <td>
                <?php if ($isResident && !$isSelf): ?>
                    <button type="button"
                            class="user-toggle-btn <?= $isActive ? 'is-disable' : 'is-enable' ?> js-toggle-user"
                            data-user-id="<?= (int)$account['id'] ?>"
                            data-user-name="<?= e($account['full_name']) ?>"
                            data-make-active="<?= $isActive ? '0' : '1' ?>">
                        <?= $isActive ? 'Disable' : 'Enable' ?>
                    </button>
                <?php else: ?>
                    <span class="text-muted">&mdash;</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    return ob_get_clean();
}

// Search and filter values.
$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');

$allowedRoles = ['resident', 'admin'];

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = '';
}

$statusFilter = trim($_GET['status'] ?? '');
if (!in_array($statusFilter, ['active', 'disabled'], true)) {
    $statusFilter = '';
}

// Build user query.
$sql = "
    SELECT
        id,
        full_name,
        email,
        phone,
        role,
        is_active
    FROM users
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            full_name LIKE ?
            OR email LIKE ?
            OR phone LIKE ?
        )
    ";

    $keyword = '%' . $search . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($roleFilter !== '') {
    $sql .= " AND role = ?";
    $params[] = $roleFilter;
}

if ($statusFilter === 'active') {
    $sql .= " AND is_active = 1";
} elseif ($statusFilter === 'disabled') {
    $sql .= " AND is_active = 0";
}

$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);


$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// AJAX endpoint used by live search and role filtering.
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    $rowsHtml = render_user_rows($users);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'rows' => $rowsHtml,
        'count' => count($users),
        'search' => $search,
        'role' => $roleFilter,
        'status' => $statusFilter
    ]);
    exit;
}

// Account statistics.
$totalUsers = (int)$pdo->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$totalResidents = (int)$pdo->query("
    SELECT COUNT(*) FROM users
    WHERE role = 'resident'
")->fetchColumn();

$totalAdmins = (int)$pdo->query("
    SELECT COUNT(*) FROM users
    WHERE role = 'admin'
")->fetchColumn();

$totalDisabled = (int)$pdo->query("
    SELECT COUNT(*) FROM users
    WHERE is_active = 0
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.user-management-page {
    max-width: 1480px;
    margin: 0 auto;
    padding: 20px 26px 30px;
    color: #26352d;
    background: #f6f8f6;
    min-height: calc(100vh - 120px);
}

.user-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin: 0 0 17px;
    padding: 0 0 15px;
    border-bottom: 1px solid #e5ece7;
}

.user-page-heading .eyebrow {
    display: block;
    color: #287248;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1.7px;
    margin-bottom: 5px;
}

.user-page-heading h1 {
    color: #174b35;
    font-size: 30px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.35px;
    margin: 0 0 5px;
}

.user-page-heading p {
    color: #748078;
    font-size: 13px;
    line-height: 1.5;
    margin: 0;
}

.user-summary-row {
    --bs-gutter-x: 14px;
    --bs-gutter-y: 14px;
    margin-bottom: 16px;
}

.user-stat-card,
.user-table-card {
    background: #fff;
    border: 1px solid #e5ece7;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25,65,45,.035);
}

.user-stat-card {
    min-height: 105px;
    height: 100%;
    padding: 16px 18px;
}

.user-stat-label {
    color: #68776e;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.user-stat-number {
    color: #203c2d;
    font-size: 27px;
    line-height: 1.15;
    font-weight: 750;
    margin: 0;
}

.user-table-card {
    margin-top: 0;
    padding: 18px 20px;
}

.user-table-heading {
    margin-bottom: 13px;
}

.user-table-heading h2 {
    color: #174b35;
    font-size: 19px;
    line-height: 1.3;
    font-weight: 750;
    margin: 0 0 4px;
}

.user-table-heading p {
    color: #748078;
    font-size: 12px;
    margin: 0;
}

.user-search-form {
    display: grid;
    grid-template-columns: minmax(240px, 1.4fr) minmax(170px, .7fr) minmax(150px, .6fr) auto auto;
    gap: 9px;
    margin-bottom: 13px;
}

.user-search-form .form-control {
    width: 100%;
    max-width: none;
    min-height: 39px;
    padding: 8px 11px;
    border: 1px solid #dfe8e1;
    border-radius: 8px;
    color: #34483b;
    background: #fff;
    font-size: 12px;
    box-shadow: none;
}

.user-search-form .form-control:focus {
    border-color: #78a88a;
    box-shadow: 0 0 0 3px rgba(40,114,72,.09);
}

.user-search-form .btn {
    min-height: 39px;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.user-name-cell {
    display: flex;
    align-items: center;
    min-width: 180px;
}

.user-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: #e8f1ea;
    color: #245b34;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 750;
    margin-right: 9px;
    flex-shrink: 0;
}

.user-name-cell strong {
    color: #294535;
    font-size: 11.5px;
    font-weight: 700;
}

.user-role {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
    white-space: nowrap;
}

.user-status {
    display: inline-flex;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}
.user-status.active { background: #eaf5ec; color: #287a46; }
.user-status.disabled { background: #fcebec; color: #a8323e; }
.user-row-disabled td { background: #fbf6f6; color: #7a6a6a; }
.user-toggle-btn {
    border: 1px solid transparent;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.user-toggle-btn.is-disable { background: #fff; border-color: #d9a3a8; color: #a8323e; }
.user-toggle-btn.is-disable:hover { background: #fcebec; }
.user-toggle-btn.is-enable { background: #287a46; color: #fff; }
.user-toggle-btn.is-enable:hover { background: #1e6037; }
.user-toggle-btn:disabled { opacity: .55; cursor: wait; }
.user-flash {
    display: none;
    margin: 0 0 14px;
    padding: 10px 14px;
    border-radius: 8px;
    font-size: 13px;
}
.user-flash.show { display: block; }
.user-flash.ok { background: #edf8f0; color: #24643c; border: 1px solid #d5eadb; }
.user-flash.err { background: #fff0f0; color: #9e3434; border: 1px solid #f4d4d4; }

.user-role.resident {
    background: #e8efff;
    color: #315caa;
}

.user-role.admin {
    background: #e3f5e9;
    color: #237642;
}

.user-table-card .table-responsive {
    width: 100%;
    border-radius: 8px;
}

.user-table-card table {
    min-width: 750px;
    margin: 0;
}

.user-table-card th {
    padding: 10px 11px;
    white-space: nowrap;
    color: #64736a;
    background: #f5f8f6;
    border-bottom: 1px solid #e5ece7;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .35px;
    text-transform: uppercase;
}

.user-table-card td {
    padding: 10px 11px;
    vertical-align: middle;
    color: #48574e;
    border-color: #edf1ee;
    font-size: 11.5px;
    line-height: 1.4;
}

.user-table-card tbody tr:hover {
    background: #fafcf9;
}

.user-table-card tbody tr:last-child td {
    border-bottom: 0;
}

.user-results-count {
    color: #748078;
    font-size: 11px;
    margin: 10px 0 0;
}

.user-results-count strong {
    color: #174b35;
}

@media (max-width: 991px) {
    .user-management-page {
        padding: 18px 18px 26px;
    }
    .user-page-heading h1 {
        font-size: 28px;
    }
}

@media (max-width: 767px) {
    .user-management-page {
        padding: 16px 12px 24px;
    }
    .user-page-heading {
        align-items: flex-start;
    }
    .user-page-heading h1 {
        font-size: 25px;
    }
    .user-stat-card {
        min-height: 90px;
        padding: 14px;
    }
    .user-stat-number {
        font-size: 24px;
    }
    .user-table-card {
        padding: 14px;
    }
    .user-search-form {
        grid-template-columns: 1fr;
    }
    .user-search-form .btn {
        width: 100%;
    }
}
</style>

<section class="user-management-page">
    <div class="container-fluid px-0">

        <!-- PAGE HEADING -->
        <div class="user-page-heading">
            <div>
                <span class="eyebrow">ADMINISTRATION</span>
                <h1>User Management</h1>
                <p>View registered accounts and disable resident accounts used for spam or fake reports.</p>
            </div>
        </div>

        <!-- ACCOUNT STATISTICS -->
        <div class="row g-3 user-summary-row">

            <div class="col-md-3">
                <div class="user-stat-card">
                    <div class="user-stat-label">Total Registered Accounts</div>
                    <div class="user-stat-number"><?= $totalUsers ?></div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="user-stat-card">
                    <div class="user-stat-label">Resident Accounts</div>
                    <div class="user-stat-number"><?= $totalResidents ?></div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="user-stat-card">
                    <div class="user-stat-label">Administrator Accounts</div>
                    <div class="user-stat-number"><?= $totalAdmins ?></div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="user-stat-card">
                    <div class="user-stat-label">Disabled Accounts</div>
                    <div class="user-stat-number" id="disabledCount"><?= $totalDisabled ?></div>
                </div>
            </div>

        </div>

        <!-- USER DIRECTORY -->
        <div class="user-table-card">

            <div class="user-table-heading">
                <h2>Registered Accounts</h2>
                <p>Search and filter residents and administrators.</p>
            </div>

            <div class="user-flash" id="userFlash" role="status"></div>

            <!-- SEARCH AND FILTER -->
            <form method="GET" id="userSearchForm" class="user-search-form">

                <input
                    type="text"
                    name="search"
                    id="userSearchInput"
                    autocomplete="off"
                    class="form-control"
                    value="<?= e($search) ?>"
                    placeholder="Search name, email, or mobile number..."
                >

                <select name="role" id="userRoleFilter" class="form-control">
                    <option value="">All Account Types</option>
                    <option value="resident" <?= $roleFilter === 'resident' ? 'selected' : '' ?>>
                        Resident
                    </option>
                    <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>
                        Administrator
                    </option>
                </select>

                <select name="status" id="userStatusFilter" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="disabled" <?= $statusFilter === 'disabled' ? 'selected' : '' ?>>Disabled</option>
                </select>

                <button type="submit" class="btn btn-green">Search</button>

                <a href="users.php" class="btn btn-light-outline">Clear</a>

            </form>

            <!-- USER TABLE -->
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Account ID</th>
                            <th>Full Name</th>
                            <th>Email Address</th>
                            <th>Mobile Number</th>
                            <th>Account Type</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody id="usersTableBody">
                    <?= render_user_rows($users) ?>
                    </tbody>
                </table>
            </div>

            <div class="user-results-count" id="userResultsCount" aria-live="polite">
                Showing <strong><?= count($users) ?></strong> account(s).
            </div>

        </div>

    </div>
</section>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('userSearchForm');
    const searchInput = document.getElementById('userSearchInput');
    const roleFilter = document.getElementById('userRoleFilter');
    const tableBody = document.getElementById('usersTableBody');
    const resultsCount = document.getElementById('userResultsCount');
    const statusFilter = document.getElementById('userStatusFilter');
    const flash = document.getElementById('userFlash');
    const disabledCount = document.getElementById('disabledCount');
    const csrfToken = <?= json_encode(csrf_token()) ?>;

    if (!form || !searchInput || !roleFilter || !tableBody || !resultsCount || !statusFilter) return;

    function showFlash(message, ok) {
        flash.textContent = message;
        flash.className = 'user-flash show ' + (ok ? 'ok' : 'err');
        clearTimeout(showFlash.timer);
        showFlash.timer = setTimeout(function () { flash.className = 'user-flash'; }, 4000);
    }

    let debounceTimer = null;
    let activeRequest = null;

    async function updateUsers() {
        if (activeRequest) activeRequest.abort();
        activeRequest = new AbortController();

        const params = new URLSearchParams();
        params.set('ajax', '1');
        params.set('search', searchInput.value.trim());
        params.set('role', roleFilter.value);
        params.set('status', statusFilter.value);

        resultsCount.textContent = 'Updating account results...';

        try {
            const response = await fetch(window.location.pathname + '?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: activeRequest.signal
            });

            if (!response.ok) {
                throw new Error('Unable to retrieve account records (HTTP ' + response.status + ').');
            }

            const data = await response.json();
            tableBody.innerHTML = data.rows;
            resultsCount.innerHTML = 'Showing <strong>' + Number(data.count).toLocaleString() + '</strong> account(s).';

            const currentUrl = new URL(window.location.href);
            currentUrl.search = '';
            if (searchInput.value.trim()) currentUrl.searchParams.set('search', searchInput.value.trim());
            if (roleFilter.value) currentUrl.searchParams.set('role', roleFilter.value);
            if (statusFilter.value) currentUrl.searchParams.set('status', statusFilter.value);
            window.history.replaceState({}, '', currentUrl);
        } catch (error) {
            if (error.name !== 'AbortError') {
                resultsCount.textContent = 'Could not update account results. Please try again.';
            }
        }
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(updateUsers, 250);
    });

    roleFilter.addEventListener('change', updateUsers);
    statusFilter.addEventListener('change', updateUsers);

    // Disable / enable an account.
    tableBody.addEventListener('click', async function (event) {
        const button = event.target.closest('.js-toggle-user');
        if (!button) return;

        const makeActive = button.dataset.makeActive === '1';
        const name = button.dataset.userName || 'this account';
        const question = makeActive
            ? 'Enable ' + name + '? They will be able to log in again.'
            : 'Disable ' + name + '? They will be signed out and cannot log in or submit reports.';
        if (!window.confirm(question)) return;

        button.disabled = true;

        try {
            const body = new URLSearchParams();
            body.set('action', 'toggle_active');
            body.set('csrf_token', csrfToken);
            body.set('user_id', button.dataset.userId);
            body.set('active', makeActive ? '1' : '0');

            const response = await fetch(window.location.pathname, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: body
            });
            const data = await response.json();

            showFlash(data.message || 'Done.', !!data.ok);
            if (data.ok) {
                if (disabledCount) {
                    const current = parseInt(disabledCount.textContent, 10) || 0;
                    disabledCount.textContent = Math.max(0, current + (makeActive ? -1 : 1));
                }
                await updateUsers();
            } else {
                button.disabled = false;
            }
        } catch (error) {
            showFlash('Could not update the account. Please try again.', false);
            button.disabled = false;
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        updateUsers();
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
