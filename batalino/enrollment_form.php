<?php
// Initialize message variables
$message = '';
$messageType = '';
$showSuccessModal = false; // New variable to control modal display

// Database connection
require_once 'config/database.php';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $database = new Database();
        $conn = $database->getConnection();

        // Get form data
        $student_firstname = $_POST['student_firstname'] ?? '';
        $student_middlename = $_POST['student_middlename'] ?? '';
        $student_lastname = $_POST['student_lastname'] ?? '';
        $gender = $_POST['gender'] ?? '';
        $birthday = $_POST['birthday'] ?? '';
        $student_address = $_POST['student_address'] ?? '';
        $parent_firstname = $_POST['parent_firstname'] ?? '';
        $parent_middlename = $_POST['parent_middlename'] ?? '';
        $parent_lastname = $_POST['parent_lastname'] ?? '';
        $contact = $_POST['contact'] ?? '';
        $email = $_POST['email'] ?? '';
        $parent_address = $_POST['parent_address'] ?? '';

        // Validate required fields
        if (empty($student_firstname) || empty($student_lastname) || empty($gender) || 
            empty($birthday) || empty($parent_firstname) || empty($parent_lastname) || 
            empty($contact) || empty($email) || empty($parent_address)) {
            throw new Exception('Please fill in all required fields.');
        }

        // Validate Date of Birth - only check that it's not in the future
        $birthdayDate = new DateTime($birthday);
        $currentDate = new DateTime();
        $maxDate = new DateTime(); // Today
        
        if ($birthdayDate > $maxDate) {
            throw new Exception('Date of Birth cannot be in the future.');
        }

        // Validate contact number - automatically format to start with 09
        $contact = preg_replace('/[^0-9]/', '', $contact); // Remove all non-numeric characters
        
        // If contact doesn't start with 09, prepend it
        if (!preg_match('/^09/', $contact)) {
            // Remove any existing 09 and prepend fresh 09
            $contact = preg_replace('/^09?/', '', $contact);
            $contact = '09' . $contact;
        }
        
        // Validate it's exactly 11 digits starting with 09
        if (!preg_match('/^09[0-9]{9}$/', $contact)) {
            throw new Exception('Please enter a valid 11-digit contact number starting with 09.');
        }

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Please enter a valid email address.');
        }

        // Check if email already exists in Parent table with active or pending status
        $checkEmailQuery = "SELECT COUNT(*) FROM parent WHERE email = ? AND status IN ('active', 'pending')";
        $checkStmt = $conn->prepare($checkEmailQuery);
        $checkStmt->execute([$email]);
        
        if ($checkStmt->fetchColumn() > 0) {
            throw new Exception('This email is already registered. Please use a different email address.');
        }

        // Generate username from email
        $username = strtolower(explode('@', $email)[0]);
        $username = preg_replace('/[^a-z0-9]/', '', $username);

        // Generate default password
        $defaultPassword = password_hash('password123', PASSWORD_DEFAULT);

        // Start transaction
        $conn->beginTransaction();

        try {
            // Insert into Parent table with pending status
            $parentQuery = "INSERT INTO parent (parent_firstname, parent_middlename, parent_lastname, 
                          contact, email, address, username, password, role, status) 
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'parent', 'pending')";
            $parentStmt = $conn->prepare($parentQuery);
            $parentStmt->execute([
                $parent_firstname,
                $parent_middlename,
                $parent_lastname,
                $contact,
                $email,
                $parent_address,
                $username,
                $defaultPassword
            ]);

            $parent_id = $conn->lastInsertId();

            // Insert into Student table with pending status
            $studentQuery = "INSERT INTO student (student_firstname, student_middlename, student_lastname, 
                           gender, birthday, address, parent_id, role, status) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, 'student', 'pending')";
            $studentStmt = $conn->prepare($studentQuery);
            $studentStmt->execute([
                $student_firstname,
                $student_middlename,
                $student_lastname,
                $gender,
                $birthday,
                $student_address,
                $parent_id
            ]);

            $student_id = $conn->lastInsertId();

            // Insert into enrollment_form table
            $enrollmentQuery = "INSERT INTO enrollment_form (enrollment_date, student_id, parent_id, status) 
                              VALUES (CURDATE(), ?, ?, 'Pending')";
            $enrollmentStmt = $conn->prepare($enrollmentQuery);
            $enrollmentStmt->execute([$student_id, $parent_id]);

            // Commit transaction
            $conn->commit();

            $message = 'Enrollment submitted successfully! Your application is pending for approval. You will be notified once approved.';
            $messageType = 'success';
            $showSuccessModal = true; // Set flag to show modal

            // Clear form data after successful submission
            $_POST = array();

        } catch (PDOException $e) {
            // Rollback transaction on error
            $conn->rollBack();
            throw new Exception('Database error: ' . $e->getMessage());
        }

    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
        $showSuccessModal = false;
    }
}

// Calculate date range for DoB (maximum year as present year)
$currentYear = date('Y');
$maxYear = $currentYear;
$minDate = '1900-01-01'; // Set a reasonable minimum date
$maxDate = $currentYear . '-' . date('m-d');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Enrollment - BATALINO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* ALL CSS REMAINS EXACTLY THE SAME */
        :root {
            --primary: #27ae60;
            --primary-dark: #219653;
            --secondary: #2c3e50;
            --success: #28a745;
            --light: #f8f9fa;
            --dark: #2c3e50;
            --text-muted: #6c757d;
            --border-color: #e9ecef;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        .topnav {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .brand {
            font-size: 1.8rem;
            font-weight: 700;
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .brand::before {
            content: '🏫';
            font-size: 1.5rem;
        }

        .nav-links {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .nav-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid rgba(255, 255, 255, 0.3);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 255, 255, 0.2);
            color: white;
        }

        .container {
            max-width: 1000px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-header h1 {
            font-size: 2.5rem;
            color: var(--dark);
            margin-bottom: 1rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .page-header p {
            font-size: 1.2rem;
            color: var(--text-muted);
            max-width: 600px;
            margin: 0 auto;
        }

        .form-card {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
        }

        .alert-box {
            margin-bottom: 2rem;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            border: 1px solid transparent;
            font-weight: 500;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border-color: #bee5eb;
        }

        .form-section {
            margin-bottom: 3rem;
            padding-bottom: 2rem;
            border-bottom: 2px solid var(--border-color);
        }

        .form-section:last-of-type {
            border-bottom: none;
            margin-bottom: 2rem;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-title i {
            color: var(--primary);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark);
        }

        .form-label.required::after {
            content: ' *';
            color: var(--danger);
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(39, 174, 96, 0.1);
        }

        .form-control.readonly {
            background-color: #f8f9fa;
            border-color: #e9ecef;
            color: #6c757d;
            cursor: not-allowed;
        }

        .form-select {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 1rem;
            background: white;
            cursor: pointer;
            transition: all 0.3s ease;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(39, 174, 96, 0.1);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 100px;
        }

        /* Contact Input Styling */
        .contact-input {
            letter-spacing: 0.5px;
        }

        /* Username Preview */
        .username-preview {
            background: var(--light);
            border: 2px dashed var(--info);
            border-radius: 10px;
            padding: 1rem;
            margin: 1rem 0;
        }

        .username-preview h4 {
            color: var(--info);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .username-display {
            font-family: monospace;
            background: white;
            padding: 0.75rem;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            font-weight: 600;
            color: var(--dark);
        }

        /* Sync Address Feature Styles */
        .sync-feature {
            background: #f0f7ff;
            border: 2px solid var(--primary);
            border-radius: 10px;
            padding: 1rem;
            margin: 1rem 0;
        }

        .sync-toggle {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.5rem;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: var(--success);
        }

        input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }

        .sync-status {
            font-size: 0.9rem;
            color: var(--text-muted);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .sync-status.active {
            color: var(--success);
        }

        .sync-status i {
            font-size: 1rem;
        }

        .address-synced {
            border-color: var(--success);
            background: #f8fff9;
        }

        .form-actions {
            display: flex;
            justify-content: center;
            gap: 1.5rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 2rem;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1.1rem;
            text-decoration: none;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(39, 174, 96, 0.4);
        }

        .btn-secondary {
            background: var(--light);
            color: var(--text-muted);
            border: 2px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: var(--border-color);
            transform: translateY(-2px);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(5px);
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 0;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: 2px solid var(--primary);
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 18px 18px 0 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.5rem;
        }

        .modal-header i {
            font-size: 1.75rem;
        }

        .modal-body {
            padding: 2rem;
            text-align: center;
        }

        .modal-body p {
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .modal-footer {
            padding: 0 2rem 2rem;
            display: flex;
            justify-content: center;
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

        .footer {
            background: var(--secondary);
            color: white;
            padding: 3rem 2rem;
            text-align: center;
            margin-top: 4rem;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
        }

        .footer p {
            opacity: 0.8;
            margin-bottom: 1rem;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-top: 1.5rem;
            flex-wrap: wrap;
        }

        .footer-links a {
            color: white;
            text-decoration: none;
            opacity: 0.8;
            transition: opacity 0.3s ease;
        }

        .footer-links a:hover {
            opacity: 1;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
                margin: 1rem auto;
            }

            .form-card {
                padding: 2rem;
            }

            .page-header h1 {
                font-size: 2rem;
            }

            .page-header p {
                font-size: 1rem;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
                align-items: center;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }

            .topnav {
                padding: 1rem;
            }

            .brand {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="topnav">
        <a href="index.php" class="brand">BATALINO</a>
        <div class="nav-links">
            <a href="index.php" class="nav-btn">
                <i class="fas fa-home"></i>
                Home
            </a>
            <a href="login.php" class="nav-btn">
                <i class="fas fa-sign-in-alt"></i>
                Login
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>Student Enrollment Form</h1>
            <p>Complete the form below to enroll a new student in our school.</p>
        </div>

        <!-- Enrollment Form -->
        <div class="form-card">
            <!-- Alert Box -->
            <div class="alert-box" id="alertBox">
                <?php if ($message && !$showSuccessModal): ?>
                    <div class="alert <?php echo $messageType === 'success' ? 'alert-success' : 'alert-danger'; ?>">
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>
            </div>

            <form id="enrollment-form" method="POST" action="">
                <!-- Student Information -->
                <div class="form-section">
                    <h3 class="section-title">
                        <i class="fas fa-user-graduate"></i>
                        Student Information
                    </h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="student_firstname" class="form-label required">First Name</label>
                            <input type="text" class="form-control" id="student_firstname" name="student_firstname" 
                                   value="<?php echo isset($_POST['student_firstname']) ? htmlspecialchars($_POST['student_firstname']) : ''; ?>" 
                                   required placeholder="Enter first name">
                        </div>
                        <div class="form-group">
                            <label for="student_middlename" class="form-label">Middle Name</label>
                            <input type="text" class="form-control" id="student_middlename" name="student_middlename" 
                                   value="<?php echo isset($_POST['student_middlename']) ? htmlspecialchars($_POST['student_middlename']) : ''; ?>" 
                                   placeholder="Enter middle name">
                        </div>
                        <div class="form-group">
                            <label for="student_lastname" class="form-label required">Last Name</label>
                            <input type="text" class="form-control" id="student_lastname" name="student_lastname" 
                                   value="<?php echo isset($_POST['student_lastname']) ? htmlspecialchars($_POST['student_lastname']) : ''; ?>" 
                                   required placeholder="Enter last name">
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="gender" class="form-label required">Gender</label>
                            <select class="form-select" id="gender" name="gender" required>
                                <option value="" disabled selected>Select gender</option>
                                <option value="Male" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="birthday" class="form-label required">Date of Birth</label>
                            <input type="date" class="form-control" id="birthday" name="birthday" 
                                   value="<?php echo isset($_POST['birthday']) ? htmlspecialchars($_POST['birthday']) : ''; ?>" 
                                   min="<?php echo $minDate; ?>" 
                                   max="<?php echo $maxDate; ?>" 
                                   required>
                            <small style="color: var(--text-muted); margin-top: 0.5rem; display: block;">
                                Maximum year: <?php echo $maxYear; ?> (cannot be in the future)
                            </small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="student_address" class="form-label required">Student Address</label>
                        <textarea class="form-control" id="student_address" name="student_address" 
                                  placeholder="Enter student's complete address" required><?php echo isset($_POST['student_address']) ? htmlspecialchars($_POST['student_address']) : ''; ?></textarea>
                    </div>
                </div>

                <!-- Parent/Guardian Information -->
                <div class="form-section">
                    <h3 class="section-title">
                        <i class="fas fa-user-friends"></i>
                        Parent/Guardian Information
                    </h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="parent_firstname" class="form-label required">First Name</label>
                            <input type="text" class="form-control" id="parent_firstname" name="parent_firstname" 
                                   value="<?php echo isset($_POST['parent_firstname']) ? htmlspecialchars($_POST['parent_firstname']) : ''; ?>" 
                                   required placeholder="Enter first name">
                        </div>
                        <div class="form-group">
                            <label for="parent_middlename" class="form-label">Middle Name</label>
                            <input type="text" class="form-control" id="parent_middlename" name="parent_middlename" 
                                   value="<?php echo isset($_POST['parent_middlename']) ? htmlspecialchars($_POST['parent_middlename']) : ''; ?>" 
                                   placeholder="Enter middle name">
                        </div>
                        <div class="form-group">
                            <label for="parent_lastname" class="form-label required">Last Name</label>
                            <input type="text" class="form-control" id="parent_lastname" name="parent_lastname" 
                                   value="<?php echo isset($_POST['parent_lastname']) ? htmlspecialchars($_POST['parent_lastname']) : ''; ?>" 
                                   required placeholder="Enter last name">
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="contact" class="form-label required">Contact Number</label>
                            <input type="text" class="form-control contact-input" id="contact" name="contact" 
                                   value="<?php echo isset($_POST['contact']) ? htmlspecialchars($_POST['contact']) : ''; ?>" 
                                   required placeholder="09XX-XXX-XXXX" maxlength="13">
                        </div>
                        <div class="form-group">
                            <label for="email" class="form-label required">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                                   required placeholder="Enter email address">
                        </div>
                    </div>

                    <!-- Username Preview -->
                    <div class="username-preview">
                        <h4><i class="fas fa-user-circle"></i> Parent Account Information</h4>
                        <div class="username-display" id="usernameDisplay">
                            Username: <span id="usernamePreview">Will be generated from email</span>
                        </div>
                        <small style="color: var(--text-muted); margin-top: 0.5rem; display: block;">
                            The parent's email will be used as their username for login
                        </small>
                    </div>

                    <!-- Sync Address Feature -->
                    <div class="sync-feature" id="syncFeature">
                        <div class="sync-toggle">
                            <label class="toggle-switch">
                                <input type="checkbox" id="syncAddressToggle" checked>
                                <span class="toggle-slider"></span>
                            </label>
                            <span style="font-weight: 600; color: var(--dark);">Sync Address</span>
                        </div>
                        <div class="sync-status active" id="syncStatus">
                            <i class="fas fa-check-circle"></i>
                            <span>Parent's address is synced with student's address</span>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="parent_address" class="form-label required">Complete Address</label>
                        <textarea class="form-control readonly" id="parent_address" name="parent_address" 
                                  required placeholder="Address will be automatically synced" readonly><?php echo isset($_POST['parent_address']) ? htmlspecialchars($_POST['parent_address']) : ''; ?></textarea>
                        <small style="color: var(--text-muted); margin-top: 0.5rem; display: block;">
                            <span id="addressHelpText">This field is automatically synchronized with the student's address</span>
                        </small>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i>
                        Submit Enrollment
                    </button>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i>
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Success Modal -->
    <div id="successModal" class="modal" style="display: <?php echo $showSuccessModal ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Enrollment Successful!</h3>
            </div>
            <div class="modal-body">
                <p>Your enrollment has been submitted successfully!</p>
                <p><strong>Status:</strong> Pending for Approval</p>
                <p>You will be notified via email once your application is approved.</p>
                
                <!-- Countdown section -->
                <div class="countdown-container">
                    <div class="countdown-text">
                        Redirecting to homepage in <span id="countdown">3</span> seconds...
                    </div>
                    <div class="countdown-bar">
                        <div class="countdown-progress"></div>
                    </div>
                </div>
            </div>
            <!-- Remove footer/button for success modal -->
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <p>&copy; 2025 BATALINO. All rights reserved.</p>
            <p>Batang Hinuhubog ng Bayan, Para sa Kinabukasan.</p>
            <div class="footer-links">
                <a href="#privacy">Privacy Policy</a>
                <a href="#terms">Terms of Service</a>
                <a href="#contact">Contact Us</a>
                <a href="#about">About</a>
            </div>
        </div>
    </footer>

    <script>
        // Alert function
        function showAlert(msg, type) {
            const box = document.getElementById('alertBox');
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            box.innerHTML = `<div class="alert ${alertClass}">${msg}</div>`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            
            // Auto-hide success messages after 5 seconds
            if (type === 'success') {
                setTimeout(() => {
                    box.innerHTML = '';
                }, 5000);
            }
        }

        // Contact number formatting - limited to 11 digits and spliced format
        function formatContactNumber(input) {
            // Remove all non-digit characters
            let numbers = input.replace(/\D/g, '');
            
            // Limit to 11 digits
            numbers = numbers.substring(0, 11);
            
            // Automatically ensure it starts with 09
            if (!numbers.startsWith('09') && numbers.length > 0) {
                numbers = '09' + numbers;
                // Limit again to 11 digits after adding 09
                numbers = numbers.substring(0, 11);
            }
            
            // Format with dashes for better readability (09XX-XXX-XXXX)
            let formatted = numbers;
            if (numbers.length > 4) {
                formatted = numbers.substring(0, 4) + '-' + numbers.substring(4, 7);
                if (numbers.length > 7) {
                    formatted += '-' + numbers.substring(7, 11);
                }
            }
            
            return { numbers, formatted };
        }

        // Update contact input in real-time with spliced format
        function updateContactInput() {
            const contactInput = document.getElementById('contact');
            const { numbers, formatted } = formatContactNumber(contactInput.value);
            
            // Update the input value with formatted version (spliced)
            contactInput.value = formatted;
            
            // Visual feedback
            if (numbers.length === 11) {
                contactInput.style.borderColor = 'var(--success)';
            } else if (numbers.length > 0) {
                contactInput.style.borderColor = 'var(--warning)';
            } else {
                contactInput.style.borderColor = 'var(--border-color)';
            }
        }

        // Generate username from email
        function generateUsernameFromEmail(email) {
            if (!email) return 'Will be generated from email';
            
            // Extract username part from email (before @)
            let username = email.split('@')[0].toLowerCase();
            
            // Remove special characters and keep only alphanumeric
            username = username.replace(/[^a-z0-9]/g, '');
            
            return username || 'Will be generated from email';
        }

        // Update username preview
        function updateUsernamePreview() {
            const email = document.getElementById('email').value;
            const username = generateUsernameFromEmail(email);
            document.getElementById('usernamePreview').textContent = username;
        }

        // Modal functions
        function showSuccessModal() {
            document.getElementById('successModal').style.display = 'flex';
            
            // Start countdown for auto-redirect
            let countdown = 3;
            const countdownElement = document.getElementById('countdown');
            const countdownInterval = setInterval(() => {
                countdown--;
                if (countdownElement) {
                    countdownElement.textContent = countdown;
                }
                
                if (countdown <= 0) {
                    clearInterval(countdownInterval);
                    window.location.href = 'index.php';
                }
            }, 1000);
        }

        function closeSuccessModal() {
            document.getElementById('successModal').style.display = 'none';
        }

        // Sync Address System
        function syncParentAddress() {
            const studentAddress = document.getElementById('student_address').value;
            const parentAddress = document.getElementById('parent_address');
            
            // Sync parent address from student address
            parentAddress.value = studentAddress;
            
            // Visual feedback
            parentAddress.style.borderColor = 'var(--success)';
            setTimeout(() => {
                parentAddress.style.borderColor = '';
            }, 1000);
        }

        function enableSyncAddress() {
            const parentAddress = document.getElementById('parent_address');
            const syncStatus = document.getElementById('syncStatus');
            const addressHelpText = document.getElementById('addressHelpText');
            
            // Make parent address readonly and sync with student address
            parentAddress.readOnly = true;
            parentAddress.classList.add('readonly');
            parentAddress.placeholder = "Address will be automatically synced";
            
            // Update status
            syncStatus.innerHTML = '<i class="fas fa-check-circle"></i><span>Parent\'s address is synced with student\'s address</span>';
            syncStatus.classList.add('active');
            addressHelpText.textContent = "This field is automatically synchronized with the student's address";
            
            // Sync immediately
            syncParentAddress();
            
            // Add visual styling
            document.getElementById('syncFeature').classList.add('address-synced');
        }

        function disableSyncAddress() {
            const parentAddress = document.getElementById('parent_address');
            const syncStatus = document.getElementById('syncStatus');
            const addressHelpText = document.getElementById('addressHelpText');
            
            // Make parent address editable and clear it
            parentAddress.readOnly = false;
            parentAddress.classList.remove('readonly');
            parentAddress.placeholder = "Enter complete address";
            parentAddress.value = '';
            
            // Update status
            syncStatus.innerHTML = '<i class="fas fa-info-circle"></i><span>Parent\'s address is not synced</span>';
            syncStatus.classList.remove('active');
            addressHelpText.textContent = "Please enter the parent's complete address manually";
            
            // Remove visual styling
            document.getElementById('syncFeature').classList.remove('address-synced');
        }

        // Initialize sync address system
        function initializeSyncAddress() {
            const studentAddress = document.getElementById('student_address');
            const syncToggle = document.getElementById('syncAddressToggle');
            
            // Set up event listener for student address field when sync is enabled
            studentAddress.addEventListener('input', function() {
                if (syncToggle.checked) {
                    syncParentAddress();
                }
            });
            
            // Handle toggle switch
            syncToggle.addEventListener('change', function() {
                if (this.checked) {
                    enableSyncAddress();
                } else {
                    disableSyncAddress();
                }
            });
            
            // Initialize with sync enabled
            enableSyncAddress();
        }

        // Date of Birth validation - only check if it's in the future
        function validateDateOfBirth() {
            const birthdayInput = document.getElementById('birthday');
            const birthday = new Date(birthdayInput.value);
            const today = new Date();
            
            if (birthdayInput.value) {
                if (birthday > today) {
                    birthdayInput.style.borderColor = 'var(--danger)';
                    showAlert('Date of Birth cannot be in the future.', 'danger');
                    return false;
                } else {
                    birthdayInput.style.borderColor = 'var(--success)';
                }
            }
            return true;
        }

        // Initialize contact formatting - update on every input
        document.getElementById('contact').addEventListener('input', updateContactInput);
        document.getElementById('contact').addEventListener('blur', updateContactInput);

        // Initialize username preview
        document.getElementById('email').addEventListener('input', updateUsernamePreview);

        // Initialize DoB validation
        document.getElementById('birthday').addEventListener('change', validateDateOfBirth);

        // Form validation
        document.getElementById('enrollment-form').addEventListener('submit', function(e) {
            let isValid = true;
            const requiredFields = this.querySelectorAll('[required]');
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.style.borderColor = 'var(--danger)';
                } else {
                    field.style.borderColor = '';
                }
            });

            // Validate contact number - must be exactly 11 digits starting with 09
            const contactInput = document.getElementById('contact');
            const contactNumbers = contactInput.value.replace(/\D/g, '');
            if (!contactNumbers.match(/^09[0-9]{9}$/)) {
                isValid = false;
                contactInput.style.borderColor = 'var(--danger)';
                showAlert('Please enter a valid 11-digit contact number starting with 09.', 'danger');
            }

            // Validate Date of Birth
            if (!validateDateOfBirth()) {
                isValid = false;
            }

            if (!isValid) {
                e.preventDefault();
                showAlert('Please fill in all required fields correctly.', 'danger');
            }
        });

        // Real-time validation
        const formElements = document.querySelectorAll('input, select, textarea');
        formElements.forEach(element => {
            element.addEventListener('input', function() {
                if (this.value.trim()) {
                    this.style.borderColor = '';
                }
            });
        });

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateContactInput();
            updateUsernamePreview();
            initializeSyncAddress();
            validateDateOfBirth();
            
            // Show success modal if PHP flag is set
            <?php if ($showSuccessModal): ?>
                showSuccessModal();
            <?php endif; ?>
        });
    </script>
</body>
</html>