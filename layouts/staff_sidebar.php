<?php
// File: /layouts/staff_sidebar.php
$user = currentUser();
$initial = strtoupper(substr($user['name'], 0, 1));

// Count pending tasks for badge
$pdo = getDBConnection();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM ticket_assignments ta 
    JOIN tickets t ON ta.ticket_id = t.id 
    WHERE ta.staff_id = ? AND t.status IN ('assigned','in_progress')");
$stmt->execute([$user['id']]);
$taskCount = $stmt->fetchColumn();
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <div class="brand-icon">🔧</div>
            <span><?= APP_NAME ?></span>
        </div>
    </div>
    <div class="sidebar-user">
        <div class="user-avatar"><?= $initial ?></div>
        <div class="user-info">
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-role">Maintenance Staff</div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-label">Main Menu</div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/staff/dashboard.php">
                <span class="nav-icon">📊</span> Dashboard
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/staff/tasks.php">
                <span class="nav-icon">🔧</span> My Tasks
                <?php if ($taskCount > 0): ?>
                    <span class="badge-count"><?= $taskCount ?></span>
                <?php endif; ?>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/staff/task_history.php">
                <span class="nav-icon">📁</span> Task History
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/staff/inventory_request.php">
                <span class="nav-icon">📦</span> Inventory Requests
            </a>
        </div>
        <div class="nav-section-label" style="margin-top:8px">Account</div>
        <div class="nav-item">
            <a class="nav-link" href="<?= BASE_URL ?>/modules/staff/profile.php">
                <span class="nav-icon">👤</span> Profile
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
