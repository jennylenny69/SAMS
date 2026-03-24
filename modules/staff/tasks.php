<?php
// File: /modules/staff/tasks.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$page = (int)($_GET['page'] ?? 1);
$perPage = 12;

$where = ["ta.staff_id = ?"];
$params = [$sid];

if ($statusFilter) { $where[] = "t.status = ?"; $params[] = $statusFilter; }
if ($search) { $where[] = "(t.title LIKE ? OR t.description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$whereSQL = implode(' AND ', $where);

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE $whereSQL");
$totalStmt->execute($params);
$total = $totalStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT t.*, u.name as student_name, u.room_number, sl.deadline
    FROM ticket_assignments ta
    JOIN tickets t ON ta.ticket_id = t.id
    JOIN users u ON u.id = t.student_id
    LEFT JOIN sla_tracking sl ON sl.ticket_id = t.id
    WHERE $whereSQL
    ORDER BY FIELD(t.priority,'emergency','high','medium','low'), t.created_at DESC
    LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$tasks = $stmt->fetchAll();

$pageTitle = 'My Tasks';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">My Tasks</div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <div class="page-header">
            <div class="page-header-left">
                <h1>My Tasks</h1>
                <p>All maintenance tickets assigned to you</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Tasks (<?= $total ?>)</h3>
            </div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="flex-direction:row;">
                    <div class="search-box">
                        <span>🔍</span>
                        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search tasks...">
                    </div>
                    <select name="status" class="filter-select" data-auto-submit>
                        <option value="">All Statuses</option>
                        <?php foreach (['assigned','in_progress','on_hold','resolved'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($tasks)): ?>
                <div class="empty-state"><div class="empty-icon">✅</div><h3>No tasks found</h3></div>
            <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th><th>Title</th><th>Student</th>
                        <th>Category</th><th>Priority</th><th>Status</th>
                        <th>SLA</th><th>Date</th><th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $t): ?>
                <tr <?= $t['priority']==='emergency'?'style="background:#fff1f2"':'' ?>>
                    <td><strong>#<?= $t['id'] ?></strong></td>
                    <td>
                        <?= $t['priority']==='emergency'?'🚨 ':'' ?>
                        <?= e($t['title']) ?>
                    </td>
                    <td><?= e($t['student_name']) ?><br><small style="color:var(--text-muted)"><?= e($t['room_number']??'') ?></small></td>
                    <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                    <td><?= priorityBadge($t['priority']) ?></td>
                    <td><?= statusBadge($t['status']) ?></td>
                    <td>
                        <?php if ($t['deadline']): $slaSt = getSlaStatus($t['deadline']); ?>
                        <span class="sla-<?= $slaSt ?>" style="font-size:.8rem">
                            <?= $slaSt==='breached'?'❌':($slaSt==='at_risk'?'⚠️':'✅') ?>
                            <?= formatDate($t['deadline'],'d M H:i') ?>
                        </span>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td style="font-size:.8rem;color:var(--text-muted)"><?= formatDate($t['created_at'],'d M Y') ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>/modules/staff/update_task.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary">Update</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?>
            <div class="card-footer"><?= paginationLinks($pag, '?status='.urlencode($statusFilter).'&q='.urlencode($search)) ?></div>
            <?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
