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

// Get filter parameters
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$class_id = $_GET['class_id'] ?? '';
$report_type = $_GET['report_type'] ?? 'summary'; // summary, detailed, student

// Get classes for filter
$classes = $db->getAll("SELECT class_id, class_name FROM Class ORDER BY class_name");

// Get report data based on type
$report_data = [];
$summary_data = [];
$chart_data = [];

if ($class_id) {
    if ($report_type === 'summary') {
        // Summary report - daily attendance overview
        $report_data = $db->getAll("
            SELECT 
                DATE(a.attendance_date) as date,
                COUNT(*) as total_records,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late_count,
                ROUND((SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as attendance_rate
            FROM Attendance a
            WHERE a.class_id = ? 
                AND DATE(a.attendance_date) BETWEEN ? AND ?
            GROUP BY DATE(a.attendance_date)
            ORDER BY date DESC
        ", [$class_id, $start_date, $end_date]);

        // Overall summary
        $summary_data = $db->getSingle("
            SELECT 
                COUNT(DISTINCT DATE(a.attendance_date)) as total_days,
                COUNT(*) as total_records,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as total_present,
                SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as total_absent,
                SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as total_late,
                ROUND((SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as overall_rate
            FROM Attendance a
            WHERE a.class_id = ? 
                AND DATE(a.attendance_date) BETWEEN ? AND ?
        ", [$class_id, $start_date, $end_date]);

        // Chart data for attendance trends
        $chart_data = $db->getAll("
            SELECT 
                DATE(a.attendance_date) as date,
                ROUND((SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as rate
            FROM Attendance a
            WHERE a.class_id = ? 
                AND DATE(a.attendance_date) BETWEEN ? AND ?
            GROUP BY DATE(a.attendance_date)
            ORDER BY date ASC
        ", [$class_id, $start_date, $end_date]);

    } elseif ($report_type === 'detailed') {
        // Detailed report - individual student records
        $report_data = $db->getAll("
            SELECT 
                s.student_id,
                s.student_firstname,
                s.student_lastname,
                COUNT(*) as total_days,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_days,
                SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
                SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late_days,
                ROUND((SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as attendance_rate
            FROM Attendance a
            JOIN Student s ON a.student_id = s.student_id
            WHERE a.class_id = ? 
                AND DATE(a.attendance_date) BETWEEN ? AND ?
            GROUP BY s.student_id, s.student_firstname, s.student_lastname
            ORDER BY s.student_lastname, s.student_firstname
        ", [$class_id, $start_date, $end_date]);

    } elseif ($report_type === 'student') {
        // Individual student report
        $student_id = $_GET['student_id'] ?? '';
        if ($student_id) {
            $report_data = $db->getAll("
                SELECT 
                    a.attendance_date,
                    a.status,
                    a.time_in,
                    a.time_out,
                    a.remarks,
                    c.class_name,
                    t.teacher_firstname,
                    t.teacher_lastname
                FROM Attendance a
                JOIN Class c ON a.class_id = c.class_id
                JOIN Teacher t ON a.teacher_id = t.teacher_id
                WHERE a.student_id = ? 
                    AND DATE(a.attendance_date) BETWEEN ? AND ?
                ORDER BY a.attendance_date DESC
            ", [$student_id, $start_date, $end_date]);

            $student_info = $db->getSingle("
                SELECT student_firstname, student_lastname 
                FROM Student 
                WHERE student_id = ?
            ", [$student_id]);
        }
    }
}

// Get students for student report
$students = $class_id ? $db->getAll("
    SELECT s.student_id, s.student_firstname, s.student_lastname
    FROM Class_Student cs
    JOIN Student s ON cs.student_id = s.student_id
    WHERE cs.class_id = ? AND cs.status = 'Active'
    ORDER BY s.student_lastname, s.student_firstname
", [$class_id]) : [];

// Get class info for header
$class_info = $class_id ? $db->getSingle("
    SELECT class_name, academic_year 
    FROM Class 
    WHERE class_id = ?
", [$class_id]) : null;

// Check if PDF export is requested
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    generatePDFReport();
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Reports - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Include all CSS styles from previous files */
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
        .form-group { margin-bottom: 1rem; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #28a745; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; border-radius: 6px; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-danger:hover { background: #c82333; }
        .action-btns { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; }
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        /* Report Specific Styles */
        .filter-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid #28a745; }
        .filter-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
        .report-type-tabs { display: flex; gap: 0; margin-bottom: 1.5rem; border-bottom: 2px solid #e9ecef; }
        .report-tab { padding: 1rem 2rem; background: #f8f9fa; border: none; cursor: pointer; transition: all 0.3s ease; border-bottom: 3px solid transparent; }
        .report-tab.active { background: white; border-bottom-color: #28a745; color: #28a745; font-weight: 600; }
        .report-tab:hover { background: #e9ecef; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-number { font-size: 2rem; font-weight: bold; margin-bottom: 0.5rem; }
        .stat-label { color: #7f8c8d; font-size: 0.9rem; }
        
        .chart-container { height: 300px; margin: 2rem 0; }
        .progress { height: 8px; background: #e9ecef; border-radius: 4px; overflow: hidden; margin-top: 0.5rem; }
        .progress-bar { height: 100%; }
        
        .export-options { display: flex; gap: 1rem; justify-content: flex-end; margin-bottom: 1.5rem; }
        
        .empty-state { text-align: center; padding: 3rem; color: #6c757d; }
        .empty-state i { font-size: 4rem; margin-bottom: 1rem; display: block; color: #dee2e6; }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; } 
            .action-btns { flex-direction: column; }
            .filter-row { flex-direction: column; }
            .report-type-tabs { flex-direction: column; }
            .export-options { flex-direction: column; }
        }

        /* Print Styles */
        @media print {
            .sidebar, .top-bar, .action-btns, .filter-form, .export-options { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; }
            .section { box-shadow: none !important; border: 1px solid #ddd !important; }
            body { background: white !important; }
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
            <h1>Attendance Reports</h1>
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
            <a href="attendance.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Attendance
            </a>
            <a href="take_attendance.php" class="btn btn-primary">
                <i class="fas fa-clipboard-check"></i> Take Attendance
            </a>
        </div>

        <!-- Report Type Tabs -->
        <div class="report-type-tabs">
            <button type="button" class="report-tab <?php echo $report_type === 'summary' ? 'active' : ''; ?>" 
                    onclick="setReportType('summary')">
                <i class="fas fa-chart-bar"></i> Summary Report
            </button>
            <button type="button" class="report-tab <?php echo $report_type === 'detailed' ? 'active' : ''; ?>" 
                    onclick="setReportType('detailed')">
                <i class="fas fa-list"></i> Detailed Report
            </button>
            <button type="button" class="report-tab <?php echo $report_type === 'student' ? 'active' : ''; ?>" 
                    onclick="setReportType('student')">
                <i class="fas fa-user-graduate"></i> Student Report
            </button>
        </div>

        <!-- Filter Form -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-filter"></i> Report Filters</h2>
            </div>
            
            <form method="GET" class="filter-form">
                <input type="hidden" name="report_type" id="report_type" value="<?php echo $report_type; ?>">
                
                <div class="filter-row">
                    <div class="form-group" style="flex: 1;">
                        <label for="class_id">Class</label>
                        <select name="class_id" id="class_id" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['class_id']; ?>" <?php echo $class_id == $class['class_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" name="start_date" id="start_date" class="form-control" 
                               value="<?php echo htmlspecialchars($start_date); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input type="date" name="end_date" id="end_date" class="form-control" 
                               value="<?php echo htmlspecialchars($end_date); ?>" required>
                    </div>
                    
                    <?php if ($report_type === 'student'): ?>
                    <div class="form-group" style="flex: 1;">
                        <label for="student_id">Student</label>
                        <select name="student_id" id="student_id" class="form-control" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students as $student): ?>
                            <option value="<?php echo $student['student_id']; ?>" <?php echo ($_GET['student_id'] ?? '') == $student['student_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Generate Report
                        </button>
                        <a href="attendance_report.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($class_id && $class_info): ?>
        <!-- Export Options -->
        <div class="export-options">
            <button type="button" class="btn btn-success" onclick="printReport()">
                <i class="fas fa-print"></i> Print Report
            </button>
            <a href="attendance_report.php?<?php echo http_build_query($_GET + ['export' => 'pdf']); ?>" 
               class="btn btn-danger" target="_blank">
                <i class="fas fa-file-pdf"></i> Export PDF
            </a>
            <a href="export_attendance_report.php?<?php echo http_build_query($_GET); ?>" 
               class="btn btn-info">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
        </div>

        <!-- Report Header -->
        <div class="section">
            <div style="text-align: center; margin-bottom: 2rem;">
                <h2 style="color: #2c3e50; margin-bottom: 0.5rem;">
                    <?php echo htmlspecialchars($class_info['class_name']); ?> - Attendance Report
                </h2>
                <p style="color: #6c757d;">
                    Period: <?php echo date('F j, Y', strtotime($start_date)); ?> to <?php echo date('F j, Y', strtotime($end_date)); ?>
                    <?php if ($report_type === 'student' && isset($student_info)): ?>
                        | Student: <?php echo htmlspecialchars($student_info['student_firstname'] . ' ' . $student_info['student_lastname']); ?>
                    <?php endif; ?>
                </p>
                <p style="color: #6c757d; font-size: 0.9rem;">
                    Generated on: <?php echo date('F j, Y \a\t g:i A'); ?>
                </p>
            </div>

            <?php if ($report_type === 'summary'): ?>
            <!-- Summary Report -->
            <?php if ($summary_data && $summary_data['total_days'] > 0): ?>
                <!-- Overall Statistics -->
                <div class="stats-grid">
                    <div class="stat-card" style="border-left-color: #28a745;">
                        <div class="stat-number" style="color: #28a745;"><?php echo $summary_data['total_days']; ?></div>
                        <div class="stat-label">School Days</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #28a745;">
                        <div class="stat-number" style="color: #28a745;"><?php echo $summary_data['total_present']; ?></div>
                        <div class="stat-label">Present Records</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #dc3545;">
                        <div class="stat-number" style="color: #dc3545;"><?php echo $summary_data['total_absent']; ?></div>
                        <div class="stat-label">Absent Records</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #ffc107;">
                        <div class="stat-number" style="color: #ffc107;"><?php echo $summary_data['total_late']; ?></div>
                        <div class="stat-label">Late Records</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #17a2b8;">
                        <div class="stat-number" style="color: #17a2b8;"><?php echo $summary_data['overall_rate']; ?>%</div>
                        <div class="stat-label">Overall Rate</div>
                    </div>
                </div>

                <!-- Attendance Trend Chart -->
                <?php if (count($chart_data) > 1): ?>
                <div class="chart-container">
                    <canvas id="attendanceChart"></canvas>
                </div>
                <?php endif; ?>

                <!-- Daily Breakdown -->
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
                            <?php foreach ($report_data as $day): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($day['date'])); ?></td>
                                <td>
                                    <span class="badge badge-success"><?php echo $day['present_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-danger"><?php echo $day['absent_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-warning"><?php echo $day['late_count']; ?></span>
                                </td>
                                <td><?php echo $day['total_records']; ?></td>
                                <td>
                                    <?php 
                                        $color = $day['attendance_rate'] >= 90 ? 'success' : 
                                                ($day['attendance_rate'] >= 75 ? 'warning' : 'danger');
                                    ?>
                                    <span class="badge badge-<?php echo $color; ?>">
                                        <?php echo $day['attendance_rate']; ?>%
                                    </span>
                                    <div class="progress">
                                        <div class="progress-bar" style="width: <?php echo $day['attendance_rate']; ?>%; 
                                            background: <?php echo $day['attendance_rate'] >= 90 ? '#28a745' : 
                                                               ($day['attendance_rate'] >= 75 ? '#ffc107' : '#dc3545'); ?>">
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-chart-bar"></i>
                    <h3>No Data Available</h3>
                    <p>No attendance records found for the selected period.</p>
                </div>
            <?php endif; ?>

            <?php elseif ($report_type === 'detailed'): ?>
            <!-- Detailed Report -->
            <?php if (count($report_data) > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Student Name</th>
                                <th>Total Days</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Attendance Rate</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data as $student): ?>
                            <tr>
                                <td>
                                    <a href="attendance_report.php?<?php echo http_build_query([
                                        'report_type' => 'student',
                                        'class_id' => $class_id,
                                        'student_id' => $student['student_id'],
                                        'start_date' => $start_date,
                                        'end_date' => $end_date
                                    ]); ?>" style="color: #28a745; text-decoration: none;">
                                        <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                    </a>
                                </td>
                                <td><?php echo $student['total_days']; ?></td>
                                <td>
                                    <span class="badge badge-success"><?php echo $student['present_days']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-danger"><?php echo $student['absent_days']; ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-warning"><?php echo $student['late_days']; ?></span>
                                </td>
                                <td>
                                    <?php 
                                        $color = $student['attendance_rate'] >= 90 ? 'success' : 
                                                ($student['attendance_rate'] >= 75 ? 'warning' : 'danger');
                                    ?>
                                    <span class="badge badge-<?php echo $color; ?>">
                                        <?php echo $student['attendance_rate']; ?>%
                                    </span>
                                </td>
                                <td>
                                    <?php if ($student['attendance_rate'] >= 90): ?>
                                        <span class="badge badge-success">Excellent</span>
                                    <?php elseif ($student['attendance_rate'] >= 75): ?>
                                        <span class="badge badge-warning">Good</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Needs Improvement</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-list"></i>
                    <h3>No Data Available</h3>
                    <p>No attendance records found for the selected period.</p>
                </div>
            <?php endif; ?>

            <?php elseif ($report_type === 'student'): ?>
            <!-- Student Report -->
            <?php if (isset($student_info) && count($report_data) > 0): ?>
                <!-- Student Summary -->
                <div class="stats-grid">
                    <?php
                    $total_days = count($report_data);
                    $present_days = array_filter($report_data, fn($record) => $record['status'] === 'Present');
                    $absent_days = array_filter($report_data, fn($record) => $record['status'] === 'Absent');
                    $late_days = array_filter($report_data, fn($record) => $record['status'] === 'Late');
                    $attendance_rate = $total_days > 0 ? round((count($present_days) / $total_days) * 100, 1) : 0;
                    ?>
                    <div class="stat-card" style="border-left-color: #28a745;">
                        <div class="stat-number" style="color: #28a745;"><?php echo $total_days; ?></div>
                        <div class="stat-label">Total Days</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #28a745;">
                        <div class="stat-number" style="color: #28a745;"><?php echo count($present_days); ?></div>
                        <div class="stat-label">Present Days</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #dc3545;">
                        <div class="stat-number" style="color: #dc3545;"><?php echo count($absent_days); ?></div>
                        <div class="stat-label">Absent Days</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #ffc107;">
                        <div class="stat-number" style="color: #ffc107;"><?php echo count($late_days); ?></div>
                        <div class="stat-label">Late Days</div>
                    </div>
                    <div class="stat-card" style="border-left-color: #17a2b8;">
                        <div class="stat-number" style="color: #17a2b8;"><?php echo $attendance_rate; ?>%</div>
                        <div class="stat-label">Attendance Rate</div>
                    </div>
                </div>

                <!-- Daily Records -->
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Class</th>
                                <th>Teacher</th>
                                <th>Status</th>
                                <th>Time In</th>
                                <th>Time Out</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data as $record): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                <td><?php echo htmlspecialchars($record['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($record['teacher_firstname'] . ' ' . $record['teacher_lastname']); ?></td>
                                <td>
                                    <span class="badge <?php echo $record['status'] === 'Present' ? 'badge-success' : 
                                                           ($record['status'] === 'Absent' ? 'badge-danger' : 'badge-warning'); ?>">
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '--:--'; ?></td>
                                <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '--:--'; ?></td>
                                <td><?php echo htmlspecialchars($record['remarks'] ?: 'No remarks'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-user-graduate"></i>
                    <h3>No Data Available</h3>
                    <p>No attendance records found for the selected student and period.</p>
                </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php elseif ($class_id): ?>
        <!-- No Data Message -->
        <div class="section">
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <h3>No Data Found</h3>
                <p>No attendance records found for the selected criteria.</p>
            </div>
        </div>
        <?php else: ?>
        <!-- No Class Selected -->
        <div class="section">
            <div class="empty-state">
                <i class="fas fa-school"></i>
                <h3>Select a Class</h3>
                <p>Please select a class and date range to generate attendance reports.</p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
        function setReportType(type) {
            document.getElementById('report_type').value = type;
            document.querySelectorAll('.report-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update student dropdown visibility
            const studentField = document.getElementById('student_id')?.closest('.form-group');
            if (studentField) {
                studentField.style.display = type === 'student' ? 'block' : 'none';
            }
            
            // Submit form to reload with new report type
            document.querySelector('form').submit();
        }

        function printReport() {
            window.print();
        }

        // Initialize chart for summary report
        <?php if ($report_type === 'summary' && count($chart_data) > 1): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('attendanceChart').getContext('2d');
            const chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [<?php echo implode(',', array_map(fn($d) => "'" . date('M j', strtotime($d['date'])) . "'", $chart_data)); ?>],
                    datasets: [{
                        label: 'Attendance Rate (%)',
                        data: [<?php echo implode(',', array_column($chart_data, 'rate')); ?>],
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            ticks: {
                                callback: function(value) {
                                    return value + '%';
                                }
                            }
                        }
                    },
                    plugins: {
                        title: {
                            display: true,
                            text: 'Attendance Trend'
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + '%';
                                }
                            }
                        }
                    }
                }
            });
        });
        <?php endif; ?>

        // Auto-submit when class changes for student report
        document.getElementById('class_id')?.addEventListener('change', function() {
            if (document.getElementById('report_type').value === 'student') {
                this.form.submit();
            }
        });
    </script>
</body>
</html>

<?php
function generatePDFReport() {
    // This would typically use a PDF library like TCPDF or Dompdf
    // For now, we'll just show a message
    echo "<script>alert('PDF export functionality would be implemented here with a PDF library');</script>";
}
?>