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

// Handle attendance filtering
$filter_date = $_GET['date'] ?? date('Y-m-d');
$filter_class = $_GET['class_id'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Get attendance data
$attendance_query = "
    SELECT a.*, s.student_firstname, s.student_lastname, c.class_name, t.teacher_firstname, t.teacher_lastname 
    FROM Attendance a 
    JOIN Student s ON a.student_id = s.student_id 
    JOIN Class c ON a.class_id = c.class_id 
    JOIN Teacher t ON a.teacher_id = t.teacher_id 
    WHERE 1=1
";

$params = [];

if ($filter_date) {
    $attendance_query .= " AND DATE(a.attendance_date) = ?";
    $params[] = $filter_date;
}

if ($filter_class) {
    $attendance_query .= " AND a.class_id = ?";
    $params[] = $filter_class;
}

if ($filter_status) {
    $attendance_query .= " AND a.status = ?";
    $params[] = $filter_status;
}

$attendance_query .= " ORDER BY a.attendance_date DESC, c.class_name, s.student_lastname";

$attendance = $db->getAll($attendance_query, $params);

// Get classes for filter
$classes = $db->getAll("SELECT class_id, class_name FROM Class ORDER BY class_name");

// Get attendance stats
$total_records = count($attendance);
$present_count = $db->getSingle("SELECT COUNT(*) as count FROM Attendance WHERE status = 'Present' AND DATE(attendance_date) = ?", [$filter_date])['count'];
$absent_count = $db->getSingle("SELECT COUNT(*) as count FROM Attendance WHERE status = 'Absent' AND DATE(attendance_date) = ?", [$filter_date])['count'];
$late_count = $db->getSingle("SELECT COUNT(*) as count FROM Attendance WHERE status = 'Late' AND DATE(attendance_date) = ?", [$filter_date])['count'];

// Calculate attendance rate
$total_students = $db->getSingle("SELECT COUNT(*) as count FROM Student")['count'];
$attendance_rate = $total_students > 0 ? round(($present_count / $total_students) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Monitoring - School Management System</title>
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
        
        /* Section Styles */
        .section { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        /* Dashboard Cards */
        .dashboard-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border-left: 4px solid; }
        .card.present { border-left-color: #28a745; }
        .card.absent { border-left-color: #dc3545; }
        .card.late { border-left-color: #ffc107; }
        .card.rate { border-left-color: #17a2b8; }
        .card-icon { width: 60px; height: 60px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1rem; }
        .card.present .card-icon { background: #d4edda; color: #28a745; }
        .card.absent .card-icon { background: #f8d7da; color: #dc3545; }
        .card.late .card-icon { background: #fff3cd; color: #ffc107; }
        .card.rate .card-icon { background: #d1ecf1; color: #17a2b8; }
        .card h3 { font-size: 1.1rem; color: #6c757d; margin-bottom: 0.5rem; }
        .card .number { font-size: 2rem; font-weight: 700; color: #2c3e50; }
        
        /* Action Buttons */
        .action-btns { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; border-radius: 6px; }
        
        /* Filter Form */
        .filter-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .filter-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
        .form-group { margin-bottom: 1rem; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #28a745; }
        
        /* Table Styles */
        .table-responsive { overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 1rem; text-align: left; border-bottom: 1px solid #f8f9fa; }
        .data-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
        .data-table tr:hover { background: #f8f9fa; }
        
        /* Badge Styles */
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .filter-row { flex-direction: column; }
            .action-btns { flex-direction: column; }
            .dashboard-cards { grid-template-columns: 1fr; }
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
                <a href="classes.php" class="menu-item">
                    <i class="fas fa-school"></i>
                    <span>Classes</span>
                </a>
                <a href="attendance.php" class="menu-item active">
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
            <h1>Attendance Monitoring</h1>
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

        <!-- Quick Actions -->
        <div class="action-btns">
            <a href="take_attendance.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Take Attendance
            </a>
            <a href="attendance_report.php" class="btn btn-success">
                <i class="fas fa-chart-bar"></i> View Reports
            </a>
            <a href="students.php" class="btn btn-info">
                <i class="fas fa-users"></i> Manage Students
            </a>
        </div>

        <!-- Attendance Stats -->
        <div class="dashboard-cards">
            <div class="card present">
                <div class="card-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3>Present Today</h3>
                <div class="number"><?php echo $present_count; ?></div>
            </div>
            
            <div class="card absent">
                <div class="card-icon">
                    <i class="fas fa-times-circle"></i>
                </div>
                <h3>Absent Today</h3>
                <div class="number"><?php echo $absent_count; ?></div>
            </div>
            
            <div class="card late">
                <div class="card-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <h3>Late Today</h3>
                <div class="number"><?php echo $late_count; ?></div>
            </div>
            
            <div class="card rate">
                <div class="card-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <h3>Attendance Rate</h3>
                <div class="number"><?php echo $attendance_rate; ?>%</div>
            </div>
        </div>

        <!-- Attendance Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-clipboard-check"></i> Attendance Records</h2>
                <span class="badge badge-info"><?php echo $total_records; ?> records</span>
            </div>

            <!-- Filter Form -->
            <div class="filter-form">
                <h3 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-filter"></i> Filter Records
                </h3>
                <form method="GET" class="filter-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Date</label>
                        <input type="date" name="date" id="date" class="form-control" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Class</label>
                        <select name="class_id" id="class_id" class="form-control">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['class_id']; ?>" <?php echo $filter_class == $class['class_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="Present" <?php echo $filter_status == 'Present' ? 'selected' : ''; ?>>Present</option>
                            <option value="Absent" <?php echo $filter_status == 'Absent' ? 'selected' : ''; ?>>Absent</option>
                            <option value="Late" <?php echo $filter_status == 'Late' ? 'selected' : ''; ?>>Late</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="attendance.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </form>
            </div>

            <!-- Attendance List -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Student</th>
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
                                <td>
                                    <a href="student_details.php?id=<?php echo $record['student_id']; ?>" style="color: #28a745; text-decoration: none;">
                                        <?php echo htmlspecialchars($record['student_firstname'] . ' ' . $record['student_lastname']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($record['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($record['teacher_firstname'] . ' ' . $record['teacher_lastname']); ?></td>
                                <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '--:--'; ?></td>
                                <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '--:--'; ?></td>
                                <td>
                                    <span class="badge <?php 
                                        echo $record['status'] === 'Present' ? 'badge-success' : 
                                             ($record['status'] === 'Absent' ? 'badge-danger' : 
                                             ($record['status'] === 'Late' ? 'badge-warning' : 'badge-info')); 
                                    ?>">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['remarks'] ?: 'No remarks'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                                    No attendance records found for the selected filters.
                                    <br>
                                    <a href="take_attendance.php" class="btn btn-primary" style="margin-top: 1rem;">
                                        <i class="fas fa-plus"></i> Take Attendance Now
                                    </a>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (count($attendance) > 0): ?>
            <div style="margin-top: 1.5rem; text-align: center;">
                <a href="attendance_report.php?date=<?php echo urlencode($filter_date); ?>&class_id=<?php echo urlencode($filter_class); ?>" 
                   class="btn btn-primary" target="_blank">
                    <i class="fas fa-file-pdf"></i> Generate PDF Report
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Set today's date as default if no date is selected
        document.addEventListener('DOMContentLoaded', function() {
            const dateInput = document.getElementById('date');
            if (!dateInput.value) {
                const today = new Date().toISOString().split('T')[0];
                dateInput.value = today;
            }
        });

        // Auto-submit form when filters change
        document.getElementById('date').addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('class_id').addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('status').addEventListener('change', function() {
            this.form.submit();
        });
    </script>
</body>
</html>