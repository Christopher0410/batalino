<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

header('Content-Type: application/json');

$db = new Database();

try {
    // Get parameters
    $class_id = $_GET['class_id'] ?? null;
    $date = $_GET['date'] ?? date('Y-m-d');
    
    if (!$class_id) {
        throw new Exception("Class ID is required");
    }
    
    // Get active students in the class
    $students = $db->getAll("
        SELECT 
            s.student_id,
            s.student_firstname,
            s.student_middlename,
            s.student_lastname
        FROM student s 
        JOIN class_student cs ON s.student_id = cs.student_id 
        WHERE cs.class_id = ? 
        AND cs.status = 'Active' 
        AND s.status = 'active'
        ORDER BY s.student_lastname, s.student_firstname
    ", [$class_id]);
    
    // Get existing attendance records for the date
    $existing_attendance = [];
    $attendance_records = $db->getAll("
        SELECT student_id, status, time_in, time_out, remarks 
        FROM attendance 
        WHERE class_id = ? AND DATE(attendance_date) = ?
    ", [$class_id, $date]);
    
    foreach ($attendance_records as $record) {
        $existing_attendance[$record['student_id']] = $record;
    }
    
    // Prepare response data
    $response_data = [];
    foreach ($students as $student) {
        $student_id = $student['student_id'];
        $existing = $existing_attendance[$student_id] ?? null;
        
        $response_data[] = [
            'student_id' => $student_id,
            'student_firstname' => $student['student_firstname'],
            'student_middlename' => $student['student_middlename'],
            'student_lastname' => $student['student_lastname'],
            'current_status' => $existing ? $existing['status'] : 'Present', // Default to Present
            'current_time_in' => $existing ? $existing['time_in'] : null,
            'current_time_out' => $existing ? $existing['time_out'] : null,
            'current_remarks' => $existing ? $existing['remarks'] : null
        ];
    }
    
    echo json_encode($response_data);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
?>