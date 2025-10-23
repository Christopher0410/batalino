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

// Handle teacher actions
$notification = null;
$notificationType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_teacher'])) {
        $teacher_firstname = $_POST['teacher_firstname'];
        $teacher_middlename = $_POST['teacher_middlename'];
        $teacher_lastname = $_POST['teacher_lastname'];
        $email = $_POST['email'];
        $contact = $_POST['contact'];
        $username = $_POST['username'];
        $password = password_hash('password123', PASSWORD_DEFAULT);
        
        // Validate contact number
        if (preg_match('/^09[0-9]{9}$/', $contact)) {
            $result = $db->insert("INSERT INTO Teacher (teacher_firstname, teacher_middlename, teacher_lastname, email, contact, username, password, role) VALUES (?, ?, ?, ?, ?, ?, ?, 'teacher')", 
                       [$teacher_firstname, $teacher_middlename, $teacher_lastname, $email, $contact, $username, $password]);
            
            if ($result) {
                $notification = "Teacher created successfully!";
                $notificationType = 'success';
            } else {
                $notification = "Failed to create teacher.";
                $notificationType = 'error';
            }
        } else {
            $notification = "Invalid contact number format. Must be 11 digits starting with 09.";
            $notificationType = 'error';
        }
    }
    
    if (isset($_POST['update_teacher'])) {
        $teacher_id = $_POST['teacher_id'];
        $teacher_firstname = $_POST['teacher_firstname'];
        $teacher_middlename = $_POST['teacher_middlename'];
        $teacher_lastname = $_POST['teacher_lastname'];
        $email = $_POST['email'];
        $contact = $_POST['contact'];
        $username = $_POST['username'];
        
        $result = $db->update("UPDATE Teacher SET teacher_firstname = ?, teacher_middlename = ?, teacher_lastname = ?, email = ?, contact = ?, username = ? WHERE teacher_id = ?",
                   [$teacher_firstname, $teacher_middlename, $teacher_lastname, $email, $contact, $username, $teacher_id]);
        
        if ($result) {
            $notification = "Teacher updated successfully!";
            $notificationType = 'success';
        } else {
            $notification = "Failed to update teacher.";
            $notificationType = 'error';
        }
    }
    
    if (isset($_POST['delete_teacher'])) {
        $teacher_id = $_POST['teacher_id'];
        $result = $db->delete("DELETE FROM Teacher WHERE teacher_id = ?", [$teacher_id]);
        
        if ($result) {
            $notification = "Teacher deleted successfully!";
            $notificationType = 'success';
        } else {
            $notification = "Failed to delete teacher.";
            $notificationType = 'error';
        }
    }
}

// Get teacher data
$teachers = $db->getAll("SELECT * FROM Teacher ORDER BY teacher_lastname, teacher_firstname");
$teacher_count = count($teachers);

// Get teacher statistics - using existing Database methods
$active_teachers = $teacher_count; // Assuming all teachers are active

// Check if created_at column exists and get new teachers this month
try {
    $new_this_month_result = $db->getAll("SELECT COUNT(*) as count FROM Teacher WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
    $new_this_month = $new_this_month_result[0]['count'] ?? 0;
} catch (Exception $e) {
    // If created_at column doesn't exist or there's an error, default to 0
    $new_this_month = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Management - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Include all the CSS styles from staff.php here */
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

        /* Dashboard Cards Style */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .card.teachers {
            border-left-color: #28a745;
        }

        .card.new-teachers {
            border-left-color: #17a2b8;
        }

        .card-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-text h3 {
            font-size: 0.9rem;
            color: #6c757d;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .card-text .number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 0.25rem;
        }

        .card-text .sub-text {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .card-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .card.teachers .card-icon {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }

        .card.new-teachers .card-icon {
            background: rgba(23, 162, 184, 0.1);
            color: #17a2b8;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th,
        .data-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f8f9fa;
        }

        .data-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
            cursor: pointer;
            user-select: none;
            position: relative;
        }

        .data-table th:hover {
            background: #e9ecef;
        }

        .data-table th i {
            margin-left: 0.5rem;
            opacity: 0.5;
        }

        .data-table th.sort-asc i.fa-sort-up,
        .data-table th.sort-desc i.fa-sort-down {
            opacity: 1;
            color: #28a745;
        }

        .data-table tr:hover {
            background: #f8f9fa;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #2c3e50;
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

        .contact-input {
            position: relative;
        }

        .contact-preview {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 0.9rem;
            background: #f8f9fa;
            padding: 0.25rem 0.5rem;
            border-radius: 5px;
            border: 1px solid #e9ecef;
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

        .btn-warning {
            background: #ffc107;
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
        }

        .action-btns {
            display: flex;
            gap: 0.5rem;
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

        /* Filter Inputs */
        .table-filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: #6c757d;
        }

        .filter-input {
            padding: 0.5rem 0.75rem;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            font-size: 0.9rem;
            transition: border-color 0.3s ease;
        }

        .filter-input:focus {
            outline: none;
            border-color: #28a745;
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

            .table-filters {
                grid-template-columns: 1fr;
            }

            .dashboard-cards {
                grid-template-columns: 1fr;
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
            <h1>Teacher Management</h1>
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

        <!-- Teacher Statistics Cards -->
        <div class="dashboard-cards">
            <div class="card teachers">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Total Teachers</h3>
                        <div class="number"><?php echo $teacher_count; ?></div>
                        <div class="sub-text">All teaching staff</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                </div>
            </div>
            
            <div class="card new-teachers">
                <div class="card-content">
                    <div class="card-text">
                        <h3>New This Month</h3>
                        <div class="number"><?php echo $new_this_month; ?></div>
                        <div class="sub-text">Recently added</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Teacher Section -->
        <div class="section">
            <div class="section-header">
                <h2><i class="fas fa-chalkboard-teacher"></i> Teacher Management</h2>
                <div>
                    <button class="btn btn-primary" onclick="openCreateModal()">
                        <i class="fas fa-user-plus"></i> Create Teacher
                    </button>
                </div>
            </div>

            <!-- Table Filters -->
            <div class="table-filters">
                <div class="filter-group">
                    <label for="filter-id">ID</label>
                    <input type="text" id="filter-id" class="filter-input" placeholder="Filter by ID...">
                </div>
                <div class="filter-group">
                    <label for="filter-name">Name</label>
                    <input type="text" id="filter-name" class="filter-input" placeholder="Filter by name...">
                </div>
                <div class="filter-group">
                    <label for="filter-email">Email</label>
                    <input type="text" id="filter-email" class="filter-input" placeholder="Filter by email...">
                </div>
                <div class="filter-group">
                    <label for="filter-username">Username</label>
                    <input type="text" id="filter-username" class="filter-input" placeholder="Filter by username...">
                </div>
            </div>

            <!-- Teachers List -->
            <div class="table-responsive">
                <table class="data-table" id="teacher-table">
                    <thead>
                        <tr>
                            <th data-sort="teacher_id">ID <i class="fas fa-sort"></i></th>
                            <th data-sort="name">Name <i class="fas fa-sort"></i></th>
                            <th data-sort="email">Email <i class="fas fa-sort"></i></th>
                            <th>Contact</th>
                            <th data-sort="username">Username <i class="fas fa-sort"></i></th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers as $teacher): ?>
                        <tr>
                            <td><?php echo $teacher['teacher_id']; ?></td>
                            <td><?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?></td>
                            <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                            <td><?php echo htmlspecialchars($teacher['contact']); ?></td>
                            <td><?php echo htmlspecialchars($teacher['username']); ?></td>
                            <td>
                                <div class="action-btns">
                                    <button class="btn btn-warning btn-sm" onclick="openEditModal(<?php echo $teacher['teacher_id']; ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="openDeleteModal(<?php echo $teacher['teacher_id']; ?>, '<?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <a href="assign_teacher.php?id=<?php echo $teacher['teacher_id']; ?>" class="btn btn-info btn-sm">
                                        <i class="fas fa-link"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Create Teacher Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Create New Teacher</h3>
                <button class="close" onclick="closeCreateModal()">&times;</button>
            </div>
            <form method="POST" onsubmit="return validateTeacherForm(this)">
                <div class="modal-body">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div class="form-group">
                            <input type="text" name="teacher_firstname" class="form-control" placeholder="First Name" required>
                        </div>
                        <div class="form-group">
                            <input type="text" name="teacher_middlename" class="form-control" placeholder="Middle Name">
                        </div>
                        <div class="form-group">
                            <input type="text" name="teacher_lastname" class="form-control" placeholder="Last Name" required>
                        </div>
                        <div class="form-group">
                            <input type="email" name="email" class="form-control" placeholder="Email" required>
                        </div>
                        <div class="form-group">
                            <div class="contact-input">
                                <input type="text" name="contact" class="form-control" placeholder="09XXXXXXXXX" 
                                       maxlength="11" required
                                       oninput="formatContactInput(this)"
                                       onblur="validateContactInput(this)">
                            </div>
                        </div>
                        <div class="form-group">
                            <input type="text" name="username" class="form-control" placeholder="Username" required>
                        </div>
                    </div>
                    <small style="color: #6c757d; margin-top: 1rem; display: block;">
                        <i class="fas fa-info-circle"></i> Default password: password123
                    </small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeCreateModal()">Cancel</button>
                    <button type="submit" name="create_teacher" class="btn btn-primary">
                        <i class="fas fa-user-plus"></i> Create Teacher
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Teacher Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Teacher</h3>
                <button class="close" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="teacher_id" id="edit_teacher_id">
                <div class="modal-body">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div class="form-group">
                            <input type="text" name="teacher_firstname" id="edit_firstname" class="form-control" placeholder="First Name" required>
                        </div>
                        <div class="form-group">
                            <input type="text" name="teacher_middlename" id="edit_middlename" class="form-control" placeholder="Middle Name">
                        </div>
                        <div class="form-group">
                            <input type="text" name="teacher_lastname" id="edit_lastname" class="form-control" placeholder="Last Name" required>
                        </div>
                        <div class="form-group">
                            <input type="email" name="email" id="edit_email" class="form-control" placeholder="Email" required>
                        </div>
                        <div class="form-group">
                            <div class="contact-input">
                                <input type="text" name="contact" id="edit_contact" class="form-control" placeholder="09XXXXXXXXX" 
                                       maxlength="11" required
                                       oninput="formatContactInput(this)"
                                       onblur="validateContactInput(this)">
                            </div>
                        </div>
                        <div class="form-group">
                            <input type="text" name="username" id="edit_username" class="form-control" placeholder="Username" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" name="update_teacher" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Teacher
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h3>
                <button class="close" onclick="closeDeleteModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="teacher_id" id="delete_teacher_id">
                <div class="modal-body">
                    <p>Are you sure you want to delete teacher: <strong id="delete_teacher_name"></strong>?</p>
                    <p style="color: #dc3545; font-weight: 600;">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeDeleteModal()">Cancel</button>
                    <button type="submit" name="delete_teacher" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Delete Teacher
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
        function openCreateModal() {
            document.getElementById('createModal').style.display = 'flex';
        }

        function closeCreateModal() {
            document.getElementById('createModal').style.display = 'none';
        }

        function openEditModal(teacherId) {
            // Find the table row for this teacher using a compatible method
            const rows = document.querySelectorAll('#teacher-table tbody tr');
            let targetRow = null;
            
            for (let row of rows) {
                // Check if the first cell (ID) matches the teacherId
                if (row.cells[0].textContent.trim() === teacherId.toString()) {
                    targetRow = row;
                    break;
                }
            }
            
            if (targetRow) {
                const cells = targetRow.cells;
                document.getElementById('edit_teacher_id').value = teacherId;
                
                // Parse the name properly (handles cases with middle names)
                const nameParts = cells[1].textContent.trim().split(' ');
                document.getElementById('edit_firstname').value = nameParts[0];
                document.getElementById('edit_lastname').value = nameParts[nameParts.length - 1];
                
                // Handle middle name if it exists
                if (nameParts.length > 2) {
                    document.getElementById('edit_middlename').value = nameParts.slice(1, -1).join(' ');
                } else {
                    document.getElementById('edit_middlename').value = '';
                }
                
                document.getElementById('edit_email').value = cells[2].textContent;
                document.getElementById('edit_contact').value = cells[3].textContent;
                document.getElementById('edit_username').value = cells[4].textContent;
                
                // Update contact preview
                formatContactInput(document.getElementById('edit_contact'));
                
                document.getElementById('editModal').style.display = 'flex';
            } else {
                console.error('Teacher not found with ID:', teacherId);
            }
        }

        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        function openDeleteModal(teacherId, teacherName) {
            document.getElementById('delete_teacher_id').value = teacherId;
            document.getElementById('delete_teacher_name').textContent = teacherName;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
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

        // Contact number formatting (simplified - no number checker)
        function formatContactInput(input) {
            let numbers = input.value.replace(/\D/g, '');
            numbers = numbers.substring(0, 11);
            
            let formatted = numbers;
            if (numbers.length > 4) {
                formatted = numbers.substring(0, 4) + '-' + numbers.substring(4, 7);
                if (numbers.length > 7) {
                    formatted += '-' + numbers.substring(7, 11);
                }
            }
            
            const preview = input.parentNode.querySelector('.contact-preview');
            if (preview) {
                preview.textContent = formatted || '09XX-XXX-XXXX';
            }
            
            input.value = numbers;
        }

        function validateContactInput(input) {
            const numbers = input.value.replace(/\D/g, '');
            const preview = input.parentNode.querySelector('.contact-preview');
            
            if (numbers.length === 11 && numbers.startsWith('09')) {
                input.style.borderColor = 'green';
                if (preview) preview.style.color = 'green';
            } else if (numbers.length > 0) {
                input.style.borderColor = 'red';
                if (preview) preview.style.color = 'red';
            } else {
                input.style.borderColor = '';
                if (preview) preview.style.color = '#6c757d';
            }
        }

        function validateTeacherForm(form) {
            const contactInput = form.querySelector('input[name="contact"]');
            const numbers = contactInput.value.replace(/\D/g, '');
            
            if (numbers.length !== 11 || !numbers.startsWith('09')) {
                contactInput.style.borderColor = 'red';
                const preview = contactInput.parentNode.querySelector('.contact-preview');
                if (preview) preview.style.color = 'red';
                alert('Contact number must be exactly 11 digits starting with 09');
                return false;
            }
            
            return true;
        }

        // Table Sorting
        let currentSort = { column: 'teacher_id', direction: 'asc' };

        document.querySelectorAll('#teacher-table th[data-sort]').forEach(header => {
            header.addEventListener('click', () => {
                const column = header.getAttribute('data-sort');
                const direction = currentSort.column === column && currentSort.direction === 'asc' ? 'desc' : 'asc';
                
                sortTable(column, direction);
                currentSort = { column, direction };
                
                // Update sort indicators
                document.querySelectorAll('#teacher-table th i').forEach(icon => {
                    icon.className = 'fas fa-sort';
                });
                
                const icon = header.querySelector('i');
                icon.className = direction === 'asc' ? 'fas fa-sort-up' : 'fas fa-sort-down';
            });
        });

        function sortTable(column, direction) {
            const table = document.getElementById('teacher-table');
            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            
            rows.sort((a, b) => {
                let aValue, bValue;
                
                switch(column) {
                    case 'teacher_id':
                        aValue = parseInt(a.cells[0].textContent);
                        bValue = parseInt(b.cells[0].textContent);
                        break;
                    case 'name':
                        aValue = a.cells[1].textContent.toLowerCase();
                        bValue = b.cells[1].textContent.toLowerCase();
                        break;
                    case 'email':
                        aValue = a.cells[2].textContent.toLowerCase();
                        bValue = b.cells[2].textContent.toLowerCase();
                        break;
                    case 'username':
                        aValue = a.cells[4].textContent.toLowerCase();
                        bValue = b.cells[4].textContent.toLowerCase();
                        break;
                }
                
                if (direction === 'asc') {
                    return aValue > bValue ? 1 : -1;
                } else {
                    return aValue < bValue ? 1 : -1;
                }
            });
            
            // Clear and re-append sorted rows
            tbody.innerHTML = '';
            rows.forEach(row => tbody.appendChild(row));
        }

        // Table Filtering
        document.getElementById('filter-id').addEventListener('input', filterTable);
        document.getElementById('filter-name').addEventListener('input', filterTable);
        document.getElementById('filter-email').addEventListener('input', filterTable);
        document.getElementById('filter-username').addEventListener('input', filterTable);

        function filterTable() {
            const idFilter = document.getElementById('filter-id').value.toLowerCase();
            const nameFilter = document.getElementById('filter-name').value.toLowerCase();
            const emailFilter = document.getElementById('filter-email').value.toLowerCase();
            const usernameFilter = document.getElementById('filter-username').value.toLowerCase();
            
            const rows = document.querySelectorAll('#teacher-table tbody tr');
            
            rows.forEach(row => {
                const id = row.cells[0].textContent.toLowerCase();
                const name = row.cells[1].textContent.toLowerCase();
                const email = row.cells[2].textContent.toLowerCase();
                const username = row.cells[4].textContent.toLowerCase();
                
                const showRow = 
                    id.includes(idFilter) &&
                    name.includes(nameFilter) &&
                    email.includes(emailFilter) &&
                    username.includes(usernameFilter);
                
                row.style.display = showRow ? '' : 'none';
            });
        }
    </script>
</body>
</html>