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

// Get case ID from URL
$case_id = $_GET['id'] ?? 0;

if (!$case_id) {
    header("Location: cases.php");
    exit;
}

// Verify this case is assigned to the current judge
$case_check_stmt = $db->prepare("
    SELECT id FROM cases WHERE id = ? AND assigned_judge_id = ?
");
$case_check_stmt->execute([$case_id, $user_id]);
$case_exists = $case_check_stmt->fetch();

if (!$case_exists) {
    header("Location: cases.php?error=unauthorized");
    exit;
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_status'])) {
        try {
            $stmt = $db->prepare("UPDATE cases SET status = ? WHERE id = ?");
            $stmt->execute([$_POST['status'], $case_id]);
            
            $auth->logActivity($user_id, 'CASE_STATUS_CHANGED', 
                "Case status changed to {$_POST['status']} for case ID: {$case_id}");
            
            $message = "Case status updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating case status: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['add_hearing'])) {
        try {
            $stmt = $db->prepare("
                INSERT INTO hearings (case_id, hearing_date, purpose, location, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $case_id,
                $_POST['hearing_date'],
                $_POST['purpose'],
                $_POST['location'],
                $_POST['notes'],
                $user_id
            ]);
            
            $auth->logActivity($user_id, 'HEARING_SCHEDULED', 
                "Hearing scheduled for case ID: {$case_id}");
            
            $message = "Hearing scheduled successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error scheduling hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['add_note'])) {
        try {
            $stmt = $db->prepare("
                INSERT INTO case_notes (case_id, note_content, created_by, is_judge_note)
                VALUES (?, ?, ?, 1)
            ");
            
            $stmt->execute([
                $case_id,
                $_POST['note_content'],
                $user_id
            ]);
            
            $auth->logActivity($user_id, 'CASE_NOTE_ADDED', 
                "Note added to case ID: {$case_id}");
            
            $message = "Note added successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error adding note: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['update_priority'])) {
        try {
            $stmt = $db->prepare("UPDATE cases SET priority = ? WHERE id = ?");
            $stmt->execute([$_POST['priority'], $case_id]);
            
            $auth->logActivity($user_id, 'CASE_PRIORITY_CHANGED', 
                "Case priority changed to {$_POST['priority']} for case ID: {$case_id}");
            
            $message = "Case priority updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating priority: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get case details
$case_stmt = $db->prepare("
    SELECT c.*, 
           co.name as court_name, co.court_code,
           j.first_name as judge_first, j.last_name as judge_last,
           cl.first_name as clerk_first, cl.last_name as clerk_last,
           pl.first_name as plaintiff_lawyer_first, pl.last_name as plaintiff_lawyer_last,
           dl.first_name as defendant_lawyer_first, dl.last_name as defendant_lawyer_last
    FROM cases c
    LEFT JOIN courts co ON c.court_id = co.id
    LEFT JOIN users j ON c.assigned_judge_id = j.id
    LEFT JOIN users cl ON c.assigned_clerk_id = cl.id
    LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
    LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
    WHERE c.id = ?
");
$case_stmt->execute([$case_id]);
$case = $case_stmt->fetch(PDO::FETCH_ASSOC);

if (!$case) {
    header("Location: cases.php?error=not_found");
    exit;
}

// Get case hearings
$hearings_stmt = $db->prepare("
    SELECT h.*, u.first_name, u.last_name 
    FROM hearings h
    LEFT JOIN users u ON h.created_by = u.id
    WHERE h.case_id = ?
    ORDER BY h.hearing_date ASC
");
$hearings_stmt->execute([$case_id]);
$hearings = $hearings_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get case notes (including judge notes)
$notes_stmt = $db->prepare("
    SELECT cn.*, u.first_name, u.last_name, u.role
    FROM case_notes cn
    LEFT JOIN users u ON cn.created_by = u.id
    WHERE cn.case_id = ?
    ORDER BY cn.created_at DESC
");
$notes_stmt->execute([$case_id]);
$notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get case documents
$documents_stmt = $db->prepare("
    SELECT d.*, u.first_name, u.last_name
    FROM documents d
    LEFT JOIN users u ON d.uploaded_by = u.id
    WHERE d.case_id = ?
    ORDER BY d.uploaded_at DESC
");
$documents_stmt->execute([$case_id]);
$documents = $documents_stmt->fetchAll(PDO::FETCH_ASSOC);?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Case Details - Judge</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>

        /* Reuse styles from previous judge pages with additions */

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
        .case-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
        }

        .case-actions {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        @media (max-width: 768px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
        }

        .info-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            padding: 1.5rem;
        }

        .info-card h3 {
            color: #002147;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #f0c14b;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-item {
            margin-bottom: 1rem;
            display: flex;
            justify-content: between;
        }

        .info-label {
            font-weight: 600;
            color: #002147;
            min-width: 150px;
        }

        .info-value {
            flex: 1;
        }

        .tab-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .tab-header {
            display: flex;
            background: #f8f9fa;
            border-bottom: 1px solid #eaeaea;
        }

        .tab-button {
            padding: 1rem 2rem;
            background: none;
            border: none;
            cursor: pointer;
            font-weight: 600;
            color: #666;
            transition: all 0.3s ease;
            border-bottom: 3px solid transparent;
        }

        .tab-button.active {
            color: #002147;
            border-bottom-color: #f0c14b;
            background: white;
        }

        .tab-content {
            padding: 2rem;
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .hearing-item, .note-item, .document-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
        }

        .note-judge {
            border-left-color: #f0c14b;
            background: #fff7e6;
        }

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

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #002147;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .status-badge, .priority-badge {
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

        .priority-high { background: #fff2f0; color: #ff4d4f; }
        .priority-medium { background: #fff7e6; color: #fa8c16; }
        .priority-low { background: #f6ffed; color: #52c41a; }
        .priority-urgent { background: #f5222d; color: white; }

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
                <a href="decisions.php" class="nav-link"><i class="fas fa-file-contract"></i> Decisions</a>
            </div>
            <span>Welcome, Judge <?php echo htmlspecialchars($judge_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Case Header -->
        <div class="case-header">
            <div style="display: flex; justify-content: between; align-items: start;">
                <div>
                    <h1><i class="fas fa-gavel"></i> <?php echo htmlspecialchars($case['case_number']); ?></h1>
                    <p><?php echo htmlspecialchars($case['title']); ?></p>
                </div>
                <div style="text-align: right;">
                    <div class="status-badge status-<?php echo $case['status']; ?>" style="font-size: 1.1rem;">
                        <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                    </div>
                    <div class="priority-badge priority-<?php echo $case['priority']; ?>" style="margin-top: 0.5rem;">
                        <?php echo ucfirst($case['priority']); ?> Priority
                    </div>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="case-actions">
            <button onclick="showTab('status-tab')" class="btn">
                <i class="fas fa-sync"></i> Update Status
            </button>
            <button onclick="showTab('hearing-tab')" class="btn">
                <i class="fas fa-calendar-plus"></i> Schedule Hearing
            </button>
            <button onclick="showTab('notes-tab')" class="btn">
                <i class="fas fa-sticky-note"></i> Add Note
            </button>
            <button onclick="showTab('priority-tab')" class="btn">
                <i class="fas fa-exclamation-circle"></i> Change Priority
            </button>
            <a href="hearings.php?case_id=<?php echo $case_id; ?>" class="btn">
                <i class="fas fa-calendar-alt"></i> View All Hearings
            </a>
        </div>

        <!-- Case Information Grid -->
        <div class="info-grid">
            <!-- Case Details -->
            <div class="info-card">
                <h3><i class="fas fa-info-circle"></i> Case Details</h3>
                <div class="info-item">
                    <span class="info-label">Case Type:</span>
                    <span class="info-value"><?php echo ucfirst($case['case_type']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Court:</span>
                    <span class="info-value"><?php echo htmlspecialchars($case['court_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Filing Date:</span>
                    <span class="info-value"><?php echo date('F j, Y', strtotime($case['filing_date'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Filing Fee:</span>
                    <span class="info-value">ZMW <?php echo number_format($case['filing_fee'], 2); ?></span>
                </div>
            </div>

            <!-- Parties Information -->
            <div class="info-card">
                <h3><i class="fas fa-users"></i> Parties Involved</h3>
                <div class="info-item">
                    <span class="info-label">Plaintiff:</span>
                    <span class="info-value"><?php echo htmlspecialchars($case['plaintiff_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Plaintiff Lawyer:</span>
                    <span class="info-value">
                        <?php if ($case['plaintiff_lawyer_first']): ?>
                            <?php echo htmlspecialchars($case['plaintiff_lawyer_first'] . ' ' . $case['plaintiff_lawyer_last']); ?>
                        <?php else: ?>
                            <em>Not assigned</em>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Defendant:</span>
                    <span class="info-value"><?php echo htmlspecialchars($case['defendant_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Defendant Lawyer:</span>
                    <span class="info-value">
                        <?php if ($case['defendant_lawyer_first']): ?>
                            <?php echo htmlspecialchars($case['defendant_lawyer_first'] . ' ' . $case['defendant_lawyer_last']); ?>
                        <?php else: ?>
                            <em>Not assigned</em>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <!-- Assignment Information -->
            <div class="info-card">
                <h3><i class="fas fa-user-tie"></i> Assignment</h3>
                <div class="info-item">
                    <span class="info-label">Assigned Judge:</span>
                    <span class="info-value">
                        <?php echo htmlspecialchars($case['judge_first'] . ' ' . $case['judge_last']); ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Court Clerk:</span>
                    <span class="info-value">
                        <?php if ($case['clerk_first']): ?>
                            <?php echo htmlspecialchars($case['clerk_first'] . ' ' . $case['clerk_last']); ?>
                        <?php else: ?>
                            <em>Not assigned</em>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <!-- Case Description -->
            <div class="info-card">
                <h3><i class="fas fa-file-alt"></i> Case Description</h3>
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; min-height: 100px;">
                    <?php echo nl2br(htmlspecialchars($case['description'] ?: 'No description provided.')); ?>
                </div>
            </div>
        </div>

        <!-- Tabbed Interface -->
        <div class="tab-container">
            <div class="tab-header">
                <button class="tab-button active" onclick="showTab('actions-tab')">Quick Actions</button>
                <button class="tab-button" onclick="showTab('hearings-tab')">Hearings (<?php echo count($hearings); ?>)</button>
                <button class="tab-button" onclick="showTab('notes-tab-content')">Notes (<?php echo count($notes); ?>)</button>
                <button class="tab-button" onclick="showTab('documents-tab')">Documents (<?php echo count($documents); ?>)</button>
            </div>

            <!-- Quick Actions Tab -->
            <div id="actions-tab" class="tab-content active">
                <div class="form-row">
                    <!-- Update Status Form -->
                    <div class="info-card">
                        <h3><i class="fas fa-sync"></i> Update Case Status</h3>
                        <form method="POST">
                            <div class="form-group">
                                <select name="status" class="form-control" required>
                                    <option value="filed" <?php echo $case['status'] === 'filed' ? 'selected' : ''; ?>>Filed</option>
                                    <option value="under_review" <?php echo $case['status'] === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                                    <option value="scheduled" <?php echo $case['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                    <option value="in_progress" <?php echo $case['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="adjourned" <?php echo $case['status'] === 'adjourned' ? 'selected' : ''; ?>>Adjourned</option>
                                    <option value="decided" <?php echo $case['status'] === 'decided' ? 'selected' : ''; ?>>Decided</option>
                                </select>
                            </div>
                            <button type="submit" name="update_status" class="btn" style="width: 100%;">
                                <i class="fas fa-save"></i> Update Status
                            </button>
                        </form>
                    </div>

                    <!-- Schedule Hearing Form -->
                    <div class="info-card">
                        <h3><i class="fas fa-calendar-plus"></i> Schedule Hearing</h3>
                        <form method="POST">
                            <div class="form-group">
                                <label class="form-label">Hearing Date & Time</label>
                                <input type="datetime-local" name="hearing_date" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Purpose</label>
                                <input type="text" name="purpose" class="form-control" placeholder="e.g., Preliminary Hearing" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Location</label>
                                <input type="text" name="location" class="form-control" placeholder="Courtroom or virtual link" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" placeholder="Additional notes..."></textarea>
                            </div>
                            <button type="submit" name="add_hearing" class="btn" style="width: 100%;">
                                <i class="fas fa-calendar-check"></i> Schedule Hearing
                            </button>
                        </form>
                    </div>
                </div>

                <div class="form-row">
                    <!-- Add Note Form -->
                    <div class="info-card">
                        <h3><i class="fas fa-sticky-note"></i> Add Case Note</h3>
                        <form method="POST">
                            <div class="form-group">
                                <textarea name="note_content" class="form-control" 
                                          placeholder="Enter your notes about this case..." required></textarea>
                            </div>
                            <button type="submit" name="add_note" class="btn" style="width: 100%;">
                                <i class="fas fa-plus-circle"></i> Add Note
                            </button>
                        </form>
                    </div>

                    <!-- Update Priority Form -->
                    <div class="info-card">
                        <h3><i class="fas fa-exclamation-circle"></i> Change Priority</h3>
                        <form method="POST">
                            <div class="form-group">
                                <select name="priority" class="form-control" required>
                                    <option value="low" <?php echo $case['priority'] === 'low' ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo $case['priority'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo $case['priority'] === 'high' ? 'selected' : ''; ?>>High</option>
                                    <option value="urgent" <?php echo $case['priority'] === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                </select>
                            </div>
                            <button type="submit" name="update_priority" class="btn" style="width: 100%;">
                                <i class="fas fa-save"></i> Update Priority
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Hearings Tab -->
            <div id="hearings-tab" class="tab-content">
                <h3><i class="fas fa-calendar-alt"></i> Case Hearings</h3>
                <?php if (count($hearings) > 0): ?>
                    <?php foreach ($hearings as $hearing): ?>
                        <div class="hearing-item">
                            <div style="display: flex; justify-content: between; margin-bottom: 0.5rem;">
                                <strong><?php echo date('F j, Y g:i A', strtotime($hearing['hearing_date'])); ?></strong>
                                <span style="color: #666;">Scheduled by: <?php echo htmlspecialchars($hearing['first_name'] . ' ' . $hearing['last_name']); ?></span>
                            </div>
                            <div><strong>Purpose:</strong> <?php echo htmlspecialchars($hearing['purpose']); ?></div>
                            <div><strong>Location:</strong> <?php echo htmlspecialchars($hearing['location']); ?></div>
                            <?php if ($hearing['notes']): ?>
                                <div><strong>Notes:</strong> <?php echo nl2br(htmlspecialchars($hearing['notes'])); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No Hearings Scheduled</h3>
                        <p>No hearings have been scheduled for this case yet.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Notes Tab -->
            <div id="notes-tab-content" class="tab-content">
                <h3><i class="fas fa-sticky-note"></i> Case Notes</h3>
                <?php if (count($notes) > 0): ?>
                    <?php foreach ($notes as $note): ?>
                        <div class="note-item <?php echo $note['is_judge_note'] ? 'note-judge' : ''; ?>">
                            <div style="display: flex; justify-content: between; margin-bottom: 0.5rem;">
                                <strong>
                                    <?php echo htmlspecialchars($note['first_name'] . ' ' . $note['last_name']); ?>
                                    <?php if ($note['is_judge_note']): ?>
                                        <span style="color: #f0c14b;">(Judge)</span>
                                    <?php else: ?>
                                        <span style="color: #666;">(<?php echo ucfirst($note['role']); ?>)</span>
                                    <?php endif; ?>
                                </strong>
                                <span style="color: #666;"><?php echo date('M j, Y g:i A', strtotime($note['created_at'])); ?></span>
                            </div>
                            <div><?php echo nl2br(htmlspecialchars($note['note_content'])); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-sticky-note"></i>
                        <h3>No Case Notes</h3>
                        <p>No notes have been added to this case yet.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Documents Tab -->
            <div id="documents-tab" class="tab-content">
                <h3><i class="fas fa-file"></i> Case Documents</h3>
                <?php if (count($documents) > 0): ?>
                    <?php foreach ($documents as $doc): ?>
                        <div class="document-item">
                            <div style="display: flex; justify-content: between; align-items: center;">
                                <div>
                                    <strong><?php echo htmlspecialchars($doc['document_name']); ?></strong>
                                    <div style="color: #666; font-size: 0.9rem;">
                                        Uploaded by: <?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>
                                        on <?php echo date('M j, Y', strtotime($doc['uploaded_at'])); ?>
                                    </div>
                                </div>
                                <a href="../assets/uploads/<?php echo $doc['file_path']; ?>" class="btn btn-sm" target="_blank">
                                    <i class="fas fa-download"></i> Download
                                </a>
                            </div>
                            <?php if ($doc['description']): ?>
                                <div style="margin-top: 0.5rem;"><?php echo nl2br(htmlspecialchars($doc['description'])); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-file"></i>
                        <h3>No Documents</h3>
                        <p>No documents have been uploaded for this case yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function showTab(tabId) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabId).classList.add('active');
            
            // Activate corresponding tab button
            event.target.classList.add('active');
        }

        // Set default values for forms
        document.addEventListener('DOMContentLoaded', function() {
            // Set hearing date to tomorrow at 10 AM
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(10, 0, 0, 0);
            
            const hearingDateInput = document.querySelector('input[name="hearing_date"]');
            if (hearingDateInput) {
                hearingDateInput.value = tomorrow.toISOString().slice(0, 16);
            }
        });
    </script>
</body>
</html>