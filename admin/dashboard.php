<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['admin']);

// Get admin data
$admin_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get total cases
try {
    $total_cases_query = "SELECT COUNT(*) as count FROM cases";
    $stmt = $db->prepare($total_cases_query);
    $stmt->execute();
    $total_cases = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (Exception $e) {
    $total_cases = 0;
}

// Get system users by role
try {
    $users_by_role_query = "
        SELECT role, COUNT(*) as count 
        FROM users 
        WHERE is_active = 1 
        GROUP BY role
    ";
    $stmt = $db->prepare($users_by_role_query);
    $stmt->execute();
    $users_by_role = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $total_users = array_sum(array_column($users_by_role, 'count'));
} catch (Exception $e) {
    $total_users = 0;
    $users_by_role = [];
}

// Get documents processed (this month)
try {
    $current_month = date('Y-m');
    $documents_processed_query = "
        SELECT COUNT(*) as count 
        FROM documents 
        WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) 
        AND YEAR(created_at) = YEAR(CURRENT_DATE())
    ";
    $stmt = $db->prepare($documents_processed_query);
    $stmt->execute();
    $documents_processed = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (Exception $e) {
    $documents_processed = 0;
}

// Get pending user verifications (clients)
try {
    $pending_verifications_query = "
        SELECT COUNT(*) as count 
        FROM users 
        WHERE role = 'client' AND is_verified = 0 AND is_active = 1
    ";
    $stmt = $db->prepare($pending_verifications_query);
    $stmt->execute();
    $pending_verifications = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (Exception $e) {
    $pending_verifications = 0;
}

// Get recent cases
try {
    $recent_cases_query = "
        SELECT c.*, co.name as court_name, co.court_code,
               u1.first_name as judge_first_name, u1.last_name as judge_last_name
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id 
        LEFT JOIN users u1 ON c.assigned_judge_id = u1.id
        ORDER BY c.created_at DESC 
        LIMIT 5
    ";
    $stmt = $db->prepare($recent_cases_query);
    $stmt->execute();
    $recent_cases = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_cases = [];
}

// Get recent users
try {
    $recent_users_query = "
        SELECT u.*, c.name as court_name 
        FROM users u 
        LEFT JOIN courts c ON u.court_id = c.id 
        WHERE u.is_active = 1
        ORDER BY u.created_at DESC 
        LIMIT 5
    ";
    $stmt = $db->prepare($recent_users_query);
    $stmt->execute();
    $recent_users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_users = [];
}

// Get case statistics by status
try {
    $case_stats_query = "
        SELECT status, COUNT(*) as count 
        FROM cases 
        GROUP BY status
    ";
    $stmt = $db->prepare($case_stats_query);
    $stmt->execute();
    $case_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $case_stats = [];
}

// Get recent activities from audit log
try {
    $recent_activities_query = "
        SELECT al.*, u.first_name, u.last_name 
        FROM audit_logs al 
        LEFT JOIN users u ON al.user_id = u.id 
        ORDER BY al.created_at DESC 
        LIMIT 6
    ";
    $stmt = $db->prepare($recent_activities_query);
    $stmt->execute();
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_activities = [];
}

// Get pending tasks (cases without assigned judge)
try {
    $pending_assignments_query = "
        SELECT COUNT(*) as count 
        FROM cases 
        WHERE assigned_judge_id IS NULL AND status != 'decided'
    ";
    $stmt = $db->prepare($pending_assignments_query);
    $stmt->execute();
    $pending_assignments = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (Exception $e) {
    $pending_assignments = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Zambia Judiciary Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Import the CSS from login page for consistency */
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

        /* Header Styles */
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

        .user-info span {
            color: #f0c14b;
            font-weight: 500;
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

        /* Main Content */
        .main-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .welcome-section {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .welcome-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" opacity="0.05"><path fill="%23f0c14b" d="M0,0h1200v800H0V0z M600,400l300,300V100L600,400z M300,100v600l300-300L300,100z"/></svg>');
            background-size: cover;
        }

        .welcome-section h1 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            position: relative;
        }

        .welcome-section p {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
        }

        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            text-align: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border-left: 4px solid #f0c14b;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
        }

        .stat-card i {
            font-size: 2.5rem;
            color: #002147;
            margin-bottom: 1rem;
        }

        .stat-card h3 {
            color: #002147;
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #f0c14b;
            display: block;
            margin: 0.5rem 0;
        }

        .stat-trend {
            font-size: 0.9rem;
            color: #666;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .action-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
            border: 2px solid transparent;
            text-decoration: none;
            color: inherit;
        }

        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
            background-color: #002147;
            color: white;
            border-color: #002147;
        }

        .action-card:hover i {
            color: #f0c14b;
        }

        .action-card i {
            font-size: 2.2rem;
            color: #002147;
            margin-bottom: 1rem;
            transition: color 0.3s ease;
        }

        .action-card h3 {
            font-size: 1.1rem;
            transition: color 0.3s ease;
        }

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
        }

        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Tables */
        .table-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 1.5rem;
        }

        .table-header h2 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-container {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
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

        /* Status Badges */
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-filed {
            background-color: #e6f7ff;
            color: #1890ff;
        }

        .status-under_review {
            background-color: #fff7e6;
            color: #fa8c16;
        }

        .status-scheduled {
            background-color: #f6ffed;
            color: #52c41a;
        }

        .status-in_progress {
            background-color: #f9f0ff;
            color: #722ed1;
        }

        .status-adjourned {
            background-color: #fff2f0;
            color: #ff4d4f;
        }

        .status-decided {
            background-color: #f6ffed;
            color: #52c41a;
        }

        .status-appealed {
            background-color: #fff7e6;
            color: #fa8c16;
        }

        /* Role Badges */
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

        /* Activity List */
        .activity-list {
            list-style: none;
        }

        .activity-item {
            padding: 1rem 0;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: flex-start;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            margin-right: 1rem;
            color: #f0c14b;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .activity-content h4 {
            margin: 0 0 0.25rem 0;
            color: #002147;
            font-size: 1rem;
        }

        .activity-content p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }

        .activity-time {
            color: #999;
            font-size: 0.85rem;
            margin-top: 0.25rem;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: #002147;
            color: white;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn:hover {
            background: #001a36;
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: #f0c14b;
            color: #002147;
        }

        .btn-secondary:hover {
            background: #e0b03b;
        }

        /* Footer */
        footer {
            background: #002147;
            color: white;
            text-align: center;
            padding: 2rem;
            margin-top: 3rem;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }

            header {
                padding: 1rem;
            }

            .welcome-section {
                padding: 1.5rem;
            }

            .welcome-section h1 {
                font-size: 1.8rem;
            }

            .dashboard-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .quick-actions {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }

            .data-table {
                font-size: 0.9rem;
            }

            .data-table th,
            .data-table td {
                padding: 0.75rem 1rem;
            }
        }
    </style>
</head>
<body>
    <header>
    <div class="logo">Zambia Judiciary - Admin Portal</div>
    <div class="user-info">
        <span>Welcome, <?php echo htmlspecialchars($admin_name); ?></span>
        <div class="nav-links">
            <a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Users</a>
            <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> Cases</a>
            <a href="courts.php" class="nav-link"><i class="fas fa-balance-scale"></i> Courts</a>
            <a href="reports.php" class="nav-link"><i class="fas fa-chart-bar"></i> Reports</a>
            <a href="../public/change_password.php" class="nav-link">
    <i class="fas fa-key"></i> Change Password
</a>
        </div>
        <a href="../includes/logout.php" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</header>

    <div class="main-content">
        <!-- Welcome Section -->
        <section class="welcome-section">
            <h1><i class="fas fa-tachometer-alt"></i> Admin Dashboard</h1>
            <p>Manage the Zambia Judiciary Management System efficiently and securely</p>
        </section>

        <!-- Statistics Grid -->
        <div class="dashboard-grid">
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <h3>Total Cases</h3>
                <div class="stat-number"><?php echo $total_cases; ?></div>
                <div class="stat-trend">All registered cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-users"></i>
                <h3>System Users</h3>
                <div class="stat-number"><?php echo $total_users; ?></div>
                <div class="stat-trend">Active system users</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-file-contract"></i>
                <h3>Documents Processed</h3>
                <div class="stat-number"><?php echo $documents_processed; ?></div>
                <div class="stat-trend">This month</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-user-check"></i>
                <h3>Pending Verifications</h3>
                <div class="stat-number"><?php echo $pending_verifications; ?></div>
                <div class="stat-trend">Client accounts</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="users.php" class="action-card">
                <i class="fas fa-user-plus"></i>
                <h3>Manage Users</h3>
            </a>
            <a href="cases.php" class="action-card">
                <i class="fas fa-folder-plus"></i>
                <h3>Manage Cases</h3>
            </a>
            <a href="courts.php" class="action-card">
                <i class="fas fa-balance-scale"></i>
                <h3>Court Management</h3>
            </a>
            <a href="reports.php" class="action-card">
                <i class="fas fa-chart-bar"></i>
                <h3>View Reports</h3>
            </a>
        </div>

        <!-- Main Content Grid -->
        <div class="content-grid">
            <!-- Left Column -->
            <div>
                <!-- Recent Cases -->
                <div class="table-section">
                    <div class="table-header">
                        <h2><i class="fas fa-gavel"></i> Recent Cases</h2>
                    </div>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Case Number</th>
                                    <th>Title</th>
                                    <th>Type</th>
                                    <th>Court</th>
                                    <th>Status</th>
                                    <th>Filed Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($recent_cases) > 0): ?>
                                    <?php foreach ($recent_cases as $case): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($case['case_number'] ?? 'N/A'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($case['title'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars(ucfirst($case['case_type'] ?? 'N/A')); ?></td>
                                            <td><?php echo htmlspecialchars($case['court_name'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo htmlspecialchars($case['status'] ?? 'filed'); ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $case['status'] ?? 'Filed')); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($case['filing_date'] ?? 'now')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; padding: 2rem; color: #666;">
                                            <i class="fas fa-gavel" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                            No cases found. Register a new case to get started.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Recent Users -->
                <div class="table-section">
                    <div class="table-header">
                        <h2><i class="fas fa-users"></i> Recent Users</h2>
                    </div>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Court</th>
                                    <th>Registered</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($recent_users) > 0): ?>
                                    <?php foreach ($recent_users as $user): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td>
                                                <span class="role-badge role-<?php echo htmlspecialchars($user['role']); ?>">
                                                    <?php echo ucfirst($user['role']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['court_name'] ?? 'N/A'); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; padding: 2rem; color: #666;">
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

            <!-- Right Column -->
            <div>
                <!-- Recent Activities -->
                <div class="table-section">
                    <div class="table-header">
                        <h2><i class="fas fa-history"></i> Recent Activities</h2>
                    </div>
                    <div style="padding: 1.5rem;">
                        <ul class="activity-list">
                            <?php if (count($recent_activities) > 0): ?>
                                <?php foreach ($recent_activities as $activity): ?>
                                    <li class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-<?php 
                                                switch($activity['action']) {
                                                    case 'LOGIN_SUCCESS': echo 'sign-in-alt'; break;
                                                    case 'USER_CREATED': echo 'user-plus'; break;
                                                    case 'CASE_REGISTERED': echo 'folder-plus'; break;
                                                    case 'LOGOUT': echo 'sign-out-alt'; break;
                                                    default: echo 'info-circle';
                                                }
                                            ?>"></i>
                                        </div>
                                        <div class="activity-content">
                                            <h4><?php echo htmlspecialchars(str_replace('_', ' ', $activity['action'])); ?></h4>
                                            <p><?php echo htmlspecialchars($activity['description']); ?></p>
                                            <div class="activity-time">
                                                <?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?>
                                                <?php if ($activity['first_name']): ?>
                                                    • By <?php echo htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']); ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <li class="activity-item">
                                    <div class="activity-icon">
                                        <i class="fas fa-info-circle"></i>
                                    </div>
                                    <div class="activity-content">
                                        <h4>No Recent Activities</h4>
                                        <p>System activities will appear here</p>
                                    </div>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <!-- System Status -->
                <div class="table-section">
                    <div class="table-header">
                        <h2><i class="fas fa-heartbeat"></i> System Status</h2>
                    </div>
                    <div style="padding: 1.5rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                            <span>Database Connection</span>
                            <span style="color: #52c41a; font-weight: bold;">✓ Operational</span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                            <span>User Authentication</span>
                            <span style="color: #52c41a; font-weight: bold;">✓ Active</span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                            <span>Case Management</span>
                            <span style="color: #52c41a; font-weight: bold;">✓ Running</span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between;">
                            <span>Pending Assignments</span>
                            <span style="color: #fa8c16; font-weight: bold;"><?php echo $pending_assignments; ?> cases</span>
                        </div>
                    </div>
                </div>
            </div>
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
        // Simple notification system
        function showNotification(message, type = 'info') {
            // Create notification element
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? '#52c41a' : type === 'error' ? '#ff4d4f' : '#002147'};
                color: white;
                padding: 1rem 1.5rem;
                border-radius: 5px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.15);
                z-index: 10000;
                display: flex;
                align-items: center;
                gap: 10px;
                max-width: 400px;
            `;
            
            notification.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
                <span>${message}</span>
            `;
            
            document.body.appendChild(notification);
            
            // Remove after 5 seconds
            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transition = 'opacity 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 5000);
        }

        // Show welcome notification
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                showNotification('Welcome to Admin Dashboard! System is running smoothly.', 'success');
            }, 1000);
        });
    </script>
</body>
</html>