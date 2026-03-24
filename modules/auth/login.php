<?php
// File: /modules/auth/login.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $role = $_SESSION['role'];
    redirect(BASE_URL . "/modules/$role/dashboard.php");
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
    } else {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Set session
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];

            logAction('Login', 'auth', 'User logged in');

            $dashboards = [
                'student' => BASE_URL . '/modules/student/dashboard.php',
                'staff'   => BASE_URL . '/modules/staff/dashboard.php',
                'admin'   => BASE_URL . '/modules/admin/dashboard.php',
            ];
            redirect($dashboards[$user['role']]);
        } else {
            $error = 'Invalid email or password. Please try again.';
            logAction('Failed login', 'auth', "Email: $email");
        }
    }
}
$pageTitle = 'Login';
$bodyClass = 'auth-page';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — SAMS | NIPA</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-logo">
        <div class="logo-icon">🏠</div>
        <h1><?= APP_NAME ?></h1>
        <p><?= APP_INSTITUTION ?></p>
    </div>
    <h2>Welcome back</h2>
    <p>Sign in to your account to continue</p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="" style="display: flex;flex-direction: column;gap:10px">
        <div class="form-group">
            <label class="form-label" for="email">Email Address</label>
            <input type="email" id="email" name="email" class="form-control"
                   placeholder="your@email.com" required
                   value="<?= e($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="password">
                Password
                <a href="<?= BASE_URL ?>/modules/auth/forgot_password.php"
                   style="float:right;font-weight:400;font-size:.8rem">Forgot password?</a>
            </label>
            <div style="position:relative">
                <input type="password" id="password" name="password" class="form-control"
                       placeholder="••••••••" required>
                <button type="button" data-toggle-password="password"
                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:.9rem">👁</button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:8px">
            Sign In →
        </button>
    </form>

    <div style="margin-top:24px;padding-top:20px;border-top:1px solid var(--border);font-size:.8rem;color:var(--text-muted);text-align:center">
        <strong>Demo Accounts:</strong><br>
        Admin: admin@nipa.ac.zm | Staff: staff@nipa.ac.zm | Student: student@nipa.ac.zm<br>
        Password for all: <code>password</code>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
</body>
</html>
