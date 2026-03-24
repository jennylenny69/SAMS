<?php
// File: /modules/admin/sla.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$pdo = getDBConnection();

// Update SLA statuses
$pdo->query("UPDATE sla_tracking s JOIN tickets t ON t.id=s.ticket_id
    SET s.status='breached', s.breached_at=IF(s.breached_at IS NULL, NOW(), s.breached_at)
    WHERE s.deadline < NOW() AND t.status NOT IN ('resolved','closed','cancelled') AND s.status != 'breached'");

// All active tickets with SLA
$stmt = $pdo->query("SELECT t.*, u.name as student_name, s.name as staff_name,
    sl.deadline, sl.status as sla_status, sl.sla_hours
    FROM tickets t
    JOIN users u ON u.id=t.student_id
    LEFT JOIN ticket_assignments ta ON ta.ticket_id=t.id
    LEFT JOIN users s ON s.id=ta.staff_id
    JOIN sla_tracking sl ON sl.ticket_id=t.id
    WHERE t.status NOT IN ('resolved','closed','cancelled')
    ORDER BY FIELD(sl.status,'breached','at_risk','on_track'), sl.deadline ASC");
$tickets = $stmt->fetchAll();

$breached  = array_filter($tickets, fn($t) => getSlaStatus($t['deadline']) === 'breached');
$atRisk    = array_filter($tickets, fn($t) => getSlaStatus($t['deadline']) === 'at_risk');
$onTrack   = array_filter($tickets, fn($t) => getSlaStatus($t['deadline']) === 'on_track');

$pageTitle = 'SLA Monitoring';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">SLA Monitoring</div></div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left"><h1>SLA Monitoring</h1><p>Track service level agreement compliance for active tickets</p></div>
        </div>

        <div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
            <div class="stat-card"><div class="stat-icon red">❌</div><div class="stat-info"><div class="stat-number"><?= count($breached) ?></div><div class="stat-label">SLA Breached</div></div></div>
            <div class="stat-card"><div class="stat-icon orange">⚠️</div><div class="stat-info"><div class="stat-number"><?= count($atRisk) ?></div><div class="stat-label">At Risk (&lt;1 hour)</div></div></div>
            <div class="stat-card"><div class="stat-icon green">✅</div><div class="stat-info"><div class="stat-number"><?= count($onTrack) ?></div><div class="stat-label">On Track</div></div></div>
        </div>

        <?php if (!empty($breached)): ?>
        <div class="card" style="margin-bottom:16px;border-color:var(--danger)">
            <div class="card-header" style="background:var(--danger-light)">
                <h3 style="color:var(--danger)">❌ SLA Breached (<?= count($breached) ?>)</h3>
            </div>
            <?= renderSlaTable($breached) ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($atRisk)): ?>
        <div class="card" style="margin-bottom:16px;border-color:var(--warning)">
            <div class="card-header" style="background:var(--warning-light)">
                <h3 style="color:var(--warning)">⚠️ At Risk — Deadline Within 1 Hour (<?= count($atRisk) ?>)</h3>
            </div>
            <?= renderSlaTable($atRisk) ?>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><h3>✅ On Track (<?= count($onTrack) ?>)</h3></div>
            <?= renderSlaTable($onTrack) ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<?php
function renderSlaTable(array $tickets): string {
    if (empty($tickets)) return '<div class="empty-state" style="padding:30px"><p>None</p></div>';
    $html = '<div class="table-wrapper"><table class="table"><thead><tr><th>ID</th><th>Title</th><th>Priority</th><th>Student</th><th>Staff</th><th>SLA Hours</th><th>Deadline</th><th>Time Left</th><th>Action</th></tr></thead><tbody>';
    foreach ($tickets as $t) {
        $slaSt = getSlaStatus($t['deadline']);
        $diff  = strtotime($t['deadline']) - time();
        $timeLeft = $diff < 0 ? '<span class="sla-breached">'.abs(round($diff/3600,1)).'h overdue</span>'
            : '<span class="sla-'.($diff<3600?'at_risk':'on_track').'">'.round($diff/3600,1).'h left</span>';
        $html .= "<tr>";
        $html .= "<td><strong>#".$t['id']."</strong></td>";
        $html .= "<td>".e($t['title'])."</td>";
        $html .= "<td>".priorityBadge($t['priority'])."</td>";
        $html .= "<td>".e($t['student_name'])."</td>";
        $html .= "<td>".e($t['staff_name']??'Unassigned')."</td>";
        $html .= "<td>".$t['sla_hours']."h</td>";
        $html .= "<td style='font-size:.82rem'>".formatDate($t['deadline'])."</td>";
        $html .= "<td>$timeLeft</td>";
        $html .= "<td><a href='".BASE_URL."/modules/admin/tickets.php?status={$t['status']}' class='btn btn-sm btn-outline'>View</a></td>";
        $html .= "</tr>";
    }
    $html .= '</tbody></table></div>';
    return $html;
}
?>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
