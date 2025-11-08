public function logActivity($userId, $action, $description) {
    try {
        // First, check if audit_logs table exists
        $tableCheck = $this->db->query("SHOW TABLES LIKE 'audit_logs'");
        if ($tableCheck->rowCount() === 0) {
            // Table doesn't exist, create it
            $createTable = "
                CREATE TABLE audit_logs (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    user_id INT NULL,
                    action VARCHAR(255) NOT NULL,
                    description TEXT,
                    ip_address VARCHAR(45),
                    user_agent TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ";
            $this->db->exec($createTable);
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, description, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $stmt->execute([$userId, $action, $description, $ip, $userAgent]);
        return true;
    } catch (Exception $e) {
        // Don't break the application if logging fails
        error_log("Audit log error: " . $e->getMessage());
        return false;
    }
}