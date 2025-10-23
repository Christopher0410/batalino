<?php
// admin/notifications.php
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

// Send new notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification'])) {
    $title = trim($_POST['title']);
    $message_text = trim($_POST['message']);
    $user_type = $_POST['user_type'];
    $specific_user = $_POST['specific_user'] ?? null;
    $notification_type = $_POST['notification_type'];
    $priority = $_POST['priority'];
    
    // Validate inputs
    if (!empty($title) && !empty($message_text) && !empty($user_type)) {
        // Determine recipient based on user type
        if ($user_type === 'specific' && $specific_user) {
            // Parse specific user (format: type_id)
            $user_parts = explode('_', $specific_user);
            if (count($user_parts) === 2) {
                $recipient_type = $user_parts[0];
                $recipient_id = $user_parts[1];
                $recipients = [['id' => $recipient_id, 'type' => $recipient_type]];
            } else {
                $message = "Invalid user selection.";
                $message_type = "error";
                $recipients = [];
            }
        } else {
            // Send to all users of a type
            $recipients = getUsersByType($user_type, $db);
        }
        
        if (!empty($recipients)) {
            $success_count = 0;
            $total_count = count($recipients);
            
            foreach ($recipients as $recipient) {
                $query = "INSERT INTO notifications (user_id, user_type, title, message, type, priority, is_read, created_by, created_at) 
                          VALUES (?, ?, ?, ?, ?, ?, 0, ?, NOW())";
                
                try {
                    $result = $db->insert($query, [
                        $recipient['id'],
                        $recipient['type'],
                        $title,
                        $message_text,
                        $notification_type,
                        $priority,
                        $current_user['id']
                    ]);
                    
                    if ($result) {
                        $success_count++;
                    }
                } catch (Exception $e) {
                    // Log error but continue with other recipients
                    error_log("Error sending notification to user {$recipient['id']}: " . $e->getMessage());
                }
            }
            
            if ($success_count > 0) {
                $message = "Notification sent successfully to $success_count out of $total_count recipients!";
                $message_type = "success";
                
                // Clear form
                $_POST = [];
            } else {
                $message = "Error sending notification to any recipients. Please try again.";
                $message_type = "error";
            }
        } else {
            $message = "No recipients found for the selected user type.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Mark notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_as_read'])) {
    $notification_id = (int)$_POST['notification_id'];
    
    $query = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ?";
    $result = $db->update($query, [$notification_id]);
    
    if ($result) {
        $message = "Notification marked as read!";
        $message_type = "success";
    } else {
        $message = "Error marking notification as read.";
        $message_type = "error";
    }
}

// Delete notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notification'])) {
    $notification_id = (int)$_POST['notification_id'];
    
    $query = "DELETE FROM notifications WHERE notification_id = ?";
    $result = $db->update($query, [$notification_id]);
    
    if ($result) {
        $message = "Notification deleted successfully!";
        $message_type = "success";
    } else {
        $message = "Error deleting notification. Please try again.";
        $message_type = "error";
    }
}

// Bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action']) && isset($_POST['selected_notifications'])) {
    $selected_ids = array_map('intval', $_POST['selected_notifications']);
    
    if (!empty($selected_ids)) {
        $placeholders = str_repeat('?,', count($selected_ids) - 1) . '?';
        
        if ($_POST['bulk_action'] === 'mark_read') {
            $result = $db->update("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id IN ($placeholders)", $selected_ids);
            if ($result) {
                $message = count($selected_ids) . " notifications marked as read!";
                $message_type = "success";
            }
        } elseif ($_POST['bulk_action'] === 'delete') {
            $result = $db->update("DELETE FROM notifications WHERE notification_id IN ($placeholders)", $selected_ids);
            if ($result) {
                $message = count($selected_ids) . " notifications deleted successfully!";
                $message_type = "success";
            }
        }
    } else {
        $message = "No notifications selected for bulk action.";
        $message_type = "error";
    }
}

// Get filter parameters with sanitization
$type_filter = $_GET['type'] ?? 'all';
$status_filter = $_GET['status'] ?? 'all';
$user_type_filter = $_GET['user_type'] ?? 'all';
$search = trim($_GET['search'] ?? '');

// Validate filter values
$allowed_types = ['all', 'info', 'success', 'warning', 'error', 'system'];
$allowed_statuses = ['all', 'read', 'unread'];
$allowed_user_types = ['all', 'parent', 'teacher', 'admin'];

if (!in_array($type_filter, $allowed_types)) $type_filter = 'all';
if (!in_array($status_filter, $allowed_statuses)) $status_filter = 'all';
if (!in_array($user_type_filter, $allowed_user_types)) $user_type_filter = 'all';

// Build query based on filters
$where_conditions = [];
$params = [];

if ($type_filter !== 'all') {
    $where_conditions[] = "n.type = ?";
    $params[] = $type_filter;
}

if ($status_filter !== 'all') {
    if ($status_filter === 'read') {
        $where_conditions[] = "n.is_read = 1";
    } elseif ($status_filter === 'unread') {
        $where_conditions[] = "n.is_read = 0";
    }
}

if ($user_type_filter !== 'all') {
    $where_conditions[] = "n.user_type = ?";
    $params[] = $user_type_filter;
}

if (!empty($search)) {
    $where_conditions[] = "(n.title LIKE ? OR n.message LIKE ? OR a.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get notifications with creator info
$query = "
    SELECT n.*, 
           a.name as created_by_name,
           DATE_FORMAT(n.created_at, '%M %e, %Y at %l:%i %p') as formatted_created_at,
           DATE_FORMAT(n.read_at, '%M %e, %Y at %l:%i %p') as formatted_read_at,
           CASE 
               WHEN n.user_type = 'parent' THEN (SELECT CONCAT(parent_firstname, ' ', parent_lastname) FROM parent WHERE parent_id = n.user_id)
               WHEN n.user_type = 'teacher' THEN (SELECT CONCAT(teacher_firstname, ' ', teacher_lastname) FROM teacher WHERE teacher_id = n.user_id)
               WHEN n.user_type = 'admin' THEN (SELECT name FROM admin WHERE admin_id = n.user_id)
               ELSE 'System'
           END as recipient_name
    FROM notifications n
    LEFT JOIN admin a ON n.created_by = a.admin_id
    $where_clause
    ORDER BY n.created_at DESC
";

try {
    $notifications = $db->getAll($query, $params);
} catch (Exception $e) {
    $notifications = [];
    error_log("Error fetching notifications: " . $e->getMessage());
}

// Get users for specific notifications
try {
    $parents = $db->getAll("SELECT parent_id as id, CONCAT(parent_firstname, ' ', parent_lastname) as name, 'parent' as type FROM parent WHERE status = 'active' ORDER BY parent_firstname, parent_lastname");
    $teachers = $db->getAll("SELECT teacher_id as id, CONCAT(teacher_firstname, ' ', teacher_lastname) as name, 'teacher' as type FROM teacher WHERE status = 'active' ORDER BY teacher_firstname, teacher_lastname");
    $admins = $db->getAll("SELECT admin_id as id, name, 'admin' as type FROM admin WHERE admin_id != ? ORDER BY name", [$current_user['id']]);
    
    // Combine all users for dropdown
    $all_users = array_merge($parents, $teachers, $admins);
} catch (Exception $e) {
    $all_users = [];
    error_log("Error fetching users: " . $e->getMessage());
}

// Get stats for cards with error handling
try {
    $total_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications")['count'] ?? 0;
    $unread_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE is_read = 0")['count'] ?? 0;
    $today_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE DATE(created_at) = CURDATE()")['count'] ?? 0;
    $parent_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE user_type = 'parent'")['count'] ?? 0;
    $teacher_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE user_type = 'teacher'")['count'] ?? 0;
} catch (Exception $e) {
    $total_notifications = $unread_notifications = $today_notifications = $parent_notifications = $teacher_notifications = 0;
    error_log("Error fetching notification stats: " . $e->getMessage());
}

// Helper function to get users by type
function getUsersByType($user_type, $db) {
    $users = [];
    
    try {
        switch ($user_type) {
            case 'all_parents':
                $users = $db->getAll("SELECT parent_id as id, 'parent' as type FROM parent WHERE status = 'active'") ?: [];
                break;
            case 'all_teachers':
                $users = $db->getAll("SELECT teacher_id as id, 'teacher' as type FROM teacher WHERE status = 'active'") ?: [];
                break;
            case 'all_admins':
                $users = $db->getAll("SELECT admin_id as id, 'admin' as type FROM admin") ?: [];
                break;
            case 'all_users':
                $parents = $db->getAll("SELECT parent_id as id, 'parent' as type FROM parent WHERE status = 'active'") ?: [];
                $teachers = $db->getAll("SELECT teacher_id as id, 'teacher' as type FROM teacher WHERE status = 'active'") ?: [];
                $admins = $db->getAll("SELECT admin_id as id, 'admin' as type FROM admin") ?: [];
                $users = array_merge($parents, $teachers, $admins);
                break;
            default:
                $users = [];
        }
    } catch (Exception $e) {
        error_log("Error getting users by type: " . $e->getMessage());
        $users = [];
    }
    
    return $users;
}

// Function to get priority badge class
function getPriorityBadge($priority) {
    switch ($priority) {
        case 'low': return 'priority-low';
        case 'normal': return 'priority-normal';
        case 'high': return 'priority-high';
        case 'urgent': return 'priority-urgent';
        default: return 'priority-normal';
    }
}

// Function to get priority text
function getPriorityText($priority) {
    switch ($priority) {
        case 'low': return 'Low Priority';
        case 'normal': return 'Normal';
        case 'high': return 'High Priority';
        case 'urgent': return 'Urgent';
        default: return 'Normal';
    }
}

// Function to get type badge class
function getTypeBadge($type) {
    switch ($type) {
        case 'info': return 'type-info';
        case 'success': return 'type-success';
        case 'warning': return 'type-warning';
        case 'error': return 'type-error';
        case 'system': return 'type-system';
        default: return 'type-info';
    }
}

// Function to get type text
function getTypeText($type) {
    switch ($type) {
        case 'info': return 'Information';
        case 'success': return 'Success';
        case 'warning': return 'Warning';
        case 'error': return 'Error';
        case 'system': return 'System';
        default: return ucfirst($type);
    }
}

// Function to get user type badge
function getUserTypeBadge($user_type) {
    switch ($user_type) {
        case 'parent': return 'user-type-parent';
        case 'teacher': return 'user-type-teacher';
        case 'admin': return 'user-type-admin';
        default: return 'user-type-system';
    }
}

// Function to get user type text
function getUserTypeText($user_type) {
    switch ($user_type) {
        case 'parent': return 'Parent';
        case 'teacher': return 'Teacher';
        case 'admin': return 'Admin';
        default: return 'System';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Admin Dashboard</title>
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
        .stat-card.unread { border-left-color: var(--warning); }
        .stat-card.today { border-left-color: var(--success); }
        .stat-card.parents { border-left-color: #8e44ad; }
        .stat-card.teachers { border-left-color: #3498db; }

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
        .stat-card.unread .stat-icon { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .stat-card.today .stat-icon { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .stat-card.parents .stat-icon { background: rgba(142, 68, 173, 0.15); color: #8e44ad; }
        .stat-card.teachers .stat-icon { background: rgba(52, 152, 219, 0.15); color: #3498db; }

        /* Content Layout */
        .content-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        /* Send Notification Form */
        .notification-form {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: var(--shadow);
        }

        .form-header {
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--border);
        }

        .form-header h2 {
            color: var(--text);
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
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

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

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

        /* Bulk Actions */
        .bulk-actions {
            background: white;
            border-radius: 15px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--shadow);
            display: none;
        }

        .bulk-actions.active {
            display: flex;
            align-items: center;
            gap: 1rem;
            animation: slideDown 0.3s ease;
        }

        .bulk-count {
            font-weight: 600;
            color: var(--text);
        }

        .bulk-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn-bulk {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .btn-bulk-read { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .btn-bulk-delete { background: rgba(220, 53, 69, 0.15); color: var(--danger); }

        .btn-bulk:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        /* Notifications List */
        .notifications-container {
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .notifications-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .notifications-header h2 {
            font-size: 1.3rem;
            font-weight: 700;
            margin: 0;
        }

        .notifications-list {
            padding: 0;
        }

        .notification-item {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border);
            transition: background-color 0.3s ease;
            position: relative;
        }

        .notification-item:hover {
            background: var(--light);
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-item.unread {
            background: #f8f9fa;
            border-left: 4px solid var(--primary);
        }

        .notification-checkbox {
            position: absolute;
            top: 1rem;
            left: 1rem;
            width: 20px;
            height: 20px;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .notification-item:hover .notification-checkbox {
            opacity: 1;
        }

        .notification-item.selected {
            background: rgba(40, 167, 69, 0.05);
        }

        .notification-header {
            display: flex;
            justify-content: between;
            align-items: start;
            margin-bottom: 1rem;
            margin-left: 2rem;
        }

        .notification-title {
            flex: 1;
        }

        .notification-title h3 {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 0.5rem;
        }

        .notification-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .notification-content {
            margin-left: 2rem;
            margin-bottom: 1rem;
        }

        .notification-message {
            color: var(--text);
            line-height: 1.6;
            margin-bottom: 1rem;
        }

        .notification-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-left: 2rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border);
        }

        .notification-info {
            display: flex;
            gap: 2rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-weight: 600;
            color: var(--secondary);
            font-size: 0.8rem;
            margin-bottom: 0.25rem;
        }

        .info-value {
            color: var(--text);
            font-size: 0.9rem;
        }

        .notification-actions {
            display: flex;
            gap: 0.5rem;
        }

        /* Badge Styles */
        .badge {
            padding: 0.4rem 0.8rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .priority-low { background: rgba(46, 204, 113, 0.15); color: #2ecc71; border: 1px solid rgba(46, 204, 113, 0.3); }
        .priority-normal { background: rgba(52, 152, 219, 0.15); color: #3498db; border: 1px solid rgba(52, 152, 219, 0.3); }
        .priority-high { background: rgba(243, 156, 18, 0.15); color: #f39c12; border: 1px solid rgba(243, 156, 18, 0.3); }
        .priority-urgent { background: rgba(231, 76, 60, 0.15); color: #e74c3c; border: 1px solid rgba(231, 76, 60, 0.3); }

        .type-info { background: rgba(52, 152, 219, 0.15); color: #3498db; border: 1px solid rgba(52, 152, 219, 0.3); }
        .type-success { background: rgba(46, 204, 113, 0.15); color: #2ecc71; border: 1px solid rgba(46, 204, 113, 0.3); }
        .type-warning { background: rgba(243, 156, 18, 0.15); color: #f39c12; border: 1px solid rgba(243, 156, 18, 0.3); }
        .type-error { background: rgba(231, 76, 60, 0.15); color: #e74c3c; border: 1px solid rgba(231, 76, 60, 0.3); }
        .type-system { background: rgba(149, 165, 166, 0.15); color: #95a5a6; border: 1px solid rgba(149, 165, 166, 0.3); }

        .user-type-parent { background: rgba(142, 68, 173, 0.15); color: #8e44ad; border: 1px solid rgba(142, 68, 173, 0.3); }
        .user-type-teacher { background: rgba(52, 152, 219, 0.15); color: #3498db; border: 1px solid rgba(52, 152, 219, 0.3); }
        .user-type-admin { background: rgba(39, 174, 96, 0.15); color: #27ae60; border: 1px solid rgba(39, 174, 96, 0.3); }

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

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .content-layout {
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
            .notification-header {
                flex-direction: column;
                gap: 1rem;
            }
            .notification-footer {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
            .notification-info {
                flex-direction: column;
                gap: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>🏫 Admin Portal</h2>
            <p>Notification Management</p>
        </div>
        <div class="sidebar-menu">
            <div class="menu-section">
                <h3>Navigation</h3>
                <a href="dashboard.php" class="menu-item">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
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
                <a href="parents.php" class="menu-item">
                    <i class="fas fa-user-friends"></i>
                    <span>Parent Accounts</span>
                </a>
                <a href="notifications.php" class="menu-item active">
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
            <h1>Notification Management</h1>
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
                <h2>Notification Center</h2>
                <p>Send and manage system notifications</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-primary" onclick="document.getElementById('sendNotificationForm').scrollIntoView({ behavior: 'smooth' })">
                    <i class="fas fa-paper-plane"></i>
                    Send Notification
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
            <div class="stat-card total" onclick="setFilter('all', 'all')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Total Notifications</h3>
                        <div class="stat-number"><?php echo $total_notifications; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-bell"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card unread" onclick="setFilter('all', 'unread')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Unread</h3>
                        <div class="stat-number"><?php echo $unread_notifications; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-envelope"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card today">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Today</h3>
                        <div class="stat-number"><?php echo $today_notifications; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card parents" onclick="setFilter('all', 'all', 'parent')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>To Parents</h3>
                        <div class="stat-number"><?php echo $parent_notifications; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-user-friends"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Content Layout -->
        <div class="content-layout">
            <!-- Send Notification Form -->
            <div class="notification-form" id="sendNotificationForm">
                <div class="form-header">
                    <h2><i class="fas fa-paper-plane"></i> Send New Notification</h2>
                </div>
                
                <form method="POST" id="notificationForm">
                    <div class="form-group">
                        <label class="form-label">Notification Title *</label>
                        <input type="text" name="title" class="form-control" required 
                               value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                               placeholder="Enter notification title">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Message *</label>
                        <textarea name="message" class="form-control" required 
                                  placeholder="Enter notification message"><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Recipient Type *</label>
                        <select name="user_type" class="form-control" required id="userTypeSelect" onchange="toggleSpecificUser()">
                            <option value="">Select recipient type...</option>
                            <option value="all_users" <?php echo ($_POST['user_type'] ?? '') === 'all_users' ? 'selected' : ''; ?>>All Users</option>
                            <option value="all_parents" <?php echo ($_POST['user_type'] ?? '') === 'all_parents' ? 'selected' : ''; ?>>All Parents</option>
                            <option value="all_teachers" <?php echo ($_POST['user_type'] ?? '') === 'all_teachers' ? 'selected' : ''; ?>>All Teachers</option>
                            <option value="all_admins" <?php echo ($_POST['user_type'] ?? '') === 'all_admins' ? 'selected' : ''; ?>>All Admins</option>
                            <option value="specific" <?php echo ($_POST['user_type'] ?? '') === 'specific' ? 'selected' : ''; ?>>Specific User</option>
                        </select>
                    </div>
                    
                    <div class="form-group" id="specificUserGroup" style="display: none;">
                        <label class="form-label">Select User *</label>
                        <select name="specific_user" class="form-control" id="specificUserSelect">
                            <option value="">Select user...</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo $user['type'] . '_' . $user['id']; ?>" 
                                        <?php echo ($_POST['specific_user'] ?? '') === ($user['type'] . '_' . $user['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['name']); ?> (<?php echo ucfirst($user['type']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Notification Type</label>
                        <select name="notification_type" class="form-control">
                            <option value="info" <?php echo ($_POST['notification_type'] ?? 'info') === 'info' ? 'selected' : ''; ?>>Information</option>
                            <option value="success" <?php echo ($_POST['notification_type'] ?? '') === 'success' ? 'selected' : ''; ?>>Success</option>
                            <option value="warning" <?php echo ($_POST['notification_type'] ?? '') === 'warning' ? 'selected' : ''; ?>>Warning</option>
                            <option value="error" <?php echo ($_POST['notification_type'] ?? '') === 'error' ? 'selected' : ''; ?>>Error</option>
                            <option value="system" <?php echo ($_POST['notification_type'] ?? '') === 'system' ? 'selected' : ''; ?>>System</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-control">
                            <option value="low" <?php echo ($_POST['priority'] ?? 'normal') === 'low' ? 'selected' : ''; ?>>Low</option>
                            <option value="normal" <?php echo ($_POST['priority'] ?? 'normal') === 'normal' ? 'selected' : ''; ?>>Normal</option>
                            <option value="high" <?php echo ($_POST['priority'] ?? '') === 'high' ? 'selected' : ''; ?>>High</option>
                            <option value="urgent" <?php echo ($_POST['priority'] ?? '') === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                        </select>
                    </div>
                    
                    <button type="submit" name="send_notification" class="btn btn-primary btn-block">
                        <i class="fas fa-paper-plane"></i> Send Notification
                    </button>
                </form>
            </div>

            <!-- Quick Stats & Actions -->
            <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                <!-- Recent Activity -->
                <div style="background: white; padding: 1.5rem; border-radius: 15px; box-shadow: var(--shadow);">
                    <h3 style="margin-bottom: 1rem; color: var(--text); display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-chart-line"></i> Notification Stats
                    </h3>
                    <div style="display: grid; gap: 1rem;">
                        <div style="display: flex; justify-content: between; align-items: center; padding: 0.75rem; background: #f8f9fa; border-radius: 8px;">
                            <span style="font-weight: 600; color: var(--text);">Parents Notified: </span>
                            <span style="font-weight: 700; color: #8e44ad;"><?php echo $parent_notifications; ?></span>
                        </div>
                        <div style="display: flex; justify-content: between; align-items: center; padding: 0.75rem; background: #f8f9fa; border-radius: 8px;">
                            <span style="font-weight: 600; color: var(--text);">Teachers Notified: </span>
                            <span style="font-weight: 700; color: #3498db;"><?php echo $teacher_notifications; ?></span>
                        </div>
                        <div style="display: flex; justify-content: between; align-items: center; padding: 0.75rem; background: #f8f9fa; border-radius: 8px;">
                            <span style="font-weight: 600; color: var(--text);">Delivery Rate: </span>
                            <span style="font-weight: 700; color: var(--success);"> 98%</span>
                        </div>
                    </div>
                </div>

                <!-- Quick Templates -->
                <div style="background: white; padding: 1.5rem; border-radius: 15px; box-shadow: var(--shadow);">
                    <h3 style="margin-bottom: 1rem; color: var(--text); display: flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-bolt"></i> Quick Templates
                    </h3>
                    <div style="display: grid; gap: 0.75rem;">
                        <button type="button" class="btn" style="background: #e3f2fd; color: #1976d2; justify-content: start;" onclick="useTemplate('info', 'System Maintenance', 'The system will be undergoing maintenance tonight from 10 PM to 2 AM. Please save your work.')">
                            <i class="fas fa-tools"></i> Maintenance Alert
                        </button>
                        <button type="button" class="btn" style="background: #e8f5e8; color: #2e7d32; justify-content: start;" onclick="useTemplate('success', 'New Feature Available', 'A new document upload feature is now available in your portal. Check it out!')">
                            <i class="fas fa-star"></i> Feature Update
                        </button>
                        <button type="button" class="btn" style="background: #fff3e0; color: #f57c00; justify-content: start;" onclick="useTemplate('warning', 'Important Reminder', 'Please remember to submit all required documents by the end of this week.')">
                            <i class="fas fa-exclamation-triangle"></i> Important Reminder
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" id="filterForm">
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label">Type Filter</label>
                        <select name="type" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $type_filter === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="info" <?php echo $type_filter === 'info' ? 'selected' : ''; ?>>Information</option>
                            <option value="success" <?php echo $type_filter === 'success' ? 'selected' : ''; ?>>Success</option>
                            <option value="warning" <?php echo $type_filter === 'warning' ? 'selected' : ''; ?>>Warning</option>
                            <option value="error" <?php echo $type_filter === 'error' ? 'selected' : ''; ?>>Error</option>
                            <option value="system" <?php echo $type_filter === 'system' ? 'selected' : ''; ?>>System</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Status Filter</label>
                        <select name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="unread" <?php echo $status_filter === 'unread' ? 'selected' : ''; ?>>Unread</option>
                            <option value="read" <?php echo $status_filter === 'read' ? 'selected' : ''; ?>>Read</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">User Type</label>
                        <select name="user_type" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $user_type_filter === 'all' ? 'selected' : ''; ?>>All Users</option>
                            <option value="parent" <?php echo $user_type_filter === 'parent' ? 'selected' : ''; ?>>Parents</option>
                            <option value="teacher" <?php echo $user_type_filter === 'teacher' ? 'selected' : ''; ?>>Teachers</option>
                            <option value="admin" <?php echo $user_type_filter === 'admin' ? 'selected' : ''; ?>>Admins</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search notifications..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">&nbsp;</label>
                        <a href="notifications.php" class="btn" style="background: var(--light); color: var(--secondary);">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Bulk Actions -->
        <div class="bulk-actions" id="bulkActions">
            <div class="bulk-count" id="bulkCount">0 notifications selected</div>
            <div class="bulk-buttons">
                <button type="button" class="btn-bulk btn-bulk-read" onclick="bulkAction('mark_read')">
                    <i class="fas fa-check"></i> Mark as Read
                </button>
                <button type="button" class="btn-bulk btn-bulk-delete" onclick="bulkAction('delete')">
                    <i class="fas fa-trash"></i> Delete Selected
                </button>
                <button type="button" class="btn-bulk" onclick="clearSelection()" style="background: var(--light); color: var(--secondary);">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>

        <!-- Notifications List -->
        <div class="notifications-container">
            <div class="notifications-header">
                <h2><i class="fas fa-bell"></i> Notifications (<?php echo count($notifications); ?>)</h2>
            </div>
            
            <div class="notifications-list">
                <?php if (empty($notifications)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bell-slash"></i>
                        <h3>No notifications found</h3>
                        <p>No notifications match your current filters.</p>
                    </div>
                <?php else: ?>
                    <form method="POST" id="bulkActionForm">
                        <input type="hidden" name="bulk_action" id="bulkActionType">
                        <div id="bulkSelectedNotifications"></div>
                        
                        <?php foreach ($notifications as $notification): ?>
                            <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>" id="notification-<?php echo $notification['notification_id']; ?>">
                                <input type="checkbox" class="notification-checkbox" name="selected_notifications[]" value="<?php echo $notification['notification_id']; ?>" onchange="updateBulkActions()">
                                
                                <div class="notification-header">
                                    <div class="notification-title">
                                        <h3><?php echo htmlspecialchars($notification['title']); ?></h3>
                                        <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                                            <span class="badge <?php echo getTypeBadge($notification['type']); ?>">
                                                <?php echo getTypeText($notification['type']); ?>
                                            </span>
                                            <span class="badge <?php echo getPriorityBadge($notification['priority']); ?>">
                                                <?php echo getPriorityText($notification['priority']); ?>
                                            </span>
                                            <span class="badge <?php echo getUserTypeBadge($notification['user_type']); ?>">
                                                To: <?php echo getUserTypeText($notification['user_type']); ?>
                                            </span>
                                            <?php if ($notification['user_type'] !== 'system'): ?>
                                                <span style="color: var(--secondary); font-size: 0.9rem;">
                                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($notification['recipient_name']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="notification-meta">
                                        <?php if (!$notification['is_read']): ?>
                                            <span class="badge" style="background: rgba(255, 193, 7, 0.15); color: var(--warning); border: 1px solid rgba(255, 193, 7, 0.3);">
                                                <i class="fas fa-envelope"></i> Unread
                                            </span>
                                        <?php endif; ?>
                                        <span style="color: var(--secondary); font-size: 0.9rem;">
                                            <?php echo $notification['formatted_created_at']; ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="notification-content">
                                    <div class="notification-message">
                                        <?php echo nl2br(htmlspecialchars($notification['message'])); ?>
                                    </div>
                                </div>
                                
                                <div class="notification-footer">
                                    <div class="notification-info">
                                        <div class="info-item">
                                            <span class="info-label">Sent By</span>
                                            <span class="info-value"><?php echo htmlspecialchars($notification['created_by_name'] ?? 'System'); ?></span>
                                        </div>
                                        <?php if ($notification['is_read'] && $notification['formatted_read_at']): ?>
                                            <div class="info-item">
                                                <span class="info-label">Read At</span>
                                                <span class="info-value"><?php echo $notification['formatted_read_at']; ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="notification-actions">
                                        <?php if (!$notification['is_read']): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="notification_id" value="<?php echo $notification['notification_id']; ?>">
                                                <button type="submit" name="mark_as_read" class="btn-action" style="background: rgba(40, 167, 69, 0.15); color: var(--success);" title="Mark as Read">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this notification?');">
                                            <input type="hidden" name="notification_id" value="<?php echo $notification['notification_id']; ?>">
                                            <button type="submit" name="delete_notification" class="btn-action" style="background: rgba(220, 53, 69, 0.15); color: var(--danger);" title="Delete Notification">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Toggle specific user dropdown
        function toggleSpecificUser() {
            const userType = document.getElementById('userTypeSelect').value;
            const specificUserGroup = document.getElementById('specificUserGroup');
            const specificUserSelect = document.getElementById('specificUserSelect');
            
            if (userType === 'specific') {
                specificUserGroup.style.display = 'block';
                specificUserSelect.required = true;
            } else {
                specificUserGroup.style.display = 'none';
                specificUserSelect.required = false;
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleSpecificUser();
        });
        
        // Quick template function
        function useTemplate(type, title, message) {
            document.querySelector('select[name="notification_type"]').value = type;
            document.querySelector('input[name="title"]').value = title;
            document.querySelector('textarea[name="message"]').value = message;
            document.getElementById('notificationForm').scrollIntoView({ behavior: 'smooth' });
        }
        
        // Bulk actions
        function updateBulkActions() {
            const checkboxes = document.querySelectorAll('input[name="selected_notifications[]"]:checked');
            const bulkActions = document.getElementById('bulkActions');
            const bulkCount = document.getElementById('bulkCount');
            
            if (checkboxes.length > 0) {
                bulkActions.classList.add('active');
                bulkCount.textContent = `${checkboxes.length} notification${checkboxes.length > 1 ? 's' : ''} selected`;
                
                // Update selected visual state
                checkboxes.forEach(checkbox => {
                    checkbox.closest('.notification-item').classList.add('selected');
                });
                
                // Remove selected state from unchecked
                document.querySelectorAll('input[name="selected_notifications[]"]:not(:checked)').forEach(checkbox => {
                    checkbox.closest('.notification-item').classList.remove('selected');
                });
            } else {
                bulkActions.classList.remove('active');
                document.querySelectorAll('.notification-item').forEach(item => {
                    item.classList.remove('selected');
                });
            }
        }
        
        function bulkAction(action) {
            const checkboxes = document.querySelectorAll('input[name="selected_notifications[]"]:checked');
            const selectedIds = Array.from(checkboxes).map(cb => cb.value);
            
            if (selectedIds.length === 0) return;
            
            // Set up bulk action form
            document.getElementById('bulkActionType').value = action;
            const selectedContainer = document.getElementById('bulkSelectedNotifications');
            selectedContainer.innerHTML = '';
            
            selectedIds.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_notifications[]';
                input.value = id;
                selectedContainer.appendChild(input);
            });
            
            // Confirm destructive actions
            if (action === 'delete') {
                if (!confirm(`Are you sure you want to delete ${selectedIds.length} notification${selectedIds.length > 1 ? 's' : ''}?`)) {
                    return;
                }
            }
            
            // Submit the form
            document.getElementById('bulkActionForm').submit();
        }
        
        function clearSelection() {
            document.querySelectorAll('input[name="selected_notifications[]"]').forEach(checkbox => {
                checkbox.checked = false;
            });
            updateBulkActions();
        }
        
        // Filter functions
        function setFilter(type, status, userType = 'all') {
            const url = new URL(window.location);
            if (type !== 'all') url.searchParams.set('type', type);
            if (status !== 'all') url.searchParams.set('status', status);
            if (userType !== 'all') url.searchParams.set('user_type', userType);
            window.location.href = url.toString();
        }
        
        // Show checkboxes on hover
        document.addEventListener('DOMContentLoaded', function() {
            const notificationItems = document.querySelectorAll('.notification-item');
            notificationItems.forEach(item => {
                item.addEventListener('mouseenter', function() {
                    const checkbox = this.querySelector('.notification-checkbox');
                    if (checkbox) {
                        checkbox.style.opacity = '1';
                    }
                });
                
                item.addEventListener('mouseleave', function() {
                    const checkbox = this.querySelector('.notification-checkbox');
                    if (checkbox && !checkbox.checked) {
                        checkbox.style.opacity = '0';
                    }
                });
            });
        });
    </script>
</body>
</html>