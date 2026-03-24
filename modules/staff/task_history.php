<?php
// File: /modules/staff/task_history.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

$search = trim($_GET['q'] ?? '');
$page = (int)($_GET['page'] ?? 1);
$perPage = 12;

$where = ["ta.staff_id=?", "t.status IN ('resolved','closed','cancelled')"];
$params = [$sid];
if ($search) { $where[] = "(t.title LIKE ? OR u.name LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$whereSQL = implode(' AND ', $where);
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id JOIN users u ON u.id=t.student_id WHERE $whereSQL");
$totalStmt->execute($params);
$total = $totalStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT t.*, u.name as student_name, f.rating
    FROM ticket_assignments ta
    JOIN tickets t ON ta.ticket_id=t.id
    JOIN users u ON u.id=t.student_id
    LEFT JOIN feedback f ON f.ticket_id=t.id
    WHERE $whereSQL
    ORDER BY t.updated_at DESC
    LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$tasks = $stmt->fetchAll();

// Stats
$totalResolved = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE ta.staff_id=? AND t.status IN ('resolved','closed')");
$totalResolved->execute([$sid]); $totalResolved = $totalResolved->fetchColumn();

$avgRating = $pdo->prepare("SELECT AVG(f.rating) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id JOIN feedback f ON f.ticket_id=t.id WHERE ta.staff_id=? AND f.rating IS NOT NULL");
$avgRating->execute([$sid]); $avgRating = round($avgRating->fetchColumn(), 1);

$pageTitle = 'Task History';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Task History</div></div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left"><h1>Task History</h1><p>Completed and closed maintenance tasks</p></div>
        </div>

        <div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
            <div class="stat-card"><div class="stat-icon green">✅</div><div class="stat-info"><div class="stat-number"><?= $totalResolved ?></div><div class="stat-label">Total Completed</div></div></div>
            <div class="stat-card"><div class="stat-icon blue">⭐</div><div class="stat-info"><div class="stat-number"><?= $avgRating ?: '—' ?></div><div class="stat-label">Avg. Rating</div></div></div>
            <div class="stat-card"><div class="stat-icon cyan">📋</div><div class="stat-info"><div class="stat-number"><?= $total ?></div><div class="stat-label">Shown in Filter</div></div></div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Completed Tasks</h3></div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="flex-direction:row;">
                    <div class="search-box"><span>🔍</span><input type="text" name="q" value="<?= e($search) ?>" placeholder="Search by title or student..."></div>
                    <button type="submit" class="btn btn-secondary btn-sm">Search</button>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($tasks)): ?>
                <div class="empty-state"><div class="empty-icon">📁</div><h3>No completed tasks yet</h3></div>
            <?php else: ?>
            <table class="table">
                <thead>
                    <tr><th>ID</th><th>Title</th><th>Student</th><th>Category</th><th>Priority</th><th>Status</th><th>Rating</th><th>Completed</th><th>Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $t): ?>
                <tr>
                    <td><strong>#<?= $t['id'] ?></strong></td>
                    <td><?= e($t['title']) ?></td>
                    <td><?= e($t['student_name']) ?></td>
                    <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                    <td><?= priorityBadge($t['priority']) ?></td>
                    <td><?= statusBadge($t['status']) ?></td>
                    <td style="color:#f59e0b">
                        <?= $t['rating'] ? str_repeat('★',$t['rating']) : '<span style="color:var(--text-light)">No rating</span>' ?>
                    </td>
                    <td style="font-size:.8rem;color:var(--text-muted)"><?= formatDate($t['updated_at'],'d M Y') ?></td>
                    <td><a href="<?= BASE_URL ?>/modules/staff/update_task.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-secondary">View</a></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?><div class="card-footer"><?= paginationLinks($pag,'?q='.urlencode($search)) ?></div><?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
