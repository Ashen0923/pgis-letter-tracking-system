<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';

$user_role = $_SESSION['role'];
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build WHERE clause based on status filter
$where_conditions = array();
$params = array();

if (!empty($status_filter)) {
    $where_conditions[] = "l.status = ?";
    $params[] = $status_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get all letters with their latest assignments and tracking info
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
    la.note,
    th.action as latest_action,
    th.timestamp as latest_timestamp
FROM Letter l
LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
    AND la.assigned_date = (
        SELECT MAX(assigned_date) 
        FROM Letter_Assignment la2 
        WHERE la2.letter_id = l.letter_id
    )
LEFT JOIN Users u1 ON la.assigned_to = u1.user_id
LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
LEFT JOIN Tracking_History th ON l.letter_id = th.letter_id
    AND th.timestamp = (
        SELECT MAX(timestamp)
        FROM Tracking_History th2
        WHERE th2.letter_id = l.letter_id
    )
$where_clause
ORDER BY l.entered_time DESC";

$stmt = sqlsrv_query($conn, $sql, $params);
$letters = array();
if ($stmt !== false) {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}

// Get statistics for all letters (without filter)
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN l.status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN l.status = 'Assigned' THEN 1 ELSE 0 END) as assigned,
    SUM(CASE WHEN l.status = 'Completed' THEN 1 ELSE 0 END) as completed
FROM Letter l";

$stats_stmt = sqlsrv_query($conn, $stats_sql);
$stats = sqlsrv_fetch_array($stats_stmt, SQLSRV_FETCH_ASSOC);
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="tracking-container">
    <h2>📊 Letter Tracking System</h2>
    <p>Monitor the current status and location of all letters in the system.</p>

    <!-- Filter Section -->
    <div class="filter-container">
        <h3>Filter Letters</h3>
        <form method="GET" action="track.php" class="filter-form">
            <div class="filter-row">
                <div class="form-group">
                    <label for="status">Status Filter:</label>
                    <select id="status" name="status" onchange="this.form.submit()">
                        <option value="">All Statuses</option>
                        <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Assigned" <?= $status_filter === 'Assigned' ? 'selected' : '' ?>>Assigned</option>
                        <option value="Completed" <?= $status_filter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="form-group">
                    <a href="track.php" class="btn btn-secondary">Clear Filter</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Statistics Summary -->
    <div class="tracking-stats">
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
            <h3><?= $stats['completed'] ?></h3>
            <p>Completed</p>
        </div>
    </div>

    <!-- Letters Table -->
    <div class="letters-table-container">
        <div class="table-header">
            <h3>Letter Tracking Details</h3>
            <p>Showing <?= count($letters) ?> letter(s) 
                <?php if (!empty($status_filter)): ?>
                    with status: <strong><?= htmlspecialchars($status_filter) ?></strong>
                <?php endif; ?>
            </p>
        </div>
        
        <?php if (empty($letters)): ?>
            <div class="no-letters">
                <h3>No letters found</h3>
                <p>No letters match the current filter criteria.</p>
            </div>
        <?php else: ?>
            <table class="letters-table">
                <thead>
                    <tr>
                        <th>Letter ID</th>
                        <th>Subject</th>
                        <th>Sender</th>
                        <th>Recipient</th>
                        <th>Received Date</th>
                        <th>Status</th>
                        <th>Current Holder</th>
                        <th>Assigned Date</th>
                        <th>Latest Action</th>
                        <th>Actions</th>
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
                        <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                        <td><?= htmlspecialchars($letter['latest_action'] ?? 'N/A') ?></td>
                        <td>
                            <button onclick="showLetterDetails(<?= $letter['letter_id'] ?>)" class="btn btn-small">View Details</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Letter Details Modal -->
<div id="letterModal" class="modal-overlay" style="display: none;">
    <div class="modal-box large-modal">
        <div class="modal-header">
            <h3>Letter Details & Tracking History</h3>
            <button onclick="closeLetterModal()" class="close-btn">&times;</button>
        </div>
        <div class="modal-body" id="letterDetails">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<script>
function showLetterDetails(letterId) {
    fetch('get_letter_details.php?letter_id=' + letterId)
        .then(response => response.json())
        .then(data => {
            document.getElementById('letterDetails').innerHTML = data.html;
            document.getElementById('letterModal').style.display = 'flex';
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading letter details');
        });
}

function closeLetterModal() {
    document.getElementById('letterModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('letterModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeLetterModal();
    }
});
</script>

<style>
.tracking-container {
    max-width: 1400px;
    margin: 20px auto;
    padding: 20px;
}

.filter-container {
    background: white;
    padding: 25px;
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
    grid-template-columns: 1fr auto;
    gap: 20px;
    align-items: end;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 8px;
    font-weight: 500;
    color: #333;
}

.form-group select {
    padding: 10px 15px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
}

.form-group select:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.tracking-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
    transition: transform 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card h3 {
    font-size: 2.5em;
    margin: 0;
    font-weight: bold;
}

.stat-card p {
    margin: 5px 0 0 0;
    opacity: 0.9;
    font-size: 0.9em;
}

.letters-table-container {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.table-header {
    padding: 25px;
    background: #f8f9fa;
    border-bottom: 2px solid #e9ecef;
}

.table-header h3 {
    margin: 0 0 5px 0;
    color: #333;
    font-size: 1.3em;
}

.table-header p {
    margin: 0;
    color: #666;
    font-size: 0.9em;
}

.letters-table {
    width: 100%;
    border-collapse: collapse;
}

.letters-table th,
.letters-table td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.letters-table th {
    background: #f8f9fa;
    font-weight: 600;
    color: #333;
    position: sticky;
    top: 0;
    z-index: 10;
}

.letters-table tr:hover {
    background: #f8f9fa;
}

.letters-table tr:nth-child(even) {
    background: #fafafa;
}

.letters-table tr:nth-child(even):hover {
    background: #f0f0f0;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-pending { 
    background: #fff3cd; 
    color: #856404; 
    border: 1px solid #ffeaa7;
}

.status-assigned { 
    background: #d1ecf1; 
    color: #0c5460; 
    border: 1px solid #bee5eb;
}

.status-in-progress { 
    background: #d4edda; 
    color: #155724; 
    border: 1px solid #c3e6cb;
}

.status-completed { 
    background: #d1ecf1; 
    color: #0c5460; 
    border: 1px solid #bee5eb;
}

.status-forwarded { 
    background: #e2e3e5; 
    color: #383d41; 
    border: 1px solid #d6d8db;
}

.status-archived { 
    background: #f8d7da; 
    color: #721c24; 
    border: 1px solid #f5c6cb;
}

.btn {
    background: #007bff;
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 6px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 0.9em;
    font-weight: 500;
    transition: all 0.3s ease;
}

.btn:hover {
    background: #0056b3;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,123,255,0.3);
}

.btn-secondary {
    background: #6c757d;
}

.btn-secondary:hover {
    background: #545b62;
}

.btn-small {
    padding: 6px 12px;
    font-size: 0.8em;
}

.no-letters {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}

.no-letters h3 {
    margin-bottom: 10px;
    color: #333;
}

.large-modal {
    max-width: 900px;
    width: 95%;
    max-height: 90vh;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    border-bottom: 1px solid #eee;
    background: #f8f9fa;
}

.modal-header h3 {
    margin: 0;
    color: #333;
}

.close-btn {
    background: none;
    border: none;
    font-size: 28px;
    cursor: pointer;
    color: #666;
    padding: 0;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.close-btn:hover {
    color: #333;
    background: #e9ecef;
    border-radius: 50%;
}

.modal-body {
    padding: 20px;
    max-height: 70vh;
    overflow-y: auto;
}

@media (max-width: 768px) {
    .filter-row {
        grid-template-columns: 1fr;
    }
    
    .tracking-stats {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .letters-table {
        font-size: 0.9em;
    }
    
    .letters-table th,
    .letters-table td {
        padding: 10px 8px;
    }
    
    .stat-card h3 {
        font-size: 2em;
    }
}

@media (max-width: 480px) {
    .tracking-stats {
        grid-template-columns: 1fr;
    }
    
    .letters-table {
        font-size: 0.8em;
    }
    
    .letters-table th,
    .letters-table td {
        padding: 8px 6px;
    }
}
</style>

<?php include '../includes/footer.php'; ?>