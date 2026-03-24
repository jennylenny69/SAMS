<?php
// File: /layouts/student_sidebar.php
$user = currentUser();
$initial = strtoupper(substr($user['name'], 0, 1));
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <div class="brand-icon">🏠</div>
            <span><?= APP_NAME ?></span>
        </div>
    </div>
    <div class="sidebar-user">
        <div class="user-avatar"><?= $initial ?></div>
        <div class="user-info">
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-role">Student</div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-label">Main Menu</div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'dashboard') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/dashboard.php">
                <span class="nav-icon">📊</span> Dashboard
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'submit_request') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/submit_request.php">
                <span class="nav-icon">➕</span> Submit Request
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'my_requests') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/my_requests.php">
                <span class="nav-icon">📋</span> My Requests
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'notifications') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/notifications.php">
                <span class="nav-icon">🔔</span> Notifications
                <?php
                // Count pending verifications
                $pendingVerifCount = $pdo->prepare("SELECT COUNT(*) FROM tickets t
                    LEFT JOIN ticket_verifications tv ON tv.ticket_id=t.id AND tv.student_id=t.student_id
                    WHERE t.student_id=? AND t.status IN ('resolved','partially_resolved') AND tv.id IS NULL");
                $pendingVerifCount->execute([$user['id']]);
                $vCount = $pendingVerifCount->fetchColumn();
                if ($vCount > 0): ?>
                    <span class="badge-count"><?= $vCount ?></span>
                <?php endif; ?>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'feedback') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/feedback.php">
                <span class="nav-icon">⭐</span> Feedback
            </a>
        </div>
        <div class="nav-section-label" style="margin-top:8px">Account</div>
        <div class="nav-item">
            <a class="nav-link <?= strpos($_SERVER['PHP_SELF'],'profile') ? 'active':'' ?>"
               href="<?= BASE_URL ?>/modules/student/profile.php">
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
