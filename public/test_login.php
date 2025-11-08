<?php
session_start();
require_once '../includes/config.php';

// Simple test without Auth class
if ($_POST) {
    $database = new Database();
    $db = $database->getConnection();
    
    $username = $_POST['username'];
    $password = $_POST['password'];
    $pepper = 'judiciary-secret-pepper-2025';
    
    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password . $pepper, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['first_name'] = $user['first_name'];
        $_SESSION['last_name'] = $user['last_name'];
        $_SESSION['logged_in'] = true;
        
        header('Location: ../admin/dashboard.php');
        exit;
    } else {
        $error = "Invalid credentials";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Test Login</title>
    <style>
        body { font-family: Arial; padding: 50px; }
        .form-group { margin: 15px 0; }
        input { padding: 8px; width: 200px; }
        button { padding: 10px 20px; background: #002147; color: white; border: none; }
        .error { color: red; }
    </style>
</head>
<body>
    <h2>Test Login (Simple Version)</h2>
    
    <?php if (isset($error)) echo "<p class='error'>$error</p>"; ?>
    
    <form method="POST">
        <div class="form-group">
            <input type="text" name="username" placeholder="Email" required value="admin@judiciary.gov.zm">
        </div>
        <div class="form-group">
            <input type="password" name="password" placeholder="Password" required value="admin123">
        </div>
        <button type="submit">Test Login</button>
    </form>
    
    <h3>Test Credentials:</h3>
    <ul>
        <li>admin@judiciary.gov.zm / admin123</li>
        <li>judge@judiciary.gov.zm / admin123</li>
        <li>lawyer@legal.zm / admin123</li>
        <li>client@example.com / admin123</li>
    </ul>
</body>
</html>