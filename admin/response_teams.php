
    <?php
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../includes/functions.php';

    require_login();

    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        header("Location: ../index.php");
        exit;
    }

    $pageTitle = "Response Team Management";

    $errors = [];
    $success = "";

    // Categories limited to emergency-response offices from the municipality's
    // provided Emergency Contacts list. Administrative and disaster-management
    // offices, and teams not on that list, are intentionally excluded.
    $teamCategories = [
        "Police and Security",
        "Fire and Rescue",
        "Medical Emergency",
        "Coast Guard / Maritime Safety",
        "Utility Emergency Response",
        "Public Safety",
        "Social Welfare / Victim Assistance"
    ];

    // Handle form submissions
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (!verify_csrf()) {
            $errors[] = "Invalid session. Please refresh the page.";
        } else {

            $action = $_POST["action"] ?? "";

            // REGISTER TEAM
            if ($action === "add") {

                $teamName = trim($_POST["team_name"] ?? "");
                $category = trim($_POST["team_category"] ?? "");
                $contactPerson = trim($_POST["contact_person"] ?? "");
                $contactNumber = trim($_POST["contact_number"] ?? "");

                if ($teamName === "" || mb_strlen($teamName) > 150) {
                    $errors[] = "Team name is required and must not exceed 150 characters.";
                }

                if (!in_array($category, $teamCategories, true)) {
                    $errors[] = "Please select a valid team category.";
                }

                if ($contactPerson === "" || mb_strlen($contactPerson) > 150) {
                    $errors[] = "Contact person is required and must not exceed 150 characters.";
                }

                if (!preg_match('/^\d{11}$/', $contactNumber)) {
                    $errors[] = "Contact number must contain exactly 11 digits (numbers only, e.g. 09XXXXXXXXX).";
                }

                if (!$errors) {
                    $duplicateStmt = $pdo->prepare("
                        SELECT id
                        FROM response_teams
                        WHERE LOWER(TRIM(team_name)) = LOWER(TRIM(?))
                          AND team_category = ?
                          AND contact_number = ?
                        LIMIT 1
                    ");
                    $duplicateStmt->execute([$teamName, $category, $contactNumber]);

                    if ($duplicateStmt->fetchColumn()) {
                        $errors[] = "This response team is already registered with the same team name, category, and contact number.";
                    }
                }

                if (!$errors) {
                    try {
                        $stmt = $pdo->prepare("
                            INSERT INTO response_teams (
                                team_name,
                                team_category,
                                contact_person,
                                contact_number
                            ) VALUES (?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $teamName,
                            $category,
                            $contactPerson,
                            $contactNumber
                        ]);

                        header("Location: response_teams.php?success=added");
                        exit;

                    } catch (PDOException $e) {
                        $errors[] = "Unable to register the response team.";
                    }
                }
            }

            // UPDATE TEAM
            elseif ($action === "update") {

                $teamId = filter_var($_POST["team_id"] ?? "", FILTER_VALIDATE_INT);
                $teamName = trim($_POST["team_name"] ?? "");
                $category = trim($_POST["team_category"] ?? "");
                $contactPerson = trim($_POST["contact_person"] ?? "");
                $contactNumber = trim($_POST["contact_number"] ?? "");

                if (!$teamId) {
                    $errors[] = "Invalid response team.";
                }

                if ($teamName === "" || mb_strlen($teamName) > 150) {
                    $errors[] = "Team name is required and must not exceed 150 characters.";
                }

                if (!in_array($category, $teamCategories, true)) {
                    $errors[] = "Please select a valid team category.";
                }

                if ($contactPerson === "" || mb_strlen($contactPerson) > 150) {
                    $errors[] = "Contact person is required and must not exceed 150 characters.";
                }

                if (!preg_match('/^\d{11}$/', $contactNumber)) {
                    $errors[] = "Contact number must contain exactly 11 digits (numbers only, e.g. 09XXXXXXXXX).";
                }

                if (!$errors) {
                    $duplicateStmt = $pdo->prepare("
                        SELECT id
                        FROM response_teams
                        WHERE LOWER(TRIM(team_name)) = LOWER(TRIM(?))
                          AND team_category = ?
                          AND contact_number = ?
                          AND id <> ?
                        LIMIT 1
                    ");
                    $duplicateStmt->execute([$teamName, $category, $contactNumber, $teamId]);

                    if ($duplicateStmt->fetchColumn()) {
                        $errors[] = "Another response team is already registered with the same team name, category, and contact number.";
                    }
                }

                if (!$errors) {
                    try {
                        $stmt = $pdo->prepare("
                            UPDATE response_teams
                            SET team_name = ?,
                                team_category = ?,
                                contact_person = ?,
                                contact_number = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $teamName,
                            $category,
                            $contactPerson,
                            $contactNumber,
                            $teamId
                        ]);

                        header("Location: response_teams.php?success=updated");
                        exit;

                    } catch (PDOException $e) {
                        $errors[] = "Unable to update the response team.";
                    }
                }
            }

            // CHANGE TEAM AVAILABILITY
            elseif ($action === "toggle") {

                $teamId = filter_var($_POST["team_id"] ?? "", FILTER_VALIDATE_INT);
                $newAvailability = $_POST["availability"] ?? "";

                if (!$teamId || !in_array($newAvailability, ["Available", "Unavailable"], true)) {
                    $errors[] = "Invalid availability update.";
                } else {
                    try {
                        $stmt = $pdo->prepare("
                            UPDATE response_teams
                            SET availability = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([$newAvailability, $teamId]);

                        header("Location: response_teams.php?success=status");
                        exit;

                    } catch (PDOException $e) {
                        $errors[] = "Unable to update team availability.";
                    }
                }
            }

            else {
                $errors[] = "Invalid request.";
            }
        }
    }

    // Success messages
    if (isset($_GET["success"])) {
        $messages = [
            "added" => "Response team successfully registered.",
            "updated" => "Response team information updated.",
            "status" => "Team availability successfully updated."
        ];

        $success = $messages[$_GET["success"]] ?? "";
    }

    // Load team for editing
    $editTeam = null;

    if (isset($_GET["edit"])) {
        $editId = filter_var($_GET["edit"], FILTER_VALIDATE_INT);

        if ($editId) {
            $stmt = $pdo->prepare("
                SELECT * FROM response_teams
                WHERE id = ?
            ");
            $stmt->execute([$editId]);
            $editTeam = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }

    // Search teams
    $search = trim($_GET["search"] ?? "");

    $sql = "
        SELECT *
        FROM response_teams
    ";

    $params = [];

    if ($search !== "") {
        $sql .= "
            WHERE team_name LIKE ?
            OR team_category LIKE ?
            OR contact_person LIKE ?
            OR contact_number LIKE ?
        ";

        $keyword = "%{$search}%";

        $params = [
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];
    }

    $sql .= " ORDER BY created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Render the directory rows for both the initial page and live search results.
    function renderResponseTeamRows(array $teams): void
    {
        if (!$teams) {
            echo '<tr><td colspan="6" class="text-center py-4">No response teams found.</td></tr>';
            return;
        }

        foreach ($teams as $team) {
            $id = (int)$team['id'];
            $availability = (string)$team['availability'];
            ?>
            <tr>
                <td><strong><?= e($team['team_name']) ?></strong></td>
                <td><?= e($team['team_category']) ?></td>
                <td><?= e($team['contact_person']) ?></td>
                <td><?= e($team['contact_number']) ?></td>
                <td>
                    <span class="team-status <?= strtolower($availability) ?>">
                        <?= e($availability) ?>
                    </span>
                </td>
                <td>
                    <div class="team-actions">
                        <a href="response_teams.php?edit=<?= $id ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        <form method="POST" onsubmit="return confirm('Change this team availability?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="team_id" value="<?= $id ?>">
                            <input type="hidden" name="availability" value="<?= $availability === 'Available' ? 'Unavailable' : 'Available' ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                <?= $availability === 'Available' ? 'Set Unavailable' : 'Set Available' ?>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php
        }
    }

    // AJAX live-search requests return only the updated table rows.
    if (isset($_GET['ajax']) && $_GET['ajax'] === 'teams') {
        header('Content-Type: text/html; charset=UTF-8');
        renderResponseTeamRows($teams);
        exit;
    }

    // Dashboard counts
    $totalTeams = count($teams);

    $stmt = $pdo->query("
        SELECT COUNT(*) FROM response_teams
        WHERE availability = 'Available'
    ");
    $availableTeams = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*) FROM response_teams
        WHERE availability = 'Unavailable'
    ");
    $unavailableTeams = (int)$stmt->fetchColumn();

    require_once __DIR__ . '/../includes/header.php';
    ?>

    <style>
    /* Match the typography, color palette, and compact spacing used on Incident Details. */
    .team-management {
        padding: 22px 0 34px !important;
        background: #f6f8f6;
        color: #26352c;
        font-family: inherit;
        font-size: 13px;
    }
    .team-management .container {
        max-width: 1440px;
    }
    .team-heading {
        margin: 0 0 16px !important;
        padding: 0 0 14px !important;
    }
    .team-heading h1 {
        font-size: clamp(25px, 3vw, 31px) !important;
        line-height: 1.2;
        font-weight: 750;
        letter-spacing: -0.5px;
        color: #174b35;
        margin: 6px 0 7px !important;
    }
    .team-heading p {
        color: #748078 !important;
        font-size: 13px;
        line-height: 1.6;
        margin: 0 !important;
    }
    .team-management .eyebrow {
        color: #43815d;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1.35px;
    }
    .team-stat-card, .team-form-card, .team-table-card {
        min-width: 0;
        background: #fff;
        border: 1px solid #e4ebe6;
        border-radius: 12px;
        padding: 18px 20px;
        box-shadow: 0 3px 12px rgba(25, 60, 40, .045);
    }
    .team-stat-card { min-height: 96px; }
    .team-stat-label {
        color: #68786e;
        font-size: 12px;
        font-weight: 600;
    }
    .team-stat-number {
        color: #26352c;
        font-size: 25px;
        line-height: 1.2;
        font-weight: 700;
        margin-top: 5px;
    }
    .team-form-card { margin: 0 0 16px !important; }
    .team-form-card h2, .team-table-card h2 {
        color: #174b35;
        font-size: 19px !important;
        line-height: 1.3;
        font-weight: 700;
        margin: 0 0 16px !important;
    }
    .team-management .form-group { margin-bottom: 0; }
    .team-management label {
        display: block;
        color: #68776e;
        font-size: 12px;
        font-weight: 650;
        margin-bottom: 6px;
    }
    .team-management .form-control {
        width: 100%;
        min-height: 42px;
        border: 1px solid #e2eae4;
        border-radius: 8px;
        color: #48574e;
        font-family: inherit;
        font-size: 13px;
        padding: 9px 12px;
    }
    .team-management .form-control:focus {
        border-color: #6d9b7d;
        box-shadow: 0 0 0 3px rgba(35, 118, 66, .10);
    }
    .team-management .contact-number-hint {
        display: block;
        margin-top: 5px;
        color: #7a887f;
        font-size: 10px;
    }
    .team-management .form-control.is-invalid {
        border-color: #c94b50;
        box-shadow: 0 0 0 3px rgba(201, 75, 80, .09);
    }
    .team-management input.form-control:invalid:not(:placeholder-shown) {
        border-color: #c94b50;
    }
    .team-management select.form-control:invalid,
    .team-management select.form-control:focus {
        border-color: #dfe9e2;
    }
    .team-management select.form-control:focus {
        border-color: #6d9b7d;
        box-shadow: 0 0 0 3px rgba(35, 118, 66, .10);
    }
    .team-management .form-control:valid {
        border-color: #dfe9e2;
    }
    .team-management .form-group { min-width: 0; }

    .team-management .btn {
        min-height: 40px;
        padding: 9px 14px;
        border-radius: 8px;
        font-family: inherit;
        font-size: 12px;
        font-weight: 650;
        white-space: nowrap;
    }
    .team-form-actions {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 9px;
        flex-wrap: wrap;
        margin-top: 2px;
    }
    .team-form-actions .btn { min-width: 112px; }
    .team-form-card.is-edit { border-color: #dce8df; }
    .team-form-card.is-edit h2 { margin-bottom: 17px !important; }
    .team-table-card { margin-top: 16px; }
    .team-table-card .table-responsive { overflow-x: auto; }
    .team-table-card table { width: 100%; min-width: 760px; margin-bottom: 0; }
    .team-table-card th {
        white-space: nowrap;
        background: #f4f8f5;
        color: #89938c;
        font-size: 10px;
        font-weight: 750;
        text-transform: uppercase;
        padding: 10px;
    }
    .team-table-card td {
        color: #48574e;
        font-size: 12px;
        line-height: 1.5;
        vertical-align: middle;
        padding: 11px 10px;
    }
    .team-status {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .team-status.available { background: #e3f5e9; color: #237642; }
    .team-status.unavailable { background: #fce8e8; color: #a83232; }
    .team-actions {
        display: flex;
        flex-direction: row;
        flex-wrap: nowrap;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
    }
    .team-actions form {
        display: inline-flex;
        flex: 0 0 auto;
        margin: 0;
    }
    .team-actions > a,
    .team-actions button {
        flex: 0 0 auto;
        white-space: nowrap;
        min-height: 36px;
        padding: 7px 11px;
        font-size: 12px;
    }
    .team-table-card th:last-child,
    .team-table-card td:last-child {
        min-width: 245px;
        width: 245px;
    }
    .team-table-card table { min-width: 1050px; }
    .team-search { display: flex; gap: 8px; margin: 12px 0; max-width: 560px; }
    .team-search input { flex: 1; min-width: 180px; }
    .team-management .alert { padding: 11px 14px; margin-bottom: 12px; font-size: 12px; }
    .team-management .btn-green { background: #287248; border-color: #287248; color: #fff; }
    .team-management .btn-green:hover { background: #205f3c; border-color: #205f3c; }
    .team-management .btn-light-outline { border: 1px solid #dce7df; color: #287248; background: #fff; }
    @media(max-width: 768px) {
        .team-management { padding: 16px 0 26px !important; }
        .team-management .container { width: calc(100% - 24px); }
        .team-stat-card, .team-form-card, .team-table-card { padding: 15px; }
        .team-search { max-width: 100%; }
        .team-table-card th:last-child, .team-table-card td:last-child { min-width: 245px; }
        .team-form-actions { justify-content: stretch; }
        .team-form-actions .btn { flex: 1 1 auto; }
    }
    </style>

    <section class="team-management">
        <div class="container">

            <div class="team-heading">
                <span class="eyebrow">ADMINISTRATION</span>
                <h1>Response Team Management</h1>
                <p>
                    Register and manage the response teams responsible
                    for handling reported incidents in Lemery.
                </p>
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

            <!-- SUMMARY CARDS -->
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="team-stat-card">
                        <div class="team-stat-label">Total Teams</div>
                        <div class="team-stat-number"><?= $totalTeams ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="team-stat-card">
                        <div class="team-stat-label">Available Teams</div>
                        <div class="team-stat-number"><?= $availableTeams ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="team-stat-card">
                        <div class="team-stat-label">Unavailable Teams</div>
                        <div class="team-stat-number"><?= $unavailableTeams ?></div>
                    </div>
                </div>
            </div>

            <!-- COMPACT TEAM REGISTRATION / EDIT FORM -->
            <div class="team-form-card <?= $editTeam ? 'is-edit' : '' ?>">
                <h2><?= $editTeam ? "Edit Response Team" : "Register New Team" ?></h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="<?= $editTeam ? "update" : "add" ?>">
                    <?php if ($editTeam): ?>
                        <input type="hidden" name="team_id" value="<?= (int)$editTeam["id"] ?>">
                    <?php endif; ?>

                    <div class="row g-3 align-items-end">
                        <div class="col-lg-3 col-md-6">
                            <div class="form-group mb-0">
                                <label for="team_name">Team Name *</label>
                                <input type="text" name="team_name" id="team_name" class="form-control"
                                    maxlength="150" minlength="2" value="<?= e($editTeam["team_name"] ?? "") ?>"
                                    placeholder="e.g. Lemery Rescue Team" required>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="form-group mb-0">
                                <label for="team_category">Team Category *</label>
                                <select name="team_category" id="team_category" class="form-control" required>
                                    <option value="">Select category</option>
                                    <?php foreach ($teamCategories as $category): ?>
                                        <option value="<?= e($category) ?>"
                                            <?= (($editTeam["team_category"] ?? "") === $category) ? "selected" : "" ?>>
                                            <?= e($category) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="form-group mb-0">
                                <label for="contact_person">Contact Person *</label>
                                <input type="text" name="contact_person" id="contact_person" class="form-control"
                                    maxlength="150" minlength="2" value="<?= e($editTeam["contact_person"] ?? "") ?>"
                                    placeholder="Team leader" required>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="form-group mb-0">
                                <label for="contact_number">Contact Number *</label>
                                <input type="tel" name="contact_number" id="contact_number" class="form-control"
                                    minlength="11" maxlength="11" pattern="[0-9]{11}" inputmode="numeric"
                                    title="Enter exactly 11 digits using numbers only (e.g. 09XXXXXXXXX)."
                                    value="<?= e($editTeam["contact_number"] ?? "") ?>"
                                    placeholder="09XXXXXXXXX" autocomplete="tel" required>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="team-form-actions">
                                <button type="submit" class="btn btn-green">
                                    <?= $editTeam ? "Save Changes" : "Register Team" ?>
                                </button>
                                <?php if ($editTeam): ?>
                                    <a href="response_teams.php" class="btn btn-light-outline">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- TEAM DIRECTORY -->
            <div class="team-table-card">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                    <div>
                        <h2 class="mb-1">Registered Response Teams</h2>
                    </div>
                </div>

                <div class="team-search" role="search">
                    <input type="search"
                        id="teamLiveSearch"
                        class="form-control"
                        value="<?= e($search) ?>"
                        placeholder="Search team, category, contact person, or number..."
                        autocomplete="off"
                        aria-label="Search registered response teams">
                    <span id="teamSearchStatus" class="team-search-status" aria-live="polite"></span>
                </div>

                <div class="table-responsive">

                    <table class="table align-middle">

                        <thead>
                            <tr>
                                <th>Team Name</th>
                                <th>Category</th>
                                <th>Contact Person</th>
                                <th>Contact Number</th>
                                <th>Availability</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody id="responseTeamRows">
                            <?php renderResponseTeamRows($teams); ?>
                        </tbody>

                    </table>

                </div>

            </div>

        </div>
    </section>

    <style>
    .team-search { align-items: center; max-width: 680px; }
    .team-search-status { color: #89938c; font-size: 11px; white-space: nowrap; }
    #teamLiveSearch::-webkit-search-cancel-button { cursor: pointer; }
    @media (max-width: 600px) {
        .team-search { display: block; }
        .team-search-status { display: block; margin-top: 6px; }
    }
    </style>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const contactInput = document.getElementById('contact_number');
        if (contactInput) {
            contactInput.addEventListener('input', function () {
                const digitsOnly = this.value.replace(/\D/g, '').slice(0, 11);
                if (this.value !== digitsOnly) this.value = digitsOnly;

                const valid = /^\d{11}$/.test(digitsOnly);
                this.setCustomValidity(
                    valid || digitsOnly.length === 0
                        ? ''
                        : 'Contact number must contain exactly 11 digits.'
                );
                this.classList.toggle('is-invalid', digitsOnly.length > 0 && !valid);
            });

            contactInput.addEventListener('blur', function () {
                const valid = /^\d{11}$/.test(this.value);
                this.setCustomValidity(valid ? '' : 'Enter exactly 11 digits.');
                this.classList.toggle('is-invalid', !valid);
            });

            contactInput.addEventListener('invalid', function () {
                this.classList.add('is-invalid');
            });

            contactInput.form?.addEventListener('submit', function (event) {
                const valid = /^\d{11}$/.test(contactInput.value);
                if (!valid) {
                    event.preventDefault();
                    contactInput.setCustomValidity('Contact number must contain exactly 11 digits.');
                    contactInput.classList.add('is-invalid');
                    contactInput.reportValidity();
                    contactInput.focus();
                }
            });
        }

        // Trim surrounding whitespace from required text fields before submission.
        document.querySelectorAll('.team-form-card input[required]:not([type="hidden"])').forEach(function (field) {
            field.addEventListener('blur', function () {
                this.value = this.value.trim();
            });
        });

        const searchInput = document.getElementById('teamLiveSearch');
        const resultsBody = document.getElementById('responseTeamRows');
        const statusText = document.getElementById('teamSearchStatus');
        if (!searchInput || !resultsBody) return;

        let debounceTimer;
        let activeController = null;

        async function updateTeamResults() {
            const query = searchInput.value.trim();
            if (activeController) activeController.abort();
            activeController = new AbortController();
            statusText.textContent = 'Searching...';

            try {
                const url = new URL(window.location.href);
                url.searchParams.delete('edit');
                url.searchParams.set('ajax', 'teams');
                if (query) url.searchParams.set('search', query);
                else url.searchParams.delete('search');

                const response = await fetch(url.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: activeController.signal
                });
                if (!response.ok) throw new Error('Search request failed');
                resultsBody.innerHTML = await response.text();
                statusText.textContent = query ? 'Filtered results' : 'Showing all teams';
            } catch (error) {
                if (error.name !== 'AbortError') {
                    statusText.textContent = 'Unable to search. Please try again.';
                }
            }
        }

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(updateTeamResults, 250);
        });

        searchInput.addEventListener('search', function () {
            clearTimeout(debounceTimer);
            updateTeamResults();
        });
    });
    </script>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
