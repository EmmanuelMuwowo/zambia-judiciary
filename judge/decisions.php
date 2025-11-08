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

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['record_decision'])) {
        try {
            $db->beginTransaction();

            // Update case status to decided
            $update_case_stmt = $db->prepare("
                UPDATE cases 
                SET status = 'decided', updated_at = NOW()
                WHERE id = ? AND assigned_judge_id = ?
            ");
            $update_case_stmt->execute([$_POST['case_id'], $user_id]);

            // Insert decision record
            $decision_stmt = $db->prepare("
                INSERT INTO case_decisions (
                    case_id, decision_type, ruling_summary, detailed_ruling,
                    decision_date, effective_date, penalties_awarded, costs_awarded,
                    created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $decision_date = $_POST['decision_date'] ?: date('Y-m-d');
            $effective_date = $_POST['effective_date'] ?: $decision_date;
            
            $decision_stmt->execute([
                $_POST['case_id'],
                $_POST['decision_type'],
                $_POST['ruling_summary'],
                $_POST['detailed_ruling'],
                $decision_date,
                $effective_date,
                $_POST['penalties_awarded'] ?: null,
                $_POST['costs_awarded'] ?: null,
                $user_id
            ]);

            $decision_id = $db->lastInsertId();
            
            // Log the activity
            $auth->logActivity($user_id, 'DECISION_RECORDED', 
                "Decision recorded for case ID: {$_POST['case_id']}");
            
            $db->commit();
            
            $message = "Decision recorded successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $db->rollBack();
            $message = "Error recording decision: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['update_decision'])) {
        try {
            $stmt = $db->prepare("
                UPDATE case_decisions 
                SET decision_type = ?, ruling_summary = ?, detailed_ruling = ?,
                    decision_date = ?, effective_date = ?, penalties_awarded = ?,
                    costs_awarded = ?, updated_at = NOW()
                WHERE id = ? AND created_by = ?
            ");
            
            $stmt->execute([
                $_POST['decision_type'],
                $_POST['ruling_summary'],
                $_POST['detailed_ruling'],
                $_POST['decision_date'],
                $_POST['effective_date'],
                $_POST['penalties_awarded'] ?: null,
                $_POST['costs_awarded'] ?: null,
                $_POST['decision_id'],
                $user_id
            ]);
            
            $auth->logActivity($user_id, 'DECISION_UPDATED', 
                "Decision updated: ID {$_POST['decision_id']}");
            
            $message = "Decision updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating decision: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get cases ready for decision (assigned to judge and in progress/scheduled)
$ready_cases_stmt = $db->prepare("
    SELECT c.*, co.name as court_name,
           pl.first_name as plaintiff_first, pl.last_name as plaintiff_last,
           dl.first_name as defendant_first, dl.last_name as defendant_last
    FROM cases c
    LEFT JOIN courts co ON c.court_id = co.id
    LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
    LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
    WHERE c.assigned_judge_id = ? 
    AND c.status IN ('in_progress', 'scheduled', 'under_review')
    ORDER BY c.priority DESC, c.created_at DESC
");
$ready_cases_stmt->execute([$user_id]);
$ready_cases = $ready_cases_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get past decisions made by this judge
$decisions_stmt = $db->prepare("
    SELECT cd.*, c.case_number, c.title as case_title, c.case_type,
           co.name as court_name,
           pl.first_name as plaintiff_first, pl.last_name as plaintiff_last,
           dl.first_name as defendant_first, dl.last_name as defendant_last
    FROM case_decisions cd
    JOIN cases c ON cd.case_id = c.id
    LEFT JOIN courts co ON c.court_id = co.id
    LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
    LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
    WHERE cd.created_by = ?
    ORDER BY cd.decision_date DESC, cd.created_at DESC
");
$decisions_stmt->execute([$user_id]);
$decisions = $decisions_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate decision statistics
$total_decisions = count($decisions);
$current_month = date('Y-m');
$month_decisions = count(array_filter($decisions, function($d) use ($current_month) {
    return date('Y-m', strtotime($d['decision_date'])) === $current_month;
}));
$civil_decisions = count(array_filter($decisions, function($d) {
    return $d['case_type'] === 'civil';
}));
$criminal_decisions = count(array_filter($decisions, function($d) {
    return $d['case_type'] === 'criminal';
}));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Decisions Management - Judge</title>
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

        /* Content Grid */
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

        .decision-granted { background: #f6ffed; color: #52c41a; }
        .decision-dismissed { background: #fff2f0; color: #ff4d4f; }
        .decision-partial { background: #fff7e6; color: #fa8c16; }
        .decision-settled { background: #e6f7ff; color: #1890ff; }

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
            max-width: 800px;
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

        /* Decision Item */
        .decision-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
        }

        .decision-item.granted { border-left-color: #52c41a; }
        .decision-item.dismissed { border-left-color: #ff4d4f; }
        .decision-item.partial { border-left-color: #fa8c16; }
        .decision-item.settled { border-left-color: #1890ff; }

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

            .data-table {
                font-size: 0.9rem;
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
                <a href="hearings.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Hearings</a>
                <a href="decisions.php" class="nav-link active"><i class="fas fa-file-contract"></i> Decisions</a>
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
            <h1><i class="fas fa-file-contract"></i> Decisions Management</h1>
            <p>Record and manage case decisions and rulings</p>
        </section>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-gavel"></i>
                <div class="stat-number"><?php echo $total_decisions; ?></div>
                <div>Total Decisions</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-calendar-alt"></i>
                <div class="stat-number"><?php echo $month_decisions; ?></div>
                <div>This Month</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-balance-scale"></i>
                <div class="stat-number"><?php echo $civil_decisions; ?></div>
                <div>Civil Cases</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-shield-alt"></i>
                <div class="stat-number"><?php echo $criminal_decisions; ?></div>
                <div>Criminal Cases</div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="content-grid">
            <!-- Cases Ready for Decision -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-clipboard-check"></i> Cases Ready for Decision (<?php echo count($ready_cases); ?>)</h2>
                </div>
                <div class="card-body">
                    <?php if (count($ready_cases) > 0): ?>
                        <div class="table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Case Number</th>
                                        <th>Title</th>
                                        <th>Parties</th>
                                        <th>Priority</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ready_cases as $case): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($case['case_number']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($case['title']); ?></td>
                                            <td>
                                                <small>
                                                    <strong>P:</strong> <?php echo htmlspecialchars($case['plaintiff_first'] . ' ' . $case['plaintiff_last']); ?><br>
                                                    <strong>D:</strong> <?php echo htmlspecialchars($case['defendant_first'] . ' ' . $case['defendant_last']); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <span class="priority-badge priority-<?php echo $case['priority']; ?>">
                                                    <?php echo ucfirst($case['priority']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?php echo $case['status']; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a href="case_details.php?id=<?php echo $case['id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="fas fa-eye"></i> Review
                                                    </a>
                                                    <button onclick="openRecordDecisionModal(<?php echo $case['id']; ?>)" class="btn btn-sm btn-success">
                                                        <i class="fas fa-file-signature"></i> Record Decision
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-check"></i>
                            <h3>No Cases Ready for Decision</h3>
                            <p>All your assigned cases have been decided or are not yet ready for judgment.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Past Decisions -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-history"></i> Past Decisions (<?php echo count($decisions); ?>)</h2>
                </div>
                <div class="card-body">
                    <?php if (count($decisions) > 0): ?>
                        <div style="max-height: 600px; overflow-y: auto;">
                            <?php foreach ($decisions as $decision): ?>
                                <div class="decision-item <?php echo $decision['decision_type']; ?>">
                                    <div style="display: flex; justify-content: between; align-items: start; margin-bottom: 1rem;">
                                        <div>
                                            <h4 style="margin: 0 0 0.5rem 0; color: #002147;">
                                                <?php echo htmlspecialchars($decision['case_number']); ?>
                                            </h4>
                                            <p style="margin: 0; color: #666;"><?php echo htmlspecialchars($decision['case_title']); ?></p>
                                        </div>
                                        <span class="decision-badge decision-<?php echo $decision['decision_type']; ?>">
                                            <?php echo ucfirst($decision['decision_type']); ?>
                                        </span>
                                    </div>
                                    
                                    <div style="margin-bottom: 1rem;">
                                        <strong>Ruling:</strong> <?php echo htmlspecialchars($decision['ruling_summary']); ?>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; font-size: 0.9rem; color: #666;">
                                        <div>
                                            <strong>Decision Date:</strong><br>
                                            <?php echo date('M j, Y', strtotime($decision['decision_date'])); ?>
                                        </div>
                                        <div>
                                            <strong>Case Type:</strong><br>
                                            <?php echo ucfirst($decision['case_type']); ?>
                                        </div>
                                    </div>
                                    
                                    <?php if ($decision['penalties_awarded'] || $decision['costs_awarded']): ?>
                                        <div style="margin-top: 1rem; padding: 1rem; background: white; border-radius: 6px;">
                                            <strong>Awards & Penalties:</strong>
                                            <?php if ($decision['penalties_awarded']): ?>
                                                <br>Penalties: <?php echo htmlspecialchars($decision['penalties_awarded']); ?>
                                            <?php endif; ?>
                                            <?php if ($decision['costs_awarded']): ?>
                                                <br>Costs: <?php echo htmlspecialchars($decision['costs_awarded']); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                                        <button onclick="viewDecisionDetails(<?php echo $decision['id']; ?>)" class="btn btn-sm">
                                            <i class="fas fa-search"></i> View Details
                                        </button>
                                        <button onclick="openEditDecisionModal(<?php echo $decision['id']; ?>)" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-file-contract"></i>
                            <h3>No Decisions Recorded</h3>
                            <p>You haven't recorded any decisions yet. Start by recording a decision for a case.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Record Decision Modal -->
    <div id="recordDecisionModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-file-signature"></i> Record Case Decision</h3>
                <button class="close-modal" onclick="closeModal('recordDecisionModal')">&times;</button>
            </div>
            <form method="POST" id="recordDecisionForm">
                <input type="hidden" name="case_id" id="decisionCaseId">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Decision Type *</label>
                            <select name="decision_type" class="form-control" required>
                                <option value="">Select Decision Type</option>
                                <option value="granted">Granted</option>
                                <option value="dismissed">Dismissed</option>
                                <option value="partial">Partially Granted</option>
                                <option value="settled">Settled</option>
                                <option value="adjourned">Adjourned</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Decision Date *</label>
                            <input type="date" name="decision_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Effective Date</label>
                            <input type="date" name="effective_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Costs Awarded</label>
                            <input type="text" name="costs_awarded" class="form-control" placeholder="e.g., ZMW 5,000.00">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Ruling Summary *</label>
                        <textarea name="ruling_summary" class="form-control" placeholder="Brief summary of the ruling..." required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Detailed Ruling</label>
                        <textarea name="detailed_ruling" class="form-control" placeholder="Full detailed ruling and reasoning..." rows="6"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Penalties Awarded</label>
                        <textarea name="penalties_awarded" class="form-control" placeholder="Details of any penalties, sentences, or remedies awarded..." rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('recordDecisionModal')">Cancel</button>
                    <button type="submit" name="record_decision" class="btn btn-success">Record Decision</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Decision Details Modal -->
    <div id="viewDecisionModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-search"></i> Decision Details</h3>
                <button class="close-modal" onclick="closeModal('viewDecisionModal')">&times;</button>
            </div>
            <div class="modal-body" id="decisionDetailsContent">
                <!-- Decision details will be loaded here via JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" onclick="closeModal('viewDecisionModal')">Close</button>
            </div>
        </div>
    </div>

    <footer>
        <div class="footer-content">
            <p>&copy; 2025 Zambia Judiciary Management System. All rights reserved.</p>
            <p style="margin-top: 1rem; opacity: 0.8; font-size: 0.9rem;">
                Republic of Zambia - Judiciary • Secure Judge Portal
            </p>
        </div>
    </footer>

    <script>
        // Modal Functions
        function openRecordDecisionModal(caseId) {
            document.getElementById('decisionCaseId').value = caseId;
            document.getElementById('recordDecisionModal').style.display = 'block';
        }

        function viewDecisionDetails(decisionId) {
            // In a real application, you would fetch decision details via AJAX
            // For now, we'll show a placeholder
            document.getElementById('decisionDetailsContent').innerHTML = `
                <div style="text-align: center; padding: 2rem;">
                    <i class="fas fa-file-contract" style="font-size: 3rem; color: #002147; margin-bottom: 1rem;"></i>
                    <h3>Decision Details</h3>
                    <p>Full decision details would be displayed here.</p>
                    <p><small>Decision ID: ${decisionId}</small></p>
                </div>
            `;
            document.getElementById('viewDecisionModal').style.display = 'block';
        }

        function openEditDecisionModal(decisionId) {
            // In a real application, you would fetch decision data and populate a form
            alert('Edit decision functionality would open for ID: ' + decisionId);
            // You can implement similar to record decision modal but with pre-filled data
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = ['recordDecisionModal', 'viewDecisionModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const recordForm = document.getElementById('recordDecisionForm');
            if (recordForm) {
                recordForm.addEventListener('submit', function(e) {
                    const decisionType = document.querySelector('select[name="decision_type"]').value;
                    const rulingSummary = document.querySelector('textarea[name="ruling_summary"]').value;
                    
                    if (!decisionType || !rulingSummary.trim()) {
                        e.preventDefault();
                        alert('Please fill in all required fields.');
                        return false;
                    }
                });
            }
        });

        // Auto-fill effective date to match decision date if empty
        document.querySelector('input[name="decision_date"]')?.addEventListener('change', function() {
            const effectiveDateInput = document.querySelector('input[name="effective_date"]');
            if (!effectiveDateInput.value) {
                effectiveDateInput.value = this.value;
            }
        });
    </script>
</body>
</html>