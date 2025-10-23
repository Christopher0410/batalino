<?php
class Database {
    private $host = "127.0.0.1";
    private $db_name = "sms";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->exec("set names utf8");
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }
        return $this->conn;
    }

    // Get single record
    public function getSingle($query, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($query);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch(PDOException $e) {
            error_log("Database Error: " . $e->getMessage());
            return false;
        }
    }

    // Get all records
    public function getAll($query, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch(PDOException $e) {
            error_log("Database Error: " . $e->getMessage());
            return [];
        }
    }

    // Execute update/insert/delete queries
    public function update($query, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($query);
            return $stmt->execute($params);
        } catch(PDOException $e) {
            error_log("Database Error: " . $e->getMessage());
            return false;
        }
    }

    // Alias for update (for insert operations)
    public function insert($query, $params = []) {
        return $this->update($query, $params);
    }

    // Execute query without returning results
    public function execute($query, $params = []) {
        return $this->update($query, $params);
    }

    // Get row count
    public function getCount($query, $params = []) {
        try {
            $stmt = $this->getConnection()->prepare($query);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? (int)$result['count'] : 0;
        } catch(PDOException $e) {
            error_log("Database Error: " . $e->getMessage());
            return 0;
        }
    }
}

// Redirect function
function redirect($url) {
    header("Location: $url");
    exit();
}

// Check if user is logged in (will be called after session_start())
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Check user role (will be called after session_start())
function checkRole($allowed_roles) {
    if (!isLoggedIn() || !in_array($_SESSION['role'], $allowed_roles)) {
        redirect('../login.php');
    }
}
?>