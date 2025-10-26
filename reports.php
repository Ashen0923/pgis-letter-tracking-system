<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'db_connection.php';

$user_role = $_SESSION['role'];
$report_type = isset($_GET['report']) ? $_GET['report'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Generate reports based on filters
$where_conditions = array();
$params = array();

if (!empty($date_from)) {
    $where_conditions[] = "l.received_date >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "l.received_date <= ?";
    $params[] = $date_to;
}

if (!empty($status_filter)) {
    $where_conditions[] = "l.status = ?";
    $params[] = $status_filter;
}

// Role-based filtering
if ($user_role === 'Pion') {
    $where_conditions[] = "l.letter_id IN (SELECT DISTINCT letter_id FROM Tracking_History WHERE from_user = ?)";
    $params[] = $_SESSION['user_id'];
} elseif ($user_role === 'Officer') {
    $where_conditions[] = "l.letter_id IN (
        SELECT DISTINCT la.letter_id 
        FROM Letter_Assignment la 
        WHERE la.assigned_to = ?
    )";
    $params[] = $_SESSION['user_id'];
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get letters for report
$sql = "SELECT 
    l.letter_id,
    l.subject,
    l.sender,
    l.recipient,
    l.received_date,
    l.entered_time,
    l.status,
    u1.full_name as assigned_to_name,
    u2.full_name as assigned_by_name,
    la.assigned_date,
    la.note
FROM Letter l
LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
    AND la.assigned_date = (
        SELECT MAX(assigned_date) 
        FROM Letter_Assignment la2 
        WHERE la2.letter_id = l.letter_id
    )
LEFT JOIN Users u1 ON la.assigned_to = u1.user_id
LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
$where_clause
ORDER BY l.entered_time DESC";

$stmt = sqlsrv_query($conn, $sql, $params);
$letters = array();
if ($stmt !== false) {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}

// Get statistics
$stats = array();
$stats['total'] = count($letters);
$stats['pending'] = count(array_filter($letters, function($l) { return $l['status'] === 'Pending'; }));
$stats['assigned'] = count(array_filter($letters, function($l) { return $l['status'] === 'Assigned'; }));
$stats['in_progress'] = count(array_filter($letters, function($l) { return $l['status'] === 'In Progress'; }));
$stats['replied'] = count(array_filter($letters, function($l) { return $l['status'] === 'Replied'; }));
$stats['completed'] = count(array_filter($letters, function($l) { return $l['status'] === 'Completed'; }));
$stats['forwarded'] = count(array_filter($letters, function($l) { return $l['status'] === 'Forwarded'; }));
$stats['archived'] = count(array_filter($letters, function($l) { return $l['status'] === 'Archived'; }));

// Export functionality
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="letter_report_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV headers
    fputcsv($output, array(
        'Letter ID',
        'Subject',
        'Sender',
        'Recipient',
        'Received Date',
        'Entered Time',
        'Status',
        'Assigned To',
        'Assigned By',
        'Assigned Date',
        'Note'
    ));
    
    // CSV data
    foreach ($letters as $letter) {
        fputcsv($output, array(
            $letter['letter_id'],
            $letter['subject'],
            $letter['sender'],
            $letter['recipient'],
            $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : '',
            $letter['entered_time'] ? date('Y-m-d H:i:s', strtotime($letter['entered_time']->format('Y-m-d H:i:s'))) : '',
            $letter['status'],
            $letter['assigned_to_name'] ?? 'Unassigned',
            $letter['assigned_by_name'] ?? 'Unknown',
            $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : '',
            $letter['note'] ?? ''
        ));
    }
    
    fclose($output);
    exit;
}
?>

<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="reports-container">
    <h2>📊 Letter Reports</h2>
    <p>Generate and view reports on letter processing and tracking.</p>

    <!-- Filter Form -->
    <div class="filter-container">
        <h3>Filter Reports</h3>
        <form method="GET" action="reports.php" class="filter-form">
            <div class="filter-row">
                <div class="form-group">
                    <label for="date_from">From Date:</label>
                    <input type="date" id="date_from" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                </div>
                
                <div class="form-group">
                    <label for="date_to">To Date:</label>
                    <input type="date" id="date_to" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                </div>
                
                <div class="form-group">
                    <label for="status">Status:</label>
                    <select id="status" name="status">
                        <option value="">All Statuses</option>
                        <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Assigned" <?= $status_filter === 'Assigned' ? 'selected' : '' ?>>Assigned</option>
                        <option value="In Progress" <?= $status_filter === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Replied" <?= $status_filter === 'Replied' ? 'selected' : '' ?>>Replied</option>
                        <option value="Completed" <?= $status_filter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="Forwarded" <?= $status_filter === 'Forwarded' ? 'selected' : '' ?>>Forwarded</option>
                        <option value="Archived" <?= $status_filter === 'Archived' ? 'selected' : '' ?>>Archived</option>
                    </select>
                </div>
            </div>
            
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Generate Report</button>
                <a href="reports.php" class="btn btn-secondary">Clear Filters</a>
                <?php if (!empty($letters)): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-success">Export CSV</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Statistics Summary -->
    <div class="stats-summary">
        <h3>Report Summary</h3>
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?= $stats['total'] ?></h3>
                <p>Total Letters</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['pending'] ?></h3>
                <p>Pending</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['assigned'] ?></h3>
                <p>Assigned</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['in_progress'] ?></h3>
                <p>In Progress</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['replied'] ?></h3>
                <p>Replied</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['completed'] ?></h3>
                <p>Completed</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['forwarded'] ?></h3>
                <p>Forwarded</p>
            </div>
            <div class="stat-card">
                <h3><?= $stats['archived'] ?></h3>
                <p>Archived</p>
            </div>
        </div>
    </div>

    <!-- Report Table -->
    <?php if (!empty($letters)): ?>
        <div class="report-table-container">
            <h3>Letter Details</h3>
            <div class="table-wrapper">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Letter ID</th>
                            <th>Subject</th>
                            <th>Sender</th>
                            <th>Recipient</th>
                            <th>Received Date</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                            <th>Assigned By</th>
                            <th>Assigned Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($letters as $letter): ?>
                        <tr>
                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                            <td><?= htmlspecialchars($letter['sender']) ?></td>
                            <td><?= htmlspecialchars($letter['recipient']) ?></td>
                            <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                    <?= htmlspecialchars($letter['status']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') ?></td>
                            <td><?= htmlspecialchars($letter['assigned_by_name'] ?? 'Unknown') ?></td>
                            <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="no-data">
            <h3>No Letters Found</h3>
            <p>No letters match the current filter criteria.</p>
        </div>
    <?php endif; ?>
</div>

<style>
.reports-container {
    max-width: 1400px;
    margin: 20px auto;
    padding: 20px;
}

.filter-container {
    background: white;
    padding: 30px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    margin-bottom: 30px;
}

.filter-container h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #007bff;
    padding-bottom: 10px;
}

.filter-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.filter-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
}

.filter-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 5px;
    font-weight: 500;
    color: #333;
}

.form-group input,
.form-group select {
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
}

.stats-summary {
    background: white;
    padding: 30px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    margin-bottom: 30px;
}

.stats-summary h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #28a745;
    padding-bottom: 10px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.stat-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
}

.stat-card h3 {
    font-size: 2em;
    margin: 0;
    border: none;
    padding: 0;
}

.stat-card p {
    margin: 5px 0 0 0;
    opacity: 0.9;
}

.report-table-container {
    background: white;
    padding: 30px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.report-table-container h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #dc3545;
    padding-bottom: 10px;
}

.table-wrapper {
    overflow-x: auto;
    margin-top: 20px;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 800px;
}

.report-table th,
.report-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.report-table th {
    background: #f8f9fa;
    font-weight: 600;
    position: sticky;
    top: 0;
}

.report-table tr:hover {
    background: #f8f9fa;
}

.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8em;
    font-weight: 500;
}

.status-pending { background: #fff3cd; color: #856404; }
.status-assigned { background: #d1ecf1; color: #0c5460; }
.status-in-progress { background: #d4edda; color: #155724; }
.status-replied { background: #cce5ff; color: #004085; }
.status-completed { background: #d1ecf1; color: #0c5460; }
.status-forwarded { background: #e2e3e5; color: #383d41; }
.status-archived { background: #f8d7da; color: #721c24; }

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.btn-primary {
    background: #007bff;
    color: white;
}

.btn-primary:hover {
    background: #0056b3;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #545b62;
}

.btn-success {
    background: #28a745;
    color: white;
}

.btn-success:hover {
    background: #218838;
}

.no-data {
    background: white;
    padding: 40px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    text-align: center;
    color: #666;
}

.no-data h3 {
    margin-bottom: 10px;
}

@media (max-width: 768px) {
    .filter-row {
        grid-template-columns: 1fr;
    }
    
    .filter-actions {
        justify-content: center;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>

<?php include 'includes/footer.php'; ?>
