<?php
// test_db_connection.php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    echo "✅ Database connection successful!";
    
    // Test basic queries
    $stmt = $db->query("SELECT COUNT(*) as user_count FROM users");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<br>✅ Users table accessible. Total users: " . $result['user_count'];
    
} catch (Exception $e) {
    echo "❌ Database connection failed: " . $e->getMessage();
}
?>