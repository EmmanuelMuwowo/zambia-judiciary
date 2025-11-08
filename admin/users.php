<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['admin']);

$admin_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Handle form actions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_user'])) {
        // Validate required fields first
        $required_fields = ['first_name', 'last_name', 'email', 'role'];
        $missing_fields = [];
        
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                $missing_fields[] = $field;
            }
        }
        
        if (!empty($missing_fields)) {
            $message = "Missing required fields: " . implode(', ', $missing_fields);
            $message_type = 'error';
        } else {
            // Add new user - all required fields are present
            $user_data = [
                'first_name' => trim($_POST['first_name']),
                'last_name' => trim($_POST['last_name']),
                'email' => trim($_POST['email']),
                'role' => $_POST['role'],
                'court_id' => !empty($_POST['court_id']) ? $_POST['court_id'] : null,
                'phone' => !empty($_POST['phone']) ? trim($_POST['phone']) : '',
                'specialization' => !empty($_POST['specialization']) ? trim($_POST['specialization']) : null,
                'license_number' => !empty($_POST['license_number']) ? trim($_POST['license_number']) : null
            ];
            
            $result = $auth->createStaffUser($user_data, $_SESSION['user_id']);

            // Debug: Check what's in the result
            error_log("DEBUG createStaffUser result: " . print_r($result, true));
            
            // Update the success message handling
            if ($result['success']) {
                $message = "✅ User created successfully!";
                
                if (isset($result['email_sent']) && $result['email_sent']) {
                    $message .= "<br>📧 Welcome email sent to: <strong>" . htmlspecialchars($result['email']) . "</strong>";
                } else {
                    $message .= "<br>⚠️ <strong>Email not sent:</strong> Please provide these credentials to the user manually:";
                    $message .= "<br><strong>Email:</strong> " . htmlspecialchars($result['email']);
                    $message .= "<br><strong>Temporary Password:</strong> <code style='background: #002147; color: #f0c14b; padding: 5px 10px; border-radius: 3px;'>" . htmlspecialchars($result['temp_password']) . "</code>";
                }
                
                $message_type = 'success';
            } else {
                $message = $result['message'];
                $message_type = 'error';
            }
        }
    } elseif (isset($_POST['update_user'])) {
        // Update user
        try {
            $stmt = $db->prepare("
                UPDATE users 
                SET first_name = ?, last_name = ?, email = ?, role = ?, court_id = ?, 
                    phone = ?, specialization = ?, license_number = ?, is_verified = ?, is_active = ?
                WHERE id = ?
            ");
            
            $is_verified = isset($_POST['is_verified']) ? 1 : 0;
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            $stmt->execute([
                $_POST['first_name'],
                $_POST['last_name'],
                $_POST['email'],
                $_POST['role'],
                $_POST['court_id'] ?: null,
                $_POST['phone'],
                $_POST['specialization'] ?: null,
                $_POST['license_number'] ?: null,
                $is_verified,
                $is_active,
                $_POST['user_id']
            ]);
            
            // Log the update
            $auth->logActivity($_SESSION['user_id'], 'USER_UPDATED', 
                "Updated user: {$_POST['first_name']} {$_POST['last_name']} ({$_POST['email']})");
            
            $message = "User updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating user: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['verify_client'])) {
        // Verify client
        try {
            $stmt = $db->prepare("UPDATE users SET is_verified = 1 WHERE id = ?");
            $stmt->execute([$_POST['user_id']]);
            
            // Log the verification
            $user_stmt = $db->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
            $user_stmt->execute([$_POST['user_id']]);
            $user = $user_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'CLIENT_VERIFIED', 
                "Verified client: {$user['first_name']} {$user['last_name']} ({$user['email']})");
            
            $message = "Client verified successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error verifying client: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['reset_password'])) {
        // Reset user password - FIXED: Use the public method from Auth class
        try {
            $tempPassword = $auth->generateTempPassword();
            $passwordHash = password_hash($tempPassword . PEPPER, PASSWORD_DEFAULT);
            
            $stmt = $db->prepare("UPDATE users SET password_hash = ?, is_temp_password = 1 WHERE id = ?");
            $stmt->execute([$passwordHash, $_POST['user_id']]);
            
            // Get user details for logging
            $user_stmt = $db->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
            $user_stmt->execute([$_POST['user_id']]);
            $user = $user_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'PASSWORD_RESET', 
                "Password reset for user: {$user['first_name']} {$user['last_name']} ({$user['email']})");
            
            $message = "Password reset successfully! Temporary password: <strong>" . htmlspecialchars($tempPassword) . "</strong>";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error resetting password: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['delete_user'])) {
        // Soft delete user (set is_active = 0)
        try {
            $stmt = $db->prepare("UPDATE users SET is_active = 0 WHERE id = ?");
            $stmt->execute([$_POST['user_id']]);
            
            // Get user details for logging
            $user_stmt = $db->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
            $user_stmt->execute([$_POST['user_id']]);
            $user = $user_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'USER_DEACTIVATED', 
                "Deactivated user: {$user['first_name']} {$user['last_name']} ({$user['email']})");
            
            $message = "User deactivated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error deactivating user: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['activate_user'])) {
        // Activate user (set is_active = 1)
        try {
            $stmt = $db->prepare("UPDATE users SET is_active = 1 WHERE id = ?");
            $stmt->execute([$_POST['user_id']]);
            
            // Get user details for logging
            $user_stmt = $db->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
            $user_stmt->execute([$_POST['user_id']]);
            $user = $user_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'USER_ACTIVATED', 
                "Activated user: {$user['first_name']} {$user['last_name']} ({$user['email']})");
            
            $message = "User activated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error activating user: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all users
try {
    $users_query = "
        SELECT u.*, c.name as court_name 
        FROM users u 
        LEFT JOIN courts c ON u.court_id = c.id 
        ORDER BY u.created_at DESC
    ";
    $stmt = $db->prepare($users_query);
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $users = [];
}

// Get courts for dropdown
try {
    $courts_query = "SELECT id, name, court_code FROM courts WHERE is_active = 1 ORDER BY name";
    $stmt = $db->prepare($courts_query);
    $stmt->execute();
    $courts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courts = [];
}

// Get user details for editing if user_id is provided
$edit_user = null;
if (isset($_GET['edit_user'])) {
    try {
        $stmt = $db->prepare("
            SELECT u.*, c.name as court_name 
            FROM users u 
            LEFT JOIN courts c ON u.court_id = c.id 
            WHERE u.id = ?
        ");
        $stmt->execute([$_GET['edit_user']]);
        $edit_user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $edit_user = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Add modal styles and other enhancements */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 10px 50px rgba(0,0,0,0.3);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.3rem;
        }

        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background-color 0.3s ease;
        }

        .close-modal:hover {
            background-color: rgba(255,255,255,0.2);
        }

        .modal-body {
            padding: 2rem;
            max-height: 70vh;
            overflow-y: auto;
        }

        .modal-footer {
            padding: 1rem 2rem;
            background: #f8f9fa;
            border-radius: 0 0 12px 12px;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        .form-check {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .form-check-input {
            width: 18px;
            height: 18px;
        }

        .danger-zone {
            border: 2px solid #ff4d4f;
            border-radius: 8px;
            padding: 1.5rem;
            margin-top: 2rem;
            background: #fff2f0;
        }

        .danger-zone h4 {
            color: #ff4d4f;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Existing styles remain the same */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: #f5f7fa;
            color: #333;
        }

        header {
            background: #002147;
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            color: #f0c14b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo::before {
            content: '⚖️';
            font-size: 1.5rem;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .nav-links {
            display: flex;
            gap: 1rem;
            margin: 0 2rem;
        }

        .nav-link {
            color: #f0c14b;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-link:hover, .nav-link.active {
            background: #f0c14b;
            color: #002147;
        }

        .logout-btn {
            background: #f0c14b;
            color: #002147;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            background: #e0b03b;
            transform: translateY(-1px);
        }

        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
        }

        .page-header h1 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            border-left: 4px solid;
        }

        .alert-success {
            background: #f6ffed;
            color: #52c41a;
            border-left-color: #52c41a;
        }

        .alert-error {
            background: #fff2f0;
            color: #ff4d4f;
            border-left-color: #ff4d4f;
        }

        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: between;
            align-items: center;
        }

        .card-header h2 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #002147;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: #002147;
            box-shadow: 0 0 0 3px rgba(0, 33, 71, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: #002147;
            color: white;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn:hover {
            background: #001a36;
            transform: translateY(-1px);
        }

        .btn-success {
            background: #52c41a;
        }

        .btn-success:hover {
            background: #389e0d;
        }

        .btn-warning {
            background: #fa8c16;
        }

        .btn-warning:hover {
            background: #d46b08;
        }

        .btn-info {
            background: #1890ff;
        }

        .btn-info:hover {
            background: #096dd9;
        }

        .table-container {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        .data-table th {
            background-color: #f8f9fa;
            padding: 1rem 1.25rem;
            text-align: left;
            border-bottom: 1px solid #eaeaea;
            color: #002147;
            font-weight: 600;
        }

        .data-table td {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #f0f0f0;
        }

        .data-table tr:hover {
            background-color: #f9f9f9;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
        }

        .status-active {
            background-color: #f6ffed;
            color: #52c41a;
        }

        .status-inactive {
            background-color: #fff2f0;
            color: #ff4d4f;
        }

        .status-pending {
            background-color: #fff7e6;
            color: #fa8c16;
        }

        .role-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
        }

        .role-admin {
            background-color: #f9f0ff;
            color: #722ed1;
        }

        .role-judge {
            background-color: #f6ffed;
            color: #52c41a;
        }

        .role-lawyer {
            background-color: #fff7e6;
            color: #fa8c16;
        }

        .role-client {
            background-color: #e6f7ff;
            color: #1890ff;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .btn-danger {
            background: #ff4d4f;
        }

        .btn-danger:hover {
            background: #d9363e;
        }

        footer {
            background: #002147;
            color: white;
            text-align: center;
            padding: 2rem;
            margin-top: 3rem;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }

            header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }

            .nav-links {
                margin: 0;
                flex-wrap: wrap;
                justify-content: center;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .data-table {
                font-size: 0.9rem;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Admin Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="users.php" class="nav-link active"><i class="fas fa-users"></i> Users</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> Cases</a>
                <a href="courts.php" class="nav-link"><i class="fas fa-balance-scale"></i> Courts</a>
                <a href="reports.php" class="nav-link"><i class="fas fa-chart-bar"></i> Reports</a>
            </div>
            <span>Welcome, <?php echo htmlspecialchars($admin_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-users"></i> User Management</h1>
            <p>Manage system users, roles, and permissions</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Add User Form -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-user-plus"></i> Add New User</h2>
            </div>
            <div class="card-body">
                <form method="POST" id="addUserForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="first_name">First Name *</label>
                            <input type="text" id="first_name" name="first_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="last_name">Last Name *</label>
                            <input type="text" id="last_name" name="last_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="email">Email Address *</label>
                            <input type="email" id="email" name="email" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="phone">Phone Number</label>
                            <input type="tel" id="phone" name="phone" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="role">User Role *</label>
                            <select id="role" name="role" class="form-control" required onchange="toggleRoleFields()">
                                <option value="">Select Role</option>
                                <option value="admin">Administrator</option>
                                <option value="judge">Judge</option>
                                <option value="lawyer">Lawyer</option>
                                <option value="client">Client</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="court_id">Court Assignment</label>
                            <select id="court_id" name="court_id" class="form-control">
                                <option value="">Select Court</option>
                                <?php foreach ($courts as $court): ?>
                                    <option value="<?php echo $court['id']; ?>">
                                        <?php echo htmlspecialchars($court['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row" id="lawyerFields" style="display: none;">
                        <div class="form-group">
                            <label class="form-label" for="specialization">Specialization</label>
                            <input type="text" id="specialization" name="specialization" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="license_number">License Number</label>
                            <input type="text" id="license_number" name="license_number" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <button type="submit" name="add_user" class="btn btn-success">
                            <i class="fas fa-user-plus"></i> Create User
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Users List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> All Users (<?php echo count($users); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>User Code</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Court</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($users) > 0): ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($user['user_code']); ?></strong></td>
                                        <td>
                                            <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                                            <?php if (!$user['is_verified'] && $user['role'] === 'client'): ?>
                                                <span class="status-badge status-pending" title="Pending Verification">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td>
                                            <span class="role-badge role-<?php echo $user['role']; ?>">
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['court_name'] ?? 'N/A'); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user['last_login']): ?>
                                                <?php echo date('M j, Y H:i', strtotime($user['last_login'])); ?>
                                            <?php else: ?>
                                                Never
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <?php if (!$user['is_verified'] && $user['role'] === 'client'): ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                        <button type="submit" name="verify_client" class="btn btn-success btn-sm">
                                                            <i class="fas fa-check"></i> Verify
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <button onclick="openEditModal(<?php echo $user['id']; ?>)" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button onclick="openResetPasswordModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>')" class="btn btn-info btn-sm">
                                                    <i class="fas fa-key"></i> Reset PW
                                                </button>
                                                <?php if ($user['is_active']): ?>
                                                    <button onclick="openDeactivateModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>')" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-user-slash"></i> Deactivate
                                                    </button>
                                                <?php else: ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                        <button type="submit" name="activate_user" class="btn btn-success btn-sm">
                                                            <i class="fas fa-user-check"></i> Activate
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 2rem; color: #666;">
                                        <i class="fas fa-users" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                        No users found. Add a new user to get started.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit User</h3>
                <button class="close-modal" onclick="closeModal('editUserModal')">&times;</button>
            </div>
            <form method="POST" id="editUserForm">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_first_name">First Name *</label>
                            <input type="text" id="edit_first_name" name="first_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_last_name">Last Name *</label>
                            <input type="text" id="edit_last_name" name="last_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_email">Email Address *</label>
                            <input type="email" id="edit_email" name="email" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_phone">Phone Number</label>
                            <input type="tel" id="edit_phone" name="phone" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_role">User Role *</label>
                            <select id="edit_role" name="role" class="form-control" required onchange="toggleEditRoleFields()">
                                <option value="">Select Role</option>
                                <option value="admin">Administrator</option>
                                <option value="judge">Judge</option>
                                <option value="lawyer">Lawyer</option>
                                <option value="client">Client</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_court_id">Court Assignment</label>
                            <select id="edit_court_id" name="court_id" class="form-control">
                                <option value="">Select Court</option>
                                <?php foreach ($courts as $court): ?>
                                    <option value="<?php echo $court['id']; ?>">
                                        <?php echo htmlspecialchars($court['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row" id="edit_lawyerFields" style="display: none;">
                        <div class="form-group">
                            <label class="form-label" for="edit_specialization">Specialization</label>
                            <input type="text" id="edit_specialization" name="specialization" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_license_number">License Number</label>
                            <input type="text" id="edit_license_number" name="license_number" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <div class="form-check">
                                <input type="checkbox" id="edit_is_verified" name="is_verified" class="form-check-input">
                                <label class="form-label" for="edit_is_verified">Email Verified</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="form-check">
                                <input type="checkbox" id="edit_is_active" name="is_active" class="form-check-input">
                                <label class="form-label" for="edit_is_active">Account Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('editUserModal')">Cancel</button>
                    <button type="submit" name="update_user" class="btn btn-success">Update User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div id="resetPasswordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-key"></i> Reset Password</h3>
                <button class="close-modal" onclick="closeModal('resetPasswordModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="reset_user_id">
                <div class="modal-body">
                    <p>Are you sure you want to reset the password for <strong id="reset_user_name"></strong>?</p>
                    <p>A new temporary password will be generated and the user will be required to change it on next login.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('resetPasswordModal')">Cancel</button>
                    <button type="submit" name="reset_password" class="btn btn-warning">Reset Password</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Deactivate User Modal -->
    <div id="deactivateUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-slash"></i> Deactivate User</h3>
                <button class="close-modal" onclick="closeModal('deactivateUserModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="deactivate_user_id">
                <div class="modal-body">
                    <p>Are you sure you want to deactivate <strong id="deactivate_user_name"></strong>?</p>
                    <p>The user will no longer be able to access the system until reactivated.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('deactivateUserModal')">Cancel</button>
                    <button type="submit" name="delete_user" class="btn btn-danger">Deactivate User</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="footer-content">
            <p>&copy; 2025 Zambia Judiciary Management System. All rights reserved.</p>
            <p style="margin-top: 1rem; opacity: 0.8; font-size: 0.9rem;">
                Republic of Zambia - Judiciary • Secure Admin Portal
            </p>
        </div>
    </footer>

    <script>
        function toggleRoleFields() {
            const role = document.getElementById('role').value;
            const lawyerFields = document.getElementById('lawyerFields');
            const courtField = document.getElementById('court_id');
            
            if (role === 'lawyer') {
                lawyerFields.style.display = 'grid';
                courtField.required = true;
            } else {
                lawyerFields.style.display = 'none';
                if (role === 'client') {
                    courtField.required = false;
                } else {
                    courtField.required = true;
                }
            }
        }

        function toggleEditRoleFields() {
            const role = document.getElementById('edit_role').value;
            const lawyerFields = document.getElementById('edit_lawyerFields');
            const courtField = document.getElementById('edit_court_id');
            
            if (role === 'lawyer') {
                lawyerFields.style.display = 'grid';
                courtField.required = true;
            } else {
                lawyerFields.style.display = 'none';
                if (role === 'client') {
                    courtField.required = false;
                } else {
                    courtField.required = true;
                }
            }
        }

        function openEditModal(userId) {
            // In a real application, you would fetch user data via AJAX
            // For now, we'll redirect to the same page with edit parameter
            window.location.href = 'users.php?edit_user=' + userId;
        }

        function openResetPasswordModal(userId, userName) {
            document.getElementById('reset_user_id').value = userId;
            document.getElementById('reset_user_name').textContent = userName;
            document.getElementById('resetPasswordModal').style.display = 'block';
        }

        function openDeactivateModal(userId, userName) {
            document.getElementById('deactivate_user_id').value = userId;
            document.getElementById('deactivate_user_name').textContent = userName;
            document.getElementById('deactivateUserModal').style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            }
        }

        // Initialize role fields on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleRoleFields();
            
            // If there's a user to edit, open the modal
            <?php if ($edit_user): ?>
                // Populate edit form
                document.getElementById('edit_user_id').value = '<?php echo $edit_user['id']; ?>';
                document.getElementById('edit_first_name').value = '<?php echo htmlspecialchars($edit_user['first_name']); ?>';
                document.getElementById('edit_last_name').value = '<?php echo htmlspecialchars($edit_user['last_name']); ?>';
                document.getElementById('edit_email').value = '<?php echo htmlspecialchars($edit_user['email']); ?>';
                document.getElementById('edit_phone').value = '<?php echo htmlspecialchars($edit_user['phone'] ?? ''); ?>';
                document.getElementById('edit_role').value = '<?php echo $edit_user['role']; ?>';
                document.getElementById('edit_court_id').value = '<?php echo $edit_user['court_id'] ?? ''; ?>';
                document.getElementById('edit_specialization').value = '<?php echo htmlspecialchars($edit_user['specialization'] ?? ''); ?>';
                document.getElementById('edit_license_number').value = '<?php echo htmlspecialchars($edit_user['license_number'] ?? ''); ?>';
                document.getElementById('edit_is_verified').checked = <?php echo $edit_user['is_verified'] ? 'true' : 'false'; ?>;
                document.getElementById('edit_is_active').checked = <?php echo $edit_user['is_active'] ? 'true' : 'false'; ?>;
                
                // Toggle role-specific fields
                toggleEditRoleFields();
                
                // Show the modal
                document.getElementById('editUserModal').style.display = 'block';
            <?php endif; ?>
        });
    </script>
</body>
</html>