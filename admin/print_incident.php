
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    http_response_code(400);
    exit('Invalid incident ID.');
}

// GET INCIDENT AND REPORTER INFORMATION
$stmt = $pdo->prepare("
    SELECT
        incidents.*,
        users.full_name,
        users.email,
        users.phone
    FROM incidents
    INNER JOIN users ON incidents.user_id = users.id
    WHERE incidents.id = ?
");

$stmt->execute([$id]);
$incident = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$incident) {
    http_response_code(404);
    exit('Incident report not found.');
}

// GET RESPONSE TEAM ASSIGNMENTS
$assignmentStmt = $pdo->prepare("
    SELECT
        response_teams.team_name,
        response_teams.team_category,
        response_teams.contact_person,
        response_teams.contact_number,
        incident_assignments.assignment_status,
        incident_assignments.instructions,
        incident_assignments.assigned_at,
        incident_assignments.completed_at
    FROM incident_assignments
    INNER JOIN response_teams
        ON incident_assignments.team_id = response_teams.id
    WHERE incident_assignments.incident_id = ?
    ORDER BY incident_assignments.assigned_at ASC
");

$assignmentStmt->execute([$id]);
$assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

// FORMAT DATE AND TIME
$incidentDate = date(
    'F d, Y',
    strtotime($incident['incident_date'])
);

$incidentTime = date(
    'h:i A',
    strtotime($incident['incident_time'])
);

$submittedDate = date(
    'F d, Y h:i A',
    strtotime($incident['created_at'])
);

$generatedDate = date('F d, Y h:i A');

// MEDIA PATH
$mediaUrl = null;
$mediaExtension = '';

if (!empty($incident['media_path'])) {
    $fileName = basename($incident['media_path']);
    $mediaUrl = '../uploads/incidents/' . rawurlencode($fileName);

    $mediaExtension = strtolower(
        pathinfo($fileName, PATHINFO_EXTENSION)
    );
}

$isImage = in_array(
    $mediaExtension,
    ['jpg', 'jpeg', 'png', 'gif', 'webp'],
    true
);

$isVideo = in_array(
    $mediaExtension,
    ['mp4', 'webm'],
    true
);

function printValue($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Incident Report - <?= printValue($incident['report_code']) ?></title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f2f4f3;
            color: #26332d;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 13px;
            line-height: 1.6;
        }

        .report {
            max-width: 850px;
            margin: 0 auto;
            padding: 42px 48px;
            background: #fff;
            border: 1px solid #dce4df;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.07);
        }

        .report-header {
            display: flex;
            align-items: center;
            gap: 18px;
            padding-bottom: 22px;
            border-bottom: 3px solid #176b45;
        }

        .report-logo {
            width: 82px;
            height: 82px;
            object-fit: contain;
        }

        .office-name {
            margin: 0;
            color: #176b45;
            font-size: 19px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .office-subtitle {
            margin: 3px 0 0;
            color: #66736c;
            font-size: 12px;
        }

        .document-title {
            margin: 28px 0 5px;
            text-align: center;
            color: #176b45;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .document-subtitle {
            margin: 0 0 25px;
            text-align: center;
            color: #68756e;
        }

        .reference-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
            padding: 13px 15px;
            background: #f0f6f2;
            border: 1px solid #d7e6dc;
            border-radius: 6px;
        }

        .reference-row strong {
            color: #176b45;
            font-size: 14px;
        }

        .section {
            margin-top: 23px;
        }

        .section-title {
            margin: 0 0 12px;
            padding: 8px 11px;
            background: #176b45;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 13px 20px;
        }

        .info-item {
            padding-bottom: 9px;
            border-bottom: 1px solid #e6ebe8;
            overflow-wrap: anywhere;
        }

        .info-item.full {
            grid-column: 1 / -1;
        }

        .label {
            display: block;
            margin-bottom: 3px;
            color: #748078;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .value {
            color: #26332c;
            font-size: 13px;
            font-weight: 600;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 4px 11px;
            border: 1px solid #cbd9d0;
            border-radius: 20px;
            color: #176b45;
            font-size: 11px;
            font-weight: 700;
        }

        .description {
            min-height: 65px;
            padding: 12px;
            border: 1px solid #e0e7e2;
            border-radius: 5px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .remarks {
            min-height: 55px;
            padding: 12px;
            background: #fafbf9;
            border: 1px solid #e0e7e2;
            border-radius: 5px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .team-card {
            margin-bottom: 12px;
            padding: 13px;
            border: 1px solid #dfe7e2;
            border-radius: 5px;
            page-break-inside: avoid;
        }

        .team-card h3 {
            margin: 0 0 8px;
            color: #176b45;
            font-size: 14px;
        }

        .team-card p {
            margin: 3px 0;
        }

        .evidence-image {
            display: block;
            max-width: 100%;
            max-height: 380px;
            margin-top: 10px;
            border: 1px solid #dfe5e1;
            object-fit: contain;
        }

        .evidence-note {
            color: #65736b;
            font-size: 11px;
        }

        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 45px;
            margin-top: 55px;
        }

        .signature-line {
            padding-top: 7px;
            border-top: 1px solid #536158;
            text-align: center;
            color: #59675e;
            font-size: 11px;
        }

        .report-footer {
            margin-top: 35px;
            padding-top: 12px;
            border-top: 1px solid #dce4df;
            color: #77837b;
            font-size: 10px;
            text-align: center;
        }

        .actions {
            max-width: 850px;
            margin: 0 auto 15px;
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .button {
            display: inline-block;
            padding: 10px 17px;
            border: 0;
            border-radius: 5px;
            background: #176b45;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .button.secondary {
            background: #64736a;
        }

        @media (max-width: 600px) {
            body {
                padding: 10px;
            }

            .report {
                padding: 22px 18px;
            }

            .report-header {
                align-items: flex-start;
            }

            .report-logo {
                width: 60px;
                height: 60px;
            }

            .office-name {
                font-size: 15px;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .info-item.full {
                grid-column: auto;
            }

            .reference-row {
                flex-direction: column;
            }
        }

        @page {
            size: A4;
            margin: 15mm;
        }

        @media print {
            body {
                padding: 0;
                background: #fff;
                font-size: 11px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .report {
                max-width: none;
                padding: 0;
                border: 0;
                box-shadow: none;
            }

            .actions {
                display: none !important;
            }

            .section,
            .reference-row,
            .team-card {
                page-break-inside: avoid;
            }

            .report-header,
            .section-title,
            .reference-row {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            a {
                color: inherit;
                text-decoration: none;
            }
        }
    </style>
</head>

<body>

<div class="actions">
    <a href="incident_details.php?id=<?= (int)$incident['id'] ?>"
       class="button secondary">
        Back to Incident
    </a>

    <button type="button" class="button" onclick="window.print()">
        Print Incident Report
    </button>
</div>

<main class="report">

    <header class="report-header">
        <img
            src="../assets/images/lemery-seal.png"
            alt="Municipal Seal"
            class="report-logo"
        >

        <div>
            <h1 class="office-name">
                Municipality of Lemery
            </h1>

            <p class="office-subtitle">
                Batangas, Philippines
            </p>

            <p class="office-subtitle">
                Incident Monitoring and Response Management System
            </p>
        </div>
    </header>

    <h2 class="document-title">Incident Report</h2>

    <p class="document-subtitle">
        Official record of a reported incident
    </p>

    <div class="reference-row">
        <div>
            <span class="label">Report Reference Number</span>
            <strong><?= printValue($incident['report_code']) ?></strong>
        </div>

        <div>
            <span class="label">Current Status</span>
            <span class="status">
                <?= printValue($incident['status']) ?>
            </span>
        </div>
    </div>

    <section class="section">
        <h2 class="section-title">Incident Information</h2>

        <div class="info-grid">

            <div class="info-item">
                <span class="label">Incident Category</span>
                <div class="value">
                    <?= printValue($incident['incident_type']) ?>
                </div>
            </div>

            <div class="info-item">
                <span class="label">Incident Date</span>
                <div class="value">
                    <?= printValue($incidentDate) ?>
                </div>
            </div>

            <div class="info-item">
                <span class="label">Incident Time</span>
                <div class="value">
                    <?= printValue($incidentTime) ?>
                </div>
            </div>

            <div class="info-item">
                <span class="label">Date Submitted</span>
                <div class="value">
                    <?= printValue($submittedDate) ?>
                </div>
            </div>

            <div class="info-item full">
                <span class="label">Incident Location</span>
                <div class="value">
                    <?= printValue($incident['location']) ?>
                </div>
            </div>

            <?php if (
                $incident['latitude'] !== null &&
                $incident['longitude'] !== null
            ): ?>
                <div class="info-item full">
                    <span class="label">GPS Coordinates</span>
                    <div class="value">
                        <?= printValue($incident['latitude']) ?>,
                        <?= printValue($incident['longitude']) ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <div style="margin-top: 15px;">
            <span class="label">Incident Description</span>
            <div class="description">
                <?= printValue($incident['description']) ?>
            </div>
        </div>
    </section>

    <section class="section">
        <h2 class="section-title">Reporter Information</h2>

        <div class="info-grid">

            <div class="info-item">
                <span class="label">Full Name</span>
                <div class="value">
                    <?= printValue($incident['full_name']) ?>
                </div>
            </div>

            <div class="info-item">
                <span class="label">Mobile Number</span>
                <div class="value">
                    <?= printValue($incident['phone'] ?: 'Not provided') ?>
                </div>
            </div>

            <div class="info-item full">
                <span class="label">Email Address</span>
                <div class="value">
                    <?= printValue($incident['email']) ?>
                </div>
            </div>

        </div>
    </section>

    <section class="section">
        <h2 class="section-title">Response Team Assignment</h2>

        <?php if ($assignments): ?>

            <?php foreach ($assignments as $team): ?>
                <div class="team-card">

                    <h3><?= printValue($team['team_name']) ?></h3>

                    <p>
                        <strong>Category:</strong>
                        <?= printValue($team['team_category']) ?>
                    </p>

                    <p>
                        <strong>Contact Person:</strong>
                        <?= printValue($team['contact_person']) ?>
                    </p>

                    <p>
                        <strong>Contact Number:</strong>
                        <?= printValue($team['contact_number']) ?>
                    </p>

                    <p>
                        <strong>Assignment Status:</strong>
                        <?= printValue($team['assignment_status']) ?>
                    </p>

                    <p>
                        <strong>Date Assigned:</strong>
                        <?= printValue(date(
                            'F d, Y h:i A',
                            strtotime($team['assigned_at'])
                        )) ?>
                    </p>

                    <?php if (!empty($team['completed_at'])): ?>
                        <p>
                            <strong>Date Completed:</strong>
                            <?= printValue(date(
                                'F d, Y h:i A',
                                strtotime($team['completed_at'])
                            )) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($team['instructions'])): ?>
                        <p>
                            <strong>Instructions:</strong><br>
                            <?= nl2br(printValue($team['instructions'])) ?>
                        </p>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>

        <?php else: ?>

            <p class="evidence-note">
                No response team has been assigned to this incident.
            </p>

        <?php endif; ?>
    </section>

    <section class="section">
        <h2 class="section-title">Administrative Remarks</h2>

        <div class="remarks">
            <?= $incident['admin_remarks']
                ? printValue($incident['admin_remarks'])
                : 'No administrative remarks provided.' ?>
        </div>
    </section>

    <section class="section">
        <h2 class="section-title">Supporting Evidence</h2>

        <?php if ($mediaUrl && $isImage): ?>

            <img
                src="<?= printValue($mediaUrl) ?>"
                alt="Incident Evidence"
                class="evidence-image"
            >

        <?php elseif ($mediaUrl && $isVideo): ?>

            <p class="evidence-note">
                A video file was submitted as supporting evidence.
                The video is not embedded in this printed report.
            </p>

            <p class="evidence-note">
                Evidence filename:
                <?= printValue(basename($incident['media_path'])) ?>
            </p>

        <?php elseif ($mediaUrl): ?>

            <p class="evidence-note">
                An attachment was submitted as supporting evidence.
            </p>

            <p class="evidence-note">
                Evidence filename:
                <?= printValue(basename($incident['media_path'])) ?>
            </p>

        <?php else: ?>

            <p class="evidence-note">
                No supporting media was uploaded.
            </p>

        <?php endif; ?>
    </section>

    <div class="signature-grid">
        <div class="signature-line">
            Prepared / Printed By
        </div>

        <div class="signature-line">
            Authorized Personnel
        </div>
    </div>

    <footer class="report-footer">
        Generated through the Incident Monitoring and Response Management System
        <br>
        Date Generated: <?= printValue($generatedDate) ?>
        <br>
        This document is intended for official incident monitoring and record purposes.
    </footer>

</main>

</body>
</html>
