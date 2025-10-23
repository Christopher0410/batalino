<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/database.php';

// Check if user is logged in and is admin/staff
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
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

// Handle form actions via modals
$message = '';
$message_type = '';

// Approve/Reject request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['handle_request'])) {
    $request_id = (int)$_POST['request_id'];
    $action = $_POST['action'];
    $admin_notes = trim($_POST['admin_notes'] ?? '');
    
    if ($action === 'approve') {
        // Get request details
        $request = $db->getSingle("SELECT * FROM item_requests WHERE request_id = ?", [$request_id]);
        
        if ($request) {
            // Check if enough stock is available
            $item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$request['item_id']]);
            
            if ($item['quantity_available'] >= $request['quantity_requested']) {
                // Update request status
                $db->update("UPDATE item_requests SET status = 'approved', admin_notes = ? WHERE request_id = ?", [$admin_notes, $request_id]);
                
                // Update inventory quantity
                $db->update("UPDATE inventory_items SET quantity_available = quantity_available - ? WHERE item_id = ?", 
                           [$request['quantity_requested'], $request['item_id']]);
                
                // Update inventory status if needed
                $updated_item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$request['item_id']]);
                $new_status = 'available';
                if ($updated_item['quantity_available'] == 0) {
                    $new_status = 'out_of_stock';
                } elseif ($updated_item['quantity_available'] <= $updated_item['minimum_stock']) {
                    $new_status = 'low_stock';
                }
                $db->update("UPDATE inventory_items SET status = ? WHERE item_id = ?", [$new_status, $request['item_id']]);
                
                // Create notification for teacher
                $notification_message = "Your request for {$request['quantity_requested']} {$item['item_name']} has been approved. " . $admin_notes;
                $db->insert("INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type, is_read, created_at) 
                           VALUES (?, 'teacher', 'Request Approved', ?, 'item_request', ?, 'item_request', 0, NOW())", 
                           [$request['teacher_id'], $notification_message, $request_id]);
                
                $message = "Request approved successfully! Inventory updated.";
                $message_type = "success";
            } else {
                $message = "Cannot approve request. Insufficient stock available.";
                $message_type = "error";
            }
        }
    } elseif ($action === 'reject') {
        $db->update("UPDATE item_requests SET status = 'rejected', admin_notes = ? WHERE request_id = ?", [$admin_notes, $request_id]);
        
        // Create notification for teacher
        $request = $db->getSingle("SELECT * FROM item_requests WHERE request_id = ?", [$request_id]);
        $item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$request['item_id']]);
        $notification_message = "Your request for {$request['quantity_requested']} {$item['item_name']} has been rejected. Reason: " . $admin_notes;
        $db->insert("INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type, is_read, created_at) 
                   VALUES (?, 'teacher', 'Request Rejected', ?, 'item_request', ?, 'item_request', 0, NOW())", 
                   [$request['teacher_id'], $notification_message, $request_id]);
        
        $message = "Request rejected successfully!";
        $message_type = "success";
    } elseif ($action === 'fulfill') {
        $db->update("UPDATE item_requests SET status = 'fulfilled', admin_notes = ? WHERE request_id = ?", [$admin_notes, $request_id]);
        $message = "Request marked as fulfilled!";
        $message_type = "success";
    }
}

// Delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_request'])) {
    $request_id = (int)$_POST['request_id'];
    
    $result = $db->update("DELETE FROM item_requests WHERE request_id = ?", [$request_id]);
    
    if ($result) {
        $message = "Request deleted successfully!";
        $message_type = "success";
    } else {
        $message = "Error deleting request. Please try again.";
        $message_type = "error";
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$teacher_filter = $_GET['teacher'] ?? 'all';
$urgency_filter = $_GET['urgency'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$where_conditions = [];
$params = [];

if ($status_filter !== 'all') {
    $where_conditions[] = "ir.status = ?";
    $params[] = $status_filter;
}

if ($teacher_filter !== 'all') {
    $where_conditions[] = "ir.teacher_id = ?";
    $params[] = $teacher_filter;
}

if ($urgency_filter !== 'all') {
    if ($urgency_filter === 'urgent') {
        $where_conditions[] = "DATEDIFF(ir.needed_date, CURDATE()) <= 3";
    } elseif ($urgency_filter === 'upcoming') {
        $where_conditions[] = "DATEDIFF(ir.needed_date, CURDATE()) BETWEEN 4 AND 7";
    } elseif ($urgency_filter === 'future') {
        $where_conditions[] = "DATEDIFF(ir.needed_date, CURDATE()) > 7";
    }
}

if (!empty($search)) {
    $where_conditions[] = "(i.item_name LIKE ? OR ir.purpose LIKE ? OR t.teacher_firstname LIKE ? OR t.teacher_lastname LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get item requests with related data - FIXED: Added urgency field
$query = "SELECT ir.*, 
                 i.item_name, i.item_description, i.quantity_available as current_stock, i.minimum_stock,
                 t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                 DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed
          FROM item_requests ir 
          JOIN inventory_items i ON ir.item_id = i.item_id 
          JOIN teacher t ON ir.teacher_id = t.teacher_id 
          $where_clause 
          ORDER BY 
            CASE 
                WHEN ir.status = 'pending' THEN 1
                WHEN ir.status = 'approved' THEN 2
                WHEN ir.status = 'fulfilled' THEN 3
                ELSE 4
            END,
            ir.needed_date ASC";

$item_requests = $db->getAll($query, $params);

// Get teachers for filter
$teachers = $db->getAll("SELECT teacher_id, teacher_firstname, teacher_lastname FROM teacher ORDER BY teacher_firstname, teacher_lastname");

// Get stats for cards
$total_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests")['count'] ?? 0;
$pending_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'pending'")['count'] ?? 0;
$approved_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'approved'")['count'] ?? 0;
$fulfilled_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'fulfilled'")['count'] ?? 0;

// Urgent requests (needed within 3 days)
$urgent_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'pending' AND DATEDIFF(needed_date, CURDATE()) <= 3")['count'] ?? 0;

// Get request for viewing (if requested via modal)
$view_request = null;
if (isset($_GET['view_id'])) {
    $view_id = (int)$_GET['view_id'];
    $view_request = $db->getSingle("SELECT ir.*, 
                                           i.item_name, i.item_description, i.quantity_available as current_stock, i.minimum_stock,
                                           t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                                           DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed
                                    FROM item_requests ir 
                                    JOIN inventory_items i ON ir.item_id = i.item_id 
                                    JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                    WHERE ir.request_id = ?", [$view_id]);
}

// Get request for approval (if requested via modal)
$approve_request = null;
if (isset($_GET['approve_id'])) {
    $approve_id = (int)$_GET['approve_id'];
    $approve_request = $db->getSingle("SELECT ir.*, 
                                              i.item_name, i.item_description, i.quantity_available as current_stock, i.minimum_stock,
                                              t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                                              DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed
                                       FROM item_requests ir 
                                       JOIN inventory_items i ON ir.item_id = i.item_id 
                                       JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                       WHERE ir.request_id = ?", [$approve_id]);
}

// Get request for rejection (if requested via modal)
$reject_request = null;
if (isset($_GET['reject_id'])) {
    $reject_id = (int)$_GET['reject_id'];
    $reject_request = $db->getSingle("SELECT ir.*, 
                                             i.item_name, i.item_description, i.quantity_available as current_stock, i.minimum_stock,
                                             t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                                             DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed
                                      FROM item_requests ir 
                                      JOIN inventory_items i ON ir.item_id = i.item_id 
                                      JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                      WHERE ir.request_id = ?", [$reject_id]);
}

// Get request for fulfillment (if requested via modal)
$fulfill_request = null;
if (isset($_GET['fulfill_id'])) {
    $fulfill_id = (int)$_GET['fulfill_id'];
    $fulfill_request = $db->getSingle("SELECT ir.*, 
                                              i.item_name, i.item_description, i.quantity_available as current_stock, i.minimum_stock,
                                              t.teacher_firstname, t.teacher_lastname, t.email as teacher_email,
                                              DATEDIFF(ir.needed_date, CURDATE()) as days_until_needed
                                       FROM item_requests ir 
                                       JOIN inventory_items i ON ir.item_id = i.item_id 
                                       JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                       WHERE ir.request_id = ?", [$fulfill_id]);
}

// Get request for deletion (if requested via modal)
$delete_request = null;
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    $delete_request = $db->getSingle("SELECT ir.*, 
                                             i.item_name, i.item_description,
                                             t.teacher_firstname, t.teacher_lastname
                                      FROM item_requests ir 
                                      JOIN inventory_items i ON ir.item_id = i.item_id 
                                      JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                      WHERE ir.request_id = ?", [$delete_id]);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Item Requests - School Affairs Portal</title>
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
        .stat-card.pending { border-left-color: var(--warning); }
        .stat-card.approved { border-left-color: var(--success); }
        .stat-card.fulfilled { border-left-color: var(--primary-light); }
        .stat-card.urgent { border-left-color: var(--danger); }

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
        .stat-card.pending .stat-icon { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .stat-card.approved .stat-icon { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .stat-card.fulfilled .stat-icon { background: rgba(32, 201, 151, 0.15); color: var(--primary-light); }
        .stat-card.urgent .stat-icon { background: rgba(220, 53, 69, 0.15); color: var(--danger); }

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

        /* Requests Table */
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

        .requests-table {
            width: 100%;
            border-collapse: collapse;
        }

        .requests-table th {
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

        .requests-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .requests-table tr:hover {
            background: var(--light);
        }

        .requests-table tr:last-child td {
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

        .status-pending {
            background: rgba(255, 193, 7, 0.15);
            color: var(--warning);
            border: 1px solid rgba(255, 193, 7, 0.3);
        }

        .status-approved {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .status-rejected {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.3);
        }

        .status-fulfilled {
            background: rgba(32, 201, 151, 0.15);
            color: var(--primary-light);
            border: 1px solid rgba(32, 201, 151, 0.3);
        }

        /* Urgency Badges */
        .urgency-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
        }

        .urgency-high {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.3);
        }

        .urgency-medium {
            background: rgba(255, 193, 7, 0.15);
            color: var(--warning);
            border: 1px solid rgba(255, 193, 7, 0.3);
        }

        .urgency-low {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-action {
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .btn-view { background: rgba(23, 162, 184, 0.15); color: var(--info); }
        .btn-approve { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .btn-reject { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .btn-fulfill { background: rgba(32, 201, 151, 0.15); color: var(--primary-light); }
        .btn-delete { background: rgba(220, 53, 69, 0.15); color: var(--danger); }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        /* Stock Warning */
        .stock-warning {
            color: var(--danger);
            font-weight: 600;
            font-size: 0.8rem;
            margin-top: 0.25rem;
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
            max-width: 700px;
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

        /* Request Details */
        .request-details {
            display: grid;
            gap: 1.5rem;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .detail-item {
            padding: 1rem;
            background: var(--light);
            border-radius: 10px;
            border-left: 4px solid var(--primary);
        }

        .detail-label {
            font-weight: 600;
            color: var(--secondary);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .detail-value {
            font-weight: 700;
            color: var(--text);
            font-size: 1.1rem;
        }

        .purpose-box {
            grid-column: 1 / -1;
            padding: 1.5rem;
            background: var(--light);
            border-radius: 10px;
            border-left: 4px solid var(--info);
        }

        .purpose-box .detail-label {
            font-size: 1rem;
        }

        .purpose-text {
            line-height: 1.6;
            color: var(--text);
        }

        /* Form Styles */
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

        /* Form Submission */
        .form-submission {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .form-submission input[type="hidden"] {
            display: none;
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
            .detail-grid {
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
            .stats-cards {
                grid-template-columns: 1fr;
            }
            .filters-grid {
                grid-template-columns: 1fr;
            }
            .action-buttons {
                flex-direction: column;
            }
            .requests-table {
                font-size: 0.9rem;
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
                <a href="item-requests.php" class="menu-item active">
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
            <h1>Item Requests Management</h1>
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
                <h2>Item Requests</h2>
                <p>Review and manage teacher requests for classroom supplies and materials</p>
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
            
            <div class="stat-card urgent" onclick="setUrgencyFilter('urgent')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Urgent</h3>
                        <div class="stat-number"><?php echo $urgent_requests; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" id="filterForm">
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            <option value="fulfilled" <?php echo $status_filter === 'fulfilled' ? 'selected' : ''; ?>>Fulfilled</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Teacher</label>
                        <select name="teacher" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $teacher_filter === 'all' ? 'selected' : ''; ?>>All Teachers</option>
                            <?php foreach ($teachers as $teacher): ?>
                                <option value="<?php echo $teacher['teacher_id']; ?>" 
                                    <?php echo $teacher_filter == $teacher['teacher_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($teacher['teacher_firstname'] . ' ' . $teacher['teacher_lastname']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Urgency</label>
                        <select name="urgency" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $urgency_filter === 'all' ? 'selected' : ''; ?>>All Urgency</option>
                            <option value="urgent" <?php echo $urgency_filter === 'urgent' ? 'selected' : ''; ?>>Urgent (≤ 3 days)</option>
                            <option value="upcoming" <?php echo $urgency_filter === 'upcoming' ? 'selected' : ''; ?>>Upcoming (4-7 days)</option>
                            <option value="future" <?php echo $urgency_filter === 'future' ? 'selected' : ''; ?>>Future (> 7 days)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search items, purpose, or teachers..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">&nbsp;</label>
                        <a href="item-requests.php" class="btn" style="background: var(--light); color: var(--secondary);">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Requests Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-list"></i> Item Requests (<?php echo count($item_requests); ?>)</h3>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($item_requests)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No requests found</h3>
                        <p>No item requests match your current filters.</p>
                    </div>
                <?php else: ?>
                    <table class="requests-table">
                        <thead>
                            <tr>
                                <th>Item & Teacher</th>
                                <th>Quantity</th>
                                <th>Needed By</th>
                                <th>Status</th>
                                <th>Urgency</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($item_requests as $request): ?>
                                <?php
                                // Determine urgency based on days until needed
                                $urgency = 'low';
                                $urgency_class = 'urgency-low';
                                if ($request['days_until_needed'] <= 3) {
                                    $urgency = 'high';
                                    $urgency_class = 'urgency-high';
                                } elseif ($request['days_until_needed'] <= 7) {
                                    $urgency = 'medium';
                                    $urgency_class = 'urgency-medium';
                                }
                                
                                // Check stock availability
                                $can_approve = $request['current_stock'] >= $request['quantity_requested'];
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($request['item_name']); ?></strong>
                                        <br>
                                        <small style="color: var(--secondary);">
                                            by <?php echo htmlspecialchars($request['teacher_firstname'] . ' ' . $request['teacher_lastname']); ?>
                                        </small>
                                        <?php if (!empty($request['purpose'])): ?>
                                            <br>
                                            <small style="color: var(--secondary); font-style: italic;">
                                                "<?php echo htmlspecialchars(substr($request['purpose'], 0, 50)); ?><?php echo strlen($request['purpose']) > 50 ? '...' : ''; ?>"
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo $request['quantity_requested']; ?></strong>
                                        <?php if (!$can_approve && $request['status'] === 'pending'): ?>
                                            <div class="stock-warning">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                Low stock (<?php echo $request['current_stock']; ?> available)
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo date('M j, Y', strtotime($request['needed_date'])); ?>
                                        <br>
                                        <small style="color: var(--secondary);">
                                            <?php 
                                            if ($request['days_until_needed'] == 0) {
                                                echo 'Today';
                                            } elseif ($request['days_until_needed'] == 1) {
                                                echo 'Tomorrow';
                                            } elseif ($request['days_until_needed'] > 0) {
                                                echo "in {$request['days_until_needed']} days";
                                            } else {
                                                echo abs($request['days_until_needed']) . ' days ago';
                                            }
                                            ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $request['status']; ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="urgency-badge <?php echo $urgency_class; ?>">
                                            <?php echo ucfirst($urgency); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn-action btn-view" onclick="viewRequest(<?php echo $request['request_id']; ?>)"
                                                    title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <?php if ($can_approve): ?>
                                                    <button class="btn-action btn-approve" onclick="approveRequest(<?php echo $request['request_id']; ?>)"
                                                            title="Approve Request">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button class="btn-action btn-approve" style="opacity: 0.5; cursor: not-allowed;"
                                                            title="Cannot approve - Insufficient stock">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <button class="btn-action btn-reject" onclick="rejectRequest(<?php echo $request['request_id']; ?>)"
                                                        title="Reject Request">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php elseif ($request['status'] === 'approved'): ?>
                                                <button class="btn-action btn-fulfill" onclick="fulfillRequest(<?php echo $request['request_id']; ?>)"
                                                        title="Mark as Fulfilled">
                                                    <i class="fas fa-box"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button class="btn-action btn-delete" onclick="deleteRequest(<?php echo $request['request_id']; ?>)"
                                                    title="Delete Request">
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

        <!-- View Request Modal -->
        <?php if ($view_request): ?>
        <div class="modal active" id="viewRequestModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-eye"></i> Request Details</h3>
                    <button class="close-modal" onclick="closeModal('viewRequestModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="request-details">
                        <div class="detail-grid">
                            <div class="detail-item">
                                <div class="detail-label">Item Requested</div>
                                <div class="detail-value"><?php echo htmlspecialchars($view_request['item_name']); ?></div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Quantity</div>
                                <div class="detail-value"><?php echo $view_request['quantity_requested']; ?></div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Requested By</div>
                                <div class="detail-value"><?php echo htmlspecialchars($view_request['teacher_firstname'] . ' ' . $view_request['teacher_lastname']); ?></div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Teacher Email</div>
                                <div class="detail-value"><?php echo htmlspecialchars($view_request['teacher_email']); ?></div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Needed By</div>
                                <div class="detail-value">
                                    <?php echo date('F j, Y', strtotime($view_request['needed_date'])); ?>
                                    <br>
                                    <small style="color: var(--secondary);">
                                        (<?php 
                                        if ($view_request['days_until_needed'] == 0) {
                                            echo 'Today';
                                        } elseif ($view_request['days_until_needed'] == 1) {
                                            echo 'Tomorrow';
                                        } elseif ($view_request['days_until_needed'] > 0) {
                                            echo "in {$view_request['days_until_needed']} days";
                                        } else {
                                            echo abs($view_request['days_until_needed']) . ' days ago';
                                        }
                                        ?>)
                                    </small>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Current Status</div>
                                <div class="detail-value">
                                    <span class="status-badge status-<?php echo $view_request['status']; ?>">
                                        <?php echo ucfirst($view_request['status']); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Current Stock</div>
                                <div class="detail-value">
                                    <?php echo $view_request['current_stock']; ?>
                                    <?php if ($view_request['current_stock'] < $view_request['quantity_requested']): ?>
                                        <div class="stock-warning" style="margin-top: 0.5rem;">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            Insufficient stock for approval
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Minimum Stock Level</div>
                                <div class="detail-value"><?php echo $view_request['minimum_stock']; ?></div>
                            </div>
                        </div>
                        
                        <div class="purpose-box">
                            <div class="detail-label">Purpose / Reason for Request</div>
                            <div class="purpose-text"><?php echo nl2br(htmlspecialchars($view_request['purpose'])); ?></div>
                        </div>
                        
                        <?php if (!empty($view_request['admin_notes'])): ?>
                        <div class="purpose-box" style="border-left-color: var(--warning);">
                            <div class="detail-label">Admin Notes</div>
                            <div class="purpose-text"><?php echo nl2br(htmlspecialchars($view_request['admin_notes'])); ?></div>
                        </div>
                        <?php endif; ?>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
                            <div>
                                <div class="detail-label">Request Date</div>
                                <div class="detail-value"><?php echo date('M j, Y g:i A', strtotime($view_request['created_at'])); ?></div>
                            </div>
                            <div>
                                <div class="detail-label">Last Updated</div>
                                <div class="detail-value"><?php echo date('M j, Y g:i A', strtotime($view_request['updated_at'])); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('viewRequestModal')" 
                            style="background: var(--light); color: var(--secondary);">Close</button>
                    
                    <?php if ($view_request['status'] === 'pending'): ?>
                        <?php if ($view_request['current_stock'] >= $view_request['quantity_requested']): ?>
                            <button type="button" class="btn btn-primary" onclick="approveRequest(<?php echo $view_request['request_id']; ?>)">
                                <i class="fas fa-check"></i> Approve Request
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn" style="background: var(--light); color: var(--secondary); cursor: not-allowed;"
                                    title="Cannot approve - Insufficient stock">
                                <i class="fas fa-check"></i> Insufficient Stock
                            </button>
                        <?php endif; ?>
                        <button type="button" class="btn" style="background: var(--warning); color: white;" 
                                onclick="rejectRequest(<?php echo $view_request['request_id']; ?>)">
                            <i class="fas fa-times"></i> Reject Request
                        </button>
                    <?php elseif ($view_request['status'] === 'approved'): ?>
                        <button type="button" class="btn btn-primary" onclick="fulfillRequest(<?php echo $view_request['request_id']; ?>)">
                            <i class="fas fa-box"></i> Mark as Fulfilled
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

                <!-- Approve Request Modal -->
        <?php if ($approve_request): ?>
        <div class="modal active" id="approveRequestModal">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--success) 0%, #1e8449 100%);">
                    <h3><i class="fas fa-check"></i> Approve Request</h3>
                    <button type="button" class="close-modal" onclick="closeModal('approveRequestModal')">&times;</button>
                </div>
                <form method="POST" class="form-submission" id="approveForm" onsubmit="handleApproveSubmit(event)">
                    <input type="hidden" name="request_id" value="<?php echo $approve_request['request_id']; ?>">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="handle_request" value="1">
                    <div class="modal-body">
                        <div style="text-align: center; margin-bottom: 2rem;">
                            <div style="font-size: 4rem; color: var(--success); margin-bottom: 1rem;">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <h4 style="color: var(--text); margin-bottom: 1rem;">Approve This Request?</h4>
                            <p style="color: var(--secondary); line-height: 1.6;">
                                You are about to approve the request for 
                                <strong><?php echo $approve_request['quantity_requested']; ?> <?php echo htmlspecialchars($approve_request['item_name']); ?></strong>
                                from <strong><?php echo htmlspecialchars($approve_request['teacher_firstname'] . ' ' . $approve_request['teacher_lastname']); ?></strong>.
                            </p>
                            <div style="background: rgba(40, 167, 69, 0.1); padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 4px solid var(--success);">
                                <p style="margin: 0; color: var(--success); font-weight: 600;">
                                    <i class="fas fa-info-circle"></i>
                                    This will deduct <?php echo $approve_request['quantity_requested']; ?> units from inventory and notify the teacher.
                                </p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Approval Notes (Optional)</label>
                            <textarea name="admin_notes" class="form-control" placeholder="Add any notes or instructions for the teacher..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('approveRequestModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="approveSubmitBtn">Approve Request</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Reject Request Modal -->
        <?php if ($reject_request): ?>
        <div class="modal active" id="rejectRequestModal">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--warning) 0%, #e67e22 100%);">
                    <h3><i class="fas fa-times"></i> Reject Request</h3>
                    <button class="close-modal" onclick="closeModal('rejectRequestModal')">&times;</button>
                </div>
                <form method="POST" class="form-submission">
                    <input type="hidden" name="request_id" value="<?php echo $reject_request['request_id']; ?>">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="handle_request" value="1">
                    <div class="modal-body">
                        <div style="text-align: center; margin-bottom: 2rem;">
                            <div style="font-size: 4rem; color: var(--warning); margin-bottom: 1rem;">
                                <i class="fas fa-exclamation-circle"></i>
                            </div>
                            <h4 style="color: var(--text); margin-bottom: 1rem;">Reject This Request?</h4>
                            <p style="color: var(--secondary); line-height: 1.6;">
                                You are about to reject the request for 
                                <strong><?php echo $reject_request['quantity_requested']; ?> <?php echo htmlspecialchars($reject_request['item_name']); ?></strong>
                                from <strong><?php echo htmlspecialchars($reject_request['teacher_firstname'] . ' ' . $reject_request['teacher_lastname']); ?></strong>.
                            </p>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Reason for Rejection *</label>
                            <textarea name="admin_notes" class="form-control" required 
                                      placeholder="Please provide a reason for rejecting this request..."></textarea>
                            <small style="color: var(--secondary); display: block; margin-top: 0.5rem;">
                                This reason will be shared with the teacher.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('rejectRequestModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" class="btn" style="background: var(--warning); color: white;">Reject Request</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Fulfill Request Modal -->
        <?php if ($fulfill_request): ?>
        <div class="modal active" id="fulfillRequestModal">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--primary-light) 0%, #1abc9c 100%);">
                    <h3><i class="fas fa-box"></i> Mark as Fulfilled</h3>
                    <button class="close-modal" onclick="closeModal('fulfillRequestModal')">&times;</button>
                </div>
                <form method="POST" class="form-submission">
                    <input type="hidden" name="request_id" value="<?php echo $fulfill_request['request_id']; ?>">
                    <input type="hidden" name="action" value="fulfill">
                    <input type="hidden" name="handle_request" value="1">
                    <div class="modal-body">
                        <div style="text-align: center; margin-bottom: 2rem;">
                            <div style="font-size: 4rem; color: var(--primary-light); margin-bottom: 1rem;">
                                <i class="fas fa-check-double"></i>
                            </div>
                            <h4 style="color: var(--text); margin-bottom: 1rem;">Mark Request as Fulfilled?</h4>
                            <p style="color: var(--secondary); line-height: 1.6;">
                                You are about to mark this request as fulfilled. This indicates that the items have been delivered to 
                                <strong><?php echo htmlspecialchars($fulfill_request['teacher_firstname'] . ' ' . $fulfill_request['teacher_lastname']); ?></strong>.
                            </p>
                            <div style="background: rgba(32, 201, 151, 0.1); padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 4px solid var(--primary-light);">
                                <p style="margin: 0; color: var(--primary-light); font-weight: 600;">
                                    <i class="fas fa-info-circle"></i>
                                    Request: <?php echo $fulfill_request['quantity_requested']; ?> <?php echo htmlspecialchars($fulfill_request['item_name']); ?>
                                </p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Fulfillment Notes (Optional)</label>
                            <textarea name="admin_notes" class="form-control" placeholder="Add any notes about the fulfillment..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('fulfillRequestModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" class="btn btn-primary">Mark as Fulfilled</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Delete Request Modal -->
        <?php if ($delete_request): ?>
        <div class="modal active" id="deleteRequestModal">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--danger) 0%, #e74c3c 100%);">
                    <h3><i class="fas fa-trash"></i> Delete Request</h3>
                    <button class="close-modal" onclick="closeModal('deleteRequestModal')">&times;</button>
                </div>
                <form method="POST" class="form-submission">
                    <input type="hidden" name="request_id" value="<?php echo $delete_request['request_id']; ?>">
                    <input type="hidden" name="delete_request" value="1">
                    <div class="modal-body">
                        <div style="text-align: center; padding: 1rem;">
                            <div style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <h4 style="color: var(--text); margin-bottom: 1rem;">Confirm Deletion</h4>
                            <p style="color: var(--secondary); line-height: 1.6; margin-bottom: 1.5rem;">
                                Are you sure you want to delete the request for 
                                <strong>"<?php echo htmlspecialchars($delete_request['item_name']); ?>"</strong> from 
                                <strong><?php echo htmlspecialchars($delete_request['teacher_firstname'] . ' ' . $delete_request['teacher_lastname']); ?></strong>?
                                This action cannot be undone.
                            </p>
                            <div style="background: rgba(220, 53, 69, 0.1); padding: 1rem; border-radius: 8px; border-left: 4px solid var(--danger);">
                                <p style="margin: 0; color: var(--danger); font-weight: 600;">
                                    <i class="fas fa-info-circle"></i>
                                    Warning: This action is irreversible!
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('deleteRequestModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" name="delete_request" class="btn" 
                                style="background: var(--danger); color: white;">Delete Request</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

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
            url.searchParams.delete('view_id');
            url.searchParams.delete('approve_id');
            url.searchParams.delete('reject_id');
            url.searchParams.delete('fulfill_id');
            url.searchParams.delete('delete_id');
            window.history.replaceState({}, '', url);
        }

        // Handle approve form submission
        function handleApproveSubmit(event) {
            event.preventDefault();
            
            // Show loading state
            const submitBtn = document.getElementById('approveSubmitBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Approving...';
            submitBtn.disabled = true;
            
            // Submit the form
            const form = event.target;
            const formData = new FormData(form);
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(data => {
                // Close the modal
                closeModal('approveRequestModal');
                // Reload the page to see the updated status
                setTimeout(() => {
                    window.location.reload();
                }, 500);
            })
            .catch(error => {
                console.error('Error:', error);
                // Reset button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                // Close modal anyway
                closeModal('approveRequestModal');
                // Reload the page
                setTimeout(() => {
                    window.location.reload();
                }, 500);
            });
        }

        // Request action functions
        function viewRequest(requestId) {
            const url = new URL(window.location);
            url.searchParams.set('view_id', requestId);
            window.location.href = url.toString();
        }

        function approveRequest(requestId) {
            const url = new URL(window.location);
            url.searchParams.set('approve_id', requestId);
            window.location.href = url.toString();
        }

        function rejectRequest(requestId) {
            const url = new URL(window.location);
            url.searchParams.set('reject_id', requestId);
            window.location.href = url.toString();
        }

        function fulfillRequest(requestId) {
            const url = new URL(window.location);
            url.searchParams.set('fulfill_id', requestId);
            window.location.href = url.toString();
        }

        function deleteRequest(requestId) {
            const url = new URL(window.location);
            url.searchParams.set('delete_id', requestId);
            window.location.href = url.toString();
        }

        // Filter functions
        function setFilter(filter) {
            const url = new URL(window.location);
            url.searchParams.set('status', filter);
            window.location.href = url.toString();
        }

        function setUrgencyFilter(urgency) {
            const url = new URL(window.location);
            url.searchParams.set('urgency', urgency);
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
            <?php if ($view_request): ?>openModal('viewRequestModal');<?php endif; ?>
            <?php if ($approve_request): ?>openModal('approveRequestModal');<?php endif; ?>
            <?php if ($reject_request): ?>openModal('rejectRequestModal');<?php endif; ?>
            <?php if ($fulfill_request): ?>openModal('fulfillRequestModal');<?php endif; ?>
            <?php if ($delete_request): ?>openModal('deleteRequestModal');<?php endif; ?>
        });
    </script>
</body>
</html>