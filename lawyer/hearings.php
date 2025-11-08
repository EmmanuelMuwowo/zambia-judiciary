<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['lawyer']);

$lawyer_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$user_id = $_SESSION['user_id'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get lawyer's hearings
try {
    $hearings_query = "
        SELECT h.*, c.case_number, c.title as case_title,
               c.plaintiff_name, c.defendant_name,
               CASE 
                   WHEN c.plaintiff_lawyer_id = ? THEN 'Plaintiff'
                   WHEN c.defendant_lawyer_id = ? THEN 'Defendant'
               END as representation_role
        FROM hearings h
        JOIN cases c ON h.case_id = c.id
        WHERE (c.plaintiff_lawyer_id = ? OR c.defendant_lawyer_id = ?)
        ORDER BY h.hearing_date DESC
    ";
    
    $stmt = $db->prepare($hearings_query);
    $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
    $hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $hearings = [];
    error_log("Error fetching lawyer hearings: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Hearings - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse styles from cases.php */
        body { font-family: 'Segoe UI', sans-serif; background:#f9f9f9; margin:0; }
.navbar {
  background-color:#002147;
  padding:14px 20px;
  display:flex;
  justify-content:space-between;
  align-items:center;
  color:#fff;
}
.navbar h2 {
  margin:0;
  font-size:20px;
  color:#fff;
}
.navbar a {
  color:#fff;
  text-decoration:none;
  margin-left:20px;
  font-weight:500;
}
.navbar a:hover {
  text-decoration:underline;
}
.container { max-width:1200px; margin:24px auto; padding:0 16px; }
.controls { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:14px; align-items:center; }
.controls select, .controls input { padding:8px; border:1px solid #ddd; border-radius:6px; }
.table { width:100%; border-collapse:collapse; background:#fff; box-shadow:0 6px 18px rgba(0,0,0,0.05); }
.table th { text-align:left; padding:12px; background:#002147; color:#fff; }
.table td { padding:12px; border-bottom:1px solid #f1f1f1; }
.badge { padding:6px 10px; border-radius:14px; font-weight:600; font-size:0.85rem; }
.badge.open { background:#e6f7ff; color:#1890ff; }
.badge.closed { background:#f6ffed; color:#52c41a; }
.actions button { margin-right:6px; }
.modal { position:fixed; inset:0; display:none; align-items:center; justify-content:center; background:rgba(0,0,0,0.4); z-index:9999; }
.modal .panel { background:#fff; width:90%; max-width:900px; border-radius:8px; padding:18px; max-height:85vh; overflow:auto; }
.close-btn { float:right; cursor:pointer; background:#eee; border-radius:6px; padding:6px 8px; }
.filter-row { display:flex; gap:8px; align-items:center; }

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

        .table-container {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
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

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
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
        
        .status-scheduled {
            background-color: #f6ffed;
            color: #52c41a;
        }
        
        .status-completed {
            background-color: #f6ffed;
            color: #52c41a;
        }
        
        .status-upcoming {
            background-color: #e6f7ff;
            color: #1890ff;
        }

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
                <a href="hearings.php" class="nav-link active"><i class="fas fa-calendar-alt"></i> Hearings</a>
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
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-calendar-alt"></i> My Hearings</h1>
            <p>View and manage all hearings for your cases</p>
        </div>

        <!-- Hearings List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> All Hearings (<?php echo count($hearings); ?>)</h2>
            </div>
            <div class="card-body">
                <?php if (count($hearings) > 0): ?>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Case Number</th>
                                    <th>Case Title</th>
                                    <th>Parties</th>
                                    <th>Hearing Date & Time</th>
                                    <th>Purpose</th>
                                    <th>Location</th>
                                    <th>My Role</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hearings as $hearing): ?>
                                    <?php
                                    // Calculate hearing status based on date
                                    $hearing_timestamp = strtotime($hearing['hearing_date']);
                                    $now = time();
                                    $hearing_status = ($hearing_timestamp > $now) ? 'upcoming' : 'completed';
                                    $status_class = ($hearing_timestamp > $now) ? 'status-upcoming' : 'status-completed';
                                    $status_text = ($hearing_timestamp > $now) ? 'Upcoming' : 'Completed';
                                    ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($hearing['case_number']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($hearing['case_title']); ?></td>
                                        <td>
                                            <small>
                                                <strong>P:</strong> <?php echo htmlspecialchars($hearing['plaintiff_name']); ?><br>
                                                <strong>D:</strong> <?php echo htmlspecialchars($hearing['defendant_name']); ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php echo date('M j, Y g:i A', $hearing_timestamp); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($hearing['purpose']); ?></td>
                                        <td><?php echo htmlspecialchars($hearing['location']); ?></td>
                                        <td>
                                            <span class="role-badge role-<?php echo strtolower($hearing['representation_role']); ?>">
                                                <?php echo $hearing['representation_role']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="case_details.php?id=<?php echo $hearing['case_id']; ?>" class="btn btn-success btn-sm">
                                                    <i class="fas fa-eye"></i> View Case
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
                        <i class="fas fa-calendar-times"></i>
                        <h3>No Hearings Found</h3>
                        <p>You don't have any hearings scheduled for your cases.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>