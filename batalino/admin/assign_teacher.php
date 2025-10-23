<?php
// admin/assign_teacher.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$teacher_id = $_GET['id'] ?? 0;

// Get teacher data
$teacher = $db->getSingle("SELECT * FROM Teacher WHERE teacher_id = ?", [$teacher_id]);

if (!$teacher) {
    header('Location: dashboard.php');
    exit;
}

// Get classes and current assignments
$classes = $db->getAll("SELECT * FROM Class ORDER BY class_name");
$current_assignments = $db->getAll("SELECT * FROM Class WHERE teacher_id = ?", [$teacher_id]);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_ids = $_POST['class_ids'] ?? [];
    
    // Remove teacher from all classes first
    $db->update("UPDATE Class SET teacher_id = NULL WHERE teacher_id = ?", [$teacher_id]);
    
    // Assign to selected classes
    foreach ($class_ids as $class_id) {
        $db->update("UPDATE Class SET teacher_id = ? WHERE class_id = ?", [$teacher_id, $class_id]);
    }
    
    header('Location: teachers.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Teacher - Admin Dashboard</title>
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
        
        .container { max-width: 800px; margin: 0 auto; }
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .teacher-info { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 2rem; border-left: 4px solid #28a745; }
        .form-group { margin-bottom: 1.5rem; }
        .checkbox-group { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
        .checkbox-item { display: flex; align-items: center; gap: 0.5rem; padding: 0.5rem; background: #f8f9fa; border-radius: 6px; transition: background-color 0.3s ease; }
        .checkbox-item:hover { background: #e9ecef; }
        .checkbox-item input[type="checkbox"]:checked + label { color: #28a745; font-weight: 600; }
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #28a745; color: white; }
        .btn-primary:hover { background: #218838; transform: translateY(-2px); }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .checkbox-group { grid-template-columns: 1fr; }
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
                <a href="teachers.php" class="menu-item active">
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
            <h1>Assign Teacher to Classes</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($_SESSION['name'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($_SESSION['name']); ?></h4>
                    <p>Administrator</p>
                </div>
            </div>
        </div>

        <div class="container">
            <div class="card">
                <h1 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-chalkboard-teacher"></i> Assign Teacher to Classes
                </h1>
                
                <div class="teacher-info">
                    <h3 style="color: #28a745; margin-bottom: 0.5rem;">
                        <i class="fas fa-user"></i> <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                    </h3>
                    <p style="color: #6c757d; margin: 0;">
                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($teacher['email']); ?>
                    </p>
                </div>
                
                <form method="POST">
                    <div class="form-group">
                        <label style="font-weight: 600; margin-bottom: 1rem; display: block; color: #2c3e50;">
                            <i class="fas fa-list-check"></i> Select Classes to Assign:
                        </label>
                        <div class="checkbox-group">
                            <?php foreach ($classes as $class): 
                                $is_assigned = $class['teacher_id'] == $teacher_id;
                            ?>
                            <div class="checkbox-item">
                                <input type="checkbox" name="class_ids[]" value="<?php echo $class['class_id']; ?>" 
                                       id="class_<?php echo $class['class_id']; ?>" 
                                       <?php echo $is_assigned ? 'checked' : ''; ?>>
                                <label for="class_<?php echo $class['class_id']; ?>" style="cursor: pointer;">
                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                    <?php if ($class['teacher_id'] && !$is_assigned): ?>
                                        <small style="color: #dc3545; display: block; font-size: 0.8rem;">
                                            <i class="fas fa-exclamation-triangle"></i> Currently assigned to another teacher
                                        </small>
                                    <?php endif; ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-link"></i> Assign to Selected Classes
                        </button>
                        <a href="teachers.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>