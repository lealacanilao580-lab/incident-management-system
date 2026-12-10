
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/activity_log.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$pageTitle = "Incident Assignments";

$errors = [];
$success = "";

$assignmentStatuses = [
    "Assigned",
    "On the Way",
    "Responding",
    "Completed",
    "Cancelled"
];

// Update assignment status.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $errors[] = "Invalid session. Please refresh and try again.";
    } else {

        $assignmentId = filter_var(
            $_POST["assignment_id"] ?? "",
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST["assignment_status"] ?? "";

        if (!$assignmentId) {
            $errors[] = "Invalid assignment.";
        }

        if (!in_array($newStatus, $assignmentStatuses, true)) {
            $errors[] = "Please select a valid assignment status.";
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT
                        a.id,
                        a.assignment_status,
                        a.incident_id,
                        i.user_id,
                        i.report_code,
                        i.incident_type
                    FROM incident_assignments a
                    INNER JOIN incidents i
                        ON i.id = a.incident_id
                    WHERE a.id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$assignmentId]);
                $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$assignment) {
                    throw new RuntimeException("Assignment not found.");
                }

                $previousStatus = $assignment['assignment_status'];
                $incidentId = (int)$assignment['incident_id'];

                if ($previousStatus === $newStatus) {
                    throw new RuntimeException(
                        "The assignment already has this status."
                    );
                }

                // Do not allow changes after a final status.
                if (in_array($previousStatus, ['Completed', 'Cancelled'], true)) {
                    throw new RuntimeException(
                        "This assignment already has a final status and cannot be changed."
                    );
                }

                $completedAt = $newStatus === "Completed"
                    ? date("Y-m-d H:i:s")
                    : null;

                // Update assignment.
                $update = $pdo->prepare("
                    UPDATE incident_assignments
                    SET assignment_status = ?,
                        completed_at = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $newStatus,
                    $completedAt,
                    $assignmentId
                ]);

                // Record assignment status history.
                $historyStmt = $pdo->prepare("
                    INSERT INTO assignment_status_history (
                        assignment_id,
                        changed_by,
                        previous_status,
                        new_status,
                        remarks
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $historyStmt->execute([
                    $assignmentId,
                    (int)$_SESSION['user']['id'],
                    $previousStatus,
                    $newStatus,
                    'Assignment status updated by administrator.'
                ]);

                // Determine the related incident status.
                $incidentStatus = null;

                if ($newStatus === "Assigned") {

                    $incidentStatus = "Assigned";

                } elseif (in_array($newStatus, ["On the Way", "Responding"], true)) {

                    $incidentStatus = "Ongoing";

                } elseif ($newStatus === "Completed") {

                    $activeStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM incident_assignments
                        WHERE incident_id = ?
                          AND id <> ?
                          AND assignment_status IN (
                              'Assigned',
                              'On the Way',
                              'Responding'
                          )
                    ");

                    $activeStmt->execute([$incidentId, $assignmentId]);
                    $activeAssignments = (int)$activeStmt->fetchColumn();

                    if ($activeAssignments === 0) {
                        $incidentStatus = "Resolved";
                    }

                } else {

                    $activeStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM incident_assignments
                        WHERE incident_id = ?
                          AND id <> ?
                          AND assignment_status IN (
                              'Assigned',
                              'On the Way',
                              'Responding'
                          )
                    ");

                    $activeStmt->execute([$incidentId, $assignmentId]);
                    $activeAssignments = (int)$activeStmt->fetchColumn();

                    $incidentStatus = $activeAssignments === 0
                        ? "Verified"
                        : null;
                }

                // Update incident status if needed.
                if ($incidentStatus !== null) {

                    $updateIncident = $pdo->prepare("
                        UPDATE incidents
                        SET status = ?
                        WHERE id = ?
                    ");

                    $updateIncident->execute([
                        $incidentStatus,
                        $incidentId
                    ]);
                }

                // Prepare resident notification.
                $reportCode = $assignment['report_code'];
                $incidentType = $assignment['incident_type'];

                if ($newStatus === 'Assigned') {

                    $notificationTitle = 'Response Team Assignment Updated';

                    $notificationMessage =
                        "A response team assignment for incident "
                        . $reportCode . " (" . $incidentType
                        . ") has been marked as Assigned.";

                } elseif ($newStatus === 'On the Way') {

                    $notificationTitle = 'Response Team Is on the Way';

                    $notificationMessage =
                        "The response team assigned to incident "
                        . $reportCode
                        . " is on the way to the reported location.";

                } elseif ($newStatus === 'Responding') {

                    $notificationTitle = 'Response Team Is Responding';

                    $notificationMessage =
                        "The response team is now responding to incident "
                        . $reportCode . " (" . $incidentType . ").";

                } elseif ($newStatus === 'Completed' && $incidentStatus === 'Resolved') {

                    $notificationTitle = 'Incident Resolved';

                    $notificationMessage =
                        "The response team has completed its assignment, and incident "
                        . $reportCode
                        . " has been marked as resolved.";

                } elseif ($newStatus === 'Completed') {

                    $notificationTitle = 'Response Team Assignment Completed';

                    $notificationMessage =
                        "A response team has completed its assignment for incident "
                        . $reportCode
                        . ". The incident may still have other active assignments.";

                } else {

                    $notificationTitle = 'Response Team Assignment Cancelled';

                    $notificationMessage =
                        "The response team assignment for incident "
                        . $reportCode . " has been cancelled."
                        . ($incidentStatus === 'Verified'
                            ? " The incident is awaiting another team assignment."
                            : " Other response assignments may still be active.");
                }

                // Notify the resident.
                createNotification(
                    $pdo,
                    (int)$assignment['user_id'],
                    $incidentId,
                    'Assignment Status Updated',
                    $notificationTitle,
                    $notificationMessage
                );

                // Record activity.
                logActivity(
                    $pdo,
                    (int)$_SESSION['user']['id'],
                    'Assignment Status Updated',
                    "Assignment for incident {$reportCode} "
                    . "changed from {$previousStatus} to {$newStatus}.",
                    'Incident Assignment',
                    (int)$assignmentId
                );

                $pdo->commit();

                header("Location: assignments.php?success=updated");
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($e instanceof RuntimeException) {
                    $errors[] = $e->getMessage();
                } else {
                    error_log("Assignment update error: " . $e->getMessage());
                    $errors[] = "Unable to update the assignment. Please try again.";
                }
            }
        }
    }
}

// Success message.
if (isset($_GET["success"]) && $_GET["success"] === "assigned") {
    $success = "Response team successfully assigned.";
} elseif (isset($_GET["success"]) && $_GET["success"] === "updated") {
    $success = "Assignment status successfully updated. The resident has been notified.";
}

// Search and filter.
$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");

$sql = "
    SELECT
        a.id AS assignment_id,
        a.assignment_status,
        a.instructions,
        a.assigned_at,
        a.completed_at,

        i.id AS incident_id,
        i.report_code,
        i.incident_type,
        i.location,
        i.status AS incident_status,

        t.team_name,
        t.team_category,
        t.contact_person,
        t.contact_number,

        u.full_name AS assigned_by_name

    FROM incident_assignments a

    INNER JOIN incidents i
        ON a.incident_id = i.id

    INNER JOIN response_teams t
        ON a.team_id = t.id

    INNER JOIN users u
        ON a.assigned_by = u.id

    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            i.report_code LIKE ?
            OR i.incident_type LIKE ?
            OR i.location LIKE ?
            OR t.team_name LIKE ?
            OR t.contact_person LIKE ?
        )
    ";

    $keyword = "%{$search}%";

    $params = array_merge($params, [
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    ]);
}

if ($statusFilter !== "" && in_array($statusFilter, $assignmentStatuses, true)) {
    $sql .= " AND a.assignment_status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY a.assigned_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Overall counts.
$totalAssignments = (int)$pdo->query("
    SELECT COUNT(*) FROM incident_assignments
")->fetchColumn();

$activeAssignments = (int)$pdo->query("
    SELECT COUNT(*)
    FROM incident_assignments
    WHERE assignment_status IN (
        'Assigned',
        'On the Way',
        'Responding'
    )
")->fetchColumn();

$completedAssignments = (int)$pdo->query("
    SELECT COUNT(*)
    FROM incident_assignments
    WHERE assignment_status = 'Completed'
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.assignments-page {
    padding: 40px 0 70px;
}

.assignment-stat-card,
.assignment-table-card {
    background: var(--white, #fff);
    border: 1px solid var(--border, #e5e5e5);
    border-radius: 16px;
    padding: 23px;
    height: 100%;
    box-shadow: var(--shadow, 0 5px 20px rgba(0,0,0,.04));
}

.assignment-stat-label {
    color: var(--muted, #777);
    font-size: 14px;
}

.assignment-stat-number {
    font-size: 30px;
    font-weight: 750;
    margin-top: 8px;
}

.assignment-table-card {
    margin-top: 25px;
}

.assignment-table-card h2 {
    font-size: 21px;
    font-weight: 700;
}

.assignment-table-card table {
    min-width: 1050px;
}

.assignment-table-card th {
    white-space: nowrap;
    color: var(--muted, #777);
    font-size: 13px;
}

.assignment-table-card td {
    vertical-align: middle;
}

.assignment-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.assignment-status.assigned {
    background: #e8efff;
    color: #315caa;
}

.assignment-status.on-the-way {
    background: #fff1d6;
    color: #95620b;
}

.assignment-status.responding {
    background: #e9e0ff;
    color: #6942a5;
}

.assignment-status.completed {
    background: #e3f5e9;
    color: #237642;
}

.assignment-status.cancelled {
    background: #fce8e8;
    color: #a83232;
}

.assignment-filters {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.assignment-filters .form-control {
    max-width: 320px;
}

.assignment-update-form {
    min-width: 210px;
}

.assignment-update-form .form-control {
    margin-bottom: 7px;
}

@media(max-width: 768px) {
    .assignments-page {
        padding: 25px 0 45px;
    }

    .assignment-filters {
        flex-direction: column;
    }

    .assignment-filters .form-control {
        max-width: 100%;
    }
}
</style>

<section class="assignments-page">
    <div class="container">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <span class="eyebrow">INCIDENT MANAGEMENT</span>
                <h1>Incident Assignments</h1>
                <p class="text-muted mb-0">
                    Monitor assigned response teams and track their progress.
                </p>
            </div>

            <a href="assign_incident.php" class="btn btn-green">
                + Assign a Team
            </a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <strong>Please check the following:</strong>
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="row g-3">

            <div class="col-md-4">
                <div class="assignment-stat-card">
                    <div class="assignment-stat-label">Total Assignments</div>
                    <div class="assignment-stat-number">
                        <?= $totalAssignments ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="assignment-stat-card">
                    <div class="assignment-stat-label">Active Assignments</div>
                    <div class="assignment-stat-number">
                        <?= $activeAssignments ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="assignment-stat-card">
                    <div class="assignment-stat-label">Completed Assignments</div>
                    <div class="assignment-stat-number">
                        <?= $completedAssignments ?>
                    </div>
                </div>
            </div>

        </div>

        <div class="assignment-table-card">

            <div class="mb-3">
                <h2>Assignment Records</h2>
                <p class="text-muted mb-0">
                    View the incident, assigned team, and current response status.
                </p>
            </div>

            <form method="GET" class="assignment-filters">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    value="<?= e($search) ?>"
                    placeholder="Search report, location, or team..."
                >

                <select name="status" class="form-control">
                    <option value="">All Statuses</option>

                    <?php foreach ($assignmentStatuses as $status): ?>
                        <option
                            value="<?= e($status) ?>"
                            <?= $statusFilter === $status ? "selected" : "" ?>
                        >
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-green">
                    Filter
                </button>

                <a href="assignments.php" class="btn btn-light-outline">
                    Clear
                </a>

            </form>

            <div class="table-responsive">
                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>Report Code</th>
                            <th>Incident</th>
                            <th>Location</th>
                            <th>Assigned Team</th>
                            <th>Contact Person</th>
                            <th>Assigned By</th>
                            <th>Assigned Date</th>
                            <th>Response Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!$assignments): ?>

                        <tr>
                            <td colspan="9" class="text-center py-5">
                                No assignment records found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($assignments as $assignment): ?>

                            <?php
                            $statusClass = strtolower(
                                str_replace(' ', '-', $assignment['assignment_status'])
                            );
                            ?>

                            <tr>
                                <td>
                                    <strong><?= e($assignment['report_code']) ?></strong>
                                </td>

                                <td>
                                    <?= e($assignment['incident_type']) ?>
                                </td>

                                <td>
                                    <?= e($assignment['location']) ?>
                                </td>

                                <td>
                                    <strong><?= e($assignment['team_name']) ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= e($assignment['team_category']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($assignment['contact_person']) ?>
                                    <br>
                                    <small class="text-muted">
                                        <?= e($assignment['contact_number']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($assignment['assigned_by_name']) ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'M d, Y h:i A',
                                        strtotime($assignment['assigned_at'])
                                    )) ?>
                                </td>

                                <td>
                                    <span class="assignment-status <?= e($statusClass) ?>">
                                        <?= e($assignment['assignment_status']) ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if (!in_array(
                                        $assignment['assignment_status'],
                                        ['Completed', 'Cancelled'],
                                        true
                                    )): ?>

                                        <form
                                            method="POST"
                                            class="assignment-update-form"
                                            onsubmit="return confirm('Update this assignment status?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="assignment_id"
                                                value="<?= (int)$assignment['assignment_id'] ?>"
                                            >

                                            <select
                                                name="assignment_status"
                                                class="form-control"
                                                required
                                            >
                                                <?php foreach ($assignmentStatuses as $status): ?>
                                                    <option
                                                        value="<?= e($status) ?>"
                                                        <?= $assignment['assignment_status'] === $status ? 'selected' : '' ?>
                                                    >
                                                        <?= e($status) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-green w-100"
                                            >
                                                Update
                                            </button>
                                        </form>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Final status
                                        </span>

                                    <?php endif; ?>

                                </td>
                            </tr>

                            <?php if (!empty($assignment['instructions'])): ?>
                                <tr>
                                    <td colspan="9" class="pt-0">
                                        <small class="text-muted">
                                            <strong>Instructions:</strong>
                                            <?= e($assignment['instructions']) ?>
                                        </small>
                                    </td>
                                </tr>
                            <?php endif; ?>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>
                </table>
            </div>

        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
