<?php
// index.php - Zambia Judiciary Public Portal
require_once __DIR__ . '/../includes/config.php';

$database = new Database();
$db = $database->getConnection();

// Handle public case search
$search_results = [];
$search_query = '';
$search_type = 'case_number';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search_cases'])) {
    $search_query = trim($_POST['search_query'] ?? '');
    $search_type = $_POST['search_type'] ?? 'case_number';
    
    if (!empty($search_query)) {
        try {
            $search_sql = "
                SELECT c.case_number, c.title, c.case_type, c.status, c.filing_date,
                       co.name as court_name, c.plaintiff_name, c.defendant_name
                FROM cases c
                LEFT JOIN courts co ON c.court_id = co.id
                WHERE c.status = 'decided' AND c.is_public = 1
            ";
            
            $params = [];
            
            switch ($search_type) {
                case 'case_number':
                    $search_sql .= " AND c.case_number LIKE ?";
                    $params[] = "%$search_query%";
                    break;
                case 'party_name':
                    $search_sql .= " AND (c.plaintiff_name LIKE ? OR c.defendant_name LIKE ?)";
                    $params[] = "%$search_query%";
                    $params[] = "%$search_query%";
                    break;
                case 'case_type':
                    $search_sql .= " AND c.case_type = ?";
                    $params[] = $search_query;
                    break;
            }
            
            $search_sql .= " ORDER BY c.filing_date DESC LIMIT 50";
            
            $stmt = $db->prepare($search_sql);
            $stmt->execute($params);
            $search_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Public case search error: " . $e->getMessage());
        }
    }
}

// Get recent public hearings (next 7 days)
try {
    $hearings_sql = "
        SELECT h.hearing_date, h.purpose, h.location, 
               c.case_number, c.title, co.name as court_name
        FROM hearings h
        JOIN cases c ON h.case_id = c.id
        LEFT JOIN courts co ON c.court_id = co.id
        WHERE h.hearing_date >= CURDATE() 
        AND h.hearing_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        AND c.is_public = 1
        ORDER BY h.hearing_date ASC
        LIMIT 10
    ";
    $stmt = $db->prepare($hearings_sql);
    $stmt->execute();
    $upcoming_hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $upcoming_hearings = [];
}

// Get court statistics for display
try {
    $stats_sql = "
        SELECT 
            COUNT(*) as total_cases,
            COUNT(CASE WHEN status = 'decided' THEN 1 END) as decided_cases,
            COUNT(CASE WHEN is_public = 1 THEN 1 END) as public_cases,
            COUNT(DISTINCT court_id) as active_courts
        FROM cases
        WHERE status != 'draft'
    ";
    $stmt = $db->prepare($stats_sql);
    $stmt->execute();
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $stats = ['total_cases' => 0, 'decided_cases' => 0, 'public_cases' => 0, 'active_courts' => 0];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zambia Judiciary - Public Portal</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary-blue: #002147;
            --secondary-blue: #003366;
            --accent-gold: #f0c14b;
            --light-gold: #f8e5b0;
            --dark-text: #333333;
            --light-text: #666666;
            --background: #f8f9fa;
            --white: #ffffff;
            --border: #e0e0e0;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
        }

        body {
            background: var(--background);
            color: var(--dark-text);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Header Styles */
        header {
            background: var(--white);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .top-bar {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.5rem 0;
            font-size: 0.9rem;
        }

        .top-bar-container {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 1rem;
            flex-wrap: wrap;
        }

        .contact-info {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .contact-info span {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo-icon {
            font-size: 2rem;
            color: var(--accent-gold);
        }

        .logo-text {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary-blue);
        }

        .logo-subtitle {
            font-size: 0.8rem;
            color: var(--light-text);
            margin-top: 0.2rem;
        }

        /* Mobile Menu Styles */
        .hamburger-menu {
            display: none;
            flex-direction: column;
            justify-content: space-between;
            width: 30px;
            height: 21px;
            background: transparent;
            border: none;
            cursor: pointer;
            padding: 0;
            z-index: 1001;
        }

        .hamburger-menu span {
            display: block;
            height: 3px;
            width: 100%;
            background-color: var(--primary-blue);
            border-radius: 3px;
            transition: all 0.3s ease;
        }

        .hamburger-menu.active span:nth-child(1) {
            transform: rotate(45deg) translate(6px, 6px);
        }

        .hamburger-menu.active span:nth-child(2) {
            opacity: 0;
        }

        .hamburger-menu.active span:nth-child(3) {
            transform: rotate(-45deg) translate(6px, -6px);
        }

        .nav-links {
            display: flex;
            gap: 1.5rem;
            align-items: center;
            transition: all 0.3s ease;
        }

        .nav-link {
            color: var(--dark-text);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            white-space: nowrap;
        }

        .nav-link:hover {
            color: var(--primary-blue);
            background: var(--light-gold);
        }

        .nav-link.active {
            color: var(--primary-blue);
            background: var(--light-gold);
        }

        .login-btn {
            background: var(--accent-gold);
            color: var(--primary-blue);
            padding: 0.75rem 1.5rem;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            white-space: nowrap;
        }

        .login-btn:hover {
            background: var(--primary-blue);
            color: var(--accent-gold);
            transform: translateY(-2px);
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--white);
            padding: 3rem 1rem;
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" opacity="0.05"><path fill="%23f0c14b" d="M0,0h1200v800H0V0z M600,400l300,300V100L600,400z M300,100v600l300-300L300,100z"/></svg>');
            background-size: cover;
        }

        .hero-container {
            max-width: 1200px;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }

        .hero-content {
            max-width: 600px;
            text-align: center;
        }

        .hero h1 {
            font-size: 2.2rem;
            margin-bottom: 1rem;
            line-height: 1.2;
        }

        .hero p {
            font-size: 1.1rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }

        /* Search Section */
        .search-section {
            background: var(--white);
            padding: 2rem 1rem;
            margin-top: -2rem;
            position: relative;
            z-index: 2;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .search-form {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--primary-blue);
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent-gold);
        }

        .search-btn {
            background: var(--accent-gold);
            color: var(--primary-blue);
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            width: 100%;
        }

        .search-btn:hover {
            background: var(--primary-blue);
            color: var(--accent-gold);
            transform: translateY(-2px);
        }

        /* Features Section */
        .features {
            padding: 3rem 1rem;
            background: var(--white);
        }

        .features-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .section-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .section-header h2 {
            font-size: 2rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        .section-header p {
            font-size: 1rem;
            color: var(--light-text);
            max-width: 600px;
            margin: 0 auto;
        }

        .features-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        .feature-card {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            text-align: center;
            transition: transform 0.3s ease;
            border-top: 4px solid var(--accent-gold);
        }

        .feature-card:hover {
            transform: translateY(-5px);
        }

        .feature-icon {
            font-size: 2.5rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        .feature-card h3 {
            color: var(--primary-blue);
            margin-bottom: 1rem;
            font-size: 1.3rem;
        }

        /* Statistics Section */
        .statistics {
            padding: 3rem 1rem;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--white);
        }

        .stats-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }

        .stat-card {
            text-align: center;
            padding: 1.5rem;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: bold;
            color: var(--accent-gold);
            display: block;
            margin-bottom: 0.5rem;
        }

        /* Results Section */
        .results-section {
            padding: 3rem 1rem;
            background: var(--background);
        }

        .results-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .results-header {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .results-count {
            color: var(--light-text);
        }

        .table-container {
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        .data-table th {
            background: var(--primary-blue);
            color: var(--white);
            padding: 1rem;
            text-align: left;
            font-weight: 600;
        }

        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
        }

        .data-table tr:hover {
            background: var(--light-gold);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
        }

        .status-decided {
            background: #f6ffed;
            color: #52c41a;
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--light-text);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--border);
        }

        /* Footer */
        footer {
            background: var(--primary-blue);
            color: var(--white);
            padding: 2rem 1rem 1rem;
        }

        .footer-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .footer-section h3 {
            color: var(--accent-gold);
            margin-bottom: 1rem;
            font-size: 1.2rem;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 0.5rem;
        }

        .footer-links a {
            color: var(--white);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--accent-gold);
        }

        .copyright {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.7);
            font-size: 0.9rem;
        }

        /* Responsive Design */
        @media (min-width: 768px) {
            .top-bar-container {
                padding: 0 2rem;
                flex-direction: row;
            }

            .contact-info {
                flex-direction: row;
                gap: 2rem;
            }

            .nav-container {
                padding: 1rem 2rem;
            }

            .logo-text {
                font-size: 1.8rem;
            }

            .hero {
                padding: 4rem 2rem;
            }

            .hero h1 {
                font-size: 3rem;
            }

            .hero p {
                font-size: 1.2rem;
            }

            .hero-content {
                text-align: left;
            }

            .search-section {
                padding: 3rem 2rem;
            }

            .search-form {
                grid-template-columns: 1fr 2fr auto;
            }

            .search-btn {
                width: auto;
            }

            .features {
                padding: 4rem 2rem;
            }

            .section-header h2 {
                font-size: 2.5rem;
            }

            .features-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 2rem;
            }

            .statistics {
                padding: 4rem 2rem;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
                gap: 2rem;
            }

            .stat-number {
                font-size: 3rem;
            }

            .results-section {
                padding: 4rem 2rem;
            }

            .results-header {
                flex-direction: row;
                justify-content: space-between;
                align-items: center;
            }

            footer {
                padding: 3rem 2rem 1rem;
            }

            .footer-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 767px) {
            .top-bar {
                display: none;
            }

            .hamburger-menu {
                display: flex;
            }

            .nav-links {
                position: fixed;
                top: 0;
                right: -100%;
                width: 80%;
                max-width: 300px;
                height: 100vh;
                background: var(--white);
                flex-direction: column;
                padding: 5rem 2rem 2rem;
                box-shadow: -5px 0 15px rgba(0,0,0,0.1);
                transition: right 0.3s ease;
            }

            .nav-links.active {
                right: 0;
            }

            .nav-link {
                padding: 1rem;
                width: 100%;
                text-align: center;
                border-bottom: 1px solid var(--border);
            }

            .login-btn {
                width: 100%;
                justify-content: center;
                margin-top: 1rem;
            }
        }

        @media (min-width: 768px) and (max-width: 1024px) {
            .nav-links {
                gap: 1rem;
            }

            .nav-link {
                padding: 0.5rem 0.75rem;
                font-size: 0.9rem;
            }

            .login-btn {
                padding: 0.6rem 1.2rem;
                font-size: 0.9rem;
            }
        }

        /* Mobile Menu Overlay */
        .mobile-menu-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .mobile-menu-overlay.active {
            opacity: 1;
            visibility: visible;
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Overlay -->
    <div class="mobile-menu-overlay" id="mobileOverlay"></div>

    <!-- Top Bar -->
    <div class="top-bar">
        <div class="top-bar-container">
            <div class="contact-info">
                <span><i class="fas fa-phone"></i> +260 974 258 315</span>
                <span><i class="fas fa-envelope"></i> info@judiciary.gov.zm</span>
                <span><i class="fas fa-map-marker-alt"></i> Lusaka, Zambia</span>
            </div>
            <div class="social-links">
                <span>Follow us: </span>
                <a href="#" style="color: white; margin-left: 1rem;"><i class="fab fa-facebook"></i></a>
                <a href="#" style="color: white; margin-left: 0.5rem;"><i class="fab fa-twitter"></i></a>
                <a href="#" style="color: white; margin-left: 0.5rem;"><i class="fab fa-linkedin"></i></a>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <header>
        <div class="nav-container">
            <div class="logo">
                <div class="logo-icon">⚖️</div>
                <div>
                    <div class="logo-text">Zambia Judiciary</div>
                    <div class="logo-subtitle">Justice • Integrity • Service</div>
                </div>
            </div>
            
            <!-- Hamburger Menu -->
            <button class="hamburger-menu" id="hamburgerMenu">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <nav class="nav-links" id="navLinks">
                <a href="index.php" class="nav-link active">Home</a>
                <a href="#services" class="nav-link">Services</a>
                <a href="#about" class="nav-link">About</a>
                <a href="#contact" class="nav-link">Contact</a>
                <a href="/zambia-judiciary/public/login.php" class="login-btn">
                    <i class="fas fa-sign-in-alt"></i> System Login
                </a>
            </nav>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-container">
            <div class="hero-content" data-aos="fade-up">
                <h1>Transparent Justice for All Zambians</h1>
                <p>Access public case records, court schedules, and judicial information through our transparent digital platform.</p>
            </div>
        </div>
    </section>

    <!-- Search Section -->
    <section class="search-section" data-aos="fade-up">
        <form method="POST" action="">
            <div class="search-form">
                <div class="form-group">
                    <label class="form-label">Search Type</label>
                    <select name="search_type" class="form-control">
                        <option value="case_number" <?php echo $search_type === 'case_number' ? 'selected' : ''; ?>>Case Number</option>
                        <option value="party_name" <?php echo $search_type === 'party_name' ? 'selected' : ''; ?>>Party Name</option>
                        <option value="case_type" <?php echo $search_type === 'case_type' ? 'selected' : ''; ?>>Case Type</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Search Public Records</label>
                    <input type="text" name="search_query" class="form-control" 
                           placeholder="Enter search terms..." value="<?php echo htmlspecialchars($search_query); ?>" required>
                </div>
                <div class="form-group">
                    <button type="submit" name="search_cases" class="search-btn">
                        <i class="fas fa-search"></i> Search Cases
                    </button>
                </div>
            </div>
        </form>
    </section>

    <!-- Features Section -->
    <section class="features" id="services">
        <div class="features-container">
            <div class="section-header" data-aos="fade-up">
                <h2>Public Judicial Services</h2>
                <p>Access transparent judicial information and services available to all citizens</p>
            </div>
            <div class="features-grid">
                <div class="feature-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="feature-icon">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3>Case Search</h3>
                    <p>Search for public case records, hearing schedules, and court judgments with our comprehensive database.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="feature-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3>Court Schedules</h3>
                    <p>Access upcoming court hearing schedules and calendar information for all Zambian courts.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="feature-icon">
                        <i class="fas fa-gavel"></i>
                    </div>
                    <h3>Judgments</h3>
                    <p>Read published judgments and legal decisions from courts across the Zambian judiciary system.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistics Section -->
    <section class="statistics">
        <div class="stats-container">
            <div class="section-header" data-aos="fade-up">
                <h2>Judiciary at a Glance</h2>
                <p>Transparent statistics about our judicial system</p>
            </div>
            <div class="stats-grid">
                <div class="stat-card" data-aos="fade-up" data-aos-delay="100">
                    <span class="stat-number"><?php echo number_format($stats['total_cases']); ?></span>
                    <div>Total Cases</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="200">
                    <span class="stat-number"><?php echo number_format($stats['decided_cases']); ?></span>
                    <div>Cases Decided</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="300">
                    <span class="stat-number"><?php echo number_format($stats['public_cases']); ?></span>
                    <div>Public Records</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="400">
                    <span class="stat-number"><?php echo number_format($stats['active_courts']); ?></span>
                    <div>Active Courts</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Search Results Section -->
    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
    <section class="results-section">
        <div class="results-container">
            <div class="results-header">
                <h2>Search Results</h2>
                <div class="results-count">
                    <?php echo count($search_results); ?> case(s) found
                </div>
            </div>

            <?php if (count($search_results) > 0): ?>
                <div class="table-container" data-aos="fade-up">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Case Number</th>
                                <th>Title</th>
                                <th>Parties</th>
                                <th>Type</th>
                                <th>Court</th>
                                <th>Status</th>
                                <th>Filed Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($search_results as $case): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($case['case_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($case['title']); ?></td>
                                    <td>
                                        <small>
                                            <strong>P:</strong> <?php echo htmlspecialchars($case['plaintiff_name']); ?><br>
                                            <strong>D:</strong> <?php echo htmlspecialchars($case['defendant_name']); ?>
                                        </small>
                                    </td>
                                    <td><?php echo ucfirst($case['case_type']); ?></td>
                                    <td><?php echo htmlspecialchars($case['court_name']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $case['status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($case['filing_date'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state" data-aos="fade-up">
                    <i class="fas fa-search"></i>
                    <h3>No Cases Found</h3>
                    <p>No public cases matched your search criteria. Try different search terms or contact the court registry for assistance.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Footer -->
    <footer>
        <div class="footer-container">
            <div class="footer-grid">
                <div class="footer-section">
                    <h3>Zambia Judiciary</h3>
                    <p>Committed to delivering justice with integrity, transparency, and excellence for all Zambian citizens.</p>
                </div>
                <div class="footer-section">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="index.php">Home</a></li>
                        <li><a href="#services">Services</a></li>
                        <li><a href="#about">About Us</a></li>
                        <li><a href="#contact">Contact</a></li>
                        <li><a href="public/login.php">System Login</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h3>Contact Info</h3>
                    <ul class="footer-links">
                        <li><i class="fas fa-map-marker-alt"></i> Supreme Court Building, Lusaka</li>
                        <li><i class="fas fa-phone"></i> +260 211 123 456</li>
                        <li><i class="fas fa-envelope"></i> info@judiciary.gov.zm</li>
                        <li><i class="fas fa-clock"></i> Mon-Fri: 8:00 AM - 5:00 PM</li>
                    </ul>
                </div>
            </div>
            <div class="copyright">
                <p>&copy; 2025 Unified Systems Group. All rights reserved.</p>
                <p style="margin-top: 0.5rem;">Republic of Zambia - Judiciary</p>
            </div>
        </div>
    </footer>

    <!-- AOS Animation Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js"></script>
    <script>
        // Initialize animations
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Mobile menu functionality
        const hamburgerMenu = document.getElementById('hamburgerMenu');
        const navLinks = document.getElementById('navLinks');
        const mobileOverlay = document.getElementById('mobileOverlay');

        function toggleMobileMenu() {
            hamburgerMenu.classList.toggle('active');
            navLinks.classList.toggle('active');
            mobileOverlay.classList.toggle('active');
            document.body.style.overflow = navLinks.classList.contains('active') ? 'hidden' : '';
        }

        hamburgerMenu.addEventListener('click', toggleMobileMenu);
        mobileOverlay.addEventListener('click', toggleMobileMenu);

        // Close mobile menu when clicking on a link
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 767) {
                    toggleMobileMenu();
                }
            });
        });

        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Enhance search form
        document.addEventListener('DOMContentLoaded', function() {
            const searchForm = document.querySelector('form');
            const searchInput = document.querySelector('input[name="search_query"]');
            
            if (searchForm && searchInput) {
                searchForm.addEventListener('submit', function(e) {
                    if (searchInput.value.trim().length < 2) {
                        e.preventDefault();
                        alert('Please enter at least 2 characters to search.');
                        searchInput.focus();
                    }
                });
            }
        });

        // Handle window resize
        window.addEventListener('resize', function() {
            if (window.innerWidth > 767) {
                hamburgerMenu.classList.remove('active');
                navLinks.classList.remove('active');
                mobileOverlay.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    </script>
</body>
</html>