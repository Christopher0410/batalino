<?php
// teacher/view_attendance.php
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
    SELECT class_id, class_name 
    FROM class 
    WHERE teacher_id = ?
    ORDER BY class_name
", [$current_user['id']]);

$selected_class_id = $_GET['class_id'] ?? ($classes[0]['class_id'] ?? 0);
$selected_month = $_GET['month'] ?? date('Y-m');
$selected_student_id = $_GET['student_id'] ?? 0;

// Get students for selected class
$students = [];
if ($selected_class_id) {
    $students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_lastname
        FROM student s
        INNER JOIN class_student cs ON s.student_id = cs.student_id
        WHERE cs.class_id = ? AND cs.status = 'Active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$selected_class_id]);
}

// Get attendance data
$attendance_data = [];
$monthly_stats = [];

if ($selected_class_id) {
    $start_date = date('Y-m-01', strtotime($selected_month));
    $end_date = date('Y-m-t', strtotime($selected_month));
    
    // Get all attendance records for the selected period
    $attendance_data = $db->getAll("
        SELECT a.attendance_date, a.student_id, a.status,
               s.student_firstname, s.student_lastname
        FROM attendance a
        INNER JOIN student s ON a.student_id = s.student_id
        INNER JOIN class_student cs ON s.student_id = cs.student_id
        WHERE a.class_id = ? 
        AND a.attendance_date BETWEEN ? AND ?
        ORDER BY a.attendance_date DESC, s.student_lastname, s.student_firstname
    ", [$selected_class_id, $start_date, $end_date]);
    
    // Get monthly statistics
    $monthly_stats = $db->getAll("
        SELECT 
            student_id,
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days,
            SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as excused_days
        FROM attendance 
        WHERE class_id = ? 
        AND attendance_date BETWEEN ? AND ?
        GROUP BY student_id
    ", [$selected_class_id, $start_date, $end_date]);
    
    // Convert to associative array for easy access
    $stats_by_student = [];
    foreach ($monthly_stats as $stat) {
        $stats_by_student[$stat['student_id']] = $stat;
    }
    $monthly_stats = $stats_by_student;
}

// Function to calculate attendance percentage
function calculateAttendancePercentage($stats) {
    if (!$stats || $stats['total_days'] == 0) return 0;
    $effective_days = $stats['present_days'] + $stats['late_days'] + $stats['excused_days'];
    return round(($effective_days / $stats['total_days']) * 100, 1);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Attendance - Teacher Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
     <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme */
        .sidebar { width: 260px; background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; }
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
        .profile-avatar { width: 45px; height: 45px; background: #28a745; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Filters */
        .filters-container { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .filters { display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 1rem; }
        .form-group { margin-bottom: 0; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control, .form-select { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #28a745; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem; transition: all 0.3s ease; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        
        /* Statistics Cards */
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-card.present { border-left-color: #28a745; }
        .stat-card.absent { border-left-color: #e74c3c; }
        .stat-card.late { border-left-color: #f39c12; }
        .stat-card.excused { border-left-color: #9b59b6; }
        .stat-number { font-size: 2rem; font-weight: 700; margin-bottom: 0.5rem; }
        .stat-card.present .stat-number { color: #28a745; }
        .stat-card.absent .stat-number { color: #e74c3c; }
        .stat-card.late .stat-number { color: #f39c12; }
        .stat-card.excused .stat-number { color: #9b59b6; }
        .stat-label { color: #6c757d; font-size: 0.9rem; }
        
        /* Attendance Table */
        .attendance-container { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .section-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; display: flex; align-items: center; gap: 0.75rem; }
        
        .attendance-table { width: 100%; border-collapse: collapse; }
        .attendance-table th, .attendance-table td { padding: 1rem; text-align: left; border-bottom: 1px solid #e9ecef; }
        .attendance-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
        .attendance-table tr:hover { background: #f8f9fa; }
        
        .status-badge { padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; }
        .status-present { background: rgba(40, 167, 69, 0.1); color: #155724; border-left: 3px solid #28a745; }
        .status-absent { background: rgba(231, 76, 60, 0.1); color: #721c24; border-left: 3px solid #e74c3c; }
        .status-late { background: rgba(243, 156, 18, 0.1); color: #856404; border-left: 3px solid #f39c12; }
        .status-excused { background: rgba(155, 89, 182, 0.1); color: #6f42c1; border-left: 3px solid #9b59b6; }
        
        .student-stats { background: #f8f9fa; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; border-left: 4px solid #28a745; }
        .student-stats h4 { margin-bottom: 0.5rem; color: #2c3e50; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; }
        .stat-item { display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #e9ecef; }
        .stat-item:last-child { border-bottom: none; }
        
        .no-data { text-align: center; padding: 3rem; color: #6c757d; }
        .no-data i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .filters { grid-template-columns: 1fr; }
            .stats-cards { grid-template-columns: 1fr 1fr; }
            .attendance-table { font-size: 0.9rem; }
            .attendance-table th, .attendance-table td { padding: 0.5rem; }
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
                <a href="my_students.php" class="menu-item">
                    <i class="fas fa-users"></i>
                    <span>My Students</span>
                </a>
                <a href="attendance.php" class="menu-item">
                    <i class="fas fa-clipboard-check"></i>
                    <span>Take Attendance</span>
                </a>
                <a href="view_attendance.php" class="menu-item active">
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
        <div class="top-bar">
            <h1>View Attendance</h1>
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

        <!-- Filters -->
        <div class="filters-container">
            <form method="GET">
                <div class="filters">
                    <div class="form-group">
                        <label class="form-label">Select Class</label>
                        <select name="class_id" class="form-select" onchange="this.form.submit()">
                            <option value="">Select a class</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['class_id']; ?>" 
                                    <?php echo $selected_class_id == $class['class_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Select Month</label>
                        <input type="month" name="month" class="form-control" 
                               value="<?php echo htmlspecialchars($selected_month); ?>"
                               onchange="this.form.submit()">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Select Student</label>
                        <select name="student_id" class="form-select" onchange="this.form.submit()">
                            <option value="0">All Students</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?php echo $student['student_id']; ?>" 
                                    <?php echo $selected_student_id == $student['student_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group" style="align-self: end;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($selected_class_id && !empty($students)): ?>
            <!-- Statistics Cards -->
            <?php 
            $total_present = 0;
            $total_absent = 0;
            $total_late = 0;
            $total_excused = 0;
            $total_records = 0;
            
            foreach ($monthly_stats as $stat) {
                $total_present += $stat['present_days'];
                $total_absent += $stat['absent_days'];
                $total_late += $stat['late_days'];
                $total_excused += $stat['excused_days'];
                $total_records += $stat['total_days'];
            }
            ?>
            
            <div class="stats-cards">
                <div class="stat-card present">
                    <div class="stat-number"><?php echo $total_present; ?></div>
                    <div class="stat-label">Present Days</div>
                </div>
                <div class="stat-card absent">
                    <div class="stat-number"><?php echo $total_absent; ?></div>
                    <div class="stat-label">Absent Days</div>
                </div>
                <div class="stat-card late">
                    <div class="stat-number"><?php echo $total_late; ?></div>
                    <div class="stat-label">Late Days</div>
                </div>
                <div class="stat-card excused">
                    <div class="stat-number"><?php echo $total_excused; ?></div>
                    <div class="stat-label">Excused Days</div>
                </div>
            </div>

            <!-- Attendance Records -->
            <div class="attendance-container">
                <div class="section-header">
                    <h2><i class="fas fa-list-alt"></i> 
                        Attendance Records for <?php echo date('F Y', strtotime($selected_month)); ?>
                    </h2>
                </div>

                <?php if (!empty($attendance_data)): ?>
                    <!-- Student Statistics (if a specific student is selected) -->
                    <?php if ($selected_student_id): ?>
                        <?php 
                        $student_stats = $monthly_stats[$selected_student_id] ?? null;
                        if ($student_stats):
                            $student = array_filter($students, function($s) use ($selected_student_id) {
                                return $s['student_id'] == $selected_student_id;
                            });
                            $student = reset($student);
                        ?>
                            <div class="student-stats">
                                <h4><i class="fas fa-user-graduate"></i> 
                                    <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?> - Monthly Statistics
                                </h4>
                                <div class="stats-grid">
                                    <div class="stat-item">
                                        <span>Total Days:</span>
                                        <strong><?php echo $student_stats['total_days']; ?></strong>
                                    </div>
                                    <div class="stat-item">
                                        <span>Present:</span>
                                        <strong style="color: #28a745;"><?php echo $student_stats['present_days']; ?></strong>
                                    </div>
                                    <div class="stat-item">
                                        <span>Absent:</span>
                                        <strong style="color: #e74c3c;"><?php echo $student_stats['absent_days']; ?></strong>
                                    </div>
                                    <div class="stat-item">
                                        <span>Late:</span>
                                        <strong style="color: #f39c12;"><?php echo $student_stats['late_days']; ?></strong>
                                    </div>
                                    <div class="stat-item">
                                        <span>Excused:</span>
                                        <strong style="color: #9b59b6;"><?php echo $student_stats['excused_days']; ?></strong>
                                    </div>
                                    <div class="stat-item">
                                        <span>Attendance Rate:</span>
                                        <strong><?php echo calculateAttendancePercentage($student_stats); ?>%</strong>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="attendance-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Student Name</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_data as $record): ?>
                                    <?php if ($selected_student_id == 0 || $record['student_id'] == $selected_student_id): ?>
                                        <tr>
                                            <td><?php echo date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($record['student_firstname'] . ' ' . $record['student_lastname']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($record['status']); ?>">
                                                    <i class="fas fa-<?php 
                                                        echo $record['status'] == 'Present' ? 'check' : 
                                                             ($record['status'] == 'Absent' ? 'times' : 
                                                             ($record['status'] == 'Late' ? 'clock' : 'sticky-note')); 
                                                    ?>"></i>
                                                    <?php echo $record['status']; ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No Attendance Records</h3>
                        <p>No attendance records found for the selected criteria.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="no-data">
                <i class="fas fa-school"></i>
                <h3>Select a Class</h3>
                <p>Please select a class to view attendance records.</p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>