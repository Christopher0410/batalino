<?php
// teacher/dashboard.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is teacher
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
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

// Get teacher details
$teacher = $db->getSingle("SELECT * FROM teacher WHERE teacher_id = ?", [$current_user['id']]);

if (!$teacher || !is_array($teacher)) {
    header('Location: ../login.php');
    exit;
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Verify current password
    if (password_verify($current_password, $teacher['password'])) {
        if ($new_password === $confirm_password) {
            if (strlen($new_password) >= 6) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $db->update("UPDATE teacher SET password = ? WHERE teacher_id = ?", [$hashed_password, $current_user['id']]);
                $password_message = "Password changed successfully!";
                $message_type = "success";
                // Refresh teacher data
                $teacher = $db->getSingle("SELECT * FROM teacher WHERE teacher_id = ?", [$current_user['id']]);
            } else {
                $password_message = "New password must be at least 6 characters long.";
                $message_type = "error";
            }
        } else {
            $password_message = "New passwords do not match.";
            $message_type = "error";
        }
    } else {
        $password_message = "Current password is incorrect.";
        $message_type = "error";
    }
}

// Get teacher-specific counts with proper error handling
$assigned_students_result = $db->getSingle("
    SELECT COUNT(DISTINCT cs.student_id) as count 
    FROM class_student cs 
    INNER JOIN class c ON cs.class_id = c.class_id 
    WHERE c.teacher_id = ? AND cs.status = 'Active'
", [$current_user['id']]);
$assigned_students_count = ($assigned_students_result && isset($assigned_students_result['count'])) ? $assigned_students_result['count'] : 0;

$today_attendance_result = $db->getSingle("
    SELECT COUNT(*) as count 
    FROM attendance 
    WHERE teacher_id = ? AND DATE(attendance_date) = CURDATE()
", [$current_user['id']]);
$today_attendance_count = ($today_attendance_result && isset($today_attendance_result['count'])) ? $today_attendance_result['count'] : 0;

$total_classes_result = $db->getSingle("
    SELECT COUNT(*) as count 
    FROM class 
    WHERE teacher_id = ?
", [$current_user['id']]);
$total_classes_count = ($total_classes_result && isset($total_classes_result['count'])) ? $total_classes_result['count'] : 0;

// Get today's schedule - Fixed query to match your database structure
$today_schedule = $db->getAll("
    SELECT c.class_name, c.class_description, c.academic_year
    FROM class c 
    WHERE c.teacher_id = ?
    ORDER BY c.class_name
", [$current_user['id']]);

// If you want to show schedule with actual schedule times, you'll need to join with the schedule table
// For now, we'll use the simple class information

// Function to mask email
function maskEmail($email) {
    if (empty($email)) return 'Not set';
    
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    
    $username = $parts[0];
    $domain = $parts[1];
    
    // Mask username - show first character, then stars, then last character
    if (strlen($username) <= 2) {
        $masked_username = substr($username, 0, 1) . '***';
    } else {
        $masked_username = substr($username, 0, 1) . '***' . substr($username, -1);
    }
    
    // Mask domain - show first character of domain and TLD
    $domain_parts = explode('.', $domain);
    if (count($domain_parts) >= 2) {
        $masked_domain = substr($domain_parts[0], 0, 1) . '***.' . end($domain_parts);
    } else {
        $masked_domain = substr($domain, 0, 1) . '***';
    }
    
    return $masked_username . '@' . $masked_domain;
}

// Function to mask username
function maskUsername($username) {
    if (empty($username)) return 'Not set';
    
    if (strlen($username) <= 2) {
        return substr($username, 0, 1) . '***';
    } else {
        return substr($username, 0, 1) . '***' . substr($username, -1);
    }
}

// Function to mask contact number
function maskContact($contact) {
    if (empty($contact)) return 'Not set';
    
    if (strlen($contact) <= 4) {
        return substr($contact, 0, 2) . '***';
    } else {
        return substr($contact, 0, 2) . '***' . substr($contact, -2);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
   <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme (Updated) */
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
        .profile-avatar { width: 45px; height: 45px; background: #8e44ad; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Dashboard Cards */
        .dashboard-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border-left: 4px solid; }
        .card.students { border-left-color: #8e44ad; }
        .card.attendance { border-left-color: #e74c3c; }
        .card.classes { border-left-color: #f39c12; }
        .card.schedule { border-left-color: #16a085; }
        .card-icon { width: 60px; height: 60px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1rem; }
        .card.students .card-icon { background: #e8daef; color: #8e44ad; }
        .card.attendance .card-icon { background: #fadbd8; color: #e74c3c; }
        .card.classes .card-icon { background: #fdebd0; color: #f39c12; }
        .card.schedule .card-icon { background: #d1f2eb; color: #16a085; }
        .card h3 { font-size: 1.1rem; color: #6c757d; margin-bottom: 0.5rem; }
        .card .number { font-size: 2rem; font-weight: 700; color: #2c3e50; }
        
        /* Today's Schedule */
        .schedule-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .schedule-list { display: grid; gap: 1rem; }
        .schedule-item { display: flex; justify-content: space-between; align-items: center; padding: 1rem; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #8e44ad; }
        .schedule-info h4 { color: #2c3e50; margin-bottom: 0.25rem; }
        .schedule-info p { color: #6c757d; font-size: 0.9rem; }
        .schedule-time { background: #8e44ad; color: white; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 600; }
        
        /* Profile Section */
        .profile-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        
        .profile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
        .profile-info-card, .password-card { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; }
        .info-item { margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
        .info-item:last-child { margin-bottom: 0; border-bottom: none; }
        .info-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; margin-bottom: 0.25rem; }
        .info-value { color: #2c3e50; font-size: 1rem; }
        .masked-info { font-family: monospace; background: #e9ecef; padding: 0.25rem 0.5rem; border-radius: 4px; display: inline-block; }
        
        .form-group { margin-bottom: 1.5rem; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #8e44ad; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #8e44ad; color: white; }
        .btn-primary:hover { background: #7d3c98; transform: translateY(-2px); }
        
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .security-note { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 1rem; margin-top: 1rem; }
        .security-note i { color: #f39c12; margin-right: 0.5rem; }
        
        .no-schedule { text-align: center; padding: 2rem; color: #6c757d; }
        .no-schedule i { font-size: 3rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .profile-grid { grid-template-columns: 1fr; }
            .dashboard-cards { grid-template-columns: 1fr; }
            .schedule-item { flex-direction: column; align-items: flex-start; gap: 1rem; }
            .schedule-time { align-self: flex-end; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Teacher Dashboard</h2>
            <p>School Management System</p>
        </div>
        <div class="sidebar-menu">
            <div class="menu-section">
                <h3>Navigation</h3>
                <a href="dashboard.php" class="menu-item active">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </div>
            
            <div class="menu-section">
                <h3>Teaching</h3>
                <a href="my_students.php" class="menu-item">
                    <i class="fas fa-users"></i>
                    <span>My Students</span>
                </a>
                <a href="attendance.php" class="menu-item">
                    <i class="fas fa-clipboard-check"></i>
                    <span>Take Attendance</span>
                </a>
                <a href="view_attendance.php" class="menu-item">
                    <i class="fas fa-chart-bar"></i>
                    <span>View Attendance</span>
                </a>
                <a href="my_schedule.php" class="menu-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>My Schedule</span>
                </a>
                <a href="my_classes.php" class="menu-item">
                    <i class="fas fa-school"></i>
                    <span>My Classes</span>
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
            <h1>Teacher Dashboard</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['name'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['name']); ?></h4>
                    <p>Teacher</p>
                </div>
            </div>
        </div>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card students">
                <div class="card-icon">
                    <i class="fas fa-users"></i>
                </div>
                <h3>Assigned Students</h3>
                <div class="number"><?php echo $assigned_students_count; ?></div>
                <small>Students in your classes</small>
            </div>
            
            <div class="card attendance">
                <div class="card-icon">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <h3>Today's Attendance</h3>
                <div class="number"><?php echo $today_attendance_count; ?></div>
                <small>Attendance records today</small>
            </div>
            
            <div class="card classes">
                <div class="card-icon">
                    <i class="fas fa-school"></i>
                </div>
                <h3>Total Classes</h3>
                <div class="number"><?php echo $total_classes_count; ?></div>
                <small>Classes assigned to you</small>
            </div>
            
            <div class="card schedule">
                <div class="card-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <h3>My Classes</h3>
                <div class="number"><?php echo is_array($today_schedule) ? count($today_schedule) : 0; ?></div>
                <small>Total classes teaching</small>
            </div>
        </div>

        <!-- Today's Classes Section -->
        <div class="schedule-section">
            <div class="section-header">
                <h2><i class="fas fa-school"></i> My Classes</h2>
                <span style="color: #6c757d; font-size: 0.9rem;">Academic Year: <?php echo date('Y'); ?></span>
            </div>
            
            <div class="schedule-list">
                <?php if (is_array($today_schedule) && !empty($today_schedule)): ?>
                    <?php foreach ($today_schedule as $class): ?>
                        <div class="schedule-item">
                            <div class="schedule-info">
                                <h4><?php echo htmlspecialchars($class['class_name'] ?? 'Unnamed Class'); ?></h4>
                                <p><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($class['class_description'] ?? 'No description'); ?></p>
                                <p><i class="fas fa-calendar"></i> Academic Year: <?php echo htmlspecialchars($class['academic_year'] ?? 'Not set'); ?></p>
                            </div>
                            <div class="schedule-time">
                                <i class="fas fa-book"></i> Class
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-schedule">
                        <i class="fas fa-school"></i>
                        <h3>No Classes Assigned</h3>
                        <p>You are not currently assigned to any classes. Contact administration.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Profile Section -->
        <div class="profile-section">
            <div class="section-header">
                <h2><i class="fas fa-user-circle"></i> Profile Information</h2>
            </div>
            
            <div class="profile-grid">
                <!-- Personal Information -->
                <div class="profile-info-card">
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-info-circle"></i> Personal Information
                    </h3>
                    
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskUsername($teacher['username']); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskEmail($teacher['email'] ?? ''); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Contact Number</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskContact($teacher['contact'] ?? ''); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Role</div>
                        <div class="info-value">Teacher</div>
                    </div>

                    <div class="security-note">
                        <i class="fas fa-shield-alt"></i>
                        <strong>Security Note:</strong> Sensitive information is masked for your protection.
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="password-card">
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-lock"></i> Change Password
                    </h3>
                    
                    <?php if (isset($password_message)): ?>
                        <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                            <?php echo $password_message; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="6">
                        </div>
                        
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>