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
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password";
    } else {
        $result = $auth->login($email, $password);
        if ($result['success']) {
            header('Location: ' . $auth->getUserDashboardUrl());
            exit;
        } else {
            $error = $result['message'];
        }
    }
}

// Check for registration success
if (isset($_GET['registered']) && $_GET['registered'] === 'true') {
    $success = "Registration successful! Your account is pending verification. You will be notified once approved.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Zambia Judiciary System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #002147 0%, #003366 50%, #001a36 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 80%, rgba(240, 193, 75, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(240, 193, 75, 0.05) 0%, transparent 50%),
                radial-gradient(circle at 40% 40%, rgba(255, 255, 255, 0.05) 0%, transparent 50%);
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-10px) rotate(1deg); }
        }

        .login-container {
            width: 100%;
            max-width: 440px;
            position: relative;
            z-index: 2;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 
                0 20px 60px rgba(0, 33, 71, 0.3),
                0 0 0 1px rgba(255, 255, 255, 0.1);
            padding: 45px 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 
                0 25px 80px rgba(0, 33, 71, 0.4),
                0 0 0 1px rgba(255, 255, 255, 0.2);
        }

        .login-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, #f0c14b, #002147, #f0c14b);
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: -200% 0; }
            50% { background-position: 200% 0; }
        }

        .logo-section {
            margin-bottom: 25px;
        }

        .logo-icon {
            font-size: 3.5rem;
            margin-bottom: 10px;
            display: block;
            animation: bounce 2s ease-in-out infinite;
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            60% { transform: translateY(-5px); }
        }

        .logo-text {
            color: #002147;
            font-size: 2.4rem;
            font-weight: 700;
            margin-bottom: 5px;
            background: linear-gradient(135deg, #002147 0%, #f0c14b 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .tagline {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 30px;
            font-weight: 500;
            letter-spacing: 0.5px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 500;
            animation: slideDown 0.5s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-error {
            background: linear-gradient(135deg, #fff2f0 0%, #ffeae8 100%);
            color: #d63031;
            border-left: 4px solid #d63031;
            box-shadow: 0 4px 15px rgba(214, 48, 49, 0.1);
        }

        .alert-success {
            background: linear-gradient(135deg, #f6ffed 0%, #f0ffe6 100%);
            color: #27ae60;
            border-left: 4px solid #27ae60;
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.1);
        }

        .alert i {
            font-size: 1.2rem;
        }

        .form-group {
            margin-bottom: 25px;
            text-align: left;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #002147;
            font-size: 0.95rem;
            transition: color 0.3s ease;
        }

        .input-group {
            position: relative;
        }

        .form-control {
            width: 100%;
            padding: 16px 50px 16px 20px;
            border: 2px solid #e8ecef;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 33, 71, 0.05);
        }

        .form-control:focus {
            border-color: #002147;
            outline: none;
            box-shadow: 0 4px 20px rgba(0, 33, 71, 0.15);
            transform: translateY(-2px);
        }

        .input-icon {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            font-size: 1.1rem;
        }

        .login-btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #002147 0%, #001a36 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            box-shadow: 0 8px 25px rgba(0, 33, 71, 0.3);
            position: relative;
            overflow: hidden;
        }

        .login-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }

        .login-btn:hover::before {
            left: 100%;
        }

        .login-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 35px rgba(0, 33, 71, 0.4);
            background: linear-gradient(135deg, #001a36 0%, #002147 100%);
        }

        .login-btn:active {
            transform: translateY(-1px);
        }

        .login-btn i {
            font-size: 1.2rem;
        }

        .client-section {
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            border-radius: 12px;
            padding: 20px;
            margin-top: 25px;
            text-align: center;
            border: 1px solid #e9ecef;
        }

        .client-text {
            color: #666;
            margin-bottom: 15px;
            font-size: 0.95rem;
        }

        .client-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #f0c14b 0%, #e0b03b 100%);
            color: #002147;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(240, 193, 75, 0.3);
        }

        .client-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(240, 193, 75, 0.4);
            background: linear-gradient(135deg, #e0b03b 0%, #f0c14b 100%);
        }

        .support-info {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
            font-size: 0.85rem;
            color: #666;
            text-align: center;
        }

        .support-info a {
            color: #002147;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .support-info a:hover {
            color: #f0c14b;
        }

        .security-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #f8f9fa;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.8rem;
            color: #666;
            margin-top: 15px;
            border: 1px solid #e9ecef;
        }

        .security-badge i {
            color: #27ae60;
        }

        /* Responsive Design */
        @media (max-width: 480px) {
            .login-card {
                padding: 35px 25px;
            }
            
            .logo-text {
                font-size: 2rem;
            }
            
            .tagline {
                font-size: 1rem;
            }
            
            .form-control {
                padding: 14px 45px 14px 16px;
            }
        }

        @media (max-width: 360px) {
            .login-card {
                padding: 30px 20px;
            }
            
            .logo-text {
                font-size: 1.8rem;
            }
        }

        /* Loading animation for button */
        .btn-loading {
            pointer-events: none;
            opacity: 0.8;
        }

        .btn-loading::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            top: 50%;
            left: 50%;
            margin-left: -10px;
            margin-top: -10px;
            border: 2px solid #ffffff;
            border-radius: 50%;
            border-top-color: transparent;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <!-- Logo Section -->
            <div class="logo-section">
                <div class="logo-icon">⚖️</div>
                <div class="logo-text">Zambia Judiciary</div>
                <div class="tagline">Judiciary Management System</div>
            </div>
            
            <!-- Messages -->
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
            
            <!-- Login Form -->
            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <label class="form-label" for="email">
                        <i class="fas fa-envelope" style="margin-right: 8px;"></i>
                        Email Address
                    </label>
                    <div class="input-group">
                        <input type="email" class="form-control" id="email" name="email" required 
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" 
                               placeholder="Enter your registered email">
                        <div class="input-icon">
                            <i class="fas fa-user"></i>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="password">
                        <i class="fas fa-lock" style="margin-right: 8px;"></i>
                        Password
                    </label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" required 
                               placeholder="Enter your password">
                        <div class="input-icon">
                            <i class="fas fa-key"></i>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="login-btn" id="loginButton">
                    <i class="fas fa-sign-in-alt"></i>
                    Login to System
                </button>
            </form>
            
            <!-- Client Registration Section -->
            <div class="client-section">
                <p class="client-text">Are you a client looking to access case information?</p>
                <a href="register.php" class="client-btn">
                    <i class="fas fa-user-plus"></i>
                    Register as Client
                </a>
            </div>
            
            <!-- Support Information -->
            <div class="support-info">
                <p>
                    <i class="fas fa-life-ring" style="margin-right: 5px;"></i>
                    For technical assistance, contact 
                    <a href="mailto:it-support@judiciary.gov.zm">IT Support</a>
                </p>
                <div class="security-badge">
                    <i class="fas fa-shield-alt"></i>
                    Secure Government System
                </div>
            </div>
        </div>
    </div>

    <script>
        // Add loading state to login button
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const button = document.getElementById('loginButton');
            button.classList.add('btn-loading');
            button.innerHTML = '<span>Authenticating...</span>';
        });

        // Add subtle interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.form-control');
            
            inputs.forEach(input => {
                // Add focus effect
                input.addEventListener('focus', function() {
                    this.parentElement.parentElement.querySelector('.form-label').style.color = '#002147';
                });
                
                // Add blur effect
                input.addEventListener('blur', function() {
                    this.parentElement.parentElement.querySelector('.form-label').style.color = '#002147';
                });
            });
        });
    </script>
</body>
</html>