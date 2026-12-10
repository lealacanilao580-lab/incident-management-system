
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'resident') {
    header('Location: ../login.php');
    exit;
}

$residentId = (int) $_SESSION['user']['id'];
$incidentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$incidentId || $incidentId <= 0) {
    header('Location: dashboard.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Get incident details
|--------------------------------------------------------------------------
| The user_id condition ensures residents can only view their own reports.
*/
$incidentStmt = $pdo->prepare("
    SELECT *
    FROM incidents
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

$incidentStmt->execute([$incidentId, $residentId]);
$incident = $incidentStmt->fetch(PDO::FETCH_ASSOC);

if (!$incident) {
    http_response_code(404);
    exit('Incident report not found or you do not have permission to view it.');
}

/*
|--------------------------------------------------------------------------
| Get assigned response teams
|--------------------------------------------------------------------------
*/
$assignmentStmt = $pdo->prepare("
    SELECT
        ia.id AS assignment_id,
        ia.assignment_status,
        ia.instructions,
        ia.assigned_at,
        ia.completed_at,
        rt.team_name,
        rt.team_category,
        rt.contact_person,
        rt.contact_number
    FROM incident_assignments ia
    INNER JOIN response_teams rt
        ON ia.team_id = rt.id
    WHERE ia.incident_id = ?
    ORDER BY ia.assigned_at DESC
");

$assignmentStmt->execute([$incidentId]);
$assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Get response history
|--------------------------------------------------------------------------
*/
$historyStmt = $pdo->prepare("
    SELECT
        ash.previous_status,
        ash.new_status,
        ash.remarks,
        ash.changed_at,
        u.full_name AS updated_by,
        rt.team_name
    FROM assignment_status_history ash
    INNER JOIN incident_assignments ia
        ON ash.assignment_id = ia.id
    INNER JOIN response_teams rt
        ON ia.team_id = rt.id
    LEFT JOIN users u
        ON ash.changed_by = u.id
    WHERE ia.incident_id = ?
    ORDER BY ash.changed_at DESC, ash.id DESC
");

$historyStmt->execute([$incidentId]);
$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

function trackingBadgeClass($status)
{
    switch ($status) {
        case 'Resolved':
        case 'Completed':
            return 'success';

        case 'Ongoing':
        case 'Responding':
        case 'On the Way':
            return 'primary';

        case 'Verified':
        case 'Assigned':
            return 'info';

        case 'Rejected':
        case 'Cancelled':
            return 'danger';

        default:
            return 'warning';
    }
}

function trackingDate($date)
{
    if (!$date) {
        return 'Not available';
    }

    return date('F d, Y - h:i A', strtotime($date));
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.tracking-container {
    max-width: 1050px;
    margin: 35px auto;
    padding: 0 18px;
}

.tracking-heading {
    margin-bottom: 25px;
}

.tracking-heading h2 {
    color: var(--green-dark, #176b45);
    font-weight: 800;
    margin-bottom: 7px;
}

.admin-message-card {
    margin-bottom: 22px;
    padding: 18px 22px;
    border-radius: 15px;
    border: 1px solid;
}
.admin-message-card.is-rejected { background: #fff3f3; border-color: #f2cccc; color: #8a2f2f; }
.admin-message-card.is-resolved { background: #eef8f1; border-color: #cfe6d6; color: #24643c; }
.admin-message-title { font-size: 12px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; margin-bottom: 6px; }
.admin-message-body { font-size: 15px; line-height: 1.6; }

.tracking-card {
    background: var(--white, #fff);
    border: 1px solid var(--border, #e5e7eb);
    border-radius: 15px;
    padding: 24px;
    margin-bottom: 22px;
    box-shadow: 0 5px 18px rgba(0,0,0,.04);
}

.tracking-card h5 {
    font-weight: 750;
    margin-bottom: 18px;
    color: var(--green-dark, #176b45);
}

.report-code {
    color: var(--green-dark, #176b45);
    font-weight: 800;
    font-size: 19px;
}

.detail-label {
    color: var(--muted, #777);
    font-size: 13px;
    margin-bottom: 4px;
}

.detail-value {
    font-weight: 600;
    margin-bottom: 17px;
    overflow-wrap: anywhere;
}

.status-pill {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 700;
}

.status-warning {
    background: #fff3cd;
    color: #856404;
}

.status-success {
    background: #d1e7dd;
    color: #0f5132;
}

.status-info {
    background: #cff4fc;
    color: #055160;
}

.status-primary {
    background: #cfe2ff;
    color: #084298;
}

.status-danger {
    background: #f8d7da;
    color: #842029;
}

.team-card {
    border: 1px solid var(--border, #e5e7eb);
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 15px;
}

.team-card h6 {
    font-weight: 750;
    margin-bottom: 12px;
}

.timeline {
    position: relative;
    margin: 10px 0 5px 8px;
    padding-left: 28px;
    border-left: 2px solid #d9e5dd;
}

.timeline-item {
    position: relative;
    padding-bottom: 25px;
}

.timeline-item:last-child {
    padding-bottom: 0;
}

.timeline-dot {
    position: absolute;
    left: -36px;
    top: 3px;
    width: 16px;
    height: 16px;
    background: var(--green, #198754);
    border: 3px solid var(--white, #fff);
    border-radius: 50%;
    box-shadow: 0 0 0 2px var(--green, #198754);
}

.timeline-title {
    font-weight: 750;
    margin-bottom: 4px;
}

.timeline-date {
    color: var(--muted, #777);
    font-size: 13px;
    margin-bottom: 6px;
}

.timeline-description {
    font-size: 14px;
    overflow-wrap: anywhere;
}

.tracking-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.tracking-actions .btn {
    border-radius: 8px;
}

@media(max-width: 576px) {
    .tracking-card {
        padding: 18px;
    }
}
</style>

<?php if (($_GET['embedded'] ?? '') === '1'): ?>
<style>
/* Shown inside the dashboard popup: the popup supplies the title and the close button */
.site-nav, .tracking-heading, .tracking-actions { display: none !important; }
body { background: #F6F9F6 !important; }
main { padding: 0 !important; }
.tracking-container { max-width: none; margin: 0 auto; padding: 22px 24px 10px; }
</style>
<?php endif; ?>

<div class="tracking-container" data-live-region="tracking" data-live-scope="incident" data-live-incident="<?= (int) $incidentId ?>">

    <div class="tracking-heading">
        <a href="dashboard.php"
           class="btn btn-outline-secondary btn-sm mb-3">
            &larr; Back to Dashboard
        </a>

        <h2>Incident Tracking</h2>
        <p class="text-muted">
            Monitor the status and response progress of your incident report.
        </p>
    </div>

    <?php require __DIR__ . '/../includes/progress_tracker.php'; ?>

    <?php if (!empty($incident['resident_message']) && in_array($incident['status'], ['Rejected', 'Resolved'], true)): ?>
        <?php $isRejectedReport = $incident['status'] === 'Rejected'; ?>
        <div class="admin-message-card <?= $isRejectedReport ? 'is-rejected' : 'is-resolved' ?>" role="status">
            <div class="admin-message-title">
                <?= $isRejectedReport ? 'Why this report was rejected' : 'Resolution note' ?>
            </div>
            <div class="admin-message-body"><?= nl2br(e($incident['resident_message'])) ?></div>
        </div>
    <?php endif; ?>

    <!-- INCIDENT INFORMATION -->
    <div class="tracking-card">

        <div class="d-flex justify-content-between align-items-start
                    flex-wrap gap-3 mb-4">

            <div>
                <div class="detail-label">Report Reference Number</div>
                <div class="report-code">
                    <?= e($incident['report_code']) ?>
                </div>
            </div>

            <div>
                <span class="status-pill status-<?= trackingBadgeClass($incident['status']) ?>">
                    <?= e($incident['status']) ?>
                </span>
            </div>

        </div>

        <h5>Incident Information</h5>

        <div class="row">

            <div class="col-md-6">
                <div class="detail-label">Incident Type</div>
                <div class="detail-value">
                    <?= e($incident['incident_type']) ?>
                </div>
            </div>

            <div class="col-md-6">
                <div class="detail-label">Date and Time</div>
                <div class="detail-value">
                    <?= e(date('F d, Y', strtotime($incident['incident_date']))) ?>
                    at
                    <?= e(date('h:i A', strtotime($incident['incident_time']))) ?>
                </div>
            </div>

            <div class="col-12">
                <div class="detail-label">Incident Location</div>
                <div class="detail-value">
                    <?= e($incident['location']) ?>
                </div>
            </div>

            <div class="col-12">
                <div class="detail-label">Description</div>
                <div class="detail-value">
                    <?= nl2br(e($incident['description'])) ?>
                </div>
            </div>

            <div class="col-md-6">
                <div class="detail-label">Date Submitted</div>
                <div class="detail-value">
                    <?= e(trackingDate($incident['created_at'])) ?>
                </div>
            </div>

            <?php if (
                !empty($incident['latitude']) &&
                !empty($incident['longitude'])
            ): ?>
                <div class="col-md-6">
                    <div class="detail-label">Map Location</div>
                    <div class="detail-value">
                        <a
                            href="https://www.openstreetmap.org/?mlat=<?= urlencode($incident['latitude']) ?>&mlon=<?= urlencode($incident['longitude']) ?>#map=17/<?= urlencode($incident['latitude']) ?>/<?= urlencode($incident['longitude']) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            View Incident Location
                        </a>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <!-- RESPONSE TEAM INFORMATION -->
    <div class="tracking-card">

        <h5>Assigned Response Team</h5>

        <?php if (empty($assignments)): ?>

            <div class="alert alert-info mb-0">
                <strong>No response team assigned yet.</strong>
                <p class="mb-0 mt-1">
                    Your incident report is awaiting response team assignment.
                    Please check again for updates.
                </p>
            </div>

        <?php else: ?>

            <?php foreach ($assignments as $team): ?>

                <div class="team-card">

                    <div class="d-flex justify-content-between
                                align-items-start flex-wrap gap-2">

                        <h6>
                            <?= e($team['team_name']) ?>
                        </h6>

                        <span class="status-pill status-<?= trackingBadgeClass($team['assignment_status']) ?>">
                            <?= e($team['assignment_status']) ?>
                        </span>

                    </div>

                    <p class="text-muted small mb-3">
                        <?= e($team['team_category']) ?>
                    </p>

                    <div class="row">

                        <div class="col-md-6">
                            <div class="detail-label">Contact Person</div>
                            <div class="detail-value">
                                <?= e($team['contact_person']) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="detail-label">Contact Number</div>
                            <div class="detail-value">
                                <?= e($team['contact_number']) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="detail-label">Date Assigned</div>
                            <div class="detail-value">
                                <?= e(trackingDate($team['assigned_at'])) ?>
                            </div>
                        </div>

                        <?php if ($team['completed_at']): ?>
                            <div class="col-md-6">
                                <div class="detail-label">Completed At</div>
                                <div class="detail-value">
                                    <?= e(trackingDate($team['completed_at'])) ?>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

    <!-- RESPONSE TIMELINE -->
    <div class="tracking-card">

        <h5>Response Progress and History</h5>

        <?php if (empty($history)): ?>

            <div class="alert alert-light border mb-0">
                No response updates are available yet.
                Updates will appear here once the response team assignment
                process begins.
            </div>

        <?php else: ?>

            <div class="timeline">

                <?php foreach ($history as $event): ?>

                    <div class="timeline-item">

                        <div class="timeline-dot"></div>

                        <div class="timeline-title">
                            <?= e($event['new_status']) ?>
                        </div>

                        <div class="timeline-date">
                            <?= e(trackingDate($event['changed_at'])) ?>
                        </div>

                        <div class="timeline-description">

                            <strong>Response Team:</strong>
                            <?= e($event['team_name']) ?>
                            <br>

                            <strong>Updated by:</strong>
                            <?= e($event['updated_by'] ?: 'System user') ?>

                            <?php if (!empty($event['previous_status'])): ?>
                                <br>
                                <strong>Previous Status:</strong>
                                <?= e($event['previous_status']) ?>
                            <?php endif; ?>

                            <?php if (!empty($event['remarks'])): ?>
                                <br>
                                <strong>Remarks:</strong>
                                <?= e($event['remarks']) ?>
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

    <div class="tracking-actions mb-5">
        <a href="dashboard.php" class="btn btn-success">
            Back to My Reports
        </a>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
