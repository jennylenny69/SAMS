<?php
// File: /modules/staff/dashboard.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

// Stats for this staff member
$assigned = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE ta.staff_id=? AND t.status='assigned'");
$assigned->execute([$sid]); $assigned = $assigned->fetchColumn();

$inProgress = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE ta.staff_id=? AND t.status='in_progress'");
$inProgress->execute([$sid]); $inProgress = $inProgress->fetchColumn();

$completed = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta JOIN tickets t ON ta.ticket_id=t.id WHERE ta.staff_id=? AND t.status IN ('resolved','closed')");
$completed->execute([$sid]); $completed = $completed->fetchColumn();

// Overdue tickets (past SLA deadline and not resolved)
$overdue = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta
    JOIN tickets t ON ta.ticket_id=t.id
    JOIN sla_tracking s ON s.ticket_id=t.id
    WHERE ta.staff_id=? AND t.status NOT IN ('resolved','closed','cancelled')
    AND s.deadline < NOW()");
$overdue->execute([$sid]); $overdue = $overdue->fetchColumn();

// Active tasks (assigned + in_progress)
$activeTasks = $pdo->prepare("SELECT t.*, s.name as student_name, s.room_number,
    sl.deadline, sl.status as sla_status
    FROM ticket_assignments ta
    JOIN tickets t ON ta.ticket_id = t.id
    JOIN users s ON s.id = t.student_id
    LEFT JOIN sla_tracking sl ON sl.ticket_id = t.id
    WHERE ta.staff_id = ? AND t.status IN ('assigned','in_progress')
    ORDER BY FIELD(t.priority,'emergency','high','medium','low'), sl.deadline ASC
    LIMIT 8");
$activeTasks->execute([$sid]);
$tasks = $activeTasks->fetchAll();

$pageTitle = 'Staff Dashboard';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Staff Dashboard</div>
        <div class="topbar-actions">
            <div class="topbar-user">
                <div class="user-avatar" style="width:32px;height:32px;font-size:.8rem"><?= strtoupper(substr($user['name'],0,1)) ?></div>
                <div>
                    <div class="user-name"><?= e($user['name']) ?></div>
                    <div class="user-role">Maintenance Staff</div>
                </div>
            </div>
        </div>
    </div>
    <main class="content">
        <?= showFlash() ?>

        <div class="page-header">
            <div class="page-header-left">
                <h1>Welcome, <?= e(explode(' ',$user['name'])[0]) ?>! 🔧</h1>
                <p><?= date('l, d F Y') ?> — Here are your active tasks</p>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue">📋</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $assigned ?></div>
                    <div class="stat-label">Assigned Tasks</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon cyan">⚙️</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $inProgress ?></div>
                    <div class="stat-label">In Progress</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green">✅</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $completed ?></div>
                    <div class="stat-label">Completed</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon red">⚠️</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $overdue ?></div>
                    <div class="stat-label">Overdue</div>
                </div>
            </div>
        </div>

        <!-- Active Tasks -->
        <div class="card">
            <div class="card-header">
                <h3>Active Tasks</h3>
                <a href="<?= BASE_URL ?>/modules/staff/tasks.php" class="btn btn-secondary btn-sm">View All</a>
            </div>
            <div class="table-wrapper">
            <?php if (empty($tasks)): ?>
                <div class="empty-state">
                    <div class="empty-icon">🎉</div>
                    <h3>No active tasks</h3>
                    <p>You have no pending tasks at the moment.</p>
                </div>
            <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title</th>
                        <th>Student / Room</th>
                        <th>Category</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>SLA Deadline</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $t): ?>
                    <?php $isEmergency = $t['priority'] === 'emergency'; ?>
                    <tr <?= $isEmergency ? 'style="background:#fff1f2"' : '' ?>>
                        <td><strong>#<?= $t['id'] ?></strong></td>
                        <td>
                            <?php if ($isEmergency): ?>
                                <span style="color:var(--danger);font-weight:700">🚨 </span>
                            <?php endif; ?>
                            <?= e($t['title']) ?>
                        </td>
                        <td>
                            <div><?= e($t['student_name']) ?></div>
                            <div style="font-size:.75rem;color:var(--text-muted)"><?= e($t['room_number'] ?? 'N/A') ?></div>
                        </td>
                        <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                        <td><?= priorityBadge($t['priority']) ?></td>
                        <td><?= statusBadge($t['status']) ?></td>
                        <td>
                            <?php if ($t['deadline']): ?>
                                <?php $slaSt = getSlaStatus($t['deadline']); ?>
                                <span class="sla-<?= $slaSt ?>">
                                    <?= $slaSt === 'breached' ? '❌ ' : ($slaSt === 'at_risk' ? '⚠️ ' : '✅ ') ?>
                                    <?= formatDate($t['deadline'], 'd M H:i') ?>
                                </span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= BASE_URL ?>/modules/staff/update_task.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary">Update</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
