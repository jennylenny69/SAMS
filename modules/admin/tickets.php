<?php
// File: /modules/admin/tickets.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'] ?? '';
    $ticketId = (int)($_POST['ticket_id'] ?? 0);

    if ($action === 'assign' && $ticketId) {
        $staffId = (int)($_POST['staff_id'] ?? 0);
        if ($staffId) {
            // Remove old assignment
            $pdo->prepare("DELETE FROM ticket_assignments WHERE ticket_id=?")->execute([$ticketId]);
            // Insert new
            $pdo->prepare("INSERT INTO ticket_assignments (ticket_id, staff_id, assigned_by) VALUES (?,?,?)")->execute([$ticketId, $staffId, $user['id']]);
            // Update ticket status
            $pdo->prepare("UPDATE tickets SET status='assigned' WHERE id=? AND status='open'")->execute([$ticketId]);
            // History
            $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, old_status, new_status, note) VALUES (?,?,?,?,?)")
                ->execute([$ticketId, $user['id'], 'open', 'assigned', 'Assigned by admin.']);
            logAction('Assign ticket', 'admin', "Ticket #$ticketId → Staff #$staffId");
            setFlash('success', "Ticket #$ticketId assigned successfully.");
        }
    }

    if ($action === 'close' && $ticketId) {
        $pdo->prepare("UPDATE tickets SET status='closed' WHERE id=?")->execute([$ticketId]);
        $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, old_status, new_status, note) VALUES (?,?,?,?,?)")
            ->execute([$ticketId, $user['id'], null, 'closed', 'Closed by admin.']);
        logAction('Close ticket', 'admin', "Ticket #$ticketId closed");
        setFlash('success', "Ticket #$ticketId closed.");
    }

    if ($action === 'auto_assign') {
        // Auto-assign all open tickets to the staff with fewest active tasks
        $openList = $pdo->query("SELECT id FROM tickets WHERE status='open'")->fetchAll();
        $staffQ   = $pdo->query("SELECT u.id, COUNT(ta.id) as tasks FROM users u LEFT JOIN ticket_assignments ta ON ta.staff_id=u.id LEFT JOIN tickets t ON t.id=ta.ticket_id AND t.status IN ('assigned','in_progress') WHERE u.role='staff' AND u.status='active' GROUP BY u.id ORDER BY tasks ASC");
        $staffList = $staffQ->fetchAll();
        if (!empty($staffList) && !empty($openList)) {
            $i = 0;
            foreach ($openList as $t) {
                $staff = $staffList[$i % count($staffList)];
                $pdo->prepare("INSERT IGNORE INTO ticket_assignments (ticket_id, staff_id, assigned_by) VALUES (?,?,?)")->execute([$t['id'], $staff['id'], $user['id']]);
                $pdo->prepare("UPDATE tickets SET status='assigned' WHERE id=?")->execute([$t['id']]);
                $pdo->prepare("INSERT INTO ticket_history (ticket_id, user_id, new_status, note) VALUES (?,?,'assigned',?)")
                    ->execute([$t['id'], $user['id'], 'Auto-assigned by system.']);
                $i++;
            }
            logAction('Auto-assign', 'admin', count($openList).' tickets auto-assigned');
            setFlash('success', count($openList) . ' tickets auto-assigned.');
        }
    }

    redirect(BASE_URL . '/modules/admin/tickets.php');
}

// Filters
$statusFilter   = $_GET['status'] ?? '';
$priorityFilter = $_GET['priority'] ?? '';
$search = trim($_GET['q'] ?? '');
$page = (int)($_GET['page'] ?? 1);
$perPage = 15;

$where = ['1=1'];
$params = [];
if ($statusFilter) { $where[] = "t.status=?"; $params[] = $statusFilter; }
if ($priorityFilter) { $where[] = "t.priority=?"; $params[] = $priorityFilter; }
if ($search) { $where[] = "(t.title LIKE ? OR u.name LIKE ? OR t.description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }

$whereSQL = implode(' AND ', $where);
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN users u ON u.id=t.student_id WHERE $whereSQL");
$totalStmt->execute($params); $total = $totalStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT t.*, u.name as student_name, s.name as staff_name, s.id as staff_id, sl.deadline
    FROM tickets t JOIN users u ON u.id=t.student_id
    LEFT JOIN ticket_assignments ta ON ta.ticket_id=t.id
    LEFT JOIN users s ON s.id=ta.staff_id
    LEFT JOIN sla_tracking sl ON sl.ticket_id=t.id
    WHERE $whereSQL ORDER BY FIELD(t.priority,'emergency','high','medium','low'), t.created_at DESC
    LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// Staff list for assignment dropdown
$staffList = $pdo->query("SELECT id, name FROM users WHERE role='staff' AND status='active' ORDER BY name")->fetchAll();
$openCount = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='open'")->fetchColumn();

$pageTitle = 'Ticket Management';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Ticket Management</div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <div class="page-header">
            <div class="page-header-left"><h1>Ticket Management</h1><p>Manage and assign all maintenance tickets</p></div>
            <div style="display:flex;gap:8px">
                <?php if ($openCount > 0): ?>
                <form method="POST" style="display:inline">
                    <input type="hidden" name="action" value="auto_assign">
                    <button type="submit" class="btn btn-success"
                        data-confirm="Auto-assign <?= $openCount ?> open tickets to staff by workload?">
                        🤖 Auto-Assign (<?= $openCount ?>)
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>All Tickets (<?= $total ?>)</h3></div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="flex-direction:row;">
                    <div class="search-box">
                        <span>🔍</span>
                        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search tickets, students...">
                    </div>
                    <select name="status" class="filter-select" data-auto-submit>
                        <option value="">All Statuses</option>
                        <?php foreach (['open','assigned','in_progress','on_hold','resolved','closed','cancelled'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="priority" class="filter-select" data-auto-submit>
                        <option value="">All Priorities</option>
                        <?php foreach (['emergency','high','medium','low'] as $p): ?>
                        <option value="<?= $p ?>" <?= $priorityFilter===$p?'selected':'' ?>><?= ucfirst($p) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($tickets)): ?>
            <div class="empty-state"><div class="empty-icon">🎫</div><h3>No tickets found</h3></div>
            <?php else: ?>
            <table class="table">
                <thead>
                    <tr><th>ID</th><th>Title</th><th>Student</th><th>Category</th><th>Priority</th><th>Status</th><th>Assigned To</th><th>SLA</th><th>Date</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t): ?>
                <tr <?= $t['priority']==='emergency'?'style="background:#fff1f2"':'' ?>>
                    <td><strong>#<?= $t['id'] ?></strong></td>
                    <td style="max-width:180px"><div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                        <?= $t['priority']==='emergency'?'🚨 ':'' ?><?= e($t['title']) ?>
                    </div></td>
                    <td><?= e($t['student_name']) ?></td>
                    <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                    <td><?= priorityBadge($t['priority']) ?></td>
                    <td><?= statusBadge($t['status']) ?></td>
                    <td>
                        <?php if ($t['staff_name']): ?>
                            <span style="font-size:.85rem">🔧 <?= e($t['staff_name']) ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-light);font-size:.82rem">Unassigned</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($t['deadline']): $slaSt = getSlaStatus($t['deadline']); ?>
                        <span class="sla-<?= $slaSt ?>" style="font-size:.78rem">
                            <?= $slaSt==='breached'?'❌':($slaSt==='at_risk'?'⚠️':'✅') ?>
                            <?= formatDate($t['deadline'],'d M H:i') ?>
                        </span>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td style="font-size:.78rem;color:var(--text-muted)"><?= formatDate($t['created_at'],'d M Y') ?></td>
                    <td>
                        <div class="table-actions">
                            <!-- Assign button -->
                            <?php if (!in_array($t['status'],['resolved','closed','cancelled'])): ?>
                            <button class="btn btn-sm btn-primary" data-modal="assignModal<?= $t['id'] ?>">Assign</button>
                            <?php endif; ?>
                            <!-- Close button -->
                            <?php if (!in_array($t['status'],['closed','cancelled'])): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="close">
                                <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-secondary" data-confirm="Close ticket #<?= $t['id'] ?>?">Close</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <!-- Assign Modal -->
                        <div class="modal-overlay" id="assignModal<?= $t['id'] ?>">
                            <div class="modal">
                                <div class="modal-header">
                                    <h3>Assign Ticket #<?= $t['id'] ?></h3>
                                    <button class="modal-close">×</button>
                                </div>
                                <div class="modal-body">
                                    <p style="margin-bottom:16px;font-size:.875rem;color:var(--text-muted)"><?= e($t['title']) ?></p>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="assign">
                                        <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                        <div class="form-group">
                                            <label class="form-label">Select Staff Member</label>
                                            <select name="staff_id" class="form-control" required>
                                                <option value="">-- Choose Staff --</option>
                                                <?php foreach ($staffList as $st): ?>
                                                <option value="<?= $st['id'] ?>" <?= $t['staff_id']==$st['id']?'selected':'' ?>><?= e($st['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="modal-footer" style="padding:0;border:0;margin-top:16px">
                                            <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                                            <button type="submit" class="btn btn-primary">Assign ✓</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?>
            <div class="card-footer"><?= paginationLinks($pag, '?status='.urlencode($statusFilter).'&priority='.urlencode($priorityFilter).'&q='.urlencode($search)) ?></div>
            <?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
