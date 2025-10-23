<?php
// teacher/attendance.php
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
    SELECT class_id, class_name, class_description 
    FROM class 
    WHERE teacher_id = ?
    ORDER BY class_name
", [$current_user['id']]);

$selected_class_id = $_GET['class_id'] ?? ($classes[0]['class_id'] ?? 0);
$attendance_date = $_GET['date'] ?? date('Y-m-d');

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_attendance'])) {
    $class_id = $_POST['class_id'];
    $attendance_date = $_POST['attendance_date'];
    $students_attendance = $_POST['attendance'] ?? [];
    
    // Get schedule for this class (you might need to adjust this based on your schedule table)
    $schedule = $db->getSingle("SELECT schedule_id FROM schedule WHERE class_id = ? LIMIT 1", [$class_id]);
    $schedule_id = $schedule ? $schedule['schedule_id'] : 0;
    
    foreach ($students_attendance as $student_id => $status) {
        // Check if attendance already exists for this student on this date
        $existing = $db->getSingle("
            SELECT attendance_id FROM attendance 
            WHERE student_id = ? AND class_id = ? AND attendance_date = ?
        ", [$student_id, $class_id, $attendance_date]);
        
        if ($existing) {
            // Update existing attendance
            $db->update("
                UPDATE attendance 
                SET status = ?, teacher_id = ?, updated_at = NOW()
                WHERE attendance_id = ?
            ", [$status, $current_user['id'], $existing['attendance_id']]);
        } else {
            // Insert new attendance
            $db->insert("
                INSERT INTO attendance (attendance_date, student_id, class_id, schedule_id, teacher_id, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
            ", [$attendance_date, $student_id, $class_id, $schedule_id, $current_user['id'], $status]);
        }
    }
    
    $success_message = "Attendance recorded successfully for " . date('F j, Y', strtotime($attendance_date));
}

// Get students for selected class
$students = [];
if ($selected_class_id) {
    $students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname
        FROM student s
        INNER JOIN class_student cs ON s.student_id = cs.student_id
        WHERE cs.class_id = ? AND cs.status = 'Active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$selected_class_id]);
}

// Get existing attendance for the selected date
$existing_attendance = [];
if ($selected_class_id && $attendance_date) {
    $existing_data = $db->getAll("
        SELECT student_id, status 
        FROM attendance 
        WHERE class_id = ? AND attendance_date = ?
    ", [$selected_class_id, $attendance_date]);
    
    foreach ($existing_data as $att) {
        $existing_attendance[$att['student_id']] = $att['status'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Attendance - Teacher Dashboard</title>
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
        
        /* Attendance Form */
        .attendance-container { max-width: 1000px; margin: 0 auto; }
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        
        .filters { display: grid; grid-template-columns: 1fr 1fr auto; gap: 1rem; margin-bottom: 2rem; }
        .form-group { margin-bottom: 1rem; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control, .form-select { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #28a745; }
        
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; transform: translateY(-2px); }
        
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-success { background: rgba(40, 167, 69, 0.1); color: #155724; border-left: 4px solid #28a745; display: flex; align-items: center; gap: 0.75rem; }
        
        .students-list { margin-top: 2rem; }
        .student-item { display: flex; align-items: center; justify-content: space-between; padding: 1rem; border: 1px solid #e9ecef; border-radius: 8px; margin-bottom: 0.75rem; background: #f8f9fa; }
        .student-info { display: flex; align-items: center; gap: 1rem; }
        .student-avatar { width: 40px; height: 40px; background: #28a745; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; }
        .student-name { font-weight: 600; color: #2c3e50; }
        
        .attendance-options { display: flex; gap: 0.5rem; }
        .attendance-option { padding: 0.5rem 1rem; border: 2px solid #e9ecef; border-radius: 6px; background: white; cursor: pointer; transition: all 0.3s ease; }
        .attendance-option:hover { border-color: #28a745; }
        .attendance-option.selected { background: #28a745; color: white; border-color: #28a745; }
        .attendance-option.present.selected { background: #28a745; border-color: #28a745; }
        .attendance-option.absent.selected { background: #e74c3c; border-color: #e74c3c; }
        .attendance-option.late.selected { background: #f39c12; border-color: #f39c12; }
        .attendance-option.excused.selected { background: #9b59b6; border-color: #9b59b6; }
        
        .no-students { text-align: center; padding: 3rem; color: #6c757d; }
        .no-students i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .filters { grid-template-columns: 1fr; }
            .student-item { flex-direction: column; align-items: flex-start; gap: 1rem; }
            .attendance-options { align-self: flex-end; }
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
                <a href="attendance.php" class="menu-item active">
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
        <div class="top-bar">
            <h1>Take Attendance</h1>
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

        <div class="attendance-container">
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <h2 style="margin-bottom: 1.5rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-clipboard-check"></i> Mark Attendance
                </h2>

                <form method="GET" class="filters">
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
                        <label class="form-label">Attendance Date</label>
                        <input type="date" name="date" class="form-control" 
                               value="<?php echo htmlspecialchars($attendance_date); ?>" 
                               max="<?php echo date('Y-m-d'); ?>"
                               onchange="this.form.submit()">
                    </div>
                    
                    <div class="form-group" style="align-self: end;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-sync"></i> Load
                        </button>
                    </div>
                </form>

                <?php if ($selected_class_id && !empty($students)): ?>
                    <form method="POST">
                        <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                        <input type="hidden" name="attendance_date" value="<?php echo $attendance_date; ?>">
                        
                        <div class="students-list">
                            <h3 style="margin-bottom: 1rem; color: #2c3e50;">Students List</h3>
                            
                            <?php foreach ($students as $student): ?>
                                <div class="student-item">
                                    <div class="student-info">
                                        <div class="student-avatar">
                                            <?php echo strtoupper(substr($student['student_firstname'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <div class="student-name">
                                                <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="attendance-options">
                                        <?php 
                                        $current_status = $existing_attendance[$student['student_id']] ?? 'Present';
                                        $statuses = [
                                            'Present' => ['icon' => 'check', 'color' => 'present'],
                                            'Absent' => ['icon' => 'times', 'color' => 'absent'],
                                            'Late' => ['icon' => 'clock', 'color' => 'late'],
                                            'Excused' => ['icon' => 'sticky-note', 'color' => 'excused']
                                        ];
                                        
                                        foreach ($statuses as $status => $info): ?>
                                            <label class="attendance-option <?php echo $info['color']; ?> <?php echo $current_status == $status ? 'selected' : ''; ?>">
                                                <input type="radio" name="attendance[<?php echo $student['student_id']; ?>]" 
                                                       value="<?php echo $status; ?>" 
                                                       <?php echo $current_status == $status ? 'checked' : ''; ?> 
                                                       style="display: none;">
                                                <i class="fas fa-<?php echo $info['icon']; ?>"></i>
                                                <?php echo $status; ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <div style="margin-top: 2rem; text-align: center;">
                                <button type="submit" name="submit_attendance" class="btn btn-success" style="padding: 1rem 2rem; font-size: 1.1rem;">
                                    <i class="fas fa-save"></i> Save Attendance
                                </button>
                            </div>
                        </div>
                    </form>
                <?php elseif ($selected_class_id && empty($students)): ?>
                    <div class="no-students">
                        <i class="fas fa-user-slash"></i>
                        <h3>No Students Found</h3>
                        <p>There are no active students enrolled in this class.</p>
                    </div>
                <?php else: ?>
                    <div class="no-students">
                        <i class="fas fa-school"></i>
                        <h3>Select a Class</h3>
                        <p>Please select a class to take attendance.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Add interactivity to attendance options
        document.addEventListener('DOMContentLoaded', function() {
            const attendanceOptions = document.querySelectorAll('.attendance-option');
            
            attendanceOptions.forEach(option => {
                option.addEventListener('click', function() {
                    // Remove selected class from all options in this group
                    const parent = this.closest('.attendance-options');
                    parent.querySelectorAll('.attendance-option').forEach(opt => {
                        opt.classList.remove('selected');
                    });
                    
                    // Add selected class to clicked option
                    this.classList.add('selected');
                    
                    // Check the radio button
                    const radio = this.querySelector('input[type="radio"]');
                    if (radio) {
                        radio.checked = true;
                    }
                });
            });
            
            // Auto-submit form when date changes (for mobile compatibility)
            const dateInput = document.querySelector('input[name="date"]');
            if (dateInput) {
                dateInput.addEventListener('change', function() {
                    this.closest('form').submit();
                });
            }
        });
    </script>
</body>
</html>