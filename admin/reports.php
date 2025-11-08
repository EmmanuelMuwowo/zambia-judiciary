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

// Set default date range (last 30 days)
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Get case statistics
try {
    // Total cases
    $total_cases_query = "SELECT COUNT(*) as count FROM cases";
    $stmt = $db->prepare($total_cases_query);
    $stmt->execute();
    $total_cases = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Cases by status
    $cases_by_status_query = "
        SELECT status, COUNT(*) as count 
        FROM cases 
        GROUP BY status
    ";
    $stmt = $db->prepare($cases_by_status_query);
    $stmt->execute();
    $cases_by_status = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Cases by type
    $cases_by_type_query = "
        SELECT case_type, COUNT(*) as count 
        FROM cases 
        GROUP BY case_type
    ";
    $stmt = $db->prepare($cases_by_type_query);
    $stmt->execute();
    $cases_by_type = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Cases by court
    $cases_by_court_query = "
        SELECT c.name as court_name, COUNT(cs.id) as count 
        FROM courts c 
        LEFT JOIN cases cs ON c.id = cs.court_id 
        WHERE c.is_active = 1 
        GROUP BY c.id, c.name
    ";
    $stmt = $db->prepare($cases_by_court_query);
    $stmt->execute();
    $cases_by_court = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Monthly case filings
    $monthly_cases_query = "
        SELECT 
            DATE_FORMAT(filing_date, '%Y-%m') as month,
            COUNT(*) as count
        FROM cases 
        WHERE filing_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(filing_date, '%Y-%m')
        ORDER BY month
    ";
    $stmt = $db->prepare($monthly_cases_query);
    $stmt->execute();
    $monthly_cases = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $total_cases = 0;
    $cases_by_status = $cases_by_type = $cases_by_court = $monthly_cases = [];
}

// Get user statistics
try {
    // Total users
    $total_users_query = "SELECT COUNT(*) as count FROM users WHERE is_active = 1";
    $stmt = $db->prepare($total_users_query);
    $stmt->execute();
    $total_users = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Users by role
    $users_by_role_query = "
        SELECT role, COUNT(*) as count 
        FROM users 
        WHERE is_active = 1 
        GROUP BY role
    ";
    $stmt = $db->prepare($users_by_role_query);
    $stmt->execute();
    $users_by_role = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $total_users = 0;
    $users_by_role = [];
}

// Get hearing statistics
try {
    // Upcoming hearings
    $upcoming_hearings_query = "
        SELECT COUNT(*) as count 
        FROM hearings 
        WHERE hearing_date >= CURDATE()
    ";
    $stmt = $db->prepare($upcoming_hearings_query);
    $stmt->execute();
    $upcoming_hearings = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Hearings by month
    $hearings_by_month_query = "
        SELECT 
            DATE_FORMAT(hearing_date, '%Y-%m') as month,
            COUNT(*) as count
        FROM hearings 
        WHERE hearing_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(hearing_date, '%Y-%m')
        ORDER BY month
    ";
    $stmt = $db->prepare($hearings_by_month_query);
    $stmt->execute();
    $hearings_by_month = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $upcoming_hearings = 0;
    $hearings_by_month = [];
}

// Get court statistics
try {
    $total_courts_query = "SELECT COUNT(*) as count FROM courts WHERE is_active = 1";
    $stmt = $db->prepare($total_courts_query);
    $stmt->execute();
    $total_courts = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (Exception $e) {
    $total_courts = 0;
}

// Get recent activities
try {
    $recent_activities_query = "
        SELECT al.*, u.first_name, u.last_name 
        FROM audit_logs al 
        LEFT JOIN users u ON al.user_id = u.id 
        WHERE al.created_at >= ?
        ORDER BY al.created_at DESC 
        LIMIT 10
    ";
    $stmt = $db->prepare($recent_activities_query);
    $stmt->execute([$date_from]);
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_activities = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reports-specific styles */
        .report-stats {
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

        .chart-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .chart-header h3 {
            color: #002147;
            margin: 0;
        }

        .chart-placeholder {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 3rem;
            text-align: center;
            color: #666;
        }

        .chart-placeholder i {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
            color: #ccc;
        }

        .data-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
        }

        @media (max-width: 1024px) {
            .data-grid {
                grid-template-columns: 1fr;
            }
        }

        .filter-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .filter-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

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

        /* Reuse existing styles */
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

            .filter-row {
                grid-template-columns: 1fr;
            }

            .report-stats {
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
                <a href="courts.php" class="nav-link"><i class="fas fa-balance-scale"></i> Courts</a>
                <a href="reports.php" class="nav-link active"><i class="fas fa-chart-bar"></i> Reports</a>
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
            <h1><i class="fas fa-chart-bar"></i> Reports & Analytics</h1>
            <p>Comprehensive system reports and performance analytics</p>
        </div>

        <!-- Report Filters -->
        <div class="filter-section">
            <form method="GET" id="reportFilterForm">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label" for="date_from">Date From</label>
                        <input type="date" id="date_from" name="date_from" class="form-control" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="date_to">Date To</label>
                        <input type="date" id="date_to" name="date_to" class="form-control" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="reports.php" class="btn" style="margin-left: 0.5rem;">
                            <i class="fas fa-refresh"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Key Statistics -->
        <div class="report-stats">
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <h3>Total Cases</h3>
                <div class="stat-number"><?php echo $total_cases; ?></div>
                <div class="stat-trend">All time</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-users"></i>
                <h3>System Users</h3>
                <div class="stat-number"><?php echo $total_users; ?></div>
                <div class="stat-trend">Active users</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-balance-scale"></i>
                <h3>Active Courts</h3>
                <div class="stat-number"><?php echo $total_courts; ?></div>
                <div class="stat-trend">Courts in system</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-calendar-alt"></i>
                <h3>Upcoming Hearings</h3>
                <div class="stat-number"><?php echo $upcoming_hearings; ?></div>
                <div class="stat-trend">Scheduled hearings</div>
            </div>
        </div>

        <!-- Main Data Grid -->
        <div class="data-grid">
            <!-- Left Column -->
            <div>
                <!-- Case Statistics -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-pie"></i> Case Statistics</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <div class="chart-header">
                                <h3>Cases by Status</h3>
                            </div>
                            <?php if (count($cases_by_status) > 0): ?>
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Status</th>
                                                <th>Count</th>
                                                <th>Percentage</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cases_by_status as $stat): ?>
                                                <tr>
                                                    <td>
                                                        <span class="status-badge status-<?php echo $stat['status']; ?>">
                                                            <?php echo ucfirst(str_replace('_', ' ', $stat['status'])); ?>
                                                        </span>
                                                    </td>
                                                    <td><strong><?php echo $stat['count']; ?></strong></td>
                                                    <td><?php echo round(($stat['count'] / $total_cases) * 100, 1); ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="chart-placeholder">
                                    <i class="fas fa-chart-pie"></i>
                                    <p>No case data available for the selected period.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="chart-container">
                            <div class="chart-header">
                                <h3>Cases by Type</h3>
                            </div>
                            <?php if (count($cases_by_type) > 0): ?>
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Case Type</th>
                                                <th>Count</th>
                                                <th>Percentage</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cases_by_type as $type): ?>
                                                <tr>
                                                    <td><strong><?php echo ucfirst($type['case_type']); ?></strong></td>
                                                    <td><?php echo $type['count']; ?></td>
                                                    <td><?php echo round(($type['count'] / $total_cases) * 100, 1); ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="chart-placeholder">
                                    <i class="fas fa-chart-bar"></i>
                                    <p>No case type data available.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="chart-container">
                            <div class="chart-header">
                                <h3>Cases by Court</h3>
                            </div>
                            <?php if (count($cases_by_court) > 0): ?>
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Court</th>
                                                <th>Case Count</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cases_by_court as $court): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($court['court_name']); ?></td>
                                                    <td><strong><?php echo $court['count']; ?></strong> cases</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="chart-placeholder">
                                    <i class="fas fa-balance-scale"></i>
                                    <p>No court case data available.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column -->
            <div>
                <!-- User Statistics -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-users"></i> User Statistics</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <div class="chart-header">
                                <h3>Users by Role</h3>
                            </div>
                            <?php if (count($users_by_role) > 0): ?>
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Role</th>
                                                <th>Count</th>
                                                <th>Percentage</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($users_by_role as $role): ?>
                                                <tr>
                                                    <td>
                                                        <span class="role-badge role-<?php echo $role['role']; ?>">
                                                            <?php echo ucfirst($role['role']); ?>
                                                        </span>
                                                    </td>
                                                    <td><strong><?php echo $role['count']; ?></strong></td>
                                                    <td><?php echo round(($role['count'] / $total_users) * 100, 1); ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="chart-placeholder">
                                    <i class="fas fa-users"></i>
                                    <p>No user data available.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Recent Activities</h2>
                    </div>
                    <div class="card-body">
                        <?php if (count($recent_activities) > 0): ?>
                            <ul class="activity-list">
                                <?php foreach ($recent_activities as $activity): ?>
                                    <li class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-<?php 
                                                switch($activity['action']) {
                                                    case 'LOGIN_SUCCESS': echo 'sign-in-alt'; break;
                                                    case 'USER_CREATED': echo 'user-plus'; break;
                                                    case 'CASE_CREATED': echo 'folder-plus'; break;
                                                    case 'COURT_CREATED': echo 'balance-scale'; break;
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
                            </ul>
                        <?php else: ?>
                            <div style="text-align: center; padding: 2rem; color: #666;">
                                <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                No recent activities found for the selected period.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Export Options -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-download"></i> Export Reports</h2>
                    </div>
                    <div class="card-body">
                        <div style="display: grid; gap: 1rem;">
                            <a href="?export=cases&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="btn btn-info">
                                <i class="fas fa-file-csv"></i> Export Cases Report
                            </a>
                            <a href="?export=users&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="btn btn-info">
                                <i class="fas fa-file-csv"></i> Export Users Report
                            </a>
                            <a href="?export=activities&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>" class="btn btn-info">
                                <i class="fas fa-file-csv"></i> Export Activities Report
                            </a>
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
        // Initialize date inputs
        document.addEventListener('DOMContentLoaded', function() {
            // Set maximum date for date_to to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('date_to').max = today;
            document.getElementById('date_from').max = today;
        });

        // Simple chart data display (in a real application, you would use Chart.js or similar)
        function showChartData() {
            // This would be implemented with a proper charting library
            console.log('Chart data would be displayed here with a proper charting library');
        }
    </script>
</body>
</html>