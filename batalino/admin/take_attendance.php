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

// Get class_id from URL or form
$class_id = $_GET['class_id'] ?? $_POST['class_id'] ?? 0;
$attendance_date = $_POST['attendance_date'] ?? date('Y-m-d');

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_attendance'])) {
    $attendance_date = $_POST['attendance_date'];
    $class_id = $_POST['class_id'];
    
    // Get teacher_id (assuming current user is taking attendance)
    $teacher_id = $_SESSION['user_id'];
    
    // Process each student's attendance
    if (isset($_POST['attendance'])) {
        foreach ($_POST['attendance'] as $student_id => $status_data) {
            $status = $status_data['status'];
            $remarks = $status_data['remarks'] ?? '';
            $time_in = $status_data['time_in'] ?? null;
            $time_out = $status_data['time_out'] ?? null;
            
            // Check if attendance record already exists for this date
            $existing = $db->getSingle(
                "SELECT attendance_id FROM Attendance WHERE student_id = ? AND class_id = ? AND DATE(attendance_date) = ?",
                [$student_id, $class_id, $attendance_date]
            );
            
            if ($existing) {
                // Update existing record
                $db->update(
                    "UPDATE Attendance SET status = ?, remarks = ?, time_in = ?, time_out = ?, updated_at = NOW() WHERE attendance_id = ?",
                    [$status, $remarks, $time_in, $time_out, $existing['attendance_id']]
                );
            } else {
                // Insert new record
                $db->insert(
                    "INSERT INTO Attendance (student_id, class_id, teacher_id, attendance_date, status, remarks, time_in, time_out, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$student_id, $class_id, $teacher_id, $attendance_date, $status, $remarks, $time_in, $time_out]
                );
            }
        }
        
        $_SESSION['success_message'] = "Attendance recorded successfully!";
        header("Location: attendance.php?date=" . urlencode($attendance_date) . "&class_id=" . urlencode($class_id));
        exit;
    }
}

// Get classes for dropdown
$classes = $db->getAll("SELECT class_id, class_name FROM Class ORDER BY class_name");

// Get students for selected class
$students = [];
$class_info = [];
if ($class_id) {
    $class_info = $db->getSingle("
        SELECT c.*, t.teacher_firstname, t.teacher_lastname 
        FROM Class c 
        LEFT JOIN Teacher t ON c.teacher_id = t.teacher_id 
        WHERE c.class_id = ?
    ", [$class_id]);
    
    $students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname, s.gender,
               cs.enrollment_date, cs.status as enrollment_status
        FROM Class_Student cs
        JOIN Student s ON cs.student_id = s.student_id
        WHERE cs.class_id = ? AND cs.status = 'Active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$class_id]);
    
    // Get today's attendance records for pre-filling form
    $today_attendance = $db->getAll("
        SELECT student_id, status, remarks, time_in, time_out
        FROM Attendance 
        WHERE class_id = ? AND DATE(attendance_date) = ?
    ", [$class_id, $attendance_date]);
    
    // Convert to student_id => attendance_data format for easy access
    $attendance_data = [];
    foreach ($today_attendance as $record) {
        $attendance_data[$record['student_id']] = $record;
    }
}

// Get attendance statistics for the class
$attendance_stats = $class_id ? $db->getSingle("
    SELECT 
        COUNT(*) as total_students,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_count,
        SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
        SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) as late_count
    FROM Attendance a
    WHERE a.class_id = ? AND DATE(a.attendance_date) = ?
", [$class_id, $attendance_date]) : ['total_students' => 0, 'present_count' => 0, 'absent_count' => 0, 'late_count' => 0];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Attendance - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Include all CSS styles from previous files */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; box-shadow: 2px 0 10px rgba(0,0,0,0.1); }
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
        .profile-avatar { width: 45px; height: 45px; background: #667eea; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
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
        .form-control:focus { outline: none; border-color: #667eea; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5a6fd8; transform: translateY(-2px); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; border-radius: 6px; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        .btn-info { background: #17a2b8; color: white; }
        .btn-info:hover { background: #138496; }
        .action-btns { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; }
        .badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        /* Take Attendance Specific Styles */
        .selection-form { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .selection-row { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
        
        .attendance-form { margin-top: 2rem; }
        .attendance-row { display: flex; align-items: center; gap: 1rem; padding: 1rem; border-bottom: 1px solid #f8f9fa; transition: background-color 0.3s ease; }
        .attendance-row:hover { background: #f8f9fa; }
        .student-info { flex: 1; }
        .student-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.25rem; }
        .student-meta { font-size: 0.875rem; color: #6c757d; }
        .attendance-controls { display: flex; gap: 1rem; align-items: center; }
        .status-buttons { display: flex; gap: 0.5rem; }
        .status-btn { padding: 0.5rem 1rem; border: 2px solid #e9ecef; border-radius: 6px; background: white; cursor: pointer; transition: all 0.3s ease; }
        .status-btn:hover { border-color: #667eea; }
        .status-btn.active { border-color: #28a745; background: #d4edda; color: #155724; font-weight: 600; }
        .status-btn.absent { border-color: #dc3545; background: #f8d7da; color: #721c24; font-weight: 600; }
        .status-btn.late { border-color: #ffc107; background: #fff3cd; color: #856404; font-weight: 600; }
        .time-inputs { display: flex; gap: 0.5rem; }
        .time-input { width: 120px; padding: 0.5rem; border: 1px solid #e9ecef; border-radius: 4px; }
        .remarks-input { width: 200px; padding: 0.5rem; border: 1px solid #e9ecef; border-radius: 4px; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-card { background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center; }
        .stat-number { font-size: 1.5rem; font-weight: bold; margin-bottom: 0.25rem; }
        .stat-label { color: #6c757d; font-size: 0.875rem; }
        
        .bulk-actions { display: flex; gap: 0.5rem; margin-bottom: 1rem; padding: 1rem; background: #e9ecef; border-radius: 8px; }
        .bulk-btn { padding: 0.5rem 1rem; border: 1px solid #6c757d; border-radius: 4px; background: white; cursor: pointer; transition: all 0.3s ease; }
        .bulk-btn:hover { background: #6c757d; color: white; }
        
        .empty-state { text-align: center; padding: 3rem; color: #6c757d; }
        .empty-state i { font-size: 4rem; margin-bottom: 1rem; display: block; color: #dee2e6; }
        
        @media (max-width: 768px) { 
            .sidebar { width: 100%; height: auto; position: relative; } 
            .main-content { margin-left: 0; } 
            .action-btns { flex-direction: column; }
            .attendance-row { flex-direction: column; align-items: start; gap: 1rem; }
            .attendance-controls { width: 100%; justify-content: space-between; }
            .selection-row { flex-direction: column; }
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
            <h1>Take Attendance</h1>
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
            <a href="classes.php" class="btn btn-info">
                <i class="fas fa-school"></i> View Classes
            </a>
        </div>

        <!-- Class Selection Form -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-cog"></i> Select Class and Date</h2>
            </div>
            
            <form method="GET" class="selection-form">
                <div class="selection-row">
                    <div class="form-group" style="flex: 1;">
                        <label for="class_id">Select Class</label>
                        <select name="class_id" id="class_id" class="form-control" required onchange="this.form.submit()">
                            <option value="">Choose a class...</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['class_id']; ?>" <?php echo $class_id == $class['class_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Load Students
                        </button>
                    </div>
                </div>
            </form>

            <?php if ($class_id && $class_info): ?>
            <!-- Class Information -->
            <div style="background: #e9ecef; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                <h4 style="margin-bottom: 0.5rem; color: #2c3e50;">
                    <?php echo htmlspecialchars($class_info['class_name']); ?>
                    <?php if ($class_info['teacher_firstname']): ?>
                        <span style="color: #6c757d; font-weight: normal;">
                            - Teacher: <?php echo htmlspecialchars($class_info['teacher_firstname'] . ' ' . $class_info['teacher_lastname']); ?>
                        </span>
                    <?php endif; ?>
                </h4>
                <div style="display: flex; gap: 2rem; font-size: 0.875rem; color: #6c757d;">
                    <span>Total Students: <?php echo count($students); ?></span>
                    <span>Academic Year: <?php echo htmlspecialchars($class_info['academic_year']); ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($class_id && count($students) > 0): ?>
        <!-- Attendance Form -->
        <form method="POST" class="section">
            <input type="hidden" name="class_id" value="<?php echo $class_id; ?>">
            
            <div class="section-header">
                <h2><i class="fas fa-clipboard-check"></i> Mark Attendance</h2>
                <div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="attendance_date" style="margin-bottom: 0.5rem; display: block;">Attendance Date</label>
                        <input type="date" name="attendance_date" id="attendance_date" class="form-control" 
                               value="<?php echo htmlspecialchars($attendance_date); ?>" 
                               style="width: auto; display: inline-block;" required>
                    </div>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number" style="color: #28a745;" id="present-count">0</div>
                    <div class="stat-label">Present</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: #dc3545;" id="absent-count">0</div>
                    <div class="stat-label">Absent</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: #ffc107;" id="late-count">0</div>
                    <div class="stat-label">Late</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: #667eea;" id="total-count"><?php echo count($students); ?></div>
                    <div class="stat-label">Total</div>
                </div>
            </div>

            <!-- Bulk Actions -->
            <div class="bulk-actions">
                <span style="font-weight: 600; margin-right: 1rem;">Quick Actions:</span>
                <button type="button" class="bulk-btn" onclick="markAll('Present')">Mark All Present</button>
                <button type="button" class="bulk-btn" onclick="markAll('Absent')">Mark All Absent</button>
                <button type="button" class="bulk-btn" onclick="clearAll()">Clear All</button>
            </div>

            <!-- Students List -->
            <div class="attendance-form">
                <?php foreach ($students as $student): 
                    $student_attendance = $attendance_data[$student['student_id']] ?? [];
                    $current_status = $student_attendance['status'] ?? '';
                    $current_remarks = $student_attendance['remarks'] ?? '';
                    $current_time_in = $student_attendance['time_in'] ?? '';
                    $current_time_out = $student_attendance['time_out'] ?? '';
                ?>
                <div class="attendance-row">
                    <div class="student-info">
                        <div class="student-name">
                            <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                        </div>
                        <div class="student-meta">
                            <?php echo $student['gender']; ?> • 
                            Enrolled: <?php echo date('M j, Y', strtotime($student['enrollment_date'])); ?>
                        </div>
                    </div>
                    
                    <div class="attendance-controls">
                        <!-- Status Buttons -->
                        <div class="status-buttons">
                            <button type="button" class="status-btn <?php echo $current_status === 'Present' ? 'active' : ''; ?>" 
                                    data-status="Present" onclick="setStatus(this, <?php echo $student['student_id']; ?>)">
                                Present
                            </button>
                            <button type="button" class="status-btn absent <?php echo $current_status === 'Absent' ? 'absent' : ''; ?>" 
                                    data-status="Absent" onclick="setStatus(this, <?php echo $student['student_id']; ?>)">
                                Absent
                            </button>
                            <button type="button" class="status-btn late <?php echo $current_status === 'Late' ? 'late' : ''; ?>" 
                                    data-status="Late" onclick="setStatus(this, <?php echo $student['student_id']; ?>)">
                                Late
                            </button>
                        </div>
                        
                        <!-- Time Inputs -->
                        <div class="time-inputs">
                            <input type="time" name="attendance[<?php echo $student['student_id']; ?>][time_in]" 
                                   class="time-input" placeholder="Time In" 
                                   value="<?php echo htmlspecialchars($current_time_in); ?>">
                            <input type="time" name="attendance[<?php echo $student['student_id']; ?>][time_out]" 
                                   class="time-input" placeholder="Time Out" 
                                   value="<?php echo htmlspecialchars($current_time_out); ?>">
                        </div>
                        
                        <!-- Remarks -->
                        <input type="text" name="attendance[<?php echo $student['student_id']; ?>][remarks]" 
                               class="remarks-input" placeholder="Remarks" 
                               value="<?php echo htmlspecialchars($current_remarks); ?>">
                        
                        <!-- Hidden status field -->
                        <input type="hidden" name="attendance[<?php echo $student['student_id']; ?>][status]" 
                               id="status-<?php echo $student['student_id']; ?>" 
                               value="<?php echo htmlspecialchars($current_status); ?>">
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Submit Button -->
            <div style="text-align: center; margin-top: 2rem; padding-top: 2rem; border-top: 2px solid #f8f9fa;">
                <button type="submit" name="submit_attendance" class="btn btn-success" style="padding: 1rem 3rem; font-size: 1.2rem;">
                    <i class="fas fa-save"></i> Save Attendance Records
                </button>
                <p style="color: #6c757d; margin-top: 1rem; font-size: 0.9rem;">
                    Records will be saved for <?php echo date('F j, Y', strtotime($attendance_date)); ?>
                </p>
            </div>
        </form>
        <?php elseif ($class_id): ?>
        <!-- No Students Message -->
        <div class="section">
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <h3>No Students Found</h3>
                <p>There are no active students assigned to this class.</p>
                <a href="assign_students.php?class_id=<?php echo $class_id; ?>" class="btn btn-primary" style="margin-top: 1rem;">
                    <i class="fas fa-user-plus"></i> Assign Students to Class
                </a>
            </div>
        </div>
        <?php else: ?>
        <!-- No Class Selected Message -->
        <div class="section">
            <div class="empty-state">
                <i class="fas fa-school"></i>
                <h3>Select a Class</h3>
                <p>Please select a class from the dropdown above to start taking attendance.</p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
        // Update statistics counters
        function updateStats() {
            const presentCount = document.querySelectorAll('.status-btn.active[data-status="Present"]').length;
            const absentCount = document.querySelectorAll('.status-btn.absent[data-status="Absent"]').length;
            const lateCount = document.querySelectorAll('.status-btn.late[data-status="Late"]').length;
            
            document.getElementById('present-count').textContent = presentCount;
            document.getElementById('absent-count').textContent = absentCount;
            document.getElementById('late-count').textContent = lateCount;
        }

        // Set attendance status for a student
        function setStatus(button, studentId) {
            const row = button.closest('.attendance-row');
            const statusButtons = row.querySelectorAll('.status-btn');
            const hiddenInput = document.getElementById('status-' + studentId);
            
            // Remove active classes from all buttons in this row
            statusButtons.forEach(btn => {
                btn.classList.remove('active', 'absent', 'late');
            });
            
            // Add appropriate class to clicked button
            const status = button.getAttribute('data-status');
            button.classList.add(status === 'Present' ? 'active' : status === 'Absent' ? 'absent' : 'late');
            
            // Update hidden input
            hiddenInput.value = status;
            
            // Update statistics
            updateStats();
        }

        // Bulk actions
        function markAll(status) {
            document.querySelectorAll('.attendance-row').forEach(row => {
                const studentId = row.querySelector('input[type="hidden"]').id.split('-')[1];
                const button = row.querySelector(`.status-btn[data-status="${status}"]`);
                if (button) {
                    setStatus(button, studentId);
                }
            });
        }

        function clearAll() {
            document.querySelectorAll('.attendance-row').forEach(row => {
                const studentId = row.querySelector('input[type="hidden"]').id.split('-')[1];
                const statusButtons = row.querySelectorAll('.status-btn');
                const hiddenInput = document.getElementById('status-' + studentId);
                
                statusButtons.forEach(btn => {
                    btn.classList.remove('active', 'absent', 'late');
                });
                
                hiddenInput.value = '';
            });
            updateStats();
        }

        // Initialize statistics on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateStats();
            
            // Auto-submit class selection when date changes
            document.getElementById('attendance_date')?.addEventListener('change', function() {
                this.form.submit();
            });
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+P for Present, Ctrl+A for Absent, Ctrl+L for Late
            if (e.ctrlKey) {
                const activeRow = document.querySelector('.attendance-row:hover');
                if (activeRow) {
                    const studentId = activeRow.querySelector('input[type="hidden"]').id.split('-')[1];
                    let button;
                    
                    if (e.key === 'p') {
                        button = activeRow.querySelector('.status-btn[data-status="Present"]');
                    } else if (e.key === 'a') {
                        button = activeRow.querySelector('.status-btn[data-status="Absent"]');
                    } else if (e.key === 'l') {
                        button = activeRow.querySelector('.status-btn[data-status="Late"]');
                    }
                    
                    if (button) {
                        setStatus(button, studentId);
                        e.preventDefault();
                    }
                }
            }
        });
    </script>
</body>
</html>