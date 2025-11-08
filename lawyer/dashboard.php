<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['lawyer']);

$lawyer_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];

// Database connection
$database = new Database();
$db = $database->getConnection();

// Active Cases
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM cases");
    $stmt->execute();
    $active_cases = $stmt->fetchColumn();
} catch (PDOException $e) {
    $active_cases = 0;
}

// Upcoming Hearings
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM hearings WHERE hearing_date >= NOW()");
    $stmt->execute();
    $upcoming_hearings = $stmt->fetchColumn();
} catch (PDOException $e) {
    $upcoming_hearings = 0;
}

// Documents
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM documents");
    $stmt->execute();
    $documents = $stmt->fetchColumn();
} catch (PDOException $e) {
    $documents = 0;
}

// Recent Activities
try {
    $stmt = $db->prepare("SELECT activity, created_at FROM activities ORDER BY created_at DESC LIMIT 5");
    $stmt->execute();
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent_activities = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lawyer Dashboard - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {margin:0; padding:0; box-sizing:border-box; font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;}
        body {background:#f5f7fa; color:#333;}
        header {background:#002147; color:white; padding:1rem 2rem; display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 10px rgba(0,0,0,0.2);}
        .logo {font-size:1.8rem; font-weight:bold; color:#f0c14b; display:flex; align-items:center; gap:10px;}
        .user-info {display:flex; align-items:center; gap:15px;}
        .nav-links {display:flex; gap:1rem; margin:0 2rem;}
        .nav-link {color:#f0c14b; text-decoration:none; padding:0.5rem 1rem; border-radius:5px; transition:all 0.3s ease; display:flex; align-items:center; gap:0.5rem;}
        .nav-link:hover, .nav-link.active {background:#f0c14b; color:#002147;}
        .logout-btn {background:#f0c14b; color:#002147; border:none; padding:8px 16px; border-radius:5px; cursor:pointer; font-weight:bold; text-decoration:none; display:flex; align-items:center; gap:5px; transition:all 0.3s ease;}
        .logout-btn:hover {background:#e0b03b; transform:translateY(-1px);}
        .main-content {padding:2rem; max-width:1200px; margin:0 auto;}
        .welcome-section {background:linear-gradient(135deg, #002147 0%, #003366 100%); color:white; padding:2rem; border-radius:12px; margin-bottom:2rem; text-align:center;}
        .dashboard-grid {display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:1.5rem; margin-bottom:2rem;}
        .stat-card {background:white; padding:1.5rem; border-radius:12px; box-shadow:0 5px 20px rgba(0,0,0,0.08); text-align:center; border-left:4px solid #f0c14b;}
        .stat-number {font-size:2.5rem; font-weight:bold; color:#f0c14b; display:block;}
        .card {background:white; padding:1.5rem; border-radius:12px; box-shadow:0 5px 20px rgba(0,0,0,0.08);}
        .card-header h2 {font-size:1.5rem; margin-bottom:1rem; color:#002147;}
        .card-body ul {list-style:none; padding-left:0;}
        .card-body li {padding:0.5rem 0; border-bottom:1px solid #eee;}
        footer {background:#002147; color:white; text-align:center; padding:2rem; margin-top:3rem;}
    </style>
</head>
<body>
<header>
    <div class="logo">Zambia Judiciary - Lawyer Portal</div>
    <div class="user-info">
        <div class="nav-links">
            <a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
            <a href="documents.php" class="nav-link"><i class="fas fa-file-contract"></i> Documents</a>
            <a href="\zambia-judiciary\lawyer\hearings.php" class="nav-link"><i class="fas fa-calendar"></i> Hearings</a>
            <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
        </div>
        <span>Welcome, <?php echo htmlspecialchars($lawyer_name); ?></span>
        <a href="../includes/logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</header>

<div class="main-content">
    <div class="welcome-section">
        <h1><i class="fas fa-gavel"></i> Lawyer Dashboard</h1>
        <p>Manage your cases and track your legal practice</p>
    </div>

    <div class="dashboard-grid">
        <div class="stat-card">
            <i class="fas fa-briefcase"></i>
            <div class="stat-number"><?php echo $active_cases; ?></div>
            <div>Active Cases</div>
        </div>
        <div class="stat-card">
            <i class="fas fa-calendar-check"></i>
            <div class="stat-number"><?php echo $upcoming_hearings; ?></div>
            <div>Upcoming Hearings</div>
        </div>
        <div class="stat-card">
            <i class="fas fa-file-contract"></i>
            <div class="stat-number"><?php echo $documents; ?></div>
            <div>Documents</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Recent Activities</h2>
        </div>
        <div class="card-body">
            <?php if (!empty($recent_activities)): ?>
                <ul>
                    <?php foreach ($recent_activities as $activity): ?>
                        <li><?php echo htmlspecialchars($activity['activity']); ?> - <small><?php echo $activity['created_at']; ?></small></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>No recent activities found.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<footer>
    <div class="footer-content">
        <p>&copy; 2025 Zambia Judiciary Management System. All rights reserved.</p>
    </div>
</footer>
</body>
</html>
