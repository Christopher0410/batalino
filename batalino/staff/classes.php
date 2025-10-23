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

// Configuration (staff can view but not modify this)
$MAX_STUDENTS_PER_CLASS = 15; // Ideal student-teacher ratio

// Handle class actions (staff can only assign teachers, not create/delete classes)
$notification = null;
$notificationType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Staff can only assign teachers to classes
    if (isset($_POST['assign_class'])) {
        $class_id = $_POST['class_id'];
        $teacher_id = $_POST['teacher_id'];
        $result = $db->update("UPDATE class SET teacher_id = ? WHERE class_id = ?", [$teacher_id, $class_id]);
        
        if ($result) {
            $notification = "Teacher assigned to class successfully!";
            $notificationType = 'success';
        } else {
            $notification = "Failed to assign teacher to class.";
            $notificationType = 'error';
        }
    }
}

// Get class data with proper table names (lowercase)
$classes = $db->getAll("
    SELECT c.*, t.teacher_firstname, t.teacher_lastname,
           (SELECT COUNT(*) FROM class_student cs WHERE cs.class_id = c.class_id) as student_count
    FROM class c 
    LEFT JOIN teacher t ON c.teacher_id = t.teacher_id 
    ORDER BY c.class_name
");

$teachers = $db->getAll("SELECT * FROM teacher ORDER BY teacher_lastname, teacher_firstname");
$class_count = count($classes);
$total_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE status = 'active'")['count'];

// Calculate class statistics for display
$total_capacity = $class_count * $MAX_STUDENTS_PER_CLASS;
$utilization_percentage = $total_students > 0 ? min(100, round(($total_students / $total_capacity) * 100)) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Management - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background-color: #f8f9fa; 
            color: #333; 
            display: flex; 
            min-height: 100vh; 
        }
        
        .sidebar { 
            width: 260px; 
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%); 
            color: white; 
            padding: 0; 
            position: fixed; 
            height: 100vh; 
            overflow-y: auto; 
            box-shadow: 2px 0 10px rgba(0,0,0,0.1); 
        }
        
        .sidebar-header { 
            padding: 2rem 1.5rem; 
            border-bottom: 1px solid rgba(255,255,255,0.1); 
        }
        
        .sidebar-header h2 { 
            font-size: 1.5rem; 
            margin-bottom: 0.5rem; 
        }
        
        .sidebar-header p { 
            opacity: 0.8; 
            font-size: 0.9rem; 
        }
        
        .sidebar-menu { 
            padding: 1.5rem 0; 
        }
        
        .menu-section { 
            margin-bottom: 1.5rem; 
        }
        
        .menu-section h3 { 
            font-size: 0.8rem; 
            text-transform: uppercase; 
            letter-spacing: 1px; 
            padding: 0 1.5rem; 
            margin-bottom: 1rem; 
            opacity: 0.7; 
        }
        
        .menu-item { 
            display: flex; 
            align-items: center; 
            padding: 0.75rem 1.5rem; 
            color: white; 
            text-decoration: none; 
            transition: all 0.3s ease; 
            border-left: 3px solid transparent; 
        }
        
        .menu-item:hover { 
            background: rgba(255,255,255,0.1); 
            border-left-color: rgba(255,255,255,0.5); 
            color: white; 
        }
        
        .menu-item.active { 
            background: rgba(255,255,255,0.15); 
            border-left-color: white; 
        }
        
        .menu-item i { 
            width: 20px; 
            margin-right: 0.75rem; 
            font-size: 1.1rem; 
        }
        
        .main-content { 
            flex: 1; 
            margin-left: 260px; 
            padding: 2rem; 
        }
        
        .top-bar { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 2rem; 
            padding-bottom: 1rem; 
            border-bottom: 1px solid #e9ecef; 
        }
        
        .user-profile { 
            display: flex; 
            align-items: center; 
            gap: 1rem; 
        }
        
        .profile-avatar { 
            width: 45px; 
            height: 45px; 
            background: #28a745; 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            color: white; 
            font-weight: bold; 
            font-size: 1.2rem; 
        }
        
        .profile-info h4 { 
            margin-bottom: 0.25rem; 
            color: #2c3e50; 
        }
        
        .profile-info p { 
            color: #6c757d; 
            font-size: 0.9rem; 
        }
        
        .section { 
            background: white; 
            padding: 1.5rem; 
            border-radius: 12px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.08); 
            margin-bottom: 2rem; 
        }
        
        .section-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 1.5rem; 
            padding-bottom: 1rem; 
            border-bottom: 2px solid #f8f9fa; 
        }
        
        .section-header h2 { 
            color: #2c3e50; 
            font-size: 1.5rem; 
        }
        
        .table-responsive { 
            overflow-x: auto; 
        }
        
        .data-table { 
            width: 100%; 
            border-collapse: collapse; 
        }
        
        .data-table th, .data-table td { 
            padding: 1rem; 
            text-align: left; 
            border-bottom: 1px solid #f8f9fa; 
        }
        
        .data-table th { 
            background: #f8f9fa; 
            font-weight: 600; 
            color: #2c3e50; 
        }
        
        .data-table tr:hover { 
            background: #f8f9fa; 
        }
        
        .form-group { 
            margin-bottom: 1rem; 
        }
        
        .form-control { 
            width: 100%; 
            padding: 0.75rem 1rem; 
            border: 2px solid #e9ecef; 
            border-radius: 8px; 
            font-size: 1rem; 
            transition: border-color 0.3s ease; 
        }
        
        .form-control:focus { 
            outline: none; 
            border-color: #28a745; 
        }
        
        .btn { 
            padding: 0.75rem 1.5rem; 
            border: none; 
            border-radius: 8px; 
            font-size: 1rem; 
            cursor: pointer; 
            transition: all 0.3s ease; 
            text-decoration: none; 
            display: inline-flex; 
            align-items: center; 
            gap: 0.5rem; 
        }
        
        .btn-primary { 
            background: #28a745; 
            color: white; 
        }
        
        .btn-primary:hover { 
            background: #218838; 
            transform: translateY(-2px); 
        }
        
        .btn-sm { 
            padding: 0.4rem 0.8rem; 
            font-size: 0.875rem; 
            border-radius: 6px; 
        }
        
        .btn-info { 
            background: #17a2b8; 
            color: white; 
        }
        
        .btn-info:hover { 
            background: #138496; 
        }
        
        .btn-success { 
            background: #28a745; 
            color: white; 
        }
        
        .btn-success:hover { 
            background: #218838; 
        }
        
        .btn-danger { 
            background: #dc3545; 
            color: white; 
        }
        
        .btn-danger:hover { 
            background: #c82333; 
        }
        
        .action-btns { 
            display: flex; 
            gap: 0.4rem; 
        }
        
        .badge { 
            padding: 0.25rem 0.75rem; 
            border-radius: 50px; 
            font-size: 0.8rem; 
            font-weight: 600; 
        }
        
        .badge-success { 
            background: #d4edda; 
            color: #155724; 
        }
        
        .badge-info { 
            background: #d1ecf1; 
            color: #0c5460; 
        }
        
        .badge-warning { 
            background: #fff3cd; 
            color: #856404; 
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(5px);
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            padding: 0;
            max-width: 600px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: 2px solid #28a745;
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 10px 10px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-header .close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background 0.3s ease;
        }

        .modal-header .close:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .modal-body {
            padding: 2rem;
            max-height: 70vh;
            overflow-y: auto;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            border-top: 1px solid #e9ecef;
        }
        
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

        .notification.show {
            transform: translateX(0);
            opacity: 1;
        }

        .notification.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border-left: 4px solid #1e7e34;
        }

        .notification.error {
            background: linear-gradient(135deg, #dc3545 0%, #e35d6a 100%);
            border-left: 4px solid #c82333;
        }

        .notification i {
            font-size: 1.2rem;
        }
        
        /* Additional styles for capacity indicators */
        .capacity-bar {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            margin: 0.5rem 0;
            overflow: hidden;
        }
        
        .capacity-fill {
            height: 100%;
            background: linear-gradient(90deg, #28a745, #20c997);
            border-radius: 4px;
            transition: width 0.3s ease;
        }
        
        .capacity-info {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            color: #6c757d;
        }
        
        .capacity-warning {
            background: linear-gradient(90deg, #ffc107, #ffb300);
        }
        
        .capacity-danger {
            background: linear-gradient(90deg, #dc3545, #e35d6a);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .stat-item {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 0.25rem;
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
        }
        
        @media (max-width: 768px) { 
            .sidebar { 
                width: 100%; 
                height: auto; 
                position: relative; 
            } 
            
            .main-content { 
                margin-left: 0; 
            } 
            
            .action-btns { 
                flex-direction: column; 
            }
            
            .notification {
                left: 20px;
                right: 20px;
                transform: translateY(-100px);
            }

            .notification.show {
                transform: translateY(0);
            }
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
            <h1>Class Management</h1>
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

        <!-- Capacity Overview -->
        <div class="stats-grid">
            <div class="stat-item">
                <div class="stat-value"><?php echo $class_count; ?></div>
                <div class="stat-label">Total Classes</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?php echo $total_students; ?></div>
                <div class="stat-label">Active Students</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?php echo $MAX_STUDENTS_PER_CLASS; ?></div>
                <div class="stat-label">Max per Class</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?php echo $utilization_percentage; ?>%</div>
                <div class="stat-label">Capacity Used</div>
            </div>
        </div>

        <!-- Capacity Bar -->
        <div class="section">
            <h3 style="margin-bottom: 1rem; color: #2c3e50;">
                <i class="fas fa-chart-bar"></i> Class Capacity Overview
            </h3>
            <div class="capacity-bar">
                <div class="capacity-fill <?php 
                    echo $utilization_percentage >= 90 ? 'capacity-danger' : 
                         ($utilization_percentage >= 75 ? 'capacity-warning' : ''); 
                ?>" style="width: <?php echo $utilization_percentage; ?>%"></div>
            </div>
            <div class="capacity-info">
                <span><?php echo $total_students; ?> / <?php echo $total_capacity; ?> students</span>
                <span><?php echo $utilization_percentage; ?>% capacity</span>
            </div>
            <?php if ($utilization_percentage >= 90): ?>
                <p style="color: #dc3545; font-size: 0.9rem; margin-top: 0.5rem;">
                    <i class="fas fa-exclamation-triangle"></i> 
                    High capacity! Please contact administrator to create more classes.
                </p>
            <?php elseif ($utilization_percentage >= 75): ?>
                <p style="color: #ffc107; font-size: 0.9rem; margin-top: 0.5rem;">
                    <i class="fas fa-info-circle"></i> 
                    Approaching capacity limit.
                </p>
            <?php endif; ?>
        </div>

        <!-- Classes Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-school"></i> Class Management</h2>
                <span class="badge badge-success"><?php echo $class_count; ?> classes</span>
            </div>
            
            <!-- Staff Permissions Note -->
            <div style="background: #e9ecef; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid #28a745;">
                <p style="color: #6c757d; margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Staff Permissions:</strong> You can assign teachers to classes and manage student assignments. Class creation and deletion require administrator access.
                </p>
            </div>

            <!-- Classes List -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Class Name</th>
                            <th>Teacher</th>
                            <th>Students</th>
                            <th>Capacity</th>
                            <th>Academic Year</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classes as $class): 
                            $class_utilization = $class['student_count'] > 0 ? min(100, round(($class['student_count'] / $MAX_STUDENTS_PER_CLASS) * 100)) : 0;
                            $capacity_class = $class_utilization >= 90 ? 'capacity-danger' : ($class_utilization >= 75 ? 'capacity-warning' : '');
                        ?>
                        <tr>
                            <td><?php echo $class['class_id']; ?></td>
                            <td>
                                <strong style="color: #28a745;"><?php echo htmlspecialchars($class['class_name']); ?></strong>
                            </td>
                            <td>
                                <?php if ($class['teacher_firstname']): ?>
                                    <?php echo htmlspecialchars($class['teacher_firstname'] . ' ' . $class['teacher_lastname']); ?>
                                <?php else: ?>
                                    <span style="color: #6c757d; font-style: italic;">Not Assigned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-info"><?php echo $class['student_count']; ?> students</span>
                            </td>
                            <td>
                                <div style="min-width: 100px;">
                                    <div class="capacity-bar">
                                        <div class="capacity-fill <?php echo $capacity_class; ?>" style="width: <?php echo $class_utilization; ?>%"></div>
                                    </div>
                                    <div class="capacity-info">
                                        <span><?php echo $class_utilization; ?>%</span>
                                        <span><?php echo $class['student_count']; ?>/<?php echo $MAX_STUDENTS_PER_CLASS; ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo $class['academic_year']; ?></td>
                            <td>
                                <div class="action-btns">
                                    <a href="class_details.php?id=<?php echo $class['class_id']; ?>" class="btn btn-success btn-sm" title="View Class">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <button class="btn btn-info btn-sm" onclick="openAssignModal(<?php echo $class['class_id']; ?>, '<?php echo htmlspecialchars($class['class_name']); ?>')" title="Assign Teacher">
                                        <i class="fas fa-link"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Assign Teacher Modal -->
    <div id="assignModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-link"></i> Assign Teacher</h3>
                <button class="close" onclick="closeAssignModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="class_id" id="assign_class_id">
                <div class="modal-body">
                    <p>Assign a teacher to: <strong id="assign_class_name"></strong></p>
                    <div class="form-group">
                        <select name="teacher_id" class="form-control" required>
                            <option value="">Select Teacher</option>
                            <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['teacher_id']; ?>">
                                <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeAssignModal()">Cancel</button>
                    <button type="submit" name="assign_class" class="btn btn-primary">
                        <i class="fas fa-link"></i> Assign Teacher
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Notification
        document.addEventListener('DOMContentLoaded', function() {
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
        });

        // Modal Functions
        function openAssignModal(classId, className) {
            document.getElementById('assign_class_id').value = classId;
            document.getElementById('assign_class_name').textContent = className;
            document.getElementById('assignModal').style.display = 'flex';
        }

        function closeAssignModal() {
            document.getElementById('assignModal').style.display = 'none';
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
    </script>
</body>
</html>