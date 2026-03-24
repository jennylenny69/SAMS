<?php
// File: /modules/admin/users.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$user = currentUser();
$pdo  = getDBConnection();
$errors = [];

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name   = trim($_POST['name'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $role   = $_POST['role'] ?? '';
        $pass   = $_POST['password'] ?? '';
        $phone  = trim($_POST['phone'] ?? '');
        $dept   = trim($_POST['department'] ?? '');
        $room   = trim($_POST['room_number'] ?? '');

        if (empty($name)) $errors[] = 'Name required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
        if (!in_array($role, ['student','staff','admin'])) $errors[] = 'Valid role required.';
        if (strlen($pass) < 8) $errors[] = 'Password must be 8+ chars.';

        // Check duplicate email
        $check = $pdo->prepare("SELECT id FROM users WHERE email=?");
        $check->execute([$email]);
        if ($check->fetch()) $errors[] = 'Email already registered.';

        if (empty($errors)) {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO users (name,email,password,role,phone,department,room_number) VALUES (?,?,?,?,?,?,?)")
                ->execute([$name,$email,$hash,$role,$phone,$dept,$room]);
            logAction('Create user', 'admin', "User $email ($role) created");
            setFlash('success', "User $name created successfully.");
            redirect(BASE_URL . '/modules/admin/users.php');
        }
    }

    if ($action === 'toggle_status') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid && $uid !== (int)$user['id']) {
            $cur = $pdo->prepare("SELECT status FROM users WHERE id=?");
            $cur->execute([$uid]); $cur = $cur->fetchColumn();
            $new = $cur === 'active' ? 'inactive' : 'active';
            $pdo->prepare("UPDATE users SET status=? WHERE id=?")->execute([$new, $uid]);
            logAction('Toggle user', 'admin', "User #$uid → $new");
            setFlash('success', "User status updated.");
        }
        redirect(BASE_URL . '/modules/admin/users.php');
    }

    if ($action === 'delete') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid && $uid !== (int)$user['id']) {
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
            logAction('Delete user', 'admin', "User #$uid deleted");
            setFlash('success', "User deleted.");
        }
        redirect(BASE_URL . '/modules/admin/users.php');
    }

    if ($action === 'reset_password') {
        $uid  = (int)($_POST['user_id'] ?? 0);
        $pass = $_POST['new_password'] ?? '';
        if ($uid && strlen($pass) >= 8) {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
            logAction('Reset password', 'admin', "User #$uid password reset");
            setFlash('success', 'Password reset successfully.');
        }
        redirect(BASE_URL . '/modules/admin/users.php');
    }
}

$roleFilter = $_GET['role'] ?? '';
$search = trim($_GET['q'] ?? '');
$page = (int)($_GET['page'] ?? 1);
$perPage = 15;

$where = ['1=1']; $params = [];
if ($roleFilter) { $where[] = "role=?"; $params[] = $roleFilter; }
if ($search)     { $where[] = "(name LIKE ? OR email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$whereSQL = implode(' AND ', $where);
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $whereSQL");
$totalStmt->execute($params); $total = $totalStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

$users = $pdo->prepare("SELECT * FROM users WHERE $whereSQL ORDER BY created_at DESC LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$users->execute($params); $users = $users->fetchAll();

$pageTitle = 'User Management';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">User Management</div></div>
    <main class="content">
        <?= showFlash() ?>
        <?php if ($errors): ?><div class="alert alert-error"><?php foreach($errors as $e) echo '<div>'.e($e).'</div>'; ?></div><?php endif; ?>

        <div class="page-header">
            <div class="page-header-left"><h1>User Management</h1><p>Create and manage system users</p></div>
            <button class="btn btn-primary" data-modal="createUserModal">➕ Add User</button>
        </div>

        <div class="card">
            <div class="card-header"><h3>Users (<?= $total ?>)</h3></div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="flex-direction:row;">
                    <div class="search-box"><span>🔍</span><input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name or email..."></div>
                    <select name="role" class="filter-select" data-auto-submit>
                        <option value="">All Roles</option>
                        <option value="student" <?= $roleFilter==='student'?'selected':'' ?>>Students</option>
                        <option value="staff"   <?= $roleFilter==='staff'?'selected':'' ?>>Staff</option>
                        <option value="admin"   <?= $roleFilter==='admin'?'selected':'' ?>>Admins</option>
                    </select>
                </form>
            </div>
            <div class="table-wrapper">
            <table class="table">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Phone</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px">
                            <div class="user-avatar" style="width:32px;height:32px;font-size:.8rem"><?= strtoupper(substr($u['name'],0,1)) ?></div>
                            <div>
                                <div style="font-weight:500"><?= e($u['name']) ?></div>
                                <?php if ($u['department']): ?><div style="font-size:.75rem;color:var(--text-muted)"><?= e($u['department']) ?></div><?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td><?= e($u['email']) ?></td>
                    <td>
                        <?php $roleCls = ['admin'=>'badge-progress','staff'=>'badge-assigned','student'=>'badge-open'][$u['role']]??'badge-open'; ?>
                        <span class="badge <?= $roleCls ?>"><?= ucfirst($u['role']) ?></span>
                    </td>
                    <td><?= e($u['phone'] ?? '—') ?></td>
                    <td>
                        <?php if ($u['status']==='active'): ?>
                            <span class="badge badge-resolved">Active</span>
                        <?php else: ?>
                            <span class="badge badge-cancelled">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:.8rem;color:var(--text-muted)"><?= formatDate($u['created_at'],'d M Y') ?></td>
                    <td>
                        <div class="table-actions">
                            <!-- Toggle Status -->
                            <?php if ($u['id'] != $user['id']): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-secondary"
                                    data-confirm="<?= $u['status']==='active'?'Deactivate':'Activate' ?> this user?">
                                    <?= $u['status']==='active'?'Deactivate':'Activate' ?>
                                </button>
                            </form>
                            <!-- Reset Password -->
                            <button class="btn btn-sm btn-warning" data-modal="resetPwModal<?= $u['id'] ?>">Reset PW</button>
                            <!-- Delete -->
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger" data-confirm="Delete user <?= e($u['name']) ?>? This cannot be undone.">Delete</button>
                            </form>
                            <?php else: ?>
                            <span style="font-size:.78rem;color:var(--text-muted)">You</span>
                            <?php endif; ?>
                        </div>

                        <!-- Reset Password Modal -->
                        <div class="modal-overlay" id="resetPwModal<?= $u['id'] ?>">
                            <div class="modal">
                                <div class="modal-header">
                                    <h3>Reset Password: <?= e($u['name']) ?></h3>
                                    <button class="modal-close">×</button>
                                </div>
                                <div class="modal-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <div class="form-group">
                                            <label class="form-label">New Password</label>
                                            <input type="password" name="new_password" class="form-control" placeholder="Min 8 characters" required>
                                        </div>
                                        <div class="modal-footer" style="padding:0;border:0;margin-top:12px">
                                            <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                                            <button type="submit" class="btn btn-warning">Reset Password</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php if ($pag['total_pages'] > 1): ?><div class="card-footer"><?= paginationLinks($pag,'?role='.urlencode($roleFilter).'&q='.urlencode($search)) ?></div><?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>

<!-- Create User Modal -->
<div class="modal-overlay" id="createUserModal">
    <div class="modal">
        <div class="modal-header"><h3>Add New User</h3><button class="modal-close">×</button></div>
        <div class="modal-body">
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="form-row cols-2">
                    <div class="form-group"><label class="form-label">Full Name <span class="required">*</span></label><input type="text" name="name" class="form-control" required></div>
                    <div class="form-group"><label class="form-label">Email <span class="required">*</span></label><input type="email" name="email" class="form-control" required></div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Role <span class="required">*</span></label>
                        <select name="role" class="form-control" required>
                            <option value="student">Student</option>
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group"><label class="form-label">Department</label><input type="text" name="department" class="form-control"></div>
                    <div class="form-group"><label class="form-label">Room Number</label><input type="text" name="room_number" class="form-control"></div>
                </div>
                <div class="form-group"><label class="form-label">Password <span class="required">*</span></label><input type="password" name="password" class="form-control" placeholder="Min 8 characters" required></div>
                <div class="modal-footer" style="padding:0;border:0;margin-top:12px">
                    <button type="button" class="btn btn-secondary modal-close">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create User</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
