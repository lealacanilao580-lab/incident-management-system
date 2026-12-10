

<?php

require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/../includes/functions.php';

require_once __DIR__ . '/../includes/notification_functions.php';

// Use Philippine local time for incident date/time defaults and validation.
$incidentTimezone = new DateTimeZone('Asia/Manila');
$currentIncidentDateTime = new DateTimeImmutable('now', $incidentTimezone);
$earliestAllowedIncidentDateTime = $currentIncidentDateTime->modify('-24 hours');
$defaultIncidentDate = $currentIncidentDateTime->format('Y-m-d');
$defaultIncidentTime = $currentIncidentDateTime->format('H:i');
$minimumIncidentDate = $earliestAllowedIncidentDateTime->format('Y-m-d');
$maximumIncidentDate = $currentIncidentDateTime->format('Y-m-d');




require_login();



if (($_SESSION['user']['role'] ?? '') !== 'resident') {

    header("Location: /incident_management/admin/dashboard.php");

    exit;

}



$pageTitle = "Report an Incident";



$errors = [];

$success = "";



$incidentTypes = [
    "Road / Traffic Accident",
    "Fire Incident",
    "Medical Emergency",
    "Theft / Robbery",
    "Physical Assault / Violence",
    "Public Disturbance",
    "Property Damage / Vandalism",
    "Missing Person",
    "Electrical / Utility Emergency",
    "Other"
];



if ($_SERVER["REQUEST_METHOD"] === "POST") {



    if (!verify_csrf()) {

        $errors[] = "Invalid session. Please refresh and try again.";

    }



    $incidentType = trim($_POST["incident_type"] ?? "");

    $incidentDate = trim($_POST["incident_date"] ?? "");

    $incidentTime = trim($_POST["incident_time"] ?? "");

    
    // Emergency reporting accepts incidents from the last 24 hours only.
    $reportingType = 'recent';
    $lateReportReason = null;
$location = trim($_POST["location"] ?? "");

    $description = trim($_POST["description"] ?? "");



    $latitude = $_POST["latitude"] ?? "";

    $longitude = $_POST["longitude"] ?? "";



    // Validate incident category

    if (!in_array($incidentType, $incidentTypes, true)) {

        $errors[] = "Please select a valid incident category.";

    }




    // Enforce the 24-hour emergency reporting window on the server.
    // Server-side validation is authoritative; browser limits are only a convenience.
    $incidentDateObject = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $incidentDate . ' ' . $incidentTime,
        $incidentTimezone
    );
    $dateParseErrors = DateTimeImmutable::getLastErrors();
    $dateTimeIsValid = $incidentDateObject instanceof DateTimeImmutable
        && ($dateParseErrors === false
            || ($dateParseErrors['warning_count'] === 0 && $dateParseErrors['error_count'] === 0))
        && $incidentDateObject->format('Y-m-d H:i') === $incidentDate . ' ' . $incidentTime;

    if (!$dateTimeIsValid) {
        $errors[] = "Please enter a valid incident date and time.";
    } elseif ($incidentDateObject > $currentIncidentDateTime) {
        $errors[] = "Incident date and time cannot be in the future.";
    } elseif ($incidentDateObject < $earliestAllowedIncidentDateTime) {
        $errors[] = "Emergency reports can only be submitted for incidents that happened within the last 24 hours.";
    }

if ($location === "" || strlen($location) > 255 || preg_match('/[<>]/', $location)) {
    $errors[] = "Please select a valid incident location using the map.";
}



$coordinatesAreValid =
    $latitude !== '' &&
    $longitude !== '' &&
    is_numeric($latitude) &&
    is_numeric($longitude) &&
    is_finite((float)$latitude) &&
    is_finite((float)$longitude) &&
    (float)$latitude >= -90 &&
    (float)$latitude <= 90 &&
    (float)$longitude >= -180 &&
    (float)$longitude <= 180;

if (!$coordinatesAreValid) {
    $errors[] = "Please select and confirm a valid incident location on the map.";
}

$descriptionLength = strlen(trim($description));
if ($descriptionLength < 10) {
    $errors[] = "Please provide an incident description with at least 10 characters.";
} elseif ($descriptionLength > 5000) {
    $errors[] = "The incident description must not exceed 5,000 characters.";
}

    // Validate uploaded media

    $mediaPath = null;

    $uploadedFile = $_FILES["incident_media"] ?? null;



    if (
        !$errors &&
        $uploadedFile &&
        $uploadedFile["error"] !== UPLOAD_ERR_NO_FILE
    ) {



        if ($uploadedFile["error"] !== UPLOAD_ERR_OK) {



            $errors[] = "There was a problem uploading your file.";



        } elseif (
            !isset($uploadedFile["tmp_name"], $uploadedFile["size"]) ||
            !is_uploaded_file($uploadedFile["tmp_name"])
        ) {
            $errors[] = "The uploaded file could not be verified. Please choose the file again.";

        } elseif ($uploadedFile["size"] <= 0 || $uploadedFile["size"] > 10 * 1024 * 1024) {



            $errors[] = "File size must not exceed 10 MB.";



        } else {



            $allowedTypes = [

                "image/jpeg" => "jpg",

                "image/png" => "png",

                "image/webp" => "webp",

                "video/mp4" => "mp4",

                "video/webm" => "webm"

            ];



            $fileInfo = new finfo(FILEINFO_MIME_TYPE);

            $mimeType = $fileInfo->file($uploadedFile["tmp_name"]);



            if (!isset($allowedTypes[$mimeType])) {



                $errors[] = "Only JPG, PNG, WEBP, MP4, and WEBM files are allowed.";



            } else {



                $uploadDirectory = __DIR__ . '/../uploads/incidents/';



                if (!is_dir($uploadDirectory)) {

                    mkdir($uploadDirectory, 0755, true);

                }



                if (!is_writable($uploadDirectory)) {



                    $errors[] = "The upload folder is not writable.";



                } else {



                    $fileName = bin2hex(random_bytes(16))

                        . "." . $allowedTypes[$mimeType];



                    if (move_uploaded_file(

                        $uploadedFile["tmp_name"],

                        $uploadDirectory . $fileName

                    )) {



                        $mediaPath = "uploads/incidents/" . $fileName;



                    } else {



                        $errors[] = "Unable to save the uploaded file.";



                    }

                }

            }

        }

    }



    // Save incident report

    if (!$errors) {



        try {



            $reportCode = "LEM-" . date("Ymd") . "-"

                . strtoupper(bin2hex(random_bytes(3)));



            $stmt = $pdo->prepare("

                INSERT INTO incidents (

                    report_code,

                    user_id,

                    incident_type,

                    incident_date,

                    incident_time,

                    location,

                    latitude,

                    longitude,

                    description,

                    media_path,
                    reporting_type,
                    late_report_reason,
                    review_status

                )

                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

            ");



            $stmt->execute([

                $reportCode,

                $_SESSION["user"]["id"],

                $incidentType,

                $incidentDate,

                $incidentTime,

                $location,

                $latitude !== "" ? $latitude : null,

                $longitude !== "" ? $longitude : null,

                $description,

                $mediaPath,
                $reportingType,
                $lateReportReason,
                'not_required'

            ]);



            // GET THE NEWLY CREATED INCIDENT ID

$incidentId = (int) $pdo->lastInsertId();



// CREATE RESIDENT NOTIFICATION

createNotification(

    $pdo,

    (int) $_SESSION['user']['id'],

    $incidentId,

    'Incident Submitted',

    'Incident Report Received',
    "Your emergency incident report {$reportCode} ({$incidentType}) has been submitted successfully and is awaiting review."
);







            // ALERT ADMINS / RESPONSE GROUP ON TELEGRAM

try {
    telegram_queue_new_report_alert($pdo, [
        'id'            => $incidentId,
        'report_code'   => $reportCode,
        'incident_type' => $incidentType,
        'location'      => $location,
        'incident_date' => $incidentDate,
        'incident_time' => $incidentTime,
        'description'   => $description,
    ]);
} catch (Throwable $e) {
    error_log('New report Telegram alert failed: ' . $e->getMessage());
}

            $successUrl = "dashboard.php?submitted=1&code=" . urlencode($reportCode);
            if (($_GET['embedded'] ?? '') === '1') {
                echo '<!doctype html><html><head><meta charset="utf-8"><title>Report submitted</title></head><body>';
                echo '<script>window.top.location.href = ' . json_encode($successUrl) . ';</script>';
                echo '<p>Report submitted. <a href="' . htmlspecialchars($successUrl, ENT_QUOTES, 'UTF-8') . '" target="_top">Return to dashboard</a>.</p>';
                echo '</body></html>';
                exit;
            }
            header("Location: " . $successUrl);
            exit;



        } catch (PDOException $e) {



            if ($mediaPath && file_exists(

                __DIR__ . '/../' . $mediaPath

            )) {

                unlink(__DIR__ . '/../' . $mediaPath);

            }



            $errors[] = "Unable to submit your report. Please try again.";



        }

    }

}



require_once __DIR__ . '/../includes/header.php';
?>

<style>
    body:has(.report-section) .site-footer { display: none !important; }
    <?php if (($_GET['embedded'] ?? '') === '1'): ?>
    /* These layout adjustments apply only inside the dashboard modal. */
    body:has(.report-section) .site-nav { display: none !important; }
    body:has(.report-section) > main { padding-top: 0 !important; }
    body:has(.report-section) .report-section { min-height: 0 !important; padding-top: 18px !important; }
    body:has(.report-section) .report-heading { display: none !important; }
    body:has(.report-section) .report-layout { grid-template-columns: minmax(0, 1fr) !important; }
    body:has(.report-section) .report-side-card { display: none !important; }
    body:has(.report-section) .report-section { padding: 0 !important; background: #fff !important; }
    body:has(.report-section) .report-section > .container { width: 100% !important; max-width: none !important; padding: 0 !important; }
    body:has(.report-section) .report-layout, body:has(.report-section) .report-form-card { display: block !important; width: 100% !important; margin: 0 !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; background: #fff !important; }
    body:has(.report-section) .form-card-heading { display: none !important; }
    body:has(.report-section) .incident-form { padding: 0 22px 18px !important; }
    body:has(.report-section) .incident-form .form-group { margin-bottom: 17px !important; }
    body:has(.report-section) .incident-form label { margin-bottom: 7px !important; font-size: 13px !important; }
    body:has(.report-section) .incident-form .form-control { min-height: 44px !important; padding: 10px 13px !important; font-size: 14px !important; }
    body:has(.report-section) .automatic-review-note { padding: 11px 13px !important; margin: 10px 0 16px !important; }
    body:has(.report-section) .automatic-review-note span { font-size: 12px !important; }
    body:has(.report-section) .location-description, body:has(.report-section) .field-help { font-size: 11px !important; }
    body:has(.report-section) .report-disclaimer { display: none !important; }
    body:has(.report-section) .report-modal-unused { display:none !important; }
    .incident-wizard-progress { display:flex; align-items:flex-start; gap:7px; padding:20px 24px 17px; border-bottom:1px solid #e8eee9; background:#fff; }
    .wizard-step-indicator { flex:0 0 auto; min-width:76px; display:flex; flex-direction:column; align-items:center; gap:6px; color:#8a938d; text-align:center; }
    .wizard-step-indicator span { width:32px; height:32px; display:grid; place-items:center; border-radius:50%; background:#e7ebe8; color:#6c756f; font-size:13px; font-weight:800; }
    .wizard-step-indicator small { font-size:10px; line-height:1.2; font-weight:700; }
    .wizard-step-indicator.is-active, .wizard-step-indicator.is-complete { color:#17552d; }
    .wizard-step-indicator.is-active span, .wizard-step-indicator.is-complete span { background:#176b32; color:#fff; }
    .wizard-progress-line { height:2px; flex:1 1 auto; margin-top:15px; background:#dce3de; }
    .wizard-panel[hidden] { display:none !important; }
    .wizard-panel-heading { display:none; align-items:center; gap:12px; padding:13px 15px; margin:17px 0 19px; border-radius:10px; background:#eef6ef; }
    .wizard-heading-icon { flex:0 0 42px; width:42px; height:42px; display:grid; place-items:center; border-radius:10px; background:#d8ecd9; color:#176b32; font-weight:800; }
    .wizard-panel-heading h3 { margin:0 0 3px; color:#183e27; font-size:17px; font-weight:800; }
    .wizard-panel-heading p { margin:0; color:#6c786f; font-size:12px; }
    .wizard-actions { display:none; align-items:center; justify-content:space-between; gap:10px; padding-top:15px; margin-top:14px; border-top:1px solid #edf1ed; }
    .wizard-hint { color:#7a847d; font-size:11px; }
    .wizard-actions .btn, .form-actions .btn { min-height:42px; padding:10px 20px; border-radius:9px; font-size:13px; }
    .wizard-review-card { padding:14px; border:1px solid #e3ebe4; border-radius:10px; background:#fbfdfb; }
    .wizard-review-row { display:grid; grid-template-columns:130px minmax(0,1fr); gap:12px; padding:9px 0; border-bottom:1px solid #edf1ed; font-size:12px; }
    .wizard-review-row:last-child { border-bottom:0; }
    .wizard-review-row strong { color:#647168; }
    .wizard-review-row span { color:#203d2a; overflow-wrap:anywhere; }
    .form-actions { display:flex; justify-content:flex-end; gap:10px; padding-top:16px; margin-top:16px; border-top:1px solid #edf1ed; }
    .form-actions [data-wizard-back] { display:none; }
    body:has(.report-section) .form-actions a { display:none !important; }
    body:has(.report-section) .wizard-panel-heading { display:flex !important; }
    body:has(.report-section) .wizard-actions { display:flex !important; }
    body:has(.report-section) .form-actions [data-wizard-back] { display:inline-flex !important; }
    <?php endif; ?>


/* Refined location picker UI: compact, clear and consistent with the green portal theme. */
.location-modal {
    position: fixed !important;
    inset: 0 !important;
    z-index: 10050 !important;
    display: none;
    align-items: center !important;
    justify-content: center !important;
    padding: 18px !important;
    background: rgba(15, 35, 23, .68) !important;
    backdrop-filter: blur(4px);
}
.location-modal.show,
.location-modal.active,
.location-modal[style*="display: block"] {
    display: flex !important;
}
.location-modal-content {
    width: min(760px, calc(100vw - 36px)) !important;
    max-width: 760px !important;
    max-height: min(88vh, 820px) !important;
    overflow: hidden !important;
    padding: 0 !important;
    border: 1px solid rgba(255,255,255,.55) !important;
    border-radius: 20px !important;
    background: #fff !important;
    box-shadow: 0 24px 70px rgba(0,0,0,.28) !important;
    display: flex !important;
    flex-direction: column !important;
}
.location-modal-header {
    flex: 0 0 auto;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 16px !important;
    padding: 20px 24px !important;
    margin: 0 !important;
    color: #fff !important;
    background: linear-gradient(120deg, #176b38, #26934f) !important;
    border: 0 !important;
}
.location-modal-header .eyebrow {
    display: block;
    margin-bottom: 5px;
    color: rgba(255,255,255,.82) !important;
    font-size: 10px !important;
    font-weight: 800 !important;
    letter-spacing: 1.5px;
}
.location-modal-header h2 {
    margin: 0 !important;
    color: #fff !important;
    font-size: clamp(20px, 3vw, 25px) !important;
    font-weight: 750 !important;
}
.location-modal-header p {
    margin: 5px 0 0 !important;
    color: rgba(255,255,255,.9) !important;
    font-size: 13px !important;
}
.location-close {
    flex: 0 0 38px;
    width: 38px !important;
    height: 38px !important;
    display: inline-grid !important;
    place-items: center !important;
    border: 1px solid rgba(255,255,255,.42) !important;
    border-radius: 50% !important;
    color: #fff !important;
    background: rgba(255,255,255,.14) !important;
    font-size: 23px !important;
    line-height: 1 !important;
    cursor: pointer;
}
.location-close:hover { background: rgba(255,255,255,.25) !important; }
.location-search {
    display: flex !important;
    gap: 10px !important;
    padding: 18px 22px 12px !important;
    margin: 0 !important;
    background: #fff !important;
}
.location-search .form-control {
    min-width: 0;
    min-height: 48px !important;
    border: 1px solid #d8e4da !important;
    border-radius: 11px !important;
    padding: 0 14px !important;
    box-shadow: none !important;
    font-size: 14px !important;
}
.location-search .form-control:focus {
    border-color: #27834a !important;
    box-shadow: 0 0 0 3px rgba(39,131,74,.12) !important;
}
.location-search .btn { min-width: 104px; border-radius: 11px !important; }
.location-search-results { margin: 0 22px !important; }
#incidentMap {
    height: clamp(260px, 42vh, 390px) !important;
    min-height: 260px !important;
    margin: 0 22px !important;
    overflow: hidden !important;
    border: 1px solid #dce7de !important;
    border-radius: 14px !important;
    z-index: 1;
}
.current-location-button {
    align-self: flex-start;
    margin: 12px 22px 0 !important;
    border-radius: 10px !important;
}
.selected-location-preview {
    margin: 12px 22px 0 !important;
    padding: 12px 14px !important;
    border: 1px solid #dce9df !important;
    border-radius: 12px !important;
    background: #f4faf5 !important;
}
.selected-location-preview .preview-label {
    display: block;
    margin-bottom: 4px;
    color: #39734b !important;
    font-size: 10px !important;
    font-weight: 800 !important;
    letter-spacing: 1px;
}
.selected-location-preview strong { display: block; color: #263b2d; font-size: 13px; }
.selected-location-preview small { display: block; margin-top: 3px; color: #758178; font-size: 11px; }
.location-modal-actions {
    display: flex !important;
    justify-content: flex-end !important;
    gap: 10px !important;
    padding: 15px 22px 18px !important;
    margin: 14px 0 0 !important;
    border-top: 1px solid #edf1ed !important;
    background: #fff !important;
}
.location-modal-actions .btn { min-width: 112px; border-radius: 10px !important; }
@media (max-width: 600px) {
    .location-modal { padding: 8px !important; }
    .location-modal-content { width: calc(100vw - 16px) !important; max-height: 94vh !important; border-radius: 14px !important; }
    .location-modal-header { padding: 16px !important; }
    .location-search { padding: 13px 14px 10px !important; }
    .location-search .btn { min-width: 82px; }
    .location-search-results { margin: 0 14px !important; }
    #incidentMap { margin: 0 14px !important; height: 38vh !important; min-height: 220px !important; }
    .current-location-button, .selected-location-preview { margin-left: 14px !important; margin-right: 14px !important; }
    .location-modal-actions { padding: 12px 14px 14px !important; }
}



/* Embedded report: continuous scroll workflow with live stage tracking. */
<?php if (($_GET['embedded'] ?? '') === '1'): ?>
body:has(.report-section) .incident-wizard-progress {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    padding: 15px 22px 13px !important;
    box-shadow: 0 4px 12px rgba(20, 60, 35, .06);
}
body:has(.report-section) .wizard-panel[hidden] { display: block !important; }
body:has(.report-section) .wizard-panel {
    display: block !important;
    padding: 8px 0 26px !important;
    margin: 0 !important;
    border-bottom: 1px solid #e9eee9;
    scroll-margin-top: 95px;
}
body:has(.report-section) .wizard-panel:last-child { border-bottom: 0; padding-bottom: 10px !important; }
body:has(.report-section) .wizard-panel-heading { display: flex !important; margin: 18px 0 17px !important; }
body:has(.report-section) .wizard-actions { display: none !important; }
body:has(.report-section) .form-actions [data-wizard-back] { display: none !important; }
body:has(.report-section) .form-actions { justify-content: flex-end !important; }
body:has(.report-section) .wizard-progress-line.is-complete { background: #176b32 !important; }
@media (max-width: 640px) {
  body:has(.report-section) .incident-wizard-progress { padding: 12px 10px !important; gap: 4px !important; }
  body:has(.report-section) .wizard-step-indicator { min-width: 0 !important; flex: 1 1 0 !important; }
  body:has(.report-section) .wizard-step-indicator span { width: 29px !important; height: 29px !important; }
  body:has(.report-section) .wizard-step-indicator small { font-size: 9px !important; }
  body:has(.report-section) .wizard-progress-line { margin-top: 13px !important; }
}
<?php endif; ?>
</style>


<style>
/* =========================================
   REPORT INCIDENT PAGE - CLEAN LAYOUT
   Page-specific styling only
========================================= */

.report-section {
    padding: 28px 0 42px !important;
    background: #F6F9F6;
    min-height: calc(100vh - 76px);
}

.report-section > .container {
    max-width: 1180px;
}

/* Page introduction */
.report-heading {
    max-width: 760px;
    margin: 0 auto 22px !important;
    text-align: center;
}

.report-heading .eyebrow {
    display: inline-block;
    margin-bottom: 7px;
}

.report-heading h1 {
    margin: 0 0 8px;
    color: #173F29;
    font-size: clamp(26px, 3vw, 34px);
    line-height: 1.2;
    font-weight: 800;
}

.report-heading p {
    max-width: 650px;
    margin: 0 auto;
    color: #66756A;
    font-size: 13px;
    line-height: 1.65;
}

/* Main form and guidance layout */
.report-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.75fr) minmax(245px, .75fr);
    align-items: start;
    gap: 22px;
}

.report-form-card,
.report-side-card {
    min-width: 0;
    border: 1px solid #E1EAE2;
    border-radius: 15px;
    background: #FFFFFF;
    box-shadow: 0 8px 24px rgba(25, 65, 39, .055);
}

.report-form-card {
    padding: 25px 27px;
}

.report-side-card {
    padding: 23px 22px;
    position: sticky;
    top: 88px;
}

/* Form heading */
.form-card-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin: 0 0 20px;
    padding: 0 0 16px;
    border-bottom: 1px solid #EAF0EA;
}

.form-card-heading h2 {
    margin: 0 0 5px;
    color: #1C432B;
    font-size: 19px;
    font-weight: 800;
}

.form-card-heading p {
    margin: 0;
    color: #78847B;
    font-size: 12px;
}

.form-step {
    flex: 0 0 auto;
    padding: 7px 11px;
    border-radius: 20px;
    color: #287A46;
    background: #EDF5EE;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .7px;
}

/* Consistent form spacing */
.incident-form {
    display: flex;
    flex-direction: column;
    gap: 17px;
}

.incident-form .form-group {
    margin: 0;
}

.incident-form label {
    display: block;
    margin: 0 0 7px;
    color: #304536;
    font-size: 12px;
    font-weight: 700;
}

.incident-form .form-control {
    min-height: 43px;
    border: 1px solid #DCE6DD;
    border-radius: 8px;
    color: #26372B;
    background: #FFFFFF;
    font-size: 13px;
    box-shadow: none;
}

.incident-form .form-control:focus {
    border-color: #398653;
    box-shadow: 0 0 0 3px rgba(40, 122, 70, .10);
}

.incident-form .row {
    --bs-gutter-y: 0;
}

.incident-form .description-field {
    min-height: 125px;
    resize: vertical;
    line-height: 1.6;
}

.field-help,
.upload-area small {
    display: block;
    margin-top: 6px;
    color: #78847B;
    font-size: 11px;
    line-height: 1.5;
}

/* Location selection summary */
.location-description {
    margin: 0 0 10px;
    color: #738078;
    font-size: 12px;
    line-height: 1.55;
}

.location-selection-box {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    border: 1px solid #DCE8DE;
    border-radius: 10px;
    background: #F8FBF8;
}

.location-selection-icon {
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: #287A46;
    background: #EAF3EB;
    font-size: 20px;
}

.location-selection-details {
    flex: 1 1 auto;
    min-width: 0;
}

.location-selection-details strong {
    display: block;
    color: #294633;
    font-size: 12px;
}

.location-selection-details p {
    margin: 3px 0 0;
    color: #7A867D;
    font-size: 11px;
    line-height: 1.45;
    overflow-wrap: anywhere;
}

.location-selection-box .btn {
    flex: 0 0 auto;
    white-space: nowrap;
}

/* Upload area */
.upload-area {
    padding: 18px;
    border: 1px dashed #C8D9CB;
    border-radius: 11px;
    background: #FAFCFA;
    text-align: center;
}

.upload-area h3 {
    margin: 7px 0 4px;
    color: #294633;
    font-size: 14px;
    font-weight: 700;
}

.upload-area p {
    margin: 0 0 12px;
    color: #758178;
    font-size: 12px;
}

.upload-area .form-control {
    max-width: 100%;
    min-height: auto;
    padding: 8px;
    text-align: left;
}

.upload-icon {
    width: 36px;
    height: 36px;
    margin: 0 auto;
    display: grid;
    place-items: center;
    border-radius: 10px;
    color: #287A46;
    background: #EAF3EB;
    font-size: 20px;
}

.file-name {
    margin: 8px 0 0;
    color: #287A46;
    font-size: 11px;
    overflow-wrap: anywhere;
}

/* Notice and actions */
.report-disclaimer {
    padding: 13px 15px;
    border: 1px solid #E7EBDD;
    border-left: 3px solid #B9A34B;
    border-radius: 8px;
    background: #FBFAF4;
}

.report-disclaimer strong {
    display: block;
    margin-bottom: 5px;
    color: #5A512C;
    font-size: 12px;
}

.report-disclaimer p {
    margin: 0 0 5px;
    color: #716B55;
    font-size: 11px;
    line-height: 1.6;
}

.report-disclaimer p:last-child {
    margin-bottom: 0;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 0;
    padding-top: 3px;
}

.form-actions .btn {
    min-height: 42px;
    padding: 10px 18px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

/* Recent and delayed reporting choices */
.reporting-type-options { display: grid; gap: 9px; }
.reporting-option {
    display: flex !important; align-items: flex-start; gap: 10px;
    padding: 12px 13px; margin: 0 !important;
    border: 1px solid #DCE8DE; border-radius: 9px;
    background: #FAFCFA; cursor: pointer;
}
.reporting-option input { margin-top: 3px; accent-color: #287A46; }
.reporting-option strong, .reporting-option small { display: block; }
.reporting-option strong { color: #294633; font-size: 12px; }
.reporting-option small {
    margin-top: 3px; color: #78847B; font-size: 11px;
    font-weight: 400; line-height: 1.45;
}
.late-report-reason-wrap {
    margin-top: 12px; padding: 13px;
    border: 1px solid #E8DDBB; border-radius: 9px;
    background: #FFFCF4;
}
.late-report-reason-wrap[hidden] { display: none !important; }
.automatic-review-note {
    display: flex; flex-direction: column; gap: 4px;
    padding: 12px 14px; border: 1px solid #DCE8DE;
    border-radius: 9px; background: #F5FAF5; color: #496451;
    font-size: 11px; line-height: 1.5;
}
.automatic-review-note strong { color: #245A35; font-size: 12px; }

/* Side guidance */
.report-side-card .side-icon {
    width: 36px;
    height: 36px;
    margin-bottom: 12px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    color: #287A46;
    background: #EAF3EB;
    font-weight: 800;
}

.report-side-card h3 {
    margin: 0 0 7px;
    color: #20442D;
    font-size: 16px;
    font-weight: 800;
}

.report-side-card > p {
    margin: 0 0 18px;
    color: #758078;
    font-size: 12px;
    line-height: 1.65;
}

.guideline-item {
    padding: 12px 0;
    border-top: 1px solid #EDF1ED;
}

.guideline-item strong {
    display: block;
    margin-bottom: 4px;
    color: #31543A;
    font-size: 12px;
}

.guideline-item p {
    margin: 0;
    color: #78847B;
    font-size: 11px;
    line-height: 1.65;
}

.guideline-item strong {
    font-size: 12px;
    line-height: 1.5;
}

.guideline-item.guideline-important {
    margin-top: 8px;
    padding: 14px;
    border: 1px solid #F0D7C7;
    border-radius: 10px;
    background: #FFF8F2;
}

.guideline-item.guideline-important strong {
    color: #9A4D20;
}

.guideline-item.guideline-important p {
    color: #795D4C;
}

/* Validation message spacing */
.report-form-card > .alert {
    margin: 0 0 17px;
    padding: 12px 14px;
    font-size: 12px;
}


/* Live location autocomplete suggestions */
.location-search {
    position: relative;
    z-index: 1002;
}

.location-search-results {
    position: relative;
    z-index: 1001;
    display: none;
    max-height: 240px;
    overflow-y: auto;
    margin-top: 6px;
    border: 1px solid #DCE7DE;
    border-radius: 10px;
    background: #FFFFFF;
    box-shadow: 0 8px 22px rgba(28, 65, 39, 0.12);
}

.location-search-results.has-results {
    display: block;
}

.location-search-result {
    display: block;
    width: 100%;
    padding: 11px 14px;
    border: 0;
    border-bottom: 1px solid #EEF2EE;
    background: #FFFFFF;
    color: #34443A;
    text-align: left;
    font-size: 13px;
    line-height: 1.45;
    cursor: pointer;
}

.location-search-result:last-child {
    border-bottom: 0;
}

.location-search-result:hover,
.location-search-result:focus {
    background: #F0F7F1;
    color: #236B3A;
    outline: none;
}

.location-search-message {
    margin: 0;
    padding: 11px 14px;
    color: #78847B;
    font-size: 12px;
}

/* Location modal remains usable and visually consistent */
.location-modal-content {
    max-height: 92vh;
    overflow-y: auto;
}

/* Tablet */
@media (max-width: 991px) {
    .report-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .report-side-card {
        position: static;
    }

    .report-side-card .guideline-item {
        display: inline-block;
        width: calc(50% - 8px);
        vertical-align: top;
        padding-right: 12px;
    }
}

/* Mobile */
@media (max-width: 575px) {
    .report-section {
        padding: 22px 0 30px !important;
    }

    .report-heading {
        margin-bottom: 17px !important;
        text-align: left;
    }

    .report-heading p {
        margin-left: 0;
    }

    .report-layout {
        gap: 15px;
    }

    .report-form-card,
    .report-side-card {
        padding: 18px 16px;
        border-radius: 12px;
    }

    .form-card-heading {
        align-items: flex-start;
    }

    .form-step {
        font-size: 9px;
    }

    .location-selection-box {
        flex-wrap: wrap;
    }

    .location-selection-box .btn {
        width: 100%;
    }

    .report-side-card .guideline-item {
        display: block;
        width: 100%;
    }

    .form-actions {
        flex-direction: column-reverse;
    }

    .form-actions .btn {
        width: 100%;
    }
}
/* Final location-picker layout: retain the clean white inner dialog and balance its contents. */
.location-modal {
    padding: 20px !important;
    background: rgba(15, 35, 23, .58) !important;
}
.location-modal-content {
    width: min(940px, calc(100vw - 48px)) !important;
    max-width: 940px !important;
    max-height: 84vh !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    border-radius: 18px !important;
    background: #fff !important;
}
.location-modal-header {
    padding: 20px 26px 17px !important;
    color: #20382a !important;
    background: #fff !important;
    border-bottom: 1px solid #e8eee9 !important;
}
.location-modal-header .eyebrow {
    color: #287343 !important;
    letter-spacing: 1.35px !important;
}
.location-modal-header h2 {
    color: #1f3426 !important;
    font-size: 23px !important;
}
.location-modal-header p {
    color: #77827a !important;
    font-size: 13px !important;
}
.location-close {
    color: #355540 !important;
    background: #f0f6f1 !important;
    border: 1px solid #e1ebe3 !important;
}
.location-close:hover { background: #e5f0e7 !important; }
.location-search {
    padding: 17px 26px 13px !important;
    align-items: center !important;
}
.location-search .form-control { min-height: 46px !important; }
.location-search-results { margin: 0 26px !important; }
#incidentMap {
    height: 350px !important;
    min-height: 300px !important;
    margin: 0 26px !important;
    border-radius: 13px !important;
}
.current-location-button { margin: 12px 26px 0 !important; }
.selected-location-preview {
    margin: 12px 26px 0 !important;
    padding: 11px 14px !important;
}
.location-modal-actions {
    position: sticky !important;
    bottom: 0 !important;
    z-index: 3 !important;
    padding: 13px 26px 16px !important;
    margin-top: 14px !important;
    background: #fff !important;
    box-shadow: 0 -5px 14px rgba(25, 55, 34, .04) !important;
}
@media (max-width: 650px) {
    .location-modal { padding: 9px !important; }
    .location-modal-content { width: calc(100vw - 18px) !important; max-height: 92vh !important; border-radius: 14px !important; }
    .location-modal-header { padding: 15px 16px 13px !important; }
    .location-modal-header h2 { font-size: 20px !important; }
    .location-search { padding: 13px 15px 10px !important; }
    .location-search-results { margin: 0 15px !important; }
    #incidentMap { height: 42vh !important; min-height: 230px !important; margin: 0 15px !important; }
    .current-location-button, .selected-location-preview { margin-left: 15px !important; margin-right: 15px !important; }
    .location-modal-actions { padding: 12px 15px 14px !important; }
}
</style>

<style>
/* Location step redesigned to match the supplied Resident Portal reference.
   The picker is now an inline section of Step 2, not a second overlay. */
[data-wizard-panel="1"] .location-description,
[data-wizard-panel="1"] .location-selection-box,
[data-wizard-panel="1"] .field-help { display:none !important; }
[data-wizard-panel="1"] .location-modal {
    position:relative !important; inset:auto !important; z-index:1 !important;
    display:block !important; padding:0 !important; margin:0 !important;
    background:transparent !important; backdrop-filter:none !important;
}
[data-wizard-panel="1"] .location-modal-content {
    width:100% !important; max-width:none !important; max-height:none !important;
    overflow:visible !important; display:flex !important; flex-direction:column !important;
    padding:0 !important; border:0 !important; border-radius:0 !important;
    box-shadow:none !important; background:#fff !important;
}
[data-wizard-panel="1"] .location-modal-header {
    display:flex !important; align-items:center !important; justify-content:space-between !important;
    padding:14px 18px !important; margin:0 0 14px !important;
    border:0 !important; border-radius:12px !important;
    color:#174b2a !important; background:#edf6ee !important;
}
[data-wizard-panel="1"] .location-modal-header .eyebrow { display:none !important; }
[data-wizard-panel="1"] .location-modal-header h2 {
    color:#17552d !important; font-size:19px !important; margin:0 0 3px !important;
}
[data-wizard-panel="1"] .location-modal-header p {
    color:#526b59 !important; font-size:12px !important; margin:0 !important;
}
[data-wizard-panel="1"] .location-close { display:none !important; }
[data-wizard-panel="1"] .location-search {
    display:flex !important; align-items:center !important; gap:10px !important;
    padding:0 0 12px !important; margin:0 !important;
}
[data-wizard-panel="1"] .location-search .form-control {
    flex:1 1 auto !important; min-height:46px !important; border-radius:10px !important;
    border:1px solid #b9d1bf !important; padding:0 14px !important;
}
[data-wizard-panel="1"] .location-search .btn { min-width:105px !important; min-height:46px !important; border-radius:10px !important; }
[data-wizard-panel="1"] .location-search-results { margin:0 0 10px !important; }
[data-wizard-panel="1"] #incidentMap {
    width:100% !important; height:clamp(250px, 36vh, 330px) !important;
    min-height:250px !important; margin:0 !important; border:1px solid #dce8de !important;
    border-radius:13px !important; overflow:hidden !important;
}
[data-wizard-panel="1"] .current-location-button {
    align-self:flex-start !important; margin:10px 0 0 !important; border-radius:9px !important;
}
[data-wizard-panel="1"] .selected-location-preview {
    margin:10px 0 0 !important; padding:10px 13px !important;
    border:1px solid #dce9df !important; border-radius:10px !important; background:#f7fbf7 !important;
}
[data-wizard-panel="1"] .location-modal-actions {
    position:static !important; display:flex !important; justify-content:flex-end !important;
    padding:13px 0 0 !important; margin:12px 0 0 !important;
    border-top:1px solid #e9efea !important; box-shadow:none !important;
}
[data-wizard-panel="1"] .location-modal-actions #cancelLocation { display:none !important; }
[data-wizard-panel="1"] .location-modal-actions #confirmLocation { min-width:170px !important; min-height:42px !important; border-radius:9px !important; }
@media (max-width:600px) {
  [data-wizard-panel="1"] .location-search { flex-wrap:wrap !important; }
  [data-wizard-panel="1"] .location-search .btn { min-width:90px !important; }
  [data-wizard-panel="1"] #incidentMap { height:280px !important; min-height:230px !important; }
}
</style>

<link

    rel="stylesheet"

    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"

>



<section class="section-pad report-section">



    <div class="container">



        <!-- PAGE HEADER -->

        <div class="report-heading">



            <span class="eyebrow">RESIDENT SERVICES</span>



            <h1>Report an Incident</h1>



            <p>

                Please provide accurate information about the incident.

                Your report will be submitted for review by authorized personnel.

            </p>



        </div>





        <div class="report-layout">



            <!-- REPORT FORM -->

            <div class="report-form-card">



                <div class="form-card-heading">



                    <div>

                        <h2>Incident Information</h2>

                        <p>Fields marked with * are required.</p>

                    </div>



                    <span class="form-step">REPORT FORM</span>



                </div>





                <?php if ($errors): ?>



                    <div class="alert alert-danger">



                        <strong>Please check the following:</strong>



                        <?php foreach ($errors as $error): ?>

                            <div><?= e($error) ?></div>

                        <?php endforeach; ?>



                    </div>



                <?php endif; ?>





                <form method="POST"

                      enctype="multipart/form-data"

                      class="incident-form">



                    <input type="hidden"

                           name="csrf_token"

                           value="<?= e(csrf_token()) ?>">





                    <?php if (($_GET['embedded'] ?? '') === '1'): ?>
                    <div class="incident-wizard-progress" aria-label="Report form progress">
                        <div class="wizard-step-indicator is-active" data-step-indicator="0"><span>1</span><small>Incident Details</small></div>
                        <div class="wizard-progress-line"></div>
                        <div class="wizard-step-indicator" data-step-indicator="1"><span>2</span><small>Location</small></div>
                        <div class="wizard-progress-line"></div>
                        <div class="wizard-step-indicator" data-step-indicator="2"><span>3</span><small>Description</small></div>
                        <div class="wizard-progress-line"></div>
                        <div class="wizard-step-indicator" data-step-indicator="3"><span>4</span><small>Review &amp; Submit</small></div>
                    </div>
                    <?php endif; ?>

                    <div class="wizard-panel" data-wizard-panel="0">
                        <div class="wizard-panel-heading"><span class="wizard-heading-icon">01</span><div><h3>Incident Details</h3><p>Provide the basic information about the incident.</p></div></div>
                    <!-- INCIDENT CATEGORY -->

                    <div class="form-group">



                        <label for="incident_type">

                            Incident Category *

                        </label>



                        <select name="incident_type"

                                id="incident_type"

                                class="form-control"

                                required>



                            <option value="">Select incident category</option>



                            <?php foreach ($incidentTypes as $type): ?>



                                <option

                                    value="<?= e($type) ?>"

                                    <?= (($_POST['incident_type'] ?? '') === $type) ? 'selected' : '' ?>

                                >

                                    <?= e($type) ?>

                                </option>



                            <?php endforeach; ?>



                        </select>



                    </div>





                    <!-- DATE AND TIME -->

                    <div class="row g-3">



                        <div class="col-md-6">



                            <div class="form-group">



                                <label for="incident_date">

                                    Incident Date *

                                </label>



                                <input

                                    type="date"

                                    name="incident_date"

                                    id="incident_date"

                                    class="form-control"

                                    min="<?= e($minimumIncidentDate) ?>"
                                    max="<?= e($maximumIncidentDate) ?>"
                                    value="<?= e($_POST['incident_date'] ?? $defaultIncidentDate) ?>"

                                    required

                                >



                            </div>



                        </div>





                        <div class="col-md-6">



                            <div class="form-group">



                                <label for="incident_time">

                                    Incident Time *

                                </label>



                                <input

                                    type="time"

                                    name="incident_time"

                                    id="incident_time"

                                    class="form-control"

                                    value="<?= e($_POST['incident_time'] ?? $defaultIncidentTime) ?>"

                                    required

                                >



                            </div>



                        </div>



                    </div>








                        <div class="wizard-actions"><span class="wizard-hint">Fields marked * are required.</span><button type="button" class="btn btn-green" data-wizard-next>Next <span aria-hidden="true">→</span></button></div>
                    </div>

<div class="wizard-panel" data-wizard-panel="1" <?= (($_GET['embedded'] ?? '') === '1') ? 'hidden' : '' ?>>
    <div class="wizard-panel-heading"><span class="wizard-heading-icon">02</span><div><h3>Incident Location</h3><p>Pinpoint where the incident actually happened.</p></div></div>

<!-- INCIDENT LOCATION PICKER -->



<div class="form-group">



    <label>Actual Incident Location *</label>



    <p class="location-description">

        Select the exact location where the incident happened.

        You can use your current location or choose another place on the map.

    </p>



    <div class="location-selection-box">



        <div class="location-selection-icon">⌖</div>



        <div class="location-selection-details">



            <strong id="selectedLocationTitle">

                No location selected

            </strong>



            <p id="selectedLocationAddress">

                Please select the incident location on the map.

            </p>



        </div>



        <button

            type="button"

            id="openLocationPicker"

            class="btn btn-green"

        >

            Select Location

        </button>



    </div>



    <!-- Actual values submitted to PHP -->



    <input

        type="hidden"

        name="location"

        id="location"

        value="<?= e($_POST['location'] ?? '') ?>"

    >



    <input

        type="hidden"

        name="latitude"

        id="latitude"

        value="<?= e($_POST['latitude'] ?? '') ?>"

    >



    <input

        type="hidden"

        name="longitude"

        id="longitude"

        value="<?= e($_POST['longitude'] ?? '') ?>"

    >



    <small class="field-help">

        You must confirm a location before submitting your report.

    </small>



</div>





<!-- LOCATION PICKER MODAL -->



<div class="location-modal" id="locationModal">



    <div class="location-modal-content">



        <!-- MODAL HEADER -->



        <div class="location-modal-header">



            <div>

                <span class="eyebrow">LOCATION SELECTION</span>

                <h2>Select Incident Location</h2>

                <p>Pinpoint where the incident actually happened.</p>

            </div>



            <button

                type="button"

                class="location-close"

                id="closeLocationPicker"

                aria-label="Close location picker"

            >

                &times;

            </button>



        </div>





        <!-- SEARCH BAR -->



        <div class="location-search">



            <input

                type="text"

                id="locationSearch"

                class="form-control"

                placeholder="Search barangay, street, or landmark..."

                autocomplete="off"

            >



            <button

                type="button"

                id="searchLocation"

                class="btn btn-green"

            >

                Search

            </button>



        </div>



        <div id="searchResults" class="location-search-results"></div>





        <!-- MAP -->



        <div id="incidentMap"></div>





        <!-- CURRENT LOCATION -->



        <button

            type="button"

            id="useCurrentLocation"

            class="btn btn-green-outline current-location-button"

        >

            ◎ Use My Current Location

        </button>





        <!-- SELECTED ADDRESS -->



        <div class="selected-location-preview">



            <span class="preview-label">SELECTED LOCATION</span>



            <strong id="mapSelectedAddress">

                Move the marker or select a location on the map.

            </strong>



            <small id="mapCoordinates">

                Coordinates will appear here.

            </small>



        </div>





        <!-- MODAL ACTIONS -->



        <div class="location-modal-actions">



            <button

                type="button"

                class="btn btn-light-outline"

                id="cancelLocation"

            >

                Cancel

            </button>



            <button

                type="button"

                class="btn btn-green"

                id="confirmLocation"

                disabled

            >

                Confirm Location

            </button>



        </div>



    </div>



</div>







                    <div class="wizard-actions"><button type="button" class="btn btn-light-outline" data-wizard-back>Back</button><button type="button" class="btn btn-green" data-wizard-next>Next <span aria-hidden="true">→</span></button></div>
                </div>

                    <div class="wizard-panel" data-wizard-panel="2" <?= (($_GET['embedded'] ?? '') === '1') ? 'hidden' : '' ?>>
                        <div class="wizard-panel-heading"><span class="wizard-heading-icon">03</span><div><h3>Description &amp; Attachment</h3><p>Tell us what happened and add evidence if available.</p></div></div>
                    <!-- DESCRIPTION -->

                    <div class="form-group">



                        <label for="description">

                            Incident Description *

                        </label>



                        <textarea

                            name="description"

                            id="description"

                            class="form-control description-field"

                            maxlength="5000"

                            minlength="10"

                            placeholder="Describe what happened, including important details..."

                            required

                        ><?= e($_POST['description'] ?? '') ?></textarea>



                        <small class="field-help">

                            Provide clear and accurate information.

                        </small>



                    </div>





                    <!-- MEDIA UPLOAD -->

                    <div class="form-group">



                        <label for="incident_media">

                            Attach Photo or Video

                            <span class="optional">(Optional)</span>

                        </label>



                        <div class="upload-area">



                            <div class="upload-icon">↑</div>



                            <h3>Upload Supporting Evidence</h3>



                            <p>

                                Choose a photo or video related to the incident.

                            </p>



                            <input

                                type="file"

                                name="incident_media"

                                id="incident_media"

                                class="form-control"

                                accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"

                            >



                            <small>

                                JPG, PNG, WEBP, MP4, WEBM. Maximum 10 MB.

                            </small>



                            <p id="fileName" class="file-name"></p>



                        </div>



                    </div>





                    <!-- NOTICE -->

                    <div class="report-disclaimer">



                        <strong>Before submitting</strong>



                        <p>

                            Please ensure that the information you provide

                            is accurate. Your report will initially be marked

                            as Pending until reviewed by authorized personnel.

                        </p>



                        <p>

                            For immediate emergencies, contact the appropriate

                            emergency services directly.

                        </p>



                    </div>





                    <div class="wizard-actions"><button type="button" class="btn btn-light-outline" data-wizard-back>Back</button><button type="button" class="btn btn-green" data-wizard-next>Review Report <span aria-hidden="true">→</span></button></div>
                    </div>

                    <div class="wizard-panel" data-wizard-panel="3" <?= (($_GET['embedded'] ?? '') === '1') ? 'hidden' : '' ?>>
                        <div class="wizard-panel-heading"><span class="wizard-heading-icon">04</span><div><h3>Review &amp; Submit</h3><p>Check your information before sending the report.</p></div></div>
                        <div class="wizard-review-card" id="wizardReviewSummary"></div>

                    <!-- BUTTONS -->

                    <div class="form-actions">



                        <a href="dashboard.php"

                           class="btn btn-light-outline">

                            Cancel

                        </a>



                        <button type="button" class="btn btn-light-outline" data-wizard-back>Back</button>

                        <button type="submit"

                                class="btn btn-green">



                            Submit Incident Report →



                        </button>



                    </div>
                    </div>



                </form>



            </div>





            <!-- SIDE INFORMATION -->

            <aside class="report-side-card">



                <div class="side-icon">i</div>

                <h3>Reporting Guidelines</h3>

                <p>
                    Help us respond appropriately by providing accurate,
                    complete, and truthful information.
                </p>

                <div class="guideline-item">
                    <strong>01. Be Honest and Accurate</strong>
                    <p>
                        Report only what you witnessed or reliably know.
                        Do not guess, exaggerate, or share rumors as facts.
                        If a detail is uncertain, say so.
                    </p>
                </div>

                <div class="guideline-item">
                    <strong>02. Give the Correct Time and Location</strong>
                    <p>
                        Enter when and where the incident happened. Include
                        the barangay or a nearby landmark, and check that
                        the map pin marks the actual incident location.
                    </p>
                </div>

                <div class="guideline-item">
                    <strong>03. Describe the Incident Clearly</strong>
                    <p>
                        Explain what happened, what you observed, and any
                        current danger or assistance needed. Include relevant
                        details about people, vehicles, or damage when known.
                    </p>
                </div>

                <div class="guideline-item">
                    <strong>04. Attach Relevant Evidence</strong>
                    <p>
                        Add clear, genuine photos or videos when available.
                        Do not alter or stage evidence, and never put yourself
                        at risk to collect it.
                    </p>
                </div>

                <div class="guideline-item">
                    <strong>05. Review Before Submitting</strong>
                    <p>
                        Check your details, avoid duplicate reports, and save
                        your reference number to monitor updates or respond
                        to follow-up questions.
                    </p>
                </div>

                <div class="guideline-item guideline-important">
                    <strong>Emergency Reminder</strong>
                    <p>
                        For immediate danger or urgent medical, fire, or police
                        assistance, contact the appropriate emergency service
                        or local authorities directly. Do not rely only on this
                        online report.
                    </p>
                </div>

            </aside>



        </div>



    </div>



</section>





<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>



<script>


// Restrict the date/time picker to the last 24 hours (Asia/Manila server validation remains authoritative).
(function () {
    const dateInput = document.getElementById("incident_date");
    const timeInput = document.getElementById("incident_time");
    if (!dateInput || !timeInput) return;

    function localDateText(date) {
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
    }
    function validateIncidentDateTime() {
        const now = new Date();
        const earliest = new Date(now.getTime() - 24 * 60 * 60 * 1000);
        dateInput.min = localDateText(earliest);
        dateInput.max = localDateText(now);
        const parsed = dateInput.value && timeInput.value
            ? new Date(`${dateInput.value}T${timeInput.value}:00`)
            : null;
        let message = "";
        if (parsed && Number.isFinite(parsed.getTime())) {
            if (parsed > now) message = "Future incident times are not allowed.";
            else if (parsed < earliest) message = "Only incidents that happened within the last 24 hours can be reported.";
        }
        dateInput.setCustomValidity(message);
        timeInput.setCustomValidity(message);
    }
    dateInput.addEventListener("input", validateIncidentDateTime);
    dateInput.addEventListener("change", validateIncidentDateTime);
    timeInput.addEventListener("input", validateIncidentDateTime);
    timeInput.addEventListener("change", validateIncidentDateTime);
    validateIncidentDateTime();
})();

document.addEventListener("DOMContentLoaded", function () {



    const modal = document.getElementById("locationModal");



    const openButton = document.getElementById("openLocationPicker");

    const closeButton = document.getElementById("closeLocationPicker");

    const cancelButton = document.getElementById("cancelLocation");



    const currentButton = document.getElementById("useCurrentLocation");

    const searchButton = document.getElementById("searchLocation");

    const confirmButton = document.getElementById("confirmLocation");



    const searchInput = document.getElementById("locationSearch");

    const searchResults = document.getElementById("searchResults");



    const selectedAddress = document.getElementById("mapSelectedAddress");

    const coordinatesText = document.getElementById("mapCoordinates");



    const locationInput = document.getElementById("location");

    const latitudeInput = document.getElementById("latitude");

    const longitudeInput = document.getElementById("longitude");



    const selectedTitle = document.getElementById("selectedLocationTitle");

    const selectedDescription = document.getElementById("selectedLocationAddress");



    // Approximate center of Lemery, Batangas.

    const lemeryCenter = [13.88, 120.91];



    let map = null;

    let marker = null;



    let selectedPosition = null;

    let selectedAddressValue = "";



    let locationRequest = 0;





    // OPEN MAP



    function openMap() {



        modal.classList.add("show");

        document.body.classList.add("location-modal-open");



        if (!map) {



            map = L.map("incidentMap").setView(lemeryCenter, 14);



            L.tileLayer(

                "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",

                {

                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',

                    maxZoom: 19

                }

            ).addTo(map);



            map.on("click", function (event) {



                setMarker(

                    event.latlng.lat,

                    event.latlng.lng

                );



            });



        }



        setTimeout(function () {
            map.invalidateSize();
        }, 250);



        searchInput.focus();



    }





    // CLOSE MAP



    function closeMap() {



        modal.classList.remove("show");



        document.body.classList.remove("location-modal-open");



        searchResults.innerHTML = "";



    }





    openButton.addEventListener("click", openMap);



    closeButton.addEventListener("click", closeMap);



    cancelButton.addEventListener("click", closeMap);





    modal.addEventListener("click", function (event) {



        if (event.target === modal && new URLSearchParams(window.location.search).get('embedded') !== '1') {

            closeMap();

        }



    });



    // In the dashboard's embedded, scroll-based form the location picker is
    // displayed inline. Initialize Leaflet directly; it must not wait for the
    // old standalone modal's Open button (which is intentionally hidden).
    const isEmbeddedReport = new URLSearchParams(window.location.search).get('embedded') === '1';
    function initializeInlineMap() {
        if (!isEmbeddedReport || map || !document.getElementById('incidentMap') || typeof L === 'undefined') return;
        map = L.map('incidentMap').setView(lemeryCenter, 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19
        }).addTo(map);
        map.on('click', function (event) {
            setMarker(event.latlng.lat, event.latlng.lng);
        });
        // Leaflet needs a size refresh after the dashboard modal and its
        // scrollable panels have completed layout.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                map.invalidateSize(true);
                map.setView(lemeryCenter, 14);
            });
        });
        setTimeout(function () { if (map) map.invalidateSize(true); }, 500);
    }

    if (isEmbeddedReport) {
        initializeInlineMap();
        window.addEventListener('resize', function () {
            if (map) setTimeout(function () { map.invalidateSize(true); }, 120);
        });
    }


    // ADDRESS FORMATTER



    function formatAddress(properties) {



        const parts = [

            properties.name,

            properties.street,

            properties.district,

            properties.city,

            properties.county,

            properties.state

        ];



        return [...new Set(parts.filter(Boolean))].join(", ")

            || "Selected map location";



    }





    // REVERSE GEOCODING



    async function getAddress(lat, lng) {



        const requestId = ++locationRequest;



        selectedAddress.textContent = "Finding address...";



        try {



            const url =

                "https://photon.komoot.io/reverse?lat=" +

                encodeURIComponent(lat) +

                "&lon=" +

                encodeURIComponent(lng);



            const response = await fetch(url);



            if (!response.ok) {

                throw new Error("Address lookup failed.");

            }



            const data = await response.json();



            if (requestId !== locationRequest) return;



            const feature = data.features?.[0];



            const address = feature

                ? formatAddress(feature.properties)

                : "Selected map location";



            selectedAddressValue = address;



            selectedAddress.textContent = address;



            confirmButton.disabled = false;



            coordinatesText.textContent =

                "Latitude: " + lat.toFixed(7) +

                " | Longitude: " + lng.toFixed(7);



        } catch (error) {



            if (requestId !== locationRequest) return;



            selectedAddressValue = "";



            confirmButton.disabled = true;



            selectedAddress.textContent =

                "Address unavailable. Please try another location.";



            coordinatesText.textContent =

                "Coordinates: " + lat.toFixed(7) +

                ", " + lng.toFixed(7);



        }



    }





    // SET OR MOVE MARKER



    function setMarker(lat, lng) {



        selectedPosition = {

            lat: lat,

            lng: lng

        };



        if (!marker) {



            marker = L.marker([lat, lng], {

                draggable: true

            }).addTo(map);



            marker.on("dragend", function () {



                const position = marker.getLatLng();



                setMarker(position.lat, position.lng);



            });



        } else {



            marker.setLatLng([lat, lng]);



        }



        map.setView([lat, lng], 17);



        confirmButton.disabled = true;



        getAddress(lat, lng);



    }





    // LOCATION SEARCH WITH LIVE SUGGESTIONS

    let searchDebounceTimer = null;
    let activeSearchController = null;
    let latestSearchRequest = 0;

    function showSearchMessage(message) {
        searchResults.innerHTML = "";
        const paragraph = document.createElement("p");
        paragraph.className = "location-search-message";
        paragraph.textContent = message;
        searchResults.appendChild(paragraph);
        searchResults.classList.add("has-results");
    }

    function hideSearchResults() {
        searchResults.innerHTML = "";
        searchResults.classList.remove("has-results");
    }

    async function searchForLocation(showEmptyMessage = true) {
        const query = searchInput.value.trim();

        if (query.length < 2) {
            if (showEmptyMessage && query.length === 0) {
                showSearchMessage("Please enter at least 2 characters to search.");
            } else {
                hideSearchResults();
            }
            return;
        }

        if (activeSearchController) {
            activeSearchController.abort();
        }

        const controller = new AbortController();
        activeSearchController = controller;
        const requestId = ++latestSearchRequest;

        showSearchMessage("Finding matching locations...");
        searchButton.disabled = true;

        try {
            const url =
                "https://photon.komoot.io/api/?q=" +
                encodeURIComponent(query + ", Lemery, Batangas, Philippines") +
                "&limit=6";

            const response = await fetch(url, { signal: controller.signal });
            if (!response.ok) throw new Error("Search failed.");

            const data = await response.json();
            if (requestId !== latestSearchRequest) return;

            hideSearchResults();

            if (!data.features || data.features.length === 0) {
                showSearchMessage("No matching locations found. Try another search.");
                return;
            }

            data.features.forEach(function (feature) {
                const properties = feature.properties || {};
                const coordinates = feature.geometry.coordinates;
                const lng = coordinates[0];
                const lat = coordinates[1];

                const result = document.createElement("button");
                result.type = "button";
                result.className = "location-search-result";
                result.textContent = formatAddress(properties);

                result.addEventListener("click", function () {
                    setMarker(lat, lng);
                    searchInput.value = result.textContent;
                    hideSearchResults();
                });

                searchResults.appendChild(result);
            });

            searchResults.classList.add("has-results");
        } catch (error) {
            if (error.name === "AbortError") return;
            if (requestId === latestSearchRequest) {
                showSearchMessage("Unable to search right now. Please try again.");
            }
        } finally {
            if (requestId === latestSearchRequest) {
                searchButton.disabled = false;
            }
        }
    }

    function scheduleLocationSuggestions() {
        clearTimeout(searchDebounceTimer);

        if (activeSearchController) {
            activeSearchController.abort();
        }

        if (searchInput.value.trim().length < 2) {
            hideSearchResults();
            return;
        }

        searchDebounceTimer = setTimeout(function () {
            searchForLocation(false);
        }, 350);
    }







    searchInput.addEventListener("input", scheduleLocationSuggestions);

    searchInput.addEventListener("keydown", function (event) {
        if (event.key === "Enter") {
            event.preventDefault();
            clearTimeout(searchDebounceTimer);
            searchForLocation(true);
        } else if (event.key === "Escape") {
            hideSearchResults();
        }
    });

    document.addEventListener("click", function (event) {
        if (!searchResults.contains(event.target) && event.target !== searchInput) {
            hideSearchResults();
        }
    });

    searchButton.addEventListener("click", function () {
        clearTimeout(searchDebounceTimer);
        searchForLocation(true);
    });











// USE CURRENT LOCATION

currentButton.addEventListener("click", function () {



    if (!navigator.geolocation) {

        alert("Your browser does not support location detection.");

        return;

    }



    currentButton.disabled = true;

    currentButton.textContent = "Detecting your location...";



    navigator.geolocation.getCurrentPosition(



        function (position) {



            const lat = position.coords.latitude;

            const lng = position.coords.longitude;

            const accuracy = Math.round(position.coords.accuracy);



            setMarker(lat, lng);



            coordinatesText.textContent =

                "Latitude: " + lat.toFixed(7) +

                " | Longitude: " + lng.toFixed(7) +

                " | Accuracy: approximately " + accuracy + " meters";



            currentButton.disabled = false;

            currentButton.textContent = "◎ Use My Current Location";



            if (accuracy > 100) {

                alert(

                    "Your location was detected, but accuracy is approximately " +

                    accuracy +

                    " meters. Please adjust the marker to the exact location."

                );

            }



        },



        function (error) {



            let message = "Unable to detect your location.";



            if (error.code === error.PERMISSION_DENIED) {

                message = "Location permission was denied. Please allow location access in Chrome.";

            } else if (error.code === error.POSITION_UNAVAILABLE) {

                message = "Your device could not determine your location.";

            } else if (error.code === error.TIMEOUT) {

                message = "Location detection timed out. Please try again.";

            }



            alert(message);



            currentButton.disabled = false;

            currentButton.textContent = "◎ Use My Current Location";



        },



        {

            enableHighAccuracy: true,

            timeout: 30000,

            maximumAge: 0

        }



    );



});







    // CONFIRM SELECTED LOCATION



    confirmButton.addEventListener("click", function () {



        if (!selectedPosition || !selectedAddressValue) {



            alert("Please select a location with an available address.");



            return;



        }



        locationInput.value = selectedAddressValue;



        latitudeInput.value =

            selectedPosition.lat.toFixed(7);



        longitudeInput.value =

            selectedPosition.lng.toFixed(7);



        selectedTitle.textContent = "Location confirmed";



        selectedDescription.textContent =

            selectedAddressValue;



        openButton.textContent = "Change Location";



        closeMap();



    });





    // ENABLE CONFIRM AFTER ADDRESS LOOKUP



    const originalGetAddress = getAddress;



});

</script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const form = document.querySelector(".incident-form");
    if (!form) return;
    const description = document.getElementById("description");
    const dateInput = document.getElementById("incident_date");
    const timeInput = document.getElementById("incident_time");
    const fileInput = document.getElementById("incident_media");
    const locationInput = document.getElementById("location");
    const latitudeInput = document.getElementById("latitude");
    const longitudeInput = document.getElementById("longitude");
    const locationButton = document.getElementById("openLocationPicker");

    function validateLength(input, min, max, label) {
        if (!input) return;
        const length = input.value.trim().length;
        input.setCustomValidity(length < min ? label + " must contain at least " + min + " characters." :
            length > max ? label + " must not exceed " + max + " characters." : "");
    }

    description?.addEventListener("input", () => validateLength(description, 10, 5000, "Incident description"));
    fileInput?.addEventListener("change", function () {
        fileInput.setCustomValidity("");
        const file = fileInput.files[0];
        if (!file) return;
        const types = ["image/jpeg", "image/png", "image/webp", "video/mp4", "video/webm"];
        if (!types.includes(file.type)) fileInput.setCustomValidity("Only JPG, PNG, WEBP, MP4, and WEBM files are allowed.");
        else if (file.size <= 0 || file.size > 10 * 1024 * 1024) fileInput.setCustomValidity("The selected file must be 10 MB or smaller.");
    });

    form.addEventListener("submit", function (event) {
        validateLength(description, 10, 5000, "Incident description");
        dateInput?.dispatchEvent(new Event("change"));

        const lat = Number(latitudeInput?.value);
        const lng = Number(longitudeInput?.value);
        const validLocation = Boolean(locationInput?.value.trim()) && latitudeInput?.value !== "" &&
            longitudeInput?.value !== "" && Number.isFinite(lat) && Number.isFinite(lng) &&
            lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
        if (!validLocation) {
            event.preventDefault();
            alert("Please select and confirm the actual incident location on the map before submitting.");
            locationButton?.focus();
            return;
        }

        if (fileInput?.files.length) {
            const file = fileInput.files[0];
            const types = ["image/jpeg", "image/png", "image/webp", "video/mp4", "video/webm"];
            if (!types.includes(file.type) || file.size <= 0 || file.size > 10 * 1024 * 1024) {
                event.preventDefault();
                fileInput.reportValidity();
            }
        }
    });
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const embedded = new URLSearchParams(window.location.search).get('embedded') === '1';
    if (!embedded) return;

    const form = document.querySelector('.incident-form');
    if (!form) return;

    const panels = Array.from(form.querySelectorAll('[data-wizard-panel]'));
    const indicators = Array.from(form.querySelectorAll('[data-step-indicator]'));
    const progressLines = Array.from(form.querySelectorAll('.wizard-progress-line'));
    const review = document.getElementById('wizardReviewSummary');
    const locationInput = document.getElementById('location');
    if (!panels.length) return;

    // All stages stay in the same form and remain enabled while the resident scrolls.
    panels.forEach(panel => {
        panel.hidden = false;
        panel.removeAttribute('hidden');
        panel.querySelectorAll('input, select, textarea, button').forEach(control => {
            control.disabled = false;
        });
    });

    let activeStep = 0;
    function setActiveStep(index) {
        const next = Math.max(0, Math.min(panels.length - 1, index));
        if (next === activeStep && indicators[next]?.classList.contains('is-active')) return;
        activeStep = next;
        indicators.forEach((item, i) => {
            item.classList.toggle('is-active', i === activeStep);
            item.classList.toggle('is-complete', i < activeStep);
        });
        progressLines.forEach((line, i) => line.classList.toggle('is-complete', i < activeStep));
        if (activeStep === panels.length - 1) buildReview();
    }

    function buildReview() {
        if (!review) return;
        const val = id => (document.getElementById(id)?.value || '').trim();
        const category = document.getElementById('incident_type');
        const categoryText = category?.selectedOptions[0]?.textContent?.trim() || 'Not selected';
        const file = document.getElementById('incident_media')?.files?.[0]?.name || 'No attachment';
        const rows = [
            ['Category', categoryText],
            ['Date', val('incident_date')],
            ['Time', val('incident_time')],
            ['Location', val('location') || 'Not selected'],
            ['Description', val('description')],
            ['Attachment', file]
        ];
        review.innerHTML = rows.map(([label]) => `<div class="wizard-review-row"><strong>${label}</strong><span></span></div>`).join('');
        review.querySelectorAll('.wizard-review-row span').forEach((node, i) => {
            node.textContent = rows[i][1] || '—';
        });
    }

    // Determine the current stage from the panel nearest the upper reading area.
    function updateProgressFromScroll() {
        const marker = Math.max(120, Math.min(260, window.innerHeight * 0.28));
        let bestIndex = 0;
        let bestDistance = Infinity;
        panels.forEach((panel, index) => {
            const rect = panel.getBoundingClientRect();
            const distance = rect.top <= marker && rect.bottom > marker
                ? 0
                : Math.min(Math.abs(rect.top - marker), Math.abs(rect.bottom - marker));
            if (distance < bestDistance) {
                bestDistance = distance;
                bestIndex = index;
            }
        });
        setActiveStep(bestIndex);
    }

    let scrollQueued = false;
    window.addEventListener('scroll', function () {
        if (scrollQueued) return;
        scrollQueued = true;
        window.requestAnimationFrame(function () {
            updateProgressFromScroll();
            scrollQueued = false;
        });
    }, { passive: true });
    window.addEventListener('resize', updateProgressFromScroll);

    // Keep the review preview current when the resident edits earlier fields.
    form.addEventListener('input', function () {
        if (activeStep === panels.length - 1) buildReview();
    });
    form.addEventListener('change', function () {
        if (activeStep === panels.length - 1) buildReview();
    });

    // Validate location explicitly; normal required-field validation handles the other inputs.
    form.addEventListener('submit', function (event) {
        const lat = Number(document.getElementById('latitude')?.value);
        const lng = Number(document.getElementById('longitude')?.value);
        const validLocation = Boolean(locationInput?.value.trim()) &&
            Number.isFinite(lat) && Number.isFinite(lng) &&
            lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
        if (!validLocation) {
            event.preventDefault();
            const locationPanel = panels[1];
            locationPanel?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            setActiveStep(1);
            alert('Please select and confirm the actual incident location on the map.');
            document.getElementById('openLocationPicker')?.focus({ preventScroll: true });
            return;
        }
        // Ensure every stage's controls are enabled so all values reach the existing PHP handler.
        panels.forEach(panel => panel.querySelectorAll('input, select, textarea, button').forEach(control => {
            control.disabled = false;
        }));
    }, true);

    setActiveStep(0);
    updateProgressFromScroll();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>


