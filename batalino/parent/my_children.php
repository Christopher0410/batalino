<?php
// parent/my_children.php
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

// Get parent's children with detailed information
$children = $db->getAll("
    SELECT s.student_id, s.student_firstname, s.student_middlename, s.student_lastname,
           s.birthday, s.gender, s.address, s.created_at
    FROM student s
    WHERE s.parent_id = ?
    ORDER BY s.student_firstname, s.student_lastname
", [$current_user['id']]);

// Get selected child (default to first child)
$selected_child_id = isset($_GET['child_id']) ? intval($_GET['child_id']) : ($children[0]['student_id'] ?? null);
$selected_child = null;
$selected_child_classes = [];
$selected_child_attendance = [];

if ($selected_child_id) {
    // Get selected child details
    foreach ($children as $child) {
        if ($child['student_id'] == $selected_child_id) {
            $selected_child = $child;
            break;
        }
    }
    
    if ($selected_child) {
        // Get classes and teachers for selected child
        $selected_child_classes = $db->getAll("
            SELECT c.class_id, c.class_name, c.class_description, c.academic_year,
                   t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                   t.contact as teacher_contact
            FROM class_student cs
            INNER JOIN class c ON cs.class_id = c.class_id
            LEFT JOIN teacher t ON c.teacher_id = t.teacher_id
            WHERE cs.student_id = ? AND cs.status = 'Active'
            ORDER BY c.class_name
        ", [$selected_child_id]);
        
        // Get attendance summary for selected child
        $selected_child_attendance = $db->getSingle("
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
                SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days,
                SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as excused_days
            FROM attendance 
            WHERE student_id = ?
        ", [$selected_child_id]);
    }
}

// Function to calculate age from birthday
function calculateAge($birthday) {
    if (empty($birthday)) return 'Unknown';
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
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
    <title>My Children - Parent Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles - Green Theme */
        .sidebar { width: 260px; background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%); color: white; padding: 0; position: fixed; height: 100vh; overflow-y: auto; }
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
        
        /* Child Selection */
        .child-selection { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; }
        .child-tab { 
            background: white; 
            padding: 1rem 1.5rem; 
            border-radius: 8px; 
            cursor: pointer; 
            transition: all 0.3s ease; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.05); 
            border: 2px solid transparent;
            min-width: 200px;
        }
        .child-tab:hover { border-color: #27ae60; }
        .child-tab.active { 
            border-color: #27ae60; 
            background: #e8f5e8; 
            box-shadow: 0 4px 8px rgba(39, 174, 96, 0.2);
        }
        .child-tab-name { font-weight: 600; color: #2c3e50; font-size: 1.1rem; }
        .child-tab-details { color: #6c757d; font-size: 0.85rem; margin-top: 0.25rem; }
        
        /* Student Profile Section */
        .student-profile { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .student-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; }
        .student-name { font-size: 1.8rem; color: #2c3e50; font-weight: 700; }
        .attendance-badge { 
            background: #27ae60; 
            color: white; 
            padding: 8px 16px; 
            border-radius: 20px; 
            font-weight: 600; 
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .student-details-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); 
            gap: 1.5rem; 
        }
        .detail-item { display: flex; flex-direction: column; }
        .detail-label { 
            font-weight: 600; 
            color: #6c757d; 
            font-size: 0.85rem; 
            margin-bottom: 0.5rem; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
        }
        .detail-value { color: #2c3e50; font-size: 1rem; }
        
        /* Attendance Summary Section */
        .attendance-summary { 
            background: white; 
            padding: 2rem; 
            border-radius: 12px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.08); 
            margin-bottom: 2rem; 
        }
        .section-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 2rem; 
            padding-bottom: 1rem; 
            border-bottom: 2px solid #f8f9fa; 
        }
        .section-header h2 { 
            color: #2c3e50; 
            font-size: 1.5rem; 
            display: flex; 
            align-items: center; 
            gap: 0.75rem; 
        }
        
        .attendance-table { 
            width: 100%; 
            border-collapse: collapse; 
        }
        .attendance-table th, .attendance-table td { 
            padding: 1rem; 
            text-align: center; 
            border-bottom: 1px solid #e9ecef; 
        }
        .attendance-table th { 
            background: #f8f9fa; 
            color: #2c3e50; 
            font-weight: 600; 
        }
        .attendance-table .highlight { 
            font-weight: 700; 
            color: #27ae60; 
            font-size: 1.1rem; 
        }
        
        /* Current Classes Section */
        .current-classes { 
            background: white; 
            padding: 2rem; 
            border-radius: 12px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.08); 
        }
        .classes-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); 
            gap: 1.5rem; 
        }
        .class-card { 
            background: #f8f9fa; 
            border-radius: 8px; 
            padding: 1.5rem; 
            border-left: 4px solid #27ae60; 
            transition: transform 0.3s ease, box-shadow 0.3s ease; 
        }
        .class-card:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 5px 15px rgba(0,0,0,0.1); 
        }
        .class-name { 
            font-weight: 600; 
            color: #2c3e50; 
            margin-bottom: 0.5rem; 
            font-size: 1.1rem; 
        }
        .class-teacher { 
            color: #6c757d; 
            font-size: 0.9rem; 
            margin-bottom: 1rem; 
        }
        .class-schedule { 
            display: flex; 
            justify-content: space-between; 
            font-size: 0.85rem; 
            color: #6c757d; 
            background: white; 
            padding: 0.75rem; 
            border-radius: 6px; 
        }
        
        .no-children { 
            text-align: center; 
            padding: 4rem; 
            color: #6c757d; 
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        .no-children i { 
            font-size: 5rem; 
            margin-bottom: 1.5rem; 
            color: #bdc3c7; 
        }
        
        .no-data { 
            text-align: center; 
            padding: 2rem; 
            color: #6c757d; 
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .student-details-grid { grid-template-columns: 1fr; }
            .classes-grid { grid-template-columns: 1fr; }
            .child-selection { flex-direction: column; }
            .student-header { flex-direction: column; align-items: flex-start; gap: 1rem; }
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
                <a href="my_children.php" class="menu-item active">
                    <i class="fas fa-child"></i>
                    <span>My Children</span>
                </a>
                <a href="attendance.php" class="menu-item">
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
            <h1>My Children</h1>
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

        <?php if (!empty($children)): ?>
            <!-- Child Selection Tabs -->
            <div class="child-selection">
                <?php foreach ($children as $child): ?>
                    <div class="child-tab <?php echo $child['student_id'] == $selected_child_id ? 'active' : ''; ?>" 
                         onclick="window.location.href='?child_id=<?php echo $child['student_id']; ?>'">
                        <div class="child-tab-name">
                            <?php echo htmlspecialchars($child['student_firstname'] . ' ' . $child['student_lastname']); ?>
                        </div>
                        <div class="child-tab-details">
                            <?php echo htmlspecialchars($child['gender']); ?> • Age: <?php echo calculateAge($child['birthday']); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Selected Child Details -->
            <?php if ($selected_child): ?>
                <!-- Student Profile Section -->
                <div class="student-profile">
                    <div class="student-header">
                        <div class="student-name">
                            <?php echo htmlspecialchars($selected_child['student_firstname'] . ' ' . $selected_child['student_lastname']); ?>
                        </div>
                        <?php if ($selected_child_attendance && $selected_child_attendance['total_days'] > 0): ?>
                            <div class="attendance-badge">
                                <i class="fas fa-chart-line"></i>
                                <?php echo calculateAttendancePercentage($selected_child_attendance); ?>% Attendance
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="student-details-grid">
                        <div class="detail-item">
                            <div class="detail-label">Student ID</div>
                            <div class="detail-value">#<?php echo $selected_child['student_id']; ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Birthday</div>
                            <div class="detail-value">
                                <?php echo $selected_child['birthday'] ? date('F j, Y', strtotime($selected_child['birthday'])) : 'Not set'; ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Gender</div>
                            <div class="detail-value"><?php echo htmlspecialchars($selected_child['gender']); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Enrolled Since</div>
                            <div class="detail-value">
                                <?php echo date('F Y', strtotime($selected_child['created_at'])); ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Age</div>
                            <div class="detail-value"><?php echo calculateAge($selected_child['birthday']); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Address</div>
                            <div class="detail-value"><?php echo htmlspecialchars($selected_child['address']); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Attendance Summary Section -->
                <div class="attendance-summary">
                    <div class="section-header">
                        <h2><i class="fas fa-calendar-alt"></i> Attendance Summary</h2>
                    </div>
                    
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th>Total Days</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Excused</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="highlight">
                                    <?php echo $selected_child_attendance ? $selected_child_attendance['total_days'] : '0'; ?>
                                </td>
                                <td class="highlight">
                                    <?php echo $selected_child_attendance ? $selected_child_attendance['present_days'] : '0'; ?>
                                </td>
                                <td class="highlight">
                                    <?php echo $selected_child_attendance ? $selected_child_attendance['absent_days'] : '0'; ?>
                                </td>
                                <td class="highlight">
                                    <?php echo $selected_child_attendance ? $selected_child_attendance['late_days'] : '0'; ?>
                                </td>
                                <td class="highlight">
                                    <?php echo $selected_child_attendance ? $selected_child_attendance['excused_days'] : '0'; ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Current Classes Section -->
                <div class="current-classes">
                    <div class="section-header">
                        <h2><i class="fas fa-book"></i> Current Classes</h2>
                    </div>
                    
                    <?php if (!empty($selected_child_classes)): ?>
                        <div class="classes-grid">
                            <?php foreach ($selected_child_classes as $class): ?>
                                <div class="class-card">
                                    <div class="class-name"><?php echo htmlspecialchars($class['class_name']); ?></div>
                                    <div class="class-teacher">
                                        <i class="fas fa-chalkboard-teacher"></i>
                                        <?php echo $class['teacher_firstname'] ? 
                                            htmlspecialchars($class['teacher_firstname'] . ' ' . $class['teacher_lastname']) : 
                                            'No teacher assigned'; ?>
                                    </div>
                                    <div class="class-schedule">
                                        <span>Academic Year: <?php echo htmlspecialchars($class['academic_year']); ?></span>
                                    </div>
                                    <?php if ($class['class_description']): ?>
                                        <div style="margin-top: 1rem; font-size: 0.9rem; color: #6c757d;">
                                            <?php echo htmlspecialchars($class['class_description']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-book" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                            <h3>No Classes Assigned</h3>
                            <p>This student is not currently enrolled in any classes.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="no-children">
                <i class="fas fa-child"></i>
                <h3>No Children Registered</h3>
                <p>You don't have any children registered in the school system yet.</p>
                <p style="margin-top: 1rem;">Please contact the school administration to register your children.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Add interactive features
        document.addEventListener('DOMContentLoaded', function() {
            // Add click animation to class cards
            const classCards = document.querySelectorAll('.class-card');
            classCards.forEach(card => {
                card.addEventListener('click', function() {
                    this.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });
        });
    </script>
</body>
</html>