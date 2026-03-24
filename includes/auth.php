<?php
// File: /includes/auth.php
// Session management and access control

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Require a logged-in user, redirect to login if not
 */
function requireLogin(): void {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/auth/login.php');
        exit;
    }
}

/**
 * Require a specific role
 */
function requireRole(string $role): void {
    requireLogin();
    if ($_SESSION['role'] !== $role) {
        // Redirect to their own dashboard
        $dashboards = [
            'student' => BASE_URL . '/modules/student/dashboard.php',
            'staff'   => BASE_URL . '/modules/staff/dashboard.php',
            'admin'   => BASE_URL . '/modules/admin/dashboard.php',
        ];
        header('Location: ' . ($dashboards[$_SESSION['role']] ?? BASE_URL . '/modules/auth/login.php'));
        exit;
    }
}

/**
 * Check if logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

/**
 * Get current user info from session
 */
function currentUser(): array {
    return [
        'id'   => $_SESSION['user_id'] ?? null,
        'name' => $_SESSION['name'] ?? '',
        'role' => $_SESSION['role'] ?? '',
        'email'=> $_SESSION['email'] ?? '',
    ];
}

/**
 * Log an action to audit_logs
 */
function logAction(string $action, string $module = '', string $details = ''): void {
    $pdo = getDBConnection();
    $userId = $_SESSION['user_id'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, module, details, ip_address) VALUES (?,?,?,?,?)");
    $stmt->execute([$userId, $action, $module, $details, $ip]);
}
