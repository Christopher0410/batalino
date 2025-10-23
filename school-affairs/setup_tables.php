<?php
require_once 'config/database.php';

$db = new Database();
$conn = $db->getConnection();

try {
    // Create inventory_items table
    $conn->exec("CREATE TABLE IF NOT EXISTS inventory_items (
        item_id INT(11) AUTO_INCREMENT PRIMARY KEY,
        item_name VARCHAR(100) NOT NULL,
        item_description TEXT,
        category VARCHAR(50) DEFAULT 'General',
        quantity_available INT(11) DEFAULT 0,
        minimum_stock INT(11) DEFAULT 5,
        location VARCHAR(100),
        status ENUM('available', 'low_stock', 'out_of_stock') DEFAULT 'available',
        created_by INT(11),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    // Create item_requests table
    $conn->exec("CREATE TABLE IF NOT EXISTS item_requests (
        request_id INT(11) AUTO_INCREMENT PRIMARY KEY,
        teacher_id INT(11) NOT NULL,
        item_id INT(11) NOT NULL,
        quantity_requested INT(11) NOT NULL,
        purpose TEXT NOT NULL,
        needed_date DATE NOT NULL,
        status ENUM('pending', 'approved', 'rejected', 'fulfilled') DEFAULT 'pending',
        admin_notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (teacher_id) REFERENCES teacher(teacher_id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES inventory_items(item_id) ON DELETE CASCADE
    )");

    // Create documents table
    $conn->exec("CREATE TABLE IF NOT EXISTS documents (
        document_id INT(11) AUTO_INCREMENT PRIMARY KEY,
        parent_id INT(11) NOT NULL,
        student_id INT(11) NOT NULL,
        document_type VARCHAR(100) NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_size INT(11),
        status ENUM('pending', 'received', 'verified', 'rejected') DEFAULT 'pending',
        admin_notes TEXT,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        verified_at TIMESTAMP NULL,
        verified_by INT(11),
        FOREIGN KEY (parent_id) REFERENCES parent(parent_id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES student(student_id) ON DELETE CASCADE
    )");

    // Create notifications table
    $conn->exec("CREATE TABLE IF NOT EXISTS notifications (
        notification_id INT(11) AUTO_INCREMENT PRIMARY KEY,
        user_id INT(11) NOT NULL,
        user_type ENUM('admin', 'teacher', 'parent', 'staff') NOT NULL,
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        type ENUM('item_request', 'document_submission', 'approval', 'reminder', 'account_reactivation', 'password_reset') DEFAULT 'item_request',
        related_id INT(11),
        related_type VARCHAR(50),
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Insert sample inventory items
    $conn->exec("INSERT IGNORE INTO inventory_items (item_name, item_description, category, quantity_available, minimum_stock) VALUES
        ('Crayons', '24-piece crayon set', 'Art Supplies', 50, 10),
        ('Construction Paper', 'Assorted colors', 'Art Supplies', 200, 50),
        ('Story Books', 'Children''s picture books', 'Educational', 30, 5),
        ('Building Blocks', 'Plastic interlocking blocks', 'Toys', 100, 20),
        ('First Aid Kit', 'Basic medical supplies', 'Medical', 5, 1),
        ('Whiteboard Markers', 'Assorted colors', 'Stationery', 40, 10),
        ('Glue Sticks', 'Non-toxic adhesive', 'Art Supplies', 60, 15),
        ('Scissors', 'Child-safe scissors', 'Art Supplies', 25, 5),
        ('Pencils', '#2 pencils with erasers', 'Stationery', 200, 50),
        ('Notebooks', 'Wide-ruled notebooks', 'Stationery', 80, 20)
    ");

    echo "Database tables created successfully!";
    
} catch(PDOException $e) {
    echo "Error creating tables: " . $e->getMessage();
}
?>