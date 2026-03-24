<?php
// File: /layouts/admin_sidebar.php
$user = currentUser();
$initial = strtoupper(substr($user['name'], 0, 1));

$pdo = getDBConnection();
// Count open tickets
$openTickets = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='open'")->fetchColumn();
// Count pending inventory requests
$pendingInv = $pdo->query("SELECT COUNT(*) FROM inventory_requests WHERE status='pending'")->fetchColumn();
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <div class="brand-icon">⚙️</div>
            <span><?= APP_NAME ?></span>
        </div>
    </div>
    <div class="sidebar-user">
        <div class="user-avatar"><?= $initial ?></div>
        <div class="user-info">
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-role">Administrator</div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-label">Main Menu</div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/dashboard.php">
                <span class="nav-icon">📊</span> Dashboard
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/tickets.php">
                <span class="nav-icon">🎫</span> Ticket Management
                <?php if ($openTickets > 0): ?>
                    <span class="badge-count"><?= $openTickets ?></span>
                <?php endif; ?>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/users.php">
                <span class="nav-icon">👥</span> User Management
            </a>
        </div>
        <div class="nav-section-label" style="margin-top:4px">Operations</div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/inventory.php">
                <span class="nav-icon">📦</span> Inventory
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/inventory_requests.php">
                <span class="nav-icon">📋</span> Staff Inv. Requests
                <?php if ($pendingInv > 0): ?>
                    <span class="badge-count"><?= $pendingInv ?></span>
                <?php endif; ?>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/sla.php">
                <span class="nav-icon">⏱️</span> SLA Monitoring
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/reports.php">
                <span class="nav-icon">📈</span> Reports & Analytics
            </a>
        </div>
        <div class="nav-section-label" style="margin-top:4px">Quality</div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/feedback.php">
                <span class="nav-icon">⭐</span> Feedback
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/audit_logs.php">
                <span class="nav-icon">🔍</span> Audit Logs
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/admin/settings.php">
                <span class="nav-icon">⚙️</span> Settings
            </a>
        </div>
    </nav>
    <div class="sidebar-footer">
        <a href="<?= BASE_URL ?>/modules/auth/logout.php">
            <span>🚪</span> Sign Out
        </a>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
