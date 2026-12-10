<?php
/**
 * Visual progress tracker for a resident's incident report.
 *
 * Expects: $incident (row from incidents), $assignments, $history
 * (the arrays already loaded by resident/track_incident.php).
 *
 * Steps:  Report Received -> Verified -> Team Assigned -> Team Responding -> Resolved
 * A rejected report shows: Report Received -> Rejected.
 */

$ptStatus = (string)($incident['status'] ?? 'Pending');
$ptAssignments = is_array($assignments ?? null) ? $assignments : [];
$ptHistory = is_array($history ?? null) ? $history : [];

// ---- timestamps for each step (null when unknown) ----
$ptAssignedAt = null;
$ptResolvedAt = null;
foreach ($ptAssignments as $row) {
    if (!empty($row['assigned_at']) && ($ptAssignedAt === null || $row['assigned_at'] < $ptAssignedAt)) {
        $ptAssignedAt = $row['assigned_at'];
    }
    if (!empty($row['completed_at']) && ($ptResolvedAt === null || $row['completed_at'] > $ptResolvedAt)) {
        $ptResolvedAt = $row['completed_at'];
    }
}

$ptRespondingAt = null;
foreach ($ptHistory as $row) {
    if (in_array($row['new_status'] ?? '', ['On the Way', 'Responding'], true)
        && !empty($row['changed_at'])
        && ($ptRespondingAt === null || $row['changed_at'] < $ptRespondingAt)) {
        $ptRespondingAt = $row['changed_at'];
    }
}

$ptTime = static function (?string $value): string {
    return $value ? date('M j, g:i A', strtotime($value)) : '';
};

// ---- which step is the current one ----
$ptRejected = ($ptStatus === 'Rejected');
$ptStageByStatus = ['Pending' => 1, 'Verified' => 2, 'Assigned' => 3, 'Ongoing' => 4, 'Resolved' => 5];
$ptStage = $ptStageByStatus[$ptStatus] ?? 1;

if ($ptRejected) {
    $ptSteps = [
        ['label' => 'Report Received', 'time' => $ptTime($incident['created_at'] ?? null), 'state' => 'done'],
        ['label' => 'Rejected',        'time' => '',                                        'state' => 'rejected'],
    ];
} else {
    $ptDefs = [
        1 => ['Report Received', $incident['created_at'] ?? null],
        2 => ['Verified',        $incident['verified_at'] ?? null],
        3 => ['Team Assigned',   $ptAssignedAt],
        4 => ['Team Responding', $ptRespondingAt],
        5 => ['Resolved',        $ptStage === 5 ? $ptResolvedAt : null],
    ];

    $ptSteps = [];
    foreach ($ptDefs as $number => [$label, $when]) {
        if ($ptStage === 5 || $number < $ptStage) {
            $state = 'done';
        } elseif ($number === $ptStage) {
            $state = 'current';
        } else {
            $state = 'upcoming';
        }
        $ptSteps[] = [
            'label' => $label,
            'time'  => $state === 'upcoming' ? '' : $ptTime($when),
            'state' => $state,
        ];
    }
}

// ---- plain-language "what is happening now" ----
$ptLatest = $ptAssignments[0] ?? null; // newest assignment first
$ptTeam = $ptLatest['team_name'] ?? 'The response team';
$ptTeamStatus = $ptLatest['assignment_status'] ?? '';

if ($ptRejected) {
    $ptNote = 'Unfortunately, your report could not be accepted. If you believe this is a mistake, please submit a new report with more details.';
} elseif ($ptStage === 5) {
    $ptNote = 'Your report has been resolved. Thank you for helping keep Lemery safe.';
} elseif ($ptStage === 4) {
    if ($ptTeamStatus === 'On the Way') {
        $ptNote = $ptTeam . ' is on the way to the location.';
    } elseif ($ptTeamStatus === 'Responding') {
        $ptNote = $ptTeam . ' is responding at the location.';
    } else {
        $ptNote = $ptTeam . ' is working on your report.';
    }
} elseif ($ptStage === 3) {
    $ptNote = $ptTeam . ' has been assigned to your report and will respond soon.';
} elseif ($ptStage === 2) {
    $ptNote = 'Your report has been verified. A response team will be assigned shortly.';
} else {
    $ptNote = 'We received your report. An administrator will review and verify it shortly.';
}
?>
<style>
.progress-card .progress-steps { list-style: none; margin: 22px 0 8px; padding: 0; display: flex; }
.progress-card .progress-step { flex: 1; position: relative; text-align: center; padding: 0 4px; }
.progress-card .progress-step::before {
    content: ""; position: absolute; top: 16px; left: -50%; width: 100%; height: 3px;
    background: var(--step-line, #d5ddd8);
}
.progress-card .progress-step:first-child::before { display: none; }
.progress-card .progress-step.is-done::before,
.progress-card .progress-step.is-current::before { background: #198754; }
.progress-card .progress-step.is-rejected::before { background: #dc3545; }

.progress-card .progress-dot {
    position: relative; z-index: 1; display: flex; align-items: center; justify-content: center;
    width: 35px; height: 35px; margin: 0 auto 8px; border-radius: 50%;
    border: 3px solid var(--step-line, #d5ddd8); background: var(--white, #fff);
    color: #7a8a81; font-weight: 700; font-size: 14px;
}
.progress-card .is-done .progress-dot { background: #198754; border-color: #198754; color: #fff; }
.progress-card .is-current .progress-dot {
    border-color: #198754; color: #198754; box-shadow: 0 0 0 5px rgba(25, 135, 84, .18);
    animation: progressPulse 2s ease-in-out infinite;
}
.progress-card .is-rejected .progress-dot { background: #dc3545; border-color: #dc3545; color: #fff; }
.progress-card .is-upcoming { opacity: .65; }

.progress-card .progress-label { display: block; font-weight: 700; font-size: 14px; line-height: 1.25; }
.progress-card .progress-time { display: block; margin-top: 2px; font-size: 12px; opacity: .7; }

.progress-card .progress-note {
    margin-top: 18px; padding: 12px 14px; border-radius: 10px; font-size: 15px;
    background: rgba(25, 135, 84, .09); border-left: 4px solid #198754;
}
.progress-card .progress-note.is-rejected { background: rgba(220, 53, 69, .09); border-left-color: #dc3545; }

[data-theme="dark"] .progress-card .progress-steps { --step-line: #3a4a41; }

@keyframes progressPulse {
    0%, 100% { box-shadow: 0 0 0 4px rgba(25, 135, 84, .18); }
    50%      { box-shadow: 0 0 0 8px rgba(25, 135, 84, .08); }
}
@media (prefers-reduced-motion: reduce) {
    .progress-card .is-current .progress-dot { animation: none; }
}

/* Phones: stack the steps vertically */
@media (max-width: 575.98px) {
    .progress-card .progress-steps { flex-direction: column; }
    .progress-card .progress-step {
        display: flex; align-items: flex-start; gap: 14px; text-align: left; padding: 0 0 20px;
    }
    .progress-card .progress-step:last-child { padding-bottom: 0; }
    .progress-card .progress-step::before { display: none; }
    .progress-card .progress-step:not(:last-child)::after {
        content: ""; position: absolute; left: 16px; top: 35px; bottom: 0; width: 3px;
        background: var(--step-line, #d5ddd8);
    }
    .progress-card .progress-step.is-done:not(:last-child)::after { background: #198754; }
    .progress-card .progress-dot { margin: 0; flex: 0 0 35px; }
    .progress-card .progress-text { padding-top: 6px; }
}
</style>

<div class="tracking-card progress-card">
    <h5>Report Progress</h5>

    <ol class="progress-steps" aria-label="Report progress">
        <?php foreach ($ptSteps as $index => $step): ?>
            <li class="progress-step is-<?= e($step['state']) ?>"
                <?= $step['state'] === 'current' ? 'aria-current="step"' : '' ?>>
                <span class="progress-dot" aria-hidden="true">
                    <?php if ($step['state'] === 'done'): ?>&#10003;
                    <?php elseif ($step['state'] === 'rejected'): ?>&#10005;
                    <?php else: ?><?= $index + 1 ?>
                    <?php endif; ?>
                </span>
                <span class="progress-text">
                    <span class="progress-label"><?= e($step['label']) ?></span>
                    <?php if ($step['time'] !== ''): ?>
                        <span class="progress-time"><?= e($step['time']) ?></span>
                    <?php endif; ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>

    <div class="progress-note <?= $ptRejected ? 'is-rejected' : '' ?>" role="status">
        <?= e($ptNote) ?>
    </div>
</div>
