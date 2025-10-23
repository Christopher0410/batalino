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

// Handle attendance actions
$notification = null;
$notificationType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_attendance'])) {
        $attendance_id = $_POST['attendance_id'];
        $status = $_POST['status'];
        $time_in = $_POST['time_in'];
        $time_out = $_POST['time_out'];
        $remarks = trim($_POST['remarks']);
        
        try {
            // Validate time consistency
            if ($time_in && $time_out && $time_in > $time_out) {
                throw new Exception("Time out cannot be earlier than time in");
            }
            
            $result = $db->update(
                "UPDATE attendance SET status = ?, time_in = ?, time_out = ?, remarks = ?, updated_at = NOW() WHERE attendance_id = ?",
                [$status, $time_in, $time_out, $remarks, $attendance_id]
            );
            
            if ($result) {
                $notification = "Attendance updated successfully!";
                $notificationType = 'success';
            } else {
                $notification = "Failed to update attendance.";
                $notificationType = 'error';
            }
        } catch (Exception $e) {
            $notification = "Error updating attendance: " . $e->getMessage();
            $notificationType = 'error';
        }
    }
    
    if (isset($_POST['bulk_attendance'])) {
        $class_id = $_POST['class_id'];
        $attendance_date = $_POST['attendance_date'];
        $schedule_id = $_POST['schedule_id'] ?? null;
        $teacher_id = $_POST['teacher_id'] ?? null;
        $attendance_data = $_POST['attendance'];
        
        try {
            // Validate required fields
            if (!$class_id || !$attendance_date) {
                throw new Exception("Class and date are required");
            }
            
            // Get teacher_id if not provided
            if (!$teacher_id) {
                $class_info = $db->getSingle("SELECT teacher_id FROM class WHERE class_id = ?", [$class_id]);
                $teacher_id = $class_info ? $class_info['teacher_id'] : null;
            }
            
            $db->beginTransaction();
            $success_count = 0;
            $errors = [];
            
            foreach ($attendance_data as $student_id => $data) {
                try {
                    // Validate student exists and is active
                    $student = $db->getSingle(
                        "SELECT s.student_id FROM student s 
                         JOIN class_student cs ON s.student_id = cs.student_id 
                         WHERE s.student_id = ? AND cs.class_id = ? AND cs.status = 'Active' AND s.status = 'active'",
                        [$student_id, $class_id]
                    );
                    
                    if (!$student) {
                        $errors[] = "Student ID $student_id is not enrolled or inactive in this class";
                        continue;
                    }
                    
                    // Check if record exists
                    $existing = $db->getSingle(
                        "SELECT attendance_id FROM attendance 
                         WHERE student_id = ? AND class_id = ? AND DATE(attendance_date) = ?",
                        [$student_id, $class_id, $attendance_date]
                    );
                    
                    // Validate time consistency
                    if (!empty($data['time_in']) && !empty($data['time_out']) && $data['time_in'] > $data['time_out']) {
                        $errors[] = "Invalid time range for student ID $student_id";
                        continue;
                    }
                    
                    if ($existing) {
                        // Update existing record
                        $result = $db->update(
                            "UPDATE attendance SET status = ?, time_in = ?, time_out = ?, remarks = ?, 
                             schedule_id = ?, teacher_id = ?, updated_at = NOW() 
                             WHERE attendance_id = ?",
                            [
                                $data['status'], 
                                $data['time_in'] ?: null, 
                                $data['time_out'] ?: null, 
                                $data['remarks'] ?: null,
                                $schedule_id,
                                $teacher_id,
                                $existing['attendance_id']
                            ]
                        );
                    } else {
                        // Insert new record
                        $result = $db->insert(
                            "INSERT INTO attendance (
                                attendance_date, student_id, class_id, teacher_id, schedule_id,
                                status, time_in, time_out, remarks, created_at, updated_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                            [
                                $attendance_date, 
                                $student_id, 
                                $class_id, 
                                $teacher_id,
                                $schedule_id,
                                $data['status'], 
                                $data['time_in'] ?: null, 
                                $data['time_out'] ?: null, 
                                $data['remarks'] ?: null
                            ]
                        );
                    }
                    
                    if ($result) $success_count++;
                    
                } catch (Exception $e) {
                    $errors[] = "Error processing student ID $student_id: " . $e->getMessage();
                }
            }
            
            $db->commit();
            
            if (!empty($errors)) {
                $error_msg = "Bulk attendance completed with " . count($errors) . " errors. ";
                $error_msg .= "Successfully processed: $success_count records. Errors: " . implode(', ', array_slice($errors, 0, 3));
                if (count($errors) > 3) $error_msg .= "... and " . (count($errors) - 3) . " more";
                
                $notification = $error_msg;
                $notificationType = 'error';
            } else {
                $notification = "Bulk attendance recorded successfully! {$success_count} records updated.";
                $notificationType = 'success';
            }
            
        } catch (Exception $e) {
            $db->rollback();
            $notification = "Error recording bulk attendance: " . $e->getMessage();
            $notificationType = 'error';
        }
    }
}

// Handle attendance filtering
$filter_date = $_GET['date'] ?? date('Y-m-d');
$filter_class = $_GET['class_id'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_student = $_GET['student_id'] ?? '';

// Get attendance data with proper table joins and error handling
$attendance_query = "
    SELECT 
        a.*, 
        s.student_firstname, 
        s.student_middlename,
        s.student_lastname, 
        c.class_name, 
        t.teacher_firstname, 
        t.teacher_lastname,
        sch.schedule_time,
        sch.day_of_week
    FROM attendance a 
    JOIN student s ON a.student_id = s.student_id 
    JOIN class c ON a.class_id = c.class_id 
    LEFT JOIN teacher t ON a.teacher_id = t.teacher_id 
    LEFT JOIN schedule sch ON a.schedule_id = sch.schedule_id 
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

if ($filter_student) {
    $attendance_query .= " AND a.student_id = ?";
    $params[] = $filter_student;
}

$attendance_query .= " ORDER BY a.attendance_date DESC, c.class_name, s.student_lastname, s.student_firstname";

try {
    $attendance = $db->getAll($attendance_query, $params);
} catch (Exception $e) {
    $attendance = [];
    $notification = "Error loading attendance data: " . $e->getMessage();
    $notificationType = 'error';
}

// Get classes for filter and bulk attendance
$classes = $db->getAll("SELECT class_id, class_name FROM class ORDER BY class_name");

// Get schedules for bulk attendance
$schedules = $db->getAll("
    SELECT schedule_id, schedule_time, day_of_week, class_id 
    FROM schedule 
    ORDER BY day_of_week, schedule_time
");

// Get teachers for bulk attendance
$teachers = $db->getAll("SELECT teacher_id, teacher_firstname, teacher_lastname FROM teacher ORDER BY teacher_lastname");

// Get students for filters and bulk attendance
$students = [];
if ($filter_class) {
    $students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname 
        FROM student s 
        JOIN class_student cs ON s.student_id = cs.student_id 
        WHERE cs.class_id = ? AND cs.status = 'Active' AND s.status = 'active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$filter_class]);
}

// Get all active students for student filter
$all_students = $db->getAll("
    SELECT student_id, student_firstname, student_middlename, student_lastname 
    FROM student 
    WHERE status = 'active' 
    ORDER BY student_lastname, student_firstname
");

// Get attendance stats with proper filtering
try {
    $stats_params = [$filter_date];
    $stats_where = "WHERE DATE(attendance_date) = ?";

    if ($filter_class) {
        $stats_where .= " AND class_id = ?";
        $stats_params[] = $filter_class;
    }

    if ($filter_student) {
        $stats_where .= " AND student_id = ?";
        $stats_params[] = $filter_student;
    }

    $present_count = $db->getSingle("SELECT COUNT(*) as count FROM attendance {$stats_where} AND status = 'Present'", $stats_params)['count'] ?? 0;
    $absent_count = $db->getSingle("SELECT COUNT(*) as count FROM attendance {$stats_where} AND status = 'Absent'", $stats_params)['count'] ?? 0;
    $late_count = $db->getSingle("SELECT COUNT(*) as count FROM attendance {$stats_where} AND status = 'Late'", $stats_params)['count'] ?? 0;
    $excused_count = $db->getSingle("SELECT COUNT(*) as count FROM attendance {$stats_where} AND status = 'Excused'", $stats_params)['count'] ?? 0;

    // Calculate attendance rate
    $total_for_day = $present_count + $absent_count + $late_count + $excused_count;
    $attendance_rate = $total_for_day > 0 ? round(($present_count / $total_for_day) * 100, 1) : 0;
} catch (Exception $e) {
    $present_count = $absent_count = $late_count = $excused_count = 0;
    $attendance_rate = 0;
}

$total_records = count($attendance);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Monitoring - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Original CSS Design - Retained */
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
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; }
        .btn-warning:hover { background: #e0a800; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .filter-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid #28a745; }
        .filter-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; transition: transform 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-number { font-size: 2rem; font-weight: bold; margin-bottom: 0.5rem; }
        .stat-label { color: #7f8c8d; font-size: 0.9rem; }
        .action-btns { display: flex; gap: 1rem; margin-bottom: 1.5rem; flex-wrap: wrap; }
        
        /* Modal Styles */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); z-index: 1000; justify-content: center; align-items: center; backdrop-filter: blur(5px); }
        .modal-content { background: white; border-radius: 12px; padding: 0; max-width: 800px; width: 95%; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3); border: 2px solid #28a745; animation: modalSlideIn 0.3s ease-out; }
        @keyframes modalSlideIn { from { opacity: 0; transform: translateY(-50px) scale(0.9); } to { opacity: 1; transform: translateY(0) scale(1); } }
        .modal-header { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; padding: 1.5rem 2rem; border-radius: 10px 10px 0 0; display: flex; justify-content: space-between; align-items: center; }
        .modal-header h3 { margin: 0; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        .modal-header .close { background: none; border: none; color: white; font-size: 1.5rem; cursor: pointer; padding: 0; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; border-radius: 50%; transition: background 0.3s ease; }
        .modal-header .close:hover { background: rgba(255, 255, 255, 0.2); }
        .modal-body { padding: 2rem; max-height: calc(90vh - 140px); overflow-y: auto; }
        .modal-footer { padding: 1.5rem 2rem; display: flex; justify-content: flex-end; gap: 1rem; border-top: 1px solid #e9ecef; }
        
        /* Notification Styles */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            z-index: 1100;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transform: translateX(400px);
            opacity: 0;
            transition: all 0.3s ease;
        }
        .notification.show { transform: translateX(0); opacity: 1; }
        .notification.success { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border-left: 4px solid #1e7e34; }
        .notification.error { background: linear-gradient(135deg, #dc3545 0%, #e35d6a 100%); border-left: 4px solid #c82333; }
        .notification i { font-size: 1.2rem; }
        
        /* Bulk Attendance Styles */
        .attendance-row { display: flex; align-items: center; gap: 1rem; padding: 1rem; border-bottom: 1px solid #e9ecef; }
        .attendance-row:last-child { border-bottom: none; }
        .student-name { flex: 2; font-weight: 500; }
        .attendance-controls { display: flex; gap: 1rem; align-items: center; flex: 3; }
        .time-inputs { display: flex; gap: 0.5rem; flex: 2; }
        .time-input { flex: 1; }
        .remarks-input { flex: 2; }
        
        /* Status indicator */
        .status-indicator { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: 0.5rem; }
        .status-present { background: #28a745; }
        .status-absent { background: #dc3545; }
        .status-late { background: #ffc107; }
        .status-excused { background: #6f42c1; }
        .badge-purple { background: #e9ecef; color: #6f42c1; border: 1px solid #6f42c1; }
        
        /* Additional styles for enhanced functionality */
        .loading-spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #28a745;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 0.75rem;
            border-radius: 4px;
            margin-bottom: 1rem;
            border-left: 4px solid #dc3545;
        }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; padding: 1rem; } 
            .filter-row { flex-direction: column; } 
            .action-btns { flex-direction: column; }
            .attendance-row { flex-direction: column; align-items: stretch; }
            .attendance-controls { flex-direction: column; }
            .time-inputs { flex-direction: column; }
            .notification { left: 20px; right: 20px; transform: translateY(-100px); }
            .notification.show { transform: translateY(0); }
        }
    </style>
</head>
<body>
    <!-- Notification -->
    <?php if ($notification): ?>
    <div class="notification <?php echo $notificationType; ?>" id="notification">
        <i class="fas fa-<?php echo $notificationType === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
        <span><?php echo htmlspecialchars($notification); ?></span>
    </div>
    <?php endif; ?>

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
            <h1>Attendance Monitoring</h1>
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

        <!-- Quick Actions -->
        <div class="action-btns">
            <button class="btn btn-primary" onclick="openBulkAttendanceModal()">
                <i class="fas fa-users"></i> Bulk Attendance
            </button>
            <button class="btn btn-success" onclick="openReportModal()">
                <i class="fas fa-chart-bar"></i> Generate Report
            </button>
            <a href="students.php" class="btn btn-info">
                <i class="fas fa-user-cog"></i> Manage Students
            </a>
        </div>

        <!-- Attendance Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #28a745;">
                <div class="stat-number" style="color: #28a745;"><?php echo $present_count; ?></div>
                <div class="stat-label">Present Today</div>
            </div>
            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-number" style="color: #dc3545;"><?php echo $absent_count; ?></div>
                <div class="stat-label">Absent Today</div>
            </div>
            <div class="stat-card" style="border-left-color: #ffc107;">
                <div class="stat-number" style="color: #ffc107;"><?php echo $late_count; ?></div>
                <div class="stat-label">Late Today</div>
            </div>
            <div class="stat-card" style="border-left-color: #6f42c1;">
                <div class="stat-number" style="color: #6f42c1;"><?php echo $excused_count; ?></div>
                <div class="stat-label">Excused Today</div>
            </div>
            <div class="stat-card" style="border-left-color: #17a2b8;">
                <div class="stat-number" style="color: #17a2b8;"><?php echo $attendance_rate; ?>%</div>
                <div class="stat-label">Attendance Rate</div>
            </div>
        </div>

        <!-- Attendance Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-clipboard-check"></i> Attendance Records</h2>
                <span class="badge badge-info"><?php echo $total_records; ?> records</span>
            </div>

            <!-- Enhanced Filter Form -->
            <div class="filter-form">
                <h3 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-filter"></i> Filter Records
                </h3>
                <form method="GET" class="filter-row">
                    <div class="form-group" style="flex: 1;">
                        <label for="date">Date</label>
                        <input type="date" name="date" id="date" class="form-control" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label for="class_id">Class</label>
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
                        <label for="student_id">Student</label>
                        <select name="student_id" id="student_id" class="form-control">
                            <option value="">All Students</option>
                            <?php foreach ($all_students as $student): 
                                $fullname = $student['student_firstname'] . 
                                          ($student['student_middlename'] ? ' ' . $student['student_middlename'] . ' ' : ' ') . 
                                          $student['student_lastname'];
                            ?>
                            <option value="<?php echo $student['student_id']; ?>" <?php echo $filter_student == $student['student_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fullname); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 1;">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="Present" <?php echo $filter_status == 'Present' ? 'selected' : ''; ?>>Present</option>
                            <option value="Absent" <?php echo $filter_status == 'Absent' ? 'selected' : ''; ?>>Absent</option>
                            <option value="Late" <?php echo $filter_status == 'Late' ? 'selected' : ''; ?>>Late</option>
                            <option value="Excused" <?php echo $filter_status == 'Excused' ? 'selected' : ''; ?>>Excused</option>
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
                            <th>Schedule</th>
                            <th>Time In</th>
                            <th>Time Out</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($attendance) > 0): ?>
                            <?php foreach ($attendance as $record): 
                                $student_fullname = $record['student_firstname'] . 
                                                  ($record['student_middlename'] ? ' ' . $record['student_middlename'] . ' ' : ' ') . 
                                                  $record['student_lastname'];
                                $schedule_info = $record['schedule_time'] ? 
                                    $record['day_of_week'] . ' ' . date('h:i A', strtotime($record['schedule_time'])) : 
                                    'Not scheduled';
                            ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                <td>
                                    <a href="student_details.php?id=<?php echo $record['student_id']; ?>" style="color: #28a745; text-decoration: none;">
                                        <?php echo htmlspecialchars($student_fullname); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($record['class_name']); ?></td>
                                <td>
                                    <?php if ($record['teacher_firstname']): ?>
                                        <?php echo htmlspecialchars($record['teacher_firstname'] . ' ' . $record['teacher_lastname']); ?>
                                    <?php else: ?>
                                        <span style="color: #6c757d;">Not assigned</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($schedule_info); ?></td>
                                <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '--:--'; ?></td>
                                <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '--:--'; ?></td>
                                <td>
                                    <span class="badge <?php 
                                        echo $record['status'] === 'Present' ? 'badge-success' : 
                                             ($record['status'] === 'Absent' ? 'badge-danger' : 
                                             ($record['status'] === 'Late' ? 'badge-warning' : 
                                             ($record['status'] === 'Excused' ? 'badge-purple' : 'badge-info'))); 
                                    ?>">
                                        <span class="status-indicator status-<?php echo strtolower($record['status']); ?>"></span>
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['remarks'] ?: 'No remarks'); ?></td>
                                <td>
                                    <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $record['attendance_id']; ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 1rem; display: block; color: #dee2e6;"></i>
                                    No attendance records found for the selected filters.
                                    <br>
                                    <button class="btn btn-primary" style="margin-top: 1rem;" onclick="openBulkAttendanceModal()">
                                        <i class="fas fa-users"></i> Take Bulk Attendance
                                    </button>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Enhanced Bulk Attendance Modal -->
    <div id="bulkAttendanceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-users"></i> Bulk Attendance</h3>
                <button class="close" onclick="closeBulkAttendanceModal()">&times;</button>
            </div>
            <form method="POST" id="bulkAttendanceForm">
                <div class="modal-body">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                        <div class="form-group">
                            <label for="bulk_class_id">Class *</label>
                            <select name="class_id" id="bulk_class_id" class="form-control" required onchange="loadClassStudents()">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['class_id']; ?>">
                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="bulk_attendance_date">Date *</label>
                            <input type="date" name="attendance_date" id="bulk_attendance_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required onchange="loadClassStudents()">
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                        <div class="form-group">
                            <label for="bulk_schedule_id">Schedule (Optional)</label>
                            <select name="schedule_id" id="bulk_schedule_id" class="form-control">
                                <option value="">No Schedule</option>
                                <?php foreach ($schedules as $schedule): ?>
                                <option value="<?php echo $schedule['schedule_id']; ?>">
                                    <?php echo htmlspecialchars($schedule['day_of_week'] . ' ' . date('h:i A', strtotime($schedule['schedule_time']))); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="bulk_teacher_id">Teacher (Optional)</label>
                            <select name="teacher_id" id="bulk_teacher_id" class="form-control">
                                <option value="">Class Teacher</option>
                                <?php foreach ($teachers as $teacher): ?>
                                <option value="<?php echo $teacher['teacher_id']; ?>">
                                    <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div id="studentsContainer" style="max-height: 400px; overflow-y: auto;">
                        <p style="text-align: center; color: #6c757d; padding: 2rem;">
                            <i class="fas fa-users" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                            Please select a class and date to load students
                        </p>
                    </div>
                    
                    <div id="bulkAttendanceErrors" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeBulkAttendanceModal()">Cancel</button>
                    <button type="submit" name="bulk_attendance" class="btn btn-primary" id="bulkSubmitBtn">
                        <i class="fas fa-save"></i> Save Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Enhanced Edit Attendance Modal -->
    <div id="editAttendanceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Attendance</h3>
                <button class="close" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" id="editAttendanceForm">
                <input type="hidden" name="attendance_id" id="edit_attendance_id">
                <div class="modal-body">
                    <div id="editStudentInfo" style="background: #f8f9fa; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                        <!-- Student info will be loaded here -->
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                        <div class="form-group">
                            <label for="edit_status">Status *</label>
                            <select name="status" id="edit_status" class="form-control" required>
                                <option value="Present">Present</option>
                                <option value="Absent">Absent</option>
                                <option value="Late">Late</option>
                                <option value="Excused">Excused</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_time_in">Time In</label>
                            <input type="time" name="time_in" id="edit_time_in" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="edit_time_out">Time Out</label>
                            <input type="time" name="time_out" id="edit_time_out" class="form-control">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_remarks">Remarks</label>
                        <textarea name="remarks" id="edit_remarks" class="form-control" rows="3" placeholder="Additional notes..."></textarea>
                    </div>
                    
                    <div id="editTimeError" class="error-message" style="display: none;">
                        <i class="fas fa-exclamation-triangle"></i> Time out cannot be earlier than time in.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" name="mark_attendance" class="btn btn-primary" id="editSubmitBtn">
                        <i class="fas fa-save"></i> Update Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Report Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-chart-bar"></i> Generate Attendance Report</h3>
                <button class="close" onclick="closeReportModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                    <div class="form-group">
                        <label for="report_start_date">Start Date</label>
                        <input type="date" id="report_start_date" class="form-control" value="<?php echo date('Y-m-01'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="report_end_date">End Date</label>
                        <input type="date" id="report_end_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="report_class_id">Class (Optional)</label>
                    <select id="report_class_id" class="form-control">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['class_id']; ?>">
                            <?php echo htmlspecialchars($class['class_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="report_type">Report Type</label>
                    <select id="report_type" class="form-control">
                        <option value="summary">Summary Report</option>
                        <option value="detailed">Detailed Report</option>
                        <option value="student">Student-wise Report</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeReportModal()">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="generateReport()">
                    <i class="fas fa-download"></i> Generate Report
                </button>
            </div>
        </div>
    </div>

    <script>
        // Enhanced JavaScript with integrated class functionality
        
        document.addEventListener('DOMContentLoaded', function() {
            // Notification handling
            const notification = document.getElementById('notification');
            if (notification) {
                notification.classList.add('show');
                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => {
                        notification.remove();
                    }, 300);
                }, 5000);
            }
            
            // Set today's date as default if no date is selected
            const dateInput = document.getElementById('date');
            if (!dateInput.value) {
                const today = new Date().toISOString().split('T')[0];
                dateInput.value = today;
            }
            
            // Time validation for edit form
            const timeInInput = document.getElementById('edit_time_in');
            const timeOutInput = document.getElementById('edit_time_out');
            const timeError = document.getElementById('editTimeError');
            
            if (timeInInput && timeOutInput) {
                timeInInput.addEventListener('change', validateTimeRange);
                timeOutInput.addEventListener('change', validateTimeRange);
            }
        });

        function validateTimeRange() {
            const timeIn = document.getElementById('edit_time_in').value;
            const timeOut = document.getElementById('edit_time_out').value;
            const timeError = document.getElementById('editTimeError');
            const submitBtn = document.getElementById('editSubmitBtn');
            
            if (timeIn && timeOut && timeIn > timeOut) {
                timeError.style.display = 'block';
                submitBtn.disabled = true;
                return false;
            } else {
                timeError.style.display = 'none';
                submitBtn.disabled = false;
                return true;
            }
        }

        // Enhanced modal functions
        function openBulkAttendanceModal() {
            document.getElementById('bulkAttendanceModal').style.display = 'flex';
            // Clear previous data
            document.getElementById('studentsContainer').innerHTML = `
                <p style="text-align: center; color: #6c757d; padding: 2rem;">
                    <i class="fas fa-users" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                    Please select a class and date to load students
                </p>
            `;
        }

        function closeBulkAttendanceModal() {
            document.getElementById('bulkAttendanceModal').style.display = 'none';
        }

        function openEditModal(attendanceId) {
            // Show loading state
            const editStudentInfo = document.getElementById('editStudentInfo');
            editStudentInfo.innerHTML = '<div class="loading-spinner"></div> Loading...';
            document.getElementById('editAttendanceModal').style.display = 'flex';
            
            // Load attendance data directly from the page data
            const attendanceData = getAttendanceDataFromTable(attendanceId);
            if (attendanceData) {
                populateEditForm(attendanceData, editStudentInfo);
            } else {
                // Fallback: Try to load via AJAX
                loadAttendanceDataViaAjax(attendanceId, editStudentInfo);
            }
        }

        function getAttendanceDataFromTable(attendanceId) {
            // Find the row with the matching attendance ID
            const rows = document.querySelectorAll('.data-table tbody tr');
            for (let row of rows) {
                const editButton = row.querySelector('button[onclick*="' + attendanceId + '"]');
                if (editButton) {
                    const cells = row.querySelectorAll('td');
                    return {
                        attendance_id: attendanceId,
                        student_firstname: cells[1].querySelector('a').textContent.split(' ')[0],
                        student_lastname: cells[1].querySelector('a').textContent.split(' ').slice(-1)[0],
                        class_name: cells[2].textContent,
                        attendance_date: cells[0].textContent,
                        status: cells[7].querySelector('.badge').textContent.trim(),
                        time_in: cells[5].textContent !== '--:--' ? convertTo24Hour(cells[5].textContent) : '',
                        time_out: cells[6].textContent !== '--:--' ? convertTo24Hour(cells[6].textContent) : '',
                        remarks: cells[8].textContent !== 'No remarks' ? cells[8].textContent : ''
                    };
                }
            }
            return null;
        }

        function convertTo24Hour(time12h) {
            const [time, modifier] = time12h.split(' ');
            let [hours, minutes] = time.split(':');
            
            if (hours === '12') {
                hours = '00';
            }
            
            if (modifier === 'PM') {
                hours = parseInt(hours, 10) + 12;
            }
            
            return `${hours.toString().padStart(2, '0')}:${minutes}`;
        }

        function loadAttendanceDataViaAjax(attendanceId, editStudentInfo) {
            fetch(`get_attendance.php?id=${attendanceId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.error) {
                        throw new Error(data.error);
                    }
                    populateEditForm(data, editStudentInfo);
                })
                .catch(error => {
                    console.error('Error loading attendance data:', error);
                    editStudentInfo.innerHTML = `<div class="error-message">Error loading attendance data. Please refresh the page and try again.</div>`;
                });
        }

        function populateEditForm(data, editStudentInfo) {
            document.getElementById('edit_attendance_id').value = data.attendance_id;
            document.getElementById('edit_status').value = data.status;
            document.getElementById('edit_time_in').value = data.time_in || '';
            document.getElementById('edit_time_out').value = data.time_out || '';
            document.getElementById('edit_remarks').value = data.remarks || '';
            
            // Update student info
            const studentName = `${data.student_firstname} ${data.student_lastname}`;
            editStudentInfo.innerHTML = `
                <strong>Student:</strong> ${studentName}<br>
                <strong>Class:</strong> ${data.class_name}<br>
                <strong>Date:</strong> ${data.attendance_date}
            `;
            
            // Validate time range
            validateTimeRange();
        }

        function closeEditModal() {
            document.getElementById('editAttendanceModal').style.display = 'none';
        }

        function openReportModal() {
            document.getElementById('reportModal').style.display = 'flex';
        }

        function closeReportModal() {
            document.getElementById('reportModal').style.display = 'none';
        }

        // Enhanced class students loading with integrated functionality
        function loadClassStudents() {
            const classId = document.getElementById('bulk_class_id').value;
            const date = document.getElementById('bulk_attendance_date').value;
            const container = document.getElementById('studentsContainer');
            const submitBtn = document.getElementById('bulkSubmitBtn');
            const errorDiv = document.getElementById('bulkAttendanceErrors');
            
            if (!classId || !date) {
                container.innerHTML = `
                    <p style="text-align: center; color: #6c757d; padding: 2rem;">
                        <i class="fas fa-users" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                        Please select a class and date to load students
                    </p>
                `;
                submitBtn.disabled = true;
                errorDiv.style.display = 'none';
                return;
            }
            
            // Show loading
            container.innerHTML = `
                <div style="text-align: center; padding: 2rem;">
                    <div class="loading-spinner" style="margin: 0 auto 1rem;"></div>
                    <p>Loading students...</p>
                </div>
            `;
            submitBtn.disabled = true;
            errorDiv.style.display = 'none';
            
            // Try to load via AJAX first, then fallback to page data
            fetch(`get_class_students.php?class_id=${classId}&date=${date}`)
                .then(response => {
                    if (!response.ok) {
                        // If API endpoint doesn't exist, use page data
                        if (response.status === 404) {
                            return loadClassStudentsFromPageData(classId, date);
                        }
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(students => {
                    if (students.error) {
                        throw new Error(students.error);
                    }
                    displayStudents(students, container, submitBtn);
                })
                .catch(error => {
                    console.error('Error loading students:', error);
                    // Try to load from page data as fallback
                    loadClassStudentsFromPageData(classId, date)
                        .then(students => {
                            displayStudents(students, container, submitBtn);
                        })
                        .catch(fallbackError => {
                            console.error('Fallback also failed:', fallbackError);
                            container.innerHTML = `
                                <p style="text-align: center; color: #dc3545; padding: 1rem;">
                                    <i class="fas fa-exclamation-triangle"></i> Error loading students. Please ensure the class has active students.
                                </p>
                            `;
                            errorDiv.innerHTML = `<div class="error-message">Error: ${error.message}</div>`;
                            errorDiv.style.display = 'block';
                            submitBtn.disabled = true;
                        });
                });
        }

        function loadClassStudentsFromPageData(classId, date) {
            return new Promise((resolve, reject) => {
                // This would need to be implemented based on your page structure
                // For now, we'll return an empty array as this is a fallback
                resolve([]);
            });
        }

        function displayStudents(students, container, submitBtn) {
            if (students.length === 0) {
                container.innerHTML = `
                    <p style="text-align: center; color: #6c757d; padding: 2rem;">
                        <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                        No active students found in this class
                    </p>
                `;
                submitBtn.disabled = true;
                return;
            }
            
            let html = '<div style="margin-bottom: 1rem; font-weight: bold; padding: 0.5rem; background: #f8f9fa; border-radius: 4px;">Students: ' + students.length + '</div>';
            
            students.forEach(student => {
                const fullName = `${student.student_firstname} ${student.student_middlename ? student.student_middlename + ' ' : ''}${student.student_lastname}`;
                html += `
                    <div class="attendance-row">
                        <div class="student-name">
                            <strong>${fullName}</strong>
                        </div>
                        <div class="attendance-controls">
                            <select name="attendance[${student.student_id}][status]" class="form-control" style="flex: 1;" required>
                                <option value="Present" ${student.current_status === 'Present' ? 'selected' : ''}>Present</option>
                                <option value="Absent" ${student.current_status === 'Absent' ? 'selected' : ''}>Absent</option>
                                <option value="Late" ${student.current_status === 'Late' ? 'selected' : ''}>Late</option>
                                <option value="Excused" ${student.current_status === 'Excused' ? 'selected' : ''}>Excused</option>
                            </select>
                            <div class="time-inputs">
                                <input type="time" name="attendance[${student.student_id}][time_in]" 
                                       class="form-control time-input" value="${student.current_time_in || ''}"
                                       onchange="validateBulkTime(this, ${student.student_id})">
                                <input type="time" name="attendance[${student.student_id}][time_out]" 
                                       class="form-control time-input" value="${student.current_time_out || ''}"
                                       onchange="validateBulkTime(this, ${student.student_id})">
                            </div>
                            <input type="text" name="attendance[${student.student_id}][remarks]" 
                                   class="form-control remarks-input" placeholder="Remarks" value="${student.current_remarks || ''}">
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            submitBtn.disabled = false;
        }

        function validateBulkTime(input, studentId) {
            const row = input.closest('.attendance-row');
            const timeIn = row.querySelector('input[name="attendance[' + studentId + '][time_in]"]');
            const timeOut = row.querySelector('input[name="attendance[' + studentId + '][time_out]"]');
            
            if (timeIn.value && timeOut.value && timeIn.value > timeOut.value) {
                // Highlight the problematic inputs
                timeIn.style.borderColor = '#dc3545';
                timeOut.style.borderColor = '#dc3545';
                
                // Show error message
                let errorMsg = row.querySelector('.time-error');
                if (!errorMsg) {
                    errorMsg = document.createElement('div');
                    errorMsg.className = 'error-message time-error';
                    errorMsg.style.marginTop = '0.5rem';
                    errorMsg.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Time out cannot be earlier than time in';
                    row.querySelector('.attendance-controls').appendChild(errorMsg);
                }
            } else {
                // Clear error state
                timeIn.style.borderColor = '';
                timeOut.style.borderColor = '';
                const errorMsg = row.querySelector('.time-error');
                if (errorMsg) {
                    errorMsg.remove();
                }
            }
        }

        // Form validation before submission
        document.getElementById('editAttendanceForm')?.addEventListener('submit', function(e) {
            if (!validateTimeRange()) {
                e.preventDefault();
                alert('Please fix the time validation errors before submitting.');
            }
        });

        document.getElementById('bulkAttendanceForm')?.addEventListener('submit', function(e) {
            const classId = document.getElementById('bulk_class_id').value;
            const date = document.getElementById('bulk_attendance_date').value;
            
            if (!classId || !date) {
                e.preventDefault();
                alert('Please select both class and date.');
                return;
            }
            
            // Check if any time validation errors exist
            const timeErrors = document.querySelectorAll('.time-error');
            if (timeErrors.length > 0) {
                e.preventDefault();
                alert('Please fix the time validation errors before submitting.');
            }
        });

        // Generate report
        function generateReport() {
            const startDate = document.getElementById('report_start_date').value;
            const endDate = document.getElementById('report_end_date').value;
            const classId = document.getElementById('report_class_id').value;
            const reportType = document.getElementById('report_type').value;
            
            if (!startDate || !endDate) {
                alert('Please select start and end dates');
                return;
            }
            
            const url = `attendance_report.php?start_date=${startDate}&end_date=${endDate}&class_id=${classId}&type=${reportType}`;
            window.open(url, '_blank');
            closeReportModal();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Auto-submit form when filters change
        document.getElementById('date')?.addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('class_id')?.addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('status')?.addEventListener('change', function() {
            this.form.submit();
        });

        document.getElementById('student_id')?.addEventListener('change', function() {
            this.form.submit();
        });
    </script>
</body>
</html>