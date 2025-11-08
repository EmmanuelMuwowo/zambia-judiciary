<?php
require_once '../includes/auth.php';
$auth = new Auth();

// Redirect if already logged in
if ($auth->isLoggedIn()) {
    header('Location: ' . $auth->getUserDashboardUrl());
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientData = [
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'email' => filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL),
        'password' => $_POST['password'] ?? '',
        'confirm_password' => $_POST['confirm_password'] ?? '',
        'phone' => trim($_POST['phone'] ?? ''),
        'id_number' => trim($_POST['id_number'] ?? ''),
        'address' => trim($_POST['address'] ?? ''),
        'date_of_birth' => $_POST['date_of_birth'] ?? ''
    ];

    // Validation
    if (empty($clientData['first_name']) || empty($clientData['last_name']) || 
        empty($clientData['email']) || empty($clientData['password'])) {
        $error = "Please fill in all required fields";
    } elseif ($clientData['password'] !== $clientData['confirm_password']) {
        $error = "Passwords do not match";
    } elseif (strlen($clientData['password']) < 8) {
        $error = "Password must be at least 8 characters long";
    } else {
        $result = $auth->registerClient($clientData);
        if ($result['success']) {
            header('Location: login.php?registered=true');
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Registration - Zambia Judiciary System</title>
    <style>
        :root {
            --primary-blue: #003366;
            --accent-gold: #d4af37;
            --light-bg: #f8f9fc;
            --text-dark: #222;
            --text-muted: #6c757d;
            --border-radius: 12px;
        }

        body {
            font-family: 'Segoe UI', Tahoma, sans-serif;
            background: var(--light-bg);
            margin: 0;
            padding: 0;
            color: var(--text-dark);
        }

        .login-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 1rem;
        }

        .login-card {
            background: #fff;
            padding: 2rem 2.5rem;
            border-radius: var(--border-radius);
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 520px;
            animation: fadeIn 0.6s ease;
        }

        .logo {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 1rem;
        }

        .logo-icon {
            font-size: 3rem;
            color: var(--accent-gold);
        }

        .logo-text {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-top: 0.2rem;
        }

        h2 {
            color: var(--primary-blue);
            text-align: center;
            margin-bottom: 0.3rem;
        }

        .text-center { text-align: center; }
        .text-secondary { color: var(--text-muted); }
        .mb-2 { margin-bottom: 1rem; }
        .mt-2 { margin-top: 1rem; }

        .alert {
            padding: 0.8rem 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            text-align: center;
            font-weight: 600;
        }

        .alert-error {
            background: #ffefef;
            color: #a30000;
            border: 1px solid #ffcccc;
        }

        form {
            margin-top: 1rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 600;
            color: var(--primary-blue);
        }

        .form-control {
            width: 100%;
            padding: 0.6rem 0.8rem;
            border: 1px solid #ccc;
            border-radius: var(--border-radius);
            font-size: 1rem;
            outline: none;
            transition: border 0.2s ease;
        }

        .form-control:focus {
            border-color: var(--accent-gold);
            box-shadow: 0 0 0 3px rgba(212,175,55,0.2);
        }

        textarea.form-control {
            resize: vertical;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem 1rem;
            border-radius: var(--border-radius);
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.2s ease;
        }

        .btn-primary {
            background-color: var(--primary-blue);
            color: #fff;
        }

        .btn-primary:hover {
            background-color: #00264d;
        }

        .btn-secondary {
            background-color: #f0f0f0;
            color: var(--primary-blue);
        }

        .btn-secondary:hover {
            background-color: #e0e0e0;
        }

        a {
            color: var(--accent-gold);
            font-weight: 600;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        small {
            display: block;
            margin-top: 0.5rem;
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="logo text-center mb-2">
                <div class="logo-icon">⚖️</div>
                <div class="logo-text">Zambia Judiciary</div>
            </div>
            
            <h2>Client Registration</h2>
            <p class="text-center text-secondary mb-2">
                Register to access case information and services
            </p>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label" for="first_name">First Name *</label>
                    <input type="text" class="form-control" id="first_name" name="first_name" required
                           value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>"
                           placeholder="Enter your first name">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="last_name">Last Name *</label>
                    <input type="text" class="form-control" id="last_name" name="last_name" required
                           value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>"
                           placeholder="Enter your last name">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="email">Email Address *</label>
                    <input type="email" class="form-control" id="email" name="email" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           placeholder="Enter your email address">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="tel" class="form-control" id="phone" name="phone"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                           placeholder="Enter your phone number">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="id_number">National ID Number *</label>
                    <input type="text" class="form-control" id="id_number" name="id_number" required
                           value="<?php echo htmlspecialchars($_POST['id_number'] ?? ''); ?>"
                           placeholder="Enter your national ID number">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="date_of_birth">Date of Birth *</label>
                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" required
                           value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="address">Address *</label>
                    <textarea class="form-control" id="address" name="address" required
                              placeholder="Enter your full address" rows="3"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="password">Password *</label>
                    <input type="password" class="form-control" id="password" name="password" required
                           placeholder="Enter a password (min. 8 characters)">
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password *</label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required
                           placeholder="Confirm your password">
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    👤 Register Account
                </button>
            </form>
            
            <div class="text-center mt-2">
                <p class="text-secondary">
                    Already have an account? 
                    <a href="login.php">Login here</a>
                </p>
                <small>
                    By registering, you agree to our terms of service and privacy policy
                </small>
            </div>
        </div>
    </div>
</body>
</html>
