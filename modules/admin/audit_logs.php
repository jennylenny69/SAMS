<?php
// File: /modules/admin/audit_logs.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$pdo = getDBConnection();

$search = trim($_GET['q'] ?? '');
$module = $_GET['module'] ?? '';
$page   = (int)($_GET['page'] ?? 1);
$perPage = 20;

$where = ['1=1']; $params = [];
if ($search) { $where[] = "(al.action LIKE ? OR u.name LIKE ? OR al.details LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($module) { $where[] = "al.module=?"; $params[] = $module; }

$whereSQL = implode(' AND ', $where);

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id WHERE $whereSQL");
$totalStmt->execute($params); $total = $totalStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT al.*, u.name as user_name, u.role as user_role
    FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id
    WHERE $whereSQL ORDER BY al.timestamp DESC
    LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $pdo->query("SELECT DISTINCT module FROM audit_logs WHERE module IS NOT NULL AND module != '' ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Audit Logs';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Audit Logs</div></div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left"><h1>Audit Logs</h1><p>Track all user actions in the system</p></div>
        </div>

        <div class="card">
            <div class="card-header"><h3>System Logs (<?= number_format($total) ?> records)</h3></div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="display:flex; flex-direction:row;">
                    <div class="search-box"><span>🔍</span><input type="text" name="q" value="<?= e($search) ?>" placeholder="Search action, user, details..."></div>
                    <select name="module" class="filter-select" data-auto-submit>
                        <option value="">All Modules</option>
                        <?php foreach ($modules as $m): ?>
                        <option value="<?= e($m) ?>" <?= $module===$m?'selected':'' ?>><?= ucfirst($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Search</button>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($logs)): ?>
            <div class="empty-state"><div class="empty-icon">📋</div><h3>No logs found</h3></div>
            <?php else: ?>
            <table class="table">
                <thead><tr><th>Timestamp</th><th>User</th><th>Role</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                <tr>
                    <td style="font-size:.8rem;white-space:nowrap"><?= formatDate($log['timestamp']) ?></td>
                    <td><?= e($log['user_name'] ?? 'System') ?></td>
                    <td>
                        <?php if ($log['user_role']): ?>
                        <?php $cls = ['admin'=>'badge-progress','staff'=>'badge-assigned','student'=>'badge-open'][$log['user_role']]??''; ?>
                        <span class="badge <?= $cls ?>"><?= ucfirst($log['user_role']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= $log['module'] ? '<span class="chip">'.e($log['module']).'</span>' : '—' ?></td>
                    <td style="font-weight:500"><?= e($log['action']) ?></td>
                    <td style="font-size:.82rem;color:var(--text-muted);max-width:250px"><?= e(substr($log['details']??'',0,80)) ?></td>
                    <td style="font-size:.78rem;color:var(--text-muted)"><?= e($log['ip_address'] ?? '—') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?><div class="card-footer"><?= paginationLinks($pag,'?module='.urlencode($module).'&q='.urlencode($search)) ?></div><?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
