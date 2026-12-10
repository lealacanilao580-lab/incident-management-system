<?php
// Legacy route: team assignment is now handled from the Manage Incident page.
require_once __DIR__ . '/../includes/functions.php';
require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

$incidentId = filter_input(INPUT_GET, 'incident_id', FILTER_VALIDATE_INT);
if ($incidentId) {
    header('Location: incident_details.php?id=' . $incidentId);
} else {
    header('Location: incidents.php');
}
exit;
