<?php
// File: /modules/admin/dashboard.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();

// Key stats
$totalTickets  = $pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
$openTickets   = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='open'")->fetchColumn();
$inProgress    = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('assigned','in_progress')")->fetchColumn();
$resolvedToday = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('resolved','closed') AND DATE(updated_at)=CURDATE()")->fetchColumn();
$totalUsers    = $pdo->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();
$totalStaff    = $pdo->query("SELECT COUNT(*) FROM users WHERE role='staff'")->fetchColumn();
$pendingInv    = $pdo->query("SELECT COUNT(*) FROM inventory_requests WHERE status='pending'")->fetchColumn();
$slaBreached   = $pdo->query("SELECT COUNT(*) FROM sla_tracking s JOIN tickets t ON t.id=s.ticket_id WHERE s.deadline < NOW() AND t.status NOT IN ('resolved','closed','cancelled')")->fetchColumn();
$avgRating     = round($pdo->query("SELECT AVG(rating) FROM feedback")->fetchColumn(), 1);

// Tickets by status (for doughnut chart)
$byStatus = $pdo->query("SELECT status, COUNT(*) as cnt FROM tickets GROUP BY status")->fetchAll();
$statusLabels = json_encode(array_column($byStatus, 'status'));
$statusData   = json_encode(array_column($byStatus, 'cnt'));

// Tickets by category (bar chart)
$byCategory = $pdo->query("SELECT category, COUNT(*) as cnt FROM tickets GROUP BY category ORDER BY cnt DESC")->fetchAll();
$catLabels = json_encode(array_column($byCategory, 'category'));
$catData   = json_encode(array_column($byCategory, 'cnt'));

// Last 7 days ticket trends
$trend = $pdo->query("SELECT DATE(created_at) as d, COUNT(*) as cnt FROM tickets WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(created_at) ORDER BY d")->fetchAll();
$trendLabels = json_encode(array_column($trend, 'd'));
$trendData   = json_encode(array_column($trend, 'cnt'));

// Recent tickets
$recent = $pdo->query("SELECT t.*, u.name as student_name, s.name as staff_name
    FROM tickets t JOIN users u ON u.id=t.student_id
    LEFT JOIN ticket_assignments ta ON ta.ticket_id=t.id
    LEFT JOIN users s ON s.id=ta.staff_id
    ORDER BY t.created_at DESC LIMIT 6")->fetchAll();

// Staff workload
$staffLoad = $pdo->query("SELECT u.name, COUNT(ta.id) as active_tasks
    FROM users u LEFT JOIN ticket_assignments ta ON ta.staff_id=u.id
    LEFT JOIN tickets t ON t.id=ta.ticket_id AND t.status IN ('assigned','in_progress')
    WHERE u.role='staff' AND u.status='active'
    GROUP BY u.id, u.name ORDER BY active_tasks DESC LIMIT 5")->fetchAll();

$pageTitle = 'Admin Dashboard';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Admin Dashboard</div>
        <div class="topbar-actions">
            <div class="topbar-user">
                <div class="user-avatar" style="width:32px;height:32px;font-size:.8rem"><?= strtoupper(substr($user['name'],0,1)) ?></div>
                <div><div class="user-name"><?= e($user['name']) ?></div><div class="user-role">Administrator</div></div>
            </div>
        </div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <div class="page-header">
            <div class="page-header-left">
                <h1>System Overview</h1>
                <p><?= date('l, d F Y') ?> — NIPA Maintenance Management</p>
            </div>
            <div style="display:flex;gap:8px">
                <a href="<?= BASE_URL ?>/modules/admin/tickets.php" class="btn btn-primary">🎫 Manage Tickets</a>
                <a href="<?= BASE_URL ?>/modules/admin/reports.php" class="btn btn-secondary">📈 Reports</a>
            </div>
        </div>

        <!-- Key Metrics -->
        <div class="stats-grid" style="grid-template-columns:repeat(4,1fr)">
            <div class="stat-card">
                <div class="stat-icon blue">🎫</div>
                <div class="stat-info"><div class="stat-number"><?= $totalTickets ?></div><div class="stat-label">Total Tickets</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange">🔓</div>
                <div class="stat-info"><div class="stat-number"><?= $openTickets ?></div><div class="stat-label">Open (Unassigned)</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon cyan">⚙️</div>
                <div class="stat-info"><div class="stat-number"><?= $inProgress ?></div><div class="stat-label">In Progress</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green">✅</div>
                <div class="stat-info"><div class="stat-number"><?= $resolvedToday ?></div><div class="stat-label">Resolved Today</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue">👥</div>
                <div class="stat-info"><div class="stat-number"><?= $totalUsers ?></div><div class="stat-label">Active Users</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon cyan">🔧</div>
                <div class="stat-info"><div class="stat-number"><?= $totalStaff ?></div><div class="stat-label">Staff Members</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon red">⏱️</div>
                <div class="stat-info"><div class="stat-number"><?= $slaBreached ?></div><div class="stat-label">SLA Breached</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green">⭐</div>
                <div class="stat-info"><div class="stat-number"><?= $avgRating ?: '—' ?></div><div class="stat-label">Avg. Satisfaction</div></div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="dashboard-grid" style="margin-bottom:20px">
            <div class="card">
                <div class="card-header"><h3>Ticket Trends (Last 7 Days)</h3></div>
                <div class="card-body"><canvas id="trendChart" height="120"></canvas></div>
            </div>
            <div class="card">
                <div class="card-header"><h3>Tickets by Status</h3></div>
                <div class="card-body"><canvas id="statusChart" height="120"></canvas></div>
            </div>
        </div>

        <div class="dashboard-grid">
            <!-- Recent Tickets -->
            <div class="card">
                <div class="card-header">
                    <h3>Recent Tickets</h3>
                    <a href="<?= BASE_URL ?>/modules/admin/tickets.php" class="btn btn-secondary btn-sm">View All</a>
                </div>
                <div class="table-wrapper">
                <table class="table">
                    <thead><tr><th>ID</th><th>Title</th><th>Priority</th><th>Status</th><th>Student</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $t): ?>
                    <tr>
                        <td><strong>#<?= $t['id'] ?></strong></td>
                        <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($t['title']) ?></td>
                        <td><?= priorityBadge($t['priority']) ?></td>
                        <td><?= statusBadge($t['status']) ?></td>
                        <td><?= e($t['student_name']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

            <!-- Staff Workload + Quick Actions -->
            <div style="display:flex;flex-direction:column;gap:16px">
                <div class="card">
                    <div class="card-header"><h3>Staff Workload</h3></div>
                    <div class="card-body">
                    <?php foreach ($staffLoad as $s): ?>
                    <div style="margin-bottom:14px">
                        <div style="display:flex;justify-content:space-between;margin-bottom:4px;font-size:.875rem">
                            <span><?= e($s['name']) ?></span>
                            <span style="font-weight:600"><?= $s['active_tasks'] ?> tasks</span>
                        </div>
                        <div class="progress">
                            <?php $pct = min(100, $s['active_tasks'] * 10); ?>
                            <div class="progress-bar <?= $pct > 70 ? 'red' : ($pct > 40 ? 'orange' : '') ?>"
                                 style="width:<?= $pct ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3>Quick Actions</h3></div>
                    <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                        <a href="<?= BASE_URL ?>/modules/admin/tickets.php?status=open" class="btn btn-outline">
                            🎫 Assign Open Tickets (<?= $openTickets ?>)
                        </a>
                        <a href="<?= BASE_URL ?>/modules/admin/inventory.php" class="btn btn-outline">
                            📦 Review Inventory Requests (<?= $pendingInv ?>)
                        </a>
                        <a href="<?= BASE_URL ?>/modules/admin/sla.php" class="btn btn-outline">
                            ⏱️ SLA Breaches (<?= $slaBreached ?>)
                        </a>
                        <a href="<?= BASE_URL ?>/modules/admin/users.php" class="btn btn-outline">
                            👥 Manage Users
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
initBarChart('trendChart', <?= $trendLabels ?>, <?= $trendData ?>, 'Tickets Submitted');
initDoughnutChart('statusChart', <?= $statusLabels ?>, <?= $statusData ?>);
</script>
