<?php
// parent/teachers.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is parent
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'parent') {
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

// Get parent details
$parent = $db->getSingle("SELECT * FROM parent WHERE parent_id = ?", [$current_user['id']]);

if (!$parent || !is_array($parent)) {
    header('Location: ../login.php');
    exit;
}

// Get all teachers assigned to parent's children
$teachers = $db->getAll("
    SELECT DISTINCT 
        t.teacher_id,
        t.teacher_firstname,
        t.teacher_lastname,
        t.email as teacher_email,
        t.contact as teacher_contact,
        GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ', ') as classes_taught,
        GROUP_CONCAT(DISTINCT CONCAT(s.student_firstname, ' ', s.student_lastname) ORDER BY s.student_firstname SEPARATOR ', ') as students
    FROM teacher t
    INNER JOIN class c ON t.teacher_id = c.teacher_id
    INNER JOIN class_student cs ON c.class_id = cs.class_id
    INNER JOIN student s ON cs.student_id = s.student_id
    WHERE s.parent_id = ? AND cs.status = 'Active'
    GROUP BY t.teacher_id, t.teacher_firstname, t.teacher_lastname, t.email, t.contact
    ORDER BY t.teacher_lastname, t.teacher_firstname
", [$current_user['id']]);

// Function to mask contact number for security
function maskContact($contact) {
    if (empty($contact)) return 'Not provided';
    if (strlen($contact) <= 4) return $contact;
    return substr($contact, 0, 3) . '****' . substr($contact, -3);
}

// Function to mask email for security
function maskEmail($email) {
    if (empty($email)) return 'Not provided';
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    
    $username = $parts[0];
    $domain = $parts[1];
    
    if (strlen($username) <= 2) {
        $masked_username = substr($username, 0, 1) . '***';
    } else {
        $masked_username = substr($username, 0, 2) . '***' . substr($username, -1);
    }
    
    return $masked_username . '@' . $domain;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teachers - Parent Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme */
        .sidebar { width: 260px; background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; }
        .sidebar-header { padding: 2rem 1.5rem; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header h2 { font-size: 1.5rem; margin-bottom: 0.5rem; }
        .sidebar-header p { opacity: 0.8; font-size: 0.9rem; }
        .sidebar-menu { padding: 1.5rem 0; }
        .menu-section { margin-bottom: 1.5rem; }
        .menu-section h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 1px; padding: 0 1.5rem; margin-bottom: 1rem; opacity: 0.7; }
        .menu-item { display: flex; align-items: center; padding: 0.75rem 1.5rem; color: white; text-decoration: none; transition: all 0.3s ease; border-left: 3px solid transparent; }
        .menu-item:hover { background: rgba(255,255,255,0.1); border-left-color: rgba(255,255,255,0.5); }
        .menu-item.active { background: rgba(255,255,255,0.15); border-left-color: white; }
        .menu-item i { width: 20px; margin-right: 0.75rem; font-size: 1.1rem; }
        
        /* Main Content */
        .main-content { flex: 1; margin-left: 260px; padding: 2rem; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
        .user-profile { display: flex; align-items: center; gap: 1rem; }
        .profile-avatar { width: 45px; height: 45px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Teachers Section */
        .teachers-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .section-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .teachers-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(400px, 1fr)); gap: 2rem; }
        .teacher-card { background: #f8f9fa; border-radius: 12px; padding: 2rem; border-left: 4px solid #27ae60; transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .teacher-card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        
        .teacher-header { display: flex; align-items: center; margin-bottom: 1.5rem; }
        .teacher-avatar { width: 80px; height: 80px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 2rem; margin-right: 1.5rem; }
        .teacher-info { flex: 1; }
        .teacher-name { font-size: 1.5rem; font-weight: 700; color: #2c3e50; margin-bottom: 0.5rem; }
        .teacher-title { color: #6c757d; font-size: 1rem; }
        
        .teacher-details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; }
        .detail-item { display: flex; flex-direction: column; }
        .detail-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; margin-bottom: 0.25rem; }
        .detail-value { color: #2c3e50; font-size: 1rem; }
        .masked-info { font-family: monospace; background: #e9ecef; padding: 0.25rem 0.5rem; border-radius: 4px; display: inline-block; }
        
        /* Classes and Students Section */
        .assignment-section { margin-top: 1.5rem; }
        .assignment-section h4 { color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .info-box { background: white; padding: 1.5rem; border-radius: 8px; margin-bottom: 1rem; border-left: 3px solid #27ae60; }
        .info-box h5 { color: #2c3e50; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        .info-content { color: #6c757d; }
        
        .no-teachers { text-align: center; padding: 4rem; color: #6c757d; }
        .no-teachers i { font-size: 5rem; margin-bottom: 1.5rem; color: #bdc3c7; }
        
        .teacher-count { background: #27ae60; color: white; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 600; }
        
        .security-note { background: #fdebd0; border: 1px solid #fad7a0; border-radius: 8px; padding: 1rem; margin-top: 1rem; }
        .security-note i { color: #f39c12; margin-right: 0.5rem; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .teachers-grid { grid-template-columns: 1fr; }
            .teacher-details-grid { grid-template-columns: 1fr; }
            .teacher-header { flex-direction: column; text-align: center; }
            .teacher-avatar { margin-right: 0; margin-bottom: 1rem; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Parent Dashboard</h2>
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
                <h3>Information</h3>
                <a href="my_children.php" class="menu-item">
                    <i class="fas fa-child"></i>
                    <span>My Children</span>
                </a>
                <a href="attendance.php" class="menu-item">
                    <i class="fas fa-clipboard-check"></i>
                    <span>Attendance</span>
                </a>
                <a href="teachers.php" class="menu-item active">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Teachers</span>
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
        <div class="top-bar">
            <h1>Teachers Information</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['name'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['name']); ?></h4>
                    <p>Parent</p>
                </div>
            </div>
        </div>

        <div class="teachers-section">
            <div class="section-header">
                <h2><i class="fas fa-chalkboard-teacher"></i> Teachers Assigned to My Children</h2>
                <div class="teacher-count">
                    <i class="fas fa-users"></i> <?php echo count($teachers); ?> Teachers
                </div>
            </div>
            
            <?php if (!empty($teachers)): ?>
                <div class="teachers-grid">
                    <?php foreach ($teachers as $teacher): ?>
                        <div class="teacher-card">
                            <!-- Teacher Header -->
                            <div class="teacher-header">
                                <div class="teacher-avatar">
                                    <?php echo strtoupper(substr($teacher['teacher_firstname'], 0, 1)); ?>
                                </div>
                                <div class="teacher-info">
                                    <div class="teacher-name">
                                        <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                                    </div>
                                    <div class="teacher-title">
                                        <i class="fas fa-chalkboard-teacher"></i> Teacher
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Teacher Contact Information -->
                            <div class="teacher-details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">Teacher ID</span>
                                    <span class="detail-value">#<?php echo $teacher['teacher_id']; ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Email Address</span>
                                    <span class="detail-value">
                                        <span class="masked-info"><?php echo maskEmail($teacher['teacher_email']); ?></span>
                                    </span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Contact Number</span>
                                    <span class="detail-value">
                                        <span class="masked-info"><?php echo maskContact($teacher['teacher_contact']); ?></span>
                                    </span>
                                </div>
                            </div>

                            <!-- Security Note -->
                            <div class="security-note">
                                <i class="fas fa-shield-alt"></i>
                                <strong>Privacy Protected:</strong> Contact information is masked for security. 
                                Please use school channels for communication.
                            </div>
                            
                            <!-- Classes Taught -->
                            <div class="assignment-section">
                                <div class="info-box">
                                    <h5><i class="fas fa-school"></i> Classes Teaching</h5>
                                    <div class="info-content">
                                        <?php echo $teacher['classes_taught'] ? htmlspecialchars($teacher['classes_taught']) : 'No classes assigned'; ?>
                                    </div>
                                </div>
                                
                                <div class="info-box">
                                    <h5><i class="fas fa-user-graduate"></i> Teaching My Children</h5>
                                    <div class="info-content">
                                        <?php echo $teacher['students'] ? htmlspecialchars($teacher['students']) : 'No direct student assignment'; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Contact Instructions -->
                            <div style="background: #e8f5e8; padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 3px solid #27ae60;">
                                <h5 style="color: #2c3e50; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem;">
                                    <i class="fas fa-info-circle"></i> Contact Information
                                </h5>
                                <p style="color: #6c757d; margin: 0; font-size: 0.9rem;">
                                    For communication with teachers, please use the official school channels:
                                    school office hours, parent-teacher meetings, or the school's communication platform.
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-teachers">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <h3>No Teachers Assigned</h3>
                    <p>There are currently no teachers assigned to your children's classes.</p>
                    <p style="margin-top: 1rem;">This could be because:</p>
                    <ul style="text-align: left; max-width: 400px; margin: 1rem auto; color: #6c757d;">
                        <li>Your children are not enrolled in any classes</li>
                        <li>Classes haven't been assigned teachers yet</li>
                        <li>There might be a temporary scheduling issue</li>
                    </ul>
                    <p>Please contact the school administration for more information.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Add interactive features
        document.addEventListener('DOMContentLoaded', function() {
            // Add click animation to teacher cards
            const teacherCards = document.querySelectorAll('.teacher-card');
            teacherCards.forEach(card => {
                card.addEventListener('click', function() {
                    this.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });
            
            // Auto-refresh every 5 minutes
            setTimeout(() => {
                window.location.reload();
            }, 300000);
        });
    </script>
</body>
</html>