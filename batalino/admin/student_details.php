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

$student_id = $_GET['id'] ?? 0;

// Fetch student details
$student = $db->getSingle("
    SELECT s.*, p.parent_firstname, p.parent_lastname, p.email as parent_email, p.contact as parent_contact,
           c.class_name, t.teacher_firstname, t.teacher_lastname
    FROM Student s 
    LEFT JOIN Parent p ON s.parent_id = p.parent_id 
    LEFT JOIN Class_Student cs ON s.student_id = cs.student_id 
    LEFT JOIN Class c ON cs.class_id = c.class_id 
    LEFT JOIN Teacher t ON c.teacher_id = t.teacher_id 
    WHERE s.student_id = ?
", [$student_id]);

if (!$student) {
    header("Location: students.php?error=student_not_found");
    exit;
}

// Fetch attendance records
$attendance = $db->getAll("
    SELECT a.*, c.class_name, t.teacher_firstname, t.teacher_lastname
    FROM Attendance a 
    JOIN Class c ON a.class_id = c.class_id 
    JOIN Teacher t ON a.teacher_id = t.teacher_id 
    WHERE a.student_id = ? 
    ORDER BY a.attendance_date DESC 
    LIMIT 10
", [$student_id]);

// Calculate age
$birthday = new DateTime($student['birthday']);
$today = new DateTime();
$age = $today->diff($birthday)->y;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Details - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Include all CSS styles from previous files */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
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
        .main-content { flex: 1; margin-left: 260px; padding: 2rem; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
        .user-profile { display: flex; align-items: center; gap: 1rem; }
        .profile-avatar { width: 45px; height: 45px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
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
        .btn-primary { background: #27ae60; color: white; }
        .btn-primary:hover { background: #219653; transform: translateY(-2px); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; border-radius: 6px; }
        .btn-warning { background: #f39c12; color: #212529; }
        .btn-warning:hover { background: #e67e22; }
        .btn-secondary { background: #7f8c8d; color: white; }
        .btn-secondary:hover { background: #6c757d; }
        .btn-info { background: #3498db; color: white; }
        .btn-info:hover { background: #2980b9; }
        .action-btns { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; }
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4efdf; color: #186a3b; }
        .badge-danger { background: #fadbd8; color: #78281f; }
        .badge-warning { background: #fdebd0; color: #7e5109; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .badge-light { background: #f8f9fa; color: #6c757d; }
        
        /* Student Details Specific Styles */
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .info-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .info-card h3 { color: #2c3e50; margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: 2px solid #f8f9fa; display: flex; align-items: center; gap: 0.5rem; }
        .info-item { display: flex; justify-content: between; margin-bottom: 0.75rem; padding: 0.5rem 0; }
        .info-label { font-weight: 600; color: #2c3e50; min-width: 120px; }
        .info-value { color: #6c757d; flex: 1; }
        
        .relationship-section { display: grid; gap: 1rem; }
        .relationship-card { display: flex; justify-content: between; align-items: center; padding: 1rem; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #27ae60; }
        .relationship-info { flex: 1; }
        .relationship-info strong { display: block; margin-bottom: 0.5rem; color: #2c3e50; }
        .relationship-meta { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .relationship-actions { display: flex; gap: 0.5rem; }
        
        .empty-state { text-align: center; padding: 2rem; color: #6c757d; }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; display: block; color: #dee2e6; }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; } 
            .action-btns { flex-direction: column; }
            .relationship-card { flex-direction: column; align-items: start; gap: 1rem; }
            .relationship-actions { width: 100%; justify-content: flex-end; }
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
            <h1>Student Details</h1>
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

        <!-- Action Buttons -->
        <div class="action-btns">
            <a href="edit_student.php?id=<?php echo $student_id; ?>" class="btn btn-warning">
                <i class="fas fa-edit"></i> Edit Student
            </a>
            <a href="students.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Students
            </a>
            <a href="dashboard.php" class="btn btn-primary">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
        </div>

        <!-- Student Information Grid -->
        <div class="info-grid">
            <!-- Personal Information -->
            <div class="info-card">
                <h3><i class="fas fa-user-graduate"></i> Student Information</h3>
                <div class="info-item">
                    <span class="info-label">Student ID:</span>
                    <span class="info-value">#<?php echo $student['student_id']; ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Full Name:</span>
                    <span class="info-value">
                        <?php echo htmlspecialchars($student['student_firstname'] . ' ' . ($student['student_middlename'] ? $student['student_middlename'] . ' ' : '') . $student['student_lastname']); ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Birthday:</span>
                    <span class="info-value"><?php echo date('F j, Y', strtotime($student['birthday'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Gender:</span>
                    <span class="info-value"><?php echo htmlspecialchars($student['gender']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Age:</span>
                    <span class="info-value"><?php echo $age; ?> years old</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Status:</span>
                    <span class="info-value">
                        <span class="badge badge-success">Active</span>
                    </span>
                </div>
            </div>

            <!-- Class Information -->
            <div class="info-card">
                <h3><i class="fas fa-school"></i> Class Information</h3>
                <div class="info-item">
                    <span class="info-label">Class:</span>
                    <span class="info-value">
                        <?php if ($student['class_name']): ?>
                            <?php echo htmlspecialchars($student['class_name']); ?>
                        <?php else: ?>
                            <span class="badge badge-light">Not assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Homeroom Teacher:</span>
                    <span class="info-value">
                        <?php if ($student['teacher_firstname']): ?>
                            <?php echo htmlspecialchars($student['teacher_firstname'] . ' ' . $student['teacher_lastname']); ?>
                        <?php else: ?>
                            <span class="badge badge-light">Not assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Academic Year:</span>
                    <span class="info-value"><?php echo date('Y'); ?>-<?php echo date('Y') + 1; ?></span>
                </div>
            </div>

            <!-- Parent Information -->
            <div class="info-card">
                <h3><i class="fas fa-user-friends"></i> Parent Information</h3>
                <?php if ($student['parent_firstname']): ?>
                    <div class="info-item">
                        <span class="info-label">Parent Name:</span>
                        <span class="info-value">
                            <?php echo htmlspecialchars($student['parent_firstname'] . ' ' . $student['parent_lastname']); ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email:</span>
                        <span class="info-value"><?php echo htmlspecialchars($student['parent_email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Contact:</span>
                        <span class="info-value"><?php echo htmlspecialchars($student['parent_contact']); ?></span>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-user-friends"></i>
                        <p>No parent information available</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Attendance -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-clipboard-check"></i> Recent Attendance</h2>
                <span class="badge badge-info">Last 10 records</span>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Class</th>
                            <th>Teacher</th>
                            <th>Time In</th>
                            <th>Time Out</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($attendance) > 0): ?>
                            <?php foreach ($attendance as $record): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                <td><?php echo htmlspecialchars($record['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($record['teacher_firstname'] . ' ' . $record['teacher_lastname']); ?></td>
                                <td><?php echo $record['time_in'] ?: '--:--'; ?></td>
                                <td><?php echo $record['time_out'] ?: '--:--'; ?></td>
                                <td>
                                    <span class="badge <?php echo $record['status'] === 'Present' ? 'badge-success' : ($record['status'] === 'Absent' ? 'badge-danger' : 'badge-warning'); ?>">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['remarks'] ?: 'No remarks'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                                    No attendance records found for this student.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if (count($attendance) > 0): ?>
            <div style="margin-top: 1.5rem; text-align: center;">
                <a href="attendance.php?student_id=<?php echo $student_id; ?>" class="btn btn-info">
                    <i class="fas fa-list"></i> View All Attendance Records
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
                <a href="edit_student.php?id=<?php echo $student_id; ?>" class="btn btn-warning" style="text-align: center;">
                    <i class="fas fa-edit"></i> Edit Student
                </a>
                <a href="assign_class.php?student_id=<?php echo $student_id; ?>" class="btn btn-primary" style="text-align: center;">
                    <i class="fas fa-link"></i> Assign to Class
                </a>
                <a href="student_report.php?id=<?php echo $student_id; ?>" class="btn btn-info" style="text-align: center;">
                    <i class="fas fa-file-pdf"></i> Generate Report
                </a>
                <a href="students.php" class="btn btn-secondary" style="text-align: center;">
                    <i class="fas fa-users"></i> Back to Students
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