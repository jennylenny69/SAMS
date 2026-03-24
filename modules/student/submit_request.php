<?php
// File: /modules/student/submit_request.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = trim($_POST['title'] ?? '');
    $category    = $_POST['category'] ?? '';
    $priority    = $_POST['priority'] ?? 'medium';
    $description = trim($_POST['description'] ?? '');
    $hostel      = $_POST['hostel'] ?? '';
    $room        = $_POST['room'] ?? '';
    $location    = $hostel && $room ? $hostel . ', Room ' . $room : ($hostel ?: $room);

    if (empty($title))       $errors[] = 'Request title is required.';
    if (empty($category))    $errors[] = 'Category is required.';
    if (empty($description)) $errors[] = 'Description is required.';
    if (empty($hostel))      $errors[] = 'Please select your hostel block.';
    if (empty($room))        $errors[] = 'Please select your room number.';
    if (!in_array($priority, ['low','medium','high','emergency'])) $priority = 'medium';

    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO tickets (student_id, title, category, priority, description, location, status) VALUES (?,?,?,?,?,?,'open')");
        $stmt->execute([$user['id'], $title, $category, $priority, $description, $location]);
        $ticketId = $pdo->lastInsertId();

        $slaHours = ['emergency'=>4,'high'=>8,'medium'=>24,'low'=>72][$priority];
        $deadline = date('Y-m-d H:i:s', strtotime("+$slaHours hours"));
        $slaStmt  = $pdo->prepare("INSERT INTO sla_tracking (ticket_id, deadline, sla_hours) VALUES (?,?,?)");
        $slaStmt->execute([$ticketId, $deadline, $slaHours]);

        $hist = $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, new_status, note) VALUES (?,?,?,?)");
        $hist->execute([$ticketId, $user['id'], 'open', 'Request submitted by student.']);

        logAction('Submit request', 'student', "Ticket #$ticketId created");
        setFlash('success', "Request #$ticketId submitted successfully! You'll be notified when it is assigned.");
        redirect(BASE_URL . '/modules/student/my_requests.php');
    }
}

$hostels = [
    'Block A (Female)' => 'Block A (Female)',
    'Block B (Female)' => 'Block B (Female)',
    'Block C (Male)'   => 'Block C (Male)',
    'Block D (Male)'   => 'Block D (Male)',
];

$pageTitle = 'Submit Request';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Submit Maintenance Request</div>
    </div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left">
                <div class="breadcrumb"><a href="<?= BASE_URL ?>/modules/student/dashboard.php">Dashboard</a><span>›</span>Submit Request</div>
                <h1>Submit Maintenance Request</h1>
                <p>Fill in the details below and we'll dispatch a technician as soon as possible.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="card" style="max-width:720px">
            <div class="card-header"><h3>Request Details</h3></div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" id="submitRequestForm">
                    <div class="form-group">
                        <label class="form-label">Request Title <span class="required">*</span></label>
                        <input type="text" name="title" class="form-control"
                               placeholder="e.g. Leaking tap in bathroom"
                               value="<?= e($_POST['title'] ?? '') ?>" required>
                    </div>

                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label">Category <span class="required">*</span></label>
                            <select name="category" class="form-control" required>
                                <option value="">-- Select Category --</option>
                                <?php
                                $cats = ['plumbing'=>'Plumbing','electrical'=>'Electrical','carpentry'=>'Carpentry',
                                         'cleaning'=>'Cleaning','internet'=>'Internet/Network','hvac'=>'HVAC/Air Con','other'=>'Other'];
                                foreach ($cats as $val => $label):
                                    $sel = (($_POST['category'] ?? '') === $val) ? 'selected' : '';
                                ?>
                                <option value="<?= $val ?>" <?= $sel ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-control">
                                <?php foreach (['low'=>'Low','medium'=>'Medium','high'=>'High','emergency'=>'🚨 Emergency'] as $v => $l):
                                    $sel = (($_POST['priority'] ?? 'medium') === $v) ? 'selected' : '';
                                ?>
                                <option value="<?= $v ?>" <?= $sel ?>><?= $l ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Only select Emergency for urgent safety issues.</div>
                        </div>
                    </div>

                    <!-- Hostel + Room Dropdowns -->
                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label">Hostel Block <span class="required">*</span></label>
                            <select name="hostel" class="form-control" required>
                                <option value="">-- Select Hostel --</option>
                                <?php foreach ($hostels as $val => $label):
                                    $sel = (($_POST['hostel'] ?? '') === $val) ? 'selected' : '';
                                ?>
                                <option value="<?= e($val) ?>" <?= $sel ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Room Number <span class="required">*</span></label>
                            <select name="room" class="form-control" required>
                                <option value="">-- Select Room --</option>
                                <?php for ($r = 1; $r <= 64; $r++):
                                    $sel = (($_POST['room'] ?? '') == $r) ? 'selected' : '';
                                ?>
                                <option value="<?= $r ?>" <?= $sel ?>>Room <?= $r ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Description <span class="required">*</span></label>
                        <textarea name="description" class="form-control" rows="5"
                                  placeholder="Please describe the problem in detail. Include when it started and any relevant observations."
                                  required><?= e($_POST['description'] ?? '') ?></textarea>
                    </div>

                    <div style="display:flex;gap:12px;margin-top:8px">
                        <button type="button" class="btn btn-primary" id="submitRequestBtn">📤 Submit Request</button>
                        <a href="<?= BASE_URL ?>/modules/student/dashboard.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>

<!-- Confirm Submit Modal -->
<div class="modal-overlay" id="confirmSubmitModal">
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h3>Confirm Submission</h3>
            <button class="modal-close">×</button>
        </div>
        <div class="modal-body" style="text-align:center;padding:24px">
            <div style="font-size:2.5rem;margin-bottom:12px">📤</div>
            <p style="font-size:1rem;font-weight:600;margin-bottom:8px">Submit this maintenance request?</p>
            <p style="color:var(--text-muted);font-size:.875rem">Once submitted, the admin will review and assign a technician to your request.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary modal-close">Cancel</button>
            <button type="button" class="btn btn-primary" id="confirmSubmitYes">Yes, Submit Request</button>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
document.getElementById('submitRequestBtn').addEventListener('click', function() {
    // Basic HTML5 validation first
    const form = document.getElementById('submitRequestForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    openModal('confirmSubmitModal');
});
document.getElementById('confirmSubmitYes').addEventListener('click', function() {
    document.getElementById('submitRequestForm').submit();
});
</script>
