<?php
// File: /modules/admin/inventory_requests.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();

$rejectionReasons = [
    'out_of_stock'       => 'Out of stock in inventory',
    'not_yet_available'  => 'Not yet available in inventory',
    'type_not_available' => 'Type not available in inventory',
    'parts_wont_fit'     => 'Current parts available may not work (not fit)',
];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reqId  = (int)($_POST['request_id'] ?? 0);

    if ($action === 'approve' && $reqId) {
        // Fetch request details
        $req = $pdo->prepare("SELECT ir.*, i.quantity as stock_qty FROM inventory_requests ir JOIN inventory i ON i.id=ir.item_id WHERE ir.id=?");
        $req->execute([$reqId]); $req = $req->fetch();

        if ($req && $req['status'] === 'pending') {
            // Deduct stock
            $pdo->prepare("UPDATE inventory SET quantity = GREATEST(0, quantity - ?) WHERE id=?")
                ->execute([$req['quantity'], $req['item_id']]);
            // Mark fulfilled
            $pdo->prepare("UPDATE inventory_requests SET status='fulfilled', reviewed_by=?, reviewed_at=NOW(), rejection_reason=NULL WHERE id=?")
                ->execute([$user['id'], $reqId]);
            logAction('Approve inv request', 'admin', "Request #$reqId approved & fulfilled");
            setFlash('success', "Request #$reqId approved. Stock deducted.");
        }
    }

    if ($action === 'reject' && $reqId) {
        $reason = $_POST['rejection_reason'] ?? '';
        if (!array_key_exists($reason, $rejectionReasons)) {
            setFlash('error', 'Please select a valid rejection reason.');
        } else {
            $pdo->prepare("UPDATE inventory_requests SET status='rejected', reviewed_by=?, reviewed_at=NOW(), rejection_reason=? WHERE id=?")
                ->execute([$user['id'], $reason, $reqId]);
            logAction('Reject inv request', 'admin', "Request #$reqId rejected: $reason");
            setFlash('success', "Request #$reqId rejected. Staff will be notified.");
        }
    }

    redirect(BASE_URL . '/modules/admin/inventory_requests.php');
}

// Filters
$statusFilter = $_GET['status'] ?? '';
$page         = (int)($_GET['page'] ?? 1);
$perPage      = 15;

$where  = ['1=1']; $params = [];
if ($statusFilter) { $where[] = "ir.status=?"; $params[] = $statusFilter; }
$whereSQL = implode(' AND ', $where);

$total = $pdo->prepare("SELECT COUNT(*) FROM inventory_requests ir WHERE $whereSQL");
$total->execute($params); $total = $total->fetchColumn();
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT ir.*, i.item_name, i.unit, i.quantity as stock_qty,
    u.name as staff_name, rv.name as reviewer_name,
    t.title as ticket_title
    FROM inventory_requests ir
    JOIN inventory i ON i.id = ir.item_id
    JOIN users u ON u.id = ir.staff_id
    LEFT JOIN users rv ON rv.id = ir.reviewed_by
    LEFT JOIN tickets t ON t.id = ir.ticket_id
    WHERE $whereSQL
    ORDER BY FIELD(ir.status,'pending','approved','fulfilled','rejected'), ir.created_at DESC
    LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$requests = $stmt->fetchAll();

$pending = $pdo->query("SELECT COUNT(*) FROM inventory_requests WHERE status='pending'")->fetchColumn();

$pageTitle = 'Staff Inventory Requests';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Staff Inventory Requests</div>
    </div>
    <main class="content">
        <?= showFlash() ?>

        <div class="page-header">
            <div class="page-header-left">
                <h1>Staff Inventory Requests</h1>
                <p>Review and action material requests from maintenance staff</p>
            </div>
            <?php if ($pending > 0): ?>
            <div class="alert alert-warning" style="margin:0;padding:10px 16px">
                ⏳ <strong><?= $pending ?></strong> pending request<?= $pending > 1 ? 's' : '' ?> awaiting review
            </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>All Requests (<?= $total ?>)</h3>
            </div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls">
                    <select name="status" class="filter-select" data-auto-submit>
                        <option value="">All Statuses</option>
                        <option value="pending"   <?= $statusFilter==='pending'?'selected':'' ?>>Pending</option>
                        <option value="fulfilled" <?= $statusFilter==='fulfilled'?'selected':'' ?>>Approved / Fulfilled</option>
                        <option value="rejected"  <?= $statusFilter==='rejected'?'selected':'' ?>>Rejected</option>
                    </select>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($requests)): ?>
            <div class="empty-state"><div class="empty-icon">📦</div><h3>No requests found</h3></div>
            <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Staff Member</th>
                        <th>Item Requested</th>
                        <th>Qty</th>
                        <th>Stock Available</th>
                        <th>Related Ticket</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Reviewed By</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $r): ?>
                <?php
                $badgeCls = ['pending'=>'badge-assigned','fulfilled'=>'badge-resolved','rejected'=>'badge-cancelled'][$r['status']] ?? 'badge-secondary';
                $stockOk  = $r['stock_qty'] >= $r['quantity'];
                ?>
                <tr>
                    <td><strong>#<?= $r['id'] ?></strong></td>
                    <td><?= e($r['staff_name']) ?></td>
                    <td><strong><?= e($r['item_name']) ?></strong></td>
                    <td><?= $r['quantity'] ?> <?= e($r['unit']) ?></td>
                    <td>
                        <span class="stock-badge <?= $r['stock_qty'] == 0 ? 'stock-empty' : ($r['stock_qty'] <= 5 ? 'stock-low' : 'stock-ok') ?>">
                            <?= $r['stock_qty'] ?> <?= e($r['unit']) ?>
                        </span>
                    </td>
                    <td><?= $r['ticket_title'] ? '<span class="chip">#'.e($r['ticket_id']).' '.e(substr($r['ticket_title'],0,25)).'</span>' : '—' ?></td>
                    <td style="max-width:160px;font-size:.82rem;color:var(--text-muted)">
                        <?= e(substr($r['reason'],0,60)) ?><?= strlen($r['reason'])>60?'...':'' ?>
                    </td>
                    <td><span class="badge <?= $badgeCls ?>"><?= ucfirst($r['status']) ?></span></td>
                    <td style="font-size:.82rem">
                        <?= $r['reviewer_name'] ? e($r['reviewer_name']) : '—' ?>
                        <?php if ($r['status'] === 'rejected' && $r['rejection_reason']): ?>
                        <div style="font-size:.72rem;color:var(--danger);margin-top:2px">
                            <?= e($rejectionReasons[$r['rejection_reason']] ?? $r['rejection_reason']) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:.78rem;color:var(--text-muted)"><?= formatDate($r['created_at'],'d M Y') ?></td>
                    <td>
                    <?php if ($r['status'] === 'pending'): ?>
                        <div class="table-actions">
                            <!-- Approve -->
                            <button class="btn btn-sm btn-success" data-modal="approveModal<?= $r['id'] ?>">✓ Approve</button>
                            <!-- Reject -->
                            <button class="btn btn-sm btn-danger" data-modal="rejectModal<?= $r['id'] ?>">✗ Reject</button>
                        </div>

                        <!-- Approve Confirm Modal -->
                        <div class="modal-overlay" id="approveModal<?= $r['id'] ?>">
                            <div class="modal" style="max-width:420px">
                                <div class="modal-header"><h3>Approve Request</h3><button class="modal-close">×</button></div>
                                <div class="modal-body" style="text-align:center;padding:24px">
                                    <div style="font-size:2rem;margin-bottom:10px">✅</div>
                                    <p style="font-weight:600">Approve this inventory request?</p>
                                    <p style="color:var(--text-muted);font-size:.875rem;margin-top:8px">
                                        <strong><?= $r['quantity'] ?> <?= e($r['unit']) ?></strong> of <strong><?= e($r['item_name']) ?></strong>
                                        will be deducted from stock.<br>
                                        Current stock: <strong><?= $r['stock_qty'] ?> <?= e($r['unit']) ?></strong>
                                        <?php if (!$stockOk): ?><br><span style="color:var(--danger)">⚠️ Insufficient stock!</span><?php endif; ?>
                                    </p>
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-secondary modal-close">Cancel</button>
                                    <form method="POST" style="display:inline">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                                        <button type="submit" class="btn btn-success">Yes, Approve</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Reject with Reason Modal -->
                        <div class="modal-overlay" id="rejectModal<?= $r['id'] ?>">
                            <div class="modal" style="max-width:480px">
                                <div class="modal-header"><h3>Reject Request #<?= $r['id'] ?></h3><button class="modal-close">×</button></div>
                                <div class="modal-body">
                                    <p style="color:var(--text-muted);font-size:.875rem;margin-bottom:16px">
                                        Rejecting: <strong><?= $r['quantity'] ?> <?= e($r['unit']) ?></strong>
                                        of <strong><?= e($r['item_name']) ?></strong>
                                        requested by <strong><?= e($r['staff_name']) ?></strong>
                                    </p>
                                    <form method="POST" id="rejectForm<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                                        <div class="form-group">
                                            <label class="form-label">Reason for Rejection <span class="required">*</span></label>
                                            <?php foreach ($rejectionReasons as $val => $label): ?>
                                            <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:var(--radius-sm);margin-bottom:8px;cursor:pointer;transition:background .15s" class="rejection-option">
                                                <input type="radio" name="rejection_reason" value="<?= $val ?>" required style="margin-top:3px;flex-shrink:0">
                                                <span style="font-size:.875rem"><?= e($label) ?></span>
                                            </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="modal-footer" style="padding:0;border:0;margin-top:8px">
                                            <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                                            <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <span style="font-size:.78rem;color:var(--text-muted)">—</span>
                    <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?>
            <div class="card-footer"><?= paginationLinks($pag,'?status='.urlencode($statusFilter)) ?></div>
            <?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
// Highlight radio selection
document.querySelectorAll('.rejection-option').forEach(label => {
    label.querySelector('input').addEventListener('change', function() {
        document.querySelectorAll('.rejection-option').forEach(l => l.style.background = '');
        label.style.background = 'var(--danger-light)';
        label.style.borderColor = 'var(--danger)';
    });
});
</script>
