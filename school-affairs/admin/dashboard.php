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

// Get user details based on role
$user_table = $_SESSION['table'];
$user_id_field = $user_table . '_id';
$user_query = "SELECT * FROM $user_table WHERE $user_id_field = ?";
$user = $db->getSingle($user_query, [$current_user['id']]);

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Verify current password
    if (password_verify($current_password, $user['password'])) {
        if ($new_password === $confirm_password) {
            if (strlen($new_password) >= 6) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_query = "UPDATE $user_table SET password = ? WHERE $user_id_field = ?";
                $db->update($update_query, [$hashed_password, $current_user['id']]);
                $password_message = "Password changed successfully!";
                $message_type = "success";
            } else {
                $password_message = "New password must be at least 6 characters long.";
                $message_type = "error";
            }
        } else {
            $password_message = "New passwords do not match.";
            $message_type = "error";
        }
    } else {
        $password_message = "Current password is incorrect.";
        $message_type = "error";
    }
}

// DASHBOARD STATISTICS - Using simple queries that work with existing database
try {
    // Check if affairs tables exist, if not use default values
    $total_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items")['count'] ?? 0;
    $low_stock_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items WHERE quantity_available <= minimum_stock AND quantity_available > 0")['count'] ?? 0;
    $out_of_stock_items = $db->getSingle("SELECT COUNT(*) as count FROM inventory_items WHERE quantity_available = 0")['count'] ?? 0;

    $pending_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'pending'")['count'] ?? 0;
    $approved_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests WHERE status = 'approved'")['count'] ?? 0;
    $total_requests = $db->getSingle("SELECT COUNT(*) as count FROM item_requests")['count'] ?? 0;

    $pending_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE status = 'pending'")['count'] ?? 0;
    $verified_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE status = 'verified'")['count'] ?? 0;
    $total_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents")['count'] ?? 0;

    // Parent account stats from existing table
    $active_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'active'")['count'] ?? 0;
    $inactive_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'inactive'")['count'] ?? 0;
    $pending_parents = $db->getSingle("SELECT COUNT(*) as count FROM parent WHERE status = 'pending'")['count'] ?? 0;

    // Recent activities - handle cases where tables might not exist
    $recent_requests = $db->getAll("SELECT ir.*, i.item_name, t.teacher_firstname, t.teacher_lastname 
                                   FROM item_requests ir 
                                   JOIN inventory_items i ON ir.item_id = i.item_id 
                                   JOIN teacher t ON ir.teacher_id = t.teacher_id 
                                   ORDER BY ir.created_at DESC LIMIT 5") ?? [];

    $recent_documents = $db->getAll("SELECT d.*, p.parent_firstname, p.parent_lastname, s.student_firstname, s.student_lastname 
                                    FROM documents d 
                                    JOIN parent p ON d.parent_id = p.parent_id 
                                    JOIN student s ON d.student_id = s.student_id 
                                    ORDER BY d.submitted_at DESC LIMIT 5") ?? [];

    $recent_notifications = $db->getAll("SELECT * FROM notifications 
                                       WHERE user_type IN ('admin', 'staff') 
                                       ORDER BY created_at DESC LIMIT 10") ?? [];

} catch (Exception $e) {
    // If tables don't exist yet, set default values
    $total_items = $low_stock_items = $out_of_stock_items = 0;
    $pending_requests = $approved_requests = $total_requests = 0;
    $pending_documents = $verified_documents = $total_documents = 0;
    $recent_requests = $recent_documents = $recent_notifications = [];
}

// Function to mask email
function maskEmail($email) {
    if (empty($email)) return 'Not set';
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    $username = $parts[0];
    $domain = $parts[1];
    if (strlen($username) <= 2) {
        $masked_username = substr($username, 0, 1) . '***';
    } else {
        $masked_username = substr($username, 0, 1) . '***' . substr($username, -1);
    }
    $domain_parts = explode('.', $domain);
    if (count($domain_parts) >= 2) {
        $masked_domain = substr($domain_parts[0], 0, 1) . '***.' . end($domain_parts);
    } else {
        $masked_domain = substr($domain, 0, 1) . '***';
    }
    return $masked_username . '@' . $masked_domain;
}

// Function to mask username
function maskUsername($username) {
    if (empty($username)) return 'Not set';
    if (strlen($username) <= 2) {
        return substr($username, 0, 1) . '***';
    } else {
        return substr($username, 0, 1) . '***' . substr($username, -1);
    }
}

// Function to mask contact number
function maskContact($contact) {
    if (empty($contact)) return 'Not set';
    if (strlen($contact) <= 4) {
        return substr($contact, 0, 2) . '***';
    } else {
        return substr($contact, 0, 2) . '***' . substr($contact, -2);
    }
}

// Function to get time ago
function timeAgo($datetime) {
    if (empty($datetime)) return 'Unknown';
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        return floor($diff / 60) . ' minutes ago';
    } elseif ($diff < 86400) {
        return floor($diff / 3600) . ' hours ago';
    } else {
        return floor($diff / 86400) . ' days ago';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - School Affairs Portal</title>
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

        .profile-info h4 {
            margin-bottom: 0.25rem;
            color: var(--text);
            font-weight: 700;
        }

        .profile-info p {
            color: var(--secondary);
            font-size: 0.9rem;
            margin: 0;
            font-weight: 500;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 2.5rem;
            border-radius: 20px;
            margin-bottom: 2.5rem;
            text-align: center;
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }

        .welcome-banner::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 200%;
            background: rgba(255,255,255,0.1);
            transform: rotate(45deg);
        }

        .welcome-banner h2 {
            font-size: 2.2rem;
            margin-bottom: 0.75rem;
            font-weight: 800;
            position: relative;
        }

        .welcome-banner p {
            font-size: 1.2rem;
            opacity: 0.95;
            font-weight: 500;
            position: relative;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2.5rem;
        }

        .action-btn {
            background: white;
            border: 2px solid var(--border);
            border-radius: 18px;
            padding: 2rem 1.5rem;
            text-align: center;
            text-decoration: none;
            color: var(--text);
            transition: all 0.4s ease;
            cursor: pointer;
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }

        .action-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            transition: left 0.5s;
        }

        .action-btn:hover {
            border-color: var(--primary);
            transform: translateY(-8px) scale(1.03);
            box-shadow: var(--shadow-hover);
        }

        .action-btn:hover::before {
            left: 100%;
        }

        .action-icon {
            font-size: 2.8rem;
            margin-bottom: 1.2rem;
            color: var(--primary);
            transition: transform 0.3s ease;
        }

        .action-btn:hover .action-icon {
            transform: scale(1.2) rotate(5deg);
        }

        .action-text {
            font-weight: 800;
            font-size: 1.2rem;
            color: var(--text);
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2.5rem;
        }

        .card {
            background: white;
            border-radius: 18px;
            padding: 2rem;
            box-shadow: var(--shadow);
            border-left: 5px solid;
            transition: all 0.4s ease;
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: inherit;
            opacity: 0.3;
        }

        .card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: var(--shadow-hover);
        }

        .card.inventory {
            border-left-color: var(--info);
            background: linear-gradient(135deg, white 0%, #f0faff 100%);
        }

        .card.requests {
            border-left-color: var(--warning);
            background: linear-gradient(135deg, white 0%, #fff9e6 100%);
        }

        .card.documents {
            border-left-color: var(--success);
            background: linear-gradient(135deg, white 0%, #f0fff4 100%);
        }

        .card.parents {
            border-left-color: var(--primary-light);
            background: linear-gradient(135deg, white 0%, #f0fffa 100%);
        }

        .card.low-stock {
            border-left-color: var(--danger);
            background: linear-gradient(135deg, white 0%, #fff0f0 100%);
        }

        .card.pending {
            border-left-color: var(--warning);
            background: linear-gradient(135deg, white 0%, #fff9e6 100%);
        }

        .card-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-text h3 {
            font-size: 0.95rem;
            color: var(--secondary);
            margin-bottom: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .card-text .number {
            font-size: 3rem;
            font-weight: 900;
            color: var(--text);
            margin-bottom: 0.5rem;
            line-height: 1;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .card-text .sub-text {
            font-size: 0.9rem;
            color: var(--secondary);
            font-weight: 600;
        }

        .card-icon {
            width: 80px;
            height: 80px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        }

        .card.inventory .card-icon {
            background: rgba(23, 162, 184, 0.2);
            color: var(--info);
        }

        .card.requests .card-icon {
            background: rgba(255, 193, 7, 0.2);
            color: var(--warning);
        }

        .card.documents .card-icon {
            background: rgba(40, 167, 69, 0.2);
            color: var(--success);
        }

        .card.parents .card-icon {
            background: rgba(32, 201, 151, 0.2);
            color: var(--primary-light);
        }

        .card.low-stock .card-icon {
            background: rgba(220, 53, 69, 0.2);
            color: var(--danger);
        }

        .card.pending .card-icon {
            background: rgba(255, 193, 7, 0.2);
            color: var(--warning);
        }

        /* Activity Grid */
        .activity-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2.5rem;
        }

        .activity-section {
            background: white;
            border-radius: 18px;
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: transform 0.3s ease;
        }

        .activity-section:hover {
            transform: translateY(-5px);
        }

        .section-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 1.75rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-header h2 {
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 1.6rem;
            font-weight: 800;
            margin: 0;
        }

        .view-all {
            color: white;
            text-decoration: none;
            font-size: 0.95rem;
            opacity: 0.9;
            font-weight: 600;
            transition: all 0.3s ease;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            background: rgba(255,255,255,0.2);
        }

        .view-all:hover {
            opacity: 1;
            background: rgba(255,255,255,0.3);
            transform: translateY(-2px);
        }

        .activity-list {
            padding: 1.5rem;
            max-height: 450px;
            overflow-y: auto;
        }

        .activity-list::-webkit-scrollbar {
            width: 8px;
        }

        .activity-list::-webkit-scrollbar-track {
            background: var(--light);
            border-radius: 4px;
        }

        .activity-list::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 4px;
        }

        .activity-item {
            display: flex;
            align-items: flex-start;
            gap: 1.25rem;
            padding: 1.5rem 0;
            border-bottom: 2px solid var(--border);
            transition: all 0.3s ease;
        }

        .activity-item:hover {
            background: var(--light);
            border-radius: 12px;
            padding: 1.5rem 1rem;
            margin: 0 -1rem;
            transform: translateX(5px);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 55px;
            height: 55px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            flex-shrink: 0;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .activity-icon.request {
            background: rgba(255, 193, 7, 0.2);
            color: var(--warning);
        }

        .activity-icon.document {
            background: rgba(40, 167, 69, 0.2);
            color: var(--success);
        }

        .activity-icon.notification {
            background: rgba(23, 162, 184, 0.2);
            color: var(--info);
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-weight: 800;
            margin-bottom: 0.75rem;
            color: var(--text);
            font-size: 1.2rem;
        }

        .activity-desc {
            color: var(--secondary);
            font-size: 1rem;
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .activity-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.9rem;
            color: var(--secondary);
        }

        .status-badge {
            padding: 0.5rem 1.25rem;
            border-radius: 25px;
            font-size: 0.85rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .status-pending {
            background: rgba(255, 193, 7, 0.2);
            color: var(--warning);
            border: 2px solid rgba(255, 193, 7, 0.3);
        }

        .status-approved {
            background: rgba(40, 167, 69, 0.2);
            color: var(--success);
            border: 2px solid rgba(40, 167, 69, 0.3);
        }

        .status-rejected {
            background: rgba(220, 53, 69, 0.2);
            color: var(--danger);
            border: 2px solid rgba(220, 53, 69, 0.3);
        }

        /* Profile Section */
        .profile-section {
            background: white;
            border-radius: 18px;
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 2rem;
            transition: transform 0.3s ease;
        }

        .profile-section:hover {
            transform: translateY(-5px);
        }

        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
        }

        .profile-info-card, .password-card {
            padding: 2.5rem;
        }

        .profile-info-card {
            border-right: 2px solid var(--border);
            background: linear-gradient(135deg, #f8fff9 0%, white 100%);
        }

        .profile-info-card h3, .password-card h3 {
            margin-bottom: 2rem;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 1.4rem;
            font-weight: 800;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem 0;
            border-bottom: 2px solid var(--border);
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 700;
            color: var(--text);
            font-size: 1.1rem;
        }

        .info-value {
            color: var(--secondary);
            font-weight: 600;
        }

        .masked-info {
            font-family: 'Courier New', monospace;
            background: var(--light);
            padding: 0.75rem 1rem;
            border-radius: 10px;
            border: 2px solid var(--border);
            font-weight: 700;
            color: var(--dark);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .security-note {
            margin-top: 2rem;
            padding: 1.5rem;
            background: rgba(23, 162, 184, 0.15);
            border-radius: 14px;
            display: flex;
            align-items: center;
            gap: 1rem;
            color: var(--info);
            font-size: 1rem;
            border-left: 5px solid var(--info);
            font-weight: 600;
        }

        .security-note i {
            font-size: 1.4rem;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 1.75rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.75rem;
            font-weight: 700;
            color: var(--text);
            font-size: 1.1rem;
        }

        .form-control {
            width: 100%;
            padding: 1.25rem 1.5rem;
            border: 2px solid var(--border);
            border-radius: 14px;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            background: white;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(40, 167, 69, 0.15);
            transform: translateY(-2px);
        }

        /* Button Styles */
        .btn {
            padding: 1.25rem 2.5rem;
            border: none;
            border-radius: 14px;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.4s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 1rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-4px) scale(1.05);
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.4);
        }

        /* Alert Styles */
        .alert {
            padding: 1.5rem 2rem;
            border-radius: 14px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1.25rem;
            font-weight: 600;
            box-shadow: var(--shadow);
            border-left: 5px solid;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border-left-color: var(--success);
        }

        .alert-error {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border-left-color: var(--danger);
        }

        .alert-info {
            background: rgba(23, 162, 184, 0.15);
            color: var(--info);
            border-left-color: var(--info);
        }

        .alert i {
            font-size: 1.5rem;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .activity-grid {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                width: 250px;
            }
            
            .main-content {
                margin-left: 250px;
            }
        }

        @media (max-width: 1024px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }
            
            .profile-info-card {
                border-right: none;
                border-bottom: 2px solid var(--border);
            }
            
            .dashboard-cards {
                grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                margin-bottom: 1rem;
            }
            
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
                grid-template-columns: 1fr;
            }
            
            .top-bar {
                flex-direction: column;
                gap: 1.5rem;
                text-align: center;
            }
            
            .user-profile {
                width: 100%;
                justify-content: center;
            }
            
            .profile-info-card, .password-card {
                padding: 2rem;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 1rem 0.5rem;
            }
            
            .card-content {
                flex-direction: column;
                text-align: center;
                gap: 1.5rem;
            }
            
            .activity-item {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .activity-meta {
                flex-direction: column;
                gap: 0.75rem;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .welcome-banner {
                padding: 2rem 1rem;
            }
            
            .welcome-banner h2 {
                font-size: 1.8rem;
            }
        }

        /* Animation Keyframes */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .fade-in {
            animation: fadeInUp 0.6s ease-out;
        }

        /* Loading Animation */
        .loading {
            position: relative;
            overflow: hidden;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% { left: -100%; }
            100% { left: 100%; }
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
                <a href="dashboard.php" class="menu-item active">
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
            <h1>Affairs Portal Dashboard</h1>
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

        <!-- Welcome Banner -->
        <div class="welcome-banner fade-in">
            <h2>Welcome back, <?php echo htmlspecialchars($current_user['name']); ?>! 👋</h2>
            <p>Here's what's happening in your School Affairs Portal today</p>
        </div>

        <!-- Success Messages -->
        <?php if (isset($password_message)): ?>
            <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo $password_message; ?>
            </div>
        <?php endif; ?>

        <!-- Setup Notice -->
        <?php if ($total_items === 0 && $total_requests === 0): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                <strong>Setup Required:</strong> Some features need database tables to be created. 
                <a href="../setup_tables.php" style="color: var(--info); text-decoration: underline; font-weight: 700;">Run setup script</a>
            </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="inventory.php" class="action-btn">
                <div class="action-icon">
                    <i class="fas fa-boxes"></i>
                </div>
                <div class="action-text">Manage Inventory</div>
            </a>
            <a href="item-requests.php" class="action-btn">
                <div class="action-icon">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <div class="action-text">Review Requests</div>
            </a>
            <a href="documents.php" class="action-btn">
                <div class="action-icon">
                    <i class="fas fa-file-upload"></i>
                </div>
                <div class="action-text">Verify Documents</div>
            </a>
            <a href="parents.php" class="action-btn">
                <div class="action-icon">
                    <i class="fas fa-user-cog"></i>
                </div>
                <div class="action-text">Manage Parents</div>
            </a>
        </div>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card inventory" onclick="window.location.href='inventory.php'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Total Items</h3>
                        <div class="number"><?php echo $total_items; ?></div>
                        <div class="sub-text">In inventory</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-boxes"></i>
                    </div>
                </div>
            </div>
            
            <div class="card low-stock" onclick="window.location.href='inventory.php?filter=low_stock'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Low Stock</h3>
                        <div class="number"><?php echo $low_stock_items; ?></div>
                        <div class="sub-text">Need restocking</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
            
            <div class="card requests" onclick="window.location.href='item-requests.php'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Item Requests</h3>
                        <div class="number"><?php echo $total_requests; ?></div>
                        <div class="sub-text">Total requests</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                </div>
            </div>
            
            <div class="card pending" onclick="window.location.href='item-requests.php?status=pending'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Pending Requests</h3>
                        <div class="number"><?php echo $pending_requests; ?></div>
                        <div class="sub-text">Awaiting approval</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>
            
            <div class="card documents" onclick="window.location.href='documents.php'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Documents</h3>
                        <div class="number"><?php echo $total_documents; ?></div>
                        <div class="sub-text">Total submitted</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                </div>
            </div>
            
            <div class="card pending" onclick="window.location.href='documents.php?status=pending'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Pending Documents</h3>
                        <div class="number"><?php echo $pending_documents; ?></div>
                        <div class="sub-text">Awaiting verification</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-file-import"></i>
                    </div>
                </div>
            </div>

            <div class="card parents" onclick="window.location.href='parents.php'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Active Parents</h3>
                        <div class="number"><?php echo $active_parents; ?></div>
                        <div class="sub-text">Parent accounts</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-friends"></i>
                    </div>
                </div>
            </div>

            <div class="card pending" onclick="window.location.href='parents.php?status=inactive'">
                <div class="card-content">
                    <div class="card-text">
                        <h3>Inactive Parents</h3>
                        <div class="number"><?php echo $inactive_parents; ?></div>
                        <div class="sub-text">Deactivated accounts</div>
                    </div>
                    <div class="card-icon">
                        <i class="fas fa-user-slash"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Activity Grid -->
        <div class="activity-grid">
            <!-- Recent Requests -->
            <div class="activity-section">
                <div class="section-header">
                    <h2><i class="fas fa-clipboard-list"></i> Recent Item Requests</h2>
                    <a href="item-requests.php" class="view-all">View All</a>
                </div>
                <div class="activity-list">
                    <?php if (empty($recent_requests)): ?>
                        <div class="activity-item">
                            <div class="activity-content">
                                <div class="activity-title">No recent requests</div>
                                <div class="activity-desc">Item requests will appear here once teachers start making requests</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_requests as $request): ?>
                            <div class="activity-item">
                                <div class="activity-icon request">
                                    <i class="fas fa-clipboard-check"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title">
                                        <?php echo htmlspecialchars($request['item_name']); ?>
                                    </div>
                                    <div class="activity-desc">
                                        Requested by <?php echo htmlspecialchars($request['teacher_firstname'] . ' ' . $request['teacher_lastname']); ?> - 
                                        Qty: <?php echo $request['quantity_requested']; ?>
                                    </div>
                                    <div class="activity-meta">
                                        <span><?php echo timeAgo($request['created_at']); ?></span>
                                        <span class="status-badge status-<?php echo $request['status']; ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Documents -->
            <div class="activity-section">
                <div class="section-header">
                    <h2><i class="fas fa-file-alt"></i> Recent Documents</h2>
                    <a href="documents.php" class="view-all">View All</a>
                </div>
                <div class="activity-list">
                    <?php if (empty($recent_documents)): ?>
                        <div class="activity-item">
                            <div class="activity-content">
                                <div class="activity-title">No recent documents</div>
                                <div class="activity-desc">Document submissions will appear here once parents start uploading</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_documents as $document): ?>
                            <div class="activity-item">
                                <div class="activity-icon document">
                                    <i class="fas fa-file-upload"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title">
                                        <?php echo htmlspecialchars($document['document_type']); ?>
                                    </div>
                                    <div class="activity-desc">
                                        Submitted by <?php echo htmlspecialchars($document['parent_firstname'] . ' ' . $document['parent_lastname']); ?> for 
                                        <?php echo htmlspecialchars($document['student_firstname'] . ' ' . $document['student_lastname']); ?>
                                    </div>
                                    <div class="activity-meta">
                                        <span><?php echo timeAgo($document['submitted_at']); ?></span>
                                        <span class="status-badge status-<?php echo $document['status']; ?>">
                                            <?php echo ucfirst($document['status']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Notifications Section -->
        <div class="activity-section">
            <div class="section-header">
                <h2><i class="fas fa-bell"></i> Recent Notifications</h2>
                <a href="notifications.php" class="view-all">View All</a>
            </div>
            <div class="activity-list">
                <?php if (empty($recent_notifications)): ?>
                    <div class="activity-item">
                        <div class="activity-content">
                            <div class="activity-title">No recent notifications</div>
                            <div class="activity-desc">Notifications will appear here for important updates</div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_notifications as $notification): ?>
                        <div class="activity-item">
                            <div class="activity-icon notification">
                                <i class="fas fa-bell"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                <div class="activity-desc"><?php echo htmlspecialchars($notification['message']); ?></div>
                                <div class="activity-meta">
                                    <span><?php echo timeAgo($notification['created_at']); ?></span>
                                    <span class="status-badge"><?php echo ucfirst($notification['type']); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Profile Section -->
        <div class="profile-section">
            <div class="section-header">
                <h2><i class="fas fa-user-circle"></i> Profile Information</h2>
            </div>
            
            <div class="profile-grid">
                <!-- Personal Information -->
                <div class="profile-info-card">
                    <h3><i class="fas fa-info-circle"></i> Account Information</h3>
                    
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskUsername($user['username']); ?></span>
                        </div>
                    </div>
                    
                    <?php if (isset($user['email'])): ?>
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskEmail($user['email']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (isset($user['contact'])): ?>
                    <div class="info-item">
                        <div class="info-label">Contact Number</div>
                        <div class="info-value">
                            <span class="masked-info"><?php echo maskContact($user['contact']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="info-item">
                        <div class="info-label">Role</div>
                        <div class="info-value"><?php echo ucfirst($current_user['role']); ?></div>
                    </div>

                    <div class="security-note">
                        <i class="fas fa-shield-alt"></i>
                        <strong>Security Note:</strong> Sensitive information is masked for your protection.
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="password-card">
                    <h3><i class="fas fa-lock"></i> Change Password</h3>
                    
                    <form method="POST">
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="6">
                        </div>
                        
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Add interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            // Card hover effects
            const cards = document.querySelectorAll('.card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-10px) scale(1.02)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });

            // Action button effects
            const actionBtns = document.querySelectorAll('.action-btn');
            actionBtns.forEach(btn => {
                btn.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px) scale(1.03)';
                });
                
                btn.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });

            // Form input effects
            const formInputs = document.querySelectorAll('.form-control');
            formInputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });

            // Add loading state to forms
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function() {
                    const submitBtn = this.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                        submitBtn.disabled = true;
                        submitBtn.classList.add('loading');
                    }
                });
            });

            // Auto-refresh notifications every 30 seconds
            setInterval(() => {
                // In a real app, this would fetch new notifications
                console.log('Checking for new data...');
            }, 30000);
        });

        // Simple toast notification function
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 1rem 1.5rem;
                background: ${type === 'success' ? 'var(--success)' : 'var(--danger)'};
                color: white;
                border-radius: 10px;
                font-weight: 600;
                z-index: 10000;
                box-shadow: var(--shadow-hover);
                animation: slideInRight 0.3s ease-out;
            `;
            toast.innerHTML = message;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.remove();
            }, 3000);
        }

        // Add slideInRight animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideInRight {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>