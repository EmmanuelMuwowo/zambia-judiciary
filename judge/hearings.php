<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['judge']);

$judge_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Handle form actions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_hearing'])) {
        try {
            $stmt = $db->prepare("
                INSERT INTO hearings (case_id, hearing_date, purpose, location, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $_POST['case_id'],
                $_POST['hearing_date'],
                $_POST['purpose'],
                $_POST['location'],
                $_POST['notes'],
                $user_id
            ]);
            
            $auth->logActivity($user_id, 'HEARING_SCHEDULED', 
                "Hearing scheduled for case ID: {$_POST['case_id']}");
            
            $message = "Hearing scheduled successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error scheduling hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['update_hearing'])) {
        try {
            $stmt = $db->prepare("
                UPDATE hearings 
                SET hearing_date = ?, purpose = ?, location = ?, notes = ?
                WHERE id = ? AND created_by = ?
            ");
            
            $stmt->execute([
                $_POST['hearing_date'],
                $_POST['purpose'],
                $_POST['location'],
                $_POST['notes'],
                $_POST['hearing_id'],
                $user_id
            ]);
            
            $auth->logActivity($user_id, 'HEARING_UPDATED', 
                "Hearing updated: ID {$_POST['hearing_id']}");
            
            $message = "Hearing updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['delete_hearing'])) {
        try {
            $stmt = $db->prepare("DELETE FROM hearings WHERE id = ? AND created_by = ?");
            $stmt->execute([$_POST['hearing_id'], $user_id]);
            
            $auth->logActivity($user_id, 'HEARING_DELETED', 
                "Hearing deleted: ID {$_POST['hearing_id']}");
            
            $message = "Hearing deleted successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error deleting hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get filter parameters
$case_filter = $_GET['case_id'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$status_filter = $_GET['status'] ?? 'upcoming'; // upcoming, past, all

// Build query for hearings
$hearings_query = "
    SELECT h.*, c.case_number, c.title as case_title, c.status as case_status,
           pl.first_name as plaintiff_first, pl.last_name as plaintiff_last,
           dl.first_name as defendant_first, dl.last_name as defendant_last
    FROM hearings h
    JOIN cases c ON h.case_id = c.id
    LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
    LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
    WHERE c.assigned_judge_id = ?
";

$params = [$user_id];

// Apply case filter
if (!empty($case_filter)) {
    $hearings_query .= " AND h.case_id = ?";
    $params[] = $case_filter;
}

// Apply date filters
if (!empty($date_from)) {
    $hearings_query .= " AND DATE(h.hearing_date) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $hearings_query .= " AND DATE(h.hearing_date) <= ?";
    $params[] = $date_to;
}

// Apply status filter
$current_date = date('Y-m-d H:i:s');
if ($status_filter === 'upcoming') {
    $hearings_query .= " AND h.hearing_date >= ?";
    $params[] = $current_date;
} elseif ($status_filter === 'past') {
    $hearings_query .= " AND h.hearing_date < ?";
    $params[] = $current_date;
}

$hearings_query .= " ORDER BY h.hearing_date ASC";

$stmt = $db->prepare($hearings_query);
$stmt->execute($params);
$hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get cases assigned to this judge for dropdown
$cases_stmt = $db->prepare("
    SELECT id, case_number, title 
    FROM cases 
    WHERE assigned_judge_id = ? AND status != 'decided'
    ORDER BY created_at DESC
");
$cases_stmt->execute([$user_id]);
$judge_cases = $cases_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hearings Management - Judge</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Complete Styling to Match System Theme */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: #f5f7fa;
            color: #333;
            line-height: 1.6;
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

        .welcome-section h1 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Statistics Grid */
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
            transition: transform 0.3s ease, box-shadow 0.3s ease;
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

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #f0c14b;
            display: block;
            margin: 0.5rem 0;
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            margin-bottom: 2rem;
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

        /* Table Styles */
        .table-container {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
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

        /* Button Styles */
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

        .btn-danger {
            background: #ff4d4f;
        }

        .btn-danger:hover {
            background: #d9363e;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        /* Status Badges */
        .status-badge, .decision-badge {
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

        /* Priority Badges */
        .priority-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: bold;
        }

        .priority-high { background: #fff2f0; color: #ff4d4f; }
        .priority-medium { background: #fff7e6; color: #fa8c16; }
        .priority-low { background: #f6ffed; color: #52c41a; }
        .priority-urgent { background: #f5222d; color: white; }

        /* Form Styles */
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

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        /* Alert Styles */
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

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        /* Quick Actions */
        .case-actions {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        /* Search and Filters */
        .search-filters {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
        }

        .filter-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

        /* Hearing Item Styles */
        .hearing-item {
            background: white;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .hearing-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .hearing-item.past {
            opacity: 0.7;
            border-left-color: #999;
        }

        .hearing-item.urgent {
            border-left-color: #ff4d4f;
            background: #fff2f0;
        }

        .hearing-item.today {
            border-left-color: #f0c14b;
            background: #fff7e6;
        }

        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .filter-tab {
            padding: 0.75rem 1.5rem;
            background: #f8f9fa;
            border: 2px solid transparent;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #666;
            font-weight: 600;
        }

        .filter-tab:hover {
            background: #e9ecef;
            color: #002147;
        }

        .filter-tab.active {
            background: #002147;
            color: white;
            border-color: #f0c14b;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #ccc;
        }

        /* Modal Styles */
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

        /* Responsive Design */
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

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filter-row {
                grid-template-columns: 1fr;
            }

            .data-table {
                font-size: 0.9rem;
            }

            .case-actions {
                flex-direction: column;
            }

            .action-buttons {
                flex-direction: column;
            }

            .modal-content {
                width: 95%;
                margin: 10% auto;
            }
        }

        @media (max-width: 480px) {
            .welcome-section h1 {
                font-size: 1.8rem;
            }

            .card-body {
                padding: 1rem;
            }

            .btn {
                padding: 0.6rem 1.2rem;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Judge Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="hearings.php" class="nav-link active"><i class="fas fa-calendar-alt"></i> Hearings</a>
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
            <h1><i class="fas fa-calendar-alt"></i> Hearings Management</h1>
            <p>Schedule and manage court hearings for your cases</p>
        </section>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Grid -->
        <div class="stats-grid">
            <?php
            // Calculate statistics
            $total_hearings = count($hearings);
            $upcoming_hearings = count(array_filter($hearings, function($h) use ($current_date) {
                return $h['hearing_date'] >= $current_date;
            }));
            $past_hearings = $total_hearings - $upcoming_hearings;
            $today_hearings = count(array_filter($hearings, function($h) {
                return date('Y-m-d') === date('Y-m-d', strtotime($h['hearing_date']));
            }));
            ?>
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <div class="stat-number"><?php echo $total_hearings; ?></div>
                <div>Total Hearings</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-clock"></i>
                <div class="stat-number"><?php echo $upcoming_hearings; ?></div>
                <div>Upcoming</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-history"></i>
                <div class="stat-number"><?php echo $past_hearings; ?></div>
                <div>Past Hearings</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-calendar-day"></i>
                <div class="stat-number"><?php echo $today_hearings; ?></div>
                <div>Today</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="case-actions">
            <button onclick="openAddHearingModal()" class="btn">
                <i class="fas fa-calendar-plus"></i> Schedule New Hearing
            </button>
            <a href="cases.php" class="btn">
                <i class="fas fa-gavel"></i> View All Cases
            </a>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?status=upcoming" class="filter-tab <?php echo $status_filter === 'upcoming' ? 'active' : ''; ?>">
                <i class="fas fa-clock"></i> Upcoming Hearings
            </a>
            <a href="?status=past" class="filter-tab <?php echo $status_filter === 'past' ? 'active' : ''; ?>">
                <i class="fas fa-history"></i> Past Hearings
            </a>
            <a href="?status=all" class="filter-tab <?php echo $status_filter === 'all' ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> All Hearings
            </a>
        </div>

        <!-- Search and Filters -->
        <div class="search-filters">
            <form method="GET" action="">
                <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label">Filter by Case</label>
                        <select name="case_id" class="form-control">
                            <option value="">All Cases</option>
                            <?php foreach ($judge_cases as $case): ?>
                                <option value="<?php echo $case['id']; ?>" <?php echo $case_filter == $case['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($case['case_number'] . ' - ' . $case['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date From</label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date To</label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="hearings.php" class="btn" style="margin-left: 0.5rem;">
                            <i class="fas fa-refresh"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Hearings List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> Hearings (<?php echo count($hearings); ?>)</h2>
            </div>
            <div class="card-body">
                <?php if (count($hearings) > 0): ?>
                    <?php foreach ($hearings as $hearing): 
                        $is_past = $hearing['hearing_date'] < $current_date;
                        $is_today = date('Y-m-d') === date('Y-m-d', strtotime($hearing['hearing_date']));
                        $is_urgent = !$is_past && (strtotime($hearing['hearing_date']) - time()) < (24 * 60 * 60); // Within 24 hours
                    ?>
                        <div class="hearing-item <?php echo $is_past ? 'past' : ''; ?> <?php echo $is_urgent ? 'urgent' : ''; ?> <?php echo $is_today ? 'today' : ''; ?>">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem;">
                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 0.5rem; flex-wrap: wrap;">
                                        <h3 style="margin: 0; color: #002147;">
                                            <?php echo htmlspecialchars($hearing['case_number']); ?>
                                        </h3>
                                        <span class="status-badge status-<?php echo $hearing['case_status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $hearing['case_status'])); ?>
                                        </span>
                                        <?php if ($is_today): ?>
                                            <span style="background: #f0c14b; color: #002147; padding: 0.25rem 0.75rem; border-radius: 15px; font-size: 0.8rem; font-weight: bold;">
                                                <i class="fas fa-calendar-day"></i> TODAY
                                            </span>
                                        <?php elseif ($is_urgent): ?>
                                            <span style="background: #ff4d4f; color: white; padding: 0.25rem 0.75rem; border-radius: 15px; font-size: 0.8rem; font-weight: bold;">
                                                <i class="fas fa-exclamation-circle"></i> URGENT
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display: grid; grid-template-columns: auto 1fr; gap: 0.5rem 1rem; margin-bottom: 1rem;">
                                        <strong>Case:</strong>
                                        <span><?php echo htmlspecialchars($hearing['case_title']); ?></span>
                                        
                                        <strong>Date & Time:</strong>
                                        <span><?php echo date('F j, Y g:i A', strtotime($hearing['hearing_date'])); ?></span>
                                        
                                        <strong>Purpose:</strong>
                                        <span><?php echo htmlspecialchars($hearing['purpose']); ?></span>
                                        
                                        <strong>Location:</strong>
                                        <span><?php echo htmlspecialchars($hearing['location']); ?></span>
                                    </div>
                                    
                                    <?php if ($hearing['notes']): ?>
                                        <div style="background: #f8f9fa; padding: 1rem; border-radius: 6px; margin-bottom: 1rem;">
                                            <strong>Notes:</strong> 
                                            <div style="margin-top: 0.5rem;"><?php echo nl2br(htmlspecialchars($hearing['notes'])); ?></div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div style="color: #666; font-size: 0.9rem; padding: 0.75rem; background: #f8f9fa; border-radius: 6px;">
                                        <strong>Parties:</strong> 
                                        <?php echo htmlspecialchars($hearing['plaintiff_first'] . ' ' . $hearing['plaintiff_last']); ?> 
                                        <span style="color: #999; margin: 0 0.5rem;">vs</span>
                                        <?php echo htmlspecialchars($hearing['defendant_first'] . ' ' . $hearing['defendant_last']); ?>
                                    </div>
                                </div>
                                <div class="action-buttons">
                                    <a href="case_details.php?id=<?php echo $hearing['case_id']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i> Case
                                    </a>
                                    <?php if (!$is_past): ?>
                                        <button onclick="openEditHearingModal(<?php echo $hearing['id']; ?>)" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <button onclick="openDeleteHearingModal(<?php echo $hearing['id']; ?>)" class="btn btn-sm btn-danger">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No Hearings Found</h3>
                        <p><?php echo (!empty($case_filter) || !empty($date_from) || !empty($date_to)) ? 'Try changing your filters.' : 'No hearings scheduled.'; ?></p>
                        <button onclick="openAddHearingModal()" class="btn" style="margin-top: 1rem;">
                            <i class="fas fa-calendar-plus"></i> Schedule Your First Hearing
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add Hearing Modal -->
    <div id="addHearingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-plus"></i> Schedule New Hearing</h3>
                <button class="close-modal" onclick="closeModal('addHearingModal')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Select Case *</label>
                        <select name="case_id" class="form-control" required>
                            <option value="">Choose a case...</option>
                            <?php foreach ($judge_cases as $case): ?>
                                <option value="<?php echo $case['id']; ?>">
                                    <?php echo htmlspecialchars($case['case_number'] . ' - ' . $case['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hearing Date & Time *</label>
                        <input type="datetime-local" name="hearing_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Purpose *</label>
                        <input type="text" name="purpose" class="form-control" placeholder="e.g., Preliminary Hearing, Trial" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Location *</label>
                        <input type="text" name="location" class="form-control" placeholder="Courtroom or virtual meeting link" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" placeholder="Additional notes about the hearing" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('addHearingModal')">Cancel</button>
                    <button type="submit" name="add_hearing" class="btn btn-success">Schedule Hearing</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Hearing Modal -->
    <div id="editHearingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Hearing</h3>
                <button class="close-modal" onclick="closeModal('editHearingModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="hearing_id" id="editHearingId">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Hearing Date & Time *</label>
                        <input type="datetime-local" name="hearing_date" id="editHearingDate" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Purpose *</label>
                        <input type="text" name="purpose" id="editHearingPurpose" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Location *</label>
                        <input type="text" name="location" id="editHearingLocation" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" id="editHearingNotes" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('editHearingModal')">Cancel</button>
                    <button type="submit" name="update_hearing" class="btn btn-success">Update Hearing</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Hearing Modal -->
    <div id="deleteHearingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-trash"></i> Delete Hearing</h3>
                <button class="close-modal" onclick="closeModal('deleteHearingModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="hearing_id" id="deleteHearingId">
                <div class="modal-body">
                    <p>Are you sure you want to delete this hearing? This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('deleteHearingModal')">Cancel</button>
                    <button type="submit" name="delete_hearing" class="btn btn-danger">Delete Hearing</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddHearingModal() {
            document.getElementById('addHearingModal').style.display = 'block';
            
            // Set default hearing date to tomorrow at 10 AM
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(10, 0, 0, 0);
            
            document.querySelector('input[name="hearing_date"]').value = tomorrow.toISOString().slice(0, 16);
        }

        function openEditHearingModal(hearingId) {
            // In a real application, you would fetch the hearing data via AJAX
            // For now, we'll use a simple approach - you can enhance this later
            document.getElementById('editHearingId').value = hearingId;
            document.getElementById('editHearingModal').style.display = 'block';
            
            // You would populate the form with existing data here
            // For demo purposes, we'll set some placeholder values
            document.getElementById('editHearingDate').value = new Date().toISOString().slice(0, 16);
            document.getElementById('editHearingPurpose').value = 'Hearing Purpose';
            document.getElementById('editHearingLocation').value = 'Courtroom';
        }

        function openDeleteHearingModal(hearingId) {
            document.getElementById('deleteHearingId').value = hearingId;
            document.getElementById('deleteHearingModal').style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = ['addHearingModal', 'editHearingModal', 'deleteHearingModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Auto-refresh page every 5 minutes to keep hearing statuses updated
        setTimeout(function() {
            window.location.reload();
        }, 300000); // 5 minutes
    </script>
</body>
</html>