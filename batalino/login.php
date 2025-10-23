<?php
session_start();
require_once 'config/database.php';

class Auth {
    private $db;
    
    public function __construct() {
        $this->db = new Database();
    }
    
    public function login($username, $password) {
        $conn = $this->db->getConnection();
        
        // Check in all user tables
        $tables = ['Admin', 'Staff', 'Teacher', 'Parent', 'Student'];
        $userFound = false;
        $correctPassword = false;
        
        foreach ($tables as $table) {
            try {
                // First, check if the table has a username column
                $checkColumnQuery = "SHOW COLUMNS FROM $table LIKE 'username'";
                $checkStmt = $conn->prepare($checkColumnQuery);
                $checkStmt->execute();
                
                if ($checkStmt->rowCount() === 0) {
                    // Skip this table if it doesn't have a username column
                    continue;
                }
                
                // Now query the table for the username
                $query = "SELECT * FROM $table WHERE username = :username LIMIT 1";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':username', $username);
                $stmt->execute();
                
                if ($stmt->rowCount() > 0) {
                    $userFound = true;
                    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Verify password using password_verify (for bcrypt)
                    if (password_verify($password, $userData['password'])) {
                        $correctPassword = true;
                        
                        // CHECK ACCOUNT STATUS BEFORE LOGGING IN
                        $statusCheck = $this->checkAccountStatus($userData, $table);
                        if ($statusCheck === 'pending') {
                            return 'account_pending';
                        } elseif ($statusCheck === 'inactive') {
                            return 'account_inactive';
                        }
                        
                        // Set session variables
                        $this->setUserSession($userData, $table);
                        return 'success';
                    }
                    break; // Stop checking other tables since we found the username
                }
            } catch (PDOException $e) {
                // Log the error but continue checking other tables
                error_log("Error checking table $table: " . $e->getMessage());
                continue;
            }
        }
        
        // Return specific error codes
        if (!$userFound) {
            return 'username_not_found';
        } elseif ($userFound && !$correctPassword) {
            return 'wrong_password';
        }
        
        return false;
    }
    
    private function checkAccountStatus($userData, $table) {
        // Check if the account is pending or inactive
        if (isset($userData['status'])) {
            $status = strtolower($userData['status']);
            
            if ($status === 'pending') {
                return 'pending';
            } elseif ($status === 'inactive') {
                return 'inactive';
            }
        }
        
        // For Admin, Staff, Teacher - check if they have status fields
        if ($table === 'Admin' || $table === 'Staff' || $table === 'Teacher') {
            // If these tables have status fields, check them
            if (isset($userData['status'])) {
                $status = strtolower($userData['status']);
                if ($status === 'pending') {
                    return 'pending';
                } elseif ($status === 'inactive') {
                    return 'inactive';
                }
            }
            // If no status field or status is active, return true
            return 'active';
        }
        
        // Default to active if no status field found
        return 'active';
    }
    
    private function setUserSession($userData, $table) {
        // Set session variables based on table structure
        $idField = strtolower($table) . '_id';
        $_SESSION['user_id'] = $userData[$idField] ?? $userData['admin_id'] ?? $userData['staff_id'] ?? $userData['teacher_id'] ?? $userData['parent_id'] ?? $userData['student_id'];
        $_SESSION['username'] = $userData['username'];
        $_SESSION['role'] = $userData['role'] ?? strtolower($table);
        $_SESSION['table'] = $table;
        
        // Add user-specific data to session
        if ($table === 'Admin') {
            $_SESSION['name'] = $userData['name'] ?? 'Administrator';
        } else {
            $name_parts = [];
            
            // Check for common name field patterns
            $nameFields = [
                'first_name', 'firstname', 'fname',
                strtolower($table) . '_firstname', strtolower($table) . '_fname'
            ];
            
            foreach ($nameFields as $field) {
                if (isset($userData[$field]) && !empty($userData[$field])) {
                    $name_parts[] = $userData[$field];
                    break;
                }
            }
            
            $lastNameFields = [
                'last_name', 'lastname', 'lname',
                strtolower($table) . '_lastname', strtolower($table) . '_lname'
            ];
            
            foreach ($lastNameFields as $field) {
                if (isset($userData[$field]) && !empty($userData[$field])) {
                    $name_parts[] = $userData[$field];
                    break;
                }
            }
            
            $_SESSION['name'] = !empty($name_parts) ? implode(' ', $name_parts) : $userData['username'];
        }
    }
    
    public function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    public function logout() {
        // Clear all session variables
        $_SESSION = array();
        
        // Destroy the session
        session_destroy();
        
        // Redirect to login page with logout message
        header('Location: login.php?logout=success');
        exit;
    }
    
    public function redirectBasedOnRole() {
        if ($this->isLoggedIn()) {
            $role = $_SESSION['role'];
            switch ($role) {
                case 'admin':
                    return 'admin/dashboard.php';
                case 'staff':
                    return 'staff/dashboard.php';
                case 'teacher':
                    return 'teacher/dashboard.php';
                case 'parent':
                    return 'parent/dashboard.php';
                case 'student':
                    return 'student/dashboard.php';
                default:
                    return 'dashboard.php';
            }
        }
        return 'login.php';
    }
    
    // Helper method to check table structure (for debugging)
    public function debugTableStructure($table) {
        $conn = $this->db->getConnection();
        try {
            $query = "DESCRIBE $table";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return "Error: " . $e->getMessage();
        }
    }
}

// Initialize authentication
$auth = new Auth();

// Redirect if already logged in
if ($auth->isLoggedIn()) {
    header('Location: ' . $auth->redirectBasedOnRole());
    exit;
}

// Handle login form submission
$error = '';
$error_type = ''; // To track the type of error for styling
$success_message = '';
$show_pending_modal = false;
$show_success_modal = false;
$show_deactivated_modal = false;
$redirect_url = '';

// Check for logout success message
if (isset($_GET['logout']) && $_GET['logout'] === 'success') {
    $success_message = 'You have been logged out successfully.';
}

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
        $error_type = 'empty_fields';
    } else {
        $login_result = $auth->login($username, $password);
        
        if ($login_result === 'success') {
            $show_success_modal = true;
            $redirect_url = $auth->redirectBasedOnRole();
        } else {
            if ($login_result === 'username_not_found') {
                $error = 'Username doesn\'t exist.';
                $error_type = 'username_not_found';
            } elseif ($login_result === 'wrong_password') {
                $error = 'Wrong Username or Password.';
                $error_type = 'wrong_password';
            } elseif ($login_result === 'account_inactive') {
                $error = 'Your account has been deactivated. Please contact administrator.';
                $error_type = 'account_inactive';
                $show_deactivated_modal = true;
            } elseif ($login_result === 'account_pending') {
                $error = 'Your account is pending approval. Please wait for administrator approval.';
                $error_type = 'account_pending';
                $show_pending_modal = true;
            } else {
                $error = 'Invalid username or password.';
                $error_type = 'general';
            }
        }
    }
}

// Handle logout request
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $auth->logout();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Daycare Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        :root {
            --primary: #27ae60;
            --primary-dark: #219653;
            --secondary: #2c3e50;
            --light: #f8f9fa;
            --dark: #212529;
            --gray: #6c757d;
            --light-gray: #e9ecef;
            --danger: #e74c3c;
            --warning: #f39c12;
            --success: #27ae60;
            --info: #3498db;
        }
        
        body {
            background: linear-gradient(135deg, #27ae60 0%, #2c3e50 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            color: #333;
        }
        
        /* Navigation Bar */
        .topnav {
            background-color: rgba(255, 255, 255, 0.95);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .brand {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--secondary);
            text-decoration: none;
        }
        
        .nav-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .nav-btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        
        .login-container {
            display: flex;
            max-width: 1000px;
            width: 100%;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }
        
        /* Login Form Section */
        .login-form-section {
            flex: 1;
            padding: 3rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .login-header {
            margin-bottom: 2rem;
        }
        
        .login-header h1 {
            font-size: 2.2rem;
            color: var(--secondary);
            margin-bottom: 0.5rem;
        }
        
        .login-header p {
            color: var(--gray);
            font-size: 1.1rem;
        }
        
        /* Form Styles */
        .login-form {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .form-group label {
            font-weight: 600;
            color: var(--secondary);
            font-size: 0.95rem;
        }
        
        .input-with-icon {
            position: relative;
        }
        
        .input-with-icon i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }
        
        .form-control {
            padding: 0.9rem 1rem 0.9rem 3rem;
            border: 2px solid var(--light-gray);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            width: 100%;
        }
        
        .form-control:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 3px rgba(39, 174, 96, 0.2);
        }
        
        /* Error states for input fields */
        .form-control.error {
            border-color: var(--danger);
        }
        
        .form-control.warning {
            border-color: var(--warning);
        }
        
        .btn {
            padding: 0.9rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
        }
        
        /* Visual Section */
        .login-visual {
            flex: 1;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem;
            color: white;
            text-align: center;
        }
        
        .visual-icon {
            font-size: 5rem;
            margin-bottom: 1.5rem;
            opacity: 0.9;
        }
        
        .login-visual h2 {
            font-size: 1.8rem;
            margin-bottom: 1rem;
        }
        
        .login-visual p {
            font-size: 1.1rem;
            opacity: 0.9;
            max-width: 80%;
        }
        
        /* Alert Styles */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: var(--danger);
            border: 1px solid #f5c6cb;
        }
        
        .alert-warning {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: var(--success);
            border: 1px solid #c3e6cb;
        }
        
        .alert-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        /* Footer */
        .footer {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            text-align: center;
            padding: 1.5rem;
            font-size: 0.9rem;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(5px);
            animation: fadeIn 0.3s ease-out;
            overflow-y: auto;
            padding: 20px 0;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .modal-content {
            background-color: white;
            margin: 2% auto;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            animation: slideInModal 0.3s ease-out;
            overflow: hidden;
            position: relative;
        }
        
        @keyframes slideInModal {
            from {
                opacity: 0;
                transform: translateY(-30px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        .modal-header {
            padding: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            margin: 0;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .close-modal {
            font-size: 1.8rem;
            cursor: pointer;
            transition: transform 0.3s ease;
            color: var(--gray);
        }
        
        .close-modal:hover {
            transform: scale(1.2);
            color: var(--dark);
        }
        
        .modal-body {
            padding: 2rem;
            text-align: center;
        }
        
        .modal-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
        }
        
        .modal-body h4 {
            color: var(--secondary);
            margin-bottom: 1rem;
            font-size: 1.3rem;
        }
        
        .modal-body p {
            color: var(--gray);
            line-height: 1.6;
            margin-bottom: 1rem;
        }
        
        .modal-footer {
            padding: 1.5rem 2rem;
            background-color: var(--light-gray);
            display: flex;
            justify-content: center;
        }
        
        .btn-secondary {
            background: var(--gray);
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        /* Success Modal Countdown */
        .countdown-container {
            margin-top: 1.5rem;
            padding: 1rem;
            background-color: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid var(--success);
        }
        
        .countdown-text {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 0.5rem;
        }
        
        .countdown-bar {
            height: 4px;
            background-color: #e9ecef;
            border-radius: 2px;
            overflow: hidden;
        }
        
        .countdown-progress {
            height: 100%;
            background: linear-gradient(90deg, var(--success) 0%, var(--primary-dark) 100%);
            border-radius: 2px;
            animation: countdown 3s linear forwards;
        }
        
        @keyframes countdown {
            from { width: 100%; }
            to { width: 0%; }
        }
        
        /* Specific modal styles */
        .modal-success .modal-header {
            background: linear-gradient(135deg, var(--success) 0%, #1e8449 100%);
            color: white;
        }
        
        .modal-success .modal-icon {
            color: var(--success);
        }
        
        .modal-pending .modal-header {
            background: linear-gradient(135deg, var(--warning) 0%, #e67e22 100%);
            color: white;
        }
        
        .modal-pending .modal-icon {
            color: var(--warning);
        }
        
        .modal-deactivated .modal-header {
            background: linear-gradient(135deg, var(--danger) 0%, #c0392b 100%);
            color: white;
        }
        
        .modal-deactivated .modal-icon {
            color: var(--danger);
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
                max-width: 450px;
            }
            
            .login-visual {
                order: -1;
                padding: 2rem;
            }
            
            .login-form-section {
                padding: 2rem;
            }
            
            .visual-icon {
                font-size: 3.5rem;
            }
            
            .modal-content {
                margin: 5% auto;
                width: 95%;
            }
        }
        
        @media (max-width: 480px) {
            .topnav {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }
            
            .main-content {
                padding: 1rem;
            }
            
            .login-form-section, .login-visual {
                padding: 1.5rem;
            }
            
            .modal-body {
                padding: 1.5rem;
            }
            
            .modal-content {
                margin: 10% auto;
            }
        }

        @media (max-height: 700px) {
            .modal-content {
                margin: 1% auto;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="topnav">
        <a href="index.php" class="brand">BATALINO</a>
        <a href="index.php" class="nav-btn">
            <i class="fas fa-home"></i>
            Home
        </a>
    </nav>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="login-container">
            <!-- Login Form Section -->
            <div class="login-form-section">
                <div class="login-header">
                    <h1>Daycare Management System</h1>
                    <p>Sign in to your account</p>
                </div>
                
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($error)): ?>
                    <div class="alert <?php 
                        if ($error_type === 'username_not_found') echo 'alert-info';
                        elseif ($error_type === 'wrong_password') echo 'alert-danger';
                        elseif ($error_type === 'account_inactive') echo 'alert-danger';
                        elseif ($error_type === 'account_pending') echo 'alert-pending';
                        else echo 'alert-danger';
                    ?>">
                        <i class="fas <?php 
    if ($error_type === 'username_not_found') echo 'fa-user-slash';
    elseif ($error_type === 'wrong_password') echo 'fa-exclamation-triangle'; // Changed from 'fa-lock' to 'fa-exclamation-triangle'
    elseif ($error_type === 'account_inactive') echo 'fa-user-slash';
    elseif ($error_type === 'account_pending') echo 'fa-clock';
    else echo 'fa-exclamation-circle';
?>"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="" class="login-form" id="loginForm">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-with-icon">
                            <i class="fas fa-user"></i>
                            <input type="text" id="username" name="username" class="form-control <?php 
                                if ($error_type === 'username_not_found') echo 'error';
                                elseif ($error_type === 'wrong_password') echo 'warning';
                                elseif ($error_type === 'account_inactive') echo 'error';
                                elseif ($error_type === 'account_pending') echo 'warning';
                            ?>" 
                                   value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" 
                                   placeholder="Enter your username" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="input-with-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="password" name="password" class="form-control <?php 
                                if ($error_type === 'wrong_password') echo 'warning';
                                elseif ($error_type === 'account_inactive') echo 'error';
                                elseif ($error_type === 'account_pending') echo 'warning';
                            ?>" 
                                   placeholder="Enter your password" required>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-sign-in-alt"></i>
                        Login
                    </button>
                </form>
            </div>
            
            <!-- Visual Section -->
            <div class="login-visual">
                <div class="visual-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <h2>Welcome Back!</h2>
                <p>Access your personalized dashboard to manage academic activities, track progress, and stay connected with the school community.</p>
            </div>
        </div>
    </div>
    
    <!-- Success Modal -->
    <?php if ($show_success_modal): ?>
    <div id="successModal" class="modal modal-success" style="display: block;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Login Successful</h3>
                <!-- Remove close button for success modal -->
            </div>
            <div class="modal-body">
                <div class="modal-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h4>Welcome back, <?php echo isset($_SESSION['name']) ? htmlspecialchars($_SESSION['name']) : 'User'; ?>!</h4>
                <p>You have successfully logged in to your account. You will be redirected to your dashboard shortly.</p>
                
                <!-- Countdown section -->
                <div class="countdown-container">
                    <div class="countdown-text">
                        Redirecting in <span id="countdown">3</span> seconds...
                    </div>
                    <div class="countdown-bar">
                        <div class="countdown-progress"></div>
                    </div>
                </div>
            </div>
            <!-- Remove footer/button for success modal -->
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Pending Approval Modal -->
    <?php if ($show_pending_modal): ?>
    <div id="pendingModal" class="modal modal-pending" style="display: block;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-clock"></i> Account Pending Approval</h3>
                <span class="close-modal">&times;</span>
            </div>
            <div class="modal-body">
                <div class="modal-icon">
                    <i class="fas fa-user-clock"></i>
                </div>
                <h4>Your account is pending approval</h4>
                <p>Thank you for registering! Your account is currently under review by our administration team. You will be able to access your account once it has been approved.</p>
                <p>Please check back later or contact the school administration if you have any questions.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Okay, I Understand</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Deactivated Account Modal -->
    <?php if ($show_deactivated_modal): ?>
    <div id="deactivatedModal" class="modal modal-deactivated" style="display: block;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-slash"></i> Account Deactivated</h3>
                <span class="close-modal">&times;</span>
            </div>
            <div class="modal-body">
                <div class="modal-icon">
                    <i class="fas fa-ban"></i>
                </div>
                <h4>Your account has been deactivated</h4>
                <p>We're sorry, but your account is currently deactivated and cannot be accessed.</p>
                <p>This may be due to administrative reasons, security concerns, or account inactivity.</p>
                <p>Please contact the school administration to reactivate your account.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Okay, I Understand</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Footer -->
    <footer class="footer">
        <p>&copy; <?php echo date('Y'); ?> Batalino Daycare Management System. All rights reserved.</p>
    </footer>
    
    <script>
        // Simple animation for form elements
        document.addEventListener('DOMContentLoaded', function() {
            const formControls = document.querySelectorAll('.form-control');
            const loginForm = document.getElementById('loginForm');
            
            formControls.forEach(control => {
                // Add focus effect
                control.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                    // Remove error/warning classes on focus
                    this.classList.remove('error', 'warning');
                });
                
                control.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });
            
            // Add loading state to login button
            if (loginForm) {
                loginForm.addEventListener('submit', function() {
                    const submitBtn = this.querySelector('button[type="submit"]');
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Logging in...';
                    submitBtn.disabled = true;
                });
            }
            
            // Clear error states when user starts typing
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            
            if (usernameInput) {
                usernameInput.addEventListener('input', function() {
                    this.classList.remove('error', 'warning');
                });
            }
            
            if (passwordInput) {
                passwordInput.addEventListener('input', function() {
                    this.classList.remove('warning');
                });
            }
            
            // Modal functionality
            const modals = document.querySelectorAll('.modal');
            
            modals.forEach(modal => {
                if (modal.style.display === 'block') {
                    // Add scroll lock when modal is open
                    document.body.style.overflow = 'hidden';
                    
                    const closeModal = function() {
                        modal.style.animation = 'fadeOut 0.3s ease-out';
                        setTimeout(() => {
                            modal.style.display = 'none';
                            document.body.style.overflow = 'auto';
                        }, 300);
                    };
                    
                    // Handle success modal separately (auto-close and redirect)
                    if (modal.classList.contains('modal-success')) {
                        // Start countdown
                        let countdown = 3;
                        const countdownElement = document.getElementById('countdown');
                        
                        const countdownInterval = setInterval(() => {
                            countdown--;
                            if (countdownElement) {
                                countdownElement.textContent = countdown;
                            }
                            
                            if (countdown <= 0) {
                                clearInterval(countdownInterval);
                                closeModal();
                                // Redirect after modal closes
                                setTimeout(() => {
                                    window.location.href = '<?php echo $redirect_url; ?>';
                                }, 300);
                            }
                        }, 1000);
                        
                        // Success modal cannot be closed manually
                    } else {
                        // For other modals, allow manual closing
                        const closeBtn = modal.querySelector('.close-modal');
                        if (closeBtn) {
                            closeBtn.addEventListener('click', closeModal);
                        }
                        
                        const closeModalBtn = modal.querySelector('.close-modal-btn');
                        if (closeModalBtn) {
                            closeModalBtn.addEventListener('click', closeModal);
                        }
                        
                        modal.addEventListener('click', function(e) {
                            if (e.target === modal) {
                                closeModal();
                            }
                        });
                    }
                    
                    // Add fadeOut animation
                    const style = document.createElement('style');
                    style.textContent = `
                        @keyframes fadeOut {
                            from { opacity: 1; }
                            to { opacity: 0; }
                        }
                    `;
                    document.head.appendChild(style);
                }
            });
            
            // Handle modal scrolling on small screens
            function adjustModalPosition() {
                modals.forEach(modal => {
                    if (modal.style.display === 'block') {
                        const modalContent = modal.querySelector('.modal-content');
                        const viewportHeight = window.innerHeight;
                        const modalHeight = modalContent.offsetHeight;
                        
                        if (modalHeight > viewportHeight * 0.9) {
                            modalContent.style.margin = '1% auto';
                        } else {
                            modalContent.style.margin = '2% auto';
                        }
                    }
                });
            }
            
            window.addEventListener('resize', adjustModalPosition);
            adjustModalPosition();
        });
    </script>
</body>
</html>