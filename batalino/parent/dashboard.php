<?php
// parent/dashboard.php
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

// Get parent's children
$children = $db->getAll("
    SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname,
           s.birthday, s.gender, s.address, s.created_at
    FROM student s
    WHERE s.parent_id = ?
    ORDER BY s.student_firstname, s.student_lastname
", [$current_user['id']]);

// Get children's classes and teachers
$children_details = [];
foreach ($children as $child) {
    $child_classes = $db->getAll("
        SELECT c.class_id, c.class_name, c.class_description, c.academic_year,
               t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
               t.contact as teacher_contact
        FROM class_student cs
        INNER JOIN class c ON cs.class_id = c.class_id
        LEFT JOIN teacher t ON c.teacher_id = t.teacher_id
        WHERE cs.student_id = ? AND cs.status = 'Active'
        ORDER BY c.class_name
    ", [$child['student_id']]);
    
    $children_details[$child['student_id']] = [
        'info' => $child,
        'classes' => $child_classes
    ];
}

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}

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
    <title>Parent Dashboard - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme */
        .sidebar { width: 260px; background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; box-shadow: 2px 0 10px rgba(0,0,0,0.1); }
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
        .profile-avatar { width: 45px; height: 45px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Dashboard Cards */
        .dashboard-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border-left: 4px solid; }
        .card.children { border-left-color: #27ae60; }
        .card.classes { border-left-color: #27ae60; }
        .card.teachers { border-left-color: #27ae60; }
        .card.profile { border-left-color: #27ae60; }
        .card-icon { width: 60px; height: 60px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1rem; }
        .card.children .card-icon { background: #d4efdf; color: #27ae60; }
        .card.classes .card-icon { background: #d4efdf; color: #27ae60; }
        .card.teachers .card-icon { background: #d4efdf; color: #27ae60; }
        .card.profile .card-icon { background: #d4efdf; color: #27ae60; }
        .card h3 { font-size: 1.1rem; color: #6c757d; margin-bottom: 0.5rem; }
        .card .number { font-size: 2rem; font-weight: 700; color: #2c3e50; }
        
        /* Children Section */
        .children-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .children-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 1.5rem; }
        .child-card { background: #f8f9fa; border-radius: 12px; padding: 1.5rem; border-left: 4px solid #27ae60; transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .child-card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        
        .child-header { display: flex; align-items: flex-start; margin-bottom: 1rem; }
        .child-avatar { width: 60px; height: 60px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.5rem; margin-right: 1rem; }
        .child-info { flex: 1; }
        .child-name { font-size: 1.2rem; font-weight: 600; color: #2c3e50; margin-bottom: 0.25rem; }
        .child-details { color: #6c757d; font-size: 0.9rem; }
        
        .child-details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1rem; }
        .detail-item { display: flex; flex-direction: column; }
        .detail-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; margin-bottom: 0.25rem; }
        .detail-value { color: #2c3e50; font-size: 0.9rem; }
        
        /* Classes and Teachers Section */
        .classes-section { margin-top: 1.5rem; }
        .classes-section h4 { color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; font-size: 1rem; }
        .class-list { display: flex; flex-direction: column; gap: 1rem; }
        .class-item { background: white; padding: 1rem; border-radius: 8px; border-left: 3px solid #27ae60; }
        .class-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.5rem; }
        .teacher-info { background: #e8f5e8; padding: 0.75rem; border-radius: 6px; margin-top: 0.5rem; border-left: 3px solid #27ae60; }
        .teacher-info h5 { color: #2c3e50; margin-bottom: 0.25rem; display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem; }
        .teacher-details { color: #6c757d; font-size: 0.85rem; }
        
        /* Profile Section */
        .profile-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        
        .profile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
        .profile-info-card { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #27ae60; }
        .info-item { margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
        .info-item:last-child { margin-bottom: 0; border-bottom: none; }
        .info-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; margin-bottom: 0.25rem; }
        .info-value { color: #2c3e50; font-size: 1rem; }
        .masked-info { font-family: monospace; background: #e9ecef; padding: 0.25rem 0.5rem; border-radius: 4px; display: inline-block; }
        
        .security-note { background: #fdebd0; border: 1px solid #fad7a0; border-radius: 8px; padding: 1rem; margin-top: 1rem; }
        .security-note i { color: #f39c12; margin-right: 0.5rem; }
        
        .no-children { text-align: center; padding: 3rem; color: #6c757d; }
        .no-children i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        .children-count { background: #27ae60; color: white; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 600; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .profile-grid { grid-template-columns: 1fr; }
            .dashboard-cards { grid-template-columns: 1fr; }
            .children-grid { grid-template-columns: 1fr; }
            .child-details-grid { grid-template-columns: 1fr; }
            .section-header { flex-direction: column; align-items: flex-start; gap: 1rem; }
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
                <a href="dashboard.php" class="menu-item active">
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
                <a href="teachers.php" class="menu-item">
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
        <!-- Top Bar -->
        <div class="top-bar">
            <h1>Parent Dashboard</h1>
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

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card children">
                <div class="card-icon">
                    <i class="fas fa-child"></i>
                </div>
                <h3>My Children</h3>
                <div class="number"><?php echo count($children); ?></div>
                <small>Children enrolled in school</small>
            </div>
            
            <div class="card classes">
                <div class="card-icon">
                    <i class="fas fa-school"></i>
                </div>
                <h3>Total Classes</h3>
                <div class="number">
                    <?php
                    $total_classes = 0;
                    foreach ($children_details as $child_details) {
                        $total_classes += count($child_details['classes']);
                    }
                    echo $total_classes;
                    ?>
                </div>
                <small>Classes across all children</small>
            </div>
            
            <div class="card teachers">
                <div class="card-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <h3>Teachers</h3>
                <div class="number">
                    <?php
                    $unique_teachers = [];
                    foreach ($children_details as $child_details) {
                        foreach ($child_details['classes'] as $class) {
                            if ($class['teacher_firstname']) {
                                $teacher_key = $class['teacher_firstname'] . $class['teacher_lastname'];
                                $unique_teachers[$teacher_key] = true;
                            }
                        }
                    }
                    echo count($unique_teachers);
                    ?>
                </div>
                <small>Teachers assigned to children</small>
            </div>
            
            <div class="card profile">
                <div class="card-icon">
                    <i class="fas fa-user-circle"></i>
                </div>
                <h3>My Profile</h3>
                <div class="number">Active</div>
                <small>Account status</small>
            </div>
        </div>

        <!-- Children Section -->
        <div class="children-section">
            <div class="section-header">
                <h2><i class="fas fa-child"></i> My Children</h2>
                <div class="children-count">
                    <i class="fas fa-users"></i> <?php echo count($children); ?> Children
                </div>
            </div>
            
            <?php if (!empty($children)): ?>
                <div class="children-grid">
                    <?php foreach ($children_details as $child_id => $child_data): ?>
                        <?php $child = $child_data['info']; ?>
                        <div class="child-card">
                            <div class="child-header">
                                <div class="child-avatar">
                                    <?php echo strtoupper(substr($child['student_firstname'], 0, 1)); ?>
                                </div>
                                <div class="child-info">
                                    <div class="child-name">
                                        <?php echo htmlspecialchars($child['student_firstname'] . ' ' . $child['student_lastname']); ?>
                                    </div>
                                    <div class="child-details">
                                        <i class="fas fa-<?php echo strtolower($child['gender']); ?>"></i>
                                        <?php echo htmlspecialchars($child['gender']); ?> • 
                                        Age: <?php echo calculateAge($child['birthday']); ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="child-details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">Student ID</span>
                                    <span class="detail-value">#<?php echo $child['student_id']; ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Birthday</span>
                                    <span class="detail-value">
                                        <?php echo $child['birthday'] ? date('M j, Y', strtotime($child['birthday'])) : 'Not set'; ?>
                                    </span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Gender</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($child['gender']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Enrolled Since</span>
                                    <span class="detail-value">
                                        <?php echo date('M Y', strtotime($child['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <?php if ($child['address']): ?>
                                <div class="detail-item" style="margin-top: 1rem;">
                                    <span class="detail-label">Address</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($child['address']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Classes and Teachers Section -->
                            <?php if (!empty($child_data['classes'])): ?>
                                <div class="classes-section">
                                    <h4><i class="fas fa-school"></i> Classes & Teachers</h4>
                                    <div class="class-list">
                                        <?php foreach ($child_data['classes'] as $class): ?>
                                            <div class="class-item">
                                                <div class="class-name">
                                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                                    <small style="color: #6c757d;">(<?php echo htmlspecialchars($class['academic_year']); ?>)</small>
                                                </div>
                                                <div class="class-details">
                                                    <?php echo htmlspecialchars($class['class_description'] ?? 'No description'); ?>
                                                </div>
                                                
                                                <?php if ($class['teacher_firstname']): ?>
                                                    <div class="teacher-info">
                                                        <h5><i class="fas fa-chalkboard-teacher"></i> Assigned Teacher</h5>
                                                        <div class="teacher-details">
                                                            <strong><?php echo htmlspecialchars($class['teacher_firstname'] . ' ' . $class['teacher_lastname']); ?></strong><br>
                                                            <?php if ($class['teacher_email']): ?>
                                                                <i class="fas fa-envelope"></i> <?php echo maskEmail($class['teacher_email']); ?><br>
                                                            <?php endif; ?>
                                                            <?php if ($class['teacher_contact']): ?>
                                                                <i class="fas fa-phone"></i> <?php echo maskContact($class['teacher_contact']); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="teacher-info" style="background: #fadbd8;">
                                                        <h5><i class="fas fa-exclamation-triangle"></i> No Teacher Assigned</h5>
                                                        <div class="teacher-details">
                                                            This class currently has no assigned teacher.
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="classes-section">
                                    <div style="background: #fdebd0; padding: 1rem; border-radius: 6px; text-align: center;">
                                        <i class="fas fa-info-circle"></i>
                                        <span style="color: #7e5109;">No classes assigned to this child.</span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-children">
                    <i class="fas fa-child"></i>
                    <h3>No Children Registered</h3>
                    <p>You don't have any children registered in the school system yet.</p>
                    <p style="margin-top: 1rem;">Please contact the school administration to register your children.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Profile Section -->
        <div class="profile-section">
            <div class="section-header">
                <h2><i class="fas fa-user-circle"></i> My Profile</h2>
            </div>
            
            <div class="profile-grid">
                <!-- Personal Information -->
                <div class="profile-info-card">
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-info-circle"></i> Personal Information
                    </h3>
                    
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value">
                            <?php echo htmlspecialchars($parent['parent_firstname'] . ' ' . 
                                  ($parent['parent_middlename'] ? $parent['parent_middlename'] . ' ' : '') . 
                                  $parent['parent_lastname']); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskContact($parent['username']); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskEmail($parent['email']); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Contact Number</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskContact($parent['contact']); ?></span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Role</div>
                        <div class="info-value">Parent/Guardian</div>
                    </div>

                    <div class="security-note">
                        <i class="fas fa-shield-alt"></i>
                        <strong>Security Note:</strong> Sensitive information is masked for your protection.
                    </div>
                </div>
                
                <!-- Address Information -->
                <div class="profile-info-card">
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-home"></i> Address Information
                    </h3>
                    
                    <div class="info-item">
                        <div class="info-label">Registered Address</div>
                        <div class="info-value">
                            <?php echo $parent['address'] ? htmlspecialchars($parent['address']) : 
                                  '<span style="color: #6c757d; font-style: italic;">No address provided</span>'; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Account Created</div>
                        <div class="info-value">
                            <?php echo date('F j, Y', strtotime($parent['created_at'])); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Last Updated</div>
                        <div class="info-value">
                            <?php echo date('F j, Y', strtotime($parent['updated_at'])); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Children Count</div>
                        <div class="info-value">
                            <strong><?php echo count($children); ?> children</strong> registered under your account
                        </div>
                    </div>

                    <div style="background: #d4efdf; border: 1px solid #a3e4bf; border-radius: 8px; padding: 1rem; margin-top: 1rem;">
                        <i class="fas fa-info-circle" style="color: #186a3b;"></i>
                        <strong>Need to update your information?</strong>
                        <p style="margin-top: 0.5rem; margin-bottom: 0; color: #186a3b; font-size: 0.9rem;">
                            Please contact the school administration to update your personal information.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Add some interactive features
        document.addEventListener('DOMContentLoaded', function() {
            // Add click animation to child cards
            const childCards = document.querySelectorAll('.child-card');
            childCards.forEach(card => {
                card.addEventListener('click', function() {
                    this.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });
            
            // Auto-refresh page every 60 seconds to get updated information
            setTimeout(() => {
                window.location.reload();
            }, 60000);
        });
    </script>
</body>
</html>