<?php
// auth_check.php
session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php?message=Please login to access this page.');
    exit;
}

// Check if session is still valid (optional: add session timeout)
$max_session_time = 120; // 1 hour
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > $max_session_time)) {
    session_destroy();
    header('Location: login.php?message=Session expired. Please login again.');
    exit;
}

// Update session time on each request
$_SESSION['login_time'] = time();

// Role-based access control (optional - customize as needed)
$current_page = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['role'];

// Define allowed pages for each role (you can customize this)
$allowed_pages = [
    'admin' => ['dashboard.php', 'manage_users.php', 'reports.php'],
    'staff' => ['dashboard.php', 'attendance.php', 'reports.php'],
    'teacher' => ['dashboard.php', 'attendance.php', 'grades.php'],
    'parent' => ['dashboard.php', 'student_progress.php'],
    'student' => ['dashboard.php', 'grades.php', 'attendance.php']
];

// Check if current page is allowed for user's role
if (isset($allowed_pages[$user_role]) && !in_array($current_page, $allowed_pages[$user_role])) {
    header('Location: unauthorized.php');
    exit;
}
?>