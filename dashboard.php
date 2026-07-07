<?php
// dashboard.php
// Dispatcher routing to role-specific dashboard

require_once 'includes/auth.php';

if (!is_logged_in()) {
    header("Location: login.php");
    exit;
}

if ($_SESSION['user_role'] === 'admin') {
    header("Location: admin/users.php");
} else {
    header("Location: teacher/dashboard.php");
}
exit;
