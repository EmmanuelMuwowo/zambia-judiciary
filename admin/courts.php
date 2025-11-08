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
    if (isset($_POST['add_court'])) {
        try {
            $stmt = $db->prepare("
                INSERT INTO courts (name, court_code, location, address, jurisdiction, court_level, 
                                  contact_phone, contact_email, description, is_active, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            ");
            
            $stmt->execute([
                $_POST['name'],
                $_POST['court_code'],
                $_POST['location'],
                $_POST['address'],
                $_POST['jurisdiction'],
                $_POST['court_level'],
                $_POST['contact_phone'],
                $_POST['contact_email'],
                $_POST['description'],
                $_SESSION['user_id']
            ]);
            
            $court_id = $db->lastInsertId();
            
            // Log the court creation
            $auth->logActivity($_SESSION['user_id'], 'COURT_CREATED', 
                "Created court: {$_POST['name']} ({$_POST['court_code']})");
            
            $message = "Court created successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error creating court: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['update_court'])) {
        try {
            $stmt = $db->prepare("
                UPDATE courts 
                SET name = ?, court_code = ?, location = ?, address = ?, jurisdiction = ?, 
                    court_level = ?, contact_phone = ?, contact_email = ?, description = ?, is_active = ?
                WHERE id = ?
            ");
            
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            $stmt->execute([
                $_POST['name'],
                $_POST['court_code'],
                $_POST['location'],
                $_POST['address'],
                $_POST['jurisdiction'],
                $_POST['court_level'],
                $_POST['contact_phone'],
                $_POST['contact_email'],
                $_POST['description'],
                $is_active,
                $_POST['court_id']
            ]);
            
            // Log the update
            $auth->logActivity($_SESSION['user_id'], 'COURT_UPDATED', 
                "Updated court: {$_POST['name']} ({$_POST['court_code']})");
            
            $message = "Court updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating court: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['delete_court'])) {
        try {
            // Soft delete court (set is_active = 0)
            $stmt = $db->prepare("UPDATE courts SET is_active = 0 WHERE id = ?");
            $stmt->execute([$_POST['court_id']]);
            
            // Get court details for logging
            $court_stmt = $db->prepare("SELECT name, court_code FROM courts WHERE id = ?");
            $court_stmt->execute([$_POST['court_id']]);
            $court = $court_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'COURT_DEACTIVATED', 
                "Deactivated court: {$court['name']} ({$court['court_code']})");
            
            $message = "Court deactivated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error deactivating court: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['activate_court'])) {
        try {
            $stmt = $db->prepare("UPDATE courts SET is_active = 1 WHERE id = ?");
            $stmt->execute([$_POST['court_id']]);
            
            // Get court details for logging
            $court_stmt = $db->prepare("SELECT name, court_code FROM courts WHERE id = ?");
            $court_stmt->execute([$_POST['court_id']]);
            $court = $court_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'COURT_ACTIVATED', 
                "Activated court: {$court['name']} ({$court['court_code']})");
            
            $message = "Court activated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error activating court: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all courts
try {
    $courts_query = "
        SELECT c.*, 
               (SELECT COUNT(*) FROM cases WHERE court_id = c.id) as case_count,
               (SELECT COUNT(*) FROM users WHERE court_id = c.id AND is_active = 1) as user_count,
               creator.first_name as created_by_first, creator.last_name as created_by_last
        FROM courts c 
        LEFT JOIN users creator ON c.created_by = creator.id 
        ORDER BY c.created_at DESC
    ";
    $stmt = $db->prepare($courts_query);
    $stmt->execute();
    $courts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courts = [];
}

// Get court details for editing if court_id is provided
$edit_court = null;
if (isset($_GET['edit_court'])) {
    try {
        $stmt = $db->prepare("SELECT * FROM courts WHERE id = ?");
        $stmt->execute([$_GET['edit_court']]);
        $edit_court = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $edit_court = null;
    }
}

// Get court statistics
try {
    $total_courts = count($courts);
    $active_courts = count(array_filter($courts, function($c) { return $c['is_active'] == 1; }));
    $total_court_cases = array_sum(array_column($courts, 'case_count'));
    $total_court_users = array_sum(array_column($courts, 'user_count'));
} catch (Exception $e) {
    $total_courts = $active_courts = $total_court_cases = $total_court_users = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Court Management - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Court-specific styles */
        .court-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            text-align: center;
            border-left: 4px solid #f0c14b;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #f0c14b;
            display: block;
        }

        .court-level-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .level-supreme {
            background-color: #f9f0ff;
            color: #722ed1;
        }
        
        .level-high {
            background-color: #fff7e6;
            color: #fa8c16;
        }
        
        .level-magistrate {
            background-color: #e6f7ff;
            color: #1890ff;
        }
        
        .level-local {
            background-color: #f6ffed;
            color: #52c41a;
        }

        /* Modal styles */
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
            max-width: 700px;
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

        /* Reuse existing styles from users.php */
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

            .court-stats {
                grid-template-columns: 1fr 1fr;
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
                <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Users</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> Cases</a>
                <a href="courts.php" class="nav-link active"><i class="fas fa-balance-scale"></i> Courts</a>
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
            <h1><i class="fas fa-balance-scale"></i> Court Management</h1>
            <p>Manage court information, jurisdictions, and assignments</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Court Statistics -->
        <div class="court-stats">
            <div class="stat-card">
                <i class="fas fa-balance-scale"></i>
                <h3>Total Courts</h3>
                <div class="stat-number"><?php echo $total_courts; ?></div>
                <div class="stat-trend">Registered courts</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-check-circle"></i>
                <h3>Active Courts</h3>
                <div class="stat-number"><?php echo $active_courts; ?></div>
                <div class="stat-trend">Currently active</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <h3>Total Cases</h3>
                <div class="stat-number"><?php echo $total_court_cases; ?></div>
                <div class="stat-trend">Across all courts</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-users"></i>
                <h3>Court Staff</h3>
                <div class="stat-number"><?php echo $total_court_users; ?></div>
                <div class="stat-trend">Assigned personnel</div>
            </div>
        </div>

        <!-- Add Court Form -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-plus-circle"></i> Add New Court</h2>
            </div>
            <div class="card-body">
                <form method="POST" id="addCourtForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="name">Court Name *</label>
                            <input type="text" id="name" name="name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="court_code">Court Code *</label>
                            <input type="text" id="court_code" name="court_code" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="location">Location *</label>
                            <input type="text" id="location" name="location" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="court_level">Court Level *</label>
                            <select id="court_level" name="court_level" class="form-control" required>
                                <option value="">Select Level</option>
                                <option value="supreme">Supreme Court</option>
                                <option value="high">High Court</option>
                                <option value="magistrate">Magistrate Court</option>
                                <option value="local">Local Court</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="address">Full Address</label>
                        <textarea id="address" name="address" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="jurisdiction">Jurisdiction</label>
                            <input type="text" id="jurisdiction" name="jurisdiction" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="contact_phone">Contact Phone</label>
                            <input type="tel" id="contact_phone" name="contact_phone" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="contact_email">Contact Email</label>
                            <input type="email" id="contact_email" name="contact_email" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="description">Description</label>
                        <textarea id="description" name="description" class="form-control" rows="4"></textarea>
                    </div>

                    <div class="form-group">
                        <button type="submit" name="add_court" class="btn btn-success">
                            <i class="fas fa-plus-circle"></i> Add Court
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Courts List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> All Courts (<?php echo count($courts); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Court Code</th>
                                <th>Court Name</th>
                                <th>Location</th>
                                <th>Level</th>
                                <th>Cases</th>
                                <th>Staff</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($courts) > 0): ?>
                                <?php foreach ($courts as $court): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($court['court_code']); ?></strong></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($court['name']); ?></strong>
                                            <?php if ($court['description']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($court['description'], 0, 50)); ?>...</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($court['location']); ?></td>
                                        <td>
                                            <span class="court-level-badge level-<?php echo $court['court_level']; ?>">
                                                <?php echo ucfirst($court['court_level']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo $court['case_count']; ?></strong> cases
                                        </td>
                                        <td>
                                            <strong><?php echo $court['user_count']; ?></strong> staff
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $court['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $court['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($court['created_at'])); ?>
                                            <br><small>By <?php echo htmlspecialchars($court['created_by_first'] . ' ' . $court['created_by_last']); ?></small>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button onclick="openEditModal(<?php echo $court['id']; ?>)" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <?php if ($court['is_active']): ?>
                                                    <button onclick="openDeactivateModal(<?php echo $court['id']; ?>, '<?php echo htmlspecialchars($court['name']); ?>')" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-times"></i> Deactivate
                                                    </button>
                                                <?php else: ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="court_id" value="<?php echo $court['id']; ?>">
                                                        <button type="submit" name="activate_court" class="btn btn-success btn-sm">
                                                            <i class="fas fa-check"></i> Activate
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; padding: 2rem; color: #666;">
                                        <i class="fas fa-balance-scale" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                        No courts found. Add a new court to get started.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Court Modal -->
    <div id="editCourtModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Court</h3>
                <button class="close-modal" onclick="closeModal('editCourtModal')">&times;</button>
            </div>
            <form method="POST" id="editCourtForm">
                <input type="hidden" name="court_id" id="edit_court_id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_name">Court Name *</label>
                            <input type="text" id="edit_name" name="name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_court_code">Court Code *</label>
                            <input type="text" id="edit_court_code" name="court_code" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_location">Location *</label>
                            <input type="text" id="edit_location" name="location" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_court_level">Court Level *</label>
                            <select id="edit_court_level" name="court_level" class="form-control" required>
                                <option value="">Select Level</option>
                                <option value="supreme">Supreme Court</option>
                                <option value="high">High Court</option>
                                <option value="magistrate">Magistrate Court</option>
                                <option value="local">Local Court</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit_address">Full Address</label>
                        <textarea id="edit_address" name="address" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_jurisdiction">Jurisdiction</label>
                            <input type="text" id="edit_jurisdiction" name="jurisdiction" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="edit_contact_phone">Contact Phone</label>
                            <input type="tel" id="edit_contact_phone" name="contact_phone" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="edit_contact_email">Contact Email</label>
                            <input type="email" id="edit_contact_email" name="contact_email" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="edit_description">Description</label>
                        <textarea id="edit_description" name="description" class="form-control" rows="4"></textarea>
                    </div>

                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="edit_is_active" name="is_active" class="form-check-input">
                            <label class="form-label" for="edit_is_active">Court Active</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('editCourtModal')">Cancel</button>
                    <button type="submit" name="update_court" class="btn btn-success">Update Court</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Deactivate Court Modal -->
    <div id="deactivateCourtModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times"></i> Deactivate Court</h3>
                <button class="close-modal" onclick="closeModal('deactivateCourtModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="court_id" id="deactivate_court_id">
                <div class="modal-body">
                    <p>Are you sure you want to deactivate <strong id="deactivate_court_name"></strong>?</p>
                    <p>This court will no longer be available for new case assignments.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('deactivateCourtModal')">Cancel</button>
                    <button type="submit" name="delete_court" class="btn btn-danger">Deactivate Court</button>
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
        function openEditModal(courtId) {
            // In a real application, you would fetch court data via AJAX
            // For now, we'll redirect to the same page with edit parameter
            window.location.href = 'courts.php?edit_court=' + courtId;
        }

        function openDeactivateModal(courtId, courtName) {
            document.getElementById('deactivate_court_id').value = courtId;
            document.getElementById('deactivate_court_name').textContent = courtName;
            document.getElementById('deactivateCourtModal').style.display = 'block';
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

        // Initialize court data if editing
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($edit_court): ?>
                // Populate edit form
                document.getElementById('edit_court_id').value = '<?php echo $edit_court['id']; ?>';
                document.getElementById('edit_name').value = '<?php echo htmlspecialchars($edit_court['name']); ?>';
                document.getElementById('edit_court_code').value = '<?php echo htmlspecialchars($edit_court['court_code']); ?>';
                document.getElementById('edit_location').value = '<?php echo htmlspecialchars($edit_court['location']); ?>';
                document.getElementById('edit_court_level').value = '<?php echo $edit_court['court_level']; ?>';
                document.getElementById('edit_address').value = '<?php echo htmlspecialchars($edit_court['address'] ?? ''); ?>';
                document.getElementById('edit_jurisdiction').value = '<?php echo htmlspecialchars($edit_court['jurisdiction'] ?? ''); ?>';
                document.getElementById('edit_contact_phone').value = '<?php echo htmlspecialchars($edit_court['contact_phone'] ?? ''); ?>';
                document.getElementById('edit_contact_email').value = '<?php echo htmlspecialchars($edit_court['contact_email'] ?? ''); ?>';
                document.getElementById('edit_description').value = '<?php echo htmlspecialchars($edit_court['description'] ?? ''); ?>';
                document.getElementById('edit_is_active').checked = <?php echo $edit_court['is_active'] ? 'true' : 'false'; ?>;
                
                // Show the modal
                document.getElementById('editCourtModal').style.display = 'block';
            <?php endif; ?>
        });
    </script>
</body>
</html>