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

// Get courts for dropdown
try {
    $courts_stmt = $db->prepare("SELECT id, name, type FROM courts WHERE is_active = 1 ORDER BY name");
    $courts_stmt->execute();
    $courts = $courts_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courts = [];
}

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        // Validate required fields
        $required_fields = ['title', 'case_type', 'court_id', 'plaintiff_name', 'defendant_name', 'description'];
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                throw new Exception("Please fill in all required fields.");
            }
        }

        // Get court code for case number generation
        $court_stmt = $db->prepare("SELECT court_code FROM courts WHERE id = ?");
        $court_stmt->execute([$_POST['court_id']]);
        $court = $court_stmt->fetch();
        
        if (!$court) {
            throw new Exception("Invalid court selected.");
        }

        // Generate case number using auth method
        $auth = new Auth();
        $case_number = $auth->generateCaseNumber($court['court_code'], $_POST['case_type']);

        // Insert case
        $stmt = $db->prepare("
            INSERT INTO cases (
                case_number, title, description, case_type, status, priority,
                plaintiff_name, defendant_name, filing_date, court_id, 
                created_by, is_public
            ) VALUES (?, ?, ?, ?, 'filed', 'medium', ?, ?, ?, ?, ?, 1)
        ");
        
        $stmt->execute([
            $case_number,
            $_POST['title'],
            $_POST['description'],
            $_POST['case_type'],
            $_POST['plaintiff_name'],
            $_POST['defendant_name'],
            $_POST['filing_date'],
            $_POST['court_id'],
            $user_id
        ]);

        $case_id = $db->lastInsertId();

        // Handle file uploads
        if (!empty($_FILES['documents']['name'][0])) {
            $upload_dir = "../assets/uploads/cases/" . $case_id . "/";
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            foreach ($_FILES['documents']['name'] as $key => $name) {
                if ($_FILES['documents']['error'][$key] === UPLOAD_ERR_OK) {
                    $tmp_name = $_FILES['documents']['tmp_name'][$key];
                    $file_path = $upload_dir . basename($name);
                    
                    if (move_uploaded_file($tmp_name, $file_path)) {
                        // Insert document record
                        $doc_stmt = $db->prepare("
                            INSERT INTO documents (case_id, document_name, file_path, file_type, file_size, description, uploaded_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $doc_stmt->execute([
                            $case_id,
                            $name,
                            "cases/" . $case_id . "/" . $name,
                            $_FILES['documents']['type'][$key],
                            $_FILES['documents']['size'][$key],
                            $_POST['document_descriptions'][$key] ?? 'Supporting document',
                            $user_id
                        ]);
                    }
                }
            }
        }

        // Log activity
        $auth->logActivity($user_id, 'CASE_FILED', "Client filed new case: {$case_number}");

        $db->commit();

        $message = "Case filed successfully! Your case number is: <strong>{$case_number}</strong>";
        $message_type = 'success';

    } catch (Exception $e) {
        $db->rollBack();
        $message = "Error filing case: " . $e->getMessage();
        $message_type = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>File New Case - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reuse styles from dashboard with additions for forms */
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
            max-width: 1200px;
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

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        .required::after {
            content: " *";
            color: #ff4d4f;
        }

        .file-upload {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            transition: border-color 0.3s ease;
        }

        .file-upload:hover {
            border-color: #002147;
        }

        .file-upload i {
            font-size: 3rem;
            color: #002147;
            margin-bottom: 1rem;
        }

        .file-list {
            margin-top: 1rem;
        }

        .file-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem;
            background: #f8f9fa;
            border-radius: 6px;
            margin-bottom: 0.5rem;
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

        .btn-success {
            background: #52c41a;
        }

        .btn-success:hover {
            background: #389e0d;
        }

        .btn-outline {
            background: transparent;
            border: 2px solid #002147;
            color: #002147;
        }

        .btn-outline:hover {
            background: #002147;
            color: white;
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

            .form-row {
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
                <a href="my_cases.php" class="nav-link"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="file_case.php" class="nav-link active"><i class="fas fa-plus-circle"></i> File New Case</a>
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
            <h1><i class="fas fa-plus-circle"></i> File New Case</h1>
            <p>Submit a new case to the Zambia Judiciary system. Fill in all required information accurately.</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Case Filing Form -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-gavel"></i> Case Information</h2>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" id="caseForm">
                    <!-- Case Details -->
                    <div class="form-group">
                        <label class="form-label required" for="title">Case Title</label>
                        <input type="text" id="title" name="title" class="form-control" 
                               placeholder="Enter a clear and descriptive title for your case" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label required" for="case_type">Case Type</label>
                            <select id="case_type" name="case_type" class="form-control" required>
                                <option value="">Select Case Type</option>
                                <option value="civil">Civil</option>
                                <option value="criminal">Criminal</option>
                                <option value="commercial">Commercial</option>
                                <option value="family">Family</option>
                                <option value="constitutional">Constitutional</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label required" for="court_id">Court/Jurisdiction</label>
                            <select id="court_id" name="court_id" class="form-control" required>
                                <option value="">Select Court</option>
                                <?php foreach ($courts as $court): ?>
                                    <option value="<?php echo $court['id']; ?>">
                                        <?php echo htmlspecialchars($court['name'] . ' (' . ucfirst($court['type']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label required" for="description">Case Description</label>
                        <textarea id="description" name="description" class="form-control" 
                                  placeholder="Provide a detailed description of your case, including the facts and circumstances..."
                                  required></textarea>
                    </div>

                    <!-- Parties Information -->
                    <h3 style="color: #002147; margin: 2rem 0 1rem 0; padding-bottom: 0.5rem; border-bottom: 2px solid #f0c14b;">
                        <i class="fas fa-users"></i> Parties Information
                    </h3>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label required" for="plaintiff_name">Plaintiff/Complainant Name</label>
                            <input type="text" id="plaintiff_name" name="plaintiff_name" class="form-control" 
                                   placeholder="Your name or organization name" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label required" for="defendant_name">Defendant/Respondent Name</label>
                            <input type="text" id="defendant_name" name="defendant_name" class="form-control" 
                                   placeholder="Name of the party you are filing against" required>
                        </div>
                    </div>

                    <!-- Filing Details -->
                    <h3 style="color: #002147; margin: 2rem 0 1rem 0; padding-bottom: 0.5rem; border-bottom: 2px solid #f0c14b;">
                        <i class="fas fa-calendar-alt"></i> Filing Details
                    </h3>

                    <div class="form-group">
                        <label class="form-label required" for="filing_date">Filing Date</label>
                        <input type="date" id="filing_date" name="filing_date" class="form-control" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <!-- Supporting Documents -->
                    <h3 style="color: #002147; margin: 2rem 0 1rem 0; padding-bottom: 0.5rem; border-bottom: 2px solid #f0c14b;">
                        <i class="fas fa-file-upload"></i> Supporting Documents
                    </h3>

                    <div class="form-group">
                        <div class="file-upload">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <h4>Upload Supporting Documents</h4>
                            <p>Upload evidence, affidavits, or other supporting documents (PDF, JPG, PNG, DOC)</p>
                            <input type="file" id="documents" name="documents[]" multiple 
                                   accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" 
                                   style="margin-top: 1rem;">
                        </div>
                        <div class="file-list" id="fileList"></div>
                    </div>

                    <!-- Terms and Conditions -->
                    <div class="form-group">
                        <div style="background: #f8f9fa; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #002147;">
                            <h4 style="color: #002147; margin-bottom: 1rem;">
                                <i class="fas fa-exclamation-triangle"></i> Important Information
                            </h4>
                            <ul style="color: #666; line-height: 1.6;">
                                <li>All information provided must be accurate and truthful</li>
                                <li>False information may lead to legal consequences</li>
                                <li>You will receive a case reference number upon successful submission</li>
                                <li>Case processing may take 3-5 business days</li>
                                <li>You will be notified via email about your case status</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="form-group" style="text-align: center; margin-top: 2rem;">
                        <button type="submit" class="btn btn-success" style="padding: 1rem 2rem; font-size: 1.1rem;">
                            <i class="fas fa-paper-plane"></i> Submit Case
                        </button>
                        <a href="dashboard.php" class="btn btn-outline" style="margin-left: 1rem;">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // File upload preview
        document.getElementById('documents').addEventListener('change', function(e) {
            const fileList = document.getElementById('fileList');
            fileList.innerHTML = '';

            for (let file of this.files) {
                const fileItem = document.createElement('div');
                fileItem.className = 'file-item';
                fileItem.innerHTML = `
                    <div>
                        <strong>${file.name}</strong>
                        <div style="font-size: 0.85rem; color: #666;">
                            ${(file.size / 1024 / 1024).toFixed(2)} MB
                        </div>
                    </div>
                    <div style="color: #52c41a;">
                        <i class="fas fa-check-circle"></i> Ready to upload
                    </div>
                `;
                fileList.appendChild(fileItem);
            }
        });

        // Form validation
        document.getElementById('caseForm').addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let valid = true;

            for (let field of requiredFields) {
                if (!field.value.trim()) {
                    valid = false;
                    field.style.borderColor = '#ff4d4f';
                } else {
                    field.style.borderColor = '#ddd';
                }
            }

            if (!valid) {
                e.preventDefault();
                alert('Please fill in all required fields marked with *');
            }
        });

        // Set minimum date to today
        document.getElementById('filing_date').min = new Date().toISOString().split('T')[0];
    </script>
</body>
</html>