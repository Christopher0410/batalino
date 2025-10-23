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

// Verify/Reject document
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['handle_document'])) {
    $document_id = (int)$_POST['document_id'];
    $action = $_POST['action'];
    $admin_notes = trim($_POST['admin_notes'] ?? '');
    
    if ($action === 'verify') {
        $db->update("UPDATE documents SET status = 'verified', verified_at = NOW(), verified_by = ?, admin_notes = ? WHERE document_id = ?", 
                   [$current_user['id'], $admin_notes, $document_id]);
        
        // Create notification for parent
        $document = $db->getSingle("SELECT * FROM documents WHERE document_id = ?", [$document_id]);
        $notification_message = "Your document '{$document['document_type']}' has been verified and approved. " . $admin_notes;
        $db->insert("INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type, is_read, created_at) 
                   VALUES (?, 'parent', 'Document Verified', ?, 'document_submission', ?, 'document', 0, NOW())", 
                   [$document['parent_id'], $notification_message, $document_id]);
        
        $message = "Document verified successfully!";
        $message_type = "success";
    } elseif ($action === 'reject') {
        $db->update("UPDATE documents SET status = 'rejected', verified_at = NOW(), verified_by = ?, admin_notes = ? WHERE document_id = ?", 
                   [$current_user['id'], $admin_notes, $document_id]);
        
        // Create notification for parent
        $document = $db->getSingle("SELECT * FROM documents WHERE document_id = ?", [$document_id]);
        $notification_message = "Your document '{$document['document_type']}' has been rejected. Reason: " . $admin_notes;
        $db->insert("INSERT INTO notifications (user_id, user_type, title, message, type, related_id, related_type, is_read, created_at) 
                   VALUES (?, 'parent', 'Document Rejected', ?, 'document_submission', ?, 'document', 0, NOW())", 
                   [$document['parent_id'], $notification_message, $document_id]);
        
        $message = "Document rejected successfully!";
        $message_type = "success";
    }
}

// Delete document
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_document'])) {
    $document_id = (int)$_POST['document_id'];
    
    // Get document info to delete file
    $document = $db->getSingle("SELECT * FROM documents WHERE document_id = ?", [$document_id]);
    
    if ($document) {
        // Delete physical file
        $file_path = "../" . $document['file_path'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        // Delete database record
        $result = $db->update("DELETE FROM documents WHERE document_id = ?", [$document_id]);
        
        if ($result) {
            $message = "Document deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Error deleting document. Please try again.";
            $message_type = "error";
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$parent_filter = $_GET['parent'] ?? 'all';
$document_type_filter = $_GET['document_type'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$where_conditions = [];
$params = [];

if ($status_filter !== 'all') {
    $where_conditions[] = "d.status = ?";
    $params[] = $status_filter;
}

if ($parent_filter !== 'all') {
    $where_conditions[] = "d.parent_id = ?";
    $params[] = $parent_filter;
}

if ($document_type_filter !== 'all') {
    $where_conditions[] = "d.document_type = ?";
    $params[] = $document_type_filter;
}

if (!empty($search)) {
    $where_conditions[] = "(d.document_type LIKE ? OR p.parent_firstname LIKE ? OR p.parent_lastname LIKE ? OR s.student_firstname LIKE ? OR s.student_lastname LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Get documents with related data
$query = "SELECT d.*, 
                 p.parent_firstname, p.parent_lastname, p.email as parent_email,
                 s.student_firstname, s.student_lastname,
                 a.name as verified_by_name
          FROM documents d 
          JOIN parent p ON d.parent_id = p.parent_id 
          JOIN student s ON d.student_id = s.student_id 
          LEFT JOIN admin a ON d.verified_by = a.admin_id
          $where_clause 
          ORDER BY 
            CASE 
                WHEN d.status = 'pending' THEN 1
                WHEN d.status = 'received' THEN 2
                WHEN d.status = 'verified' THEN 3
                ELSE 4
            END,
            d.submitted_at DESC";

$documents = $db->getAll($query, $params);

// Get parents for filter
$parents = $db->getAll("SELECT parent_id, parent_firstname, parent_lastname FROM parent ORDER BY parent_firstname, parent_lastname");

// Get document types for filter
$document_types = $db->getAll("SELECT DISTINCT document_type FROM documents WHERE document_type IS NOT NULL ORDER BY document_type");

// Get stats for cards
$total_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents")['count'] ?? 0;
$pending_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE status = 'pending'")['count'] ?? 0;
$verified_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE status = 'verified'")['count'] ?? 0;
$rejected_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE status = 'rejected'")['count'] ?? 0;

// Recent documents (last 7 days)
$recent_documents = $db->getSingle("SELECT COUNT(*) as count FROM documents WHERE submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")['count'] ?? 0;

// Get document for viewing (if requested via modal)
$view_document = null;
if (isset($_GET['view_id'])) {
    $view_id = (int)$_GET['view_id'];
    $view_document = $db->getSingle("SELECT d.*, 
                                            p.parent_firstname, p.parent_lastname, p.email as parent_email,
                                            s.student_firstname, s.student_lastname,
                                            a.name as verified_by_name
                                     FROM documents d 
                                     JOIN parent p ON d.parent_id = p.parent_id 
                                     JOIN student s ON d.student_id = s.student_id 
                                     LEFT JOIN admin a ON d.verified_by = a.admin_id
                                     WHERE d.document_id = ?", [$view_id]);
}

// Get document for verification (if requested via modal)
$verify_document = null;
if (isset($_GET['verify_id'])) {
    $verify_id = (int)$_GET['verify_id'];
    $verify_document = $db->getSingle("SELECT d.*, 
                                              p.parent_firstname, p.parent_lastname, p.email as parent_email,
                                              s.student_firstname, s.student_lastname
                                       FROM documents d 
                                       JOIN parent p ON d.parent_id = p.parent_id 
                                       JOIN student s ON d.student_id = s.student_id 
                                       WHERE d.document_id = ?", [$verify_id]);
}

// Get document for rejection (if requested via modal)
$reject_document = null;
if (isset($_GET['reject_id'])) {
    $reject_id = (int)$_GET['reject_id'];
    $reject_document = $db->getSingle("SELECT d.*, 
                                              p.parent_firstname, p.parent_lastname, p.email as parent_email,
                                              s.student_firstname, s.student_lastname
                                       FROM documents d 
                                       JOIN parent p ON d.parent_id = p.parent_id 
                                       JOIN student s ON d.student_id = s.student_id 
                                       WHERE d.document_id = ?", [$reject_id]);
}

// Get document for deletion (if requested via modal)
$delete_document = null;
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    $delete_document = $db->getSingle("SELECT d.*, 
                                              p.parent_firstname, p.parent_lastname,
                                              s.student_firstname, s.student_lastname
                                       FROM documents d 
                                       JOIN parent p ON d.parent_id = p.parent_id 
                                       JOIN student s ON d.student_id = s.student_id 
                                       WHERE d.document_id = ?", [$delete_id]);
}

// Function to get file icon based on file type
function getFileIcon($filename) {
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    
    $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
    $document_extensions = ['pdf', 'doc', 'docx'];
    $spreadsheet_extensions = ['xls', 'xlsx', 'csv'];
    
    if (in_array($extension, $image_extensions)) {
        return 'fa-file-image';
    } elseif (in_array($extension, $document_extensions)) {
        return 'fa-file-pdf';
    } elseif (in_array($extension, $spreadsheet_extensions)) {
        return 'fa-file-excel';
    } else {
        return 'fa-file';
    }
}

// Function to format file size
function formatFileSize($bytes) {
    if ($bytes == 0) return '0 B';
    
    $units = ['B', 'KB', 'MB', 'GB'];
    $base = 1024;
    $class = min((int)log($bytes, $base), count($units) - 1);
    
    return sprintf('%1.2f', $bytes / pow($base, $class)) . ' ' . $units[$class];
}

// Function to get status badge class
function getStatusBadge($status) {
    switch ($status) {
        case 'pending': return 'status-pending';
        case 'verified': return 'status-verified';
        case 'rejected': return 'status-rejected';
        case 'received': return 'status-received';
        default: return 'status-pending';
    }
}

// Function to get status text
function getStatusText($status) {
    switch ($status) {
        case 'pending': return 'Pending Review';
        case 'verified': return 'Verified';
        case 'rejected': return 'Rejected';
        case 'received': return 'Received';
        default: return ucfirst($status);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Management - School Affairs Portal</title>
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
        .stat-card.verified { border-left-color: var(--success); }
        .stat-card.rejected { border-left-color: var(--danger); }
        .stat-card.recent { border-left-color: var(--primary-light); }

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
        .stat-card.verified .stat-icon { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .stat-card.rejected .stat-icon { background: rgba(220, 53, 69, 0.15); color: var(--danger); }
        .stat-card.recent .stat-icon { background: rgba(32, 201, 151, 0.15); color: var(--primary-light); }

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

        .documents-table {
            width: 100%;
            border-collapse: collapse;
        }

        .documents-table th {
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

        .documents-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .documents-table tr:hover {
            background: var(--light);
        }

        .documents-table tr:last-child td {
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

        .status-verified {
            background: rgba(40, 167, 69, 0.15);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .status-rejected {
            background: rgba(220, 53, 69, 0.15);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.3);
        }

        .status-received {
            background: rgba(23, 162, 184, 0.15);
            color: var(--info);
            border: 1px solid rgba(23, 162, 184, 0.3);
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
        .btn-verify { background: rgba(40, 167, 69, 0.15); color: var(--success); }
        .btn-reject { background: rgba(255, 193, 7, 0.15); color: var(--warning); }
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
            max-width: 800px;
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

        /* Document Preview Styles */
        .document-preview {
            text-align: center;
            margin-bottom: 2rem;
        }

        .preview-container {
            max-width: 100%;
            margin: 0 auto;
            border: 2px solid var(--border);
            border-radius: 10px;
            overflow: hidden;
            background: var(--light);
        }

        .file-preview-large {
            padding: 2rem;
        }

        .file-icon-large {
            font-size: 5rem;
            color: var(--primary);
            margin-bottom: 1rem;
        }

        .image-preview {
            max-width: 100%;
            max-height: 400px;
            object-fit: contain;
        }

        .pdf-preview {
            width: 100%;
            height: 500px;
            border: none;
        }

        .download-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            margin-top: 1rem;
        }

        .download-btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        /* Document Details */
        .document-details {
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
            <h1>Document Management</h1>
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
                <h2>Document Management</h2>
                <p>Manage and verify all submitted documents from parents</p>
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
            <div class="stat-card total" onclick="setFilter('status', 'all')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Total Documents</h3>
                        <div class="stat-number"><?php echo $total_documents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card pending" onclick="setFilter('status', 'pending')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Pending Review</h3>
                        <div class="stat-number"><?php echo $pending_documents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card verified" onclick="setFilter('status', 'verified')">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Verified</h3>
                        <div class="stat-number"><?php echo $verified_documents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card recent">
                <div class="stat-content">
                    <div class="stat-text">
                        <h3>Last 7 Days</h3>
                        <div class="stat-number"><?php echo $recent_documents; ?></div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-calendar-week"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" action="" id="filterForm">
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="received" <?php echo $status_filter === 'received' ? 'selected' : ''; ?>>Received</option>
                            <option value="verified" <?php echo $status_filter === 'verified' ? 'selected' : ''; ?>>Verified</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Parent</label>
                        <select name="parent" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $parent_filter === 'all' ? 'selected' : ''; ?>>All Parents</option>
                            <?php foreach ($parents as $parent): ?>
                                <option value="<?php echo $parent['parent_id']; ?>" <?php echo $parent_filter == $parent['parent_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($parent['parent_firstname'] . ' ' . $parent['parent_lastname']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Document Type</label>
                        <select name="document_type" class="form-control" onchange="document.getElementById('filterForm').submit()">
                            <option value="all" <?php echo $document_type_filter === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <?php foreach ($document_types as $type): ?>
                                <option value="<?php echo htmlspecialchars($type['document_type']); ?>" <?php echo $document_type_filter === $type['document_type'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($type['document_type']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Search</label>
                        <div style="display: flex; gap: 0.5rem;">
                            <input type="text" name="search" class="form-control" placeholder="Search documents..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="btn btn-primary btn-icon">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Documents Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-file-alt"></i> Documents (<?php echo count($documents); ?>)</h3>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($documents)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-alt"></i>
                        <h3>No documents found</h3>
                        <p>No documents match your current filters.</p>
                        <a href="documents.php" class="btn btn-primary" style="margin-top: 1rem;">
                            <i class="fas fa-refresh"></i>
                            Clear Filters
                        </a>
                    </div>
                <?php else: ?>
                    <table class="documents-table">
                        <thead>
                            <tr>
                                <th>Document Type</th>
                                <th>Parent</th>
                                <th>Student</th>
                                <th>File</th>
                                <th>Submitted</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($documents as $document): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($document['document_type']); ?></strong>
                                    </td>
                                    <td><?php echo htmlspecialchars($document['parent_firstname'] . ' ' . $document['parent_lastname']); ?></td>
                                    <td><?php echo htmlspecialchars($document['student_firstname'] . ' ' . $document['student_lastname']); ?></td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                                            <i class="fas <?php echo getFileIcon($document['file_path']); ?>" style="color: var(--primary);"></i>
                                            <span style="font-size: 0.9rem;"><?php echo htmlspecialchars(basename($document['file_path'])); ?></span>
                                        </div>
                                        <small style="color: var(--secondary);"><?php echo formatFileSize($document['file_size']); ?></small>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($document['submitted_at'])); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo getStatusBadge($document['status']); ?>">
                                            <?php echo getStatusText($document['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn-action btn-view" onclick="viewDocument(<?php echo $document['document_id']; ?>)"
                                                    title="View Document">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            
                                            <?php if ($document['status'] === 'pending' || $document['status'] === 'received'): ?>
                                                <button class="btn-action btn-verify" onclick="verifyDocument(<?php echo $document['document_id']; ?>)"
                                                        title="Verify Document">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button class="btn-action btn-reject" onclick="rejectDocument(<?php echo $document['document_id']; ?>)"
                                                        title="Reject Document">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button class="btn-action btn-delete" onclick="deleteDocument(<?php echo $document['document_id']; ?>)"
                                                    title="Delete Document">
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

    <!-- View Document Modal -->
    <?php if ($view_document): ?>
    <div class="modal active" id="viewDocumentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-eye"></i> Document Details</h3>
                <button class="close-modal" onclick="closeModal('viewDocumentModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="document-preview">
                    <div class="preview-container">
                        <?php
                        $file_extension = strtolower(pathinfo($view_document['file_path'], PATHINFO_EXTENSION));
                        $is_image = in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp']);
                        $is_pdf = $file_extension === 'pdf';
                        ?>
                        
                        <?php if ($is_image): ?>
                            <div style="text-align: center; padding: 2rem;">
                                <img src="../<?php echo htmlspecialchars($view_document['file_path']); ?>" 
                                     alt="<?php echo htmlspecialchars($view_document['document_type']); ?>" 
                                     class="image-preview"
                                     onerror="this.style.display='none'; document.getElementById('fallbackPreview').style.display='block';">
                            </div>
                        <?php elseif ($is_pdf): ?>
                            <iframe src="../<?php echo htmlspecialchars($view_document['file_path']); ?>#toolbar=0" 
                                    class="pdf-preview" 
                                    onerror="document.getElementById('fallbackPreview').style.display='block';">
                            </iframe>
                        <?php endif; ?>
                        
                        <div id="fallbackPreview" style="display: <?php echo ($is_image || $is_pdf) ? 'none' : 'block'; ?>;" class="file-preview-large">
                            <div class="file-icon-large">
                                <i class="fas <?php echo getFileIcon($view_document['file_path']); ?>"></i>
                            </div>
                            <div class="file-name"><?php echo htmlspecialchars(basename($view_document['file_path'])); ?></div>
                            <div class="file-size"><?php echo formatFileSize($view_document['file_size']); ?></div>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; justify-content: center; margin-top: 1rem;">
                        <a href="../<?php echo htmlspecialchars($view_document['file_path']); ?>" 
                           download 
                           class="download-btn">
                            <i class="fas fa-download"></i> Download File
                        </a>
                        <a href="../<?php echo htmlspecialchars($view_document['file_path']); ?>" 
                           target="_blank" 
                           class="download-btn" style="background: var(--info);">
                            <i class="fas fa-external-link-alt"></i> Open in New Tab
                        </a>
                    </div>
                </div>
                
                <div class="document-details">
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Document Type</div>
                            <div class="detail-value"><?php echo htmlspecialchars($view_document['document_type']); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Status</div>
                            <div class="detail-value">
                                <span class="status-badge <?php echo getStatusBadge($view_document['status']); ?>">
                                    <?php echo getStatusText($view_document['status']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Parent</div>
                            <div class="detail-value"><?php echo htmlspecialchars($view_document['parent_firstname'] . ' ' . $view_document['parent_lastname']); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Student</div>
                            <div class="detail-value"><?php echo htmlspecialchars($view_document['student_firstname'] . ' ' . $view_document['student_lastname']); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Submitted Date</div>
                            <div class="detail-value"><?php echo date('F j, Y g:i A', strtotime($view_document['submitted_at'])); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">File Size</div>
                            <div class="detail-value"><?php echo formatFileSize($view_document['file_size']); ?></div>
                        </div>
                        <?php if ($view_document['verified_by_name']): ?>
                            <div class="detail-item">
                                <div class="detail-label">Verified By</div>
                                <div class="detail-value"><?php echo htmlspecialchars($view_document['verified_by_name']); ?></div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Verified Date</div>
                                <div class="detail-value"><?php echo date('F j, Y g:i A', strtotime($view_document['verified_at'])); ?></div>
                            </div>
                        <?php endif; ?>
                        <?php if ($view_document['admin_notes']): ?>
                            <div class="detail-item" style="grid-column: 1 / -1;">
                                <div class="detail-label">Admin Notes</div>
                                <div class="detail-value"><?php echo nl2br(htmlspecialchars($view_document['admin_notes'])); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" onclick="closeModal('viewDocumentModal')" 
                        style="background: var(--light); color: var(--secondary);">Close</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Verify Document Modal -->
    <?php if ($verify_document): ?>
    <div class="modal active" id="verifyDocumentModal">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="document_id" value="<?php echo $verify_document['document_id']; ?>">
                <input type="hidden" name="action" value="verify">
                <input type="hidden" name="handle_document" value="1">
                
                <div class="modal-header">
                    <h3><i class="fas fa-check-circle"></i> Verify Document</h3>
                    <button type="button" class="close-modal" onclick="closeModal('verifyDocumentModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 2rem;">
                        <div style="font-size: 3rem; color: var(--success); margin-bottom: 1rem;">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h3 style="color: var(--text);">Verify Document</h3>
                        <p style="color: var(--secondary);"><?php echo htmlspecialchars($verify_document['document_type']); ?></p>
                    </div>
                    
                    <div style="background: rgba(40, 167, 69, 0.1); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid var(--success);">
                        <i class="fas fa-info-circle" style="color: var(--success);"></i>
                        This action will mark the document as verified and notify the parent.
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Admin Notes (Optional)</label>
                        <textarea name="admin_notes" class="form-control" placeholder="Add any notes or comments about this verification..." rows="4"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('verifyDocumentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" class="btn" style="background: var(--success); color: white;">
                        <i class="fas fa-check"></i> Verify Document
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Reject Document Modal -->
    <?php if ($reject_document): ?>
    <div class="modal active" id="rejectDocumentModal">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="document_id" value="<?php echo $reject_document['document_id']; ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="handle_document" value="1">
                
                <div class="modal-header">
                    <h3><i class="fas fa-times-circle"></i> Reject Document</h3>
                    <button type="button" class="close-modal" onclick="closeModal('rejectDocumentModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 2rem;">
                        <div style="font-size: 3rem; color: var(--danger); margin-bottom: 1rem;">
                            <i class="fas fa-times-circle"></i>
                        </div>
                        <h3 style="color: var(--text);">Reject Document</h3>
                        <p style="color: var(--secondary);"><?php echo htmlspecialchars($reject_document['document_type']); ?></p>
                    </div>
                    
                    <div style="background: rgba(220, 53, 69, 0.1); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; border-left: 4px solid var(--danger);">
                        <i class="fas fa-exclamation-triangle" style="color: var(--danger);"></i>
                        This action will mark the document as rejected and notify the parent with the reason provided.
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Rejection Reason *</label>
                        <textarea name="admin_notes" class="form-control" placeholder="Please provide a reason for rejecting this document..." rows="4" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('rejectDocumentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" class="btn" style="background: var(--danger); color: white;">
                        <i class="fas fa-times"></i> Reject Document
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Delete Document Modal -->
    <?php if ($delete_document): ?>
    <div class="modal active" id="deleteDocumentModal">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="document_id" value="<?php echo $delete_document['document_id']; ?>">
                <input type="hidden" name="delete_document" value="1">
                
                <div class="modal-header" style="background: linear-gradient(135deg, var(--danger) 0%, #e74c3c 100%);">
                    <h3><i class="fas fa-trash-alt"></i> Delete Document</h3>
                    <button type="button" class="close-modal" onclick="closeModal('deleteDocumentModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="text-align: center; padding: 1rem;">
                        <div style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h4 style="color: var(--text); margin-bottom: 1rem;">Confirm Deletion</h4>
                        <p style="color: var(--secondary); line-height: 1.6; margin-bottom: 1.5rem;">
                            Are you sure you want to delete the document <strong>"<?php echo htmlspecialchars($delete_document['document_type']); ?>"</strong>?
                            This action cannot be undone and will permanently remove this document from the system.
                        </p>
                        <div style="background: rgba(220, 53, 69, 0.1); padding: 1rem; border-radius: 8px; border-left: 4px solid var(--danger);">
                            <p style="margin: 0; color: var(--danger); font-weight: 600;">
                                <i class="fas fa-info-circle"></i>
                                Warning: This will also delete the physical file from the server!
                            </p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('deleteDocumentModal')" 
                            style="background: var(--light); color: var(--secondary);">Cancel</button>
                    <button type="submit" class="btn" 
                            style="background: var(--danger); color: white;">Delete Document</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // Document action functions
        function viewDocument(documentId) {
            const url = new URL(window.location);
            url.searchParams.set('view_id', documentId);
            window.location.href = url.toString();
        }

        function verifyDocument(documentId) {
            const url = new URL(window.location);
            url.searchParams.set('verify_id', documentId);
            window.location.href = url.toString();
        }

        function rejectDocument(documentId) {
            const url = new URL(window.location);
            url.searchParams.set('reject_id', documentId);
            window.location.href = url.toString();
        }

        function deleteDocument(documentId) {
            const url = new URL(window.location);
            url.searchParams.set('delete_id', documentId);
            window.location.href = url.toString();
        }

        // Modal functions
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = 'auto';
            // Remove modal parameters from URL
            const url = new URL(window.location);
            url.searchParams.delete('view_id');
            url.searchParams.delete('verify_id');
            url.searchParams.delete('reject_id');
            url.searchParams.delete('delete_id');
            window.history.replaceState({}, '', url);
        }

        // Filter functions
        function setFilter(type, value) {
            const url = new URL(window.location);
            url.searchParams.set(type, value);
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
            <?php if ($view_document): ?>document.getElementById('viewDocumentModal').classList.add('active');<?php endif; ?>
            <?php if ($verify_document): ?>document.getElementById('verifyDocumentModal').classList.add('active');<?php endif; ?>
            <?php if ($reject_document): ?>document.getElementById('rejectDocumentModal').classList.add('active');<?php endif; ?>
            <?php if ($delete_document): ?>document.getElementById('deleteDocumentModal').classList.add('active');<?php endif; ?>
        });
    </script>
</body>
</html>