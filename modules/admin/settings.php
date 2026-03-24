<?php
// File: /modules/admin/settings.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_announcement') {
        $title   = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $target  = $_POST['target_role'] ?? 'all';
        if (empty($title) || empty($message)) $errors[] = 'Title and message are required.';
        if (empty($errors)) {
            $pdo->prepare("INSERT INTO announcements (admin_id, title, message, target_role) VALUES (?,?,?,?)")
                ->execute([$user['id'], $title, $message, $target]);
            setFlash('success', 'Announcement posted.');
            redirect(BASE_URL . '/modules/admin/settings.php');
        }
    }

    if ($action === 'toggle_announcement') {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        if ($aid) {
            $cur = $pdo->prepare("SELECT is_active FROM announcements WHERE id=?");
            $cur->execute([$aid]); $cur = $cur->fetchColumn();
            $pdo->prepare("UPDATE announcements SET is_active=? WHERE id=?")->execute([$cur?0:1, $aid]);
            setFlash('success', 'Announcement updated.');
        }
        redirect(BASE_URL . '/modules/admin/settings.php');
    }

    if ($action === 'delete_announcement') {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        if ($aid) { $pdo->prepare("DELETE FROM announcements WHERE id=?")->execute([$aid]); setFlash('success','Deleted.'); }
        redirect(BASE_URL . '/modules/admin/settings.php');
    }

    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        if ($name) {
            $pdo->prepare("UPDATE users SET name=? WHERE id=?")->execute([$name, $user['id']]);
            $_SESSION['name'] = $name;
            setFlash('success', 'Profile updated.'); redirect(BASE_URL . '/modules/admin/settings.php');
        }
    }

    if ($action === 'change_password') {
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id=?");
        $stmt->execute([$user['id']]); $cur = $stmt->fetchColumn();
        if (!password_verify($_POST['current_password']??'', $cur)) $errors[] = 'Current password incorrect.';
        elseif (strlen($_POST['new_password']??'') < 8) $errors[] = 'Password must be 8+ chars.';
        elseif ($_POST['new_password'] !== $_POST['confirm_password']) $errors[] = 'Passwords do not match.';
        if (empty($errors)) {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($_POST['new_password'], PASSWORD_DEFAULT), $user['id']]);
            setFlash('success','Password updated.'); redirect(BASE_URL . '/modules/admin/settings.php');
        }
    }
}

$announcements = $pdo->query("SELECT a.*, u.name as admin_name FROM announcements a JOIN users u ON u.id=a.admin_id ORDER BY a.created_at DESC")->fetchAll();
$fullUser = $pdo->prepare("SELECT * FROM users WHERE id=?"); $fullUser->execute([$user['id']]); $fullUser = $fullUser->fetch();

$pageTitle = 'Settings';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Settings</div></div>
    <main class="content">
        <?= showFlash() ?>
        <?php if ($errors): ?><div class="alert alert-error"><?php foreach($errors as $e) echo e($e).'<br>'; ?></div><?php endif; ?>

        <div class="page-header"><div class="page-header-left"><h1>System Settings</h1><p>Manage announcements and account settings</p></div></div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
            <!-- Post Announcement -->
            <div>
                <div class="card" style="margin-bottom:20px">
                    <div class="card-header"><h3>📢 Post Announcement</h3></div>
                    <div class="card-body">
                        <form method="POST" id="settings_form">
                            <input type="hidden" name="action" value="add_announcement">
                            <div class="form-group1">
                                <label class="form-label">Title <span class="required">*</span></label>
                                <input type="text" name="title" class="form-control" required>
                            <div >
                                <label class="form-label">Message <span class="required">*</span></label>
                                <textarea name="message" class="form-control" rows="3" required></textarea>
                            </div>
                            </div>

                            <div class="form-group2">
                                <label class="form-label">Target Audience</label>
                                <select name="target_role" class="form-control">
                                    <option value="all">Everyone</option>
                                    <option value="student">Students Only</option>
                                    <option value="staff">Staff Only</option>
                                </select>

                            <button type="submit" class="btn btn-primary" style="margin-top: 10px;">📤 Post Announcement</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Admin Profile -->
                <div class="card" style="margin-bottom:20px">
                    <div class="card-header"><h3>👤 My Profile</h3></div>
                    <div class="card-body">
                        <form method="POST" id="settings_form">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="form-group"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?= e($fullUser['name']) ?>" required></div>
                            <div class="form-group"><label class="form-label">Email</label><input class="form-control" value="<?= e($fullUser['email']) ?>" disabled></div>
                            <button type="submit" class="btn btn-primary btn-sm" style="width: max-content;padding:10px">Save Changes</button>
                        </form>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="card">
                    <div class="card-header"><h3>🔒 Change Password</h3></div>
                    <div class="card-body">
                        <form method="POST" id="settings_form">
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control" required></div>
                            <div class="form-group"><label class="form-label">New Password</label><input type="password" name="new_password" class="form-control" required></div>
                            <div class="form-group"><label class="form-label">Confirm Password</label><input type="password" name="confirm_password" class="form-control" required></div>
                            <button type="submit" class="btn btn-warning btn-sm" style="width: max-content;padding:10px">Update Password</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Announcements List -->
            <div class="card">
                <div class="card-header"><h3>Active Announcements (<?= count($announcements) ?>)</h3></div>
                <?php if (empty($announcements)): ?>
                <div class="empty-state"><div class="empty-icon">📢</div><h3>No announcements</h3></div>
                <?php else: ?>
                <div class="card-body" style="display:flex;flex-direction:column;gap:12px">
                <?php foreach ($announcements as $a): ?>
                <div style="border:1px solid var(--border);border-radius:var(--radius-sm);padding:14px;<?= !$a['is_active']?'opacity:.6':'' ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:6px">
                        <strong><?= e($a['title']) ?></strong>
                        <div style="display:flex;gap:6px">
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="toggle_announcement">
                                <input type="hidden" name="announcement_id" value="<?= $a['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-secondary"><?= $a['is_active']?'Deactivate':'Activate' ?></button>
                            </form>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="delete_announcement">
                                <input type="hidden" name="announcement_id" value="<?= $a['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger" data-confirm="Delete this announcement?">Delete</button>
                            </form>
                        </div>
                    </div>
                    <p style="font-size:.82rem;color:var(--text-muted);margin-bottom:8px"><?= e($a['message']) ?></p>
                    <div style="font-size:.75rem;color:var(--text-light)">
                        <?= $a['is_active']?'<span style="color:var(--success)">● Active</span>':'<span style="color:var(--text-light)">○ Inactive</span>' ?>
                        · Target: <?= ucfirst($a['target_role']) ?>
                        · <?= formatDate($a['created_at'],'d M Y') ?>
                        · by <?= e($a['admin_name']) ?>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
