<?php
// File: /modules/admin/reports.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$pdo = getDBConnection();

// Date range filter
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');

// Summary stats for range
$rangeStats = $pdo->prepare("SELECT
    COUNT(*) as total,
    SUM(status='open') as open,
    SUM(status IN ('assigned','in_progress')) as in_progress,
    SUM(status IN ('resolved','closed')) as resolved,
    SUM(priority='emergency') as emergency,
    SUM(priority='high') as high
    FROM tickets WHERE DATE(created_at) BETWEEN ? AND ?");
$rangeStats->execute([$from, $to]);
$rs = $rangeStats->fetch();

// By category
$byCat = $pdo->prepare("SELECT category, COUNT(*) as cnt FROM tickets WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY category ORDER BY cnt DESC");
$byCat->execute([$from,$to]); $byCat = $byCat->fetchAll();

// By status
$bySt = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM tickets WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status");
$bySt->execute([$from,$to]); $bySt = $bySt->fetchAll();

// Staff performance
$staffPerf = $pdo->prepare("SELECT u.name,
    COUNT(DISTINCT ta.ticket_id) as assigned,
    SUM(t.status IN ('resolved','closed')) as resolved,
    ROUND(AVG(f.rating),1) as avg_rating
    FROM users u
    LEFT JOIN ticket_assignments ta ON ta.staff_id=u.id
    LEFT JOIN tickets t ON t.id=ta.ticket_id
    LEFT JOIN feedback f ON f.ticket_id=t.id
    WHERE u.role='staff'
    GROUP BY u.id, u.name ORDER BY resolved DESC");
$staffPerf->execute(); $staffPerf = $staffPerf->fetchAll();

// Daily trend
$daily = $pdo->prepare("SELECT DATE(created_at) as d, COUNT(*) as cnt FROM tickets WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d");
$daily->execute([$from,$to]); $daily = $daily->fetchAll();

$catLabels  = json_encode(array_column($byCat,'category'));
$catData    = json_encode(array_column($byCat,'cnt'));
$stLabels   = json_encode(array_column($bySt,'status'));
$stData     = json_encode(array_column($bySt,'cnt'));
$dayLabels  = json_encode(array_column($daily,'d'));
$dayData    = json_encode(array_column($daily,'cnt'));

$pageTitle = 'Reports & Analytics';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Reports & Analytics</div></div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left"><h1>Reports & Analytics</h1><p>System performance insights</p></div>
            <button class="btn btn-secondary" data-print>🖨️ Print Report</button>
        </div>

        <!-- Date Range Filter -->
        <div class="card" style="margin-bottom:20px">
            <div class="card-body" style="padding:14px 20px">
                <form method="GET" style="flex-direction:row;">
                    <label style="font-weight:500;font-size:.875rem">Date Range:</label>
                    <input type="date" name="from" value="<?= e($from) ?>" class="form-control" style="width:160px">
                    <span style="color:var(--text-muted)">to</span>
                    <input type="date" name="to" value="<?= e($to) ?>" class="form-control" style="width:160px">
                    <button type="submit" class="btn btn-primary btn-sm">Apply Filter</button>
                    <a href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>" class="btn btn-secondary btn-sm">This Month</a>
                    <a href="?from=<?= date('Y-01-01') ?>&to=<?= date('Y-12-31') ?>" class="btn btn-secondary btn-sm">This Year</a>
                </form>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="stats-grid" style="grid-template-columns:repeat(6,1fr);margin-bottom:20px">
            <div class="stat-card"><div class="stat-icon blue">📋</div><div class="stat-info"><div class="stat-number"><?= $rs['total'] ?></div><div class="stat-label">Total</div></div></div>
            <div class="stat-card"><div class="stat-icon orange">🔓</div><div class="stat-info"><div class="stat-number"><?= $rs['open'] ?></div><div class="stat-label">Open</div></div></div>
            <div class="stat-card"><div class="stat-icon cyan">⚙️</div><div class="stat-info"><div class="stat-number"><?= $rs['in_progress'] ?></div><div class="stat-label">In Progress</div></div></div>
            <div class="stat-card"><div class="stat-icon green">✅</div><div class="stat-info"><div class="stat-number"><?= $rs['resolved'] ?></div><div class="stat-label">Resolved</div></div></div>
            <div class="stat-card"><div class="stat-icon red">🚨</div><div class="stat-info"><div class="stat-number"><?= $rs['emergency'] ?></div><div class="stat-label">Emergency</div></div></div>
            <div class="stat-card"><div class="stat-icon orange">🔴</div><div class="stat-info"><div class="stat-number"><?= $rs['high'] ?></div><div class="stat-label">High Priority</div></div></div>
        </div>

        <!-- Charts Row -->
        <div class="dashboard-grid" style="margin-bottom:20px">
            <div class="card">
                <div class="card-header"><h3>Daily Ticket Volume</h3></div>
                <div class="card-body"><canvas id="dailyChart" height="120"></canvas></div>
            </div>
            <div class="card">
                <div class="card-header"><h3>Tickets by Category</h3></div>
                <div class="card-body"><canvas id="catChart" height="120"></canvas></div>
            </div>
        </div>

        <!-- Staff Performance Table -->
        <div class="card" style="margin-bottom:20px">
            <div class="card-header"><h3>Staff Performance</h3></div>
            <div class="table-wrapper">
            <table class="table">
                <thead><tr><th>Staff Member</th><th>Assigned</th><th>Resolved</th><th>Resolution Rate</th><th>Avg. Rating</th></tr></thead>
                <tbody>
                <?php foreach ($staffPerf as $s): ?>
                <?php $rate = $s['assigned'] > 0 ? round($s['resolved']/$s['assigned']*100) : 0; ?>
                <tr>
                    <td><?= e($s['name']) ?></td>
                    <td><?= (int)$s['assigned'] ?></td>
                    <td><?= (int)$s['resolved'] ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;justify-content:center">
                            <div class="progress" style="width:80px"><div class="progress-bar <?= $rate<50?'red':($rate<80?'orange':'green') ?>" style="width:<?= $rate ?>%"></div></div>
                            <span style="font-size:.82rem"><?= $rate ?>%</span>
                        </div>
                    </td>
                    <td style="color:#f59e0b"><?= $s['avg_rating'] ? str_repeat('★',(int)$s['avg_rating']).'  '.$s['avg_rating'] : '—' ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <!-- Category Breakdown Table -->
        <div class="card">
            <div class="card-header"><h3>Category Breakdown</h3></div>
            <div class="table-wrapper">
            <table class="table">
                <thead><tr><th>Category</th><th>Count</th><th>Share</th><th>Volume</th></tr></thead>
                <tbody>
                <?php foreach ($byCat as $c): $pct = $rs['total'] > 0 ? round($c['cnt']/$rs['total']*100) : 0; ?>
                <tr>
                    <td><span class="chip"><?= ucfirst($c['category']) ?></span></td>
                    <td><strong><?= $c['cnt'] ?></strong></td>
                    <td><?= $pct ?>%</td>
                    <td style="width:200px"><div class="progress" style="width:inherit"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
<script>
initBarChart('dailyChart', <?= $dayLabels ?>, <?= $dayData ?>, 'Tickets per Day');
initBarChart('catChart', <?= $catLabels ?>, <?= $catData ?>, 'Tickets by Category');
</script>
