<?php
// teacher/my_schedule.php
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

// Get teacher's schedule
$schedule = $db->getAll("
    SELECT s.schedule_id, s.schedule_time, s.day_of_week, s.duration_minutes,
           c.class_name, c.class_description, c.academic_year
    FROM schedule s
    INNER JOIN class c ON s.class_id = c.class_id
    WHERE s.teacher_id = ?
    ORDER BY 
        FIELD(s.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
        s.schedule_time
", [$current_user['id']]);

// Group schedule by day
$schedule_by_day = [];
foreach ($schedule as $class) {
    $day = $class['day_of_week'];
    if (!isset($schedule_by_day[$day])) {
        $schedule_by_day[$day] = [];
    }
    $schedule_by_day[$day][] = $class;
}

// Define all days for consistent ordering
$all_days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// Get today's schedule
$today = date('l');
$today_schedule = $schedule_by_day[$today] ?? [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule - Teacher Dashboard</title>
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
        
        /* Today's Schedule */
        .today-schedule { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; border-left: 4px solid #28a745; }
        .section-header { margin-bottom: 1.5rem; }
        .section-header h2 { color: #2c3e50; display: flex; align-items: center; gap: 0.75rem; }
        
        .schedule-list { display: grid; gap: 1rem; }
        .schedule-item { display: flex; justify-content: space-between; align-items: center; padding: 1.5rem; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #28a745; transition: transform 0.3s ease; }
        .schedule-item:hover { transform: translateY(-2px); }
        .schedule-info h4 { color: #2c3e50; margin-bottom: 0.5rem; }
        .schedule-info p { color: #6c757d; margin-bottom: 0.25rem; }
        .schedule-time { background: #28a745; color: white; padding: 0.75rem 1.5rem; border-radius: 20px; font-weight: 600; display: flex; align-items: center; gap: 0.5rem; }
        
        /* Weekly Schedule */
        .weekly-schedule { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        
        .days-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; }
        .day-column { background: #f8f9fa; border-radius: 8px; padding: 1.5rem; transition: transform 0.3s ease; }
        .day-column:hover { transform: translateY(-3px); }
        .day-column.today { background: rgba(40, 167, 69, 0.1); border: 2px solid #28a745; }
        .day-header { margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e9ecef; }
        .day-header h3 { color: #2c3e50; display: flex; align-items: center; gap: 0.5rem; }
        .day-header.today h3 { color: #28a745; }
        
        .class-list { display: flex; flex-direction: column; gap: 1rem; }
        .class-item { background: white; padding: 1rem; border-radius: 6px; border-left: 3px solid #28a745; transition: all 0.3s ease; }
        .class-item:hover { transform: translateX(5px); box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .class-time { font-weight: 600; color: #28a745; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        .class-name { font-weight: 600; color: #2c3e50; margin-bottom: 0.25rem; }
        .class-details { color: #6c757d; font-size: 0.9rem; }
        
        .no-schedule { text-align: center; padding: 2rem; color: #6c757d; }
        .no-schedule i { font-size: 3rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        .current-time { background: #fff3cd; padding: 1rem; border-radius: 8px; margin-top: 1rem; text-align: center; border-left: 3px solid #f39c12; }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; }
            .days-grid { grid-template-columns: 1fr; }
            .schedule-item { flex-direction: column; align-items: flex-start; gap: 1rem; }
            .schedule-time { align-self: flex-end; }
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
                <a href="my_schedule.php" class="menu-item active">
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
            <h1>My Schedule</h1>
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

        <!-- Today's Schedule -->
        <div class="today-schedule">
            <div class="section-header">
                <h2><i class="fas fa-calendar-day"></i> Today's Schedule - <?php echo $today; ?></h2>
            </div>
            
            <?php if (!empty($today_schedule)): ?>
                <div class="schedule-list">
                    <?php foreach ($today_schedule as $class): ?>
                        <div class="schedule-item">
                            <div class="schedule-info">
                                <h4><?php echo htmlspecialchars($class['class_name']); ?></h4>
                                <p><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($class['class_description']); ?></p>
                                <p><i class="fas fa-calendar"></i> Academic Year: <?php echo htmlspecialchars($class['academic_year']); ?></p>
                                <p><i class="fas fa-clock"></i> Duration: <?php echo $class['duration_minutes']; ?> minutes</p>
                            </div>
                            <div class="schedule-time">
                                <i class="fas fa-clock"></i>
                                <?php echo date('g:i A', strtotime($class['schedule_time'])); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="current-time">
                    <i class="fas fa-clock"></i> Current Time: <strong><?php echo date('g:i A'); ?></strong>
                </div>
            <?php else: ?>
                <div class="no-schedule">
                    <i class="fas fa-calendar-times"></i>
                    <h3>No Classes Today</h3>
                    <p>You have no classes scheduled for today. Enjoy your day off!</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Weekly Schedule -->
        <div class="weekly-schedule">
            <div class="section-header">
                <h2><i class="fas fa-calendar-week"></i> Weekly Schedule</h2>
            </div>
            
            <div class="days-grid">
                <?php foreach ($all_days as $day): ?>
                    <div class="day-column <?php echo $day == $today ? 'today' : ''; ?>">
                        <div class="day-header <?php echo $day == $today ? 'today' : ''; ?>">
                            <h3>
                                <i class="fas fa-calendar-day"></i>
                                <?php echo $day; ?>
                                <?php if ($day == $today): ?>
                                    <span style="color: #3498db; font-size: 0.8rem;">(Today)</span>
                                <?php endif; ?>
                            </h3>
                        </div>
                        
                        <div class="class-list">
                            <?php if (isset($schedule_by_day[$day]) && !empty($schedule_by_day[$day])): ?>
                                <?php foreach ($schedule_by_day[$day] as $class): ?>
                                    <div class="class-item">
                                        <div class="class-time">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('g:i A', strtotime($class['schedule_time'])); ?>
                                        </div>
                                        <div class="class-name"><?php echo htmlspecialchars($class['class_name']); ?></div>
                                        <div class="class-details">
                                            <?php echo htmlspecialchars($class['class_description']); ?><br>
                                            Duration: <?php echo $class['duration_minutes']; ?> minutes
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="no-schedule" style="padding: 1rem;">
                                    <i class="fas fa-coffee"></i>
                                    <p>No classes</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script>
        // Update current time every minute
        function updateCurrentTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', { 
                hour: 'numeric', 
                minute: '2-digit',
                hour12: true 
            });
            document.querySelector('.current-time strong').textContent = timeString;
        }
        
        // Update time immediately and then every minute
        updateCurrentTime();
        setInterval(updateCurrentTime, 60000);
        
        // Add some interactivity
        document.addEventListener('DOMContentLoaded', function() {
            const classItems = document.querySelectorAll('.class-item');
            classItems.forEach(item => {
                item.addEventListener('click', function() {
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