
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/activity_log.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Access denied.");
}

$pageTitle = "Incident Details";
$isModal = (($_GET['modal'] ?? '') === '1');

// Read the incident ID from the query string. This also works reliably when
// the details page is opened inside the View Details modal iframe.
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$id = ($id !== false && $id !== null && $id > 0) ? (int)$id : null;

if (!$id) {
    http_response_code(400);
    exit("Invalid incident ID.");
}

$statuses = [
    'Pending',
    'Assigned',
    'Ongoing',
    'Resolved',
    'Rejected'
];

$assignmentStatuses = ['Assigned', 'Acknowledged', 'On the Way', 'Responding', 'Completed', 'Cancelled'];

// GET INCIDENT AND REPORTER INFORMATION
$stmt = $pdo->prepare("
    SELECT
        incidents.*,
        users.full_name,
        users.email,
        users.phone,
        verifier.full_name AS verified_by_name
    FROM incidents
    INNER JOIN users ON incidents.user_id = users.id
    LEFT JOIN users AS verifier ON incidents.verified_by = verifier.id
    WHERE incidents.id = ?
");

$stmt->execute([$id]);
$incident = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$incident) {
    http_response_code(404);
    exit("Incident report not found.");
}

$errors = [];

/**
 * Send an assignment alert to the configured Telegram response group.
 * Telegram delivery is deliberately handled after the database transaction
 * commits, so a Telegram/API outage cannot undo a valid team assignment.
 */
function sendIncidentTelegramAlert(array $incident, array $team, string $instructions): array
{
    $telegramConfig = telegram_config();
    $botToken = $telegramConfig['bot_token'];
    $chatId = $telegramConfig['chat_id'];

    if ($botToken === '' || $chatId === ''
        || $botToken === 'PASTE_YOUR_TELEGRAM_BOT_TOKEN_HERE'
        || $chatId === 'PASTE_YOUR_GROUP_ID_HERE') {
        error_log('Telegram notification skipped: bot_token or chat_id is not configured.');
        return ['ok' => false, 'reason' => 'not_configured'];
    }

    if (!function_exists('curl_init')) {
        error_log('Telegram notification failed: PHP cURL extension is not enabled.');
        return ['ok' => false, 'reason' => 'failed'];
    }

    $message = "NEW INCIDENT ASSIGNMENT\n"
        . "Reference: " . ($incident['report_code'] ?? 'N/A') . "\n"
        . "Incident: " . ($incident['incident_type'] ?? 'N/A') . "\n"
        . "Location: " . ($incident['location'] ?? 'N/A') . "\n"
        . "Assigned team: " . ($team['team_name'] ?? 'N/A') . "\n"
        . "Instructions: " . ($instructions !== '' ? $instructions : 'None provided') . "\n"
        . "Please acknowledge and update your response status.";

    $ch = curl_init('https://api.telegram.org/bot' . $botToken . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'chat_id' => $chatId,
            'text' => $message
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        error_log('Telegram notification transport error: ' . $curlError . ' (HTTP ' . $httpCode . ')');
        return ['ok' => false, 'reason' => 'failed'];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded) || empty($decoded['ok'])) {
        error_log('Telegram API rejected incident assignment notification: ' . substr((string)$response, 0, 1000));
        return ['ok' => false, 'reason' => 'failed'];
    }

    return ['ok' => true, 'reason' => 'sent'];
}

// HANDLE ADMIN REVIEW OR NORMAL INCIDENT STATUS UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = "Invalid session. Please refresh the page.";
    } else {
        $formAction = $_POST['form_action'] ?? 'update_status';

        try {
            if ($formAction === 'review_delayed_report') {
                $reviewDecision = $_POST['review_decision'] ?? '';
                $reviewNotes = trim($_POST['review_notes'] ?? '');

                if (!in_array($reviewDecision, ['approve', 'reject'], true)) {
                    $errors[] = "Please choose Approve or Reject.";
                } elseif ($reviewDecision === 'reject' && strlen($reviewNotes) < 5) {
                    $errors[] = "Please provide a reason when rejecting a delayed report.";
                } elseif (strlen($reviewNotes) > 3000) {
                    $errors[] = "Review remarks cannot exceed 3,000 characters.";
                }

                if (!$errors) {
                    $pdo->beginTransaction();

                    $lockStmt = $pdo->prepare("
                        SELECT id, user_id, report_code, incident_type, reporting_type, review_status
                        FROM incidents
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $lockStmt->execute([$id]);
                    $lockedIncident = $lockStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$lockedIncident) {
                        throw new RuntimeException("Incident report not found.");
                    }
                    if (($lockedIncident['reporting_type'] ?? 'recent') !== 'delayed') {
                        throw new RuntimeException("This report is not a delayed incident report.");
                    }
                    if (($lockedIncident['review_status'] ?? '') !== 'pending_review') {
                        throw new RuntimeException("This delayed report has already been reviewed.");
                    }

                    $newReviewStatus = ($reviewDecision === 'approve') ? 'approved' : 'rejected';
                    $newIncidentStatus = ($reviewDecision === 'reject') ? 'Rejected' : 'Pending';

                    $reviewUpdate = $pdo->prepare("
                        UPDATE incidents
                        SET review_status = ?,
                            reviewed_by = ?,
                            reviewed_at = NOW(),
                            review_notes = ?,
                            status = ?,
                            resident_message = ?
                        WHERE id = ?
                    ");
                    $reviewUpdate->execute([
                        $newReviewStatus,
                        (int)$_SESSION['user']['id'],
                        $reviewNotes !== '' ? $reviewNotes : null,
                        $newIncidentStatus,
                        // A rejected report shows the admin's reason to the resident.
                        ($reviewDecision === 'reject' && $reviewNotes !== '') ? mb_strimwidth($reviewNotes, 0, 500, '...', 'UTF-8') : null,
                        $id
                    ]);

                    $decisionText = ($reviewDecision === 'approve') ? 'approved' : 'rejected';
                    createNotification(
                        $pdo,
                        (int)$lockedIncident['user_id'],
                        $id,
                        ($reviewDecision === 'approve') ? 'Delayed Report Approved' : 'Delayed Report Rejected',
                        ($reviewDecision === 'approve') ? 'Delayed Incident Report Approved' : 'Delayed Incident Report Rejected',
                        "Your delayed incident report {$lockedIncident['report_code']} ({$lockedIncident['incident_type']}) was {$decisionText} by the administrator."
                        . ($reviewNotes !== '' ? " Admin remarks: {$reviewNotes}" : '')
                    );

                    logActivity(
                        $pdo,
                        (int)$_SESSION['user']['id'],
                        'Delayed Incident Report Reviewed',
                        "Delayed report {$lockedIncident['report_code']} was {$decisionText}.",
                        'Incident',
                        (int)$id
                    );

                    $pdo->commit();

                    header("Location: incident_details.php?id=" . $id . "&reviewed=1" . ($isModal ? "&modal=1" : ""));
                    exit;
                }
            } elseif ($formAction === 'verify_incident') {
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("
                    SELECT id, user_id, report_code, incident_type, status,
                           reporting_type, review_status, verified_at
                    FROM incidents
                    WHERE id = ?
                    FOR UPDATE
                ");
                $lockStmt->execute([$id]);
                $lockedIncident = $lockStmt->fetch(PDO::FETCH_ASSOC);

                if (!$lockedIncident) {
                    throw new RuntimeException("Incident report not found.");
                }
                if (($lockedIncident['status'] ?? '') !== 'Pending') {
                    throw new RuntimeException("Only pending incidents can be verified.");
                }
                if (($lockedIncident['reporting_type'] ?? 'recent') === 'delayed'
                    && ($lockedIncident['review_status'] ?? '') !== 'approved') {
                    throw new RuntimeException("Approve this delayed report before verifying it.");
                }

                $verifyStmt = $pdo->prepare("
                    UPDATE incidents
                    SET status = 'Verified',
                        verified_by = ?,
                        verified_at = NOW()
                    WHERE id = ?
                ");
                $verifyStmt->execute([(int)$_SESSION['user']['id'], $id]);

                createNotification(
                    $pdo,
                    (int)$lockedIncident['user_id'],
                    $id,
                    'Incident Verified',
                    'Incident Report Verified',
                    "Your incident report {$lockedIncident['report_code']} ({$lockedIncident['incident_type']}) has been reviewed and verified by the administrator."
                );
                logActivity(
                    $pdo,
                    (int)$_SESSION['user']['id'],
                    'Incident Verified',
                    "Incident {$lockedIncident['report_code']} ({$lockedIncident['incident_type']}) was verified by the administrator.",
                    'Incident',
                    (int)$id
                );

                $pdo->commit();
                header("Location: incident_details.php?id=" . $id . "&verified=1" . ($isModal ? "&modal=1" : ""));
                exit;

            } elseif ($formAction === 'assign_team') {
                $teamId = filter_var($_POST['team_id'] ?? '', FILTER_VALIDATE_INT);
                $instructions = trim($_POST['instructions'] ?? '');

                if (!$teamId) {
                    throw new RuntimeException("Please select an available response team.");
                }
                if (strlen($instructions) > 5000) {
                    throw new RuntimeException("Instructions cannot exceed 5,000 characters.");
                }

                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("
                    SELECT id, user_id, report_code, incident_type, status, reporting_type, review_status
                    FROM incidents WHERE id = ? FOR UPDATE
                ");
                $lockStmt->execute([$id]);
                $lockedIncident = $lockStmt->fetch(PDO::FETCH_ASSOC);

                if (!$lockedIncident) {
                    throw new RuntimeException("Incident report not found.");
                }
                if (!in_array($lockedIncident['status'], ['Verified', 'Assigned', 'Ongoing'], true)) {
                    throw new RuntimeException("Verify this incident before assigning a response team.");
                }
                if (($lockedIncident['reporting_type'] ?? 'recent') === 'delayed'
                    && ($lockedIncident['review_status'] ?? '') !== 'approved') {
                    throw new RuntimeException("Approve this delayed report before assigning a response team.");
                }

                $teamStmt = $pdo->prepare("
                    SELECT id, team_name FROM response_teams
                    WHERE id = ? AND availability = 'Available' FOR UPDATE
                ");
                $teamStmt->execute([$teamId]);
                $team = $teamStmt->fetch(PDO::FETCH_ASSOC);
                if (!$team) {
                    throw new RuntimeException("The selected team is no longer available.");
                }

                $duplicateStmt = $pdo->prepare("
                    SELECT id FROM incident_assignments
                    WHERE incident_id = ?
                      AND team_id = ?
                      AND assignment_status IN ('Assigned','Acknowledged','On the Way','Responding')
                    LIMIT 1
                ");
                $duplicateStmt->execute([$id, $teamId]);
                if ($duplicateStmt->fetch()) {
                    throw new RuntimeException("This team already has an active assignment for this incident.");
                }

                $insertStmt = $pdo->prepare("
                    INSERT INTO incident_assignments
                        (incident_id, team_id, assigned_by, assignment_status, instructions)
                    VALUES (?, ?, ?, 'Assigned', ?)
                ");
                $insertStmt->execute([
                    $id, $teamId, (int)$_SESSION['user']['id'],
                    $instructions !== '' ? $instructions : null
                ]);
                $assignmentId = (int)$pdo->lastInsertId();

                $historyStmt = $pdo->prepare("
                    INSERT INTO assignment_status_history
                        (assignment_id, changed_by, previous_status, new_status, remarks)
                    VALUES (?, ?, NULL, 'Assigned', ?)
                ");
                $historyStmt->execute([
                    $assignmentId, (int)$_SESSION['user']['id'],
                    'Response team initially assigned.'
                ]);

                $pdo->prepare("UPDATE incidents SET status = 'Assigned' WHERE id = ?")->execute([$id]);

                createNotification(
                    $pdo, (int)$lockedIncident['user_id'], $id,
                    'Team Assigned', 'Response Team Assigned',
                    "A response team ({$team['team_name']}) has been assigned to incident "
                    . $lockedIncident['report_code'] . " (" . $lockedIncident['incident_type'] . ")."
                );
                logActivity(
                    $pdo, (int)$_SESSION['user']['id'], 'Response Team Assigned',
                    "Team {$team['team_name']} was assigned to incident {$lockedIncident['report_code']}.",
                    'Incident', (int)$id
                );

                $pdo->commit();

                // Notify the response group only after the assignment is safely saved.
                $telegramResult = sendIncidentTelegramAlert(
                    [
                        'report_code' => $lockedIncident['report_code'],
                        'incident_type' => $lockedIncident['incident_type'],
                        'location' => $incident['location'] ?? 'See incident details'
                    ],
                    $team,
                    $instructions
                );

                $telegramFlag = $telegramResult['ok'] ? 'sent' : $telegramResult['reason'];
                header(
                    "Location: incident_details.php?id=" . $id
                    . "&assigned=1&telegram=" . urlencode($telegramFlag)
                    . ($isModal ? "&modal=1" : "")
                );
                exit;

            } elseif ($formAction === 'reject_incident' || $formAction === 'resolve_incident') {
                $isReject = ($formAction === 'reject_incident');
                $residentMessage = trim($_POST['resident_message'] ?? '');
                $messageLength = mb_strlen($residentMessage, 'UTF-8');

                if ($isReject && $messageLength < 5) {
                    throw new RuntimeException("Please write a short reason (at least 5 characters) so the resident knows why the report was rejected.");
                }
                if ($messageLength > 500) {
                    throw new RuntimeException("The message to the resident cannot exceed 500 characters.");
                }

                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("
                    SELECT id, user_id, report_code, incident_type, status, reporting_type, review_status
                    FROM incidents WHERE id = ? FOR UPDATE
                ");
                $lockStmt->execute([$id]);
                $lockedIncident = $lockStmt->fetch(PDO::FETCH_ASSOC);

                if (!$lockedIncident) {
                    throw new RuntimeException("Incident report not found.");
                }
                if (($lockedIncident['reporting_type'] ?? 'recent') === 'delayed'
                    && ($lockedIncident['review_status'] ?? '') !== 'approved') {
                    throw new RuntimeException("Review this delayed report first (approve or reject it) before using this action.");
                }

                $adminId = (int)$_SESSION['user']['id'];
                $reportCode = $lockedIncident['report_code'];
                $incidentType = $lockedIncident['incident_type'];

                if ($isReject) {
                    if ($lockedIncident['status'] !== 'Pending') {
                        throw new RuntimeException("Only pending reports can be rejected.");
                    }

                    $pdo->prepare("UPDATE incidents SET status = 'Rejected', resident_message = ? WHERE id = ?")
                        ->execute([$residentMessage, $id]);

                    createNotification(
                        $pdo, (int)$lockedIncident['user_id'], $id,
                        'Incident Rejected', 'Incident Report Rejected',
                        "Your incident report {$reportCode} ({$incidentType}) has been rejected. Reason: {$residentMessage}"
                    );
                    logActivity(
                        $pdo, $adminId, 'Incident Rejected',
                        "Incident {$reportCode} ({$incidentType}) was rejected. Reason: {$residentMessage}",
                        'Incident', (int)$id
                    );
                    $redirectFlag = 'rejected=1';
                } else {
                    if (!in_array($lockedIncident['status'], ['Verified', 'Assigned', 'Ongoing'], true)) {
                        throw new RuntimeException("Only verified or in-progress incidents can be marked as resolved.");
                    }

                    // Close any response-team assignments that are still open.
                    $openStmt = $pdo->prepare("
                        SELECT id, assignment_status FROM incident_assignments
                        WHERE incident_id = ?
                          AND assignment_status IN ('Assigned','Acknowledged','On the Way','Responding')
                        FOR UPDATE
                    ");
                    $openStmt->execute([$id]);
                    $closeAssignment = $pdo->prepare("
                        UPDATE incident_assignments
                        SET assignment_status = 'Completed', completed_at = NOW()
                        WHERE id = ?
                    ");
                    $closeHistory = $pdo->prepare("
                        INSERT INTO assignment_status_history
                            (assignment_id, changed_by, previous_status, new_status, remarks)
                        VALUES (?, ?, ?, 'Completed', ?)
                    ");
                    foreach ($openStmt->fetchAll(PDO::FETCH_ASSOC) as $openAssignment) {
                        $closeAssignment->execute([(int)$openAssignment['id']]);
                        $closeHistory->execute([
                            (int)$openAssignment['id'], $adminId, $openAssignment['assignment_status'],
                            'Closed automatically when the administrator resolved the incident.'
                        ]);
                    }

                    $pdo->prepare("UPDATE incidents SET status = 'Resolved', resident_message = ? WHERE id = ?")
                        ->execute([$residentMessage !== '' ? $residentMessage : null, $id]);

                    createNotification(
                        $pdo, (int)$lockedIncident['user_id'], $id,
                        'Incident Resolved', 'Incident Resolved',
                        "Your incident report {$reportCode} ({$incidentType}) has been resolved."
                        . ($residentMessage !== '' ? " Message from the administrator: {$residentMessage}" : '')
                    );
                    logActivity(
                        $pdo, $adminId, 'Incident Resolved',
                        "Incident {$reportCode} ({$incidentType}) was marked as resolved."
                        . ($residentMessage !== '' ? " Message: {$residentMessage}" : ''),
                        'Incident', (int)$id
                    );
                    $redirectFlag = 'resolved=1';
                }

                $pdo->commit();
                header("Location: incident_details.php?id=" . $id . "&" . $redirectFlag . ($isModal ? "&modal=1" : ""));
                exit;

            } elseif ($formAction === 'update_assignment') {
                $assignmentId = filter_var($_POST['assignment_id'] ?? '', FILTER_VALIDATE_INT);
                $newAssignmentStatus = $_POST['assignment_status'] ?? '';
                $assignmentRemarks = trim($_POST['assignment_remarks'] ?? '');

                if (!$assignmentId || !in_array($newAssignmentStatus, $assignmentStatuses, true)) {
                    throw new RuntimeException("Please choose a valid assignment and status.");
                }
                if (strlen($assignmentRemarks) > 3000) {
                    throw new RuntimeException("Remarks cannot exceed 3,000 characters.");
                }

                $pdo->beginTransaction();
                $assignmentStmt = $pdo->prepare("
                    SELECT a.id, a.assignment_status, a.incident_id, a.team_id,
                           i.user_id, i.report_code, i.incident_type
                    FROM incident_assignments a
                    INNER JOIN incidents i ON i.id = a.incident_id
                    WHERE a.id = ? AND a.incident_id = ?
                    FOR UPDATE
                ");
                $assignmentStmt->execute([$assignmentId, $id]);
                $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);
                if (!$assignment) {
                    throw new RuntimeException("Assignment not found for this incident.");
                }

                $previousAssignmentStatus = $assignment['assignment_status'];
                $completedAt = $newAssignmentStatus === 'Completed' ? date('Y-m-d H:i:s') : null;
                $updateAssignment = $pdo->prepare("
                    UPDATE incident_assignments
                    SET assignment_status = ?, completed_at = ?
                    WHERE id = ?
                ");
                $updateAssignment->execute([$newAssignmentStatus, $completedAt, $assignmentId]);

                $historyStmt = $pdo->prepare("
                    INSERT INTO assignment_status_history
                        (assignment_id, changed_by, previous_status, new_status, remarks)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $historyStmt->execute([
                    $assignmentId, (int)$_SESSION['user']['id'],
                    $previousAssignmentStatus, $newAssignmentStatus,
                    $assignmentRemarks !== '' ? $assignmentRemarks : 'Assignment status updated by administrator.'
                ]);

                if (in_array($newAssignmentStatus, ['Assigned', 'Acknowledged'], true)) {
                    $incidentStatus = 'Assigned';
                } elseif (in_array($newAssignmentStatus, ['On the Way', 'Responding'], true)) {
                    $incidentStatus = 'Ongoing';
                } else {
                    $activeStmt = $pdo->prepare("
                        SELECT COUNT(*) FROM incident_assignments
                        WHERE incident_id = ? AND assignment_status IN ('Assigned','Acknowledged','On the Way','Responding')
                    ");
                    $activeStmt->execute([$id]);
                    $activeCount = (int)$activeStmt->fetchColumn();
                    $incidentStatus = $activeCount === 0
                        ? ($newAssignmentStatus === 'Completed' ? 'Resolved' : 'Verified')
                        : null;
                }

                if ($incidentStatus !== null) {
                    if ($incidentStatus === 'Resolved' && $assignmentRemarks !== '') {
                        // Show the closing remark to the resident too.
                        $pdo->prepare("UPDATE incidents SET status = ?, resident_message = ? WHERE id = ?")
                            ->execute([$incidentStatus, mb_strimwidth($assignmentRemarks, 0, 500, '...', 'UTF-8'), $id]);
                    } else {
                        $pdo->prepare("UPDATE incidents SET status = ? WHERE id = ?")->execute([$incidentStatus, $id]);
                    }
                }

                if ($previousAssignmentStatus !== $newAssignmentStatus) {
                    $message = "The response team assignment for incident {$assignment['report_code']} is now {$newAssignmentStatus}.";
                    if ($newAssignmentStatus === 'Completed' && $incidentStatus === 'Resolved') {
                        $message = "The response team has completed its work. Incident {$assignment['report_code']} is now resolved."
                            . ($assignmentRemarks !== '' ? " Message: {$assignmentRemarks}" : '');
                    }
                    createNotification(
                        $pdo, (int)$assignment['user_id'], $id,
                        'Assignment Status Updated', 'Incident Response Update', $message
                    );
                    logActivity(
                        $pdo, (int)$_SESSION['user']['id'], 'Assignment Status Updated',
                        "Assignment {$assignmentId} for incident {$assignment['report_code']} changed from {$previousAssignmentStatus} to {$newAssignmentStatus}.",
                        'Incident', (int)$id
                    );
                }

                $pdo->commit();
                header("Location: incident_details.php?id=" . $id . "&assignment_updated=1" . ($isModal ? "&modal=1" : ""));
                exit;

            } elseif ($formAction === 'update_status') {
                $newStatus = $_POST['status'] ?? '';
                $remarks = trim($_POST['admin_remarks'] ?? '');

                if (!in_array($newStatus, $statuses, true)) {
                    $errors[] = "Please select a valid incident status.";
                }
                if (strlen($remarks) > 3000) {
                    $errors[] = "Remarks cannot exceed 3,000 characters.";
                }

                if (!$errors) {
                    $pdo->beginTransaction();

                    $currentStmt = $pdo->prepare("
                        SELECT status, user_id, report_code, incident_type, reporting_type, review_status
                        FROM incidents
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $currentStmt->execute([$id]);
                    $currentIncident = $currentStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$currentIncident) {
                        throw new RuntimeException("Incident report not found.");
                    }

                    if (
                        ($currentIncident['reporting_type'] ?? 'recent') === 'delayed'
                        && ($currentIncident['review_status'] ?? '') !== 'approved'
                    ) {
                        throw new RuntimeException("This delayed report must be approved before its incident status can be updated.");
                    }

                    $previousStatus = $currentIncident['status'];
                    $update = $pdo->prepare("
                        UPDATE incidents
                        SET status = ?, admin_remarks = ?, resident_message = ?
                        WHERE id = ?
                    ");
                    $update->execute([
                        $newStatus,
                        $remarks !== '' ? $remarks : null,
                        in_array($newStatus, ['Rejected', 'Resolved'], true) && $remarks !== ''
                            ? mb_strimwidth($remarks, 0, 500, '...', 'UTF-8') : null,
                        $id
                    ]);

                    if ($previousStatus !== $newStatus) {
                        $reportCode = $currentIncident['report_code'];
                        $incidentType = $currentIncident['incident_type'];

                        if ($newStatus === 'Verified') {
                            createNotification(
                                $pdo,
                                (int)$currentIncident['user_id'],
                                $id,
                                'Incident Verified',
                                'Incident Report Verified',
                                "Your incident report {$reportCode} ({$incidentType}) has been verified by the administrator."
                            );
                        } elseif ($newStatus === 'Rejected') {
                            createNotification(
                                $pdo,
                                (int)$currentIncident['user_id'],
                                $id,
                                'Incident Rejected',
                                'Incident Report Rejected',
                                "Your incident report {$reportCode} ({$incidentType}) has been rejected by the administrator."
                            );
                        } elseif ($newStatus !== $previousStatus) {
                            createNotification(
                                $pdo,
                                (int)$currentIncident['user_id'],
                                $id,
                                'Incident Status Updated',
                                'Incident Status Updated',
                                "The status of your incident report {$reportCode} ({$incidentType}) changed from {$previousStatus} to {$newStatus}."
                            );
                        }

                        logActivity(
                            $pdo,
                            (int)$_SESSION['user']['id'],
                            'Incident Status Updated',
                            "Incident {$reportCode} ({$incidentType}) status changed from {$previousStatus} to {$newStatus}.",
                            'Incident',
                            (int)$id
                        );
                    }

                    $pdo->commit();

                    header("Location: incident_details.php?id=" . $id . "&updated=1" . ($isModal ? "&modal=1" : ""));
                    exit;
                }
            } else {
                $errors[] = "Invalid form action.";
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Incident update/review failed: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : "Unable to update the incident. Please try again.";
        }
    }
}

// REFRESH INCIDENT DETAILS
$stmt = $pdo->prepare("
    SELECT
        incidents.*,
        users.full_name,
        users.email,
        users.phone,
        verifier.full_name AS verified_by_name
    FROM incidents
    INNER JOIN users ON incidents.user_id = users.id
    LEFT JOIN users AS verifier ON incidents.verified_by = verifier.id
    WHERE incidents.id = ?
");

$stmt->execute([$id]);
$incident = $stmt->fetch(PDO::FETCH_ASSOC);

$isDelayedReport = (($incident['reporting_type'] ?? 'recent') === 'delayed');
$reviewStatus = $incident['review_status'] ?? 'not_required';
$isAwaitingDelayedReview = $isDelayedReport && $reviewStatus === 'pending_review';

// Response-team assignments for this incident.
$assignmentQuery = $pdo->prepare("
    SELECT a.*, rt.team_name, rt.team_category, rt.contact_person, rt.contact_number
    FROM incident_assignments a
    INNER JOIN response_teams rt ON rt.id = a.team_id
    WHERE a.incident_id = ?
    ORDER BY a.assigned_at DESC, a.id DESC
");
$assignmentQuery->execute([$id]);
$incidentAssignments = $assignmentQuery->fetchAll(PDO::FETCH_ASSOC);

$availableTeams = $pdo->query("
    SELECT id, team_name, team_category
    FROM response_teams
    WHERE availability = 'Available'
    ORDER BY team_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$hasActiveAssignment = false;
foreach ($incidentAssignments as $existingAssignment) {
    if (in_array($existingAssignment['assignment_status'], ['Assigned', 'On the Way', 'Responding'], true)) {
        $hasActiveAssignment = true;
        break;
    }
}



// STATUS DESIGN
$statusClass = [
    'Pending' => 'status-pending',
    'Verified' => 'status-verified',
    'Assigned' => 'status-assigned',
    'Ongoing' => 'status-ongoing',
    'Resolved' => 'status-resolved',
    'Rejected' => 'status-rejected'
][$incident['status']] ?? 'status-pending';

// MEDIA
$mediaUrl = null;

if (!empty($incident['media_path'])) {
    $fileName = basename($incident['media_path']);

    $mediaUrl = '/incident_management/uploads/incidents/'
        . rawurlencode($fileName);
}

$mediaExtension = strtolower(
    pathinfo($incident['media_path'] ?? '', PATHINFO_EXTENSION)
);

$isVideo = in_array($mediaExtension, ['mp4', 'webm'], true);

if (!$isModal) {
    require_once __DIR__ . '/../includes/header.php';
}
?>
<?php if ($isModal): ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Incident Details | Lemery Incident Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/incident_management/assets/css/style.css">
</head>
<body class="admin-layout">
<?php endif; ?>

<style>
/* Compact, balanced incident-management layout */
.incident-details-page {
    padding: 22px 0 34px !important;
    background: #f6f8f6;
}
.incident-details-page .incident-details-container {
    width: min(100% - 36px, 1440px);
    max-width: 1440px;
    margin: 0 auto;
}
.incident-details-page .incident-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin: 0 0 16px !important;
    padding: 0 0 14px !important;
}
.incident-details-page .incident-page-heading h1 {
    font-size: clamp(25px, 2.4vw, 32px) !important;
    line-height: 1.2;
    margin: 5px 0 5px !important;
}
.incident-details-page .incident-page-heading p { margin: 0 !important; font-size: 14px; }
.incident-details-page .incident-page-actions { display:flex; flex-wrap:wrap; gap:9px; }
.incident-details-page .incident-page-actions .btn { min-height:40px; padding:9px 14px; font-size:13px; }
.incident-details-page .incident-detail-section { margin: 0 0 14px !important; }
.incident-details-page .details-card {
    min-width: 0;
    padding: 20px 22px !important;
    margin: 0 !important;
    border: 1px solid #e4ebe6;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(25, 60, 40, .045);
}
.incident-details-page .details-card h2 {
    margin: 0 0 14px !important;
    color: #174b35;
    font-size: 19px !important;
    line-height: 1.3;
    font-weight: 700;
}
.incident-details-page .details-card-heading { margin-bottom: 14px !important; }
.incident-details-page .details-card-heading h2 { font-size: 23px !important; margin: 3px 0 0 !important; }
.incident-details-page .incident-information-grid {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 26px;
    row-gap: 15px;
}
.incident-details-page .incident-information-item { min-width:0; margin:0 !important; }
.incident-details-page .incident-information-item label,
.incident-details-page .reporter-info label {
    display:block;
    margin:0 0 4px !important;
    color:#68786e;
    font-size:12px;
    font-weight:600;
}
.incident-details-page .incident-information-item strong,
.incident-details-page .reporter-info strong {
    display:block;
    color:#26352c;
    font-size:14px;
    line-height:1.5;
    overflow-wrap:anywhere;
}
.incident-details-page .incident-information-item p { margin:0; font-size:14px; line-height:1.55; }
.incident-details-page .incident-information-full { grid-column:1 / -1; }
.incident-details-page .incident-media { display:block; max-width:100%; max-height:280px; object-fit:contain; border-radius:8px; }
.incident-details-page .incident-bottom-grid {
    display:grid !important;
    grid-template-columns:minmax(0, 1fr);
    align-items:start;
    gap:12px;
    margin:0 !important;
}
.incident-details-page .incident-bottom-grid > * { min-width:0; }
.incident-details-page .reporter-info {
    display:grid;
    grid-template-columns:repeat(3, minmax(0, 1fr));
    gap:12px 20px;
}
.incident-details-page .reporter-info > div {
    min-width:0;
    padding:10px 12px;
    border:1px solid #edf1ee;
    border-radius:9px;
    background:#f9fbf9;
}
.incident-details-page .reporter-info strong { overflow-wrap:anywhere; }
.incident-details-page .response-management-card { margin:0 !important; }
.incident-details-page .response-management-card .management-form {
    display:grid;
    grid-template-columns:minmax(0, 1fr) minmax(0, 1.35fr);
    gap:10px 14px;
    align-items:end;
}
.incident-details-page .response-management-card .management-form > input[type='hidden'] { display:none; }
.incident-details-page .response-management-card .management-form > label { margin:0 0 5px; }
.incident-details-page .response-management-card .management-form > select,
.incident-details-page .response-management-card .management-form > textarea { min-width:0; }
.incident-details-page .response-management-card .management-form > button,
.incident-details-page .response-management-card .management-form > .btn { grid-column:1 / -1; }
.incident-details-page .response-management-card .management-form.mb-3 { display:block; }
.incident-details-page .management-description { margin:0 0 14px !important; color:#637268; font-size:13px; line-height:1.5; }
.incident-details-page .management-subheading { font-size:15px; font-weight:700; color:#174b35; margin:18px 0 10px; }
.incident-details-page .response-assignment-table { width:100%; min-width:0 !important; table-layout:fixed; margin-bottom:0; }
.incident-details-page .response-assignment-table th { background:#f4f8f5; color:#52665a; font-size:10px; text-transform:uppercase; white-space:normal; padding:9px 8px; }
.incident-details-page .response-assignment-table td { vertical-align:top; font-size:12px; padding:10px 8px; overflow-wrap:anywhere; }
.incident-details-page .response-assignment-table th:nth-child(1) { width:18%; }
.incident-details-page .response-assignment-table th:nth-child(2) { width:17%; }
.incident-details-page .response-assignment-table th:nth-child(3) { width:15%; }
.incident-details-page .response-assignment-table th:nth-child(4) { width:16%; }
.incident-details-page .response-assignment-table th:nth-child(5) { width:34%; }
.incident-details-page .assignment-progress-form { min-width:0; width:100%; }
.incident-details-page .assignment-progress-form .form-control { min-width:0; width:100%; font-size:12px; }
.incident-details-page .assignment-progress-form button { white-space:nowrap; }
.incident-details-page .assignment-status-pill { display:inline-block; padding:5px 9px; border-radius:20px; background:#edf5ef; color:#24623f; font-size:11px; font-weight:700; white-space:nowrap; }
.incident-details-page .management-form select.form-control { min-height:40px; }
.incident-details-page .management-form textarea { min-height:76px; }
.incident-details-page .alert { padding:11px 14px; margin-bottom:12px; font-size:13px; }
.incident-details-page .delayed-review-card { margin-bottom:0 !important; }
.incident-details-page .reporter-information-card { padding-top:14px !important; padding-bottom:14px !important; }
@media (max-width: 1000px) {
    .incident-details-page .incident-bottom-grid { grid-template-columns:minmax(220px,.7fr) minmax(0,1.3fr); }
    .incident-details-page .response-assignment-table { table-layout:auto; min-width:680px !important; }
}
@media (max-width: 760px) {
    .incident-details-page { padding:16px 0 26px !important; }
    .incident-details-page .incident-details-container { width:calc(100% - 24px); }
    .incident-details-page .incident-page-heading { align-items:flex-start; flex-direction:column; }
    .incident-details-page .incident-page-actions { width:100%; }
    .incident-details-page .incident-page-actions .btn { flex:1 1 auto; }
    .incident-details-page .incident-information-grid { grid-template-columns:1fr; row-gap:12px; }
    .incident-details-page .incident-information-full { grid-column:auto; }
    .incident-details-page .incident-bottom-grid { grid-template-columns:1fr !important; gap:10px; }
    .incident-details-page .reporter-info { grid-template-columns:1fr; gap:8px; }
    .incident-details-page .response-management-card .management-form { grid-template-columns:1fr; }
    .incident-details-page .response-management-card .management-form > button,
    .incident-details-page .response-management-card .management-form > .btn { grid-column:auto; }
    .incident-details-page .details-card { padding:16px !important; }
    .incident-details-page .response-assignment-table { min-width:680px !important; }
}
</style>
<?php if ($isModal): ?>
<style>
    html, body { margin:0 !important; padding:0 !important; background:#f5f8f5 !important; overflow-x:hidden; }
    body.admin-layout { color:#26352c !important; font-family:'DM Sans',Arial,sans-serif !important; font-size:14px; line-height:1.45; }
    .incident-details-page { padding:12px 14px 18px !important; min-height:100vh; background:#f5f8f5 !important; font-family:'DM Sans',Arial,sans-serif !important; }
    .incident-details-page, .incident-details-page * { box-sizing:border-box; font-family:'DM Sans',Arial,sans-serif; }
    .incident-details-page .incident-details-container { width:100% !important; max-width:none !important; }
    .incident-details-page .incident-page-heading { display:none !important; }
    .incident-details-page .incident-detail-section { margin-bottom:8px !important; }
    .incident-details-page .details-card { padding:13px 15px !important; margin:0 0 8px !important; border:1px solid #e3ebe5; border-radius:11px; box-shadow:0 2px 8px rgba(22,65,42,.04); }
    .incident-details-page .details-card h2 { margin:0 0 8px !important; font-family:'Manrope','DM Sans',Arial,sans-serif !important; font-size:17px !important; line-height:1.3; }
    .incident-details-page .details-card-heading { margin-bottom:10px !important; }
    .incident-details-page .details-card-heading h2 { font-size:21px !important; }
    .incident-details-page .incident-information-grid { column-gap:16px; row-gap:8px; }
    .incident-details-page .incident-information-item label, .incident-details-page .reporter-info label { font-size:11px; margin-bottom:2px !important; }
    .incident-details-page .incident-information-item strong, .incident-details-page .reporter-info strong,
    .incident-details-page .incident-information-item p { font-size:13px; line-height:1.4; }
    .incident-details-page .incident-media { max-height:220px; }
    .incident-details-page .incident-bottom-grid { grid-template-columns:minmax(0, 1fr) !important; gap:8px; }
    .incident-details-page .reporter-info { grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px; }
    .incident-details-page .reporter-info > div { padding:9px 10px; }
    .incident-details-page .response-management-card .management-form { grid-template-columns:minmax(0, 1fr) minmax(0, 1.2fr); gap:8px 10px; }
    .incident-details-page .management-subheading { margin:13px 0 8px; font-size:14px; }
    .incident-details-page .management-description { margin-bottom:10px !important; font-size:12px; }
    .incident-details-page .alert { padding:9px 11px; margin-bottom:9px; font-size:12px; }
    .incident-details-page .form-control, .incident-details-page .form-select { min-height:36px; font-size:13px; }
    .incident-details-page .btn { font-family:'DM Sans',Arial,sans-serif !important; font-size:12px; font-weight:700; }
    .incident-details-page .table-responsive { margin-top:6px; }
    .incident-details-page .response-assignment-table th { font-size:10px; padding:7px 6px; }
    .incident-details-page .response-assignment-table td { font-size:11px; padding:8px 6px; }
    .incident-details-page .assignment-progress-form .form-control { font-size:11px; }
    .incident-details-page .details-card p { margin-bottom:7px; }
    .incident-details-page .details-card .form-group { margin-bottom:9px !important; }
    .incident-details-page .details-card label { color:#52665A; font-size:11px; font-weight:700; }
    .incident-details-page .details-card .btn { min-height:36px; padding:8px 12px; border-radius:8px; }
    .incident-details-page .management-subheading { margin:10px 0 7px; }
    .incident-details-page .reporter-info > div { min-height:56px; }
</style>
<?php endif; ?>
<section class="section-pad admin-dashboard incident-details-page">

    <div class="container-fluid incident-details-container">

        <!-- PAGE HEADING -->
        <div class="admin-heading incident-page-heading">

            <div>
                <span class="eyebrow">INCIDENT MANAGEMENT</span>
                <h1>Incident Details</h1>
                <p>Review the report and update its monitoring status.</p>
            </div>

            <div class="incident-page-actions">

                <a
                    href="print_incident.php?id=<?= (int)$incident['id'] ?>"
                    target="_blank"
                    class="btn btn-green"
                >
                    Print Incident Report
                </a>

                <a href="incidents.php" class="btn btn-green-outline">
                    ← Back to Reports
                </a>

            </div>

        </div>

        <!-- SUCCESS MESSAGE -->
        <?php if (isset($_GET['reviewed'])): ?>
            <div class="alert alert-success">
                Delayed incident report review decision saved successfully.
                The resident has been notified.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['rejected'])): ?>
            <div class="alert alert-success">Report rejected. The resident has been notified and can see your reason.</div>
        <?php endif; ?>

        <?php if (isset($_GET['resolved'])): ?>
            <div class="alert alert-success">Incident marked as resolved. The resident has been notified.</div>
        <?php endif; ?>

        <?php if (isset($_GET['verified'])): ?>
            <div class="alert alert-success">Incident verified successfully. The verification date and time have been recorded, and the resident has been notified.</div>
        <?php endif; ?>

        <?php if (isset($_GET['assigned'])): ?>
            <div class="alert alert-success">
                Response team assigned successfully. The resident has been notified.
                <?php if (($_GET['telegram'] ?? '') === 'sent'): ?>
                    Telegram alert sent to the response group.
                <?php elseif (($_GET['telegram'] ?? '') === 'not_configured'): ?>
                    <strong>Telegram alert not sent:</strong> complete the Telegram configuration file first.
                <?php else: ?>
                    <strong>Telegram alert could not be sent.</strong> Check the bot configuration, internet connection, and PHP cURL setting; contact the team manually if this is urgent.
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['assignment_updated'])): ?>
            <div class="alert alert-success">Response team progress updated successfully. The incident status was synchronized.</div>
        <?php endif; ?>

        <?php if (isset($_GET['updated'])): ?>

            <div class="alert alert-success">
                Incident information updated successfully.
                The resident will receive a notification if the report
                status was verified or rejected.
            </div>

        <?php endif; ?>

        <!-- ERROR MESSAGES -->
        <?php if ($errors): ?>

            <div class="alert alert-danger">

                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>

            </div>

        <?php endif; ?>


        <!-- INCIDENT INFORMATION -->
        <div class="incident-detail-section">

            <div class="details-card">

                <div class="details-card-heading">

                    <div>
                        <span class="eyebrow">REPORT REFERENCE</span>
                        <h2><?= e($incident['report_code']) ?></h2>
                    </div>

                    <span class="<?= e($statusClass) ?>">
                        <?= e($incident['status']) ?>
                    </span>

                </div>

                <div class="incident-information-grid">

                    <div class="incident-information-item">
                        <label>Incident Category</label>
                        <strong><?= e($incident['incident_type']) ?></strong>
                    </div>

                    <div class="incident-information-item">
                        <label>Incident Date</label>
                        <strong>
                            <?= e(date(
                                'F d, Y',
                                strtotime($incident['incident_date'])
                            )) ?>
                        </strong>
                    </div>

                    <div class="incident-information-item">
                        <label>Incident Time</label>
                        <strong>
                            <?= e(date(
                                'h:i A',
                                strtotime($incident['incident_time'])
                            )) ?>
                        </strong>
                    </div>

                    <div class="incident-information-item">
                        <label>Date Submitted</label>
                        <strong>
                            <?= e(date(
                                'F d, Y h:i A',
                                strtotime($incident['created_at'])
                            )) ?>
                        </strong>
                    </div>

                    <?php if (!empty($incident['verified_at'])): ?>
                        <div class="incident-information-item">
                            <label>Verified By</label>
                            <strong><?= e($incident['verified_by_name'] ?: 'Administrator') ?></strong>
                        </div>
                        <div class="incident-information-item">
                            <label>Date and Time Verified</label>
                            <strong><?= e(date('F d, Y h:i A', strtotime($incident['verified_at']))) ?></strong>
                        </div>
                    <?php endif; ?>

                    <div class="incident-information-item incident-information-full">
                        <label>Incident Location</label>
                        <strong><?= e($incident['location']) ?></strong>
                    </div>

                    <div class="incident-information-item incident-information-full">
                        <label>Description</label>
                        <p><?= nl2br(e($incident['description'])) ?></p>
                    </div>

                    <?php if ($isDelayedReport): ?>
                        <div class="incident-information-item incident-information-full delayed-report-panel">
                            <label>Reporting Type</label>
                            <strong>Delayed Incident Report</strong>
                            <p class="mt-2 mb-1"><strong>Resident's reason for late reporting:</strong></p>
                            <p><?= nl2br(e($incident['late_report_reason'] ?? 'No explanation provided.')) ?></p>
                            <p class="mb-0"><strong>Review status:</strong>
                                <?= e(ucwords(str_replace('_', ' ', $reviewStatus))) ?>
                            </p>
                            <?php if (!empty($incident['review_notes'])): ?>
                                <p class="mt-2 mb-0"><strong>Administrator's review remarks:</strong><br>
                                    <?= nl2br(e($incident['review_notes'])) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (
                        $incident['latitude'] !== null &&
                        $incident['longitude'] !== null
                    ): ?>

                        <div class="incident-information-item incident-information-full">

                            <label>GPS Coordinates</label>

                            <strong>
                                <?= e((string)$incident['latitude']) ?>,
                                <?= e((string)$incident['longitude']) ?>
                            </strong>

                            <a
                                href="https://www.openstreetmap.org/?mlat=<?= urlencode((string)$incident['latitude']) ?>&mlon=<?= urlencode((string)$incident['longitude']) ?>#map=17/<?= urlencode((string)$incident['latitude']) ?>/<?= urlencode((string)$incident['longitude']) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="action-link"
                            >
                                View Location on Map →
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>


        <!-- SUPPORTING EVIDENCE -->
        <div class="incident-detail-section">

            <div class="details-card">

                <h2>Supporting Evidence</h2>

                <?php if ($mediaUrl): ?>

                    <?php if ($isVideo): ?>

                        <video class="incident-media" controls>
                            <source src="<?= e($mediaUrl) ?>">
                            Your browser does not support video playback.
                        </video>

                    <?php else: ?>

                        <a
                            href="<?= e($mediaUrl) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >

                            <img
                                src="<?= e($mediaUrl) ?>"
                                alt="Uploaded incident evidence"
                                class="incident-media"
                            >

                        </a>

                    <?php endif; ?>

                <?php else: ?>

                    <p class="text-muted">
                        No supporting media was uploaded.
                    </p>

                <?php endif; ?>

            </div>

        </div>


        <!-- REPORTER AND MANAGEMENT INFORMATION -->
        <div class="incident-bottom-grid">

            <!-- REPORTER INFORMATION -->
            <div class="details-card reporter-information-card">

                <h2>Reporter Information</h2>

                <div class="reporter-info">

                    <div>
                        <label>Full Name</label>
                        <strong><?= e($incident['full_name']) ?></strong>
                    </div>

                    <div>
                        <label>Email Address</label>
                        <strong><?= e($incident['email']) ?></strong>
                    </div>

                    <div>
                        <label>Mobile Number</label>
                        <strong>
                            <?= e($incident['phone'] ?: 'Not provided') ?>
                        </strong>
                    </div>

                </div>

            </div>


            <?php if ($isDelayedReport && $isAwaitingDelayedReview): ?>
            <!-- DELAYED REPORT APPROVAL -->
            <div class="details-card delayed-review-card">
                <h2>Delayed Report Approval</h2>
                <p class="management-description">
                    Review the resident's explanation before allowing this report to proceed.
                </p>
                <form method="POST" class="management-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="review_delayed_report">

                    <label for="review_notes">Review Remarks</label>
                    <textarea
                        name="review_notes"
                        id="review_notes"
                        class="form-control remarks-field"
                        maxlength="3000"
                        placeholder="Explain your decision. A reason is required when rejecting."
                    ></textarea>

                    <div class="d-grid gap-2 mt-3">
                        <button type="submit" name="review_decision" value="approve"
                                class="btn btn-green"
                                onclick="return confirm('Approve this delayed report and allow it to proceed?');">
                            Approve Delayed Report
                        </button>
                        <button type="submit" name="review_decision" value="reject"
                                class="btn btn-outline-danger"
                                onclick="return confirm('Reject this delayed report?');">
                            Reject Delayed Report
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- RESPONSE TEAM AND INCIDENT MANAGEMENT -->
            <div class="details-card response-management-card">
                <h2>Response Team Management</h2>
                <p class="management-description">
                    Assign a response team and update its progress here. The incident status updates automatically.
                </p>

                <?php if ($isAwaitingDelayedReview): ?>
                    <div class="alert alert-warning mb-0">Approve this delayed report before it can be verified or assigned to a response team.</div>
                <?php elseif ($isDelayedReport && $reviewStatus === 'rejected'): ?>
                    <div class="alert alert-danger mb-0">This delayed report was rejected and cannot proceed.</div>
                <?php elseif ($incident['status'] === 'Pending'): ?>
                    <div class="alert alert-info">
                        Review the incident information above. When you have confirmed the report, click Verify Incident to record the administrator and the exact date and time of verification.
                    </div>
                    <form method="POST" class="management-form mb-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="form_action" value="verify_incident">
                        <button type="submit" class="btn btn-green w-100"
                                onclick="return confirm('Confirm that you have reviewed and verified this incident?');">
                            Verify Incident
                        </button>
                    </form>
                    <div class="alert alert-light border">Response team assignment will become available after verification.</div>

                    <form method="POST" class="management-form message-form reject-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="form_action" value="reject_incident">
                        <label for="reject_message">Not a valid report? Reject it</label>
                        <textarea name="resident_message" id="reject_message" class="form-control remarks-field"
                                  maxlength="500" required minlength="5"
                                  placeholder="Reason the resident will see, e.g. Duplicate of LEM-123"></textarea>
                        <small class="text-muted">The resident sees this message on their report and in their notifications. Max 500 characters.</small>
                        <button type="submit" class="btn btn-outline-danger w-100 mt-2"
                                onclick="return confirm('Reject this report? The resident will be notified with your reason.');">
                            Reject Report
                        </button>
                    </form>
                <?php elseif (!in_array($incident['status'], ['Verified', 'Assigned', 'Ongoing'], true)): ?>
                    <div class="alert alert-secondary mb-0">This incident is not currently eligible for response team assignment.</div>
                <?php elseif (!$hasActiveAssignment): ?>
                    <?php if ($availableTeams): ?>
                        <form method="POST" class="management-form mb-4">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="form_action" value="assign_team">
                            <label for="team_id">Assign Available Response Team</label>
                            <select name="team_id" id="team_id" class="form-control" required>
                                <option value="">Choose a response team</option>
                                <?php foreach ($availableTeams as $team): ?>
                                    <option value="<?= (int)$team['id'] ?>">
                                        <?= e($team['team_name']) ?> — <?= e($team['team_category']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <label for="instructions" class="mt-3">Instructions for Response Team (Optional)</label>
                            <textarea name="instructions" id="instructions" class="form-control remarks-field"
                                      maxlength="5000" placeholder="Add location details or response instructions..."></textarea>
                            <button type="submit" class="btn btn-green w-100 mt-3"
                                    onclick="return confirm('Assign this response team to the incident?');">
                                Assign Response Team
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-warning">No response teams are currently available. Update team availability under Response Teams.</div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-success">This incident currently has an active response team assignment.</div>
                <?php endif; ?>

                <?php if (!$isAwaitingDelayedReview && in_array($incident['status'], ['Verified', 'Assigned', 'Ongoing'], true)): ?>
                    <form method="POST" class="management-form message-form resolve-form mt-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="form_action" value="resolve_incident">
                        <label for="resolve_message">Close this incident (optional message for the resident)</label>
                        <textarea name="resident_message" id="resolve_message" class="form-control remarks-field"
                                  maxlength="500"
                                  placeholder="e.g. Fire put out, no injuries"></textarea>
                        <small class="text-muted">Marks the incident as Resolved and closes any open team assignment. Max 500 characters.</small>
                        <button type="submit" class="btn btn-green w-100 mt-2"
                                onclick="return confirm('Mark this incident as resolved? The resident will be notified.');">
                            Mark as Resolved
                        </button>
                    </form>
                <?php endif; ?>

                <?php if (!empty($incident['resident_message']) && in_array($incident['status'], ['Rejected', 'Resolved'], true)): ?>
                    <div class="alert alert-light border mt-3 mb-0">
                        <strong>Message shown to the resident:</strong><br>
                        <?= nl2br(e($incident['resident_message'])) ?>
                    </div>
                <?php endif; ?>

                <h3 class="management-subheading">Assigned Response Teams</h3>
                <?php if ($incidentAssignments): ?>
                    <div class="table-responsive">
                        <table class="table align-middle response-assignment-table">
                            <thead>
                                <tr><th>Team</th><th>Contact</th><th>Assignment Status</th><th>Instructions</th><th>Update Progress</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($incidentAssignments as $assignment): ?>
                                <tr>
                                    <td><strong><?= e($assignment['team_name']) ?></strong><br>
                                        <small class="text-muted"><?= e($assignment['team_category']) ?></small></td>
                                    <td><?= e($assignment['contact_person'] ?: '—') ?><br>
                                        <small><?= e($assignment['contact_number'] ?: '') ?></small></td>
                                    <td><span class="assignment-status-pill"><?= e($assignment['assignment_status']) ?></span></td>
                                    <td><?= e($assignment['instructions'] ?: '—') ?></td>
                                    <td>
                                        <?php if (!in_array($assignment['assignment_status'], ['Completed', 'Cancelled'], true)): ?>
                                            <form method="POST" class="assignment-progress-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="form_action" value="update_assignment">
                                                <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
                                                <select name="assignment_status" class="form-control form-control-sm" required>
                                                    <?php foreach ($assignmentStatuses as $assignmentStatus): ?>
                                                        <option value="<?= e($assignmentStatus) ?>" <?= $assignment['assignment_status'] === $assignmentStatus ? 'selected' : '' ?>>
                                                            <?= e($assignmentStatus) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="text" name="assignment_remarks" class="form-control form-control-sm mt-2"
                                                       maxlength="3000" placeholder="Optional remarks">
                                                <button type="submit" class="btn btn-green btn-sm mt-2">Save Progress</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted">Assignment <?= e(strtolower($assignment['assignment_status'])) ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">No response team has been assigned yet.</p>
                <?php endif; ?>
            </div>

        </div>

    </div>

</section>

<?php if (!$isModal): ?>
    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
<?php else: ?>
</body>
</html>
<?php endif; ?>
