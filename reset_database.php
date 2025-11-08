<?php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h2>Resetting Database Users...</h2>";
    
    // Clear existing users
    $db->exec("DELETE FROM users");
    echo "✓ Cleared existing users<br>";
    
    // Create password hash with pepper
    $password = 'admin123';
    $pepper = 'judiciary-secret-pepper-2025';
    $password_hash = password_hash($password . $pepper, PASSWORD_DEFAULT);
    
    // Insert fresh users
    $users = [
        [
            'user_code' => 'ADM001',
            'email' => 'admin@judiciary.gov.zm',
            'first_name' => 'System',
            'last_name' => 'Administrator',
            'role' => 'admin',
            'court_id' => 1
        ],
        [
            'user_code' => 'JUD001', 
            'email' => 'judge@judiciary.gov.zm',
            'first_name' => 'Annel',
            'last_name' => 'Chibesakunda',
            'role' => 'judge',
            'court_id' => 1
        ],
        [
            'user_code' => 'LAW001',
            'email' => 'lawyer@legal.zm', 
            'first_name' => 'John',
            'last_name' => 'Mwewa',
            'role' => 'lawyer',
            'court_id' => 1
        ],
        [
            'user_code' => 'CLI001',
            'email' => 'client@example.com',
            'first_name' => 'Jane', 
            'last_name' => 'Doe',
            'role' => 'client',
            'court_id' => null
        ]
    ];
    
    foreach ($users as $user) {
        $stmt = $db->prepare("
            INSERT INTO users (user_code, email, password_hash, first_name, last_name, role, court_id, is_verified) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $user['user_code'],
            $user['email'], 
            $password_hash,
            $user['first_name'],
            $user['last_name'],
            $user['role'],
            $user['court_id'],
            true
        ]);
        
        echo "✓ Created user: {$user['email']}<br>";
    }
    
    echo "<h3 style='color: green;'>Database reset successful!</h3>";
    echo "<p><strong>All users now use password: admin123</strong></p>";
    echo "<p><a href='public/login.php' style='color: blue;'>Go to Login Page</a></p>";
    
} catch (Exception $e) {
    echo "<h3 style='color: red;'>Error: " . $e->getMessage() . "</h3>";
    
    // Try to create users table if it doesn't exist
    if (strpos($e->getMessage(), 'users') !== false) {
        echo "<p>Attempting to create users table...</p>";
        try {
            $createTable = "
                CREATE TABLE users (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    user_code VARCHAR(20) UNIQUE NOT NULL,
                    email VARCHAR(255) UNIQUE NOT NULL,
                    password_hash VARCHAR(255) NOT NULL,
                    first_name VARCHAR(100) NOT NULL,
                    last_name VARCHAR(100) NOT NULL,
                    role ENUM('admin', 'judge', 'lawyer', 'client') NOT NULL,
                    court_id INT NULL,
                    specialization VARCHAR(100) NULL,
                    license_number VARCHAR(50) NULL,
                    phone VARCHAR(20),
                    id_number VARCHAR(50) NULL,
                    address TEXT NULL,
                    date_of_birth DATE NULL,
                    is_active BOOLEAN DEFAULT TRUE,
                    is_verified BOOLEAN DEFAULT FALSE,
                    created_by INT NULL,
                    last_login TIMESTAMP NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ";
            $db->exec($createTable);
            echo "✓ Created users table. Please run this script again.";
        } catch (Exception $e2) {
            echo "Failed to create table: " . $e2->getMessage();
        }
    }
}
?>