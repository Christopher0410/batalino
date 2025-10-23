<?php
// teacher/request-items.php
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

// Handle item request submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    $item_id = (int)$_POST['item_id'];
    $quantity_requested = (int)$_POST['quantity_requested'];
    $purpose = trim($_POST['purpose']);
    $urgency = $_POST['urgency'];
    $needed_by = $_POST['needed_by'] ?: null;
    
    // Validate inputs
    if ($item_id > 0 && $quantity_requested > 0 && !empty($purpose)) {
        // Check item availability
        $item = $db->getSingle("SELECT * FROM inventory_items WHERE item_id = ?", [$item_id]);
        
        if ($item) {
            // Create the request - FIXED: using needed_date instead of needed_by
            $query = "INSERT INTO item_requests (teacher_id, item_id, quantity_requested, purpose, urgency, needed_date, status) 
                      VALUES (?, ?, ?, ?, ?, ?, 'pending')";
            
            $result = $db->insert($query, [
                $current_user['id'], 
                $item_id, 
                $quantity_requested, 
                $purpose, 
                $urgency, 
                $needed_by
            ]);
            
            if ($result) {
                $message = "Item request submitted successfully!";
                $message_type = "success";
                
                // Clear form
                $_POST = [];
            } else {
                $message = "Error submitting request. Please try again.";
                $message_type = "error";
            }
        } else {
            $message = "Selected item not found.";
            $message_type = "error";
        }
    } else {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    }
}

// Get available inventory items
$inventory_items = $db->getAll("
    SELECT * FROM inventory_items 
    WHERE status IN ('available', 'low_stock') 
    ORDER BY item_name ASC
");

// Get categories for filter
$categories = $db->getAll("SELECT DISTINCT category FROM inventory_items WHERE category IS NOT NULL ORDER BY category");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Items - Teacher Dashboard</title>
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
        
        /* Alert Styles */
        .alert { padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 2rem; display: flex; align-items: center; gap: 0.75rem; font-weight: 600; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* Content Layout */
        .content-layout { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
        
        /* Form Styles */
        .request-form { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        .form-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .form-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .form-group { margin-bottom: 1.5rem; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s ease; }
        .form-control:focus { outline: none; border-color: #8e44ad; }
        textarea.form-control { resize: vertical; min-height: 100px; }
        
        .btn { padding: 0.75rem 1.5rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary { background: #8e44ad; color: white; }
        .btn-primary:hover { background: #7d3c98; transform: translateY(-2px); }
        .btn-block { width: 100%; justify-content: center; }
        
        /* Inventory List */
        .inventory-list { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); max-height: 600px; overflow-y: auto; }
        .inventory-header { margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 2px solid #f8f9fa; }
        .inventory-header h2 { color: #2c3e50; font-size: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
        
        .inventory-items { display: grid; gap: 1rem; }
        .inventory-item { padding: 1.5rem; background: #f8f9fa; border-radius: 8px; border-left: 4px solid; transition: all 0.3s ease; cursor: pointer; }
        .inventory-item:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .inventory-item.available { border-left-color: #27ae60; }
        .inventory-item.low_stock { border-left-color: #f39c12; }
        
        .item-header { display: flex; justify-content: between; align-items: start; margin-bottom: 1rem; }
        .item-name { font-size: 1.2rem; font-weight: 700; color: #2c3e50; margin-bottom: 0.5rem; }
        .item-category { background: #e9ecef; color: #6c757d; padding: 0.25rem 0.75rem; border-radius: 15px; font-size: 0.8rem; font-weight: 600; }
        
        .item-details { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .detail-item { display: flex; flex-direction: column; }
        .detail-label { font-weight: 600; color: #6c757d; font-size: 0.8rem; margin-bottom: 0.25rem; }
        .detail-value { color: #2c3e50; font-weight: 600; }
        
        .stock-info { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.5rem; }
        .stock-badge { padding: 0.25rem 0.75rem; border-radius: 15px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
        .stock-available { background: rgba(39, 174, 96, 0.15); color: #27ae60; }
        .stock-low { background: rgba(243, 156, 18, 0.15); color: #f39c12; }
        
        .no-items { text-align: center; padding: 2rem; color: #6c757d; }
        .no-items i { font-size: 3rem; margin-bottom: 1rem; color: #bdc3c7; }
        
        /* Responsive Design */
        @media (max-width: 1024px) {
            .content-layout { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; padding: 1rem; }
            .item-details { grid-template-columns: 1fr; }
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
                <a href="request-items.php" class="menu-item active">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Request Items</span>
                </a>
                <a href="my-requests.php" class="menu-item">
                    <i class="fas fa-history"></i>
                    <span>My Requests</span>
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
            <h1>Request Items</h1>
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
            <h1>Request Teaching Materials</h1>
            <p>Submit requests for classroom supplies and teaching materials</p>
        </div>

        <!-- Success/Error Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Content Layout -->
        <div class="content-layout">
            <!-- Request Form -->
            <div class="request-form">
                <div class="form-header">
                    <h2><i class="fas fa-clipboard-list"></i> New Item Request</h2>
                </div>
                
                <form method="POST" id="requestForm">
                    <div class="form-group">
                        <label class="form-label">Select Item *</label>
                        <select name="item_id" class="form-control" required id="itemSelect">
                            <option value="">Choose an item...</option>
                            <?php foreach ($inventory_items as $item): ?>
                                <option value="<?php echo $item['item_id']; ?>" 
                                        data-quantity="<?php echo $item['quantity_available']; ?>"
                                        data-status="<?php echo $item['status']; ?>">
                                    <?php echo htmlspecialchars($item['item_name']); ?> 
                                    (Available: <?php echo $item['quantity_available']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Quantity Requested *</label>
                        <input type="number" name="quantity_requested" class="form-control" 
                               min="1" required id="quantityInput"
                               placeholder="Enter quantity">
                        <small style="color: #6c757d; display: block; margin-top: 0.5rem;" id="quantityHelp">
                            Please enter the quantity you need
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Purpose *</label>
                        <textarea name="purpose" class="form-control" required 
                                  placeholder="Explain what you need this item for..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Urgency Level</label>
                        <select name="urgency" class="form-control">
                            <option value="low">Low - When convenient</option>
                            <option value="medium" selected>Medium - Within this week</option>
                            <option value="high">High - As soon as possible</option>
                            <option value="critical">Critical - Immediate need</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Needed By (Optional)</label>
                        <input type="date" name="needed_by" class="form-control" 
                               min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <button type="submit" name="submit_request" class="btn btn-primary btn-block">
                        <i class="fas fa-paper-plane"></i> Submit Request
                    </button>
                </form>
            </div>

            <!-- Available Inventory -->
            <div class="inventory-list">
                <div class="inventory-header">
                    <h2><i class="fas fa-boxes"></i> Available Inventory</h2>
                </div>
                
                <div class="inventory-items">
                    <?php if (empty($inventory_items)): ?>
                        <div class="no-items">
                            <i class="fas fa-box-open"></i>
                            <h3>No Items Available</h3>
                            <p>There are currently no items available for request.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($inventory_items as $item): ?>
                            <div class="inventory-item <?php echo $item['status']; ?>" 
                                 onclick="selectItem(<?php echo $item['item_id']; ?>, <?php echo $item['quantity_available']; ?>, '<?php echo $item['status']; ?>')">
                                <div class="item-header">
                                    <div>
                                        <div class="item-name"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                        <span class="item-category"><?php echo htmlspecialchars($item['category']); ?></span>
                                    </div>
                                </div>
                                
                                <div class="item-details">
                                    <div class="detail-item">
                                        <span class="detail-label">Available Quantity</span>
                                        <span class="detail-value"><?php echo $item['quantity_available']; ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Minimum Stock</span>
                                        <span class="detail-value"><?php echo $item['minimum_stock']; ?></span>
                                    </div>
                                </div>
                                
                                <?php if (!empty($item['item_description'])): ?>
                                    <div style="margin-top: 1rem;">
                                        <span class="detail-label">Description</span>
                                        <p style="color: #6c757d; font-size: 0.9rem; margin-top: 0.25rem;">
                                            <?php echo htmlspecialchars($item['item_description']); ?>
                                        </p>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="stock-info">
                                    <span class="stock-badge <?php echo $item['status'] === 'available' ? 'stock-available' : 'stock-low'; ?>">
                                        <?php echo $item['status'] === 'available' ? 'In Stock' : 'Low Stock'; ?>
                                    </span>
                                    <?php if ($item['location']): ?>
                                        <span style="color: #6c757d; font-size: 0.8rem;">
                                            <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($item['location']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        function selectItem(itemId, availableQuantity, status) {
            // Set the selected item in the dropdown
            document.getElementById('itemSelect').value = itemId;
            
            // Update quantity input help text
            const quantityHelp = document.getElementById('quantityHelp');
            quantityHelp.textContent = `Available: ${availableQuantity} units. ${status === 'low_stock' ? '⚠️ Low stock item' : ''}`;
            quantityHelp.style.color = status === 'low_stock' ? '#f39c12' : '#6c757d';
            
            // Scroll to form
            document.getElementById('requestForm').scrollIntoView({ behavior: 'smooth' });
        }
        
        // Update quantity help when item selection changes
        document.getElementById('itemSelect').addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption.value) {
                const availableQuantity = selectedOption.getAttribute('data-quantity');
                const status = selectedOption.getAttribute('data-status');
                
                const quantityHelp = document.getElementById('quantityHelp');
                quantityHelp.textContent = `Available: ${availableQuantity} units. ${status === 'low_stock' ? '⚠️ Low stock item' : ''}`;
                quantityHelp.style.color = status === 'low_stock' ? '#f39c12' : '#6c757d';
                
                // Set max quantity
                document.getElementById('quantityInput').max = availableQuantity;
            }
        });
        
        // Form validation
        document.getElementById('requestForm').addEventListener('submit', function(e) {
            const quantity = document.getElementById('quantityInput').value;
            const available = document.getElementById('quantityInput').max;
            
            if (parseInt(quantity) > parseInt(available)) {
                e.preventDefault();
                alert(`Cannot request more than ${available} units. Only ${available} units available.`);
            }
        });
    </script>
</body>
</html>