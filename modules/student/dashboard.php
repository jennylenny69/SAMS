<?php
// File: /modules/student/dashboard.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

// Stats
$total     = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE student_id=?");
$total->execute([$sid]); $total = $total->fetchColumn();

$open      = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE student_id=? AND status='open'");
$open->execute([$sid]); $open = $open->fetchColumn();

$inProgress= $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE student_id=? AND status IN ('assigned','in_progress')");
$inProgress->execute([$sid]); $inProgress = $inProgress->fetchColumn();

$resolved  = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE student_id=? AND status IN ('resolved','closed')");
$resolved->execute([$sid]); $resolved = $resolved->fetchColumn();

// Recent tickets
$recent = $pdo->prepare("SELECT * FROM tickets WHERE student_id=? ORDER BY created_at DESC LIMIT 5");
$recent->execute([$sid]);
$recentTickets = $recent->fetchAll();

// Announcements
$announcements = $pdo->query("SELECT * FROM announcements WHERE is_active=1 AND target_role IN ('all','student') ORDER BY created_at DESC LIMIT 3")->fetchAll();

$pageTitle = 'Student Dashboard';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn" id="menuBtn">☰</button>
        <div class="topbar-title">Dashboard</div>
        <div class="topbar-actions">
            <div class="topbar-user">
                <div class="user-avatar" style="width:32px;height:32px;font-size:.8rem"><?= strtoupper(substr($user['name'],0,1)) ?></div>
                <div>
                    <div class="user-name"><?= e($user['name']) ?></div>
                    <div class="user-role">Student</div>
                </div>
            </div>
        </div>
    </div>
    <main class="content">
        <?= showFlash() ?>

        <?php
        // Check for pending work verifications
        $pendingV = $pdo->prepare("SELECT COUNT(*) FROM tickets t
            LEFT JOIN ticket_verifications tv ON tv.ticket_id=t.id AND tv.student_id=t.student_id
            WHERE t.student_id=? AND t.status IN ('resolved','partially_resolved') AND tv.id IS NULL");
        $pendingV->execute([$sid]); $pendingV = $pendingV->fetchColumn();
        if ($pendingV > 0): ?>
        <div class="alert alert-info" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
            <span>🔔 <strong><?= $pendingV ?> maintenance request<?= $pendingV>1?'s':'' ?></strong> have been marked as resolved — please confirm whether the work was done.</span>
            <a href="<?= BASE_URL ?>/modules/student/notifications.php" class="btn btn-primary btn-sm">Confirm Now →</a>
        </div>
        <?php endif; ?>

        <?php foreach ($announcements as $ann): ?>
        <div class="announcement-banner">
            <span class="announce-icon">📢</span>
            <div>
                <strong><?= e($ann['title']) ?></strong><br>
                <small><?= e($ann['message']) ?></small>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="page-header">
            <div class="page-header-left">
                <h1>Welcome back, <?= e(explode(' ', $user['name'])[0]) ?>! 👋</h1>
                <p>Here's an overview of your maintenance requests</p>
            </div>
            <a href="<?= BASE_URL ?>/modules/student/submit_request.php" class="btn btn-primary">
                ➕ New Request
            </a>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue">📋</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $total ?></div>
                    <div class="stat-label">Total Requests</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange">🔓</div>
                <div class="stat-info">
                    <div class="stat-number"><?= $open ?></div>
                    <div class="stat-label">Open Requests</div>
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
                    <div class="stat-number"><?= $resolved ?></div>
                    <div class="stat-label">Resolved</div>
                </div>
            </div>
        </div>

        <!-- Recent Requests Table -->
        <div class="card">
            <div class="card-header">
                <h3>Recent Requests</h3>
                <a href="<?= BASE_URL ?>/modules/student/my_requests.php" class="btn btn-secondary btn-sm">View All</a>
            </div>
            <div class="card-body" style="padding:0">
                <?php if (empty($recentTickets)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">🔧</div>
                        <h3>No requests yet</h3>
                        <p>Submit your first maintenance request to get started.</p>
                        <a href="<?= BASE_URL ?>/modules/student/submit_request.php" class="btn btn-primary" style="margin-top:12px">Submit Request</a>
                    </div>
                <?php else: ?>
                <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentTickets as $t): ?>
                        <tr>
                            <td><strong>#<?= $t['id'] ?></strong></td>
                            <td><?= e($t['title']) ?></td>
                            <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                            <td><?= priorityBadge($t['priority']) ?></td>
                            <td><?= statusBadge($t['status']) ?></td>
                            <td><?= formatDate($t['created_at'], 'd M Y') ?></td>
                            <td>
                                <a href="<?= BASE_URL ?>/modules/student/my_requests.php?view=<?= $t['id'] ?>"
                                   class="btn btn-sm btn-outline">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
