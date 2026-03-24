<?php
// File: /modules/staff/profile.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('staff');
$user = currentUser();
$pdo  = getDBConnection();

$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $dept  = trim($_POST['department'] ?? '');
        if (empty($name)) $errors[] = 'Name is required.';
        if (empty($errors)) {
            $pdo->prepare("UPDATE users SET name=?, phone=?, department=? WHERE id=?")->execute([$name,$phone,$dept,$user['id']]);
            $_SESSION['name'] = $name;
            setFlash('success', 'Profile updated.');
            redirect(BASE_URL . '/modules/staff/profile.php');
        }
    }
    if ($action === 'change_password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $con = $_POST['confirm_password'] ?? '';
        if (!password_verify($cur, $profile['password'])) $errors[] = 'Current password incorrect.';
        elseif (strlen($new) < 8) $errors[] = 'New password too short.';
        elseif ($new !== $con) $errors[] = 'Passwords do not match.';
        if (empty($errors)) {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);
            setFlash('success', 'Password changed.');
            redirect(BASE_URL . '/modules/staff/profile.php');
        }
    }
}

$stmt->execute([$user['id']]); $profile = $stmt->fetch();

$pageTitle = 'My Profile';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/staff_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">My Profile</div></div>
    <main class="content">
        <?= showFlash() ?>
        <?php if ($errors): ?><div class="alert alert-error"><?php foreach($errors as $e) echo e($e).'<br>'; ?></div><?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
            <div class="card">
                <div class="card-header"><h3>Personal Information</h3></div>
                <div class="card-body">
                    <div style="display:flex;align-items:center;gap:16px;margin-bottom:24px">
                        <div class="profile-avatar-lg"><?= strtoupper(substr($profile['name'],0,1)) ?></div>
                        <div>
                            <div style="font-weight:700;font-size:1.1rem"><?= e($profile['name']) ?></div>
                            <div style="color:var(--text-muted);font-size:.875rem"><?= e($profile['email']) ?></div>
                            <span class="chip" style="margin-top:4px">Maintenance Staff</span>
                        </div>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" value="<?= e($profile['name']) ?>" required></div>
                        <div class="form-group"><label class="form-label">Email</label><input class="form-control" value="<?= e($profile['email']) ?>" disabled></div>
                        <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($profile['phone']??'') ?>"></div>
                        <div class="form-group"><label class="form-label">Department</label><input type="text" name="department" class="form-control" value="<?= e($profile['department']??'') ?>"></div>
                        <button type="submit" class="btn btn-primary">💾 Save Changes</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3>Change Password</h3></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-group"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control" required></div>
                        <div class="form-group"><label class="form-label">New Password</label><input type="password" name="new_password" class="form-control" required placeholder="Min 8 chars"></div>
                        <div class="form-group"><label class="form-label">Confirm Password</label><input type="password" name="confirm_password" class="form-control" required></div>
                        <button type="submit" class="btn btn-warning">🔒 Update Password</button>
                    </form>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
