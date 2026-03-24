<?php
// File: /index.php
// SAMS Entry Point — redirect to login or appropriate dashboard

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (isLoggedIn()) {
    $role = $_SESSION['role'];
    redirect(BASE_URL . "/modules/$role/dashboard.php");
} else {
    redirect(BASE_URL . '/modules/auth/login.php');
}
