<?php
// admin/edit_class.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$class_id = $_GET['id'] ?? 0;

// Get class data
$class = $db->getSingle("
    SELECT c.*, t.teacher_firstname, t.teacher_lastname 
    FROM class c 
    LEFT JOIN teacher t ON c.teacher_id = t.teacher_id 
    WHERE c.class_id = ?
", [$class_id]);

if (!$class || !is_array($class)) {
    header('Location: classes.php');
    exit;
}

// Get all teachers for dropdown
$teachers = $db->getAll("SELECT teacher_id, teacher_firstname, teacher_lastname FROM teacher ORDER BY teacher_lastname, teacher_firstname");

// Get student count
$student_count_result = $db->getSingle("
    SELECT COUNT(*) as count 
    FROM class_student 
    WHERE class_id = ? AND status = 'Active'
", [$class_id]);

// Safely handle the result
$student_count = 0;
if ($student_count_result && is_array($student_count_result)) {
    $student_count = $student_count_result['count'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_name = $_POST['class_name'];
    $class_description = $_POST['class_description'] ?? null;
    $academic_year = $_POST['academic_year'] ?? null;
    $teacher_id = $_POST['teacher_id'] ?: null;
    
    // Update class
    $db->update("
        UPDATE class 
        SET class_name = ?, class_description = ?, teacher_id = ?, academic_year = ?
        WHERE class_id = ?
    ", [$class_name, $class_description, $teacher_id, $academic_year, $class_id]);
    
    header('Location: classes.php');
    exit;
}

$current_user = [
    'name' => $_SESSION['name'],
    'role' => $_SESSION['role'],
    'username' => $_SESSION['username']
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Class - Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles */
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
        
        /* Main Content */
        .main-content { flex: 1; margin-left: 260px; padding: 2rem; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #e9ecef; }
        .user-profile { display: flex; align-items: center; gap: 1rem; }
        .profile-avatar { width: 45px; height: 45px; background: #667eea; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Form Styles */
        .form-container { max-width: 800px; margin: 0 auto; }
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .form-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .form-header h1 { color: #2c3e50; font-size: 1.8rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem; }
        .form-group { margin-bottom: 1.5rem; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #667eea; }
        .form-select { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; background: white; cursor: pointer; transition: border-color 0.3s ease; }
        .form-select:focus { outline: none; border-color: #667eea; }
        
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5a6fd8; transform: translateY(-2px); }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #5a6268; }
        
        .form-actions { display: flex; gap: 1rem; margin-top: 2rem; padding-top: 1.5rem; border-top: 2px solid #f8f9fa; }
        
        .class-info { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .class-info h3 { color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
        .info-item { display: flex; flex-direction: column; }
        .info-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; margin-bottom: 0.25rem; }
        .info-value { color: #2c3e50; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .form-grid { grid-template-columns: 1fr; }
            .form-actions { flex-direction: column; }
            .info-grid { grid-template-columns: 1fr; }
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
            <h1>Edit Class</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['username'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['username']); ?></h4>
                    <p>Administrator</p>
                </div>
            </div>
        </div>

        <div class="form-container">
            <div class="card">
                <!-- Class Information -->
                <div class="class-info">
                    <h3><i class="fas fa-info-circle"></i> Class Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Current Teacher</span>
                            <span class="info-value">
                                <?php 
                                if ($class && isset($class['teacher_firstname']) && !empty($class['teacher_firstname'])) {
                                    echo htmlspecialchars($class['teacher_firstname'] . ' ' . $class['teacher_lastname']);
                                } else {
                                    echo 'Not assigned';
                                }
                                ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Class ID</span>
                            <span class="info-value"><?php echo $class['class_id']; ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Students Enrolled</span>
                            <span class="info-value"><?php echo $student_count; ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Academic Year</span>
                            <span class="info-value">
                                <?php 
                                if ($class && isset($class['academic_year']) && !empty($class['academic_year'])) {
                                    echo htmlspecialchars($class['academic_year']);
                                } else {
                                    echo 'Not set';
                                }
                                ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="form-header">
                    <h1><i class="fas fa-edit"></i> Edit Class Details</h1>
                </div>
                
                <form method="POST">
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label for="class_name" class="form-label">Class Name *</label>
                            <input type="text" class="form-control" id="class_name" name="class_name" 
                                   value="<?php echo htmlspecialchars($class['class_name']); ?>" required>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="class_description" class="form-label">Class Description</label>
                            <textarea class="form-control" id="class_description" name="class_description" 
                                      rows="3" placeholder="Enter class description..."><?php echo htmlspecialchars($class['class_description'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="academic_year" class="form-label">Academic Year *</label>
                            <input type="text" class="form-control" id="academic_year" name="academic_year" 
                                   value="<?php echo htmlspecialchars($class['academic_year'] ?? '2024-2025'); ?>" 
                                   placeholder="e.g., 2024-2025" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="teacher_id" class="form-label">Assign Teacher</label>
                            <select class="form-select" id="teacher_id" name="teacher_id">
                                <option value="">No Teacher Assigned</option>
                                <?php foreach ($teachers as $teacher): ?>
                                    <option value="<?php echo $teacher['teacher_id']; ?>" 
                                        <?php echo $class['teacher_id'] == $teacher['teacher_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Class
                        </button>
                        <a href="classes.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            let isValid = true;
            const requiredFields = this.querySelectorAll('[required]');
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.style.borderColor = '#dc3545';
                } else {
                    field.style.borderColor = '#e9ecef';
                }
            });

            if (!isValid) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });

        // Real-time validation
        const formElements = document.querySelectorAll('input, select');
        formElements.forEach(element => {
            element.addEventListener('input', function() {
                if (this.value.trim()) {
                    this.style.borderColor = '#e9ecef';
                }
            });
        });
    </script>
</body>
</html>