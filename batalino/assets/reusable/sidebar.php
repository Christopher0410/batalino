<?php
// sidebar.php - Reusable Sidebar Component
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-header">
        <h2>Staff Dashboard</h2>
        <p>School Management System</p>
    </div>
    <div class="sidebar-menu">
        <div class="menu-section">
            <h3>Navigation</h3>
            <a href="dashboard.php" class="menu-item <?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
        </div>
        
        <div class="menu-section">
            <h3>Management</h3>
            <a href="enrollments.php" class="menu-item <?php echo $current_page === 'enrollments.php' ? 'active' : ''; ?>">
                <i class="fas fa-file-alt"></i>
                <span>Enrollments</span>
            </a>
            <a href="students.php" class="menu-item <?php echo $current_page === 'students.php' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i>
                <span>Students</span>
            </a>
            <a href="teachers.php" class="menu-item <?php echo $current_page === 'teachers.php' ? 'active' : ''; ?>">
                <i class="fas fa-chalkboard-teacher"></i>
                <span>Teachers</span>
            </a>
            <a href="classes.php" class="menu-item <?php echo $current_page === 'classes.php' ? 'active' : ''; ?>">
                <i class="fas fa-school"></i>
                <span>Classes</span>
            </a>
            <a href="attendance.php" class="menu-item <?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>">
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