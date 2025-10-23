<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$current_user = [
    'name' => $_SESSION['name'],
    'role' => $_SESSION['role'],
    'username' => $_SESSION['username']
];

// Define allowed status and gender values for validation
$allowed_statuses = ['active', 'inactive'];
$allowed_genders = ['Male', 'Female'];

// Handle student status changes
$notification = null;
$notificationType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token (you should implement this)
    if (!validateCsrfToken()) {
        $notification = "Security validation failed.";
        $notificationType = "error";
    } else {
        if (isset($_POST['mark_inactive'])) {
            $student_id = filter_var($_POST['student_id'], FILTER_VALIDATE_INT);
            $parent_id = filter_var($_POST['parent_id'], FILTER_VALIDATE_INT);
            
            if (!$student_id) {
                $notification = "Invalid student ID.";
                $notificationType = "error";
            } else {
                try {
                    // Update student status to inactive
                    $result = $db->update("UPDATE student SET status = 'inactive' WHERE student_id = ?", [$student_id]);
                    
                    // Also deactivate parent account if exists and is valid
                    if ($parent_id) {
                        $db->update("UPDATE parent SET status = 'inactive' WHERE parent_id = ?", [$parent_id]);
                    }
                    
                    if ($result) {
                        $notification = "Student and parent account deactivated successfully!";
                        $notificationType = "success";
                    } else {
                        $notification = "Failed to deactivate student account.";
                        $notificationType = "error";
                    }
                } catch (Exception $e) {
                    error_log("Student deactivation error: " . $e->getMessage());
                    $notification = "System error occurred. Please try again.";
                    $notificationType = "error";
                }
            }
        }
        
        if (isset($_POST['reactivate'])) {
            $student_id = filter_var($_POST['student_id'], FILTER_VALIDATE_INT);
            $parent_id = filter_var($_POST['parent_id'], FILTER_VALIDATE_INT);
            
            if (!$student_id) {
                $notification = "Invalid student ID.";
                $notificationType = "error";
            } else {
                try {
                    // Update student status to active
                    $result = $db->update("UPDATE student SET status = 'active' WHERE student_id = ?", [$student_id]);
                    
                    // Also activate parent account if exists and is valid
                    if ($parent_id) {
                        $db->update("UPDATE parent SET status = 'active' WHERE parent_id = ?", [$parent_id]);
                    }
                    
                    if ($result) {
                        $notification = "Student and parent account reactivated successfully!";
                        $notificationType = "success";
                    } else {
                        $notification = "Failed to reactivate student account.";
                        $notificationType = "error";
                    }
                } catch (Exception $e) {
                    error_log("Student reactivation error: " . $e->getMessage());
                    $notification = "System error occurred. Please try again.";
                    $notificationType = "error";
                }
            }
        }
    }
}

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate)->y;
    return $age;
}

// Function to validate CSRF token (implement this based on your framework)
function validateCsrfToken() {
    // Implement your CSRF validation logic here
    return true; // Placeholder - implement proper CSRF protection
}

// Validate and sanitize filter parameters
$filter_status = '';
if (isset($_GET['status']) && in_array($_GET['status'], $allowed_statuses)) {
    $filter_status = $_GET['status'];
}

$filter_gender = '';
if (isset($_GET['gender']) && in_array($_GET['gender'], $allowed_genders)) {
    $filter_gender = $_GET['gender'];
}

// Build parameterized student query
$student_query = "
    SELECT s.*, p.parent_id, p.parent_firstname, p.parent_lastname, p.contact, p.email, p.username as parent_username, p.status as parent_status
    FROM student s 
    LEFT JOIN parent p ON s.parent_id = p.parent_id 
    WHERE s.status IN ('active', 'inactive')
";

$params = [];
$param_types = '';

if ($filter_status) {
    $student_query .= " AND s.status = ?";
    $params[] = $filter_status;
}

if ($filter_gender) {
    $student_query .= " AND s.gender = ?";
    $params[] = $filter_gender;
}

$student_query .= " ORDER BY s.student_id DESC";

try {
    $students = $db->getAll($student_query, $params);
    $student_count = count($students);
    
    // Get stats using parameterized queries
    $active_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE status = 'active'")['count'];
    $inactive_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE status = 'inactive'")['count'];
    $total_students = $active_students + $inactive_students;
    
    $active_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'active'")['count'];
    $inactive_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'inactive'")['count'];
    
} catch (Exception $e) {
    error_log("Database query error: " . $e->getMessage());
    $students = [];
    $student_count = 0;
    $active_students = $inactive_students = $total_students = 0;
    $active_parents = $inactive_parents = 0;
    $notification = "Unable to load student data. Please try again.";
    $notificationType = "error";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
    .sidebar { width: 260px; background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; box-shadow: 2px 0 10px rgba(0,0,0,0.1); }
    .sidebar-header { padding: 2rem 1.5rem; border-bottom: 1px solid rgba(255,255,255,0.1); }
    .sidebar-header h2 { font-size: 1.5rem; margin-bottom: 0.5rem; }
    .sidebar-header p { opacity: 0.8; font-size: 0.9rem; }
    .sidebar-menu { padding: 1.5rem 0; }
    .menu-section { margin-bottom: 1.5rem; }
    .menu-section h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 1px; padding: 0 1.5rem; margin-bottom: 1rem; opacity: 0.7; }
    .menu-item { display: flex; align-items: center; padding: 0.75rem 1.5rem; color: white; text-decoration: none; transition: all 0.3s ease; border-left: 3px solid transparent; }
    .menu-item:hover { background: rgba(255,255,255,0.1); border-left-color: rgba(255,255,255,0.5); color: white; }
    .menu-item.active { background: rgba(255,255,255,0.15); border-left-color: white; }
    .menu-item i { width: 20px; margin-right: 0.75rem; font-size: 1.1rem; }
    .main-content { flex: 1; margin-left: 260px; padding: 2rem; }
    .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
    .user-profile { display: flex; align-items: center; gap: 1rem; }
    .profile-avatar { width: 45px; height: 45px; background: #28a745; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
    .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
    .profile-info p { color: #6c757d; font-size: 0.9rem; }
    .section { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
    .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
    .section-header h2 { color: #2c3e50; font-size: 1.5rem; }
    .table-responsive { overflow-x: auto; }
    .data-table { width: 100%; border-collapse: collapse; }
    .data-table th, .data-table td { padding: 1rem; text-align: left; border-bottom: 1px solid #f8f9fa; vertical-align: top; }
    .data-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
    .data-table tr:hover { background: #f8f9fa; }
    .data-table tr.inactive { background-color: #f8f9fa; opacity: 0.7; }
    .data-table tr.inactive:hover { background-color: #e9ecef; }
    
    /* IMPROVED: Better vertical spacing for student information */
    .student-info { line-height: 1.6; padding: 0.5rem 0; }
    .student-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.5rem; display: block; font-size: 1rem; }
    .student-details { margin-bottom: 0.5rem; display: block; }
    .student-age { display: block; margin-bottom: 0.25rem; }
    .student-gender { 
        display: inline-block; 
        padding: 0.2rem 0.6rem;
        border-radius: 12px;
        font-size: 0.7rem;
        font-weight: 600;
        border: 1px solid;
    }
    .gender-male {
        background: #e7f3ff;
        color: #0066cc;
        border-color: #b3d9ff;
    }
    .gender-female {
        background: #ffe6f2;
        color: #cc0066;
        border-color: #ffb3d9;
    }
    
    /* IMPROVED: Better vertical spacing for parent information */
    .parent-info { line-height: 1.6; padding: 0.5rem 0; }
    .parent-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.5rem; display: block; font-size: 1rem; }
    .parent-details { margin-bottom: 0.4rem; display: block; font-size: 0.85rem; }
    
    /* IMPROVED: Better vertical spacing for account information */
    .account-info { line-height: 1.6; padding: 0.5rem 0; }
    
    /* UPDATED: Uniform Button Styles */
    .btn { 
        padding: 0.5rem 0.75rem; 
        border: none; 
        border-radius: 6px; 
        font-size: 0.8rem; 
        cursor: pointer; 
        transition: all 0.3s ease; 
        text-decoration: none; 
        display: inline-flex; 
        align-items: center; 
        gap: 0.4rem; 
        font-weight: 500;
        height: 32px;
        width: 100%;
        justify-content: center;
        text-align: center;
    }
    .btn-sm { 
        padding: 0.4rem 0.6rem; 
        font-size: 0.75rem; 
        height: 28px;
    }
    .btn-primary { background: #28a745; color: white; }
    .btn-primary:hover { background: #218838; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .btn-warning { background: #ffc107; color: #212529; }
    .btn-warning:hover { background: #e0a800; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .btn-danger { background: #dc3545; color: white; }
    .btn-danger:hover { background: #c82333; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .btn-info { background: #17a2b8; color: white; }
    .btn-info:hover { background: #138496; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .btn-success { background: #28a745; color: white; }
    .btn-success:hover { background: #218838; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .btn-secondary { background: #6c757d; color: white; }
    .btn-secondary:hover { background: #5a6268; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    
    /* NEW: Status badge styles for other statuses */
    .badge-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
    .badge-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
    .badge-primary { background: #cce7ff; color: #004085; border: 1px solid #b3d9ff; }
    
    /* UPDATED: Uniform vertical alignment for action buttons */
    .action-btns { 
        display: flex; 
        flex-direction: column; 
        gap: 0.4rem; 
        align-items: stretch;
        min-width: 140px;
        max-width: 140px;
    }
    .action-btns form,
    .action-btns a {
        width: 100%;
        display: block;
    }
    .action-btns .btn {
        width: 100%;
        justify-content: center;
        text-align: center;
        white-space: nowrap;
    }
    
    .badge { padding: 0.3rem 0.6rem; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
    .badge-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .badge-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    .badge-secondary { background: #e9ecef; color: #495057; border: 1px solid #dee2e6; }
    
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
    .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
    .stat-card:hover { transform: translateY(-5px); }
    .stat-number { font-size: 2rem; font-weight: bold; margin-bottom: 0.5rem; }
    .stat-label { color: #7f8c8d; font-size: 0.9rem; }
    
    .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
    .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    
    .username-display { 
        font-family: 'Courier New', monospace; 
        background: #f8f9fa; 
        padding: 0.2rem 0.4rem; 
        border-radius: 3px; 
        font-size: 0.75rem; 
        border: 1px solid #e9ecef;
        display: inline-block;
        margin-bottom: 0.5rem;
    }
    
    .age-badge {
        background: #e7f3ff;
        color: #0066cc;
        padding: 0.2rem 0.5rem;
        border-radius: 12px;
        font-size: 0.7rem;
        font-weight: 600;
        border: 1px solid #b3d9ff;
    }
    
    /* NEW: Filter Form Styles */
    .filter-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid #28a745; }
    .filter-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
    .form-group { margin-bottom: 1rem; }
    .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
    .form-control:focus { outline: none; border-color: #28a745; box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.1); }
    
    /* NEW: Filter Indicator Styles */
    .filter-indicator {
        background: #e9ecef;
        padding: 0.5rem 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }
    
    .filter-tag {
        background: #28a745;
        color: white;
        padding: 0.3rem 0.75rem;
        border-radius: 20px;
        font-size: 0.85rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .filter-tag .remove {
        background: rgba(255,255,255,0.3);
        border: none;
        color: white;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 0.7rem;
    }
    
    .filter-tag .remove:hover {
        background: rgba(255,255,255,0.5);
    }
    
    .active-filters {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
    }
    
    .no-results {
        text-align: center;
        padding: 3rem 2rem;
        color: #6c757d;
    }
    
    .no-results i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #dee2e6;
    }
    
    .no-results h4 {
        color: #495057;
        margin-bottom: 0.5rem;
    }
    
    .no-results p {
        margin-bottom: 1.5rem;
    }
    
    /* NEW: Notification Styles */
    .notification {
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 1rem 1.5rem;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        z-index: 1100;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        transform: translateX(400px);
        opacity: 0;
        transition: all 0.3s ease;
    }
    
    .notification.show {
        transform: translateX(0);
        opacity: 1;
    }
    
    .notification.success {
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        border-left: 4px solid #1e7e34;
    }
    
    .notification.error {
        background: linear-gradient(135deg, #dc3545 0%, #e35d6a 100%);
        border-left: 4px solid #c82333;
    }
    
    .notification i {
        font-size: 1.2rem;
    }
    
    /* IMPROVED: Better mobile responsiveness */
    @media (max-width: 1024px) {
        .sidebar { width: 220px; }
        .main-content { margin-left: 220px; padding: 1.5rem; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .data-table th:nth-child(4),
        .data-table td:nth-child(4) {
            display: none;
        }
    }
    
    @media (max-width: 768px) { 
        .sidebar { 
            width: 100%; 
            height: auto; 
            position: relative;
            margin-bottom: 1rem;
        } 
        .main-content { 
            margin-left: 0; 
            padding: 1rem; 
        } 
        .top-bar {
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }
        .stats-grid { 
            grid-template-columns: 1fr; 
            gap: 1rem;
        }
        .data-table {
            font-size: 0.75rem;
        }
        .data-table th,
        .data-table td {
            padding: 0.5rem;
        }
        .data-table th:nth-child(3),
        .data-table td:nth-child(3),
        .data-table th:nth-child(4),
        .data-table td:nth-child(4) {
            display: none;
        }
        .action-btns {
            min-width: 120px;
            max-width: 120px;
        }
        .btn { 
            font-size: 0.7rem; 
            padding: 0.4rem 0.5rem;
        }
        .section {
            padding: 1rem;
        }
        .student-name,
        .parent-name {
            font-size: 0.9rem;
        }
        .filter-row {
            flex-direction: column;
        }
        .notification {
            left: 20px;
            right: 20px;
            transform: translateY(-100px);
        }
        .notification.show {
            transform: translateY(0);
        }
    }
    
    @media (max-width: 480px) {
        .data-table th:nth-child(2),
        .data-table td:nth-child(2) {
            display: none;
        }
        .action-btns {
            min-width: 100px;
            max-width: 100px;
        }
        .btn {
            font-size: 0.65rem;
            padding: 0.3rem 0.4rem;
        }
    }
</style>
</head>
<body>
    <!-- Notification -->
    <?php if ($notification): ?>
    <div class="notification <?php echo $notificationType; ?>" id="notification">
        <i class="fas fa-<?php echo $notificationType === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
        <span><?php echo htmlspecialchars($notification); ?></span>
    </div>
    <?php endif; ?>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Admin Dashboard</h2>
            <p>School Management System</p>
        </div>
        <div class="sidebar-menu">
            <div class="menu-section">
                <h3>Navigation</h3>
                <a href="dashboard.php" class="menu-item">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </div>
            
            <div class="menu-section">
                <h3>Management</h3>
                <a href="enrollments.php" class="menu-item">
                    <i class="fas fa-file-alt"></i>
                    <span>Enrollments</span>
                </a>
                <a href="students.php" class="menu-item active">
                    <i class="fas fa-users"></i>
                    <span>Students</span>
                </a>
                <a href="staff.php" class="menu-item">
                    <i class="fas fa-user-tie"></i>
                    <span>Staff</span>
                </a>
                <a href="teachers.php" class="menu-item">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Teachers</span>
                </a>
                <a href="classes.php" class="menu-item">
                    <i class="fas fa-school"></i>
                    <span>Classes</span>
                </a>
                <a href="attendance.php" class="menu-item">
                    <i class="fas fa-clipboard-check"></i>
                    <span>Attendance</span>
                </a>
            </div>
            
            <div class="menu-section">
                <h3>Account</h3>
                <a href="../logout.php" class="menu-item">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <h1>Student Management</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['name'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['name']); ?></h4>
                    <p>Administrator</p>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($message)): ?>
            <div class="alert alert-<?php echo $messageType; ?>">
                <i class="fas fa-<?php echo $messageType === 'success' ? 'check' : 'exclamation'; ?>-circle"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Student Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $active_students; ?></div>
                <div class="stat-label">Active Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-number" style="color: #dc3545;"><?php echo $inactive_students; ?></div>
                <div class="stat-label">Inactive Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #17a2b8;">
                <div class="stat-number" style="color: #17a2b8;"><?php echo $total_students; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #ffc107;">
                <div class="stat-number" style="color: #ffc107;"><?php echo $active_parents; ?></div>
                <div class="stat-label">Active Parents</div>
            </div>
        </div>

        <!-- Students Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-users"></i> All Students</h2>
                <span class="badge badge-info"><?php echo $student_count; ?> total students</span>
            </div>

            <!-- NEW: Active Filters Indicator -->
            <?php if ($filter_status || $filter_gender): ?>
            <div class="filter-indicator">
                <strong>Active Filters:</strong>
                <div class="active-filters">
                    <?php if ($filter_status): ?>
                    <div class="filter-tag">
                        <i class="fas fa-filter"></i>
                        Status: <?php echo htmlspecialchars($filter_status); ?>
                        <button class="remove" onclick="removeFilter('status')" title="Remove status filter">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($filter_gender): ?>
                    <div class="filter-tag">
                        <i class="fas fa-venus-mars"></i>
                        Gender: <?php echo htmlspecialchars($filter_gender); ?>
                        <button class="remove" onclick="removeFilter('gender')" title="Remove gender filter">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                    
                    <a href="students.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-times"></i> Clear All
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <!-- NEW: Filter Form -->
            <div class="filter-form">
                <h3 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-filter"></i> Filter Students
                </h3>
                <form method="GET" class="filter-row" id="filterForm">
                    <div class="form-group" style="flex: 1;">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="active" <?php echo $filter_status == 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $filter_status == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label for="gender">Gender</label>
                        <select name="gender" id="gender" class="form-control">
                            <option value="">All Gender</option>
                            <option value="Male" <?php echo $filter_gender == 'Male' ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo $filter_gender == 'Female' ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="students.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </form>
            </div>

            <!-- Students List -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student Information</th>
                            <th>Parent Information</th>
                            <th>Parent Account</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($students) > 0): ?>
                            <?php foreach ($students as $student): ?>
                            <tr class="<?php echo $student['status'] === 'inactive' ? 'inactive' : ''; ?>">
                                <td><strong><?php echo $student['student_id']; ?></strong></td>
                                
                                <!-- Student Information -->
                                <td>
                                    <div class="student-info">
                                        <span class="student-name">
                                            <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                        </span>
                                        <div class="student-details">
                                            <span class="student-age">
                                                <span class="age-badge"><?php echo calculateAge($student['birthday']); ?> years old</span>
                                            </span>
                                            <span class="student-gender <?php echo strtolower($student['gender']) === 'male' ? 'gender-male' : 'gender-female'; ?>">
                                                <?php echo $student['gender']; ?>
                                            </span>
                                        </div>
                                        <div class="student-details">
                                            <?php
                                            $status_badge_class = 'badge-secondary';
                                            switch($student['status']) {
                                                case 'active': $status_badge_class = 'badge-success'; break;
                                                case 'inactive': $status_badge_class = 'badge-danger'; break;
                                                default: $status_badge_class = 'badge-primary'; break;
                                            }
                                            ?>
                                            <span class="badge <?php echo $status_badge_class; ?>">
                                                <?php echo ucfirst($student['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                
                                <!-- Parent Information -->
                                <td>
                                    <div class="parent-info">
                                        <?php if ($student['parent_firstname']): ?>
                                            <span class="parent-name">
                                                <?php echo htmlspecialchars($student['parent_firstname'] . ' ' . $student['parent_lastname']); ?>
                                            </span>
                                            <div class="parent-details">
                                                Contact: <?php echo htmlspecialchars($student['contact']); ?>
                                            </div>
                                            <div class="parent-details">
                                                Email: <?php echo htmlspecialchars($student['email']); ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #6c757d; font-style: italic;">No parent assigned</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                
                                <!-- Parent Account -->
                                <td>
                                    <div class="account-info">
                                        <?php if ($student['parent_id']): ?>
                                            <div>
                                                <span class="username-display"><?php echo htmlspecialchars($student['parent_username']); ?></span>
                                            </div>
                                            <span class="badge <?php echo $student['parent_status'] === 'active' ? 'badge-success' : 'badge-danger'; ?>">
                                                <?php echo $student['parent_status'] === 'active' ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">N/A</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                
                                <!-- Actions -->
                                <td>
                                    <div class="action-btns">
                                        <?php if ($student['status'] === 'active'): ?>
                                            <!-- Mark Inactive Button -->
                                            <form method="POST">
                                                <input type="hidden" name="student_id" value="<?php echo $student['student_id']; ?>">
                                                <input type="hidden" name="parent_id" value="<?php echo $student['parent_id']; ?>">
                                                <button type="submit" name="mark_inactive" class="btn btn-danger btn-sm" 
                                                        onclick="return confirm('Mark student as inactive? This will also deactivate the parent account.')">
                                                    <i class="fas fa-user-slash"></i> Mark Inactive
                                                </button>
                                            </form>
                                        <?php elseif ($student['status'] === 'inactive'): ?>
                                            <!-- Reactivate Button -->
                                            <form method="POST">
                                                <input type="hidden" name="student_id" value="<?php echo $student['student_id']; ?>">
                                                <input type="hidden" name="parent_id" value="<?php echo $student['parent_id']; ?>">
                                                <button type="submit" name="reactivate" class="btn btn-success btn-sm"
                                                        onclick="return confirm('Reactivate student? This will also activate the parent account.')">
                                                    <i class="fas fa-user-check"></i> Reactivate
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <!-- View Details -->
                                        <a href="student_details.php?id=<?php echo $student['student_id']; ?>" class="btn btn-info btn-sm">
                                            <i class="fas fa-eye"></i> View Details
                                        </a>
                                        
                                        <!-- Edit Student -->
                                        <a href="edit_student.php?id=<?php echo $student['student_id']; ?>" class="btn btn-warning btn-sm">
                                            <i class="fas fa-edit"></i> Edit Student
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5">
                                    <!-- NEW: Enhanced no results message -->
                                    <div class="no-results">
                                        <i class="fas fa-user-graduate"></i>
                                        <h4>No students found</h4>
                                        <p>
                                            <?php if ($filter_status || $filter_gender): ?>
                                                No results match your current filters. Try adjusting your search criteria.
                                            <?php else: ?>
                                                There are no students in the system yet.
                                            <?php endif; ?>
                                        </p>
                                        <?php if ($filter_status || $filter_gender): ?>
                                            <a href="students.php" class="btn btn-primary">
                                                <i class="fas fa-times"></i> Clear Filters
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Notification handling
        document.addEventListener('DOMContentLoaded', function() {
            const notification = document.getElementById('notification');
            if (notification) {
                notification.classList.add('show');
                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => {
                        notification.remove();
                    }, 300);
                }, 5000);
            }
        });

        // Filter Management Functions
        function removeFilter(filterType) {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.delete(filterType);
            window.location.href = `students.php?${urlParams.toString()}`;
        }

        // Auto-submit form when filters change
        document.getElementById('status').addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('gender').addEventListener('change', function() {
            this.form.submit();
        });

        // Enhanced confirmation dialogs
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form[method="POST"]');
            forms.forEach(form => {
                const button = form.querySelector('button[type="submit"]');
                if (button && (button.name === 'mark_inactive' || button.name === 'reactivate')) {
                    button.addEventListener('click', function(e) {
                        const action = button.name === 'mark_inactive' ? 'mark as inactive' : 'reactivate';
                        const studentName = this.closest('tr').querySelector('.student-name').textContent;
                        
                        if (!confirm(`Are you sure you want to ${action} student "${studentName}"? This will also ${action === 'mark as inactive' ? 'deactivate' : 'activate'} the parent account.`)) {
                            e.preventDefault();
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>