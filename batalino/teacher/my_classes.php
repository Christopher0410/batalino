<?php
// teacher/my_classes.php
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

// Get classes taught by this teacher with student counts
$classes = $db->getAll("
    SELECT c.class_id, c.class_name, c.class_description, c.academic_year,
           COUNT(cs.student_id) as student_count
    FROM class c
    LEFT JOIN class_student cs ON c.class_id = cs.class_id AND cs.status = 'Active'
    WHERE c.teacher_id = ?
    GROUP BY c.class_id, c.class_name, c.class_description, c.academic_year
    ORDER BY c.academic_year DESC, c.class_name
", [$current_user['id']]);

// Get selected class details
$selected_class_id = $_GET['class_id'] ?? ($classes[0]['class_id'] ?? 0);
$selected_class = null;
$class_students = [];
$class_schedule = [];

if ($selected_class_id) {
    // Get class details
    $selected_class = $db->getSingle("
        SELECT * FROM class WHERE class_id = ?
    ", [$selected_class_id]);
    
    // Get students in this class
    $class_students = $db->getAll("
        SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname,
               s.birthday, s.gender, p.parent_firstname, p.parent_lastname, p.contact as parent_contact
        FROM student s
        INNER JOIN class_student cs ON s.student_id = cs.student_id
        INNER JOIN parent p ON s.parent_id = p.parent_id
        WHERE cs.class_id = ? AND cs.status = 'Active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$selected_class_id]);
    
    // Get class schedule
    $class_schedule = $db->getAll("
        SELECT schedule_time, day_of_week, duration_minutes
        FROM schedule
        WHERE class_id = ?
        ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
                 schedule_time
    ", [$selected_class_id]);
}

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Classes - Teacher Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme (Updated) */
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
        .profile-avatar { width: 45px; height: 45px; background: #3498db; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Classes Grid */
        .classes-container { display: grid; grid-template-columns: 300px 1fr; gap: 2rem; }
        
        .classes-sidebar { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); height: fit-content; }
        .classes-sidebar h3 { margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem; }
        
        .class-list { display: flex; flex-direction: column; gap: 0.75rem; }
        .class-item { padding: 1rem; border: 2px solid #e9ecef; border-radius: 8px; text-decoration: none; color: inherit; transition: all 0.3s ease; }
        .class-item:hover { border-color: #3498db; transform: translateX(5px); }
        .class-item.active { border-color: #3498db; background: #e8f4fd; }
        .class-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.25rem; }
        .class-details { color: #6c757d; font-size: 0.9rem; display: flex; justify-content: between; }
        
        /* Class Details */
        .class-details-container { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .section-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .section-header h2 { color: #2c3e50; display: flex; align-items: center; gap: 0.75rem; }
        
        .class-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-bottom: 2rem; }
        .info-card { background: #f8f9fa; padding: 1.5rem; border-radius: 8px; }
        .info-card h4 { color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .info-item { margin-bottom: 0.75rem; }
        .info-label { font-weight: 600; color: #6c757d; font-size: 0.9rem; }
        .info-value { color: #2c3e50; }
        
        /* Students List */
        .students-section { margin-bottom: 2rem; }
        .students-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; }
        .student-card { background: #f8f9fa; padding: 1rem; border-radius: 8px; border-left: 3px solid #3498db; }
        .student-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.5rem; }
        .student-details { color: #6c757d; font-size: 0.9rem; }
        
        /* Schedule */
        .schedule-list { display: grid; gap: 1rem; }
        .schedule-item { display: flex; justify-content: space-between; align-items: center; padding: 1rem; background: #f8f9fa; border-radius: 8px; }
        .schedule-day { font-weight: 600; color: #2c3e50; }
        .schedule-time { background: #3498db; color: white; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 600; }
        
        .no-data { text-align: center; padding: 3rem; color: #6c757d; }
        .no-data i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        .stats-badge { background: #3498db; color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .classes-container { grid-template-columns: 1fr; }
            .class-info-grid { grid-template-columns: 1fr; }
            .students-grid { grid-template-columns: 1fr; }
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
                <a href="view_attendance.php" class="menu-item">
                    <i class="fas fa-chart-bar"></i>
                    <span>View Attendance</span>
                </a>
                <a href="my_schedule.php" class="menu-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>My Schedule</span>
                </a>
                <a href="my_classes.php" class="menu-item active">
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
            <h1>My Classes</h1>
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

        <div class="classes-container">
            <!-- Classes Sidebar -->
            <div class="classes-sidebar">
                <h3><i class="fas fa-school"></i> My Classes</h3>
                
                <?php if (!empty($classes)): ?>
                    <div class="class-list">
                        <?php foreach ($classes as $class): ?>
                            <a href="?class_id=<?php echo $class['class_id']; ?>" 
                               class="class-item <?php echo $selected_class_id == $class['class_id'] ? 'active' : ''; ?>">
                                <div class="class-name"><?php echo htmlspecialchars($class['class_name']); ?></div>
                                <div class="class-details">
                                    <span><?php echo htmlspecialchars($class['academic_year']); ?></span>
                                    <span class="stats-badge"><?php echo $class['student_count']; ?> students</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data" style="padding: 1rem;">
                        <i class="fas fa-school"></i>
                        <p>No classes assigned</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Class Details -->
            <div class="class-details-container">
                <?php if ($selected_class): ?>
                    <div class="section-header">
                        <h2><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($selected_class['class_name']); ?></h2>
                    </div>

                    <!-- Class Information -->
                    <div class="class-info-grid">
                        <div class="info-card">
                            <h4><i class="fas fa-info-circle"></i> Class Information</h4>
                            <div class="info-item">
                                <div class="info-label">Class Name</div>
                                <div class="info-value"><?php echo htmlspecialchars($selected_class['class_name']); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Description</div>
                                <div class="info-value"><?php echo htmlspecialchars($selected_class['class_description'] ?? 'No description provided'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Academic Year</div>
                                <div class="info-value"><?php echo htmlspecialchars($selected_class['academic_year']); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Total Students</div>
                                <div class="info-value"><?php echo count($class_students); ?> students</div>
                            </div>
                        </div>

                        <!-- Class Schedule -->
                        <div class="info-card">
                            <h4><i class="fas fa-calendar-alt"></i> Class Schedule</h4>
                            <?php if (!empty($class_schedule)): ?>
                                <div class="schedule-list">
                                    <?php foreach ($class_schedule as $schedule): ?>
                                        <div class="schedule-item">
                                            <div class="schedule-day">
                                                <i class="fas fa-calendar-day"></i>
                                                <?php echo $schedule['day_of_week']; ?>
                                            </div>
                                            <div class="schedule-time">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('g:i A', strtotime($schedule['schedule_time'])); ?>
                                                (<?php echo $schedule['duration_minutes']; ?> mins)
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p style="color: #6c757d; font-style: italic;">No schedule set for this class.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Students Section -->
                    <div class="students-section">
                        <h3 style="margin-bottom: 1rem; color: #2c3e50; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-user-graduate"></i> Enrolled Students (<?php echo count($class_students); ?>)
                        </h3>
                        
                        <?php if (!empty($class_students)): ?>
                            <div class="students-grid">
                                <?php foreach ($class_students as $student): ?>
                                    <div class="student-card">
                                        <div class="student-name">
                                            <?php echo htmlspecialchars($student['student_firstname'] . ' ' . $student['student_lastname']); ?>
                                        </div>
                                        <div class="student-details">
                                            <div><i class="fas fa-<?php echo strtolower($student['gender']); ?>"></i> <?php echo $student['gender']; ?></div>
                                            <div><i class="fas fa-birthday-cake"></i> Age: <?php echo calculateAge($student['birthday']); ?></div>
                                            <div><i class="fas fa-user-friends"></i> Parent: <?php echo htmlspecialchars($student['parent_firstname'] . ' ' . $student['parent_lastname']); ?></div>
                                            <?php if ($student['parent_contact']): ?>
                                                <div><i class="fas fa-phone"></i> <?php echo htmlspecialchars($student['parent_contact']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="no-data" style="padding: 2rem;">
                                <i class="fas fa-user-slash"></i>
                                <h3>No Students Enrolled</h3>
                                <p>There are no students currently enrolled in this class.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-school"></i>
                        <h3>Select a Class</h3>
                        <p>Please select a class from the sidebar to view details.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Add some interactivity
        document.addEventListener('DOMContentLoaded', function() {
            const classItems = document.querySelectorAll('.class-item');
            classItems.forEach(item => {
                item.addEventListener('click', function() {
                    classItems.forEach(i => i.classList.remove('active'));
                    this.classList.add('active');
                });
            });
            
            // Auto-refresh the page every 30 seconds to check for updates
            setTimeout(() => {
                window.location.reload();
            }, 30000);
        });
    </script>
</body>
</html>