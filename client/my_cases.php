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

// Handle search and filters
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';
$court_filter = $_GET['court'] ?? '';

// Build query for client's cases
$cases_query = "
    SELECT c.*, co.name as court_name
    FROM cases c 
    LEFT JOIN courts co ON c.court_id = co.id
    WHERE c.created_by = ? AND c.is_public = 1
";

$params = [$user_id];

if (!empty($search)) {
    $cases_query .= " AND (c.case_number LIKE ? OR c.title LIKE ?)";
    $search_term = "%$search%";
    array_push($params, $search_term, $search_term);
}

if (!empty($status_filter)) {
    $cases_query .= " AND c.status = ?";
    $params[] = $status_filter;
}

if (!empty($type_filter)) {
    $cases_query .= " AND c.case_type = ?";
    $params[] = $type_filter;
}

if (!empty($court_filter)) {
    $cases_query .= " AND c.court_id = ?";
    $params[] = $court_filter;
}

$cases_query .= " ORDER BY c.created_at DESC";

try {
    $stmt = $db->prepare($cases_query);
    $stmt->execute($params);
    $cases = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $cases = [];
    error_log("Error fetching client cases: " . $e->getMessage());
}

// Get courts for filter dropdown
try {
    $courts_stmt = $db->prepare("SELECT id, name FROM courts WHERE is_active = 1 ORDER BY name");
    $courts_stmt->execute();
    $courts = $courts_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courts = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cases - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse styles from dashboard and file_case.php */
        /* Add any additional specific styles here */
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
        .case-stats {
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

        .search-filters {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
        }

        .filter-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

        @media (max-width: 768px) {
            .filter-row {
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
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="my_cases.php" class="nav-link active"><i class="fas fa-gavel"></i> My Cases</a>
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
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-gavel"></i> My Cases</h1>
            <p>Track and manage all your filed cases with the Zambia Judiciary</p>
        </div>

        <!-- Case Statistics -->
        <div class="case-stats">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($cases); ?></div>
                <div>Total Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return in_array($c['status'], ['filed', 'under_review', 'scheduled', 'in_progress']); })); ?></div>
                <div>Active Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return $c['status'] === 'decided'; })); ?></div>
                <div>Decided Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return $c['status'] === 'closed'; })); ?></div>
                <div>Closed Cases</div>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="search-filters">
            <form method="GET" action="">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label" for="search">Search Cases</label>
                        <input type="text" id="search" name="search" class="form-control" 
                               placeholder="Search by case number or title..." 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="status">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="filed" <?php echo $status_filter === 'filed' ? 'selected' : ''; ?>>Filed</option>
                            <option value="under_review" <?php echo $status_filter === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                            <option value="scheduled" <?php echo $status_filter === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="in_progress" <?php echo $status_filter === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="adjourned" <?php echo $status_filter === 'adjourned' ? 'selected' : ''; ?>>Adjourned</option>
                            <option value="decided" <?php echo $status_filter === 'decided' ? 'selected' : ''; ?>>Decided</option>
                            <option value="closed" <?php echo $status_filter === 'closed' ? 'selected' : ''; ?>>Closed</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="type">Case Type</label>
                        <select id="type" name="type" class="form-control">
                            <option value="">All Types</option>
                            <option value="civil" <?php echo $type_filter === 'civil' ? 'selected' : ''; ?>>Civil</option>
                            <option value="criminal" <?php echo $type_filter === 'criminal' ? 'selected' : ''; ?>>Criminal</option>
                            <option value="commercial" <?php echo $type_filter === 'commercial' ? 'selected' : ''; ?>>Commercial</option>
                            <option value="family" <?php echo $type_filter === 'family' ? 'selected' : ''; ?>>Family</option>
                            <option value="constitutional" <?php echo $type_filter === 'constitutional' ? 'selected' : ''; ?>>Constitutional</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="court">Court</label>
                        <select id="court" name="court" class="form-control">
                            <option value="">All Courts</option>
                            <?php foreach ($courts as $court): ?>
                                <option value="<?php echo $court['id']; ?>" 
                                    <?php echo $court_filter == $court['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($court['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-search"></i> Search
                        </button>
                        <a href="my_cases.php" class="btn" style="margin-left: 0.5rem;">
                            <i class="fas fa-refresh"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Cases List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> All Cases (<?php echo count($cases); ?>)</h2>
            </div>
            <div class="card-body">
                <?php if (count($cases) > 0): ?>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Case Number</th>
                                    <th>Title</th>
                                    <th>Court</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Priority</th>
                                    <th>Filed Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cases as $case): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($case['case_number']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($case['title']); ?></td>
                                        <td><?php echo htmlspecialchars($case['court_name']); ?></td>
                                        <td>
                                            <span class="case-type-badge">
                                                <?php echo ucfirst($case['case_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $case['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="priority-badge priority-<?php echo strtolower($case['priority']); ?>">
                                                <?php echo ucfirst($case['priority']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($case['created_at'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="case_details.php?id=<?php echo $case['id']; ?>" class="btn btn-success btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="documents.php?case_id=<?php echo $case['id']; ?>" class="btn btn-info btn-sm">
                                                    <i class="fas fa-file"></i> Documents
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-gavel"></i>
                        <h3>No Cases Found</h3>
                        <p>
                            <?php if (!empty($search) || !empty($status_filter) || !empty($type_filter) || !empty($court_filter)): ?>
                                Try changing your search filters to find more cases.
                            <?php else: ?>
                                You haven't filed any cases yet. Start by filing your first case.
                            <?php endif; ?>
                        </p>
                        <?php if (empty($search) && empty($status_filter) && empty($type_filter) && empty($court_filter)): ?>
                            <a href="file_case.php" class="btn btn-success" style="margin-top: 1rem;">
                                <i class="fas fa-plus-circle"></i> File Your First Case
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>