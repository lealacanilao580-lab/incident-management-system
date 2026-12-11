<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_login();
if (($_SESSION['user']['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access denied.'); }
$pageTitle = 'Response Team Accounts';
$errors=[]; $success='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verify_csrf()) $errors[]='Your session expired. Refresh and try again.';
    else {
        $action = $_POST['action'] ?? 'create';
        if ($action === 'reset_password') {
            $accountId = filter_var($_POST['account_id'] ?? '', FILTER_VALIDATE_INT);
            $temporaryPassword = $_POST['temporary_password'] ?? '';
            if (!$accountId) $errors[] = 'Invalid response team account.';
            if (strlen($temporaryPassword) > 200) $errors[] = 'Temporary password must not exceed 200 characters.';
            foreach (password_policy_errors($temporaryPassword, [], 12) as $pwError) $errors[] = $pwError;
            if (!$errors) {
                $q = $pdo->prepare("SELECT id, full_name, response_team_id FROM users WHERE id = ? AND role = 'response_team' LIMIT 1");
                $q->execute([$accountId]);
                $account = $q->fetch(PDO::FETCH_ASSOC);
                if (!$account) $errors[] = 'Response team account was not found.';
                else {
                    try {
                        $q = $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?');
                        $q->execute([password_hash($temporaryPassword, PASSWORD_DEFAULT), $accountId]);
                        logActivity($pdo, (int)$_SESSION['user']['id'], 'Response Team Password Reset', 'Reset portal password for ' . $account['full_name'] . '; password change required at next login.', 'Response Team', (int)$account['response_team_id']);
                        header('Location: team_accounts.php?reset=1'); exit;
                    } catch (PDOException $e) {
                        error_log('Team password reset failed: ' . $e->getMessage());
                        $errors[] = 'Unable to reset the password. Please check the database and try again.';
                    }
                }
            }
        } else {
        $teamId=filter_var($_POST['team_id'] ?? '', FILTER_VALIDATE_INT);
        $email=strtolower(trim($_POST['email'] ?? ''));
        $password=$_POST['password'] ?? '';
        if (!$teamId) $errors[]='Select a valid response team.';
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) $errors[]='Enter a valid login email.';
        if (strlen($password)>200) $errors[]='Password must not exceed 200 characters.';
        foreach (password_policy_errors($password, ['email'=>$email], 12) as $pwError) $errors[]=$pwError;
        if (!$errors) {
            $q=$pdo->prepare("SELECT id,team_name,contact_person FROM response_teams WHERE id=? LIMIT 1"); $q->execute([$teamId]); $team=$q->fetch(PDO::FETCH_ASSOC);
            if (!$team) $errors[]='Selected team does not exist.';
            $q=$pdo->prepare('SELECT id FROM users WHERE email=? LIMIT 1'); $q->execute([$email]);
            if ($q->fetch()) $errors[]='That email is already used by another account.';
            $q=$pdo->prepare('SELECT id FROM users WHERE response_team_id=? LIMIT 1'); $q->execute([$teamId]);
            if ($q->fetch()) $errors[]='This response team already has an account.';
        }
        if (!$errors) {
            try {
                $name=$team['team_name'];
                $q=$pdo->prepare("INSERT INTO users (full_name,email,phone,password,role,response_team_id,must_change_password) VALUES (?,?,NULL,?,'response_team',?,1)");
                $q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$teamId]);
                logActivity($pdo,(int)$_SESSION['user']['id'],'Response Team Account Created',"Created portal account for {$name}.",'Response Team',(int)$teamId);
                header('Location: team_accounts.php?created=1'); exit;
            } catch (PDOException $e) { error_log('Team account creation failed: '.$e->getMessage()); $errors[]='Unable to create the account. Check whether the database migration was applied.'; }
        }
        }
    }
}
if (isset($_GET['created'])) $success='Response team login account created successfully.';
if (isset($_GET['reset'])) $success='Password reset successfully. The team member must change the temporary password at next login.';
$teams=$pdo->query("SELECT rt.id,rt.team_name,rt.team_category,rt.availability,u.email,u.id AS account_id,u.last_login_at,u.is_active FROM response_teams rt LEFT JOIN users u ON u.response_team_id=rt.id ORDER BY rt.team_name")->fetchAll(PDO::FETCH_ASSOC);
require_once __DIR__ . '/../includes/header.php';
?>
<style>
/* Team Accounts page — visual styling aligned with Incident Reports */
.team-accounts-page { padding: 28px 0 42px; }
.team-accounts-page .container { width: 100%; max-width: 100% !important; }
.team-accounts-page .admin-heading {
    display: flex; align-items: flex-end; justify-content: space-between;
    gap: 16px; padding-bottom: 18px; margin-bottom: 18px;
    border-bottom: 1px solid #e2ebe4;
}
.team-accounts-page .eyebrow {
    display: inline-block; margin-bottom: 8px; color: #16834b;
    font-size: 11px; font-weight: 800; letter-spacing: 1.5px;
}
.team-accounts-page .admin-heading h1 {
    margin: 0 0 7px; color: #164b35; font-family: Manrope, sans-serif;
    font-size: clamp(26px, 2.4vw, 36px); font-weight: 800; letter-spacing: -.8px;
}
.team-accounts-page .admin-heading p { margin: 0; color: #718078; font-size: 15px; }
.team-accounts-page .team-card {
    margin-bottom: 18px; overflow: hidden; background: #fff;
    border: 1px solid #e2ebe4; border-radius: 15px;
    box-shadow: 0 8px 24px rgba(20,65,38,.045);
}
.team-accounts-page .team-card-body { padding: 22px 24px; }
.team-accounts-page .team-card-heading {
    margin: 0 0 18px; color: #164b35; font-family: Manrope, sans-serif;
    font-size: 18px; font-weight: 800;
}
.team-accounts-page .form-label {
    margin-bottom: 7px; color: #506258; font-size: 12px; font-weight: 750;
}
.team-accounts-page .form-control,
.team-accounts-page .form-select {
    min-height: 46px; border: 1px solid #dce7df; border-radius: 9px;
    color: #34463b; font-size: 14px; box-shadow: none;
}
.team-accounts-page .form-control:focus,
.team-accounts-page .form-select:focus {
    border-color: #16834b; box-shadow: 0 0 0 3px rgba(22,131,75,.10);
}
.team-accounts-page .btn { min-height: 43px; border-radius: 9px; font-size: 13px; font-weight: 800; }
.team-accounts-page .create-help { color: #77847c; font-size: 12px; }
.team-accounts-page .team-table-heading {
    display: flex; align-items: center; justify-content: space-between;
    gap: 12px; padding: 22px 24px 16px; border-bottom: 1px solid #edf1ee;
}
.team-accounts-page .team-table-heading h2 {
    margin: 0 0 5px; color: #164b35; font-size: 18px; font-weight: 800;
}
.team-accounts-page .team-table-heading p { margin: 0; color: #829087; font-size: 13px; }
.team-accounts-page .table-wrap { padding: 18px 24px 22px; }
.team-accounts-page .admin-team-table { min-width: 850px; margin: 0; vertical-align: middle; }
.team-accounts-page .admin-team-table thead th {
    padding: 13px 14px; background: #f4f8f5; border-bottom: 1px solid #e5ece7;
    color: #6c7c72; font-size: 10px; font-weight: 850; letter-spacing: .45px;
    white-space: nowrap;
}
.team-accounts-page .admin-team-table tbody td {
    padding: 15px 14px; border-bottom: 1px solid #edf1ee;
    color: #5b6b61; font-size: 13px;
}
.team-accounts-page .admin-team-table tbody tr:last-child td { border-bottom: 0; }
.team-accounts-page .admin-team-table tbody tr:hover { background: #fbfdfb; }
.team-accounts-page .team-name { color: #28533a !important; font-weight: 800; }
.team-accounts-page .status-pill {
    display: inline-flex; align-items: center; padding: 5px 10px;
    border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap;
}
.team-accounts-page .status-active { color: #17663c; background: #e8f5ec; }
.team-accounts-page .status-disabled { color: #66736b; background: #eef1ef; }
.team-accounts-page .reset-form { display: flex; align-items: center; gap: 7px; min-width: 290px; }
.team-accounts-page .reset-form .form-control { min-height: 36px; font-size: 12px; }
.team-accounts-page .reset-form .btn { min-height: 36px; padding: 7px 10px; white-space: nowrap; }
.team-accounts-page .alert { border-radius: 10px; font-size: 13px; }
@media (max-width: 767px) {
    .team-accounts-page { padding-top: 20px; }
    .team-accounts-page .team-card-body { padding: 18px; }
    .team-accounts-page .team-table-heading { padding: 18px 18px 14px; }
    .team-accounts-page .table-wrap { padding: 14px 14px 18px; }
}
</style>

<section class="section-pad admin-dashboard team-accounts-page">
    <div class="container">
        <div class="admin-heading">
            <div>
                <span class="eyebrow">ACCOUNT MANAGEMENT</span>
                <h1>Response Team Accounts</h1>
                <p>Create and manage secure portal logins for registered response teams.</p>
            </div>
        </div>

        <?php if($success): ?><div class="alert alert-success" role="status"><?=e($success)?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endforeach; ?>

        <section class="team-card" aria-labelledby="createTeamAccountTitle">
            <div class="team-card-body">
                <h2 class="team-card-heading" id="createTeamAccountTitle">Create Team Login</h2>
                <form method="POST" class="row g-3 align-items-end" data-fv-form>
                    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                    <div class="col-md-4">
                        <label class="form-label" for="team_id">Response Team</label>
                        <select class="form-select" id="team_id" name="team_id" required data-fv="required">
                            <option value="">Choose a team</option>
                            <?php foreach($teams as $t): if(!$t['account_id']): ?>
                                <option value="<?=(int)$t['id']?>"><?=e($t['team_name'])?> — <?=e($t['team_category'])?></option>
                            <?php endif; endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="team_email">Login Email / Username</label>
                        <input class="form-control" id="team_email" type="email" name="email" maxlength="190" required placeholder="team@example.com" data-fv="required email">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="team_password">Temporary Password</label>
                        <input class="form-control" id="team_password" type="password" name="password" minlength="12" maxlength="200" required autocomplete="new-password" placeholder="At least 12 characters" data-fv="required password" data-fv-min="12">
                    </div>
                    <div class="col-12 d-flex flex-wrap align-items-center gap-3 pt-1">
                        <button class="btn btn-success" type="submit">Create Team Account</button>
                        <small class="create-help">Share credentials with the authorized team leader through a secure channel.</small>
                    </div>
                </form>
            </div>
        </section>

        <section class="team-card" aria-labelledby="registeredTeamsTitle">
            <div class="team-table-heading">
                <div>
                    <h2 id="registeredTeamsTitle">Registered Teams and Account Status</h2>
                    <p><?=count($teams)?> registered response team(s)</p>
                </div>
            </div>
            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table admin-team-table">
                        <thead>
                            <tr>
                                <th>RESPONSE TEAM</th>
                                <th>CATEGORY</th>
                                <th>LOGIN</th>
                                <th>ACCOUNT STATUS</th>
                                <th>LAST LOGIN</th>
                                <th>ADMIN ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($teams): foreach($teams as $t): ?>
                            <tr>
                                <td class="team-name"><?=e($t['team_name'])?></td>
                                <td><?=e($t['team_category'])?></td>
                                <td><?=e($t['email'] ?: '—')?></td>
                                <td>
                                    <?php if($t['account_id']): ?>
                                        <?php if((int)$t['is_active'] === 1): ?><span class="status-pill status-active">Active</span>
                                        <?php else: ?><span class="status-pill status-disabled">Disabled</span><?php endif; ?>
                                    <?php else: ?><span class="status-pill status-disabled">No Account</span><?php endif; ?>
                                </td>
                                <td><?=e($t['last_login_at'] ? date('M j, Y g:i A', strtotime($t['last_login_at'])) : 'Never')?></td>
                                <td>
                                    <?php if($t['account_id']): ?>
                                    <form method="POST" class="reset-form" data-fv-form>
                                        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="account_id" value="<?=(int)$t['account_id']?>">
                                        <input class="form-control" type="password" name="temporary_password" minlength="12" maxlength="200" required autocomplete="new-password" data-fv="required password" data-fv-min="12" placeholder="New temporary password" aria-label="New temporary password for <?=e($t['team_name'])?>">
                                        <button class="btn btn-sm btn-outline-warning" type="submit" onclick="return confirm('Reset this team account password? The user must change it at next login.');">Reset</button>
                                    </form>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No response teams have been registered yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</section>

<script src="/assets/js/form-validate.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
