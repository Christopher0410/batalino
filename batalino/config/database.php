<?php
// config/database.php

class Database {
    private $host = 'localhost';
    private $db_name = 'sms';
    private $username = 'root';
    private $password = '';
    private $connection;
    private $error;
    
    public function __construct() {
        $this->connect();
    }
    
    private function connect() {
        try {
            $this->connection = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8",
                $this->username,
                $this->password
            );
            $this->connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        } catch(PDOException $e) {
            $this->error = "Connection failed: " . $e->getMessage();
            error_log($this->error);
            throw new Exception("Database connection failed. Please try again later.");
        }
    }
    
    public function getConnection() {
        // Reconnect if connection is lost
        if ($this->connection === null) {
            $this->connect();
        }
        return $this->connection;
    }
    
    public function getError() {
        return $this->error;
    }
    
    // Generic query method for SELECT operations
    public function query($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch(PDOException $e) {
            $this->error = "Query failed: " . $e->getMessage();
            error_log($this->error);
            return false;
        }
    }
    
    // Get single record
    public function getSingle($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $stmt->fetch();
        }
        return false;
    }
    
    // Get all records
    public function getAll($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        if ($stmt) {
            return $stmt->fetchAll();
        }
        return false;
    }
    
    // Insert record and return last insert ID
    public function insert($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $this->getConnection()->lastInsertId();
        } catch(PDOException $e) {
            $this->error = "Insert failed: " . $e->getMessage();
            error_log($this->error);
            return false;
        }
    }
    
    // Update record and return number of affected rows
    public function update($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch(PDOException $e) {
            $this->error = "Update failed: " . $e->getMessage();
            error_log($this->error);
            return false;
        }
    }
    
    // Delete record and return number of affected rows
    public function delete($sql, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch(PDOException $e) {
            $this->error = "Delete failed: " . $e->getMessage();
            error_log($this->error);
            return false;
        }
    }
    
    // Check if record exists
    public function exists($table, $field, $value) {
        $sql = "SELECT COUNT(*) as count FROM $table WHERE $field = ?";
        $result = $this->getSingle($sql, [$value]);
        return $result && $result['count'] > 0;
    }
    
    // Get user by username from any table - FIXED METHOD
    public function getUserByUsername($username) {
        $tables = ['Admin', 'Staff', 'Teacher', 'Parent', 'Student'];
        
        foreach ($tables as $table) {
            // Build the query based on table structure
            $sql = "SELECT * FROM $table WHERE username = ? LIMIT 1";
            $user = $this->getSingle($sql, [$username]);
            
            if ($user) {
                // Add user_table to identify which table the user came from
                $user['user_table'] = $table;
                
                // Ensure role field exists (set default if not)
                if (!isset($user['role'])) {
                    $user['role'] = strtolower($table);
                }
                
                return $user;
            }
        }
        
        return false;
    }
    
    // Get user by ID and table
    public function getUserById($table, $id) {
        $sql = "SELECT * FROM $table WHERE ";
        
        switch ($table) {
            case 'Admin':
                $sql .= "admin_id = ?";
                break;
            case 'Staff':
                $sql .= "staff_id = ?";
                break;
            case 'Teacher':
                $sql .= "teacher_id = ?";
                break;
            case 'Parent':
                $sql .= "parent_id = ?";
                break;
            case 'Student':
                $sql .= "student_id = ?";
                break;
            default:
                return false;
        }
        
        $user = $this->getSingle($sql, [$id]);
        if ($user) {
            $user['user_table'] = $table;
            return $user;
        }
        
        return false;
    }
    
    // Begin transaction
    public function beginTransaction() {
        return $this->getConnection()->beginTransaction();
    }
    
    // Commit transaction
    public function commit() {
        return $this->getConnection()->commit();
    }
    
    // Rollback transaction
    public function rollback() {
        return $this->getConnection()->rollback();
    }
    
    // Close connection
    public function close() {
        $this->connection = null;
    }
    
    // Destructor
    public function __destruct() {
        $this->close();
    }
}

// Create global database instance
try {
    $database = new Database();
} catch (Exception $e) {
    die("Database connection error: " . $e->getMessage());
}
?>