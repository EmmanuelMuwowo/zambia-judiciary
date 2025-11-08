<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['judge']);

// Get judge data
$judge_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get judge statistics
try {
    // Total cases assigned to this judge
    $total_cases_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases WHERE assigned_judge_id = ?
    ");
    $total_cases_stmt->execute([$user_id]);
    $total_cases = $total_cases_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Pending cases (status: filed, under_review, scheduled)
    $pending_cases_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases 
        WHERE assigned_judge_id = ? AND status IN ('filed', 'under_review', 'scheduled')
    ");
    $pending_cases_stmt->execute([$user_id]);
    $pending_cases = $pending_cases_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Cases in progress
    $in_progress_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM cases 
        WHERE assigned_judge_id = ? AND status = 'in_progress'
    ");
    $in_progress_stmt->execute([$user_id]);
    $in_progress_cases = $in_progress_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Today's hearings
    $today_hearings_stmt = $db->prepare("
        SELECT COUNT(*) as count FROM hearings h
        JOIN cases c ON h.case_id = c.id
        WHERE c.assigned_judge_id = ? AND DATE(h.hearing_date) = CURDATE()
    ");
    $today_hearings_stmt->execute([$user_id]);
    $today_hearings = $today_hearings_stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Recent cases assigned
    $recent_cases_stmt = $db->prepare("
        SELECT c.*, co.name as court_name, 
               pl.first_name as plaintiff_first, pl.last_name as plaintiff_last,
               dl.first_name as defendant_first, dl.last_name as defendant_last
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id
        LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
        LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
        WHERE c.assigned_judge_id = ?
        ORDER BY c.created_at DESC 
        LIMIT 5
    ");
    $recent_cases_stmt->execute([$user_id]);
    $recent_cases = $recent_cases_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Upcoming hearings
    $upcoming_hearings_stmt = $db->prepare("
        SELECT h.*, c.case_number, c.title as case_title,
               pl.first_name as plaintiff_first, pl.last_name as plaintiff_last
        FROM hearings h
        JOIN cases c ON h.case_id = c.id
        LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
        WHERE c.assigned_judge_id = ? AND h.hearing_date >= NOW()
        ORDER BY h.hearing_date ASC
        LIMIT 5
    ");
    $upcoming_hearings_stmt->execute([$user_id]);
    $upcoming_hearings = $upcoming_hearings_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $total_cases = $pending_cases = $in_progress_cases = $today_hearings = 0;
    $recent_cases = $upcoming_hearings = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Judge Dashboard - Zambia Judiciary</title>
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
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Judge Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="hearings.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Hearings</a>
                <a href="decisions.php" class="nav-link"><i class="fas fa-file-contract"></i> Decisions</a>
            </div>
            <span>Welcome, Judge <?php echo htmlspecialchars($judge_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Welcome Section -->
        <section class="welcome-section">
            <h1><i class="fas fa-gavel"></i> Judge Dashboard</h1>
            <p>Welcome to your judicial workspace. Manage your cases and hearings efficiently.</p>
        </section>

        <!-- Statistics Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <div class="stat-number"><?php echo $total_cases; ?></div>
                <div>Total Cases Assigned</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-clock"></i>
                <div class="stat-number"><?php echo $pending_cases; ?></div>
                <div>Pending Cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-spinner"></i>
                <div class="stat-number"><?php echo $in_progress_cases; ?></div>
                <div>In Progress</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-calendar-day"></i>
                <div class="stat-number"><?php echo $today_hearings; ?></div>
                <div>Today's Hearings</div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="content-grid">
            <!-- Recent Cases -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-list"></i> Recent Cases Assigned</h2>
                </div>
                <div class="card-body">
                    <?php if (count($recent_cases) > 0): ?>
                        <div class="table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Case Number</th>
                                        <th>Title</th>
                                        <th>Parties</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_cases as $case): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($case['case_number']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($case['title']); ?></td>
                                            <td>
                                                <small>
                                                    <strong>P:</strong> 
                                                    <?php echo $case['plaintiff_first'] ? htmlspecialchars($case['plaintiff_first'] . ' ' . $case['plaintiff_last']) : htmlspecialchars($case['plaintiff_name']); ?>
                                                    <br>
                                                    <strong>D:</strong> 
                                                    <?php echo $case['defendant_first'] ? htmlspecialchars($case['defendant_first'] . ' ' . $case['defendant_last']) : htmlspecialchars($case['defendant_name']); ?>
                                                </small>
                                            </td>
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
                            <a href="cases.php" class="btn">
                                <i class="fas fa-list"></i> View All Cases
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-gavel"></i>
                            <h3>No Cases Assigned</h3>
                            <p>You don't have any cases assigned to you yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Upcoming Hearings -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-calendar-alt"></i> Upcoming Hearings</h2>
                </div>
                <div class="card-body">
                    <?php if (count($upcoming_hearings) > 0): ?>
                        <div class="table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Case</th>
                                        <th>Date & Time</th>
                                        <th>Purpose</th>
                                        <th>Location</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($upcoming_hearings as $hearing): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($hearing['case_number']); ?></strong></td>
                                            <td>
                                                <?php echo date('M j, Y g:i A', strtotime($hearing['hearing_date'])); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($hearing['purpose']); ?></td>
                                            <td><?php echo htmlspecialchars($hearing['location']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="text-align: center; margin-top: 1rem;">
                            <a href="hearings.php" class="btn">
                                <i class="fas fa-calendar"></i> View All Hearings
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <h3>No Upcoming Hearings</h3>
                            <p>You don't have any hearings scheduled.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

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
                showNotification('Welcome to Judge Dashboard!', 'success');
            }, 1000);
        });
    </script>
</body>
</html>