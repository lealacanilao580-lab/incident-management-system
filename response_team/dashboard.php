<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_login();
if (($_SESSION['user']['role'] ?? '') !== 'response_team' || empty($_SESSION['user']['response_team_id'])) { http_response_code(403); exit('Access denied.'); }

$teamId = (int)$_SESSION['user']['response_team_id'];
$userId = (int)$_SESSION['user']['id'];

$allowed = ['Acknowledged','On the Way','Responding','Completed'];
$steps   = ['Assigned','Acknowledged','On the Way','Responding','Completed'];
$order   = array_flip($steps);
$errors  = [];

/* ---------------- Handle status update ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Your session expired. Refresh and try again.';
    } else {
        $assignmentId = filter_var($_POST['assignment_id'] ?? '', FILTER_VALIDATE_INT);
        $newStatus    = $_POST['status'] ?? '';
        $remarks      = trim($_POST['remarks'] ?? '');

        if (!$assignmentId || !in_array($newStatus, $allowed, true)) {
            $errors[] = 'Invalid status update.';
        } elseif (strlen($remarks) > 3000) {
            $errors[] = 'Remarks cannot exceed 3,000 characters.';
        } else {
            try {
                $pdo->beginTransaction();
                $q = $pdo->prepare("SELECT a.id,a.assignment_status,a.incident_id,i.report_code,i.incident_type,i.location
                                    FROM incident_assignments a INNER JOIN incidents i ON i.id=a.incident_id
                                    WHERE a.id=? AND a.team_id=? FOR UPDATE");
                $q->execute([$assignmentId, $teamId]);
                $a = $q->fetch(PDO::FETCH_ASSOC);

                if (!$a) throw new RuntimeException('This assignment is not available to your team.');
                if (in_array($a['assignment_status'], ['Completed','Cancelled'], true)) throw new RuntimeException('This assignment is already closed.');

                $prev = $a['assignment_status'];
                if (($order[$newStatus] ?? 0) < ($order[$prev] ?? 0)) throw new RuntimeException('A status cannot be moved backwards.');

                $completedAt = $newStatus === 'Completed' ? date('Y-m-d H:i:s') : null;
                $q = $pdo->prepare('UPDATE incident_assignments SET assignment_status=?,completed_at=? WHERE id=? AND team_id=?');
                $q->execute([$newStatus, $completedAt, $assignmentId, $teamId]);

                $q = $pdo->prepare('INSERT INTO assignment_status_history (assignment_id,changed_by,previous_status,new_status,remarks) VALUES (?,?,?,?,?)');
                $q->execute([$assignmentId, $userId, $prev, $newStatus, $remarks !== '' ? $remarks : 'Updated by response team.']);

                $incidentStatus = in_array($newStatus, ['On the Way','Responding'], true) ? 'Ongoing' : ($newStatus === 'Completed' ? 'Resolved' : 'Assigned');
                if ($newStatus === 'Completed') {
                    $active = $pdo->prepare("SELECT COUNT(*) FROM incident_assignments WHERE incident_id=? AND assignment_status IN ('Assigned','Acknowledged','On the Way','Responding')");
                    $active->execute([$a['incident_id']]);
                    if ((int)$active->fetchColumn() > 0) $incidentStatus = 'Ongoing';
                }
                $pdo->prepare('UPDATE incidents SET status=? WHERE id=?')->execute([$incidentStatus, $a['incident_id']]);

                $q = $pdo->prepare('SELECT user_id FROM incidents WHERE id=?');
                $q->execute([$a['incident_id']]);
                $residentId = (int)$q->fetchColumn();

                $msg = "Your assigned response team updated incident {$a['report_code']} to {$newStatus}.";

                $q = $pdo->prepare('SELECT team_name FROM response_teams WHERE id=?');
                $q->execute([$teamId]);
                $teamName = (string)$q->fetchColumn();
                if ($residentId <= 0) {
                    error_log("Team status update: incident {$a['report_code']} has no resident user_id, resident NOT notified.");
                } elseif (!createNotification($pdo, $residentId, (int)$a['incident_id'], 'Assignment Status Updated', 'Incident Response Update', $msg)) {
                    error_log("Team status update: createNotification FAILED for resident {$residentId}, incident {$a['report_code']} (see 'Notification creation failed' line above).");
                }
                logActivity($pdo, $userId, 'Team Assignment Status Updated', "Team account updated {$a['report_code']} from {$prev} to {$newStatus}.", 'Incident Assignment', $assignmentId);

                $pdo->commit();

                // Alert the response-team Telegram group (only after a successful commit).
                try {
                    telegram_queue_status_update_alert($pdo, [
                        'incident_id'     => (int)$a['incident_id'],
                        'report_code'     => $a['report_code'],
                        'incident_type'   => $a['incident_type'],
                        'location'        => $a['location'],
                        'team_name'       => $teamName,
                        'previous_status' => $prev,
                        'new_status'      => $newStatus,
                        'remarks'         => $remarks,
                    ]);
                } catch (Throwable $tgEx) {
                    error_log('Team status Telegram group alert failed: ' . $tgEx->getMessage());
                }

                header('Location: dashboard.php?updated=1');
                exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Unable to save the update. Please try again.';
                error_log('Response team update: ' . $ex->getMessage());
            }
        }
    }
}

/* ---------------- Load data ---------------- */
$q = $pdo->prepare("SELECT a.id,a.assignment_status,a.instructions,a.assigned_at,a.completed_at,
                           i.report_code,i.incident_type,i.location,i.description,i.incident_date
                    FROM incident_assignments a INNER JOIN incidents i ON i.id=a.incident_id
                    WHERE a.team_id=?
                    ORDER BY CASE WHEN a.assignment_status IN ('Completed','Cancelled') THEN 1 ELSE 0 END, a.assigned_at DESC");
$q->execute([$teamId]);
$assignments = $q->fetchAll(PDO::FETCH_ASSOC);

$q = $pdo->prepare('SELECT team_name,team_category FROM response_teams WHERE id=?');
$q->execute([$teamId]);
$team = $q->fetch(PDO::FETCH_ASSOC);

/* Status history per assignment (timestamp column name is detected automatically) */
$history = [];
if ($assignments) {
    try {
        $ids = array_map(fn($r) => (int)$r['id'], $assignments);
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $q = $pdo->prepare("SELECT * FROM assignment_status_history WHERE assignment_id IN ($in) ORDER BY id DESC");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $h) $history[(int)$h['assignment_id']][] = $h;
    } catch (Throwable $ex) { error_log('History load: ' . $ex->getMessage()); }
}

/* Summary counts */
$counts = ['new' => 0, 'progress' => 0, 'active' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($assignments as $r) {
    $s = $r['assignment_status'];
    if ($s === 'Completed') $counts['completed']++;
    elseif ($s === 'Cancelled') $counts['cancelled']++;
    else {
        $counts['active']++;
        if ($s === 'Assigned') $counts['new']++;
        if (in_array($s, ['On the Way','Responding'], true)) $counts['progress']++;
    }
}
$fmt = function ($v) { $t = $v ? strtotime($v) : false; return $t ? date('M j, Y · g:i A', $t) : '—'; };
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Response Team Portal</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root{--green:#245c35;--green-dark:#19482a;--green-bright:#24784c;--green-soft:#e9f3eb;--ink:#20352a;--muted:#718078;--line:#e3ebe5;--page:#f5f8f5;--gold:#edcf4b}
*{box-sizing:border-box}
body{margin:0;background:var(--page);color:var(--ink);font-family:Arial,Helvetica,sans-serif;font-size:15px}
.portal-header{position:sticky;top:0;z-index:1030;background:rgba(255,255,255,.97);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);border-bottom:1px solid var(--line);box-shadow:0 2px 12px rgba(24,66,39,.045);transition:box-shadow .2s ease}
.portal-header.is-scrolled{box-shadow:0 6px 22px rgba(24,66,39,.12)}
.ic{width:1em;height:1em;flex:0 0 auto;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;vertical-align:-.125em}
.header-inner{max-width:1380px;margin:0 auto;min-height:92px;padding:16px 28px;display:flex;align-items:center;justify-content:space-between;gap:20px}
.brand{display:flex;align-items:center;gap:16px;min-width:0}
.brand img{width:48px;height:48px;object-fit:contain;flex:0 0 auto}
.brand-kicker{font-size:12px;font-weight:700;letter-spacing:1.25px;color:var(--green);text-transform:uppercase;margin-bottom:4px}
.brand-title{font-size:19px;font-weight:700;line-height:1.25;color:var(--green-dark);margin:0}
.brand-subtitle{font-size:12px;color:var(--muted);margin-top:4px}
.header-actions{display:flex;align-items:center;gap:10px;flex-shrink:0}
.btn-portal{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--green);color:var(--green);background:#fff;border-radius:8px;padding:9px 14px;font-weight:700;text-decoration:none;transition:.15s ease}
.btn-portal .ic{font-size:16px}
.btn-portal:hover{background:var(--green);color:#fff}
.page-wrap{max-width:1380px;margin:0 auto;padding:32px 28px 48px}
.page-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;margin-bottom:22px;padding-bottom:18px;border-bottom:1px solid var(--line)}
.eyebrow{font-size:11px;letter-spacing:1.5px;text-transform:uppercase;font-weight:800;color:var(--green-bright);margin-bottom:7px}
.page-heading h1{font-size:30px;line-height:1.2;font-weight:700;margin:0 0 7px;color:var(--green-dark)}
.page-heading p{margin:0;color:var(--muted);font-size:15px}
.status-pill{display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;border-radius:999px;background:var(--green-soft);color:var(--green-dark);font-size:12px;font-weight:800;padding:7px 11px}
.status-pill.is-new{background:#e8f0ff;color:#2450a3}
.status-pill.is-active{background:#fff5d8;color:#805b00}
.status-pill.is-closed{background:#e9f3eb;color:#21613a}
.status-pill.is-cancelled{background:#fcebea;color:#a3332c}
.alert{border-radius:10px}

/* Stat cards */
.stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:22px}
.stat-card{background:#fff;border:1px solid var(--line);border-radius:13px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 3px 12px rgba(28,67,42,.035)}
.stat-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex:0 0 44px;font-size:22px;background:var(--green-soft);color:var(--green)}
.stat-card.is-new .stat-icon{background:#e8f0ff;color:#2450a3}
.stat-card.is-progress .stat-icon{background:#fff5d8;color:#805b00}
.stat-num{font-size:26px;font-weight:800;line-height:1;color:var(--green-dark)}
.stat-label{font-size:12px;color:var(--muted);margin-top:4px;font-weight:700}

/* New assignment banner */
.new-banner .ic{font-size:20px}
.new-banner{display:flex;align-items:center;gap:12px;background:#e8f0ff;border:1px solid #c9d9fb;color:#1f3f82;border-radius:12px;padding:13px 16px;margin-bottom:18px;font-size:14px}
.new-banner strong{font-weight:800}

/* Toolbar */
.section-title{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:var(--green-bright);margin:0 0 12px}
.section-title .ic{font-size:15px}
.section-gap{margin-top:26px}
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:18px;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:13px;padding:12px 14px}
.filter-tabs{display:flex;gap:8px;flex-wrap:wrap}
.filter-tab{border:1px solid var(--line);background:#fff;color:#3d5145;border-radius:999px;padding:8px 14px;font-size:13px;font-weight:700;cursor:pointer;transition:.15s ease}
.filter-tab .n{display:inline-block;min-width:20px;margin-left:6px;padding:1px 6px;border-radius:999px;background:var(--green-soft);color:var(--green-dark);font-size:11px}
.filter-tab:hover{border-color:#b9d3c0}
.filter-tab.is-on{background:var(--green);border-color:var(--green);color:#fff}
.filter-tab.is-on .n{background:rgba(255,255,255,.2);color:#fff}
.search-box{position:relative;width:min(320px,100%)}
.search-box .ic{position:absolute;left:12px;top:50%;margin-top:-8px;font-size:16px;color:var(--muted);pointer-events:none}
.search-box input{border:1px solid #dce7de;border-radius:10px;padding:9px 13px 9px 36px;font-size:14px;width:100%;background:#fff}
.search-box input:focus{outline:none;border-color:#6ca782;box-shadow:0 0 0 .2rem rgba(36,120,76,.12)}

/* Cards */
.incident-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
.incident-card{height:100%;background:#fff;border:1px solid var(--line);border-radius:13px;padding:20px 22px;box-shadow:0 3px 12px rgba(28,67,42,.035);display:flex;flex-direction:column;min-width:0}
.incident-card.is-new-card{border-color:#b9ccf4;box-shadow:0 0 0 3px rgba(36,80,163,.08)}
.incident-card[hidden]{display:none}
.incident-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding-bottom:15px;border-bottom:1px solid var(--line)}
.ref-label{font-size:11px;font-weight:800;letter-spacing:1px;color:var(--muted);text-transform:uppercase;margin-bottom:4px}
.ref-code{font-size:15px;font-weight:800;color:var(--green-dark);overflow-wrap:anywhere}
.incident-body{padding:15px 0 13px}
.incident-type{font-size:19px;font-weight:700;color:#183c29;margin:0 0 12px;line-height:1.3}
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 14px}
.info-item{display:flex;gap:11px;align-items:flex-start;background:var(--page);border:1px solid var(--line);border-radius:10px;padding:10px 12px;min-width:0}
.info-wide{grid-column:1 / -1}
.info-ic{width:32px;height:32px;border-radius:9px;background:var(--green-soft);color:var(--green);display:flex;align-items:center;justify-content:center;flex:0 0 32px;font-size:16px}
.info-label{font-size:10.5px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:var(--muted);margin-bottom:2px}
.info-value{font-size:13.5px;font-weight:600;color:#263e30;line-height:1.45;overflow-wrap:anywhere}
.map-link{display:inline-flex;align-items:center;gap:4px;margin-left:8px;font-size:12px;font-weight:800;color:var(--green-bright);text-decoration:none;white-space:nowrap}
.map-link:hover{text-decoration:underline}
.map-link .ic{font-size:12px}
.note-block{border-radius:10px;padding:11px 13px;margin:0 0 12px;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
.note-block .nb-title{display:flex;align-items:center;gap:7px;font-size:11px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;margin-bottom:5px}
.note-block .ic{font-size:14px}
.note-instructions{background:#fff8e4;border:1px solid #f1e2b3;color:#665321}
.note-desc{background:#fff;border:1px solid var(--line);color:#526158}
.note-desc .nb-title{color:var(--muted)}

/* Progress stepper */
.stepper{display:flex;align-items:flex-start;margin:4px 0 16px;padding:0;list-style:none}
.stepper li{flex:1;position:relative;text-align:center;font-size:10.5px;font-weight:700;color:#98a79d;line-height:1.3;padding-top:22px}
.stepper li::before{content:"";position:absolute;top:5px;left:50%;width:12px;height:12px;margin-left:-6px;border-radius:50%;background:#dfe8e1;border:2px solid #dfe8e1;z-index:1}
.stepper li::after{content:"";position:absolute;top:10px;left:-50%;width:100%;height:2px;background:#dfe8e1}
.stepper li:first-child::after{display:none}
.stepper li.done{color:var(--green)}
.stepper li.done::before{background:var(--green-bright);border-color:var(--green-bright)}
.stepper li.done::after{background:var(--green-bright)}
.stepper li.now{color:var(--green-dark)}
.stepper li.now::before{background:#fff;border-color:var(--green-bright);box-shadow:0 0 0 3px rgba(36,120,76,.18)}

/* History */
.history-toggle{display:inline-flex;align-items:center;gap:7px;background:none;border:0;padding:0;margin-top:4px;font-size:13px;font-weight:800;color:var(--green-bright);cursor:pointer}
.history-toggle:hover{text-decoration:underline}
.history-list{list-style:none;margin:10px 0 0;padding:0 0 0 14px;border-left:2px solid var(--line)}
.history-list li{position:relative;padding:0 0 12px 12px;font-size:13px;line-height:1.5;color:#44564b}
.history-list li::before{content:"";position:absolute;left:-20px;top:5px;width:8px;height:8px;border-radius:50%;background:var(--green-bright)}
.history-list .when{display:block;font-size:11.5px;color:var(--muted)}
.history-list .note{display:block;color:#6b7a70;font-style:italic}

.card-footer-area{margin-top:auto;padding-top:15px;border-top:1px solid var(--line)}
.form-label{font-size:13px;font-weight:700;color:#3d5145;margin-bottom:6px}
.form-select,.form-control{border-color:#dce7de;border-radius:8px;padding:10px 12px;color:#34473b;font-size:14px}
.form-select:focus,.form-control:focus{border-color:#6ca782;box-shadow:0 0 0 .2rem rgba(36,120,76,.12)}
.btn-submit{display:inline-flex;align-items:center;gap:8px;background:var(--green-bright);border:1px solid var(--green-bright);border-radius:8px;color:#fff;padding:10px 15px;font-weight:700;font-size:14px}
.btn-submit:hover{background:var(--green-dark);border-color:var(--green-dark);color:#fff}
.btn-submit:disabled{opacity:.65}
.closed-note{color:#23754a;font-weight:700;font-size:14px;margin:0}
.closed-note.is-cancelled{color:#a3332c}
.empty-state .ic{font-size:18px;margin-right:6px}
.empty-state{background:#fff;border:1px solid var(--line);border-radius:12px;padding:28px;color:var(--muted)}
#noResults{display:none;text-align:center}

/* Portal footer */
.portal-footer{border-top:1px solid var(--line);background:#fff;margin-top:8px}
.portal-footer-inner{max-width:1380px;margin:0 auto;padding:18px 28px;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;font-size:12.5px;color:var(--muted)}
.portal-footer strong{color:var(--green-dark)}
.portal-footer a{display:inline-flex;align-items:center;gap:5px;color:var(--green-bright);font-weight:800;text-decoration:none}

@media(max-width:991px){.stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.stat-grid{gap:10px}.stat-card{padding:13px}.stepper li{font-size:9.5px}}
@media(max-width:767px){.header-inner{min-height:68px;padding:10px 16px;gap:10px}.brand img{width:40px;height:40px}.brand-kicker,.brand-subtitle{display:none}.brand-title{font-size:16px}.btn-portal{padding:10px}.btn-portal .btn-label{display:none}.info-grid{grid-template-columns:1fr}.page-wrap{padding:24px 16px 36px}.page-heading{align-items:flex-start;flex-direction:column}.page-heading h1{font-size:25px}.incident-grid{grid-template-columns:1fr}.incident-card{padding:17px}.search-box{width:100%}.portal-footer-inner{padding:16px}}
@media(min-width:768px) and (max-width:1050px){.incident-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
  <symbol id="i-bell" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></symbol>
  <symbol id="i-nav" viewBox="0 0 24 24"><polygon points="3 11 22 2 13 21 11 13 3 11"/></symbol>
  <symbol id="i-clipboard" viewBox="0 0 24 24"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 12h6M9 16h6"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></symbol>
  <symbol id="i-pin" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></symbol>
  <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></symbol>
  <symbol id="i-ext" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14L21 3"/></symbol>
  <symbol id="i-history" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></symbol>
  <symbol id="i-key" viewBox="0 0 24 24"><circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3 21 2M16 7l3 3"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></symbol>
  <symbol id="i-file" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M16 13H8M16 17H8"/></symbol>
  <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></symbol>
  <symbol id="i-send" viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></symbol>
  <symbol id="i-inbox" viewBox="0 0 24 24"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></symbol>
  <symbol id="i-layers" viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></symbol>
</svg>
<header class="portal-header">
  <div class="header-inner">
    <div class="brand">
      <img src="../assets/images/lemery-seal.png" alt="Municipality of Lemery seal">
      <div>
        <div class="brand-kicker">Municipality of Lemery · Response Portal</div>
        <h1 class="brand-title"><?=e($team['team_name']??'Response Team')?></h1>
        <div class="brand-subtitle"><?=e($team['team_category']??'')?></div>
      </div>
    </div>
    <nav class="header-actions" aria-label="Account actions">
      <a class="btn-portal" href="change_password.php" title="Change Password"><svg class="ic"><use href="#i-key"/></svg><span class="btn-label">Change Password</span></a>
      <a class="btn-portal" href="../logout.php" title="Log Out"><svg class="ic"><use href="#i-logout"/></svg><span class="btn-label">Log Out</span></a>
    </nav>
  </div>
</header>

<main class="page-wrap">
  <section class="page-heading">
    <div>
      <div class="eyebrow">Response Management</div>
      <h1>Assigned Incidents</h1>
      <p>View your team's assignments and report response progress.</p>
    </div>
  </section>

  <?php if(isset($_GET['updated'])): ?>
    <div class="alert alert-success" role="status">Response status updated successfully.</div>
  <?php endif; ?>
  <?php foreach($errors as $err): ?>
    <div class="alert alert-danger" role="alert"><?=e($err)?></div>
  <?php endforeach; ?>

  <?php if(!$assignments): ?>
    <div class="empty-state"><svg class="ic"><use href="#i-inbox"/></svg>No incidents have been assigned to your team yet.</div>
  <?php else: ?>

    <!-- Summary -->
    <h2 class="section-title"><svg class="ic"><use href="#i-layers"/></svg>Overview</h2>
    <section class="stat-grid" aria-label="Assignment summary">
      <div class="stat-card is-new"><div class="stat-icon"><svg class="ic"><use href="#i-bell"/></svg></div><div><div class="stat-num"><?=$counts['new']?></div><div class="stat-label">Awaiting acknowledgment</div></div></div>
      <div class="stat-card is-progress"><div class="stat-icon"><svg class="ic"><use href="#i-nav"/></svg></div><div><div class="stat-num"><?=$counts['progress']?></div><div class="stat-label">Out in the field</div></div></div>
      <div class="stat-card"><div class="stat-icon"><svg class="ic"><use href="#i-clipboard"/></svg></div><div><div class="stat-num"><?=$counts['active']?></div><div class="stat-label">Active assignments</div></div></div>
      <div class="stat-card"><div class="stat-icon"><svg class="ic"><use href="#i-check"/></svg></div><div><div class="stat-num"><?=$counts['completed']?></div><div class="stat-label">Completed</div></div></div>
    </section>

    <?php if($counts['new']>0): ?>
      <div class="new-banner" role="status">
        <svg class="ic" aria-hidden="true"><use href="#i-bell"/></svg>
        <div><strong><?=$counts['new']?> new assignment<?=$counts['new']>1?'s':''?></strong> waiting for your team. Please acknowledge <?=$counts['new']>1?'them':'it'?> so the resident and admin know help is coming.</div>
      </div>
    <?php endif; ?>

    <h2 class="section-title section-gap"><svg class="ic"><use href="#i-clipboard"/></svg>Assignments</h2>
    <div class="toolbar">
      <div class="filter-tabs" role="tablist" aria-label="Filter assignments">
        <button type="button" class="filter-tab" data-filter="active">Active<span class="n"><?=$counts['active']?></span></button>
        <button type="button" class="filter-tab" data-filter="completed">Completed<span class="n"><?=$counts['completed']?></span></button>
        <?php if($counts['cancelled']>0): ?>
          <button type="button" class="filter-tab" data-filter="cancelled">Cancelled<span class="n"><?=$counts['cancelled']?></span></button>
        <?php endif; ?>
        <button type="button" class="filter-tab" data-filter="all">All<span class="n"><?=count($assignments)?></span></button>
      </div>
      <div class="search-box">
        <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
        <input type="search" id="searchInput" placeholder="Search reference, type or location…" aria-label="Search assignments">
      </div>
    </div>

    <section class="incident-grid" id="incidentGrid" aria-label="Assigned incidents">
      <?php foreach($assignments as $a): ?>
        <?php
          $st       = $a['assignment_status'];
          $isClosed = in_array($st, ['Completed','Cancelled'], true);
          $group    = $st==='Cancelled' ? 'cancelled' : ($st==='Completed' ? 'completed' : 'active');
          $pillCls  = $st==='Cancelled' ? 'is-cancelled' : ($st==='Completed' ? 'is-closed' : ($st==='Assigned' ? 'is-new' : 'is-active'));
          $curIdx   = $order[$st] ?? 0;
          $hist     = $history[(int)$a['id']] ?? [];
          $mapUrl   = 'https://www.google.com/maps/search/?api=1&query='.urlencode($a['location'].', Lemery, Batangas');
          $searchTx = strtolower($a['report_code'].' '.$a['incident_type'].' '.$a['location']);
        ?>
        <article class="incident-card <?=$st==='Assigned'?'is-new-card':''?>" data-group="<?=$group?>" data-search="<?=e($searchTx)?>">
          <div class="incident-top">
            <div>
              <div class="ref-label">Reference No.</div>
              <div class="ref-code"><?=e($a['report_code'])?></div>
            </div>
            <span class="status-pill <?=$pillCls?>"><?=$st==='Assigned'?'New · ':''?><?=e($st)?></span>
          </div>

          <div class="incident-body">
            <h2 class="incident-type"><?=e($a['incident_type'])?></h2>

            <?php if($st!=='Cancelled'): ?>
              <ol class="stepper" aria-label="Response progress">
                <?php foreach($steps as $i=>$label): ?>
                  <li class="<?=$i<$curIdx?'done':($i===$curIdx?'now':'')?>"><?=e($label)?></li>
                <?php endforeach; ?>
              </ol>
            <?php endif; ?>

            <div class="info-grid">
              <div class="info-item info-wide">
                <span class="info-ic"><svg class="ic"><use href="#i-pin"/></svg></span>
                <div>
                  <div class="info-label">Location</div>
                  <div class="info-value"><?=e($a['location'])?>
                    <a class="map-link" href="<?=e($mapUrl)?>" target="_blank" rel="noopener noreferrer">Open in Maps <svg class="ic"><use href="#i-ext"/></svg></a>
                  </div>
                </div>
              </div>
              <div class="info-item">
                <span class="info-ic"><svg class="ic"><use href="#i-calendar"/></svg></span>
                <div><div class="info-label">Incident date</div><div class="info-value"><?=e($fmt($a['incident_date']))?></div></div>
              </div>
              <div class="info-item">
                <span class="info-ic"><svg class="ic"><use href="#i-clock"/></svg></span>
                <div><div class="info-label">Assigned</div><div class="info-value"><?=e($fmt($a['assigned_at']))?></div></div>
              </div>
              <?php if($st==='Completed' && $a['completed_at']): ?>
              <div class="info-item info-wide">
                <span class="info-ic"><svg class="ic"><use href="#i-check"/></svg></span>
                <div><div class="info-label">Completed</div><div class="info-value"><?=e($fmt($a['completed_at']))?></div></div>
              </div>
              <?php endif; ?>
            </div>

            <?php if($a['instructions']): ?>
              <div class="note-block note-instructions">
                <div class="nb-title"><svg class="ic"><use href="#i-info"/></svg>Admin instructions</div>
                <?=nl2br(e($a['instructions']))?>
              </div>
            <?php endif; ?>
            <?php if($a['description']): ?>
              <div class="note-block note-desc">
                <div class="nb-title"><svg class="ic"><use href="#i-file"/></svg>Incident description</div>
                <?=nl2br(e($a['description']))?>
              </div>
            <?php endif; ?>

            <?php if($hist): ?>
              <button class="history-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#hist<?=(int)$a['id']?>" aria-expanded="false">
                <svg class="ic"><use href="#i-history"/></svg>View status history (<?=count($hist)?>)
              </button>
              <div class="collapse" id="hist<?=(int)$a['id']?>">
                <ul class="history-list">
                  <?php foreach($hist as $h): ?>
                    <li>
                      <strong><?=e($h['previous_status'])?> → <?=e($h['new_status'])?></strong>
                      <span class="when"><?=e($fmt($h['changed_at'] ?? $h['created_at'] ?? ''))?></span>
                      <?php if(!empty($h['remarks'])): ?><span class="note">“<?=e($h['remarks'])?>”</span><?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endif; ?>
          </div>

          <div class="card-footer-area">
            <?php if(!$isClosed): ?>
              <form method="POST" class="status-form">
                <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                <input type="hidden" name="assignment_id" value="<?=(int)$a['id']?>">
                <div class="mb-3">
                  <label class="form-label">Update response status</label>
                  <select class="form-select" name="status" required>
                    <?php foreach($allowed as $opt): ?>
                      <?php if(($order[$opt] ?? 0) < $curIdx) continue; ?>
                      <option value="<?=e($opt)?>" <?=($st===$opt?'selected':'')?>><?=e($opt)?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="mb-3">
                  <label class="form-label">Response notes (optional)</label>
                  <textarea class="form-control" name="remarks" rows="2" maxlength="3000" placeholder="Add an update or field note..."></textarea>
                </div>
                <button class="btn-submit" type="submit"><svg class="ic"><use href="#i-send"/></svg><span>Submit Status Update</span></button>
              </form>
            <?php else: ?>
              <p class="closed-note <?=$st==='Cancelled'?'is-cancelled':''?>"><?=$st==='Cancelled'?'This assignment has been cancelled.':'This assignment is closed. Great work!'?></p>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </section>

    <div class="empty-state mt-3" id="noResults"><svg class="ic"><use href="#i-search"/></svg>No assignments match this view.</div>
  <?php endif; ?>
</main>

<footer class="portal-footer">
  <div class="portal-footer-inner">
    <span>© <?=date('Y')?> <strong>Municipality of Lemery</strong> · Incident Monitoring System</span>
    <span>In immediate danger or need backup? Call <a href="tel:911"><svg class="ic"><use href="#i-phone"/></svg>911</a></span>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
  var hdr = document.querySelector('.portal-header');
  function onScroll() { hdr.classList.toggle('is-scrolled', window.scrollY > 4); }
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  var cards = document.querySelectorAll('.incident-card');
  var tabs  = document.querySelectorAll('.filter-tab');
  var input = document.getElementById('searchInput');
  var empty = document.getElementById('noResults');
  if (!cards.length) return;

  var current = document.querySelector('[data-filter="active"] .n') &&
                parseInt(document.querySelector('[data-filter="active"] .n').textContent, 10) > 0 ? 'active' : 'all';

  function apply() {
    var term = (input.value || '').trim().toLowerCase(), shown = 0;
    cards.forEach(function (c) {
      var ok = (current === 'all' || c.dataset.group === current) &&
               (!term || c.dataset.search.indexOf(term) !== -1);
      c.hidden = !ok;
      if (ok) shown++;
    });
    tabs.forEach(function (t) { t.classList.toggle('is-on', t.dataset.filter === current); });
    empty.style.display = shown ? 'none' : 'block';
  }

  tabs.forEach(function (t) {
    t.addEventListener('click', function () { current = t.dataset.filter; apply(); });
  });
  input.addEventListener('input', apply);
  apply();

  document.querySelectorAll('.status-form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var s = f.querySelector('select[name="status"]').value;
      if (s === 'Completed' && !confirm('Mark this assignment as Completed? This closes it and cannot be undone.')) {
        e.preventDefault(); return;
      }
      var b = f.querySelector('.btn-submit'); b.disabled = true; b.querySelector('span').textContent = 'Saving…';
    });
  });
})();
</script>
</body>
</html>
