<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is staff
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'staff') {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$current_user = [
    'id' => $_SESSION['user_id'],
    'name' => $_SESSION['name'],
    'role' => $_SESSION['role'],
    'username' => $_SESSION['username']
];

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

// Handle enrollment actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $enrollment_id = $_GET['id'];
    $action = $_GET['action'];
    
    try {
        if ($action === 'approve') {
            // Get enrollment details
            $enrollment = $db->getSingle("SELECT * FROM enrollment_form WHERE enrollment_id = ?", [$enrollment_id]);
            
            if ($enrollment) {
                // Start transaction for multiple updates
                $db->beginTransaction();
                
                try {
                    // 1. Update enrollment status to Approved
                    $db->update("UPDATE enrollment_form SET status = 'Approved' WHERE enrollment_id = ?", [$enrollment_id]);
                    
                    // 2. Activate the parent account (set status to 'active')
                    $db->update("UPDATE parent SET status = 'active' WHERE parent_id = ?", [$enrollment['parent_id']]);
                    
                    // 3. Activate the student account (set status to 'active')  
                    $db->update("UPDATE student SET status = 'active' WHERE student_id = ?", [$enrollment['student_id']]);
                    
                    // Commit all changes
                    $db->commit();
                    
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
            }
            
        } elseif ($action === 'deny') {
            // Get enrollment details first
            $enrollment = $db->getSingle("SELECT * FROM enrollment_form WHERE enrollment_id = ?", [$enrollment_id]);
            
            if ($enrollment) {
                // Start transaction
                $db->beginTransaction();
                
                try {
                    // 1. Update enrollment status to Rejected (soft delete)
                    $db->update("UPDATE enrollment_form SET status = 'Rejected' WHERE enrollment_id = ?", [$enrollment_id]);
                    
                    // 2. Mark parent as rejected (soft delete)
                    $db->update("UPDATE parent SET status = 'rejected' WHERE parent_id = ?", [$enrollment['parent_id']]);
                    
                    // 3. Mark student as rejected (soft delete)  
                    $db->update("UPDATE student SET status = 'rejected' WHERE student_id = ?", [$enrollment['student_id']]);
                    
                    $db->commit();
                    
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
        }
    } catch (Exception $e) {
        $_SESSION['action_result'] = [
            'type' => 'error',
            'message' => "Error processing request: " . $e->getMessage()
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

// Get enrollment data with filters
$filter_status = $_GET['status'] ?? '';
$filter_date = $_GET['date'] ?? '';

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

$enrollments = $db->getAll($enrollment_query, $params);

// Get stats
$total_enrollments = count($enrollments);
$pending_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'Pending'")['count'];
$approved_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'Approved'")['count'];
$rejected_count = $db->getSingle("SELECT COUNT(*) as count FROM enrollment_form WHERE status = 'Rejected'")['count'];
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
        
        /* Sidebar Styles - Green Theme */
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
        
        /* Main Content */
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
            <h2>Staff Dashboard</h2>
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
                    <p>Staff Member</p>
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
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $total_enrollments; ?></div>
                <div class="stat-label">Total Enrollments</div>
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
                            <option value="Pending" <?php echo $filter_status == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="Approved" <?php echo $filter_status == 'Approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="Rejected" <?php echo $filter_status == 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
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
                                        echo $enrollment['status'] === 'Approved' ? 'badge-success' : 
                                             ($enrollment['status'] === 'Rejected' ? 'badge-danger' : 'badge-warning'); 
                                    ?>">
                                        <?php echo htmlspecialchars($enrollment['status']); ?>
                                    </span>
                                </td>
                                <td class="actions-cell">
                                    <div class="action-btns">
                                        <?php if ($enrollment['status'] === 'Pending'): ?>
                                            <button class="btn btn-success btn-sm" onclick="showApproveModal(<?php echo $enrollment['enrollment_id']; ?>, '<?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?>')" title="Approve">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="showDenyModal(<?php echo $enrollment['enrollment_id']; ?>, '<?php echo htmlspecialchars($enrollment['student_firstname'] . ' ' . $enrollment['student_lastname']); ?>')" title="Reject">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button class="btn btn-info btn-sm" onclick="showViewModal(<?php echo $enrollment['enrollment_id']; ?>)" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                                    <p>No enrollment applications found.</p>
                                    <?php if ($filter_status || $filter_date): ?>
                                        <p>Try adjusting your filters.</p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <?php if ($showSuccessModal && $successData && $successData['type'] === 'success'): ?>
    <div class="modal success-modal" id="successModal" style="display: flex;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Success!</h3>
                <button class="close-btn" onclick="closeSuccessModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="success-message">
                    <i class="fas fa-check-circle success-icon"></i>
                    <h4>Enrollment <?php echo $successData['action']; ?> Successfully</h4>
                    <p>The enrollment application for <strong><?php echo htmlspecialchars($successData['student_name']); ?></strong> has been <?php echo $successData['action']; ?> successfully.</p>
                </div>
                <div class="success-details">
                    <div class="detail-row">
                        <span class="detail-label">Student:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($successData['student_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Enrollment ID:</span>
                        <span class="detail-value">#<?php echo $successData['enrollment_id']; ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Action:</span>
                        <span class="detail-value"><?php echo ucfirst($successData['action']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Time:</span>
                        <span class="detail-value"><?php echo date('M j, Y g:i A'); ?></span>
                    </div>
                </div>
                <div class="success-actions">
                    <button class="btn btn-primary" onclick="closeSuccessModal()" style="width: 100%;">
                        <i class="fas fa-check"></i> Continue Managing Enrollments
                    </button>
                </div>
                <div class="auto-close-timer">
                    <i class="fas fa-info-circle"></i> This message will auto-close in <span id="countdown">5</span> seconds
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- View Enrollment Modal -->
    <div class="modal" id="viewModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-eye"></i> Enrollment Details</h3>
                <button class="close-btn" onclick="closeModal('viewModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="viewModalBody">
                <!-- Content will be loaded via AJAX -->
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('viewModal')">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>

    <!-- Approve Confirmation Modal -->
    <div class="modal confirmation-modal" id="approveModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Approve Enrollment</h3>
                <button class="close-btn" onclick="closeModal('approveModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="confirmation-icon">
                    <i class="fas fa-question-circle"></i>
                </div>
                <div class="confirmation-message">
                    <h4>Confirm Approval</h4>
                    <p>Are you sure you want to approve the enrollment application for <strong id="approveStudentName"></strong>?</p>
                </div>
                <div class="confirmation-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>This action will:</strong>
                    <ul class="action-list">
                        <li><i class="fas fa-check"></i> Approve the enrollment application</li>
                        <li><i class="fas fa-user-check"></i> Activate the student account</li>
                        <li><i class="fas fa-user-check"></i> Activate the parent account</li>
                        <li><i class="fas fa-database"></i> Update all related records</li>
                    </ul>
                </div>
                <div class="confirmation-actions">
                    <button class="btn btn-secondary" onclick="closeModal('approveModal')">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button class="btn btn-success" id="confirmApproveBtn">
                        <i class="fas fa-check"></i> Yes, Approve
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Deny Confirmation Modal -->
    <div class="modal confirmation-modal" id="denyModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle"></i> Reject Enrollment</h3>
                <button class="close-btn" onclick="closeModal('denyModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="confirmation-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="confirmation-message">
                    <h4>Confirm Rejection</h4>
                    <p>Are you sure you want to reject the enrollment application for <strong id="denyStudentName"></strong>?</p>
                </div>
                <div class="confirmation-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>This action will:</strong>
                    <ul class="action-list">
                        <li><i class="fas fa-times"></i> Reject the enrollment application</li>
                        <li><i class="fas fa-user-slash"></i> Mark student account as rejected</li>
                        <li><i class="fas fa-user-slash"></i> Mark parent account as rejected</li>
                        <li><i class="fas fa-database"></i> Update all related records</li>
                    </ul>
                    <p style="margin-top: 0.5rem; font-weight: 600; color: #721c24;">
                        <i class="fas fa-info-circle"></i> This action cannot be undone.
                    </p>
                </div>
                <div class="confirmation-actions">
                    <button class="btn btn-secondary" onclick="closeModal('denyModal')">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button class="btn btn-danger" id="confirmDenyBtn">
                        <i class="fas fa-times"></i> Yes, Reject
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function showModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }

        // Success modal auto-close
        <?php if ($showSuccessModal && $successData && $successData['type'] === 'success'): ?>
        let countdown = 5;
        const countdownElement = document.getElementById('countdown');
        const countdownInterval = setInterval(() => {
            countdown--;
            countdownElement.textContent = countdown;
            if (countdown <= 0) {
                clearInterval(countdownInterval);
                closeSuccessModal();
            }
        }, 1000);

        function closeSuccessModal() {
            closeModal('successModal');
            // Remove success parameter from URL
            const url = new URL(window.location);
            url.searchParams.delete('success');
            window.history.replaceState({}, '', url);
        }
        <?php endif; ?>

        // View enrollment details
        function showViewModal(enrollmentId) {
            // Show loading state
            document.getElementById('viewModalBody').innerHTML = `
                <div style="text-align: center; padding: 2rem;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: #28a745; margin-bottom: 1rem;"></i>
                    <p>Loading enrollment details...</p>
                </div>
            `;
            
            showModal('viewModal');
            
            // Fetch enrollment details via AJAX
            fetch(`get_enrollment_details.php?id=${enrollmentId}`)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('viewModalBody').innerHTML = data;
                })
                .catch(error => {
                    document.getElementById('viewModalBody').innerHTML = `
                        <div style="text-align: center; padding: 2rem; color: #dc3545;">
                            <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                            <p>Error loading enrollment details.</p>
                            <p style="font-size: 0.9rem;">${error}</p>
                        </div>
                    `;
                });
        }

        // Approve enrollment
        function showApproveModal(enrollmentId, studentName) {
            document.getElementById('approveStudentName').textContent = studentName;
            document.getElementById('confirmApproveBtn').onclick = function() {
                window.location.href = `enrollments.php?action=approve&id=${enrollmentId}`;
            };
            showModal('approveModal');
        }

        // Deny enrollment
        function showDenyModal(enrollmentId, studentName) {
            document.getElementById('denyStudentName').textContent = studentName;
            document.getElementById('confirmDenyBtn').onclick = function() {
                window.location.href = `enrollments.php?action=deny&id=${enrollmentId}`;
            };
            showModal('denyModal');
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const modals = document.querySelectorAll('.modal');
                modals.forEach(modal => {
                    modal.style.display = 'none';
                });
            }
        });
    </script>
</body>
</html>