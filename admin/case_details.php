<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/config.php';

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['admin']);

$admin_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get case ID from URL
$case_id = $_GET['id'] ?? 0;

if (!$case_id) {
    header('Location: cases.php');
    exit;
}

// Handle form actions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_case'])) {
        try {
            $stmt = $db->prepare("
                UPDATE cases 
                SET title = ?, description = ?, case_type = ?, status = ?, priority = ?,
                    plaintiff_name = ?, defendant_name = ?, plaintiff_lawyer_id = ?, defendant_lawyer_id = ?,
                    court_id = ?, assigned_judge_id = ?, assigned_clerk_id = ?, filing_fee = ?
                WHERE id = ?
            ");
            
            $stmt->execute([
                $_POST['title'],
                $_POST['description'],
                $_POST['case_type'],
                $_POST['status'],
                $_POST['priority'],
                $_POST['plaintiff_name'],
                $_POST['defendant_name'],
                $_POST['plaintiff_lawyer_id'] ?: null,
                $_POST['defendant_lawyer_id'] ?: null,
                $_POST['court_id'],
                $_POST['assigned_judge_id'] ?: null,
                $_POST['assigned_clerk_id'] ?: null,
                $_POST['filing_fee'] ?: 0,
                $case_id
            ]);
            
            $message = "Case updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating case: " . $e->getMessage();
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
                $_SESSION['user_id']
            ]);
            
            $message = "Hearing scheduled successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error scheduling hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['upload_document'])) {
        try {
            $upload_dir = '../uploads/cases/' . $case_id . '/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $file_name = $_FILES['document']['name'];
            $file_tmp = $_FILES['document']['tmp_name'];
            $file_size = $_FILES['document']['size'];
            $file_error = $_FILES['document']['error'];
            
            if ($file_error === 0) {
                $file_path = $upload_dir . basename($file_name);
                
                if (move_uploaded_file($file_tmp, $file_path)) {
                    $stmt = $db->prepare("
                        INSERT INTO documents (case_id, document_name, file_path, file_size, uploaded_by)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    
                    $stmt->execute([
                        $case_id,
                        $file_name,
                        $file_path,
                        $file_size,
                        $_SESSION['user_id']
                    ]);
                    
                    $message = "Document uploaded successfully!";
                    $message_type = 'success';
                } else {
                    $message = "Error uploading document";
                    $message_type = 'error';
                }
            } else {
                $message = "File upload error: " . $file_error;
                $message_type = 'error';
            }
        } catch (Exception $e) {
            $message = "Error uploading document: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get case details
try {
    $case_query = "
        SELECT c.*, co.name as court_name, co.court_code,
               u1.first_name as judge_first_name, u1.last_name as judge_last_name,
               u2.first_name as clerk_first_name, u2.last_name as clerk_last_name,
               pl.first_name as plaintiff_lawyer_first, pl.last_name as plaintiff_lawyer_last,
               dl.first_name as defendant_lawyer_first, dl.last_name as defendant_lawyer_last,
               creator.first_name as created_by_first, creator.last_name as created_by_last
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id 
        LEFT JOIN users u1 ON c.assigned_judge_id = u1.id
        LEFT JOIN users u2 ON c.assigned_clerk_id = u2.id
        LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
        LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
        LEFT JOIN users creator ON c.created_by = creator.id
        WHERE c.id = ?
    ";
    
    $stmt = $db->prepare($case_query);
    $stmt->execute([$case_id]);
    $case = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$case) {
        header('Location: cases.php');
        exit;
    }
} catch (Exception $e) {
    $case = null;
}

// Get case hearings
try {
    $hearings_query = "
        SELECT h.*, u.first_name, u.last_name 
        FROM hearings h 
        LEFT JOIN users u ON h.created_by = u.id 
        WHERE h.case_id = ? 
        ORDER BY h.hearing_date DESC
    ";
    $stmt = $db->prepare($hearings_query);
    $stmt->execute([$case_id]);
    $hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $hearings = [];
}

// Get case documents
try {
    $documents_query = "
        SELECT d.*, u.first_name, u.last_name 
        FROM documents d 
        LEFT JOIN users u ON d.uploaded_by = u.id 
        WHERE d.case_id = ? 
        ORDER BY d.uploaded_at DESC
    ";
    $stmt = $db->prepare($documents_query);
    $stmt->execute([$case_id]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $documents = [];
}

// Get case timeline/audit trail
try {
    $timeline_query = "
        SELECT al.*, u.first_name, u.last_name 
        FROM audit_logs al 
        LEFT JOIN users u ON al.user_id = u.id 
        WHERE al.description LIKE ? 
        ORDER BY al.created_at DESC
    ";
    $stmt = $db->prepare($timeline_query);
    $stmt->execute(["%Case {$case['case_number']}%"]);
    $timeline = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $timeline = [];
}

// Get courts, judges, and lawyers for dropdowns
try {
    $courts_query = "SELECT id, name, court_code FROM courts WHERE is_active = 1 ORDER BY name";
    $courts_stmt = $db->prepare($courts_query);
    $courts_stmt->execute();
    $courts = $courts_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $judges_query = "SELECT id, first_name, last_name FROM users WHERE role = 'judge' AND is_active = 1 ORDER BY first_name";
    $judges_stmt = $db->prepare($judges_query);
    $judges_stmt->execute();
    $judges = $judges_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $lawyers_query = "SELECT id, first_name, last_name FROM users WHERE role = 'lawyer' AND is_active = 1 ORDER BY first_name";
    $lawyers_stmt = $db->prepare($lawyers_query);
    $lawyers_stmt->execute();
    $lawyers = $lawyers_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $clerks_query = "SELECT id, first_name, last_name FROM users WHERE role = 'clerk' AND is_active = 1 ORDER BY first_name";
    $clerks_stmt = $db->prepare($clerks_query);
    $clerks_stmt->execute();
    $clerks = $clerks_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    $courts = $judges = $lawyers = $clerks = [];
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
        /* Reuse styles from cases.php and add detail-specific styles */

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

        .logo::before {
            content: '⚖️';
            font-size: 1.5rem;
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

        .table-container {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1200px;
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

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .btn-danger {
            background: #ff4d4f;
        }

        .btn-danger:hover {
            background: #d9363e;
        }

        /* Case-specific styles */
        .case-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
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
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #f0c14b;
            display: block;
        }
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-filed {
            background-color: #e6f7ff;
            color: #1890ff;
        }
        
        .status-under_review {
            background-color: #fff7e6;
            color: #fa8c16;
        }
        
        .status-scheduled {
            background-color: #f6ffed;
            color: #52c41a;
        }
        
        .status-in_progress {
            background-color: #f9f0ff;
            color: #722ed1;
        }
        
        .status-adjourned {
            background-color: #fff2f0;
            color: #ff4d4f;
        }
        
        .status-decided {
            background-color: #f6ffed;
            color: #52c41a;
        }
        
        .priority-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: bold;
        }
        
        .priority-high {
            background-color: #fff2f0;
            color: #ff4d4f;
        }
        
        .priority-medium {
            background-color: #fff7e6;
            color: #fa8c16;
        }
        
        .priority-low {
            background-color: #f6ffed;
            color: #52c41a;
        }

        .priority-urgent {
            background-color: #f5222d;
            color: white;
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
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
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

            .form-row, .filter-row {
                grid-template-columns: 1fr;
            }

            .data-table {
                font-size: 0.9rem;
            }

            .action-buttons {
                flex-direction: column;
            }

            .case-stats {
                grid-template-columns: 1fr 1fr;
            }
        }

        footer {
            background: #002147;
            color: white;
            text-align: center;
            padding: 2rem;
            margin-top: 3rem;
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
            max-width: 500px;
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
        }

        .modal-footer {
            padding: 1rem 2rem;
            background: #f8f9fa;
            border-radius: 0 0 12px 12px;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        /* Bulk Actions */
        .bulk-actions {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
            display: none;
        }

        .bulk-actions.active {
            display: block;
        }

        .bulk-action-row {
            display: grid;
            grid-template-columns: auto 1fr auto auto;
            gap: 1rem;
            align-items: end;
        }

        .selected-count {
            background: #002147;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Checkbox in table */
        .case-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        /* Document upload styles */
        .document-upload {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            margin-bottom: 1rem;
            transition: border-color 0.3s ease;
        }

        .document-upload:hover {
            border-color: #002147;
        }

        .document-upload i {
            font-size: 3rem;
            color: #002147;
            margin-bottom: 1rem;
        }

        .document-list {
            list-style: none;
        }

        .document-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #eee;
        }

        .document-item:last-child {
            border-bottom: none;
        }

        .document-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .document-icon {
            color: #002147;
            font-size: 1.5rem;
        }

        /* Hearing styles */
        .hearing-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
        }

        .hearing-date {
            font-weight: bold;
            color: #002147;
            font-size: 1.1rem;
        }

        .hearing-purpose {
            color: #666;
            margin: 0.5rem 0;
        }

        /* Timeline styles */
        .timeline {
            position: relative;
            padding-left: 2rem;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #002147;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #002147;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #002147;
        }

        .timeline-date {
            font-weight: bold;
            color: #002147;
            font-size: 0.9rem;
        }

        .timeline-content {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .case-header {
            background: linear-gradient(135deg, #002147 0%, #003366 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
        }

        .case-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }

        .case-title {
            font-size: 1.5rem;
            opacity: 0.9;
            margin-bottom: 1rem;
        }

        .case-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 0.9rem;
            opacity: 0.8;
            margin-bottom: 0.25rem;
        }

        .meta-value {
            font-weight: bold;
            font-size: 1.1rem;
        }

        .tab-navigation {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .tab-buttons {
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
            border-bottom-color: #002147;
            background: white;
        }

        .tab-content {
            display: none;
            padding: 2rem;
        }

        .tab-content.active {
            display: block;
        }

        .two-column {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        .document-upload {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            margin-bottom: 2rem;
            transition: border-color 0.3s ease;
        }

        .document-upload:hover {
            border-color: #002147;
        }

        .document-upload i {
            font-size: 3rem;
            color: #002147;
            margin-bottom: 1rem;
        }

        .document-list {
            list-style: none;
        }

        .document-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #eee;
            transition: background-color 0.3s ease;
        }

        .document-item:hover {
            background-color: #f8f9fa;
        }

        .document-item:last-child {
            border-bottom: none;
        }

        .document-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .document-icon {
            color: #002147;
            font-size: 1.5rem;
        }

        .document-details {
            display: flex;
            flex-direction: column;
        }

        .document-name {
            font-weight: 600;
            color: #002147;
        }

        .document-meta {
            font-size: 0.9rem;
            color: #666;
        }

        .hearing-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid #002147;
        }

        .hearing-date {
            font-weight: bold;
            color: #002147;
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }

        .hearing-purpose {
            color: #666;
            margin-bottom: 0.5rem;
        }

        .hearing-meta {
            font-size: 0.9rem;
            color: #999;
        }

        .timeline {
            position: relative;
            padding-left: 2rem;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #002147;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #002147;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #002147;
        }

        .timeline-date {
            font-weight: bold;
            color: #002147;
            font-size: 0.9rem;
        }

        .timeline-content {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .timeline-user {
            font-weight: 600;
            color: #002147;
        }

        @media (max-width: 768px) {
            .two-column {
                grid-template-columns: 1fr;
            }
            
            .tab-buttons {
                flex-direction: column;
            }
            
            .case-meta {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Admin Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Users</a>
                <a href="cases.php" class="nav-link"><i class="fas fa-gavel"></i> Cases</a>
                <a href="courts.php" class="nav-link"><i class="fas fa-balance-scale"></i> Courts</a>
                <a href="reports.php" class="nav-link"><i class="fas fa-chart-bar"></i> Reports</a>
            </div>
            <span>Welcome, <?php echo htmlspecialchars($admin_name); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Case Header -->
        <div class="case-header">
            <div class="case-number"><?php echo htmlspecialchars($case['case_number']); ?></div>
            <div class="case-title"><?php echo htmlspecialchars($case['title']); ?></div>
            <div class="case-meta">
                <div class="meta-item">
                    <span class="meta-label">Status</span>
                    <span class="meta-value status-badge status-<?php echo $case['status']; ?>">
                        <?php echo ucfirst(str_replace('_', ' ', $case['status'])); ?>
                    </span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Priority</span>
                    <span class="meta-value priority-badge priority-<?php echo $case['priority']; ?>">
                        <?php echo ucfirst($case['priority']); ?>
                    </span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Case Type</span>
                    <span class="meta-value"><?php echo ucfirst($case['case_type']); ?></span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Court</span>
                    <span class="meta-value"><?php echo htmlspecialchars($case['court_name']); ?></span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Filed Date</span>
                    <span class="meta-value"><?php echo date('F j, Y', strtotime($case['filing_date'])); ?></span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Assigned Judge</span>
                    <span class="meta-value">
                        <?php echo $case['judge_first_name'] ? 
                            htmlspecialchars($case['judge_first_name'] . ' ' . $case['judge_last_name']) : 
                            'Not Assigned'; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Tab Navigation -->
        <div class="tab-navigation">
            <div class="tab-buttons">
                <button class="tab-button active" onclick="openTab('overview')">
                    <i class="fas fa-info-circle"></i> Case Overview
                </button>
                <button class="tab-button" onclick="openTab('hearings')">
                    <i class="fas fa-calendar-alt"></i> Hearings
                </button>
                <button class="tab-button" onclick="openTab('documents')">
                    <i class="fas fa-file-alt"></i> Documents
                </button>
                <button class="tab-button" onclick="openTab('timeline')">
                    <i class="fas fa-history"></i> Timeline
                </button>
            </div>

            <!-- Overview Tab -->
            <div id="overview" class="tab-content active">
                <div class="two-column">
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-edit"></i> Edit Case Details</h2>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="form-group">
                                        <label class="form-label" for="title">Case Title</label>
                                        <input type="text" id="title" name="title" class="form-control" 
                                               value="<?php echo htmlspecialchars($case['title']); ?>" required>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label" for="case_type">Case Type</label>
                                            <select id="case_type" name="case_type" class="form-control" required>
                                                <option value="civil" <?php echo $case['case_type'] === 'civil' ? 'selected' : ''; ?>>Civil</option>
                                                <option value="criminal" <?php echo $case['case_type'] === 'criminal' ? 'selected' : ''; ?>>Criminal</option>
                                                <option value="commercial" <?php echo $case['case_type'] === 'commercial' ? 'selected' : ''; ?>>Commercial</option>
                                                <option value="family" <?php echo $case['case_type'] === 'family' ? 'selected' : ''; ?>>Family</option>
                                                <option value="constitutional" <?php echo $case['case_type'] === 'constitutional' ? 'selected' : ''; ?>>Constitutional</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="status">Status</label>
                                            <select id="status" name="status" class="form-control" required>
                                                <option value="filed" <?php echo $case['status'] === 'filed' ? 'selected' : ''; ?>>Filed</option>
                                                <option value="under_review" <?php echo $case['status'] === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                                                <option value="scheduled" <?php echo $case['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                                <option value="in_progress" <?php echo $case['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                                <option value="adjourned" <?php echo $case['status'] === 'adjourned' ? 'selected' : ''; ?>>Adjourned</option>
                                                <option value="decided" <?php echo $case['status'] === 'decided' ? 'selected' : ''; ?>>Decided</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label" for="priority">Priority</label>
                                            <select id="priority" name="priority" class="form-control" required>
                                                <option value="low" <?php echo $case['priority'] === 'low' ? 'selected' : ''; ?>>Low</option>
                                                <option value="medium" <?php echo $case['priority'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                                <option value="high" <?php echo $case['priority'] === 'high' ? 'selected' : ''; ?>>High</option>
                                                <option value="urgent" <?php echo $case['priority'] === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="court_id">Court</label>
                                            <select id="court_id" name="court_id" class="form-control" required>
                                                <?php foreach ($courts as $court): ?>
                                                    <option value="<?php echo $court['id']; ?>" 
                                                        <?php echo $court['id'] == $case['court_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($court['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label" for="description">Case Description</label>
                                        <textarea id="description" name="description" class="form-control" rows="4"><?php echo htmlspecialchars($case['description']); ?></textarea>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label" for="plaintiff_name">Plaintiff/Complainant</label>
                                            <input type="text" id="plaintiff_name" name="plaintiff_name" class="form-control" 
                                                   value="<?php echo htmlspecialchars($case['plaintiff_name']); ?>" required>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="defendant_name">Defendant/Respondent</label>
                                            <input type="text" id="defendant_name" name="defendant_name" class="form-control" 
                                                   value="<?php echo htmlspecialchars($case['defendant_name']); ?>" required>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label" for="plaintiff_lawyer_id">Plaintiff Lawyer</label>
                                            <select id="plaintiff_lawyer_id" name="plaintiff_lawyer_id" class="form-control">
                                                <option value="">Select Lawyer</option>
                                                <?php foreach ($lawyers as $lawyer): ?>
                                                    <option value="<?php echo $lawyer['id']; ?>"
                                                        <?php echo $lawyer['id'] == $case['plaintiff_lawyer_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($lawyer['first_name'] . ' ' . $lawyer['last_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="defendant_lawyer_id">Defendant Lawyer</label>
                                            <select id="defendant_lawyer_id" name="defendant_lawyer_id" class="form-control">
                                                <option value="">Select Lawyer</option>
                                                <?php foreach ($lawyers as $lawyer): ?>
                                                    <option value="<?php echo $lawyer['id']; ?>"
                                                        <?php echo $lawyer['id'] == $case['defendant_lawyer_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($lawyer['first_name'] . ' ' . $lawyer['last_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label" for="assigned_judge_id">Assigned Judge</label>
                                            <select id="assigned_judge_id" name="assigned_judge_id" class="form-control">
                                                <option value="">Select Judge</option>
                                                <?php foreach ($judges as $judge): ?>
                                                    <option value="<?php echo $judge['id']; ?>"
                                                        <?php echo $judge['id'] == $case['assigned_judge_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($judge['first_name'] . ' ' . $judge['last_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="assigned_clerk_id">Assigned Clerk</label>
                                            <select id="assigned_clerk_id" name="assigned_clerk_id" class="form-control">
                                                <option value="">Select Clerk</option>
                                                <?php foreach ($clerks as $clerk): ?>
                                                    <option value="<?php echo $clerk['id']; ?>"
                                                        <?php echo $clerk['id'] == $case['assigned_clerk_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($clerk['first_name'] . ' ' . $clerk['last_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label" for="filing_fee">Filing Fee (ZMW)</label>
                                        <input type="number" id="filing_fee" name="filing_fee" class="form-control" 
                                               step="0.01" min="0" value="<?php echo $case['filing_fee']; ?>">
                                    </div>

                                    <div class="form-group">
                                        <button type="submit" name="update_case" class="btn btn-success">
                                            <i class="fas fa-save"></i> Update Case
                                        </button>
                                        <a href="cases.php" class="btn">
                                            <i class="fas fa-arrow-left"></i> Back to Cases
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-users"></i> Parties Information</h2>
                            </div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label class="form-label">Plaintiff/Complainant</label>
                                    <div class="form-control" style="background: #f8f9fa;">
                                        <strong><?php echo htmlspecialchars($case['plaintiff_name']); ?></strong>
                                        <?php if ($case['plaintiff_lawyer_first']): ?>
                                            <br><small>Represented by: <?php echo htmlspecialchars($case['plaintiff_lawyer_first'] . ' ' . $case['plaintiff_lawyer_last']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Defendant/Respondent</label>
                                    <div class="form-control" style="background: #f8f9fa;">
                                        <strong><?php echo htmlspecialchars($case['defendant_name']); ?></strong>
                                        <?php if ($case['defendant_lawyer_first']): ?>
                                            <br><small>Represented by: <?php echo htmlspecialchars($case['defendant_lawyer_first'] . ' ' . $case['defendant_lawyer_last']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Assigned Court Personnel</label>
                                    <div class="form-control" style="background: #f8f9fa;">
                                        <?php if ($case['judge_first_name']): ?>
                                            <strong>Judge:</strong> <?php echo htmlspecialchars($case['judge_first_name'] . ' ' . $case['judge_last_name']); ?><br>
                                        <?php endif; ?>
                                        <?php if ($case['clerk_first_name']): ?>
                                            <strong>Clerk:</strong> <?php echo htmlspecialchars($case['clerk_first_name'] . ' ' . $case['clerk_last_name']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Case Created By</label>
                                    <div class="form-control" style="background: #f8f9fa;">
                                        <?php echo htmlspecialchars($case['created_by_first'] . ' ' . $case['created_by_last']); ?>
                                        on <?php echo date('F j, Y g:i A', strtotime($case['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hearings Tab -->
            <div id="hearings" class="tab-content">
                <div class="two-column">
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-calendar-plus"></i> Schedule New Hearing</h2>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="add_hearing">
                                    <div class="form-group">
                                        <label class="form-label" for="hearing_date">Hearing Date & Time</label>
                                        <input type="datetime-local" id="hearing_date" name="hearing_date" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="purpose">Purpose</label>
                                        <input type="text" id="purpose" name="purpose" class="form-control" 
                                               placeholder="e.g., Preliminary Hearing, Trial, Motion Hearing" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="location">Location</label>
                                        <input type="text" id="location" name="location" class="form-control" 
                                               placeholder="Courtroom number or virtual meeting link" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="notes">Notes</label>
                                        <textarea id="notes" name="notes" class="form-control" rows="3" 
                                                  placeholder="Additional notes about the hearing"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-calendar-plus"></i> Schedule Hearing
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-list"></i> Scheduled Hearings (<?php echo count($hearings); ?>)</h2>
                            </div>
                            <div class="card-body">
                                <?php if (count($hearings) > 0): ?>
                                    <?php foreach ($hearings as $hearing): ?>
                                        <div class="hearing-item">
                                            <div class="hearing-date">
                                                <i class="fas fa-calendar-alt"></i>
                                                <?php echo date('F j, Y g:i A', strtotime($hearing['hearing_date'])); ?>
                                            </div>
                                            <div class="hearing-purpose">
                                                <strong>Purpose:</strong> <?php echo htmlspecialchars($hearing['purpose']); ?>
                                            </div>
                                            <div class="hearing-meta">
                                                <strong>Location:</strong> <?php echo htmlspecialchars($hearing['location']); ?>
                                                <?php if ($hearing['notes']): ?>
                                                    <br><strong>Notes:</strong> <?php echo htmlspecialchars($hearing['notes']); ?>
                                                <?php endif; ?>
                                                <br><small>Scheduled by: <?php echo htmlspecialchars($hearing['first_name'] . ' ' . $hearing['last_name']); ?></small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div style="text-align: center; padding: 2rem; color: #666;">
                                        <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                        No hearings scheduled yet.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Documents Tab -->
            <div id="documents" class="tab-content">
                <div class="two-column">
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-upload"></i> Upload Document</h2>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="upload_document">
                                    <div class="document-upload">
                                        <i class="fas fa-cloud-upload-alt"></i>
                                        <h3>Upload Case Document</h3>
                                        <p>Supported files: PDF, DOC, DOCX, JPG, PNG (Max: 10MB)</p>
                                        <input type="file" name="document" class="form-control" required 
                                               accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                    </div>
                                    <div class="form-group">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-upload"></i> Upload Document
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="card">
                            <div class="card-header">
                                <h2><i class="fas fa-files"></i> Case Documents (<?php echo count($documents); ?>)</h2>
                            </div>
                            <div class="card-body">
                                <?php if (count($documents) > 0): ?>
                                    <ul class="document-list">
                                        <?php foreach ($documents as $document): ?>
                                            <li class="document-item">
                                                <div class="document-info">
                                                    <i class="fas fa-file-pdf document-icon"></i>
                                                    <div class="document-details">
                                                        <span class="document-name"><?php echo htmlspecialchars($document['document_name']); ?></span>
                                                        <span class="document-meta">
                                                            Uploaded by <?php echo htmlspecialchars($document['first_name'] . ' ' . $document['last_name']); ?> 
                                                            on <?php echo date('M j, Y g:i A', strtotime($document['uploaded_at'])); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="action-buttons">
                                                    <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                                                       class="btn btn-info btn-sm" target="_blank" download>
                                                        <i class="fas fa-download"></i> Download
                                                    </a>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <div style="text-align: center; padding: 2rem; color: #666;">
                                        <i class="fas fa-file-alt" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                        No documents uploaded yet.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Timeline Tab -->
            <div id="timeline" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Case Timeline & Audit Trail</h2>
                    </div>
                    <div class="card-body">
                        <?php if (count($timeline) > 0): ?>
                            <div class="timeline">
                                <?php foreach ($timeline as $event): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-date">
                                            <?php echo date('F j, Y g:i A', strtotime($event['created_at'])); ?>
                                        </div>
                                        <div class="timeline-content">
                                            <div class="timeline-user">
                                                <i class="fas fa-user"></i>
                                                <?php echo htmlspecialchars($event['first_name'] . ' ' . $event['last_name']); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo str_replace('_', ' ', $event['action']); ?></strong>
                                                <br><?php echo htmlspecialchars($event['description']); ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="text-align: center; padding: 2rem; color: #666;">
                                <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                No timeline events recorded yet.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <div class="footer-content">
            <p>&copy; 2025 Zambia Judiciary Management System. All rights reserved.</p>
            <p style="margin-top: 1rem; opacity: 0.8; font-size: 0.9rem;">
                Republic of Zambia - Judiciary • Secure Admin Portal
            </p>
        </div>
    </footer>

    <script>
        function openTab(tabName) {
            // Hide all tab contents
            const tabContents = document.getElementsByClassName('tab-content');
            for (let tab of tabContents) {
                tab.classList.remove('active');
            }
            
            // Remove active class from all tab buttons
            const tabButtons = document.getElementsByClassName('tab-button');
            for (let button of tabButtons) {
                button.classList.remove('active');
            }
            
            // Show the selected tab content and activate the button
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        // Set default hearing date to tomorrow
        document.addEventListener('DOMContentLoaded', function() {
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(10, 0, 0, 0);
            
            const hearingDate = document.getElementById('hearing_date');
            if (hearingDate) {
                hearingDate.value = tomorrow.toISOString().slice(0, 16);
            }
        });
    </script>
</body>
</html>