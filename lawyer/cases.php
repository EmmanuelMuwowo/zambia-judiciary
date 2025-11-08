<?php
// /lawyer/cases.php
require_once '../includes/auth.php';
require_once '../includes/config.php'; // Database class

$auth = new Auth();
$auth->requireAuth();
$auth->requireRole(['lawyer']);

$db = (new Database())->getConnection();
$lawyerId = $_SESSION['user_id'];

// Read filters from GET (safe)
$status    = !empty($_GET['status']) ? trim($_GET['status']) : '';
$courtId   = !empty($_GET['court']) ? (int)$_GET['court'] : 0;
$fromDate  = !empty($_GET['from']) ? trim($_GET['from']) : '';
$toDate    = !empty($_GET['to']) ? trim($_GET['to']) : '';
$search    = !empty($_GET['q']) ? trim($_GET['q']) : '';

// Build base query with next_hearing subquery
$sql = "
SELECT
  c.id,
  c.case_number,
  c.title,
  c.court_id,
  co.name AS court_name,
  c.status,
  c.created_at,
  c.case_type,
  c.priority,
  (
    SELECT MIN(h.hearing_date)
    FROM hearings h
    WHERE h.case_id = c.id AND h.hearing_date >= CURDATE()
  ) AS next_hearing
FROM cases c
LEFT JOIN courts co ON co.id = c.court_id
WHERE (c.plaintiff_lawyer_id = :plaintiffLawyer OR c.defendant_lawyer_id = :defendantLawyer)
";

$params = [
    'plaintiffLawyer' => $lawyerId,
    'defendantLawyer' => $lawyerId
];

// Add filters dynamically
if ($status !== '') {
    $sql .= " AND c.status = :status";
    $params['status'] = $status;
}
if ($courtId > 0) {
    $sql .= " AND c.court_id = :court";
    $params['court'] = $courtId;
}
if ($fromDate !== '') {
    $sql .= " AND c.created_at >= :fromDate";
    $params['fromDate'] = $fromDate . ' 00:00:00';
}
if ($toDate !== '') {
    $sql .= " AND c.created_at <= :toDate";
    $params['toDate'] = $toDate . ' 23:59:59';
}
if ($search !== '') {
    $sql .= " AND (c.case_number LIKE :search OR c.title LIKE :search)";
    $params['search'] = "%$search%";
}

$sql .= " ORDER BY c.created_at DESC LIMIT 200";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$cases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch courts for filter dropdown
$cs = $db->query("SELECT id, name FROM courts ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Helper to format date safe
function fmtDate($dt) {
    return $dt ? date('d-M-Y', strtotime($dt)) : '—';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>My Cases - Zambia Judiciary Lawyer Portal</title>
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
    line-height: 1.6;
}

/* Header Styles */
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

/* Main Content */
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

/* Search and Filters */
.search-filters {
    background: white;
    padding: 1.5rem;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    margin-bottom: 2rem;
}

.filter-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr 2fr auto;
    gap: 1rem;
    align-items: end;
}

@media (max-width: 1200px) {
    .filter-row {
        grid-template-columns: 1fr 1fr 1fr;
    }
}

@media (max-width: 768px) {
    .filter-row {
        grid-template-columns: 1fr;
    }
}

.form-group {
    margin-bottom: 0;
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

/* Buttons */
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

.btn-outline {
    background: transparent;
    border: 2px solid #002147;
    color: #002147;
}

.btn-outline:hover {
    background: #002147;
    color: white;
}

/* Table Styles */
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
    justify-content: space-between;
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
    padding: 0;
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

/* Status Badges */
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

.status-appealed {
    background-color: #fff7e6;
    color: #fa8c16;
}

/* Priority Badges */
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

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

/* Empty State */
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
    max-width: 800px;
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
    max-height: 60vh;
    overflow-y: auto;
}

/* Responsive Design */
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

    .page-header {
        padding: 1.5rem;
    }

    .page-header h1 {
        font-size: 1.8rem;
    }

    .search-filters {
        padding: 1rem;
    }

    .action-buttons {
        flex-direction: column;
    }

    .data-table {
        font-size: 0.9rem;
    }
}

/* Case Type Badges */
.case-type-badge {
    padding: 0.25rem 0.75rem;
    border-radius: 15px;
    font-size: 0.75rem;
    font-weight: bold;
    background: #e6f7ff;
    color: #1890ff;
}

/* Quick Stats */
.quick-stats {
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
</style>
</head>
<body>
    <!-- Enhanced Header -->
    <header>
        <div class="logo">Zambia Judiciary - Lawyer Portal</div>
        <div class="user-info">
            <div class="nav-links">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="cases.php" class="nav-link active"><i class="fas fa-gavel"></i> My Cases</a>
                <a href="hearings.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Hearings</a>
                <a href="documents.php" class="nav-link"><i class="fas fa-file-contract"></i> Documents</a>
                <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
            </div>
            <span>Welcome, Adv. <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></span>
            <a href="../includes/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </header>

    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-gavel"></i> My Cases</h1>
            <p>Manage and track all your assigned cases</p>
        </div>

        <!-- Quick Statistics -->
        <div class="quick-stats">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($cases); ?></div>
                <div>Total Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return in_array($c['status'], ['filed', 'under_review', 'scheduled', 'in_progress']); })); ?></div>
                <div>Active Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return $c['status'] === 'decided'; })); ?></div>
                <div>Decided Cases</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($cases, function($c) { return !empty($c['next_hearing']); })); ?></div>
                <div>Upcoming Hearings</div>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="search-filters">
            <form method="get" id="filterForm">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label" for="status">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="filed" <?= $status==='filed' ? 'selected' : '' ?>>Filed</option>
                            <option value="under_review" <?= $status==='under_review' ? 'selected' : '' ?>>Under Review</option>
                            <option value="scheduled" <?= $status==='scheduled' ? 'selected' : '' ?>>Scheduled</option>
                            <option value="in_progress" <?= $status==='in_progress' ? 'selected' : '' ?>>In Progress</option>
                            <option value="adjourned" <?= $status==='adjourned' ? 'selected' : '' ?>>Adjourned</option>
                            <option value="decided" <?= $status==='decided' ? 'selected' : '' ?>>Decided</option>
                            <option value="appealed" <?= $status==='appealed' ? 'selected' : '' ?>>Appealed</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="court">Court</label>
                        <select id="court" name="court" class="form-control">
                            <option value="0">All Courts</option>
                            <?php foreach($cs as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $courtId == $c['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="from">From Date</label>
                        <input type="date" id="from" name="from" class="form-control" value="<?= htmlspecialchars($fromDate) ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="to">To Date</label>
                        <input type="date" id="to" name="to" class="form-control" value="<?= htmlspecialchars($toDate) ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="q">Search Cases</label>
                        <input type="search" id="q" name="q" class="form-control" placeholder="Search by case number or title..." value="<?= htmlspecialchars($search) ?>">
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn btn-info" style="width: 100%;">
                            <i class="fas fa-search"></i> Apply Filters
                        </button>
                        <a href="cases.php" class="btn btn-outline" style="width: 100%; margin-top: 0.5rem; text-align: center;">
                            <i class="fas fa-refresh"></i> Clear All
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Cases Table -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> Case List (<?php echo count($cases); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Case Number</th>
                                <th>Title</th>
                                <th>Court</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Next Hearing</th>
                                <th>Filed Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($cases) === 0): ?>
                                <tr>
                                    <td colspan="9" class="empty-state">
                                        <i class="fas fa-gavel"></i>
                                        <h3>No Cases Found</h3>
                                        <p>
                                            <?php if (!empty($search) || !empty($status) || !empty($courtId) || !empty($fromDate) || !empty($toDate)): ?>
                                                Try adjusting your search filters to find more cases.
                                            <?php else: ?>
                                                You don't have any cases assigned to you yet.
                                            <?php endif; ?>
                                        </p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($cases as $row): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($row['case_number']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['title']) ?></td>
                                        <td><?= htmlspecialchars($row['court_name'] ?? '—') ?></td>
                                        <td>
                                            <span class="case-type-badge">
                                                <?= htmlspecialchars(ucfirst($row['case_type'] ?? '—')) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $row['status'] ?>">
                                                <?= htmlspecialchars(ucwords(str_replace('_',' ',$row['status']))) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="priority-badge priority-<?= strtolower($row['priority'] ?? 'medium') ?>">
                                                <?= htmlspecialchars(ucfirst($row['priority'] ?? 'Medium')) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($row['next_hearing']): ?>
                                                <i class="fas fa-calendar-alt" style="color: #1890ff; margin-right: 0.5rem;"></i>
                                                <?= htmlspecialchars(date('d-M-Y', strtotime($row['next_hearing']))) ?>
                                            <?php else: ?>
                                                <span style="color: #999;">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars(date('d-M-Y', strtotime($row['created_at']))) ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="case_details.php?id=<?= (int)$row['id'] ?>" class="btn btn-success btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="documents.php?case_id=<?= (int)$row['id'] ?>" class="btn btn-info btn-sm">
                                                    <i class="fas fa-file"></i> Docs
                                                </a>
                                                <a href="hearings.php?case_id=<?= (int)$row['id'] ?>" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-calendar"></i> Hearings
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Enhanced Modal -->
    <div id="detailModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-gavel"></i> Case Details</h3>
                <button class="close-modal" onclick="closeDetail()">&times;</button>
            </div>
            <div class="modal-body" id="detailContent">
                <p>Loading case details...</p>
            </div>
        </div>
    </div>

    <script>
    function openDetail(caseId) {
        const modal = document.getElementById('detailModal');
        const content = document.getElementById('detailContent');
        modal.style.display = 'block';
        content.innerHTML = '<p><i class="fas fa-spinner fa-spin"></i> Loading case details...</p>';

        fetch('case_detail.php?id=' + encodeURIComponent(caseId))
            .then(res => {
                if (!res.ok) throw new Error('Network error');
                return res.json();
            })
            .then(data => {
                if (data.status !== 'ok') {
                    content.innerHTML = '<p class="empty-state"><i class="fas fa-exclamation-triangle"></i> Error: ' + (data.message || 'Could not load case details') + '</p>';
                    return;
                }
                const c = data.case;
                let html = `
                    <div style="margin-bottom: 1.5rem;">
                        <h4 style="color: #002147; margin-bottom: 0.5rem;">${escapeHtml(c.case_number)}</h4>
                        <h3 style="color: #002147; margin-bottom: 1rem;">${escapeHtml(c.title)}</h3>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem;">
                        <div>
                            <h5 style="color: #002147; margin-bottom: 0.5rem;">Case Information</h5>
                            <p><strong>Court:</strong> ${escapeHtml(c.court_name || '—')}</p>
                            <p><strong>Status:</strong> <span class="status-badge status-${c.status}">${escapeHtml(ucwords(c.status))}</span></p>
                            <p><strong>Type:</strong> ${escapeHtml(ucwords(c.case_type || '—'))}</p>
                            <p><strong>Priority:</strong> <span class="priority-badge priority-${c.priority}">${escapeHtml(ucwords(c.priority))}</span></p>
                        </div>
                        <div>
                            <h5 style="color: #002147; margin-bottom: 0.5rem;">Parties</h5>
                            <p><strong>Plaintiff:</strong> ${escapeHtml(c.plaintiff_name || '—')}</p>
                            <p><strong>Defendant:</strong> ${escapeHtml(c.defendant_name || '—')}</p>
                        </div>
                    </div>
                `;

                if (data.hearings && data.hearings.length) {
                    html += `
                        <h5 style="color: #002147; margin-bottom: 0.5rem;">Recent Hearings</h5>
                        <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                    `;
                    data.hearings.slice(0, 3).forEach(h => {
                        html += `
                            <div style="padding: 0.5rem 0; border-bottom: 1px solid #e0e0e0;">
                                <strong>${escapeHtml(h.purpose)}</strong><br>
                                <small>${escapeHtml(new Date(h.hearing_date).toLocaleDateString())} • ${escapeHtml(h.location)}</small>
                            </div>
                        `;
                    });
                    html += '</div>';
                }

                if (data.documents && data.documents.length) {
                    html += `
                        <h5 style="color: #002147; margin-bottom: 0.5rem;">Recent Documents</h5>
                        <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px;">
                    `;
                    data.documents.slice(0, 3).forEach(d => {
                        html += `
                            <div style="padding: 0.5rem 0; border-bottom: 1px solid #e0e0e0;">
                                <i class="fas fa-file-pdf" style="color: #ff4d4f;"></i>
                                <strong>${escapeHtml(d.document_name)}</strong><br>
                                <small>Uploaded: ${escapeHtml(new Date(d.uploaded_at).toLocaleDateString())}</small>
                            </div>
                        `;
                    });
                    html += '</div>';
                }

                content.innerHTML = html;
            })
            .catch(err => {
                content.innerHTML = '<p class="empty-state"><i class="fas fa-exclamation-triangle"></i> Server error. Please try again later.</p>';
                console.error(err);
            });
    }

    function closeDetail() {
        const modal = document.getElementById('detailModal');
        modal.style.display = 'none';
    }

    function escapeHtml(s){
        if(!s) return '';
        return String(s).replace(/[&<>"'`=\/]/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;','/':'&#x2F;','`':'&#x60;','=':'&#x3D;'}[c];
        });
    }

    function ucwords(str) {
        return (str + '').replace(/^([a-z])|\s+([a-z])/g, function ($1) {
            return $1.toUpperCase();
        });
    }

    // Close modal when clicking outside
    document.getElementById('detailModal').addEventListener('click', function(e){
        if (e.target === this) closeDetail();
    });

    // Add keyboard support
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDetail();
        }
    });

    // Auto-submit form when filters change (optional)
    document.getElementById('status').addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });

    document.getElementById('court').addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
    </script>
</body>
</html>