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

// Handle document upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['document'])) {
    $file = $_FILES['document'];
    $title = trim($_POST['title']);
    
    if ($file['error'] === 0) {
        $file_name = time() . '_' . basename($file['name']);
        $target = "../uploads/" . $file_name;
        move_uploaded_file($file['tmp_name'], $target);
        
        // Insert into documents table using uploaded_by
        $stmt = $db->prepare("INSERT INTO documents (title, file_path, uploaded_by) VALUES (?, ?, ?)");
        $stmt->execute([$title, $file_name, $user_id]);
    }
}

// Fetch documents uploaded by this client
$stmt = $db->prepare("SELECT * FROM documents WHERE uploaded_by = ? ORDER BY uploaded_at DESC");
$stmt->execute([$user_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Documents - Zambia Judiciary System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
/* ----------------------- General Styles ----------------------- */
* { margin:0; padding:0; box-sizing:border-box; font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background:#f5f7fa; color:#333; }
header { background:#002147; color:white; padding:1rem 2rem; display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 10px rgba(0,0,0,0.2); position:sticky; top:0; z-index:1000; }
.logo { font-size:1.8rem; font-weight:bold; color:#f0c14b; display:flex; align-items:center; gap:10px; }
.logo::before { content:'⚖️'; font-size:1.5rem; }
.user-info { display:flex; align-items:center; gap:15px; }
.user-info span { color:#f0c14b; font-weight:500; }
.nav-links { display:flex; gap:1rem; margin:0 2rem; }
.nav-link { color:#f0c14b; text-decoration:none; padding:0.5rem 1rem; border-radius:5px; transition:all 0.3s ease; display:flex; align-items:center; gap:0.5rem; }
.nav-link:hover, .nav-link.active { background:#f0c14b; color:#002147; }
.logout-btn { background:#f0c14b; color:#002147; border:none; padding:8px 16px; border-radius:5px; cursor:pointer; font-weight:bold; text-decoration:none; display:flex; align-items:center; gap:5px; transition:all 0.3s ease; }
.logout-btn:hover { background:#e0b03b; transform:translateY(-1px); }
.main-content { padding:2rem; max-width:1400px; margin:0 auto; }
.welcome-section { background: linear-gradient(135deg, #002147 0%, #003366 100%); color:white; padding:2rem; border-radius:12px; margin-bottom:2rem; position:relative; overflow:hidden; }
.welcome-section::before { content:''; position:absolute; top:0; left:0; right:0; bottom:0; background:url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" opacity="0.05"><path fill="%23f0c14b" d="M0,0h1200v800H0V0z M600,400l300,300V100L600,400z M300,100v600l300-300L300,100z"/></svg>'); background-size:cover; }
.welcome-section h1 { font-size:2.2rem; margin-bottom:0.5rem; position:relative; }
.welcome-section p { font-size:1.1rem; opacity:0.9; position:relative; }

/* ----------------------- Upload Form ----------------------- */
.upload-form {
    background:white;
    padding:1.5rem;
    border-radius:12px;
    box-shadow:0 5px 20px rgba(0,0,0,0.08);
    margin-bottom:2rem;
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:10px;
}
.upload-form input[type="text"], .upload-form input[type="file"] {
    padding:10px;
    border-radius:5px;
    border:1px solid #ccc;
    flex:1 1 200px;
}
.upload-form button {
    background:#f0c14b;
    color:#002147;
    border:none;
    padding:10px 20px;
    border-radius:5px;
    cursor:pointer;
    font-weight:bold;
    transition:all 0.3s ease;
}
.upload-form button:hover {
    background:#e0b03b;
    transform:translateY(-1px);
}

/* ----------------------- Table Styles ----------------------- */
.table-section { background:white; border-radius:12px; box-shadow:0 5px 20px rgba(0,0,0,0.08); overflow:hidden; margin-bottom:2rem; }
.table-header { background:linear-gradient(135deg, #002147 0%, #003366 100%); color:white; padding:1.5rem; }
.table-header h2 { margin:0; font-size:1.5rem; display:flex; align-items:center; gap:10px; }
.table-container { overflow-x:auto; }
.data-table { width:100%; border-collapse:collapse; min-width:600px; }
.data-table th { background-color:#f8f9fa; padding:1rem 1.25rem; text-align:left; border-bottom:1px solid #eaeaea; color:#002147; font-weight:600; }
.data-table td { padding:1rem 1.25rem; border-bottom:1px solid #f0f0f0; }
.data-table tr:hover { background-color:#f9f9f9; }
.status-badge { padding:0.5rem 1rem; border-radius:20px; font-size:0.85rem; font-weight:bold; text-transform:uppercase; letter-spacing:0.5px; }

/* ----------------------- Footer ----------------------- */
footer { background:#002147; color:white; text-align:center; padding:2rem; margin-top:3rem; }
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
            <a href="documents.php" class="nav-link active"><i class="fas fa-file-alt"></i> Documents</a>
        </div>
        <a href="../includes/logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</header>

<div class="main-content">
    <section class="welcome-section">
        <h1><i class="fas fa-file-alt"></i> My Documents</h1>
        <p>View and upload legal documents related to your cases.</p>
    </section>

    <!-- Upload Form -->
    <form method="POST" enctype="multipart/form-data" class="upload-form">
        <input type="text" name="title" placeholder="Document Title" required>
        <input type="file" name="document" required>
        <button type="submit"><i class="fas fa-upload"></i> Upload</button>
    </form>

    <!-- Documents Table -->
    <div class="table-section">
        <div class="table-header"><h2><i class="fas fa-file-alt"></i> Uploaded Documents</h2></div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Date Uploaded</th>
                        <th>File</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(count($documents) > 0): ?>
                    <?php foreach($documents as $doc): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($doc['title']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($doc['created_at'])); ?></td>
                            <td>
                                <a href="../uploads/<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" style="color:#002147;">
                                    <i class="fas fa-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="3" style="text-align:center; padding:2rem; color:#666;">No documents uploaded yet.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
