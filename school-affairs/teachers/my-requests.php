<?php
// teacher/my-requests.php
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

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters - FIXED: Using correct column names
$where_conditions = ["ir.teacher_id = ?"];
$params = [$current_user['id']];

if ($status_filter !== 'all') {
    $where_conditions[] = "ir.status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $where_conditions[] = "(i.item_name LIKE ? OR ir.purpose LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get teacher's requests - FIXED: Corrected column names and table aliases
$query = "
    SELECT ir.*, 
           i.item_name, i.item_description, i.category, i.quantity_available as current_stock,
           t.teacher_firstname, t.teacher_lastname,
           DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed,
           DATE_FORMAT(ir.created_at, '%M %e, %Y at %l:%i %p') as formatted_requested_at,
           DATE_FORMAT(ir.updated_at, '%M %e, %Y at %l:%i %p') as formatted_updated_at
    FROM item_requests ir
    JOIN inventory_items i ON ir.item_id = i.item_id
    JOIN teacher t ON ir.teacher_id = t.teacher_id
    $where_clause
    ORDER BY ir.created_at DESC
";

$requests = $db->getAll($query, $params);

// Get request stats - FIXED: Using correct table and column names
$total_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE teacher_id = ?", [$current_user['id']])['count'] ?? 0;
$pending_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE teacher_id = ? AND status = 'pending'", [$current_user['id']])['count'] ?? 0;
$approved_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE teacher_id = ? AND status = 'approved'", [$current_user['id']])['count'] ?? 0;
$rejected_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE teacher_id = ? AND status = 'rejected'", [$current_user['id']])['count'] ?? 0;
$fulfilled_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE teacher_id = ? AND status = 'fulfilled'", [$current_user['id']])['count'] ?? 0;

// Function to get status badge class
function getRequestStatusBadge($status) {
    switch ($status) {
        case 'pending': return 'status-pending';
        case 'approved': return 'status-approved';
        case 'rejected': return 'status-rejected';
        case 'fulfilled': return 'status-fulfilled';
        default: return 'status-pending';
    }
}

// Function to get status text
function getRequestStatusText($status) {
    switch ($status) {
        case 'pending': return 'Pending Review';
        case 'approved': return 'Approved';
        case 'rejected': return 'Rejected';
        case 'fulfilled': return 'Fulfilled';
        default: return ucfirst($status);
    }
}

// Function to get urgency badge - FIXED: Handle missing urgency gracefully
function getUrgencyBadge($urgency) {
    if (empty($urgency)) {
        return 'urgency-medium';
    }
    switch ($urgency) {
        case 'low': return 'urgency-low';
        case 'medium': return 'urgency-medium';
        case 'high': return 'urgency-high';
        case 'critical': return 'urgency-critical';
        default: return 'urgency-medium';
    }
}

// Function to get urgency text - FIXED: Handle missing urgency gracefully
function getUrgencyText($urgency) {
    if (empty($urgency)) {
        return 'Medium Priority';
    }
    switch ($urgency) {
        case 'low': return 'Low Priority';
        case 'medium': return 'Medium Priority';
        case 'high': return 'High Priority';
        case 'critical': return 'Critical';
        default: return 'Medium Priority';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Requests - Teacher Dashboard</title>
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
        .stat-card.pending { border-left-color: #f39c12; }
        .stat-card.approved { border-left-color: #27ae60; }
        .stat-card.rejected { border-left-color: #e74c3c; }
        .stat-card.fulfilled { border-left-color: #8e44ad; }
        
        .stat-content { display: flex; justify-content: space-between; align-items: center; }
        .stat-text h3 { font-size: 0.9rem; color: #6c757d; margin-bottom: 0.5rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-number { font-size: 2rem; font-weight: 800; color: #2c3e50; }
        .stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
        .stat-card.total .stat-icon { background: #d6eaf8; color: #3498db; }
        .stat-card.pending .stat-icon { background: #fdebd0; color: #f39c12; }
        .stat-card.approved .stat-icon { background: #d5f4e6; color: #27ae60; }
        .stat-card.rejected .stat-icon { background: #fadbd8; color: #e74c3c; }
        .stat-card.fulfilled .stat-icon { background: #e8daef; color: #8e44ad; }
        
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
        
        /* Requests List */
        .requests-container { background: white; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); overflow: hidden; }
        .requests-header { padding: 1.5rem; background: linear-gradient(135deg, #8e44ad 0%, #9b59b6 100%); color: white; }
        .requests-header h2 { font-size: 1.3rem; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 0.75rem; }
        
        .requests-list { padding: 0; }
        .request-item { padding: 1.5rem; border-bottom: 1px solid #e9ecef; transition: background-color 0.3s ease; }
        .request-item:hover { background: #f8f9fa; }
        .request-item:last-child { border-bottom: none; }
        
        .request-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem; }
        .request-title { flex: 1; }
        .request-title h3 { font-size: 1.2rem; font-weight: 700; color: #2c3e50; margin-bottom: 0.5rem; }
        .request-meta { display: flex; align-items: center; gap: 1rem; }
        
        .request-details { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 1.5rem; margin-bottom: 1rem; }
        .detail-group { display: flex; flex-direction: column; gap: 0.5rem; }
        .detail-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .detail-value { color: #2c3e50; font-weight: 500; }
        
        .request-purpose { background: #f8f9fa; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .purpose-text { color: #2c3e50; line-height: 1.6; }
        
        .request-footer { display: flex; justify-content: space-between; align-items: center; padding-top: 1rem; border-top: 1px solid #e9ecef; }
        .request-dates { display: flex; gap: 2rem; }
        .date-item { display: flex; flex-direction: column; }
        .date-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; }
        .date-value { color: #2c3e50; font-size: 0.9rem; }
        
        /* Status Badges */
        .status-badge, .urgency-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .status-pending { background: rgba(243, 156, 18, 0.15); color: #f39c12; border: 1px solid rgba(243, 156, 18, 0.3); }
        .status-approved { background: rgba(39, 174, 96, 0.15); color: #27ae60; border: 1px solid rgba(39, 174, 96, 0.3); }
        .status-rejected { background: rgba(231, 76, 60, 0.15); color: #e74c3c; border: 1px solid rgba(231, 76, 60, 0.3); }
        .status-fulfilled { background: rgba(52, 152, 219, 0.15); color: #3498db; border: 1px solid rgba(52, 152, 219, 0.3); }
        
        .urgency-low { background: rgba(46, 204, 113, 0.15); color: #2ecc71; border: 1px solid rgba(46, 204, 113, 0.3); }
        .urgency-medium { background: rgba(52, 152, 219, 0.15); color: #3498db; border: 1px solid rgba(52, 152, 219, 0.3); }
        .urgency-high { background: rgba(243, 156, 18, 0.15); color: #f39c12; border: 1px solid rgba(243, 156, 18, 0.3); }
        .urgency-critical { background: rgba(231, 76, 60, 0.15); color: #e74c3c; border: 1px solid rgba(231, 76, 60, 0.3); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 3rem 2rem; color: #6c757d; }
        .empty-state i { font-size: 4rem; margin-bottom: 1rem; color: #bdc3c7; }
        .empty-state h3 { font-size: 1.5rem; margin-bottom: 0.5rem; color: #2c3e50; }
        
        /* Debug Info - Remove this after testing */
        .debug-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            font-family: monospace;
            font-size: 0.9rem;
        }
        
        /* Responsive Design */
        @media (max-width: 1024px) {
            .request-details { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; padding: 1rem; }
            .stats-cards { grid-template-columns: 1fr; }
            .filters-grid { grid-template-columns: 1fr; }
            .request-header { flex-direction: column; gap: 1rem; }
            .request-meta { align-self: flex-start; }
            .request-footer { flex-direction: column; gap: 1rem; align-items: flex-start; }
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
                <a href="my-requests.php" class="menu-item active">
                    <i class="fas fa-history"></i>
                    <span>My Requests</span>
                </a>
            </div>

            <div class="menu-section">
                <h3>Notifications</h3>
                <a href="notifications.php" class="menu-item">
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
            <h1>My Requests</h1>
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
            <h1>Inventory Requests History</h1>
            <p>Track and manage your item requests</p>
        </div>

        <!-- Debug Info - Remove this section after testing -->
        <?php if (empty($requests)): ?>
        <div class="debug-info">
            <strong>Debug Information:</strong><br>
            Teacher ID: <?php echo $current_user['id']; ?><br>
            Total Requests in DB: <?php echo $total_requests; ?><br>
            Query: <?php echo htmlspecialchars($query); ?><br>
            Params: <?php echo implode(', ', $params); ?><br>
            Where Clause: <?php echo $where_clause; ?>
        </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-cards">
            <div class="stat-card total" onclick="setFilter('all')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Total Requests</h3>
                        <div class="stat-number"><?php echo $total_requests; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card pending" onclick="setFilter('pending')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Pending</h3>
                        <div class="stat-number"><?php echo $pending_requests; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card approved" onclick="setFilter('approved')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Approved</h3>
                        <div class="stat-number"><?php echo $approved_requests; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card fulfilled" onclick="setFilter('fulfilled')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Fulfilled</h3>
                        <div class="stat-number"><?php echo $fulfilled_requests; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-box"></i>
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
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Requests</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            <option value="fulfilled" <?php echo $status_filter === 'fulfilled' ? 'selected' : ''; ?>>Fulfilled</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search by item or purpose..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">&nbsp;</label>
                        <a href="my-requests.php" class="btn" style="background: #e9ecef; color: #6c757d;">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Requests List -->
        <div class="requests-container">
            <div class="requests-header">
                <h2><i class="fas fa-history"></i> Request History (<?php echo count($requests); ?>)</h2>
            </div>
            
            <div class="requests-list">
                <?php if (empty($requests)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No requests found</h3>
                        <p>No requests match your current filters.</p>
                        <a href="request-items.php" class="btn btn-primary" style="margin-top: 1rem;">
                            <i class="fas fa-plus"></i>
                            Make Your First Request
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($requests as $request): ?>
                        <div class="request-item">
                            <div class="request-header">
                                <div class="request-title">
                                    <h3><?php echo htmlspecialchars($request['item_name']); ?></h3>
                                    <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                                        <span class="detail-label">Category:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($request['category'] ?? 'General'); ?></span>
                                        <span class="detail-label" style="margin-left: 1rem;">Requested:</span>
                                        <span class="detail-value"><?php echo $request['quantity_requested']; ?> units</span>
                                    </div>
                                </div>
                                <div class="request-meta">
                                    <span class="status-badge <?php echo getRequestStatusBadge($request['status']); ?>">
                                        <?php echo getRequestStatusText($request['status']); ?>
                                    </span>
                                    <span class="urgency-badge <?php echo getUrgencyBadge($request['urgency'] ?? 'medium'); ?>">
                                        <?php echo getUrgencyText($request['urgency'] ?? 'medium'); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <?php if (!empty($request['purpose'])): ?>
                                <div class="request-purpose">
                                    <div class="detail-label">Purpose</div>
                                    <div class="purpose-text"><?php echo nl2br(htmlspecialchars($request['purpose'])); ?></div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="request-details">
                                <div class="detail-group">
                                    <div class="detail-label">Current Stock</div>
                                    <div class="detail-value"><?php echo $request['current_stock']; ?> units available</div>
                                </div>
                                
                                <div class="detail-group">
                                    <div class="detail-label">Needed By</div>
                                    <div class="detail-value">
                                        <?php echo $request['needed_date'] ? date('M j, Y', strtotime($request['needed_date'])) : 'Not specified'; ?>
                                    </div>
                                </div>
                                
                                <div class="detail-group">
                                    <div class="detail-label">Request ID</div>
                                    <div class="detail-value">#<?php echo $request['request_id']; ?></div>
                                </div>
                            </div>
                            
                            <?php if (!empty($request['admin_notes'])): ?>
                                <div style="background: #fff3cd; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; border-left: 4px solid #ffc107;">
                                    <div class="detail-label">Admin Notes</div>
                                    <div class="purpose-text"><?php echo nl2br(htmlspecialchars($request['admin_notes'])); ?></div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="request-footer">
                                <div class="request-dates">
                                    <div class="date-item">
                                        <span class="date-label">Requested</span>
                                        <span class="date-value"><?php echo $request['formatted_requested_at']; ?></span>
                                    </div>
                                    <?php if ($request['formatted_updated_at'] && $request['formatted_updated_at'] !== $request['formatted_requested_at']): ?>
                                        <div class="date-item">
                                            <span class="date-label">Last Updated</span>
                                            <span class="date-value"><?php echo $request['formatted_updated_at']; ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($request['status'] === 'approved'): ?>
                                    <div style="color: #27ae60; font-weight: 600; display: flex; align-items: center; gap: 0.5rem;">
                                        <i class="fas fa-check-circle"></i>
                                        Ready for pickup
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function setFilter(status) {
            const url = new URL(window.location);
            url.searchParams.set('status', status);
            window.location.href = url.toString();
        }
        
        // Add hover effects to request items
        document.addEventListener('DOMContentLoaded', function() {
            const requestItems = document.querySelectorAll('.request-item');
            requestItems.forEach(item => {
                item.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateX(5px)';
                });
                item.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateX(0)';
                });
            });
        });
    </script>
</body>
</html>