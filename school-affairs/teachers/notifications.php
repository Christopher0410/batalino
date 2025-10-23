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