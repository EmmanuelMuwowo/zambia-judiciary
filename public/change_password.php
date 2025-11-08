<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();

// Redirect if not logged in or if not required to change password
if (!$auth->isLoggedIn() || !isset($_SESSION['must_change_password'])) {
    header("Location: login.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New password and confirmation do not match.";
    } elseif (strlen($new_password) < 8) {
        $error = "New password must be at least 8 characters long.";
    } else {
        try {
            // Get database connection properly
            $database = new Database();
            $db = $database->getConnection();

            // Get current user data
            $stmt = $db->prepare("SELECT password_hash, is_temp_password FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();

            if ($user && password_verify($old_password . PEPPER, $user['password_hash'])) {
                // Verify it's a temporary password or allow regular password change
                if ($user['is_temp_password'] == 1 || $auth->isLoggedIn()) {
                    // Update password and clear temporary flag
                    $new_password_hash = password_hash($new_password . PEPPER, PASSWORD_DEFAULT);
                    $update_stmt = $db->prepare("UPDATE users SET password_hash = ?, is_temp_password = 0 WHERE id = ?");
                    $update_stmt->execute([$new_password_hash, $_SESSION['user_id']]);

                    // Log the activity using Auth's public method
                    $auth->logActivity($_SESSION['user_id'], 'PASSWORD_CHANGED', 'User changed password successfully');

                    // Clear the temporary password flag from session
                    unset($_SESSION['must_change_password']);

                    $success = "Password changed successfully! Redirecting to dashboard...";
                    
                    // Redirect after success
                    header("Refresh: 2; URL=" . $auth->getUserDashboardUrl());
                } else {
                    $error = "Password change not allowed.";
                }
            } else {
                $error = "Current password is incorrect.";
            }
        } catch (Exception $e) {
            $error = "Error changing password: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }

        .password-container {
            width: 100%;
            max-width: 450px;
        }

        .password-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.25);
            padding: 40px 35px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .password-card::before {
            content: '';
;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: #f0c14b;
        }

        .logo {
            color: #002147;
            font-size: 2.2rem;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .password-card h2 {
            color: #002147;
            margin-bottom: 8px;
            font-size: 1.8rem;
        }

        .password-card p {
            color: #666;
            margin-bottom: 30px;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #002147;
            font-size: 0.95rem;
        }

        .form-control {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: #002147;
            outline: none;
            box-shadow: 0 0 0 3px rgba(0, 33, 71, 0.1);
        }

        .password-toggle {
            position: relative;
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #666;
            cursor: pointer;
            font-size: 1.1rem;
        }

        .btn {
            width: 100%;
            padding: 14px;
            background-color: #002147;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
        }

        .btn:hover {
            background-color: #001a36;
            transform: translateY(-2px);
        }

        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
            align-items: center;
            gap: 10px;
        }

        .alert-error {
            background-color: #fff2f0;
            color: #d93025;
            border-left: 4px solid #d93025;
        }

        .alert-success {
            background-color: #f6ffed;
            color: #52c41a;
            border-left: 4px solid #52c41a;
        }

        .password-strength {
            margin-top: 5px;
            font-size: 0.85rem;
        }

        .strength-weak { color: #ff4d4f; }
        .strength-medium { color: #fa8c16; }
        .strength-strong { color: #52c41a; }

        .requirements {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
            text-align: left;
            font-size: 0.9rem;
            color: #666;
        }

        .requirements h4 {
            color: #002147;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .requirement {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 5px;
        }

        .requirement.met {
            color: #52c41a;
        }

        .requirement.unmet {
            color: #666;
        }

        @media (max-width: 480px) {
            .password-card {
                padding: 30px 25px;
            }
            
            .logo {
                font-size: 1.8rem;
            }

            .password-card h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="password-container">
        <div class="password-card">
            <div class="logo">
                <div>⚖️</div>
                <div>Zambia Judiciary</div>
            </div>
            
            <h2>Change Your Password</h2>
            <p>Create a new secure password for your account</p>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="changePasswordForm">
                <div class="form-group">
                    <label class="form-label" for="old_password">Current Temporary Password</label>
                    <div class="password-toggle">
                        <input type="password" class="form-control" id="old_password" name="old_password" required 
                               placeholder="Enter your temporary password">
                        <button type="button" class="toggle-password" onclick="togglePassword('old_password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="new_password">New Password</label>
                    <div class="password-toggle">
                        <input type="password" class="form-control" id="new_password" name="new_password" required 
                               placeholder="Enter your new password" onkeyup="checkPasswordStrength()">
                        <button type="button" class="toggle-password" onclick="togglePassword('new_password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="password-strength" id="passwordStrength"></div>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <div class="password-toggle">
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required 
                               placeholder="Confirm your new password" onkeyup="checkPasswordMatch()">
                        <button type="button" class="toggle-password" onclick="togglePassword('confirm_password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="password-strength" id="passwordMatch"></div>
                </div>

                <button type="submit" class="btn">
                    <i class="fas fa-key"></i> Change Password
                </button>
            </form>

            <div class="requirements">
                <h4><i class="fas fa-info-circle"></i> Password Requirements</h4>
                <div class="requirement unmet" id="reqLength">
                    <i class="fas fa-circle" style="font-size: 0.5rem;"></i>
                    At least 8 characters long
                </div>
                <div class="requirement unmet" id="reqMatch">
                    <i class="fas fa-circle" style="font-size: 0.5rem;"></i>
                    Passwords must match
                </div>
            </div>

            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; font-size: 0.9rem; color: #666;">
                <p>For security reasons, you must change your temporary password to a permanent one.</p>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                field.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }

        function checkPasswordStrength() {
            const password = document.getElementById('new_password').value;
            const strengthText = document.getElementById('passwordStrength');
            const reqLength = document.getElementById('reqLength');
            
            if (password.length === 0) {
                strengthText.textContent = '';
                strengthText.className = 'password-strength';
                reqLength.className = 'requirement unmet';
                return;
            }
            
            if (password.length < 8) {
                strengthText.textContent = 'Weak - too short';
                strengthText.className = 'password-strength strength-weak';
                reqLength.className = 'requirement unmet';
            } else if (password.length < 12) {
                strengthText.textContent = 'Medium';
                strengthText.className = 'password-strength strength-medium';
                reqLength.className = 'requirement met';
            } else {
                strengthText.textContent = 'Strong';
                strengthText.className = 'password-strength strength-strong';
                reqLength.className = 'requirement met';
            }
        }

        function checkPasswordMatch() {
            const password = document.getElementById('new_password').value;
            const confirm = document.getElementById('confirm_password').value;
            const matchText = document.getElementById('passwordMatch');
            const reqMatch = document.getElementById('reqMatch');
            
            if (confirm.length === 0) {
                matchText.textContent = '';
                matchText.className = 'password-strength';
                reqMatch.className = 'requirement unmet';
                return;
            }
            
            if (password === confirm) {
                matchText.textContent = 'Passwords match';
                matchText.className = 'password-strength strength-strong';
                reqMatch.className = 'requirement met';
            } else {
                matchText.textContent = 'Passwords do not match';
                matchText.className = 'password-strength strength-weak';
                reqMatch.className = 'requirement unmet';
            }
        }

        // Form validation
        document.getElementById('changePasswordForm').addEventListener('submit', function(e) {
            const password = document.getElementById('new_password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long.');
                return false;
            }
            
            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match.');
                return false;
            }
        });

        // Show alerts if they have content
        document.addEventListener('DOMContentLoaded', function() {
            const errorAlert = document.querySelector('.alert-error');
            const successAlert = document.querySelector('.alert-success');
            
            if (errorAlert) errorAlert.style.display = 'flex';
            if (successAlert) successAlert.style.display = 'flex';
        });
    </script>
</body>
</html>