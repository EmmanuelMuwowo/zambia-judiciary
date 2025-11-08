<?php
require_once 'includes/config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h2>Resetting Passwords...</h2>";
    
    // Password hashes for 'admin123'
    $password_hash = password_hash('admin123' . 'your-secret-pepper-here', PASSWORD_DEFAULT);
    
    // Update all user passwords
    $users = [
        'admin@judiciary.gov.zm',
        'judge.chibesakunda@judiciary.gov.zm', 
        'lawyer.mwewa@legal.zm',
        'client.example@email.com'
    ];
    
    foreach ($users as $email) {
        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
        $stmt->execute([$password_hash, $email]);
        echo "✓ Reset password for: $email<br>";
    }
    
    echo "<h3>All passwords reset to: admin123</h3>";
    echo "<a href='public/login.php'>Go to Login</a>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>