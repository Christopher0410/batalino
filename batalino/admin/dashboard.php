<?php
// admin/dashboard.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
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

// Get admin details
$admin = $db->getSingle("SELECT * FROM Admin WHERE admin_id = ?", [$current_user['id']]);

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Verify current password
    if (password_verify($current_password, $admin['password'])) {
        if ($new_password === $confirm_password) {
            if (strlen($new_password) >= 6) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $db->update("UPDATE Admin SET password = ? WHERE admin_id = ?", [$hashed_password, $current_user['id']]);
                $password_message = "Password changed successfully!";
                $message_type = "success";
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

// UPDATED: Get accurate counts for dashboard with status consideration
$total_students = $db->getSingle("SELECT COUNT(*) as count FROM Student")['count'];
$active_students = $db->getSingle("SELECT COUNT(*) as count FROM Student WHERE status = 'active'")['count'];
$inactive_students = $db->getSingle("SELECT COUNT(*) as count FROM Student WHERE status = 'inactive'")['count'];

$teacher_count = $db->getSingle("SELECT COUNT(*) as count FROM Teacher")['count'];
$staff_count = $db->getSingle("SELECT COUNT(*) as count FROM Staff")['count'];
$pending_enrollments = $db->getSingle("SELECT COUNT(*) as count FROM Enrollment_Form WHERE status = 'Pending'")['count'];

// Get parent stats
$active_parents = $db->getSingle("SELECT COUNT(*) as count FROM Parent WHERE status = 'active'")['count'];
$inactive_parents = $db->getSingle("SELECT COUNT(*) as count FROM Parent WHERE status = 'inactive'")['count'];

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
    <title>Admin Dashboard - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* CSS Variables for consistent theming */
        :root {
            --primary-color: #28a745;
            --primary-dark: #218838;
            --primary-light: #20c997;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --info-color: #17a2b8;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --text-color: #2c3e50;
            --border-color: #e9ecef;
            --card-shadow: 0 4px 15px rgba(0,0,0,0.1);
            --hover-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: var(--text-color);
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 260px;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-light) 100%);
            color: white;
            padding: 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 100;
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h2 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .sidebar-header p {
            opacity: 0.8;
            font-size: 0.9rem;
        }

        .sidebar-menu {
            padding: 1.5rem 0;
        }

        .menu-section {
            margin-bottom: 1.5rem;
        }

        .menu-section h3 {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0 1.5rem;
            margin-bottom: 1rem;
            opacity: 0.7;
        }

        .menu-item {
            display: flex;
            align-items: center;
            padding: 0.75rem 1.5rem;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .menu-item:hover {
            background: rgba(255,255,255,0.1);
            border-left-color: rgba(255,255,255,0.5);
            color: white;
        }

        .menu-item.active {
            background: rgba(255,255,255,0.15);
            border-left-color: white;
        }

        .menu-item i {
            width: 20px;
            margin-right: 0.75rem;
            font-size: 1.1rem;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 2rem;
        }

        /* Top Bar Styles */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .profile-avatar {
            width: 45px;
            height: 45px;
            background: var(--primary-color);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
        }

        .profile-info h4 {
            margin-bottom: 0.25rem;
            color: var(--text-color);
        }

        .profile-info p {
            color: var(--secondary-color);
            font-size: 0.9rem;
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: var(--card-shadow);
            border-left: 4px solid;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }

        .card.students {
            border-left-color: var(--primary-color);
        }

        .card.active-students {
            border-left-color: var(--success-color);
        }

        .card.inactive-students {
            border-left-color: var(--secondary-color);
        }

        .card.teachers {
            border-left-color: var(--info-color);
        }

        .card.staff {
            border-left-color: var(--warning-color);
        }

        .card.parents {
            border-left-color: var(--primary-light);
        }

        .card.enrollments {
            border-left-color: var(--danger-color);
        }

        .card-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-text h3 {
            font-size: 0.9rem;
            color: var(--secondary-color);
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .card-text .number {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--text-color);
            margin-bottom: 0.25rem;
        }

        .card-text .sub-text {
            font-size: 0.8rem;
            color: var(--secondary-color);
        }

        .card-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .card.students .card-icon {
            background: rgba(40, 167, 69, 0.1);
            color: var(--primary-color);
        }

        .card.active-students .card-icon {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
        }

        .card.inactive-students .card-icon {
            background: rgba(108, 117, 125, 0.1);
            color: var(--secondary-color);
        }

        .card.teachers .card-icon {
            background: rgba(23, 162, 184, 0.1);
            color: var(--info-color);
        }

        .card.staff .card-icon {
            background: rgba(255, 193, 7, 0.1);
            color: var(--warning-color);
        }

        .card.parents .card-icon {
            background: rgba(32, 201, 151, 0.1);
            color: var(--primary-light);
        }

        .card.enrollments .card-icon {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        /* Profile Section */
        .profile-section {
            background: white;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .section-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-light) 100%);
            color: white;
            padding: 1.5rem 2rem;
        }

        .section-header h2 {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.5rem;
        }

        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
        }

        .profile-info-card, .password-card {
            padding: 2rem;
        }

        .profile-info-card {
            border-right: 1px solid var(--border-color);
        }

        .profile-info-card h3, .password-card h3 {
            margin-bottom: 1.5rem;
            color: var(--text-color);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid var(--border-color);
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: var(--text-color);
        }

        .info-value {
            color: var(--secondary-color);
        }

        .masked-info {
            font-family: monospace;
            background: var(--light-color);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            border: 1px solid var(--border-color);
        }

        .security-note {
            margin-top: 1.5rem;
            padding: 1rem;
            background: rgba(23, 162, 184, 0.1);
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--info-color);
            font-size: 0.9rem;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--text-color);
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
        }

        /* Button Styles */
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        /* Alert Styles */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }

        .alert-error {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }
            
            .profile-info-card {
                border-right: none;
                border-bottom: 1px solid var(--border-color);
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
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
                <a href="dashboard.php" class="menu-item active">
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
            <h1>Admin Dashboard</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['username'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['username']); ?></h4>
                    <p>Administrator</p>
                </div>
            </div>
        </div>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card students">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Total Students</h3>
                        <div class="number"><?php echo $total_students; ?></div>
                        <div class="sub-text">All registered students</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
            </div>
            
            <div class="card active-students">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Active Students</h3>
                        <div class="number"><?php echo $active_students; ?></div>
                        <div class="sub-text">Currently enrolled</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
            </div>
            
            <div class="card inactive-students">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Inactive Students</h3>
                        <div class="number"><?php echo $inactive_students; ?></div>
                        <div class="sub-text">Deactivated accounts</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-slash"></i>
                    </div>
                </div>
            </div>
            
            <div class="card teachers">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Total Teachers</h3>
                        <div class="number"><?php echo $teacher_count; ?></div>
                        <div class="sub-text">Teaching staff</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                </div>
            </div>
            
            <div class="card staff">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Staff Members</h3>
                        <div class="number"><?php echo $staff_count; ?></div>
                        <div class="sub-text">Administrative staff</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-tie"></i>
                    </div>
                </div>
            </div>
            
            <div class="card parents">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Active Parents</h3>
                        <div class="number"><?php echo $active_parents; ?></div>
                        <div class="sub-text">Parent accounts</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-friends"></i>
                    </div>
                </div>
            </div>
            
            <div class="card enrollments">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Pending Enrollments</h3>
                        <div class="number"><?php echo $pending_enrollments; ?></div>
                        <div class="sub-text">Awaiting approval</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                </div>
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
                    <h3><i class="fas fa-info-circle"></i> Account Information</h3>
                    
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskUsername($admin['username']); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskEmail($admin['email'] ?? ''); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Contact Number</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskContact($admin['contact'] ?? ''); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Role</div>
                        <div class="info-value">Administrator</div>
                    </div>

                    <div class="security-note">
                        <i class="fas fa-shield-alt"></i>
                        <strong>Security Note:</strong> Sensitive information is masked for your protection.
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="password-card">
                    <h3><i class="fas fa-lock"></i> Change Password</h3>
                    
                    <?php if (isset($password_message)): ?>
                        <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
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