<?php
// /lawyer/documents.php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['lawyer']);

$db = (new Database())->getConnection();
$lawyerId = $_SESSION['user_id'];

// Get the case ID from query
$caseId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$caseId) {
    die("Invalid Case ID.");
}

$stmtCase = $db->prepare("
    SELECT c.case_number, c.title, co.name AS court_name
    FROM cases c
    LEFT JOIN courts co ON co.id = c.court_id
    WHERE (c.plaintiff_lawyer_id = :lawyerId OR c.defendant_lawyer_id = :lawyerId)
      AND c.id = :caseId
    LIMIT 1
");
$stmtCase->execute(['lawyerId' => $lawyerId, 'caseId' => $caseId]);
$case = $stmtCase->fetch(PDO::FETCH_ASSOC);

if (!$case) die("Case not found or unauthorized access.");

// Handle document upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['document'])) {
    $title = trim($_POST['title']);
    $type  = trim($_POST['type']);
    $file  = $_FILES['document'];

    if ($file['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filename = time() . '_' . basename($file['name']);
        $targetPath = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            $stmtInsert = $db->prepare("INSERT INTO documents (case_id, title, document_type, file_path, uploaded_by) 
                                        VALUES (:case_id, :title, :type, :file_path, :uploaded_by)");
            $stmtInsert->execute([
                'case_id'=>$caseId,
                'title'=>$title,
                'type'=>$type,
                'file_path'=>$filename,
                'uploaded_by'=>$lawyerId
            ]);
            $msg = "Document uploaded successfully.";
        } else {
            $msg = "Failed to move uploaded file.";
        }
    } else {
        $msg = "File upload error.";
    }
}

// Fetch documents for this case
$stmtDocs = $db->prepare("SELECT * FROM documents WHERE case_id = :caseId ORDER BY uploaded_at DESC");
$stmtDocs->execute(['caseId'=>$caseId]);
$documents = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Case Documents — Lawyer Portal</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
.container{max-width:1100px;margin:20px auto;padding:0 15px;}
h1,h2{margin-bottom:12px;}
.table{width:100%;border-collapse:collapse;margin-top:16px;}
.table th, .table td{padding:12px;border-bottom:1px solid #ddd;text-align:left;}
.form-group{margin-bottom:10px;}
input, select{padding:8px;width:100%;border-radius:5px;border:1px solid #ccc;}
button{padding:8px 12px;background:#002147;color:#fff;border:none;border-radius:5px;cursor:pointer;}
button:hover{background:#003366;}
.msg{padding:10px;background:#e6ffe6;border:1px solid #52c41a;color:#333;margin-bottom:12px;border-radius:5px;}
a.download{color:#002147;text-decoration:none;}
a.download:hover{text-decoration:underline;}
</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
<h1>📑 Documents for Case: <?= htmlspecialchars($case['case_number']) ?> — <?= htmlspecialchars($case['title']) ?></h1>

<?php if(!empty($msg)): ?>
    <div class="msg"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<h2>Upload New Document</h2>
<form method="post" enctype="multipart/form-data">
    <div class="form-group">
        <label>Document Title</label>
        <input type="text" name="title" required>
    </div>
    <div class="form-group">
        <label>Document Type</label>
        <select name="type" required>
            <option value="Legal Brief">Legal Brief</option>
            <option value="Evidence">Evidence</option>
            <option value="Court Order">Court Order</option>
            <option value="Other">Other</option>
        </select>
    </div>
    <div class="form-group">
        <label>Select File</label>
        <input type="file" name="document" required>
    </div>
    <button type="submit">Upload</button>
</form>

<h2>All Documents</h2>
<table class="table">
<thead>
<tr>
<th>Title</th>
<th>Type</th>
<th>Uploaded At</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php if(!$documents): ?>
<tr><td colspan="4" style="text-align:center;">No documents found.</td></tr>
<?php else: ?>
<?php foreach($documents as $doc): ?>
<tr>
<td><?= htmlspecialchars($doc['title']) ?></td>
<td><?= htmlspecialchars($doc['document_type']) ?></td>
<td><?= htmlspecialchars(date('d-M-Y H:i', strtotime($doc['uploaded_at']))) ?></td>
<td><a href="../uploads/<?= urlencode($doc['file_path']) ?>" class="download" target="_blank">Download</a></td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
</body>
</html>
