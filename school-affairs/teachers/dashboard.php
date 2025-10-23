<?php
// teacher/notifications.php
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

// Handle notification actions
$message = '';
$message_type = '';

// Mark notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_as_read'])) {
    $notification_id = (int)$_POST['notification_id'];
    
    $query = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ? AND user_id = ? AND user_type = 'teacher'";
    $result = $db->update($query, [$notification_id, $current_user['id']]);
    
    if ($result) {
        $message = "Notification marked as read!";
        $message_type = "success";
    }
}

// Mark all as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    $query = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND user_type = 'teacher' AND is_read = 0";
    $result = $db->update($query, [$current_user['id']]);
    
    if ($result) {
        $message = "All notifications marked as read!";
        $message_type = "success";
    }
}

// Delete notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notification'])) {
    $notification_id = (int)$_POST['notification_id'];
    
    $query = "DELETE FROM notifications WHERE notification_id = ? AND user_id = ? AND user_type = 'teacher'";
    $result = $db->update($query, [$notification_id, $current_user['id']]);
    
    if ($result) {
        $message = "Notification deleted successfully!";
        $message_type = "success";
    } else {
        $message = "Error deleting notification. Please try again.";
        $message_type = "error";
    }
}

// Get filter parameters
$type_filter = $_GET['type'] ?? 'all';
$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$where_conditions = ["n.user_id = ?", "n.user_type = 'teacher'"];
$params = [$current_user['id']];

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

// Get teacher's notifications
$query = "
    SELECT n.*, 
           a.name as created_by_name,
           DATE_FORMAT(n.created_at, '%M %e, %Y at %l:%i %p') as formatted_created_at,
           DATE_FORMAT(n.read_at, '%M %e, %Y at %l:%i %p') as formatted_read_at
    FROM notifications n
    LEFT JOIN admin a ON n.created_by = a.admin_id
    $where_clause
    ORDER BY n.created_at DESC
";

$notifications = $db->getAll($query, $params);

// Get notification stats
$total_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = 'teacher'", [$current_user['id']])['count'] ?? 0;
$unread_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = 'teacher' AND is_read = 0", [$current_user['id']])['count'] ?? 0;
$today_notifications = $db->getSingle("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = 'teacher' AND DATE(created_at) = CURDATE()", [$current_user['id']])['count'] ?? 0;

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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Teacher Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; color: #333; display: flex; min-height: 100vh; }
        
        /* Sidebar Styles */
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
        .profile-avatar { width: 45px; height: 45px; background: #8e44ad; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.2rem; }
        .profile-info h4 { margin-bottom: 0.25rem; color: #2c3e50; }
        .profile-info p { color: #6c757d; font-size: 0.9rem; }
        
        /* Page Header */
        .page-header { margin-bottom: 2rem; }
        .page-header h1 { font-size: 2.5rem; color: #2c3e50; margin-bottom: 0.5rem; }
        .page-header p { color: #6c757d; font-size: 1.1rem; }
        
        /* Stats Cards */
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); border-left: 4px solid; transition: transform 0.3s ease; cursor: pointer; }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-card.total { border-left-color: #3498db; }
        .stat-card.unread { border-left-color: #f39c12; }
        .stat-card.today { border-left-color: #27ae60; }
        
        .stat-content { display: flex; justify-content: space-between; align-items: center; }
        .stat-text h3 { font-size: 0.9rem; color: #6c757d; margin-bottom: 0.5rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-number { font-size: 2rem; font-weight: 800; color: #2c3e50; }
        .stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
        .stat-card.total .stat-icon { background: #d6eaf8; color: #3498db; }
        .stat-card.unread .stat-icon { background: #fdebd0; color: #f39c12; }
        .stat-card.today .stat-icon { background: #d5f4e6; color: #27ae60; }
        
        /* Filters Section */
        .filters-section { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .filters-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end; }
        .form-group { margin-bottom: 0; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #8e44ad; }
        
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #8e44ad; color: white; }
        .btn-primary:hover { background: #7d3c98; transform: translateY(-2px); }
        .btn-icon { padding: 0.75rem; border-radius: 8px; }
        
        /* Notifications List */
        .notifications-container { background: white; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); overflow: hidden; }
        .notifications-header { padding: 1.5rem; background: linear-gradient(135deg, #8e44ad 0%, #9b59b6 100%); color: white; display: flex; justify-content: between; align-items: center; }
        .notifications-header h2 { font-size: 1.3rem; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 0.75rem; }
        
        .notifications-list { padding: 0; }
        .notification-item { padding: 1.5rem; border-bottom: 1px solid #e9ecef; transition: background-color 0.3s ease; }
        .notification-item:hover { background: #f8f9fa; }
        .notification-item:last-child { border-bottom: none; }
        .notification-item.unread { background: #f8f9fa; border-left: 4px solid #8e44ad; }

        .notification-header { display: flex; justify-content: between; align-items: start; margin-bottom: 1rem; }
        .notification-title { flex: 1; }
        .notification-title h3 { font-size: 1.2rem; font-weight: 700; color: #2c3e50; margin-bottom: 0.5rem; }
        .notification-meta { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }

        .notification-content { margin-bottom: 1rem; }
        .notification-message { color: #2c3e50; line-height: 1.6; margin-bottom: 1rem; }

        .notification-footer { display: flex; justify-content: space-between; align-items: center; padding-top: 1rem; border-top: 1px solid #e9ecef; }
        .notification-info { display: flex; gap: 2rem; }
        .info-item { display: flex; flex-direction: column; }
        .info-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; margin-bottom: 0.25rem; }
        .info-value { color: #2c3e50; font-size: 0.9rem; }

        .notification-actions { display: flex; gap: 0.5rem; }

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

        /* Action Buttons */
        .btn-action {
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .btn-mark-read { background: rgba(40, 167, 69, 0.15); color: #27ae60; }
        .btn-delete { background: rgba(220, 53, 69, 0.15); color: #e74c3c; }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        /* Alert Styles */
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Empty State */
        .empty-state { text-align: center; padding: 3rem 2rem; color: #6c757d; }
        .empty-state i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        .empty-state h3 { font-size: 1.5rem; margin-bottom: 0.5rem; color: #2c3e50; }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; padding: 1rem; }
            .stats-cards { grid-template-columns: 1fr; }
            .filters-grid { grid-template-columns: 1fr; }
            .notification-header { flex-direction: column; gap: 1rem; }
            .notification-footer { flex-direction: column; gap: 1rem; align-items: flex-start; }
            .notification-info { flex-direction: column; gap: 1rem; }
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
                <h3>Inventory</h3>
                <a href="request-items.php" class="menu-item">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Request Items</span>
                </a>
                <a href="my-requests.php" class="menu-item">
                    <i class="fas fa-history"></i>
                    <span>My Requests</span>
                </a>
            </div>

            <div class="menu-section">
                <h3>Notifications</h3>
                <a href="notifications.php" class="menu-item active">
                    <i class="fas fa-bell"></i>
                    <span>My Notifications</span>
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
            <h1>My Notifications</h1>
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

        <!-- Page Header -->
        <div class="page-header">
            <h1>Notifications</h1>
            <p>Stay updated with school announcements and important information</p>
        </div>

        <!-- Success/Error Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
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
                        <?php if ($unread_notifications > 0): ?>
                            <form method="POST" style="display: inline;">
                                <button type="submit" name="mark_all_read" class="btn" style="background: #27ae60; color: white;">
                                    <i class="fas fa-check-double"></i> Mark All as Read
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- Notifications List -->
        <div class="notifications-container">
            <div class="notifications-header">
                <h2><i class="fas fa-bell"></i> My Notifications (<?php echo count($notifications); ?>)</h2>
            </div>
            
            <div class="notifications-list">
                <?php if (empty($notifications)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bell-slash"></i>
                        <h3>No notifications found</h3>
                        <p>You're all caught up! No notifications match your current filters.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($notifications as $notification): ?>
                        <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>">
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
                                        <?php if (!$notification['is_read']): ?>
                                            <span class="badge" style="background: rgba(255, 193, 7, 0.15); color: #f39c12; border: 1px solid rgba(255, 193, 7, 0.3);">
                                                <i class="fas fa-envelope"></i> Unread
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="notification-meta">
                                    <span style="color: #6c757d; font-size: 0.9rem;">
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
                                            <button type="submit" name="mark_as_read" class="btn-action btn-mark-read" title="Mark as Read">
                                                <i class="fas fa-check"></i> Mark Read
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this notification?');">
                                        <input type="hidden" name="notification_id" value="<?php echo $notification['notification_id']; ?>">
                                        <button type="submit" name="delete_notification" class="btn-action btn-delete" title="Delete Notification">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function setFilter(type, status) {
            const url = new URL(window.location);
            if (type !== 'all') url.searchParams.set('type', type);
            if (status !== 'all') url.searchParams.set('status', status);
            window.location.href = url.toString();
        }
        
        // Auto-mark as read when notification is viewed for a few seconds
        document.addEventListener('DOMContentLoaded', function() {
            const unreadNotifications = document.querySelectorAll('.notification-item.unread');
            
            unreadNotifications.forEach(notification => {
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            // Notification is in viewport
                            setTimeout(() => {
                                const form = notification.querySelector('form[action*="mark_as_read"]');
                                if (form) {
                                    // Optional: Auto-mark as read after 3 seconds of viewing
                                    // form.submit();
                                }
                            }, 3000);
                        }
                    });
                });
                
                observer.observe(notification);
            });
        });
    </script>
</body>
</html>