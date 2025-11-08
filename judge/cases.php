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

// Handle case status updates
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    try {
        $stmt = $db->prepare("UPDATE cases SET status = ? WHERE id = ? AND assigned_judge_id = ?");
        $stmt->execute([$_POST['status'], $_POST['case_id'], $user_id]);
        
        // Log the status change
        $auth->logActivity($user_id, 'CASE_STATUS_CHANGED', 
            "Case status changed to {$_POST['status']} for case ID: {$_POST['case_id']}");
        
        $message = "Case status updated successfully!";
        $message_type = 'success';
        
    } catch (Exception $e) {
        $message = "Error updating case status: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Build query for cases assigned to this judge
$cases_query = "
    SELECT c.*, co.name as court_name, 
           pl.first_name as plaintiff_lawyer_first, pl.last_name as plaintiff_lawyer_last,
           dl.first_name as defendant_lawyer_first, dl.last_name as defendant_lawyer_last
    FROM cases c 
    LEFT JOIN courts co ON c.court_id = co.id
    LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
    LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
    WHERE c.assigned_judge_id = ?
";

$params = [$user_id];

if (!empty($status_filter)) {
    $cases_query .= " AND c.status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $cases_query .= " AND (c.case_number LIKE ? OR c.title LIKE ? OR c.plaintiff_name LIKE ? OR c.defendant_name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
}

$cases_query .= " ORDER BY c.created_at DESC";

$stmt = $db->prepare($cases_query);
$stmt->execute($params);
$cases = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cases - Judge</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse styles from dashboard with additions */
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
        .search-filters {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
        }

        .filter-row {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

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
            max-width: 500px;
            box-shadow: 0 10px 50px rgba(0,0,0,0.3);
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

        .modal-body {
            padding: 2rem;
        }

        .modal-footer {
            padding: 1rem 2rem;
            background: #f8f9fa;
            border-radius: 0 0 12px 12px;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Judge Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="cases.php" class="nav-link active"><i class="fas fa-gavel"></i> My Cases</a>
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
        <div class="welcome-section">
            <h1><i class="fas fa-gavel"></i> My Cases</h1>
            <p>Manage cases assigned to you</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>" style="background: <?php echo $message_type === 'success' ? '#f6ffed' : '#fff2f0'; ?>; color: <?php echo $message_type === 'success' ? '#52c41a' : '#ff4d4f'; ?>; padding: 1rem; border-radius: 8px; margin-bottom: 2rem; border-left: 4px solid <?php echo $message_type === 'success' ? '#52c41a' : '#ff4d4f'; ?>;">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Search and Filters -->
        <div class="search-filters">
            <form method="GET" action="">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label">Search Cases</label>
                        <input type="text" name="search" class="form-control" 
                               placeholder="Search by case number, title, or party names..." 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status Filter</label>
                        <select name="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="filed" <?php echo $status_filter === 'filed' ? 'selected' : ''; ?>>Filed</option>
                            <option value="under_review" <?php echo $status_filter === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                            <option value="scheduled" <?php echo $status_filter === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="in_progress" <?php echo $status_filter === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="adjourned" <?php echo $status_filter === 'adjourned' ? 'selected' : ''; ?>>Adjourned</option>
                            <option value="decided" <?php echo $status_filter === 'decided' ? 'selected' : ''; ?>>Decided</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn">
                            <i class="fas fa-search"></i> Search
                        </button>
                        <a href="cases.php" class="btn" style="margin-left: 0.5rem;">
                            <i class="fas fa-refresh"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Cases List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> Assigned Cases (<?php echo count($cases); ?>)</h2>
            </div>
            <div class="card-body">
                <?php if (count($cases) > 0): ?>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Case Number</th>
                                    <th>Title</th>
                                    <th>Parties</th>
                                    <th>Court</th>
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
                                        <td>
                                            <small>
                                                <strong>P:</strong> <?php echo htmlspecialchars($case['plaintiff_name']); ?><br>
                                                <strong>D:</strong> <?php echo htmlspecialchars($case['defendant_name']); ?>
                                            </small>
                                        </td>
                                        <td><?php echo htmlspecialchars($case['court_name']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $case['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="priority-badge priority-<?php echo $case['priority']; ?>">
                                                <?php echo ucfirst($case['priority']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($case['filing_date'])); ?></td>
                                        <td>
                                            <div class="action-buttons" style="display: flex; gap: 0.5rem;">
                                                <a href="case_details.php?id=<?php echo $case['id']; ?>" class="btn btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <button onclick="openUpdateStatusModal(<?php echo $case['id']; ?>, '<?php echo $case['status']; ?>')" class="btn btn-sm" style="background: #fa8c16;">
                                                    <i class="fas fa-sync"></i> Status
                                                </button>
                                                <a href="hearings.php?case_id=<?php echo $case['id']; ?>" class="btn btn-sm" style="background: #1890ff;">
                                                    <i class="fas fa-calendar-plus"></i> Hearing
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
                        <p><?php echo (!empty($search) || !empty($status_filter)) ? 'Try changing your search filters.' : 'No cases are currently assigned to you.'; ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div id="updateStatusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-sync"></i> Update Case Status</h3>
                <button class="close-modal" onclick="closeModal('updateStatusModal')">&times;</button>
            </div>
            <form method="POST" id="updateStatusForm">
                <div class="modal-body">
                    <input type="hidden" name="case_id" id="statusCaseId">
                    <div class="form-group">
                        <label class="form-label">Select Status</label>
                        <select name="status" class="form-control" required>
                            <option value="filed">Filed</option>
                            <option value="under_review">Under Review</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="in_progress">In Progress</option>
                            <option value="adjourned">Adjourned</option>
                            <option value="decided">Decided</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('updateStatusModal')">Cancel</button>
                    <button type="submit" name="update_status" class="btn" style="background: #52c41a;">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openUpdateStatusModal(caseId, currentStatus) {
            document.getElementById('statusCaseId').value = caseId;
            document.getElementById('updateStatusModal').style.display = 'block';
            
            // Set current status in dropdown
            const statusSelect = document.querySelector('select[name="status"]');
            statusSelect.value = currentStatus;
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('updateStatusModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>