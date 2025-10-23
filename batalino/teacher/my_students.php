<?php
// teacher/my_students.php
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

// Get classes taught by this teacher
$classes = $db->getAll("
    SELECT class_id, class_name, class_description, academic_year 
    FROM class 
    WHERE teacher_id = ?
    ORDER BY class_name
", [$current_user['id']]);

// Get students for selected class or all classes
$selected_class_id = $_GET['class_id'] ?? ($classes[0]['class_id'] ?? 0);
$students = [];

if ($selected_class_id) {
    $students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname, 
               s.birthday, s.gender, s.address, p.parent_firstname, p.parent_lastname, 
               p.email as parent_email, p.contact as parent_contact
        FROM student s
        INNER JOIN class_student cs ON s.student_id = cs.student_id
        INNER JOIN parent p ON s.parent_id = p.parent_id
        WHERE cs.class_id = ? AND cs.status = 'Active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$selected_class_id]);
}

// Get attendance statistics for students
$attendance_stats = [];
if ($students) {
    $student_ids = array_column($students, 'student_id');
    $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
    
    $attendance_data = $db->getAll("
        SELECT student_id, 
               COUNT(*) as total_days,
               SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
               SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
               SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days
        FROM attendance 
        WHERE student_id IN ($placeholders)
        GROUP BY student_id
    ", $student_ids);
    
    foreach ($attendance_data as $stat) {
        $attendance_stats[$stat['student_id']] = $stat;
    }
}

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}

// Function to calculate attendance percentage
function calculateAttendancePercentage($stats) {
    if (!$stats || $stats['total_days'] == 0) return 0;
    return round(($stats['present_days'] / $stats['total_days']) * 100, 1);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Students - Teacher Dashboard</title>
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
        
        /* Class Selector */
        .class-selector { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .class-selector h3 { color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .class-buttons { display: flex; gap: 1rem; flex-wrap: wrap; }
        .class-btn { padding: 0.75rem 1.5rem; border: 2px solid #e9ecef; border-radius: 8px; background: white; color: #6c757d; text-decoration: none; transition: all 0.3s ease; display: flex; align-items: center; gap: 0.5rem; }
        .class-btn:hover { border-color: #28a745; color: #28a745; transform: translateY(-2px); }
        .class-btn.active { background: #28a745; color: white; border-color: #28a745; }
        
        /* Students Grid */
        .students-section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .students-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 1.5rem; }
        .student-card { background: #f8f9fa; border-radius: 12px; padding: 1.5rem; border-left: 4px solid #28a745; transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .student-card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        
        .student-header { display: flex; justify-content: between; align-items: flex-start; margin-bottom: 1rem; }
        .student-avatar { width: 60px; height: 60px; background: #28a745; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.5rem; margin-right: 1rem; }
        .student-info { flex: 1; }
        .student-name { font-size: 1.2rem; font-weight: 600; color: #2c3e50; margin-bottom: 0.25rem; }
        .student-details { color: #6c757d; font-size: 0.9rem; margin-bottom: 0.5rem; }
        
        .attendance-badge { background: #e74c3c; color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; }
        .attendance-badge.good { background: #28a745; }
        .attendance-badge.average { background: #f39c12; }
        
        .student-details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1rem; }
        .detail-item { display: flex; flex-direction: column; }
        .detail-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; margin-bottom: 0.25rem; }
        .detail-value { color: #2c3e50; font-size: 0.9rem; }
        
        .parent-info { background: rgba(40, 167, 69, 0.1); padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 3px solid #28a745; }
        .parent-info h4 { color: #2c3e50; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem; }
        .parent-details { color: #6c757d; font-size: 0.85rem; }
        
        .attendance-stats { background: #fff3cd; padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 3px solid #f39c12; }
        .attendance-stats h4 { color: #2c3e50; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem; }
        .stats-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; }
        .stat-item { display: flex; justify-content: space-between; }
        .stat-label { color: #6c757d; font-size: 0.8rem; }
        .stat-value { color: #2c3e50; font-weight: 600; font-size: 0.8rem; }
        
        .no-students { text-align: center; padding: 3rem; color: #6c757d; }
        .no-students i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        .no-students h3 { margin-bottom: 0.5rem; }
        
        .student-count { background: #28a745; color: white; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 600; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .students-grid { grid-template-columns: 1fr; }
            .student-details-grid { grid-template-columns: 1fr; }
            .class-buttons { flex-direction: column; }
            .section-header { flex-direction: column; align-items: flex-start; gap: 1rem; }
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
                <a href="dashboard.php" class="menu-item">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </div>
            
            <div class="menu-section">
                <h3>Teaching</h3>
                <a href="my_students.php" class="menu-item active">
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
            <h1>My Students</h1>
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

        <!-- Class Selector -->
        <div class="class-selector">
            <h3><i class="fas fa-filter"></i> Select Class</h3>
            <div class="class-buttons">
                <?php if (!empty($classes)): ?>
                    <?php foreach ($classes as $class): ?>
                        <a href="?class_id=<?php echo $class['class_id']; ?>" 
                           class="class-btn <?php echo $selected_class_id == $class['class_id'] ? 'active' : ''; ?>">
                            <i class="fas fa-school"></i>
                            <?php echo htmlspecialchars($class['class_name']); ?>
                            <small>(<?php echo htmlspecialchars($class['academic_year']); ?>)</small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: #6c757d; font-style: italic;">No classes assigned to you.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Students Section -->
        <div class="students-section">
            <div class="section-header">
                <h2><i class="fas fa-user-graduate"></i> 
                    <?php 
                    if ($selected_class_id && !empty($classes)) {
                        $current_class = array_filter($classes, function($c) use ($selected_class_id) {
                            return $c['class_id'] == $selected_class_id;
                        });
                        $current_class = reset($current_class);
                        echo htmlspecialchars($current_class['class_name'] . ' Students');
                    } else {
                        echo 'Students';
                    }
                    ?>
                </h2>
                <div class="student-count">
                    <i class="fas fa-users"></i> <?php echo count($students); ?> Students
                </div>
            </div>
            
            <?php if (!empty($students)): ?>
                <div class="students-grid">
                    <?php foreach ($students as $student): ?>
                        <?php 
                        $stats = $attendance_stats[$student['student_id']] ?? null;
                        $attendance_percentage = calculateAttendancePercentage($stats);
                        
                        // Determine attendance badge color
                        $badge_class = '';
                        if ($stats) {
                            if ($attendance_percentage >= 90) $badge_class = 'good';
                            elseif ($attendance_percentage >= 75) $badge_class = 'average';
                        }
                        ?>
                        <div class="student-card">
                            <div class="student-header">
                                <div class="student-avatar">
                                    <?php echo strtoupper(substr($student['student_firstname'], 0, 1)); ?>
                                </div>
                                <div class="student-info">
                                    <div class="student-name">
                                        <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                    </div>
                                    <div class="student-details">
                                        <i class="fas fa-<?php echo strtolower($student['gender']); ?>"></i>
                                        <?php echo htmlspecialchars($student['gender']); ?> • 
                                        Age: <?php echo calculateAge($student['birthday']); ?>
                                    </div>
                                    <?php if ($stats): ?>
                                        <div class="attendance-badge <?php echo $badge_class; ?>">
                                            <i class="fas fa-chart-line"></i>
                                            <?php echo $attendance_percentage; ?>% Attendance
                                        </div>
                                    <?php else: ?>
                                        <div class="attendance-badge">
                                            <i class="fas fa-clock"></i>
                                            No Attendance Data
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="student-details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">Student ID</span>
                                    <span class="detail-value">#<?php echo $student['student_id']; ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Birthday</span>
                                    <span class="detail-value">
                                        <?php echo $student['birthday'] ? date('M j, Y', strtotime($student['birthday'])) : 'Not set'; ?>
                                    </span>
                                </div>
                            </div>
                            
                            <?php if ($student['address']): ?>
                                <div class="detail-item" style="margin-top: 1rem;">
                                    <span class="detail-label">Address</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($student['address']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Parent Information -->
                            <div class="parent-info">
                                <h4><i class="fas fa-user-friends"></i> Parent/Guardian</h4>
                                <div class="parent-details">
                                    <strong><?php echo htmlspecialchars($student['parent_firstname'] . ' ' . $student['parent_lastname']); ?></strong><br>
                                    <?php if ($student['parent_contact']): ?>
                                        <i class="fas fa-phone"></i> <?php echo htmlspecialchars($student['parent_contact']); ?><br>
                                    <?php endif; ?>
                                    <?php if ($student['parent_email']): ?>
                                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($student['parent_email']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Attendance Statistics -->
                            <?php if ($stats): ?>
                                <div class="attendance-stats">
                                    <h4><i class="fas fa-chart-bar"></i> Attendance Summary</h4>
                                    <div class="stats-grid">
                                        <div class="stat-item">
                                            <span class="stat-label">Total Days:</span>
                                            <span class="stat-value"><?php echo $stats['total_days']; ?></span>
                                        </div>
                                        <div class="stat-item">
                                            <span class="stat-label">Present:</span>
                                            <span class="stat-value" style="color: #28a745;"><?php echo $stats['present_days']; ?></span>
                                        </div>
                                        <div class="stat-item">
                                            <span class="stat-label">Absent:</span>
                                            <span class="stat-value" style="color: #e74c3c;"><?php echo $stats['absent_days']; ?></span>
                                        </div>
                                        <div class="stat-item">
                                            <span class="stat-label">Late:</span>
                                            <span class="stat-value" style="color: #f39c12;"><?php echo $stats['late_days']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-students">
                    <i class="fas fa-user-graduate"></i>
                    <h3>No Students Found</h3>
                    <p>
                        <?php if (empty($classes)): ?>
                            You are not assigned to any classes. Please contact administration.
                        <?php else: ?>
                            No students are enrolled in the selected class or the class has no active students.
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Add some interactive features
        document.addEventListener('DOMContentLoaded', function() {
            // Add click animation to student cards
            const studentCards = document.querySelectorAll('.student-card');
            studentCards.forEach(card => {
                card.addEventListener('click', function() {
                    this.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });
            
            // Auto-refresh page every 30 seconds to get updated attendance data
            setTimeout(() => {
                window.location.reload();
            }, 30000);
        });
    </script>
</body>
</html>