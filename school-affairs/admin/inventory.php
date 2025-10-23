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

// Add new item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $item_name = trim($_POST['item_name']);
    $item_description = trim($_POST['item_description']);
    $category = trim($_POST['category']);
    $quantity_available = (int)$_POST['quantity_available'];
    $minimum_stock = (int)$_POST['minimum_stock'];
    $location = trim($_POST['location']);
    
    if (!empty($item_name) && $quantity_available >= 0) {
        $status = 'available';
        if ($quantity_available == 0) {
            $status = 'out_of_stock';
        } elseif ($quantity_available <= $minimum_stock) {
            $status = 'low_stock';
        }
        
        $query = "INSERT INTO inventory_items (item_name, item_description, category, quantity_available, minimum_stock, location, status, created_by) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $result = $db->insert($query, [
            $item_name, $item_description, $category, $quantity_available, 
            $minimum_stock, $location, $status, $current_user['id']
        ]);
        
        if ($result) {
            $message = "Item added successfully!";
            $message_type = "success";
        } else {
            $message = "Error adding item. Please try again.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Update item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_item'])) {
    $item_id = (int)$_POST['item_id'];
    $item_name = trim($_POST['item_name']);
    $item_description = trim($_POST['item_description']);
    $category = trim($_POST['category']);
    $quantity_available = (int)$_POST['quantity_available'];
    $minimum_stock = (int)$_POST['minimum_stock'];
    $location = trim($_POST['location']);
    
    if (!empty($item_name) && $quantity_available >= 0) {
        $status = 'available';
        if ($quantity_available == 0) {
            $status = 'out_of_stock';
        } elseif ($quantity_available <= $minimum_stock) {
            $status = 'low_stock';
        }
        
        $query = "UPDATE inventory_items SET 
                  item_name = ?, item_description = ?, category = ?, 
                  quantity_available = ?, minimum_stock = ?, location = ?, status = ?
                  WHERE item_id = ?";
        $result = $db->update($query, [
            $item_name, $item_description, $category, $quantity_available, 
            $minimum_stock, $location, $status, $item_id
        ]);
        
        if ($result) {
            $message = "Item updated successfully!";
            $message_type = "success";
        } else {
            $message = "Error updating item. Please try again.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Delete item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_item'])) {
    $item_id = (int)$_POST['item_id'];
    
    // Check if item has any requests
    $check_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE item_id = ?", [$item_id]);
    
    if ($check_requests['count'] > 0) {
        $message = "Cannot delete item. There are existing requests for this item.";
        $message_type = "error";
    } else {
        $query = "DELETE FROM inventory_items WHERE item_id = ?";
        $result = $db->update($query, [$item_id]);
        
        if ($result) {
            $message = "Item deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Error deleting item. Please try again.";
            $message_type = "error";
        }
    }
}

// Restock item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restock_item'])) {
    $item_id = (int)$_POST['item_id'];
    $restock_quantity = (int)$_POST['restock_quantity'];
    
    if ($restock_quantity > 0) {
        // Get current quantity
        $current_item = $db->getSingle("SELECT quantity_available, minimum_stock FROM inventory_items WHERE item_id = ?", [$item_id]);
        
        if ($current_item) {
            $new_quantity = $current_item['quantity_available'] + $restock_quantity;
            $status = 'available';
            if ($new_quantity == 0) {
                $status = 'out_of_stock';
            } elseif ($new_quantity <= $current_item['minimum_stock']) {
                $status = 'low_stock';
            }
            
            $query = "UPDATE inventory_items SET quantity_available = ?, status = ? WHERE item_id = ?";
            $result = $db->update($query, [$new_quantity, $status, $item_id]);
            
            if ($result) {
                $message = "Item restocked successfully! Added $restock_quantity units.";
                $message_type = "success";
            } else {
                $message = "Error restocking item. Please try again.";
                $message_type = "error";
            }
        }
    } else {
        $message = "Please enter a valid quantity to restock.";
        $message_type = "error";
    }
}

// Get filter parameters
$filter = $_GET['filter'] ?? 'all';
$category_filter = $_GET['category'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$where_conditions = [];
$params = [];

if ($filter !== 'all') {
    $where_conditions[] = "status = ?";
    $params[] = $filter;
}

if ($category_filter !== 'all') {
    $where_conditions[] = "category = ?";
    $params[] = $category_filter;
}

if (!empty($search)) {
    $where_conditions[] = "(item_name LIKE ? OR item_description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get inventory items
$query = "SELECT * FROM inventory_items $where_clause ORDER BY item_name ASC";
$inventory_items = $db->getAll($query, $params);

// Get categories for filter
$categories = $db->getAll("SELECT DISTINCT category FROM inventory_items WHERE category IS NOT NULL ORDER BY category");

// Get stats for cards
$total_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items")['count'] ?? 0;
$low_stock_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items WHERE status = 'low_stock'")['count'] ?? 0;
$out_of_stock_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items WHERE status = 'out_of_stock'")['count'] ?? 0;
$available_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items WHERE status = 'available'")['count'] ?? 0;

// Get item for editing (if requested via AJAX-like modal)
$edit_item = null;
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $edit_item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$edit_id]);
}

// Get item for viewing (if requested via AJAX-like modal)
$view_item = null;
if (isset($_GET['view_id'])) {
    $view_id = (int)$_GET['view_id'];
    $view_item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$view_id]);
}

// Get item for restocking (if requested via AJAX-like modal)
$restock_item = null;
if (isset($_GET['restock_id'])) {
    $restock_id = (int)$_GET['restock_id'];
    $restock_item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$restock_id]);
}

// Get item for deletion (if requested via AJAX-like modal)
$delete_item = null;
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    $delete_item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$delete_id]);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management - School Affairs Portal</title>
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

        /* Sidebar Styles - Same as dashboard */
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
        .stat-card.available { border-left-color: var(--success); }
        .stat-card.low-stock { border-left-color: var(--warning); }
        .stat-card.out-of-stock { border-left-color: var(--danger); }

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
        .stat-card.available .stat-icon { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .stat-card.low-stock .stat-icon { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .stat-card.out-of-stock .stat-icon { background: rgba(220, 53, 69, 0.15); color: var(--danger); }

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

        .inventory-table {
            width: 100%;
            border-collapse: collapse;
        }

        .inventory-table th {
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

        .inventory-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .inventory-table tr:hover {
            background: var(--light);
        }

        .inventory-table tr:last-child td {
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

        .status-available {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .status-low_stock {
            background: rgba(255, 193, 7, 0.15);
            color: var(--warning);
            border: 1px solid rgba(255, 193, 7, 0.3);
        }

        .status-out_of_stock {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.3);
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

        .btn-view { background: rgba(23, 162, 184, 0.15); color: var(--info); }
        .btn-edit { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
        .btn-restock { background: rgba(40, 167, 69, 0.15); color: var(--success); }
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
            <a href="inventory.php" class="menu-item active">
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
            <h1>Inventory Management</h1>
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
                <h2>Inventory Management</h2>
                <p>Manage school supplies, track stock levels, and handle item requests</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-primary" onclick="openModal('addItemModal')">
                    <i class="fas fa-plus"></i>
                    Add New Item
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
                        <h3>Total Items</h3>
                        <div class="stat-number"><?php echo $total_items; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-boxes"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card available" onclick="setFilter('available')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Available</h3>
                        <div class="stat-number"><?php echo $available_items; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card low-stock" onclick="setFilter('low_stock')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Low Stock</h3>
                        <div class="stat-number"><?php echo $low_stock_items; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card out-of-stock" onclick="setFilter('out_of_stock')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Out of Stock</h3>
                        <div class="stat-number"><?php echo $out_of_stock_items; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-times-circle"></i>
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
                        <select name="filter" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Items</option>
                            <option value="available" <?php echo $filter === 'available' ? 'selected' : ''; ?>>Available</option>
                            <option value="low_stock" <?php echo $filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                            <option value="out_of_stock" <?php echo $filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $category_filter === 'all' ? 'selected' : ''; ?>>All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['category']); ?>" 
                                    <?php echo $category_filter === $cat['category'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['category']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search Items</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search by name or description..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">&nbsp;</label>
                        <a href="inventory.php" class="btn" style="background: var(--light); color: var(--secondary);">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Inventory Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-list"></i> Inventory Items (<?php echo count($inventory_items); ?>)</h3>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($inventory_items)): ?>
                    <div class="empty-state">
                        <i class="fas fa-box-open"></i>
                        <h3>No items found</h3>
                        <p>No inventory items match your current filters.</p>
                        <button class="btn btn-primary" onclick="openModal('addItemModal')" style="margin-top: 1rem;">
                            <i class="fas fa-plus"></i>
                            Add Your First Item
                        </button>
                    </div>
                <?php else: ?>
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Item Name</th>
                                <th>Category</th>
                                <th>Quantity</th>
                                <th>Min Stock</th>
                                <th>Status</th>
                                <th>Location</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_items as $item): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($item['item_name']); ?></strong>
                                        <?php if (!empty($item['item_description'])): ?>
                                            <br><small style="color: var(--secondary);"><?php echo htmlspecialchars($item['item_description']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($item['category']); ?></td>
                                    <td>
                                        <strong><?php echo $item['quantity_available']; ?></strong>
                                        <?php if ($item['quantity_available'] <= $item['minimum_stock']): ?>
                                            <br><small style="color: var(--warning);">Low stock alert!</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $item['minimum_stock']; ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $item['status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($item['location'] ?? 'Not specified'); ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn-action btn-view" onclick="viewItem(<?php echo $item['item_id']; ?>)"
                                                    title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn-action btn-edit" onclick="editItem(<?php echo $item['item_id']; ?>)"
                                                    title="Edit Item">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn-action btn-restock" onclick="restockItem(<?php echo $item['item_id']; ?>)"
                                                    title="Restock Item">
                                                <i class="fas fa-box"></i>
                                            </button>
                                            <button class="btn-action btn-delete" onclick="deleteItem(<?php echo $item['item_id']; ?>)"
                                                    title="Delete Item">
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

        <!-- Add Item Modal -->
        <div class="modal" id="addItemModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-plus"></i> Add New Inventory Item</h3>
                    <button class="close-modal" onclick="closeModal('addItemModal')">&times;</button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="form-grid">
                            <div class="form-group form-full">
                                <label class="form-label">Item Name *</label>
                                <input type="text" name="item_name" class="form-control" required 
                                       placeholder="Enter item name">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Category *</label>
                                <input type="text" name="category" class="form-control" required 
                                       placeholder="e.g., Art Supplies, Stationery" list="categories">
                                <datalist id="categories">
                                    <option value="Art Supplies">
                                    <option value="Stationery">
                                    <option value="Educational">
                                    <option value="Toys">
                                    <option value="Medical">
                                    <option value="Electronics">
                                    <option value="Furniture">
                                    <option value="Cleaning Supplies">
                                </datalist>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Initial Quantity *</label>
                                <input type="number" name="quantity_available" class="form-control" required 
                                       min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level *</label>
                                <input type="number" name="minimum_stock" class="form-control" required 
                                       min="1" value="5">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Location</label>
                                <input type="text" name="location" class="form-control" 
                                       placeholder="Storage location">
                            </div>
                            
                            <div class="form-group form-full">
                                <label class="form-label">Description</label>
                                <textarea name="item_description" class="form-control" 
                                          placeholder="Enter item description (optional)"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('addItemModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" name="add_item" class="btn btn-primary">Add Item</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- View Item Modal -->
        <?php if ($view_item): ?>
        <div class="modal active" id="viewItemModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-eye"></i> Item Details</h3>
                    <button class="close-modal" onclick="closeModal('viewItemModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="display: grid; gap: 1.5rem;">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Item Name</label>
                                <p style="font-size: 1.1rem; font-weight: 600;"><?php echo htmlspecialchars($view_item['item_name']); ?></p>
                            </div>
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Category</label>
                                <p><?php echo htmlspecialchars($view_item['category']); ?></p>
                            </div>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem;">
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Current Quantity</label>
                                <p style="font-size: 1.5rem; font-weight: 800; color: var(--text);"><?php echo $view_item['quantity_available']; ?></p>
                            </div>
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Minimum Stock</label>
                                <p style="font-size: 1.2rem; font-weight: 600;"><?php echo $view_item['minimum_stock']; ?></p>
                            </div>
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Status</label>
                                <span class="status-badge status-<?php echo $view_item['status']; ?>" style="display: inline-block;">
                                    <?php echo ucfirst(str_replace('_', ' ', $view_item['status'])); ?>
                                </span>
                            </div>
                        </div>
                        
                        <?php if (!empty($view_item['location'])): ?>
                        <div>
                            <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Location</label>
                            <p><?php echo htmlspecialchars($view_item['location']); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($view_item['item_description'])): ?>
                        <div>
                            <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Description</label>
                            <p style="line-height: 1.6;"><?php echo htmlspecialchars($view_item['item_description']); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Created</label>
                                <p><?php echo date('M j, Y g:i A', strtotime($view_item['created_at'])); ?></p>
                            </div>
                            <div>
                                <label style="font-weight: 600; color: var(--secondary); display: block; margin-bottom: 0.5rem;">Last Updated</label>
                                <p><?php echo date('M j, Y g:i A', strtotime($view_item['updated_at'])); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('viewItemModal')" 
                            style="background: var(--light); color: var(--secondary);">Close</button>
                    <button type="button" class="btn btn-primary" onclick="editItem(<?php echo $view_item['item_id']; ?>)">
                        <i class="fas fa-edit"></i> Edit Item
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Edit Item Modal -->
        <?php if ($edit_item): ?>
        <div class="modal active" id="editItemModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-edit"></i> Edit Inventory Item</h3>
                    <button class="close-modal" onclick="closeModal('editItemModal')">&times;</button>
                </div>
                <form method="POST">
                    <input type="hidden" name="item_id" value="<?php echo $edit_item['item_id']; ?>">
                    <div class="modal-body">
                        <div class="form-grid">
                            <div class="form-group form-full">
                                <label class="form-label">Item Name *</label>
                                <input type="text" name="item_name" class="form-control" required 
                                       value="<?php echo htmlspecialchars($edit_item['item_name']); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Category *</label>
                                <input type="text" name="category" class="form-control" required 
                                       value="<?php echo htmlspecialchars($edit_item['category']); ?>" list="categories">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Current Quantity *</label>
                                <input type="number" name="quantity_available" class="form-control" required 
                                       min="0" value="<?php echo $edit_item['quantity_available']; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level *</label>
                                <input type="number" name="minimum_stock" class="form-control" required 
                                       min="1" value="<?php echo $edit_item['minimum_stock']; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Location</label>
                                <input type="text" name="location" class="form-control" 
                                       value="<?php echo htmlspecialchars($edit_item['location'] ?? ''); ?>"
                                       placeholder="Storage location">
                            </div>
                            
                            <div class="form-group form-full">
                                <label class="form-label">Description</label>
                                <textarea name="item_description" class="form-control" 
                                          placeholder="Enter item description"><?php echo htmlspecialchars($edit_item['item_description'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('editItemModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" name="update_item" class="btn btn-primary">Update Item</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Restock Item Modal -->
        <?php if ($restock_item): ?>
        <div class="modal active" id="restockItemModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-box"></i> Restock Item</h3>
                    <button class="close-modal" onclick="closeModal('restockItemModal')">&times;</button>
                </div>
                <form method="POST">
                    <input type="hidden" name="item_id" value="<?php echo $restock_item['item_id']; ?>">
                    <div class="modal-body">
                        <div style="text-align: center; margin-bottom: 2rem;">
                            <h4 style="margin-bottom: 0.5rem; color: var(--text);"><?php echo htmlspecialchars($restock_item['item_name']); ?></h4>
                            <p style="color: var(--secondary); margin-bottom: 1rem;">Current Stock: <strong><?php echo $restock_item['quantity_available']; ?></strong></p>
                            <div class="status-badge status-<?php echo $restock_item['status']; ?>" style="display: inline-block;">
                                <?php echo ucfirst(str_replace('_', ' ', $restock_item['status'])); ?>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Quantity to Add *</label>
                            <input type="number" name="restock_quantity" class="form-control" required 
                                   min="1" placeholder="Enter quantity to add" style="text-align: center; font-size: 1.2rem;">
                            <small style="color: var(--secondary); display: block; margin-top: 0.5rem;">
                                This will be added to the current stock of <?php echo $restock_item['quantity_available']; ?> units.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" onclick="closeModal('restockItemModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" name="restock_item" class="btn btn-primary">Restock Item</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Delete Item Modal -->
        <?php if ($delete_item): ?>
        <div class="modal active" id="deleteItemModal">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--danger) 0%, #e74c3c 100%);">
                    <h3><i class="fas fa-trash"></i> Delete Item</h3>
                    <button class="close-modal" onclick="closeModal('deleteItemModal')">&times;</button>
                </div>
                <form method="POST">
                    <input type="hidden" name="item_id" value="<?php echo $delete_item['item_id']; ?>">
                    <div class="modal-body">
                        <div style="text-align: center; padding: 1rem;">
                            <div style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <h4 style="color: var(--text); margin-bottom: 1rem;">Confirm Deletion</h4>
                            <p style="color: var(--secondary); line-height: 1.6; margin-bottom: 1.5rem;">
                                Are you sure you want to delete <strong>"<?php echo htmlspecialchars($delete_item['item_name']); ?>"</strong>?
                                This action cannot be undone and will permanently remove this item from the inventory.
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
                        <button type="button" class="btn" onclick="closeModal('deleteItemModal')" 
                                style="background: var(--light); color: var(--secondary);">Cancel</button>
                        <button type="submit" name="delete_item" class="btn" 
                                style="background: var(--danger); color: white;">Delete Item</button>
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
            url.searchParams.delete('edit_id');
            url.searchParams.delete('restock_id');
            url.searchParams.delete('delete_id');
            window.history.replaceState({}, '', url);
        }

        // Item action functions
        function viewItem(itemId) {
            const url = new URL(window.location);
            url.searchParams.set('view_id', itemId);
            window.location.href = url.toString();
        }

        function editItem(itemId) {
            const url = new URL(window.location);
            url.searchParams.set('edit_id', itemId);
            window.location.href = url.toString();
        }

        function restockItem(itemId) {
            const url = new URL(window.location);
            url.searchParams.set('restock_id', itemId);
            window.location.href = url.toString();
        }

        function deleteItem(itemId) {
            const url = new URL(window.location);
            url.searchParams.set('delete_id', itemId);
            window.location.href = url.toString();
        }

        // Filter functions
        function setFilter(filter) {
            const url = new URL(window.location);
            url.searchParams.set('filter', filter);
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
            <?php if ($view_item): ?>openModal('viewItemModal');<?php endif; ?>
            <?php if ($edit_item): ?>openModal('editItemModal');<?php endif; ?>
            <?php if ($restock_item): ?>openModal('restockItemModal');<?php endif; ?>
            <?php if ($delete_item): ?>openModal('deleteItemModal');<?php endif; ?>
        });
    </script>
</body>
</html>