<?php
// File: /modules/staff/inventory_request.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];
$errors = [];

$rejectionReasons = [
    'out_of_stock'       => 'Out of stock in inventory',
    'not_yet_available'  => 'Not yet available in inventory',
    'type_not_available' => 'Type not available in inventory',
    'parts_wont_fit'     => 'Current parts available may not work (not fit)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $itemId   = (int)($_POST['item_id'] ?? 0);
    $qty      = (int)($_POST['quantity'] ?? 0);
    $reason   = trim($_POST['reason'] ?? '');
    $ticketId = (int)($_POST['ticket_id'] ?? 0) ?: null;

    if (!$itemId) $errors[] = 'Please select an item.';
    if ($qty < 1) $errors[] = 'Quantity must be at least 1.';
    if (empty($reason)) $errors[] = 'Please provide a reason for the request.';

    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO inventory_requests (staff_id, ticket_id, item_id, quantity, reason) VALUES (?,?,?,?,?)");
        $stmt->execute([$sid, $ticketId, $itemId, $qty, $reason]);
        logAction('Inventory request', 'staff', "Item #$itemId qty $qty");
        setFlash('success', 'Inventory request submitted. You will be notified once the admin reviews it.');
        redirect(BASE_URL . '/modules/staff/inventory_request.php');
    }
}

$items = $pdo->query("SELECT * FROM inventory ORDER BY item_name")->fetchAll();

$myTickets = $pdo->prepare("SELECT t.id, t.title FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE ta.staff_id=? AND t.status IN ('assigned','in_progress','partially_resolved') ORDER BY t.id DESC");
$myTickets->execute([$sid]);
$myTickets = $myTickets->fetchAll();

$myRequests = $pdo->prepare("SELECT ir.*, i.item_name, i.unit, u.name as reviewer_name
    FROM inventory_requests ir
    JOIN inventory i ON i.id = ir.item_id
    LEFT JOIN users u ON u.id = ir.reviewed_by
    WHERE ir.staff_id = ? ORDER BY ir.created_at DESC LIMIT 30");
$myRequests->execute([$sid]);
$myRequests = $myRequests->fetchAll();

// Count unread rejections (seen in last visit - simple: just show all rejections with reason)
$newRejections = array_filter($myRequests, fn($r) => $r['status'] === 'rejected');

$pageTitle = 'Inventory Requests';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Inventory Requests</div></div>
    <main class="content">
        <?= showFlash() ?>

        <!-- Rejection Notices -->
        <?php foreach ($newRejections as $rj): ?>
        <?php if ($rj['rejection_reason']): ?>
        <div class="alert alert-error" data-autohide>
            ❌ Your request for <strong><?= e($rj['item_name']) ?></strong>
            (<?= $rj['quantity'] ?> <?= e($rj['unit']) ?>) was <strong>rejected</strong>.<br>
            <strong>Reason:</strong> <?= e($rejectionReasons[$rj['rejection_reason']] ?? $rj['rejection_reason']) ?>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>

        <div class="page-header">
            <div class="page-header-left"><h1>Inventory Requests</h1><p>Request materials and supplies for maintenance tasks</p></div>
        </div>

        <div class="dashboard-grid">
            <!-- New Request Form -->
            <div class="card">
                <div class="card-header"><h3>New Request</h3></div>
                <div class="card-body">
                    <?php if ($errors): ?>
                    <div class="alert alert-error"><?php foreach($errors as $e) echo '<div>'.e($e).'</div>'; ?></div>
                    <?php endif; ?>
                    <form method="POST" id="invRequestForm">
                        <div class="form-group">
                            <label class="form-label">Item <span class="required">*</span></label>
                            <select name="item_id" class="form-control" required>
                                <option value="">-- Select Item --</option>
                                <?php foreach ($items as $item): ?>
                                <option value="<?= $item['id'] ?>" <?= (($_POST['item_id']??'')==$item['id'])?'selected':'' ?>>
                                    <?= e($item['item_name']) ?> (<?= $item['quantity'] ?> <?= e($item['unit']) ?> available)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Quantity <span class="required">*</span></label>
                            <input type="number" name="quantity" class="form-control" min="1" value="<?= e($_POST['quantity']??'1') ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Related Ticket (optional)</label>
                            <select name="ticket_id" class="form-control">
                                <option value="">-- None --</option>
                                <?php foreach ($myTickets as $t): ?>
                                <option value="<?= $t['id'] ?>">#<?= $t['id'] ?> – <?= e($t['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Reason / Purpose <span class="required">*</span></label>
                            <textarea name="reason" class="form-control" rows="3" placeholder="Why do you need this item?" required><?= e($_POST['reason']??'') ?></textarea>
                        </div>
                        <button type="button" class="btn btn-primary" id="submitInvBtn">📤 Submit Request</button>
                    </form>
                </div>
            </div>

            <!-- Requests History -->
            <div class="card">
                <div class="card-header"><h3>My Request History</h3></div>
                <div class="table-wrapper">
                <?php if (empty($myRequests)): ?>
                <div class="empty-state"><div class="empty-icon">📦</div><h3>No requests yet</h3></div>
                <?php else: ?>
                <table class="table">
                    <thead><tr><th>Item</th><th>Qty</th><th>Status</th><th>Reviewed By</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($myRequests as $r): ?>
                    <?php
                    $badgeCls = ['pending'=>'badge-assigned','fulfilled'=>'badge-resolved','rejected'=>'badge-cancelled'][$r['status']] ?? 'badge-secondary';
                    ?>
                    <tr>
                        <td><?= e($r['item_name']) ?></td>
                        <td><?= $r['quantity'] ?> <?= e($r['unit']) ?></td>
                        <td>
                            <span class="badge <?= $badgeCls ?>"><?= ucfirst($r['status']) ?></span>
                            <?php if ($r['status'] === 'rejected' && $r['rejection_reason']): ?>
                            <div style="font-size:.72rem;color:var(--danger);margin-top:3px;max-width:160px">
                                ↳ <?= e($rejectionReasons[$r['rejection_reason']] ?? $r['rejection_reason']) ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($r['reviewer_name'] ?? '—') ?></td>
                        <td style="font-size:.8rem;color:var(--text-muted)"><?= formatDate($r['created_at'],'d M Y') ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>

<!-- Confirm Submit Modal -->
<div class="modal-overlay" id="confirmInvModal">
    <div class="modal" style="max-width:420px">
        <div class="modal-header"><h3>Confirm Request</h3><button class="modal-close">×</button></div>
        <div class="modal-body" style="text-align:center;padding:24px">
            <div style="font-size:2rem;margin-bottom:10px">📦</div>
            <p style="font-weight:600">Submit this inventory request?</p>
            <p style="color:var(--text-muted);font-size:.875rem;margin-top:6px">Your request will be sent to the admin for approval.</p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Cancel</button>
            <button class="btn btn-primary" id="confirmInvYes">Yes, Submit</button>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
document.getElementById('submitInvBtn').addEventListener('click', function() {
    const form = document.getElementById('invRequestForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    openModal('confirmInvModal');
});
document.getElementById('confirmInvYes').addEventListener('click', function() {
    document.getElementById('invRequestForm').submit();
});
</script>
