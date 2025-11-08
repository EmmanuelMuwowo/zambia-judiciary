<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['client']);

$client_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get client statistics
try {
    // Total cases filed by this client
    $total_cases_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases 
        WHERE created_by = ? AND is_public = 1
    ");
    $total_cases_stmt->execute([$user_id]);
    $total_cases = $total_cases_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Active cases (status: filed, under_review, scheduled, in_progress)
    $active_cases_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases 
        WHERE created_by = ? AND status IN ('filed', 'under_review', 'scheduled', 'in_progress') AND is_public = 1
    ");
    $active_cases_stmt->execute([$user_id]);
    $active_cases = $active_cases_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Resolved cases
    $resolved_cases_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases 
        WHERE created_by = ? AND status IN ('decided', 'closed') AND is_public = 1
    ");
    $resolved_cases_stmt->execute([$user_id]);
    $resolved_cases = $resolved_cases_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Recent cases
    $recent_cases_stmt = $db->prepare("
        SELECT c.*, co.name as court_name
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id
        WHERE c.created_by = ? AND c.is_public = 1
        ORDER BY c.created_at DESC 
        LIMIT 5
    ");
    $recent_cases_stmt->execute([$user_id]);
    $recent_cases = $recent_cases_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Upcoming hearings
    $upcoming_hearings_stmt = $db->prepare("
        SELECT h.*, c.case_number, c.title as case_title
        FROM hearings h
        JOIN cases c ON h.case_id = c.id
        WHERE c.created_by = ? AND c.is_public = 1 AND h.hearing_date >= NOW()
        ORDER BY h.hearing_date ASC
        LIMIT 5
    ");
    $upcoming_hearings_stmt->execute([$user_id]);
    $upcoming_hearings = $upcoming_hearings_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Recent notifications
    $notifications_stmt = $db->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $notifications_stmt->execute([$user_id]);
    $notifications = $notifications_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $total_cases = $active_cases = $resolved_cases = 0;
    $recent_cases = $upcoming_hearings = $notifications = [];
    error_log("Error in client dashboard: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Dashboard - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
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

        .welcome-section {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .welcome-section h1 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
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

        .stat-card i {
            font-size: 2.5rem;
            color: #002147;
            margin-bottom: 1rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #f0c14b;
            display: block;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 1.5rem;
        }

        .card-header h2 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 1.5rem;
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
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eaeaea;
            color: #002147;
            font-weight: 600;
        }

        .data-table td {
            padding: 1rem;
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

        .status-filed { background: #e6f7ff; color: #1890ff; }
        .status-under_review { background: #fff7e6; color: #fa8c16; }
        .status-scheduled { background: #f6ffed; color: #52c41a; }
        .status-in_progress { background: #f9f0ff; color: #722ed1; }
        .status-adjourned { background: #fff2f0; color: #ff4d4f; }
        .status-decided { background: #f6ffed; color: #52c41a; }
        .status-closed { background: #f0f0f0; color: #666; }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #002147;
            color: white;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .btn:hover {
            background: #001a36;
        }

        .btn-sm {
            padding: 0.4rem 0.8rem;
            font-size: 0.8rem;
        }

        .btn-success {
            background: #52c41a;
        }

        .btn-success:hover {
            background: #389e0d;
        }

        .btn-primary {
            background: #1890ff;
        }

        .btn-primary:hover {
            background: #096dd9;
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #ccc;
        }

        .notification-item {
            padding: 1rem;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-icon {
            background: #002147;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .notification-content {
            flex: 1;
        }

        .notification-time {
            font-size: 0.85rem;
            color: #666;
            margin-top: 0.25rem;
        }

        .notification-unread {
            background: #f0f9ff;
            border-left: 4px solid #1890ff;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .quick-action-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            text-align: center;
            text-decoration: none;
            color: inherit;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .quick-action-card:hover {
            transform: translateY(-5px);
            border-color: #002147;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }

        .quick-action-card i {
            font-size: 2.5rem;
            color: #002147;
            margin-bottom: 1rem;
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

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Client Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="my_cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="file_case.php" class="nav-link"><i class="fas fa-plus-circle"></i> File New Case</a>
                <a href="documents.php" class="nav-link"><i class="fas fa-file-contract"></i> Documents</a>
                <a href="messages.php" class="nav-link"><i class="fas fa-envelope"></i> Messages</a>
                <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
            </div>
            <span>Welcome, <?php echo htmlspecialchars($client_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Welcome Section -->
        <section class="welcome-section">
            <h1><i class="fas fa-user-tie"></i> Client Dashboard</h1>
            <p>Welcome to your Zambia Judiciary Client Portal. Manage your cases and access court services efficiently.</p>
        </section>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="file_case.php" class="quick-action-card">
                <i class="fas fa-plus-circle"></i>
                <h3>File New Case</h3>
                <p>Submit a new case to the court</p>
            </a>
            <a href="my_cases.php" class="quick-action-card">
                <i class="fas fa-gavel"></i>
                <h3>My Cases</h3>
                <p>View all your cases</p>
            </a>
            <a href="documents.php" class="quick-action-card">
                <i class="fas fa-file-upload"></i>
                <h3>Upload Documents</h3>
                <p>Submit evidence and documents</p>
            </a>
            <a href="messages.php" class="quick-action-card">
                <i class="fas fa-envelope"></i>
                <h3>Messages</h3>
                <p>Contact court support</p>
            </a>
        </div>

        <!-- Statistics Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <div class="stat-number"><?php echo $total_cases; ?></div>
                <div>Total Cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-spinner"></i>
                <div class="stat-number"><?php echo $active_cases; ?></div>
                <div>Active Cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-check-circle"></i>
                <div class="stat-number"><?php echo $resolved_cases; ?></div>
                <div>Resolved Cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-bell"></i>
                <div class="stat-number"><?php echo count($notifications); ?></div>
                <div>New Notifications</div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="content-grid">
            <!-- Recent Cases -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-list"></i> Recent Cases</h2>
                </div>
                <div class="card-body">
                    <?php if (count($recent_cases) > 0): ?>
                        <div class="table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Case Number</th>
                                        <th>Title</th>
                                        <th>Court</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_cases as $case): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($case['case_number']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($case['title']); ?></td>
                                            <td><?php echo htmlspecialchars($case['court_name']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $case['status']; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="case_details.php?id=<?php echo $case['id']; ?>" class="btn btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="text-align: center; margin-top: 1rem;">
                            <a href="my_cases.php" class="btn btn-primary">
                                <i class="fas fa-list"></i> View All Cases
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-gavel"></i>
                            <h3>No Cases Filed</h3>
                            <p>You haven't filed any cases yet. Start by filing a new case.</p>
                            <a href="file_case.php" class="btn btn-success" style="margin-top: 1rem;">
                                <i class="fas fa-plus-circle"></i> File Your First Case
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notifications & Upcoming Hearings -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-bell"></i> Notifications & Hearings</h2>
                </div>
                <div class="card-body">
                    <!-- Upcoming Hearings -->
                    <h3 style="margin-bottom: 1rem; color: #002147;">
                        <i class="fas fa-calendar-alt"></i> Upcoming Hearings
                    </h3>
                    <?php if (count($upcoming_hearings) > 0): ?>
                        <?php foreach ($upcoming_hearings as $hearing): ?>
                            <div class="notification-item">
                                <div class="notification-icon">
                                    <i class="fas fa-gavel"></i>
                                </div>
                                <div class="notification-content">
                                    <strong>Hearing: <?php echo htmlspecialchars($hearing['case_number']); ?></strong>
                                    <p><?php echo htmlspecialchars($hearing['purpose']); ?></p>
                                    <div class="notification-time">
                                        <i class="fas fa-clock"></i>
                                        <?php echo date('M j, Y g:i A', strtotime($hearing['hearing_date'])); ?>
                                        • <?php echo htmlspecialchars($hearing['location']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state" style="padding: 1rem;">
                            <i class="fas fa-calendar-times"></i>
                            <p>No upcoming hearings</p>
                        </div>
                    <?php endif; ?>

                    <!-- Notifications -->
                    <h3 style="margin: 2rem 0 1rem 0; color: #002147;">
                        <i class="fas fa-bell"></i> Recent Notifications
                    </h3>
                    <?php if (count($notifications) > 0): ?>
                        <?php foreach ($notifications as $notification): ?>
                            <div class="notification-item <?php echo !$notification['is_read'] ? 'notification-unread' : ''; ?>">
                                <div class="notification-icon">
                                    <i class="fas fa-<?php echo $notification['type'] === 'hearing' ? 'gavel' : ($notification['type'] === 'deadline' ? 'clock' : 'info-circle'); ?>"></i>
                                </div>
                                <div class="notification-content">
                                    <strong><?php echo htmlspecialchars($notification['title']); ?></strong>
                                    <p><?php echo htmlspecialchars($notification['message']); ?></p>
                                    <div class="notification-time">
                                        <?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state" style="padding: 1rem;">
                            <i class="fas fa-bell-slash"></i>
                            <p>No new notifications</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Simple notification system
        function showNotification(message, type = 'info') {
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
            
            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transition = 'opacity 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 5000);
        }

        // Show welcome notification
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                showNotification('Welcome to Zambia Judiciary Client Portal!', 'success');
            }, 1000);
        });
    </script>
</body>
</html>