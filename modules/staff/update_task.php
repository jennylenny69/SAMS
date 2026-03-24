<?php
// File: /modules/staff/update_task.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

$ticketId = (int)($_GET['id'] ?? 0);
if (!$ticketId) { redirect(BASE_URL . '/modules/staff/tasks.php'); }

$stmt = $pdo->prepare("SELECT t.*, u.name as student_name, u.email as student_email, u.room_number,
    sl.deadline, sl.status as sla_status
    FROM tickets t
    JOIN ticket_assignments ta ON ta.ticket_id = t.id
    JOIN users u ON u.id = t.student_id
    LEFT JOIN sla_tracking sl ON sl.ticket_id = t.id
    WHERE t.id = ? AND ta.staff_id = ? LIMIT 1");
$stmt->execute([$ticketId, $sid]);
$ticket = $stmt->fetch();

if (!$ticket) {
    setFlash('error', 'Ticket not found or not assigned to you.');
    redirect(BASE_URL . '/modules/staff/tasks.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $newStatus = $_POST['status'] ?? '';
        $note      = trim($_POST['note'] ?? '');
        $isPublic  = isset($_POST['is_public']) ? 1 : 0;
        // Added 'partially_resolved' as new status option
        $validStatuses = ['assigned','in_progress','on_hold','partially_resolved','resolved'];

        if (in_array($newStatus, $validStatuses)) {
            $timeStarted   = $ticket['time_started'];
            $timeCompleted = $ticket['time_completed'];

            if ($newStatus === 'in_progress' && !$timeStarted) {
                $timeStarted = date('Y-m-d H:i:s');
            }
            if ($newStatus === 'resolved') {
                $timeCompleted = date('Y-m-d H:i:s');
            }

            $beforeImage = $ticket['before_image'];
            $afterImage  = $ticket['after_image'];

            if (!empty($_FILES['before_image']['name'])) {
                $up = uploadFile($_FILES['before_image'], 'tickets');
                if ($up) $beforeImage = $up;
            }
            if (!empty($_FILES['after_image']['name'])) {
                $up = uploadFile($_FILES['after_image'], 'tickets');
                if ($up) $afterImage = $up;
            }

            $upd = $pdo->prepare("UPDATE tickets SET status=?, notes=?, before_image=?, after_image=?,
                time_started=?, time_completed=? WHERE id=?");
            $upd->execute([$newStatus, $note ?: $ticket['notes'], $beforeImage, $afterImage,
                $timeStarted, $timeCompleted, $ticketId]);

            if ($newStatus === 'resolved') {
                $pdo->prepare("UPDATE sla_tracking SET status='on_track' WHERE ticket_id=?")->execute([$ticketId]);
            }

            $hist = $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, old_status, new_status, note, is_public) VALUES (?,?,?,?,?,?)");
            $hist->execute([$ticketId, $sid, $ticket['status'], $newStatus, $note, $isPublic]);

            logAction('Update task', 'staff', "Ticket #$ticketId → $newStatus");
            setFlash('success', 'Task updated successfully.');
            redirect(BASE_URL . '/modules/staff/update_task.php?id=' . $ticketId);
        }
    }
}

$histStmt = $pdo->prepare("SELECT th.*, u.name as actor FROM ticket_history th
    JOIN users u ON u.id = th.user_id WHERE th.ticket_id = ? ORDER BY th.created_at ASC");
$histStmt->execute([$ticketId]);
$history = $histStmt->fetchAll();

// Fetch student verification if resolved
$verification = null;
if (in_array($ticket['status'], ['resolved','partially_resolved'])) {
    $vStmt = $pdo->prepare("SELECT * FROM ticket_verifications WHERE ticket_id=? ORDER BY created_at DESC LIMIT 1");
    $vStmt->execute([$ticketId]);
    $verification = $vStmt->fetch();
}

$pageTitle = 'Update Task #' . $ticketId;
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Update Task #<?= $ticketId ?></div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <div class="page-header">
            <div class="page-header-left">
                <div class="breadcrumb">
                    <a href="<?= BASE_URL ?>/modules/staff/tasks.php">My Tasks</a>
                    <span>›</span> Ticket #<?= $ticketId ?>
                </div>
                <h1><?= e($ticket['title']) ?></h1>
            </div>
            <?php if ($ticket['priority'] === 'emergency'): ?>
            <span class="priority-badge priority-emergency">🚨 EMERGENCY</span>
            <?php endif; ?>
        </div>

        <div class="dashboard-grid">
            <div>
                <!-- Ticket Details -->
                <div class="card" style="margin-bottom:16px">
                    <div class="card-header">
                        <h3>Ticket Information</h3>
                        <?= statusBadge($ticket['status']) ?>
                    </div>
                    <div class="card-body">
                        <div class="ticket-meta">
                            <div class="ticket-meta-item"><label>Student</label><span><?= e($ticket['student_name']) ?></span></div>
                            <div class="ticket-meta-item"><label>Room</label><span><?= e($ticket['room_number'] ?? 'N/A') ?></span></div>
                            <div class="ticket-meta-item"><label>Category</label><span><?= ucfirst($ticket['category']) ?></span></div>
                            <div class="ticket-meta-item"><label>Priority</label><?= priorityBadge($ticket['priority']) ?></div>
                            <div class="ticket-meta-item"><label>Location</label><span><?= e($ticket['location'] ?? 'N/A') ?></span></div>
                            <div class="ticket-meta-item"><label>Submitted</label><span><?= formatDate($ticket['created_at']) ?></span></div>
                        </div>

                        <?php if ($ticket['deadline']): ?>
                        <?php $slaSt = getSlaStatus($ticket['deadline']); ?>
                        <div style="padding:12px;background:var(--body-bg);border-radius:var(--radius-sm);margin-bottom:16px">
                            <strong>SLA Status:</strong>
                            <span class="sla-<?= $slaSt ?>" style="margin-left:8px">
                                <?= $slaSt==='breached'?'❌ Breached':($slaSt==='at_risk'?'⚠️ At Risk':'✅ On Track') ?>
                                — Deadline: <?= formatDate($ticket['deadline']) ?>
                            </span>
                        </div>
                        <?php endif; ?>

                        <?php if ($ticket['time_started']): ?>
                        <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:16px">
                            <div><span style="font-size:.75rem;color:var(--text-muted);text-transform:uppercase;font-weight:600">Started</span><br>
                                <strong><?= formatDate($ticket['time_started']) ?></strong></div>
                            <?php if ($ticket['time_completed']): ?>
                            <div><span style="font-size:.75rem;color:var(--text-muted);text-transform:uppercase;font-weight:600">Completed</span><br>
                                <strong><?= formatDate($ticket['time_completed']) ?></strong></div>
                            <?php elseif ($ticket['status'] === 'in_progress'): ?>
                            <div><span style="font-size:.75rem;color:var(--text-muted);text-transform:uppercase;font-weight:600">Elapsed</span><br>
                                <strong id="task-timer" data-start="<?= strtotime($ticket['time_started']) ?>">--:--:--</strong></div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <p style="color:var(--text-muted);font-size:.875rem;line-height:1.7"><?= nl2br(e($ticket['description'])) ?></p>
                    </div>
                </div>

                <!-- Student Verification Response (if exists) -->
                <?php if ($verification): ?>
                <div class="card" style="margin-bottom:16px;border-color:<?= $verification['confirmed'] ? 'var(--success)' : 'var(--warning)' ?>">
                    <div class="card-header" style="background:<?= $verification['confirmed'] ? 'var(--success-light)' : 'var(--warning-light)' ?>">
                        <h3 style="color:<?= $verification['confirmed'] ? 'var(--success)' : 'var(--warning)' ?>">
                            <?= $verification['confirmed'] ? '✅ Student Confirmed Work Done' : '⚠️ Student Disputes Completion' ?>
                        </h3>
                    </div>
                    <div class="card-body">
                        <?php if (!$verification['confirmed'] && $verification['dispute_description']): ?>
                        <p style="color:var(--text-muted);font-size:.875rem"><strong>Student's description:</strong><br>
                            <?= nl2br(e($verification['dispute_description'])) ?></p>
                        <?php endif; ?>
                        <p style="font-size:.78rem;color:var(--text-light)">Responded: <?= formatDate($verification['created_at']) ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Update Form -->
                <?php if (!in_array($ticket['status'], ['closed','cancelled'])): ?>
                <div class="card">
                    <div class="card-header"><h3>Update Task</h3></div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data" id="updateTaskForm">
                            <input type="hidden" name="action" value="update_status">
                            <div class="form-row cols-2" style="margin-bottom:16px">
                                <div class="form-group">
                                    <label class="form-label">Update Status <span class="required">*</span></label>
                                    <select name="status" class="form-control" required id="statusSelect">
                                        <?php
                                        $statuses = [
                                            'assigned'            => 'Assigned',
                                            'in_progress'         => 'In Progress',
                                            'on_hold'             => 'On Hold',
                                            'partially_resolved'  => '⚠️ Work Partially Resolved',
                                            'resolved'            => '✅ Mark Resolved',
                                        ];
                                        foreach ($statuses as $v => $l):
                                            $sel = $ticket['status']===$v?'selected':'';
                                        ?>
                                        <option value="<?= $v ?>" <?= $sel ?>><?= $l ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:18px">
                                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:.875rem">
                                        <input type="checkbox" name="is_public" value="1" checked>
                                        Visible to student
                                    </label>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Progress Note</label>
                                <textarea name="note" class="form-control" rows="3" placeholder="Describe what was done or any issues encountered..."></textarea>
                            </div>
                            <div class="form-row cols-2">
                                <div class="form-group">
                                    <label class="form-label">Before Photo</label>
                                    <input type="file" name="before_image" class="form-control" accept="image/*" data-preview="beforePreview">
                                    <?php if ($ticket['before_image']): ?>
                                    <img src="<?= UPLOAD_URL . e($ticket['before_image']) ?>" style="margin-top:8px;max-height:80px;border-radius:4px">
                                    <?php endif; ?>
                                    <img id="beforePreview" style="display:none;margin-top:8px;max-height:80px;border-radius:4px">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">After Photo</label>
                                    <input type="file" name="after_image" class="form-control" accept="image/*" data-preview="afterPreview">
                                    <?php if ($ticket['after_image']): ?>
                                    <img src="<?= UPLOAD_URL . e($ticket['after_image']) ?>" style="margin-top:8px;max-height:80px;border-radius:4px">
                                    <?php endif; ?>
                                    <img id="afterPreview" style="display:none;margin-top:8px;max-height:80px;border-radius:4px">
                                </div>
                            </div>
                            <div style="display:flex;gap:10px">
                                <button type="button" class="btn btn-primary" id="saveUpdateBtn">💾 Save Update</button>
                                <a href="<?= BASE_URL ?>/modules/staff/tasks.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
                <?php else: ?>
                <div class="alert alert-success">✅ This ticket has been <?= $ticket['status'] ?>. No further updates needed.</div>
                <?php endif; ?>
            </div>

            <!-- Activity Timeline -->
            <div class="card">
                <div class="card-header"><h3>Activity Log</h3></div>
                <div class="card-body">
                    <?php if (empty($history)): ?>
                    <p style="color:var(--text-muted);font-size:.875rem">No activity recorded yet.</p>
                    <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $h): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot" style="<?= $h['is_public']?'':'background:#fef3c7;color:#92400e' ?>">
                                <?= $h['is_public'] ? '📝' : '🔒' ?>
                            </div>
                            <div class="timeline-content">
                                <strong><?= e($h['actor']) ?></strong>
                                <?php if ($h['new_status']): ?>
                                    → <?= statusBadge($h['new_status']) ?>
                                <?php endif; ?>
                                <?php if (!$h['is_public']): ?>
                                    <span style="font-size:.72rem;color:var(--text-muted)">(private)</span>
                                <?php endif; ?>
                                <?php if ($h['note']): ?>
                                <p><?= e($h['note']) ?></p>
                                <?php endif; ?>
                                <div class="timeline-time"><?= formatDate($h['created_at']) ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>

<!-- Confirm Update Modal -->
<div class="modal-overlay" id="confirmUpdateModal">
    <div class="modal" style="max-width:420px">
        <div class="modal-header"><h3>Confirm Update</h3><button class="modal-close">×</button></div>
        <div class="modal-body" style="text-align:center;padding:24px">
            <div style="font-size:2rem;margin-bottom:10px">💾</div>
            <p style="font-weight:600">Save this task update?</p>
            <p style="color:var(--text-muted);font-size:.875rem;margin-top:6px" id="confirmUpdateMsg">The ticket status will be updated.</p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Cancel</button>
            <button class="btn btn-primary" id="confirmUpdateYes">Yes, Save Update</button>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
document.getElementById('saveUpdateBtn').addEventListener('click', function() {
    const status = document.getElementById('statusSelect').value;
    const labels = {
        'assigned': 'Assigned', 'in_progress': 'In Progress', 'on_hold': 'On Hold',
        'partially_resolved': 'Work Partially Resolved', 'resolved': 'Resolved'
    };
    document.getElementById('confirmUpdateMsg').textContent = 'Status will be updated to: ' + (labels[status] || status);
    openModal('confirmUpdateModal');
});
document.getElementById('confirmUpdateYes').addEventListener('click', function() {
    document.getElementById('updateTaskForm').submit();
});
</script>
