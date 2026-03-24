<?php
// File: /modules/auth/logout.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

if (isLoggedIn()) {
    logAction('Logout', 'auth', 'User logged out');
}
session_destroy();
header('Location: ' . BASE_URL . '/modules/auth/login.php');
exit;
