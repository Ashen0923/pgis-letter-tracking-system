<?php
// Temporary redirect to new location under letters/
header("Location: letters/my_letters.php");
exit;
?>

<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'db_connection.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get letters based on user role
if ($user_role === 'Pion') {
    // Pions see letters they submitted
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
    WHERE l.letter_id IN (
        SELECT DISTINCT letter_id 
        FROM Tracking_History 
        WHERE from_user = ?
    )
    ORDER BY l.entered_time DESC";
} else {
    // Secretaries and Officers see letters assigned to them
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
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id
        )
    LEFT JOIN Users u1 ON la.assigned_to = u1.user_id
    LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
    WHERE la.assigned_to = ?
    ORDER BY l.entered_time DESC";
}

$stmt = sqlsrv_query($conn, $sql, array($user_id));
$letters = array();
if ($stmt !== false) {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}
?>

<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="my-letters-container">
    <h2>📬 My Letters</h2>
    
    <?php if ($user_role === 'Pion'): ?>
        <p>Letters you have submitted to the system.</p>
    <?php else: ?>
        <p>Letters currently assigned to you for processing.</p>
    <?php endif; ?>

    <div class="letters-stats">
        <div class="stat-card">
            <h3><?= count($letters) ?></h3>
            <p>Total Letters</p>
        </div>
        <div class="stat-card">
            <h3><?= count(array_filter($letters, function($l) { return $l['status'] === 'Pending'; })) ?></h3>
            <p>Pending</p>
        </div>
        <div class="stat-card">
            <h3><?= count(array_filter($letters, function($l) { return $l['status'] === 'In Progress'; })) ?></h3>
            <p>In Progress</p>
        </div>
        <div class="stat-card">
            <h3><?= count(array_filter($letters, function($l) { return $l['status'] === 'Completed'; })) ?></h3>
            <p>Completed</p>
        </div>
    </div>

    <?php if (empty($letters)): ?>
        <div class="no-letters">
            <h3>No letters found</h3>
            <?php if ($user_role === 'Pion'): ?>
                <p>You haven't submitted any letters yet.</p>
                <a href="letters/submit_letter.php" class="btn">Submit Your First Letter</a>
            <?php else: ?>
                <p>No letters are currently assigned to you.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="letters-table-container">
            <table class="letters-table">
                <thead>
                    <tr>
                        <th>Letter ID</th>
                        <th>Subject</th>
                        <th>Sender</th>
                        <th>Recipient</th>
                        <th>Received Date</th>
                        <th>Status</th>
                        <?php if ($user_role === 'Pion'): ?>
                            <th>Assigned To</th>
                        <?php else: ?>
                            <th>Assigned By</th>
                        <?php endif; ?>
                        <th>Assigned Date</th>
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
                        <td>
                            <?php if ($user_role === 'Pion'): ?>
                                <?= htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') ?>
                            <?php else: ?>
                                <?= htmlspecialchars($letter['assigned_by_name'] ?? 'Unknown') ?>
                            <?php endif; ?>
                        </td>
                        <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                        <td>
                            <div class="action-buttons">
                                <button onclick="showLetterDetails(<?= $letter['letter_id'] ?>)" class="btn btn-small">View</button>
                                <?php if ($user_role !== 'Pion' && $letter['status'] !== 'Completed'): ?>
                                    <a href="update_status.php?letter_id=<?= $letter['letter_id'] ?>" class="btn btn-small btn-secondary">Update Status</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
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
    // Fetch letter details via AJAX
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
.my-letters-container {
    max-width: 1200px;
    margin: 20px auto;
    padding: 20px;
}

.letters-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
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
}

.stat-card p {
    margin: 5px 0 0 0;
    opacity: 0.9;
}

.no-letters {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.no-letters h3 {
    color: #666;
    margin-bottom: 10px;
}

.no-letters p {
    color: #888;
    margin-bottom: 20px;
}

.letters-table-container {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.letters-table {
    width: 100%;
    border-collapse: collapse;
}

.letters-table th,
.letters-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.letters-table th {
    background: #f8f9fa;
    font-weight: 600;
}

.letters-table tr:hover {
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
    background: #007bff;
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    margin-right: 5px;
}

.btn:hover {
    background: #0056b3;
}

.btn-secondary {
    background: #6c757d;
}

.btn-secondary:hover {
    background: #545b62;
}

.btn-small {
    padding: 4px 8px;
    font-size: 0.8em;
}

.action-buttons {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.large-modal {
    max-width: 800px;
    width: 90%;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    border-bottom: 1px solid #eee;
}

.close-btn {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
}

.modal-body {
    padding: 20px;
    max-height: 70vh;
    overflow-y: auto;
}
</style>

<?php include 'includes/footer.php'; ?>
