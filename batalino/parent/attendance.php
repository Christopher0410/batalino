<?php
// parent/attendance.php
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
    SELECT student_id, student_firstname, student_lastname
    FROM student
    WHERE parent_id = ?
    ORDER BY student_firstname, student_lastname
", [$current_user['id']]);

$selected_child_id = $_GET['child_id'] ?? ($children[0]['student_id'] ?? 0);
$selected_month = $_GET['month'] ?? date('Y-m');

// Get attendance data for selected child
$attendance_data = [];
$monthly_stats = [];
$selected_child_name = '';

if ($selected_child_id) {
    // Get child name
    $child_info = $db->getSingle("
        SELECT student_firstname, student_lastname 
        FROM student 
        WHERE student_id = ?
    ", [$selected_child_id]);
    $selected_child_name = $child_info ? $child_info['student_firstname'] . ' ' . $child_info['student_lastname'] : '';
    
    $start_date = date('Y-m-01', strtotime($selected_month));
    $end_date = date('Y-m-t', strtotime($selected_month));
    
    // Get attendance records
    $attendance_data = $db->getAll("
        SELECT a.attendance_date, a.status, a.notes,
               c.class_name, t.teacher_firstname, t.teacher_lastname
        FROM attendance a
        INNER JOIN class c ON a.class_id = c.class_id
        LEFT JOIN teacher t ON a.teacher_id = t.teacher_id
        WHERE a.student_id = ? 
        AND a.attendance_date BETWEEN ? AND ?
        ORDER BY a.attendance_date DESC
    ", [$selected_child_id, $start_date, $end_date]);
    
    // Get monthly statistics
    $monthly_stats = $db->getSingle("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days,
            SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as excused_days
        FROM attendance 
        WHERE student_id = ? 
        AND attendance_date BETWEEN ? AND ?
    ", [$selected_child_id, $start_date, $end_date]);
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
    <title>Attendance - Parent Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme */
        .sidebar { width: 260px; background: linear-gradient(135deg, #27ae60 0%, #2c3e50 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; }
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
        .profile-avatar { width: 45px; height: 45px; background: #27ae60; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Filters */
        .filters-container { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .filters { display: grid; grid-template-columns: 1fr 1fr auto; gap: 1rem; }
        .form-group { margin-bottom: 0; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control, .form-select { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #27ae60; color: white; }
        .btn-primary:hover { background: #219a52; }
        
        /* Statistics Cards */
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); text-align: center; border-left: 4px solid; }
        .stat-card.present { border-left-color: #27ae60; }
        .stat-card.absent { border-left-color: #e74c3c; }
        .stat-card.late { border-left-color: #f39c12; }
        .stat-card.excused { border-left-color: #9b59b6; }
        .stat-card.percentage { border-left-color: #3498db; }
        .stat-number { font-size: 2rem; font-weight: 700; margin-bottom: 0.5rem; }
        .stat-card.present .stat-number { color: #27ae60; }
        .stat-card.absent .stat-number { color: #e74c3c; }
        .stat-card.late .stat-number { color: #f39c12; }
        .stat-card.excused .stat-number { color: #9b59b6; }
        .stat-card.percentage .stat-number { color: #3498db; }
        .stat-label { color: #6c757d; font-size: 0.9rem; }
        
        /* Attendance Table */
        .attendance-container { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .section-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; display: flex; align-items: center; gap: 0.75rem; }
        
        .attendance-table { width: 100%; border-collapse: collapse; }
        .attendance-table th, .attendance-table td { padding: 1rem; text-align: left; border-bottom: 1px solid #e9ecef; }
        .attendance-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
        .attendance-table tr:hover { background: #f8f9fa; }
        
        .status-badge { padding: 0.5rem 1rem; border-radius: 20px; font-size: 0.9rem; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem; }
        .status-present { background: #d4edda; color: #155724; }
        .status-absent { background: #f8d7da; color: #721c24; }
        .status-late { background: #fff3cd; color: #856404; }
        .status-excused { background: #e8daef; color: #6f42c1; }
        
        .no-data { text-align: center; padding: 3rem; color: #6c757d; }
        .no-data i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        .child-selector { background: #e8f4fd; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        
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
            <h2>Parent Dashboard</h2>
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
                <h3>Information</h3>
                <a href="my_children.php" class="menu-item">
                    <i class="fas fa-child"></i>
                    <span>My Children</span>
                </a>
                <a href="attendance.php" class="menu-item active">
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
        <div class="top-bar">
            <h1>Attendance Records</h1>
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

        <!-- Filters -->
        <div class="filters-container">
            <form method="GET">
                <div class="filters">
                    <div class="form-group">
                        <label class="form-label">Select Child</label>
                        <select name="child_id" class="form-select" onchange="this.form.submit()">
                            <option value="">Select a child</option>
                            <?php foreach ($children as $child): ?>
                                <option value="<?php echo $child['student_id']; ?>" 
                                    <?php echo $selected_child_id == $child['student_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($child['student_firstname'] . ' ' . $child['student_lastname']); ?>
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
                    
                    <div class="form-group" style="align-self: end;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($selected_child_id && !empty($children)): ?>
            <!-- Child Selector Info -->
            <div class="child-selector">
                <h3 style="color: #2c3e50; margin-bottom: 0.5rem;">
                    <i class="fas fa-user-graduate"></i> Viewing attendance for: 
                    <strong><?php echo htmlspecialchars($selected_child_name); ?></strong>
                </h3>
                <p style="color: #6c757d; margin: 0;">
                    Month: <?php echo date('F Y', strtotime($selected_month)); ?>
                </p>
            </div>

            <!-- Statistics Cards -->
            <?php if ($monthly_stats && $monthly_stats['total_days'] > 0): ?>
                <?php $attendance_percentage = calculateAttendancePercentage($monthly_stats); ?>
                <div class="stats-cards">
                    <div class="stat-card percentage">
                        <div class="stat-number"><?php echo $attendance_percentage; ?>%</div>
                        <div class="stat-label">Attendance Rate</div>
                    </div>
                    <div class="stat-card present">
                        <div class="stat-number"><?php echo $monthly_stats['present_days']; ?></div>
                        <div class="stat-label">Present Days</div>
                    </div>
                    <div class="stat-card absent">
                        <div class="stat-number"><?php echo $monthly_stats['absent_days']; ?></div>
                        <div class="stat-label">Absent Days</div>
                    </div>
                    <div class="stat-card late">
                        <div class="stat-number"><?php echo $monthly_stats['late_days']; ?></div>
                        <div class="stat-label">Late Days</div>
                    </div>
                    <div class="stat-card excused">
                        <div class="stat-number"><?php echo $monthly_stats['excused_days']; ?></div>
                        <div class="stat-label">Excused Days</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Attendance Records -->
            <div class="attendance-container">
                <div class="section-header">
                    <h2><i class="fas fa-list-alt"></i> 
                        Attendance Records for <?php echo date('F Y', strtotime($selected_month)); ?>
                    </h2>
                </div>

                <?php if (!empty($attendance_data)): ?>
                    <div class="table-responsive">
                        <table class="attendance-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Class</th>
                                    <th>Status</th>
                                    <th>Teacher</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_data as $record): ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($record['class_name']); ?></td>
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
                                        <td>
                                            <?php if ($record['teacher_firstname']): ?>
                                                <?php echo htmlspecialchars($record['teacher_firstname'] . ' ' . $record['teacher_lastname']); ?>
                                            <?php else: ?>
                                                <span style="color: #6c757d; font-style: italic;">Not assigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo $record['notes'] ? htmlspecialchars($record['notes']) : 
                                                  '<span style="color: #6c757d; font-style: italic;">No notes</span>'; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No Attendance Records</h3>
                        <p>No attendance records found for <?php echo htmlspecialchars($selected_child_name); ?> in <?php echo date('F Y', strtotime($selected_month)); ?>.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="no-data">
                <i class="fas fa-user-graduate"></i>
                <h3>Select a Child</h3>
                <p>Please select a child to view attendance records.</p>
                <?php if (empty($children)): ?>
                    <p style="margin-top: 1rem;">You don't have any children registered in the system.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>