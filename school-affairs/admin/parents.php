<?php
// admin/parent_account.php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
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

// Handle form actions
$message = '';
$message_type = '';

// Add new parent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_parent'])) {
    $parent_firstname = trim($_POST['parent_firstname']);
    $parent_lastname = trim($_POST['parent_lastname']);
    $email = trim($_POST['email']);
    $contact = trim($_POST['contact']);
    $address = trim($_POST['address']);
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate inputs
    if (!empty($parent_firstname) && !empty($parent_lastname) && !empty($email) && !empty($username) && !empty($password)) {
        if ($password === $confirm_password) {
            if (strlen($password) >= 6) {
                // Check if username or email already exists
                $existing_user = $db->getSingle("SELECT parent_id FROM parent WHERE username = ? OR email = ?", [$username, $email]);
                
                if (!$existing_user) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    $query = "INSERT INTO parent (parent_firstname, parent_lastname, email, contact, address, username, password, status) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, 'active')";
                    
                    $result = $db->insert($query, [
                        $parent_firstname, $parent_lastname, $email, $contact, $address, $username, $hashed_password
                    ]);
                    
                    if ($result) {
                        $message = "Parent account created successfully!";
                        $message_type = "success";
                        
                        // Clear form
                        $_POST = [];
                    } else {
                        $message = "Error creating parent account. Please try again.";
                        $message_type = "error";
                    }
                } else {
                    $message = "Username or email already exists.";
                    $message_type = "error";
                }
            } else {
                $message = "Password must be at least 6 characters long.";
                $message_type = "error";
            }
        } else {
            $message = "Passwords do not match.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Update parent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_parent'])) {
    $parent_id = (int)$_POST['parent_id'];
    $parent_firstname = trim($_POST['parent_firstname']);
    $parent_lastname = trim($_POST['parent_lastname']);
    $email = trim($_POST['email']);
    $contact = trim($_POST['contact']);
    $address = trim($_POST['address']);
    $status = $_POST['status'];
    
    if (!empty($parent_firstname) && !empty($parent_lastname) && !empty($email)) {
        // Check if email already exists (excluding current parent)
        $existing_user = $db->getSingle("SELECT parent_id FROM parent WHERE email = ? AND parent_id != ?", [$email, $parent_id]);
        
        if (!$existing_user) {
            $query = "UPDATE parent SET parent_firstname = ?, parent_lastname = ?, email = ?, contact = ?, address = ?, status = ? WHERE parent_id = ?";
            
            $result = $db->update($query, [
                $parent_firstname, $parent_lastname, $email, $contact, $address, $status, $parent_id
            ]);
            
            if ($result) {
                $message = "Parent account updated successfully!";
                $message_type = "success";
            } else {
                $message = "Error updating parent account. Please try again.";
                $message_type = "error";
            }
        } else {
            $message = "Email already exists for another parent.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Reset parent password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $parent_id = (int)$_POST['parent_id'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (!empty($new_password)) {
        if ($new_password === $confirm_password) {
            if (strlen($new_password) >= 6) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                $query = "UPDATE parent SET password = ? WHERE parent_id = ?";
                $result = $db->update($query, [$hashed_password, $parent_id]);
                
                if ($result) {
                    $message = "Password reset successfully!";
                    $message_type = "success";
                } else {
                    $message = "Error resetting password. Please try again.";
                    $message_type = "error";
                }
            } else {
                $message = "Password must be at least 6 characters long.";
                $message_type = "error";
            }
        } else {
            $message = "Passwords do not match.";
            $message_type = "error";
        }
    } else {
        $message = "Please enter a new password.";
        $message_type = "error";
    }
}

// Delete parent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_parent'])) {
    $parent_id = (int)$_POST['parent_id'];
    
    // Check if parent has any students or documents
    $has_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE parent_id = ?", [$parent_id]);
    $has_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE parent_id = ?", [$parent_id]);
    
    if ($has_students['count'] == 0 && $has_documents['count'] == 0) {
        $query = "DELETE FROM parent WHERE parent_id = ?";
        $result = $db->update($query, [$parent_id]);
        
        if ($result) {
            $message = "Parent account deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Error deleting parent account. Please try again.";
            $message_type = "error";
        }
    } else {
        $message = "Cannot delete parent account. Parent has associated students or documents.";
        $message_type = "error";
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$where_conditions = [];
$params = [];

if ($status_filter !== 'all') {
    $where_conditions[] = "p.status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $where_conditions[] = "(p.parent_firstname LIKE ? OR p.parent_lastname LIKE ? OR p.email LIKE ? OR p.username LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get parents with student count
$query = "
    SELECT p.*, 
           COUNT(s.student_id) as student_count,
           DATE_FORMAT(p.created_at, '%M %e, %Y') as formatted_created_at
    FROM parent p
    LEFT JOIN student s ON p.parent_id = s.parent_id
    $where_clause
    GROUP BY p.parent_id
    ORDER BY p.parent_firstname, p.parent_lastname
";

$parents = $db->getAll($query, $params);

// Get parent for editing (if requested via modal)
$edit_parent = null;
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $edit_parent = $db->getSingle("SELECT * FROM parent WHERE parent_id = ?", [$edit_id]);
}

// Get parent for password reset (if requested via modal)
$reset_parent = null;
if (isset($_GET['reset_id'])) {
    $reset_id = (int)$_GET['reset_id'];
    $reset_parent = $db->getSingle("SELECT * FROM parent WHERE parent_id = ?", [$reset_id]);
}

// Get parent for deletion (if requested via modal)
$delete_parent = null;
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    $delete_parent = $db->getSingle("SELECT * FROM parent WHERE parent_id = ?", [$delete_id]);
}

// Get stats for cards
$total_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent")['count'] ?? 0;
$active_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'active'")['count'] ?? 0;
$inactive_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'inactive'")['count'] ?? 0;
$new_this_month = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())")['count'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Accounts - Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary: #28a745;
            --primary-dark: #218838;
            --primary-light: #20c997;
            --secondary: #6c757d;
            --success: #28a745;
            --info: #17a2b8;
            --warning: #ffc107;
            --danger: #dc3545;
            --light: #f8f9fa;
            --dark: #343a40;
            --text: #2c3e50;
            --border: #e9ecef;
            --shadow: 0 4px 15px rgba(0,0,0,0.1);
            --shadow-hover: 0 8px 25px rgba(0,0,0,0.15);
        }

        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text);
            min-height: 100vh;
            display: flex;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            box-shadow: 2px 0 20px rgba(0,0,0,0.1);
            z-index: 1000;
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            background: rgba(0,0,0,0.1);
        }

        .sidebar-header h2 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            font-weight: 700;
        }

        .sidebar-header p {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        .sidebar-menu {
            padding: 1.5rem 0;
        }

        .menu-section {
            margin-bottom: 2rem;
        }

        .menu-section h3 {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0 1.5rem;
            margin-bottom: 1rem;
            opacity: 0.8;
            font-weight: 600;
        }

        .menu-item {
            display: flex;
            align-items: center;
            padding: 0.9rem 1.5rem;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            font-weight: 500;
        }

        .menu-item:hover {
            background: rgba(255,255,255,0.15);
            border-left-color: rgba(255,255,255,0.6);
            transform: translateX(5px);
        }

        .menu-item.active {
            background: rgba(255,255,255,0.2);
            border-left-color: white;
        }

        .menu-item i {
            width: 20px;
            margin-right: 0.75rem;
            font-size: 1.1rem;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
        }

        /* Top Bar */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 2px solid var(--border);
        }

        .top-bar h1 {
            font-size: 2rem;
            font-weight: 800;
            color: var(--text);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 1rem;
            background: white;
            padding: 1rem 1.5rem;
            border-radius: 15px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }

        .profile-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.3rem;
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }

        /* Page Header */
        .page-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 2rem;
            gap: 2rem;
        }

        .page-title {
            flex: 1;
        }

        .page-title h2 {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--text);
            margin-bottom: 0.5rem;
        }

        .page-title p {
            color: var(--secondary);
            font-size: 1.1rem;
            font-weight: 500;
        }

        .header-actions {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        /* Button Styles */
        .btn {
            padding: 1rem 2rem;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: var(--shadow);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: var(--shadow-hover);
        }

        .btn-sm {
            padding: 0.75rem 1.5rem;
            font-size: 0.9rem;
        }

        .btn-icon {
            padding: 0.75rem;
            border-radius: 10px;
        }

        /* Stats Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border-left: 5px solid;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-hover);
        }

        .stat-card.total { border-left-color: var(--info); }
        .stat-card.active { border-left-color: var(--success); }
        .stat-card.inactive { border-left-color: var(--warning); }
        .stat-card.new { border-left-color: var(--primary-light); }

        .stat-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-text h3 {
            font-size: 0.9rem;
            color: var(--secondary);
            margin-bottom: 0.5rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--text);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }

        .stat-card.total .stat-icon { background: rgba(23, 162, 184, 0.15); color: var(--info); }
        .stat-card.active .stat-icon { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .stat-card.inactive .stat-icon { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .stat-card.new .stat-icon { background: rgba(32, 201, 151, 0.15); color: var(--primary-light); }

        /* Filters Section */
        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--text);
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border);
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.1);
        }

        /* Table Styles */
        .table-container {
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .table-header h3 {
            font-size: 1.3rem;
            font-weight: 700;
            margin: 0;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .parents-table {
            width: 100%;
            border-collapse: collapse;
        }

        .parents-table th {
            background: var(--light);
            padding: 1rem;
            text-align: left;
            font-weight: 700;
            color: var(--text);
            border-bottom: 2px solid var(--border);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }

        .parents-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .parents-table tr:hover {
            background: var(--light);
        }

        .parents-table tr:last-child td {
            border-bottom: none;
        }

        /* Status Badges */
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .status-inactive {
            background: rgba(108, 117, 125, 0.15);
            color: var(--secondary);
            border: 1px solid rgba(108, 117, 125, 0.3);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
        }

        .btn-action {
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .btn-edit { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .btn-reset { background: rgba(23, 162, 184, 0.15); color: var(--info); }
        .btn-delete { background: rgba(220, 53, 69, 0.15); color: var(--danger); }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal.active {
            display: flex;
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 0;
            max-width: 600px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow-hover);
            animation: slideUp 0.3s ease;
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 20px 20px 0 0;
        }

        .modal-header h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-body {
            padding: 2rem;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            background: var(--light);
            border-radius: 0 0 20px 20px;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            position: absolute;
            top: 1rem;
            right: 1.5rem;
            transition: transform 0.3s ease;
        }

        .close-modal:hover {
            transform: scale(1.2);
        }

        /* Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .form-full {
            grid-column: 1 / -1;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 100px;
        }

        /* Alert Styles */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 600;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-error {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--secondary);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: var(--text);
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .sidebar {
                width: 250px;
            }
            .main-content {
                margin-left: 250px;
            }
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
            .header-actions {
                justify-content: center;
            }
            .stats-cards {
                grid-template-columns: 1fr;
            }
            .filters-grid {
                grid-template-columns: 1fr;
            }
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>🏫 Affairs Portal</h2>
            <p>Admin Dashboard</p>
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
                <a href="inventory.php" class="menu-item">
                    <i class="fas fa-boxes"></i>
                    <span>Inventory</span>
                </a>
                <a href="item-requests.php" class="menu-item">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Item Requests</span>
                </a>
                <a href="documents.php" class="menu-item">
                    <i class="fas fa-file-alt"></i>
                    <span>Documents</span>
                </a>
                <a href="parents.php" class="menu-item active">
                    <i class="fas fa-user-friends"></i>
                    <span>Parent Accounts</span>
                </a>
                <a href="notifications.php" class="menu-item">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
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
            <h1>Parent Account Management</h1>
            <div class="user-profile">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($current_user['username'], 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['name']); ?></h4>
                    <p><?php echo ucfirst($current_user['role']); ?></p>
                </div>
            </div>
        </div>

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <h2>Parent Accounts</h2>
                <p>Manage parent accounts and access permissions</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-primary" onclick="openModal('addParentModal')">
                    <i class="fas fa-user-plus"></i>
                    Add New Parent
                </button>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-cards">
            <div class="stat-card total" onclick="setFilter('all')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Total Parents</h3>
                        <div class="stat-number"><?php echo $total_parents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-user-friends"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card active" onclick="setFilter('active')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Active Parents</h3>
                        <div class="stat-number"><?php echo $active_parents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card inactive" onclick="setFilter('inactive')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Inactive Parents</h3>
                        <div class="stat-number"><?php echo $inactive_parents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-pause-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card new">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>New This Month</h3>
                        <div class="stat-number"><?php echo $new_this_month; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-plus"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" id="filterForm">
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label">Status Filter</label>
                        <select name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Parents</option>
                            <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search Parents</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search by name, email, or username..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">&nbsp;</label>
                        <a href="parent_account.php" class="btn" style="background: var(--light); color: var(--secondary);">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Parents Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-user-friends"></i> Parent Accounts (<?php echo count($parents); ?>)</h3>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($parents)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-friends"></i>
                        <h3>No parents found</h3>
                        <p>No parent accounts match your current filters.</p>
                        <button class="btn btn-primary" onclick="openModal('addParentModal')" style="margin-top: 1rem;">
                            <i class="fas fa-user-plus"></i>
                            Add Your First Parent
                        </button>
                    </div>
                <?php else: ?>
                    <table class="parents-table">
                        <thead>
                            <tr>
                                <th>Parent Name</th>
                                <th>Contact Information</th>
                                <th>Students</th>
                                <th>Account Created</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($parents as $parent): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($parent['parent_firstname'] . ' ' . $parent['parent_lastname']); ?></strong>
                                        <br>
                                        <small style="color: var(--secondary);">@<?php echo htmlspecialchars($parent['username']); ?></small>
                                    </td>
                                    <td>
                                        <div style="margin-bottom: 0.25rem;">
                                            <i class="fas fa-envelope" style="color: var(--primary); width: 16px;"></i>
                                            <?php echo htmlspecialchars($parent['email']); ?>
                                        </div>
                                        <?php if ($parent['contact']): ?>
                                            <div style="margin-bottom: 0.25rem;">
                                                <i class="fas fa-phone" style="color: var(--primary); width: 16px;"></i>
                                                <?php echo htmlspecialchars($parent['contact']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($parent['address']): ?>
                                            <div>
                                                <i class="fas fa-map-marker-alt" style="color: var(--primary); width: 16px;"></i>
                                                <small style="color: var(--secondary);"><?php echo htmlspecialchars($parent['address']); ?></small>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo $parent['student_count']; ?></strong>
                                        <br>
                                        <small style="color: var(--secondary);">student(s)</small>
                                    </td>
                                    <td><?php echo $parent['formatted_created_at']; ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $parent['status']; ?>">
                                            <?php echo ucfirst($parent['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn-action btn-edit" onclick="editParent(<?php echo $parent['parent_id']; ?>)"
                                                    title="Edit Parent">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn-action btn-reset" onclick="resetPassword(<?php echo $parent['parent_id']; ?>)"
                                                    title="Reset Password">
                                                <i class="fas fa-key"></i>
                                            </button>
                                            <button class="btn-action btn-delete" onclick="deleteParent(<?php echo $parent['parent_id']; ?>)"
                                                    title="Delete Parent">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add Parent Modal -->
    <div class="modal" id="addParentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Add New Parent</h3>
                <button class="close-modal" onclick="closeModal('addParentModal')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">First Name *</label>
                            <input type="text" name="parent_firstname" class="form-control" required 
                                   value="<?php echo htmlspecialchars($_POST['parent_firstname'] ?? ''); ?>"
                                   placeholder="Enter first name">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Last Name *</label>
                            <input type="text" name="parent_lastname" class="form-control" required 
                                   value="<?php echo htmlspecialchars($_POST['parent_lastname'] ?? ''); ?>"
                                   placeholder="Enter last name">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Email Address *</label>
                            <input type="email" name="email" class="form-control" required 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                   placeholder="Enter email address">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Contact Number</label>
                            <input type="text" name="contact" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['contact'] ?? ''); ?>"
                                   placeholder="Enter contact number">
                        </div>
                        
                        <div class="form-group form-full">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control" 
                                      placeholder="Enter full address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" class="form-control" required 
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                                   placeholder="Choose username">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Password *</label>
                            <input type="password" name="password" class="form-control" required 
                                   placeholder="Enter password" minlength="6">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Confirm Password *</label>
                            <input type="password" name="confirm_password" class="form-control" required 
                                   placeholder="Confirm password" minlength="6">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('addParentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" name="add_parent" class="btn btn-primary">Create Parent Account</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Parent Modal -->
    <?php if ($edit_parent): ?>
    <div class="modal active" id="editParentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Parent Account</h3>
                <button class="close-modal" onclick="closeModal('editParentModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="parent_id" value="<?php echo $edit_parent['parent_id']; ?>">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">First Name *</label>
                            <input type="text" name="parent_firstname" class="form-control" required 
                                   value="<?php echo htmlspecialchars($edit_parent['parent_firstname']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Last Name *</label>
                            <input type="text" name="parent_lastname" class="form-control" required 
                                   value="<?php echo htmlspecialchars($edit_parent['parent_lastname']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Email Address *</label>
                            <input type="email" name="email" class="form-control" required 
                                   value="<?php echo htmlspecialchars($edit_parent['email']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Contact Number</label>
                            <input type="text" name="contact" class="form-control" 
                                   value="<?php echo htmlspecialchars($edit_parent['contact'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-group form-full">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control"><?php echo htmlspecialchars($edit_parent['address'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Account Status</label>
                            <select name="status" class="form-control">
                                <option value="active" <?php echo $edit_parent['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $edit_parent['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" 
                                   value="<?php echo htmlspecialchars($edit_parent['username']); ?>" disabled>
                            <small style="color: var(--secondary);">Username cannot be changed</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('editParentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" name="update_parent" class="btn btn-primary">Update Parent Account</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Reset Password Modal -->
    <?php if ($reset_parent): ?>
    <div class="modal active" id="resetPasswordModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-key"></i> Reset Password</h3>
                <button class="close-modal" onclick="closeModal('resetPasswordModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="parent_id" value="<?php echo $reset_parent['parent_id']; ?>">
                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 2rem;">
                        <div style="font-size: 3rem; color: var(--info); margin-bottom: 1rem;">
                            <i class="fas fa-key"></i>
                        </div>
                        <h3 style="color: var(--text);">Reset Password for</h3>
                        <p style="color: var(--secondary); font-size: 1.1rem;">
                            <?php echo htmlspecialchars($reset_parent['parent_firstname'] . ' ' . $reset_parent['parent_lastname']); ?>
                        </p>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">New Password *</label>
                            <input type="password" name="new_password" class="form-control" required 
                                   placeholder="Enter new password" minlength="6">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Confirm Password *</label>
                            <input type="password" name="confirm_password" class="form-control" required 
                                   placeholder="Confirm new password" minlength="6">
                        </div>
                    </div>
                    
                    <div style="background: #e3f2fd; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                        <i class="fas fa-info-circle" style="color: var(--info);"></i>
                        <strong>Note:</strong> The parent will need to use this new password to log in.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('resetPasswordModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" name="reset_password" class="btn btn-primary">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Delete Parent Modal -->
    <?php if ($delete_parent): ?>
    <div class="modal active" id="deleteParentModal">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--danger) 0%, #e74c3c 100%);">
                <h3><i class="fas fa-trash"></i> Delete Parent Account</h3>
                <button class="close-modal" onclick="closeModal('deleteParentModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="parent_id" value="<?php echo $delete_parent['parent_id']; ?>">
                <div class="modal-body">
                    <div style="text-align: center; padding: 1rem;">
                        <div style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h4 style="color: var(--text); margin-bottom: 1rem;">Confirm Deletion</h4>
                        <p style="color: var(--secondary); line-height: 1.6; margin-bottom: 1.5rem;">
                            Are you sure you want to delete the parent account for 
                            <strong>"<?php echo htmlspecialchars($delete_parent['parent_firstname'] . ' ' . $delete_parent['parent_lastname']); ?>"</strong>?
                        </p>
                        
                        <?php
                        // Check for dependencies
                        $has_students = $db->getSingle("SELECT COUNT(*) as count FROM student WHERE parent_id = ?", [$delete_parent['parent_id']]);
                        $has_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE parent_id = ?", [$delete_parent['parent_id']]);
                        ?>
                        
                        <?php if ($has_students['count'] > 0 || $has_documents['count'] > 0): ?>
                            <div style="background: rgba(220, 53, 69, 0.1); padding: 1rem; border-radius: 8px; border-left: 4px solid var(--danger);">
                                <p style="margin: 0; color: var(--danger); font-weight: 600;">
                                    <i class="fas fa-exclamation-circle"></i>
                                    Cannot delete: Parent has 
                                    <?php 
                                    $dependencies = [];
                                    if ($has_students['count'] > 0) $dependencies[] = $has_students['count'] . " student(s)";
                                    if ($has_documents['count'] > 0) $dependencies[] = $has_documents['count'] . " document(s)";
                                    echo implode(" and ", $dependencies);
                                    ?>
                                    associated with their account.
                                </p>
                            </div>
                        <?php else: ?>
                            <div style="background: rgba(220, 53, 69, 0.1); padding: 1rem; border-radius: 8px; border-left: 4px solid var(--danger);">
                                <p style="margin: 0; color: var(--danger); font-weight: 600;">
                                    <i class="fas fa-info-circle"></i>
                                    Warning: This action cannot be undone!
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('deleteParentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <?php if ($has_students['count'] == 0 && $has_documents['count'] == 0): ?>
                        <button type="submit" name="delete_parent" class="btn" 
                                style="background: var(--danger); color: white;">Delete Account</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = 'auto';
            // Remove modal parameters from URL
            const url = new URL(window.location);
            url.searchParams.delete('edit_id');
            url.searchParams.delete('reset_id');
            url.searchParams.delete('delete_id');
            window.history.replaceState({}, '', url);
        }

        // Parent action functions
        function editParent(parentId) {
            const url = new URL(window.location);
            url.searchParams.set('edit_id', parentId);
            window.location.href = url.toString();
        }

        function resetPassword(parentId) {
            const url = new URL(window.location);
            url.searchParams.set('reset_id', parentId);
            window.location.href = url.toString();
        }

        function deleteParent(parentId) {
            const url = new URL(window.location);
            url.searchParams.set('delete_id', parentId);
            window.location.href = url.toString();
        }

        // Filter functions
        function setFilter(status) {
            const url = new URL(window.location);
            url.searchParams.set('status', status);
            window.location.href = url.toString();
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal')) {
                closeModal(event.target.id);
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.active');
                modals.forEach(modal => closeModal(modal.id));
            }
        });

        // Auto-open modals if they have content
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($edit_parent): ?>openModal('editParentModal');<?php endif; ?>
            <?php if ($reset_parent): ?>openModal('resetPasswordModal');<?php endif; ?>
            <?php if ($delete_parent): ?>openModal('deleteParentModal');<?php endif; ?>
        });
    </script>
</body>
</html>