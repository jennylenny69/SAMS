<?php
// File: /modules/student/notifications.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

// Handle verification response
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ticketId   = (int)($_POST['ticket_id'] ?? 0);
    $confirmed  = (int)($_POST['confirmed'] ?? 0); // 1 = yes, 0 = no
    $dispute    = trim($_POST['dispute_description'] ?? '');

    if ($ticketId) {
        // Verify this ticket belongs to student
        $check = $pdo->prepare("SELECT id, status FROM tickets WHERE id=? AND student_id=? AND status IN ('resolved','partially_resolved')");
        $check->execute([$ticketId, $sid]);
        if ($check->fetch()) {
            // Upsert verification
            $stmt = $pdo->prepare("INSERT INTO ticket_verifications (ticket_id, student_id, confirmed, dispute_description)
                VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE confirmed=VALUES(confirmed), dispute_description=VALUES(dispute_description), created_at=NOW()");
            $stmt->execute([$ticketId, $sid, $confirmed, $confirmed ? null : $dispute]);

            // If disputed, reopen ticket
            if (!$confirmed) {
                $pdo->prepare("UPDATE tickets SET status='in_progress' WHERE id=?")->execute([$ticketId]);
                $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, old_status, new_status, note, is_public) VALUES (?,?,?,?,?,1)")
                    ->execute([$ticketId, $sid, 'resolved', 'in_progress', 'Student disputed: ' . ($dispute ?: 'Work not done.')]);
                setFlash('error', "Your dispute has been recorded. The ticket has been re-opened for the technician to revisit.");
            } else {
                // Close the ticket
                $pdo->prepare("UPDATE tickets SET status='closed' WHERE id=?")->execute([$ticketId]);
                $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, old_status, new_status, note, is_public) VALUES (?,?,?,?,?,1)")
                    ->execute([$ticketId, $sid, 'resolved', 'closed', 'Student confirmed work completed. Ticket closed.']);
                setFlash('success', "Thank you for confirming! Ticket #$ticketId has been closed.");
            }
            logAction('Work verification', 'student', "Ticket #$ticketId confirmed=$confirmed");
        }
    }
    redirect(BASE_URL . '/modules/student/notifications.php');
}

// Get notifications: tickets recently resolved/partially resolved needing verification
$resolved = $pdo->prepare("
    SELECT t.*, s.name as staff_name, tv.confirmed, tv.dispute_description, tv.created_at as verified_at
    FROM tickets t
    LEFT JOIN ticket_assignments ta ON ta.ticket_id = t.id
    LEFT JOIN users s ON s.id = ta.staff_id
    LEFT JOIN ticket_verifications tv ON tv.ticket_id = t.id AND tv.student_id = ?
    WHERE t.student_id = ? AND t.status IN ('resolved','partially_resolved','closed')
    ORDER BY t.updated_at DESC
    LIMIT 20
");
$resolved->execute([$sid, $sid]);
$resolvedTickets = $resolved->fetchAll();

// Pending verification (resolved but student hasn't responded)
$pendingVerification = array_filter($resolvedTickets, fn($t) =>
    in_array($t['status'], ['resolved','partially_resolved']) && $t['confirmed'] === null
);

// Recent ticket status changes (all open tickets activity)
$recentActivity = $pdo->prepare("
    SELECT th.*, t.title, t.status as ticket_status, t.id as ticket_id
    FROM ticket_history th
    JOIN tickets t ON t.id = th.ticket_id
    WHERE t.student_id = ? AND th.is_public = 1
    ORDER BY th.created_at DESC
    LIMIT 15
");
$recentActivity->execute([$sid]);
$activity = $recentActivity->fetchAll();

$pageTitle = 'Notifications';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Notifications & Verifications</div>
    </div>
    <main class="content">
        <?= showFlash() ?>

        <div class="page-header">
            <div class="page-header-left">
                <h1>Notifications</h1>
                <p>Stay updated on your requests and confirm completed work</p>
            </div>
            <?php if (!empty($pendingVerification)): ?>
            <div class="alert alert-warning" style="margin:0;padding:10px 16px">
                ⏳ <strong><?= count($pendingVerification) ?></strong> request<?= count($pendingVerification)>1?'s':'' ?> awaiting your confirmation
            </div>
            <?php endif; ?>
        </div>

        <!-- Pending Work Verifications -->
        <?php if (!empty($pendingVerification)): ?>
        <div class="card" style="margin-bottom:20px;border-color:var(--primary)">
            <div class="card-header" style="background:var(--primary-light)">
                <h3 style="color:var(--primary)">🔔 Work Completion — Your Confirmation Required</h3>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:16px">
                <?php foreach ($pendingVerification as $t): ?>
                <div style="border:1px solid var(--border);border-radius:var(--radius-sm);padding:18px;background:#fff">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:12px">
                        <div>
                            <div style="font-weight:700;font-size:1rem">
                                <?= $t['status']==='partially_resolved'?'⚠️ ':'✅ ' ?>
                                Ticket #<?= $t['id'] ?>: <?= e($t['title']) ?>
                            </div>
                            <div style="font-size:.8rem;color:var(--text-muted);margin-top:4px">
                                <?= ucfirst($t['category']) ?> ·
                                <?= $t['staff_name'] ? 'Attended by: '.e($t['staff_name']) : '' ?> ·
                                Updated <?= formatDate($t['updated_at'],'d M Y, H:i') ?>
                            </div>
                        </div>
                        <?= statusBadge($t['status']) ?>
                    </div>

                    <?php if ($t['status'] === 'partially_resolved'): ?>
                    <div class="alert alert-warning" style="margin-bottom:12px;padding:10px 14px;font-size:.85rem">
                        ⚠️ The technician has marked this as <strong>partially resolved</strong>. Some work may still be pending.
                    </div>
                    <?php endif; ?>

                    <p style="font-size:.875rem;color:var(--text-muted);margin-bottom:16px">
                        Please confirm whether the maintenance work on your request has been carried out:
                    </p>

                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        <!-- Confirm Done -->
                        <form method="POST" id="confirmForm<?= $t['id'] ?>" style="display:inline">
                            <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                            <input type="hidden" name="confirmed" value="1">
                            <button type="button" class="btn btn-success"
                                onclick="confirmVerification(<?= $t['id'] ?>, true)">
                                ✅ Yes, Work Was Done
                            </button>
                        </form>

                        <!-- Dispute -->
                        <button class="btn btn-danger" data-modal="disputeModal<?= $t['id'] ?>">
                            ❌ No, Work Was NOT Done
                        </button>
                    </div>
                </div>

                <!-- Dispute Modal -->
                <div class="modal-overlay" id="disputeModal<?= $t['id'] ?>">
                    <div class="modal" style="max-width:500px">
                        <div class="modal-header">
                            <h3>Dispute Work on Ticket #<?= $t['id'] ?></h3>
                            <button class="modal-close">×</button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning">
                                ⚠️ This will re-open the ticket and alert the technician to revisit your request.
                            </div>
                            <form method="POST" id="disputeForm<?= $t['id'] ?>">
                                <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                <input type="hidden" name="confirmed" value="0">
                                <div class="form-group">
                                    <label class="form-label">Briefly describe the situation <span class="required">*</span></label>
                                    <textarea name="dispute_description" class="form-control" rows="4"
                                              placeholder="e.g. The technician came but did not fix the issue. The tap is still leaking..."
                                              required></textarea>
                                    <div class="form-text">Be specific so the technician knows exactly what still needs to be done.</div>
                                </div>
                                <div class="modal-footer" style="padding:0;border:0;margin-top:12px">
                                    <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                                    <button type="button" class="btn btn-danger"
                                        onclick="confirmDispute(<?= $t['id'] ?>)">Submit Dispute</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="dashboard-grid">
            <!-- Resolved Tickets History -->
            <div class="card">
                <div class="card-header"><h3>Resolved Requests History</h3></div>
                <?php if (empty($resolvedTickets)): ?>
                <div class="empty-state"><div class="empty-icon">📋</div><h3>No resolved requests yet</h3></div>
                <?php else: ?>
                <div class="table-wrapper">
                <table class="table">
                    <thead><tr><th>Ticket</th><th>Status</th><th>Your Response</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($resolvedTickets as $t): ?>
                    <tr>
                        <td>
                            <strong>#<?= $t['id'] ?></strong> <?= e($t['title']) ?>
                            <div style="font-size:.75rem;color:var(--text-muted)"><?= ucfirst($t['category']) ?></div>
                        </td>
                        <td><?= statusBadge($t['status']) ?></td>
                        <td>
                            <?php if ($t['confirmed'] === null): ?>
                                <?php if (in_array($t['status'],['resolved','partially_resolved'])): ?>
                                    <span style="color:var(--warning);font-size:.82rem">⏳ Awaiting your response</span>
                                <?php else: ?>
                                    <span style="color:var(--text-light);font-size:.82rem">—</span>
                                <?php endif; ?>
                            <?php elseif ($t['confirmed'] == 1): ?>
                                <span style="color:var(--success);font-size:.82rem">✅ Confirmed done</span>
                            <?php else: ?>
                                <span style="color:var(--danger);font-size:.82rem">❌ Disputed</span>
                                <?php if ($t['dispute_description']): ?>
                                <div style="font-size:.72rem;color:var(--text-muted)">↳ <?= e(substr($t['dispute_description'],0,60)) ?>...</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:.78rem;color:var(--text-muted)"><?= formatDate($t['updated_at'],'d M Y') ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- Recent Activity Feed -->
            <div class="card">
                <div class="card-header"><h3>Recent Activity</h3></div>
                <div class="card-body">
                <?php if (empty($activity)): ?>
                <div class="empty-state" style="padding:30px"><div class="empty-icon">🔔</div><p>No activity yet.</p></div>
                <?php else: ?>
                <div class="timeline">
                    <?php foreach ($activity as $a): ?>
                    <div class="timeline-item">
                        <div class="timeline-dot">
                            <?php
                            $icons = ['open'=>'🆕','assigned'=>'👨‍🔧','in_progress'=>'⚙️','resolved'=>'✅',
                                      'partially_resolved'=>'⚠️','closed'=>'🔒','on_hold'=>'⏸️'];
                            echo $icons[$a['new_status']] ?? '📝';
                            ?>
                        </div>
                        <div class="timeline-content">
                            <strong>Ticket #<?= $a['ticket_id'] ?>:</strong> <?= e(substr($a['title'],0,40)) ?>
                            <?php if ($a['new_status']): ?>
                                → <?= statusBadge($a['new_status']) ?>
                            <?php endif; ?>
                            <?php if ($a['note']): ?>
                            <p style="margin-top:4px"><?= e($a['note']) ?></p>
                            <?php endif; ?>
                            <div class="timeline-time"><?= formatDate($a['created_at']) ?></div>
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

<!-- Confirm Work Done Modal -->
<div class="modal-overlay" id="confirmWorkModal">
    <div class="modal" style="max-width:420px">
        <div class="modal-header"><h3>Confirm Completion</h3><button class="modal-close">×</button></div>
        <div class="modal-body" style="text-align:center;padding:24px">
            <div style="font-size:2.5rem;margin-bottom:12px">✅</div>
            <p style="font-weight:600;font-size:1rem">Confirm the work was completed?</p>
            <p style="color:var(--text-muted);font-size:.875rem;margin-top:8px">
                This will close the ticket. You can still submit feedback afterwards.
            </p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Cancel</button>
            <button class="btn btn-success" id="confirmWorkYes">Yes, Work Was Done ✅</button>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
let _confirmTicketId = null;

function confirmVerification(ticketId, isConfirm) {
    _confirmTicketId = ticketId;
    openModal('confirmWorkModal');
}

document.getElementById('confirmWorkYes').addEventListener('click', function() {
    if (_confirmTicketId) {
        document.getElementById('confirmForm' + _confirmTicketId).submit();
    }
});

function confirmDispute(ticketId) {
    const form = document.getElementById('disputeForm' + ticketId);
    const textarea = form.querySelector('textarea');
    if (!textarea.value.trim()) {
        textarea.style.borderColor = 'var(--danger)';
        textarea.focus();
        return;
    }
    form.submit();
}
</script>
