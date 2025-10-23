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
    'name' => $_SESSION['name'],
    'role' => $_SESSION['role'],
    'username' => $_SESSION['username']
];

$class_id = $_GET['id'] ?? 0;

// Fetch class details
$class = $db->getSingle("
    SELECT c.*, t.teacher_firstname, t.teacher_lastname, t.email as teacher_email, t.contact as teacher_contact
    FROM class c 
    LEFT JOIN teacher t ON c.teacher_id = t.teacher_id 
    WHERE c.class_id = ?
", [$class_id]);

if (!$class) {
    header("Location: classes.php?error=class_not_found");
    exit;
}

// Fetch students in this class
$students = $db->getAll("
    SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname, s.gender, s.birthday,
           cs.enrollment_date, cs.status
    FROM class_student cs
    JOIN student s ON cs.student_id = s.student_id
    WHERE cs.class_id = ?
    ORDER BY s.student_lastname, s.student_firstname
", [$class_id]);

// Fetch class attendance summary
$attendance_summary = $db->getAll("
    SELECT 
        DATE(a.attendance_date) as date,
        COUNT(*) as total,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late
    FROM attendance a
    WHERE a.class_id = ? AND a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(a.attendance_date)
    ORDER BY date DESC
    LIMIT 10
", [$class_id]);

// Calculate statistics
$student_count = count($students);
$male_count = 0;
$female_count = 0;

foreach ($students as $student) {
    if ($student['gender'] === 'Male') $male_count++;
    if ($student['gender'] === 'Female') $female_count++;
}

// Get recent assignments (if any)
$assignments = $db->getAll("
    SELECT a.*, t.teacher_firstname, t.teacher_lastname
    FROM assignment a
    JOIN teacher t ON a.teacher_id = t.teacher_id
    WHERE a.class_id = ?
    ORDER BY a.due_date DESC
    LIMIT 5
", [$class_id]);

// Calculate average age of students
$total_age = 0;
foreach ($students as $student) {
    $birthday = new DateTime($student['birthday']);
    $today = new DateTime();
    $age = $today->diff($birthday)->y;
    $total_age += $age;
}
$average_age = $student_count > 0 ? round($total_age / $student_count, 1) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Details - School Management System</title>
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
        .data-table th, .data-table td { padding: 1rem; text-align: left; border-bottom: 1px solid #f8f9fa; }
        .data-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
        .data-table tr:hover { background: #f8f9fa; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; border-radius: 6px; }
        .btn-warning { background: #ffc107; color: #212529; }
        .btn-warning:hover { background: #e0a800; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-danger:hover { background: #c82333; }
        .action-btns { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; }
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .badge-light { background: #f8f9fa; color: #6c757d; }
        
        /* Class Details Specific Styles */
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .info-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border-left: 4px solid #28a745; }
        .info-card h3 { color: #2c3e50; margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: 2px solid #f8f9fa; display: flex; align-items: center; gap: 0.5rem; }
        .info-item { display: flex; justify-content: space-between; margin-bottom: 0.75rem; padding: 0.5rem 0; }
        .info-label { font-weight: 600; color: #2c3e50; min-width: 120px; }
        .info-value { color: #6c757d; flex: 1; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-number { font-size: 2rem; font-weight: bold; margin-bottom: 0.5rem; }
        .stat-label { color: #7f8c8d; font-size: 0.9rem; }
        
        .demographic-chart { display: flex; align-items: end; gap: 0.5rem; height: 100px; margin-top: 1rem; }
        .chart-bar { flex: 1; background: #28a745; border-radius: 4px 4px 0 0; position: relative; }
        .chart-bar.male { background: #20c997; }
        .chart-bar.female { background: #28a745; }
        .chart-label { position: absolute; bottom: -25px; left: 0; right: 0; text-align: center; font-size: 0.8rem; color: #6c757d; }
        
        .attendance-progress { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.5rem; }
        .progress { flex: 1; height: 8px; background: #e9ecef; border-radius: 4px; overflow: hidden; }
        .progress-bar { height: 100%; }
        .progress-present { background: #28a745; }
        .progress-absent { background: #dc3545; }
        .progress-late { background: #ffc107; }
        
        .empty-state { text-align: center; padding: 2rem; color: #6c757d; }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; display: block; color: #dee2e6; }
        
        .student-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; }
        .student-card { background: #f8f9fa; padding: 1rem; border-radius: 8px; border-left: 4px solid #28a745; transition: transform 0.2s ease; }
        .student-card:hover { transform: translateY(-2px); }
        .student-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.5rem; }
        .student-name a { color: #28a745; text-decoration: none; }
        .student-name a:hover { color: #218838; }
        .student-meta { display: flex; justify-content: space-between; font-size: 0.875rem; color: #6c757d; }
        
        /* Staff Permission Notice */
        .permission-notice {
            background: #e9ecef;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            border-left: 4px solid #28a745;
        }
        
        .permission-notice p {
            color: #6c757d;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; } 
            .action-btns { flex-direction: column; }
            .student-grid { grid-template-columns: 1fr; }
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
                <a href="enrollments.php" class="menu-item">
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
                <a href="classes.php" class="menu-item active">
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
            <h1>Class Details</h1>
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

        <!-- Staff Permission Notice -->
        <div class="permission-notice">
            <p>
                <i class="fas fa-info-circle"></i>
                <strong>Staff Permissions:</strong> You can view class details, manage attendance, and view student information. Class editing and student assignment require administrator access.
            </p>
        </div>

        <!-- Action Buttons -->
        <div class="action-btns">
            <a href="take_attendance.php?class_id=<?php echo $class_id; ?>" class="btn btn-primary">
                <i class="fas fa-clipboard-check"></i> Take Attendance
            </a>
            <a href="classes.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Classes
            </a>
            <a href="class_report.php?id=<?php echo $class_id; ?>" class="btn btn-success" target="_blank">
                <i class="fas fa-file-pdf"></i> Generate Report
            </a>
        </div>

        <!-- Class Statistics -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $student_count; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #20c997;">
                <div class="stat-number" style="color: #20c997;"><?php echo $male_count; ?></div>
                <div class="stat-label">Male Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $female_count; ?></div>
                <div class="stat-label">Female Students</div>
            </div>
            <div class="stat-card" style="border-left-color: #17a2b8;">
                <div class="stat-number" style="color: #17a2b8;"><?php echo $average_age; ?></div>
                <div class="stat-label">Average Age</div>
            </div>
        </div>

        <!-- Class Information Grid -->
        <div class="info-grid">
            <!-- Class Information -->
            <div class="info-card">
                <h3><i class="fas fa-school"></i> Class Information</h3>
                <div class="info-item">
                    <span class="info-label">Class ID:</span>
                    <span class="info-value">#<?php echo $class['class_id']; ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Class Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars($class['class_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Academic Year:</span>
                    <span class="info-value"><?php echo htmlspecialchars($class['academic_year']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Created Date:</span>
                    <span class="info-value"><?php echo date('F j, Y', strtotime($class['created_at'])); ?></span>
                </div>
            </div>

            <!-- Teacher Information -->
            <div class="info-card">
                <h3><i class="fas fa-chalkboard-teacher"></i> Teacher Information</h3>
                <?php if ($class['teacher_firstname']): ?>
                    <div class="info-item">
                        <span class="info-label">Teacher:</span>
                        <span class="info-value">
                            <?php echo htmlspecialchars($class['teacher_firstname'] . ' ' . $class['teacher_lastname']); ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email:</span>
                        <span class="info-value"><?php echo htmlspecialchars($class['teacher_email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Contact:</span>
                        <span class="info-value"><?php echo htmlspecialchars($class['teacher_contact']); ?></span>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-user-times"></i>
                        <p>No teacher assigned to this class</p>
                        <p style="font-size: 0.8rem; color: #6c757d; margin-top: 0.5rem;">
                            Contact administrator to assign a teacher
                        </p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Demographic Information -->
            <div class="info-card">
                <h3><i class="fas fa-chart-pie"></i> Demographics</h3>
                <div class="demographic-chart">
                    <?php if ($student_count > 0): ?>
                        <div class="chart-bar male" style="height: <?php echo ($male_count / $student_count) * 80; ?>%">
                            <div class="chart-label">Male (<?php echo $male_count; ?>)</div>
                        </div>
                        <div class="chart-bar female" style="height: <?php echo ($female_count / $student_count) * 80; ?>%">
                            <div class="chart-label">Female (<?php echo $female_count; ?>)</div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state" style="padding: 1rem;">
                            <i class="fas fa-chart-bar"></i>
                            <p>No students to display</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Students Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-users"></i> Students in Class</h2>
                <span class="badge badge-info"><?php echo $student_count; ?> students</span>
            </div>
            
            <?php if (count($students) > 0): ?>
                <div class="student-grid">
                    <?php foreach ($students as $student): ?>
                    <div class="student-card">
                        <div class="student-name">
                            <a href="student_details.php?id=<?php echo $student['student_id']; ?>" style="color: #28a745; text-decoration: none;">
                                <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                            </a>
                        </div>
                        <div class="student-meta">
                            <span><?php echo $student['gender']; ?></span>
                            <span>
                                <?php 
                                    $birthday = new DateTime($student['birthday']);
                                    $today = new DateTime();
                                    echo $today->diff($birthday)->y . ' years';
                                ?>
                            </span>
                        </div>
                        <div class="student-meta">
                            <span>Enrolled: <?php echo date('M j, Y', strtotime($student['enrollment_date'])); ?></span>
                            <span class="badge badge-success"><?php echo $student['status']; ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No students assigned to this class yet.</p>
                    <p style="font-size: 0.8rem; color: #6c757d; margin-top: 0.5rem;">
                        Contact administrator to assign students to this class
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Attendance Summary -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-clipboard-check"></i> Recent Attendance (Last 10 Days)</h2>
            </div>
            
            <?php if (count($attendance_summary) > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Total</th>
                                <th>Attendance Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendance_summary as $summary): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($summary['date'])); ?></td>
                                <td>
                                    <span class="badge badge-success"><?php echo $summary['present']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-danger"><?php echo $summary['absent']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-warning"><?php echo $summary['late']; ?></span>
                                </td>
                                <td><?php echo $summary['total']; ?></td>
                                <td>
                                    <?php 
                                        $attendance_rate = $summary['total'] > 0 ? round(($summary['present'] / $summary['total']) * 100, 1) : 0;
                                        $color = $attendance_rate >= 90 ? 'success' : ($attendance_rate >= 75 ? 'warning' : 'danger');
                                    ?>
                                    <span class="badge badge-<?php echo $color; ?>"><?php echo $attendance_rate; ?>%</span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-clipboard-list"></i>
                    <p>No attendance records found for this class in the last 30 days.</p>
                    <a href="take_attendance.php?class_id=<?php echo $class_id; ?>" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-clipboard-check"></i> Take Attendance Now
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <a href="take_attendance.php?class_id=<?php echo $class_id; ?>" class="btn btn-primary" style="text-align: center;">
                    <i class="fas fa-clipboard-check"></i> Take Attendance
                </a>
                <a href="class_attendance.php?class_id=<?php echo $class_id; ?>" class="btn btn-info" style="text-align: center;">
                    <i class="fas fa-chart-bar"></i> View Full Report
                </a>
                <a href="classes.php" class="btn btn-secondary" style="text-align: center;">
                    <i class="fas fa-school"></i> Back to Classes
                </a>
            </div>
        </div>
    </div>

    <script>
        function confirmAction(action, name) {
            return confirm(`Are you sure you want to ${action} ${name}?`);
        }
    </script>
</body>
</html>