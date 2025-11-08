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

// Handle form actions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_case'])) {
        try {
            // Get court code for case number generation
            $court_stmt = $db->prepare("SELECT court_code FROM courts WHERE id = ?");
            $court_stmt->execute([$_POST['court_id']]);
            $court = $court_stmt->fetch();
            
            $case_number = $auth->generateCaseNumber($court['court_code'], $_POST['case_type']);
            
            $stmt = $db->prepare("
                INSERT INTO cases (case_number, title, description, case_type, status, priority,
                                 plaintiff_name, defendant_name, plaintiff_lawyer_id, defendant_lawyer_id,
                                 filing_date, court_id, assigned_judge_id, assigned_clerk_id, filing_fee, created_by)
                VALUES (?, ?, ?, ?, 'filed', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $case_number,
                $_POST['title'],
                $_POST['description'],
                $_POST['case_type'],
                $_POST['priority'],
                $_POST['plaintiff_name'],
                $_POST['defendant_name'],
                $_POST['plaintiff_lawyer_id'] ?: null,
                $_POST['defendant_lawyer_id'] ?: null,
                $_POST['filing_date'],
                $_POST['court_id'],
                $_POST['assigned_judge_id'] ?: null,
                $_POST['assigned_clerk_id'] ?: null,
                $_POST['filing_fee'] ?: 0,
                $_SESSION['user_id']
            ]);
            
            $case_id = $db->lastInsertId();
            
            // Log the case creation
            $auth->logActivity($_SESSION['user_id'], 'CASE_CREATED', "Case {$case_number} registered successfully");
            
            $message = "Case registered successfully! Case Number: " . $case_number;
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error registering case: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['assign_judge'])) {
        try {
            $stmt = $db->prepare("UPDATE cases SET assigned_judge_id = ? WHERE id = ?");
            $stmt->execute([$_POST['judge_id'], $_POST['case_id']]);
            
            // Log the assignment
            $case_stmt = $db->prepare("SELECT case_number FROM cases WHERE id = ?");
            $case_stmt->execute([$_POST['case_id']]);
            $case = $case_stmt->fetch();
            
            $judge_stmt = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $judge_stmt->execute([$_POST['judge_id']]);
            $judge = $judge_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'JUDGE_ASSIGNED', 
                "Judge {$judge['first_name']} {$judge['last_name']} assigned to case {$case['case_number']}");
            
            $message = "Judge assigned successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error assigning judge: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['update_status'])) {
        try {
            $stmt = $db->prepare("UPDATE cases SET status = ? WHERE id = ?");
            $stmt->execute([$_POST['status'], $_POST['case_id']]);
            
            // Log status change
            $case_stmt = $db->prepare("SELECT case_number FROM cases WHERE id = ?");
            $case_stmt->execute([$_POST['case_id']]);
            $case = $case_stmt->fetch();
            
            $auth->logActivity($_SESSION['user_id'], 'CASE_STATUS_CHANGED', 
                "Case {$case['case_number']} status changed to {$_POST['status']}");
            
            $message = "Case status updated successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error updating case status: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['bulk_actions'])) {
        try {
            $case_ids = $_POST['case_ids'] ?? [];
            $action = $_POST['bulk_action'];
            
            if (empty($case_ids)) {
                $message = "Please select cases to perform bulk action";
                $message_type = 'error';
            } else {
                $placeholders = str_repeat('?,', count($case_ids) - 1) . '?';
                
                if ($action === 'assign_judge' && !empty($_POST['bulk_judge_id'])) {
                    $stmt = $db->prepare("UPDATE cases SET assigned_judge_id = ? WHERE id IN ($placeholders)");
                    $stmt->execute(array_merge([$_POST['bulk_judge_id']], $case_ids));
                    
                    $auth->logActivity($_SESSION['user_id'], 'BULK_JUDGE_ASSIGNMENT', 
                        "Judge assigned to " . count($case_ids) . " cases");
                    
                    $message = "Judge assigned to " . count($case_ids) . " cases successfully!";
                    $message_type = 'success';
                    
                } elseif ($action === 'update_status' && !empty($_POST['bulk_status'])) {
                    $stmt = $db->prepare("UPDATE cases SET status = ? WHERE id IN ($placeholders)");
                    $stmt->execute(array_merge([$_POST['bulk_status']], $case_ids));
                    
                    $auth->logActivity($_SESSION['user_id'], 'BULK_STATUS_UPDATE', 
                        "Status updated for " . count($case_ids) . " cases to {$_POST['bulk_status']}");
                    
                    $message = "Status updated for " . count($case_ids) . " cases successfully!";
                    $message_type = 'success';
                }
            }
        } catch (Exception $e) {
            $message = "Error performing bulk action: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif (isset($_POST['schedule_hearing'])) {
        try {
            $stmt = $db->prepare("
                INSERT INTO hearings (case_id, hearing_date, purpose, location, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $_POST['hearing_case_id'],
                $_POST['hearing_date'],
                $_POST['purpose'],
                $_POST['location'],
                $_POST['notes'],
                $_SESSION['user_id']
            ]);
            
            $auth->logActivity($_SESSION['user_id'], 'HEARING_SCHEDULED', 
                "Hearing scheduled for case ID: {$_POST['hearing_case_id']}");
            
            $message = "Hearing scheduled successfully!";
            $message_type = 'success';
            
        } catch (Exception $e) {
            $message = "Error scheduling hearing: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="cases_export_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV header
    fputcsv($output, [
        'Case Number', 'Title', 'Case Type', 'Status', 'Priority', 
        'Plaintiff', 'Defendant', 'Court', 'Judge', 'Filing Date', 'Filing Fee'
    ]);
    
    // Get cases for export
    $cases = getFilteredCases($db, $_GET);
    foreach ($cases as $case) {
        fputcsv($output, [
            $case['case_number'],
            $case['title'],
            ucfirst($case['case_type']),
            ucfirst(str_replace('_', ' ', $case['status'])),
            ucfirst($case['priority']),
            $case['plaintiff_name'],
            $case['defendant_name'],
            $case['court_name'],
            $case['judge_first_name'] ? $case['judge_first_name'] . ' ' . $case['judge_last_name'] : 'Not Assigned',
            $case['filing_date'],
            $case['filing_fee']
        ]);
    }
    
    fclose($output);
    exit;
}

// Function to get filtered cases (FIXED: removed is_active condition)
function getFilteredCases($db, $filters) {
    $search = $filters['search'] ?? '';
    $status_filter = $filters['status'] ?? '';
    $type_filter = $filters['type'] ?? '';
    $priority_filter = $filters['priority'] ?? '';
    $court_filter = $filters['court'] ?? '';
    $judge_filter = $filters['judge'] ?? '';
    $date_from = $filters['date_from'] ?? '';
    $date_to = $filters['date_to'] ?? '';
    
    $cases_query = "
        SELECT c.*, co.name as court_name, co.court_code,
               u1.first_name as judge_first_name, u1.last_name as judge_last_name,
               u2.first_name as clerk_first_name, u2.last_name as clerk_last_name,
               pl.first_name as plaintiff_lawyer_first, pl.last_name as plaintiff_lawyer_last,
               dl.first_name as defendant_lawyer_first, dl.last_name as defendant_lawyer_last
        FROM cases c 
        LEFT JOIN courts co ON c.court_id = co.id 
        LEFT JOIN users u1 ON c.assigned_judge_id = u1.id
        LEFT JOIN users u2 ON c.assigned_clerk_id = u2.id
        LEFT JOIN users pl ON c.plaintiff_lawyer_id = pl.id
        LEFT JOIN users dl ON c.defendant_lawyer_id = dl.id
        WHERE 1=1
    ";
    
    $params = [];
    
    if (!empty($search)) {
        $cases_query .= " AND (c.case_number LIKE ? OR c.title LIKE ? OR c.plaintiff_name LIKE ? OR c.defendant_name LIKE ?)";
        $search_term = "%$search%";
        $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    }
    
    if (!empty($status_filter)) {
        $cases_query .= " AND c.status = ?";
        $params[] = $status_filter;
    }
    
    if (!empty($type_filter)) {
        $cases_query .= " AND c.case_type = ?";
        $params[] = $type_filter;
    }
    
    if (!empty($priority_filter)) {
        $cases_query .= " AND c.priority = ?";
        $params[] = $priority_filter;
    }
    
    if (!empty($court_filter)) {
        $cases_query .= " AND c.court_id = ?";
        $params[] = $court_filter;
    }
    
    if (!empty($judge_filter)) {
        $cases_query .= " AND c.assigned_judge_id = ?";
        $params[] = $judge_filter;
    }
    
    if (!empty($date_from)) {
        $cases_query .= " AND c.filing_date >= ?";
        $params[] = $date_from;
    }
    
    if (!empty($date_to)) {
        $cases_query .= " AND c.filing_date <= ?";
        $params[] = $date_to;
    }
    
    $cases_query .= " ORDER BY c.created_at DESC";
    
    $stmt = $db->prepare($cases_query);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get filtered cases for display
$cases = getFilteredCases($db, $_GET);

// Get case statistics
$total_cases = count($cases);
$unassigned_cases = count(array_filter($cases, function($c) { return $c['assigned_judge_id'] === null; }));
$new_cases = count(array_filter($cases, function($c) { return $c['status'] === 'filed'; }));
$in_progress_cases = count(array_filter($cases, function($c) { return $c['status'] === 'in_progress'; }));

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

// Get recent hearings for dashboard
try {
    $recent_hearings_query = "
        SELECT h.*, c.case_number, c.title as case_title 
        FROM hearings h 
        JOIN cases c ON h.case_id = c.id 
        WHERE h.hearing_date >= CURDATE() 
        ORDER BY h.hearing_date ASC 
        LIMIT 5
    ";
    $stmt = $db->prepare($recent_hearings_query);
    $stmt->execute();
    $recent_hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_hearings = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Case Management - Zambia Judiciary</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Previous styles remain the same, adding new styles for additional features */
        
        /* Bulk Actions Panel */
        .bulk-actions-panel {
            background: #e8f4fd;
            border: 1px solid #b6d7e8;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            display: none;
        }
        
        .bulk-actions-panel.active {
            display: block;
            animation: slideDown 0.3s ease;
        }
        
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .bulk-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .selected-count {
            background: #002147;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: bold;
        }
        
        .bulk-controls {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }
        
        /* Checkbox styles */
        .case-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        /* Advanced Filters */
        .advanced-filters {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            display: none;
        }
        
        .advanced-filters.active {
            display: block;
        }
        
        .filter-toggle {
            background: none;
            border: none;
            color: #002147;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }
        
        .filter-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        
        /* Hearing Schedule Panel */
        .hearing-schedule {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .hearing-item {
            background: white;
            border-radius: 6px;
            padding: 1rem;
            margin-bottom: 0.5rem;
            border-left: 4px solid #002147;
        }
        
        .hearing-date {
            font-weight: bold;
            color: #002147;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .quick-action-btn {
            background: white;
            border: 2px solid #002147;
            border-radius: 8px;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
        }
        
        .quick-action-btn:hover {
            background: #002147;
            color: white;
            transform: translateY(-2px);
        }
        
        /* Export Button */
        .export-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .export-btn:hover {
            background: #218838;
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
        
        /* Responsive improvements */
        @media (max-width: 768px) {
            .bulk-controls {
                grid-template-columns: 1fr;
            }
            
            .filter-content {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
                grid-template-columns: 1fr 1fr;
            }
        }

        /* Reuse existing styles from previous cases.php */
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

        footer {
            background: #002147;
            color: white;
            text-align: center;
            padding: 2rem;
            margin-top: 3rem;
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
    </style>
</head>
<body>
    <header>
        <div class="logo">Zambia Judiciary - Admin Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Users</a>
                <a href="cases.php" class="nav-link active"><i class="fas fa-gavel"></i> Cases</a>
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
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-gavel"></i> Case Management</h1>
            <p>Register new cases, assign judges, and track case progress</p>
        </div>

        <!-- Case Statistics -->
        <div class="case-stats">
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_cases; ?></div>
                <div>Total Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $unassigned_cases; ?></div>
                <div>Unassigned Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $new_cases; ?></div>
                <div>New Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $in_progress_cases; ?></div>
                <div>In Progress</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="#add-case-form" class="quick-action-btn">
                <i class="fas fa-folder-plus"></i>
                <div>New Case</div>
            </a>
            <button onclick="toggleAdvancedFilters()" class="quick-action-btn">
                <i class="fas fa-filter"></i>
                <div>Advanced Filters</div>
            </button>
            <button onclick="exportCases()" class="quick-action-btn">
                <i class="fas fa-download"></i>
                <div>Export Data</div>
            </button>
            <button onclick="openBulkAssignModal()" class="quick-action-btn">
                <i class="fas fa-user-tag"></i>
                <div>Bulk Assign</div>
            </button>
        </div>

        <!-- Upcoming Hearings -->
        <?php if (count($recent_hearings) > 0): ?>
        <div class="hearing-schedule">
            <h3><i class="fas fa-calendar-alt"></i> Upcoming Hearings</h3>
            <?php foreach ($recent_hearings as $hearing): ?>
                <div class="hearing-item">
                    <div class="hearing-date">
                        <?php echo date('M j, Y g:i A', strtotime($hearing['hearing_date'])); ?>
                    </div>
                    <div><strong>Case:</strong> <?php echo htmlspecialchars($hearing['case_number']); ?></div>
                    <div><strong>Purpose:</strong> <?php echo htmlspecialchars($hearing['purpose']); ?></div>
                    <div style="margin-top: 0.5rem;">
                        <button onclick="scheduleHearing(<?php echo $hearing['case_id']; ?>)" class="btn btn-sm btn-info">
                            <i class="fas fa-edit"></i> Reschedule
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Bulk Actions Panel -->
        <div class="bulk-actions-panel" id="bulkActionsPanel">
            <div class="bulk-header">
                <div class="selected-count" id="selectedCount">
                    <i class="fas fa-check-circle"></i>
                    <span id="countText">0</span> cases selected
                </div>
                <button onclick="clearSelection()" class="btn">
                    <i class="fas fa-times"></i> Clear Selection
                </button>
            </div>
            <form method="POST" class="bulk-controls">
                <input type="hidden" name="case_ids" id="bulkCaseIds">
                <div class="form-group">
                    <select name="bulk_action" id="bulkAction" class="form-control" onchange="toggleBulkFields()" required>
                        <option value="">Choose Action...</option>
                        <option value="assign_judge">Assign Judge</option>
                        <option value="update_status">Update Status</option>
                    </select>
                </div>
                <div class="form-group" id="bulkJudgeField" style="display: none;">
                    <select name="bulk_judge_id" class="form-control">
                        <option value="">Select Judge</option>
                        <?php foreach ($judges as $judge): ?>
                            <option value="<?php echo $judge['id']; ?>">
                                <?php echo htmlspecialchars($judge['first_name'] . ' ' . $judge['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="bulkStatusField" style="display: none;">
                    <select name="bulk_status" class="form-control">
                        <option value="filed">Filed</option>
                        <option value="under_review">Under Review</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="in_progress">In Progress</option>
                        <option value="adjourned">Adjourned</option>
                        <option value="decided">Decided</option>
                    </select>
                </div>
                <div class="form-group">
                    <button type="submit" name="bulk_actions" class="btn btn-success">
                        <i class="fas fa-play"></i> Apply to Selected
                    </button>
                </div>
            </form>
        </div>

        <!-- Advanced Filters -->
        <div class="advanced-filters" id="advancedFilters">
            <div class="filter-toggle" onclick="toggleAdvancedFilters()">
                <i class="fas fa-filter"></i> Advanced Filters
                <i class="fas fa-chevron-down" id="filterIcon"></i>
            </div>
            <div class="filter-content" id="filterContent" style="display: none;">
                <form method="GET" id="advancedFilterForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Court</label>
                            <select name="court" class="form-control">
                                <option value="">All Courts</option>
                                <?php foreach ($courts as $court): ?>
                                    <option value="<?php echo $court['id']; ?>" 
                                        <?php echo ($_GET['court'] ?? '') == $court['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($court['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Assigned Judge</label>
                            <select name="judge" class="form-control">
                                <option value="">All Judges</option>
                                <?php foreach ($judges as $judge): ?>
                                    <option value="<?php echo $judge['id']; ?>"
                                        <?php echo ($_GET['judge'] ?? '') == $judge['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($judge['first_name'] . ' ' . $judge['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date From</label>
                            <input type="date" name="date_from" class="form-control" 
                                   value="<?php echo htmlspecialchars($_GET['date_from'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date To</label>
                            <input type="date" name="date_to" class="form-control" 
                                   value="<?php echo htmlspecialchars($_GET['date_to'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-search"></i> Apply Filters
                        </button>
                        <a href="cases.php" class="btn">Clear All</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="search-filters">
            <form method="GET" action="">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label" for="search">Search Cases</label>
                        <input type="text" id="search" name="search" class="form-control" 
                               placeholder="Search by case number, title, or party names..." 
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="status">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="filed" <?php echo ($_GET['status'] ?? '') === 'filed' ? 'selected' : ''; ?>>Filed</option>
                            <option value="under_review" <?php echo ($_GET['status'] ?? '') === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                            <option value="scheduled" <?php echo ($_GET['status'] ?? '') === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="in_progress" <?php echo ($_GET['status'] ?? '') === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="adjourned" <?php echo ($_GET['status'] ?? '') === 'adjourned' ? 'selected' : ''; ?>>Adjourned</option>
                            <option value="decided" <?php echo ($_GET['status'] ?? '') === 'decided' ? 'selected' : ''; ?>>Decided</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="type">Case Type</label>
                        <select id="type" name="type" class="form-control">
                            <option value="">All Types</option>
                            <option value="civil" <?php echo ($_GET['type'] ?? '') === 'civil' ? 'selected' : ''; ?>>Civil</option>
                            <option value="criminal" <?php echo ($_GET['type'] ?? '') === 'criminal' ? 'selected' : ''; ?>>Criminal</option>
                            <option value="commercial" <?php echo ($_GET['type'] ?? '') === 'commercial' ? 'selected' : ''; ?>>Commercial</option>
                            <option value="family" <?php echo ($_GET['type'] ?? '') === 'family' ? 'selected' : ''; ?>>Family</option>
                            <option value="constitutional" <?php echo ($_GET['type'] ?? '') === 'constitutional' ? 'selected' : ''; ?>>Constitutional</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="priority">Priority</label>
                        <select id="priority" name="priority" class="form-control">
                            <option value="">All Priorities</option>
                            <option value="low" <?php echo ($_GET['priority'] ?? '') === 'low' ? 'selected' : ''; ?>>Low</option>
                            <option value="medium" <?php echo ($_GET['priority'] ?? '') === 'medium' ? 'selected' : ''; ?>>Medium</option>
                            <option value="high" <?php echo ($_GET['priority'] ?? '') === 'high' ? 'selected' : ''; ?>>High</option>
                            <option value="urgent" <?php echo ($_GET['priority'] ?? '') === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-search"></i> Search
                        </button>
                        <a href="cases.php" class="btn" style="margin-left: 0.5rem;">
                            <i class="fas fa-refresh"></i> Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Add Case Form -->
        <div class="card" id="add-case-form">
            <div class="card-header">
                <h2><i class="fas fa-folder-plus"></i> Register New Case</h2>
            </div>
            <div class="card-body">
                <form method="POST" id="addCaseForm">
                    <div class="form-group">
                        <label class="form-label" for="title">Case Title *</label>
                        <input type="text" id="title" name="title" class="form-control" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="case_type">Case Type *</label>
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
                            <label class="form-label" for="priority">Priority *</label>
                            <select id="priority" name="priority" class="form-control" required>
                                <option value="medium">Medium</option>
                                <option value="low">Low</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="description">Case Description</label>
                        <textarea id="description" name="description" class="form-control" rows="4" 
                                  placeholder="Brief description of the case..."></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="plaintiff_name">Plaintiff/Complainant *</label>
                            <input type="text" id="plaintiff_name" name="plaintiff_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="defendant_name">Defendant/Respondent *</label>
                            <input type="text" id="defendant_name" name="defendant_name" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="plaintiff_lawyer_id">Plaintiff Lawyer</label>
                            <select id="plaintiff_lawyer_id" name="plaintiff_lawyer_id" class="form-control">
                                <option value="">Select Lawyer</option>
                                <?php foreach ($lawyers as $lawyer): ?>
                                    <option value="<?php echo $lawyer['id']; ?>">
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
                                    <option value="<?php echo $lawyer['id']; ?>">
                                        <?php echo htmlspecialchars($lawyer['first_name'] . ' ' . $lawyer['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="court_id">Court *</label>
                            <select id="court_id" name="court_id" class="form-control" required>
                                <option value="">Select Court</option>
                                <?php foreach ($courts as $court): ?>
                                    <option value="<?php echo $court['id']; ?>">
                                        <?php echo htmlspecialchars($court['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="filing_date">Filing Date *</label>
                            <input type="date" id="filing_date" name="filing_date" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="assigned_judge_id">Assign Judge</label>
                            <select id="assigned_judge_id" name="assigned_judge_id" class="form-control">
                                <option value="">Select Judge</option>
                                <?php foreach ($judges as $judge): ?>
                                    <option value="<?php echo $judge['id']; ?>">
                                        <?php echo htmlspecialchars($judge['first_name'] . ' ' . $judge['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="assigned_clerk_id">Assign Clerk</label>
                            <select id="assigned_clerk_id" name="assigned_clerk_id" class="form-control">
                                <option value="">Select Clerk</option>
                                <?php foreach ($clerks as $clerk): ?>
                                    <option value="<?php echo $clerk['id']; ?>">
                                        <?php echo htmlspecialchars($clerk['first_name'] . ' ' . $clerk['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="filing_fee">Filing Fee (ZMW)</label>
                        <input type="number" id="filing_fee" name="filing_fee" class="form-control" step="0.01" min="0" value="0">
                    </div>

                    <div class="form-group">
                        <button type="submit" name="add_case" class="btn btn-success">
                            <i class="fas fa-folder-plus"></i> Register Case
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Cases List -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> All Cases (<?php echo count($cases); ?>)</h2>
                <a href="?export=csv<?php echo !empty($_GET) ? '&' . http_build_query($_GET) : ''; ?>" class="export-btn">
                    <i class="fas fa-download"></i> Export CSV
                </a>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th width="30">
                                    <input type="checkbox" id="selectAll" class="case-checkbox" onchange="toggleSelectAll()">
                                </th>
                                <th>Case Number</th>
                                <th>Title</th>
                                <th>Parties</th>
                                <th>Type</th>
                                <th>Court</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Assigned Judge</th>
                                <th>Lawyers</th>
                                <th>Filed Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($cases) > 0): ?>
                                <?php foreach ($cases as $case): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="case-checkbox case-select" 
                                                   value="<?php echo $case['id']; ?>" onchange="updateSelection()">
                                        </td>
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
                                        <td>
                                            <span class="priority-badge priority-<?php echo $case['priority']; ?>">
                                                <?php echo ucfirst($case['priority']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($case['judge_first_name']): ?>
                                                <?php echo htmlspecialchars($case['judge_first_name'] . ' ' . $case['judge_last_name']); ?>
                                            <?php else: ?>
                                                <span style="color: #ff4d4f;">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small>
                                                <?php if ($case['plaintiff_lawyer_first']): ?>
                                                    <strong>P:</strong> <?php echo htmlspecialchars($case['plaintiff_lawyer_first'] . ' ' . $case['plaintiff_lawyer_last']); ?><br>
                                                <?php endif; ?>
                                                <?php if ($case['defendant_lawyer_first']): ?>
                                                    <strong>D:</strong> <?php echo htmlspecialchars($case['defendant_lawyer_first'] . ' ' . $case['defendant_lawyer_last']); ?>
                                                <?php endif; ?>
                                            </small>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($case['filing_date'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <?php if (!$case['assigned_judge_id']): ?>
                                                    <button onclick="openAssignJudgeModal(<?php echo $case['id']; ?>)" class="btn btn-success btn-sm">
                                                        <i class="fas fa-user-tag"></i> Assign
                                                    </button>
                                                <?php endif; ?>
                                                <button onclick="openUpdateStatusModal(<?php echo $case['id']; ?>)" class="btn btn-info btn-sm">
                                                    <i class="fas fa-sync"></i> Status
                                                </button>
                                                <button onclick="scheduleHearing(<?php echo $case['id']; ?>)" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-calendar-plus"></i> Hearing
                                                </button>
                                                <a href="case_details.php?id=<?php echo $case['id']; ?>" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="12" style="text-align: center; padding: 2rem; color: #666;">
                                        <i class="fas fa-gavel" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #ccc;"></i>
                                        No cases found. <?php echo (!empty($_GET['search']) || !empty($_GET['status']) || !empty($_GET['type']) || !empty($_GET['priority'])) ? 'Try changing your search filters.' : 'Register a new case to get started.'; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals for various actions -->
    <!-- Assign Judge Modal -->
    <div id="assignJudgeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-tag"></i> Assign Judge</h3>
                <button class="close-modal" onclick="closeModal('assignJudgeModal')">&times;</button>
            </div>
            <form method="POST" id="assignJudgeForm">
                <div class="modal-body">
                    <input type="hidden" name="case_id" id="assignCaseId">
                    <div class="form-group">
                        <label class="form-label" for="modal_judge_id">Select Judge</label>
                        <select id="modal_judge_id" name="judge_id" class="form-control" required>
                            <option value="">Select Judge</option>
                            <?php foreach ($judges as $judge): ?>
                                <option value="<?php echo $judge['id']; ?>">
                                    <?php echo htmlspecialchars($judge['first_name'] . ' ' . $judge['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('assignJudgeModal')">Cancel</button>
                    <button type="submit" name="assign_judge" class="btn btn-success">Assign Judge</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div id="updateStatusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-sync"></i> Update Case Status</h3>
                <button class="close-modal" onclick="closeModal('updateStatusModal')">&times;</button>
            </div>
            <form method="POST" id="updateStatusForm">
                <div class="modal-body">
                    <input type="hidden" name="case_id" id="statusCaseId">
                    <div class="form-group">
                        <label class="form-label" for="modal_status">Select Status</label>
                        <select id="modal_status" name="status" class="form-control" required>
                            <option value="filed">Filed</option>
                            <option value="under_review">Under Review</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="in_progress">In Progress</option>
                            <option value="adjourned">Adjourned</option>
                            <option value="decided">Decided</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('updateStatusModal')">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-success">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Hearing Modal -->
    <div id="hearingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-plus"></i> Schedule Hearing</h3>
                <button class="close-modal" onclick="closeModal('hearingModal')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="hearing_case_id" id="hearingCaseId">
                    <div class="form-group">
                        <label class="form-label" for="hearing_date">Hearing Date & Time</label>
                        <input type="datetime-local" id="hearing_date" name="hearing_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="purpose">Purpose</label>
                        <input type="text" id="purpose" name="purpose" class="form-control" placeholder="e.g., Preliminary Hearing, Trial" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="location">Location</label>
                        <input type="text" id="location" name="location" class="form-control" placeholder="Courtroom or virtual meeting link" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea id="notes" name="notes" class="form-control" rows="3" placeholder="Additional notes about the hearing"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" onclick="closeModal('hearingModal')">Cancel</button>
                    <button type="submit" name="schedule_hearing" class="btn btn-success">Schedule Hearing</button>
                </div>
            </form>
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
        // Bulk Operations
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.getElementsByClassName('case-select');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = selectAll.checked;
            }
            
            updateSelection();
        }

        function updateSelection() {
            const checkboxes = document.getElementsByClassName('case-select');
            const selectedCount = document.getElementById('countText');
            const bulkPanel = document.getElementById('bulkActionsPanel');
            const bulkCaseIds = document.getElementById('bulkCaseIds');
            
            let count = 0;
            let selectedIds = [];
            
            for (let checkbox of checkboxes) {
                if (checkbox.checked) {
                    count++;
                    selectedIds.push(checkbox.value);
                }
            }
            
            selectedCount.textContent = count;
            bulkCaseIds.value = selectedIds.join(',');
            
            if (count > 0) {
                bulkPanel.classList.add('active');
            } else {
                bulkPanel.classList.remove('active');
            }
            
            // Update select all checkbox
            document.getElementById('selectAll').checked = (count === checkboxes.length);
        }

        function clearSelection() {
            const checkboxes = document.getElementsByClassName('case-select');
            const selectAll = document.getElementById('selectAll');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = false;
            }
            selectAll.checked = false;
            
            updateSelection();
        }

        function toggleBulkFields() {
            const action = document.getElementById('bulkAction').value;
            const judgeField = document.getElementById('bulkJudgeField');
            const statusField = document.getElementById('bulkStatusField');
            
            judgeField.style.display = action === 'assign_judge' ? 'block' : 'none';
            statusField.style.display = action === 'update_status' ? 'block' : 'none';
        }

        // Advanced Filters
        function toggleAdvancedFilters() {
            const filters = document.getElementById('advancedFilters');
            const content = document.getElementById('filterContent');
            const icon = document.getElementById('filterIcon');
            
            if (filters.classList.contains('active')) {
                filters.classList.remove('active');
                content.style.display = 'none';
                icon.className = 'fas fa-chevron-down';
            } else {
                filters.classList.add('active');
                content.style.display = 'grid';
                icon.className = 'fas fa-chevron-up';
            }
        }

        // Export functionality
        function exportCases() {
            const searchParams = new URLSearchParams(window.location.search);
            searchParams.set('export', 'csv');
            window.location.href = 'cases.php?' + searchParams.toString();
        }

        // Modal functions
        function openAssignJudgeModal(caseId) {
            document.getElementById('assignCaseId').value = caseId;
            document.getElementById('assignJudgeModal').style.display = 'block';
        }

        function openUpdateStatusModal(caseId) {
            document.getElementById('statusCaseId').value = caseId;
            document.getElementById('updateStatusModal').style.display = 'block';
        }

        function scheduleHearing(caseId) {
            document.getElementById('hearingCaseId').value = caseId;
            
            // Set default hearing date to tomorrow at 10 AM
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(10, 0, 0, 0);
            
            document.getElementById('hearing_date').value = tomorrow.toISOString().slice(0, 16);
            document.getElementById('hearingModal').style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            }
        }

        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            // Set default filing date to today
            document.getElementById('filing_date').value = new Date().toISOString().split('T')[0];
            
            // Add form validation
            document.getElementById('addCaseForm').addEventListener('submit', function(e) {
                const title = document.getElementById('title').value.trim();
                const plaintiff = document.getElementById('plaintiff_name').value.trim();
                const defendant = document.getElementById('defendant_name').value.trim();
                
                if (!title || !plaintiff || !defendant) {
                    e.preventDefault();
                    alert('Please fill in all required fields.');
                    return false;
                }
            });
        });
    </script>
</body>
</html>