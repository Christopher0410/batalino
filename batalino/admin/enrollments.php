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

// Define allowed status values
$allowed_statuses = ['pending', 'approved', 'rejected'];

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate)->y;
    return $age;
}

// Function to format date as MM/DD/YY
function formatDate($dateString) {
    if (empty($dateString)) return 'N/A';
    return date('m/d/y', strtotime($dateString));
}

// Function to validate enrollment action
function validateEnrollmentAction($action, $id) {
    $allowed_actions = ['approve', 'deny'];
    if (!in_array($action, $allowed_actions)) {
        throw new InvalidArgumentException("Invalid action specified.");
    }
    
    $enrollment_id = filter_var($id, FILTER_VALIDATE_INT);
    if (!$enrollment_id || $enrollment_id <= 0) {
        throw new InvalidArgumentException("Invalid enrollment ID.");
    }
    
    return $enrollment_id;
}

// Handle enrollment actions with proper validation
if (isset($_GET['action']) && isset($_GET['id'])) {
    try {
        $enrollment_id = validateEnrollmentAction($_GET['action'], $_GET['id']);
        $action = $_GET['action'];
        
        // Verify enrollment exists and get details
        $enrollment = $db->getSingle("SELECT * FROM enrollment_form WHERE enrollment_id = ?", [$enrollment_id]);
        
        if (!$enrollment) {
            throw new Exception("Enrollment not found.");
        }
        
        if ($action === 'approve') {
            // Start transaction for multiple updates
            if (!$db->beginTransaction()) {
                throw new Exception("Could not start database transaction.");
            }
            
            try {
                // 1. Update enrollment status to approved
                $db->update("UPDATE enrollment_form SET status = 'approved' WHERE enrollment_id = ?", [$enrollment_id]);
                
                // 2. Activate the parent account
                $db->update("UPDATE parent SET status = 'active' WHERE parent_id = ?", [$enrollment['parent_id']]);
                
                // 3. Activate the student account
                $db->update("UPDATE student SET status = 'active' WHERE student_id = ?", [$enrollment['student_id']]);
                
                // Commit all changes
                if (!$db->commit()) {
                    throw new Exception("Failed to commit transaction.");
                }
                
                // Set success data for modal
                $_SESSION['action_result'] = [
                    'type' => 'success',
                    'action' => 'approved',
                    'student_name' => $enrollment['student_firstname'] . ' ' . $enrollment['student_lastname'],
                    'enrollment_id' => $enrollment_id
                ];
                
                // Redirect to avoid form resubmission
                header('Location: enrollments.php?success=1');
                exit;
                
            } catch (Exception $e) {
                // Rollback on error
                $db->rollback();
                throw new Exception("Failed to approve enrollment: " . $e->getMessage());
            }
            
        } elseif ($action === 'deny') {
            // Start transaction
            if (!$db->beginTransaction()) {
                throw new Exception("Could not start database transaction.");
            }
            
            try {
                // 1. Update enrollment status to rejected
                $db->update("UPDATE enrollment_form SET status = 'rejected' WHERE enrollment_id = ?", [$enrollment_id]);
                
                // 2. Mark parent as inactive
                $db->update("UPDATE parent SET status = 'inactive' WHERE parent_id = ?", [$enrollment['parent_id']]);
                
                // 3. Mark student as inactive  
                $db->update("UPDATE student SET status = 'inactive' WHERE student_id = ?", [$enrollment['student_id']]);
                
                if (!$db->commit()) {
                    throw new Exception("Failed to commit transaction.");
                }
                
                // Set success data for modal
                $_SESSION['action_result'] = [
                    'type' => 'success', 
                    'action' => 'rejected',
                    'student_name' => $enrollment['student_firstname'] . ' ' . $enrollment['student_lastname'],
                    'enrollment_id' => $enrollment_id
                ];
                
                // Redirect to avoid form resubmission
                header('Location: enrollments.php?success=1');
                exit;
                
            } catch (Exception $e) {
                $db->rollback();
                throw new Exception("Failed to reject enrollment: " . $e->getMessage());
            }
        }
    } catch (Exception $e) {
        error_log("Enrollment action error: " . $e->getMessage());
        $_SESSION['action_result'] = [
            'type' => 'error',
            'message' => "Unable to process your request. Please try again."
        ];
        header('Location: enrollments.php?success=1');
        exit;
    }
}

// Check for success action result
$showSuccessModal = false;
$successData = null;
if (isset($_SESSION['action_result']) && isset($_GET['success'])) {
    $successData = $_SESSION['action_result'];
    $showSuccessModal = true;
    // Clear the session data after use
    unset($_SESSION['action_result']);
}

// Validate and sanitize filter parameters
$filter_status = '';
if (isset($_GET['status']) && in_array($_GET['status'], $allowed_statuses)) {
    $filter_status = $_GET['status'];
}

$filter_date = '';
if (isset($_GET['date'])) {
    $date = DateTime::createFromFormat('Y-m-d', $_GET['date']);
    if ($date && $date->format('Y-m-d') === $_GET['date']) {
        $filter_date = $_GET['date'];
    }
}

// Build parameterized enrollment query
$enrollment_query = "
    SELECT ef.*, 
           s.student_firstname, s.student_lastname, s.birthday, s.gender, s.status as student_status,
           p.parent_firstname, p.parent_lastname, p.email, p.contact, p.status as parent_status
    FROM enrollment_form ef
    JOIN student s ON ef.student_id = s.student_id
    JOIN parent p ON ef.parent_id = p.parent_id
    WHERE 1=1
";

$params = [];

if ($filter_status) {
    $enrollment_query .= " AND ef.status = ?";
    $params[] = $filter_status;
}

if ($filter_date) {
    $enrollment_query .= " AND DATE(ef.enrollment_date) = ?";
    $params[] = $filter_date;
}

$enrollment_query .= " ORDER BY ef.enrollment_date DESC, ef.status";

try {
    $enrollments = $db->getAll($enrollment_query, $params);

    // Get stats using parameterized queries
    $total_enrollments = count($enrollments);
    $pending_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'pending'")['count'];
    $approved_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'approved'")['count'];
    $rejected_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'rejected'")['count'];

    // Get accurate student and parent counts for stats
    $active_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE status = 'active'")['count'];
    $active_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'active'")['count'];
    
} catch (Exception $e) {
    error_log("Enrollment query error: " . $e->getMessage());
    $enrollments = [];
    $total_enrollments = $pending_count = $approved_count = $rejected_count = 0;
    $active_students = $active_parents = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment Management - School Management System</title>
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
        .data-table th, .data-table td { padding: 0.75rem; text-align: center; border-bottom: 1px solid #e9ecef; vertical-align: middle; }
        .data-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; font-size: 0.9rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .data-table tr:hover { background: #f8f9fa; }
        .data-table td { font-size: 0.875rem; line-height: 1.4; }
        .form-group { margin-bottom: 1rem; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #28a745; box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.1); }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-sm { padding: 0.5rem; font-size: 0.875rem; border-radius: 6px; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-danger:hover { background: #c82333; }
        .btn-warning { background: #ffc107; color: #212529; }
        .btn-warning:hover { background: #e0a800; }
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .filter-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid #28a745; }
        .filter-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
        .badge { padding: 0.3rem 0.6rem; border-radius: 4px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-number { font-size: 2rem; font-weight: bold; margin-bottom: 0.5rem; }
        .stat-label { color: #7f8c8d; font-size: 0.9rem; }
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .action-btns { display: flex; gap: 0.5rem; justify-content: center; }
        
        /* Enhanced Compact Modal Styles - UNIFORM COLORS */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); z-index: 1000; justify-content: center; align-items: center; backdrop-filter: blur(5px); }
        .modal-content { background: white; border-radius: 12px; padding: 0; max-width: 450px; width: 90%; box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3); border: 2px solid #28a745; animation: modalSlideIn 0.3s ease-out; }
        @keyframes modalSlideIn { from { opacity: 0; transform: translateY(-30px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
        
        .modal-header { padding: 1.25rem 1.5rem; border-radius: 10px 10px 0 0; display: flex; justify-content: space-between; align-items: center; color: white; position: relative; background: linear-gradient(135deg, #28a745 0%, #20c997 100%); }
        .modal-header h3 { margin: 0; font-size: 1.3rem; display: flex; align-items: center; gap: 0.5rem; }
        .modal-header i { font-size: 1.5rem; }
        .close-btn { background: rgba(255,255,255,0.2); border: none; color: white; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.3s ease; font-size: 1.1rem; }
        .close-btn:hover { background: rgba(255,255,255,0.3); transform: rotate(90deg); }
        
        .modal-body { padding: 1.5rem; max-height: 60vh; overflow-y: auto; }
        .modal-body p { margin-bottom: 1rem; font-size: 1rem; line-height: 1.5; }
        .modal-footer { padding: 1rem 1.5rem 1.5rem; display: flex; justify-content: flex-end; gap: 0.75rem; border-top: 1px solid #e9ecef; }
        
        /* Compact Enrollment Details */
        .enrollment-details { background: #f8f9fa; padding: 1rem; border-radius: 8px; margin: 0.5rem 0; border: 1px solid #e9ecef; }
        .detail-section { margin-bottom: 1rem; }
        .detail-section:last-child { margin-bottom: 0; }
        .detail-section h4 { margin: 0 0 0.75rem 0; color: #2c3e50; font-size: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .detail-section h4 i { color: #28a745; font-size: 0.9rem; }
        .detail-row { display: flex; justify-content: space-between; margin-bottom: 0.4rem; padding: 0.3rem 0; }
        .detail-row:last-child { margin-bottom: 0; border-bottom: none; }
        .detail-label { font-weight: 600; color: #495057; font-size: 0.9rem; }
        .detail-value { color: #212529; font-size: 0.9rem; text-align: right; }
        
        /* Compact Action List - UNIFORM COLORS */
        .action-list { list-style: none; padding: 0; margin: 1rem 0; }
        .action-list li { display: flex; align-items: flex-start; gap: 0.5rem; margin-bottom: 0.5rem; padding: 0.5rem; background: rgba(40, 167, 69, 0.1); border-radius: 6px; font-size: 0.9rem; border-left: 3px solid #28a745; }
        .action-list li:last-child { margin-bottom: 0; }
        .action-list i { color: #28a745; margin-top: 0.1rem; flex-shrink: 0; }
        
        /* Student Info Highlight - UNIFORM COLORS */
        .student-highlight { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; padding: 0.75rem 1rem; border-radius: 8px; margin-bottom: 1rem; text-align: center; }
        .student-highlight .name { font-size: 1.1rem; font-weight: 600; margin-bottom: 0.25rem; }
        .student-highlight .date { font-size: 0.85rem; opacity: 0.9; }
        
        /* Status Badges - UNIFORM STYLING */
        .status-badge { padding: 0.3rem 0.6rem; border-radius: 4px; font-size: 0.8rem; font-weight: 600; }
        .status-pending { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .status-active { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-rejected { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* Success Modal Styles */
        .success-modal .modal-content {
            border: 2px solid #28a745;
            max-width: 400px;
        }
        
        .success-modal .modal-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .success-icon {
            font-size: 3rem;
            color: #28a745;
            margin-bottom: 1rem;
        }
        
        .success-message {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        
        .success-message h4 {
            color: #28a745;
            margin-bottom: 0.5rem;
            font-size: 1.3rem;
        }
        
        .success-details {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            border-left: 4px solid #28a745;
        }
        
        .success-actions {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .auto-close-timer {
            text-align: center;
            margin-top: 1rem;
            font-size: 0.9rem;
            color: #6c757d;
        }
        
        /* Confirmation Modal Styles */
        .confirmation-modal .modal-content {
            border: 2px solid #ffc107;
            max-width: 500px;
        }
        
        .confirmation-modal .modal-header {
            background: linear-gradient(135deg, #ffc107 0%, #ffb300 100%);
        }
        
        .confirmation-icon {
            font-size: 4rem;
            color: #ffc107;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .confirmation-message {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        
        .confirmation-message h4 {
            color: #856404;
            margin-bottom: 0.5rem;
            font-size: 1.3rem;
        }
        
        .confirmation-warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            border-left: 4px solid #ffc107;
        }
        
        .confirmation-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
        }
        
        /* Table cell specific styles */
        .student-info, .parent-info {
            min-width: 220px;
            text-align: left;
        }

        .date-cell {
            min-width: 100px;
        }

        .status-cell {
            min-width: 120px;
        }

        .actions-cell {
            min-width: 140px;
        }

        /* Student and parent details layout */
        .student-details,
        .parent-details {
            margin-top: 0.75rem;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.4rem;
            padding: 0.25rem 0;
        }

        .detail-item:last-child {
            margin-bottom: 0;
        }

        .detail-label {
            font-size: 0.8rem;
            color: #6c757d;
            font-weight: 500;
        }

        .detail-value {
            font-size: 0.8rem;
            font-weight: 500;
        }

        /* Gender badges */
        .gender-badge {
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .gender-male {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .gender-female {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .gender-other {
            background: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }

        /* Centered text utilities */
        .text-center {
            text-align: center;
        }

        .text-left {
            text-align: left;
        }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; } 
            .filter-row { flex-direction: column; }
            .action-btns { flex-direction: column; }
            .modal-content { width: 95%; margin: 1rem; max-width: none; }
            .modal-footer { flex-direction: column; }
            .modal-footer .btn { width: 100%; justify-content: center; }
            .data-table th, .data-table td { padding: 0.75rem; text-align: center; border-bottom: 1.5px solid #000000ff; vertical-align: middle; }
        }
    </style>
</head>
<body>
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
                <a href="enrollments.php" class="menu-item active">
                    <i class="fas fa-file-alt"></i>
                    <span>Enrollments</span>
                </a>
                <a href="students.php" class="menu-item">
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
            <h1>Enrollment Management</h1>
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

        <!-- Enrollment Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #ffc107;">
                <div class="stat-number" style="color: #ffc107;"><?php echo $pending_count; ?></div>
                <div class="stat-label">Pending Enrollments</div>
            </div>
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $approved_count; ?></div>
                <div class="stat-label">Approved Enrollments</div>
            </div>
            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-number" style="color: #dc3545;"><?php echo $rejected_count; ?></div>
                <div class="stat-label">Rejected Enrollments</div>
            </div>
            <div class="stat-card" style="border-left-color: #17a2b8;">
                <div class="stat-number" style="color: #17a2b8;"><?php echo $active_students; ?></div>
                <div class="stat-label">Active Students</div>
            </div>
        </div>

        <!-- Enrollment Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-file-alt"></i> Enrollment Applications</h2>
                <span class="badge badge-info"><?php echo $total_enrollments; ?> applications</span>
            </div>

            <!-- Filter Form -->
            <div class="filter-form">
                <h3 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-filter"></i> Filter Applications
                </h3>
                <form method="GET" class="filter-row">
                    <div class="form-group" style="flex: 1;">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label for="date">Enrollment Date</label>
                        <input type="date" name="date" id="date" class="form-control" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="enrollments.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </form>
            </div>

            <!-- Enrollment List -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="date-cell">Enrollment Date</th>
                            <th class="student-info text-left">Student Information</th>
                            <th class="parent-info text-left">Parent Information</th>
                            <th class="status-cell">Status</th>
                            <th class="actions-cell">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($enrollments) > 0): ?>
                            <?php foreach ($enrollments as $enrollment): 
                                $studentAge = calculateAge($enrollment['birthday']);
                            ?>
                            <tr>
                                <td class="date-cell"><?php echo formatDate($enrollment['enrollment_date']); ?></td>
                                <td class="student-info text-left">
                                    <strong style="color: #28a745;"><?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?></strong>
                                    <div class="student-details">
                                        <div class="detail-item">
                                            <span class="detail-label">Age:</span>
                                            <span class="detail-value"><?php echo $studentAge; ?> years old</span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Gender:</span>
                                            <span class="detail-value gender-badge gender-<?php echo strtolower($enrollment['gender']); ?>">
                                                <?php echo htmlspecialchars($enrollment['gender']); ?>
                                            </span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Status:</span>
                                            <span class="badge <?php 
                                                echo $enrollment['student_status'] === 'active' ? 'badge-success' : 
                                                     ($enrollment['student_status'] === 'inactive' ? 'badge-danger' : 'badge-warning'); 
                                            ?>">
                                                <?php echo ucfirst($enrollment['student_status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="parent-info text-left">
                                    <strong><?php echo htmlspecialchars($enrollment['parent_firstname'] . ' ' . $enrollment['parent_lastname']); ?></strong>
                                    <div class="parent-details">
                                        <div class="detail-item">
                                            <span class="detail-label">Email:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($enrollment['email']); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Contact:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($enrollment['contact']); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Status:</span>
                                            <span class="badge <?php 
                                                echo $enrollment['parent_status'] === 'active' ? 'badge-success' : 
                                                     ($enrollment['parent_status'] === 'inactive' ? 'badge-danger' : 'badge-warning'); 
                                            ?>">
                                                <?php echo ucfirst($enrollment['parent_status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="status-cell">
                                    <span class="badge <?php 
                                        echo $enrollment['status'] === 'approved' ? 'badge-success' : 
                                             ($enrollment['status'] === 'rejected' ? 'badge-danger' : 'badge-warning'); 
                                    ?>">
                                        <?php echo ucfirst($enrollment['status']); ?>
                                    </span>
                                </td>
                                <td class="actions-cell">
                                    <div class="action-btns">
                                        <?php if ($enrollment['status'] === 'pending'): ?>
                                            <button type="button" class="btn btn-success btn-sm" 
                                                onclick="showApproveModal(
                                                    <?php echo $enrollment['enrollment_id']; ?>, 
                                                    '<?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?>',
                                                    '<?php echo $enrollment['enrollment_date']; ?>'
                                                )" title="Approve Enrollment">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button type="button" class="btn btn-danger btn-sm" 
                                                onclick="showRejectModal(
                                                    <?php echo $enrollment['enrollment_id']; ?>, 
                                                    '<?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?>',
                                                    '<?php echo $enrollment['enrollment_date']; ?>'
                                                )" title="Reject Enrollment">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-info btn-sm" 
                                            onclick="showViewModal(
                                                <?php echo $enrollment['enrollment_id']; ?>,
                                                '<?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?>',
                                                '<?php echo htmlspecialchars($enrollment['parent_firstname'] . ' ' . $enrollment['parent_lastname']); ?>',
                                                '<?php echo $enrollment['email']; ?>',
                                                '<?php echo $enrollment['contact']; ?>',
                                                '<?php echo $enrollment['gender']; ?>',
                                                '<?php echo $enrollment['birthday']; ?>',
                                                '<?php echo $enrollment['enrollment_date']; ?>',
                                                '<?php echo $enrollment['status']; ?>'
                                            )" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 1rem; display: block; color: #dee2e6;"></i>
                                    No enrollment applications found for the selected filters.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Enhanced Compact Approve Modal - UNIFORM COLORS -->
    <div id="approveModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Approve Enrollment</h3>
                <button class="close-btn" onclick="closeModal('approveModal')" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="student-highlight">
                    <div class="name" id="approveStudentName"></div>
                    <div class="date" id="approveEnrollmentDate"></div>
                </div>
                
                <p style="font-weight: 600; color: #2c3e50; margin-bottom: 0.75rem;">This action will:</p>
                <ul class="action-list">
                    <li><i class="fas fa-user-check"></i> Mark Enrollment as Approved</li>
                    <li><i class="fas fa-user-check"></i> Activate Parent's account</li>
                    <li><i class="fas fa-tachometer-alt"></i> Access Parent Dashboard</li>
                    <li><i class="fas fa-list"></i> Move to Enrollee to Students List</li>
                </ul>
                
                <div class="enrollment-details">
                    <div class="detail-section">
                        <h4><i class="fas fa-user-graduate"></i> Student</h4>
                        <div class="detail-row">
                            <span class="detail-label">Status Change:</span>
                            <span class="detail-value"><span class="status-badge status-pending">Pending</span> → <span class="status-badge status-active">Active</span></span>
                        </div>
                    </div>
                    <div class="detail-section">
                        <h4><i class="fas fa-user-friends"></i> Parent Account</h4>
                        <div class="detail-row">
                            <span class="detail-label">Status Change:</span>
                            <span class="detail-value"><span class="status-badge status-pending">Pending</span> → <span class="status-badge status-active">Active</span></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('approveModal')" title="Cancel">
                    <i class="fas fa-times"></i>
                </button>
                <button type="button" class="btn btn-success" onclick="showApproveConfirmation()" title="Continue to Confirmation">
                    <i class="fas fa-check"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Enhanced Compact Reject Modal - UNIFORM COLORS -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle"></i> Reject Enrollment</h3>
                <button class="close-btn" onclick="closeModal('rejectModal')" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="student-highlight">
                    <div class="name" id="rejectStudentName"></div>
                    <div class="date" id="rejectEnrollmentDate"></div>
                </div>
                
                <p style="font-weight: 600; color: #2c3e50; margin-bottom: 0.75rem;">This action will:</p>
                <ul class="action-list">
                    <li><i class="fas fa-ban"></i> Mark Enrollment as Rejected</li>
                    <li><i class="fas fa-user-slash"></i> Invalidate Parent Account</li>
                    <li><i class="fas fa-eye-slash"></i> Remove from Pending List</li>
                </ul>
                
                <div class="enrollment-details">
                    <div class="detail-section">
                        <h4><i class="fas fa-user-graduate"></i> Student</h4>
                        <div class="detail-row">
                            <span class="detail-label">Status Change:</span>
                            <span class="detail-value"><span class="status-badge status-pending">Pending</span> → <span class="status-badge status-rejected">Rejected</span></span>
                        </div>
                    </div>
                    <div class="detail-section">
                        <h4><i class="fas fa-user-friends"></i> Parent Account</h4>
                        <div class="detail-row">
                            <span class="detail-label">Status Change:</span>
                            <span class="detail-value"><span class="status-badge status-pending">Pending</span> → <span class="status-badge status-rejected">Invalid</span></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('rejectModal')" title="Cancel">
                    <i class="fas fa-times"></i>
                </button>
                <button type="button" class="btn btn-danger" onclick="showRejectConfirmation()" title="Continue to Confirmation">
                    <i class="fas fa-check"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Enhanced Compact View Modal - UNIFORM COLORS -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-eye"></i> Enrollment Details</h3>
                <button class="close-btn" onclick="closeModal('viewModal')" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="student-highlight">
                    <div class="name" id="viewStudentName"></div>
                    <div class="date">Enrolled on <span id="viewEnrollmentDate"></span></div>
                </div>
                
                <div class="enrollment-details">
                    <div class="detail-section">
                        <h4><i class="fas fa-user-graduate"></i> Student Information</h4>
                        <div class="detail-row">
                            <span class="detail-label">Full Name:</span>
                            <span class="detail-value" id="viewStudentNameFull"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Gender:</span>
                            <span class="detail-value" id="viewStudentGender"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Date of Birth:</span>
                            <span class="detail-value" id="viewStudentBirthday"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Age:</span>
                            <span class="detail-value" id="viewStudentAge"></span>
                        </div>
                    </div>
                    
                    <div class="detail-section">
                        <h4><i class="fas fa-user-friends"></i> Parent Information</h4>
                        <div class="detail-row">
                            <span class="detail-label">Full Name:</span>
                            <span class="detail-value" id="viewParentName"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Email:</span>
                            <span class="detail-value" id="viewParentEmail"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Contact:</span>
                            <span class="detail-value" id="viewParentContact"></span>
                        </div>
                    </div>
                    
                    <div class="detail-section">
                        <h4><i class="fas fa-info-circle"></i> Enrollment Status</h4>
                        <div class="detail-row">
                            <span class="detail-label">Status:</span>
                            <span class="detail-value" id="viewEnrollmentStatus"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Enrollment ID:</span>
                            <span class="detail-value" id="viewEnrollmentId"></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" onclick="closeModal('viewModal')" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Approve Confirmation Modal -->
    <div id="approveConfirmationModal" class="modal confirmation-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirm Approval</h3>
                <button class="close-btn" onclick="closeModal('approveConfirmationModal')" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="confirmation-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                
                <div class="confirmation-message">
                    <h4>Are you sure you want to approve this student?</h4>
                    <p>This action is irreversible after confirming!</p>
                </div>
                
                <div class="confirmation-warning">
                    <p><strong>Warning:</strong> Once approved, the student and parent accounts will be activated and cannot be undone through this interface.</p>
                </div>
                
                <div class="student-highlight">
                    <div class="name" id="approveConfirmationStudentName"></div>
                    <div class="date" id="approveConfirmationEnrollmentDate"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('approveConfirmationModal')" title="Cancel">
                    <i class="fas fa-times"></i>
                </button>
                <a href="#" id="approveConfirmLink" class="btn btn-success" title="Confirm Approval">
                    <i class="fas fa-check"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Reject Confirmation Modal -->
    <div id="rejectConfirmationModal" class="modal confirmation-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirm Rejection</h3>
                <button class="close-btn" onclick="closeModal('rejectConfirmationModal')" title="Close">
                    <i class="fas fa-check"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="confirmation-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                
                <div class="confirmation-message">
                    <h4>Are you sure you want to reject this student?</h4>
                    <p>This action is irreversible after confirming!</p>
                </div>
                
                <div class="confirmation-warning">
                    <p><strong>Warning:</strong> Once rejected, the enrollment will be permanently marked as rejected and cannot be undone through this interface.</p>
                </div>
                
                <div class="student-highlight">
                    <div class="name" id="rejectConfirmationStudentName"></div>
                    <div class="date" id="rejectConfirmationEnrollmentDate"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('rejectConfirmationModal')" title="Cancel">
                    <i class="fas fa-times"></i>
                </button>
                <a href="#" id="rejectConfirmLink" class="btn btn-danger" title="Confirm Rejection">
                    <i class="fas fa-check"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div id="successModal" class="modal success-modal" style="display: <?php echo $showSuccessModal ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>
                    <?php if ($successData && $successData['action'] === 'approved'): ?>
                        <i class="fas fa-check-circle"></i> Enrollment Approved
                    <?php else: ?>
                        <i class="fas fa-times-circle"></i> Enrollment Rejected
                    <?php endif; ?>
                </h3>
                <button class="close-btn" onclick="closeSuccessModal()" title="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="success-message">
                    <div class="success-icon">
                        <?php if ($successData && $successData['action'] === 'approved'): ?>
                            <i class="fas fa-check-circle"></i>
                        <?php else: ?>
                            <i class="fas fa-times-circle"></i>
                        <?php endif; ?>
                    </div>
                    
                    <h4>
                        <?php if ($successData && $successData['action'] === 'approved'): ?>
                            Enrollment Approved Successfully!
                        <?php else: ?>
                            Enrollment Rejected Successfully!
                        <?php endif; ?>
                    </h4>
                    
                    <p>
                        <?php if ($successData && $successData['action'] === 'approved'): ?>
                            The enrollment application has been approved and the accounts are now active.
                        <?php else: ?>
                            The enrollment application has been rejected and the accounts have been disabled.
                        <?php endif; ?>
                    </p>
                </div>
                
                <div class="success-details">
                    <div class="detail-row">
                        <span class="detail-label">Student:</span>
                        <span class="detail-value"><?php echo $successData ? htmlspecialchars($successData['student_name']) : ''; ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Enrollment ID:</span>
                        <span class="detail-value">#<?php echo $successData ? $successData['enrollment_id'] : ''; ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Action:</span>
                        <span class="detail-value">
                            <?php if ($successData && $successData['action'] === 'approved'): ?>
                                <span class="status-badge status-active">Approved</span>
                            <?php else: ?>
                                <span class="status-badge status-rejected">Rejected</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                
                <div class="success-actions">
                    <button type="button" class="btn btn-primary" onclick="closeSuccessModal()" title="Continue Managing">
                        <i class="fas fa-check"></i>
                    </button>
                    <a href="enrollments.php" class="btn btn-secondary" title="Refresh List">
                        <i class="fas fa-sync"></i>
                    </a>
                </div>
                
                <div class="auto-close-timer" id="autoCloseTimer">
                    This message will auto-close in <span id="countdown">5</span> seconds
                </div>
            </div>
        </div>
    </div>

    <script>
        // Enhanced Modal Functions
        let currentEnrollmentId = null;
        let currentStudentName = null;
        let currentEnrollmentDate = null;

        function showApproveModal(enrollmentId, studentName, enrollmentDate) {
            currentEnrollmentId = enrollmentId;
            currentStudentName = studentName;
            currentEnrollmentDate = enrollmentDate;
            
            document.getElementById('approveStudentName').textContent = studentName;
            document.getElementById('approveEnrollmentDate').textContent = `Enrolled on ${new Date(enrollmentDate).toLocaleDateString()}`;
            document.getElementById('approveModal').style.display = 'flex';
        }

        function showRejectModal(enrollmentId, studentName, enrollmentDate) {
            currentEnrollmentId = enrollmentId;
            currentStudentName = studentName;
            currentEnrollmentDate = enrollmentDate;
            
            document.getElementById('rejectStudentName').textContent = studentName;
            document.getElementById('rejectEnrollmentDate').textContent = `Enrolled on ${new Date(enrollmentDate).toLocaleDateString()}`;
            document.getElementById('rejectModal').style.display = 'flex';
        }

        function showApproveConfirmation() {
            closeModal('approveModal');
            
            document.getElementById('approveConfirmationStudentName').textContent = currentStudentName;
            document.getElementById('approveConfirmationEnrollmentDate').textContent = `Enrolled on ${new Date(currentEnrollmentDate).toLocaleDateString()}`;
            document.getElementById('approveConfirmLink').href = `enrollments.php?action=approve&id=${currentEnrollmentId}`;
            document.getElementById('approveConfirmationModal').style.display = 'flex';
        }

        function showRejectConfirmation() {
            closeModal('rejectModal');
            
            document.getElementById('rejectConfirmationStudentName').textContent = currentStudentName;
            document.getElementById('rejectConfirmationEnrollmentDate').textContent = `Enrolled on ${new Date(currentEnrollmentDate).toLocaleDateString()}`;
            document.getElementById('rejectConfirmLink').href = `enrollments.php?action=deny&id=${currentEnrollmentId}`;
            document.getElementById('rejectConfirmationModal').style.display = 'flex';
        }

        function showViewModal(enrollmentId, studentName, parentName, parentEmail, parentContact, studentGender, studentBirthday, enrollmentDate, enrollmentStatus) {
            // Calculate age
            const birthDate = new Date(studentBirthday);
            const today = new Date();
            const age = today.getFullYear() - birthDate.getFullYear();
            const monthDiff = today.getMonth() - birthDate.getMonth();
            const actualAge = monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate()) ? age - 1 : age;
            
            document.getElementById('viewStudentName').textContent = studentName;
            document.getElementById('viewStudentNameFull').textContent = studentName;
            document.getElementById('viewParentName').textContent = parentName;
            document.getElementById('viewParentEmail').textContent = parentEmail;
            document.getElementById('viewParentContact').textContent = parentContact;
            document.getElementById('viewStudentGender').textContent = studentGender;
            document.getElementById('viewStudentBirthday').textContent = new Date(studentBirthday).toLocaleDateString();
            document.getElementById('viewStudentAge').textContent = `${actualAge} years old`;
            document.getElementById('viewEnrollmentDate').textContent = new Date(enrollmentDate).toLocaleDateString();
            document.getElementById('viewEnrollmentId').textContent = `#${enrollmentId}`;
            
            // Set status badge
            const statusElement = document.getElementById('viewEnrollmentStatus');
            let statusClass = 'status-pending';
            let statusText = 'Pending';
            
            if (enrollmentStatus === 'approved') {
                statusClass = 'status-active';
                statusText = 'Approved';
            } else if (enrollmentStatus === 'rejected') {
                statusClass = 'status-rejected';
                statusText = 'Rejected';
            }
            
            statusElement.innerHTML = `<span class="status-badge ${statusClass}">${statusText}</span>`;
                
            document.getElementById('viewModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Success Modal Functions
        function closeSuccessModal() {
            document.getElementById('successModal').style.display = 'none';
            // Clear any existing countdown
            if (window.autoCloseTimeout) {
                clearTimeout(window.autoCloseTimeout);
                clearInterval(window.countdownInterval);
            }
        }

        // Auto-close success modal after 5 seconds
        function startAutoClose() {
            let seconds = 5;
            const countdownElement = document.getElementById('countdown');
            const timerElement = document.getElementById('autoCloseTimer');
            
            if (!countdownElement || !timerElement) return;
            
            window.countdownInterval = setInterval(function() {
                seconds--;
                countdownElement.textContent = seconds;
                
                if (seconds <= 0) {
                    clearInterval(window.countdownInterval);
                    closeSuccessModal();
                }
            }, 1000);
            
            window.autoCloseTimeout = setTimeout(function() {
                closeSuccessModal();
            }, 5000);
        }

        // Initialize auto-close if success modal is shown
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($showSuccessModal): ?>
                // Show success modal
                document.getElementById('successModal').style.display = 'flex';
                // Start auto-close timer
                startAutoClose();
            <?php endif; ?>
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    if (modal.id === 'successModal') {
                        closeSuccessModal();
                    } else {
                        modal.style.display = 'none';
                    }
                }
            }
        }

        // Close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const successModal = document.getElementById('successModal');
                if (successModal.style.display === 'flex') {
                    closeSuccessModal();
                } else {
                    const modals = document.getElementsByClassName('modal');
                    for (let modal of modals) {
                        modal.style.display = 'none';
                    }
                }
            }
        });

        // Auto-submit form when filters change
        document.getElementById('status').addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('date').addEventListener('change', function() {
            this.form.submit();
        });
    </script>
</body>
</html>