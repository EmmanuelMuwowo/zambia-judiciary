<?php
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['client']);

$user_id = $_SESSION['user_id'];
$client_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];

$database = new Database();
$db = $database->getConnection();

// Fetch hearings for this client's cases
$query = "
SELECT h.*, c.case_number, c.title, co.name AS court_name
FROM hearings h
JOIN cases c ON h.case_id = c.id
LEFT JOIN courts co ON c.court_id = co.id
WHERE c.created_by = ?
ORDER BY h.hearing_date DESC
";
$stmt = $db->prepare($query);
$stmt->execute([$user_id]);
$hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hearings - Zambia Judiciary System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
/* ----------------- Dashboard Style ----------------- */
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background: #f5f6fa;
    margin: 0;
    padding: 0;
    color: #333;
}
.main-content {
    max-width: 1200px;
    margin: 2rem auto;
    padding: 0 2rem;
}

/* ---------- Header / Navbar Styles ---------- */
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 2rem;
    background: #002147;
    color: white;
    border-bottom: 2px solid #003366;
    flex-wrap: wrap;
}
header .logo {
    font-size: 1.5rem;
    font-weight: bold;
}
header .user-info {
    display: flex;
    align-items: center;
    gap: 1.5rem;
}
header .user-info span {
    font-weight: 500;
}
header .nav-links {
    display: flex;
    gap: 1rem;
}
header .nav-link {
    color: white;
    text-decoration: none;
    padding: 0.5rem 1rem;
    border-radius: 8px;
    transition: background 0.3s ease;
}
header .nav-link:hover {
    background: #003366;
}
header .nav-link.active {
    background: #f0c14b;
    color: #002147;
    font-weight: bold;
}
header .logout-btn {
    display: flex;
    align-items: center;
    gap: 5px;
    background: #e53935;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 8px;
    text-decoration: none;
    font-weight: bold;
    transition: background 0.3s ease;
}
header .logout-btn:hover {
    background: #c62828;
}

/* ---------- Welcome Section ---------- */
.welcome-section {
    background: linear-gradient(135deg, #002147 0%, #003366 100%);
    color: white;
    padding: 2rem;
    border-radius: 12px;
    margin-bottom: 2rem;
    position: relative;
    overflow: hidden;
}
.welcome-section h1 { font-size: 2.2rem; margin-bottom: 0.5rem; }
.welcome-section p { font-size: 1.1rem; opacity: 0.9; }

/* ---------- Table Section ---------- */
.table-section {
    background:white;
    border-radius:12px;
    box-shadow:0 5px 20px rgba(0,0,0,0.08);
    overflow:hidden;
    margin-bottom:2rem;
}
.table-header {
    background:linear-gradient(135deg, #002147 0%, #003366 100%);
    color:white;
    padding:1.5rem;
}
.table-header h2 { margin:0; font-size:1.5rem; display:flex; align-items:center; gap:10px; }
.table-container { overflow-x:auto; }
.data-table { width:100%; border-collapse:collapse; min-width:600px; }
.data-table th { background-color:#f8f9fa; padding:1rem 1.25rem; text-align:left; border-bottom:1px solid #eaeaea; color:#002147; font-weight:600; }
.data-table td { padding:1rem 1.25rem; border-bottom:1px solid #f0f0f0; }
.data-table tr:hover { background-color:#f9f9f9; }

/* ---------- Footer ---------- */
footer {
    background:#002147;
    color:white;
    text-align:center;
    padding:2rem;
    margin-top:3rem;
    border-top:2px solid #003366;
}
</style>
</head>
<body>
<header>
    <div class="logo">Zambia Judiciary - Client Portal</div>
    <div class="user-info">
        <span>Welcome, <?php echo htmlspecialchars($client_name); ?></span>
        <div class="nav-links">
            <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="cases.php" class="nav-link"><i class="fas fa-folder-open"></i> My Cases</a>
            <a href="hearings.php" class="nav-link active"><i class="fas fa-calendar-day"></i> Hearings</a>
        </div>
        <a href="../includes/logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</header>

<div class="main-content">
    <section class="welcome-section">
        <h1><i class="fas fa-calendar-day"></i> Upcoming Hearings</h1>
        <p>Track your scheduled hearings and updates.</p>
    </section>

    <div class="table-section">
        <div class="table-header"><h2><i class="fas fa-calendar"></i> Hearing Schedule</h2></div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Case Number</th>
                        <th>Case Title</th>
                        <th>Court</th>
                        <th>Date</th>
                        <th>Outcome</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(count($hearings) > 0): ?>
                    <?php foreach($hearings as $h): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($h['case_number']); ?></td>
                            <td><?php echo htmlspecialchars($h['title']); ?></td>
                            <td><?php echo htmlspecialchars($h['court_name']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($h['hearing_date'])); ?></td>
                            <td><?php echo htmlspecialchars($h['outcome'] ?? 'Pending'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align:center; padding:2rem; color:#666;">No hearings scheduled.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<footer>
    <p>&copy; 2025 Zambia Judiciary Management System. All rights reserved.</p>
</footer>
</body>
</html>
