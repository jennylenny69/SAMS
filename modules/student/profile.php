<?php
// File: /modules/student/profile.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();

// Fetch full user record
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name   = trim($_POST['name'] ?? '');
        $phone  = trim($_POST['phone'] ?? '');
        $room   = trim($_POST['room_number'] ?? '');

        if (empty($name)) $errors[] = 'Name is required.';

        if (empty($errors)) {
            $upd = $pdo->prepare("UPDATE users SET name=?, phone=?, room_number=? WHERE id=?");
            $upd->execute([$name, $phone, $room, $user['id']]);
            $_SESSION['name'] = $name;
            logAction('Update profile', 'student', 'Profile updated');
            setFlash('success', 'Profile updated successfully.');
            redirect(BASE_URL . '/modules/student/profile.php');
        }
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $profile['password'])) {
            $errors[] = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $user['id']]);
            logAction('Change password', 'student', 'Password changed');
            setFlash('success', 'Password changed successfully.');
            redirect(BASE_URL . '/modules/student/profile.php');
        }
    }
}

// Re-fetch after update
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$pageTitle = 'My Profile';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">My Profile</div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <?php if ($errors): ?>
            <div class="alert alert-error"><?php foreach($errors as $e) echo '<div>'.e($e).'</div>'; ?></div>
        <?php endif; ?>

        <div class="page-header">
            <div class="page-header-left">
                <h1>My Profile</h1>
                <p>Manage your account information and password</p>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
            <!-- Profile Info -->
            <div class="card">
                <div class="card-header"><h3>Personal Information</h3></div>
                <div class="card-body">
                    <div style="display:flex;align-items:center;gap:16px;margin-bottom:24px">
                        <div class="profile-avatar-lg"><?= strtoupper(substr($profile['name'],0,1)) ?></div>
                        <div>
                            <div style="font-weight:700;font-size:1.1rem"><?= e($profile['name']) ?></div>
                            <div style="color:var(--text-muted);font-size:.875rem"><?= e($profile['email']) ?></div>
                            <span class="chip" style="margin-top:4px">Student</span>
                        </div>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-group">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?= e($profile['name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" class="form-control" value="<?= e($profile['email']) ?>" disabled>
                            <div class="form-text">Email cannot be changed. Contact admin if needed.</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($profile['phone'] ?? '') ?>" placeholder="+260 9X XXX XXXX">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Room Number</label>
                            <input type="text" name="room_number" class="form-control" value="<?= e($profile['room_number'] ?? '') ?>" placeholder="e.g. Block B, Room 204">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Member Since</label>
                            <input type="text" class="form-control" value="<?= formatDate($profile['created_at'], 'd F Y') ?>" disabled>
                        </div>
                        <button type="submit" class="btn btn-primary">💾 Save Changes</button>
                    </form>
                </div>
            </div>

            <!-- Change Password -->
            <div class="card">
                <div class="card-header"><h3>Change Password</h3></div>
                <div class="card-body">
                    <p style="color:var(--text-muted);font-size:.875rem;margin-bottom:20px">
                        Use a strong password with at least 8 characters, including numbers and symbols.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-group">
                            <label class="form-label">Current Password <span class="required">*</span></label>
                            <input type="password" name="current_password" class="form-control" required placeholder="Enter current password">
                        </div>
                        <div class="form-group">
                            <label class="form-label">New Password <span class="required">*</span></label>
                            <input type="password" name="new_password" class="form-control" required placeholder="Min. 8 characters">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Confirm New Password <span class="required">*</span></label>
                            <input type="password" name="confirm_password" class="form-control" required placeholder="Repeat new password">
                        </div>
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
