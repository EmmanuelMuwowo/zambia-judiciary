<?php
session_start();
require_once '../includes/auth.php';

$auth = new Auth();

echo "<pre>";
echo "=== LOGIN DEBUG ===\n\n";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    echo "Username: $username\n";
    echo "Password: $password\n\n";
    
    // Check database for user
    $database = new Database();
    $db = $database->getConnection();
    
    $stmt = $db->prepare("
        SELECT u.*, c.name as court_name, c.court_code 
        FROM users u 
        LEFT JOIN courts c ON u.court_id = c.id 
        WHERE (u.email = ? OR u.user_code = ?) AND u.is_active = 1
    ");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "User found in database:\n";
        print_r($user);
        echo "\n";
        
        $pepper = 'your-secret-pepper-here';
        $password_with_pepper = $password . $pepper;
        
        echo "Password with pepper: $password_with_pepper\n";
        echo "Stored hash: " . $user['password_hash'] . "\n";
        
        $is_valid = password_verify($password_with_pepper, $user['password_hash']);
        echo "Password verify result: " . ($is_valid ? 'TRUE' : 'FALSE') . "\n";
        
        if ($is_valid) {
            echo "✓ Password is VALID\n";
            
            // Check verification status
            if ($user['role'] === 'client' && !$user['is_verified']) {
                echo "✗ Client account not verified\n";
            } else {
                echo "✓ Account can login\n";
                
                // Test session setup
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['logged_in'] = true;
                echo "✓ Session set successfully\n";
            }
        } else {
            echo "✗ Password is INVALID\n";
            
            // Test different password combinations
            echo "\nTesting alternative passwords:\n";
            $test_passwords = ['password', 'demo123', 'admin', '123456'];
            foreach ($test_passwords as $test_pw) {
                $test_result = password_verify($test_pw . $pepper, $user['password_hash']);
                echo "- '$test_pw': " . ($test_result ? 'WORKS' : 'fails') . "\n";
            }
        }
    } else {
        echo "✗ No user found with: $username\n";
        
        // Show all available users
        echo "\nAvailable users in database:\n";
        $all_users = $db->query("SELECT email, user_code, role FROM users WHERE is_active = 1")->fetchAll();
        foreach ($all_users as $u) {
            echo "- Email: " . $u['email'] . " | Code: " . $u['user_code'] . " | Role: " . $u['role'] . "\n";
        }
    }
}
echo "</pre>";
?>

<!DOCTYPE html>
<html>
<head>
    <title>Login Debug</title>
</head>
<body>
    <h2>Login Debug Form</h2>
    <form method="POST">
        <input type="text" name="username" placeholder="Username or Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Debug Login</button>
    </form>
</body>
</html>