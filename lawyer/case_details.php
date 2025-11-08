<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['lawyer']);

$lawyer_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get case ID from URL
$case_id = $_GET['id'] ?? 0;

if (!$case_id) {
    header('Location: cases.php');
    exit;
}

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get case details
try {
    $case_stmt = $db->prepare("
        SELECT c.*, co.name as court_name, co.court_code,
               u1.first_name as judge_first, u1.last_name as judge_last,
               u2.first_name as clerk_first, u2.last_name as clerk_last,
               pl.first_name as plaintiff_lawyer_first, pl.last_name as plaintiff_lawyer_last,
               dl.first_name as defendant_lawyer_first, dl.last_name as defendant_lawyer_last
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id 
        LEFT JOIN users u1 ON c.assigned_judge_id = u1.id
        LEFT JOIN users u2 ON c.assigned_clerk_id = u2.id
        LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
        LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
        WHERE c.id = ? AND (c.plaintiff_lawyer_id = ? OR c.defendant_lawyer_id = ?)
    ");
    $case_stmt->execute([$case_id, $user_id, $user_id]);
    $case = $case_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$case) {
        header('Location: cases.php');
        exit;
    }

    // Get case hearings
    $hearings_stmt = $db->prepare("
        SELECT * FROM hearings 
        WHERE case_id = ? 
        ORDER BY hearing_date DESC
    ");
    $hearings_stmt->execute([$case_id]);
    $hearings = $hearings_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get case documents
    $documents_stmt = $db->prepare("
        SELECT d.*, u.first_name, u.last_name 
        FROM documents d 
        LEFT JOIN users u ON d.uploaded_by = u.id
        WHERE d.case_id = ? 
        ORDER BY d.uploaded_at DESC
    ");
    $documents_stmt->execute([$case_id]);
    $documents = $documents_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get case notes (lawyer can see all notes for their case)
    $notes_stmt = $db->prepare("
        SELECT cn.*, u.first_name, u.last_name, u.role
        FROM case_notes cn 
        LEFT JOIN users u ON cn.created_by = u.id
        WHERE cn.case_id = ?
        ORDER BY cn.created_at DESC
    ");
    $notes_stmt->execute([$case_id]);
    $notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get case decisions if any
    $decisions_stmt = $db->prepare("
        SELECT * FROM case_decisions 
        WHERE case_id = ? 
        ORDER BY decision_date DESC
    ");
    $decisions_stmt->execute([$case_id]);
    $decisions = $decisions_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Error fetching case details: " . $e->getMessage());
    header('Location: cases.php');
    exit;
}

// Determine lawyer's role in this case
$lawyer_role = '';
$is_plaintiff_lawyer = false;
$is_defendant_lawyer = false;

if ($case['plaintiff_lawyer_id'] == $user_id) {
    $lawyer_role = 'Plaintiff Lawyer';
    $is_plaintiff_lawyer = true;
} elseif ($case['defendant_lawyer_id'] == $user_id) {
    $lawyer_role = 'Defendant Lawyer';
    $is_defendant_lawyer = true;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Case Details - Zambia Judiciary</title>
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

        .case-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            position: relative;
        }

        .case-header-content {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .case-title-section h1 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .case-meta {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .case-basic-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .info-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
            margin-bottom: 0.75rem;
            display: flex;
            justify-content: space-between;
        }

        .info-label {
            font-weight: 600;
            color: #666;
        }

        .tab-navigation {
            display: flex;
            background: white;
            border-radius: 8px 8px 0 0;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            flex-wrap: wrap;
        }

        .tab-button {
            padding: 1rem 1.5rem;
            background: #f8f9fa;
            border: none;
            cursor: pointer;
            font-weight: 600;
            color: #666;
            transition: all 0.3s ease;
            text-align: center;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .tab-button.active {
            background: #002147;
            color: white;
        }

        .tab-content {
            display: none;
            background: white;
            padding: 2rem;
            border-radius: 0 0 8px 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }

        .tab-content.active {
            display: block;
        }

        .timeline {
            position: relative;
            padding-left: 2rem;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 2rem;
            padding-left: 2rem;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -8px;
            top: 0;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #f0c14b;
            border: 3px solid #002147;
        }

        .timeline-item::after {
            content: '';
            position: absolute;
            left: 0;
            top: 16px;
            bottom: -2rem;
            width: 2px;
            background: #e0e0e0;
        }

        .timeline-item:last-child::after {
            display: none;
        }

        .document-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
        }

        .document-item:hover {
            border-color: #002147;
            box-shadow: 0 2px 8px rgba(0,33,71,0.1);
        }

        .document-info {
            flex: 1;
        }

        .document-meta {
            font-size: 0.85rem;
            color: #666;
            margin-top: 0.5rem;
        }

        .note-item {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
        }

        .note-meta {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 0.5rem;
            display: flex;
            justify-content: space-between;
        }

        .note-author {
            font-weight: 600;
            color: #002147;
        }

        .decision-item {
            background: #f0f9ff;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            border-left: 4px solid #52c41a;
        }

        .decision-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .decision-type {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 0.85rem;
        }

        .decision-granted { background: #f6ffed; color: #52c41a; }
        .decision-dismissed { background: #fff2f0; color: #ff4d4f; }
        .decision-partial { background: #fff7e6; color: #fa8c16; }
        .decision-settled { background: #f6ffed; color: #52c41a; }
        .decision-adjourned { background: #fff7e6; color: #fa8c16; }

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

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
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

        .role-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: bold;
        }

        .role-plaintiff { background: #e6f7ff; color: #1890ff; }
        .role-defendant { background: #fff7e6; color: #fa8c16; }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: #ccc;
        }

        .hearing-status {
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: bold;
        }

        .hearing-upcoming { background: #e6f7ff; color: #1890ff; }
        .hearing-completed { background: #f6ffed; color: #52c41a; }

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

            .case-header-content {
                flex-direction: column;
                gap: 1rem;
            }

            .case-basic-info {
                grid-template-columns: 1fr;
            }

            .tab-navigation {
                flex-direction: column;
            }

            .tab-button {
                justify-content: center;
            }

            .info-item {
                flex-direction: column;
                gap: 0.25rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Lawyer Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="hearings.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Hearings</a>
                <a href="documents.php" class="nav-link"><i class="fas fa-file-contract"></i> Documents</a>
                <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
            </div>
            <span>Welcome, Adv. <?php echo htmlspecialchars($lawyer_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Case Header -->
        <div class="case-header">
            <div class="case-header-content">
                <div class="case-title-section">
                    <h1><i class="fas fa-gavel"></i> <?php echo htmlspecialchars($case['case_number']); ?></h1>
                    <p style="font-size: 1.2rem; opacity: 0.9;"><?php echo htmlspecialchars($case['title']); ?></p>
                    <div class="case-meta">
                        <span class="status-badge status-<?php echo $case['status']; ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                        </span>
                        <span class="priority-badge priority-<?php echo $case['priority']; ?>">
                            <?php echo ucfirst($case['priority']); ?> Priority
                        </span>
                        <span class="role-badge role-<?php echo strtolower(str_replace(' ', '_', $lawyer_role)); ?>">
                            <?php echo $lawyer_role; ?>
                        </span>
                    </div>
                </div>
                <div>
                    <a href="cases.php" class="btn" style="background: rgba(255,255,255,0.2);">
                        <i class="fas fa-arrow-left"></i> Back to Cases
                    </a>
                </div>
            </div>
        </div>

        <!-- Basic Information Cards -->
        <div class="case-basic-info">
            <div class="info-card">
                <h3><i class="fas fa-info-circle"></i> Case Information</h3>
                <div class="info-item">
                    <span class="info-label">Case Type:</span>
                    <span><?php echo ucfirst($case['case_type']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Court:</span>
                    <span><?php echo htmlspecialchars($case['court_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Filing Date:</span>
                    <span><?php echo date('F j, Y', strtotime($case['filing_date'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Filing Fee:</span>
                    <span>ZMW <?php echo number_format($case['filing_fee'], 2); ?></span>
                </div>
            </div>

            <div class="info-card">
                <h3><i class="fas fa-users"></i> Parties Information</h3>
                <div class="info-item">
                    <span class="info-label">Plaintiff:</span>
                    <span><?php echo htmlspecialchars($case['plaintiff_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Plaintiff Lawyer:</span>
                    <span>
                        <?php if ($case['plaintiff_lawyer_first']): ?>
                            <?php echo htmlspecialchars($case['plaintiff_lawyer_first'] . ' ' . $case['plaintiff_lawyer_last']); ?>
                            <?php if ($is_plaintiff_lawyer): ?>
                                <span class="role-badge role-plaintiff">You</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color: #ff4d4f;">Not Assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Defendant:</span>
                    <span><?php echo htmlspecialchars($case['defendant_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Defendant Lawyer:</span>
                    <span>
                        <?php if ($case['defendant_lawyer_first']): ?>
                            <?php echo htmlspecialchars($case['defendant_lawyer_first'] . ' ' . $case['defendant_lawyer_last']); ?>
                            <?php if ($is_defendant_lawyer): ?>
                                <span class="role-badge role-defendant">You</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color: #ff4d4f;">Not Assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="info-card">
                <h3><i class="fas fa-user-tie"></i> Court Assignment</h3>
                <div class="info-item">
                    <span class="info-label">Assigned Judge:</span>
                    <span>
                        <?php if ($case['judge_first']): ?>
                            <?php echo htmlspecialchars($case['judge_first'] . ' ' . $case['judge_last']); ?>
                        <?php else: ?>
                            <span style="color: #ff4d4f;">Not Assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Court Clerk:</span>
                    <span>
                        <?php if ($case['clerk_first']): ?>
                            <?php echo htmlspecialchars($case['clerk_first'] . ' ' . $case['clerk_last']); ?>
                        <?php else: ?>
                            <span style="color: #ff4d4f;">Not Assigned</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">Case Description:</span>
                    <span>
                        <?php if ($case['description']): ?>
                            <?php echo nl2br(htmlspecialchars($case['description'])); ?>
                        <?php else: ?>
                            <span style="color: #666; font-style: italic;">No description provided</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Tab Navigation -->
        <div class="tab-navigation">
            <button class="tab-button active" onclick="openTab('overview')">
                <i class="fas fa-eye"></i> Overview
            </button>
            <button class="tab-button" onclick="openTab('hearings')">
                <i class="fas fa-calendar-alt"></i> Hearings
            </button>
            <button class="tab-button" onclick="openTab('documents')">
                <i class="fas fa-file-contract"></i> Documents
            </button>
            <button class="tab-button" onclick="openTab('notes')">
                <i class="fas fa-sticky-note"></i> Case Notes
            </button>
            <button class="tab-button" onclick="openTab('decisions')">
                <i class="fas fa-balance-scale"></i> Decisions
            </button>
        </div>

        <!-- Overview Tab -->
        <div id="overview" class="tab-content active">
            <h3>Case Timeline & Progress</h3>
            <div class="timeline">
                <div class="timeline-item">
                    <strong>Case Filed</strong>
                    <div style="color: #666; font-size: 0.9rem;">
                        <?php echo date('F j, Y', strtotime($case['filing_date'])); ?>
                    </div>
                    <p>Case <?php echo $case['case_number']; ?> was filed in <?php echo htmlspecialchars($case['court_name']); ?></p>
                </div>
                
                <?php foreach ($hearings as $hearing): ?>
                <div class="timeline-item">
                    <strong>Hearing: <?php echo htmlspecialchars($hearing['purpose']); ?></strong>
                    <div style="color: #666; font-size: 0.9rem;">
                        <?php echo date('F j, Y g:i A', strtotime($hearing['hearing_date'])); ?>
                    </div>
                    <p><strong>Location:</strong> <?php echo htmlspecialchars($hearing['location']); ?></p>
                    <?php if ($hearing['notes']): ?>
                        <p><strong>Notes:</strong> <?php echo htmlspecialchars($hearing['notes']); ?></p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <?php if ($case['status'] === 'decided' && count($decisions) > 0): ?>
                <div class="timeline-item">
                    <strong>Case Decided</strong>
                    <div style="color: #666; font-size: 0.9rem;">
                        <?php echo date('F j, Y', strtotime($decisions[0]['decision_date'])); ?>
                    </div>
                    <p>Final decision rendered in this case</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Hearings Tab -->
        <div id="hearings" class="tab-content">
            <h3>Case Hearings</h3>
            <?php if (count($hearings) > 0): ?>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Purpose</th>
                                <th>Location</th>
                                <th>Notes</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hearings as $hearing): ?>
                                <?php
                                $hearing_date = strtotime($hearing['hearing_date']);
                                $now = time();
                                $hearing_status = ($hearing_date > $now) ? 'upcoming' : 'completed';
                                $status_class = ($hearing_date > $now) ? 'hearing-upcoming' : 'hearing-completed';
                                $status_text = ($hearing_date > $now) ? 'Upcoming' : 'Completed';
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo date('M j, Y', $hearing_date); ?></strong><br>
                                        <small><?php echo date('g:i A', $hearing_date); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($hearing['purpose']); ?></td>
                                    <td><?php echo htmlspecialchars($hearing['location']); ?></td>
                                    <td><?php echo htmlspecialchars($hearing['notes'] ?: 'No notes'); ?></td>
                                    <td>
                                        <span class="hearing-status <?php echo $status_class; ?>">
                                            <?php echo $status_text; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <h3>No Hearings Scheduled</h3>
                    <p>No hearings have been scheduled for this case yet.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Documents Tab -->
        <div id="documents" class="tab-content">
            <h3>Case Documents</h3>
            <?php if (count($documents) > 0): ?>
                <?php foreach ($documents as $document): ?>
                    <div class="document-item">
                        <div class="document-info">
                            <strong><?php echo htmlspecialchars($document['document_name']); ?></strong>
                            <div class="document-meta">
                                Uploaded by <?php echo htmlspecialchars($document['first_name'] . ' ' . $document['last_name']); ?> 
                                on <?php echo date('M j, Y g:i A', strtotime($document['uploaded_at'])); ?>
                                <?php if ($document['file_size']): ?>
                                    • <?php echo round($document['file_size'] / 1024, 2); ?> KB
                                <?php endif; ?>
                            </div>
                            <?php if ($document['description']): ?>
                                <p style="margin-top: 0.5rem;"><?php echo htmlspecialchars($document['description']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <a href="../assets/uploads/<?php echo htmlspecialchars($document['file_path']); ?>" 
                               class="btn btn-success btn-sm" target="_blank" download>
                                <i class="fas fa-download"></i> Download
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-file-alt"></i>
                    <h3>No Documents</h3>
                    <p>No documents have been uploaded for this case yet.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Notes Tab -->
        <div id="notes" class="tab-content">
            <h3>Case Notes</h3>
            <?php if (count($notes) > 0): ?>
                <?php foreach ($notes as $note): ?>
                    <div class="note-item">
                        <div class="note-meta">
                            <span class="note-author">
                                <?php echo htmlspecialchars($note['first_name'] . ' ' . $note['last_name']); ?>
                                (<?php echo ucfirst($note['role']); ?>)
                            </span>
                            <span><?php echo date('M j, Y g:i A', strtotime($note['created_at'])); ?></span>
                        </div>
                        <p><?php echo nl2br(htmlspecialchars($note['note_content'])); ?></p>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-sticky-note"></i>
                    <h3>No Notes</h3>
                    <p>No notes have been added for this case yet.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Decisions Tab -->
        <div id="decisions" class="tab-content">
            <h3>Case Decisions</h3>
            <?php if (count($decisions) > 0): ?>
                <?php foreach ($decisions as $decision): ?>
                    <div class="decision-item">
                        <div class="decision-header">
                            <h4>Decision Rendered</h4>
                            <span class="decision-type decision-<?php echo $decision['decision_type']; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $decision['decision_type'])); ?>
                            </span>
                        </div>
                        <div class="decision-meta" style="color: #666; margin-bottom: 1rem;">
                            Decision Date: <?php echo date('F j, Y', strtotime($decision['decision_date'])); ?>
                            <?php if ($decision['effective_date']): ?>
                                • Effective: <?php echo date('F j, Y', strtotime($decision['effective_date'])); ?>
                            <?php endif; ?>
                        </div>
                        <div style="margin-bottom: 1rem;">
                            <strong>Ruling Summary:</strong>
                            <p><?php echo nl2br(htmlspecialchars($decision['ruling_summary'])); ?></p>
                        </div>
                        <?php if ($decision['detailed_ruling']): ?>
                            <div style="margin-bottom: 1rem;">
                                <strong>Detailed Ruling:</strong>
                                <p><?php echo nl2br(htmlspecialchars($decision['detailed_ruling'])); ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($decision['penalties_awarded']): ?>
                            <div style="margin-bottom: 1rem;">
                                <strong>Penalties Awarded:</strong>
                                <p><?php echo nl2br(htmlspecialchars($decision['penalties_awarded'])); ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($decision['costs_awarded']): ?>
                            <div>
                                <strong>Costs Awarded:</strong>
                                <p><?php echo htmlspecialchars($decision['costs_awarded']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-balance-scale"></i>
                    <h3>No Decisions</h3>
                    <p>No decisions have been rendered for this case yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function openTab(tabName) {
            // Hide all tab content
            const tabContents = document.getElementsByClassName('tab-content');
            for (let i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove('active');
            }

            // Remove active class from all tab buttons
            const tabButtons = document.getElementsByClassName('tab-button');
            for (let i = 0; i < tabButtons.length; i++) {
                tabButtons[i].classList.remove('active');
            }

            // Show the specific tab content and mark button as active
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        // Add any additional JavaScript functionality
        document.addEventListener('DOMContentLoaded', function() {
            // You can add any initialization code here
            console.log('Case details page loaded');
        });
    </script>
</body>
</html>